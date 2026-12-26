<?php
/**
 * WhatsApp without paid messaging: the Free / Cloud API mode, the tap-to-send queue,
 * replies inside the 24 hour service window.
 * Only official channels are used: wa.me links and Meta's Cloud API.
 */
if (!defined('ABSPATH')) { exit; }

const MYCRMS_WA_REPLY_CAP = 1000; // free service messages per number per month

/** True only when the Owner has explicitly chosen the paid Cloud API. */
function mycrms_wa_paid(): bool { return (mycrms_settings()['whatsapp_mode'] ?? 'free') === 'api'; }

/** Templates a queued message may use. Property Share needs a property, so it is not offered. */
function mycrms_wa_queue_templates(): array { return ['welcome','follow_up','site_visit']; }

/* ---------------- Queue storage ---------------- */
add_action('init', function (): void {
    if (get_option('mycrm_wa_db') === '2') { return; }
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = mycrms_table('wa_queue');
    mycrms_dbdelta("CREATE TABLE $table (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, lead_id BIGINT UNSIGNED NOT NULL,
        template VARCHAR(20) NOT NULL DEFAULT 'follow_up', category VARCHAR(20) NOT NULL DEFAULT 'utility',
        status VARCHAR(12) NOT NULL DEFAULT 'pending', user_id BIGINT UNSIGNED DEFAULT 0,
        created_at DATETIME NOT NULL, opened_at DATETIME DEFAULT NULL, completed_at DATETIME DEFAULT NULL,
        body TEXT, campaign_id BIGINT UNSIGNED NOT NULL DEFAULT 0, ref VARCHAR(80) NOT NULL DEFAULT '',
        PRIMARY KEY  (id), KEY lead_status (lead_id, status), KEY status_created (status, created_at), KEY campaign_id (campaign_id), KEY ref (ref)) " . $wpdb->get_charset_collate() . ';');
    if ($wpdb->get_var("SHOW COLUMNS FROM $table LIKE 'ref'")) { update_option('mycrm_wa_db', '2'); }
}, 6);

/** Queue one message for a person to send. The same lead and template is never pending twice. */
function mycrms_wa_queue_add($lead, string $template, string $category, int $owner, string $body = '', int $campaign_id = 0, string $ref = ''): string {
    global $wpdb;
    // A written message (campaign or funnel step) is stored as template 'custom' and keeps its own text.
    if ($body !== '') { $template = 'custom'; }
    elseif (!in_array($template, mycrms_wa_queue_templates(), true)) { $template = 'follow_up'; }
    $table = mycrms_table('wa_queue');
    $lock = 'mycrm_waq_' . (int) $lead->id;
    $wpdb->query($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock));
    $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE lead_id=%d AND template=%s AND campaign_id=%d AND ref=%s AND status='pending'", $lead->id, $template, $campaign_id, $ref));
    $ok = $exists ? true : $wpdb->insert($table, ['lead_id'=>(int) $lead->id,'template'=>$template,
        'category'=>$category === 'marketing' ? 'marketing' : 'utility','user_id'=>$owner,'created_at'=>mycrms_now(),
        'body'=>$body,'campaign_id'=>$campaign_id,'ref'=>$ref]);
    $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
    if ($exists) { return 'Already in the WhatsApp Queue.'; }
    if (!$ok) { return 'Could not add to the WhatsApp Queue.'; }
    if ($campaign_id > 0) { return 'Added to the WhatsApp Queue (not sent yet).'; } // one summary notification per campaign instead
    mycrms_notify_user($owner, 'WhatsApp message ready to send', 'Open WhatsApp Queue and send it to ' . $lead->name . '.', (int) $lead->id);
    return 'Added to the WhatsApp Queue (not sent yet).';
}

/** Template for an automation step: the step's own choice, else one that fits the trigger. */
function mycrms_wa_step_template(array $config, $workflow): string {
    $chosen = sanitize_key((string) ($config['wa_template'] ?? ''));
    if (in_array($chosen, mycrms_wa_queue_templates(), true)) { return $chosen; }
    $trigger = (string) ($workflow->trigger_type ?? '');
    if ($trigger === 'lead_created') { return 'welcome'; }
    return str_starts_with($trigger, 'site_visit') ? 'site_visit' : 'follow_up';
}

