<?php
/**
 * Speed-to-lead (first response, untouched leads, SLA escalation), bulk actions on the
 * leads list, the daily owner summary and automation failure alerts.
 * "First response" means the first call logged, or the first WhatsApp / email action a person took.
 */
if (!defined('ABSPATH')) { exit; }

/* ---------------- Settings ---------------- */
function mycrms_speed_settings(): array {
    $s = get_option('mycrm_speed', []);
    $s = is_array($s) ? $s : [];
    return ['minutes'=>max(1, (int) ($s['minutes'] ?? 30)), 'escalate'=>(int) ($s['escalate'] ?? 1)];
}
add_action('admin_post_mycrms_save_sla', function (): void {
    mycrms_check_nonce('mycrms_save_sla');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager can change the response time target.'); }
    update_option('mycrm_speed', [
        'minutes'=>max(1, min(10080, (int) ($_POST['minutes'] ?? 30))),
        'escalate'=>empty($_POST['escalate']) ? 0 : 1,
    ], false);
    mycrms_notice_redirect('untouched', 'Response time target saved.');
});

/* ---------------- First response ---------------- */
/** Timeline rows that count as a person contacting the lead. %% survives $wpdb->prepare(). */
function mycrms_speed_contact_where(string $a): string {
    return "$a.user_id>0 AND $a.type IN ('call','whatsapp','email') AND $a.title NOT LIKE '%%failed%%'"
        . " AND $a.title NOT LIKE '%%received%%' AND $a.title NOT LIKE 'Automation%%'"
        . " AND $a.title<>'Call from phone app: incoming, 0 sec'"; // a missed call from the lead is not a response
}
/** Call rows that count as contact: all but a missed incoming call synced by the phone. */
function mycrms_speed_call_where(string $c): string {
    return "NOT ($c.provider<>'manual' AND $c.direction='incoming' AND $c.duration_seconds=0)";
}
/** SQL expression: first response time of the lead aliased l, or NULL.
 *  FORCE INDEX: with stale table statistics (after a bulk import) MySQL picks type_created and takes seconds. */
function mycrms_speed_first_sql(): string {
    $calls = '(SELECT MIN(c.called_at) FROM ' . mycrms_table('calls') . ' c FORCE INDEX (lead_id) WHERE c.lead_id=l.id AND ' . mycrms_speed_call_where('c') . ')';
    $acts = '(SELECT MIN(a.created_at) FROM ' . mycrms_table('activities') . ' a FORCE INDEX (lead_id) WHERE a.lead_id=l.id AND ' . mycrms_speed_contact_where('a') . ')';
    return "NULLIF(LEAST(COALESCE($calls,'9999-12-31 00:00:00'),COALESCE($acts,'9999-12-31 00:00:00')),'9999-12-31 00:00:00')";
}
function mycrms_speed_minutes(string $from, string $to): int {
    return max(0, (int) round((strtotime($to) - strtotime($from)) / 60));
}
function mycrms_speed_duration(int $minutes): string {
    if ($minutes < 60) { return $minutes . ' min'; }
    if ($minutes < 1440) { return intdiv($minutes, 60) . ' h ' . ($minutes % 60) . ' min'; }
    return intdiv($minutes, 1440) . ' d ' . intdiv($minutes % 1440, 60) . ' h';
}
function mycrms_speed_first_response_label($lead): string {
    global $wpdb;
    $first = $wpdb->get_var($wpdb->prepare('SELECT ' . mycrms_speed_first_sql() . ' FROM ' . mycrms_table('leads') . ' l WHERE l.id=%d', $lead->id));
    return $first ? mycrms_speed_duration(mycrms_speed_minutes((string) $lead->created_at, (string) $first)) : 'Not yet';
}

