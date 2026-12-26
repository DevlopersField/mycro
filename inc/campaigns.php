<?php
/**
 * Campaigns (one message to a segment) and funnels (ordered follow-up steps).
 * WhatsApp goes to the WhatsApp Queue for a person to send. Funnels are ordinary
 * automation workflows, run by the existing engine.
 */
if (!defined('ABSPATH')) { exit; }

const MYCRMS_CAMPAIGN_MAX = 2000; // recipients per campaign
const MYCRMS_FUNNEL_STEPS = 8;

add_action('init', function (): void {
    if (get_option('mycrm_campaign_db') === '1') { return; }
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $c = mycrms_table('campaigns'); $cl = mycrms_table('campaign_leads'); $charset = $wpdb->get_charset_collate();
    mycrms_dbdelta("CREATE TABLE $c (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(120) NOT NULL, channel VARCHAR(10) NOT NULL DEFAULT 'whatsapp',
        segment_json TEXT NOT NULL, subject VARCHAR(190) DEFAULT '', message TEXT NOT NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'scheduled', scheduled_at DATETIME NOT NULL, spend DECIMAL(14,2) NOT NULL DEFAULT 0,
        excluded_optout INT NOT NULL DEFAULT 0, excluded_noconsent INT NOT NULL DEFAULT 0, excluded_recent INT NOT NULL DEFAULT 0,
        created_by BIGINT UNSIGNED DEFAULT 0, created_at DATETIME NOT NULL,
        PRIMARY KEY  (id), KEY status_time (status, scheduled_at)) $charset;");
    mycrms_dbdelta("CREATE TABLE $cl (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, campaign_id BIGINT UNSIGNED NOT NULL, lead_id BIGINT UNSIGNED NOT NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'queued', stage_at_queue VARCHAR(30) DEFAULT '', created_at DATETIME NOT NULL,
        PRIMARY KEY  (id), UNIQUE KEY campaign_lead (campaign_id, lead_id), KEY lead_id (lead_id)) $charset;");
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $cl)) === $cl) { update_option('mycrm_campaign_db', '1'); }
}, 7);

/* ---------------- Segment ---------------- */
/** Same filters as the Leads list (saved views use these keys), limited to the current user's scope. */
function mycrms_campaign_leads(array $f, int $limit): array {
    global $wpdb;
    [$where, $args] = mycrms_scope_where();
    // The WhatsApp Queue never shows closed or archived leads, so they are not targeted.
    $conds = [$where, 'archived=0', 'stage NOT IN (' . mycrms_sql_stages(mycrms_closed_stages()) . ')'];
    $pipe = mycrms_pipeline_filter((string) ($f['pipeline'] ?? ''));
    if ($pipe !== '') { $conds[] = 'stage IN (' . mycrms_sql_stages(array_keys(mycrms_pipeline_stages($pipe))) . ')'; }
    if (!empty($f['q'])) { $like = '%' . $wpdb->esc_like($f['q']) . '%'; [$num_sql, $num_args] = mycrms_search_phone_sql((string) $f['q']); $conds[] = '(name LIKE %s OR phone LIKE %s OR alt_phone LIKE %s OR email LIKE %s OR city LIKE %s OR preferred_location LIKE %s' . $num_sql . ')'; array_push($args, $like, $like, $like, $like, $like, $like, ...$num_args); }
    foreach (['stage'=>'stage=%s','source'=>'source=%s','campaign'=>'campaign=%s','assigned'=>'assigned_to=%d','created'=>'DATE(created_at)=%s','followup'=>'DATE(next_followup_at)=%s'] as $k => $sql) {
        if (empty($f[$k])) { continue; }
        if ($k === 'stage' && ($f[$k] === '_won' || $f[$k] === '_lost')) { $conds[] = 'stage IN (' . mycrms_sql_stages(mycrms_stage_filter_keys($f[$k])) . ')'; continue; }
        $conds[] = $sql; $args[] = $k === 'created' && $f[$k] === 'today' ? current_time('Y-m-d') : $f[$k];
    }
    if (!empty($f['city'])) { $conds[] = 'city LIKE %s'; $args[] = '%' . $wpdb->esc_like($f['city']) . '%'; }
    if (!empty($f['tag'])) { $conds[] = 'id IN (SELECT lead_id FROM ' . mycrms_table('lead_tags') . ' WHERE tag=%s)'; $args[] = sanitize_key($f['tag']); }
    $args[] = $limit;
    return $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mycrms_table('leads') . ' WHERE ' . implode(' AND ', $conds) . ' ORDER BY id DESC LIMIT %d', $args)) ?: [];
}
/** 'optout', 'noconsent', 'recent' or '' when the lead may receive the campaign. */
function mycrms_campaign_exclusion($lead, string $channel): string {
    if ($channel === 'email') {
        if (!empty($lead->email_opt_out)) { return 'optout'; }
        if (!is_email((string) $lead->email)) { return 'noconsent'; }
    } else {
        if (mycrms_is_opted_out($lead)) { return 'optout'; }
        if (!mycrms_can_whatsapp($lead)) { return 'noconsent'; }
    }
    return mycrms_marketing_cap_hit((int) $lead->id) ? 'recent' : '';
}

