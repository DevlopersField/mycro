<?php
/**
 * "Export leads": every lead that matches the Leads page filters, all pages.
 * Same permission, scope, formula escaping and audit log as "Export selected".
 * The headings are the ones CSV Import reads, so the file imports again.
 */
if (!defined('ABSPATH')) { exit; }

/** Link for the button on the Leads page. $filters are the filters in use. */
function mycrms_export_leads_url(array $filters): string {
    return wp_nonce_url(add_query_arg(array_map('rawurlencode', array_map('strval', array_filter($filters))) + ['action'=>'mycrms_export_leads'],
        admin_url('admin-post.php')), 'mycrms_export_leads');
}

/** Stage, Assigned, Tags and Created are for reading; import names them as not imported. */
function mycrms_export_leads_header(): array {
    return ['name','phone','whatsapp','alt_phone','preferred_language','email','city','company','source','campaign','product_interest',
        'project_interest','budget','bhk','preferred_location','notes','whatsapp_opt_in','stage','assigned','tags','created'];
}

function mycrms_export_leads_rows(array $leads, array $tags): array {
    $names = [];
    return array_map(static function ($l) use ($tags, &$names): array {
        $uid = (int) $l->assigned_to;
        $names[$uid] = $names[$uid] ?? mycrms_user_name($uid);
        $consent = mycrms_consent_status($l);
        return [$l->name, $l->phone, $l->whatsapp, $l->alt_phone, mycrms_languages()[(string) $l->preferred_language] ?? '', $l->email, $l->city,
            $l->company, $l->source, $l->campaign, $l->product_interest, $l->project_interest, $l->budget, $l->bhk, $l->preferred_location,
            $l->notes, $consent === 'opted_in' ? 'yes' : ($consent === 'opted_out' ? 'no' : ''),
            mycrms_stages()[$l->stage] ?? $l->stage, $names[$uid], $tags[(int) $l->id] ?? '', $l->created_at];
    }, $leads);
}

/** The filtered leads this user may edit, as "Export selected" has it. */
function mycrms_export_leads_find(array $query): array {
    global $wpdb;
    $f = mycrms_leads_filters($query);
    $sql = 'SELECT * FROM ' . mycrms_table('leads') . ' WHERE ' . $f['where_sql'] . ' ORDER BY ' . $f['order'];
    $leads = (array) $wpdb->get_results($f['args'] ? $wpdb->prepare($sql, $f['args']) : $sql);
    return array_values(array_filter($leads, 'mycrms_can_edit_lead'));
}

add_action('admin_post_mycrms_export_leads', function (): void {
    if (!mycrms_can_use() || !mycrms_speed_can('export') || mycrms_module_denied('leads')
        || !wp_verify_nonce(mycrms_request_text($_GET, '_wpnonce'), 'mycrms_export_leads')) {
        wp_die('Export is not permitted.', '', 403);
    }
    global $wpdb;
    @set_time_limit(300);
    $leads = mycrms_export_leads_find($_GET);
    if (!$leads) { mycrms_notice_redirect('leads', 'No leads to export. Change the filters.', true); }
    $tags = [];
    foreach (array_chunk(array_map(static fn($l) => (int) $l->id, $leads), 1000) as $ids) {
        foreach ((array) $wpdb->get_results('SELECT lead_id, tag FROM ' . mycrms_table('lead_tags') . ' WHERE lead_id IN (' . implode(',', $ids) . ') ORDER BY tag') as $t) {
            $tags[(int) $t->lead_id] = isset($tags[(int) $t->lead_id]) ? $tags[(int) $t->lead_id] . ', ' . $t->tag : $t->tag;
        }
    }
    mycrms_audit('leads_exported', 'lead', 0, count($leads) . ' by filter');
    mycrms_send_csv('leads-' . current_time('Y-m-d') . '.csv', mycrms_export_leads_header(), mycrms_export_leads_rows($leads, $tags));
});