/** WhatsApp link for this device: the app through wa.me, or WhatsApp Web when this browser chose it. */
function mycrms_wa_url(string $number, string $text): string {
    if (($_COOKIE['mycrm_wa_open'] ?? '') === 'web') {
        return 'https://web.whatsapp.com/send?phone=' . $number . '&text=' . rawurlencode($text);
    }
    return 'https://wa.me/' . $number . '?text=' . rawurlencode($text);
}

/** The per-device choice. A cookie, not user meta: the same person uses a phone and a computer. */
function mycrms_wa_open_choice(): void {
    $web = ($_COOKIE['mycrm_wa_open'] ?? '') === 'web';
    echo '<section class="card"><label>Open WhatsApp links in (this device only)<select id="wa-open">'
        . '<option value="app"' . selected($web, false, false) . '>WhatsApp app</option>'
        . '<option value="web"' . selected($web, true, false) . '>WhatsApp Web (computer)</option></select></label></section>';
    echo '<script>document.getElementById("wa-open").addEventListener("change",function(){'
        . 'document.cookie="mycrm_wa_open="+this.value+";path=/;max-age=31536000;SameSite=Lax"+(location.protocol==="https:"?";Secure":"");});</script>';
}

/** wa.me link carrying a queued row's own text, or '' to use the template link. */
function mycrms_wa_queue_custom_link($lead): string {
    global $wpdb;
    $id = (int) ($_GET['queue'] ?? 0);
    if ($id <= 0) { return ''; }
    $body = (string) $wpdb->get_var($wpdb->prepare('SELECT body FROM ' . mycrms_table('wa_queue') . " WHERE id=%d AND lead_id=%d AND template='custom'", $id, $lead->id));
    return $body === '' ? '' : mycrms_wa_url(mycrms_whatsapp_number((string) ($lead->whatsapp ?: $lead->phone)), $body);
}

/** A wa.me link was opened from the queue. Opening is not sending, so the row stays pending. */
function mycrms_wa_link_opened($lead): void {
    if (!isset($_GET['queue'])) { return; }
    if (mycrms_quiet_hours_delay() > 0) { mycrms_notice_redirect('whatsapp', 'Quiet hours: send between 9am and 8pm.', true); }
    global $wpdb;
    $id = (int) $_GET['queue'];
    $gone = 'That message is no longer waiting in the queue.';
    if ($id <= 0) { // a follow-up card
        $fid = (int) ($_GET['followup'] ?? 0);
        if ($fid > 0 && $wpdb->get_var($wpdb->prepare('SELECT status FROM ' . mycrms_table('followups') . ' WHERE id=%d AND lead_id=%d', $fid, $lead->id)) !== 'pending') {
            mycrms_notice_redirect('whatsapp', $gone, true);
        }
        return;
    }
    // An old tab must not reopen a message that was already sent, skipped or cancelled with its campaign.
    $row = $wpdb->get_row($wpdb->prepare('SELECT status, template FROM ' . mycrms_table('wa_queue') . ' WHERE id=%d AND lead_id=%d', $id, $lead->id));
    if (!$row || $row->status !== 'pending') { mycrms_notice_redirect('whatsapp', $gone, true); }
    if ($row->template === 'site_visit' && $lead->stage !== 'site_visit_scheduled') { mycrms_notice_redirect('whatsapp', 'That site visit is no longer scheduled.', true); }
    $wpdb->update(mycrms_table('wa_queue'), ['opened_at'=>mycrms_now()], ['id'=>$id,'lead_id'=>(int) $lead->id]);
}

/* ---------------- Queue actions ---------------- */
add_action('admin_post_mycrms_wa_queue', function (): void {
    mycrms_check_nonce('mycrms_wa_queue');
    global $wpdb;
    $do = mycrms_request_key($_POST, 'do', '') === 'sent' ? 'sent' : 'skipped';
    $followup_id = (int) ($_POST['followup_id'] ?? 0);
    if ($followup_id > 0) { mycrms_wa_skip_followup($followup_id); mycrms_redirect('whatsapp'); }
    if (!mycrms_wa_queue_finish((int) ($_POST['queue_id'] ?? 0), $do)) { mycrms_notice_redirect('whatsapp', 'That message is not available.', true); }
    mycrms_redirect('whatsapp');
});

