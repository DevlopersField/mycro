<?php
/**
 * Danger Zone: "Delete all leads". Owner only, and the word DELETE must be typed.
 * Removes every lead and everything that belongs to one. Users, teams, settings, forms,
 * campaigns, automations and the chatbot's answers stay.
 */
if (!defined('ABSPATH')) { exit; }

/** @return int number of leads removed */
function mycrms_erase_leads(bool $inventory = false): int {
    global $wpdb;
    $count = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . mycrms_table('leads'));
    // Recording file names first: they are only known from the rows.
    $files = $wpdb->get_col('SELECT recording_file FROM ' . mycrms_table('calls') . " WHERE recording_file<>''");
    foreach ($wpdb->get_col('SELECT data FROM ' . mycrms_table('bin')) as $json) {
        $data = json_decode((string) $json, true);
        foreach ((array) ($data['calls'] ?? []) as $call) { $files[] = (string) ($call['recording_file'] ?? ''); }
    }
    foreach (['activities','calls','followups','bookings','bin','bot_chats','bot_messages','bot_unanswered','campaign_leads',
        'lead_tags','wa_queue','workflow_runs','workflow_steps','leads'] as $table) {
        $wpdb->query('DELETE FROM ' . mycrms_table($table)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
    }
    // Meta leads may be imported again. Sheet rows stay remembered, or every old row would come back as a new lead.
    $wpdb->query('DELETE FROM ' . mycrms_ext_table() . " WHERE source<>'google_sheets'"); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
    $wpdb->query('UPDATE ' . mycrms_ext_table() . ' SET lead_id=0'); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
    foreach (['notifications','wa_alerts'] as $table) { // only the rows about a lead
        $wpdb->query('DELETE FROM ' . mycrms_table($table) . ' WHERE lead_id>0'); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
    }
    if ($inventory) {
        foreach (['properties','projects'] as $table) { $wpdb->query('DELETE FROM ' . mycrms_table($table)); } // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $wpdb->query('DELETE FROM ' . mycrms_table('media') . " WHERE entity_type IN ('property','project')");
    }
    foreach (array_unique(array_filter($files)) as $file) {
        $path = mycrms_recording_dir() . '/' . basename($file);
        if (is_file($path)) { @unlink($path); }
    }
    return $count;
}

function mycrms_danger_panel(): void {
    if (mycrms_level() !== 1) { return; }
    global $wpdb;
    $count = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . mycrms_table('leads'));
    echo '<section class="card danger-zone" data-setting-tab="advanced"><h2>Delete all leads</h2>'
        . '<p>Removes all <strong>' . (int) $count . '</strong> leads now, with their calls, recordings, follow-ups, notes, bookings, chats and the Bin. '
        . 'Users, teams and settings stay. <strong>This cannot be undone.</strong> Take a backup first.</p>'
        . '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="mycrms_erase_leads">';
    wp_nonce_field('mycrms_erase_leads');
    echo '<label class="check"><input type="checkbox" name="inventory" value="1"> Also delete all properties and projects</label>'
        . '<label>Type DELETE to confirm<input name="confirm" required pattern="DELETE" autocomplete="off" title="Type DELETE in capital letters"></label>'
        . '<button class="btn btn-danger" type="submit">Delete all leads</button></form></section>';
}

add_action('admin_post_mycrms_erase_leads', function (): void {
    mycrms_check_nonce('mycrms_erase_leads');
    if (mycrms_level() !== 1) { wp_die('Only the Owner can delete all leads.', '', 403); }
    if (mycrms_request_text($_POST, 'confirm') !== 'DELETE') { mycrms_notice_redirect('settings', 'Nothing deleted. Type DELETE in capital letters.', true); }
    $inventory = !empty($_POST['inventory']);
    $count = mycrms_erase_leads($inventory);
    mycrms_audit('all_leads_deleted', 'lead', 0, $count . ' leads' . ($inventory ? ', properties, projects' : ''));
    mycrms_notice_redirect('settings', $count . ' leads deleted.' . ($inventory ? ' Properties and projects deleted.' : ''));
});