/* ---------------- Running ---------------- */
/** MySQL lock held while a campaign is being queued. The database frees it if the request dies. */
function mycrms_campaign_lock(int $id): string { global $wpdb; return $wpdb->prefix . 'mycrm_camp_' . $id; }
function mycrms_campaign_run(int $id): void {
    global $wpdb;
    if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', mycrms_campaign_lock($id))) !== 1) { return; }
    try { mycrms_campaign_queue($id); }
    finally { $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', mycrms_campaign_lock($id))); }
}
/** Only call through mycrms_campaign_run(), which holds the lock. */
function mycrms_campaign_queue(int $id): void {
    global $wpdb;
    $table = mycrms_table('campaigns');
    // Atomic claim: a cron tick and a web request cannot both queue it.
    if (!$wpdb->query($wpdb->prepare("UPDATE $table SET status='running' WHERE id=%d AND status='scheduled'", $id))) { return; }
    $c = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d", $id));
    $before = get_current_user_id();
    wp_set_current_user((int) $c->created_by); // the segment is limited to what the creator may see
    if (!mycrms_can_use() || mycrms_level() > 3 || mycrms_module_denied('campaigns') || ($c->channel === 'whatsapp' && !mycrms_speed_can('queue'))) {
        $wpdb->update($table, ['status'=>'cancelled'], ['id'=>$id]);
        wp_set_current_user($before); return;
    }
    $excluded = ['optout'=>0,'noconsent'=>0,'recent'=>0]; $owners = [];
    foreach (mycrms_campaign_leads((array) json_decode((string) $c->segment_json, true), MYCRMS_CAMPAIGN_MAX) as $lead) {
        // A run that was cut off is started again: leads already queued are left alone.
        if ($wpdb->get_var($wpdb->prepare('SELECT id FROM ' . mycrms_table('campaign_leads') . ' WHERE campaign_id=%d AND lead_id=%d', $id, $lead->id))) { continue; }
        $why = mycrms_campaign_exclusion($lead, $c->channel);
        if ($why !== '') { $excluded[$why]++; continue; }
        $wpdb->insert(mycrms_table('campaign_leads'), ['campaign_id'=>$id,'lead_id'=>(int) $lead->id,
            'status'=>$c->channel === 'email' ? 'pending' : 'queued','stage_at_queue'=>$lead->stage,'created_at'=>mycrms_now()]);
        if ($c->channel === 'whatsapp') {
            $owner = (int) $lead->assigned_to ?: (int) $c->created_by;
            mycrms_wa_queue_add($lead, 'custom', 'marketing', $owner, mycrms_placeholder((string) $c->message, $lead), $id);
            $owners[$owner] = ($owners[$owner] ?? 0) + 1;
        }
    }
    $done = $wpdb->update($table, ['status'=>'queued','excluded_optout'=>$excluded['optout'],'excluded_noconsent'=>$excluded['noconsent'],'excluded_recent'=>$excluded['recent']], ['id'=>$id,'status'=>'running']);
    if (!$done) {
        // Cancelled while it was being queued: remove what was added after the cancel. Any other reason leaves the queue alone.
        if ($wpdb->get_var($wpdb->prepare("SELECT status FROM $table WHERE id=%d", $id)) === 'cancelled') {
            $wpdb->update(mycrms_table('wa_queue'), ['status'=>'skipped','completed_at'=>mycrms_now()], ['campaign_id'=>$id,'status'=>'pending']);
        }
        wp_set_current_user($before); return;
    }
    foreach ($owners as $uid => $n) { mycrms_notify_user($uid, 'Campaign ready to send: ' . $c->name, mycrms_plural($n, 'message') . ' waiting in the WhatsApp Queue.'); }
    wp_set_current_user($before);
}
/** Emails go out in small batches from the scheduled task, between 9am and 8pm. */
function mycrms_campaign_mail_batch(): void {
    global $wpdb;
    if (mycrms_quiet_hours_delay() > 0) { return; }
    $cl = mycrms_table('campaign_leads');
    $rows = $wpdb->get_results('SELECT x.id, x.lead_id, c.subject, c.message FROM ' . $cl . ' x JOIN ' . mycrms_table('campaigns')
        . " c ON c.id=x.campaign_id WHERE x.status='pending' AND c.status='queued' ORDER BY x.id LIMIT 25") ?: [];
    foreach ($rows as $r) {
        if (!$wpdb->query($wpdb->prepare("UPDATE $cl SET status='sending' WHERE id=%d AND status='pending'", $r->id))) { continue; }
        $lead = mycrms_get_lead((int) $r->lead_id);
        if (!$lead || mycrms_campaign_exclusion($lead, 'email') !== '') { $wpdb->update($cl, ['status'=>'skipped'], ['id'=>$r->id]); continue; }
        $unsubscribe = rest_url('mycrm/v1/unsubscribe?lead=' . $lead->id . '&token=' . hash_hmac('sha256', (string) $lead->id, wp_salt()));
        $sent = wp_mail($lead->email, mycrms_placeholder((string) $r->subject, $lead),
            mycrms_placeholder((string) $r->message, $lead) . "\n\nUnsubscribe: " . $unsubscribe);
        $wpdb->update($cl, ['status'=>$sent ? 'mailed' : 'failed'], ['id'=>$r->id]);
        if ($sent) { mycrms_log_activity((int) $lead->id, 'automation_message', 'Automation campaign email'); }
    }
}
add_action('mycrms_automation_tick', function (): void {
    global $wpdb;
    // A campaign left 'running' by a timeout or fatal error is picked up again.
    // A free lock means no request is still working on it, however late the campaign started.
    foreach ($wpdb->get_col('SELECT id FROM ' . mycrms_table('campaigns') . " WHERE status='running'") as $id) {
        $lock = mycrms_campaign_lock((int) $id);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) !== 1) { continue; }
        $wpdb->update(mycrms_table('campaigns'), ['status'=>'scheduled'], ['id'=>(int) $id,'status'=>'running']);
        $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
    }
    foreach ($wpdb->get_col($wpdb->prepare('SELECT id FROM ' . mycrms_table('campaigns') . " WHERE status='scheduled' AND scheduled_at<=%s LIMIT 3", mycrms_now())) as $id) {
        mycrms_campaign_run((int) $id);
    }
    mycrms_campaign_mail_batch();
});