/* ---------------- Shared by the web queue and the phone app (inc/phone.php) ---------------- */
/** Hides a follow-up from today's queue only; the task itself stays open. */
function mycrms_wa_skip_followup(int $followup_id): void {
    $skip = (array) get_user_meta(get_current_user_id(), 'mycrm_wa_skipped', true);
    $ids = ($skip['day'] ?? '') === current_time('Y-m-d') ? (array) $skip['ids'] : [];
    $ids[] = $followup_id;
    update_user_meta(get_current_user_id(), 'mycrm_wa_skipped', ['day'=>current_time('Y-m-d'),'ids'=>array_values(array_unique($ids))]);
}

/** Marks a queue row 'sent' or 'skipped'. False when it does not exist or this user may not edit its lead. */
function mycrms_wa_queue_finish(int $queue_id, string $do): bool {
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('wa_queue') . ' WHERE id=%d', $queue_id));
    $lead = $row ? mycrms_get_lead((int) $row->lead_id) : null;
    if (!$lead || !mycrms_can_edit_lead($lead)) { return false; }
    $done = $wpdb->update(mycrms_table('wa_queue'), ['status'=>$do,'user_id'=>get_current_user_id(),'completed_at'=>mycrms_now()],
        ['id'=>$row->id,'status'=>'pending']);
    if ($done && $do === 'sent') {
        $label = mycrms_whatsapp_templates()[$row->template]['label'] ?? 'Written message';
        mycrms_log_activity((int) $lead->id, 'whatsapp', 'WhatsApp marked as sent by user: ' . $label);
        if ($row->category === 'marketing') { mycrms_log_activity((int) $lead->id, 'automation_message', 'Automation WhatsApp (sent by hand)'); }
    }
    return true;
}

/** Completes a pending follow-up. The caller has already checked access. */
function mycrms_followup_finish($f): void {
    global $wpdb;
    $wpdb->update(mycrms_table('followups'), ['status'=>'done','completed_at'=>mycrms_now()], ['id'=>$f->id]);
    // Keep the lead's "next follow-up" in step: next pending one, or none (so it stops showing as overdue).
    mycrms_sync_next_followup((int) $f->lead_id);
    mycrms_log_activity((int) $f->lead_id, 'followup', 'Follow-up completed: ' . $f->title);
}

/** A message sent from a follow-up card. The lead then gets no second follow-up card today. */
function mycrms_wa_followup_sent(int $lead_id): void {
    mycrms_log_activity($lead_id, 'whatsapp', 'WhatsApp marked as sent by user: Follow-up');
}
// The card's "I sent it" button posts to the normal follow-up handler; this runs just before it.
add_action('admin_post_mycrms_complete_followup', function (): void {
    global $wpdb;
    if (empty($_POST['wa_sent']) || !wp_verify_nonce(mycrms_request_text($_POST, '_wpnonce'), 'mycrms_complete_followup')) { return; }
    $f = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('followups') . " WHERE id=%d AND status='pending'", (int) ($_POST['followup_id'] ?? 0)));
    $lead = $f ? mycrms_get_lead((int) $f->lead_id) : null;
    if ($lead && mycrms_can_edit_lead($lead)) { mycrms_wa_followup_sent((int) $lead->id); }
}, 5);

/** The text one queue item will send. */
function mycrms_wa_item_text(array $item): string {
    return ($item['body'] ?? '') !== '' ? $item['body'] : mycrms_render_whatsapp_template($item['template'], $item['lead']);
}

/* ---------------- Queue page ---------------- */
function mycrms_wa_queue_form(string $do, string $label, string $class, string $field, int $id): string {
    return '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="inline-form">'
        . '<input type="hidden" name="action" value="mycrms_wa_queue"><input type="hidden" name="do" value="' . esc_attr($do) . '">'
        . '<input type="hidden" name="' . esc_attr($field) . '" value="' . $id . '">' . wp_nonce_field('mycrms_wa_queue', '_wpnonce', true, false)
        . '<button class="btn ' . esc_attr($class) . '" type="submit">' . esc_html($label) . '</button></form>';
}