/* ---------------- Untouched leads ---------------- */
/** Open leads in New/Assigned that nobody has called or messaged, older than the target. */
function mycrms_speed_untouched(string $scope, array $args, int $limit = 200, string $since = ''): array {
    global $wpdb;
    $cut = date('Y-m-d H:i:s', current_time('timestamp') - mycrms_speed_settings()['minutes'] * MINUTE_IN_SECONDS);
    $sql = 'SELECT l.* FROM ' . mycrms_table('leads') . " l WHERE $scope AND l.archived=0 AND l.stage IN (" . mycrms_sql_stages(mycrms_fresh_stages()) . ') AND l.created_at<=%s'
        . ' AND NOT EXISTS (SELECT 1 FROM ' . mycrms_table('calls') . ' c FORCE INDEX (lead_id) WHERE c.lead_id=l.id AND ' . mycrms_speed_call_where('c') . ')'
        . ' AND NOT EXISTS (SELECT 1 FROM ' . mycrms_table('activities') . ' a FORCE INDEX (lead_id) WHERE a.lead_id=l.id AND ' . mycrms_speed_contact_where('a') . ')';
    $args[] = $cut;
    if ($since !== '') {
        // Escalation only: recent leads that were not escalated before, so an old import never floods managers.
        $sql .= ' AND l.created_at>=%s AND NOT EXISTS (SELECT 1 FROM ' . mycrms_table('activities') . " e WHERE e.lead_id=l.id AND e.type='sla_escalation')";
        $args[] = $since;
    }
    $args[] = $limit;
    return $wpdb->get_results($wpdb->prepare($sql . ' ORDER BY l.created_at DESC LIMIT %d', $args)) ?: [];
}

/** Owners, Managers who may see the lead, and the lead's Team Leader. */
function mycrms_speed_managers($lead): array {
    $out = [];
    foreach (get_users(['role__in'=>['crm_owner','crm_manager','crm_team_leader','administrator']]) as $u) {
        $uid = (int) $u->ID;
        if (get_user_meta($uid, 'mycrm_active', true) === '0') { continue; }
        $level = mycrms_user_level($uid);
        if ($level === 3 && (int) $lead->team_id !== mycrms_team_id($uid)) { continue; }
        if ($level === 3 && (int) $lead->team_id <= 0) { continue; }
        $narrow = mycrms_access_scope($uid);
        if ($narrow !== null && !mycrms_access_scope_allows($narrow, $lead, $uid)) { continue; }
        $out[] = $uid;
    }
    return $out;
}
add_action('mycrms_automation_tick', function (): void {
    global $wpdb;
    $s = mycrms_speed_settings();
    if (!$s['escalate']) { return; }
    $since = date('Y-m-d H:i:s', current_time('timestamp') - DAY_IN_SECONDS);
    foreach (mycrms_speed_untouched('1=1', [], 20, $since) as $lead) {
        // Written directly: mycrms_log_activity() would mark the lead as recently worked on.
        $wpdb->insert(mycrms_table('activities'), ['lead_id'=>(int) $lead->id,'user_id'=>0,'type'=>'sla_escalation',
            'title'=>'Response time target missed','description'=>'No call or message within ' . $s['minutes'] . ' minutes.','created_at'=>mycrms_now()]);
        foreach (mycrms_speed_managers($lead) as $uid) {
            mycrms_notify_user($uid, 'Untouched lead: ' . $lead->name, 'Not contacted within ' . $s['minutes'] . ' minutes. Owner: '
                . mycrms_user_name((int) $lead->assigned_to) . '.', (int) $lead->id);
        }
    }
});

