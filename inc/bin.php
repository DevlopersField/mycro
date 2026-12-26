<?php
/**
 * Bin: a deleted lead is kept 30 days with its calls, notes, follow-ups, visits and recordings.
 *
 * Deleting MOVES the lead and every row that belongs to it into one crm_bin row (JSON).
 * So no list, report, reminder, queue, automation or phone API query can show a binned lead:
 * it is not in those tables. Recording files stay on disk until the purge.
 * A new enquiry with the same number therefore becomes a new lead and is never lost.
 */
if (!defined('ABSPATH')) { exit; }

const MYCRMS_BIN_DAYS = 30;

/** Tables keyed by lead_id. workflow_steps hang off workflow_runs and are handled separately. A new lead table goes here. */
function mycrms_bin_tables(): array {
    return array_merge(['activities','calls','followups','lead_tags','bookings','notifications','wa_queue','campaign_leads','workflow_runs'],
        get_option('mycrm_bot_db') === '1' ? ['bot_chats'] : []); // chat messages stay in place and hang off the chat
}

function mycrms_bin_create_table(): void {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = mycrms_table('bin');
    mycrms_dbdelta("CREATE TABLE $table (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        lead_id BIGINT UNSIGNED NOT NULL,
        name VARCHAR(190) NOT NULL DEFAULT '',
        phone VARCHAR(32) NOT NULL DEFAULT '',
        phone_key VARCHAR(10) NOT NULL DEFAULT '',
        whatsapp_key VARCHAR(10) NOT NULL DEFAULT '',
        alt_key VARCHAR(10) NOT NULL DEFAULT '',
        assigned_to BIGINT UNSIGNED NOT NULL DEFAULT 0,
        team_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        channel_partner_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        deleted_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
        deleted_at DATETIME NOT NULL,
        data LONGTEXT NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY lead_id (lead_id),
        KEY deleted_at (deleted_at),
        KEY phone_key (phone_key),
        KEY whatsapp_key (whatsapp_key),
        KEY alt_key (alt_key)) " . $wpdb->get_charset_collate() . ';');
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) { update_option('mycrm_bin_db', '1'); }
}
add_action('init', function (): void {
    if (get_option('mycrm_bin_db') !== '1') { mycrms_bin_create_table(); }
}, 6);

/* ---------------- Move to the Bin ---------------- */
/** Moves a lead and its history to the Bin. False = nothing was deleted. The caller checks permission. */
function mycrms_bin_move($lead): bool {
    global $wpdb;
    $id = (int) $lead->id;
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('leads') . ' WHERE id=%d', $id), ARRAY_A);
    if (!$row) { return false; }
    $data = ['lead'=>$row];
    foreach (mycrms_bin_tables() as $t) {
        $data[$t] = (array) $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mycrms_table($t) . ' WHERE lead_id=%d ORDER BY id', $id), ARRAY_A);
        if ($wpdb->last_error !== '') { return false; } // never delete what could not be copied
    }
    $data['workflow_steps'] = (array) $wpdb->get_results($wpdb->prepare('SELECT s.* FROM ' . mycrms_table('workflow_steps') . ' s JOIN '
        . mycrms_table('workflow_runs') . ' r ON r.id=s.run_id WHERE r.lead_id=%d ORDER BY s.id', $id), ARRAY_A);
    if ($wpdb->last_error !== '') { return false; }
    $json = wp_json_encode($data);
    if (!$json) { return false; }
    $saved = $wpdb->insert(mycrms_table('bin'), ['lead_id'=>$id, 'name'=>(string) $row['name'], 'phone'=>(string) $row['phone'],
        'phone_key'=>mycrms_phone_key((string) $row['phone']), 'whatsapp_key'=>mycrms_phone_key((string) $row['whatsapp']),
        'alt_key'=>mycrms_phone_key((string) ($row['alt_phone'] ?? '')),
        'assigned_to'=>(int) $row['assigned_to'], 'team_id'=>(int) $row['team_id'], 'channel_partner_id'=>(int) $row['channel_partner_id'],
        'deleted_by'=>get_current_user_id(), 'deleted_at'=>mycrms_now(), 'data'=>$json]);
    if (!$saved) { return false; }
    $bin_id = (int) $wpdb->insert_id;
    if ($wpdb->delete(mycrms_table('leads'), ['id'=>$id]) !== 1) {
        $wpdb->delete(mycrms_table('bin'), ['id'=>$bin_id]);
        return false;
    }
    mycrms_bin_delete_children($id);
    mycrms_audit('lead_deleted', 'lead', $id, $row['name'] . ' / ' . $row['phone'] . (mycrms_intake_is_qa($lead) ? ' (test lead, removed for good)' : ' (in the Bin for ' . MYCRMS_BIN_DAYS . ' days)'));
    return true;
}
function mycrms_bin_delete_children(int $id): void {
    global $wpdb;
    $wpdb->query($wpdb->prepare('DELETE s FROM ' . mycrms_table('workflow_steps') . ' s JOIN ' . mycrms_table('workflow_runs') . ' r ON r.id=s.run_id WHERE r.lead_id=%d', $id));
    foreach (mycrms_bin_tables() as $t) { $wpdb->delete(mycrms_table($t), ['lead_id'=>$id]); }
}