/** One card: who, why, the exact prefilled text, Send, then Done / Skip. */
function mycrms_wa_queue_card(array $item, bool $quiet): void {
    $lead = $item['lead'];
    echo '<article class="card wa-item"><header><a href="' . esc_url(mycrms_url('leads/' . $lead->id)) . '"><strong>' . esc_html(mycrms_person_name($lead->name)) . '</strong></a>'
        . '<span class="badge">' . esc_html(mycrms_whatsapp_templates()[$item['template']]['label'] ?? 'Message') . '</span>'
        . '<small class="muted">' . esc_html($item['why']) . '</small></header>';
    $text = mycrms_wa_item_text($item);
    echo '<p class="wa-text" data-pv-text="' . esc_attr($text) . '">' . nl2br(esc_html($text)) . '</p><div class="wa-actions">';
    if ($quiet) {
        echo '<button class="btn btn-wa" type="button" disabled>Send after 9am</button>';
    } else {
        $link = add_query_arg(['queue'=>(int) $item['queue_id'], 'followup'=>(int) $item['followup_id']], mycrms_whatsapp_link($lead, $item['template'], 0, $text));
        echo '<a class="btn btn-wa" data-wa-send target="_blank" rel="noopener" href="' . esc_url($link) . '">Send on WhatsApp</a>';
    }
    if ($item['queue_id']) {
        echo mycrms_wa_queue_form('sent', 'I sent it — Done', '', 'queue_id', $item['queue_id'])
            . mycrms_wa_queue_form('skipped', 'Skip', 'btn-ghost', 'queue_id', $item['queue_id']);
    } else { // a follow-up task: Done goes through the normal follow-up handler
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="inline-form">'
            . '<input type="hidden" name="action" value="mycrms_complete_followup"><input type="hidden" name="followup_id" value="' . (int) $item['followup_id'] . '"><input type="hidden" name="wa_sent" value="1">'
            . wp_nonce_field('mycrms_complete_followup', '_wpnonce', true, false) . '<button class="btn" type="submit">I sent it — Done</button></form>'
            . mycrms_wa_queue_form('skipped', 'Skip today', 'btn-ghost', 'followup_id', $item['followup_id']);
    }
    echo '</div><p class="wa-hint muted" hidden>WhatsApp opened. Press Send there, then come back and press Done.</p></article>';
}