function mycrms_page_untouched(): void {
    [$scope, $args] = mycrms_scope_where('l');
    $s = mycrms_speed_settings();
    $rows = mycrms_speed_untouched($scope, $args);
    echo '<div class="page-head"><div><h1>Untouched Leads</h1><p class="subtitle">New or assigned leads with no call or message after '
        . (int) $s['minutes'] . ' minutes.</p></div></div>';
    if (mycrms_level() <= 2) {
        echo mycrms_post_form('mycrms_save_sla', 0, 'class="card form-grid"')
            . '<label>Response target (minutes)<input type="number" name="minutes" min="1" max="10080" required value="' . (int) $s['minutes'] . '"></label>'
            . '<label class="check"><input type="checkbox" name="escalate" value="1"' . checked($s['escalate'], 1, false) . '> Notify managers when a new lead misses it</label>'
            . '<button class="btn" type="submit">Save</button></form>';
    }
    echo '<section class="card">';
    if (!$rows) { mycrms_empty_state('leads', 'No untouched leads', 'Every new lead has been contacted or is still inside the target.'); echo '</section>'; return; }
    echo '<div class="table-wrap"><table class="table"><thead><tr><th>Lead</th><th>Source</th><th>Assigned</th><th>Waiting</th><th>Action</th></tr></thead><tbody>';
    foreach ($rows as $l) {
        echo '<tr><td><a href="' . esc_url(mycrms_url('leads/' . $l->id)) . '"><strong>' . esc_html($l->name) . '</strong></a><small>' . esc_html($l->phone) . '</small></td>'
            . '<td>' . esc_html(mycrms_sources()[$l->source] ?? $l->source) . '</td><td>' . esc_html(mycrms_user_display((int) $l->assigned_to)) . '</td>'
            . '<td class="danger">' . esc_html(mycrms_speed_duration(mycrms_speed_minutes((string) $l->created_at, mycrms_now()))) . '</td>'
            . '<td><a class="btn btn-small" href="' . esc_url(mycrms_url('leads/' . $l->id)) . '">Open</a></td></tr>';
    }
    echo '</tbody></table></div></section>';
}

/** Reports page: first response per user for the leads in the current filter. */
function mycrms_speed_report_card(string $where_sql, array $args): void {
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare('SELECT l.assigned_to, l.created_at, ' . mycrms_speed_first_sql() . ' first_at FROM '
        . '(SELECT * FROM ' . mycrms_table('leads') . " WHERE $where_sql ORDER BY id DESC LIMIT 5000) l", $args)) ?: [];
    $target = mycrms_speed_settings()['minutes'];
    $by = [];
    foreach ($rows as $r) {
        $u = (int) $r->assigned_to;
        $by[$u] = $by[$u] ?? ['n'=>0,'done'=>0,'sum'=>0,'ok'=>0];
        $by[$u]['n']++;
        if (!$r->first_at) { continue; }
        $m = mycrms_speed_minutes((string) $r->created_at, (string) $r->first_at);
        $by[$u]['done']++; $by[$u]['sum'] += $m; $by[$u]['ok'] += $m <= $target ? 1 : 0;
    }
    echo '<section class="card"><h2>Speed to Lead</h2><p class="muted">Time from lead creation to the first call or message, by current lead owner. Target: '
        . (int) $target . ' minutes. Imported or back-dated leads can skew this.</p>';
    if (!$by) { echo '<p class="muted">No data.</p></section>'; return; }
    echo '<div class="table-wrap"><table class="table"><thead><tr><th>User</th><th>Leads</th><th>Contacted</th><th>Average first response</th><th>Within target</th></tr></thead><tbody>';
    foreach ($by as $u => $d) {
        echo '<tr><td>' . esc_html(mycrms_user_display($u)) . '</td><td>' . (int) $d['n'] . '</td><td>' . (int) $d['done'] . '</td><td>'
            . esc_html($d['done'] ? mycrms_speed_duration((int) round($d['sum'] / $d['done'])) : '—') . '</td><td>'
            . (int) round($d['ok'] * 100 / $d['n']) . '%</td></tr>';
    }
    echo '</tbody></table></div></section>';
}