/* ---------------- Restore ---------------- */
/** Inserts a saved row. Columns that no longer exist are dropped; a taken id gets a new one. Returns the id, 0 on failure. */
function mycrms_bin_insert(string $table, array $row): int {
    global $wpdb;
    static $columns = [];
    $columns[$table] = $columns[$table] ?? array_flip((array) $wpdb->get_col('SHOW COLUMNS FROM ' . mycrms_table($table)));
    $row = array_intersect_key($row, $columns[$table]);
    if (isset($row['id']) && $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . mycrms_table($table) . ' WHERE id=%d', (int) $row['id']))) { unset($row['id']); }
    if (!$wpdb->insert(mycrms_table($table), $row)) { return 0; }
    return (int) ($row['id'] ?? $wpdb->insert_id);
}

/**
 * Puts a binned lead back. Returns [error, lead id, note].
 * Nothing that could send a message by itself comes back: pending queue messages are dropped,
 * pending campaign rows are skipped and waiting automations are cancelled.
 */
function mycrms_bin_restore(int $bin_id): array {
    global $wpdb;
    $bin = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('bin') . ' WHERE id=%d', $bin_id));
    $data = $bin ? json_decode((string) $bin->data, true) : null;
    if (empty($data['lead'])) { return ['That lead is no longer in the Bin.', 0, '']; }
    $id = (int) $bin->lead_id;
    if (mycrms_get_lead($id)) { return ['A lead with this record number already exists, so it was not restored.', 0, '']; }
    $lead = $data['lead'];
    $note = '';
    $owner = (int) ($lead['assigned_to'] ?? 0);
    if ($owner && (!get_userdata($owner) || get_user_meta($owner, 'mycrm_active', true) === '0')) {
        $lead['assigned_to'] = 0; $lead['team_id'] = 0;
        $note .= ' Its owner is no longer active, so it is unassigned.';
    }
    if (!isset(mycrms_stages()[(string) $lead['stage']])) {
        $lead['stage'] = mycrms_entry_stage('', !empty($lead['assigned_to']));
        $note .= ' Its stage was removed, so check the stage.';
    }
    $lead['updated_at'] = mycrms_now();
    if (mycrms_bin_insert('leads', $lead) !== $id) { return ['The lead could not be restored.', 0, '']; }
    $runs = []; $ok = true;
    foreach (mycrms_bin_tables() as $t) {
        foreach ((array) ($data[$t] ?? []) as $row) {
            if ($t === 'wa_queue' && $row['status'] === 'pending') { continue; }
            if ($t === 'campaign_leads' && $row['status'] === 'pending') { $row['status'] = 'skipped'; }
            if ($t === 'workflow_runs' && in_array($row['status'], ['running','waiting','waiting_event'], true)) {
                $row = array_merge($row, ['status'=>'cancelled', 'wait_event'=>'', 'next_run_at'=>null, 'timeout_at'=>null]);
            }
            $new = mycrms_bin_insert($t, $row);
            if (!$new) { $ok = false; break 2; }
            if ($t === 'workflow_runs') { $runs[(int) $row['id']] = $new; }
        }
    }
    if ($ok) {
        foreach ((array) ($data['workflow_steps'] ?? []) as $row) {
            if (!isset($runs[(int) $row['run_id']])) { continue; }
            $row['run_id'] = $runs[(int) $row['run_id']];
            if (!mycrms_bin_insert('workflow_steps', $row)) { $ok = false; break; }
        }
    }
    if (!$ok) { // all or nothing: the lead stays in the Bin
        mycrms_bin_delete_children($id);
        $wpdb->delete(mycrms_table('leads'), ['id'=>$id]);
        return ['The lead could not be restored completely, so it stays in the Bin.', 0, ''];
    }
    $wpdb->delete(mycrms_table('bin'), ['id'=>$bin_id]);
    $twin = mycrms_bin_live_twin($lead, $id);
    if ($twin) { $note .= ' Another lead has the same number: ' . $twin->name . ' (#' . (int) $twin->id . '). Check both.'; }
    mycrms_log_activity($id, 'note', 'Lead restored from the Bin');
    mycrms_audit('lead_restored', 'lead', $id, $lead['name'] . ' / ' . $lead['phone']);
    return ['', $id, $note];
}
function mycrms_bin_live_twin(array $lead, int $id) {
    global $wpdb;
    foreach (array_unique(array_filter([mycrms_phone_key((string) $lead['phone']), mycrms_phone_key((string) ($lead['whatsapp'] ?? ''))])) as $key) {
        $twin = $wpdb->get_row($wpdb->prepare('SELECT id, name FROM ' . mycrms_table('leads') . ' WHERE id<>%d AND (phone_key=%s OR whatsapp_key=%s) LIMIT 1', $id, $key, $key));
        if ($twin) { return $twin; }
    }
    return null;
}