/** What the current user may send now: [items, blocked (no consent)]. Scope, opt-out, consent and closed-stage rules live here. */
function mycrms_wa_queue_items(): array {
    global $wpdb;
    [$scope, $args] = mycrms_scope_where('l');
    $queue = mycrms_table('wa_queue'); $leads = mycrms_table('leads'); $fups = mycrms_table('followups');
    $open = ' AND l.stage NOT IN (' . mycrms_sql_stages(mycrms_closed_stages()) . ') AND l.archived=0';
    $today = current_time('Y-m-d');
    $run = static fn(string $sql, array $a) => $wpdb->get_results($a ? $wpdb->prepare($sql, $a) : $sql) ?: [];
    $items = []; $blocked = []; $seen = [];

    $ok = " AND l.whatsapp_consent_status='opted_in'"; // filter before LIMIT, or unsendable rows fill the window
    // A visit reminder waits only while the visit is still booked: not after it is done or cancelled.
    $visit = static fn(string $a): string => "NOT ($a.template='site_visit' AND l.stage<>'site_visit_scheduled')";
    $rows = $run("SELECT q.id qid, q.template, q.body qbody, q.campaign_id qcamp, q.created_at qat, l.* FROM $queue q JOIN $leads l ON l.id=q.lead_id WHERE $scope AND q.status='pending'"
        . $open . $ok . ' AND ' . $visit('q') . ' ORDER BY q.created_at, q.id LIMIT 200', $args);
    foreach ($rows as $r) {
        $seen[(int) $r->id] = true;
        if (mycrms_is_opted_out($r)) { continue; }
        if (!mycrms_can_whatsapp($r)) { $blocked[(int) $r->id] = $r; continue; }
        $items[] = ['lead'=>$r,'template'=>$r->template,'body'=>(string) $r->qbody,'queue_id'=>(int) $r->qid,'followup_id'=>0,'why'=>((int) $r->qcamp ? 'From a campaign' : 'From automation') . ' · ' . mycrms_dt($r->qat)];
    }

    $skip = (array) get_user_meta(get_current_user_id(), 'mycrm_wa_skipped', true);
    $skipped = ($skip['day'] ?? '') === $today ? array_map('intval', (array) $skip['ids']) : [];
    $not_skipped = $skipped ? ' AND f.id NOT IN (' . implode(',', $skipped) . ')' : '';
    // A lead with a queue card, or already messaged from the queue today, gets no follow-up card.
    // A follow-up message skipped today, or one sent from a follow-up card, is not offered again either.
    $no_card = " AND NOT EXISTS (SELECT 1 FROM $queue x WHERE x.lead_id=l.id AND ((x.status='pending' AND " . $visit('x') . ") OR (x.status='sent' AND x.completed_at>=%s)"
        . " OR (x.status='skipped' AND x.template='follow_up' AND x.completed_at>=%s)))"
        . ' AND NOT EXISTS (SELECT 1 FROM ' . mycrms_table('activities') . " s WHERE s.lead_id=l.id AND s.type='whatsapp' AND s.title LIKE %s AND s.created_at>=%s)";
    $rows = $run("SELECT f.id fid, f.title ftitle, f.due_at, l.* FROM $fups f JOIN $leads l ON l.id=f.lead_id WHERE $scope AND f.status='pending' AND f.due_at<=%s"
        . $open . $ok . $not_skipped . $no_card . ' ORDER BY f.due_at LIMIT 200',
        array_merge($args, [mycrms_now(), $today . ' 00:00:00', $today . ' 00:00:00', $wpdb->esc_like('WhatsApp marked as sent') . '%', $today . ' 00:00:00']));
    foreach ($rows as $r) {
        if (isset($seen[(int) $r->id]) || mycrms_is_opted_out($r)) { continue; }
        $seen[(int) $r->id] = true; // one card per lead
        if (!mycrms_can_whatsapp($r)) { $blocked[(int) $r->id] = $r; continue; }
        $items[] = ['lead'=>$r,'template'=>'follow_up','queue_id'=>0,'followup_id'=>(int) $r->fid,'why'=>$r->ftitle . ' · due ' . mycrms_dt($r->due_at)];
    }

    // Leads that have something to send but no consent recorded: listed so consent can be asked for.
    $rows = $run("SELECT l.* FROM $leads l WHERE $scope" . $open . " AND COALESCE(l.whatsapp_consent_status,'unknown') NOT IN ('opted_in','opted_out')"
        . " AND (EXISTS (SELECT 1 FROM $queue x WHERE x.lead_id=l.id AND x.status='pending' AND " . $visit('x') . ")"
        . " OR EXISTS (SELECT 1 FROM $fups f WHERE f.lead_id=l.id AND f.status='pending' AND f.due_at<=%s)) ORDER BY l.id DESC LIMIT 200", array_merge($args, [mycrms_now()]));
    foreach ($rows as $r) { if (!mycrms_is_opted_out($r)) { $blocked[(int) $r->id] = $r; } }

    return [$items, $blocked];
}