/* ---------------- Daily owner summary ---------------- */
function mycrms_speed_daily_summary(string $day): string {
    global $wpdb;
    $leads = mycrms_table('leads'); $f = mycrms_table('followups');
    $count = static fn(string $sql) => (int) $wpdb->get_var($wpdb->prepare($sql, $day));
    $out = "Daily Report — $day\n\nNew leads: " . $count("SELECT COUNT(*) FROM $leads WHERE DATE(created_at)=%s") . "\n";
    foreach ($wpdb->get_results($wpdb->prepare("SELECT source, COUNT(*) c FROM $leads WHERE DATE(created_at)=%s GROUP BY source ORDER BY c DESC", $day)) as $r) {
        $out .= '  - ' . (mycrms_sources()[$r->source] ?? $r->source) . ': ' . (int) $r->c . "\n";
    }
    // Same rule as targets: matched to a lead, and not a missed incoming call.
    $calls = $wpdb->get_results($wpdb->prepare('SELECT c.user_id, COUNT(*) c FROM ' . mycrms_table('calls') . ' c WHERE DATE(c.called_at)=%s AND c.lead_id>0 AND '
        . mycrms_speed_call_where('c') . ' GROUP BY c.user_id ORDER BY COUNT(*) DESC', $day));
    $out .= 'Calls logged: ' . array_sum(array_map(static fn($r) => (int) $r->c, $calls)) . "\n";
    foreach ($calls as $r) { $out .= '  - ' . mycrms_user_name((int) $r->user_id) . ': ' . (int) $r->c . "\n"; }
    $overdue = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $f f JOIN $leads l ON l.id=f.lead_id WHERE f.status='pending' AND f.due_at<%s"
        . " AND f.title NOT LIKE 'Site visit%%' AND l.archived=0 AND l.stage NOT IN (" . mycrms_sql_stages(mycrms_closed_stages()) . ')', mycrms_now())); // as the Dashboard counts it
    $won_in = mycrms_sql_stages(mycrms_won_stages());
    return $out . 'Follow-Ups done: ' . $count("SELECT COUNT(*) FROM $f WHERE status='done' AND DATE(completed_at)=%s") . "\n"
        . 'Follow-Ups overdue now: ' . $overdue . "\n"
        . 'Site visits done: ' . $count("SELECT COUNT(*) FROM $leads WHERE DATE(site_visit_done_at)=%s") . "\n"
        . 'Site visits dated that day: ' . $count("SELECT COUNT(*) FROM $leads WHERE DATE(site_visit_at)=%s") . "\n"
        . 'Bookings: ' . $count("SELECT COUNT(*) FROM $leads WHERE stage IN ($won_in) AND DATE(booked_at)=%s") . "\n"
        . 'Booked (total): ' . (int) $wpdb->get_var("SELECT COUNT(*) FROM $leads WHERE stage IN ($won_in)") . "\n"
        . 'Rejected (total): ' . (int) $wpdb->get_var("SELECT COUNT(*) FROM $leads WHERE stage IN (" . mycrms_sql_stages(mycrms_rejected_stages()) . ")") . "\n\n"
        . 'CRM: ' . mycrms_url();
}
/** Owner/Manager: open WhatsApp with today's numbers filled in. The person presses Send. */
function mycrms_speed_summary_button(): string {
    // The summary is company-wide, so a narrowed Manager does not get it.
    if (mycrms_level() > 2 || mycrms_access_scope() !== null || mycrms_cap_denied('whatsapp')) { return ''; }
    $phone = (string) get_user_meta(get_current_user_id(), 'mycrm_phone', true);
    $url = 'https://wa.me/' . ($phone !== '' ? mycrms_whatsapp_number($phone) : '') . '?text=' . rawurlencode(mycrms_speed_daily_summary(current_time('Y-m-d')));
    return ' <a class="btn btn-wa" target="_blank" rel="noopener" href="' . esc_url($url) . '">Today\'s summary to my WhatsApp</a>';
}

/* ---------------- Automation failure alert ---------------- */
function mycrms_speed_run_failed(int $lead_id, $workflow, string $why): void {
    foreach (get_users(['role__in'=>['crm_owner','administrator']]) as $u) {
        if (get_user_meta($u->ID, 'mycrm_active', true) === '0') { continue; }
        mycrms_notify_user((int) $u->ID, 'Automation failed: ' . $workflow->name, $why, $lead_id);
    }
}

