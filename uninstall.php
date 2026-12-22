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

$tables = ['leads', 'activities', 'calls', 'followups', 'properties', 'projects', 'teams', 'audit_logs', 'targets', 'workflows', 'workflow_versions', 'workflow_runs', 'workflow_steps', 'lead_tags', 'notifications', 'smart_lists', 'devices', 'media'];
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
wp_clear_scheduled_hook('mycrms_daily_report');

foreach (['crm_owner', 'crm_manager', 'crm_team_leader', 'crm_sales', 'crm_channel_partner'] as $role) {
    remove_role($role);
}
$administrator = get_role('administrator');
if ($administrator) {
    foreach (['crm_use', 'crm_owner_access', 'crm_manage_all'] as $capability) {
        $administrator->remove_cap($capability);
    }
}

$wpdb->query("DELETE FROM {$wpdb->usermeta} WHERE meta_key IN ('mycrm_team_id', 'mycrm_phone', 'mycrm_active', 'mycrm_designation', 'mycrm_pending_email', 'mycrm_notify_daily_summary', 'mycrm_notify_followup_reminder', 'mycrm_notify_new_lead', 'mycrm_avatar_url', 'mycrm_theme', 'mycrm_last_active', 'mycrm_avatar_id')");