/** A new enquiry or manual entry for a binned number is a normal new lead; its timeline says the old one is in the Bin. */
add_action('mycrms_event', function ($event, $lead_id = 0): void {
    global $wpdb;
    if ($event !== 'lead_created') { return; }
    $lead = mycrms_get_lead((int) $lead_id);
    if (!$lead) { return; }
    foreach (array_unique(array_filter([mycrms_phone_key((string) $lead->phone), mycrms_phone_key((string) $lead->whatsapp)], static fn($k) => strlen($k) >= 7)) as $key) {
        $old = $wpdb->get_row($wpdb->prepare('SELECT name, deleted_at FROM ' . mycrms_table('bin')
            . ' WHERE phone_key=%s OR whatsapp_key=%s OR alt_key=%s ORDER BY deleted_at DESC LIMIT 1', $key, $key, $key));
        if (!$old) { continue; }
        mycrms_log_activity((int) $lead->id, 'note', 'An earlier lead with this number is in the Bin',
            $old->name . ', deleted on ' . mycrms_dt($old->deleted_at) . '. An Owner or Manager can restore it from Leads, Bin.');
        return;
    }
}, 10, 2);

/* ---------------- Purge ---------------- */
/** Removes leads that have been in the Bin longer than 30 days, with their recording files. */
function mycrms_bin_purge(): int {
    global $wpdb;
    $bin = mycrms_table('bin');
    $cut = date('Y-m-d H:i:s', current_time('timestamp') - MYCRMS_BIN_DAYS * DAY_IN_SECONDS);
    $done = 0;
    foreach ($wpdb->get_col($wpdb->prepare("SELECT id FROM $bin WHERE deleted_at<%s ORDER BY id LIMIT 100", $cut)) as $bin_id) {
        if (mycrms_bin_erase((int) $bin_id)) { $done++; }
    }
    return $done;
}
/** Removes one Bin entry for good, with its recording files. */
function mycrms_bin_erase(int $bin_id): bool {
    global $wpdb;
    $bin = mycrms_table('bin');
    $row = $wpdb->get_row($wpdb->prepare("SELECT lead_id, name, phone, data FROM $bin WHERE id=%d", $bin_id));
    if (!$row || $wpdb->delete($bin, ['id'=>$bin_id]) !== 1) { return false; } // files go only after the row is really gone
    $data = json_decode((string) $row->data, true);
    foreach ((array) ($data['calls'] ?? []) as $call) {
        $file = basename((string) ($call['recording_file'] ?? ''));
        // A file that a live call still uses is kept.
        if ($file === '' || $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . mycrms_table('calls') . ' WHERE recording_file=%s LIMIT 1', $file))) { continue; }
        $path = mycrms_recording_dir() . '/' . $file;
        if (is_file($path)) { @unlink($path); }
    }
    foreach ((array) ($data['bot_chats'] ?? []) as $chat) {
        foreach (['bot_messages','bot_unanswered'] as $t) { $wpdb->delete(mycrms_table($t), ['chat_id'=>(int) $chat['id']]); }
    }
    mycrms_audit('lead_purged', 'lead', (int) $row->lead_id, $row->name . ' / ' . $row->phone);
    return true;
}
add_action('mycrms_automation_tick', function (): void {
    if (get_transient('mycrms_bin_purged')) { return; }
    set_transient('mycrms_bin_purged', 1, HOUR_IN_SECONDS);
    mycrms_bin_purge();
});

