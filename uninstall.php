<?php
/**
 * MyCRM uninstall handler.
 *
 * Data is retained by default. Tables, options, roles, and CRM user meta are
 * removed only when the Owner explicitly enabled "Delete all CRM data when
 * the plugin is uninstalled" in CRM Settings before uninstalling.
 */
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;

$settings = (array) get_option('mycrm_settings', []);
if (($settings['delete_data_on_uninstall'] ?? '0') !== '1') {
    return;
}

// Media-library files uploaded through the CRM. Collect the IDs before the tables, options and user meta that hold them are deleted.
$media_table = $wpdb->prefix . 'crm_media';
$attachment_ids = [(int) get_option('mycrm_company_logo_id', 0)];
if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($media_table))) === $media_table) {
    $attachment_ids = array_merge($attachment_ids, $wpdb->get_col("SELECT attachment_id FROM `$media_table` WHERE attachment_id > 0")); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}
// User meta is shared by every site on multisite, but attachment IDs are per site.
if (!is_multisite()) {
    $attachment_ids = array_merge($attachment_ids, $wpdb->get_col("SELECT meta_value FROM {$wpdb->usermeta} WHERE meta_key = 'mycrm_avatar_id'"));
}
// Also catches replaced logos and avatars that nothing references any more.
$attachment_ids = array_merge($attachment_ids, $wpdb->get_col("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_mycrm_upload'"));
// A CRM upload is an ordinary Media Library item. Keep it if the site may use it elsewhere, or if that cannot be checked.
$in_use = static function (int $id) use ($wpdb): bool {
    $file = (string) get_post_meta($id, '_wp_attached_file', true);
    // Page builders store non-ASCII names escaped, so a text search cannot rule those out.
    if ($file === '' || preg_match('/[^\x20-\x7e]/', $file) || (int) wp_get_post_parent_id($id) > 0 || (int) get_option('site_icon') === $id) {
        return true;
    }
    // Path without extension also matches resized copies. Elementor JSON escapes the slashes.
    $stem = preg_replace('/(-scaled|-e\d{13})?\.[^.\/]+$/', '', $file);
    $url = '%' . $wpdb->esc_like($stem) . '%';
    $json = '%' . $wpdb->esc_like(str_replace('/', '\/', $stem)) . '%';
    $class = '%' . $wpdb->esc_like('wp-image-' . $id) . '%';
    $logo = '%' . $wpdb->esc_like('"custom_logo";i:' . $id . ';') . '%';
    $gallery = 'ids=.?([0-9]+, *)*' . $id . '[^0-9]';
    $queries = [
        $wpdb->prepare("SELECT 1 FROM {$wpdb->posts} WHERE ID <> %d AND (post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s OR post_content REGEXP %s OR post_excerpt LIKE %s) LIMIT 1", $id, $url, $json, $class, $gallery, $url),
        $wpdb->prepare("SELECT 1 FROM {$wpdb->postmeta} WHERE post_id <> %d AND (meta_value LIKE %s OR meta_value LIKE %s OR (meta_key = '_thumbnail_id' AND meta_value = %s) OR (meta_key = '_product_image_gallery' AND FIND_IN_SET(%s, meta_value))) LIMIT 1", $id, $url, $json, (string) $id, (string) $id),
        // ACF image fields hold the bare ID beside a "_name" => "field_..." row.
        $wpdb->prepare("SELECT 1 FROM {$wpdb->postmeta} v JOIN {$wpdb->postmeta} k ON k.post_id = v.post_id AND k.meta_key = CONCAT('_', v.meta_key) WHERE v.meta_value = %s AND k.meta_value LIKE %s LIMIT 1", (string) $id, 'field\_%'),
        $wpdb->prepare("SELECT 1 FROM {$wpdb->options} WHERE option_name NOT LIKE %s AND (option_value LIKE %s OR option_value LIKE %s OR option_value LIKE %s) LIMIT 1", 'mycrm%', $url, $json, $logo),
        $wpdb->prepare("SELECT 1 FROM {$wpdb->termmeta} WHERE meta_value LIKE %s OR (meta_key = 'thumbnail_id' AND meta_value = %s) LIMIT 1", $url, (string) $id),
        $wpdb->prepare("SELECT 1 FROM {$wpdb->usermeta} WHERE meta_key NOT LIKE %s AND meta_value LIKE %s LIMIT 1", 'mycrm%', $url),
    ];
    foreach ($queries as $query) {
        if ($wpdb->get_var($query) !== null || $wpdb->last_error !== '') {
            return true;
        }
    }
    return false;
};
foreach (array_unique(array_filter(array_map('intval', $attachment_ids))) as $attachment_id) {
    if (get_post_type($attachment_id) === 'attachment' && !$in_use($attachment_id)) {
        wp_delete_attachment($attachment_id, true);
    }
}