/* ---------------- Handlers ---------------- */
add_action('admin_post_mycrms_save_campaign', function (): void {
    global $wpdb;
    mycrms_check_nonce('mycrms_save_campaign');
    if (mycrms_level() > 3) { wp_die('Campaigns are for Owner/Manager/Team Leader.'); }
    $channel = mycrms_request_key($_POST, 'channel') === 'email' ? 'email' : 'whatsapp';
    if ($channel === 'whatsapp' && !mycrms_speed_can('queue')) { wp_die('Your access settings do not allow WhatsApp.', '', 403); }
    $segment = mycrms_view_filters($_POST);
    $view = mycrms_request_text($_POST, 'view_id');
    if ($view !== '') { $segment = mycrms_saved_views()[$view]['filters'] ?? $segment; }
    $data = ['name'=>mb_substr(mycrms_request_text($_POST, 'name'), 0, 120), 'channel'=>$channel,
        'subject'=>mb_substr(mycrms_request_text($_POST, 'subject'), 0, 190),
        'message'=>mb_substr(mycrms_request_textarea($_POST, 'message'), 0, 1000),
        'spend'=>max(0, (float) ($_POST['spend'] ?? 0))];
    $when = mycrms_clean_dt(wp_unslash($_POST['scheduled_at'] ?? ''));
    $stash = $data + ['segment'=>$segment,'view_id'=>$view,'scheduled_at'=>(string) $when];
    $error = $data['name'] === '' || $data['message'] === '' ? 'Name and message are required.'
        : ($channel === 'email' && $data['subject'] === '' ? 'Email needs a subject.' : '');
    if ($error !== '' || mycrms_request_key($_POST, 'do') !== 'create') {
        set_transient('mycrms_camp_stash_' . get_current_user_id(), $stash, 10 * MINUTE_IN_SECONDS);
        if ($error !== '') { mycrms_notice_redirect('campaigns/new', $error, true); }
        mycrms_redirect('campaigns/new');
    }
    $wpdb->insert(mycrms_table('campaigns'), $data + ['segment_json'=>wp_json_encode((object) $segment),
        'scheduled_at'=>$when ?: mycrms_now(), 'created_by'=>get_current_user_id(), 'created_at'=>mycrms_now()]);
    $id = (int) $wpdb->insert_id;
    if (!$id) { mycrms_notice_redirect('campaigns/new', 'Could not save the campaign.', true); }
    delete_transient('mycrms_camp_stash_' . get_current_user_id());
    mycrms_audit('campaign_created', 'campaign', $id, $data['name']);
    if (!$when || strtotime($when) <= current_time('timestamp')) {
        mycrms_campaign_run($id);
        mycrms_notice_redirect('campaigns/' . $id, $channel === 'email' ? 'Emails queued. They go out in batches between 9am and 8pm.' : 'Messages added to the WhatsApp Queue. Nothing has been sent yet.');
    }
    mycrms_notice_redirect('campaigns/' . $id, 'Campaign scheduled for ' . mycrms_dt($when) . '.');
});
/** A campaign the current user may see: Owner/Manager all, a Team Leader their own. */
function mycrms_campaign_get(int $id) {
    global $wpdb;
    $c = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('campaigns') . ' WHERE id=%d', $id));
    return $c && (mycrms_level() <= 2 || (int) $c->created_by === get_current_user_id()) ? $c : null;
}
add_action('admin_post_mycrms_campaign_cancel', function (): void {
    global $wpdb;
    mycrms_check_nonce('mycrms_campaign_cancel');
    $c = mycrms_level() <= 3 ? mycrms_campaign_get((int) ($_POST['campaign_id'] ?? 0)) : null;
    if (!$c) { mycrms_notice_redirect('campaigns', 'Campaign not found.', true); }
    $wpdb->update(mycrms_table('campaigns'), ['status'=>'cancelled'], ['id'=>$c->id]);
    $wpdb->update(mycrms_table('wa_queue'), ['status'=>'skipped','completed_at'=>mycrms_now()], ['campaign_id'=>$c->id,'status'=>'pending']);
    $wpdb->update(mycrms_table('campaign_leads'), ['status'=>'skipped'], ['campaign_id'=>$c->id,'status'=>'pending']);
    mycrms_audit('campaign_cancelled', 'campaign', (int) $c->id, $c->name);
    mycrms_notice_redirect('campaigns/' . $c->id, 'Campaign cancelled. Unsent messages were removed.');
});