/* ---------------- Test leads ---------------- */
/** Says on the lead page that this is a test, with a delete that does not go through the Bin. */
function mycrms_qa_banner($lead): void {
    if (!mycrms_intake_is_qa($lead)) { return; }
    echo '<section class="card int-qa" role="status" style="border-color:var(--warning);background:var(--warning-bg)"><h2>QA test lead: not a real person</h2>'
        . '<p>Made by a connection test. The number is fake and nothing is sent to it. It counts in reports until deleted. Deleting removes it for good, without the Bin.</p>';
    if (mycrms_level() <= 2 && !mycrms_access_denied('cap', 'delete')) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"' . mycrms_confirm_attrs('Delete test lead', 'Delete this test lead for good? It cannot be restored.', 'Delete') . '>'
            . '<input type="hidden" name="action" value="mycrms_delete_lead"><input type="hidden" name="lead_id" value="' . (int) $lead->id . '">';
        wp_nonce_field('mycrms_delete_lead');
        echo '<button class="btn btn-danger btn-small" type="submit">Delete test lead</button></form>';
    }
    echo '</section>';
}

/* ---------------- Screen ---------------- */
/** Same people who may delete a lead. */
function mycrms_bin_can(): bool {
    return mycrms_level() >= 1 && mycrms_level() <= 2 && !mycrms_access_denied('cap', 'delete') && !mycrms_module_denied('leads');
}
function mycrms_page_bin(): void {
    global $wpdb;
    echo '<div class="page-head"><div><h1>Bin</h1><p class="subtitle">Deleted leads are kept ' . MYCRMS_BIN_DAYS . ' days, then removed for good.</p></div>'
        . '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('leads')) . '">Back to Leads</a></div>';
    [$where, $args] = mycrms_scope_where(); // a narrowed Manager sees only their own part of the Bin
    $count = 'SELECT COUNT(*) FROM ' . mycrms_table('bin') . " WHERE $where";
    [$pg, $pages, $offset] = mycrms_paging((int) $wpdb->get_var($args ? $wpdb->prepare($count, $args) : $count), 50);
    $sql = 'SELECT id, name, phone, assigned_to, deleted_by, deleted_at FROM ' . mycrms_table('bin') . " WHERE $where ORDER BY deleted_at DESC, id DESC LIMIT 50 OFFSET " . $offset;
    $rows = $wpdb->get_results($args ? $wpdb->prepare($sql, $args) : $sql);
    echo '<section class="card">';
    if (!$rows) { mycrms_empty_state('leads', 'The Bin is empty', 'Deleted leads show here for ' . MYCRMS_BIN_DAYS . ' days.'); echo '</section>'; return; }
    echo '<div class="table-wrap"><table class="table"><thead><tr><th>Lead</th><th>Assigned</th><th>Deleted</th><th>Removed for good in</th><th>Action</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $left = max(0, (int) ceil((strtotime($r->deleted_at) + MYCRMS_BIN_DAYS * DAY_IN_SECONDS - current_time('timestamp')) / DAY_IN_SECONDS));
        echo '<tr><td><strong>' . esc_html($r->name) . '</strong><small>' . esc_html($r->phone) . '</small></td>'
            . '<td>' . esc_html(mycrms_user_display((int) $r->assigned_to)) . '</td>'
            . '<td>' . esc_html(mycrms_dt($r->deleted_at)) . '<small>' . esc_html(mycrms_user_display((int) $r->deleted_by)) . '</small></td>'
            . '<td>' . esc_html(mycrms_plural($left, 'day')) . '</td>'
            . '<td>' . mycrms_post_form('mycrms_restore_lead') . '<input type="hidden" name="bin_id" value="' . (int) $r->id . '">'
            . '<button class="btn btn-small" type="submit">Restore</button></form></td></tr>';
    }
    echo '</tbody></table></div>';
    mycrms_pager('bin', [], $pg, $pages);
    echo '</section>';
}
add_action('admin_post_mycrms_restore_lead', function (): void {
    mycrms_check_nonce('mycrms_restore_lead');
    if (!mycrms_bin_can()) { wp_die('Only Owner/Manager can restore leads.', '', 403); }
    global $wpdb;
    $bin_id = (int) ($_POST['bin_id'] ?? 0);
    $row = $wpdb->get_row($wpdb->prepare('SELECT assigned_to, team_id, channel_partner_id FROM ' . mycrms_table('bin') . ' WHERE id=%d', $bin_id));
    if (!$row || !mycrms_can_access_lead($row)) { mycrms_notice_redirect('bin', 'That lead is not in your Bin.', true); }
    [$error, $id, $note] = mycrms_bin_restore($bin_id);
    if ($error !== '') { mycrms_notice_redirect('bin', $error, true); }
    mycrms_notice_redirect('leads/' . $id, 'Lead restored.' . $note);
});