/* ---------------- Bulk actions on the leads list ---------------- */
function mycrms_speed_can(string $op): bool {
    $level = mycrms_level();
    if ($level < 1 || $level > 4) { return false; }
    switch ($op) {
        case 'assign': return $level <= 3 && !mycrms_cap_denied('bulk_assign');
        case 'export': return !mycrms_is_caller() && !mycrms_cap_denied('export');
        case 'queue': return !mycrms_cap_denied('whatsapp') && !mycrms_module_denied('whatsapp');
        case 'delete': return $level <= 2 && !mycrms_cap_denied('delete');
        case 'stage': case 'tag': return true;
    }
    return false;
}
/** Controls inside the existing bulk bar. */
function mycrms_speed_bulk_controls(string $export_all_url = ''): void {
    if (mycrms_speed_can('assign')) {
        $opts = []; foreach (mycrms_assignable_users() as $u) { $opts[$u->ID] = $u->display_name . ' (' . mycrms_designation_label($u->ID) . ')'; }
        mycrms_select('assign_to', $opts, '', 'Assign to…', 'aria-label="Assign to"');
        echo '<button class="btn" type="submit" name="bulk_op" value="assign" id="bulk-assign-button" disabled>Bulk Assign</button>';
    }
    $stages = array_filter(mycrms_stages(), static fn($k) => mycrms_can_use_stage($k) && !mycrms_is_won_stage($k) && $k !== 'site_visit_done', ARRAY_FILTER_USE_KEY);
    echo '<details class="more"><summary>More actions</summary><div class="bulk-actions">';
    echo '<div class="bulk-row"><label>Stage'; mycrms_stage_select('bulk_stage', $stages, '', 'Choose stage…'); echo '</label>';
    echo '<label>Rejection reason'; mycrms_select('bulk_reason', mycrms_rejection_reasons(), '', 'Only for Rejected'); echo '</label>';
    echo '<label>Follow-up or visit date<input type="datetime-local" name="bulk_when"></label>'
        . '<button class="btn btn-ghost" type="submit" name="bulk_op" value="stage" data-confirm="Change the stage of the selected leads? Stage rules apply to each lead." data-confirm-title="Change stage" data-confirm-ok="Change stage">Change stage</button></div>';
    echo '<p class="muted">Booked and Site Visit Done are not listed: they need details for each lead, so set them on the lead page.</p>';
    echo '<div class="bulk-row"><label>Tag<input name="bulk_tag" maxlength="80"></label><button class="btn btn-ghost" type="submit" name="bulk_op" value="tag">Add tag</button></div>';
    if (mycrms_speed_can('queue')) {
        $t = []; foreach (mycrms_wa_queue_templates() as $k) { $t[$k] = mycrms_whatsapp_templates()[$k]['label']; }
        echo '<div class="bulk-row"><label>WhatsApp message'; mycrms_select('bulk_template', $t, 'follow_up'); echo '</label>'
            . '<button class="btn btn-ghost" type="submit" name="bulk_op" value="queue">Add to WhatsApp Queue</button></div>';
    }
    echo '<div class="bulk-row bulk-foot">';
    if (mycrms_speed_can('export')) { echo '<button class="btn btn-ghost" type="submit" name="bulk_op" value="export">Export selected</button>'; }
    if ($export_all_url !== '' && mycrms_speed_can('export')) { echo '<a class="btn btn-ghost" href="' . esc_url($export_all_url) . '">Export all leads</a>'; }
    if (mycrms_speed_can('delete')) {
        echo '<button class="btn btn-danger" type="submit" name="bulk_op" value="delete" data-confirm="Delete the selected leads? They go to the Bin with their history and can be restored for 30 days." data-confirm-title="Delete leads" data-confirm-ok="Delete">Delete selected</button>';
    }
    echo '</div></div></details>';
}
add_action('admin_post_mycrms_bulk_action', function (): void {
    mycrms_check_nonce('mycrms_bulk_action');
    $op = mycrms_request_key($_POST, 'bulk_op', 'assign');
    if (!mycrms_speed_can($op)) { wp_die('Your access settings do not allow this. Ask the CRM Owner.', '', 403); }
    if ($op === 'assign') { mycrms_do_bulk_assign(); }
    $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['lead_ids'] ?? []))))), 0, 500);
    $rows = [];
    foreach ($ids as $id) {
        $lead = mycrms_get_lead($id);
        if ($lead && mycrms_can_edit_lead($lead)) { $rows[] = $lead; }
    }
    if (!$rows) { mycrms_back('leads', 'Select at least one lead first.', true); }

    if ($op === 'export') {
        mycrms_audit('leads_exported', 'lead', 0, count($rows) . ' selected');
        mycrms_send_csv('leads-selected-' . current_time('Y-m-d') . '.csv', ['Name','Phone','Email','City','Stage','Source','Assigned','Tags','Created'],
            array_map(static fn($l) => [$l->name, $l->phone, $l->email, $l->city, mycrms_stages()[$l->stage] ?? $l->stage,
                mycrms_sources()[$l->source] ?? $l->source, mycrms_user_name((int) $l->assigned_to), implode(', ', mycrms_lead_tags((int) $l->id)), $l->created_at], $rows));
    }
    $done = 0; $failed = [];
    if ($op === 'stage') {
        $stage = mycrms_request_key($_POST, 'bulk_stage'); $reason = mycrms_request_key($_POST, 'bulk_reason');
        $when = mycrms_clean_dt(wp_unslash($_POST['bulk_when'] ?? ''));
        if (!isset(mycrms_stages()[$stage])) { mycrms_back('leads', 'Choose a stage.', true); }
        foreach ($rows as $lead) {
            $err = mycrms_apply_stage($lead, $stage, $reason, mycrms_stage_requires($stage, 'followup') ? $when : null, mycrms_stage_requires($stage, 'visit') ? $when : null);
            if ($err === '') { $done++; } else { $failed[$err] = ($failed[$err] ?? 0) + 1; }
        }
        $msg = mycrms_plural($done, 'lead') . ' moved to ' . mycrms_stages()[$stage] . '.';
    } elseif ($op === 'tag') {
        $tag = sanitize_key(mycrms_request_text($_POST, 'bulk_tag'));
        if ($tag === '') { mycrms_back('leads', 'Type a tag first.', true); }
        foreach ($rows as $lead) { mycrms_add_tag((int) $lead->id, $tag); $done++; }
        $msg = 'Tag "' . $tag . '" added to ' . mycrms_plural($done, 'lead') . '.';
    } elseif ($op === 'queue') {
        $template = mycrms_request_key($_POST, 'bulk_template', 'follow_up');
        foreach ($rows as $lead) {
            if (!mycrms_can_whatsapp($lead)) { $why = 'no WhatsApp consent or opted out'; }
            elseif (mycrms_is_closed_stage((string) $lead->stage) || !empty($lead->archived)) { $why = 'lead is closed'; }
            else { mycrms_wa_queue_add($lead, $template, 'utility', (int) $lead->assigned_to ?: get_current_user_id()); $done++; continue; }
            $failed[$why] = ($failed[$why] ?? 0) + 1;
        }
        $msg = mycrms_plural($done, 'lead') . ' in the WhatsApp Queue. Nothing has been sent yet.';
    } else { // delete
        foreach ($rows as $lead) {
            if (mycrms_delete_lead_record($lead)) { $done++; } else { $failed['could not be deleted'] = ($failed['could not be deleted'] ?? 0) + 1; }
        }
        $msg = mycrms_plural($done, 'lead') . ' moved to the Bin for 30 days.';
    }
    foreach ($failed as $why => $n) { $msg .= ' Skipped ' . (int) $n . ': ' . $why; }
    mycrms_back('leads', $msg, $done === 0);
});