/* ---------------- Campaign screens ---------------- */
function mycrms_campaign_stats($c): array {
    global $wpdb;
    $cl = mycrms_table('campaign_leads'); $l = mycrms_table('leads');
    $row = $wpdb->get_row($wpdb->prepare("SELECT COUNT(*) queued, COALESCE(SUM(x.status='mailed'),0) mailed, COALESCE(SUM(x.status='failed'),0) failed,"
        . ' COALESCE(SUM(l.stage<>x.stage_at_queue),0) moved,'
        . " COALESCE(SUM(l.site_visit_done_at>=x.created_at OR (l.stage='site_visit_scheduled' AND x.stage_at_queue<>'site_visit_scheduled')),0) visits,"
        . ' COALESCE(SUM(l.stage IN (' . mycrms_sql_stages(mycrms_won_stages()) . ') AND l.booked_at>=x.created_at),0) bookings,'
        . ' COALESCE(SUM(EXISTS(SELECT 1 FROM ' . mycrms_table('activities') . " a WHERE a.lead_id=x.lead_id AND a.title='WhatsApp message received' AND a.created_at>=x.created_at)),0) replied"
        . " FROM $cl x JOIN $l l ON l.id=x.lead_id WHERE x.campaign_id=%d", $c->id), ARRAY_A) ?: [];
    $row['sent'] = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . mycrms_table('wa_queue') . " WHERE campaign_id=%d AND status='sent'", $c->id));
    $row['new_leads'] = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $l WHERE campaign=%s", $c->name));
    return array_map('intval', $row);
}
function mycrms_page_campaigns(array $parts): void {
    $sub = (string) ($parts[1] ?? '');
    if ($sub === 'new') { mycrms_campaign_form(); return; }
    if (ctype_digit($sub) && $sub !== '') { mycrms_campaign_detail((int) $sub); return; }
    global $wpdb;
    echo '<div class="page-head"><div><h1>Campaigns</h1><p class="subtitle">One message to a group of leads. WhatsApp messages wait in the queue for you to send.</p></div><div>'
        . '<a class="btn" href="' . esc_url(mycrms_url('campaigns/new')) . '">+ New Campaign</a>';
    if (mycrms_level() <= 2 && !mycrms_module_denied('automations') && !mycrms_cap_denied('automations')) {
        echo ' <a class="btn btn-ghost" href="' . esc_url(mycrms_url('automations/funnels')) . '">Funnels</a>';
    }
    echo '</div></div><section class="card">';
    $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mycrms_table('campaigns') . ' WHERE %d<=2 OR created_by=%d ORDER BY id DESC LIMIT 100', mycrms_level(), get_current_user_id())) ?: [];
    if (!$rows) { mycrms_empty_state('message', 'No campaigns yet', 'Pick a group of leads and write one message.', 'New Campaign', 'campaigns/new'); echo '</section>'; return; }
    echo '<div class="table-wrap"><table class="table"><thead><tr><th>Name</th><th>Channel</th><th>Status</th><th>When</th><th>Queued</th><th>Bookings</th></tr></thead><tbody>';
    foreach ($rows as $c) {
        $s = mycrms_campaign_stats($c);
        echo '<tr><td><a href="' . esc_url(mycrms_url('campaigns/' . $c->id)) . '"><strong>' . esc_html($c->name) . '</strong></a></td><td>' . esc_html($c->channel === 'email' ? 'Email' : 'WhatsApp')
            . '</td><td>' . esc_html(ucfirst($c->status)) . '</td><td>' . esc_html(mycrms_dt($c->scheduled_at)) . '</td><td>' . $s['queued'] . '</td><td>' . $s['bookings'] . '</td></tr>';
    }
    echo '</tbody></table></div></section>';
}
function mycrms_campaign_form(): void {
    $v = get_transient('mycrms_camp_stash_' . get_current_user_id());
    $v = is_array($v) ? $v : [];
    $seg = (array) ($v['segment'] ?? []);
    $channels = (mycrms_speed_can('queue') ? ['whatsapp'=>'WhatsApp (queue, you send)'] : []) + ['email'=>'Email'];
    $views = array_map(static fn($x) => $x['name'], mycrms_saved_views());
    echo '<div class="page-head"><div><h1>New Campaign</h1></div><a class="btn btn-ghost" href="' . esc_url(mycrms_url('campaigns')) . '">Back</a></div>';
    echo mycrms_post_form('mycrms_save_campaign', 0, 'class="card form-grid"');
    echo '<label>Name *<input name="name" required maxlength="120" value="' . esc_attr($v['name'] ?? '') . '"></label><label>Channel';
    mycrms_select('channel', $channels, (string) ($v['channel'] ?? 'whatsapp')); echo '</label><label>Saved view';
    mycrms_select('view_id', $views, (string) ($v['view_id'] ?? ''), 'None — use the filters below'); echo '</label><label>Stage';
    mycrms_stage_select('stage', mycrms_stages(), (string) ($seg['stage'] ?? ''), 'Any open stage'); echo '</label><label>Source';
    mycrms_select('source', mycrms_sources(), (string) ($seg['source'] ?? ''), 'Any source'); echo '</label>';
    echo '<label>City<input name="city" value="' . esc_attr($seg['city'] ?? '') . '"></label><label>Tag<input name="tag" value="' . esc_attr($seg['tag'] ?? '') . '"></label>';
    echo '<label class="full">Email subject (email only)<input name="subject" maxlength="190" value="' . esc_attr($v['subject'] ?? '') . '"></label>';
    echo '<label class="full">Message *<textarea name="message" rows="5" maxlength="1000" required>' . esc_textarea($v['message'] ?? 'Hi {name}, ') . '</textarea>'
        . '<small>You can use {name}, {city}, {property}, {assignee}, {business_number}.</small></label>';
    echo '<label>Send on (blank = now)<input type="datetime-local" name="scheduled_at" value="' . esc_attr(!empty($v['scheduled_at']) ? str_replace(' ', 'T', substr($v['scheduled_at'], 0, 16)) : '') . '"></label>';
    echo '<label>Spend (₹)<input type="number" name="spend" min="0" step="any" value="' . esc_attr((string) ($v['spend'] ?? '')) . '"></label>';
    if ($v) {
        $counts = ['ok'=>0,'optout'=>0,'noconsent'=>0,'recent'=>0]; $sample = null;
        foreach (mycrms_campaign_leads($seg, MYCRMS_CAMPAIGN_MAX) as $lead) {
            $why = mycrms_campaign_exclusion($lead, (string) $v['channel']);
            $counts[$why === '' ? 'ok' : $why]++;
            if ($why === '') { $sample = $sample ?: $lead; }
        }
        echo '<div class="full"><h3>Preview</h3><p><strong>' . (int) $counts['ok'] . ' will be queued.</strong> Excluded: ' . (int) $counts['optout'] . ' opted out, '
            . (int) $counts['noconsent'] . ($v['channel'] === 'email' ? ' without a valid email' : ' without WhatsApp consent') . ', ' . (int) $counts['recent'] . ' messaged or queued in the last 7 days.</p>'
            . ($sample ? '<p class="wa-text">' . nl2br(esc_html(mycrms_placeholder((string) $v['message'], $sample))) . '</p>' : '') . '</div>';
    }
    echo '<p class="full muted">Closed (Booked, Rejected, Junk) and archived leads are never included. At most ' . (int) MYCRMS_CAMPAIGN_MAX . ' leads per campaign.'
        . ' Email has no separate opt-in field: every lead with an email who has not unsubscribed is included.</p>';
    echo '<div class="full form-actions"><button class="btn btn-ghost" type="submit" name="do" value="preview">Preview</button>'
        . '<button class="btn" type="submit" name="do" value="create">Create campaign</button></div></form>';
}
function mycrms_campaign_detail(int $id): void {
    $c = mycrms_campaign_get($id);
    if (!$c) { mycrms_notice_redirect('campaigns', 'Campaign not found.', true); }
    $s = mycrms_campaign_stats($c);
    $per = static fn(int $n): string => (float) $c->spend > 0 && $n > 0 ? mycrms_money(round((float) $c->spend / $n)) : '—';
    echo '<div class="page-head"><div><h1>' . esc_html($c->name) . '</h1><p class="subtitle">' . esc_html(ucfirst($c->status) . ' · ' . mycrms_dt($c->scheduled_at)) . '</p></div>'
        . '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('campaigns')) . '">Back</a></div><div class="kpi-grid">';
    $cards = [['Queued',$s['queued']], $c->channel === 'email' ? ['Accepted by mail server',$s['mailed']] : ['Marked sent by user',$s['sent']],
        ['Replied (WhatsApp webhook only)',$s['replied']], ['Stage moved',$s['moved']], ['Visits',$s['visits']], ['Bookings',$s['bookings']],
        ['Spend',mycrms_money($c->spend) ?: '₹0'], ['Cost per queued lead',$per($s['queued'])], ['Cost per new lead',$per($s['new_leads'])], ['Cost per booking',$per($s['bookings'])]];
    foreach ($cards as $card) { echo '<div class="kpi"><span>' . esc_html($card[0]) . '</span><strong>' . esc_html((string) $card[1]) . '</strong></div>'; }
    echo '</div><section class="card"><p class="wa-text">' . nl2br(esc_html($c->message)) . '</p><p class="muted">Excluded: ' . (int) $c->excluded_optout . ' opted out, '
        . (int) $c->excluded_noconsent . ' without consent or address, ' . (int) $c->excluded_recent . ' messaged or queued in the last 7 days.' . ($s['failed'] ? ' ' . $s['failed'] . ' emails failed.' : '')
        . ' Stage moves, visits and bookings are counted after queueing; other work may have caused them. "Cost per new lead" counts leads whose Campaign field is exactly this name.</p>';
    if ($c->status !== 'cancelled') {
        echo mycrms_post_form('mycrms_campaign_cancel', 0, mycrms_confirm_attrs('Cancel campaign', 'Remove all unsent messages of this campaign?', 'Cancel campaign'))
            . '<input type="hidden" name="campaign_id" value="' . (int) $c->id . '"><button class="btn btn-ghost" type="submit">Cancel campaign</button></form>';
    }
    echo '</section>';
}