$tables = ['ext_leads','campaigns','campaign_leads', 'wa_queue','leads', 'activities', 'calls', 'followups', 'properties', 'projects', 'teams', 'audit_logs', 'targets', 'workflows', 'workflow_versions', 'workflow_runs', 'workflow_steps', 'lead_tags', 'notifications', 'smart_lists', 'devices', 'media', 'bookings', 'bin', 'bot_chats', 'bot_messages', 'bot_faq', 'bot_unanswered', 'wa_alerts', 'huddles', 'dm'];
delete_option('mycrm_alert_db');
delete_option('mycrm_alerts');
delete_option('mycrm_alerts_run');
delete_option('mycrm_alert_schedules');
delete_option('mycrm_bin_db');
delete_option('mycrm_bot_db');
delete_option('mycrm_bot');
delete_option('mycrm_bot_brain');
delete_option('mycrm_bot_history');
delete_option('mycrm_bot_live');
delete_option('mycrm_bot_versions');
delete_option('mycrm_bot_facts');
delete_option('mycrm_bot_update');
foreach ($tables as $table) {
    $name = $wpdb->prefix . 'crm_' . $table;
    // Table names are built only from the fixed allow-list above and the site prefix.
    $wpdb->query("DROP TABLE IF EXISTS `$name`"); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

// Private call recordings.
$upload = wp_upload_dir();
$private = trailingslashit($upload['basedir']) . 'mycrm-private';
if (is_dir($private)) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($private, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) { $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname()); }
    @rmdir($private);
}

delete_option('mycrm_settings');
delete_option('mycrms_version');
delete_option('mycrm_wa_db');
delete_option('mycrm_wa_replies');
delete_option('mycrm_wa_last_in');
delete_option('mycrm_access');
delete_option('mycrm_intake');
delete_option('mycrm_intake_log');
delete_option('mycrm_speed');
delete_option('mycrm_campaign_db');
delete_option('mycrm_intake_last');
foreach (['mycrm_intake_error', 'mycrm_intake_qa', 'mycrm_meta', 'mycrm_meta_state', 'mycrm_meta_imports', 'mycrm_google', 'mycrm_google_state', 'mycrm_ext_db', 'mycrm_forms', 'mycrm_form_stats', 'mycrm_form_qa',
    'mycrm_pipelines', 'mycrm_custom_source', 'mycrm_custom_reason', 'mycrm_lang_db'] as $option) {
    delete_option($option);
}
delete_option('mycrms_escalation_fups');
delete_option('mycrms_phone_cols');
delete_option('mycrms_phone_bf');
foreach (['mycrm_webhook_allowlist', 'mycrm_company_logo_id', 'mycrm_company_logo_url', 'mycrm_round_robin_state', 'mycrms_bf_version',
    'mycrms_previous_version', 'mycrms_calls_reconciled', 'mycrms_fu_sync', 'mycrm_device_sync', 'mycrms_tz_upgraded', 'mycrms_flush_rewrite'] as $option) {
    delete_option($option);
}
wp_clear_scheduled_hook('mycrms_daily_report');
wp_clear_scheduled_hook('mycrms_automation_tick');
wp_clear_scheduled_hook('mycrms_daily_update_check');
wp_clear_scheduled_hook('mycrms_automation_tick');
wp_clear_scheduled_hook('mycrms_daily_update_check');
delete_option('mycrms_fu_tick_cursor');
delete_option('mycrms_public_pages'); // the pages themselves stay: they are ordinary WordPress pages
delete_option('mycrms_public_lock');

foreach (['crm_owner', 'crm_manager', 'crm_team_leader', 'crm_sales', 'crm_channel_partner'] as $role) {
    remove_role($role);
}
$administrator = get_role('administrator');
if ($administrator) {
    foreach (['crm_use', 'crm_owner_access', 'crm_manage_all'] as $capability) {
        $administrator->remove_cap($capability);
    }
}

$wpdb->query("DELETE FROM {$wpdb->usermeta} WHERE meta_key IN ('mycrm_team_id', 'mycrm_phone', 'mycrm_active', 'mycrm_designation', 'mycrm_pending_email', 'mycrm_notify_daily_summary', 'mycrm_notify_followup_reminder', 'mycrm_notify_new_lead', 'mycrm_avatar_url', 'mycrm_theme', 'mycrm_last_active', 'mycrm_avatar_id', 'mycrm_views', 'mycrm_cal_view', 'mycrm_wa_skipped', 'mycrm_alerts', 'mycrm_wa_in', 'mycrm_wa_hi', 'mycrm_phone_ok')");