function mycrms_page_wa_queue(): void {
    global $wpdb;
    [$scope, $args] = mycrms_scope_where('l');
    $queue = mycrms_table('wa_queue'); $leads = mycrms_table('leads'); $fups = mycrms_table('followups');
    $today = current_time('Y-m-d');
    [$items, $blocked] = mycrms_wa_queue_items();
    $count = static function (string $sql) use ($wpdb, $args, $today): int {
        return (int) $wpdb->get_var($wpdb->prepare($sql, array_merge($args, [$today . ' 00:00:00'])));
    };
    $done = $count("SELECT COUNT(*) FROM $queue q JOIN $leads l ON l.id=q.lead_id WHERE $scope AND q.status='sent' AND q.completed_at>=%s")
        + $count("SELECT COUNT(*) FROM $fups f JOIN $leads l ON l.id=f.lead_id WHERE $scope AND f.status='done' AND f.completed_at>=%s");
    $left = count($items);
    $quiet = mycrms_quiet_hours_delay() > 0;

    echo '<div class="page-head"><div><h1>WhatsApp Queue</h1><p class="subtitle">Free: each message is sent by you, from your own WhatsApp.</p></div></div>';
    echo '<section class="card wa-progress"><strong>' . (int) $done . ' done today · ' . (int) $left . ' left</strong>'
        . '<progress max="' . (int) max(1, $done + $left) . '" value="' . (int) $done . '"></progress></section>';
    mycrms_wa_open_choice();
    if ($quiet) { echo '<p class="card">Quiet hours (8pm to 9am). Sending from the queue resumes at 9am.</p>'; }
    if (!$items) {
        echo '<section class="card">';
        mycrms_empty_state('message', 'Nothing to send', 'Automation messages and due follow-ups appear here.', 'View Follow-Ups', 'follow-ups');
        echo '</section>';
    }
    echo '<div class="wa-list">';
    foreach ($items as $item) { mycrms_wa_queue_card($item, $quiet); }
    echo '</div>';
    if ($blocked) {
        echo '<details class="card"><summary>' . count($blocked) . ' waiting for WhatsApp consent</summary><ul>';
        foreach ($blocked as $lead) { echo '<li><a href="' . esc_url(mycrms_url('leads/' . $lead->id)) . '">' . esc_html($lead->name) . '</a></li>'; }
        echo '</ul><p class="muted">Ask the customer first, then set WhatsApp Consent on the lead.</p></details>';
    }
    // After Send, point at Done so many messages can be worked through quickly. The next card moves to the top on reload.
    echo '<script>document.querySelectorAll("[data-wa-send]").forEach(function(a){a.addEventListener("click",function(){'
        . 'var c=a.closest(".wa-item");c.classList.add("is-opened");c.querySelector(".wa-hint").hidden=false;});});</script>';
}

/* ---------------- Replies inside the 24 hour window (Cloud API) ---------------- */
/** Seconds left to reply free-form, from the last inbound message the webhook stored. 0 = closed. */
function mycrms_wa_window_left(int $lead_id): int {
    global $wpdb;
    $last = $wpdb->get_var($wpdb->prepare('SELECT MAX(created_at) FROM ' . mycrms_table('activities')
        . " WHERE lead_id=%d AND type='whatsapp' AND title='WhatsApp message received'", $lead_id));
    return $last ? max(0, strtotime($last) + DAY_IN_SECONDS - current_time('timestamp')) : 0;
}
/** Replies this CRM has sent this month. Messages sent by other tools on the same number are not known. */
function mycrms_wa_reply_count(): int {
    wp_cache_delete('mycrm_wa_replies', 'options');
    $c = (array) get_option('mycrm_wa_replies', []);
    return ($c['month'] ?? '') === current_time('Y-m') ? (int) $c['n'] : 0;
}
/** Adds $by to the month counter under a lock. In Free mode it refuses to pass the cap; with $strict (automatic replies) in every mode. */
function mycrms_wa_reply_reserve(int $by, bool $strict = false): bool {
    global $wpdb;
    if (!(int) $wpdb->get_var("SELECT GET_LOCK('mycrm_wa_cap', 5)")) { return false; }
    $n = mycrms_wa_reply_count() + $by;
    $ok = $by < 0 || (!$strict && mycrms_wa_paid()) || $n <= MYCRMS_WA_REPLY_CAP;
    if ($ok) { update_option('mycrm_wa_replies', ['month'=>current_time('Y-m'),'n'=>max(0, $n)], false); }
    $wpdb->query("SELECT RELEASE_LOCK('mycrm_wa_cap')");
    return $ok;
}

function mycrms_wa_render_reply($lead): void {
    if (!mycrms_whatsapp_connected() || mycrms_is_caller() || !mycrms_can_whatsapp($lead)) { return; }
    $left = mycrms_wa_window_left((int) $lead->id);
    if ($left <= 0) { echo '<p class="muted">Free reply closed: this customer has not messaged in the last 24 hours.</p>'; return; }
    $used = mycrms_wa_reply_count();
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="mycrms_wa_reply">'
        . '<input type="hidden" name="lead_id" value="' . (int) $lead->id . '">' . wp_nonce_field('mycrms_wa_reply', '_wpnonce', true, false)
        . '<label>Reply (window closes in ' . esc_html(human_time_diff(0, $left)) . ')<textarea name="message" rows="3" maxlength="1000" required></textarea></label>'
        . '<button class="btn btn-wa" type="submit">Send reply</button>'
        . '<p class="muted">' . (int) $used . ' of ' . (int) MYCRMS_WA_REPLY_CAP . ' free replies used this month.</p></form>';
}