/* ---------------- Funnels ---------------- */
function mycrms_funnel_types(): array { return ['whatsapp'=>'WhatsApp message (queued)','email'=>'Email','task'=>'Follow-up task']; }
/** The number in a step's node ids. Funnels saved before keys existed used the position. */
function mycrms_funnel_step_key(array $step, int $i): int { return (int) ($step['key'] ?? 0) ?: $i + 1; }
/** Build an ordinary automation graph from the funnel form. */
function mycrms_funnel_graph(string $entry, string $goal, array $steps): array {
    $nodes = [];
    if ($entry !== 'new') {
        $nodes[] = ['id'=>'f_in','type'=>'if_else','config'=>['field'=>'stage','operator'=>'equals','value'=>$entry],'next'=>'','yes'=>'','no'=>'f_end'];
    }
    foreach (array_values($steps) as $i => $step) {
        $n = mycrms_funnel_step_key($step, $i); // stable, so waiting runs stay on their step after an edit
        if ($step['days'] > 0) { $nodes[] = ['id'=>"f_w$n",'type'=>'wait_delay','config'=>['days'=>$step['days'],'business_hours'=>1],'next'=>"f_s$n"]; }
        if ($step['type'] === 'email') { $type = 'send_email'; $config = ['subject'=>$step['subject'],'body'=>$step['text'],'category'=>'utility']; }
        elseif ($step['type'] === 'task') { $type = 'create_followup'; $config = ['title'=>$step['text'],'days'=>0]; }
        else { $type = 'send_whatsapp_template'; $config = ['message'=>$step['text'],'ref'=>"f_s$n",'category'=>'utility']; }
        $nodes[] = ['id'=>"f_s$n",'type'=>$type,'config'=>$config,'next'=>''];
    }
    $nodes[] = ['id'=>'f_end','type'=>'end','config'=>[],'next'=>''];
    // Link each node to the one after it.
    for ($i = 0; $i < count($nodes) - 1; $i++) {
        if ($nodes[$i]['id'] === 'f_in') { $nodes[$i]['yes'] = $nodes[$i + 1]['id']; }
        elseif ($nodes[$i]['next'] === '') { $nodes[$i]['next'] = $nodes[$i + 1]['id']; }
    }
    return ['version'=>1,'trigger'=>['type'=>$entry === 'new' ? 'lead_created' : 'stage_changed'],'goal'=>['stage'=>$goal],
        'stop_on_optout'=>true,'funnel'=>['entry'=>$entry,'steps'=>array_values($steps)],'nodes'=>$nodes];
}
/** The entry stage may be edited in the Automations editor; keep the funnel's own copy in step. */
function mycrms_funnel_sync_entry(array $graph): array {
    if (empty($graph['funnel'])) { return $graph; }
    foreach ((array) ($graph['nodes'] ?? []) as $node) {
        $value = $node['config']['value'] ?? null;
        if (($node['id'] ?? '') === 'f_in' && is_string($value) && isset(mycrms_stages()[$value])) { $graph['funnel']['entry'] = $value; }
    }
    return $graph;
}
/** True when the steps were changed in the Automations editor, so this form no longer shows them. */
function mycrms_funnel_edited(array $graph): bool {
    if (empty($graph['funnel'])) { return false; }
    $built = mycrms_funnel_graph((string) ($graph['funnel']['entry'] ?? 'new'), (string) ($graph['goal']['stage'] ?? ''), (array) ($graph['funnel']['steps'] ?? []));
    return !mycrms_same_graph(['nodes'=>$built['nodes']], ['nodes'=>$graph['nodes'] ?? []]);
}
/** A funnel starts only when the lead enters its entry stage. Other workflows are unaffected. */
function mycrms_funnel_accepts($workflow, array $context): bool {
    $g = mycrms_graph_decode($workflow->graph_json);
    $entry = (string) ($g['funnel']['entry'] ?? '');
    return $entry === '' || $entry === 'new' || (string) ($context['stage'] ?? '') === $entry;
}
/** Goal reached or opted out: drop the funnel messages still waiting in the queue. */
add_action('mycrms_event', function (string $event, int $lead_id): void {
    global $wpdb;
    if ($event !== 'stage_changed') { return; }
    $lead = mycrms_get_lead($lead_id);
    if (!$lead) { return; }
    $q = mycrms_table('wa_queue');
    foreach ($wpdb->get_col($wpdb->prepare("SELECT DISTINCT ref FROM $q WHERE lead_id=%d AND status='pending' AND ref<>''", $lead_id)) as $ref) {
        $wf = (int) substr((string) $ref, 1);
        $g = mycrms_graph_decode($wpdb->get_var($wpdb->prepare('SELECT graph_json FROM ' . mycrms_table('workflows') . ' WHERE id=%d', $wf)));
        if (mycrms_goal_reached((string) ($g['goal']['stage'] ?? ''), (string) $lead->stage)) {
            $wpdb->update($q, ['status'=>'skipped','completed_at'=>mycrms_now()], ['lead_id'=>$lead_id,'ref'=>$ref,'status'=>'pending']);
        }
    }
}, 20, 2);

add_action('admin_post_mycrms_save_funnel', function (): void {
    global $wpdb;
    mycrms_check_nonce('mycrms_save_funnel');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager can edit funnels.'); }
    $id = (int) ($_POST['workflow_id'] ?? 0);
    $name = mb_substr(mycrms_request_text($_POST, 'name'), 0, 190);
    $entry = mycrms_request_key($_POST, 'entry'); $goal = mycrms_request_key($_POST, 'goal');
    $back = 'automations/funnels';
    $old = $id ? $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('workflows') . ' WHERE id=%d', $id)) : null;
    $old_graph = $old ? mycrms_graph_decode($old->graph_json) : [];
    if ($id && empty($old_graph['funnel'])) { mycrms_notice_redirect($back, 'Funnel not found.', true); }
    $old_keys = [];
    foreach (array_values((array) ($old_graph['funnel']['steps'] ?? [])) as $i => $s) { $old_keys[] = mycrms_funnel_step_key((array) $s, $i); }
    $next_key = max((int) ($old_graph['funnel']['next_key'] ?? 1), $old_keys ? max($old_keys) + 1 : 1); // never reuse a removed id
    $used = [];
    $steps = [];
    foreach (array_slice((array) wp_unslash($_POST['step'] ?? []), 0, MYCRMS_FUNNEL_STEPS) as $row) {
        $text = mb_substr(sanitize_textarea_field((string) ($row['text'] ?? '')), 0, 1000);
        if ($text === '') { continue; }
        $type = sanitize_key((string) ($row['type'] ?? ''));
        $key = (int) ($row['key'] ?? 0);
        if (!in_array($key, $old_keys, true) || in_array($key, $used, true)) { $key = $next_key++; }
        $used[] = $key;
        $steps[] = ['key'=>$key,'days'=>max(0, min(365, (int) ($row['days'] ?? 0))),'type'=>isset(mycrms_funnel_types()[$type]) ? $type : 'whatsapp',
            'subject'=>mb_substr(sanitize_text_field((string) ($row['subject'] ?? '')), 0, 190),'text'=>$text];
    }
    if ($name === '' || !isset(mycrms_stages()[$entry]) || !isset(mycrms_stages()[$goal]) || $entry === $goal || !$steps) {
        mycrms_back($back, 'Give a name, an entry stage, a different goal stage and at least one step with text.', true);
    }
    // A run waiting on a removed step would be marked completed without a word.
    $removed = array_diff($old_keys, $used);
    if ($removed && $old) { // paused funnels too: their runs only end when they next come due
        $nodes = [];
        foreach ($removed as $k) { array_push($nodes, "f_s$k", "f_w$k"); }
        $waiting = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . mycrms_table('workflow_runs')
            . " WHERE workflow_id=%d AND status IN ('running','waiting','waiting_event') AND current_node IN (" . implode(',', array_fill(0, count($nodes), '%s')) . ')',
            array_merge([$id], $nodes)));
        if ($waiting) { mycrms_notice_redirect($back, mycrms_plural($waiting, 'lead') . ' waiting on a step you removed. Keep that step until they have passed it.', true, ['id'=>$id]); }
    }
    $graph = mycrms_funnel_graph($entry, $goal, $steps);
    $graph['funnel']['next_key'] = $next_key;
    $errors = mycrms_validate_graph($graph);
    if ($errors) { mycrms_back($back, implode(' ', $errors), true); }
    $data = ['name'=>$name,'trigger_type'=>$graph['trigger']['type'],'graph_json'=>wp_json_encode($graph),'updated_at'=>mycrms_now()];
    if ($id) {
        // The re-enrollment rule is set in the Automations editor; this form has no field for it.
        $reentry = $old_graph['reentry'] ?? null;
        if ($reentry) { $graph['reentry'] = $reentry; $data['graph_json'] = wp_json_encode($graph); }
        $only = $old_graph['trigger']['pipeline'] ?? ''; // also set in the editor only
        if ($only) { $graph['trigger']['pipeline'] = $only; $data['graph_json'] = wp_json_encode($graph); }
        $wpdb->update(mycrms_table('workflows'), $data + ['version'=>(int) $old->version + 1], ['id'=>$id]);
    } else {
        $id = mycrms_insert_draft($name, 'Funnel', $data['graph_json'], $data['trigger_type']);
        if (!$id) { mycrms_back($back, 'Could not save the funnel.', true); }
    }
    mycrms_audit('workflow_draft', 'workflow', $id, $name);
    mycrms_notice_redirect($back, 'Funnel saved. A new funnel starts only after you press Activate.', false, ['id'=>$id]);
});