add_action('admin_post_mycrms_wa_reply', function (): void {
    mycrms_check_nonce('mycrms_wa_reply');
    $lead = mycrms_get_lead((int) ($_POST['lead_id'] ?? 0));
    if (!$lead || !mycrms_can_edit_lead($lead)) { wp_die('Cannot edit that lead.'); }
    $to = 'leads/' . $lead->id;
    if (mycrms_is_caller()) { mycrms_notice_redirect($to, 'Caller profile can use WhatsApp Click-to-Chat only.', true); }
    if (!mycrms_can_whatsapp($lead)) { mycrms_notice_redirect($to, 'This lead has not opted in to WhatsApp messages.', true); }
    if (!mycrms_whatsapp_connected()) { mycrms_notice_redirect($to, 'WhatsApp Business API is not connected.', true); }
    if (mycrms_wa_window_left((int) $lead->id) <= 0) { mycrms_notice_redirect($to, 'The 24 hour reply window is closed. Nothing was sent.', true); }
    $text = mb_substr(sanitize_textarea_field(wp_unslash($_POST['message'] ?? '')), 0, 1000); // mb_: keep Hindi and emoji whole
    if ($text === '') { mycrms_notice_redirect($to, 'Write a message first.', true); }
    if (!mycrms_wa_reply_reserve(1)) { mycrms_notice_redirect($to, 'Monthly free reply limit reached. Nothing was sent. Use the WhatsApp button instead.', true); }
    $result = mycrms_whatsapp_api_request('POST', mycrms_settings()['whatsapp_phone_number_id'] . '/messages', [
        'messaging_product'=>'whatsapp',
        'to'=>mycrms_whatsapp_number((string) ($lead->whatsapp ?: $lead->phone)),
        'type'=>'text','text'=>['body'=>$text],
    ]);
    if (!$result['ok']) {
        if (isset($result['code'])) { mycrms_wa_reply_reserve(-1); } // Meta rejected it; after a timeout keep it counted
        mycrms_log_activity((int) $lead->id, 'whatsapp', 'WhatsApp API reply failed', $result['message']);
        mycrms_notice_redirect($to, 'WhatsApp reply failed: ' . $result['message'], true);
    }
    mycrms_log_activity((int) $lead->id, 'whatsapp', 'WhatsApp API reply sent', $text);
    mycrms_audit('whatsapp_api_reply', 'lead', (int) $lead->id);
    mycrms_notice_redirect($to, 'Reply accepted by WhatsApp.');
});

/* ---------------- Failed paid sends ---------------- */
/** Tells the Owner when an automatic template send fails. A manual send already shows the error on screen. */
add_action('http_api_debug', function ($response, $context, $class, $args, $url): void {
    if (!str_starts_with((string) $url, 'https://graph.facebook.com/') || !str_ends_with((string) $url, '/messages')) { return; }
    if ((json_decode((string) ($args['body'] ?? ''), true)['type'] ?? '') !== 'template') { return; }
    if (doing_action('admin_post_mycrms_whatsapp_api_send')) { return; }
    if (is_wp_error($response)) {
        $why = 'Could not reach Meta.';
    } else {
        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code >= 200 && $code < 300) { return; }
        $data = json_decode((string) wp_remote_retrieve_body($response), true);
        // A missing translation is retried in the default language straight after: no alert for that try.
        $sent_in = (string) (json_decode((string) ($args['body'] ?? ''), true)['template']['language']['code'] ?? '');
        if ((int) ($data['error']['code'] ?? 0) === 132001 && $sent_in !== (string) mycrms_settings()['whatsapp_template_language']) { return; }
        $why = sanitize_text_field((string) ($data['error']['message'] ?? 'Meta rejected the request.'));
    }
    $key = 'mycrm_wa_fail_' . md5($why); // one alert per reason per hour, so a bad token does not flood the bell
    if (get_transient($key)) { return; }
    set_transient($key, 1, HOUR_IN_SECONDS);
    foreach (get_users(['role__in'=>['crm_owner','administrator']]) as $u) {
        if (get_user_meta($u->ID, 'mycrm_active', true) === '0') { continue; }
        mycrms_notify_user((int) $u->ID, 'WhatsApp automatic send failed', $why . ' Check the lead timelines and WhatsApp settings.');
    }
}, 10, 5);