/** Per step: leads that reached it, skipped, queued, marked sent, and goals reached after it. */
function mycrms_funnel_stats(int $wf): array {
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare('SELECT s.run_id, s.node_id, s.node_type, s.status, s.message FROM ' . mycrms_table('workflow_steps')
        . ' s JOIN ' . mycrms_table('workflow_runs') . ' r ON r.id=s.run_id WHERE r.workflow_id=%d ORDER BY s.id LIMIT 50000', $wf)) ?: [];
    $entered = []; $steps = []; $last = []; $goals = 0;
    foreach ($rows as $r) {
        if ($r->node_type === 'goal') { $goals++; if (isset($last[$r->run_id])) { $k = $last[$r->run_id]; $steps[$k]['goal'] = ($steps[$k]['goal'] ?? 0) + 1; } continue; }
        if ($r->node_id === 'f_in' && $r->message === 'No branch') { continue; }
        $entered[$r->run_id] = true;
        if (str_starts_with($r->node_id, 'f_s') && $r->status === 'completed') {
            $steps[$r->node_id]['reached'] = ($steps[$r->node_id]['reached'] ?? 0) + 1;
            if (str_starts_with((string) $r->message, 'Skipped')) { $steps[$r->node_id]['skipped'] = ($steps[$r->node_id]['skipped'] ?? 0) + 1; }
            $last[$r->run_id] = $r->node_id;
        }
    }
    foreach ($wpdb->get_results($wpdb->prepare('SELECT ref, COUNT(*) queued, SUM(status=\'sent\') sent FROM ' . mycrms_table('wa_queue') . ' WHERE ref LIKE %s GROUP BY ref', 'w' . $wf . ':%')) as $r) {
        $node = substr((string) $r->ref, strpos((string) $r->ref, ':') + 1);
        $steps[$node]['queued'] = (int) $r->queued; $steps[$node]['sent'] = (int) $r->sent;
    }
    return ['entered'=>count($entered),'goals'=>$goals,'steps'=>$steps];
}
function mycrms_funnels_page(): void {
    global $wpdb;
    if (mycrms_level() > 2) { mycrms_notice_redirect('automations', 'Only Owner/Manager can edit funnels.', true); }
    mycrms_automation_assets();
    $all = [];
    foreach ($wpdb->get_results('SELECT * FROM ' . mycrms_table('workflows') . " WHERE graph_json LIKE '%\"funnel\":%' ORDER BY id DESC") ?: [] as $w) { $all[(int) $w->id] = $w; }
    $w = $all[(int) ($_GET['id'] ?? 0)] ?? null;
    echo '<div class="page-head"><div><h1>Funnels</h1><p class="subtitle">Follow-up steps that start when a lead enters a stage, and stop at the goal stage or on opt-out.</p></div>'
        . '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('automations')) . '">Automations</a></div>';
    if (!$all) { echo '<p class="muted">No funnels yet. Fill in the form below to make the first one.</p>'; }
    echo '<p class="saved-views">';
    foreach ($all as $id => $f) { echo '<a class="btn btn-small btn-ghost" href="' . esc_url(mycrms_url('automations/funnels', ['id'=>$id])) . '">' . esc_html($f->name . ' · ' . ucfirst($f->status)) . '</a> '; }
    echo '<a class="btn btn-small" href="' . esc_url(mycrms_url('automations/funnels')) . '">+ New funnel</a></p>';
    $graph = $w ? mycrms_graph_decode($w->graph_json) : [];
    $f = (array) ($graph['funnel'] ?? []);
    if ($w) {
        $s = mycrms_funnel_stats((int) $w->id);
        echo '<section class="card"><h2>' . esc_html($w->name) . '</h2><p><strong>' . (int) $s['entered'] . '</strong> leads entered · <strong>' . (int) $s['goals'] . '</strong> reached the goal'
            . ($s['entered'] ? ' (' . (int) round($s['goals'] * 100 / $s['entered']) . '%)' : '') . '</p><ol class="wf-timeline">';
        echo '<li><strong>Enters ' . esc_html(mycrms_stages()[$f['entry']] ?? '') . '</strong></li>';
        foreach ((array) $f['steps'] as $i => $step) {
            $n = $s['steps']['f_s' . mycrms_funnel_step_key((array) $step, $i)] ?? [];
            $reached = (int) ($n['reached'] ?? 0);
            echo '<li><strong>' . ($step['days'] ? 'Wait ' . (int) $step['days'] . ' days, then ' : '') . esc_html(mycrms_funnel_types()[$step['type']]) . '</strong><small>' . esc_html($step['text']) . '</small>'
                . '<small>Reached ' . $reached . ($s['entered'] ? ' (' . (int) round($reached * 100 / $s['entered']) . '% of entered)' : '') . ' · skipped ' . (int) ($n['skipped'] ?? 0)
                . ($step['type'] === 'whatsapp' ? ' · queued ' . (int) ($n['queued'] ?? 0) . ' · marked sent ' . (int) ($n['sent'] ?? 0) : '')
                . ' · goal reached after this step ' . (int) ($n['goal'] ?? 0) . '</small></li>';
        }
        echo '<li><strong>Goal: ' . esc_html(mycrms_stages()[$graph['goal']['stage']] ?? '') . '</strong></li></ol><div class="form-actions">';
        echo mycrms_post_form('mycrms_workflow_status') . '<input type="hidden" name="workflow_id" value="' . (int) $w->id . '"><button class="btn" type="submit" name="status" value="'
            . ($w->status === 'published' ? 'paused">Pause' : 'published">Activate') . '</button></form>';
        echo '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('automations/funnels', ['id'=>(int) $w->id,'test'=>1])) . '">Test run</a></div>';
        if ($w->status === 'published') { echo '<p class="muted">Pausing ends the runs in progress.</p>'; }
        echo '</section>';
        if (isset($_GET['test'])) {
            [$where, $args] = mycrms_scope_where();
            $sql = 'SELECT * FROM ' . mycrms_table('leads') . " WHERE $where ORDER BY id DESC LIMIT 1";
            $lead = $wpdb->get_row($args ? $wpdb->prepare($sql, $args) : $sql);
            if ($lead) { // read only: pretend the lead just entered the stage
                $lead->stage = (string) $f['entry'];
                mycrms_render_trace(mycrms_trace_graph($graph, $lead), (string) $lead->name);
            }
        }
    }
    $edited = mycrms_funnel_edited($graph);
    if ($edited) {
        echo '<p class="card">This funnel was changed in the Automations editor. The steps below do not show those changes, and saving here replaces them. '
            . '<a href="' . esc_url(mycrms_url('automations/' . (int) $w->id)) . '">Open in the editor</a></p>';
    }
    echo mycrms_post_form('mycrms_save_funnel', 0, 'class="card form-grid"' . ($edited ? ' ' . mycrms_confirm_attrs('Replace editor changes', 'Saving replaces the steps changed in the Automations editor.', 'Replace') : ''))
        . '<input type="hidden" name="workflow_id" value="' . ($w ? (int) $w->id : 0) . '">';
    echo '<h2 class="full">' . ($w ? 'Edit steps' : 'New funnel') . '</h2><label>Name *<input name="name" required maxlength="190" value="' . esc_attr($w->name ?? '') . '"></label><label>Starts when lead enters';
    mycrms_stage_select('entry', mycrms_stages(), (string) ($f['entry'] ?? 'interested'), '', 'required'); echo '</label><label>Stops at goal stage';
    mycrms_stage_select('goal', mycrms_stages(), (string) ($graph['goal']['stage'] ?? 'site_visit_scheduled'), '', 'required'); echo '</label>';
    for ($i = 0; $i < MYCRMS_FUNNEL_STEPS; $i++) {
        $step = $f['steps'][$i] ?? [];
        echo '<details class="full more"' . ($step || $i === 0 ? ' open' : '') . '><summary>Step ' . ($i + 1) . '</summary><div class="form-grid">'
            . ($step ? '<input type="hidden" name="step[' . $i . '][key]" value="' . mycrms_funnel_step_key((array) $step, $i) . '">' : '')
            . '<label>Wait days<input type="number" min="0" max="365" name="step[' . $i . '][days]" value="' . (int) ($step['days'] ?? ($i ? 2 : 0)) . '"></label><label>Do';
        mycrms_select("step[$i][type]", mycrms_funnel_types(), (string) ($step['type'] ?? 'whatsapp'));
        echo '</label><label class="full">Email subject (email only)<input name="step[' . $i . '][subject]" value="' . esc_attr($step['subject'] ?? '') . '"></label>'
            . '<label class="full">Message or task title (blank = step not used)<textarea rows="3" maxlength="1000" name="step[' . $i . '][text]">' . esc_textarea($step['text'] ?? '') . '</textarea></label></div></details>';
    }
    echo '<div class="full form-actions"><button class="btn" type="submit">Save funnel</button></div></form>';
}
