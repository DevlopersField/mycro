<?php
/**
 * Plugin Name: MyCRM - Real Estate CRM
 * Description: Full real-estate CRM (Broker + Developer) as a WordPress plugin with a proper standalone frontend at /crm/. Leads, funnel, bulk assign, follow-ups, site visits, call records + recording, WhatsApp, property/project inventory, team roles by level, CSV import, lead webhook.
 * Version: 1.14.0
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * Author: MyCRM
 * Text Domain: mycrm-standalone
 */
if (!defined('ABSPATH')) { exit; }
define('MYCRMS_VERSION', '1.14.0');
define('MYCRMS_PATH', plugin_dir_path(__FILE__));
define('MYCRMS_URL', plugin_dir_url(__FILE__));

function mycrms_stages(): array { return [
    'new'=>'New','assigned'=>'Assigned','attempted'=>'Attempted','connected'=>'Connected',
    'interested'=>'Interested','follow_up'=>'Follow-Up',
    'site_visit_scheduled'=>'Site Visit Scheduled','site_visit_done'=>'Site Visit Done',
    'negotiation'=>'Negotiation','booked'=>'Booked / Won','rejected'=>'Rejected / Lost',
    'junk'=>'Junk / Invalid','nurture'=>'Nurture / Future']; }
function mycrms_dispositions(): array { return [
    'connected'=>'Connected','rnr'=>'RNR (No Response)','busy'=>'Busy',
    'switched_off'=>'Switched Off','call_later'=>'Call Later','callback'=>'Callback Requested',
    'wrong_number'=>'Wrong Number','not_interested'=>'Not Interested','interested'=>'Interested',
    'site_visit_fixed'=>'Site Visit Fixed','price_high'=>'Price High',
    'send_whatsapp'=>'Send Details on WhatsApp','send_email'=>'Send Email','do_not_call'=>'Do Not Call']; }
function mycrms_rejection_reasons(): array { return [
    'price_high'=>'Price High','no_budget'=>'No Budget','not_interested'=>'Not Interested',
    'no_requirement'=>'No Requirement','timing'=>'Timing Not Right',
    'competitor'=>'Chose Competitor / Other Property','already_purchased'=>'Already Purchased',
    'no_response'=>'No Response','location'=>'Location Not Suitable','not_fit'=>'Not Fit',
    'loan_issue'=>'Loan / Finance Issue','other'=>'Other']; }
function mycrms_sources(): array { return [
    'meta'=>'Meta (FB/Insta)','magicbricks'=>'MagicBricks','acres99'=>'99acres',
    'housing'=>'Housing','olx'=>'OLX','website'=>'Website','whatsapp'=>'WhatsApp',
    'walk_in'=>'Walk-in','referral'=>'Referral','channel_partner'=>'Channel Partner',
    'manual'=>'Manual','import'=>'Import','other'=>'Other']; }
function mycrms_role_levels(): array { return [
    1=>['crm_owner','Owner'],2=>['crm_manager','Manager'],
    3=>['crm_team_leader','Team Leader'],4=>['crm_sales','Sales Executive'],
    5=>['crm_channel_partner','Channel Partner']]; }

function mycrms_table(string $n): string { global $wpdb; return $wpdb->prefix . 'crm_' . $n; }
function mycrms_now(): string { return current_time('mysql'); }
function mycrms_url(string $route = '', array $args = []): string {
    $url = home_url('/crm/' . ($route ? trim($route, '/') . '/' : ''));
    return $args ? add_query_arg($args, $url) : $url;
}
function mycrms_level(): int {
    $uid0 = get_current_user_id();
    if ($uid0 && !current_user_can('manage_options') && get_user_meta($uid0, 'mycrm_active', true) === '0') { return 0; } // deactivated: dead even on a live session
    if (current_user_can('manage_options') || current_user_can('crm_owner_access')) { return 1; }
    if (current_user_can('crm_manage_all')) { return 2; }
    if (current_user_can('crm_manage_team')) { return 3; }
    if (current_user_can('crm_cp')) { return 5; }
    if (current_user_can('crm_use')) { return 4; }
    return 0;
}
function mycrms_can_use(): bool { return mycrms_level() > 0; }
function mycrms_is_manager(): bool { $l = mycrms_level(); return $l >= 1 && $l <= 2; }
function mycrms_team_id(int $uid = 0): int {
    return (int) get_user_meta($uid ?: get_current_user_id(), 'mycrm_team_id', true);
}
function mycrms_settings(): array {
    $defaults = [
        'app_name'=>'MyCRM','business_type'=>'both',
        'whatsapp_template'=>'Hi {name}, thank you for your enquiry. When is a good time to talk / plan a site visit?',
        'whatsapp_business_number'=>'',
        'whatsapp_welcome_template'=>'Hi {name}, thank you for your enquiry. How can we help you today?',
        'whatsapp_followup_template'=>'Hi {name}, following up on your property enquiry. When is a good time to talk?',
        'whatsapp_site_visit_template'=>'Hi {name}, your site visit is scheduled. Please let us know if you need directions or a time change.',
        'whatsapp_property_template'=>'Hi {name}, sharing a property that may match your requirement: {property}',
        'whatsapp_phone_number_id'=>'','whatsapp_business_account_id'=>'',
        'whatsapp_access_token'=>'','whatsapp_app_secret'=>'','whatsapp_verify_token'=>'',
        'whatsapp_template_name'=>'hello_world','whatsapp_template_language'=>'en_US',
        'whatsapp_connection_status'=>'not_connected','whatsapp_display_number'=>'',
        'whatsapp_last_tested_at'=>'','delete_data_on_uninstall'=>'0',
        'webhook_key'=>'','daily_report_email'=>'0','update_manifest_url'=>'','update_public_key'=>'','github_repo'=>'DevlopersField/mycro','github_token'=>'',
        'recording_path'=>'/storage/emulated/0/Recordings/Call','apk_url'=>'','apk_meta'=>[],
        'landing_enabled'=>'0','landing_headline'=>'Every real-estate lead. One place. Closed on WhatsApp.',
        'landing_tagline'=>'Lead tracking, follow-ups, call recording and automations for brokers and developers.',
        'landing_whatsapp'=>'','landing_email'=>'','landing_show_app'=>'1','landing_noindex'=>'0'];
    // Only current settings are returned; legacy keys from older builds are ignored.
    return array_intersect_key(wp_parse_args((array) get_option('mycrm_settings', []), $defaults), $defaults);
}
function mycrms_app_name(): string {
    $name = trim((string) (mycrms_settings()['app_name'] ?? ''));
    return $name !== '' ? $name : 'MyCRM';
}
function mycrms_secret(string $setting, string $constant): string {
    if (defined($constant) && constant($constant)) { return (string) constant($constant); }
    return (string) (mycrms_settings()[$setting] ?? '');
}
function mycrms_whatsapp_token(): string { return mycrms_secret('whatsapp_access_token', 'MYCRM_WHATSAPP_ACCESS_TOKEN'); }
function mycrms_whatsapp_app_secret(): string { return mycrms_secret('whatsapp_app_secret', 'MYCRM_WHATSAPP_APP_SECRET'); }
function mycrms_whatsapp_verify_token(): string { return mycrms_secret('whatsapp_verify_token', 'MYCRM_WHATSAPP_VERIFY_TOKEN'); }
function mycrms_whatsapp_connected(): bool {
    $s = mycrms_settings();
    return $s['whatsapp_phone_number_id'] !== '' && mycrms_whatsapp_token() !== ''
        && $s['whatsapp_connection_status'] === 'connected';
}
function mycrms_client_ip(): string {
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    if (defined('MYCRM_TRUSTED_PROXY') && MYCRM_TRUSTED_PROXY) { // opt-in in wp-config.php only
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR'] as $h) {
            if (!empty($_SERVER[$h])) { $c = trim(explode(',', (string) $_SERVER[$h])[0]); if (filter_var($c, FILTER_VALIDATE_IP)) { return $c; } }
        }
    }
    return $ip;
}
function mycrms_audit(string $action, string $object_type = '', int $object_id = 0, string $details = ''): void {
    global $wpdb;
    $ip = mycrms_client_ip();
    $wpdb->insert(mycrms_table('audit_logs'), [
        'user_id'=>get_current_user_id(),'action'=>sanitize_key($action),
        'object_type'=>sanitize_key($object_type),'object_id'=>$object_id,
        'details'=>substr(sanitize_textarea_field($details), 0, 1000),
        'ip_hash'=>$ip ? hash_hmac('sha256', $ip, wp_salt()) : '',
        'created_at'=>mycrms_now()]);
}
function mycrms_business(): string {
    $b = mycrms_settings()['business_type'];
    return in_array($b, ['broker','developer','both'], true) ? $b : 'both';
}
function mycrms_designations(): array { return [
    'caller'=>'Caller','telecaller'=>'Telecaller','pre_sales'=>'Pre-Sales Executive',
    'sales_executive'=>'Sales Executive','broker_agent'=>'Broker Agent',
    'relationship_manager'=>'Relationship Manager','team_leader'=>'Team Leader',
    'channel_partner'=>'Channel Partner','manager'=>'Manager','owner'=>'Owner']; }
function mycrms_default_designation(string $role): string {
    return match ($role) {
        'crm_owner' => 'owner', 'crm_manager' => 'manager',
        'crm_team_leader' => 'team_leader', 'crm_channel_partner' => 'channel_partner',
        default => mycrms_business() === 'broker' ? 'broker_agent' : 'sales_executive',
    };
}
function mycrms_designation(int $uid = 0): string {
    $uid = $uid ?: get_current_user_id();
    $u = get_userdata($uid);
    $roles = $u ? (array) $u->roles : [];
    // Single source of truth: designation must be valid for the CRM role.
    // A WordPress Administrator is the CRM Owner, never a Sales Executive.
    $role = in_array('administrator', $roles, true) ? 'crm_owner' : '';
    if ($role === '') {
        foreach (mycrms_role_levels() as $r) { if (in_array($r[0], $roles, true)) { $role = $r[0]; break; } }
    }
    if ($role === '') { return 'sales_executive'; }
    $value = sanitize_key((string) get_user_meta($uid, 'mycrm_designation', true));
    return $value !== '' ? mycrms_sanitize_designation($role, $value) : mycrms_default_designation($role);
}
function mycrms_designation_label(int $uid = 0): string {
    return mycrms_designations()[mycrms_designation($uid)] ?? 'Sales Executive';
}
function mycrms_is_caller(int $uid = 0): bool {
    $uid = $uid ?: get_current_user_id();
    return mycrms_user_level($uid) === 4
        && in_array(mycrms_designation($uid), ['caller','telecaller','pre_sales'], true);
}
function mycrms_caller_stages(): array {
    return ['attempted','connected','interested','follow_up','rejected'];
}
function mycrms_can_use_stage(string $stage): bool {
    return !mycrms_is_caller() || in_array($stage, mycrms_caller_stages(), true);
}
function mycrms_sanitize_designation(string $role, string $value): string {
    $allowed = match ($role) {
        'crm_owner' => ['owner'],
        'crm_manager' => ['manager'],
        'crm_team_leader' => ['team_leader','relationship_manager'],
        'crm_channel_partner' => ['channel_partner'],
        default => ['caller','telecaller','pre_sales','sales_executive','broker_agent','relationship_manager'],
    };
    return in_array($value, $allowed, true) ? $value : mycrms_default_designation($role);
}
function mycrms_notify_assigned(int $uid, int $lead_id, int $count = 1): void {
    if ($uid <= 0) { return; }
    $lead = $lead_id > 0 ? mycrms_get_lead($lead_id) : null;
    if ($count > 1 || !$lead) { mycrms_notify_user($uid, $count . ' leads assigned to you', 'Open your leads list to see them.', 0); }
    else { mycrms_notify_user($uid, 'New lead assigned', $lead->name . ' (' . $lead->phone . ')', $lead_id); }
    if (get_user_meta($uid, 'mycrm_notify_new_lead', true) === '0') { return; }
    $u = get_userdata($uid);
    if (!$u) { return; }
    if ($count > 1 || !$lead) {
        wp_mail($u->user_email, $count . ' new leads assigned in ' . mycrms_app_name(),
            "Hi {$u->display_name},\n\n{$count} leads have been assigned to you.\nOpen: " . mycrms_url('leads'));
        return;
    }
    wp_mail($u->user_email, 'New lead assigned in ' . mycrms_app_name(),
        "Hi {$u->display_name},\n\nA lead has been assigned to you: {$lead->name} ({$lead->phone}).\nOpen: "
        . mycrms_url('leads/' . $lead_id));
}
function mycrms_user_display(int $uid): string {
    return mycrms_user_name($uid) . ' (' . mycrms_designation_label($uid) . ')';
}
function mycrms_help_texts(): array {
    return [
    'leads.search'=>'Type a name, phone number, email or city to find a lead quickly.',
    'leads.assigned'=>'Show only leads given to this team member.',
    'leads.col_followup'=>'The date you planned to contact this lead next. Red means you are late.',
    'lead.name'=>'Customer full name. Used when sending WhatsApp messages.',
    'lead.phone'=>'Main mobile number. One number can be saved only once; duplicates are blocked.',
    'lead.whatsapp'=>'Fill only if the WhatsApp number differs from the phone number.',
    'lead.bhk'=>'Number of bedrooms wanted. BHK means bedroom, hall, kitchen.',
    'lead.budget'=>'Price range the customer can spend, in rupees.',
    'lead.rejection_reason'=>'Why the customer said no. Required when stage is Rejected.',
    'lead.followup'=>'When you will contact the lead again. Required for Follow-Up stage.',
    'lead.site_visit'=>'Date and time the customer will visit the property.',
    'lead.deal_value'=>'Final price agreed with the customer. Required when the lead is Booked.',
    'lead.assigned_to'=>'The team member who owns this lead and sees it in their list.',
    'lead.consent'=>'Did the customer agree to WhatsApp messages? Choose Yes only after asking them.',
    'detail.timeline'=>'Every call, note, stage change and message for this lead, newest first.',
    'detail.matched'=>'Your listed properties that fit this lead budget, area and BHK.',
    'detail.disposition'=>'Result of the call, such as picked up, busy or wrong number.',
    'detail.duration'=>'How long the call lasted. Use 0 if nobody answered.',
    'detail.checklist'=>'Steps to complete before booking, such as KYC, token amount and agreement.',
    'calls.connect_pct'=>'Share of calls where the customer actually answered.',
    'team.role'=>'Decides what the person can see and do. Owner sees everything; Sales sees own leads.',
    'import.csv'=>'Spreadsheet saved as CSV. Needs name and phone columns. Duplicate phones are skipped.',
    'import.assign'=>'Give every imported lead to one person. Leave empty to assign later.',
    'set.landing'=>'The page visitors see before logging in. Edit its headline and contact details.',
    'set.webhook_key'=>'Secret password for lead forms. Only systems with this key can add leads.',
    'set.github'=>'Where CRM updates are downloaded from. Token needed only for private repositories.',
    'set.danger'=>'Actions here delete data and cannot be undone. Take a backup first.',
    'auto.smartlist'=>'Saved filters, like Delhi hot leads, that you can open in one click.',
    'app.pairing'=>'A one-time code you type into the phone app to link it to this CRM.',
    'app.server'=>'The web address of this CRM. Type exactly as shown in the phone app.',
    'login.user'=>'Use the email or username given to you by your owner.',
    ];
}
/** (i) help button. Output is escaped; unknown key gives an empty string. */
function mycrms_help(string $key): string {
    $all = mycrms_help_texts();
    if (!isset($all[$key])) { return ''; }
    return '<button type="button" class="hlp" data-hlp="' . esc_attr($all[$key]) . '" aria-label="Help" aria-expanded="false">'
        . '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10" fill="none" stroke="currentColor" stroke-width="2"/>'
        . '<path d="M12 11v6" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><circle cx="12" cy="7.5" r="1.3" fill="currentColor"/></svg></button>';
}
/** Quick answers shown in the floating Help panel. */
function mycrms_quick_help(): array {
    return [
    ['How do I start my day?','Open <b>Follow-Ups</b>. Clear <b>Overdue</b> first.'],
    ['How do I call a lead?','Press <b>Call</b>. Then use <b>Log Call</b> on the lead and tap what happened.'],
    ['How do I send WhatsApp?','Press <b>WhatsApp</b> on the lead. The message is filled in. If the button is missing, set WhatsApp consent to Yes.'],
    ['How do I set a reminder?','On the lead set <b>Next Follow-Up</b>, or tap a chip like <b>Today 6 pm</b>.'],
    ['How do I add a lead?','Open <b>Leads</b>, press <b>+ Add Lead</b>. Name and phone are needed.'],
    ['How do I change the stage?','Open the lead, pick a stage, press <b>Update Stage</b>. Rejected needs a reason.'],
    ['Why can I not see a lead?','You see only leads given to you. Ask your manager.'],
    ['How do I put the CRM on my phone?','Open it in your phone browser and choose <b>Add to Home Screen</b>.'],
    ];
}
function mycrms_icon(string $name): string {
    $paths = [
        'dashboard'=>'<rect x="3" y="3" width="7" height="9"/><rect x="14" y="3" width="7" height="5"/><rect x="14" y="12" width="7" height="9"/><rect x="3" y="16" width="7" height="5"/>',
        'leads'=>'<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'pipeline'=>'<path d="M3 3v18h18"/><rect x="7" y="12" width="3" height="6"/><rect x="12" y="8" width="3" height="10"/><rect x="17" y="5" width="3" height="13"/>',
        'clock'=>'<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'home'=>'<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/>',
        'phone'=>'<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.79 19.79 0 0 1 2.08 4.18 2 2 0 0 1 4.06 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/>',
        'building'=>'<rect x="4" y="2" width="16" height="20" rx="1"/><path d="M9 22v-4h6v4"/><path d="M8 6h.01M16 6h.01M12 6h.01M8 10h.01M16 10h.01M12 10h.01M8 14h.01M16 14h.01M12 14h.01"/>',
        'target'=>'<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/>',
        'chart'=>'<path d="M3 3v18h18"/><path d="m7 15 4-5 3 3 5-7"/>',
        'book'=>'<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',
        'upload'=>'<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m17 8-5-5-5 5"/><path d="M12 3v12"/>',
        'team'=>'<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'settings'=>'<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
        'user'=>'<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'search'=>'<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
        'plus'=>'<path d="M12 5v14M5 12h14"/>',
        'more'=>'<circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/>',
        'sun'=>'<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/>',
        'eye'=>'<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/>',
        'calendar'=>'<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'check'=>'<path d="M20 6 9 17l-5-5"/>',
        'menu'=>'<path d="M4 6h16M4 12h16M4 18h16"/>',
        'logout'=>'<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5M21 12H9"/>',
        'chevron-left'=>'<path d="m15 18-6-6 6-6"/>',
        'chevron-down'=>'<path d="m6 9 6 6 6-6"/>',
        'bell'=>'<path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/>',
        'message'=>'<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
    ];
    return '<svg class="icon" aria-hidden="true" viewBox="0 0 24 24">' . ($paths[$name] ?? $paths['dashboard']) . '</svg>';
}
function mycrms_business_label(): string {
    return ['broker'=>'Broker','developer'=>'Developer','both'=>'Broker + Developer'][mycrms_business()];
}
function mycrms_plural(int $count, string $singular, string $plural = ''): string {
    return $count . ' ' . ($count === 1 ? $singular : ($plural ?: $singular . 's'));
}
function mycrms_empty_state(string $icon, string $title, string $text, string $cta_label = '', string $cta_route = ''): void {
    echo '<div class="empty-state">' . mycrms_icon($icon) . '<h2>' . esc_html($title) . '</h2><p>' . esc_html($text) . '</p>';
    if ($cta_label !== '') { echo '<a class="btn" href="' . esc_url(mycrms_url($cta_route)) . '">' . esc_html($cta_label) . '</a>'; }
    echo '</div>';
}
function mycrms_month_range(string $month = ''): array {
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) { $month = current_time('Y-m'); }
    $start = $month . '-01 00:00:00';
    $end = date('Y-m-d H:i:s', strtotime($start . ' +1 month'));
    return [$month, $start, $end];
}
function mycrms_connected_dispositions(): array {
    return ['connected','interested','callback','site_visit_fixed','send_whatsapp','send_email'];
}
function mycrms_get_lead(int $id) {
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('leads') . ' WHERE id = %d', $id));
}
function mycrms_can_access_lead($lead): bool {
    if (!$lead || !mycrms_can_use()) { return false; }
    $level = mycrms_level();
    if ($level <= 2) { return true; }
    if ($level === 3) {
        return (mycrms_team_id() > 0 && (int) $lead->team_id === mycrms_team_id())
            || (int) $lead->assigned_to === get_current_user_id();
    }
    if ($level === 5) { return (int) $lead->channel_partner_id === get_current_user_id(); }
    return (int) $lead->assigned_to === get_current_user_id();
}
function mycrms_can_edit_lead($lead): bool {
    // Channel Partners may submit and view their leads, but may not change CRM workflow data.
    return mycrms_level() !== 5 && mycrms_can_access_lead($lead);
}
function mycrms_user_level(int $uid): int {
    $u = get_userdata($uid); if (!$u) { return 0; }
    if (in_array('administrator', (array) $u->roles, true) || in_array('crm_owner', (array) $u->roles, true)) { return 1; }
    if (in_array('crm_manager', (array) $u->roles, true)) { return 2; }
    if (in_array('crm_team_leader', (array) $u->roles, true)) { return 3; }
    if (in_array('crm_channel_partner', (array) $u->roles, true)) { return 5; }
    if (in_array('crm_sales', (array) $u->roles, true)) { return 4; }
    return 0;
}
function mycrms_can_manage_user(int $uid): bool {
    if ($uid <= 0 || $uid === get_current_user_id()) { return false; }
    $target = mycrms_user_level($uid);
    if ($target === 0) { return false; }
    $tu = get_userdata($uid);
    if ($tu && in_array('administrator', (array) $tu->roles, true) && !current_user_can('manage_options')) { return false; }
    if (mycrms_level() === 1 && $target === 1 && !current_user_can('manage_options')) { return false; } // owners cannot edit each other
    if (mycrms_level() === 1) { return true; }
    // Managers may manage Levels 3-5 only; never Owners, Administrators, or other Managers.
    return mycrms_level() === 2 && $target >= 3;
}
function mycrms_scope_where(string $alias = ''): array {
    $p = $alias ? $alias . '.' : '';
    $level = mycrms_level();
    if ($level <= 2) { return ['1=1', []]; }
    if ($level === 3) {
        $team = mycrms_team_id();
        if ($team <= 0) { return ["{$p}assigned_to = %d", [get_current_user_id()]]; }
        return ["(({$p}team_id = %d AND {$p}team_id > 0) OR {$p}assigned_to = %d)", [$team, get_current_user_id()]];
    }
    if ($level === 5) { return ["{$p}channel_partner_id = %d", [get_current_user_id()]]; }
    return ["{$p}assigned_to = %d", [get_current_user_id()]];
}
function mycrms_log_activity(int $lead_id, string $type, string $title, string $desc = ''): void {
    global $wpdb;
    $wpdb->insert(mycrms_table('activities'), ['lead_id'=>$lead_id,'user_id'=>get_current_user_id(),
        'type'=>$type,'title'=>$title,'description'=>$desc,'created_at'=>mycrms_now()]);
    $wpdb->update(mycrms_table('leads'), ['last_activity_at'=>mycrms_now(),'updated_at'=>mycrms_now()], ['id'=>$lead_id]);
}
function mycrms_create_followup(int $lead_id, int $uid, string $due, string $title = 'Follow-up call'): void {
    global $wpdb;
    if ($due === '' || $uid <= 0) { return; }
    $exists = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . mycrms_table('followups')
        . ' WHERE lead_id = %d AND due_at = %s AND status = %s AND title = %s', $lead_id, $due, 'pending', $title));
    if (!$exists) {
        $wpdb->insert(mycrms_table('followups'), ['lead_id'=>$lead_id,'user_id'=>$uid,'title'=>$title,
            'due_at'=>$due,'status'=>'pending','created_at'=>mycrms_now()]);
    }
}
function mycrms_user_name(int $id): string {
    if ($id <= 0) { return 'Unassigned'; }
    $u = get_userdata($id);
    return $u ? $u->display_name : ('User #' . $id);
}
function mycrms_assignable_users(): array {
    $users = get_users(['role__in'=>['crm_owner','crm_manager','crm_team_leader','crm_sales','administrator'],
        'orderby'=>'display_name']);
    $users = array_values(array_filter($users, fn($u) => get_user_meta($u->ID, 'mycrm_active', true) !== '0'));
    if (mycrms_level() === 3) {
        $team = mycrms_team_id();
        $users = array_values(array_filter($users, fn($u) => $team > 0
            ? mycrms_team_id($u->ID) === $team
            : (int) $u->ID === get_current_user_id()));
    }
    return $users;
}
function mycrms_is_assignable(int $uid): bool {
    if ($uid <= 0) { return false; }
    foreach (mycrms_assignable_users() as $u) { if ((int) $u->ID === $uid) { return true; } }
    return false;
}
function mycrms_whatsapp_number(string $number): string {
    $plus = str_starts_with(trim($number), '+');
    $n = preg_replace('/\D+/', '', $number);
    if (!$plus) {
        $n = preg_replace('/^00/', '', $n);
        if (strlen($n) === 11 && $n[0] === '0') { $n = substr($n, 1); }
        if (strlen($n) === 10) { $n = '91' . $n; }
    }
    return $n;
}
function mycrms_whatsapp_templates(): array {
    $s = mycrms_settings();
    return [
        'welcome'=>['label'=>'Welcome','text'=>$s['whatsapp_welcome_template'] ?: $s['whatsapp_template']],
        'follow_up'=>['label'=>'Follow-up','text'=>$s['whatsapp_followup_template']],
        'site_visit'=>['label'=>'Site Visit','text'=>$s['whatsapp_site_visit_template']],
        'property'=>['label'=>'Property Share','text'=>$s['whatsapp_property_template']],
    ];
}
function mycrms_render_whatsapp_template(string $type, $lead = null, $property = null): string {
    $templates = mycrms_whatsapp_templates();
    $text = $templates[$type]['text'] ?? $templates['welcome']['text'];
    $property_text = '';
    if ($property) {
        $property_text = trim($property->title . ' — ' . ($property->bhk ? $property->bhk . ' BHK, ' : '')
            . $property->location . ', ' . $property->city . '. Price: ' . mycrms_money($property->price));
    }
    return str_replace(
        ['{name}','{property}','{business_number}'],
        [$lead->name ?? 'there', $property_text, mycrms_settings()['whatsapp_business_number']],
        $text);
}
function mycrms_whatsapp_direct_link($lead, string $type = 'welcome', $property = null): string {
    $number = mycrms_whatsapp_number((string) ($lead->whatsapp ?: $lead->phone));
    return 'https://wa.me/' . $number . '?text=' . rawurlencode(mycrms_render_whatsapp_template($type, $lead, $property));
}
function mycrms_whatsapp_link($lead, string $type = 'welcome', int $property_id = 0): string {
    // Route through a nonce-protected handler so every WhatsApp action is logged.
    return add_query_arg([
        'action'=>'mycrms_whatsapp_click','lead_id'=>(int) $lead->id,
        'template'=>$type,'property_id'=>$property_id,
        '_wpnonce'=>wp_create_nonce('mycrms_whatsapp_click_' . (int) $lead->id),
    ], admin_url('admin-post.php'));
}
function mycrms_redirect(string $route, array $args = []): void {
    wp_safe_redirect(mycrms_url($route, $args)); exit;
}
function mycrms_teams(): array {
    global $wpdb;
    return $wpdb->get_results('SELECT * FROM ' . mycrms_table('teams') . ' ORDER BY name ASC');
}

/* ---------------- Activation ---------------- */
register_activation_hook(__FILE__, 'mycrms_activate');
add_filter('cron_schedules', function ($schedules) {
    $schedules['mycrms_minute'] = ['interval'=>60,'display'=>'Every minute (MyCRM automation)'];
    return $schedules;
});
/* dbDelta only reads ONE column per line; split every top-level definition onto its own line first. */
function mycrms_dbdelta(string $sql) {
    if (preg_match('/^(CREATE TABLE\s+\S+\s*)\((.*)\)([^)]*)$/s', trim($sql), $m)) {
        $parts = []; $buf = ''; $depth = 0; $quote = false;
        foreach (str_split($m[2]) as $ch) {
            if ($ch === "'") { $quote = !$quote; }
            if (!$quote) { if ($ch === '(') { $depth++; } elseif ($ch === ')') { $depth--; } }
            if ($ch === ',' && $depth === 0 && !$quote) { $parts[] = trim($buf); $buf = ''; continue; }
            $buf .= $ch;
        }
        if (trim($buf) !== '') { $parts[] = trim($buf); }
        $sql = $m[1] . "(\n" . implode(",\n", $parts) . "\n)" . rtrim($m[3], '; ') . ';';
    }
    return dbDelta($sql);
}
function mycrms_activate(): void {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    $leads = mycrms_table('leads'); $act = mycrms_table('activities');
    $calls = mycrms_table('calls'); $fups = mycrms_table('followups');
    $props = mycrms_table('properties'); $projects = mycrms_table('projects');
    $teams = mycrms_table('teams'); $audit = mycrms_table('audit_logs'); $targets = mycrms_table('targets');
    $workflows = mycrms_table('workflows'); $wf_versions = mycrms_table('workflow_versions');
    $wf_runs = mycrms_table('workflow_runs'); $wf_steps = mycrms_table('workflow_steps');
    $lead_tags = mycrms_table('lead_tags'); $notifications = mycrms_table('notifications');
    $smart_lists = mycrms_table('smart_lists'); $devices = mycrms_table('devices'); $media = mycrms_table('media');
    mycrms_dbdelta("CREATE TABLE $leads (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(190) NOT NULL,
        phone VARCHAR(32) NOT NULL, whatsapp VARCHAR(32) DEFAULT '', email VARCHAR(190) DEFAULT '',
        city VARCHAR(120) DEFAULT '', company VARCHAR(190) DEFAULT '', source VARCHAR(60) DEFAULT 'manual',
        campaign VARCHAR(190) DEFAULT '', product_interest VARCHAR(190) DEFAULT '', budget VARCHAR(80) DEFAULT '',
        stage VARCHAR(40) NOT NULL DEFAULT 'new', disposition VARCHAR(60) DEFAULT '',
        rejection_reason VARCHAR(60) DEFAULT '', deal_value DECIMAL(14,2) DEFAULT 0,
        assigned_to BIGINT UNSIGNED DEFAULT 0, created_by BIGINT UNSIGNED DEFAULT 0,
        team_id BIGINT UNSIGNED DEFAULT 0, channel_partner_id BIGINT UNSIGNED DEFAULT 0,
        project_id BIGINT UNSIGNED DEFAULT 0, requirement_type VARCHAR(20) DEFAULT 'buy',
        property_type VARCHAR(40) DEFAULT '', bhk VARCHAR(20) DEFAULT '',
        budget_min DECIMAL(14,2) DEFAULT 0, budget_max DECIMAL(14,2) DEFAULT 0,
        preferred_location VARCHAR(190) DEFAULT '', project_interest VARCHAR(190) DEFAULT '',
        site_visit_at DATETIME DEFAULT NULL, next_followup_at DATETIME DEFAULT NULL,
        whatsapp_opt_in TINYINT(1) NOT NULL DEFAULT 0, whatsapp_consent_status VARCHAR(20) NOT NULL DEFAULT 'unknown', whatsapp_consent_source VARCHAR(60) DEFAULT '', whatsapp_consent_at DATETIME DEFAULT NULL, visit_feedback TEXT, booking_checklist TEXT, archived TINYINT(1) NOT NULL DEFAULT 0, email_opt_out TINYINT(1) NOT NULL DEFAULT 0,
        booked_at DATETIME DEFAULT NULL, site_visit_done_at DATETIME DEFAULT NULL,
        site_visit_done_by BIGINT UNSIGNED DEFAULT 0,
        last_activity_at DATETIME DEFAULT NULL, notes TEXT,
        created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
        PRIMARY KEY  (id), KEY phone (phone), KEY assigned_stage (assigned_to, stage),
        KEY stage (stage), KEY next_followup (next_followup_at), KEY source (source),
        KEY team_id (team_id), KEY channel_partner_id (channel_partner_id),
        KEY booked_at (booked_at), KEY site_visit_done_at (site_visit_done_at),
        KEY created_at (created_at),
        KEY site_visit_at (site_visit_at)) $charset;");
    mycrms_dbdelta("CREATE TABLE $act (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, lead_id BIGINT UNSIGNED NOT NULL,
        user_id BIGINT UNSIGNED DEFAULT 0, type VARCHAR(40) NOT NULL, title VARCHAR(255) NOT NULL,
        description TEXT, old_value VARCHAR(120) DEFAULT '', new_value VARCHAR(120) DEFAULT '',
        created_at DATETIME NOT NULL, PRIMARY KEY  (id), KEY lead_id (lead_id),
        KEY type_created (type, created_at)) $charset;");
    mycrms_dbdelta("CREATE TABLE $calls (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, lead_id BIGINT UNSIGNED NOT NULL,
        user_id BIGINT UNSIGNED DEFAULT 0, direction VARCHAR(20) DEFAULT 'outgoing',
        disposition VARCHAR(60) DEFAULT '', duration_seconds INT DEFAULT 0, notes TEXT,
        recording_url VARCHAR(500) DEFAULT '', provider VARCHAR(60) DEFAULT 'manual',
        provider_call_id VARCHAR(120) DEFAULT '', recording_file VARCHAR(190) DEFAULT '', consent TINYINT(1) NOT NULL DEFAULT 0, device_id BIGINT UNSIGNED DEFAULT 0, called_at DATETIME NOT NULL,
        created_at DATETIME NOT NULL, PRIMARY KEY  (id), KEY lead_id (lead_id), KEY user_id (user_id),
        KEY user_called (user_id, called_at), KEY called_at (called_at)) $charset;");
    mycrms_dbdelta("CREATE TABLE $fups (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, lead_id BIGINT UNSIGNED NOT NULL,
        user_id BIGINT UNSIGNED NOT NULL, title VARCHAR(255) DEFAULT 'Follow-up call',
        due_at DATETIME NOT NULL, status VARCHAR(20) DEFAULT 'pending', outcome VARCHAR(255) DEFAULT '',
        completed_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL,
        PRIMARY KEY  (id), KEY user_status_due (user_id, status, due_at), KEY lead_id (lead_id),
        KEY status_due (status, due_at)) $charset;");
    mycrms_dbdelta("CREATE TABLE $props (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, title VARCHAR(255) NOT NULL,
        listing_type VARCHAR(20) DEFAULT 'sale', property_type VARCHAR(40) DEFAULT '',
        bhk VARCHAR(20) DEFAULT '', price DECIMAL(14,2) DEFAULT 0, city VARCHAR(120) DEFAULT '',
        location VARCHAR(190) DEFAULT '', project_name VARCHAR(190) DEFAULT '',
        project_id BIGINT UNSIGNED DEFAULT 0, unit_no VARCHAR(60) DEFAULT '', floor VARCHAR(40) DEFAULT '',
        area_sqft DECIMAL(10,2) DEFAULT 0, photos TEXT, status VARCHAR(30) DEFAULT 'available',
        description TEXT, created_by BIGINT UNSIGNED DEFAULT 0,
        created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
        PRIMARY KEY  (id), KEY status (status), KEY project_id (project_id), KEY city (city)) $charset;");
    mycrms_dbdelta("CREATE TABLE $projects (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(255) NOT NULL,
        developer_name VARCHAR(190) DEFAULT '', city VARCHAR(120) DEFAULT '',
        location VARCHAR(190) DEFAULT '', possession_date VARCHAR(60) DEFAULT '',
        status VARCHAR(40) DEFAULT 'active', description TEXT,
        created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, PRIMARY KEY  (id)) $charset;");
    mycrms_dbdelta("CREATE TABLE $teams (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(190) NOT NULL,
        leader_id BIGINT UNSIGNED DEFAULT 0, created_at DATETIME NOT NULL, PRIMARY KEY  (id)) $charset;");
    mycrms_dbdelta("CREATE TABLE $audit (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, user_id BIGINT UNSIGNED DEFAULT 0,
        action VARCHAR(80) NOT NULL, object_type VARCHAR(60) DEFAULT '', object_id BIGINT UNSIGNED DEFAULT 0,
        details TEXT, ip_hash VARCHAR(64) DEFAULT '', created_at DATETIME NOT NULL,
        PRIMARY KEY  (id), KEY action_created (action, created_at), KEY user_id (user_id)) $charset;");
    mycrms_dbdelta("CREATE TABLE $targets (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        team_id BIGINT UNSIGNED NOT NULL DEFAULT 0, period_month CHAR(7) NOT NULL,
        calls_target INT NOT NULL DEFAULT 0, connected_target INT NOT NULL DEFAULT 0,
        site_visits_target INT NOT NULL DEFAULT 0, bookings_target INT NOT NULL DEFAULT 0,
        revenue_target DECIMAL(14,2) NOT NULL DEFAULT 0, created_by BIGINT UNSIGNED DEFAULT 0,
        created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
        PRIMARY KEY  (id), UNIQUE KEY user_team_period (user_id, team_id, period_month),
        KEY period_month (period_month), KEY team_id (team_id)) $charset;");
    if (get_option('mycrms_bf_version') !== MYCRMS_VERSION) { // heavy backfill runs once per version, not on every call
    // Reliable backfill only: use recorded stage-change activity timestamps.
    $wpdb->query("UPDATE $leads l JOIN (SELECT lead_id, MIN(created_at) at FROM $act WHERE type='stage' AND title LIKE '%Booked / Won%' GROUP BY lead_id) a ON a.lead_id=l.id SET l.booked_at=a.at WHERE l.booked_at IS NULL AND l.stage='booked'");
    $wpdb->query("UPDATE $leads l JOIN (SELECT lead_id, MIN(created_at) at, MIN(user_id) uid FROM $act WHERE type='stage' AND title LIKE '%Site Visit Done%' GROUP BY lead_id) a ON a.lead_id=l.id SET l.site_visit_done_at=a.at, l.site_visit_done_by=a.uid WHERE l.site_visit_done_at IS NULL");
    $wpdb->query("UPDATE $leads SET whatsapp_opt_in=1 WHERE whatsapp_consent_status='opted_in'");
    $wpdb->query("UPDATE $leads SET whatsapp_opt_in=0 WHERE whatsapp_consent_status<>'opted_in'");
    // booked_at only counts while the lead is actually Booked; clear it when
    // the stage has moved on so Dashboard/Targets KPIs reconcile with stage.
    $wpdb->query("UPDATE $leads SET booked_at=NULL WHERE stage<>'booked' AND booked_at IS NOT NULL");
    $wpdb->query("UPDATE $leads SET booked_at=updated_at WHERE booked_at IS NULL AND stage='booked'");
    $wpdb->query("UPDATE $leads SET site_visit_done_at=updated_at, site_visit_done_by=assigned_to WHERE site_visit_done_at IS NULL AND stage='site_visit_done'");
        update_option('mycrms_bf_version', MYCRMS_VERSION, false);
    }
    mycrms_dbdelta("CREATE TABLE $workflows (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(190) NOT NULL, description TEXT,
        status VARCHAR(20) NOT NULL DEFAULT 'draft', trigger_type VARCHAR(60) NOT NULL,
        graph_json LONGTEXT NOT NULL, version INT NOT NULL DEFAULT 1, is_preset TINYINT(1) DEFAULT 0,
        created_by BIGINT UNSIGNED DEFAULT 0, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
        PRIMARY KEY  (id), KEY status_trigger (status, trigger_type)) $charset;");
    mycrms_dbdelta("CREATE TABLE $wf_versions (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, workflow_id BIGINT UNSIGNED NOT NULL,
        version INT NOT NULL, graph_json LONGTEXT NOT NULL, created_by BIGINT UNSIGNED DEFAULT 0,
        created_at DATETIME NOT NULL, PRIMARY KEY  (id), KEY workflow_version (workflow_id, version)) $charset;");
    mycrms_dbdelta("CREATE TABLE $wf_runs (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, workflow_id BIGINT UNSIGNED NOT NULL,
        lead_id BIGINT UNSIGNED NOT NULL, status VARCHAR(30) NOT NULL DEFAULT 'running',
        current_node VARCHAR(80) DEFAULT '', context_json LONGTEXT, event_key VARCHAR(190) DEFAULT '',
        wait_event VARCHAR(60) DEFAULT '', next_run_at DATETIME DEFAULT NULL, timeout_at DATETIME DEFAULT NULL,
        attempts INT NOT NULL DEFAULT 0, step_count INT NOT NULL DEFAULT 0, depth INT NOT NULL DEFAULT 0,
        started_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, completed_at DATETIME DEFAULT NULL,
        PRIMARY KEY  (id), UNIQUE KEY event_key (event_key), KEY status_next (status, next_run_at),
        KEY workflow_lead (workflow_id, lead_id), KEY wait_event (wait_event, status)) $charset;");
    mycrms_dbdelta("CREATE TABLE $wf_steps (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, run_id BIGINT UNSIGNED NOT NULL,
        node_id VARCHAR(80) NOT NULL, node_type VARCHAR(60) NOT NULL, status VARCHAR(30) NOT NULL,
        message TEXT, created_at DATETIME NOT NULL, PRIMARY KEY  (id), KEY run_id (run_id)) $charset;");
    mycrms_dbdelta("CREATE TABLE $lead_tags (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, lead_id BIGINT UNSIGNED NOT NULL,
        tag VARCHAR(80) NOT NULL, created_by BIGINT UNSIGNED DEFAULT 0, created_at DATETIME NOT NULL,
        PRIMARY KEY  (id), UNIQUE KEY lead_tag (lead_id, tag), KEY tag (tag)) $charset;");
    mycrms_dbdelta("CREATE TABLE $notifications (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, user_id BIGINT UNSIGNED NOT NULL,
        title VARCHAR(255) NOT NULL, body TEXT, lead_id BIGINT UNSIGNED DEFAULT 0,
        is_read TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME NOT NULL,
        PRIMARY KEY  (id), KEY user_read (user_id, is_read, created_at)) $charset;");
    mycrms_dbdelta("CREATE TABLE $smart_lists (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(190) NOT NULL, filters_json TEXT NOT NULL,
        created_by BIGINT UNSIGNED DEFAULT 0, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
        PRIMARY KEY  (id)) $charset;");
    mycrms_dbdelta("CREATE TABLE $devices (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, user_id BIGINT UNSIGNED NOT NULL,
        name VARCHAR(190) DEFAULT '', platform VARCHAR(40) DEFAULT 'android',
        token_hash VARCHAR(128) DEFAULT '', pairing_code_hash VARCHAR(128) DEFAULT '',
        pairing_expires_at DATETIME DEFAULT NULL, last_seen_at DATETIME DEFAULT NULL,
        status VARCHAR(20) DEFAULT 'pending', created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
        PRIMARY KEY  (id), KEY user_id (user_id), KEY status (status)) $charset;");
    mycrms_dbdelta("CREATE TABLE $media (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, entity_type VARCHAR(40) NOT NULL,
        entity_id BIGINT UNSIGNED NOT NULL, role VARCHAR(40) NOT NULL DEFAULT 'gallery',
        attachment_id BIGINT UNSIGNED DEFAULT 0, url TEXT, alt_text VARCHAR(255) DEFAULT '',
        sort_order INT NOT NULL DEFAULT 0, is_cover TINYINT(1) NOT NULL DEFAULT 0,
        created_by BIGINT UNSIGNED DEFAULT 0, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
        PRIMARY KEY  (id), KEY entity (entity_type, entity_id, role), KEY attachment_id (attachment_id)) $charset;");
    if (function_exists('mycrms_seed_presets')) {
        try { mycrms_seed_presets(); }
        catch (Throwable $e) { error_log('MyCRM activation preset seeding failed: ' . $e->getMessage()); }
    }
    $roles = [
        'crm_owner'=>['CRM Owner',['read'=>true,'crm_use'=>true,'crm_owner_access'=>true,'crm_manage_all'=>true]],
        'crm_manager'=>['CRM Manager',['read'=>true,'crm_use'=>true,'crm_manage_all'=>true]],
        'crm_team_leader'=>['CRM Team Leader',['read'=>true,'crm_use'=>true,'crm_manage_team'=>true]],
        'crm_sales'=>['CRM Sales Executive',['read'=>true,'crm_use'=>true]],
        'crm_channel_partner'=>['CRM Channel Partner',['read'=>true,'crm_use'=>true,'crm_cp'=>true]],
    ];
    foreach ($roles as $key => $role) {
        if (!get_role($key)) { add_role($key, $role[0], $role[1]); }
        $existing = get_role($key);
        if ($existing) { foreach ($role[1] as $cap => $grant) { if ($grant) { $existing->add_cap($cap); } } }
    }
    $admin = get_role('administrator');
    if ($admin) { foreach (['crm_use','crm_owner_access','crm_manage_all'] as $cap) { $admin->add_cap($cap); } }
    $s = mycrms_settings();
    if (empty($s['webhook_key'])) { $s['webhook_key'] = wp_generate_password(32,false); }
    if (empty($s['whatsapp_verify_token']) && !defined('MYCRM_WHATSAPP_VERIFY_TOKEN')) { $s['whatsapp_verify_token'] = wp_generate_password(32,false); }
    update_option('mycrm_settings',$s,false);
    // Rewrite rules can only be registered after WordPress initializes $wp_rewrite
    // (init). During activation/upgrade on plugins_loaded it may still be null,
    // so defer the flush to init instead of fataling.
    if (mycrms_rewrite_ready()) { mycrms_add_rewrite(); flush_rewrite_rules(); }
    else { update_option('mycrms_flush_rewrite', 1); }
    if (!wp_next_scheduled('mycrms_daily_report')) { wp_schedule_event(time(),'daily','mycrms_daily_report'); }
    if (!wp_next_scheduled('mycrms_automation_tick')) { wp_schedule_event(time() + 60,'mycrms_minute','mycrms_automation_tick'); }
    update_option('mycrms_version', MYCRMS_VERSION);
}
register_deactivation_hook(__FILE__, function () {
    wp_clear_scheduled_hook('mycrms_daily_report'); wp_clear_scheduled_hook('mycrms_automation_tick');
    if (mycrms_rewrite_ready()) { flush_rewrite_rules(); }
});
function mycrms_db_error(string $context): string {
    global $wpdb;
    $error = trim((string) $wpdb->last_error);
    if ($error === '') { return ''; }
    error_log('MyCRM database error during ' . $context . ': ' . $error);
    return 'Database error during ' . $context . ': ' . $error;
}
function mycrms_schema_self_check(): void {
    try { mycrms_schema_self_check_inner(); } catch (Throwable $e) { error_log('MyCRM schema check failed: ' . $e->getMessage()); }
}
function mycrms_schema_self_check_inner(): void {
    global $wpdb;
    if (in_array(basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')), ['plugins.php','admin-ajax.php','admin-post.php'], true)) { return; }
    static $checked = false;
    if ($checked) { return; }
    $checked = true;
    // Do not trust the version option alone: an upgraded DB can be missing
    // columns (e.g. whatsapp_consent_status), which silently broke list
    // queries that select them while COUNT(*) badges still worked.
    if (get_option('mycrms_version') === MYCRMS_VERSION && get_transient('mycrms_schema_ok')) { return; }
    if (get_transient('mycrms_schema_check_lock')) { return; }
    set_transient('mycrms_schema_check_lock', 1, 5 * MINUTE_IN_SECONDS);
    $required_tables = ['leads','activities','calls','followups','properties','projects','teams',
        'audit_logs','targets','workflows','workflow_versions','workflow_runs','workflow_steps',
        'lead_tags','notifications','smart_lists','devices','media'];
    $missing = false;
    foreach ($required_tables as $table) {
        $full = mycrms_table($table);
        $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$full));
        if ($exists !== $full) { $missing = true; break; }
    }
    if (!$missing) {
        $required_columns = [
            'leads'=>['booked_at','site_visit_done_at','site_visit_done_by','email_opt_out','whatsapp_consent_status','whatsapp_consent_source','whatsapp_consent_at','visit_feedback','booking_checklist','archived'],
            'calls'=>['consent','device_id','recording_file'],
        ];
        foreach ($required_columns as $table => $columns) {
            $existing = $wpdb->get_col('SHOW COLUMNS FROM ' . mycrms_table($table));
            foreach ($columns as $column) {
                if (!in_array($column,$existing,true)) { $missing = true; break 2; }
            }
        }
    }
    if ($missing || get_option('mycrms_version') !== MYCRMS_VERSION) {
        mycrms_activate();
        $o = get_option('mycrm_settings'); if ($o !== false) { update_option('mycrm_settings', $o, false); } // secrets must not autoload on every request
    }
    if (!$missing) { set_transient('mycrms_schema_ok', 1, 12 * HOUR_IN_SECONDS); }
}
add_action('admin_init','mycrms_schema_self_check',5);
add_action('init', function () {
    // Repair a missing-column DB before rendering /crm/ pages too (throttled
    // inside the check; no work once the schema is verified).
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    if (str_contains($uri, '/crm/') || str_ends_with(rtrim($uri, '/'), '/crm')) {
        mycrms_schema_self_check();
    }
}, 5);
add_action('plugins_loaded', function () {
    load_plugin_textdomain('mycrm-standalone', false, dirname(plugin_basename(__FILE__)) . '/languages');
    // Additive upgrade path: existing data is preserved; dbDelta adds new columns/tables only.
    // Activation/upgrade runs on admin_init only, never on every frontend request.
});

/* ---------------- Routing ---------------- */
function mycrms_rewrite_ready(): bool {
    global $wp_rewrite;
    return isset($wp_rewrite) && $wp_rewrite instanceof WP_Rewrite;
}
function mycrms_add_rewrite(): void {
    if (!mycrms_rewrite_ready()) { return; }
    add_rewrite_rule('^crm/?$', 'index.php?mycrm_route=', 'top');
    add_rewrite_rule('^crm/(.+?)/?$', 'index.php?mycrm_route=$matches[1]', 'top');
}
add_action('init', 'mycrms_add_rewrite');
add_action('init', function () {
    if (get_option('mycrms_flush_rewrite')) {
        delete_option('mycrms_flush_rewrite');
        if (mycrms_rewrite_ready()) { mycrms_add_rewrite(); flush_rewrite_rules(); }
    }
}, 20);
add_filter('query_vars', function ($vars) { $vars[] = 'mycrm_route'; return $vars; });
add_filter('template_include', function ($template) {
    $route = get_query_var('mycrm_route', null);
    if ($route === null) { return $template; }
    if (in_array(trim((string) $route, '/'), ['manifest.webmanifest','sw.js','offline'], true)) { mycrms_pwa_output(trim((string) $route, '/')); }
    if (trim((string) $route, '/') === 'app.apk') { mycrms_apk_output(); }
    mycrms_render_app((string) $route); exit;
});
add_action('after_setup_theme', function () {
    if (is_user_logged_in() && mycrms_can_use() && !current_user_can('manage_options')) { show_admin_bar(false); }
});
add_action('admin_init', function () {
    if (!is_user_logged_in() || current_user_can('manage_options') || !mycrms_can_use()) { return; }
    $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if (in_array($script, ['admin-ajax.php','admin-post.php'], true)) { return; }
    wp_safe_redirect(mycrms_url()); exit;
});
add_filter('authenticate', function ($user) {
    if ($user instanceof WP_User && get_user_meta($user->ID,'mycrm_active',true) === '0') {
        return new WP_Error('mycrm_inactive','Your CRM account is deactivated. Contact your manager.');
    }
    return $user;
}, 30);

/* ---------------- UI helpers ---------------- */
function mycrms_request_text(array $source, string $key, string $default = ''): string {
    $value = $source[$key] ?? $default;
    return is_scalar($value) ? sanitize_text_field(wp_unslash((string) $value)) : $default;
}
function mycrms_request_textarea(array $source, string $key, string $default = ''): string {
    $value = $source[$key] ?? $default;
    return is_scalar($value) ? sanitize_textarea_field(wp_unslash((string) $value)) : $default;
}
function mycrms_request_key(array $source, string $key, string $default = ''): string {
    $value = $source[$key] ?? $default;
    return is_scalar($value) ? sanitize_key((string) $value) : $default;
}
function mycrms_request_email(array $source, string $key): string {
    $value = $source[$key] ?? '';
    return is_scalar($value) ? sanitize_email(wp_unslash((string) $value)) : '';
}
function mycrms_e($v): string { return esc_html((string) $v); }
function mycrms_flash_key(): string {
    $identity = get_current_user_id() ? 'u' . get_current_user_id()
        : 'ip' . hash_hmac('sha256', mycrms_client_ip(), wp_salt());
    return 'mycrms_flash_' . substr(hash('sha256', $identity), 0, 24);
}
function mycrms_set_flash(string $msg, bool $err = false): void {
    set_transient(mycrms_flash_key(), ['msg'=>substr($msg, 0, 500),'err'=>$err], 120);
}
function mycrms_get_flash(): ?array {
    $flash = get_transient(mycrms_flash_key());
    if (!$flash) { return null; }
    delete_transient(mycrms_flash_key());
    return is_array($flash) ? $flash : null;
}
function mycrms_notice_redirect(string $route, string $msg, bool $err = false, array $args = []): void {
    mycrms_set_flash($msg, $err);
    mycrms_redirect($route, $args);
}
function mycrms_back(string $fallback, string $msg, bool $err = false): void {
    mycrms_set_flash($msg, $err);
    $ref = wp_get_referer();
    if ($ref) { wp_safe_redirect(remove_query_arg(['notice','err'], $ref)); exit; }
    mycrms_redirect($fallback);
}
function mycrms_render_flash(): void {
    $flash = mycrms_get_flash();
    if ($flash && !empty($flash['msg'])) {
        echo '<div class="toast ' . (!empty($flash['err']) ? 'toast-error' : 'toast-ok') . '" role="status">'
            . esc_html((string) $flash['msg']) . '</div>';
    }
}
function mycrms_check_nonce(string $action): void {
    if (!isset($_POST['_wpnonce']) || !wp_verify_nonce(mycrms_request_text($_POST, '_wpnonce'), $action)) {
        wp_die('Security check failed. Please go back and try again.');
    }
    if (!mycrms_can_use()) { wp_die('No CRM access.'); }
}
function mycrms_select(string $name, array $options, string $current = '', string $empty = '', string $attrs = ''): void {
    echo '<select name="' . esc_attr($name) . '" ' . $attrs . '>';
    if ($empty !== '') { echo '<option value="">' . esc_html($empty) . '</option>'; }
    foreach ($options as $k => $label) {
        echo '<option value="' . esc_attr((string) $k) . '"' . selected($current, (string) $k, false) . '>' . esc_html((string) $label) . '</option>';
    }
    echo '</select>';
}
function mycrms_stage_badge(string $stage): string {
    $label = mycrms_stages()[$stage] ?? $stage;
    return '<span class="badge stage-' . esc_attr($stage) . '">' . esc_html($label) . '</span>';
}
/** Rule-based lead temperature (no AI): Hot / Warm / Cold from stage, recency, intent signals. */
function mycrms_lead_score($lead): array {
    $stage = (string) ($lead->stage ?? '');
    if (in_array($stage, ['booked','rejected','junk'], true)) { return ['score'=>0,'label'=>'','why'=>'']; }
    $pts = ['new'=>10,'assigned'=>12,'attempted'=>15,'connected'=>30,'interested'=>45,'follow_up'=>40,'site_visit_scheduled'=>60,'site_visit_done'=>70,'negotiation'=>80,'nurture'=>8][$stage] ?? 10;
    $why = [ucfirst(str_replace('_',' ',$stage)) . " +$pts"];
    $now = current_time('timestamp');
    $act = strtotime((string) ($lead->last_activity_at ?: $lead->created_at ?: 'now'));
    $days = max(0, (int) floor(($now - $act) / 86400));
    if ($days <= 2) { $pts += 15; $why[] = 'active in last 2 days +15'; }
    elseif ($days > 14) { $pts -= 20; $why[] = "quiet $days days -20"; }
    elseif ($days > 7) { $pts -= 10; $why[] = "quiet $days days -10"; }
    if (!empty($lead->site_visit_at) && strtotime((string) $lead->site_visit_at) > $now - 86400) { $pts += 10; $why[] = 'site visit booked +10'; }
    if ((float) ($lead->budget_max ?? 0) > 0) { $pts += 5; $why[] = 'budget known +5'; }
    if (!empty($lead->next_followup_at) && strtotime((string) $lead->next_followup_at) < $now - 3 * 86400) { $pts -= 10; $why[] = 'follow-up overdue -10'; }
    if (in_array((string) ($lead->source ?? ''), ['referral','walk_in','walkin'], true)) { $pts += 8; $why[] = 'referral/walk-in +8'; }
    $pts = max(0, min(100, $pts));
    return ['score'=>$pts,'label'=>$pts >= 65 ? 'Hot' : ($pts >= 35 ? 'Warm' : 'Cold'),'why'=>implode(', ', $why)];
}
function mycrms_temp_badge($lead): string {
    $r = mycrms_lead_score($lead);
    if ($r['label'] === '') { return ''; }
    return '<span class="temp temp-' . strtolower($r['label']) . '" title="' . esc_attr('Score ' . $r['score'] . ': ' . $r['why']) . '">' . esc_html($r['label']) . '</span>';
}
/** Largest recording upload this server will really accept (PHP limits can be far below 25 MB). */
function mycrms_max_upload(): int {
    $ini = fn(string $k) => (int) wp_convert_hr_to_bytes((string) ini_get($k));
    $caps = array_filter([25 * MB_IN_BYTES, $ini('upload_max_filesize'), $ini('post_max_size')], fn($n) => $n > 0);
    return (int) min($caps);
}
function mycrms_money($v): string {
    $v = (float) $v; if ($v <= 0) { return '—'; }
    if ($v >= 9995000) { $v = max($v, 10000000); } // 99.99 L rounds up to 1 Cr, never "100 L"
    if ($v >= 10000000) { return '₹' . rtrim(rtrim(number_format($v/10000000,2),'0'),'.') . ' Cr'; }
    if ($v >= 100000) { return '₹' . rtrim(rtrim(number_format($v/100000,2),'0'),'.') . ' L'; }
    return '₹' . number_format($v);
}
function mycrms_timezone(): DateTimeZone {
    $tz = wp_timezone();
    return $tz->getName() === 'UTC' ? new DateTimeZone('Asia/Kolkata') : $tz;
}
function mycrms_dt($v): string {
    if (!$v || $v === '0000-00-00 00:00:00') { return '—'; }
    // Stored datetimes are WordPress local wall-clock values. Parse them in the
    // site timezone instead of server timezone to avoid UTC/IST display offset.
    $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s',(string) $v,mycrms_timezone());
    if (!$dt) {
        $dt = new DateTimeImmutable((string) $v,mycrms_timezone());
    }
    return wp_date('d M Y, g:i a',$dt->getTimestamp(),mycrms_timezone());
}
function mycrms_input_dt($v): string {
    if (!$v) { return ''; }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s',(string) $v,mycrms_timezone());
    return $dt ? $dt->format('Y-m-d\TH:i') : '';
}
function mycrms_clean_dt($v): ?string {
    $v = sanitize_text_field((string) $v); if ($v === '') { return null; }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d\TH:i',$v,mycrms_timezone())
        ?: DateTimeImmutable::createFromFormat('Y-m-d H:i:s',$v,mycrms_timezone());
    return $dt ? $dt->format('Y-m-d H:i:s') : null;
}
function mycrms_consent_status($lead): string {
    $status = sanitize_key((string) ($lead->whatsapp_consent_status ?? 'unknown'));
    return in_array($status,['unknown','opted_in','opted_out'],true) ? $status : 'unknown';
}
function mycrms_is_opted_out($lead): bool { return mycrms_consent_status($lead) === 'opted_out'; }
function mycrms_can_whatsapp($lead): bool { return mycrms_consent_status($lead) === 'opted_in'; }
function mycrms_consent_label($lead): string {
    return ['unknown'=>'Consent unknown','opted_in'=>'Opted in','opted_out'=>'Opted out'][mycrms_consent_status($lead)];
}
function mycrms_phone_key(string $phone): string {
    $d = preg_replace('/\D+/', '', $phone);
    return strlen($d) > 10 ? substr($d, -10) : $d;
}
function mycrms_find_duplicate(string $phone, int $exclude = 0) {
    global $wpdb; $key = mycrms_phone_key($phone); if (strlen($key) < 7) { return null; }
    $clean = fn(string $c) => 'REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(' . $c . ',\' \',\'\'),\'-\',\'\'),\'+\',\'\'),\'(\',\'\'),\')\',\'\'),\'.\',\'\')';
    // 10+ digit keys match as a suffix (country code tolerated); shorter keys must match exactly.
    $op = strlen($key) >= 10 ? 'LIKE' : '=';
    $val = strlen($key) >= 10 ? '%' . $wpdb->esc_like($key) : $key;
    return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('leads')
        . ' WHERE id != %d AND (' . $clean('phone') . " $op %s OR " . $clean('whatsapp') . " $op %s) LIMIT 1",
        $exclude, $val, $val));
}
function mycrms_menu(): array {
    $level = mycrms_level(); $biz = mycrms_business();
    $m = [['','Dashboard','dashboard'],['leads','Leads','leads'],['pipeline','Pipeline','pipeline'],
        ['follow-ups','Follow-Ups','clock'],['site-visits','Site Visits','calendar'],['calls','Call Reports','phone'],
        ['properties','Properties','home']];
    if ($biz !== 'broker') { $m[] = ['projects','Projects','building']; }
    if ($level <= 3) { $m[] = ['targets','Targets','target']; $m[] = ['automations','Automations','pipeline']; }
    if ($level <= 4) { $m[] = ['reports','Reports','chart']; }
    if ($level <= 4) { $m[] = ['call-app','Mobile App','phone']; }
    if ($level <= 2) { $m[] = ['import','Import','upload']; $m[] = ['team','Team','team']; }
    if ($level === 1) { $m[] = ['settings','Settings','settings']; }
    $m[] = ['guide','Guide','book']; $m[] = ['profile','Profile','user'];
    if ($level === 5) { $m = [['','Dashboard','dashboard'],['leads','My Leads','leads'],['properties','Properties','home']];
        if ($biz !== 'broker') { $m[] = ['projects','Projects','building']; }
        $m[] = ['guide','Guide','book']; $m[] = ['profile','Profile','user']; }
    return $m;
}
function mycrms_role_label(int $uid = 0): string {
    $u = $uid ? get_userdata($uid) : wp_get_current_user();
    if (!$u) { return ''; }
    if (in_array('administrator', (array) $u->roles, true)) { return 'Administrator'; }
    foreach (mycrms_role_levels() as $lvl => $r) { if (in_array($r[0], (array) $u->roles, true)) { return $r[1]; } }
    return 'User';
}

/* ---------------- App shell / router ---------------- */
function mycrms_render_app(string $route): void {
    $route = trim($route, '/');
    $parts = $route === '' ? [] : explode('/', $route);
    $page = $parts[0] ?? '';
    if ($page === 'login') { mycrms_login_page(); return; }
    if (!is_user_logged_in()) { mycrms_redirect('login'); }
    if (!mycrms_can_use()) {
        mycrms_head('No Access');
        echo '<div class="login-wrap"><div class="login-card"><h1>MyCRM</h1><p>Your account does not have CRM access. Contact your manager.</p><p><a class="btn" href="' . esc_url(wp_logout_url(mycrms_url('login'))) . '">Logout</a></p></div></div>';
        mycrms_foot(); return;
    }
    $level = mycrms_level();
    $gates = ['team'=>2,'import'=>2,'settings'=>1,'reports'=>4,'targets'=>3,'automations'=>3,'call-app'=>4];
    if (isset($gates[$page]) && $level > $gates[$page]) { mycrms_notice_redirect('', 'You do not have access to that screen.', true); }
    if ($page === 'projects' && mycrms_business() === 'broker') { mycrms_notice_redirect('', 'Projects module is off in Broker mode. Change Business Type in Settings.', true); }
    if ($level === 5 && in_array($page, ['pipeline','follow-ups','site-visits','calls','targets','reports'], true)) {
        mycrms_notice_redirect('leads', 'That screen is not available for Channel Partners.', true);
    }
    mycrms_head(ucwords(str_replace('-', ' ', $page ?: 'Dashboard')));
    mycrms_shell_open($page);
    switch ($page) {
        case '': mycrms_page_dashboard(); break;
        case 'leads':
            if (($parts[1] ?? '') === 'new') { mycrms_lead_form(null); }
            elseif (!empty($parts[1]) && ($parts[2] ?? '') === 'edit') {
                $edit_lead = mycrms_require_lead((int) $parts[1]);
                if (!mycrms_can_edit_lead($edit_lead)) { mycrms_notice_redirect('leads/' . $edit_lead->id, 'Channel Partner access is read-only for submitted leads.', true); }
                mycrms_lead_form($edit_lead);
            }
            elseif (!empty($parts[1])) { mycrms_page_lead_detail(mycrms_require_lead((int) $parts[1])); }
            else { mycrms_page_leads(); }
            break;
        case 'pipeline': mycrms_page_pipeline(); break;
        case 'follow-ups': mycrms_page_followups(); break;
        case 'site-visits': mycrms_page_site_visits(); break;
        case 'calls': mycrms_page_calls(); break;
        case 'properties':
            if (($parts[1] ?? '') === 'new') { mycrms_property_form(null); }
            elseif (!empty($parts[1])) { mycrms_property_form(mycrms_require_property((int) $parts[1])); }
            else { mycrms_page_properties(); }
            break;
        case 'projects':
            if (($parts[1] ?? '') === 'new') { mycrms_project_form(null); }
            elseif (!empty($parts[1])) { mycrms_project_form(mycrms_require_project((int) $parts[1])); }
            else { mycrms_page_projects(); }
            break;
        case 'reports': mycrms_page_reports(); break;
        case 'team': mycrms_page_team(); break;
        case 'import': mycrms_page_import(); break;
        case 'settings': mycrms_page_settings(); break;
        case 'call-app': mycrms_page_call_app(); break;
        case 'guide': mycrms_page_guide(); break;
        case 'profile': mycrms_page_profile(); break;
        case 'targets': mycrms_page_targets(); break;
        case 'automations': mycrms_page_automations($parts); break;
        case 'notifications': mycrms_page_notifications(); break;
        default: echo '<div class="card"><h2>Page not found</h2><p><a href="' . esc_url(mycrms_url()) . '">Go to Dashboard</a></p></div>';
    }
    mycrms_shell_close();
    mycrms_foot();
}
function mycrms_require_lead(int $id) {
    $lead = mycrms_get_lead($id);
    if (!$lead) { mycrms_notice_redirect('leads', 'Lead not found.', true); }
    if (!mycrms_can_access_lead($lead)) { mycrms_notice_redirect('leads', 'You cannot access that lead.', true); }
    return $lead;
}
function mycrms_require_property(int $id) {
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('properties') . ' WHERE id=%d', $id));
    if (!$row) { mycrms_notice_redirect('properties', 'Property not found.', true); }
    return $row;
}
function mycrms_require_project(int $id) {
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('projects') . ' WHERE id=%d', $id));
    if (!$row) { mycrms_notice_redirect('projects', 'Project not found.', true); }
    return $row;
}
function mycrms_head(string $title): void {
    if (!headers_sent()) {
        header('X-Robots-Tag: noindex, nofollow', true);
        header('Cache-Control: private, no-store, max-age=0', true);
        header('Pragma: no-cache', true);
        header('X-Content-Type-Options: nosniff', true);
        header('Referrer-Policy: same-origin', true);
        header('X-Frame-Options: SAMEORIGIN', true);
    }
    $theme = get_current_user_id() ? get_user_meta(get_current_user_id(), 'mycrm_theme', true) : '';
    if (!in_array($theme, ['light','dark'], true)) { $theme = 'light'; }
    echo '<!DOCTYPE html><html data-theme="' . esc_attr($theme) . '" ' . get_language_attributes() . '><head><meta charset="' . esc_attr(get_bloginfo('charset')) . '">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">';
    echo '<link rel="manifest" href="' . esc_url(mycrms_url('manifest.webmanifest')) . '"><meta name="theme-color" content="#5b3df5">'
        . '<meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes">'
        . '<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent"><meta name="apple-mobile-web-app-title" content="' . esc_attr(mycrms_app_name()) . '">'
        . '<link rel="apple-touch-icon" href="' . esc_url(MYCRMS_URL . 'assets/icons/apple-touch-icon.png') . '">'
        . '<link rel="icon" type="image/png" href="' . esc_url(MYCRMS_URL . 'assets/icons/icon-192.png') . '">';
    echo '<meta name="robots" content="noindex,nofollow">';
    echo '<title>' . esc_html($title) . ' — ' . esc_html(mycrms_app_name()) . '</title>';
    echo '<link rel="stylesheet" href="' . esc_url(MYCRMS_URL . 'assets/css/crm.css?ver=' . MYCRMS_VERSION) . '">';
    echo '<script>if(!document.documentElement.dataset.themeSet&&window.matchMedia&&matchMedia("(prefers-color-scheme: dark)").matches&&'
        . json_encode($theme === 'light' && !get_user_meta(get_current_user_id(), 'mycrm_theme', true)) . '){document.documentElement.dataset.theme="dark";}</script>';
    echo '</head><body class="mycrm"><a class="skip-link" href="#crm-main">Skip to main content</a>';
}
function mycrms_foot(): void {
    echo '<div id="hlp-pop" role="tooltip" hidden></div>';
    if (is_user_logged_in() && mycrms_can_use()) {
        echo '<button type="button" class="help-fab" id="help-fab" aria-haspopup="dialog" aria-controls="help-panel" aria-expanded="false" aria-label="Help"><span aria-hidden="true">?</span></button>'
            . '<section id="help-panel" class="help-panel" role="dialog" aria-label="Quick help" hidden><div class="help-head"><strong>Quick help</strong>'
            . '<button type="button" class="icon-btn" id="help-close" aria-label="Close help">×</button></div><div class="help-body">';
        foreach (mycrms_quick_help() as $qa) { echo '<details><summary>' . esc_html($qa[0]) . '</summary><p>' . wp_kses($qa[1], ['b'=>[]]) . '</p></details>'; }
        echo '</div><a class="help-foot" href="' . esc_url(mycrms_url('guide')) . '">Open the full Guide</a></section>';
    }
    echo '<script>window.MYCRM_SW=' . wp_json_encode(['url'=>mycrms_url('sw.js'),'scope'=>wp_parse_url(mycrms_url(), PHP_URL_PATH)]) . ';</script>';
    echo '<script defer src="' . esc_url(MYCRMS_URL . 'assets/js/crm.js?ver=' . MYCRMS_VERSION) . '"></script></body></html>';
}
function mycrms_shell_open(string $page): void {
    $user = wp_get_current_user();
    echo '<div class="app"><aside class="sidebar"><div class="sidebar-head"><a class="logo" href="' . esc_url(mycrms_url()) . '">' . mycrms_logo_html() . '<span class="brand-name">' . esc_html(mycrms_app_name()) . '</span></a>'
        . '<button class="icon-btn sidebar-toggle" type="button" aria-label="Collapse sidebar" aria-expanded="true">' . mycrms_icon('chevron-left') . '</button></div><nav>';
    foreach (mycrms_menu() as $item) {
        $active = ($page === $item[0]) ? ' active' : '';
        echo '<a class="nav-item' . $active . '" title="' . esc_attr($item[1]) . '"' . ($active ? ' aria-current="page"' : '') . ' href="' . esc_url(mycrms_url($item[0])) . '">' . mycrms_icon($item[2]) . '<span class="nav-label">' . esc_html($item[1]) . '</span></a>';
    }
    echo '</nav><div class="version-tag">Version ' . esc_html(MYCRMS_VERSION) . '</div><div class="side-user profile-footer"><a class="side-profile" href="' . esc_url(mycrms_url('profile')) . '">' . mycrms_avatar_html($user, 40) . '<span class="profile-meta"><strong>' . esc_html($user->display_name) . '</strong><small>' . esc_html(mycrms_designation_label()) . '</small></span></a>'
        . '<a class="profile-logout" href="' . esc_url(wp_logout_url(mycrms_url('login'))) . '" title="Logout" aria-label="Logout">' . mycrms_icon('logout') . '<span>Logout</span></a></div></aside>';
    echo '<main class="main" id="crm-main"><header class="topbar"><button type="button" class="icon-btn topbar-back" id="crm-back" aria-label="Go back" title="Back">' . mycrms_icon('chevron-left') . '</button><form class="top-search" method="get" action="' . esc_url(mycrms_url('leads')) . '">';
    echo mycrms_icon('search') . '<label class="sr-only" for="global-search">Search leads</label>'
        . '<input id="global-search" type="search" name="q" placeholder="Search name, phone, city…" value="'
        . esc_attr(mycrms_request_text($_GET, 'q')) . '"></form>';
    global $wpdb;
    $unread = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . mycrms_table('notifications')
        . ' WHERE user_id=%d AND is_read=0', get_current_user_id()));
    echo '<div class="top-actions"><a class="icon-btn" href="' . esc_url(mycrms_url('notifications'))
        . '" aria-label="Notifications (' . $unread . ' unread)">' . mycrms_icon('bell')
        . ($unread ? '<span class="badge">' . $unread . '</span>' : '') . '</a>'
        . '<button class="icon-btn" id="theme-toggle" type="button" aria-label="Toggle dark mode" data-ajax="'
        . esc_url(admin_url('admin-ajax.php')) . '" data-nonce="' . esc_attr(wp_create_nonce('mycrms_theme')) . '">'
        . mycrms_icon('sun') . '</button><a class="btn" href="' . esc_url(mycrms_url('leads/new')) . '">'
        . mycrms_icon('plus') . 'Add Lead</a>';
    echo '<div class="profile-menu"><button class="top-user" type="button" aria-haspopup="menu" aria-expanded="false">'
        . mycrms_avatar_html($user, 36) . '<span class="profile-meta"><strong>' . esc_html($user->display_name)
        . '</strong><small>' . esc_html(mycrms_designation_label()) . '</small></span>' . mycrms_icon('chevron-down')
        . '</button><div class="profile-dropdown" role="menu" hidden>'
        . '<a role="menuitem" href="' . esc_url(mycrms_url('profile')) . '">' . mycrms_icon('user') . 'Profile</a>'
        . '<a role="menuitem" href="' . esc_url(wp_logout_url(mycrms_url('login'))) . '">' . mycrms_icon('logout') . 'Logout</a>'
        . '</div></div></div></header>';
    echo '<div class="content">';
    if (mycrms_level() === 1 && function_exists('mycrms_available_update')) {
        $available = mycrms_cached_update();
        if ($available && version_compare($available['version'], MYCRMS_VERSION, '>')) {
            $plugin_file = plugin_basename(MYCRMS_PATH . 'mycrm-standalone.php');
            $update_url = wp_nonce_url(admin_url('update.php?action=upgrade-plugin&plugin=' . urlencode($plugin_file)), 'upgrade-plugin_' . $plugin_file);
            echo '<div class="update-banner"><div><strong>Update available: v' . esc_html($available['version']) . '</strong>'
                . '<small>Current version v' . esc_html(MYCRMS_VERSION) . '. Backup first, then update.</small></div>'
                . '<a class="btn" href="' . esc_url($update_url) . '">Update Now</a></div>';
        }
    }
    mycrms_render_flash();
}
function mycrms_shell_close(): void {
    $current = trim((string) get_query_var('mycrm_route', ''), '/');
    $current = $current === '' ? '' : explode('/', $current)[0];
    echo '</div></main></div>';
    if (mycrms_level() !== 5) {
        echo '<a class="fab" href="' . esc_url(mycrms_url('leads/new')) . '" aria-label="Add Lead">' . mycrms_icon('plus') . '</a>';
    }
    $items = [['','Home','dashboard'],['leads','Leads','leads'],['pipeline','Pipeline','pipeline'],['calls','Calls','phone']];
    if (mycrms_level() === 5) { $items = [['','Home','dashboard'],['leads','My Leads','leads'],['properties','Properties','home']]; }
    echo '<nav class="bottom-nav" aria-label="Mobile">';
    foreach ($items as $i) {
        $active = $current === $i[0];
        echo '<a class="' . ($active ? 'active' : '') . '"' . ($active ? ' aria-current="page"' : '')
            . ' href="' . esc_url(mycrms_url($i[0])) . '">' . mycrms_icon($i[2]) . esc_html($i[1]) . '</a>';
    }
    echo '<button type="button" id="more-nav-button" aria-expanded="false" aria-controls="more-sheet">'
        . mycrms_icon('more') . 'More</button></nav>';
    echo '<div class="more-sheet" id="more-sheet" aria-label="More navigation">';
    foreach (mycrms_menu() as $item) {
        if (in_array($item[0], array_column($items, 0), true)) { continue; }
        echo '<a href="' . esc_url(mycrms_url($item[0])) . '">' . mycrms_icon($item[2]) . esc_html($item[1]) . '</a>';
    }
    echo '<a href="' . esc_url(wp_logout_url(mycrms_url('login'))) . '">' . mycrms_icon('user') . 'Logout</a></div>';
    echo '<div class="client-toasts" id="client-toasts" aria-live="polite"></div>';
}
/** Public landing page at the site home (opt-in). Guests see it, CRM users are sent to the CRM. */
add_action('template_redirect', function (): void {
    if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST) || is_feed() || is_preview() || is_customize_preview()) { return; }
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET','HEAD'], true) || !is_front_page()) { return; }
    if (get_query_var('mycrm_route', null) !== null && get_query_var('mycrm_route', null) !== '') { return; }
    $s = mycrms_settings();
    if (($s['landing_enabled'] ?? '0') !== '1' || isset($_GET['nolanding'])) { return; }
    $path = (string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    if (rtrim($path, '/') !== rtrim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/')) { return; }
    if (is_user_logged_in()) {
        if (mycrms_can_use()) { nocache_headers(); wp_safe_redirect(mycrms_url(), 302); exit; }
        return; // a logged-in non-CRM user keeps the normal site
    }
    mycrms_render_landing($s); exit;
}, 1);
function mycrms_render_landing(array $s): void {
    $name = mycrms_app_name();
    $login = mycrms_url('login');
    $wa = preg_replace('/\D+/', '', (string) ($s['landing_whatsapp'] ?? ''));
    $demo = $wa ? 'https://wa.me/' . $wa . '?text=' . rawurlencode('Hi, I would like a demo of ' . $name) : (is_email($s['landing_email'] ?? '') ? 'mailto:' . $s['landing_email'] : '');
    $features = [
        ['Real-estate pipeline','New to Site Visit to Booked, with a required rejection reason, follow-up date and deal value.'],
        ['No duplicate leads','The same phone number is blocked, and the existing lead is shown instead.'],
        ['Lead capture','Portals, ads and forms push new leads in through a secure webhook.'],
        ['Follow-ups that stick','Today, Overdue and Upcoming lists, so no enquiry is forgotten.'],
        ['WhatsApp in one tap','Open a chat with a ready message template for every lead.'],
        ['Automations','A visual builder with triggers, waits, branches and a safe test run.'],
        ['Hot / Warm / Cold','A simple lead temperature so callers start with the best leads.'],
        ['Call recording app','The Android app syncs calls and recordings to each lead timeline.'],
    ];
    nocache_headers();
    header('Cache-Control: public, max-age=300, s-maxage=300'); header('Vary: Cookie'); header('Content-Type: text/html; charset=' . get_bloginfo('charset'));
    if (($s['landing_noindex'] ?? '0') === '1') { header('X-Robots-Tag: noindex, nofollow'); }
    $logo = mycrms_company_logo_url();
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . esc_html($name . ' — ' . ($s['landing_headline'] ?? '')) . '</title>'
        . '<meta name="description" content="' . esc_attr($s['landing_tagline'] ?? '') . '">'
        . '<link rel="canonical" href="' . esc_url(home_url('/')) . '"><meta name="theme-color" content="#5b3df5">'
        . '<meta property="og:title" content="' . esc_attr($name) . '"><meta property="og:description" content="' . esc_attr($s['landing_tagline'] ?? '') . '"><meta property="og:type" content="website">'
        . (($s['landing_noindex'] ?? '0') === '1' ? '<meta name="robots" content="noindex,nofollow">' : '')
        . '<style>*{box-sizing:border-box}body{margin:0;font:16px/1.55 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;color:#1d1b2e;background:#fff}'
        . 'a{color:inherit}.wrap{max-width:1080px;margin:0 auto;padding:0 20px}'
        . 'header{padding:16px 0}.bar{display:flex;align-items:center;justify-content:space-between;gap:12px}.brand{display:flex;align-items:center;gap:10px;font-weight:800;font-size:20px;text-decoration:none}'
        . '.brand img{height:36px;width:auto;border-radius:8px}.mark{display:grid;place-items:center;width:36px;height:36px;border-radius:10px;background:#5b3df5;color:#fff}'
        . '.btn{display:inline-flex;align-items:center;justify-content:center;min-height:46px;padding:0 22px;border-radius:12px;background:#5b3df5;color:#fff;font-weight:700;text-decoration:none;border:2px solid #5b3df5}'
        . '.btn.alt{background:#fff;color:#5b3df5}.btn:hover{filter:brightness(.95)}.btn:focus-visible{outline:3px solid #b9a8ff;outline-offset:2px}'
        . '.hero{padding:56px 0 48px;text-align:center;background:linear-gradient(180deg,#f4f1ff,#fff)}.hero h1{font-size:clamp(30px,6vw,52px);line-height:1.1;margin:0 auto 16px;max-width:820px}'
        . '.hero p{font-size:clamp(17px,2.4vw,21px);color:#4b4766;max-width:680px;margin:0 auto 26px}.cta{display:flex;flex-wrap:wrap;gap:12px;justify-content:center}'
        . 'section{padding:48px 0}h2{font-size:clamp(24px,4vw,34px);margin:0 0 24px;text-align:center}'
        . '.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:16px}.card{border:1px solid #e6e2f5;border-radius:16px;padding:20px}.card h3{margin:0 0 6px;font-size:18px}.card p{margin:0;color:#4b4766}'
        . '.steps{counter-reset:s;display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:16px;padding:0;list-style:none}'
        . '.steps li{counter-increment:s;border-radius:16px;background:#f4f1ff;padding:20px}.steps li:before{content:counter(s);display:grid;place-items:center;width:34px;height:34px;border-radius:50%;background:#5b3df5;color:#fff;font-weight:800;margin-bottom:10px}'
        . '.band{background:#1d1b2e;color:#fff;text-align:center;border-radius:20px;padding:40px 20px}.band p{color:#d9d4ff;margin:0 0 22px}'
        . 'footer{padding:28px 0;color:#6b6788;font-size:14px;text-align:center}</style></head><body>'
        . '<header><div class="wrap bar"><a class="brand" href="' . esc_url(home_url('/')) . '">'
        . ($logo ? '<img src="' . esc_url($logo) . '" alt="">' : '<span class="mark">' . esc_html(mb_substr($name, 0, 1)) . '</span>') . esc_html($name) . '</a>'
        . '<a class="btn alt" href="' . esc_url($login) . '">Login</a></div></header>'
        . '<main><div class="hero"><div class="wrap"><h1>' . esc_html($s['landing_headline'] ?? '') . '</h1><p>' . esc_html($s['landing_tagline'] ?? '') . '</p>'
        . '<div class="cta"><a class="btn" href="' . esc_url($login) . '">Log in to CRM</a>' . ($demo ? '<a class="btn alt" href="' . esc_url($demo) . '">Request a demo</a>' : '') . '</div></div></div>'
        . '<section><div class="wrap"><h2>What you get</h2><div class="grid">';
    foreach ($features as $f) { echo '<div class="card"><h3>' . esc_html($f[0]) . '</h3><p>' . esc_html($f[1]) . '</p></div>'; }
    echo '</div></div></section><section><div class="wrap"><h2>How it works</h2><ol class="steps">'
        . '<li><strong>Capture</strong><br>Leads arrive from your portals, ads, website or manual entry.</li>'
        . '<li><strong>Follow up and call</strong><br>Your team calls, chats on WhatsApp and logs every outcome.</li>'
        . '<li><strong>Book</strong><br>Move leads to site visit and booking with the rules that keep data clean.</li></ol></div></section>';
    if (($s['landing_show_app'] ?? '1') === '1') {
        echo '<section><div class="wrap"><div class="band"><h2 style="color:#fff">Android companion app</h2><p>Calls and recordings sync to the right lead automatically. Team members log in to download the app.</p>'
            . '<a class="btn alt" href="' . esc_url($login) . '">Log in to get the app</a></div></div></section>';
    }
    echo '</main><footer><div class="wrap">' . esc_html($name) . ' · Secure, role-based access. Recordings are stored privately.'
        . (is_email($s['landing_email'] ?? '') ? ' · <a href="mailto:' . esc_attr($s['landing_email']) . '">' . esc_html($s['landing_email']) . '</a>' : '') . '</div></footer></body></html>';
}
function mycrms_login_page(): void {
    if (is_user_logged_in() && mycrms_can_use()) { mycrms_redirect(''); }
    mycrms_head('Login');
    echo '<div class="login-wrap"><div class="login-card"><div class="logo center">' . mycrms_logo_html() . ' ' . esc_html(mycrms_app_name()) . '</div>';
    echo '<p class="muted center">' . esc_html(trim((string) (mycrms_settings()['landing_tagline'] ?? '')) ?: 'Real Estate CRM — team login') . '</p>';
    mycrms_render_flash();
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="mycrms_login">';
    wp_nonce_field('mycrms_login');
    echo '<label>Username or Email' . mycrms_help('login.user') . '<input name="log" required autocomplete="username"></label>';
    echo '<label>Password<input type="password" name="pwd" required autocomplete="current-password"></label>';
    echo '<label class="check"><input type="checkbox" name="remember" value="1"> Remember me</label>';
    echo '<button class="btn btn-block" type="submit">Login to CRM</button></form>';
    echo '<p class="muted center"><a href="' . esc_url(wp_lostpassword_url(mycrms_url('login'))) . '">Forgot password?</a></p>'
        . '<p class="muted center">Team members can download the Android app from <strong>Mobile App</strong> after logging in.</p></div></div>';
    mycrms_foot();
}
add_action('admin_post_nopriv_mycrms_login', 'mycrms_handle_login');
add_action('admin_post_mycrms_login', 'mycrms_handle_login');
function mycrms_handle_login(): void {
    if (!isset($_POST['_wpnonce']) || !wp_verify_nonce(mycrms_request_text($_POST, '_wpnonce'), 'mycrms_login')) {
        mycrms_notice_redirect('login', 'Security check failed. Please try again.', true);
    }
    $login = mycrms_request_text($_POST, 'log');
    $ip = mycrms_client_ip();
    $acct_key = 'mycrms_loginacct_' . md5(strtolower($login));
    if ((int) get_transient($acct_key) >= 30) { mycrms_notice_redirect('login', 'Too many failed login attempts. Please wait 15 minutes and try again.', true); }
    $limit_key = 'mycrms_login_' . substr(hash_hmac('sha256', strtolower($login) . '|' . $ip, wp_salt()), 0, 32);
    $attempts = (int) get_transient($limit_key);
    if ($attempts >= 5) {
        mycrms_notice_redirect('login', 'Too many failed login attempts. Please wait 15 minutes and try again.', true);
    }
    $user = wp_signon([
        'user_login' => $login,
        'user_password' => (string) wp_unslash($_POST['pwd'] ?? ''),
        'remember' => !empty($_POST['remember']),
    ], is_ssl());
    if (is_wp_error($user)) {
        set_transient($limit_key, $attempts + 1, 15 * MINUTE_IN_SECONDS);
        set_transient($acct_key, (int) get_transient($acct_key) + 1, 15 * MINUTE_IN_SECONDS);
        // Generic error: do not reveal whether the username/email exists.
        mycrms_notice_redirect('login', 'Invalid username/email or password.', true);
    }
    delete_transient($limit_key);
    wp_set_current_user($user->ID);
    if (!mycrms_can_use()) { wp_logout(); mycrms_notice_redirect('login', 'This account does not have CRM access.', true); }
    update_user_meta($user->ID, 'mycrm_last_active', mycrms_now());
    mycrms_audit('login', 'user', (int) $user->ID);
    mycrms_redirect('');
}
add_action('wp_ajax_mycrms_theme', function () {
    if (!mycrms_can_use() || !wp_verify_nonce(mycrms_request_text($_POST, '_wpnonce'), 'mycrms_theme')) {
        wp_send_json_error(['message'=>'Security check failed.'], 403);
    }
    $theme = mycrms_request_key($_POST, 'theme', 'light');
    update_user_meta(get_current_user_id(), 'mycrm_theme', $theme === 'dark' ? 'dark' : 'light');
    wp_send_json_success();
});
add_filter('login_redirect', function ($to, $req, $user) {
    if ($user instanceof WP_User) {
        wp_set_current_user($user->ID);
        if (mycrms_can_use() && !current_user_can('manage_options')) { return mycrms_url(); }
    }
    return $to;
}, 10, 3);


/* ---------------- Profile / Targets ---------------- */
/* ---------------- Media management v1.5.1 ---------------- */
function mycrms_media_items(string $entity_type, int $entity_id, string $role = 'gallery'): array {
    global $wpdb;
    return $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mycrms_table('media')
        . ' WHERE entity_type=%s AND entity_id=%d AND role=%s ORDER BY is_cover DESC, sort_order, id',
        $entity_type,$entity_id,$role));
}
function mycrms_media_url($item, string $size = 'medium'): string {
    if (!empty($item->attachment_id)) {
        $url = wp_get_attachment_image_url((int) $item->attachment_id,$size);
        if ($url) { return $url; }
    }
    return (string) ($item->url ?? '');
}
function mycrms_cover_url(string $entity_type, int $entity_id, string $legacy = ''): string {
    $items = mycrms_media_items($entity_type,$entity_id);
    if ($items) { return mycrms_media_url($items[0],'medium'); }
    return trim(explode("\n",$legacy)[0] ?? '');
}
function mycrms_media_gallery_html(string $entity_type, int $entity_id, string $legacy = '', string $title = ''): string {
    $items = mycrms_media_items($entity_type,$entity_id);
    if (!$items && $legacy !== '') {
        $items = array_map(fn($url) => (object) ['attachment_id'=>0,'url'=>trim($url),'alt_text'=>$title],
            array_filter(explode("\n",$legacy)));
    }
    if (!$items) {
        return '<div class="media-placeholder" aria-label="No image uploaded">' . mycrms_icon('home')
            . '<span>No image</span></div>';
    }
    $html = '<div class="media-gallery">';
    foreach ($items as $item) {
        $medium = mycrms_media_url($item,'medium');
        $large = mycrms_media_url($item,'large');
        $html .= '<button type="button" class="media-thumb" data-lightbox="' . esc_url($large)
            . '" aria-label="Open image"><img src="' . esc_url($medium) . '" alt="'
            . esc_attr($item->alt_text ?: $title) . '" loading="lazy" onerror="this.closest(\'.media-thumb\').classList.add(\'broken\')"></button>';
    }
    return $html . '</div>';
}
function mycrms_upload_image_field(string $field, int $max_bytes = 5242880): array {
    if (empty($_FILES[$field]['name'])) { return ['ok'=>false,'message'=>'No file selected.']; }
    $file = $_FILES[$field];
    if (($file['error'] ?? 0) !== UPLOAD_ERR_OK) { return ['ok'=>false,'message'=>'Upload failed.']; }
    if (($file['size'] ?? 0) > $max_bytes) {
        return ['ok'=>false,'message'=>'Image is too large. Maximum ' . round($max_bytes / MB_IN_BYTES,1) . ' MB.'];
    }
    $check = wp_check_filetype_and_ext($file['tmp_name'],$file['name'],[
        'jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','gif'=>'image/gif']);
    if (empty($check['ext']) || empty($check['type'])) {
        return ['ok'=>false,'message'=>'Only JPG, PNG, WebP, or GIF images are allowed.'];
    }
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $attachment_id = media_handle_upload($field,0,[],['test_form'=>false]);
    if (is_wp_error($attachment_id)) {
        return ['ok'=>false,'message'=>$attachment_id->get_error_message()];
    }
    return ['ok'=>true,'attachment_id'=>(int) $attachment_id,
        'url'=>wp_get_attachment_image_url((int) $attachment_id,'full') ?: wp_get_attachment_url((int) $attachment_id)];
}
function mycrms_save_media_uploads(string $entity_type, int $entity_id, string $field = 'images',
    string $role = 'gallery', string $alt = ''): array {
    global $wpdb;
    $messages = [];
    if (empty($_FILES[$field]['name'])) { return $messages; }
    $names = is_array($_FILES[$field]['name']) ? $_FILES[$field]['name'] : [$_FILES[$field]['name']];
    $max_sort = (int) $wpdb->get_var($wpdb->prepare('SELECT COALESCE(MAX(sort_order),0) FROM '
        . mycrms_table('media') . ' WHERE entity_type=%s AND entity_id=%d AND role=%s',
        $entity_type,$entity_id,$role));
    foreach ($names as $index => $name) {
        if ($name === '') { continue; }
        if ($index >= 20) { $messages[] = 'Maximum 20 images per upload.'; break; }
        // Normalize one file into a temporary field for media_handle_upload.
        $_FILES['mycrm_media_single'] = [
            'name'=>is_array($_FILES[$field]['name']) ? $_FILES[$field]['name'][$index] : $_FILES[$field]['name'],
            'type'=>is_array($_FILES[$field]['type']) ? $_FILES[$field]['type'][$index] : $_FILES[$field]['type'],
            'tmp_name'=>is_array($_FILES[$field]['tmp_name']) ? $_FILES[$field]['tmp_name'][$index] : $_FILES[$field]['tmp_name'],
            'error'=>is_array($_FILES[$field]['error']) ? $_FILES[$field]['error'][$index] : $_FILES[$field]['error'],
            'size'=>is_array($_FILES[$field]['size']) ? $_FILES[$field]['size'][$index] : $_FILES[$field]['size'],
        ];
        $result = mycrms_upload_image_field('mycrm_media_single');
        if (!$result['ok']) { $messages[] = $name . ': ' . $result['message']; continue; }
        $existing = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . mycrms_table('media')
            . ' WHERE entity_type=%s AND entity_id=%d AND role=%s',$entity_type,$entity_id,$role));
        $wpdb->insert(mycrms_table('media'),[
            'entity_type'=>$entity_type,'entity_id'=>$entity_id,'role'=>$role,
            'attachment_id'=>$result['attachment_id'],'url'=>$result['url'],
            'alt_text'=>substr(sanitize_text_field($alt),0,255),
            'sort_order'=>++$max_sort,'is_cover'=>$existing === 0 ? 1 : 0,
            'created_by'=>get_current_user_id(),'created_at'=>mycrms_now(),'updated_at'=>mycrms_now()]);
        update_post_meta($result['attachment_id'],'_wp_attachment_image_alt',sanitize_text_field($alt));
    }
    unset($_FILES['mycrm_media_single']);
    return $messages;
}
function mycrms_update_media_from_post(string $entity_type, int $entity_id, string $role = 'gallery'): void {
    global $wpdb;
    $cover_id = (int) ($_POST['cover_media_id'] ?? 0);
    $sorts = is_array($_POST['media_sort'] ?? null) ? $_POST['media_sort'] : [];
    $alts = is_array($_POST['media_alt'] ?? null) ? $_POST['media_alt'] : [];
    $deletes = array_map('intval',(array) ($_POST['delete_media'] ?? []));
    foreach ($sorts as $media_id => $sort) {
        $wpdb->update(mycrms_table('media'),[
            'sort_order'=>max(0,(int) $sort),
            'alt_text'=>substr(sanitize_text_field($alts[$media_id] ?? ''),0,255),
            'is_cover'=>(int) $media_id === $cover_id ? 1 : 0,
            'updated_at'=>mycrms_now()],
            ['id'=>(int) $media_id,'entity_type'=>$entity_type,'entity_id'=>$entity_id,'role'=>$role]);
    }
    if ($cover_id && !$sorts) {
        $wpdb->query($wpdb->prepare('UPDATE ' . mycrms_table('media')
            . ' SET is_cover=(id=%d) WHERE entity_type=%s AND entity_id=%d AND role=%s',
            $cover_id,$entity_type,$entity_id,$role));
    }
    foreach ($deletes as $media_id) {
        $item = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('media')
            . ' WHERE id=%d AND entity_type=%s AND entity_id=%d',$media_id,$entity_type,$entity_id));
        if (!$item) { continue; }
        $wpdb->delete(mycrms_table('media'),['id'=>$media_id]);
        if ($item->attachment_id) { wp_delete_attachment((int) $item->attachment_id,true); }
        mycrms_audit('media_deleted',$entity_type,$entity_id,'Media ' . $media_id);
    }
    // Ensure one cover remains.
    $cover = $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . mycrms_table('media')
        . ' WHERE entity_type=%s AND entity_id=%d AND role=%s AND is_cover=1',$entity_type,$entity_id,$role));
    if (!$cover) {
        $first = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . mycrms_table('media')
            . ' WHERE entity_type=%s AND entity_id=%d AND role=%s ORDER BY sort_order,id LIMIT 1',
            $entity_type,$entity_id,$role));
        if ($first) { $wpdb->update(mycrms_table('media'),['is_cover'=>1],['id'=>(int) $first]); }
    }
}
function mycrms_media_manager_html(string $entity_type, int $entity_id, string $title = ''): void {
    echo '<div class="full media-manager"><h2>Images</h2>';
    echo '<label class="drop-zone">Upload Images'
        . '<input type="file" name="images[]" accept="image/*" multiple data-image-preview>'
        . '<small>Drag and drop or tap to choose. JPG, PNG, WebP, GIF. Max 5 MB each, 20 images.</small>'
        . '<span class="upload-preview" aria-live="polite"></span></label>';
    if ($entity_id) {
        $items = mycrms_media_items($entity_type,$entity_id);
        if ($items) {
            echo '<div class="media-edit-grid">';
            foreach ($items as $item) {
                echo '<div class="media-edit"><img src="' . esc_url(mycrms_media_url($item,'thumbnail'))
                    . '" alt="' . esc_attr($item->alt_text ?: $title) . '" loading="lazy">'
                    . '<label class="check"><input type="radio" name="cover_media_id" value="' . (int) $item->id . '"'
                    . checked((int) $item->is_cover,1,false) . '> Cover</label>'
                    . '<label>Order<input type="number" min="0" name="media_sort[' . (int) $item->id . ']" value="'
                    . (int) $item->sort_order . '"></label>'
                    . '<label>Alt Text<input name="media_alt[' . (int) $item->id . ']" value="'
                    . esc_attr($item->alt_text) . '"></label>'
                    . '<label class="check"><input type="checkbox" name="delete_media[]" value="'
                    . (int) $item->id . '"> Delete</label></div>';
            }
            echo '</div>';
        }
    }
    echo '</div>';
}
function mycrms_company_logo_url(): string {
    $attachment_id = (int) get_option('mycrm_company_logo_id',0);
    if ($attachment_id) {
        $url = wp_get_attachment_image_url($attachment_id,'medium');
        if ($url) { return $url; }
    }
    return (string) get_option('mycrm_company_logo_url','');
}
function mycrms_logo_html(string $class = ''): string {
    $logo = mycrms_company_logo_url();
    if ($logo) {
        return '<span class="company-logo ' . esc_attr($class) . '"><img src="' . esc_url($logo)
            . '" alt="Company logo" loading="lazy"></span>';
    }
    return '<span class="logo-mark">M</span>';
}

function mycrms_avatar_html($user, int $size = 72): string {
    $initials = '';
    $name = trim((string) $user->display_name);
    if ($name === '' || is_email($name)) { $name = ucwords(str_replace(['.','_','-'], ' ', explode('@', $user->user_email)[0])); }
    foreach (preg_split('/\s+/', $name) as $part) {
        if ($part !== '') { $initials .= strtoupper(substr($part, 0, 1)); }
        if (strlen($initials) >= 2) { break; }
    }
    $attachment_id = (int) get_user_meta($user->ID, 'mycrm_avatar_id', true);
    $custom = $attachment_id ? (wp_get_attachment_image_url($attachment_id, 'thumbnail') ?: '')
        : (string) get_user_meta($user->ID, 'mycrm_avatar_url', true);
    if ($custom !== '' && wp_http_validate_url($custom)) {
        return '<img class="avatar" width="' . $size . '" height="' . $size . '" src="' . esc_url($custom)
            . '" alt="" loading="lazy" onerror="this.remove()">';
    }
    $class = $size <= 38 ? ' avatar-small' : '';
    return '<span class="avatar avatar-initials' . $class . '" style="width:' . $size . 'px;height:' . $size
        . 'px" aria-hidden="true">' . esc_html($initials ?: 'U') . '</span>';
}
function mycrms_achievement(int $uid, string $month): array {
    global $wpdb;
    [, $start, $end] = mycrms_month_range($month);
    $connected = "'" . implode("','", mycrms_connected_dispositions()) . "'";
    $call = $wpdb->get_row($wpdb->prepare(
        'SELECT COUNT(*) calls, SUM(disposition IN (' . $connected . ')) connected,'
        . ' COALESCE(SUM(duration_seconds),0) talk FROM ' . mycrms_table('calls')
        . ' WHERE user_id=%d AND called_at>=%s AND called_at<%s', $uid, $start, $end));
    $visits = (int) $wpdb->get_var($wpdb->prepare(
        'SELECT COUNT(*) FROM ' . mycrms_table('leads')
        . ' WHERE site_visit_done_by=%d AND site_visit_done_at>=%s AND site_visit_done_at<%s', $uid, $start, $end));
    $book = $wpdb->get_row($wpdb->prepare(
        'SELECT COUNT(*) bookings, COALESCE(SUM(deal_value),0) revenue FROM ' . mycrms_table('leads')
        . ' WHERE assigned_to=%d AND booked_at>=%s AND booked_at<%s', $uid, $start, $end));
    return ['calls'=>(int) ($call->calls ?? 0),'connected'=>(int) ($call->connected ?? 0),
        'talk_seconds'=>(int) ($call->talk ?? 0),'site_visits'=>$visits,
        'bookings'=>(int) ($book->bookings ?? 0),'revenue'=>(float) ($book->revenue ?? 0)];
}
function mycrms_team_achievement(int $team_id, string $month): array {
    $total = ['calls'=>0,'connected'=>0,'talk_seconds'=>0,'site_visits'=>0,'bookings'=>0,'revenue'=>0.0];
    foreach (get_users(['meta_key'=>'mycrm_team_id','meta_value'=>$team_id]) as $u) {
        $a = mycrms_achievement((int) $u->ID, $month);
        foreach ($total as $k => $v) { $total[$k] += $a[$k]; }
    }
    return $total;
}
function mycrms_target_row(int $uid, int $team_id, string $month) {
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('targets')
        . ' WHERE user_id=%d AND team_id=%d AND period_month=%s', $uid, $team_id, $month));
}
function mycrms_progress_bar(string $label, float $achieved, float $target, bool $money = false, float $pace = 0): void {
    if ($target <= 0) {
        echo '<div class="progress-row"><div><strong>' . esc_html($label) . '</strong><small>'
            . esc_html($money ? mycrms_money($achieved) : number_format($achieved)) . ' achieved</small></div>'
            . '<div class="no-target">No target set. '
            . (mycrms_level() <= 3 ? '<a href="' . esc_url(mycrms_url('targets')) . '">Set target</a>' : 'Ask your manager to set a target.')
            . '</div></div>';
        return;
    }
    $pct = min(100, round($achieved * 100 / $target));
    $class = $target <= 0 ? 'pace-none' : ($pct >= max(90, $pace) ? 'pace-green' : ($pct >= $pace * 0.65 ? 'pace-amber' : 'pace-red'));
    $a = $money ? mycrms_money($achieved) : number_format($achieved);
    $t = $money ? mycrms_money($target) : number_format($target);
    echo '<div class="progress-row"><div><strong>' . esc_html($label) . '</strong><small>'
        . esc_html($a) . ' / ' . esc_html($t) . ' · ' . (int) $pct . '%</small></div>';
    echo '<div class="progress-track" role="progressbar" aria-label="' . esc_attr($label) . ' progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . (int) $pct . '"><i class="' . esc_attr($class) . '" style="width:' . (int) $pct . '%"></i>';
    if ($pace > 0 && $pace < 100) { echo '<span class="pace-marker" style="left:' . (int) $pace . '%" title="Month pace"></span>'; }
    echo '</div></div>';
}
function mycrms_render_my_progress(): void {
    $month = current_time('Y-m');
    $uid = get_current_user_id();
    if (mycrms_level() === 5) {
        global $wpdb;
        [, $start, $end] = mycrms_month_range($month);
        $submitted = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . mycrms_table('leads')
            . ' WHERE channel_partner_id=%d AND created_at>=%s AND created_at<%s', $uid, $start, $end));
        $booked = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . mycrms_table('leads')
            . ' WHERE channel_partner_id=%d AND booked_at>=%s AND booked_at<%s', $uid, $start, $end));
        echo '<section class="card"><h2>My Submitted Leads — ' . esc_html(date_i18n('F Y')) . '</h2>'
            . '<p><strong>' . $submitted . '</strong> submitted · <strong>' . $booked . '</strong> booked this month.</p></section>';
        return;
    }
    $a = mycrms_achievement($uid, $month);
    $t = mycrms_target_row($uid, 0, $month);
    $days = (int) date('t', current_time('timestamp'));
    $pace = round((int) current_time('j') * 100 / $days);
    echo '<section class="card"><h2>My Progress — ' . esc_html(date_i18n('F Y')) . '</h2>';
    echo '<p class="muted">Month pace marker: ' . (int) $pace . '% of the month has elapsed; progress should ideally be near the black marker. Talk time: '
        . esc_html(round($a['talk_seconds'] / 60)) . ' min.</p>';
    mycrms_progress_bar('Calls', $a['calls'], (float) ($t->calls_target ?? 0), false, $pace);
    mycrms_progress_bar('Connected', $a['connected'], (float) ($t->connected_target ?? 0), false, $pace);
    mycrms_progress_bar('Site Visits Done', $a['site_visits'], (float) ($t->site_visits_target ?? 0), false, $pace);
    mycrms_progress_bar('Bookings', $a['bookings'], (float) ($t->bookings_target ?? 0), false, $pace);
    if (!mycrms_is_caller()) {
        mycrms_progress_bar('Revenue', $a['revenue'], (float) ($t->revenue_target ?? 0), true, $pace);
    }
    echo '</section>';
}
function mycrms_render_leaderboard(): void {
    if (mycrms_level() === 5) { return; } // channel partners never see staff performance
    $month = current_time('Y-m');
    $users = get_users(['role__in'=>['crm_owner','crm_manager','crm_team_leader','crm_sales','administrator'],'orderby'=>'display_name']);
    if (mycrms_level() === 3) {
        $team = mycrms_team_id();
        $users = array_values(array_filter($users, fn($u) => $team > 0 && mycrms_team_id($u->ID) === $team));
    }
    $rows = [];
    foreach ($users as $u) {
        if (get_user_meta($u->ID, 'mycrm_active', true) === '0') { continue; }
        $a = mycrms_achievement((int) $u->ID, $month);
        $score = $a['calls'] + ($a['connected'] * 2) + ($a['site_visits'] * 10) + ($a['bookings'] * 25);
        $rows[] = ['user'=>$u,'a'=>$a,'score'=>$score];
    }
    usort($rows, fn($x, $y) => $y['score'] <=> $x['score']);
    echo '<section class="card"><h2>Leaderboard — ' . esc_html(date_i18n('F Y')) . '</h2>';
    if (mycrms_level() === 4) {
        $rank = 0; $mine = null;
        foreach ($rows as $i => $row) {
            if ((int) $row['user']->ID === get_current_user_id()) { $rank = $i + 1; $mine = $row; }
        }
        echo $mine ? '<p>Your rank: <strong>#' . (int) $rank . '</strong> of ' . count($rows)
            . ' · ' . (int) $mine['a']['calls'] . ' calls · ' . (int) $mine['a']['connected'] . ' connected.</p>'
            : '<p class="muted">No activity yet this month.</p>';
    } else {
        foreach (array_slice($rows, 0, 10) as $i => $row) {
            echo '<div class="list-row"><div><strong>#' . ($i + 1) . ' ' . esc_html($row['user']->display_name) . '</strong>'
                . '<small>' . esc_html(mycrms_designation_label($row['user']->ID)) . ' · '
                . (int) $row['a']['calls'] . ' calls · ' . (int) $row['a']['connected'] . ' connected · '
                . (int) $row['a']['site_visits'] . ' visits · ' . (int) $row['a']['bookings'] . ' bookings</small></div></div>';
        }
        if (!$rows) { echo '<p class="muted">No activity yet this month.</p>'; }
    }
    echo '</section>';
}
function mycrms_page_profile(): void {
    $user = wp_get_current_user(); // Always current user; no user ID is accepted.
    $confirm = mycrms_request_text($_GET, 'confirm_email');
    if ($confirm !== '') {
        $pending = get_user_meta($user->ID, 'mycrm_pending_email', true);
        if (is_array($pending) && !empty($pending['email']) && !empty($pending['hash'])
            && (int) ($pending['expires'] ?? 0) > time()
            && hash_equals((string) $pending['hash'], hash('sha256', $confirm))) {
            wp_update_user(['ID'=>$user->ID,'user_email'=>sanitize_email($pending['email'])]);
            delete_user_meta($user->ID, 'mycrm_pending_email');
            mycrms_audit('profile_email_changed', 'user', (int) $user->ID);
            mycrms_notice_redirect('profile', 'Email address confirmed and updated.');
        }
        mycrms_notice_redirect('profile', 'Email confirmation link is invalid or expired.', true);
    }
    $teams = []; foreach (mycrms_teams() as $t) { $teams[(int) $t->id] = $t->name; }
    $month = current_time('Y-m'); $a = mycrms_achievement((int) $user->ID, $month);
    $target = mycrms_target_row((int) $user->ID, 0, $month);
    $calls_pct = ($target && $target->calls_target > 0) ? min(100, round($a['calls'] * 100 / $target->calls_target)) : 0;
    $phone = (string) get_user_meta($user->ID, 'mycrm_phone', true);
    $complete = 25 + ($phone !== '' ? 25 : 0) + ($user->display_name && !is_email($user->display_name) ? 25 : 0)
        + (get_user_meta($user->ID, 'mycrm_avatar_url', true) ? 25 : 0);
    echo '<section class="card profile-hero">' . mycrms_avatar_html($user, 92)
        . '<div style="flex:1;min-width:min(320px,100%)"><h1>' . esc_html($user->display_name) . '</h1>'
        . '<p class="subtitle">' . esc_html($user->user_email) . '</p><div class="chip-row">'
        . '<span class="badge designation">' . esc_html(mycrms_designation_label()) . '</span>'
        . '<span class="badge role">' . esc_html(mycrms_role_label()) . '</span>'
        . '<span class="badge">Team: ' . esc_html($teams[mycrms_team_id()] ?? 'No team') . '</span>'
        . '<span class="badge">Member since ' . esc_html(date_i18n('d M Y', strtotime($user->user_registered))) . '</span>'
        . '</div></div><div class="progress-ring" style="--pct:' . (int) $complete . '" role="progressbar" '
        . 'aria-label="Profile completeness" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . (int) $complete
        . '"><i>' . (int) $complete . '%</i></div></section>';
    echo '<section class="card"><h2>This Month</h2><div class="stat-tiles">'
        . '<div class="stat-tile"><strong>' . (int) $a['calls'] . '</strong><span>Calls</span></div>'
        . '<div class="stat-tile"><strong>' . (int) $a['connected'] . '</strong><span>Connected</span></div>'
        . '<div class="stat-tile"><strong>' . (int) $a['site_visits'] . '</strong><span>Site Visits Done</span></div>'
        . '<div class="stat-tile"><strong>' . (int) $a['bookings'] . '</strong><span>Bookings</span></div>';
    if (!mycrms_is_caller()) {
        echo '<div class="stat-tile"><strong>' . esc_html(mycrms_money($a['revenue'])) . '</strong><span>Revenue</span></div>';
    }
    echo '</div>';
    if ($target && $target->calls_target > 0) {
        echo '<p class="muted">Calls target progress: ' . (int) $calls_pct . '%</p>';
    } else {
        echo '<div class="no-target">No calls target set for this month.</div>';
    }
    echo '</section>';
    echo '<div class="tabs" data-tabs role="tablist" aria-label="Profile sections">'
        . '<button type="button" class="active" data-tab-button="profile" aria-selected="true">Profile</button>'
        . '<button type="button" data-tab-button="security" aria-selected="false">Security</button>'
        . '<button type="button" data-tab-button="notifications" aria-selected="false">Notifications</button></div>';
    echo '<section class="card" data-tab-panel="profile"><h2>Profile Details</h2>'
        . '<form method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '">'
        . '<input type="hidden" name="action" value="mycrms_save_profile">';
    wp_nonce_field('mycrms_save_profile');
    echo '<div class="form-grid"><label>Display Name <span class="required">*</span><input name="display_name" required value="'
        . esc_attr($user->display_name) . '"></label>'
        . '<label>Phone<input name="phone" inputmode="tel" value="' . esc_attr($phone) . '"></label>'
        . '<label>Email <span class="required">*</span><input type="email" name="email" required value="'
        . esc_attr($user->user_email) . '" aria-describedby="email-help"><small id="email-help" class="muted">'
        . 'Email changes require confirmation from the new address.</small></label>'
        . '<label>Avatar Photo<input type="file" name="avatar" accept="image/*" data-image-preview><span class="upload-preview"></span>'
        . '<small class="muted">PNG, JPG, or WebP, maximum 2 MB. Initials are shown if no photo is uploaded.</small></label></div>'
        . '<dl class="dl"><dt>Role</dt><dd>' . esc_html(mycrms_role_label()) . '</dd>'
        . '<dt>Designation</dt><dd>' . esc_html(mycrms_designation_label()) . '</dd>'
        . '<dt>Team</dt><dd>' . esc_html($teams[mycrms_team_id()] ?? 'No team') . '</dd></dl>'
        . '<div class="sticky-save"><label class="check"><input type="checkbox" name="remove_avatar" value="1"> Remove avatar photo</label><button class="btn" type="submit">Save Profile</button></div></form></section>';
    echo '<section class="card" data-tab-panel="security" hidden><h2>Change Password</h2>'
        . '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'
        . '<input type="hidden" name="action" value="mycrms_change_password">';
    wp_nonce_field('mycrms_change_password');
    foreach ([['current-password','current_password','Current Password','current-password'],
        ['new-password','new_password','New Password','new-password'],
        ['confirm-password','confirm_password','Confirm New Password','new-password']] as $field) {
        echo '<label>' . esc_html($field[2]) . ' <span class="required">*</span><span class="password-wrap">'
            . '<input id="' . esc_attr($field[0]) . '" type="password" name="' . esc_attr($field[1])
            . '" required minlength="10" autocomplete="' . esc_attr($field[3]) . '">'
            . '<button class="password-toggle" type="button" data-target="' . esc_attr($field[0])
            . '" aria-label="Show password">' . mycrms_icon('eye') . '</button></span></label>';
        if ($field[0] === 'new-password') {
            echo '<div class="strength" aria-hidden="true"><i id="password-strength"></i></div>'
                . '<p class="muted" id="password-strength-label">Use at least 10 characters.</p>';
        }
    }
    echo '<p class="muted">Other logged-in sessions will be signed out after the change.</p>'
        . '<button class="btn" type="submit">Change Password</button></form></section>';
    echo '<section class="card" data-tab-panel="notifications" hidden><h2>Notification Preferences</h2>'
        . '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'
        . '<input type="hidden" name="action" value="mycrms_save_notifications">';
    wp_nonce_field('mycrms_save_notifications');
    foreach (['daily_summary'=>'Daily summary email','followup_reminder'=>'Follow-up reminder emails',
        'new_lead'=>'New lead assigned email'] as $key => $label) {
        $checked = get_user_meta($user->ID, 'mycrm_notify_' . $key, true) !== '0';
        echo '<label class="switch"><input type="checkbox" name="notify_' . esc_attr($key) . '" value="1"'
            . checked($checked, true, false) . '><span class="switch-track" aria-hidden="true"></span>'
            . esc_html($label) . '</label>';
    }
    echo '<button class="btn" type="submit">Save Notifications</button></form></section>';
}
function mycrms_page_targets(): void {
    [$month] = mycrms_month_range(mycrms_request_text($_GET, 'month', current_time('Y-m')));
    $users = get_users(['role__in'=>['crm_owner','crm_manager','crm_team_leader','crm_sales','administrator'],'orderby'=>'display_name']);
    if (mycrms_level() === 3) {
        $team = mycrms_team_id();
        $users = array_values(array_filter($users, fn($u) => $team > 0 && mycrms_team_id($u->ID) === $team));
    }
    echo '<div class="page-head"><div><h1>Targets</h1><p class="subtitle">Set monthly targets below. Saving updates both user and team targets for the selected month.</p></div><form class="filters" method="get" action="' . esc_url(mycrms_url('targets')) . '">'
        . '<input type="month" name="month" value="' . esc_attr($month) . '"><button class="btn" type="submit">View</button></form></div>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="mycrms_save_targets"><input type="hidden" name="month" value="' . esc_attr($month) . '">';
    wp_nonce_field('mycrms_save_targets');
    echo '<div class="card table-wrap"><table class="table"><thead><tr><th>User</th><th>Calls</th><th>Connected</th><th>Visits</th><th>Bookings</th><th>Revenue (₹)</th><th>Achieved</th></tr></thead><tbody>';
    foreach ($users as $u) {
        $t = mycrms_target_row((int) $u->ID, 0, $month); $a = mycrms_achievement((int) $u->ID, $month);
        echo '<tr><td><strong>' . esc_html($u->display_name) . '</strong><small>' . esc_html(mycrms_designation_label($u->ID)) . '</small></td>';
        foreach (['calls','connected','site_visits','bookings'] as $field) {
            echo '<td><input type="number" min="0" name="targets[' . (int) $u->ID . '][' . $field . ']" value="'
                . (int) ($t->{$field . '_target'} ?? 0) . '"></td>';
        }
        echo '<td><input type="number" min="0" step="any" name="targets[' . (int) $u->ID . '][revenue]" value="'
            . esc_attr((string) ($t->revenue_target ?? 0)) . '"></td>';
        $call_pct = ($t && $t->calls_target > 0) ? min(100, round($a['calls'] * 100 / $t->calls_target)) : 0;
        echo '<td class="nowrap">' . (int) $a['calls'] . ' calls · ' . (int) $a['connected'] . ' connected · '
            . (int) $a['site_visits'] . ' visits · ' . (int) $a['bookings'] . ' booked'
            . '<div class="mini-progress" role="progressbar" aria-label="Calls target progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="'
            . (int) $call_pct . '"><i style="width:' . (int) $call_pct . '%"></i></div><small>'
            . (($t && $t->calls_target > 0) ? (int) $call_pct . '% of calls target' : 'No calls target set') . '</small></td></tr>';
    }
    echo '</tbody></table></div>';
    $visible_teams = array_filter(mycrms_teams(), fn($team) => mycrms_level() !== 3 || (int) $team->id === mycrms_team_id());
    echo '<section class="card"><h2>Team Targets</h2>';
    if (!$visible_teams) { mycrms_empty_state('team', 'No teams yet', 'Create a team from the Team screen to set team targets.', 'Open Team', 'team'); }
    echo '<div class="table-wrap"><table class="table"><thead><tr><th>Team</th><th>Calls</th><th>Connected</th><th>Visits</th><th>Bookings</th><th>Revenue (₹)</th></tr></thead><tbody>';
    foreach (mycrms_teams() as $team) {
        if (mycrms_level() === 3 && (int) $team->id !== mycrms_team_id()) { continue; }
        $t = mycrms_target_row(0, (int) $team->id, $month);
        echo '<tr><td><strong>' . esc_html($team->name) . '</strong></td>';
        foreach (['calls','connected','site_visits','bookings'] as $field) {
            echo '<td><input type="number" min="0" name="team_targets[' . (int) $team->id . '][' . $field . ']" value="'
                . (int) ($t->{$field . '_target'} ?? 0) . '"></td>';
        }
        echo '<td><input type="number" min="0" step="any" name="team_targets[' . (int) $team->id . '][revenue]" value="'
            . esc_attr((string) ($t->revenue_target ?? 0)) . '"></td></tr>';
    }
    echo '</tbody></table></div><div class="form-actions"><button class="btn" type="submit">Save Targets</button>';
    echo '<button class="btn btn-ghost" type="submit" name="copy_last_month" value="1">Copy Last Month</button></div></form></section>';
}

/* ---------------- Dashboard ---------------- */
function mycrms_scoped_count(string $extra, array $params = []): int {
    global $wpdb; [$where, $args] = mycrms_scope_where();
    $sql = 'SELECT COUNT(*) FROM ' . mycrms_table('leads') . " WHERE $where AND $extra";
    $all = array_merge($args, $params);
    return (int) $wpdb->get_var($all ? $wpdb->prepare($sql, $all) : $sql);
}
function mycrms_overdue_followup_count(): int {
    global $wpdb; [$where,$args] = mycrms_scope_where('l');
    $sql = 'SELECT COUNT(*) FROM ' . mycrms_table('followups') . ' f JOIN ' . mycrms_table('leads')
        . " l ON l.id=f.lead_id WHERE $where AND f.status='pending' AND f.due_at<%s"
        . " AND l.stage NOT IN ('booked','rejected','junk')";
    $args[] = current_time('mysql');
    return (int) $wpdb->get_var($wpdb->prepare($sql,$args));
}
/* ---------------- Inline SVG charts v1.6 ---------------- */
function mycrms_chart_colors(): array {
    return ['#5b3df5','#128c4b','#d97706','#0284c7','#db2777','#7c3aed','#475467','#0f766e'];
}
function mycrms_area_chart(array $values, array $labels, string $title): string {
    $max = max(1,max($values ?: [0])); $points = []; $area = ['0,120'];
    $count = max(1,count($values)-1);
    foreach ($values as $i=>$value) {
        $x = round($i * 320 / $count); $y = round(112 - ($value * 96 / $max));
        $points[] = "$x,$y"; $area[] = "$x,$y";
    }
    $area[] = '320,120';
    $html = '<div class="chart"><svg viewBox="0 0 320 130" role="img" aria-label="' . esc_attr($title) . '">'
        . '<polygon class="chart-area" points="' . esc_attr(implode(' ',$area)) . '"/>'
        . '<polyline class="chart-line" points="' . esc_attr(implode(' ',$points)) . '"/></svg>'
        . '<div class="chart-labels">';
    foreach ($labels as $label) { $html .= '<span>' . esc_html($label) . '</span>'; }
    return $html . '</div></div>';
}
function mycrms_bar_chart(array $rows, string $title): string {
    $max = max(1,max(array_map(fn($r)=>(float)$r[1],$rows ?: [[0,0]])));
    $html = '<div class="bar-chart" role="img" aria-label="' . esc_attr($title) . '">';
    foreach ($rows as $i=>$row) {
        $pct = round(((float)$row[1]) * 100 / $max);
        $html .= '<div class="bar-row"><span>' . esc_html($row[0]) . '</span>'
            . '<div class="bar"><i style="width:' . $pct . '%;background:'
            . mycrms_chart_colors()[$i % 8] . '"></i></div><b>' . esc_html((string)$row[1]) . '</b></div>';
    }
    return $html . '</div>';
}
function mycrms_donut_chart(array $rows, string $title): string {
    $total = max(1,array_sum(array_map(fn($r)=>(float)$r[1],$rows)));
    $offset = 25; $circles = ''; $legend = '';
    foreach ($rows as $i=>$row) {
        $pct = ((float)$row[1]) * 100 / $total; $color = mycrms_chart_colors()[$i % 8];
        $circles .= '<circle cx="75" cy="75" r="58" stroke="' . $color . '" stroke-dasharray="'
            . round($pct*3.64,1) . ' 364" stroke-dashoffset="' . round(-$offset*3.64,1) . '"/>';
        $offset += $pct;
        $legend .= '<span><i class="legend-dot" style="background:' . $color . '"></i>'
            . esc_html($row[0]) . ' <b>' . esc_html((string)$row[1]) . '</b> (' . round($pct,1) . '%)</span>';
    }
    return '<div class="donut-wrap"><svg class="donut" viewBox="0 0 150 150" role="img" aria-label="'
        . esc_attr($title) . '">' . $circles . '</svg><div class="legend">' . $legend . '</div></div>';
}
function mycrms_dashboard_charts(): void {
    global $wpdb; [$where,$args] = mycrms_scope_where();
    $values=[];$labels=[];
    for ($i=13;$i>=0;$i--) {
        $date = date('Y-m-d',strtotime(current_time('Y-m-d') . " -$i days"));
        $labels[] = date('d M',strtotime($date));
        $values[] = mycrms_scoped_count('DATE(created_at)=%s',[$date]);
    }
    $source_rows=[];
    $sql='SELECT source k,COUNT(*) c FROM '.mycrms_table('leads')." WHERE $where GROUP BY source ORDER BY c DESC";
    foreach ($wpdb->get_results($args?$wpdb->prepare($sql,$args):$sql) as $r) {
        $source_rows[]=[mycrms_sources()[$r->k]??($r->k?:'Unknown'),(int)$r->c];
    }
    $call_rows=[];
    for ($i=6;$i>=0;$i--) {
        $date=date('Y-m-d',strtotime(current_time('Y-m-d')." -$i days"));
        [$cw,$ca]=mycrms_scope_where('l');
        $sql='SELECT COUNT(*) FROM '.mycrms_table('calls').' c JOIN '.mycrms_table('leads')
            ." l ON l.id=c.lead_id WHERE $cw AND DATE(c.called_at)=%s";
        $ca[]=$date;
        $call_rows[]=[date('D',strtotime($date)),(int)$wpdb->get_var($wpdb->prepare($sql,$ca))];
    }
    echo '<div class="grid-2"><section class="card"><h2>Leads Trend — 14 Days</h2>'
        . mycrms_area_chart($values,$labels,'Leads created in the last 14 days') . '</section>';
    echo '<section class="card"><h2>Lead Sources</h2>'
        . ($source_rows ? mycrms_donut_chart($source_rows,'Lead sources')
            : '<p class="muted">No source data yet.</p>') . '</section></div>';
    echo '<section class="card"><h2>Calls Per Day — 7 Days</h2>'
        . mycrms_bar_chart($call_rows,'Calls per day') . '</section>';
}

function mycrms_page_dashboard(): void {
    global $wpdb;
    $today = current_time('Y-m-d');
    [$where, $args] = mycrms_scope_where();
    $start_today = $today . ' 00:00:00';
    $cards = [
        ['Total Leads', mycrms_scoped_count('1=1'), 'leads', []],
        ['New Today', mycrms_scoped_count('DATE(created_at)=%s', [$today]), 'leads', ['created'=>'today']],
        ['Follow-Ups Today', mycrms_scoped_count('DATE(next_followup_at)=%s AND next_followup_at>=%s AND stage NOT IN ("booked","rejected","junk")', [$today, current_time('mysql')]), 'follow-ups', ['tab'=>'today']],
        ['Overdue Follow-Ups', mycrms_overdue_followup_count(), 'follow-ups', ['tab'=>'overdue']],
        ['Site Visits Today', mycrms_scoped_count('DATE(site_visit_at)=%s AND stage=%s', [$today, 'site_visit_scheduled']), 'site-visits', ['tab'=>'today']],
        ['Booked', mycrms_scoped_count('stage=%s', ['booked']), 'leads', ['stage'=>'booked']],
        ['Rejected', mycrms_scoped_count('stage=%s', ['rejected']), 'leads', ['stage'=>'rejected']],
    ];
    $yesterday = date('Y-m-d', strtotime($today . ' -1 day'));
    $new_yesterday = mycrms_scoped_count('DATE(created_at)=%s', [$yesterday]);
    $new_delta = $cards[1][1] - $new_yesterday;
    $trend = [];
    for ($i = 6; $i >= 0; $i--) {
        $trend[] = mycrms_scoped_count('DATE(created_at)=%s', [date('Y-m-d', strtotime($today . " -$i days"))]);
    }
    $max_trend = max(1, max($trend)); $points = [];
    foreach ($trend as $i => $value) { $points[] = ($i * 12) . ',' . (22 - round($value * 18 / $max_trend)); }
    $icons = ['leads','plus','clock','clock','calendar','check','chart'];
    echo '<h1>Dashboard</h1><p class="subtitle">Hello, ' . esc_html(wp_get_current_user()->display_name) . ' — here is your work for today.</p><div class="kpi-grid">';
    foreach ($cards as $index => $c) {
        echo '<a class="kpi" href="' . esc_url(mycrms_url($c[2], $c[3])) . '"><span class="kpi-top">'
            . '<span class="kpi-icon">' . mycrms_icon($icons[$index] ?? 'dashboard') . '</span>';
        if ($index === 1) {
            echo '<svg class="sparkline" viewBox="0 0 72 24" aria-hidden="true"><polyline points="'
                . esc_attr(implode(' ', $points)) . '"/></svg>';
        }
        echo '</span><span class="label">' . esc_html($c[0]) . '</span><strong>' . (int) $c[1] . '</strong>';
        if ($index === 1) {
            echo '<span class="delta ' . ($new_delta >= 0 ? 'up' : 'down') . '">'
                . ($new_delta >= 0 ? '+' : '') . (int) $new_delta . ' vs yesterday</span>';
        }
        echo '</a>';
    }
    echo '</div><div class="grid-2"><section class="card"><h2>Lead Funnel</h2>';
    $sql = 'SELECT stage, COUNT(*) c FROM ' . mycrms_table('leads') . " WHERE $where GROUP BY stage";
    $rows = $wpdb->get_results($args ? $wpdb->prepare($sql, $args) : $sql);
    $counts = []; $total = 0;
    foreach ($rows as $r) { $counts[$r->stage] = (int) $r->c; $total += (int) $r->c; }
    if (!$total) { mycrms_empty_state('leads', 'No leads yet', 'Add your first lead to start building the funnel.', 'Add Lead', 'leads/new'); }
    // Counts are current-stage counts (same as Leads/Reports). Conversion
    // uses cumulative "reached at least this stage" totals along the
    // pipeline, so it is always 0-100 and never a fake 100% from a
    // zero-count previous stage. Exit stages show no conversion.
    $pipeline = ['new','assigned','attempted','connected','interested','follow_up',
        'site_visit_scheduled','site_visit_done','negotiation','booked'];
    $reached = []; $running = 0;
    foreach (array_reverse($pipeline) as $key) { $running += $counts[$key] ?? 0; $reached[$key] = $running; }
    foreach (mycrms_stages() as $key => $label) {
        $c = $counts[$key] ?? 0; $pct = $total ? round($c * 100 / $total) : 0;
        $conversion = null;
        $pos = array_search($key, $pipeline, true);
        if ($pos !== false && $pos > 0 && ($reached[$pipeline[$pos - 1]] ?? 0) > 0) {
            $conversion = min(100, round($reached[$key] * 100 / $reached[$pipeline[$pos - 1]]));
        }
        echo '<div class="funnel-row"><span>' . esc_html($label) . '</span><div class="bar" role="progressbar" aria-label="'
            . esc_attr($label) . '" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . (int) $pct
            . '"><i style="width:' . (int) $pct . '%"></i></div><b>' . $c . ' (' . $pct . '%)'
            . ($conversion !== null ? '<small>' . (int) $conversion . '% conv.</small>' : '') . '</b></div>';
    }
    echo '</section><section class="card"><h2>Today\'s Follow-Ups & Site Visits</h2>';
    $sql = 'SELECT * FROM ' . mycrms_table('leads') . " WHERE $where AND (DATE(next_followup_at)=%s OR (DATE(site_visit_at)=%s AND stage='site_visit_scheduled') OR (next_followup_at < %s AND stage NOT IN ('booked','rejected','junk'))) ORDER BY COALESCE(next_followup_at, site_visit_at) ASC LIMIT 15";
    $due = $wpdb->get_results($wpdb->prepare($sql, array_merge($args, [$today, $today, current_time('mysql')])));
    if (!$due) { echo '<p class="muted">Nothing is due today.</p>'; }
    foreach ($due as $lead) {
        $overdue = $lead->next_followup_at && strtotime($lead->next_followup_at) < current_time('timestamp');
        echo '<div class="list-row"><div><a href="' . esc_url(mycrms_url('leads/' . $lead->id)) . '"><strong>' . esc_html($lead->name) . '</strong></a> ' . mycrms_stage_badge($lead->stage);
        echo '<small class="' . ($overdue ? 'danger' : 'muted') . '">Follow-up: ' . esc_html(mycrms_dt($lead->next_followup_at)) . ' · Visit: ' . esc_html(mycrms_dt($lead->site_visit_at)) . ' · ' . esc_html(mycrms_user_name((int) $lead->assigned_to)) . '</small></div>';
        echo '<div class="row-actions">';
        if (mycrms_can_edit_lead($lead)) {
            echo mycrms_is_opted_out($lead) ? '<span class="badge stage-rejected">Opted out</span>' : '<a class="btn btn-small" href="tel:' . esc_attr(preg_replace('/[^0-9+]/', '', $lead->phone)) . '">Call</a>';
            if (mycrms_can_whatsapp($lead)) { echo '<a class="btn btn-small btn-wa" target="_blank" rel="noopener" href="' . esc_url(mycrms_whatsapp_link($lead)) . '">WhatsApp</a>'; }
        }
        echo '</div></div>';
    }
    echo '</section></div>'; mycrms_dashboard_charts(); echo '<div class="grid-2">'; mycrms_render_my_progress(); mycrms_render_leaderboard(); echo '</div><section class="card"><h2>Recent Activity</h2>';
    [$w2, $a2] = mycrms_scope_where('l');
    $sql = 'SELECT a.*, l.name lead_name FROM ' . mycrms_table('activities') . ' a JOIN ' . mycrms_table('leads')
        . " l ON l.id=a.lead_id WHERE $w2" . (mycrms_level() === 5 ? " AND a.type IN ('create','stage','assign')" : '') . " ORDER BY a.id DESC LIMIT 12";
    $acts = $wpdb->get_results($a2 ? $wpdb->prepare($sql, $a2) : $sql);
    if (!$acts) { echo '<p class="muted">No activity yet.</p>'; }
    foreach ($acts as $a) {
        echo '<div class="list-row"><div><strong>' . esc_html($a->title) . '</strong> — <a href="' . esc_url(mycrms_url('leads/' . $a->lead_id)) . '">' . esc_html($a->lead_name) . '</a>';
        echo '<small class="muted">' . esc_html(mycrms_dt($a->created_at)) . (mycrms_level() === 5 ? '' : ' · ' . esc_html(mycrms_user_name((int) $a->user_id))) . '</small></div></div>';
    }
    echo '</section>';
}

/* ---------------- Leads list / form ---------------- */
function mycrms_page_leads(): void {
    global $wpdb;
    $s = mycrms_request_text($_GET, 'q');
    $stage = mycrms_request_key($_GET, 'stage', ''); $source = mycrms_request_key($_GET, 'source', '');
    $assigned = (int) ($_GET['assigned'] ?? 0); $city = mycrms_request_text($_GET, 'city');
    $sort = mycrms_request_key($_GET, 'sort', 'newest'); $tag_filter = sanitize_key(mycrms_request_text($_GET, 'tag'));
    [$where, $args] = mycrms_scope_where();
    $conds = [$where];
    if ($s !== '') { $like = '%' . $wpdb->esc_like($s) . '%'; $conds[] = '(name LIKE %s OR phone LIKE %s OR email LIKE %s OR city LIKE %s OR preferred_location LIKE %s)'; array_push($args, $like, $like, $like, $like, $like); }
    if ($stage !== '' && isset(mycrms_stages()[$stage])) { $conds[] = 'stage=%s'; $args[] = $stage; }
    if ($source !== '' && isset(mycrms_sources()[$source])) { $conds[] = 'source=%s'; $args[] = $source; }
    if ($assigned > 0 && mycrms_level() <= 3) { $conds[] = 'assigned_to=%d'; $args[] = $assigned; }
    if ($city !== '') { $conds[] = 'city LIKE %s'; $args[] = '%' . $wpdb->esc_like($city) . '%'; }
    $created = mycrms_request_key($_GET, 'created', '');
    if ($created === 'today') { $conds[] = 'DATE(created_at)=%s'; $args[] = current_time('Y-m-d'); }
    if ($tag_filter !== '') {
        $conds[] = 'id IN (SELECT lead_id FROM ' . mycrms_table('lead_tags') . ' WHERE tag=%s)';
        $args[] = $tag_filter;
    }
    $per_page = 50;
    $paged = max(1, (int) ($_GET['paged'] ?? 1));
    $where_sql = implode(' AND ', $conds);
    $count_sql = 'SELECT COUNT(*) FROM ' . mycrms_table('leads') . ' WHERE ' . $where_sql;
    $total_leads = (int) $wpdb->get_var($args ? $wpdb->prepare($count_sql, $args) : $count_sql);
    $pages = max(1, (int) ceil($total_leads / $per_page));
    $paged = min($paged, $pages);
    $order = ['newest'=>'id DESC','oldest'=>'id ASC','name'=>'name ASC, id DESC','followup'=>'next_followup_at IS NULL, next_followup_at ASC, id DESC'][$sort] ?? 'id DESC';
    $sql = 'SELECT * FROM ' . mycrms_table('leads') . ' WHERE ' . $where_sql . ' ORDER BY ' . $order . ' LIMIT %d OFFSET %d';
    $leads = $wpdb->get_results($wpdb->prepare($sql, array_merge($args, [$per_page, ($paged - 1) * $per_page])));
    echo '<div class="page-head"><h1>Leads <small class="muted">(' . $total_leads . ')</small></h1><div>';
    if (mycrms_level() <= 2) { echo '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('import')) . '">CSV Import</a> '; }
    echo '<a class="btn" href="' . esc_url(mycrms_url('leads/new')) . '">+ Add Lead</a></div></div>';
    echo '<form class="filters card" method="get" action="' . esc_url(mycrms_url('leads')) . '">';
    echo '<label>Search' . mycrms_help('leads.search') . '<input type="search" name="q" placeholder="Name / phone / email" value="' . esc_attr($s) . '"></label>';
    echo '<label>Stage'; mycrms_select('stage', mycrms_stages(), $stage, 'All Stages'); echo '</label>';
    echo '<label>Source'; mycrms_select('source', mycrms_sources(), $source, 'All Sources'); echo '</label>';
    if (mycrms_level() <= 3) {
        $opts = []; foreach (mycrms_assignable_users() as $u) { $opts[$u->ID] = $u->display_name; }
        echo '<label>Assigned User' . mycrms_help('leads.assigned'); mycrms_select('assigned', $opts, (string) $assigned, 'All Users'); echo '</label>';
    }
    echo '<label>City<input name="city" placeholder="City" value="' . esc_attr($city) . '"></label>';
    echo '<label>Tag<input name="tag" value="' . esc_attr($tag_filter) . '" placeholder="hot, investor"></label>'; echo '<label>Sort'; mycrms_select('sort', ['newest'=>'Newest first','oldest'=>'Oldest first','name'=>'Name A–Z','followup'=>'Next follow-up'], $sort); echo '</label>';
    echo '<button class="btn" type="submit">Filter</button>';
    echo '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('leads')) . '">Reset</a></form>';
    if (!$leads) { echo '<div class="card">'; mycrms_empty_state('leads', 'No leads found', 'Change the filters or add a new lead.', 'Add Lead', 'leads/new'); echo '</div>'; return; }
    $can_bulk = mycrms_level() <= 3;
    if ($can_bulk) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" id="bulk-form">';
        echo '<input type="hidden" name="action" value="mycrms_bulk_assign">'; wp_nonce_field('mycrms_bulk_assign');
        echo '<div class="bulk-bar card"><label class="check"><input type="checkbox" id="select-all"> Select all</label><span id="bulk-count">0 selected</span>';
        $opts = []; foreach (mycrms_assignable_users() as $u) { $opts[$u->ID] = $u->display_name . ' (' . mycrms_designation_label($u->ID) . ')'; }
        mycrms_select('assign_to', $opts, '', 'Assign to…', 'required');
        echo '<button class="btn" type="submit" id="bulk-assign-button" disabled>Bulk Assign</button></div>';
    }
    echo '<div class="card table-wrap"><table class="table"><thead><tr>';
    if ($can_bulk) { echo '<th></th>'; }
    echo '<th>Lead</th><th>Requirement</th><th>Stage</th><th>Source</th><th>Assigned</th><th>Next Follow-Up' . mycrms_help('leads.col_followup') . '</th><th>Actions</th></tr></thead><tbody>';
    foreach ($leads as $lead) {
        echo '<tr>';
        if ($can_bulk) { echo '<td><input type="checkbox" class="lead-check" name="lead_ids[]" value="' . (int) $lead->id . '"></td>'; }
        echo '<td><a href="' . esc_url(mycrms_url('leads/' . $lead->id)) . '"><strong>' . esc_html($lead->name) . '</strong></a><small>' . esc_html($lead->phone) . ($lead->city ? ' · ' . esc_html($lead->city) : '') . '</small></td>';
        $req = trim(ucfirst((string) $lead->requirement_type) . ' ' . ($lead->bhk ? $lead->bhk . ' BHK ' : '') . $lead->property_type);
        echo '<td>' . esc_html($req ?: '—') . '<small>' . esc_html($lead->preferred_location ?: $lead->project_interest) . ' ' . esc_html($lead->budget_max ? mycrms_money($lead->budget_max) : $lead->budget) . '</small></td>';
        echo '<td>' . mycrms_stage_badge($lead->stage) . ' ' . mycrms_temp_badge($lead) . '</td>';
        echo '<td>' . esc_html(mycrms_sources()[$lead->source] ?? $lead->source) . '</td>';
        echo '<td>' . esc_html(mycrms_user_display((int) $lead->assigned_to)) . '</td>';
        $over = $lead->next_followup_at && strtotime($lead->next_followup_at) < current_time('timestamp') && !in_array($lead->stage, ['booked','rejected','junk'], true);
        echo '<td class="' . ($over ? 'danger' : '') . '">' . esc_html(mycrms_dt($lead->next_followup_at)) . '</td>';
        echo '<td class="row-actions">';
        if (mycrms_can_edit_lead($lead)) {
            echo '<a class="btn btn-small" href="tel:' . esc_attr(preg_replace('/[^0-9+]/', '', $lead->phone)) . '">Call</a> ';
            if (mycrms_can_whatsapp($lead)) { echo '<a class="btn btn-small btn-wa" target="_blank" rel="noopener" href="' . esc_url(mycrms_whatsapp_link($lead)) . '">WhatsApp</a>'; }
            else { echo '<span class="badge stage-rejected">' . esc_html(mycrms_consent_label($lead)) . '</span>'; }
        } else { echo '<a class="btn btn-small btn-ghost" href="' . esc_url(mycrms_url('leads/' . $lead->id)) . '">View Status</a>'; }
        echo '</td></tr>';
    }
    echo '</tbody></table></div>';
    if ($can_bulk) { echo '</form>'; }
    if ($pages > 1) {
        $base_args = array_filter(['q'=>$s,'stage'=>$stage,'source'=>$source,'assigned'=>$assigned ?: null,'city'=>$city,'created'=>$created,'tag'=>$tag_filter,'sort'=>$sort !== 'newest' ? $sort : '']);
        echo '<nav class="pagination" aria-label="Leads pages">';
        if ($paged > 1) { echo '<a class="btn btn-ghost btn-small" href="' . esc_url(mycrms_url('leads', array_merge($base_args, ['paged'=>$paged - 1]))) . '">Previous</a>'; }
        echo '<span>Page ' . $paged . ' of ' . $pages . '</span>';
        if ($paged < $pages) { echo '<a class="btn btn-ghost btn-small" href="' . esc_url(mycrms_url('leads', array_merge($base_args, ['paged'=>$paged + 1]))) . '">Next</a>'; }
        echo '</nav>';
    }
}
function mycrms_lead_form($lead): void {
    $is_new = !$lead;
    $v = fn($k, $d = '') => $lead ? (string) ($lead->$k ?? $d) : $d;
    echo '<h1>' . ($is_new ? 'Add Lead' : 'Edit Lead — ' . esc_html($lead->name)) . '</h1>';
    echo '<form class="card form-grid" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<div class="form-section"><h2>Contact</h2></div>';
    echo '<input type="hidden" name="action" value="mycrms_save_lead"><input type="hidden" name="lead_id" value="' . (int) ($lead->id ?? 0) . '">';
    wp_nonce_field('mycrms_save_lead');
    echo '<label>Name *' . mycrms_help('lead.name') . '<input name="name" required value="' . esc_attr($v('name')) . '"></label>';
    echo '<label>Phone *' . mycrms_help('lead.phone') . '<input name="phone" required value="' . esc_attr($v('phone')) . '" placeholder="9876543210"></label>';
    echo '<label>WhatsApp' . mycrms_help('lead.whatsapp') . '<input name="whatsapp" value="' . esc_attr($v('whatsapp')) . '" placeholder="Same as phone if blank"></label>';
    echo '<label>Email<input type="email" name="email" value="' . esc_attr($v('email')) . '"></label>';
    echo '<label>City<input name="city" value="' . esc_attr($v('city')) . '"></label>';
    echo '<label>Company<input name="company" value="' . esc_attr($v('company')) . '"></label>';
    echo '<label>Source'; mycrms_select('source', mycrms_sources(), $v('source', 'manual')); echo '</label>';
    echo '<label>Campaign<input name="campaign" value="' . esc_attr($v('campaign')) . '"></label>';
    echo '<label>Requirement'; mycrms_select('requirement_type', ['buy'=>'Buy','rent'=>'Rent','sell'=>'Sell'], $v('requirement_type', 'buy')); echo '</label>';
    echo '<label>Property Type'; mycrms_select('property_type', ['flat'=>'Flat','villa'=>'Villa','plot'=>'Plot','commercial'=>'Commercial','office'=>'Office'], $v('property_type'), 'Select'); echo '</label>';
    echo '<label>BHK' . mycrms_help('lead.bhk'); mycrms_select('bhk', ['1'=>'1 BHK','2'=>'2 BHK','3'=>'3 BHK','4'=>'4 BHK','5+'=>'5+ BHK'], $v('bhk'), 'Select'); echo '</label>';
    echo '<label>Budget Min (₹)' . mycrms_help('lead.budget') . '<input type="number" step="any" name="budget_min" value="' . esc_attr($v('budget_min')) . '"></label>';
    echo '<label>Budget Max (₹)<input type="number" step="any" name="budget_max" value="' . esc_attr($v('budget_max')) . '"></label>';
    echo '<label>Preferred Location<input name="preferred_location" value="' . esc_attr($v('preferred_location')) . '"></label>';
    echo '<label>Project Interest<input name="project_interest" value="' . esc_attr($v('project_interest')) . '"></label>';
    echo '<label>Product Interest<input name="product_interest" value="' . esc_attr($v('product_interest')) . '"></label>';
    if (mycrms_level() !== 5) {
    $stage_options = mycrms_is_caller()
        ? array_intersect_key(mycrms_stages(), array_flip(array_merge(['new','assigned'], mycrms_caller_stages())))
        : mycrms_stages();
    echo '<label>Stage'; mycrms_select('stage', $stage_options, $v('stage', 'new')); echo '</label>';
    echo '<label>Rejection Reason (if Rejected)' . mycrms_help('lead.rejection_reason'); mycrms_select('rejection_reason', mycrms_rejection_reasons(), $v('rejection_reason'), 'Select reason'); echo '</label>';
    echo '<label>Next Follow-Up' . mycrms_help('lead.followup') . '<input type="datetime-local" name="next_followup_at" value="' . esc_attr(mycrms_input_dt($v('next_followup_at'))) . '"></label>';
    echo '<label>Site Visit Date' . mycrms_help('lead.site_visit') . '<input type="datetime-local" name="site_visit_at" value="' . esc_attr(mycrms_input_dt($v('site_visit_at'))) . '"></label>';
    if (!mycrms_is_caller()) { echo '<label>Deal / Booked Value (₹)' . mycrms_help('lead.deal_value') . '<input type="number" step="any" name="deal_value" value="' . esc_attr($v('deal_value')) . '"></label>'; }
    }
    if (mycrms_level() <= 3) {
        $opts = []; foreach (mycrms_assignable_users() as $u) { $opts[$u->ID] = $u->display_name . ' (' . mycrms_designation_label($u->ID) . ')'; }
        echo '<div class="form-section"><h2>Assignment and Stage</h2></div>'; echo '<label>Assigned To' . mycrms_help('lead.assigned_to'); mycrms_select('assigned_to', $opts, $v('assigned_to'), 'Unassigned'); echo '</label>';
    }
    $consent = $lead ? mycrms_consent_status($lead) : 'unknown';
    echo '<label>WhatsApp Consent' . mycrms_help('lead.consent'); mycrms_select('whatsapp_consent_status',
        ['unknown'=>'Unknown — not confirmed','opted_in'=>'Opted in','opted_out'=>'Opted out'],$consent);
    echo '<small>Unknown is not consent. Marketing/template automation requires Opted in.</small></label>';
    echo '<label class="full">Notes<textarea name="notes" rows="3">' . esc_textarea($v('notes')) . '</textarea></label>';
    echo '<div class="full form-actions"><button class="btn" type="submit">' . ($is_new ? 'Add Lead' : 'Save Lead') . '</button>';
    echo '<a class="btn btn-ghost" href="' . esc_url($is_new ? mycrms_url('leads') : mycrms_url('leads/' . $lead->id)) . '">Cancel</a></div></form>';
}

/* ---------------- Lead detail ---------------- */
function mycrms_page_lead_detail($lead): void {
    global $wpdb;
    echo '<div class="page-head"><div><h1>' . esc_html($lead->name) . ' ' . mycrms_stage_badge($lead->stage) . ' ' . mycrms_temp_badge($lead) . '</h1>';
    echo '<p class="muted">' . esc_html($lead->phone) . ($lead->email ? ' · ' . esc_html($lead->email) : '') . ' · ' . esc_html(mycrms_sources()[$lead->source] ?? $lead->source) . ' · Assigned: ' . esc_html(mycrms_user_display((int) $lead->assigned_to)) . '</p></div>';
    echo '<div class="row-actions">';
    if (mycrms_can_edit_lead($lead)) {
        echo mycrms_is_opted_out($lead) ? '<span class="btn btn-ghost" aria-disabled="true">Call disabled — opted out</span>' : '<a class="btn" href="tel:' . esc_attr(preg_replace('/[^0-9+]/', '', $lead->phone)) . '">Call</a>';
        if (mycrms_can_whatsapp($lead)) {
            echo '<a class="btn btn-wa" target="_blank" rel="noopener" href="' . esc_url(mycrms_whatsapp_link($lead, 'welcome')) . '">WhatsApp</a>';
        } else { echo '<span class="badge stage-rejected">WhatsApp: ' . esc_html(mycrms_consent_label($lead)) . '</span>'; }
        echo '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('leads/' . $lead->id . '/edit')) . '">Edit</a>';
    } else { echo '<span class="badge">Read-only Channel Partner view</span>'; }
    echo '</div></div>';
    echo '<div class="lead-grid"><section class="card"><h2>Profile & Requirement</h2><dl class="dl">';
    $rows = ['City'=>$lead->city,'Company'=>$lead->company,'Requirement'=>ucfirst((string)$lead->requirement_type) . ' ' . $lead->bhk . ' BHK ' . $lead->property_type,
        'Budget'=>($lead->budget_min || $lead->budget_max) ? mycrms_money($lead->budget_min) . ' – ' . mycrms_money($lead->budget_max) : $lead->budget,
        'Preferred Location'=>$lead->preferred_location,'Project Interest'=>$lead->project_interest,
        'Campaign'=>$lead->campaign,'Disposition'=>mycrms_dispositions()[$lead->disposition] ?? $lead->disposition,
        'Rejection Reason'=>mycrms_rejection_reasons()[$lead->rejection_reason] ?? $lead->rejection_reason,
        'Next Follow-Up'=>mycrms_dt($lead->next_followup_at),'Site Visit'=>mycrms_dt($lead->site_visit_at),
        'Deal Value'=>mycrms_is_caller() ? '' : mycrms_money($lead->deal_value),'WhatsApp Consent'=>mycrms_consent_label($lead),'Created'=>mycrms_dt($lead->created_at),'Notes'=>mycrms_level() === 5 ? '' : $lead->notes];
    foreach ($rows as $k => $val) { if (trim((string) $val) !== '' && $val !== '—') { echo '<dt>' . esc_html($k) . '</dt><dd>' . esc_html((string) $val) . '</dd>'; } }
    echo '</dl>';
    // Matched properties
    $conds = ["status='available'"]; $args = [];
    if ($lead->city) { $conds[] = '(city LIKE %s OR location LIKE %s)'; $args[] = '%' . $wpdb->esc_like($lead->city) . '%'; $args[] = '%' . $wpdb->esc_like($lead->preferred_location ?: $lead->city) . '%'; }
    if ($lead->budget_max > 0) { $conds[] = '(price=0 OR price <= %f)'; $args[] = (float) $lead->budget_max * 1.15; }
    if ($lead->bhk) { $conds[] = '(bhk=%s OR bhk="")'; $args[] = $lead->bhk; }
    $sql = 'SELECT * FROM ' . mycrms_table('properties') . ' WHERE ' . implode(' AND ', $conds) . ' ORDER BY id DESC LIMIT 5';
    $matches = $wpdb->get_results($args ? $wpdb->prepare($sql, $args) : $sql);
    echo '<h3>Matched Properties' . mycrms_help('detail.matched') . '</h3>';
    if (!$matches) { echo '<p class="muted">No matching properties found. <a href="' . esc_url(mycrms_url('properties')) . '">View properties</a>.</p>'; }
    foreach ($matches as $p) {
        echo '<div class="list-row"><div><strong>' . esc_html($p->title) . '</strong><small>' . esc_html($p->bhk . ' BHK · ' . $p->location . ', ' . $p->city . ' · ' . mycrms_money($p->price)) . '</small></div>';
        echo (mycrms_can_edit_lead($lead) && mycrms_can_whatsapp($lead) ? '<a class="btn btn-small btn-wa" target="_blank" rel="noopener" href="' . esc_url(mycrms_whatsapp_link($lead, 'property', (int) $p->id)) . '">Send on WhatsApp</a>' : mycrms_property_share_btn($p)) . '</div>';
    }
    if (mycrms_level() <= 2) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" onsubmit="return confirm(\'Delete this lead permanently?\')">';
        echo '<input type="hidden" name="action" value="mycrms_delete_lead"><input type="hidden" name="lead_id" value="' . (int) $lead->id . '">';
        wp_nonce_field('mycrms_delete_lead');
        echo '<button class="btn btn-danger btn-small" type="submit">Delete Lead</button></form>';
    }
    echo '</section><section class="card"><h2>Timeline' . mycrms_help('detail.timeline') . '</h2>';
    $act_sql = 'SELECT * FROM ' . mycrms_table('activities') . ' WHERE lead_id=%d'
        . (mycrms_level() === 5 ? " AND type IN ('create','stage','assign')" : '')
        . ' ORDER BY id DESC LIMIT 60';
    $acts = $wpdb->get_results($wpdb->prepare($act_sql, $lead->id));
    if (!$acts) { echo '<p class="muted">No activity yet.</p>'; }
    $deduped = [];
    foreach ($acts as $a) {
        $last = end($deduped);
        if ($last && $a->type === 'stage' && $last->type === 'stage'
            && $last->title === $a->title && (string) $last->description === (string) $a->description) {
            $last->repeat_count = ($last->repeat_count ?? 1) + 1; continue;
        }
        $a->repeat_count = 1; $deduped[] = $a;
    }
    foreach ($deduped as $a) {
        echo '<div class="timeline-item"><strong>' . esc_html($a->title)
            . (($a->repeat_count ?? 1) > 1 ? ' <span class="badge">x' . (int) $a->repeat_count . '</span>' : '') . '</strong>';
        if ($a->description) { echo '<p>' . nl2br(esc_html($a->description)) . '</p>'; }
        echo '<small class="muted">' . esc_html(mycrms_dt($a->created_at)) . ' · ' . esc_html(mycrms_user_name((int) $a->user_id)) . '</small></div>';
    }
    $calls = mycrms_level() === 5 ? [] : $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mycrms_table('calls') . ' WHERE lead_id=%d ORDER BY id DESC LIMIT 30', $lead->id));
    if ($calls) {
        echo '<h3>Call Records</h3>';
        foreach ($calls as $c) {
            echo '<div class="timeline-item"><strong>' . esc_html(mycrms_dispositions()[$c->disposition] ?? $c->disposition) . '</strong> · ' . esc_html(ucfirst($c->direction));
            echo ' · ' . esc_html(round($c->duration_seconds / 60, 1)) . ' min';
            if ($c->notes) { echo '<p>' . nl2br(esc_html($c->notes)) . '</p>'; }
            if ($c->recording_url) { echo '<audio controls preload="none" src="' . esc_url($c->recording_url) . '"></audio>'; }
            echo '<small class="muted">' . esc_html(mycrms_dt($c->called_at)) . ' · ' . esc_html(mycrms_user_name((int) $c->user_id)) . '</small></div>';
        }
    }
    echo '</section><aside class="card actions-card"><h2>Actions</h2>';
    if (!mycrms_can_edit_lead($lead)) {
        echo '<p class="muted">You can view this lead and its status. Stage, call, and note updates are handled by the sales team.</p>';
        echo '<p><strong>Current stage:</strong> ' . mycrms_stage_badge($lead->stage) . '</p></aside></div>';
        return;
    }
    echo '<h3>WhatsApp</h3>';
    if (!mycrms_can_whatsapp($lead)) {
        echo '<p class="muted">' . (mycrms_is_opted_out($lead)
            ? 'This lead has opted out of WhatsApp messages.'
            : 'WhatsApp consent is unknown for this lead. Unknown is not consent; confirm opt-in before messaging.') . '</p>';
    } else {
        echo '<div class="wa-actions">';
        foreach (mycrms_whatsapp_templates() as $key => $tpl) {
            if ($key === 'property') { continue; }
            echo '<a class="btn btn-wa btn-small" target="_blank" rel="noopener" href="'
                . esc_url(mycrms_whatsapp_link($lead, $key)) . '">' . esc_html($tpl['label']) . '</a>';
        }
        echo '</div>';
        if (mycrms_whatsapp_connected() && !mycrms_is_caller()) {
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" onsubmit="return confirm(\'Send the approved WhatsApp template to this lead?\')">';
            echo '<input type="hidden" name="action" value="mycrms_whatsapp_api_send"><input type="hidden" name="lead_id" value="' . (int) $lead->id . '">';
            wp_nonce_field('mycrms_whatsapp_api_send');
            echo '<label class="check"><input type="checkbox" name="confirm_send" value="1" required> I confirm this lead has opted in</label>';
            echo '<button class="btn btn-block" type="submit">Send Approved Template via API</button></form>';
        } else {
            echo '<p class="muted">WhatsApp Business API: Not connected — Click-to-Chat is active.</p>';
        }
    }
    echo '<hr>';
    // Stage change
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><h3>Change Stage</h3>';
    echo '<input type="hidden" name="action" value="mycrms_stage_change"><input type="hidden" name="lead_id" value="' . (int) $lead->id . '">';
    wp_nonce_field('mycrms_stage_change');
    $stage_options = mycrms_is_caller()
        ? array_intersect_key(mycrms_stages(), array_flip(mycrms_caller_stages()))
        : mycrms_stages();
    echo '<label>Stage'; mycrms_select('stage', $stage_options, $lead->stage); echo '</label>';
    echo '<label>Rejection Reason'; mycrms_select('rejection_reason', mycrms_rejection_reasons(), $lead->rejection_reason, 'Select if Rejected'); echo '</label>';
    echo '<label>Follow-Up Date<input type="datetime-local" name="next_followup_at" value="' . esc_attr(mycrms_input_dt($lead->next_followup_at)) . '"></label>';
    echo '<label>Site Visit Date' . mycrms_help('lead.site_visit') . '<input type="datetime-local" name="site_visit_at" value="' . esc_attr(mycrms_input_dt($lead->site_visit_at)) . '"></label>';
    if (!mycrms_is_caller()) { echo '<label>Deal Value (₹)' . mycrms_help('lead.deal_value') . '<input type="number" step="any" name="deal_value" value="' . esc_attr($lead->deal_value) . '"></label>'; }
    echo '<button class="btn btn-block" type="submit">Update Stage</button></form><hr>';
    // Log call
    echo '<form id="quick-log" class="quick-log" method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '"><h3>Log Call</h3>';
    echo '<input type="hidden" name="action" value="mycrms_add_call"><input type="hidden" name="lead_id" value="' . (int) $lead->id . '">';
    wp_nonce_field('mycrms_add_call');
    $quick = ['connected'=>'Connected','rnr'=>'No answer','busy'=>'Busy','call_later'=>'Call later','interested'=>'Interested','site_visit_fixed'=>'Visit fixed','not_interested'=>'Not interested','wrong_number'=>'Wrong number'];
    echo '<div class="qchips" data-target="disposition" role="group" aria-label="Call outcome">';
    foreach ($quick as $k => $lab) { if (isset(mycrms_dispositions()[$k])) { echo '<button type="button" class="chip" data-val="' . esc_attr($k) . '">' . esc_html($lab) . '</button>'; } }
    echo '</div>';
    echo '<label>Disposition' . mycrms_help('detail.disposition'); mycrms_select('disposition', mycrms_dispositions(), 'connected'); echo '</label>';
    echo '<label>Duration (minutes)' . mycrms_help('detail.duration') . '<input type="number" step="0.5" min="0" name="duration_minutes" value="0"></label>';
    echo '<div class="qchips" data-target="duration_minutes" role="group" aria-label="Call length"><button type="button" class="chip" data-val="1">1 min</button><button type="button" class="chip" data-val="2">2 min</button><button type="button" class="chip" data-val="5">5 min</button><button type="button" class="chip" data-val="10">10 min</button></div>';
    echo '<label>Call Notes<textarea name="notes" rows="2" placeholder="What was discussed?"></textarea></label>';
    echo '<label>Next Follow-Up' . mycrms_help('lead.followup') . '<input type="datetime-local" name="next_followup_at"></label>';
    echo '<div class="qchips" data-target="next_followup_at" role="group" aria-label="Quick follow-up"><button type="button" class="chip" data-days="0" data-at="18:00">Today 6 pm</button><button type="button" class="chip" data-days="1" data-at="11:00">Tomorrow 11 am</button><button type="button" class="chip" data-days="3" data-at="11:00">In 3 days</button><button type="button" class="chip" data-days="7" data-at="11:00">Next week</button></div>';
    echo '<details class="more"><summary>More: direction, recording</summary>';
    echo '<label>Direction'; mycrms_select('direction', ['outgoing'=>'Outgoing','incoming'=>'Incoming'], 'outgoing'); echo '</label>';
    echo '<label>Recording Upload<input type="file" name="recording" accept="audio/*,.mp3,.m4a,.wav,.ogg,.amr"></label>';
    echo '<label>OR Recording URL<input type="url" name="recording_url" placeholder="https://…"></label></details>';
    echo '<button class="btn btn-block" type="submit">Save Call Log</button></form><hr>';
    // Sticky action bar for phones: Call | WhatsApp | Log
    echo '<div class="lead-actionbar" role="toolbar" aria-label="Quick actions"><a class="btn" data-call href="tel:' . esc_attr(preg_replace('/[^0-9+]/', '', $lead->phone)) . '">Call</a>'
        . (mycrms_can_whatsapp($lead) ? '<a class="btn btn-wa" target="_blank" rel="noopener" href="' . esc_url(mycrms_whatsapp_link($lead)) . '">WhatsApp</a>' : '')
        . '<a class="btn btn-ghost" href="#quick-log" data-log>Log call</a></div>';
    // Note
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><h3>Add Note</h3>';
    echo '<input type="hidden" name="action" value="mycrms_add_note"><input type="hidden" name="lead_id" value="' . (int) $lead->id . '">';
    wp_nonce_field('mycrms_add_note');
    echo '<label>Note<textarea name="note" rows="2" required></textarea></label>';
    echo '<button class="btn btn-block btn-ghost" type="submit">Add Note</button></form><hr>';
    // Extension point for optional modules in future versions. V1 is a proper CRM only:
    // no AI runtime, no external AI API call, and no API key requirement.
    echo '<hr><h3>Visit Feedback</h3><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'
        . '<input type="hidden" name="action" value="mycrms_lead_extras"><input type="hidden" name="lead_id" value="' . (int) $lead->id . '">';
    wp_nonce_field('mycrms_lead_extras');
    echo '<label>Feedback<textarea name="visit_feedback" rows="3">' . esc_textarea($lead->visit_feedback ?? '') . '</textarea></label>';
    $checklist = json_decode((string) ($lead->booking_checklist ?? ''),true) ?: [];
    echo '<h3>Booking Checklist' . mycrms_help('detail.checklist') . '</h3>';
    foreach (['token_received'=>'Token received','agreement'=>'Agreement signed','kyc'=>'KYC complete','loan'=>'Loan / payment plan','registration'=>'Registration scheduled'] as $key=>$label) {
        echo '<label class="check"><input type="checkbox" name="booking_checklist[]" value="' . esc_attr($key) . '"'
            . checked(in_array($key,$checklist,true),true,false) . '> ' . esc_html($label) . '</label>';
    }
    echo '<label class="check"><input type="checkbox" name="archived" value="1"'
        . checked((int) ($lead->archived ?? 0),1,false) . '> Archived</label>'
        . '<button class="btn btn-small" type="submit">Save Lead Details</button></form>';
    echo '<hr><h3>Tags</h3><p>';
    foreach (mycrms_lead_tags((int) $lead->id) as $tag) { echo '<span class="badge">' . esc_html($tag) . '</span> '; }
    echo '</p><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'
        . '<input type="hidden" name="action" value="mycrms_lead_tag"><input type="hidden" name="lead_id" value="' . (int) $lead->id . '">';
    wp_nonce_field('mycrms_lead_tag');
    echo '<label>Tag<input name="tag" placeholder="hot"></label><div class="form-actions">'
        . '<button class="btn btn-small" type="submit">Add Tag</button>'
        . '<button class="btn btn-small btn-ghost" name="remove_tag" value="1" type="submit">Remove Tag</button></div></form>';
    if (mycrms_level() <= 2) {
        global $wpdb;
        $published = $wpdb->get_results("SELECT id,name FROM " . mycrms_table('workflows') . " WHERE status='published' ORDER BY name");
        if ($published) {
            echo '<hr><h3>Manual Enroll</h3><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'
                . '<input type="hidden" name="action" value="mycrms_manual_enroll"><input type="hidden" name="lead_id" value="' . (int) $lead->id . '">';
            wp_nonce_field('mycrms_manual_enroll');
            $opts = []; foreach ($published as $w) { $opts[$w->id] = $w->name; }
            echo '<label>Workflow'; mycrms_select('workflow_id',$opts,''); echo '</label>'
                . '<button class="btn btn-small" type="submit">Enroll Lead</button></form>';
        }
    }
    do_action('mycrms_lead_actions', $lead);
    echo '</aside></div>';
}

/* ---------------- Pipeline ---------------- */
function mycrms_page_pipeline(): void {
    global $wpdb; [$where, $args] = mycrms_scope_where();
    $search = mycrms_request_text($_GET, 'q');
    $assigned = (int) ($_GET['assigned'] ?? 0);
    $conds = [$where];
    if ($search !== '') {
        $like = '%' . $wpdb->esc_like($search) . '%';
        $conds[] = '(name LIKE %s OR phone LIKE %s OR city LIKE %s OR preferred_location LIKE %s)';
        array_push($args, $like, $like, $like, $like);
    }
    if ($assigned > 0 && mycrms_level() <= 3) { $conds[] = 'assigned_to=%d'; $args[] = $assigned; }
    $where_sql = implode(' AND ', $conds);
    $count_sql = 'SELECT stage, COUNT(*) c FROM ' . mycrms_table('leads') . ' WHERE ' . $where_sql . ' GROUP BY stage';
    $count_rows = $wpdb->get_results($args ? $wpdb->prepare($count_sql, $args) : $count_sql);
    $counts = []; $total = 0;
    foreach ($count_rows as $r) { $counts[$r->stage] = (int) $r->c; $total += (int) $r->c; }
    $per_stage = 50;
    echo '<div class="page-head"><div><h1>Pipeline</h1><p class="muted">Drag a card or use its stage menu. Showing up to '
        . $per_stage . ' newest cards per stage; column counts show the full filtered total (' . $total . ').</p></div></div>';
    echo '<form class="filters card" method="get" action="' . esc_url(mycrms_url('pipeline')) . '">';
    echo '<input type="search" name="q" aria-label="Search pipeline" placeholder="Search pipeline" value="' . esc_attr($search) . '">';
    if (mycrms_level() <= 3) {
        $opts = []; foreach (mycrms_assignable_users() as $u) { $opts[$u->ID] = $u->display_name . ' (' . mycrms_designation_label($u->ID) . ')'; }
        mycrms_select('assigned', $opts, (string) $assigned, 'All Users');
    }
    echo '<button class="btn" type="submit">Filter</button><a class="btn btn-ghost" href="' . esc_url(mycrms_url('pipeline')) . '">Reset</a></form>';
    echo '<div class="kanban" data-ajax="' . esc_url(admin_url('admin-ajax.php')) . '" data-nonce="'
        . esc_attr(wp_create_nonce('mycrms_stage_ajax')) . '">';
    foreach (mycrms_stages() as $key => $label) {
        $sql = 'SELECT * FROM ' . mycrms_table('leads') . ' WHERE ' . $where_sql
            . ' AND stage=%s ORDER BY id DESC LIMIT %d';
        $leads = $wpdb->get_results($wpdb->prepare($sql, array_merge($args, [$key, $per_stage])));
        echo '<section class="kanban-col" data-stage="' . esc_attr($key) . '"><h3>' . esc_html($label)
            . ' <span>' . (int) ($counts[$key] ?? 0) . '</span></h3><div class="kanban-drop">';
        if (!$leads) { echo '<div class="kanban-empty">No leads in this stage.</div>'; }
        foreach ($leads as $lead) {
            $overdue = $lead->next_followup_at && strtotime($lead->next_followup_at) < current_time('timestamp')
                && !in_array($lead->stage, ['booked','rejected','junk'], true);
            $assignee = $lead->assigned_to ? get_userdata((int) $lead->assigned_to) : null;
            echo '<article class="kanban-card' . ($overdue ? ' overdue' : '') . '" draggable="true" data-lead="' . (int) $lead->id . '">';
            echo '<a href="' . esc_url(mycrms_url('leads/' . $lead->id)) . '"><strong>' . esc_html($lead->name) . '</strong></a> ' . mycrms_temp_badge($lead);
            echo '<small>' . esc_html($lead->phone . ' · ' . ($lead->preferred_location ?: $lead->city)) . '</small>';
            if ($lead->budget_max) { echo '<small>Budget: ' . esc_html(mycrms_money($lead->budget_max)) . '</small>'; }
            echo '<small class="' . ($overdue ? 'danger' : '') . '">Next: ' . esc_html(mycrms_dt($lead->next_followup_at ?: $lead->site_visit_at)) . '</small>';
            echo '<div class="kanban-meta">' . ($assignee ? mycrms_avatar_html($assignee, 30) : '')
                . '<span>' . esc_html(mycrms_user_display((int) $lead->assigned_to)) . '</span></div>';
            echo '<label class="kanban-move">Move to<select class="stage-move" data-lead="' . (int) $lead->id . '">';
            echo '<option value="">Select stage</option>';
            foreach (mycrms_stages() as $stage_key => $stage_label) {
                if ($stage_key === $key) { continue; }
                if (mycrms_is_caller() && !mycrms_can_use_stage($stage_key)) { continue; }
                echo '<option value="' . esc_attr($stage_key) . '">' . esc_html($stage_label) . '</option>';
            }
            echo '</select></label></article>';
        }
        if (($counts[$key] ?? 0) > $per_stage) {
            echo '<p class="muted">Showing ' . $per_stage . ' of ' . (int) $counts[$key]
                . '. <a href="' . esc_url(mycrms_url('leads', ['stage'=>$key])) . '">View all</a></p>';
        }
        echo '</div></section>';
    }
    echo '</div>';
    echo '<dialog id="stage-dialog" class="stage-dialog"><form method="dialog" id="stage-dialog-form">';
    echo '<h2 id="stage-dialog-title">Update Stage</h2>';
    echo '<label id="stage-reason-wrap">Rejection Reason<select id="stage-reason">';
    foreach (mycrms_rejection_reasons() as $key => $label) {
        echo '<option value="' . esc_attr($key) . '">' . esc_html($label) . '</option>';
    }
    echo '</select></label>';
    echo '<label id="stage-date-wrap">Date and Time<input type="datetime-local" id="stage-date"></label>';
    echo '<label id="stage-deal-wrap">Deal Value (₹)<input type="number" min="0" step="any" id="stage-deal"></label>';
    echo '<div class="form-actions"><button class="btn" value="confirm" id="stage-confirm">Update Stage</button>'
        . '<button class="btn btn-ghost" value="cancel" formnovalidate>Cancel</button></div></form></dialog>';
}
/* ---------------- Follow-ups / Site visits / Calls ---------------- */
function mycrms_page_followups(): void {
    global $wpdb;
    $tab = mycrms_request_key($_GET, 'tab', 'today');
    if (!in_array($tab, ['today','overdue','upcoming','all'], true)) { $tab = 'today'; }
    [$where, $args] = mycrms_scope_where('l');
    $today = current_time('Y-m-d'); $now = current_time('mysql');
    $user_filter = (int) ($_GET['user_id'] ?? 0);
    // One shared base condition for the list AND every tab badge, so the
    // counts can never disagree with the rows shown (incl. the user filter).
    $base = $where . " AND f.status='pending' AND l.stage NOT IN ('booked','rejected','junk')";
    $base_args = $args;
    if ($user_filter > 0 && mycrms_level() <= 2) { $base .= ' AND f.user_id=%d'; $base_args[] = $user_filter; }
    $tab_conds = [
        'today'=>['f.due_at < %s', [date('Y-m-d', strtotime($today . ' +1 day')) . ' 00:00:00']],
        'overdue'=>['f.due_at < %s', [$now]],
        'upcoming'=>['f.due_at > %s', [$now]],
        'all'=>['1=1', []],
    ];
    [$cond, $extra] = $tab_conds[$tab];
    $from = ' FROM ' . mycrms_table('followups') . ' f JOIN ' . mycrms_table('leads')
        . ' l ON l.id=f.lead_id WHERE ' . $base . ' AND ' . $cond;
    $list_args = array_merge($base_args, $extra);
    $sql = 'SELECT f.*, l.name lead_name, l.phone, l.whatsapp, l.whatsapp_opt_in, l.whatsapp_consent_status, l.stage'
        . $from . ' ORDER BY f.due_at ASC LIMIT 200';
    $rows = $wpdb->get_results($list_args ? $wpdb->prepare($sql, $list_args) : $sql);
    if ($rows === null || $wpdb->last_error !== '') {
        // Upgraded DB may lack whatsapp_consent_status; retry without it
        // instead of showing an empty list under non-zero badges.
        error_log('MyCRM follow-ups query failed, retrying: ' . $wpdb->last_error);
        $sql = 'SELECT f.*, l.name lead_name, l.phone, l.whatsapp, l.stage'
            . $from . ' ORDER BY f.due_at ASC LIMIT 200';
        $rows = $wpdb->get_results($list_args ? $wpdb->prepare($sql, $list_args) : $sql) ?: [];
        foreach ($rows as $r) { $r->whatsapp_opt_in = 0; $r->whatsapp_consent_status = 'unknown'; }
    }
    $tab_counts = [];
    foreach ($tab_conds as $k => [$c, $c_extra]) {
        $csql = 'SELECT COUNT(*) FROM ' . mycrms_table('followups') . ' f JOIN ' . mycrms_table('leads')
            . ' l ON l.id=f.lead_id WHERE ' . $base . ' AND ' . $c;
        $c_args = array_merge($base_args, $c_extra);
        $tab_counts[$k] = (int) $wpdb->get_var($c_args ? $wpdb->prepare($csql, $c_args) : $csql);
    }
    echo '<h1>Follow-Ups</h1>'; mycrms_render_calendar();
    echo '<div class="tabs">';
    foreach (['today'=>'Today & Overdue','overdue'=>'Overdue','upcoming'=>'Upcoming','all'=>'All Pending'] as $k => $label) {
        $tab_args = ['tab'=>$k]; if ($user_filter > 0) { $tab_args['user_id'] = $user_filter; }
        echo '<a class="' . ($tab === $k ? 'active' : '') . '" href="' . esc_url(mycrms_url('follow-ups', $tab_args)) . '">'
            . esc_html($label) . ' (' . (int) $tab_counts[$k] . ')</a>';
    }
    echo '</div>';
    if (mycrms_level() <= 2) {
        echo '<form class="filters card" method="get" action="' . esc_url(mycrms_url('follow-ups')) . '">';
        echo '<input type="hidden" name="tab" value="' . esc_attr($tab) . '">';
        $opts = []; foreach (mycrms_assignable_users() as $u) { $opts[$u->ID] = $u->display_name . ' (' . mycrms_designation_label($u->ID) . ')'; }
        echo '<label>Assigned User' . mycrms_help('leads.assigned'); mycrms_select('user_id', $opts, (string) $user_filter, 'All Users'); echo '</label>';
        echo '<button class="btn" type="submit">Filter</button></form>';
    }
    echo '<div class="card">';
    if (!$rows) { mycrms_empty_state('clock', 'No follow-ups here', 'Follow-ups scheduled for this period will appear here.', 'View Leads', 'leads'); }
    foreach ($rows as $r) {
        $over = strtotime($r->due_at) < current_time('timestamp');
        echo '<div class="list-row"><div><a href="' . esc_url(mycrms_url('leads/' . $r->lead_id)) . '"><strong>' . esc_html($r->lead_name) . '</strong></a> ' . mycrms_stage_badge($r->stage);
        echo '<small class="' . ($over ? 'danger' : 'muted') . '">' . esc_html($r->title) . ' · ' . esc_html(mycrms_dt($r->due_at)) . ' · ' . esc_html(mycrms_user_name((int) $r->user_id)) . '</small></div>';
        echo '<div class="row-actions"><a class="btn btn-small" href="tel:' . esc_attr(preg_replace('/[^0-9+]/', '', $r->phone)) . '">Call</a>';
        if (mycrms_can_whatsapp($r)) {
            $fake_lead = (object) ['id'=>$r->lead_id,'name'=>$r->lead_name,'phone'=>$r->phone,'whatsapp'=>$r->whatsapp];
            echo '<a class="btn btn-small btn-wa" target="_blank" rel="noopener" href="' . esc_url(mycrms_whatsapp_link($fake_lead, 'follow_up')) . '">WhatsApp</a>';
        } else {
            echo '<span class="badge stage-rejected">WhatsApp: ' . esc_html(mycrms_consent_label($r)) . '</span>';
        }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="inline-form">';
        echo '<input type="hidden" name="action" value="mycrms_complete_followup"><input type="hidden" name="followup_id" value="' . (int) $r->id . '">';
        wp_nonce_field('mycrms_complete_followup');
        echo '<button class="btn btn-small btn-ghost" type="submit">Mark Done</button></form></div></div>';
    }
    echo '</div>';
}
function mycrms_page_site_visits(): void {
    global $wpdb;
    $tab = mycrms_request_key($_GET, 'tab', 'today');
    if (!in_array($tab, ['today','overdue','upcoming','all'], true)) { $tab = 'today'; }
    [$where, $args] = mycrms_scope_where('l');
    $today = current_time('Y-m-d'); $now = current_time('mysql'); $extra = [];
    if ($tab === 'today') { $cond = 'DATE(l.site_visit_at)=%s'; $extra = [$today]; }
    elseif ($tab === 'overdue') { $cond = 'l.site_visit_at < %s'; $extra = [$now]; }
    elseif ($tab === 'upcoming') { $cond = 'l.site_visit_at > %s'; $extra = [$now]; }
    else { $cond = '1=1'; }
    $sql = 'SELECT l.*, p.name project_name FROM ' . mycrms_table('leads') . ' l LEFT JOIN '
        . mycrms_table('projects') . " p ON p.id=l.project_id WHERE $where AND l.site_visit_at IS NOT NULL AND l.stage='site_visit_scheduled' AND $cond ORDER BY l.site_visit_at ASC LIMIT 200";
    $rows = $wpdb->get_results($wpdb->prepare($sql, array_merge($args, $extra)));
    echo '<div class="page-head"><div><h1>Site Visits</h1><p class="subtitle">Scheduled visits that need confirmation or completion.</p></div>'
        . '<a class="btn" href="' . esc_url(mycrms_url('leads')) . '">Schedule Visit</a></div><div class="tabs">';
    foreach (['today'=>'Today','overdue'=>'Overdue','upcoming'=>'Upcoming','all'=>'All Scheduled'] as $k => $label) {
        echo '<a class="' . ($tab === $k ? 'active' : '') . '" href="' . esc_url(mycrms_url('site-visits', ['tab'=>$k])) . '">' . esc_html($label) . '</a>';
    }
    echo '</div><div class="card">';
    if (!$rows) { mycrms_empty_state('calendar', 'No site visits here', 'Schedule a visit from a lead to see it here.', 'View Leads', 'leads'); }
    foreach ($rows as $lead) {
        echo '<div class="list-row"><div><a href="' . esc_url(mycrms_url('leads/' . $lead->id)) . '"><strong>' . esc_html($lead->name) . '</strong></a>';
        $property = trim(($lead->bhk ? $lead->bhk . ' BHK ' : '') . ucfirst((string) $lead->property_type));
        $project = $lead->project_name ?: $lead->project_interest ?: $lead->product_interest;
        echo '<small class="muted">' . esc_html(mycrms_dt($lead->site_visit_at))
            . ($project ? ' · Project: ' . esc_html($project) : '')
            . ($property ? ' · Property: ' . esc_html($property) : '')
            . ($lead->preferred_location ? ' · ' . esc_html($lead->preferred_location) : '')
            . ' · ' . esc_html(mycrms_user_name((int) $lead->assigned_to)) . '</small></div>';
        echo '<div class="row-actions"><a class="btn btn-small" href="tel:' . esc_attr(preg_replace('/[^0-9+]/', '', $lead->phone)) . '">Call</a>';
        if (mycrms_can_whatsapp($lead)) {
            echo '<a class="btn btn-small btn-wa" target="_blank" rel="noopener" href="' . esc_url(mycrms_whatsapp_link($lead, 'site_visit')) . '">WhatsApp</a>';
        } else { echo '<span class="badge stage-rejected">WhatsApp: ' . esc_html(mycrms_consent_label($lead)) . '</span>'; }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="inline-form">';
        echo '<input type="hidden" name="action" value="mycrms_visit_done"><input type="hidden" name="lead_id" value="' . (int) $lead->id . '">';
        wp_nonce_field('mycrms_visit_done');
        echo '<button class="btn btn-small btn-ghost" type="submit">Visit Done</button></form></div></div>';
    }
    echo '</div>';
}
function mycrms_call_filters(array $source): array {
    $preset = sanitize_key((string) ($source['preset'] ?? 'month'));
    if (!in_array($preset, ['today','yesterday','7d','month','last_month','custom','all'], true)) { $preset = 'month'; }
    $today = current_time('Y-m-d');
    $from = ''; $to = '';
    if ($preset === 'today') { $from = $today; $to = $today; }
    elseif ($preset === 'yesterday') { $from = $to = date('Y-m-d', strtotime($today . ' -1 day')); }
    elseif ($preset === '7d') { $from = date('Y-m-d', strtotime($today . ' -6 days')); $to = $today; }
    elseif ($preset === 'month') { $from = date('Y-m-01', strtotime($today)); $to = $today; }
    elseif ($preset === 'last_month') {
        $from = date('Y-m-01', strtotime($today . ' -1 month'));
        $to = date('Y-m-t', strtotime($from));
    } elseif ($preset === 'custom') {
        $from = sanitize_text_field((string) ($source['from'] ?? ''));
        $to = sanitize_text_field((string) ($source['to'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $from = $today; }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) || $to < $from) { $to = $from; }
    }
    return ['preset'=>$preset,'from'=>$from,'to'=>$to,
        'caller'=>(int) ($source['caller'] ?? 0),'team'=>(int) ($source['team'] ?? 0),
        'disposition'=>sanitize_key((string) ($source['disposition'] ?? '')),
        'direction'=>sanitize_key((string) ($source['direction'] ?? '')),
        'recording'=>sanitize_key((string) ($source['recording'] ?? ''))];
}
function mycrms_call_where(array $f): array {
    [$where, $args] = mycrms_scope_where('l');
    $conds = [$where];
    if (mycrms_level() === 4) { $conds[] = 'c.user_id=%d'; $args[] = get_current_user_id(); }
    if ($f['from'] !== '') { $conds[] = 'c.called_at>=%s'; $args[] = $f['from'] . ' 00:00:00'; }
    if ($f['to'] !== '') { $conds[] = 'c.called_at<%s'; $args[] = date('Y-m-d', strtotime($f['to'] . ' +1 day')) . ' 00:00:00'; }
    if ($f['caller'] > 0) {
        $allowed = mycrms_level() <= 2 || $f['caller'] === get_current_user_id()
            || (mycrms_level() === 3 && mycrms_team_id() > 0 && mycrms_team_id($f['caller']) === mycrms_team_id());
        if ($allowed) { $conds[] = 'c.user_id=%d'; $args[] = $f['caller']; }
    }
    if ($f['team'] > 0 && mycrms_level() <= 2) { $conds[] = 'l.team_id=%d'; $args[] = $f['team']; }
    if (isset(mycrms_dispositions()[$f['disposition']])) { $conds[] = 'c.disposition=%s'; $args[] = $f['disposition']; }
    if (in_array($f['direction'], ['incoming','outgoing'], true)) { $conds[] = 'c.direction=%s'; $args[] = $f['direction']; }
    if ($f['recording'] === 'yes') { $conds[] = "c.recording_url<>''"; }
    if ($f['recording'] === 'no') { $conds[] = "c.recording_url=''"; }
    return [implode(' AND ', $conds), $args];
}
function mycrms_page_calls(): void {
    global $wpdb;
    $f = mycrms_call_filters($_GET);
    [$where, $args] = mycrms_call_where($f);
    $connected = "'" . implode("','", mycrms_connected_dispositions()) . "'";
    $summary_sql = 'SELECT c.user_id, COUNT(*) calls, SUM(c.disposition IN (' . $connected . ')) connected,'
        . ' COUNT(DISTINCT c.lead_id) unique_leads, COALESCE(SUM(c.duration_seconds),0) talk,'
        . ' COALESCE(AVG(c.duration_seconds),0) avg_duration, SUM(c.recording_url<>\'\') recordings,'
        . ' MAX(c.called_at) last_call FROM ' . mycrms_table('calls') . ' c JOIN ' . mycrms_table('leads')
        . " l ON l.id=c.lead_id WHERE $where GROUP BY c.user_id ORDER BY calls DESC";
    $summary = $wpdb->get_results($args ? $wpdb->prepare($summary_sql, $args) : $summary_sql);
    $disp_sql = 'SELECT c.disposition k, COUNT(*) c FROM ' . mycrms_table('calls') . ' c JOIN '
        . mycrms_table('leads') . " l ON l.id=c.lead_id WHERE $where GROUP BY c.disposition ORDER BY c DESC";
    $dispositions = $wpdb->get_results($args ? $wpdb->prepare($disp_sql, $args) : $disp_sql);
    $per_page = 50; $paged = max(1, (int) ($_GET['paged'] ?? 1));
    $count_sql = 'SELECT COUNT(*) FROM ' . mycrms_table('calls') . ' c JOIN ' . mycrms_table('leads')
        . " l ON l.id=c.lead_id WHERE $where";
    $total = (int) $wpdb->get_var($args ? $wpdb->prepare($count_sql, $args) : $count_sql);
    $pages = max(1, (int) ceil($total / $per_page)); $paged = min($paged, $pages);
    $sql = 'SELECT c.*, l.name lead_name, l.phone FROM ' . mycrms_table('calls') . ' c JOIN '
        . mycrms_table('leads') . " l ON l.id=c.lead_id WHERE $where ORDER BY c.called_at DESC, c.id DESC LIMIT %d OFFSET %d";
    $rows = $wpdb->get_results($wpdb->prepare($sql, array_merge($args, [$per_page, ($paged - 1) * $per_page])));
    echo '<div class="page-head"><h1>Call Reports</h1>';
    if (!mycrms_is_caller()) {
        foreach (['summary'=>'Export Summary CSV','list'=>'Export List CSV'] as $type => $label) {
            $url = add_query_arg(array_merge($f, ['action'=>'mycrms_export_calls','export_type'=>$type,
                '_wpnonce'=>wp_create_nonce('mycrms_export_calls')]), admin_url('admin-post.php'));
            echo '<a class="btn btn-ghost" href="' . esc_url($url) . '">' . esc_html($label) . '</a> ';
        }
    }
    echo '</div><form class="filters card" method="get" action="' . esc_url(mycrms_url('calls')) . '">';
    mycrms_select('preset', ['today'=>'Today','yesterday'=>'Yesterday','7d'=>'Last 7 Days','month'=>'This Month',
        'last_month'=>'Last Month','custom'=>'Custom','all'=>'All Time'], $f['preset']);
    echo '<input type="date" name="from" value="' . esc_attr($f['from']) . '"><input type="date" name="to" value="' . esc_attr($f['to']) . '">';
    if (mycrms_level() <= 3) {
        $opts = []; foreach (mycrms_assignable_users() as $u) { $opts[$u->ID] = $u->display_name . ' (' . mycrms_designation_label($u->ID) . ')'; }
        mycrms_select('caller', $opts, (string) $f['caller'], 'All Callers');
    }
    if (mycrms_level() <= 2) {
        $opts = []; foreach (mycrms_teams() as $t) { $opts[$t->id] = $t->name; }
        mycrms_select('team', $opts, (string) $f['team'], 'All Teams');
    }
    mycrms_select('disposition', mycrms_dispositions(), $f['disposition'], 'All Dispositions');
    mycrms_select('direction', ['outgoing'=>'Outgoing','incoming'=>'Incoming'], $f['direction'], 'All Directions');
    mycrms_select('recording', ['yes'=>'Has Recording','no'=>'No Recording'], $f['recording'], 'Recording: All');
    echo '<button class="btn" type="submit">Filter</button><a class="btn btn-ghost" href="' . esc_url(mycrms_url('calls')) . '">Reset</a></form>';
    $total_calls = array_sum(array_map(fn($r) => (int) $r->calls, $summary));
    $total_connected = array_sum(array_map(fn($r) => (int) $r->connected, $summary));
    echo '<div class="kpi-grid">'
        . '<div class="kpi"><span class="kpi-icon">' . mycrms_icon('phone') . '</span><span class="label">Total Calls</span><strong>' . (int) $total_calls . '</strong></div>'
        . '<div class="kpi"><span class="kpi-icon">' . mycrms_icon('check') . '</span><span class="label">Connected</span><strong>' . (int) $total_connected . '</strong></div>'
        . '<div class="kpi"><span class="kpi-icon">' . mycrms_icon('chart') . '</span><span class="label">Connect Rate</span><strong>'
        . ($total_calls ? round($total_connected * 100 / $total_calls, 1) : 0) . '%</strong></div></div>';
    echo '<section class="card"><h2>Per-Caller Summary</h2><div class="table-wrap"><table class="table"><thead><tr>'
        . '<th>Caller</th><th>Calls</th><th>Connected</th><th>Connect %' . mycrms_help('calls.connect_pct') . '</th><th>Unique Leads</th><th>Talk Time</th><th>Avg</th><th>Recordings</th><th>Last Call</th></tr></thead><tbody>';
    $tot = ['calls'=>0,'connected'=>0,'unique'=>0,'talk'=>0,'recordings'=>0];
    foreach ($summary as $r) {
        $tot['calls'] += (int) $r->calls; $tot['connected'] += (int) $r->connected;
        $tot['unique'] += (int) $r->unique_leads; $tot['talk'] += (int) $r->talk; $tot['recordings'] += (int) $r->recordings;
        $drill = mycrms_url('calls', array_merge($f, ['caller'=>(int) $r->user_id]));
        $connect_pct = $r->calls ? round($r->connected * 100 / $r->calls, 1) : 0;
        echo '<tr><td><a href="' . esc_url($drill) . '"><strong>' . esc_html(mycrms_user_name((int) $r->user_id)) . '</strong></a>'
            . '<small>' . esc_html(mycrms_designation_label((int) $r->user_id)) . '</small></td>'
            . '<td>' . (int) $r->calls . '</td><td>' . (int) $r->connected . '</td><td>' . $connect_pct
            . '%<div class="mini-progress" role="progressbar" aria-label="Connect rate" aria-valuemin="0" aria-valuemax="100" aria-valuenow="'
            . (int) $connect_pct . '"><i style="width:' . (int) $connect_pct . '%"></i></div></td><td>' . (int) $r->unique_leads
            . '</td><td>' . round($r->talk / 60, 1) . ' min</td><td>' . ($r->calls ? round($r->avg_duration / 60, 1) : '—')
            . ' min</td><td>' . (int) $r->recordings . '</td><td>' . esc_html(mycrms_dt($r->last_call)) . '</td></tr>';
    }
    echo '<tr><td><strong>Total</strong></td><td><strong>' . $tot['calls'] . '</strong></td><td><strong>' . $tot['connected']
        . '</strong></td><td><strong>' . ($tot['calls'] ? round($tot['connected'] * 100 / $tot['calls'], 1) : 0)
        . '%</strong></td><td><strong>' . $tot['unique'] . '</strong></td><td><strong>' . round($tot['talk'] / 60, 1)
        . ' min</strong></td><td></td><td><strong>' . $tot['recordings'] . '</strong></td><td></td></tr>';
    echo '</tbody></table></div>';
    if ($dispositions) {
        $disp_total = max(1, array_sum(array_map(fn($d) => (int) $d->c, $dispositions)));
        $colors = ['#5b3df5','#128c4b','#d97706','#0284c7','#db2777','#7c3aed','#475467'];
        $offset = 25; $circles = ''; $legend = '';
        foreach ($dispositions as $i => $d) {
            $pct = $d->c * 100 / $disp_total; $color = $colors[$i % count($colors)];
            $circles .= '<circle cx="75" cy="75" r="58" stroke="' . $color . '" stroke-dasharray="'
                . round($pct * 3.64, 1) . ' 364" stroke-dashoffset="' . round(-$offset * 3.64, 1) . '"/>';
            $offset += $pct;
            $legend .= '<span><span class="badge" style="background:' . $color . ';color:#fff">'
                . esc_html(mycrms_dispositions()[$d->k] ?? $d->k) . '</span> ' . (int) $d->c
                . ' (' . round($pct, 1) . '%)</span>';
        }
        echo '<h3>Disposition Breakdown</h3><div class="donut-wrap"><svg class="donut" viewBox="0 0 150 150" role="img" aria-label="Call disposition breakdown">'
            . $circles . '</svg><div class="legend">' . $legend . '</div></div>';
    }
    echo '</section><section class="card"><h2>Call List (' . $total . ')</h2><div class="table-wrap"><table class="table">'
        . '<thead><tr><th>Lead</th><th>Caller</th><th>Disposition</th><th>Duration</th><th>Notes</th><th>Recording</th><th>When</th></tr></thead><tbody>';
    if (!$rows) { echo '<tr><td colspan="7" class="muted">No calls match these filters.</td></tr>'; }
    foreach ($rows as $c) {
        echo '<tr><td><a href="' . esc_url(mycrms_url('leads/' . $c->lead_id)) . '"><strong>' . esc_html($c->lead_name)
            . '</strong></a><small>' . esc_html($c->phone) . '</small></td>';
        echo '<td>' . esc_html(mycrms_user_display((int) $c->user_id)) . '</td>';
        echo '<td>' . esc_html(mycrms_dispositions()[$c->disposition] ?? $c->disposition)
            . '<small>' . esc_html(ucfirst($c->direction)) . '</small></td>';
        echo '<td>' . esc_html(round($c->duration_seconds / 60, 1)) . ' min</td><td>' . esc_html($c->notes) . '</td>';
        echo '<td>' . ($c->recording_url ? '<audio controls preload="none" src="' . esc_url($c->recording_url) . '"></audio>' : '—') . '</td>';
        echo '<td>' . esc_html(mycrms_dt($c->called_at)) . '</td></tr>';
    }
    echo '</tbody></table></div>';
    if ($pages > 1) {
        echo '<nav class="pagination" aria-label="Call pages">';
        if ($paged > 1) { echo '<a class="btn btn-ghost btn-small" href="' . esc_url(mycrms_url('calls', array_merge($f, ['paged'=>$paged - 1]))) . '">Previous</a>'; }
        echo '<span>Page ' . $paged . ' of ' . $pages . '</span>';
        if ($paged < $pages) { echo '<a class="btn btn-ghost btn-small" href="' . esc_url(mycrms_url('calls', array_merge($f, ['paged'=>$paged + 1]))) . '">Next</a>'; }
        echo '</nav>';
    }
    echo '</section>';
}
/* ---------------- Properties / Projects ---------------- */
function mycrms_property_share_btn($p): string {
    $cover = mycrms_cover_url('property',(int) $p->id,(string) $p->photos);
    $text = $p->title . ' — ' . ($p->bhk ? $p->bhk . ' BHK, ' : '') . $p->location . ', ' . $p->city
        . '. Price: ' . mycrms_money($p->price) . '. ' . ($p->description ?: '')
        . ($cover ? ' Photo: ' . $cover : '');
    return '<a class="btn btn-small btn-wa" target="_blank" rel="noopener" href="https://wa.me/?text='
        . rawurlencode(trim($text)) . '">Share on WhatsApp</a>';
}
function mycrms_page_properties(): void {
    global $wpdb;
    $s = mycrms_request_text($_GET, 's') ?: mycrms_request_text($_GET, 'q'); $status = mycrms_request_key($_GET, 'status', '');
    $conds = ['1=1']; $args = [];
    if ($s !== '') { $like = '%' . $wpdb->esc_like($s) . '%'; $conds[] = '(title LIKE %s OR location LIKE %s OR city LIKE %s OR project_name LIKE %s)'; array_push($args, $like, $like, $like, $like); }
    if (in_array($status, ['available','sold','rented'], true)) { $conds[] = 'status=%s'; $args[] = $status; }
    $sql = 'SELECT * FROM ' . mycrms_table('properties') . ' WHERE ' . implode(' AND ', $conds) . ' ORDER BY id DESC LIMIT 200';
    $rows = $wpdb->get_results($args ? $wpdb->prepare($sql, $args) : $sql);
    echo '<div class="page-head"><h1>Properties</h1>';
    if (mycrms_level() <= 2) { echo '<a class="btn" href="' . esc_url(mycrms_url('properties/new')) . '">+ Add Property / Unit</a>'; }
    echo '</div><form class="filters card" method="get" action="' . esc_url(mycrms_url('properties')) . '">';
    echo '<input type="search" name="s" aria-label="Search properties" placeholder="Search title / location / project" value="' . esc_attr($s) . '">';
    mycrms_select('status', ['available'=>'Available','sold'=>'Sold','rented'=>'Rented'], $status, 'All Status');
    echo '<button class="btn" type="submit">Filter</button></form>';
    if (mycrms_level() <= 2) {
        echo '<form class="card" method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="mycrms_import_properties">'; wp_nonce_field('mycrms_import_properties');
        echo '<strong>Bulk upload properties (CSV)</strong><p class="muted">Header: title,listing_type,property_type,bhk,price,city,location,project_name,status,description</p>';
        echo '<input type="file" name="csv" accept=".csv" required data-csv-preview><div class="csv-preview" aria-live="polite"></div> <button class="btn btn-ghost" type="submit">Upload CSV</button></form>';
    }
    if (!$rows) { echo '<div class="card">'; mycrms_empty_state('home', 'No properties yet', 'Add inventory manually or upload a CSV file.', 'Add Property', 'properties/new'); echo '</div>'; return; }
    echo '<div class="prop-grid">';
    foreach ($rows as $p) {
        echo '<article class="card prop-card">';
        echo mycrms_media_gallery_html('property',(int) $p->id,(string) $p->photos,$p->title);
        echo '<div class="prop-body"><strong>' . esc_html($p->title) . '</strong>';
        echo '<span class="badge status-' . esc_attr($p->status) . '">' . esc_html(ucfirst($p->status)) . '</span>';
        echo '<p>' . esc_html(trim($p->bhk . ' BHK ' . $p->property_type . ' · ' . ucfirst($p->listing_type))) . '</p>';
        echo '<p class="muted">' . esc_html($p->location . ', ' . $p->city . ($p->project_name ? ' · ' . $p->project_name : '') . ($p->unit_no ? ' · Unit ' . $p->unit_no : '') . ($p->area_sqft ? ' · ' . $p->area_sqft . ' sqft' : '')) . '</p>';
        echo '<p class="price">' . esc_html(mycrms_money($p->price)) . '</p><div class="row-actions">' . mycrms_property_share_btn($p);
        if (mycrms_level() <= 2) { echo '<a class="btn btn-small btn-ghost" href="' . esc_url(mycrms_url('properties/' . $p->id)) . '">Edit</a>'; }
        echo '</div></div></article>';
    }
    echo '</div>';
}
function mycrms_property_form($p): void {
    if (mycrms_level() > 2) { mycrms_notice_redirect('properties', 'Only Owner/Manager can edit properties.', true); }
    global $wpdb; $v = fn($k, $d = '') => $p ? (string) ($p->$k ?? $d) : $d;
    echo '<h1>' . ($p ? 'Edit Property' : 'Add Property / Unit') . '</h1>';
    echo '<form class="card form-grid" method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="mycrms_save_property"><input type="hidden" name="property_id" value="' . (int) ($p->id ?? 0) . '">';
    wp_nonce_field('mycrms_save_property');
    echo '<label>Title *<input name="title" required value="' . esc_attr($v('title')) . '" placeholder="3 BHK Flat in Green Heights"></label>';
    echo '<label>Listing Type'; mycrms_select('listing_type', ['sale'=>'Sale','rent'=>'Rent'], $v('listing_type', 'sale')); echo '</label>';
    echo '<label>Property Type'; mycrms_select('property_type', ['flat'=>'Flat','villa'=>'Villa','plot'=>'Plot','commercial'=>'Commercial','office'=>'Office'], $v('property_type'), 'Select'); echo '</label>';
    echo '<label>BHK' . mycrms_help('lead.bhk'); mycrms_select('bhk', ['1'=>'1 BHK','2'=>'2 BHK','3'=>'3 BHK','4'=>'4 BHK','5+'=>'5+ BHK'], $v('bhk'), 'Select'); echo '</label>';
    echo '<label>Price (₹)<input type="number" step="any" name="price" value="' . esc_attr($v('price')) . '"></label>';
    echo '<label>City<input name="city" value="' . esc_attr($v('city')) . '"></label>';
    echo '<label>Location<input name="location" value="' . esc_attr($v('location')) . '"></label>';
    echo '<label>Project Name<input name="project_name" value="' . esc_attr($v('project_name')) . '"></label>';
    $projects = $wpdb->get_results('SELECT id,name FROM ' . mycrms_table('projects') . ' ORDER BY name');
    $opts = []; foreach ($projects as $pr) { $opts[$pr->id] = $pr->name; }
    echo '<label>Linked Project (Developer)'; mycrms_select('project_id', $opts, $v('project_id'), 'None'); echo '</label>';
    echo '<label>Unit No<input name="unit_no" value="' . esc_attr($v('unit_no')) . '"></label>';
    echo '<label>Floor<input name="floor" value="' . esc_attr($v('floor')) . '"></label>';
    echo '<label>Area (sqft)<input type="number" step="any" name="area_sqft" value="' . esc_attr($v('area_sqft')) . '"></label>';
    echo '<label>Status'; mycrms_select('status', ['available'=>'Available','sold'=>'Sold','rented'=>'Rented'], $v('status', 'available')); echo '</label>';
    mycrms_media_manager_html('property',(int) ($p->id ?? 0),$v('title'));
    echo '<label class="full">External Photo URLs (one per line, optional)<textarea name="photos" rows="2">' . esc_textarea($v('photos')) . '</textarea></label>';
    echo '<label class="full">Description<textarea name="description" rows="3">' . esc_textarea($v('description')) . '</textarea></label>';
    echo '<div class="full form-actions"><button class="btn" type="submit">Save Property</button><a class="btn btn-ghost" href="' . esc_url(mycrms_url('properties')) . '">Cancel</a></div></form>';
    if ($p) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" onsubmit="return confirm(\'Delete this property?\')">';
        echo '<input type="hidden" name="action" value="mycrms_delete_property"><input type="hidden" name="property_id" value="' . (int) $p->id . '">';
        wp_nonce_field('mycrms_delete_property');
        echo '<button class="btn btn-danger btn-small" type="submit">Delete Property</button></form>';
    }
}
function mycrms_page_projects(): void {
    global $wpdb;
    $rows = $wpdb->get_results('SELECT p.*, (SELECT COUNT(*) FROM ' . mycrms_table('properties') . ' pr WHERE pr.project_id=p.id) units,'
        . ' (SELECT COUNT(*) FROM ' . mycrms_table('properties') . ' pr WHERE pr.project_id=p.id AND pr.status="available") available_units'
        . ' FROM ' . mycrms_table('projects') . ' p ORDER BY p.id DESC');
    echo '<div class="page-head"><h1>Projects</h1>';
    if (mycrms_level() <= 2) { echo '<a class="btn" href="' . esc_url(mycrms_url('projects/new')) . '">+ Add Project</a>'; }
    echo '</div>';
    if (!$rows) { echo '<div class="card">'; mycrms_empty_state('building', 'No projects yet', 'Add a developer project, then add units under Properties.', 'Add Project', 'projects/new'); echo '</div>'; return; }
    echo '<div class="prop-grid">';
    foreach ($rows as $p) {
        echo '<article class="card prop-card">';
        echo mycrms_media_gallery_html('project',(int) $p->id,'',$p->name);
        $developer_logo = mycrms_media_items('project',(int) $p->id,'developer_logo');
        echo '<div class="prop-body">';
        if ($developer_logo) { echo '<img class="developer-logo" src="' . esc_url(mycrms_media_url($developer_logo[0],'thumbnail')) . '" alt="' . esc_attr($p->developer_name) . ' logo" loading="lazy">'; }
        echo '<strong>' . esc_html($p->name) . '</strong>';
        echo '<span class="badge">' . esc_html(ucfirst($p->status)) . '</span>';
        echo '<p class="muted">' . esc_html($p->developer_name . ' · ' . $p->location . ', ' . $p->city) . '</p>';
        echo '<p>Units: <b>' . (int) $p->units . '</b> · Available: <b>' . (int) $p->available_units . '</b></p>';
        if ($p->possession_date) { echo '<p class="muted">Possession: ' . esc_html($p->possession_date) . '</p>'; }
        echo '<div class="row-actions"><a class="btn btn-small" href="' . esc_url(mycrms_url('properties', ['s'=>$p->name])) . '">View Units</a>';
        if (mycrms_level() <= 2) { echo '<a class="btn btn-small btn-ghost" href="' . esc_url(mycrms_url('projects/' . $p->id)) . '">Edit</a>'; }
        echo '</div></div></article>';
    }
    echo '</div>';
}
function mycrms_project_form($p): void {
    if (mycrms_level() > 2) { mycrms_notice_redirect('projects', 'Only Owner/Manager can edit projects.', true); }
    $v = fn($k, $d = '') => $p ? (string) ($p->$k ?? $d) : $d;
    echo '<h1>' . ($p ? 'Edit Project' : 'Add Project') . '</h1>';
    echo '<form class="card form-grid" method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="mycrms_save_project"><input type="hidden" name="project_id" value="' . (int) ($p->id ?? 0) . '">';
    wp_nonce_field('mycrms_save_project');
    echo '<label>Project Name *<input name="name" required value="' . esc_attr($v('name')) . '"></label>';
    echo '<label>Developer Name<input name="developer_name" value="' . esc_attr($v('developer_name')) . '"></label>';
    echo '<label>City<input name="city" value="' . esc_attr($v('city')) . '"></label>';
    echo '<label>Location<input name="location" value="' . esc_attr($v('location')) . '"></label>';
    echo '<label>Possession Date<input name="possession_date" value="' . esc_attr($v('possession_date')) . '" placeholder="Dec 2027"></label>';
    echo '<label>Status'; mycrms_select('status', ['active'=>'Active','upcoming'=>'Upcoming','sold_out'=>'Sold Out','completed'=>'Completed'], $v('status', 'active')); echo '</label>';
    mycrms_media_manager_html('project',(int) ($p->id ?? 0),$v('name'));
    echo '<label>Developer Logo<input type="file" name="developer_logo" accept="image/*" data-image-preview><span class="upload-preview"></span></label>';
    echo '<label class="full">Description<textarea name="description" rows="3">' . esc_textarea($v('description')) . '</textarea></label>';
    echo '<div class="full form-actions"><button class="btn" type="submit">Save Project</button><a class="btn btn-ghost" href="' . esc_url(mycrms_url('projects')) . '">Cancel</a></div></form>';
    if ($p) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" onsubmit="return confirm(\'Delete this project? Units will stay.\')">';
        echo '<input type="hidden" name="action" value="mycrms_delete_project"><input type="hidden" name="project_id" value="' . (int) $p->id . '">';
        wp_nonce_field('mycrms_delete_project');
        echo '<button class="btn btn-danger btn-small" type="submit">Delete Project</button></form>';
    }
}

/* ---------------- Reports ---------------- */
function mycrms_report_card(string $title, array $rows): void {
    echo '<section class="card"><h2>' . esc_html($title) . '</h2>';
    if (!$rows) { echo '<p class="muted">No data available.</p></section>'; return; }
    echo '<table class="table"><tbody>';
    foreach ($rows as $r) { echo '<tr><td>' . esc_html($r[0]) . '</td><td class="num"><b>' . esc_html($r[1]) . '</b></td></tr>'; }
    echo '</tbody></table></section>';
}
function mycrms_page_reports(): void {
    global $wpdb;
    $from = mycrms_request_text($_GET, 'from', date('Y-m-01', current_time('timestamp')));
    $to = mycrms_request_text($_GET, 'to', current_time('Y-m-d'));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $from = date('Y-m-01', current_time('timestamp')); }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) || $to < $from) { $to = current_time('Y-m-d'); }
    $user_filter = (int) ($_GET['user_id'] ?? 0);
    $team_filter = (int) ($_GET['team_id'] ?? 0);
    $source_filter = mycrms_request_key($_GET, 'source', '');
    [$where, $args] = mycrms_scope_where();
    $conds = [$where, 'created_at>=%s', 'created_at<%s'];
    $args[] = $from . ' 00:00:00'; $args[] = date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00';
    if ($user_filter > 0 && mycrms_level() <= 3) { $conds[] = 'assigned_to=%d'; $args[] = $user_filter; }
    if ($team_filter > 0 && mycrms_level() <= 2) { $conds[] = 'team_id=%d'; $args[] = $team_filter; }
    if (isset(mycrms_sources()[$source_filter])) { $conds[] = 'source=%s'; $args[] = $source_filter; }
    $where_sql = implode(' AND ', $conds);
    $leads = mycrms_table('leads');
    $q = fn(string $sql) => $wpdb->get_results($wpdb->prepare($sql, $args));
    $total = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $leads WHERE $where_sql", $args));
    $junk = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $leads WHERE $where_sql AND stage='junk'", $args));
    $booked = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $leads WHERE $where_sql AND stage='booked'", $args));
    $denominator = max(0, $total - $junk);
    $conv = $denominator ? round($booked * 100 / $denominator, 1) : 0;
    $won = mycrms_is_caller() ? 0 : (float) $wpdb->get_var($wpdb->prepare(
        "SELECT COALESCE(SUM(deal_value),0) FROM $leads WHERE $where_sql AND stage='booked'", $args));
    echo '<div class="page-head"><h1>Reports</h1>';
    if (!mycrms_is_caller()) {
        $export = add_query_arg(['action'=>'mycrms_export_reports','from'=>$from,'to'=>$to,'user_id'=>$user_filter,
            'team_id'=>$team_filter,'source'=>$source_filter,'_wpnonce'=>wp_create_nonce('mycrms_export_reports')],
            admin_url('admin-post.php'));
        echo '<a class="btn btn-ghost" href="' . esc_url($export) . '">Export CSV</a>';
    }
    echo '</div><form class="filters card" method="get" action="' . esc_url(mycrms_url('reports')) . '">';
    echo '<input type="date" name="from" value="' . esc_attr($from) . '"><input type="date" name="to" value="' . esc_attr($to) . '">';
    if (mycrms_level() <= 3) {
        $opts = []; foreach (mycrms_assignable_users() as $u) { $opts[$u->ID] = $u->display_name . ' (' . mycrms_designation_label($u->ID) . ')'; }
        mycrms_select('user_id', $opts, (string) $user_filter, 'All Users');
    }
    if (mycrms_level() <= 2) {
        $opts = []; foreach (mycrms_teams() as $t) { $opts[$t->id] = $t->name; }
        mycrms_select('team_id', $opts, (string) $team_filter, 'All Teams');
    }
    mycrms_select('source', mycrms_sources(), $source_filter, 'All Sources');
    echo '<button class="btn" type="submit">Filter</button></form><div class="kpi-grid">';
    foreach ([['Total Leads',$total],['Booked',$booked],['Conversion % (excl. Junk)',$conv . '%'],
        ['Booked Value',mycrms_is_caller() ? 'Hidden' : mycrms_money($won)]] as $c) {
        echo '<div class="kpi"><span>' . esc_html($c[0]) . '</span><strong>' . esc_html((string) $c[1]) . '</strong></div>';
    }
    echo '</div>';
    $stage_rows=[]; foreach (mycrms_stages() as $key=>$label) {
        $stage_rows[]=[$label,(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $leads WHERE $where_sql AND stage=%s",array_merge($args,[$key])))];
    }
    $source_chart=[]; foreach ($q("SELECT source k, COUNT(*) c FROM $leads WHERE $where_sql GROUP BY source ORDER BY c DESC") as $r) {
        $source_chart[]=[mycrms_sources()[$r->k]??$r->k,(int)$r->c];
    }
    echo '<div class="grid-2"><section class="card"><h2>Stage Distribution</h2>'
        . mycrms_bar_chart($stage_rows,'Stage distribution') . '</section>'
        . '<section class="card"><h2>Source Mix</h2>'
        . ($source_chart ? mycrms_donut_chart($source_chart,'Source mix') : '<p class="muted">No data.</p>')
        . '</section></div><div class="grid-2">';
    mycrms_report_card('Funnel (Stage-wise)', $stage_rows);
    $rows = []; foreach ($q("SELECT rejection_reason k, COUNT(*) c FROM $leads WHERE $where_sql AND stage='rejected' AND rejection_reason<>'' GROUP BY rejection_reason ORDER BY c DESC") as $r) { $rows[] = [mycrms_rejection_reasons()[$r->k] ?? $r->k, $r->c]; }
    mycrms_report_card('Rejection Reasons', $rows);
    $rows = []; foreach ($q("SELECT source k, COUNT(*) c FROM $leads WHERE $where_sql GROUP BY source ORDER BY c DESC") as $r) { $rows[] = [mycrms_sources()[$r->k] ?? $r->k, $r->c]; }
    mycrms_report_card('Source-wise Leads', $rows);
    $rows = []; foreach ($q("SELECT assigned_to k, COUNT(*) c, SUM(stage='booked') b FROM $leads WHERE $where_sql GROUP BY assigned_to ORDER BY c DESC") as $r) {
        $rows[] = [mycrms_user_display((int) $r->k), mycrms_plural((int) $r->c, 'lead') . ' · ' . (int) $r->b . ' booked']; }
    mycrms_report_card('User-wise Leads', $rows);
    echo '</div>';
    // Target achievement for the month containing the report start date.
    $month = substr($from, 0, 7);
    $users = get_users(['role__in'=>['crm_owner','crm_manager','crm_team_leader','crm_sales','administrator'],'orderby'=>'display_name']);
    if (mycrms_level() === 3) { $users = array_values(array_filter($users, fn($u) => mycrms_team_id() > 0 && mycrms_team_id($u->ID) === mycrms_team_id())); }
    if (mycrms_level() === 4) { $users = array_values(array_filter($users, fn($u) => (int) $u->ID === get_current_user_id())); }
    echo '<section class="card"><h2>Target Achievement — ' . esc_html(date_i18n('F Y', strtotime($month . '-01'))) . '</h2>'
        . '<div class="table-wrap"><table class="table"><thead><tr><th>User / Team</th><th>Calls</th><th>Connected</th><th>Visits</th><th>Bookings</th><th>Revenue</th></tr></thead><tbody>';
    $pct = fn($a, $t) => $t > 0 ? round($a * 100 / $t) . '%' : '—';
    foreach ($users as $u) {
        $a = mycrms_achievement((int) $u->ID, $month); $t = mycrms_target_row((int) $u->ID, 0, $month);
        echo '<tr><td><strong>' . esc_html($u->display_name) . '</strong><small>' . esc_html(mycrms_designation_label($u->ID)) . '</small></td>'
            . '<td>' . $a['calls'] . '/' . (int) ($t->calls_target ?? 0) . ' (' . $pct($a['calls'], (int) ($t->calls_target ?? 0)) . ')</td>'
            . '<td>' . $a['connected'] . '/' . (int) ($t->connected_target ?? 0) . ' (' . $pct($a['connected'], (int) ($t->connected_target ?? 0)) . ')</td>'
            . '<td>' . $a['site_visits'] . '/' . (int) ($t->site_visits_target ?? 0) . ' (' . $pct($a['site_visits'], (int) ($t->site_visits_target ?? 0)) . ')</td>'
            . '<td>' . $a['bookings'] . '/' . (int) ($t->bookings_target ?? 0) . ' (' . $pct($a['bookings'], (int) ($t->bookings_target ?? 0)) . ')</td>'
            . '<td>' . (mycrms_is_caller() ? 'Hidden' : esc_html(mycrms_money($a['revenue']) . ' / ' . mycrms_money($t->revenue_target ?? 0)
                . ' (' . $pct($a['revenue'], (float) ($t->revenue_target ?? 0)) . ')')) . '</td></tr>';
    }
    if (mycrms_level() <= 2) {
        foreach (mycrms_teams() as $team) {
            $a = mycrms_team_achievement((int) $team->id, $month); $t = mycrms_target_row(0, (int) $team->id, $month);
            echo '<tr><td><strong>' . esc_html($team->name) . ' (Team)</strong></td>'
                . '<td>' . $a['calls'] . '/' . (int) ($t->calls_target ?? 0) . ' (' . $pct($a['calls'], (int) ($t->calls_target ?? 0)) . ')</td>'
                . '<td>' . $a['connected'] . '/' . (int) ($t->connected_target ?? 0) . ' (' . $pct($a['connected'], (int) ($t->connected_target ?? 0)) . ')</td>'
                . '<td>' . $a['site_visits'] . '/' . (int) ($t->site_visits_target ?? 0) . ' (' . $pct($a['site_visits'], (int) ($t->site_visits_target ?? 0)) . ')</td>'
                . '<td>' . $a['bookings'] . '/' . (int) ($t->bookings_target ?? 0) . ' (' . $pct($a['bookings'], (int) ($t->bookings_target ?? 0)) . ')</td>'
                . '<td>' . esc_html(mycrms_money($a['revenue']) . ' / ' . mycrms_money($t->revenue_target ?? 0)) . '</td></tr>';
        }
    }
    echo '</tbody></table></div></section>';
}
/* ---------------- Team / Import / Settings ---------------- */
function mycrms_page_team(): void {
    global $wpdb;
    $users = get_users(['role__in'=>['crm_owner','crm_manager','crm_team_leader','crm_sales','crm_channel_partner','administrator'],'orderby'=>'display_name']);
    $teams = mycrms_teams(); $team_opts = []; foreach ($teams as $t) { $team_opts[$t->id] = $t->name; }
    echo '<div class="page-head"><div><h1>Team</h1><p class="subtitle">Users, designations, teams, and companion device pairing.</p></div>'
        . '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'
        . '<input type="hidden" name="action" value="mycrms_pairing_code">';
    wp_nonce_field('mycrms_pairing_code');
    echo '<button class="btn btn-ghost" type="submit">Generate Device Pairing Code</button></form></div><div class="grid-2"><section class="card"><h2>Add User</h2>';
    echo '<p class="muted">Create users here. The WordPress user is created automatically in the background; there is no need to open wp-admin.</p>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="mycrms_add_user">'; wp_nonce_field('mycrms_add_user');
    echo '<label>Full Name <span class="required">*</span><input name="name" required></label>';
    echo '<label>Email *<input type="email" name="email" required></label>';
    echo '<label>Phone<input name="phone"></label>';
    $role_opts = [];
    foreach (mycrms_role_levels() as $lvl => $r) {
        if (mycrms_level() === 2 && $lvl < 3) { continue; }
        $role_opts[$r[0]] = 'Level ' . $lvl . ' — ' . $r[1];
    }
    echo '<label>Role Level' . mycrms_help('team.role'); mycrms_select('role', $role_opts, 'crm_sales'); echo '</label>';
    echo '<label>Team'; mycrms_select('team_id', $team_opts, '', 'No Team'); echo '</label>';
    echo '<label>Designation'; mycrms_select('designation', mycrms_designations(), mycrms_default_designation('crm_sales')); echo '</label>';
    echo '<label>Initial Password (leave blank to auto-generate and email)<input type="password" name="password" autocomplete="new-password"></label>';
    echo '<button class="btn btn-block" type="submit">Add User</button></form>';
    echo '<hr><h3>Create Team</h3><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="mycrms_add_team">'; wp_nonce_field('mycrms_add_team');
    echo '<label>Team Name<input name="name" required placeholder="Team A — North Zone"></label>';
    echo '<button class="btn btn-ghost btn-block" type="submit">Create Team</button></form>';
    if ($teams) { echo '<p class="muted">Teams: ' . esc_html(implode(', ', array_map(fn($t) => $t->name, $teams))) . '</p>'; }
    echo '</section><section class="card"><h2>CRM Users (' . count($users) . ')</h2>'
        . '<label>Search Team<input type="search" id="team-search" placeholder="Name, designation, role, email"></label>';
    foreach ($users as $u) {
        $lead_count = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . mycrms_table('leads') . ' WHERE assigned_to=%d OR channel_partner_id=%d', $u->ID, $u->ID));
        $active = get_user_meta($u->ID, 'mycrm_active', true) !== '0';
        $is_admin = in_array('administrator', (array) $u->roles, true);
        echo '<div class="user-row"><div><strong>' . esc_html($u->display_name) . '</strong> <span class="badge">' . esc_html(mycrms_role_label($u->ID)) . '</span> <span class="badge">' . esc_html(mycrms_designation_label($u->ID)) . '</span>';
        if (!$active) { echo ' <span class="badge stage-rejected">Deactivated</span>'; }
        $last_active = get_user_meta($u->ID, 'mycrm_last_active', true);
        echo '<small>' . esc_html($u->user_email) . ' · ' . mycrms_plural($lead_count, 'lead') . ' · Team: '
            . esc_html($team_opts[mycrms_team_id($u->ID)] ?? '—') . ' · Last active: '
            . esc_html($last_active ? mycrms_dt($last_active) : 'Not recorded') . '</small></div>';
        if (!$is_admin && mycrms_can_manage_user((int) $u->ID)) {
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="user-edit">';
            echo '<input type="hidden" name="action" value="mycrms_edit_user"><input type="hidden" name="user_id" value="' . (int) $u->ID . '">';
            wp_nonce_field('mycrms_edit_user');
            $cur_role = ''; foreach (mycrms_role_levels() as $r) { if (in_array($r[0], (array) $u->roles, true)) { $cur_role = $r[0]; } }
            mycrms_select('role', $role_opts, $cur_role);
            mycrms_select('team_id', $team_opts, (string) mycrms_team_id($u->ID), 'No Team');
            mycrms_select('designation', mycrms_designations(), mycrms_designation($u->ID));
            echo '<button class="btn btn-small" type="submit">Save</button></form>';
            echo '<div class="row-actions">';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="inline-form">';
            echo '<input type="hidden" name="action" value="mycrms_toggle_user"><input type="hidden" name="user_id" value="' . (int) $u->ID . '">';
            wp_nonce_field('mycrms_toggle_user');
            echo '<button class="btn btn-small btn-ghost" type="submit">' . ($active ? 'Deactivate' : 'Activate') . '</button></form>';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="inline-form">';
            echo '<input type="hidden" name="action" value="mycrms_reset_password"><input type="hidden" name="user_id" value="' . (int) $u->ID . '">';
            wp_nonce_field('mycrms_reset_password');
            echo '<button class="btn btn-small btn-ghost" type="submit">Send Reset Link</button></form></div>';
        }
        echo '</div>';
    }
    echo '</section></div>';
}
function mycrms_page_import(): void {
    echo '<h1>Import Leads (CSV)</h1><div class="card">';
    echo '<details><summary>CSV format help</summary><p>Use these column headings:</p><pre>name,phone,email,city,source,product_interest</pre></details>';
    echo '<p class="muted">Name and phone are required. Leads with duplicate phone numbers will be skipped. Source keys: ' . esc_html(implode(', ', array_keys(mycrms_sources()))) . '</p>';
    echo '<form method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="mycrms_import_leads">'; wp_nonce_field('mycrms_import_leads');
    echo '<label>CSV File' . mycrms_help('import.csv') . '<input type="file" name="csv" accept=".csv" required></label>';
    $opts = []; foreach (mycrms_assignable_users() as $u) { $opts[$u->ID] = $u->display_name; }
    echo '<label>Assign all to (optional)' . mycrms_help('import.assign'); mycrms_select('assign_to', $opts, '', 'Unassigned'); echo '</label>';
    echo '<button class="btn" type="submit">Import Leads</button></form>';
    echo '<details><summary>Sample CSV</summary><pre>name,phone,email,city,source,product_interest
Ramesh Gupta,9876543210,ramesh@example.com,Delhi,meta,3 BHK Flat
Priya Sharma,9812345678,priya@example.com,Mumbai,magicbricks,2 BHK</pre></details></div>';
}
function mycrms_page_settings(): void {
    global $wpdb;
    $s = mycrms_settings();
    $connected = mycrms_whatsapp_connected();
    echo '<div class="page-head"><div><h1>Settings</h1><p class="subtitle">Business, WhatsApp, webhooks, templates, and advanced options.</p></div>'
        . '<span id="unsaved-note" class="badge" hidden>Unsaved changes</span><a class="btn btn-ghost" href="' . esc_url(mycrms_url('guide')) . '">Guide &amp; Docs</a></div>'
        . '<div class="tabs" data-tabs role="tablist" aria-label="Settings sections">'
        . '<button type="button" class="active" data-tab-button="general">General</button>'
        . '<button type="button" data-tab-button="whatsapp">WhatsApp</button>'
        . '<button type="button" data-tab-button="webhooks">Webhooks</button>'
        . '<button type="button" data-tab-button="callapp">Mobile App</button>'
        . '<button type="button" data-tab-button="advanced">Advanced</button></div>';
    $available_update = function_exists('mycrms_cached_update') ? mycrms_cached_update() : null;
    echo '<section class="card update-section"><div><h2>Updates</h2><p class="muted">Current version: <strong>v' . esc_html(MYCRMS_VERSION) . '</strong>'
        . ($available_update && version_compare($available_update['version'], MYCRMS_VERSION, '>')
            ? ' · Update available: <strong>v' . esc_html($available_update['version']) . '</strong>' : ' · No newer release found.')
        . '</p></div><div class="row-actions"><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'
        . '<input type="hidden" name="action" value="mycrms_check_updates" data-ajax-update="1">';
    wp_nonce_field('mycrms_check_updates');
    echo '<button class="btn btn-ghost" type="submit">Check for Updates</button></form>'
        . '<span id="update-check-status" class="muted" role="status" aria-live="polite"></span>';
    if ($available_update && version_compare($available_update['version'], MYCRMS_VERSION, '>')) {
        $plugin_file = plugin_basename(MYCRMS_PATH . 'mycrm-standalone.php');
        echo '<a class="btn" href="' . esc_url(wp_nonce_url(admin_url('update.php?action=upgrade-plugin&plugin=' . urlencode($plugin_file)), 'upgrade-plugin_' . $plugin_file)) . '">Update Now</a>';
    }
    echo '</div></section><form class="card form-grid" method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="mycrms_save_settings">'; wp_nonce_field('mycrms_save_settings');
    echo '<div class="full" data-setting-tab="general"><h2>Company Branding</h2><label>App Name<input name="app_name" maxlength="60" value="' . esc_attr($s['app_name'] ?? 'MyCRM') . '"><small>White-label name shown in sidebar, login, browser title, and emails.</small></label>' . mycrms_logo_html()
        . '<label>Company Logo<input type="file" name="company_logo" accept="image/*" data-image-preview>'
        . '<span class="upload-preview"></span><small>Shown on login, sidebar, and email templates. Max 2 MB.</small></label>'
        . '<label class="check"><input type="checkbox" name="remove_company_logo" value="1"> Remove company logo</label></div>';
    echo '<label data-setting-tab="general">Business Type'; mycrms_select('business_type', ['broker'=>'Broker','developer'=>'Developer','both'=>'Both (Broker + Developer)'], $s['business_type']); echo '</label>';
    echo '<label class="check" data-setting-tab="general"><input type="checkbox" name="daily_report_email" value="1"' . checked($s['daily_report_email'], '1', false) . '> Daily email report to Owner/Manager</label>';

    echo '<div class="full settings-section" data-setting-tab="general"><h2>Public Landing Page' . mycrms_help('set.landing') . '</h2>'
        . '<label class="check"><input type="checkbox" name="landing_enabled" value="1"' . checked($s['landing_enabled'] ?? '0', '1', false) . '> Show a public landing page at the site home (visitors see it; logged-in team members go straight to the CRM)</label>'
        . '<small class="muted">Off by default. Turning it on replaces your site home page for visitors. Add <code>?nolanding=1</code> to the home URL to see the normal home page.</small>'
        . '<label>Headline<input name="landing_headline" maxlength="120" value="' . esc_attr($s['landing_headline'] ?? '') . '"></label>'
        . '<label>Tagline<input name="landing_tagline" maxlength="220" value="' . esc_attr($s['landing_tagline'] ?? '') . '"></label>'
        . '<label>Demo WhatsApp number<input name="landing_whatsapp" maxlength="20" placeholder="919876543210" value="' . esc_attr($s['landing_whatsapp'] ?? '') . '"></label>'
        . '<label>Contact email<input type="email" name="landing_email" maxlength="120" value="' . esc_attr($s['landing_email'] ?? '') . '"></label>'
        . '<label class="check"><input type="checkbox" name="landing_show_app" value="1"' . checked($s['landing_show_app'] ?? '1', '1', false) . '> Show the Android app section</label>'
        . '<label class="check"><input type="checkbox" name="landing_noindex" value="1"' . checked($s['landing_noindex'] ?? '0', '1', false) . '> Hide from search engines (noindex)</label></div>';
    echo '<label class="full" data-setting-tab="webhooks">Automation webhook allow-list<input name="webhook_allowlist" maxlength="500" placeholder="hooks.zapier.com, example.com" value="' . esc_attr((string) get_option('mycrm_webhook_allowlist','')) . '"><small>Hosts the automation "Send webhook" step may call (https only, comma separated). Empty = webhooks are blocked.</small></label>';
    echo '<div class="full settings-section" id="settings-whatsapp" data-setting-tab="whatsapp"><h2>WhatsApp</h2>';
    echo '<p><span class="badge ' . ($connected ? 'status-available' : 'stage-attempted') . '">'
        . ($connected ? 'Business API connected' : 'Not connected — Click-to-Chat is active') . '</span>';
    if ($s['whatsapp_display_number']) { echo ' <span class="muted">' . esc_html($s['whatsapp_display_number']) . '</span>'; }
    if ($s['whatsapp_last_tested_at']) { echo ' <span class="muted">Last tested: ' . esc_html(mycrms_dt($s['whatsapp_last_tested_at'])) . '</span>'; }
    echo '</p><h3>Mode A — Click-to-Chat (active now)</h3>';
    echo '<p class="muted">Buttons open WhatsApp with a prefilled message. Placeholders: {name}, {property}, {business_number}.</p></div>';
    echo '<label data-setting-tab="whatsapp">Business WhatsApp Number<input name="whatsapp_business_number" inputmode="tel" value="' . esc_attr($s['whatsapp_business_number']) . '" placeholder="+91 98765 43210"></label>';
    echo '<label data-setting-tab="whatsapp">Default Template<textarea name="whatsapp_template" rows="2" data-template-preview="preview-whatsapp_template">' . esc_textarea($s['whatsapp_template']) . '</textarea><span class="template-meta" id="preview-whatsapp_template"></span></label>';
    echo '<label data-setting-tab="whatsapp">Welcome Template<textarea name="whatsapp_welcome_template" rows="2" data-template-preview="preview-whatsapp_welcome_template">' . esc_textarea($s['whatsapp_welcome_template']) . '</textarea><span class="template-meta" id="preview-whatsapp_welcome_template"></span></label>';
    echo '<label data-setting-tab="whatsapp">Follow-up Template<textarea name="whatsapp_followup_template" rows="2" data-template-preview="preview-whatsapp_followup_template">' . esc_textarea($s['whatsapp_followup_template']) . '</textarea><span class="template-meta" id="preview-whatsapp_followup_template"></span></label>';
    echo '<label data-setting-tab="whatsapp">Site Visit Template<textarea name="whatsapp_site_visit_template" rows="2" data-template-preview="preview-whatsapp_site_visit_template">' . esc_textarea($s['whatsapp_site_visit_template']) . '</textarea><span class="template-meta" id="preview-whatsapp_site_visit_template"></span></label>';
    echo '<label data-setting-tab="whatsapp">Property Share Template<textarea name="whatsapp_property_template" rows="2" data-template-preview="preview-whatsapp_property_template">' . esc_textarea($s['whatsapp_property_template']) . '</textarea><span class="template-meta" id="preview-whatsapp_property_template"></span></label>';

    echo '<div class="full settings-section" data-setting-tab="whatsapp"><h3>Mode B — WhatsApp Business API (optional connection)</h3>';
    echo '<p class="muted">To go live you need a Meta developer app, a WhatsApp Business Account, a dedicated phone number registered to the Cloud API, a permanent access token, and an approved message template. Business verification may be required by Meta. Saving credentials does not send any message.</p>';
    echo '<p class="muted">For stronger security, define <code>MYCRM_WHATSAPP_ACCESS_TOKEN</code>, <code>MYCRM_WHATSAPP_APP_SECRET</code>, and <code>MYCRM_WHATSAPP_VERIFY_TOKEN</code> in wp-config.php instead of storing secrets in the database.</p></div>';
    echo '<label data-setting-tab="whatsapp">Phone Number ID<input name="whatsapp_phone_number_id" inputmode="numeric" value="' . esc_attr($s['whatsapp_phone_number_id']) . '" autocomplete="off"></label>';
    echo '<label data-setting-tab="whatsapp">WhatsApp Business Account ID<input name="whatsapp_business_account_id" inputmode="numeric" value="' . esc_attr($s['whatsapp_business_account_id']) . '" autocomplete="off"></label>';
    $token_saved = mycrms_whatsapp_token() !== '';
    echo '<label data-setting-tab="whatsapp">Access Token<input type="password" name="whatsapp_access_token" value="" placeholder="' . esc_attr($token_saved ? 'Saved — leave blank to keep' : 'Paste token') . '" autocomplete="off"></label>';
    $secret_saved = mycrms_whatsapp_app_secret() !== '';
    echo '<label data-setting-tab="whatsapp">App Secret<input type="password" name="whatsapp_app_secret" value="" placeholder="' . esc_attr($secret_saved ? 'Saved — leave blank to keep' : 'Paste app secret') . '" autocomplete="off"></label>';
    echo '<label data-setting-tab="whatsapp">Webhook Verify Token<input type="password" name="whatsapp_verify_token" value="" placeholder="' . esc_attr(mycrms_whatsapp_verify_token() ? 'Saved — leave blank to keep' : 'Create a verify token') . '" autocomplete="off"></label>';
    echo '<label data-setting-tab="whatsapp">Approved Template Name<input name="whatsapp_template_name" value="' . esc_attr($s['whatsapp_template_name']) . '"></label>';
    echo '<label data-setting-tab="whatsapp">Template Language<input name="whatsapp_template_language" value="' . esc_attr($s['whatsapp_template_language']) . '" placeholder="en_US"></label>';
    echo '<label class="check" data-setting-tab="whatsapp"><input type="checkbox" name="clear_whatsapp_secrets" value="1"> Clear saved WhatsApp token and app secret</label>';
    echo '<div class="full" data-setting-tab="whatsapp"><p><strong>Meta webhook callback URL</strong></p><pre>' . esc_html(rest_url('mycrm/v1/whatsapp/webhook')) . '</pre>'
        . '<p><strong>Verify token</strong> (paste this in Meta when subscribing)</p><pre>' . esc_html(mycrms_whatsapp_verify_token()) . '</pre>';
    echo '<p class="muted">Paste this URL and your verify token in Meta App Dashboard → WhatsApp → Configuration. Subscribe to messages and message status updates.</p></div>';

    $wk_show = (string) get_transient('mycrms_wk_show_' . get_current_user_id());
    if ($wk_show !== '') { delete_transient('mycrms_wk_show_' . get_current_user_id()); }
    echo '<div class="full settings-section" id="settings-webhooks" data-setting-tab="webhooks"><h2>Lead Capture Webhook</h2>';
    echo '<p>Send portal, Meta, and website leads to this endpoint:</p><pre>POST ' . esc_html(rest_url('mycrm/v1/leads/capture')) . "\n"
        . 'Header: X-CRM-Key: [masked below]' . "\n"
        . 'JSON: {"name":"Ramesh","phone":"9876543210","email":"","city":"Delhi","source":"meta","campaign":"","product_interest":"3 BHK","whatsapp_opt_in":true}</pre>'
        . '<label>Webhook Key' . mycrms_help('set.webhook_key') . '<span class="secret-field"><input id="webhook-key" type="password" readonly value="'
        . esc_attr($wk_show ?: str_repeat('•', 28) . substr((string) $s['webhook_key'], -4)) . '" autocomplete="off">'
        . ($wk_show ? '<button class="btn btn-ghost btn-small" type="button" data-secret-toggle="webhook-key">Reveal</button><button class="btn btn-ghost btn-small" type="button" data-copy-target="webhook-key">Copy</button>' : '')
        . '</span><small class="muted">' . ($wk_show ? 'Copy this key now. It is shown once.' : 'The key is hidden for safety. Press “Regenerate Webhook Key” to get a new one (shown once).') . '</small></label></div>';
    echo '<div class="full" data-setting-tab="callapp"><h2>Mobile App</h2>'
        . '<p class="muted">Android companion app: logs calls and uploads recordings to the lead timeline. Step-by-step help is on the <a href="' . esc_url(mycrms_url('call-app')) . '">Call App</a> page and in the <a href="' . esc_url(mycrms_url('guide')) . '">Guide</a>.</p>'
        . '<label>Phone recording folder path<input name="recording_path" maxlength="200" value="' . esc_attr($s['recording_path']) . '" placeholder="/storage/emulated/0/Recordings/Call"><small>The folder on the phone where its dialer saves call recordings. The app watches this folder and uploads new files. Samsung: <code>/storage/emulated/0/Recordings/Call</code> · Xiaomi: <code>/storage/emulated/0/MIUI/sound_recorder/call_rec</code> · Google Dialer: <code>/storage/emulated/0/Recordings</code>.</small></label>'
        . '<label>Upload the APK to this server<input type="file" name="apk_file" accept=".apk,application/vnd.android.package-archive"><small>' . (mycrms_apk_info() ? 'Current file: <strong>' . esc_html(mycrms_apk_info()['size_h']) . '</strong>, uploaded ' . esc_html(mycrms_apk_info()['when']) . '. SHA-256 <code>' . esc_html(substr(mycrms_apk_info()['sha256'], 0, 16)) . '…</code> Uploading a new file replaces it.' : 'No APK uploaded yet.') . ' Max size: ' . esc_html(size_format(wp_max_upload_size())) . '. Logged-in CRM users download it from the Mobile App page.</small></label>'
        . (mycrms_apk_info() ? '<label class="check"><input type="checkbox" name="remove_apk" value="1"> Remove uploaded APK</label>' : '')
        . '<label>Or external APK link (HTTPS, used only if no file is uploaded)<input type="url" name="apk_url" value="' . esc_attr($s['apk_url']) . '" placeholder="https://…/mycrm-companion.apk"><small>Link to your signed companion APK (for example a GitHub Release asset). Shown as the Download button on the Call App page.</small></label></div>';
    echo '<div class="full" data-setting-tab="advanced"><h2>Updates Source</h2>'
        . '<p class="muted">GitHub releases are checked automatically (public repo needs no token). Optional: an HTTPS release manifest and RSA public key as a fallback. Updates appear in WordPress Plugins only when the manifest signature and ZIP SHA-256 verify. Keep the previous ZIP and a site backup for rollback.</p>'
        . '<label>GitHub Repository' . mycrms_help('set.github') . '<input name="github_repo" value="' . esc_attr($s['github_repo'] ?? 'DevlopersField/mycro') . '"></label>'
        . '<label>GitHub Token (optional — public repos need none)<input type="password" name="github_token" value="" placeholder="' . esc_attr(!empty($s['github_token']) ? 'Saved — leave blank to keep' : 'Fine-grained token, Contents read-only') . '" autocomplete="off"></label>'
        . '<label class="check"><input type="checkbox" name="clear_github_token" value="1"> Clear saved GitHub token</label>'
        . '<label>Release Manifest URL<input type="url" name="update_manifest_url" placeholder="https://example.com/mycrm/manifest.json" value="' . esc_attr($s['update_manifest_url'] ?? '') . '"></label>'
        . '<label>Update Public Key<textarea name="update_public_key" rows="5" placeholder="-----BEGIN PUBLIC KEY-----">' . esc_textarea($s['update_public_key'] ?? '') . '</textarea></label>'
        . '<p class="muted">Current version: ' . esc_html(MYCRMS_VERSION) . ' · Previous version: ' . esc_html((string) get_option('mycrms_previous_version','—')) . '</p></div>';
    echo '<div class="full danger-zone" data-setting-tab="advanced"><h2>Danger Zone' . mycrms_help('set.danger') . '</h2><p class="muted">Only enable this if CRM data should be permanently deleted on uninstall.</p>'; echo '<label class="check full"><input type="checkbox" name="delete_data_on_uninstall" value="1"' . checked($s['delete_data_on_uninstall'], '1', false) . '> Delete all CRM data when the plugin is uninstalled (leave off to retain data)</label>';
    echo '</div><div class="full form-actions sticky-save"><button class="btn" type="submit">Save Settings</button></div></form>';

    echo '<div class="grid-2">';
    echo '<form class="card" data-setting-tab="whatsapp" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="mycrms_whatsapp_test">'; wp_nonce_field('mycrms_whatsapp_test');
    echo '<h2>Test WhatsApp Connection</h2><p class="muted">This validates the saved Phone Number ID and token with Meta. It does not send a message.</p>';
    echo '<button class="btn btn-ghost" type="submit">Test Connection</button></form>';
    echo '<form class="card" data-setting-tab="webhooks" method="post" action="' . esc_url(admin_url('admin-post.php')) . '" onsubmit="return confirm(\'Generate a new webhook key? The old key will stop working.\')">';
    echo '<input type="hidden" name="action" value="mycrms_regen_webhook">'; wp_nonce_field('mycrms_regen_webhook');
    echo '<h2>Lead Webhook Key</h2><p class="muted">Rotate the key if it may have been exposed. Update every portal after rotation.</p>';
    echo '<button class="btn btn-ghost" type="submit">Regenerate Webhook Key</button></form>';
    echo '<form class="card" data-setting-tab="callapp" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'
        . '<input type="hidden" name="action" value="mycrms_apk_from_github">';
    wp_nonce_field('mycrms_apk_from_github');
    echo '<h2>Get the latest APK from GitHub</h2><p class="muted">Downloads the newest <code>mycrm-call-app.apk</code> from your GitHub Releases (repository set under Settings → Advanced) and stores it on this server. Your team then downloads it from the Mobile App page. Use this after every new app release.</p>'
        . '<button class="btn btn-ghost" type="submit">Fetch latest APK</button></form></div>';

    $audit = $wpdb->get_results('SELECT * FROM ' . mycrms_table('audit_logs') . ' ORDER BY id DESC LIMIT 20');
    echo '<section class="card" data-setting-tab="advanced"><h2>Recent Audit Log</h2>';
    if (!$audit) { echo '<p class="muted">No audit events yet.</p>'; }
    foreach ($audit as $row) {
        echo '<div class="list-row"><div><strong>' . esc_html(ucwords(str_replace('_', ' ', $row->action))) . '</strong>';
        echo '<small class="muted">' . esc_html(mycrms_dt($row->created_at)) . ' · ' . esc_html(mycrms_user_name((int) $row->user_id))
            . ($row->details ? ' · ' . esc_html($row->details) : '') . '</small></div></div>';
    }
    echo '</section>';
}
/* ---------------- Handlers: leads ---------------- */
function mycrms_validate_stage(string $stage, string $reason, ?string $followup, ?string $visit): string {
    if (!isset(mycrms_stages()[$stage])) { return 'Invalid stage.'; }
    if (!mycrms_can_use_stage($stage)) { return 'Caller profile cannot use that stage.'; }
    if ($stage === 'rejected' && ($reason === '' || !isset(mycrms_rejection_reasons()[$reason]))) {
        return 'A rejection reason is required when moving a lead to Rejected.';
    }
    if ($stage === 'follow_up' && !$followup) { return 'A follow-up date is required for the Follow-Up stage.'; }
    if ($stage === 'site_visit_scheduled' && !$visit) { return 'A site-visit date is required for the Site Visit Scheduled stage.'; }
    return '';
}
add_action('admin_post_mycrms_save_lead', function () {
    mycrms_check_nonce('mycrms_save_lead');
    global $wpdb;
    $id = (int) ($_POST['lead_id'] ?? 0);
    $existing = $id ? mycrms_get_lead($id) : null;
    if ($id && (!$existing || !mycrms_can_edit_lead($existing))) { wp_die('Cannot edit that lead.'); }
    $form_back = $id ? 'leads/' . $id . '/edit' : 'leads/new';
    $name = substr(mycrms_request_text($_POST, 'name'), 0, 190);
    $phone = substr(mycrms_request_text($_POST, 'phone'), 0, 32);
    $phone_digits = preg_replace('/\D+/', '', $phone);
    $email_input = mycrms_request_email($_POST, 'email');
    if ($name === '' || strlen($phone_digits) < 7 || strlen($phone_digits) > 15) {
        mycrms_back($form_back, 'Enter a name and a valid phone number (7–15 digits).', true);
    }
    if (!empty($_POST['email']) && !is_email($email_input)) { mycrms_back($form_back, 'Enter a valid email address.', true); }
    $budget_min = max(0, (float) ($_POST['budget_min'] ?? 0));
    $budget_max = max(0, (float) ($_POST['budget_max'] ?? 0));
    if ($budget_min > 0 && $budget_max > 0 && $budget_min > $budget_max) {
        mycrms_back($form_back, 'Minimum budget cannot be greater than maximum budget.', true);
    }
    $dup = mycrms_find_duplicate($phone, $id);
    if ($dup) {
        if (mycrms_can_access_lead($dup)) {
            mycrms_notice_redirect('leads/' . $dup->id, 'Duplicate phone number. This lead already exists: ' . $dup->name . ' (' . $dup->phone . ')', true);
        }
        mycrms_back('leads', 'Duplicate phone number. This lead already exists in the CRM under another team or user.', true);
    }
    $stage = mycrms_request_key($_POST, 'stage', 'new');
    $reason = mycrms_request_key($_POST, 'rejection_reason', '');
    $followup = mycrms_clean_dt(wp_unslash($_POST['next_followup_at'] ?? ''));
    $visit = mycrms_clean_dt(wp_unslash($_POST['site_visit_at'] ?? ''));
    if (mycrms_is_caller() && !in_array($stage, array_merge(['new','assigned'], mycrms_caller_stages()), true)) {
        mycrms_back($id ? 'leads/' . $id . '/edit' : 'leads/new', 'Caller profile cannot use that stage.', true);
    }
    $err = mycrms_validate_stage($stage, $reason, $followup, $visit);
    if ($err && !(mycrms_is_caller() && in_array($stage, ['new','assigned'], true))) {
        mycrms_back($id ? 'leads/' . $id . '/edit' : 'leads/new', $err, true);
    }
    $level = mycrms_level();
    if ($level === 5 && !$existing) {
        // Channel Partner submissions always enter as New and are assigned by the sales team.
        $stage = 'new'; $reason = ''; $followup = null; $visit = null;
    }
    $assigned = $existing ? (int) $existing->assigned_to : 0;
    if ($level <= 3 && isset($_POST['assigned_to'])) {
        $assigned = (int) $_POST['assigned_to'];
        if ($assigned > 0 && !mycrms_is_assignable($assigned)) {
            mycrms_back($form_back, 'Select an active user from your permitted team.', true);
        }
    }
    if ($level === 4 && !$existing) { $assigned = get_current_user_id(); }
    if ($level === 5) { $assigned = 0; }
    if ($stage === 'new' && $assigned > 0) { $stage = 'assigned'; }
    $team_id = $assigned ? mycrms_team_id($assigned) : ($existing ? (int) $existing->team_id : mycrms_team_id());
    $data = [
        'name'=>$name,'phone'=>$phone,
        'whatsapp'=>mycrms_request_text($_POST, 'whatsapp') ?: $phone,
        'email'=>$email_input,
        'city'=>mycrms_request_text($_POST, 'city'),
        'company'=>mycrms_request_text($_POST, 'company'),
        'source'=>$level === 5 && !$existing ? 'channel_partner' : (isset(mycrms_sources()[mycrms_request_key($_POST, 'source', '')]) ? mycrms_request_key($_POST, 'source') : 'manual'),
        'campaign'=>mycrms_request_text($_POST, 'campaign'),
        'product_interest'=>mycrms_request_text($_POST, 'product_interest'),
        'stage'=>$stage,'rejection_reason'=>$stage === 'rejected' ? $reason : '',
        'deal_value'=>($level === 5 || mycrms_is_caller()) ? (float) ($existing->deal_value ?? 0) : max(0, (float) ($_POST['deal_value'] ?? 0)),
        'assigned_to'=>$assigned,'team_id'=>$team_id,
        'requirement_type'=>in_array(mycrms_request_key($_POST, 'requirement_type', 'buy'), ['buy','rent','sell'], true) ? mycrms_request_key($_POST, 'requirement_type', 'buy') : 'buy',
        'property_type'=>mycrms_request_key($_POST, 'property_type', ''),
        'bhk'=>mycrms_request_text($_POST, 'bhk'),
        'budget_min'=>$budget_min,'budget_max'=>$budget_max,
        'whatsapp_consent_status'=>in_array(mycrms_request_key($_POST,'whatsapp_consent_status','unknown'),
            ['unknown','opted_in','opted_out'],true) ? mycrms_request_key($_POST,'whatsapp_consent_status','unknown') : 'unknown',
        'whatsapp_opt_in'=>mycrms_request_key($_POST,'whatsapp_consent_status','unknown') === 'opted_in' ? 1 : 0,
        'whatsapp_consent_source'=>mycrms_request_key($_POST,'whatsapp_consent_status','unknown') === 'unknown' ? '' : 'crm_manual',
        'whatsapp_consent_at'=>mycrms_request_key($_POST,'whatsapp_consent_status','unknown') === 'unknown' ? null : mycrms_now(),
        'preferred_location'=>mycrms_request_text($_POST, 'preferred_location'),
        'project_interest'=>mycrms_request_text($_POST, 'project_interest'),
        'site_visit_at'=>$visit,'next_followup_at'=>$followup,
        'notes'=>mycrms_request_textarea($_POST, 'notes'),
        'updated_at'=>mycrms_now(),
    ];
    if ($level === 5 && $existing) { // a partner editing a lead cannot change consent or source
        foreach (['whatsapp_consent_status','whatsapp_opt_in','whatsapp_consent_source','whatsapp_consent_at','source'] as $keep) { $data[$keep] = $existing->$keep; }
    }
    if ($stage === 'booked' && (!$existing || $existing->stage !== 'booked')) { $data['booked_at'] = mycrms_now(); }
    if ($stage !== 'booked' && $existing && $existing->stage === 'booked') { $data['booked_at'] = null; }
    if ($stage === 'site_visit_done' && (!$existing || $existing->stage !== 'site_visit_done')) {
        $data['site_visit_done_at'] = mycrms_now(); $data['site_visit_done_by'] = get_current_user_id();
    }
    if ($existing) {
        $result = $wpdb->update(mycrms_table('leads'), $data, ['id'=>$id]);
        if ($result === false) {
            mycrms_notice_redirect('leads/' . $id,
                mycrms_db_error('lead update') ?: 'Lead could not be saved.',true);
        }
        if ($existing->stage !== $stage && in_array($stage, ['rejected','junk','booked'], true)) {
            $wpdb->query($wpdb->prepare('UPDATE ' . mycrms_table('followups') . " SET status='cancelled' WHERE lead_id=%d AND status='pending'", $id));
            $wpdb->update(mycrms_table('leads'), ['next_followup_at'=>null], ['id'=>$id]);
        }
        if ($existing->stage !== $stage) {
            mycrms_log_activity($id, 'stage', 'Stage changed: ' . (mycrms_stages()[$existing->stage] ?? $existing->stage) . ' → ' . mycrms_stages()[$stage],
                $stage === 'rejected' ? 'Reason: ' . (mycrms_rejection_reasons()[$reason] ?? $reason) : '');
        } else { mycrms_log_activity($id, 'update', 'Lead updated'); }
        if ((int) $existing->assigned_to !== $assigned) {
            mycrms_log_activity($id, 'assign', 'Assigned to ' . mycrms_user_name($assigned));
            mycrms_audit('lead_assigned', 'lead', $id, 'Assigned to user #' . $assigned);
            $wpdb->update(mycrms_table('followups'), ['user_id'=>$assigned], ['lead_id'=>$id,'status'=>'pending']);
            mycrms_notify_assigned($assigned, $id);
            do_action('mycrms_event','lead_assigned',$id,['event_key'=>'assigned_' . $id . '_' . $assigned . '_' . time()]);
        }
    } else {
        $data['created_by'] = get_current_user_id();
        $data['channel_partner_id'] = $level === 5 ? get_current_user_id() : 0;
        $data['created_at'] = mycrms_now(); $data['last_activity_at'] = mycrms_now();
        $result = $wpdb->insert(mycrms_table('leads'), $data);
        $id = (int) $wpdb->insert_id;
        if ($result === false || $id <= 0) {
            mycrms_notice_redirect('leads/new',
                mycrms_db_error('lead creation') ?: 'Lead could not be created.',true);
        }
        mycrms_log_activity($id, 'create', 'Lead created', 'Source: ' . (mycrms_sources()[$data['source']] ?? $data['source'])
            . ($assigned ? ' · Assigned to ' . mycrms_user_name($assigned) : ''));
        mycrms_audit('lead_created', 'lead', $id, 'Source: ' . $data['source']);
        if ($assigned > 0 && $assigned !== get_current_user_id()) { mycrms_notify_assigned($assigned, $id); }
        do_action('mycrms_event','lead_created',$id,['event_key'=>'lead_created_' . $id]);
        if ($assigned > 0) { do_action('mycrms_event','lead_assigned',$id,['event_key'=>'assigned_' . $id . '_' . $assigned]); }
    }
    if ($followup && $assigned > 0 && !in_array($stage, ['booked','rejected','junk'], true)) {
        mycrms_create_followup($id, $assigned, $followup);
    }
    if ($visit && $stage === 'site_visit_scheduled' && $assigned > 0) {
        mycrms_create_followup($id, $assigned, $visit, 'Site visit — ' . $name);
    }
    mycrms_notice_redirect('leads/' . $id, $existing ? 'Lead saved.' : 'Lead added.');
});
add_action('admin_post_mycrms_delete_lead', function () {
    mycrms_check_nonce('mycrms_delete_lead');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager can delete leads.'); }
    global $wpdb; $id = (int) ($_POST['lead_id'] ?? 0);
    $gone = mycrms_get_lead($id);
    if (!$gone) { mycrms_notice_redirect('leads', 'Lead not found.', true); }
    mycrms_audit('lead_deleted', 'lead', $id, $gone->name . ' / ' . $gone->phone);
    $files = (array) $wpdb->get_col($wpdb->prepare('SELECT recording_file FROM ' . mycrms_table('calls') . " WHERE lead_id=%d AND recording_file<>''", $id));
    // A waiting automation must not keep acting on a lead that no longer exists.
    $wpdb->query($wpdb->prepare('DELETE s FROM ' . mycrms_table('workflow_steps') . ' s JOIN ' . mycrms_table('workflow_runs') . ' r ON r.id=s.run_id WHERE r.lead_id=%d', $id));
    foreach (['workflow_runs','notifications','activities','calls','followups','lead_tags'] as $t) { $wpdb->delete(mycrms_table($t), ['lead_id'=>$id]); }
    $wpdb->delete(mycrms_table('leads'), ['id'=>$id]);
    if (!mycrms_get_lead($id)) { // recording files go only after the lead row is really gone
        foreach ($files as $rf) { $path = mycrms_recording_dir() . '/' . basename((string) $rf); if (is_file($path)) { @unlink($path); } }
    }
    mycrms_notice_redirect('leads', 'Lead deleted.');
});
function mycrms_apply_stage($lead, string $stage, string $reason, ?string $followup, ?string $visit, float $deal = -1): string {
    global $wpdb;
    $terminal = in_array($stage, ['rejected','junk','booked'], true);
    if ($stage !== 'follow_up') { $followup = $followup ?: $lead->next_followup_at; } // follow_up must carry its own fresh date
    if ($terminal) { $followup = null; }
    $visit = $visit ?: $lead->site_visit_at;
    if ($stage === $lead->stage) { return 'Lead is already in that stage.'; }
    $err = mycrms_validate_stage($stage, $reason, $followup, $visit);
    if ($err) { return $err; }
    if ($stage === 'follow_up' && $followup && strtotime((string) $followup) < current_time('timestamp') - 300) {
        return 'Follow-up must be in the future. Pick a new date and time.';
    }
    if ($stage === 'site_visit_scheduled' && strtotime((string) $visit) < current_time('timestamp') - 3600) {
        return 'Site visit date must be in the future. Pick a new date and time.';
    }
    if ($stage === 'site_visit_done' && $lead->stage !== 'site_visit_scheduled') {
        return 'Schedule the site visit first, then mark it done.';
    }
    if ($stage === 'booked' && !mycrms_is_caller() && ($deal >= 0 ? $deal : (float) $lead->deal_value) <= 0) {
        return 'Enter the booked deal value (₹) to mark this lead Booked.';
    }
    $data = ['stage'=>$stage,'rejection_reason'=>$stage === 'rejected' ? $reason : '',
        'next_followup_at'=>$followup,'site_visit_at'=>$visit,'updated_at'=>mycrms_now()];
    if ($deal >= 0 && !mycrms_is_caller()) { $data['deal_value'] = max(0, $deal); }
    if ($stage === 'booked' && $lead->stage !== 'booked') { $data['booked_at'] = mycrms_now(); }
    if ($stage !== 'booked' && $lead->stage === 'booked') { $data['booked_at'] = null; }
    if ($stage === 'site_visit_done' && $lead->stage !== 'site_visit_done') {
        $data['site_visit_done_at'] = mycrms_now(); $data['site_visit_done_by'] = (int) $lead->assigned_to ?: get_current_user_id();
    }
    $wpdb->query('START TRANSACTION');
    $result = $wpdb->update(mycrms_table('leads'), $data, ['id'=>$lead->id]);
    $verified_stage = $result === false ? '' : (string) $wpdb->get_var($wpdb->prepare(
        'SELECT stage FROM ' . mycrms_table('leads') . ' WHERE id=%d',$lead->id));
    if ($result === false || $verified_stage !== $stage) {
        $error = mycrms_db_error('stage update');
        $wpdb->query('ROLLBACK');
        return $error ?: 'Stage update could not be verified. No change was saved.';
    }
    mycrms_log_activity((int) $lead->id, 'stage',
        'Stage changed: ' . (mycrms_stages()[$lead->stage] ?? $lead->stage) . ' → ' . mycrms_stages()[$stage],
        $stage === 'rejected' ? 'Reason: ' . (mycrms_rejection_reasons()[$reason] ?? $reason) : '');
    mycrms_audit('lead_stage_changed', 'lead', (int) $lead->id, $lead->stage . ' -> ' . $stage);
    $wpdb->query('COMMIT');
    do_action('mycrms_event','stage_changed',(int) $lead->id,
        ['old_stage'=>$lead->stage,'stage'=>$stage,'rejection_reason'=>$reason,
         'event_key'=>'stage_' . $lead->id . '_' . $stage . '_' . current_time('Y-m-d-H-i-s')]);
    if ($stage === 'site_visit_scheduled') {
        do_action('mycrms_event','site_visit_scheduled',(int) $lead->id,
            ['event_key'=>'visit_sched_' . $lead->id . '_' . strtotime((string) $visit)]);
    }
    if ($stage === 'site_visit_done') {
        do_action('mycrms_event','site_visit_done',(int) $lead->id,
            ['event_key'=>'visit_done_' . $lead->id . '_' . current_time('Y-m-d')]);
    }
    $owner = (int) $lead->assigned_to ?: get_current_user_id();
    // Closing a lead, or leaving a visit stage, must not leave old reminders alive to resurface later.
    if ($terminal) {
        $wpdb->query($wpdb->prepare('UPDATE ' . mycrms_table('followups') . " SET status='cancelled' WHERE lead_id=%d AND status='pending'", (int) $lead->id));
    } elseif ($stage !== 'site_visit_scheduled') {
        $wpdb->query($wpdb->prepare('UPDATE ' . mycrms_table('followups') . " SET status='cancelled' WHERE lead_id=%d AND status='pending' AND title LIKE %s", (int) $lead->id, 'Site visit%'));
    }
    // Rescheduling must not leave the old reminder alive.
    if (in_array($stage, ['site_visit_scheduled','site_visit_done'], true)) {
        $wpdb->query($wpdb->prepare('UPDATE ' . mycrms_table('followups') . " SET status='cancelled' WHERE lead_id=%d AND status='pending' AND title LIKE %s AND due_at<>%s",
            (int) $lead->id, 'Site visit%', $stage === 'site_visit_scheduled' ? (string) $visit : ''));
    }
    if ($stage === 'follow_up' && $followup) {
        $wpdb->query($wpdb->prepare('UPDATE ' . mycrms_table('followups') . " SET status='cancelled' WHERE lead_id=%d AND status='pending' AND title NOT LIKE %s AND due_at<>%s",
            (int) $lead->id, 'Site visit%', (string) $followup));
        mycrms_create_followup((int) $lead->id, $owner, $followup);
    }
    if ($stage === 'site_visit_scheduled' && $visit) { mycrms_create_followup((int) $lead->id, $owner, $visit, 'Site visit — ' . $lead->name); }
    return '';
}
add_action('admin_post_mycrms_stage_change', function () {
    mycrms_check_nonce('mycrms_stage_change');
    $lead = mycrms_get_lead((int) ($_POST['lead_id'] ?? 0));
    if (!$lead || !mycrms_can_edit_lead($lead)) { wp_die('Cannot edit that lead.'); }
    $err = mycrms_apply_stage($lead, mycrms_request_key($_POST, 'stage', ''), mycrms_request_key($_POST, 'rejection_reason', ''),
        mycrms_clean_dt(wp_unslash($_POST['next_followup_at'] ?? '')),
        mycrms_clean_dt(wp_unslash($_POST['site_visit_at'] ?? '')),
        isset($_POST['deal_value']) ? (float) $_POST['deal_value'] : -1);
    mycrms_notice_redirect('leads/' . $lead->id, $err ?: 'Stage updated to ' . mycrms_stages()[mycrms_request_key($_POST, 'stage')] . '.', (bool) $err);
});
add_action('wp_ajax_mycrms_stage_change', function () {
    if (!isset($_POST['_wpnonce']) || !wp_verify_nonce(mycrms_request_text($_POST, '_wpnonce'), 'mycrms_stage_ajax') || !mycrms_can_use()) {
        wp_send_json_error(['message'=>'Security check failed.'], 403);
    }
    $lead = mycrms_get_lead((int) ($_POST['lead_id'] ?? 0));
    if (!$lead || !mycrms_can_edit_lead($lead)) { wp_send_json_error(['message'=>'Cannot edit that lead.'], 403); }
    $err = mycrms_apply_stage($lead, mycrms_request_key($_POST, 'stage', ''), mycrms_request_key($_POST, 'rejection_reason', ''),
        mycrms_clean_dt(wp_unslash($_POST['next_followup_at'] ?? '')),
        mycrms_clean_dt(wp_unslash($_POST['site_visit_at'] ?? '')),
        isset($_POST['deal_value']) ? (float) $_POST['deal_value'] : -1);
    if ($err) { wp_send_json_error(['message'=>$err], 422); }
    wp_send_json_success(['message'=>'Stage updated.','previous_stage'=>$lead->stage,'lead_id'=>(int)$lead->id]);
});
add_action('admin_post_mycrms_bulk_assign', function () {
    mycrms_check_nonce('mycrms_bulk_assign');
    if (mycrms_level() > 3) { wp_die('Bulk assign is for Owner/Manager/Team Leader.'); }
    global $wpdb;
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['lead_ids'] ?? [])))));
    $assign_to = (int) ($_POST['assign_to'] ?? 0);
    if (!$ids || !$assign_to) { mycrms_notice_redirect('leads', 'Select at least one lead and choose a user.', true); }
    $allowed = array_map(fn($u) => $u->ID, mycrms_assignable_users());
    if (!in_array($assign_to, $allowed, true)) { mycrms_notice_redirect('leads', 'This user is not in your team.', true); }
    $done = 0; $same = 0;
    foreach ($ids as $id) {
        $lead = mycrms_get_lead($id);
        if (!$lead || !mycrms_can_edit_lead($lead)) { continue; }
        if ((int) $lead->assigned_to === $assign_to) { $same++; continue; } // already theirs: no history spam, no duplicate alerts
        $stage = $lead->stage === 'new' ? 'assigned' : $lead->stage;
        $bulk_result = $wpdb->update(mycrms_table('leads'), ['assigned_to'=>$assign_to,'team_id'=>mycrms_team_id($assign_to),
            'stage'=>$stage,'updated_at'=>mycrms_now()], ['id'=>$id]);
        if ($bulk_result === false) {
            mycrms_notice_redirect('leads',mycrms_db_error('bulk assignment') ?: 'Bulk assignment failed.',true);
        }
        $wpdb->update(mycrms_table('followups'), ['user_id'=>$assign_to], ['lead_id'=>$id,'status'=>'pending']);
        mycrms_log_activity($id, 'assign', 'Bulk assigned to ' . mycrms_user_name($assign_to));
        do_action('mycrms_event','lead_assigned',$id,['event_key'=>'bulk_assigned_' . $id . '_' . $assign_to . '_' . time()]);
        $done++;
    }
    if ($done > 0) { mycrms_notify_assigned($assign_to, 0, $done); }
    mycrms_audit('leads_bulk_assigned', 'user', $assign_to, $done . ' leads');
    mycrms_notice_redirect('leads', mycrms_plural($done, 'lead') . ' assigned to ' . mycrms_user_name($assign_to) . '.' . ($same ? ' ' . mycrms_plural($same, 'lead') . ' already belonged to them.' : ''));
});
add_action('admin_post_mycrms_add_call', function () {
    mycrms_check_nonce('mycrms_add_call');
    global $wpdb;
    $lead = mycrms_get_lead((int) ($_POST['lead_id'] ?? 0));
    if (!$lead || !mycrms_can_edit_lead($lead)) { wp_die('Cannot edit that lead.'); }
    $disposition = mycrms_request_key($_POST, 'disposition', 'connected');
    if (!isset(mycrms_dispositions()[$disposition])) { $disposition = 'connected'; }
    $recording_url = esc_url_raw(wp_unslash($_POST['recording_url'] ?? ''), ['http','https']);
    if (!empty($_POST['recording_url']) && $recording_url === '') {
        mycrms_notice_redirect('leads/' . $lead->id, 'Enter a valid http/https recording URL.', true);
    }
    if (!empty($_FILES['recording']['name'])) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        $file = $_FILES['recording'];
        if (!empty($file['error']) || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            mycrms_notice_redirect('leads/' . $lead->id, 'Recording upload failed. Please try again.', true);
        }
        if ((int) ($file['size'] ?? 0) > 25 * MB_IN_BYTES) {
            mycrms_notice_redirect('leads/' . $lead->id, 'Recording must be 25 MB or smaller.', true);
        }
        $mimes = ['mp3'=>'audio/mpeg','m4a'=>'audio/x-m4a','wav'=>'audio/wav','ogg'=>'audio/ogg','amr'=>'audio/amr','aac'=>'audio/aac'];
        $check = wp_check_filetype_and_ext($file['tmp_name'], sanitize_file_name($file['name']), $mimes);
        if (empty($check['ext']) || empty($check['type'])) {
            mycrms_notice_redirect('leads/' . $lead->id, 'The recording must be an MP3, M4A, WAV, OGG, AMR, or AAC audio file.', true);
        }
        $rec_file = $file; // stored privately after the call row exists
    }
    $notes = mycrms_request_textarea($_POST, 'notes');
    $wpdb->insert(mycrms_table('calls'), ['lead_id'=>$lead->id,'user_id'=>get_current_user_id(),
        'direction'=>mycrms_request_key($_POST, 'direction', 'outgoing') === 'incoming' ? 'incoming' : 'outgoing',
        'disposition'=>$disposition,'duration_seconds'=>max(0, min(86400, (int) round((float) ($_POST['duration_minutes'] ?? 0) * 60))),
        'notes'=>$notes,'recording_url'=>$recording_url,'provider'=>'manual',
        'called_at'=>mycrms_now(),'created_at'=>mycrms_now()]);
    $call_id = (int) $wpdb->insert_id; // take the id immediately
    if ($call_id <= 0) { mycrms_notice_redirect('leads/' . $lead->id, 'Could not save the call. Please try again.', true); }
    $rec_msg = '';
    if (!empty($rec_file)) {
        $saved = mycrms_store_recording($call_id, $rec_file);
        if (is_wp_error($saved)) { $rec_msg = ' Recording not saved: ' . $saved->get_error_message(); } else { $recording_url = 'stored'; }
    }
    $followup = mycrms_clean_dt(wp_unslash($_POST['next_followup_at'] ?? ''));
    $stage = $lead->stage;
    if (in_array($stage, ['new','assigned'], true)) {
        $stage = in_array($disposition, ['connected','interested','callback','meeting_fixed','site_visit_fixed','send_whatsapp','send_email'], true) ? 'connected' : 'attempted';
    }
    if ($disposition === 'interested' && in_array($stage, ['attempted','connected'], true)) { $stage = 'interested'; }
    if ($followup && !in_array($stage, ['booked','rejected','junk','site_visit_scheduled'], true)) { $stage = 'follow_up'; }
    $data = ['disposition'=>$disposition,'stage'=>$stage,'updated_at'=>mycrms_now()];
    if ($followup) { $data['next_followup_at'] = $followup; }
    $wpdb->update(mycrms_table('leads'), $data, ['id'=>$lead->id]);
    if ($followup) { mycrms_create_followup((int) $lead->id, (int) $lead->assigned_to ?: get_current_user_id(), $followup); }
    mycrms_log_activity((int) $lead->id, 'call', 'Call logged: ' . mycrms_dispositions()[$disposition],
        $notes . ($recording_url ? "\nRecording attached." : ''));
    do_action('mycrms_event','call_logged',(int) $lead->id,['disposition'=>$disposition,'event_key'=>'call_' . $call_id]);
    mycrms_notice_redirect('leads/' . $lead->id, 'Call log saved.' . $rec_msg, $rec_msg !== '');
});
add_action('admin_post_mycrms_add_note', function () {
    mycrms_check_nonce('mycrms_add_note');
    $lead = mycrms_get_lead((int) ($_POST['lead_id'] ?? 0));
    if (!$lead || !mycrms_can_edit_lead($lead)) { wp_die('Cannot edit that lead.'); }
    $note = mycrms_request_textarea($_POST, 'note');
    if ($note === '') { mycrms_notice_redirect('leads/' . $lead->id, 'Write something first. The note was empty.', true); }
    mycrms_log_activity((int) $lead->id, 'note', 'Note added', $note);
    mycrms_notice_redirect('leads/' . $lead->id, 'Note added.');
});
add_action('admin_post_mycrms_complete_followup', function () {
    mycrms_check_nonce('mycrms_complete_followup');
    global $wpdb;
    $f = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('followups') . ' WHERE id=%d', (int) ($_POST['followup_id'] ?? 0)));
    if (!$f) { mycrms_notice_redirect('follow-ups', 'Follow-up not found.', true); }
    $lead = mycrms_get_lead((int) $f->lead_id);
    if (!$lead || !mycrms_can_edit_lead($lead)) { wp_die('Cannot edit that follow-up.'); }
    if ($f->status === 'done') { mycrms_back('follow-ups', 'Follow-up already done.'); }
    $wpdb->update(mycrms_table('followups'), ['status'=>'done','completed_at'=>mycrms_now()], ['id'=>$f->id]);
    // Keep the lead's "next follow-up" in step: next pending one, or none (so it stops showing as overdue).
    $next = $wpdb->get_var($wpdb->prepare('SELECT MIN(due_at) FROM ' . mycrms_table('followups') . " WHERE lead_id=%d AND status='pending' AND title NOT LIKE 'Site visit%%'", (int) $f->lead_id));
    $wpdb->update(mycrms_table('leads'), ['next_followup_at'=>$next ?: null], ['id'=>(int) $f->lead_id]);
    mycrms_log_activity((int) $f->lead_id, 'followup', 'Follow-up completed: ' . $f->title);
    mycrms_back('follow-ups', 'Follow-up marked done.');
});
add_action('admin_post_mycrms_visit_done', function () {
    mycrms_check_nonce('mycrms_visit_done');
    $lead = mycrms_get_lead((int) ($_POST['lead_id'] ?? 0));
    if (!$lead || !mycrms_can_edit_lead($lead)) { wp_die('Cannot edit that lead.'); }
    $err = mycrms_apply_stage($lead, 'site_visit_done', '', null, null);
    mycrms_back('site-visits', $err ?: 'Site visit marked done.', (bool) $err);
});

/* ---------------- Handlers: property / project ---------------- */
add_action('admin_post_mycrms_save_property', function () {
    mycrms_check_nonce('mycrms_save_property');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager can edit properties.'); }
    global $wpdb; $id = (int) ($_POST['property_id'] ?? 0);
    $title = mycrms_request_text($_POST, 'title');
    if ($title === '') { mycrms_back('properties/new', 'Property title is required.', true); }
    $project_id = (int) ($_POST['project_id'] ?? 0);
    if ($project_id && !$wpdb->get_var($wpdb->prepare('SELECT id FROM ' . mycrms_table('projects') . ' WHERE id=%d', $project_id))) {
        mycrms_back('properties/new', 'Select a valid project.', true);
    }
    $photo_urls = [];
    foreach (preg_split('/\R/', mycrms_request_textarea($_POST, 'photos')) as $photo) {
        $photo = esc_url_raw(trim($photo), ['http','https']);
        if ($photo !== '') { $photo_urls[] = $photo; }
    }
    $project_name = mycrms_request_text($_POST, 'project_name');
    if ($project_id && $project_name === '') {
        $project_name = (string) $wpdb->get_var($wpdb->prepare('SELECT name FROM ' . mycrms_table('projects') . ' WHERE id=%d', $project_id));
    }
    $data = ['title'=>$title,'listing_type'=>mycrms_request_key($_POST, 'listing_type', 'sale') === 'rent' ? 'rent' : 'sale',
        'property_type'=>mycrms_request_key($_POST, 'property_type', ''),'bhk'=>mycrms_request_text($_POST, 'bhk'),
        'price'=>max(0, (float) ($_POST['price'] ?? 0)),'city'=>mycrms_request_text($_POST, 'city'),
        'location'=>mycrms_request_text($_POST, 'location'),'project_name'=>$project_name,
        'project_id'=>$project_id,'unit_no'=>mycrms_request_text($_POST, 'unit_no'),
        'floor'=>mycrms_request_text($_POST, 'floor'),'area_sqft'=>max(0, (float) ($_POST['area_sqft'] ?? 0)),
        'photos'=>implode("\n", array_slice($photo_urls, 0, 20)),
        'status'=>in_array(mycrms_request_key($_POST, 'status', 'available'), ['available','sold','rented'], true) ? mycrms_request_key($_POST, 'status') : 'available',
        'description'=>mycrms_request_textarea($_POST, 'description'),'updated_at'=>mycrms_now()];
    if ($id) { $wpdb->update(mycrms_table('properties'), $data, ['id'=>$id]); }
    else { $data['created_by'] = get_current_user_id(); $data['created_at'] = mycrms_now(); $wpdb->insert(mycrms_table('properties'), $data); $id = (int) $wpdb->insert_id; }
    mycrms_update_media_from_post('property',$id);
    $media_messages = mycrms_save_media_uploads('property',$id,'images','gallery',$title);
    mycrms_audit($id ? 'property_updated' : 'property_created', 'property', $id);
    mycrms_notice_redirect('properties', 'Property saved.' . ($media_messages ? ' Image warnings: ' . implode(' ', $media_messages) : ''), (bool) $media_messages);
});
add_action('admin_post_mycrms_delete_property', function () {
    mycrms_check_nonce('mycrms_delete_property');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager.'); }
    global $wpdb; $pid = (int) ($_POST['property_id'] ?? 0); mycrms_audit('property_deleted', 'property', $pid); foreach (mycrms_media_items('property',$pid) as $item) {
        if ($item->attachment_id) { wp_delete_attachment((int) $item->attachment_id,true); }
    }
    $wpdb->delete(mycrms_table('media'),['entity_type'=>'property','entity_id'=>$pid]);
    $wpdb->delete(mycrms_table('properties'), ['id'=>$pid]);
    mycrms_notice_redirect('properties', 'Property deleted.');
});
add_action('admin_post_mycrms_save_project', function () {
    mycrms_check_nonce('mycrms_save_project');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager can edit projects.'); }
    global $wpdb; $id = (int) ($_POST['project_id'] ?? 0);
    $name = mycrms_request_text($_POST, 'name');
    if ($name === '') { mycrms_back('projects/new', 'Project name is required.', true); }
    $data = ['name'=>$name,'developer_name'=>mycrms_request_text($_POST, 'developer_name'),
        'city'=>mycrms_request_text($_POST, 'city'),
        'location'=>mycrms_request_text($_POST, 'location'),
        'possession_date'=>mycrms_request_text($_POST, 'possession_date'),
        'status'=>in_array(mycrms_request_key($_POST, 'status', 'active'), ['active','upcoming','sold_out','completed'], true) ? mycrms_request_key($_POST, 'status') : 'active',
        'description'=>mycrms_request_textarea($_POST, 'description'),'updated_at'=>mycrms_now()];
    if ($id) { $wpdb->update(mycrms_table('projects'), $data, ['id'=>$id]); }
    else { $data['created_at'] = mycrms_now(); $wpdb->insert(mycrms_table('projects'), $data); $id = (int) $wpdb->insert_id; }
    mycrms_update_media_from_post('project',$id);
    $media_messages = mycrms_save_media_uploads('project',$id,'images','gallery',$name);
    if (!empty($_FILES['developer_logo']['name'])) {
        $_FILES['images'] = $_FILES['developer_logo'];
        $media_messages = array_merge($media_messages,
            mycrms_save_media_uploads('project',$id,'images','developer_logo',$data['developer_name']));
    }
    mycrms_audit($id ? 'project_updated' : 'project_created', 'project', $id);
    mycrms_notice_redirect('projects', 'Project saved.' . ($media_messages ? ' Image warnings: ' . implode(' ', $media_messages) : ''), (bool) $media_messages);
});
add_action('admin_post_mycrms_delete_project', function () {
    mycrms_check_nonce('mycrms_delete_project');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager.'); }
    global $wpdb; $id = (int) ($_POST['project_id'] ?? 0);
    $wpdb->update(mycrms_table('properties'), ['project_id'=>0], ['project_id'=>$id]);
    $wpdb->delete(mycrms_table('projects'), ['id'=>$id]);
    mycrms_notice_redirect('projects', 'Project deleted.');
});
function mycrms_read_csv(string $field): array {
    if (empty($_FILES[$field]['tmp_name']) || !is_uploaded_file($_FILES[$field]['tmp_name'])) { return []; }
    if (!empty($_FILES[$field]['error']) || (int) ($_FILES[$field]['size'] ?? 0) > 5 * MB_IN_BYTES) { return []; }
    $name = sanitize_file_name($_FILES[$field]['name'] ?? '');
    if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'csv') { return []; }
    $check = wp_check_filetype_and_ext($_FILES[$field]['tmp_name'], $name,
        ['csv'=>'text/csv']);
    // Some hosts report CSV as text/plain; extension + parsed header are still enforced below.
    if (empty($check['ext'])) { return []; }
    $fh = fopen($_FILES[$field]['tmp_name'], 'r'); if (!$fh) { return []; }
    $header = fgetcsv($fh); if (!$header) { fclose($fh); return []; }
    $header = array_map(fn($h) => sanitize_key(trim((string) $h)), $header);
    if (!in_array('name', $header, true) && !in_array('title', $header, true)) { fclose($fh); return []; }
    $rows = [];
    while (($line = fgetcsv($fh)) !== false) {
        if (count($rows) >= 5000) { break; }
        if (count(array_filter($line, fn($c) => trim((string) $c) !== '')) === 0) { continue; }
        $row = [];
        foreach ($header as $i => $key) { $row[$key] = substr(trim((string) ($line[$i] ?? '')), 0, 1000); }
        $rows[] = $row;
    }
    fclose($fh); return $rows;
}
add_action('admin_post_mycrms_import_properties', function () {
    mycrms_check_nonce('mycrms_import_properties');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager.'); }
    global $wpdb; $rows = mycrms_read_csv('csv');
    if (!$rows) { mycrms_notice_redirect('properties', 'The CSV file is invalid or empty.', true); }
    $done = 0; $skipped = 0;
    foreach ($rows as $r) {
        if (empty($r['title'])) { $skipped++; continue; }
        $wpdb->insert(mycrms_table('properties'), ['title'=>sanitize_text_field($r['title']),
            'listing_type'=>sanitize_key($r['listing_type'] ?? 'sale') === 'rent' ? 'rent' : 'sale',
            'property_type'=>sanitize_key($r['property_type'] ?? ''),'bhk'=>sanitize_text_field($r['bhk'] ?? ''),
            'price'=>(float) preg_replace('/[^\d.]/', '', $r['price'] ?? '0'),
            'city'=>sanitize_text_field($r['city'] ?? ''),'location'=>sanitize_text_field($r['location'] ?? ''),
            'project_name'=>sanitize_text_field($r['project_name'] ?? ''),
            'status'=>in_array(sanitize_key($r['status'] ?? 'available'), ['available','sold','rented'], true) ? sanitize_key($r['status']) : 'available',
            'description'=>sanitize_textarea_field($r['description'] ?? ''),
            'created_by'=>get_current_user_id(),'created_at'=>mycrms_now(),'updated_at'=>mycrms_now()]);
        $done++;
    }
    mycrms_audit('properties_imported', 'property', 0, $done . ' imported, ' . $skipped . ' skipped');
    mycrms_notice_redirect('properties', $done . ' properties imported, ' . $skipped . ' skipped.');
});
add_action('admin_post_mycrms_import_leads', function () {
    mycrms_check_nonce('mycrms_import_leads');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager can import.'); }
    global $wpdb; $rows = mycrms_read_csv('csv');
    if (!$rows) { mycrms_notice_redirect('import', 'The CSV file is invalid or empty.', true); }
    $assign_to = (int) ($_POST['assign_to'] ?? 0);
    if ($assign_to > 0 && !mycrms_is_assignable($assign_to)) { mycrms_notice_redirect('import', 'Select an active assignable user.', true); }
    $done = 0; $skipped = 0;
    foreach ($rows as $r) {
        $name = sanitize_text_field($r['name'] ?? ''); $phone = sanitize_text_field($r['phone'] ?? '');
        $digits = preg_replace('/\D+/', '', $phone);
        if ($name === '' || strlen($digits) < 7 || strlen($digits) > 15 || mycrms_find_duplicate($phone)) { $skipped++; continue; }
        $source = sanitize_key($r['source'] ?? 'import');
        if (!isset(mycrms_sources()[$source])) { $source = 'import'; }
        $phone = substr($phone, 0, 32);
        $ins = $wpdb->insert(mycrms_table('leads'), ['name'=>$name,'phone'=>$phone,'whatsapp'=>$phone,
            'email'=>sanitize_email($r['email'] ?? ''),'city'=>sanitize_text_field($r['city'] ?? ''),
            'source'=>$source,'product_interest'=>sanitize_text_field($r['product_interest'] ?? ''),
            'stage'=>$assign_to ? 'assigned' : 'new','assigned_to'=>$assign_to,
            'team_id'=>$assign_to ? mycrms_team_id($assign_to) : 0,
            'whatsapp_opt_in'=>isset($r['whatsapp_opt_in']) && in_array(strtolower(trim($r['whatsapp_opt_in'])), ['1','yes','true'], true) ? 1 : 0,
            'whatsapp_consent_status'=>!isset($r['whatsapp_opt_in']) || trim($r['whatsapp_opt_in']) === '' ? 'unknown'
                : (in_array(strtolower(trim($r['whatsapp_opt_in'])), ['1','yes','true'], true) ? 'opted_in' : 'opted_out'),
            'whatsapp_consent_source'=>isset($r['whatsapp_opt_in']) && trim($r['whatsapp_opt_in']) !== '' ? 'csv_import' : '',
            'whatsapp_consent_at'=>isset($r['whatsapp_opt_in']) && trim($r['whatsapp_opt_in']) !== '' ? mycrms_now() : null,
            'created_by'=>get_current_user_id(),'created_at'=>mycrms_now(),'updated_at'=>mycrms_now(),
            'last_activity_at'=>mycrms_now()]);
        $new_id = (int) $wpdb->insert_id;
        if ($ins === false || $new_id <= 0) { $skipped++; continue; }
        mycrms_log_activity($new_id, 'create', 'Lead imported via CSV');
        do_action('mycrms_event', 'lead_created', $new_id, ['event_key'=>'lead_created_' . $new_id]);
        if ($assign_to > 0) { do_action('mycrms_event', 'lead_assigned', $new_id, ['event_key'=>'lead_assigned_' . $new_id . '_' . $assign_to]); }
        $done++;
    }
    if ($assign_to > 0 && $done > 0) { mycrms_notify_assigned($assign_to, 0, $done); }
    mycrms_audit('leads_imported', 'lead', 0, $done . ' imported, ' . $skipped . ' skipped');
    mycrms_notice_redirect('leads', mycrms_plural($done, 'lead') . ' imported, ' . $skipped . ' skipped (duplicate/invalid).');
});

/* ---------------- Handlers: team / settings ---------------- */
add_action('admin_post_mycrms_add_user', function () {
    mycrms_check_nonce('mycrms_add_user');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager can add users.'); }
    $name = mycrms_request_text($_POST, 'name');
    $email = mycrms_request_email($_POST, 'email');
    $role = mycrms_request_key($_POST, 'role', 'crm_sales');
    $valid_roles = array_map(fn($r) => $r[0], mycrms_role_levels());
    if ($name === '' || !is_email($email) || !in_array($role, $valid_roles, true)) {
        mycrms_notice_redirect('team', 'Name, a valid email address, and a role are required.', true);
    }
    $role_level = array_search($role, array_map(fn($r) => $r[0], mycrms_role_levels()), true);
    if (mycrms_level() === 2 && ($role_level === false || $role_level < 3)) {
        mycrms_notice_redirect('team', 'Managers can add Team Leaders, Sales Executives, and Channel Partners only.', true);
    }
    $team_id = (int) ($_POST['team_id'] ?? 0);
    if ($team_id > 0 && !in_array($team_id, array_map(fn($t) => (int) $t->id, mycrms_teams()), true)) {
        mycrms_notice_redirect('team', 'Select a valid team.', true);
    }
    if (email_exists($email) || username_exists($email)) { mycrms_notice_redirect('team', 'This email address is already registered.', true); }
    $password = (string) wp_unslash($_POST['password'] ?? '');
    $generated = $password === '';
    if ($generated) { $password = wp_generate_password(16, true); }
    elseif (strlen($password) < 10) { mycrms_notice_redirect('team', 'Password must be at least 10 characters, or leave it blank to auto-generate.', true); }
    $uid = wp_insert_user(['user_login'=>$email,'user_email'=>$email,'display_name'=>$name,
        'first_name'=>$name,'user_pass'=>$password,'role'=>$role]);
    if (is_wp_error($uid)) { mycrms_notice_redirect('team', $uid->get_error_message(), true); }
    update_user_meta($uid, 'mycrm_team_id', $team_id);
    update_user_meta($uid, 'mycrm_phone', mycrms_request_text($_POST, 'phone'));
    update_user_meta($uid, 'mycrm_designation', mycrms_sanitize_designation($role, mycrms_request_key($_POST, 'designation', '')));
    update_user_meta($uid, 'mycrm_active', '1');
    if ($generated) {
        wp_mail($email, 'Your ' . mycrms_app_name() . ' login', "Hi $name,\n\nYour CRM account is ready.\nLogin: " . mycrms_url('login')
            . "\nEmail: $email\nTemporary password: $password\n\nPlease change your password after logging in.");
    }
    mycrms_audit('user_added', 'user', (int) $uid, 'Role: ' . $role);
    mycrms_notice_redirect('team', 'User added: ' . $name . ' (' . mycrms_role_label($uid) . ')' . ($generated ? ' — the password has been emailed.' : '.'));
});
add_action('admin_post_mycrms_edit_user', function () {
    mycrms_check_nonce('mycrms_edit_user');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager.'); }
    $uid = (int) ($_POST['user_id'] ?? 0); $user = get_userdata($uid);
    if (!$user || !mycrms_can_manage_user($uid)) { mycrms_notice_redirect('team', 'You cannot manage that user.', true); }
    $role = mycrms_request_key($_POST, 'role', '');
    $valid_roles = array_map(fn($r) => $r[0], mycrms_role_levels());
    if (!in_array($role, $valid_roles, true)) { mycrms_notice_redirect('team', 'Invalid role.', true); }
    $role_level = array_search($role, array_map(fn($r) => $r[0], mycrms_role_levels()), true);
    if (mycrms_level() === 2 && ($role_level === false || $role_level < 3)) {
        mycrms_notice_redirect('team', 'Managers can assign Levels 3–5 only.', true);
    }
    $team_id = (int) ($_POST['team_id'] ?? 0);
    if ($team_id > 0 && !in_array($team_id, array_map(fn($t) => (int) $t->id, mycrms_teams()), true)) {
        mycrms_notice_redirect('team', 'Select a valid team.', true);
    }
    $user->set_role($role);
    update_user_meta($uid, 'mycrm_team_id', $team_id);
    update_user_meta($uid, 'mycrm_designation', mycrms_sanitize_designation($role, mycrms_request_key($_POST, 'designation', '')));
    if (!empty($_POST['remove_avatar'])) {
        delete_user_meta($uid,'mycrm_avatar_id'); delete_user_meta($uid,'mycrm_avatar_url');
    } elseif (!empty($_FILES['avatar']['name'])) {
        $avatar = mycrms_upload_image_field('avatar',2 * MB_IN_BYTES);
        if (!$avatar['ok']) { mycrms_notice_redirect('team','Avatar upload failed: ' . $avatar['message'],true); }
        update_user_meta($uid,'mycrm_avatar_id',$avatar['attachment_id']);
        update_user_meta($uid,'mycrm_avatar_url',$avatar['url']);
    }
    mycrms_audit('user_updated', 'user', $uid, 'Role: ' . $role . ', team: ' . $team_id);
    mycrms_notice_redirect('team', 'User updated: ' . $user->display_name);
});
add_action('init', function () {
    if (is_user_logged_in() && !current_user_can('manage_options') && get_user_meta(get_current_user_id(), 'mycrm_active', true) === '0') { wp_logout(); }
}, 1);
add_filter('xmlrpc_enabled', '__return_false');
add_action('admin_post_mycrms_toggle_user', function () {
    mycrms_check_nonce('mycrms_toggle_user');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager.'); }
    $uid = (int) ($_POST['user_id'] ?? 0);
    if (!mycrms_can_manage_user($uid)) { mycrms_notice_redirect('team', 'You cannot manage that user.', true); }
    $active = get_user_meta($uid, 'mycrm_active', true) !== '0';
    update_user_meta($uid, 'mycrm_active', $active ? '0' : '1');
    if ($active) { // being deactivated: kill web sessions and phone tokens now
        global $wpdb;
        if (class_exists('WP_Session_Tokens')) { WP_Session_Tokens::get_instance($uid)->destroy_all(); }
        $wpdb->update(mycrms_table('devices'), ['status'=>'revoked','token_hash'=>'','pairing_code_hash'=>'','updated_at'=>mycrms_now()], ['user_id'=>$uid]);
    }
    mycrms_audit($active ? 'user_deactivated' : 'user_activated', 'user', $uid);
    mycrms_notice_redirect('team', mycrms_user_name($uid) . ($active ? ' deactivated. Login is disabled and history is preserved.' : ' activated.'));
});
add_action('admin_post_mycrms_reset_password', function () {
    mycrms_check_nonce('mycrms_reset_password');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager.'); }
    $user = get_userdata((int) ($_POST['user_id'] ?? 0));
    if (!$user || !mycrms_can_manage_user((int) $user->ID)) { mycrms_notice_redirect('team', 'You cannot manage that user.', true); }
    $key = get_password_reset_key($user);
    if (is_wp_error($key)) { mycrms_notice_redirect('team', $key->get_error_message(), true); }
    $link = network_site_url('wp-login.php?action=rp&key=' . $key . '&login=' . rawurlencode($user->user_login), 'login');
    mycrms_audit('password_reset_sent', 'user', (int) $user->ID);
    wp_mail($user->user_email, mycrms_app_name() . ' password reset', "Hi {$user->display_name},\n\nPassword reset link:\n$link\n\nCRM login: " . mycrms_url('login'));
    mycrms_notice_redirect('team', 'Password reset link emailed to: ' . $user->user_email);
});
add_action('admin_post_mycrms_add_team', function () {
    mycrms_check_nonce('mycrms_add_team');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager.'); }
    global $wpdb; $name = mycrms_request_text($_POST, 'name');
    if ($name === '') { mycrms_notice_redirect('team', 'Team name is required.', true); }
    $wpdb->insert(mycrms_table('teams'), ['name'=>$name,'created_at'=>mycrms_now()]);
    mycrms_audit('team_created', 'team', (int) $wpdb->insert_id, $name);
    mycrms_notice_redirect('team', 'Team created: ' . $name);
});
add_action('admin_post_mycrms_save_settings', function () {
    if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        mycrms_notice_redirect('settings', 'The upload is too large for this server (limit ' . size_format(wp_max_upload_size()) . '). Nothing was saved.', true);
    }
    mycrms_check_nonce('mycrms_save_settings');
    if (mycrms_level() !== 1) { wp_die('Settings are available to the Owner only.'); }
    $s = mycrms_settings();
    $biz = mycrms_request_key($_POST, 'business_type', 'both');
    $s['business_type'] = in_array($biz, ['broker','developer','both'], true) ? $biz : 'both';
    $app_name = substr(mycrms_request_text($_POST, 'app_name', 'MyCRM'), 0, 60);
    $s['app_name'] = $app_name !== '' ? $app_name : 'MyCRM';
    foreach (['whatsapp_template','whatsapp_welcome_template','whatsapp_followup_template',
        'whatsapp_site_visit_template','whatsapp_property_template'] as $key) {
        $tpl = substr(sanitize_textarea_field(wp_unslash($_POST[$key] ?? '')), 0, 1000);
        if ($tpl !== '') { $s[$key] = $tpl; } // a blank template would send empty WhatsApp messages: keep the old one
    }
    $s['landing_enabled'] = !empty($_POST['landing_enabled']) ? '1' : '0';
    $s['landing_show_app'] = !empty($_POST['landing_show_app']) ? '1' : '0';
    $s['landing_noindex'] = !empty($_POST['landing_noindex']) ? '1' : '0';
    $hl = substr(mycrms_request_text($_POST, 'landing_headline'), 0, 120); if ($hl !== '') { $s['landing_headline'] = $hl; }
    $tg = substr(mycrms_request_text($_POST, 'landing_tagline'), 0, 220); if ($tg !== '') { $s['landing_tagline'] = $tg; }
    $s['landing_whatsapp'] = substr(preg_replace('/\D+/', '', mycrms_request_text($_POST, 'landing_whatsapp')), 0, 15);
    $le = mycrms_request_email($_POST, 'landing_email'); $s['landing_email'] = is_email($le) ? $le : '';
    if (isset($_POST['webhook_allowlist'])) {
        $hosts = array_filter(array_map(fn($h) => preg_replace('/[^a-z0-9.\-]/', '', strtolower(trim($h))), explode(',', (string) wp_unslash($_POST['webhook_allowlist']))));
        update_option('mycrm_webhook_allowlist', implode(',', array_slice(array_unique($hosts), 0, 20)), false);
    }
    $s['whatsapp_business_number'] = substr(mycrms_request_text($_POST, 'whatsapp_business_number'), 0, 32);
    $s['whatsapp_phone_number_id'] = preg_replace('/\D+/', '', mycrms_request_text($_POST, 'whatsapp_phone_number_id'));
    $s['whatsapp_business_account_id'] = preg_replace('/\D+/', '', mycrms_request_text($_POST, 'whatsapp_business_account_id'));
    $s['whatsapp_template_name'] = mycrms_request_key($_POST, 'whatsapp_template_name', 'hello_world') ?: 'hello_world';
    $s['whatsapp_template_language'] = preg_replace('/[^A-Za-z_]/', '', mycrms_request_text($_POST, 'whatsapp_template_language', 'en_US')) ?: 'en_US';
    if (!empty($_POST['clear_whatsapp_secrets'])) {
        $s['whatsapp_access_token'] = ''; $s['whatsapp_app_secret'] = ''; $s['whatsapp_verify_token'] = '';
        $s['whatsapp_connection_status'] = 'not_connected'; $s['whatsapp_display_number'] = '';
    }
    foreach (['whatsapp_access_token','whatsapp_app_secret','whatsapp_verify_token'] as $key) {
        $value = trim((string) wp_unslash($_POST[$key] ?? ''));
        if ($value !== '') { $s[$key] = $value; }
    }
    if ($s['whatsapp_phone_number_id'] === '' || mycrms_whatsapp_token() === '') {
        // Token may have just been submitted; evaluate after saving below as well.
        $submitted_token = trim((string) wp_unslash($_POST['whatsapp_access_token'] ?? ''));
        if ($s['whatsapp_phone_number_id'] === '' || ($submitted_token === '' && empty($s['whatsapp_access_token']))) {
            $s['whatsapp_connection_status'] = 'not_connected';
        }
    }
    $rpath = trim(mycrms_request_text($_POST, 'recording_path', '/storage/emulated/0/Recordings/Call'));
    $s['recording_path'] = preg_match('#^/[A-Za-z0-9 _./()\-]{1,198}$#', $rpath) && !str_contains($rpath, '..') ? $rpath : '/storage/emulated/0/Recordings/Call';
    $apk = esc_url_raw(trim(mycrms_request_text($_POST, 'apk_url')));
    $s['apk_url'] = str_starts_with($apk, 'https://') ? $apk : '';
    $apk_error = '';
    if (!empty($_POST['remove_apk'])) { mycrms_apk_remove(); $s['apk_meta'] = []; mycrms_audit('apk_removed', 'settings', 0); }
    if (!empty($_FILES['apk_file']['name']) && (int) ($_FILES['apk_file']['error'] ?? 4) !== UPLOAD_ERR_NO_FILE) {
        $res = mycrms_apk_store($_FILES['apk_file']);
        if (is_wp_error($res)) { $apk_error = $res->get_error_message(); } // keep saving the other fields, report after
        else { $s['apk_meta'] = $res; mycrms_audit('apk_uploaded', 'settings', 0, $res['sha256']); }
    }
    $s['daily_report_email'] = !empty($_POST['daily_report_email']) ? '1' : '0';
    $manifest_url = esc_url_raw(mycrms_request_text($_POST, 'update_manifest_url'));
    $s['update_manifest_url'] = str_starts_with($manifest_url, 'https://') ? $manifest_url : '';
    $s['update_public_key'] = substr(sanitize_textarea_field(wp_unslash($_POST['update_public_key'] ?? '')), 0, 4000);
    $repo = mycrms_request_text($_POST, 'github_repo', 'DevlopersField/mycro');
    $s['github_repo'] = preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repo) ? $repo : 'DevlopersField/mycro';
    if (!empty($_POST['clear_github_token'])) { $s['github_token'] = ''; }
    $github_token = trim((string) wp_unslash($_POST['github_token'] ?? ''));
    if ($github_token !== '') { $s['github_token'] = substr($github_token, 0, 500); }
    delete_transient('mycrms_update_manifest');
    delete_transient('mycrms_github_release');
    $s['delete_data_on_uninstall'] = !empty($_POST['delete_data_on_uninstall']) ? '1' : '0';
    update_option('mycrm_settings', $s, false);
    if (!empty($_POST['remove_company_logo'])) {
        delete_option('mycrm_company_logo_id'); delete_option('mycrm_company_logo_url');
    } elseif (!empty($_FILES['company_logo']['name'])) {
        $logo = mycrms_upload_image_field('company_logo',2 * MB_IN_BYTES);
        if ($logo['ok']) {
            update_option('mycrm_company_logo_id',$logo['attachment_id']);
            update_option('mycrm_company_logo_url',$logo['url']);
        } else {
            mycrms_notice_redirect('settings','Logo upload failed: ' . $logo['message'],true);
        }
    }
    mycrms_audit('settings_updated', 'settings', 0, 'Business type: ' . $s['business_type']);
    if ($apk_error !== '') { mycrms_notice_redirect('settings', 'Other settings were saved, but the APK upload failed: ' . $apk_error, true); }
    mycrms_notice_redirect('settings', 'Settings saved.');
});
add_action('admin_post_mycrms_apk_from_github', function () {
    mycrms_check_nonce('mycrms_apk_from_github');
    if (mycrms_level() !== 1) { wp_die('Settings are available to the Owner only.'); }
    @set_time_limit(180);
    try {
        $repo = trim((string) (mycrms_settings()['github_repo'] ?? 'DevlopersField/mycro'));
        $res = wp_remote_get('https://api.github.com/repos/' . $repo . '/releases?per_page=15', ['timeout'=>8,'headers'=>mycrms_github_headers()]);
        if (is_wp_error($res) || (int) wp_remote_retrieve_response_code($res) !== 200) { mycrms_notice_redirect('settings', 'Could not reach GitHub releases. Try again in a minute.', true); }
        $url = ''; $tag = '';
        foreach ((array) json_decode((string) wp_remote_retrieve_body($res), true) as $rel) {
            if (!empty($rel['draft'])) { continue; }
            foreach ((array) ($rel['assets'] ?? []) as $a) {
                $priv = (defined('MYCRM_GITHUB_TOKEN') ? (string) MYCRM_GITHUB_TOKEN : trim((string) (mycrms_settings()['github_token'] ?? ''))) !== '';
                $cand = $priv ? (string) ($a['url'] ?? '') : (string) ($a['browser_download_url'] ?? '');
                if (($a['name'] ?? '') === 'mycrm-call-app.apk' && (str_starts_with($cand, 'https://github.com/') || str_starts_with($cand, 'https://api.github.com/'))) { $url = $cand; $tag = (string) ($rel['tag_name'] ?? ''); break 2; }
            }
        }
        if ($url === '') { mycrms_notice_redirect('settings', 'No release has a mycrm-call-app.apk file yet. Push a tag like app-v1.0.0 so GitHub builds and attaches it.', true); }
        if (!function_exists('wp_tempnam')) { require_once ABSPATH . 'wp-admin/includes/file.php'; }
        $tmp = wp_tempnam('mycrm-apk');
        $dl = wp_safe_remote_get($url, ['timeout'=>100,'stream'=>true,'filename'=>$tmp,'redirection'=>5,'limit_response_size'=>150 * MB_IN_BYTES,'headers'=>str_starts_with($url, 'https://api.github.com/') ? mycrms_github_headers('application/octet-stream') : ['User-Agent'=>'MyCRM-Updater']]);
        if (is_wp_error($dl) || (int) wp_remote_retrieve_response_code($dl) !== 200) { @unlink($tmp); mycrms_notice_redirect('settings', 'APK download from GitHub failed.', true); }
        $stored = mycrms_apk_store(['name'=>'mycrm-call-app.apk','tmp_name'=>$tmp,'size'=>(int) filesize($tmp),'error'=>0], true);
        if (is_wp_error($stored)) { @unlink($tmp); mycrms_notice_redirect('settings', $stored->get_error_message(), true); }
        $stored['source'] = $tag;
        $st = mycrms_settings(); $st['apk_meta'] = $stored; update_option('mycrm_settings', $st, false);
        mycrms_audit('apk_fetched_from_github', 'settings', 0, $tag . ' ' . $stored['sha256']);
        mycrms_notice_redirect('settings', 'APK ' . $tag . ' is now on this server. Team members can download it from Mobile App.');
    } catch (Throwable $e) { mycrms_notice_redirect('settings', 'APK fetch failed safely.', true); }
});
add_action('admin_post_mycrms_regen_webhook', function () {
    mycrms_check_nonce('mycrms_regen_webhook');
    if (mycrms_level() !== 1) { wp_die('Settings are available to the Owner only.'); }
    $s = mycrms_settings(); $s['webhook_key'] = wp_generate_password(32, false);
    update_option('mycrm_settings', $s, false);
    set_transient('mycrms_wk_show_' . get_current_user_id(), $s['webhook_key'], 5 * MINUTE_IN_SECONDS);
    mycrms_audit('webhook_key_rotated', 'settings');
    mycrms_notice_redirect('settings', 'A new webhook key has been generated. Update it in your portals.');
});



/* ---------------- Handlers: profile / targets / exports ---------------- */
add_action('admin_post_mycrms_save_profile', function () {
    mycrms_check_nonce('mycrms_save_profile');
    $user = wp_get_current_user(); // Never accept a user ID from the request.
    $name = substr(mycrms_request_text($_POST, 'display_name'), 0, 190);
    $email = mycrms_request_email($_POST, 'email');
    if ($name === '' || !is_email($email)) { mycrms_notice_redirect('profile', 'Enter a valid name and email address.', true); }
    if (!empty($_POST['remove_avatar'])) {
        delete_user_meta($user->ID,'mycrm_avatar_id'); delete_user_meta($user->ID,'mycrm_avatar_url');
    } elseif (!empty($_FILES['avatar']['name'])) {
        $avatar = mycrms_upload_image_field('avatar',2 * MB_IN_BYTES);
        if (!$avatar['ok']) { mycrms_notice_redirect('profile','Avatar upload failed: ' . $avatar['message'],true); }
        update_user_meta($user->ID,'mycrm_avatar_id',$avatar['attachment_id']);
        update_user_meta($user->ID,'mycrm_avatar_url',$avatar['url']);
    }
    wp_update_user(['ID'=>$user->ID,'display_name'=>$name,'first_name'=>$name]);
    update_user_meta($user->ID, 'mycrm_phone', substr(mycrms_request_text($_POST, 'phone'), 0, 32));
    foreach (['daily_summary','followup_reminder','new_lead'] as $key) {
        update_user_meta($user->ID, 'mycrm_notify_' . $key, !empty($_POST['notify_' . $key]) ? '1' : '0');
    }
    $message = 'Profile saved.';
    if (strtolower($email) !== strtolower($user->user_email)) {
        if (email_exists($email)) { mycrms_notice_redirect('profile', 'That email address is already in use.', true); }
        $token = wp_generate_password(32, false);
        update_user_meta($user->ID, 'mycrm_pending_email', [
            'email'=>$email,'hash'=>hash('sha256', $token),'expires'=>time() + DAY_IN_SECONDS]);
        wp_mail($email, 'Confirm your ' . mycrms_app_name() . ' email change',
            "Hi $name,\n\nConfirm this email address for MyCRM:\n"
            . mycrms_url('profile', ['confirm_email'=>$token]) . "\n\nThis link expires in 24 hours.");
        $message = 'Profile saved. Check the new email address to confirm the change.';
    }
    mycrms_audit('profile_updated', 'user', (int) $user->ID);
    mycrms_notice_redirect('profile', $message);
});
add_action('admin_post_mycrms_save_notifications', function () {
    mycrms_check_nonce('mycrms_save_notifications');
    $user = wp_get_current_user();
    foreach (['daily_summary','followup_reminder','new_lead'] as $key) {
        update_user_meta($user->ID, 'mycrm_notify_' . $key, !empty($_POST['notify_' . $key]) ? '1' : '0');
    }
    mycrms_audit('notification_preferences_updated', 'user', (int) $user->ID);
    mycrms_notice_redirect('profile', 'Notification preferences saved.');
});
add_action('admin_post_mycrms_change_password', function () {
    mycrms_check_nonce('mycrms_change_password');
    $user = wp_get_current_user();
    $current = (string) wp_unslash($_POST['current_password'] ?? '');
    $new = (string) wp_unslash($_POST['new_password'] ?? '');
    $confirm = (string) wp_unslash($_POST['confirm_password'] ?? '');
    if (!wp_check_password($current, $user->user_pass, $user->ID)) {
        mycrms_notice_redirect('profile', 'Current password is incorrect.', true);
    }
    if (strlen($new) < 10) { mycrms_notice_redirect('profile', 'New password must be at least 10 characters.', true); }
    if (!hash_equals($new, $confirm)) { mycrms_notice_redirect('profile', 'New passwords do not match.', true); }
    wp_set_password($new, $user->ID);
    wp_destroy_other_sessions();
    wp_set_current_user($user->ID);
    wp_set_auth_cookie($user->ID, false, is_ssl());
    mycrms_audit('password_changed', 'user', (int) $user->ID);
    mycrms_notice_redirect('profile', 'Password changed. Other sessions have been signed out.');
});
add_action('admin_post_mycrms_save_targets', function () {
    mycrms_check_nonce('mycrms_save_targets');
    if (mycrms_level() > 3) { wp_die('Targets are managed by Owner, Manager, or Team Leader.'); }
    global $wpdb;
    [$month] = mycrms_month_range(mycrms_request_text($_POST, 'month', current_time('Y-m')));
    $save = function (int $uid, int $team_id, array $values) use ($wpdb, $month): void {
        $data = ['user_id'=>$uid,'team_id'=>$team_id,'period_month'=>$month,
            'calls_target'=>max(0, (int) ($values['calls'] ?? 0)),
            'connected_target'=>max(0, (int) ($values['connected'] ?? 0)),
            'site_visits_target'=>max(0, (int) ($values['site_visits'] ?? 0)),
            'bookings_target'=>max(0, (int) ($values['bookings'] ?? 0)),
            'revenue_target'=>max(0, (float) ($values['revenue'] ?? 0)),
            'created_by'=>get_current_user_id(),'updated_at'=>mycrms_now()];
        $existing = mycrms_target_row($uid, $team_id, $month);
        if ($existing) { $wpdb->update(mycrms_table('targets'), $data, ['id'=>$existing->id]); }
        else { $data['created_at'] = mycrms_now(); $wpdb->insert(mycrms_table('targets'), $data); }
    };
    if (!empty($_POST['copy_last_month'])) {
        if (mycrms_level() === 3 && mycrms_team_id() <= 0) { mycrms_notice_redirect('targets', 'You are not on a team.', true); }
        $prev = date('Y-m', strtotime($month . '-01 -1 month'));
        $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mycrms_table('targets') . ' WHERE period_month=%s', $prev));
        foreach ($rows as $row) {
            if (mycrms_level() === 3) {
                $uid = (int) $row->user_id;
                if (($uid && mycrms_team_id($uid) !== mycrms_team_id())
                    || (!$uid && (int) $row->team_id !== mycrms_team_id())) { continue; }
            }
            $save((int) $row->user_id, (int) $row->team_id, [
                'calls'=>$row->calls_target,'connected'=>$row->connected_target,
                'site_visits'=>$row->site_visits_target,'bookings'=>$row->bookings_target,'revenue'=>$row->revenue_target]);
        }
        mycrms_audit('targets_copied', 'target', 0, $prev . ' -> ' . $month);
        mycrms_notice_redirect('targets', 'Last month targets copied.', false, ['month'=>$month]);
    }
    foreach ((array) ($_POST['targets'] ?? []) as $uid => $values) {
        $uid = (int) $uid;
        if (mycrms_user_level($uid) === 0) { continue; }
        if (mycrms_level() === 3 && (mycrms_team_id() <= 0 || mycrms_team_id($uid) !== mycrms_team_id())) { continue; }
        $save($uid, 0, is_array($values) ? $values : []);
    }
    foreach ((array) ($_POST['team_targets'] ?? []) as $team_id => $values) {
        $team_id = (int) $team_id;
        if (mycrms_level() === 3 && $team_id !== mycrms_team_id()) { continue; }
        if (!in_array($team_id, array_map(fn($t) => (int) $t->id, mycrms_teams()), true)) { continue; }
        $save(0, $team_id, is_array($values) ? $values : []);
    }
    mycrms_audit('targets_updated', 'target', 0, 'Month: ' . $month);
    mycrms_notice_redirect('targets', 'Targets saved.', false, ['month'=>$month]);
});
function mycrms_csv_cell($value): string {
    $value = (string) $value;
    return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
}
function mycrms_send_csv(string $filename, array $header, array $rows): void {
    nocache_headers();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . sanitize_file_name($filename) . '"');
    $out = fopen('php://output', 'w');
    fputcsv($out, array_map('mycrms_csv_cell', $header));
    foreach ($rows as $row) { fputcsv($out, array_map('mycrms_csv_cell', $row)); }
    fclose($out); exit;
}
add_action('admin_post_mycrms_export_calls', function () {
    if (!mycrms_can_use() || mycrms_is_caller() || mycrms_level() === 5
        || !wp_verify_nonce(mycrms_request_text($_GET, '_wpnonce'), 'mycrms_export_calls')) {
        wp_die('Export is not permitted.');
    }
    global $wpdb;
    $f = mycrms_call_filters($_GET); [$where, $args] = mycrms_call_where($f);
    $type = mycrms_request_key($_GET, 'export_type', 'list');
    mycrms_audit('calls_exported', 'call', 0, 'Type: ' . $type);
    if ($type === 'summary') {
        $connected = "'" . implode("','", mycrms_connected_dispositions()) . "'";
        $sql = 'SELECT c.user_id, COUNT(*) calls, SUM(c.disposition IN (' . $connected . ')) connected,'
            . ' COUNT(DISTINCT c.lead_id) unique_leads, COALESCE(SUM(c.duration_seconds),0) talk,'
            . ' SUM(c.recording_url<>\'\') recordings, MAX(c.called_at) last_call FROM ' . mycrms_table('calls')
            . ' c JOIN ' . mycrms_table('leads') . " l ON l.id=c.lead_id WHERE $where GROUP BY c.user_id ORDER BY calls DESC";
        $rows = [];
        foreach ($wpdb->get_results($args ? $wpdb->prepare($sql, $args) : $sql) as $r) {
            $rows[] = [mycrms_user_name((int) $r->user_id), mycrms_designation_label((int) $r->user_id),
                $r->calls, $r->connected, $r->calls ? round($r->connected * 100 / $r->calls, 1) : 0,
                $r->unique_leads, round($r->talk / 60, 1), $r->recordings, $r->last_call];
        }
        mycrms_send_csv('mycrm-call-summary.csv',
            ['Caller','Designation','Calls','Connected','Connect %','Unique Leads','Talk Minutes','Recordings','Last Call'], $rows);
    }
    $sql = 'SELECT c.*, l.name lead_name, l.phone FROM ' . mycrms_table('calls') . ' c JOIN '
        . mycrms_table('leads') . " l ON l.id=c.lead_id WHERE $where ORDER BY c.called_at DESC LIMIT 10000";
    $rows = [];
    foreach ($wpdb->get_results($args ? $wpdb->prepare($sql, $args) : $sql) as $c) {
        $rows[] = [$c->called_at,$c->lead_name,$c->phone,mycrms_user_name((int) $c->user_id),
            mycrms_designation_label((int) $c->user_id),mycrms_dispositions()[$c->disposition] ?? $c->disposition,
            $c->direction,round($c->duration_seconds / 60, 1),$c->notes,$c->recording_url];
    }
    mycrms_send_csv('mycrm-calls.csv',
        ['Called At','Lead','Phone','Caller','Designation','Disposition','Direction','Duration Minutes','Notes','Recording URL'], $rows);
});
add_action('admin_post_mycrms_export_reports', function () {
    if (!mycrms_can_use() || mycrms_level() > 4 || mycrms_is_caller()
        || !wp_verify_nonce(mycrms_request_text($_GET, '_wpnonce'), 'mycrms_export_reports')) {
        wp_die('Export is not permitted.');
    }
    global $wpdb;
    $from = mycrms_request_text($_GET, 'from', date('Y-m-01', current_time('timestamp')));
    $to = mycrms_request_text($_GET, 'to', current_time('Y-m-d'));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $from = date('Y-m-01', current_time('timestamp')); }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) || $to < $from) { $to = current_time('Y-m-d'); }
    [$where, $args] = mycrms_scope_where();
    $conds = [$where,'created_at>=%s','created_at<%s'];
    $args[] = $from . ' 00:00:00'; $args[] = date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00';
    $user_filter = (int) ($_GET['user_id'] ?? 0); $team_filter = (int) ($_GET['team_id'] ?? 0);
    $source_filter = mycrms_request_key($_GET, 'source', '');
    if ($user_filter > 0 && mycrms_level() <= 3) { $conds[] = 'assigned_to=%d'; $args[] = $user_filter; }
    if ($team_filter > 0 && mycrms_level() <= 2) { $conds[] = 'team_id=%d'; $args[] = $team_filter; }
    if (isset(mycrms_sources()[$source_filter])) { $conds[] = 'source=%s'; $args[] = $source_filter; }
    $where_sql = implode(' AND ', $conds); $leads = mycrms_table('leads');
    $rows = [];
    foreach ($wpdb->get_results($wpdb->prepare(
        "SELECT stage, source, assigned_to, COUNT(*) c, SUM(stage='booked') booked, COALESCE(SUM(CASE WHEN stage='booked' THEN deal_value END),0) value"
        . " FROM $leads WHERE $where_sql GROUP BY stage, source, assigned_to ORDER BY c DESC", $args)) as $r) {
        $rows[] = [mycrms_stages()[$r->stage] ?? $r->stage, mycrms_sources()[$r->source] ?? $r->source,
            mycrms_user_name((int) $r->assigned_to), mycrms_designation_label((int) $r->assigned_to),
            $r->c, $r->booked, $r->value];
    }
    $month = substr($from, 0, 7);
    $rows[] = []; $rows[] = ['Target Achievement', $month];
    $users = get_users(['role__in'=>['crm_owner','crm_manager','crm_team_leader','crm_sales','administrator']]);
    if (mycrms_level() === 3) { $users = array_filter($users, fn($u) => mycrms_team_id() > 0 && mycrms_team_id($u->ID) === mycrms_team_id()); }
    if (mycrms_level() === 4) { $users = array_filter($users, fn($u) => (int) $u->ID === get_current_user_id()); }
    foreach ($users as $u) {
        $a = mycrms_achievement((int) $u->ID, $month); $t = mycrms_target_row((int) $u->ID, 0, $month);
        $rows[] = [$u->display_name,mycrms_designation_label($u->ID),
            $a['calls'] . '/' . (int) ($t->calls_target ?? 0),
            $a['connected'] . '/' . (int) ($t->connected_target ?? 0),
            $a['site_visits'] . '/' . (int) ($t->site_visits_target ?? 0),
            $a['bookings'] . '/' . (int) ($t->bookings_target ?? 0),
            $a['revenue'] . '/' . (float) ($t->revenue_target ?? 0)];
    }
    mycrms_audit('reports_exported', 'report', 0, $from . ' to ' . $to);
    mycrms_send_csv('mycrm-report.csv',
        ['Stage / User','Source / Designation','Assigned / Calls','Designation / Connected','Leads / Visits','Booked','Value / Revenue'], $rows);
});

/* ---------------- WhatsApp actions ---------------- */
add_action('admin_post_mycrms_whatsapp_click', function () {
    $lead = mycrms_get_lead((int) ($_GET['lead_id'] ?? 0));
    if (!$lead || !mycrms_can_edit_lead($lead)) { wp_die('Cannot access that lead.'); }
    if (!isset($_GET['_wpnonce']) || !wp_verify_nonce(mycrms_request_text($_GET, '_wpnonce'), 'mycrms_whatsapp_click_' . (int) $lead->id)) {
        wp_die('Security check failed.');
    }
    if (!mycrms_can_whatsapp($lead)) {
        mycrms_notice_redirect('leads/' . $lead->id, mycrms_is_opted_out($lead) ? 'This lead has opted out of WhatsApp messages.' : 'WhatsApp consent is unknown for this lead. Confirm opt-in first.', true);
    }
    $type = mycrms_request_key($_GET, 'template', 'welcome');
    if (!isset(mycrms_whatsapp_templates()[$type])) { $type = 'welcome'; }
    $property = null; $property_id = (int) ($_GET['property_id'] ?? 0);
    if ($property_id > 0) {
        global $wpdb;
        $property = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('properties') . ' WHERE id=%d', $property_id));
    }
    mycrms_log_activity((int) $lead->id, 'whatsapp', 'WhatsApp Click-to-Chat opened: ' . mycrms_whatsapp_templates()[$type]['label'],
        $property ? 'Property: ' . $property->title : '');
    mycrms_audit('whatsapp_click_to_chat', 'lead', (int) $lead->id, 'Template: ' . $type);
    wp_redirect(mycrms_whatsapp_direct_link($lead, $type, $property), 302);
    exit;
});
function mycrms_whatsapp_api_request(string $method, string $path, array $body = []): array {
    $token = mycrms_whatsapp_token();
    if ($token === '') { return ['ok'=>false,'message'=>'WhatsApp access token is not configured.']; }
    $args = ['method'=>$method,'timeout'=>20,'headers'=>[
        'Authorization'=>'Bearer ' . $token,'Content-Type'=>'application/json']];
    if ($body) { $args['body'] = wp_json_encode($body); }
    $res = wp_remote_request('https://graph.facebook.com/v21.0/' . ltrim($path, '/'), $args);
    if (is_wp_error($res)) { return ['ok'=>false,'message'=>'Could not reach Meta. Please try again.']; }
    $code = wp_remote_retrieve_response_code($res);
    $data = json_decode(wp_remote_retrieve_body($res), true);
    if ($code < 200 || $code >= 300) {
        $message = sanitize_text_field((string) ($data['error']['message'] ?? 'Meta rejected the request.'));
        return ['ok'=>false,'message'=>substr($message, 0, 300),'code'=>$code,'data'=>is_array($data) ? $data : []];
    }
    return ['ok'=>true,'code'=>$code,'data'=>is_array($data) ? $data : []];
}
add_action('admin_post_mycrms_whatsapp_test', function () {
    mycrms_check_nonce('mycrms_whatsapp_test');
    if (mycrms_level() !== 1) { wp_die('Settings are available to the Owner only.'); }
    $settings = mycrms_settings();
    if ($settings['whatsapp_phone_number_id'] === '' || mycrms_whatsapp_token() === '') {
        mycrms_notice_redirect('settings', 'Save the Phone Number ID and access token before testing.', true);
    }
    $result = mycrms_whatsapp_api_request('GET', $settings['whatsapp_phone_number_id']
        . '?fields=display_phone_number,verified_name,quality_rating');
    $settings['whatsapp_last_tested_at'] = mycrms_now();
    if (!$result['ok']) {
        $settings['whatsapp_connection_status'] = 'not_connected';
        update_option('mycrm_settings', $settings, false);
        mycrms_audit('whatsapp_test_failed', 'settings', 0, $result['message']);
        mycrms_notice_redirect('settings', 'WhatsApp connection test failed: ' . $result['message'], true);
    }
    $settings['whatsapp_connection_status'] = 'connected';
    $settings['whatsapp_display_number'] = sanitize_text_field((string) ($result['data']['display_phone_number'] ?? ''));
    update_option('mycrm_settings', $settings, false);
    mycrms_audit('whatsapp_connected', 'settings', 0, $settings['whatsapp_display_number']);
    mycrms_notice_redirect('settings', 'WhatsApp Business API connected' . ($settings['whatsapp_display_number'] ? ': ' . $settings['whatsapp_display_number'] : '') . '.');
});
add_action('admin_post_mycrms_whatsapp_api_send', function () {
    mycrms_check_nonce('mycrms_whatsapp_api_send');
    $lead = mycrms_get_lead((int) ($_POST['lead_id'] ?? 0));
    if (!$lead || !mycrms_can_edit_lead($lead)) { wp_die('Cannot edit that lead.'); }
    if (mycrms_is_caller()) { mycrms_notice_redirect('leads/' . $lead->id, 'Caller profile can use WhatsApp Click-to-Chat only.', true); }
    if (empty($_POST['confirm_send'])) {
        mycrms_notice_redirect('leads/' . $lead->id, 'Confirm WhatsApp consent before sending.', true);
    }
    if (!mycrms_can_whatsapp($lead)) {
        mycrms_notice_redirect('leads/' . $lead->id, mycrms_is_opted_out($lead) ? 'This lead has opted out of WhatsApp messages.' : 'WhatsApp consent is unknown for this lead. Confirm opt-in first.', true);
    }
    if (!mycrms_whatsapp_connected()) {
        mycrms_notice_redirect('leads/' . $lead->id, 'WhatsApp Business API is not connected. Click-to-Chat remains active.', true);
    }
    $settings = mycrms_settings();
    $result = mycrms_whatsapp_api_request('POST', $settings['whatsapp_phone_number_id'] . '/messages', [
        'messaging_product'=>'whatsapp',
        'to'=>mycrms_whatsapp_number((string) ($lead->whatsapp ?: $lead->phone)),
        'type'=>'template',
        'template'=>[
            'name'=>$settings['whatsapp_template_name'],
            'language'=>['code'=>$settings['whatsapp_template_language']],
            'components'=>[['type'=>'body','parameters'=>[['type'=>'text','text'=>$lead->name]]]],
        ],
    ]);
    if (!$result['ok']) {
        mycrms_log_activity((int) $lead->id, 'whatsapp', 'WhatsApp API template failed', $result['message']);
        mycrms_audit('whatsapp_api_send_failed', 'lead', (int) $lead->id, $result['message']);
        mycrms_notice_redirect('leads/' . $lead->id, 'WhatsApp API send failed: ' . $result['message'], true);
    }
    $message_id = sanitize_text_field((string) ($result['data']['messages'][0]['id'] ?? ''));
    mycrms_log_activity((int) $lead->id, 'whatsapp', 'WhatsApp API template sent: ' . $settings['whatsapp_template_name'],
        $message_id ? 'Message ID: ' . $message_id : '');
    mycrms_audit('whatsapp_api_sent', 'lead', (int) $lead->id, 'Template: ' . $settings['whatsapp_template_name']);
    mycrms_notice_redirect('leads/' . $lead->id, 'Approved WhatsApp template sent.');
});

/* ---------------- Webhook / cron / shortcode / admin ---------------- */
/* ---------------- Automation UI ---------------- */
function mycrms_page_notifications(): void {
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mycrms_table('notifications')
        . ' WHERE user_id=%d ORDER BY id DESC LIMIT 100', get_current_user_id()));
    echo '<div class="page-head"><div><h1>Notifications</h1><p class="subtitle">Assignments, follow-ups, and automation alerts.</p></div>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'
        . '<input type="hidden" name="action" value="mycrms_mark_notifications_read">';
    wp_nonce_field('mycrms_mark_notifications_read');
    echo '<button class="btn btn-ghost" type="submit">Mark All Read</button></form></div><section class="card">';
    if (!$rows) { mycrms_empty_state('message','No notifications','New alerts will appear here.'); }
    foreach ($rows as $row) {
        echo '<div class="list-row"><div><strong>' . esc_html($row->title) . '</strong>'
            . ((int) $row->is_read ? '' : ' <span class="badge">New</span>')
            . '<small>' . esc_html($row->body) . ' · ' . esc_html(mycrms_dt($row->created_at)) . '</small></div>';
        if ($row->lead_id) {
            echo '<a class="btn btn-small btn-ghost" href="' . esc_url(mycrms_url('leads/' . $row->lead_id)) . '">Open Lead</a>';
        }
        echo '</div>';
    }
    echo '</section>';
}
function mycrms_page_automations(array $parts): void {
    global $wpdb;
    $sub = $parts[1] ?? '';
    if ($sub === 'new' || ($sub && ctype_digit($sub))) {
        mycrms_automation_editor($sub === 'new' ? null : (int) $sub);
        return;
    }
    if ($sub === 'runs') { mycrms_automation_runs(); return; }
    $rows = $wpdb->get_results('SELECT w.*,'
        . ' SUM(r.status IN ("running","waiting","waiting_event")) active_runs,'
        . ' SUM(r.status="completed") completed_runs, SUM(r.status="exited") exited_runs,'
        . ' SUM(r.status="failed") failed_runs FROM ' . mycrms_table('workflows') . ' w LEFT JOIN '
        . mycrms_table('workflow_runs') . ' r ON r.workflow_id=w.id GROUP BY w.id ORDER BY w.is_preset DESC,w.id');
    echo '<div class="page-head"><div><h1>Automations</h1><p class="subtitle">Preset drafts are ready to review. '
        . 'Publish only after checking pools, templates, and timing.</p></div><div>';
    if (mycrms_level() <= 2) {
        echo '<a class="btn" href="' . esc_url(mycrms_url('automations/new')) . '">' . mycrms_icon('plus') . 'New Workflow</a> ';
    }
    echo '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('automations/runs')) . '">Run Viewer</a></div></div>';
    echo '<section class="card"><div class="table-wrap"><table class="table"><thead><tr><th>Workflow</th><th>Trigger</th>'
        . '<th>Status</th><th>Active</th><th>Completed</th><th>Exited</th><th>Failed</th><th>Actions</th></tr></thead><tbody>';
    foreach ($rows as $w) {
        echo '<tr><td><strong>' . esc_html($w->name) . '</strong><small>' . esc_html($w->description) . '</small></td>'
            . '<td><span class="badge">' . esc_html(str_replace('_',' ',$w->trigger_type)) . '</span></td>'
            . '<td><span class="badge">' . esc_html(ucfirst($w->status)) . '</span><small>v' . (int) $w->version . '</small></td>'
            . '<td>' . (int) $w->active_runs . '</td><td>' . (int) $w->completed_runs . '</td>'
            . '<td>' . (int) $w->exited_runs . '</td><td>' . (int) $w->failed_runs . '</td><td class="row-actions">';
        if (mycrms_level() <= 2) {
            echo '<a class="btn btn-small" href="' . esc_url(mycrms_url('automations/' . $w->id)) . '">Edit</a>';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="inline-form">'
                . '<input type="hidden" name="action" value="mycrms_workflow_status">'
                . '<input type="hidden" name="workflow_id" value="' . (int) $w->id . '">';
            wp_nonce_field('mycrms_workflow_status');
            echo '<button class="btn btn-small btn-ghost" name="status" value="'
                . ($w->status === 'published' ? 'paused' : 'published') . '" type="submit">'
                . ($w->status === 'published' ? 'Pause' : 'Activate') . '</button></form>';
        } else {
            echo '<span class="muted">Team runs only</span>';
        }
        echo '</td></tr>';
    }
    echo '</tbody></table></div></section>';
    // Smart lists + routing report + device pairing summary
    $smart = mycrms_level() <= 2 ? $wpdb->get_results('SELECT * FROM ' . mycrms_table('smart_lists') . ' ORDER BY id DESC LIMIT 20') : [];
    echo '<div class="grid-2"><section class="card"><h2>Smart Lists' . mycrms_help('auto.smartlist') . '</h2>';
    if (!$smart) { echo '<p class="muted">Save lead filters as a smart list from the Leads screen filters below.</p>'; }
    foreach ($smart as $list) {
        echo '<div class="list-row"><div><strong>' . esc_html($list->name) . '</strong><small>'
            . esc_html($list->filters_json) . '</small></div></div>';
    }
    if (mycrms_level() <= 2) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'
            . '<input type="hidden" name="action" value="mycrms_save_smart_list">';
        wp_nonce_field('mycrms_save_smart_list');
        echo '<label>Smart List Name<input name="name" required placeholder="Meta leads in Mumbai"></label>'
            . '<label>Stage'; mycrms_select('stage',mycrms_stages(),'','Any Stage'); echo '</label>'
            . '<label>Source'; mycrms_select('source',mycrms_sources(),'','Any Source'); echo '</label>'
            . '<label>City<input name="city"></label><label>Tag<input name="tag"></label>'
            . '<button class="btn" type="submit">Save Smart List</button></form>';
    }
    echo '</section><section class="card"><h2>Routing Report</h2>';
    $routing = mycrms_level() <= 2 ? $wpdb->get_results("SELECT title, COUNT(*) c FROM " . mycrms_table('activities')
        . " WHERE title LIKE 'Routed by workflow%' GROUP BY title ORDER BY c DESC LIMIT 10") : [];
    if (!$routing) { echo '<p class="muted">No automation routing yet. Activate Instant Assignment Routing and create a test lead.</p>'; }
    foreach ($routing as $row) {
        echo '<div class="list-row"><div>' . esc_html($row->title) . '</div><strong>' . (int) $row->c . '</strong></div>';
    }
    echo '<h3>Companion App Foundation</h3><p class="muted">Device pairing, heartbeat, call-event, and recording APIs are ready for the Android companion phase. Generate a pairing code from Team.</p>';
    echo '</section></div>';
}
function mycrms_automation_editor(?int $id): void {
    if (mycrms_level() > 2) { mycrms_notice_redirect('automations','Only Owner/Manager can edit workflows.',true); }
    global $wpdb;
    $workflow = $id ? $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('workflows') . ' WHERE id=%d',$id)) : null;
    if ($id && !$workflow) { mycrms_notice_redirect('automations','Workflow not found.',true); }
    $graph = $workflow ? $workflow->graph_json : wp_json_encode(['version'=>1,'trigger'=>['type'=>'lead_created'],
        'goal'=>['stage'=>'interested'],'nodes'=>[['id'=>'start','type'=>'notify',
        'config'=>['target'=>'assignee','title'=>'New lead','body'=>'Call {name}'],'next'=>'done'],
        ['id'=>'done','type'=>'end','config'=>[],'next'=>'']]], JSON_PRETTY_PRINT);
    echo '<div class="page-head"><div><h1>' . ($workflow ? 'Edit Workflow' : 'New Workflow') . '</h1>'
        . '<p class="subtitle">Visual workflow: press + on a line to insert a step, + at a branch end to add one, click a step to edit, drag to move, Ctrl+scroll to zoom. Always Dry Run before Publish.</p></div><a class="btn btn-ghost" href="'
        . esc_url(mycrms_url('automations')) . '">Back</a></div>';
    echo '<form class="card" method="post" action="' . esc_url(admin_url('admin-post.php')) . '" id="workflow-form">'
        . '<input type="hidden" name="action" value="mycrms_save_workflow">'
        . '<input type="hidden" name="workflow_id" value="' . (int) ($workflow->id ?? 0) . '">';
    wp_nonce_field('mycrms_save_workflow');
    echo '<div class="form-grid"><label>Workflow Name <span class="required">*</span><input name="name" required value="'
        . esc_attr($workflow->name ?? '') . '"></label>'
        . '<label>Description<input name="description" value="' . esc_attr($workflow->description ?? '') . '"></label></div>';
        echo '<div class="flow-toolbar"><label>Add Step<select id="new-node-type">';
    foreach (array_merge(...array_values(mycrms_node_registry())) as $type) {
        echo '<option value="' . esc_attr($type) . '">' . esc_html(str_replace('_',' ',$type)) . '</option>';
    }
    echo '</select></label><button class="btn btn-ghost" type="button" id="add-node">Add Step</button><button class="btn btn-ghost" type="button" id="arrange-nodes">Auto-arrange</button></div>';
    echo '<div class="flow-canvas" id="flow-canvas" data-registry="' . esc_attr(wp_json_encode(mycrms_node_registry())) . '" data-stages="' . esc_attr(wp_json_encode(mycrms_stages())) . '"></div>';
    echo '<details><summary>Advanced graph JSON</summary><label>Graph JSON<textarea id="graph-json" name="graph_json" rows="18">'
        . esc_textarea($graph) . '</textarea></label></details>';
    echo '<p class="muted">Node registry: triggers, if/else, switch, waits, assignment, stage, tags, follow-up, '
        . 'email, WhatsApp template, notification, note, enroll/remove workflow, allow-listed webhook, goal/end.</p>';
    echo '<div class="form-actions sticky-save"><button class="btn" name="save_action" value="save" type="submit">Save Draft</button>'
        . '<button class="btn btn-ghost" name="save_action" value="validate" type="submit">Validate</button>'
        . '<button class="btn btn-ghost" name="save_action" value="test" type="submit">Test (Dry Run)</button>'
        . '<button class="btn" name="save_action" value="publish" type="submit">Publish</button>'
        . '<button class="btn btn-ghost" name="save_action" value="pause" type="submit">Pause</button></div></form>';
    if ($workflow) {
        $versions = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mycrms_table('workflow_versions')
            . ' WHERE workflow_id=%d ORDER BY version DESC LIMIT 10',$workflow->id));
        echo '<section class="card"><h2>Version History</h2>';
        if (!$versions) { echo '<p class="muted">No snapshots yet. Publishing creates a version snapshot.</p>'; }
        foreach ($versions as $version) {
            echo '<div class="list-row"><div><strong>Version ' . (int) $version->version . '</strong><small>'
                . esc_html(mycrms_dt($version->created_at)) . ' · ' . esc_html(mycrms_user_name((int) $version->created_by))
                . '</small></div><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'
                . '<input type="hidden" name="action" value="mycrms_workflow_revert">'
                . '<input type="hidden" name="workflow_id" value="' . (int) $workflow->id . '">'
                . '<input type="hidden" name="version_id" value="' . (int) $version->id . '">';
            wp_nonce_field('mycrms_workflow_revert');
            echo '<button class="btn btn-small btn-ghost" type="submit">Revert</button></form></div>';
        }
        echo '</section>';
    }
}
function mycrms_automation_runs(): void {
    global $wpdb;
    $where = '1=1'; $args = [];
    if (mycrms_level() !== 1 && mycrms_level() !== 2) {
        [$sw0, $sa0] = mycrms_scope_where('l'); $where = $sw0; $args = $sa0;
    }
    $sql = 'SELECT r.*, w.name workflow_name, l.name lead_name FROM ' . mycrms_table('workflow_runs')
        . ' r JOIN ' . mycrms_table('workflows') . ' w ON w.id=r.workflow_id JOIN '
        . mycrms_table('leads') . " l ON l.id=r.lead_id WHERE $where ORDER BY r.id DESC LIMIT 100";
    $runs = $wpdb->get_results($args ? $wpdb->prepare($sql,$args) : $sql);
    echo '<div class="page-head"><div><h1>Automation Runs</h1><p class="subtitle">Step logs show exactly what happened.</p></div>'
        . '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('automations')) . '">Back</a></div>';
    if (!$runs) {
        echo '<section class="card">';
        mycrms_empty_state('pipeline','No runs yet','Activate a preset, create a test lead, then return here to watch the run log.');
        echo '</section>'; return;
    }
    foreach ($runs as $run) {
        echo '<section class="card"><h2>' . esc_html($run->workflow_name) . ' — ' . esc_html($run->lead_name)
            . ' <span class="badge">' . esc_html(ucfirst(str_replace('_',' ',$run->status))) . '</span></h2>'
            . '<p class="muted">Started ' . esc_html(mycrms_dt($run->started_at)) . ' · Current node '
            . esc_html($run->current_node ?: '—') . ' · Steps ' . (int) $run->step_count . '</p>';
        $steps = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mycrms_table('workflow_steps')
            . ' WHERE run_id=%d ORDER BY id',$run->id));
        foreach ($steps as $step) {
            echo '<div class="list-row"><div><strong>' . esc_html($step->node_id) . '</strong> '
                . '<span class="badge">' . esc_html($step->status) . '</span><small>'
                . esc_html($step->message) . ' · ' . esc_html(mycrms_dt($step->created_at)) . '</small></div></div>';
        }
        echo '</section>';
    }
}
add_action('admin_post_mycrms_mark_notifications_read', function () {
    mycrms_check_nonce('mycrms_mark_notifications_read');
    global $wpdb;
    $wpdb->update(mycrms_table('notifications'),['is_read'=>1],['user_id'=>get_current_user_id()]);
    mycrms_notice_redirect('notifications','All notifications marked read.');
});
add_action('admin_post_mycrms_save_workflow', function () {
    mycrms_check_nonce('mycrms_save_workflow');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager can edit workflows.'); }
    global $wpdb;
    $id = (int) ($_POST['workflow_id'] ?? 0);
    $name = substr(mycrms_request_text($_POST,'name'),0,190);
    $graph = mycrms_graph_decode(wp_unslash($_POST['graph_json'] ?? ''));
    $errors = mycrms_validate_graph($graph);
    $action = mycrms_request_key($_POST,'save_action','save');
    if ($name === '' || $errors) {
        mycrms_notice_redirect($id ? 'automations/' . $id : 'automations/new',
            $name === '' ? 'Workflow name is required.' : implode(' ',$errors),true);
    }
    if ($action === 'validate') {
        mycrms_notice_redirect($id ? 'automations/' . $id : 'automations','Workflow graph is valid.');
    }
    if ($action === 'test') {
        $lead_id = (int) $wpdb->get_var('SELECT id FROM ' . mycrms_table('leads') . ' ORDER BY id DESC LIMIT 1');
        if (!$id || !$lead_id) {
            mycrms_notice_redirect($id ? 'automations/' . $id : 'automations',
                'Dry run needs a saved workflow and at least one lead. No side effects were created.',true);
        }
        $result = mycrms_enroll($id,$lead_id,[],0,true);
        mycrms_notice_redirect('automations/' . $id,$result['message'],!$result['ok']);
    }
    $status = $action === 'publish' ? 'published' : ($action === 'pause' ? 'paused' : 'draft');
    $data = ['name'=>$name,'description'=>mycrms_request_textarea($_POST,'description'),
        'status'=>$status,'trigger_type'=>$graph['trigger']['type'],
        'graph_json'=>wp_json_encode($graph),'updated_at'=>mycrms_now()];
    if ($id) {
        $existing = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('workflows') . ' WHERE id=%d',$id));
        if (!$existing) { wp_die('Workflow not found.'); }
        $data['version'] = (int) $existing->version + 1;
        $wpdb->update(mycrms_table('workflows'),$data,['id'=>$id]);
    } else {
        $data['version'] = 1; $data['created_by'] = get_current_user_id(); $data['created_at'] = mycrms_now();
        $wpdb->insert(mycrms_table('workflows'),$data); $id = (int) $wpdb->insert_id;
    }
    if ($status === 'published') {
        $wpdb->insert(mycrms_table('workflow_versions'),[
            'workflow_id'=>$id,'version'=>$data['version'],'graph_json'=>wp_json_encode($graph),
            'created_by'=>get_current_user_id(),'created_at'=>mycrms_now()]);
    }
    mycrms_audit('workflow_' . $status,'workflow',$id,$name);
    mycrms_notice_redirect('automations','Workflow ' . $status . ': ' . $name);
});
add_action('admin_post_mycrms_workflow_status', function () {
    mycrms_check_nonce('mycrms_workflow_status');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager can publish workflows.'); }
    global $wpdb;
    $id = (int) ($_POST['workflow_id'] ?? 0);
    $status = mycrms_request_key($_POST,'status','paused') === 'published' ? 'published' : 'paused';
    $workflow = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('workflows') . ' WHERE id=%d',$id));
    if (!$workflow) { mycrms_notice_redirect('automations','Workflow not found.',true); }
    $errors = mycrms_validate_graph(mycrms_graph_decode($workflow->graph_json));
    if ($status === 'published' && $errors) {
        mycrms_notice_redirect('automations',implode(' ',$errors),true);
    }
    $wpdb->update(mycrms_table('workflows'),['status'=>$status,'updated_at'=>mycrms_now()],['id'=>$id]);
    if ($status === 'published') {
        $wpdb->insert(mycrms_table('workflow_versions'),[
            'workflow_id'=>$id,'version'=>(int) $workflow->version,'graph_json'=>$workflow->graph_json,
            'created_by'=>get_current_user_id(),'created_at'=>mycrms_now()]);
    }
    mycrms_audit('workflow_' . $status,'workflow',$id,$workflow->name);
    mycrms_notice_redirect('automations','Workflow ' . $status . ': ' . $workflow->name);
});
add_action('admin_post_mycrms_workflow_revert', function () {
    mycrms_check_nonce('mycrms_workflow_revert');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager can revert workflows.'); }
    global $wpdb;
    $id = (int) ($_POST['workflow_id'] ?? 0); $version_id = (int) ($_POST['version_id'] ?? 0);
    $version = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('workflow_versions')
        . ' WHERE id=%d AND workflow_id=%d',$version_id,$id));
    if (!$version) { mycrms_notice_redirect('automations','Version not found.',true); }
    $graph = mycrms_graph_decode($version->graph_json);
    $wpdb->update(mycrms_table('workflows'),[
        'graph_json'=>$version->graph_json,'trigger_type'=>$graph['trigger']['type'] ?? 'manual',
        'status'=>'draft','updated_at'=>mycrms_now()],['id'=>$id]);
    mycrms_audit('workflow_reverted','workflow',$id,'Version ' . $version->version);
    mycrms_notice_redirect('automations/' . $id,'Reverted to version ' . $version->version . ' as draft.');
});
add_action('admin_post_mycrms_save_smart_list', function () {
    mycrms_check_nonce('mycrms_save_smart_list');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager can save smart lists.'); }
    global $wpdb;
    $filters = ['stage'=>mycrms_request_key($_POST,'stage',''),'source'=>mycrms_request_key($_POST,'source',''),
        'city'=>mycrms_request_text($_POST,'city'),'tag'=>sanitize_key(mycrms_request_text($_POST,'tag'))];
    $wpdb->insert(mycrms_table('smart_lists'),[
        'name'=>substr(mycrms_request_text($_POST,'name'),0,190),
        'filters_json'=>wp_json_encode($filters),'created_by'=>get_current_user_id(),
        'created_at'=>mycrms_now(),'updated_at'=>mycrms_now()]);
    mycrms_notice_redirect('automations','Smart list saved.');
});
add_action('admin_post_mycrms_lead_tag', function () {
    mycrms_check_nonce('mycrms_lead_tag');
    $lead = mycrms_get_lead((int) ($_POST['lead_id'] ?? 0));
    if (!$lead || !mycrms_can_edit_lead($lead)) { wp_die('Cannot edit that lead.'); }
    $tag = sanitize_key(mycrms_request_text($_POST,'tag'));
    if (!empty($_POST['remove_tag'])) { mycrms_remove_tag((int) $lead->id,$tag); }
    else { mycrms_add_tag((int) $lead->id,$tag); }
    mycrms_notice_redirect('leads/' . $lead->id,'Tags updated.');
});
add_action('admin_post_mycrms_lead_extras', function () {
    mycrms_check_nonce('mycrms_lead_extras');
    $lead = mycrms_get_lead((int) ($_POST['lead_id'] ?? 0));
    if (!$lead || !mycrms_can_edit_lead($lead)) { wp_die('Cannot edit that lead.'); }
    global $wpdb;
    $allowed = ['token_received','agreement','kyc','loan','registration'];
    $checklist = array_values(array_intersect($allowed,array_map('sanitize_key',(array) ($_POST['booking_checklist'] ?? []))));
    $result = $wpdb->update(mycrms_table('leads'),[
        'visit_feedback'=>mycrms_request_textarea($_POST,'visit_feedback'),
        'booking_checklist'=>wp_json_encode($checklist),
        'archived'=>!empty($_POST['archived']) ? 1 : 0,'updated_at'=>mycrms_now()],['id'=>$lead->id]);
    if ($result === false) {
        mycrms_notice_redirect('leads/' . $lead->id,mycrms_db_error('lead details update') ?: 'Could not save.',true);
    }
    mycrms_log_activity((int) $lead->id,'update','Visit feedback / booking checklist updated');
    mycrms_notice_redirect('leads/' . $lead->id,'Lead details saved.');
});
add_action('admin_post_mycrms_manual_enroll', function () {
    mycrms_check_nonce('mycrms_manual_enroll');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager can manually enroll leads.'); }
    $lead_id = (int) ($_POST['lead_id'] ?? 0);
    $result = mycrms_enroll((int) ($_POST['workflow_id'] ?? 0),$lead_id,
        ['event_key'=>'manual_' . wp_generate_uuid4(),'allow_reentry'=>true]);
    mycrms_notice_redirect('leads/' . $lead_id,$result['message'],!$result['ok']);
});
add_action('admin_post_mycrms_pairing_code', function () {
    mycrms_check_nonce('mycrms_pairing_code');
    if (mycrms_level() > 4) { wp_die('Not allowed.'); }
    global $wpdb;
    $uid = get_current_user_id();
    $for = (int) ($_POST['for_user'] ?? 0);
    if ($for && $for !== $uid && mycrms_level() <= 2 && mycrms_can_manage_user($for)
        && mycrms_user_level($for) >= 3 && mycrms_user_level($for) <= 4
        && get_user_meta($for, 'mycrm_active', true) !== '0') { $uid = $for; }
    $code = strtoupper(wp_generate_password(8,false,false));
    $label = substr(mycrms_request_text($_POST, 'device_label', 'Android phone'),0,60) ?: 'Android phone';
    $wpdb->insert(mycrms_table('devices'),[
        'user_id'=>$uid,'name'=>$label,'platform'=>'android',
        'pairing_code_hash'=>hash('sha256',$code),
        'pairing_expires_at'=>date('Y-m-d H:i:s',current_time('timestamp') + 15 * MINUTE_IN_SECONDS),
        'status'=>'pending','created_at'=>mycrms_now(),'updated_at'=>mycrms_now()]);
    mycrms_audit('device_pairing_code_created','device',(int) $wpdb->insert_id,'For user #' . $uid);
    set_transient('mycrms_pair_show_' . get_current_user_id(), $code, 15 * MINUTE_IN_SECONDS);
    mycrms_notice_redirect('call-app','Pairing code created. It is valid for 15 minutes and can be used once.');
});

function mycrms_whatsapp_send_template($lead): array {
    $settings = mycrms_settings();
    $result = mycrms_whatsapp_api_request('POST', $settings['whatsapp_phone_number_id'] . '/messages', [
        'messaging_product'=>'whatsapp',
        'to'=>mycrms_whatsapp_number((string) ($lead->whatsapp ?: $lead->phone)),
        'type'=>'template',
        'template'=>['name'=>$settings['whatsapp_template_name'],
            'language'=>['code'=>$settings['whatsapp_template_language']],
            'components'=>[['type'=>'body','parameters'=>[['type'=>'text','text'=>$lead->name]]]]],
    ]);
    if (!$result['ok']) {
        mycrms_log_activity((int) $lead->id,'whatsapp','WhatsApp API template failed',$result['message']);
        return ['ok'=>false,'message'=>'WhatsApp API send failed: ' . $result['message']];
    }
    $message_id = sanitize_text_field((string) ($result['data']['messages'][0]['id'] ?? ''));
    mycrms_log_activity((int) $lead->id,'whatsapp','WhatsApp API template sent: ' . $settings['whatsapp_template_name'],
        $message_id ? 'Message ID: ' . $message_id : '');
    return ['ok'=>true,'message'=>'Approved WhatsApp template sent.'];
}
/* ---------------- Automation Core v1.5 ---------------- */
function mycrms_node_registry(): array {
    return [
        'triggers'=>['lead_created','stage_changed','lead_assigned','call_logged','followup_due','followup_overdue',
            'site_visit_scheduled','site_visit_done','site_visit_no_show','tag_added','webhook_received','manual'],
        'conditions'=>['if_else','switch'],
        'waits'=>['wait_delay','wait_until','wait_event'],
        'actions'=>['assign','change_stage','add_tag','remove_tag','create_followup','send_email',
            'send_whatsapp_template','notify','add_note','enroll_workflow','remove_workflow','webhook'],
        'end'=>['goal','end'],
    ];
}
function mycrms_graph_decode($json): array {
    $graph = is_array($json) ? $json : json_decode((string) $json, true);
    return is_array($graph) ? $graph : [];
}
function mycrms_validate_graph(array $graph): array {
    $errors = [];
    // Strict shape checks first: malformed JSON must produce an error message, never a PHP TypeError.
    if (!is_array($graph['trigger'] ?? null) || !is_string($graph['trigger']['type'] ?? '')) { return ['Invalid trigger.']; }
    if (!is_array($graph['nodes'] ?? [])) { return ['Nodes must be a list.']; }
    foreach ($graph['nodes'] ?? [] as $chk) {
        if (!is_array($chk) || !is_string($chk['id'] ?? '') || !is_string($chk['type'] ?? '')) { return ['Every step needs a text id and a type.']; }
        foreach (['next','yes','no','timeout_next'] as $e) { if (isset($chk[$e]) && !is_string($chk[$e])) { return ['Step connections must be step ids.']; } }
        if (isset($chk['cases']) && !is_array($chk['cases'])) { return ['Switch cases must be a list.']; }
        if (isset($chk['cases'])) { foreach ($chk['cases'] as $c) { if (!is_string($c)) { return ['Switch case targets must be step ids.']; } } }
        if (($chk['type'] ?? '') !== sanitize_key((string) ($chk['type'] ?? ''))) { return ['Invalid step type: ' . substr((string) $chk['type'], 0, 40)]; }
    }
    if (($graph['version'] ?? 0) !== 1) { $errors[] = 'Graph version must be 1.'; }
    $trigger = $graph['trigger']['type'] ?? '';
    if (!in_array($trigger, mycrms_node_registry()['triggers'], true)) { $errors[] = 'Invalid trigger type.'; }
    $nodes = $graph['nodes'] ?? [];
    if (!is_array($nodes) || !$nodes) { $errors[] = 'Add at least one node.'; }
    if (count($nodes) > 100) { $errors[] = 'Maximum 100 nodes per workflow.'; }
    $ids = []; $types = [];
    $allowed = array_merge(...array_values(array_diff_key(mycrms_node_registry(), ['triggers'=>1]))); // triggers are not steps
    foreach ($nodes as $node) {
        $id = sanitize_key((string) ($node['id'] ?? ''));
        $type = sanitize_key((string) ($node['type'] ?? ''));
        if ($id === '' || isset($ids[$id])) { $errors[] = 'Node IDs must be present and unique.'; }
        if (!in_array($type, $allowed, true)) { $errors[] = 'Invalid node type: ' . $type; }
        $ids[$id] = $node; $types[$id] = $type;
    }
    foreach ($nodes as $node) {
        foreach (['next','yes','no','timeout_next'] as $edge) {
            if (!empty($node[$edge]) && !isset($ids[$node[$edge]])) {
                $errors[] = 'Node ' . $node['id'] . ' points to missing node ' . $node[$edge] . '.';
            }
        }
        foreach ((array) ($node['cases'] ?? []) as $target) {
            if ($target && !isset($ids[$target])) { $errors[] = 'Switch case points to a missing node.'; }
        }
        // Direct self-loop is only safe through a wait node.
        if (($node['next'] ?? '') === ($node['id'] ?? '') && !str_starts_with((string) $node['type'], 'wait_')) {
            $errors[] = 'Cycles must pass through a wait node.';
        }
    }
    // Any cycle must contain a wait node, otherwise it could spin forever.
    $edges = static function (array $n): array {
        $out = [];
        foreach (['next','yes','no','timeout_next'] as $e) { if (!empty($n[$e])) { $out[] = (string) $n[$e]; } }
        foreach ((array) ($n['cases'] ?? []) as $t) { if ($t) { $out[] = (string) $t; } }
        return $out;
    };
    $by = [];
    foreach ($nodes as $n) { $by[(string) ($n['id'] ?? '')] = $n; }
    $state = []; $cycle_bad = false;
    $dfs = function (string $id, array $path) use (&$dfs, &$state, &$cycle_bad, $by, $edges): void {
        if (!isset($by[$id]) || $cycle_bad) { return; }
        if (($state[$id] ?? 0) === 2) { return; }
        if (($state[$id] ?? 0) === 1) {
            $from = array_search($id, $path, true);
            $loop = $from === false ? [$id] : array_slice($path, (int) $from);
            $has_wait = false;
            foreach ($loop as $lid) { if (str_starts_with((string) ($by[$lid]['type'] ?? ''), 'wait_')) { $has_wait = true; } }
            if (!$has_wait) { $cycle_bad = true; }
            return;
        }
        $state[$id] = 1; $path[] = $id;
        foreach ($edges($by[$id]) as $to) { $dfs($to, $path); }
        $state[$id] = 2;
    };
    foreach (array_keys($by) as $start) { $dfs((string) $start, []); }
    if ($cycle_bad && !in_array('Cycles must pass through a wait node.', $errors, true)) { $errors[] = 'Cycles must pass through a wait node.'; }
    return $errors;
}
function mycrms_preset_graphs(): array {
    $node = static function (string $id, string $type, array $config = [], string $next = '', array $extra = []): array {
        return array_merge(['id'=>$id,'type'=>$type,'config'=>$config,'next'=>$next], (array) $extra);
    };
    return [
        ['Instant Assignment Routing','Route new leads by source/city/budget to a round-robin pool, then escalate after 30 minutes.',
            ['version'=>1,'trigger'=>['type'=>'lead_created'],'goal'=>['stage'=>'connected'],'nodes'=>[
                $node('route','switch',['field'=>'source'],'assign_rr',['cases'=>['meta'=>'assign_rr','magicbricks'=>'assign_rr','99acres'=>'assign_rr']]),
                $node('assign_rr','assign',['mode'=>'round_robin','pool'=>'sales'],'notify_owner'),
                $node('notify_owner','notify',['target'=>'assignee','title'=>'New lead assigned','body'=>'Please call {name} within 30 minutes.'],'wait_sla'),
                $node('wait_sla','wait_delay',['minutes'=>30],'check_stage'),
                $node('check_stage','if_else',['field'=>'stage','operator'=>'in','value'=>['new','assigned']],'',['yes'=>'escalate','no'=>'done']),
                $node('escalate','notify',['target'=>'managers','title'=>'SLA escalation','body'=>'Lead {name} has not been contacted within 30 minutes.'],'done'),
                $node('done','end'),
            ]]],
        ['Rejected Rescue — Lead Never Wasted','Reason-wise recycling: price/timing/no-response/not-interested branches; junk exits.',
            ['version'=>1,'trigger'=>['type'=>'stage_changed'],'goal'=>['stage'=>'interested'],'nodes'=>[
                $node('reason','switch',['field'=>'rejection_reason'],'exit',['cases'=>[
                    'price_high'=>'wait_price','timing'=>'wait_timing','no_response'=>'chase_wait',
                    'not_interested'=>'wait_cooling','junk'=>'exit','wrong_number'=>'exit']]),
                $node('wait_price','wait_delay',['days'=>30],'email_price'),
                $node('email_price','send_email',['category'=>'marketing','subject'=>'New options within your budget','body'=>'Hi {name}, we have fresh options that may fit your budget. Reply to this email or call us.'],'task_price'),
                $node('task_price','create_followup',['title'=>'Rejected rescue: price review','days'=>1],'done'),
                $node('wait_timing','wait_delay',['days'=>60],'task_timing'),
                $node('task_timing','create_followup',['title'=>'Rejected rescue: timing check','days'=>0],'done'),
                $node('chase_wait','wait_delay',['days'=>2],'chase_task'),
                $node('chase_task','create_followup',['title'=>'No-response chase call','days'=>0],'done'),
                $node('wait_cooling','wait_delay',['days'=>90],'cooling_email'),
                $node('cooling_email','send_email',['category'=>'marketing','subject'=>'Still looking for a property?','body'=>'Hi {name}, checking in after a break. We can share updated options whenever you are ready.'],'done'),
                $node('exit','end'),$node('done','goal'),
            ]]],
        ['No-Response Chase','Call/WhatsApp task sequence until the lead connects or opts out.',
            ['version'=>1,'trigger'=>['type'=>'call_logged'],'goal'=>['stage'=>'connected'],'nodes'=>[
                $node('check','if_else',['field'=>'disposition','operator'=>'in','value'=>['rnr','busy','switched_off']],'',['yes'=>'wait1','no'=>'done']),
                $node('wait1','wait_delay',['hours'=>4],'task1'),
                $node('task1','create_followup',['title'=>'Chase call attempt 2','days'=>0],'wait2'),
                $node('wait2','wait_delay',['days'=>1],'wa_task'),
                $node('wa_task','send_whatsapp_template',['category'=>'utility'],'wait3'),
                $node('wait3','wait_delay',['days'=>2],'task3'),
                $node('task3','create_followup',['title'=>'Chase call attempt 3','days'=>0],'done'),
                $node('done','goal'),
            ]]],
        ['Site Visit Reminders','Confirmation, T-1 day, T-2 hours, and no-show follow-up.',
            ['version'=>1,'trigger'=>['type'=>'site_visit_scheduled'],'goal'=>['stage'=>'site_visit_done'],'nodes'=>[
                $node('confirm','send_whatsapp_template',['category'=>'utility'],'wait_day'),
                $node('wait_day','wait_until',['field'=>'site_visit_at','offset_hours'=>-24],'remind_day'),
                $node('remind_day','send_email',['category'=>'utility','subject'=>'Your site visit is tomorrow','body'=>'Hi {name}, your site visit is scheduled for {site_visit_at}.'],'wait_2h'),
                $node('wait_2h','wait_until',['field'=>'site_visit_at','offset_hours'=>-2],'remind_2h'),
                $node('remind_2h','notify',['target'=>'assignee','title'=>'Site visit in 2 hours','body'=>'Confirm travel with {name}.'],'wait_event'),
                $node('wait_event','wait_event',['event'=>'site_visit_done','timeout_hours'=>6],'done',['timeout_next'=>'noshow']),
                $node('noshow','create_followup',['title'=>'Site visit no-show follow-up','days'=>0],'done'),
                $node('done','goal'),
            ]]],
        ['Follow-Up SLA Escalation','Escalate overdue follow-ups to managers.',
            ['version'=>1,'trigger'=>['type'=>'followup_overdue'],'nodes'=>[
                $node('notify','notify',['target'=>'managers','title'=>'Follow-up overdue','body'=>'Follow-up for {name} is overdue.'],'wait'),
                $node('wait','wait_delay',['days'=>1],'task'),
                $node('task','create_followup',['title'=>'Manager review: overdue follow-up','days'=>0],'done'),
                $node('done','end'),
            ]]],
        ['Welcome + Nurture Drip','Welcome email, value drip, and call task. Goal exit on Interested.',
            ['version'=>1,'trigger'=>['type'=>'lead_created'],'goal'=>['stage'=>'interested'],'nodes'=>[
                $node('welcome','send_email',['category'=>'utility','subject'=>'Welcome — we received your enquiry','body'=>'Hi {name}, thank you for your enquiry. Our team will call you shortly.'],'wait3'),
                $node('wait3','wait_delay',['days'=>3],'drip'),
                $node('drip','send_email',['category'=>'marketing','subject'=>'Properties matching your requirement','body'=>'Hi {name}, reply with your preferred location and budget and we will shortlist options.'],'wait4'),
                $node('wait4','wait_delay',['days'=>4],'task'),
                $node('task','create_followup',['title'=>'Nurture call','days'=>0],'done'),
                $node('done','goal'),
            ]]],
    ];
}
function mycrms_seed_presets(): void {
    try {
    global $wpdb;
    $count = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . mycrms_table('workflows'));
    if ($count > 0) { return; }
    foreach (mycrms_preset_graphs() as $preset) {
        $graph = $preset[2];
        $wpdb->insert(mycrms_table('workflows'), [
            'name'=>$preset[0],'description'=>$preset[1],'status'=>'draft',
            'trigger_type'=>$graph['trigger']['type'],'graph_json'=>wp_json_encode($graph),
            'version'=>1,'is_preset'=>1,'created_by'=>0,
            'created_at'=>mycrms_now(),'updated_at'=>mycrms_now()]);
    }
    } catch (Throwable $e) {
        error_log('MyCRM preset seeding failed: ' . $e->getMessage());
    }
}
function mycrms_notify_user(int $uid, string $title, string $body = '', int $lead_id = 0): void {
    if ($uid <= 0) { return; }
    global $wpdb;
    $wpdb->insert(mycrms_table('notifications'), [
        'user_id'=>$uid,'title'=>substr(sanitize_text_field($title),0,255),
        'body'=>sanitize_textarea_field($body),'lead_id'=>$lead_id,'created_at'=>mycrms_now()]);
}
function mycrms_lead_tags(int $lead_id): array {
    global $wpdb;
    return array_map(fn($r) => $r->tag, $wpdb->get_results($wpdb->prepare(
        'SELECT tag FROM ' . mycrms_table('lead_tags') . ' WHERE lead_id=%d ORDER BY tag', $lead_id)));
}
function mycrms_add_tag(int $lead_id, string $tag, bool $dispatch = true): void {
    global $wpdb;
    $tag = sanitize_key($tag); if ($tag === '') { return; }
    $wpdb->query($wpdb->prepare('INSERT IGNORE INTO ' . mycrms_table('lead_tags')
        . ' (lead_id,tag,created_by,created_at) VALUES (%d,%s,%d,%s)',
        $lead_id,$tag,get_current_user_id(),mycrms_now()));
    if ($dispatch && $wpdb->rows_affected > 0) {
        do_action('mycrms_event', 'tag_added', $lead_id, ['tag'=>$tag]);
    }
}
function mycrms_remove_tag(int $lead_id, string $tag): void {
    global $wpdb;
    $wpdb->delete(mycrms_table('lead_tags'), ['lead_id'=>$lead_id,'tag'=>sanitize_key($tag)]);
}
function mycrms_placeholder(string $text, $lead): string {
    $map = ['{name}'=>$lead->name ?? '','{phone}'=>$lead->phone ?? '','{email}'=>$lead->email ?? '',
        '{city}'=>$lead->city ?? '','{stage}'=>mycrms_stages()[$lead->stage] ?? ($lead->stage ?? ''),
        '{site_visit_at}'=>mycrms_dt($lead->site_visit_at ?? null),
        '{followup_at}'=>mycrms_dt($lead->next_followup_at ?? null),
        '{assignee}'=>mycrms_user_name((int) ($lead->assigned_to ?? 0))];
    return strtr($text, $map);
}
function mycrms_round_robin(array $pool, string $key): int {
    $pool = array_values(array_filter(array_map('intval', $pool), fn($uid) =>
        mycrms_user_level($uid) >= 1 && mycrms_user_level($uid) <= 4
        && get_user_meta($uid, 'mycrm_active', true) !== '0'));
    if (!$pool) { return 0; }
    global $wpdb;
    $lock = 'mycrm_rr_' . md5($key);
    $wpdb->query($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock));
    $state = (array) get_option('mycrm_round_robin_state', []);
    $index = (int) ($state[$key] ?? 0);
    $uid = $pool[$index % count($pool)];
    $state[$key] = $index + 1;
    update_option('mycrm_round_robin_state', $state, false);
    $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
    return $uid;
}
function mycrms_least_loaded(array $pool): int {
    global $wpdb; $best = 0; $best_count = PHP_INT_MAX;
    foreach ($pool as $uid) {
        $uid = (int) $uid;
        if (mycrms_user_level($uid) < 1 || mycrms_user_level($uid) > 4) { continue; }
        $count = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . mycrms_table('leads')
            . " WHERE assigned_to=%d AND stage NOT IN ('booked','rejected','junk')", $uid));
        if ($count < $best_count) { $best_count = $count; $best = $uid; }
    }
    return $best;
}
function mycrms_assign_pool(array $config): array {
    if (!empty($config['user_ids']) && is_array($config['user_ids'])) {
        return array_map('intval', $config['user_ids']);
    }
    if (!empty($config['team_id'])) {
        return array_map(fn($u) => (int) $u->ID,
            get_users(['meta_key'=>'mycrm_team_id','meta_value'=>(int) $config['team_id']]));
    }
    $users = get_users(['role__in'=>['crm_sales','crm_team_leader'],'orderby'=>'display_name']);
    return array_map(fn($u) => (int) $u->ID, array_filter($users,
        fn($u) => get_user_meta($u->ID, 'mycrm_active', true) !== '0'));
}
function mycrms_condition_value($lead, string $field, array $context) {
    global $wpdb;
    return match ($field) {
        'stage' => $lead->stage, 'source' => $lead->source, 'city' => $lead->city,
        'budget' => (float) ($lead->budget_max ?: $lead->budget_min),
        'team' => (int) $lead->team_id, 'user' => (int) $lead->assigned_to,
        'designation' => $lead->assigned_to ? mycrms_designation((int) $lead->assigned_to) : '',
        'opt_in' => mycrms_can_whatsapp($lead) ? 1 : 0,
        'rejection_reason' => $lead->rejection_reason,
        'disposition' => $context['disposition'] ?? $lead->disposition,
        'tag' => $context['tag'] ?? '',
        'days_in_stage' => max(0, (int) floor((current_time('timestamp') - strtotime($lead->updated_at)) / DAY_IN_SECONDS)),
        'call_count' => (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . mycrms_table('calls')
            . ' WHERE lead_id=%d', $lead->id)),
        default => $context[$field] ?? ($lead->$field ?? ''),
    };
}
function mycrms_eval_condition($lead, array $config, array $context): bool {
    $actual = mycrms_condition_value($lead, sanitize_key((string) ($config['field'] ?? 'stage')), $context);
    $operator = sanitize_key((string) ($config['operator'] ?? 'equals'));
    $expected = $config['value'] ?? '';
    return match ($operator) {
        'not_equals' => (string) $actual !== (string) $expected,
        'in' => in_array((string) $actual, array_map('strval', (array) $expected), true),
        'not_in' => !in_array((string) $actual, array_map('strval', (array) $expected), true),
        'gt' => (float) $actual > (float) $expected,
        'gte' => (float) $actual >= (float) $expected,
        'lt' => (float) $actual < (float) $expected,
        'lte' => (float) $actual <= (float) $expected,
        'contains' => str_contains(strtolower((string) $actual), strtolower((string) $expected)),
        default => (string) $actual === (string) $expected,
    };
}
function mycrms_quiet_hours_delay(): int {
    $hour = (int) current_time('G');
    if ($hour >= 9 && $hour < 20) { return 0; }
    $target = strtotime(current_time('Y-m-d') . ' 09:00:00');
    if ($hour >= 20) { $target += DAY_IN_SECONDS; }
    return max(60, $target - current_time('timestamp'));
}
function mycrms_marketing_cap_hit(int $lead_id): bool {
    global $wpdb;
    return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . mycrms_table('activities')
        . " WHERE lead_id=%d AND type='automation_message' AND created_at>=%s",
        $lead_id, date('Y-m-d H:i:s', current_time('timestamp') - 7 * DAY_IN_SECONDS))) > 0;
}
function mycrms_step_log(int $run_id, string $node_id, string $type, string $status, string $message = ''): void {
    global $wpdb;
    $wpdb->insert(mycrms_table('workflow_steps'), [
        'run_id'=>$run_id,'node_id'=>$node_id,'node_type'=>$type,'status'=>$status,
        'message'=>substr(sanitize_textarea_field($message),0,1000),'created_at'=>mycrms_now()]);
}
function mycrms_enroll(int $workflow_id, int $lead_id, array $context = [], int $depth = 0, bool $dry_run = false): array {
    global $wpdb;
    $workflow = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('workflows') . ' WHERE id=%d', $workflow_id));
    $lead = mycrms_get_lead($lead_id);
    if (!$workflow || !$lead) { return ['ok'=>false,'message'=>'Workflow or lead not found.']; }
    if (!$dry_run && $workflow->status !== 'published') { return ['ok'=>false,'message'=>'Workflow is not published.']; }
    if ($depth > 3) { return ['ok'=>false,'message'=>'Enrollment depth cap reached.']; }
    $graph = mycrms_graph_decode($workflow->graph_json);
    $errors = mycrms_validate_graph($graph);
    if ($errors) { return ['ok'=>false,'message'=>implode(' ', $errors)]; }
    $event_key = hash('sha256', $workflow_id . '|' . $lead_id . '|' . ($context['event_key'] ?? wp_generate_uuid4()));
    if ($dry_run) {
        return ['ok'=>true,'message'=>'Dry run valid. First node: ' . ($graph['nodes'][0]['id'] ?? 'none')
            . '. No side effects were created.'];
    }
    // Re-entry cooldown: one active/recent run per workflow+lead in 24 hours unless event key differs by trigger event.
    $recent = $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . mycrms_table('workflow_runs')
        . " WHERE workflow_id=%d AND lead_id=%d AND status IN ('running','waiting','waiting_event')",
        $workflow_id,$lead_id));
    if ($recent > 0 && empty($context['allow_reentry'])) {
        return ['ok'=>false,'message'=>'Lead is already active in this workflow.'];
    }
    $wpdb->insert(mycrms_table('workflow_runs'), [
        'workflow_id'=>$workflow_id,'lead_id'=>$lead_id,'status'=>'running',
        'current_node'=>$graph['nodes'][0]['id'],'context_json'=>wp_json_encode($context),
        'event_key'=>$event_key,'depth'=>$depth,'started_at'=>mycrms_now(),'updated_at'=>mycrms_now()]);
    $run_id = (int) $wpdb->insert_id;
    if (!$run_id) { return ['ok'=>false,'message'=>'Duplicate event ignored by idempotency key.']; }
    mycrms_execute_run($run_id);
    return ['ok'=>true,'run_id'=>$run_id,'message'=>'Enrolled.'];
}
function mycrms_execute_run(int $run_id): void {
    global $wpdb;
    $run = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('workflow_runs') . ' WHERE id=%d', $run_id));
    if (!$run || in_array($run->status, ['completed','exited','failed'], true)) { return; }
    $workflow = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('workflows') . ' WHERE id=%d', $run->workflow_id));
    $lead = mycrms_get_lead((int) $run->lead_id);
    if (!$workflow || !$lead || $workflow->status !== 'published') { // paused/deleted workflow or deleted lead: end the run, never leave it dangling
        $wpdb->update(mycrms_table('workflow_runs'), ['status'=>'exited','completed_at'=>mycrms_now(),'updated_at'=>mycrms_now()], ['id'=>$run_id]);
        return;
    }
    $graph = mycrms_graph_decode($workflow->graph_json);
    $nodes = []; foreach ((array) $graph['nodes'] as $node) { $nodes[$node['id']] = $node; }
    $context = json_decode((string) $run->context_json, true) ?: [];
    // A run that already did steps and has no next node is finished; never restart it from the first node.
    $current = $run->current_node !== '' ? (string) $run->current_node : ((int) $run->step_count > 0 ? '' : ($graph['nodes'][0]['id'] ?? ''));
    $steps = (int) $run->step_count;
    $started = strtotime($run->started_at);
    if ($steps >= 50 || $started < current_time('timestamp') - 90 * DAY_IN_SECONDS) {
        $wpdb->update(mycrms_table('workflow_runs'),
            ['status'=>'exited','completed_at'=>mycrms_now(),'updated_at'=>mycrms_now()],['id'=>$run_id]);
        mycrms_step_log($run_id,$current,'end','exited','Step or 90-day cap reached.');
        return;
    }
    $goal_stage = $graph['goal']['stage'] ?? '';
    if ($goal_stage && $lead->stage === $goal_stage && $steps > 0) {
        $wpdb->update(mycrms_table('workflow_runs'),
            ['status'=>'completed','completed_at'=>mycrms_now(),'updated_at'=>mycrms_now()],['id'=>$run_id]);
        mycrms_step_log($run_id,$current,'goal','completed','Goal stage reached: ' . $goal_stage);
        return;
    }
    while ($current && isset($nodes[$current]) && $steps < 50) {
        $node = $nodes[$current]; $type = $node['type']; $config = (array) ($node['config'] ?? []);
        $steps++;
        $next = (string) ($node['next'] ?? '');
        try {
            if ($type === 'end' || $type === 'goal') {
                $wpdb->update(mycrms_table('workflow_runs'),
                    ['status'=>'completed','current_node'=>$current,'step_count'=>$steps,
                     'completed_at'=>mycrms_now(),'updated_at'=>mycrms_now()],['id'=>$run_id]);
                mycrms_step_log($run_id,$current,$type,'completed');
                return;
            }
            if ($type === 'if_else') {
                $result = mycrms_eval_condition($lead,$config,$context);
                $next = $result ? (string) ($node['yes'] ?? $next) : (string) ($node['no'] ?? '');
                mycrms_step_log($run_id,$current,$type,'completed',$result ? 'Yes branch' : 'No branch');
            } elseif ($type === 'switch') {
                $value = (string) mycrms_condition_value($lead,sanitize_key((string) ($config['field'] ?? 'source')),$context);
                $next = (string) (($node['cases'] ?? [])[$value] ?? $next);
                mycrms_step_log($run_id,$current,$type,'completed','Switch value: ' . $value);
            } elseif (str_starts_with($type,'wait_')) {
                if ($type === 'wait_event') {
                    $timeout = current_time('timestamp') + max(1,(int) ($config['timeout_hours'] ?? 24)) * HOUR_IN_SECONDS;
                    $wpdb->update(mycrms_table('workflow_runs'),[
                        'status'=>'waiting_event','current_node'=>$current,'step_count'=>$steps,
                        'wait_event'=>sanitize_key((string) ($config['event'] ?? '')),
                        'timeout_at'=>date('Y-m-d H:i:s',$timeout),'updated_at'=>mycrms_now()],['id'=>$run_id]);
                    mycrms_step_log($run_id,$current,$type,'waiting','Waiting for ' . ($config['event'] ?? 'event'));
                    return;
                }
                if ($type === 'wait_until') {
                    $field = sanitize_key((string) ($config['field'] ?? 'site_visit_at'));
                    $base = strtotime((string) ($lead->$field ?? '')) ?: current_time('timestamp');
                    $when = $base + (int) ($config['offset_hours'] ?? 0) * HOUR_IN_SECONDS;
                } else {
                    $when = current_time('timestamp')
                        + (int) ($config['minutes'] ?? 0) * MINUTE_IN_SECONDS
                        + (int) ($config['hours'] ?? 0) * HOUR_IN_SECONDS
                        + (int) ($config['days'] ?? 0) * DAY_IN_SECONDS;
                }
                if ($when > current_time('timestamp') + 30) {
                    $wpdb->update(mycrms_table('workflow_runs'),[
                        'status'=>'waiting','current_node'=>$next,'step_count'=>$steps,
                        'next_run_at'=>date('Y-m-d H:i:s',$when),'updated_at'=>mycrms_now()],['id'=>$run_id]);
                    mycrms_step_log($run_id,$current,$type,'waiting','Resume at ' . date('Y-m-d H:i:s',$when));
                    return;
                }
                mycrms_step_log($run_id,$current,$type,'completed','Wait already elapsed.');
            } else {
                $message = mycrms_execute_action($type,$config,$lead,$workflow,$run,$context);
                if (str_starts_with($message,'WAIT:')) {
                    $seconds = (int) substr($message,5);
                    $wpdb->update(mycrms_table('workflow_runs'),[
                        'status'=>'waiting','current_node'=>$current,'step_count'=>$steps - 1,
                        'next_run_at'=>date('Y-m-d H:i:s',current_time('timestamp') + $seconds),
                        'updated_at'=>mycrms_now()],['id'=>$run_id]);
                    mycrms_step_log($run_id,$current,$type,'waiting','Quiet hours: rescheduled.');
                    return;
                }
                mycrms_step_log($run_id,$current,$type,'completed',$message);
                $lead = mycrms_get_lead((int) $lead->id);
            }
        } catch (Throwable $e) {
            $attempts = (int) $run->attempts + 1;
            $status = $attempts >= 3 ? 'failed' : 'waiting';
            $wpdb->update(mycrms_table('workflow_runs'),[
                'status'=>$status,'current_node'=>$current,'step_count'=>$steps,'attempts'=>$attempts,
                'next_run_at'=>date('Y-m-d H:i:s',current_time('timestamp') + min(3600, 60 * (2 ** $attempts))),
                'updated_at'=>mycrms_now()],['id'=>$run_id]);
            mycrms_step_log($run_id,$current,$type,$status,$e->getMessage());
            return;
        }
        $current = $next;
        $wpdb->update(mycrms_table('workflow_runs'),
            ['current_node'=>$current,'step_count'=>$steps,'updated_at'=>mycrms_now()],['id'=>$run_id]);
        if ($current === '') { break; }
    }
    $wpdb->update(mycrms_table('workflow_runs'),
        ['status'=>'completed','step_count'=>$steps,'completed_at'=>mycrms_now(),'updated_at'=>mycrms_now()],
        ['id'=>$run_id]);
}
function mycrms_execute_action(string $type, array $config, $lead, $workflow, $run, array $context): string {
    global $wpdb;
    $category = sanitize_key((string) ($config['category'] ?? 'utility'));
    if (in_array($type,['send_email','send_whatsapp_template'],true)) {
        $quiet = mycrms_quiet_hours_delay();
        if ($quiet > 0) { return 'WAIT:' . $quiet; }
        if ($category === 'marketing' && mycrms_marketing_cap_hit((int) $lead->id)) {
            return 'Skipped: marketing frequency cap (1 per 7 days).';
        }
    }
    if (in_array($type, ['send_email','send_whatsapp_template','create_followup'], true) && empty($config['allow_closed'])
        && (in_array($lead->stage, ['rejected','junk','booked'], true) || !empty($lead->archived))) {
        return 'Skipped: lead is ' . ($lead->stage ?: 'closed') . '.';
    }
    switch ($type) {
        case 'assign':
            if ((int) $lead->assigned_to > 0 && empty($config['reassign']) && empty($config['user_id'])) { return 'Skipped: lead already has an owner.'; }
            $mode = sanitize_key((string) ($config['mode'] ?? 'round_robin'));
            $pool = mycrms_assign_pool($config);
            $uid = (int) ($config['user_id'] ?? 0);
            if (!$uid && $mode === 'least_loaded') { $uid = mycrms_least_loaded($pool); }
            if (!$uid) { $uid = mycrms_round_robin($pool, 'workflow_' . $workflow->id); }
            if (!$uid) { return 'No eligible assignee in pool.'; }
            $stage = $lead->stage === 'new' ? 'assigned' : $lead->stage;
            $wpdb->update(mycrms_table('leads'),['assigned_to'=>$uid,'team_id'=>mycrms_team_id($uid),
                'stage'=>$stage,'updated_at'=>mycrms_now()],['id'=>$lead->id]);
            $wpdb->update(mycrms_table('followups'),['user_id'=>$uid],['lead_id'=>$lead->id,'status'=>'pending']);
            mycrms_log_activity((int) $lead->id,'assign','Routed by workflow ' . $workflow->name
                . ': source=' . $lead->source . ' -> ' . $mode . ' -> ' . mycrms_user_name($uid));
            mycrms_notify_user($uid,'New lead assigned',$lead->name . ' (' . $lead->phone . ')',(int) $lead->id);
            mycrms_notify_assigned($uid,(int) $lead->id);
            return 'Assigned to ' . mycrms_user_name($uid);
        case 'change_stage':
            $stage = sanitize_key((string) ($config['stage'] ?? ''));
            $err = mycrms_apply_stage($lead,$stage,sanitize_key((string) ($config['rejection_reason'] ?? '')),
                !empty($config['followup_days']) ? date('Y-m-d H:i:s',current_time('timestamp') + (int) $config['followup_days'] * DAY_IN_SECONDS) : null,
                null,-1);
            return $err ?: 'Stage changed to ' . $stage;
        case 'add_tag':
            mycrms_add_tag((int) $lead->id,(string) ($config['tag'] ?? ''),false);
            return 'Tag added.';
        case 'remove_tag':
            mycrms_remove_tag((int) $lead->id,(string) ($config['tag'] ?? ''));
            return 'Tag removed.';
        case 'create_followup':
            $owner = (int) $lead->assigned_to ?: (int) $workflow->created_by;
            if (!$owner) { return 'No owner for follow-up task.'; }
            $due = date('Y-m-d H:i:s',current_time('timestamp') + (int) ($config['days'] ?? 0) * DAY_IN_SECONDS + HOUR_IN_SECONDS);
            mycrms_create_followup((int) $lead->id,$owner,$due,
                mycrms_placeholder((string) ($config['title'] ?? 'Automation follow-up'),$lead));
            mycrms_notify_user($owner,'Follow-up task created',$lead->name,(int) $lead->id);
            return 'Follow-up task created.';
        case 'send_email':
            if (!$lead->email || !empty($lead->email_opt_out)) { return 'Skipped: no email or opted out.'; }
            $subject = mycrms_placeholder((string) ($config['subject'] ?? 'Update from our team'),$lead);
            $body = mycrms_placeholder((string) ($config['body'] ?? ''),$lead);
            $unsubscribe = rest_url('mycrm/v1/unsubscribe?lead=' . $lead->id . '&token='
                . hash_hmac('sha256',(string) $lead->id,wp_salt()));
            $logo = mycrms_company_logo_url();
            $sent = wp_mail($lead->email,$subject,($logo ? 'Company logo: ' . $logo . "\n\n" : '')
                . $body . "\n\nUnsubscribe: " . $unsubscribe);
            if (!$sent) { return 'Email send failed.'; } // do not log it (or use up the marketing cap) when nothing was sent
            if ($category === 'marketing') {
                mycrms_log_activity((int) $lead->id,'automation_message','Automation email: ' . $subject);
            } else {
                mycrms_log_activity((int) $lead->id,'email','Automation email: ' . $subject);
            }
            return 'Email sent.';
        case 'send_whatsapp_template':
            if (!mycrms_can_whatsapp($lead)) { return 'Skipped: WhatsApp consent is ' . mycrms_consent_status($lead) . '.'; }
            if (mycrms_whatsapp_connected()) {
                $result = mycrms_whatsapp_send_template($lead);
                if ($category === 'marketing') {
                    mycrms_log_activity((int) $lead->id,'automation_message','Automation WhatsApp template');
                }
                return $result['message'];
            }
            $owner = (int) $lead->assigned_to;
            if ($owner) {
                mycrms_create_followup((int) $lead->id,$owner,date('Y-m-d H:i:s',current_time('timestamp') + HOUR_IN_SECONDS),
                    'Send WhatsApp (Click-to-Chat fallback)');
                mycrms_notify_user($owner,'WhatsApp task created','Business API not connected. Use Click-to-Chat for ' . $lead->name,(int) $lead->id);
            }
            return 'WhatsApp API not connected; Click-to-Chat task created.';
        case 'notify':
            $title = mycrms_placeholder((string) ($config['title'] ?? 'Automation alert'),$lead);
            $body = mycrms_placeholder((string) ($config['body'] ?? ''),$lead);
            $target = sanitize_key((string) ($config['target'] ?? 'assignee'));
            if ($target === 'managers') {
                foreach (get_users(['role__in'=>['crm_owner','crm_manager','administrator']]) as $u) {
                    mycrms_notify_user((int) $u->ID,$title,$body,(int) $lead->id);
                }
            } else {
                mycrms_notify_user((int) ($config['user_id'] ?? $lead->assigned_to),$title,$body,(int) $lead->id);
            }
            return 'Internal notification sent.';
        case 'add_note':
            mycrms_log_activity((int) $lead->id,'note','Automation note',
                mycrms_placeholder((string) ($config['body'] ?? ''),$lead));
            return 'Note added.';
        case 'enroll_workflow':
            $result = mycrms_enroll((int) ($config['workflow_id'] ?? 0),(int) $lead->id,
                ['event_key'=>'enroll_' . $run->id . '_' . ($config['workflow_id'] ?? 0)],(int) $run->depth + 1);
            return $result['message'];
        case 'remove_workflow':
            $wpdb->update(mycrms_table('workflow_runs'),
                ['status'=>'exited','completed_at'=>mycrms_now(),'updated_at'=>mycrms_now()],
                ['workflow_id'=>(int) ($config['workflow_id'] ?? 0),'lead_id'=>$lead->id]);
            return 'Removed from workflow.';
        case 'webhook':
            $url = esc_url_raw((string) ($config['url'] ?? ''));
            $allow = array_filter(array_map('trim', explode(',', (string) get_option('mycrm_webhook_allowlist',''))));
            if (!$url || !str_starts_with($url, 'https://') || !$allow || !in_array(wp_parse_url($url,PHP_URL_HOST),$allow,true)) {
                return 'Webhook blocked: needs an https URL and a host in the allow-list (Settings → Webhooks).';
            }
            $response = wp_safe_remote_post($url,['timeout'=>10,'headers'=>['Content-Type'=>'application/json'],
                'body'=>wp_json_encode(['event'=>'mycrm_automation','lead_id'=>(int) $lead->id,
                    'stage'=>$lead->stage,'source'=>$lead->source])]);
            return is_wp_error($response) ? 'Webhook failed.' : 'Webhook sent.';
    }
    return 'Unknown action skipped.';
}
add_action('mycrms_event', function (string $event, int $lead_id, array $context = []): void {
    global $wpdb;
    // Resume wait-for-event runs first.
    $waiting = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mycrms_table('workflow_runs')
        . " WHERE lead_id=%d AND status='waiting_event' AND wait_event=%s",$lead_id,$event));
    foreach ($waiting as $run) {
        $workflow = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('workflows') . ' WHERE id=%d',$run->workflow_id));
        $graph = mycrms_graph_decode($workflow->graph_json ?? '');
        $next = '';
        foreach ((array) ($graph['nodes'] ?? []) as $node) {
            if ($node['id'] === $run->current_node) { $next = (string) ($node['next'] ?? ''); }
        }
        $claimed = $wpdb->query($wpdb->prepare('UPDATE ' . mycrms_table('workflow_runs')
            . " SET status='running', current_node=%s, wait_event='', updated_at=%s WHERE id=%d AND status='waiting_event'",
            $next, mycrms_now(), (int) $run->id));
        if ($claimed) { mycrms_execute_run((int) $run->id); }
    }
    // Goal exit for active runs.
    $lead = mycrms_get_lead($lead_id);
    if ($lead) {
        $active = $wpdb->get_results($wpdb->prepare('SELECT r.*, w.graph_json FROM ' . mycrms_table('workflow_runs')
            . ' r JOIN ' . mycrms_table('workflows') . ' w ON w.id=r.workflow_id WHERE r.lead_id=%d'
            . " AND r.status IN ('running','waiting','waiting_event')",$lead_id));
        foreach ($active as $run) {
            $graph = mycrms_graph_decode($run->graph_json);
            if (($graph['goal']['stage'] ?? '') === $lead->stage) {
                $wpdb->update(mycrms_table('workflow_runs'),
                    ['status'=>'completed','completed_at'=>mycrms_now(),'updated_at'=>mycrms_now()],['id'=>$run->id]);
                mycrms_step_log((int) $run->id,'goal','goal','completed','Goal reached via ' . $event);
            }
        }
    }
    $workflows = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mycrms_table('workflows')
        . " WHERE status='published' AND trigger_type=%s",$event));
    foreach ($workflows as $workflow) {
        $context['event_key'] = $context['event_key']
            ?? ($event . '_' . $lead_id . '_' . ($context['unique'] ?? current_time('Y-m-d-H-i')));
        mycrms_enroll((int) $workflow->id,$lead_id,$context);
    }
}, 10, 3);
add_action('mycrms_automation_tick', function (): void {
    global $wpdb;
    $due = $wpdb->get_results($wpdb->prepare('SELECT id FROM ' . mycrms_table('workflow_runs')
        . " WHERE status='waiting' AND next_run_at<=%s ORDER BY next_run_at LIMIT 50",mycrms_now()));
    // Recover runs left 'running' by a fatal or timeout (older than 10 minutes) so they are not blocked forever.
    $wpdb->query($wpdb->prepare('UPDATE ' . mycrms_table('workflow_runs')
        . " SET status='waiting', next_run_at=%s WHERE status='running' AND updated_at<%s", mycrms_now(), date('Y-m-d H:i:s', current_time('timestamp') - 600)));
    foreach ($due as $row) {
        // Atomic claim: if another tick already took it, skip (prevents double execution).
        $claimed = $wpdb->query($wpdb->prepare('UPDATE ' . mycrms_table('workflow_runs')
            . " SET status='running', updated_at=%s WHERE id=%d AND status='waiting'", mycrms_now(), (int) $row->id));
        if ($claimed) { mycrms_execute_run((int) $row->id); }
    }
    $timed_out = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mycrms_table('workflow_runs')
        . " WHERE status='waiting_event' AND timeout_at<=%s LIMIT 50",mycrms_now()));
    foreach ($timed_out as $run) {
        $workflow = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('workflows') . ' WHERE id=%d',$run->workflow_id));
        $graph = mycrms_graph_decode($workflow->graph_json ?? ''); $next = '';
        foreach ((array) ($graph['nodes'] ?? []) as $node) {
            if ($node['id'] === $run->current_node) { $next = (string) ($node['timeout_next'] ?? $node['next'] ?? ''); }
        }
        $claimed = $wpdb->query($wpdb->prepare('UPDATE ' . mycrms_table('workflow_runs')
            . " SET status='running', current_node=%s, wait_event='', updated_at=%s WHERE id=%d AND status='waiting_event'",
            $next, mycrms_now(), (int) $run->id));
        if (!$claimed) { continue; }
        mycrms_step_log((int) $run->id,$run->current_node,'wait_event','timeout');
        mycrms_execute_run((int) $run->id);
    }
    // Time-based triggers, idempotent by follow-up/visit + date.
    $followups = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mycrms_table('followups')
        . " WHERE status='pending' AND due_at<=%s ORDER BY due_at LIMIT 100",mycrms_now()));
    foreach ($followups as $f) {
        $event = strtotime($f->due_at) < current_time('timestamp') - HOUR_IN_SECONDS ? 'followup_overdue' : 'followup_due';
        do_action('mycrms_event',$event,(int) $f->lead_id,
            ['event_key'=>$event . '_' . $f->id . '_' . current_time('Y-m-d'),'unique'=>$f->id]);
    }
});

add_action('rest_api_init', function () {
    register_rest_route('mycrm/v1', '/leads/capture', [
        'methods'=>'POST',
        'permission_callback'=>function (WP_REST_Request $req) {
            $given = (string) $req->get_header('X-CRM-Key');
            $expected = (string) mycrms_settings()['webhook_key'];
            return $expected !== '' && $given !== '' && hash_equals($expected, $given);
        },
        'callback'=>function (WP_REST_Request $req) {
            global $wpdb;
            $ip = mycrms_client_ip();
            $rate_key = 'mycrms_hook_' . substr(hash_hmac('sha256', $ip, wp_salt()), 0, 24);
            $count = (int) get_transient($rate_key);
            if ($count >= 120) { return new WP_REST_Response(['status'=>'error','message'=>'Rate limit exceeded.'], 429); }
            set_transient($rate_key, $count + 1, MINUTE_IN_SECONDS);
            $scalar = function (string $key) use ($req): string {
                $value = $req->get_param($key);
                return is_scalar($value) ? substr(sanitize_text_field((string) $value), 0, 500) : '';
            };
            $name = substr($scalar('name'), 0, 190);
            $phone = substr($scalar('phone'), 0, 32);
            $digits = preg_replace('/\D+/', '', $phone);
            $email = sanitize_email($scalar('email'));
            if ($name === '' || strlen($digits) < 7 || strlen($digits) > 15) {
                return new WP_REST_Response(['status'=>'error','message'=>'A name and valid phone number are required.'], 422);
            }
            if ($scalar('email') !== '' && !is_email($email)) {
                return new WP_REST_Response(['status'=>'error','message'=>'Enter a valid email address.'], 422);
            }
            $dup = mycrms_find_duplicate($phone);
            if ($dup) { return new WP_REST_Response(['status'=>'duplicate','lead_id'=>(int) $dup->id], 200); }
            $source = sanitize_key($scalar('source'));
            if (!isset(mycrms_sources()[$source])) { $source = 'other'; }
            $assigned = (int) $req->get_param('assigned_to');
            if ($assigned > 0) {
                $level = mycrms_user_level($assigned);
                if ($level < 1 || $level > 4 || get_user_meta($assigned, 'mycrm_active', true) === '0') {
                    return new WP_REST_Response(['status'=>'error','message'=>'assigned_to must be an active CRM sales user.'], 422);
                }
            }
            $opt_raw = $req->get_param('whatsapp_opt_in');
            $opt_in = $opt_raw === null ? 0 : (filter_var($opt_raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ? 1 : 0);
            $consent_status = $opt_raw === null ? 'unknown' : ($opt_in ? 'opted_in' : 'opted_out');
            $wpdb->insert(mycrms_table('leads'), ['name'=>$name,'phone'=>$phone,'whatsapp'=>$phone,
                'email'=>$email,'city'=>substr($scalar('city'), 0, 120),
                'source'=>$source,'campaign'=>substr($scalar('campaign'), 0, 190),
                'product_interest'=>substr($scalar('product_interest'), 0, 190),
                'whatsapp_opt_in'=>$opt_in,'whatsapp_consent_status'=>$consent_status,
                'whatsapp_consent_source'=>$opt_raw === null ? '' : 'lead_webhook',
                'whatsapp_consent_at'=>$opt_raw === null ? null : mycrms_now(),
                'stage'=>$assigned ? 'assigned' : 'new','assigned_to'=>$assigned,
                'team_id'=>$assigned ? mycrms_team_id($assigned) : 0,
                'created_at'=>mycrms_now(),'updated_at'=>mycrms_now(),'last_activity_at'=>mycrms_now()]);
            $id = (int) $wpdb->insert_id;
            if (!$id) { return new WP_REST_Response(['status'=>'error','message'=>'Lead could not be created.'], 500); }
            mycrms_log_activity($id, 'create', 'Lead captured via webhook', 'Source: ' . (mycrms_sources()[$source] ?? $source));
            mycrms_audit('lead_webhook_created', 'lead', $id, 'Source: ' . $source);
            do_action('mycrms_event', 'lead_created', $id, ['event_key'=>'lead_created_' . $id]);
            if ($assigned > 0) {
                do_action('mycrms_event', 'lead_assigned', $id, ['event_key'=>'lead_assigned_' . $id . '_' . $assigned]);
                mycrms_notify_assigned($assigned, $id);
            }
            return new WP_REST_Response(['status'=>'created','lead_id'=>$id], 201);
        },
    ]);
    register_rest_route('mycrm/v1', '/whatsapp/webhook', [
        'methods'=>['GET','POST'],
        'permission_callback'=>'__return_true',
        'callback'=>function (WP_REST_Request $req) {
            if ($req->get_method() === 'GET') {
                $mode = sanitize_text_field((string) $req->get_param('hub_mode'));
                $token = (string) $req->get_param('hub_verify_token');
                $challenge = (string) $req->get_param('hub_challenge');
                $expected = mycrms_whatsapp_verify_token();
                if ($mode === 'subscribe' && $expected !== '' && hash_equals($expected, $token)) {
                    while (ob_get_level()) { ob_end_clean(); } // Meta needs the bare challenge, not a JSON-quoted string
                    status_header(200); header('Content-Type: text/plain; charset=utf-8');
                    echo preg_replace('/[^0-9A-Za-z_-]/', '', $challenge); exit;
                }
                return new WP_REST_Response(['status'=>'error','message'=>'Verification failed.'], 403);
            }
            $secret = mycrms_whatsapp_app_secret();
            if ($secret === '') {
                return new WP_REST_Response(['status'=>'error','message'=>'WhatsApp app secret is not configured.'], 403);
            }
            $signature = (string) $req->get_header('X-Hub-Signature-256');
            $expected_sig = 'sha256=' . hash_hmac('sha256', $req->get_body(), $secret);
            if ($signature === '' || !hash_equals($expected_sig, $signature)) {
                return new WP_REST_Response(['status'=>'error','message'=>'Invalid signature.'], 403);
            }
            global $wpdb;
            $payload = $req->get_json_params();
            foreach ((array) ($payload['entry'] ?? []) as $entry) {
                foreach ((array) ($entry['changes'] ?? []) as $change) {
                    $value = (array) ($change['value'] ?? []);
                    foreach ((array) ($value['messages'] ?? []) as $message) {
                        $from = sanitize_text_field((string) ($message['from'] ?? ''));
                        $lead = $from ? mycrms_find_duplicate($from) : null;
                        if (!$lead) { continue; }
                        $mid = sanitize_text_field((string) ($message['id'] ?? ''));
                        if ($mid !== '') { $mk = 'mycrms_wam_' . md5($mid); if (get_transient($mk)) { continue; } set_transient($mk, 1, DAY_IN_SECONDS); } // Meta retries: handle each message once
                        $text = sanitize_textarea_field((string) ($message['text']['body'] ?? ($message['button']['text'] ?? ($message['interactive']['button_reply']['title'] ?? ''))));
                        $norm = strtolower(trim(preg_replace('/[^a-z ]/i', ' ', $text)));
                        if (preg_match('/\b(stop|unsubscribe|opt ?out|cancel|remove me)\b/', $norm)) {
                            $wpdb->update(mycrms_table('leads'), ['whatsapp_opt_in'=>0,'whatsapp_consent_status'=>'opted_out','whatsapp_consent_source'=>'whatsapp_stop','whatsapp_consent_at'=>mycrms_now(),'updated_at'=>mycrms_now()], ['id'=>$lead->id]);
                            mycrms_log_activity((int) $lead->id, 'whatsapp', 'WhatsApp opt-out received', $text);
                        } else {
                            mycrms_log_activity((int) $lead->id, 'whatsapp', 'WhatsApp message received', substr($text, 0, 1000));
                        }
                    }
                    foreach ((array) ($value['statuses'] ?? []) as $status) {
                        $recipient = sanitize_text_field((string) ($status['recipient_id'] ?? ''));
                        $lead = $recipient ? mycrms_find_duplicate($recipient) : null;
                        if ($lead) {
                            mycrms_log_activity((int) $lead->id, 'whatsapp',
                                'WhatsApp delivery status: ' . sanitize_key((string) ($status['status'] ?? 'unknown')),
                                'Message ID: ' . sanitize_text_field((string) ($status['id'] ?? '')));
                        }
                    }
                }
            }
            return new WP_REST_Response(['status'=>'ok'], 200);
        },
    ]);
});

add_action('rest_api_init', function () {
    register_rest_route('mycrm/v1','/unsubscribe',[
        'methods'=>'GET','permission_callback'=>'__return_true',
        'callback'=>function (WP_REST_Request $req) {
            $lead_id = (int) $req->get_param('lead');
            $token = (string) $req->get_param('token');
            if (!$lead_id || !hash_equals(hash_hmac('sha256',(string) $lead_id,wp_salt()),$token)) {
                return new WP_REST_Response(['status'=>'error','message'=>'Invalid unsubscribe link.'],403);
            }
            global $wpdb;
            $wpdb->update(mycrms_table('leads'),['email_opt_out'=>1],['id'=>$lead_id]);
            return new WP_REST_Response(['status'=>'ok','message'=>'You have been unsubscribed from marketing email.']);
        }]);
    $device_auth = function (WP_REST_Request $req) {
        $token = (string) $req->get_header('X-CRM-Device-Token');
        if ($token === '') { return false; }
        global $wpdb;
        $device = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('devices')
            . " WHERE token_hash=%s AND status='active'",hash('sha256',$token)));
        if (!$device) { return false; }
        $lv = mycrms_user_level((int) $device->user_id);
        if ($lv < 1 || $lv > 4 || get_user_meta((int) $device->user_id, 'mycrm_active', true) === '0') { return false; } // revoked user = dead token
        $req->set_param('_device_id',(int) $device->id);
        $req->set_param('_device_user_id',(int) $device->user_id);
        return true;
    };
    register_rest_route('mycrm/v1','/devices/pair',[
        'methods'=>'POST','permission_callback'=>'__return_true',
        'callback'=>function (WP_REST_Request $req) {
            global $wpdb;
            if (!mycrms_throttle('pair_' . md5(mycrms_client_ip()), 8, 15 * MINUTE_IN_SECONDS)) {
                return new WP_REST_Response(['status'=>'error','message'=>'Too many attempts. Try again in 15 minutes.'],429);
            }
            $code = strtoupper(sanitize_text_field((string) $req->get_param('pairing_code')));
            $device = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('devices')
                . " WHERE pairing_code_hash=%s AND status='pending' AND pairing_expires_at>%s",
                hash('sha256',$code),mycrms_now()));
            if (!$device) { return new WP_REST_Response(['status'=>'error','message'=>'Invalid or expired pairing code.'],403); }
            $token = wp_generate_password(48,false);
            $wpdb->update(mycrms_table('devices'),[
                'token_hash'=>hash('sha256',$token),'pairing_code_hash'=>'','status'=>'active',
                'name'=>substr(sanitize_text_field((string) $req->get_param('name')),0,190) ?: $device->name,
                'last_seen_at'=>mycrms_now(),'updated_at'=>mycrms_now()],['id'=>$device->id]);
            return ['status'=>'paired','device_id'=>(int) $device->id,'device_token'=>$token];
        }]);
    register_rest_route('mycrm/v1','/devices/heartbeat',[
        'methods'=>'POST','permission_callback'=>$device_auth,
        'callback'=>function (WP_REST_Request $req) {
            global $wpdb;
            $wpdb->update(mycrms_table('devices'),['last_seen_at'=>mycrms_now(),'updated_at'=>mycrms_now()],
                ['id'=>(int) $req->get_param('_device_id')]);
            return ['status'=>'ok','server_time'=>mycrms_now(),'config'=>mycrms_device_config()];
        }]);
    register_rest_route('mycrm/v1','/devices/config',[
        'methods'=>'GET','permission_callback'=>$device_auth,
        'callback'=>function () { return ['status'=>'ok','config'=>mycrms_device_config()]; }]);
    register_rest_route('mycrm/v1','/devices/call-events',[
        'methods'=>'POST','permission_callback'=>$device_auth,
        'callback'=>function (WP_REST_Request $req) {
            global $wpdb;
            $phone = sanitize_text_field((string) $req->get_param('phone'));
            $pcid = substr(sanitize_text_field((string) $req->get_param('provider_call_id')),0,120);
            if ($pcid !== '') { // idempotent: the app may retry the same call
                $dup = $wpdb->get_row($wpdb->prepare('SELECT id,lead_id FROM ' . mycrms_table('calls') . ' WHERE provider_call_id=%s AND device_id=%d LIMIT 1',
                    $pcid,(int) $req->get_param('_device_id')));
                if ($dup) { return ['status'=>'ok','call_id'=>(int) $dup->id,'matched_lead_id'=>(int) $dup->lead_id,'unmatched'=>!(int) $dup->lead_id,'duplicate'=>true]; }
            }
            $lead = mycrms_find_duplicate($phone);
            if ($lead) { // a phone may only log onto leads its own user may access
                $du = (int) $req->get_param('_device_user_id'); $dl = mycrms_user_level($du);
                $ok = $dl <= 2 || ($dl === 3 && ((int) $lead->assigned_to === $du || ((int) get_user_meta($du,'mycrm_team_id',true) > 0 && (int) $lead->team_id === (int) get_user_meta($du,'mycrm_team_id',true))))
                    || ($dl === 4 && (int) $lead->assigned_to === $du);
                if (!$ok) { $lead = null; }
            }
            $wpdb->insert(mycrms_table('calls'),[
                'lead_id'=>$lead ? (int) $lead->id : 0,'user_id'=>(int) $req->get_param('_device_user_id'),
                'direction'=>sanitize_key((string) $req->get_param('direction')) === 'incoming' ? 'incoming' : 'outgoing',
                'disposition'=>(in_array(sanitize_key((string) $req->get_param('disposition')), ['connected','rnr','busy','switched_off','call_later','callback','wrong_number','not_interested','interested','site_visit_fixed','price_high','send_whatsapp','send_email','do_not_call'], true) ? sanitize_key((string) $req->get_param('disposition')) : 'connected'),
                'duration_seconds'=>max(0,min(86400,(int) $req->get_param('duration_seconds'))),
                'notes'=>mb_substr(sanitize_textarea_field((string) $req->get_param('notes')),0,1000),
                'provider'=>'companion','provider_call_id'=>substr(sanitize_text_field((string) $req->get_param('provider_call_id')),0,120),
                'consent'=>!empty($req->get_param('consent')) ? 1 : 0,
                'device_id'=>(int) $req->get_param('_device_id'),
                'called_at'=>mycrms_clean_dt(mycrms_device_time($req->get_param('called_at'))) ?: mycrms_now(),
                'created_at'=>mycrms_now()]);
            $call_id = (int) $wpdb->insert_id;
            if ($lead && $call_id) {
                $wpdb->insert(mycrms_table('activities'),['lead_id'=>(int) $lead->id,'user_id'=>(int) $req->get_param('_device_user_id'),'type'=>'call',
                    'title'=>'Call from phone app: ' . (sanitize_key((string) $req->get_param('direction')) === 'incoming' ? 'incoming' : 'outgoing')
                        . ', ' . max(0,(int) $req->get_param('duration_seconds')) . ' sec',
                    'description'=>'Disposition: ' . (sanitize_key((string) $req->get_param('disposition')) ?: 'connected'),'created_at'=>mycrms_now()]);
                $wpdb->update(mycrms_table('leads'),['last_activity_at'=>mycrms_now()],['id'=>(int) $lead->id]);
            }
            if ($lead) { do_action('mycrms_event','call_logged',(int) $lead->id,
                ['disposition'=>sanitize_key((string) $req->get_param('disposition')),'event_key'=>'device_call_' . $call_id]); }
            return ['status'=>'ok','call_id'=>$call_id,'matched_lead_id'=>$lead ? (int) $lead->id : 0,
                'unmatched'=>!$lead];
        }]);
    register_rest_route('mycrm/v1','/devices/recordings/init',[
        'methods'=>'POST','permission_callback'=>$device_auth,
        'callback'=>function () {
            return ['status'=>'ok','upload_endpoint'=>rest_url('mycrm/v1/devices/recordings/upload'),
                'method'=>'POST multipart/form-data: file, call_id (or phone + called_at)',
                'max_bytes'=>mycrms_max_upload(),'allowed_types'=>mycrms_recording_exts()];
        }]);
    register_rest_route('mycrm/v1','/devices/recordings/upload',[
        'methods'=>'POST','permission_callback'=>$device_auth,
        'callback'=>function (WP_REST_Request $req) {
            global $wpdb;
            if (!mycrms_throttle('rec_' . (int) $req->get_param('_device_id'), 120, HOUR_IN_SECONDS)) {
                return new WP_REST_Response(['status'=>'error','message'=>'Upload rate limit reached.'],429);
            }
            $device_id = (int) $req->get_param('_device_id');
            if (empty($_FILES['file']) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) { // body dropped by PHP upload/post size limit
                return new WP_REST_Response(['status'=>'error','code'=>'too_large','message'=>'Recording is larger than this server allows (' . size_format(mycrms_max_upload()) . '). Raise upload_max_filesize and post_max_size in PHP.','max_bytes'=>mycrms_max_upload()],413);
            }
            $call_id = (int) $req->get_param('call_id');
            $call = null;
            if ($call_id) {
                $call = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('calls') . ' WHERE id=%d AND device_id=%d',$call_id,$device_id));
            } elseif ($req->get_param('provider_call_id')) {
                $call = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('calls') . ' WHERE provider_call_id=%s AND device_id=%d',
                    substr(sanitize_text_field((string) $req->get_param('provider_call_id')),0,120),$device_id));
            } else {
                $at = mycrms_clean_dt($req->get_param('called_at')) ?: '';
                $digits = preg_replace('/\D+/','',(string) $req->get_param('phone'));
                if ($at !== '' && strlen($digits) >= 7) {
                    $call = $wpdb->get_row($wpdb->prepare('SELECT c.* FROM ' . mycrms_table('calls') . ' c LEFT JOIN ' . mycrms_table('leads')
                        . " l ON l.id=c.lead_id WHERE c.device_id=%d AND c.recording_file='' AND ABS(TIMESTAMPDIFF(MINUTE,c.called_at,%s))<=15"
                        . ' AND (l.phone LIKE %s OR c.notes LIKE %s) ORDER BY ABS(TIMESTAMPDIFF(SECOND,c.called_at,%s)) LIMIT 1',
                        $device_id,$at,'%' . $wpdb->esc_like(substr($digits,-9)),'%' . $wpdb->esc_like(substr($digits,-9)) . '%',$at));
                }
            }
            if (!$call) { return new WP_REST_Response(['status'=>'error','message'=>'No matching call for this device. Send call-events first.'],404); }
            if (!(int) $call->lead_id) { return new WP_REST_Response(['status'=>'error','code'=>'unmatched','message'=>'Call is not linked to a lead; recording not stored.'],409); }
            $files = $req->get_file_params();
            $file = $files['file'] ?? null;
            if (!$file || !empty($file['error']) || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
                return new WP_REST_Response(['status'=>'error','message'=>'file is required.'],422);
            }
            $saved = mycrms_store_recording((int) $call->id,$file);
            if (is_wp_error($saved)) { return new WP_REST_Response(['status'=>'error','message'=>$saved->get_error_message()], $saved->get_error_code() === 'mycrms_rec_size' ? 413 : 422); }
            if ((int) $call->lead_id) {
                $wpdb->insert(mycrms_table('activities'),['lead_id'=>(int) $call->lead_id,'user_id'=>(int) $call->user_id,'type'=>'call',
                    'title'=>'Call recording uploaded from phone','description'=>'','created_at'=>mycrms_now()]);
            }
            return ['status'=>'ok','call_id'=>(int) $call->id];
        }]);
    register_rest_route('mycrm/v1','/devices/recordings/complete',[
        'methods'=>'POST','permission_callback'=>$device_auth,
        'callback'=>function (WP_REST_Request $req) {
            return new WP_REST_Response(['status'=>'error','message'=>'Deprecated. Upload the audio file to /devices/recordings/upload.'],410);
        }]);
});

add_action('mycrms_daily_report', function () {
    if (mycrms_settings()['daily_report_email'] !== '1') { return; }
    global $wpdb; $yesterday = date('Y-m-d', strtotime('-1 day', current_time('timestamp')));
    $count = fn($sql) => (int) $wpdb->get_var($wpdb->prepare($sql, $yesterday));
    $body = "Daily Report — $yesterday\n\n"
        . 'New leads: ' . $count('SELECT COUNT(*) FROM ' . mycrms_table('leads') . ' WHERE DATE(created_at)=%s') . "\n"
        . 'Calls logged: ' . $count('SELECT COUNT(*) FROM ' . mycrms_table('calls') . ' WHERE DATE(called_at)=%s') . "\n"
        . 'Follow-ups done: ' . $count('SELECT COUNT(*) FROM ' . mycrms_table('followups') . ' WHERE DATE(completed_at)=%s') . "\n"
        . 'Site visits scheduled: ' . $count('SELECT COUNT(*) FROM ' . mycrms_table('leads') . ' WHERE DATE(site_visit_at)=%s') . "\n"
        . 'Booked (total): ' . (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . mycrms_table('leads') . " WHERE stage='booked'") . "\n"
        . 'Rejected (total): ' . (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . mycrms_table('leads') . " WHERE stage='rejected'") . "\n\n"
        . 'CRM: ' . mycrms_url();
    $recipients = array_filter(get_users(['role__in'=>['crm_owner','crm_manager','administrator']]), fn($u) => get_user_meta($u->ID, 'mycrm_active', true) !== '0');
    foreach ($recipients as $r) {
        if (get_user_meta($r->ID, 'mycrm_notify_daily_summary', true) !== '0') {
            wp_mail($r->user_email, 'Daily Report — ' . $yesterday, $body);
        }
    }
    $due = $wpdb->get_results($wpdb->prepare(
        'SELECT f.user_id, COUNT(*) c FROM ' . mycrms_table('followups')
        . ' f WHERE f.status=%s AND DATE(f.due_at)=%s GROUP BY f.user_id',
        'pending', current_time('Y-m-d')));
    foreach ($due as $row) {
        if (get_user_meta($row->user_id, 'mycrm_notify_followup_reminder', true) === '0') { continue; }
        $u = get_userdata((int) $row->user_id);
        if ($u) { wp_mail($u->user_email, 'Follow-ups due today',
            "Hi {$u->display_name},\n\nYou have {$row->c} follow-up(s) due today.\nOpen: " . mycrms_url('follow-ups')); }
    }
});
add_shortcode('mycrm_dashboard', function () {
    if (!is_user_logged_in() || !mycrms_can_use()) {
        return '<a href="' . esc_url(mycrms_url('login')) . '">Login to CRM</a>';
    }
    return '<a href="' . esc_url(mycrms_url()) . '">Open CRM Dashboard</a>';
});
add_action('admin_menu', function () {
    add_menu_page('MyCRM', 'MyCRM', 'manage_options', 'mycrm-standalone', function () {
        echo '<div class="wrap"><h1>MyCRM Standalone</h1><p>The CRM runs on the frontend:</p>';
        echo '<p><a class="button button-primary" href="' . esc_url(mycrms_url()) . '">Open CRM (/crm/)</a></p>';
        echo '<p>Business Type: <strong>' . esc_html(ucfirst(mycrms_business())) . '</strong> · Version ' . esc_html(MYCRMS_VERSION) . '</p>';
        echo '<p>Settings, Team, and all daily work are inside the CRM. wp-admin is only required to install the plugin.</p></div>';
    }, 'dashicons-groups', 3);
});

/* ---------------- Private signed update checker v1.7 ---------------- */
function mycrms_update_manifest(): ?array {
    try {
        $url = trim((string) (mycrms_settings()['update_manifest_url'] ?? ''));
        $public_key = trim((string) (mycrms_settings()['update_public_key'] ?? ''));
        if ($url === '' || $public_key === '' || !str_starts_with($url, 'https://')) { return null; }
        $cached = get_transient('mycrms_update_manifest');
        if (is_array($cached)) { return $cached; }
        $response = wp_remote_get($url, ['timeout'=>5,'redirection'=>2,
            'headers'=>['Accept'=>'application/json']]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            $GLOBALS['mycrms_update_error'] = 'Could not reach the update manifest'
                . (is_wp_error($response) ? ' (' . $response->get_error_message() . ')' : ' (HTTP ' . wp_remote_retrieve_response_code($response) . ')') . '.';
            return null;
        }
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($data)) { $GLOBALS['mycrms_update_error'] = 'Update manifest returned invalid data.'; return null; }
        $version = sanitize_text_field((string) ($data['version'] ?? ''));
        $download = esc_url_raw((string) ($data['download_url'] ?? ''));
        $sha256 = strtolower(sanitize_text_field((string) ($data['sha256'] ?? '')));
        $signature = base64_decode((string) ($data['signature'] ?? ''), true);
        if (!preg_match('/^\d+\.\d+\.\d+$/', $version) || !str_starts_with($download, 'https://')
            || !preg_match('/^[a-f0-9]{64}$/', $sha256) || $signature === false) { return null; }
        $payload = $version . '|' . $download . '|' . $sha256;
        if (!function_exists('openssl_verify')
            || openssl_verify($payload, $signature, $public_key, OPENSSL_ALGO_SHA256) !== 1) {
            error_log('MyCRM update manifest signature verification failed.');
            return null;
        }
        $manifest = ['version'=>$version,'download_url'=>$download,'sha256'=>$sha256,
            'changelog'=>sanitize_textarea_field((string) ($data['changelog'] ?? ''))];
        set_transient('mycrms_update_manifest', $manifest, 6 * HOUR_IN_SECONDS);
        return $manifest;
    } catch (Throwable $e) {
        error_log('MyCRM update check failed: ' . $e->getMessage());
        return null;
    }
}
add_filter('pre_set_site_transient_update_plugins', function ($transient) {
    try {
        if (!is_object($transient)) { return $transient; }
        $manifest = mycrms_cached_update();
        if (!$manifest || !version_compare($manifest['version'], MYCRMS_VERSION, '>')) { return $transient; }
        $file = plugin_basename(MYCRMS_PATH . 'mycrm-standalone.php');
        $transient->response[$file] = (object) [
            'slug'=>'mycrm-standalone','plugin'=>$file,'new_version'=>$manifest['version'],
            'url'=>'','package'=>$manifest['download_url']];
    } catch (Throwable $e) { error_log('MyCRM update transient failed: ' . $e->getMessage()); }
    return $transient;
});
add_filter('plugins_api', function ($result, $action, $args) {
    try {
        if ($action !== 'plugin_information' || ($args->slug ?? '') !== 'mycrm-standalone') { return $result; }
        $manifest = mycrms_cached_update();
        if (!$manifest) { return $result; }
        return (object) ['name'=>mycrms_app_name(),'slug'=>'mycrm-standalone',
            'version'=>$manifest['version'],'author'=>'MyCRM',
            'sections'=>['description'=>'Private signed MyCRM update.',
                'changelog'=>nl2br(esc_html($manifest['changelog'] ?: 'See release notes.'))]];
    } catch (Throwable $e) { return $result; }
}, 10, 3);
add_filter('upgrader_pre_download', function ($reply, $package, $upgrader, $hook_extra) {
    try {
        $manifest = mycrms_available_update();
        if (!$manifest || $package !== $manifest['download_url']) { return $reply; }
        if (!function_exists('download_url')) { require_once ABSPATH . 'wp-admin/includes/file.php'; }
        if (($manifest['source'] ?? '') === 'github') {
            $tmp = wp_tempnam('mycrm-update.zip');
            $response = wp_remote_get($package, ['timeout'=>60,'stream'=>true,'filename'=>$tmp,
                'headers'=>mycrms_github_headers('application/octet-stream')]);
            if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
                @unlink($tmp);
                return new WP_Error('mycrms_github_download', 'GitHub release download failed. Check the token and release asset.');
            }
            $file = $tmp;
        } else {
            $file = download_url($package, 60);
        }
        if (is_wp_error($file)) { return $file; }
        if (empty($manifest['sha256'])) {
            @unlink($file);
            return new WP_Error('mycrms_checksum', 'This release has no .sha256 asset. Attach mycrm-standalone-X.Y.Z.zip.sha256 to the GitHub Release. Update stopped.');
        }
        if (!hash_equals($manifest['sha256'], hash_file('sha256', $file))) {
            @unlink($file);
            return new WP_Error('mycrms_checksum', 'MyCRM update checksum verification failed. Update stopped.');
        }
        update_option('mycrms_previous_version', MYCRMS_VERSION);
        return $file;
    } catch (Throwable $e) {
        return new WP_Error('mycrms_update', 'MyCRM update verification failed. Update stopped.');
    }
}, 10, 4);

/* ---------------- GitHub private release updater v1.7.1 ---------------- */
/* GitHub requests: force IPv4. On macOS (Local) PHP-FPM, the IPv4+IPv6 DNS lookup for hosts without AAAA
   records (github.com, api.github.com) aborts the worker with SIGABRT, which the browser sees as a 502. */
add_action('http_api_curl', function ($handle, $args = [], $url = '') {
    $host = strtolower((string) wp_parse_url((string) $url, PHP_URL_HOST));
    if ($host !== '' && (str_ends_with($host, 'github.com') || str_ends_with($host, 'githubusercontent.com'))
        && defined('CURL_IPRESOLVE_V4')) {
        curl_setopt($handle, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
    }
}, 10, 3);
function mycrms_safe_get(string $url, array $args) { return wp_remote_get($url, $args); }
function mycrms_github_headers(string $accept = 'application/vnd.github+json'): array {
    $token = defined('MYCRM_GITHUB_TOKEN') ? (string) MYCRM_GITHUB_TOKEN : trim((string) (mycrms_settings()['github_token'] ?? ''));
    $headers = ['Accept'=>$accept,'X-GitHub-Api-Version'=>'2022-11-28','User-Agent'=>'MyCRM-Updater'];
    if ($token !== '') { $headers['Authorization'] = 'Bearer ' . $token; }
    return $headers;
}
function mycrms_github_release(): ?array {
    try {
        $repo = trim((string) (mycrms_settings()['github_repo'] ?? 'DevlopersField/mycro'));
        if (!preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repo)) { return null; }
        $cached = get_transient('mycrms_github_release');
        if (is_array($cached)) { return $cached; }
        // List releases (not /latest): app releases (tag app-v*) must never hide plugin releases (tag v*).
        $response = mycrms_safe_get('https://api.github.com/repos/' . $repo . '/releases?per_page=20', [
            'timeout'=>5,'redirection'=>2,'headers'=>mycrms_github_headers()]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            $code = is_wp_error($response) ? 0 : wp_remote_retrieve_response_code($response);
            $GLOBALS['mycrms_update_error'] = 'Could not check GitHub for updates'
                . (is_wp_error($response) ? ' (' . $response->get_error_message() . ')'
                    : ' (HTTP ' . $code . ($code === 404 ? ' - no release found, or repo is private and needs a token in Settings > Advanced' : '') . ')')
                . '. Current version v' . MYCRMS_VERSION . ' is unchanged.';
            set_transient('mycrms_github_release', ['version'=>'0.0.0'], 5 * MINUTE_IN_SECONDS);
            return null;
        }
        $list = json_decode(wp_remote_retrieve_body($response), true);
        $data = null; $best = '0.0.0';
        foreach ((array) $list as $cand) {
            if (!is_array($cand) || !empty($cand['draft']) || !empty($cand['prerelease'])) { continue; }
            $tag = (string) ($cand['tag_name'] ?? '');
            if (!preg_match('/^v(\d+\.\d+\.\d+)$/', $tag, $tm)) { continue; } // plugin releases only
            if (version_compare($tm[1], $best, '>')) { $best = $tm[1]; $data = $cand; }
        }
        if (!is_array($data)) { return null; }
        $version = $best;
        $zip = null; $checksum = null;
        foreach ((array) ($data['assets'] ?? []) as $asset) {
            $name = strtolower((string) ($asset['name'] ?? ''));
            if (str_ends_with($name, '.zip')) { $zip = $asset; }
            if (str_ends_with($name, '.sha256')) { $checksum = $asset; }
        }
        if (!$zip || empty($zip['url'])) { return null; }
        $sha256 = '';
        if ($checksum && !empty($checksum['url'])) {
            $sum_response = mycrms_safe_get($checksum['url'], ['timeout'=>5,'redirection'=>2,
                'headers'=>mycrms_github_headers('application/octet-stream')]);
            if (!is_wp_error($sum_response) && wp_remote_retrieve_response_code($sum_response) === 200
                && preg_match('/\b[a-f0-9]{64}\b/i', wp_remote_retrieve_body($sum_response), $m)) {
                $sha256 = strtolower($m[0]);
            }
        }
        $release = ['version'=>$version,'download_url'=>esc_url_raw($zip['url']),
            'sha256'=>$sha256,'changelog'=>sanitize_textarea_field((string) ($data['body'] ?? '')),
            'source'=>'github'];
        set_transient('mycrms_github_release', $release, 6 * HOUR_IN_SECONDS);
        return $release;
    } catch (Throwable $e) {
        error_log('MyCRM GitHub update check failed: ' . $e->getMessage());
        return null;
    }
}
function mycrms_available_update(): ?array {
    $github = mycrms_github_release();
    if ($github && version_compare($github['version'], MYCRMS_VERSION, '>')) { return $github; }
    // Fall back to the signed manifest only when GitHub could not be checked.
    if (!empty($GLOBALS['mycrms_update_error'])
        && trim((string) (mycrms_settings()['update_manifest_url'] ?? '')) !== '') {
        $manifest = mycrms_update_manifest();
        if ($manifest) { $manifest['source'] = 'manifest'; return $manifest; }
    }
    return null;
}
add_action('wp_ajax_mycrms_check_updates', function () {
    try {
        check_ajax_referer('mycrms_check_updates');
        if (mycrms_level() !== 1) { wp_send_json_error(['message'=>'Owner only.'], 403); }
        delete_transient('mycrms_github_release'); delete_transient('mycrms_update_manifest');
        $GLOBALS['mycrms_update_error'] = '';
        $update = mycrms_available_update();
        if (!$update && !empty($GLOBALS['mycrms_update_error'])) {
            wp_send_json_error(['message'=>(string) $GLOBALS['mycrms_update_error'],
                'current'=>MYCRMS_VERSION], 200);
        }
        wp_send_json_success(['current'=>MYCRMS_VERSION,
            'latest'=>$update['version'] ?? MYCRMS_VERSION,
            'message'=>$update && version_compare($update['version'], MYCRMS_VERSION, '>')
                ? 'Update available: v' . $update['version']
                : 'No newer release found. Current version is v' . MYCRMS_VERSION . '.',
            'available'=>!!($update && version_compare($update['version'], MYCRMS_VERSION, '>'))]);
    } catch (Throwable $e) {
        error_log('MyCRM AJAX update check failed: ' . $e->getMessage());
        wp_send_json_error(['message'=>'Update check failed safely. Try again.'], 200);
    }
});

function mycrms_cached_update(): ?array {
    try {
        foreach (['mycrms_github_release','mycrms_update_manifest'] as $key) {
            $cached = get_transient($key);
            if (is_array($cached) && !empty($cached['version'])
                && version_compare($cached['version'], MYCRMS_VERSION, '>')) { return $cached; }
        }
    } catch (Throwable $e) { error_log('MyCRM cached update check failed: ' . $e->getMessage()); }
    return null;
}

add_filter('site_transient_update_plugins', function ($transient) {
    try {
        if (!is_object($transient)) { $transient = new stdClass(); }
        if (!isset($transient->response) || !is_array($transient->response)) { $transient->response = []; }
        $manifest = mycrms_cached_update();
        if ($manifest && version_compare($manifest['version'], MYCRMS_VERSION, '>')) {
            $file = plugin_basename(MYCRMS_PATH . 'mycrm-standalone.php');
            $transient->response[$file] = (object) ['slug'=>'mycrm-standalone','plugin'=>$file,
                'new_version'=>$manifest['version'],'url'=>'','package'=>$manifest['download_url']];
            $transient->checked[$file] = MYCRMS_VERSION;
        }
    } catch (Throwable $e) { error_log('MyCRM update transient read failed: ' . $e->getMessage()); }
    return $transient;
});

add_action('mycrms_daily_update_check', function () {
    try { mycrms_available_update(); } catch (Throwable $e) { error_log('MyCRM async update check failed: ' . $e->getMessage()); }
});
add_action('init', function () {
    try {
        if (!wp_next_scheduled('mycrms_daily_update_check')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'mycrms_daily_update_check');
        }
    } catch (Throwable $e) { error_log('MyCRM update cron schedule failed: ' . $e->getMessage()); }
});

add_filter('http_request_timeout', function ($timeout, $url = '') {
    return (is_string($url) && str_contains($url, 'api.github.com')) ? 5 : $timeout;
}, 10, 2);

function mycrms_cal_rows(string $from, string $to): array {
    global $wpdb;
    [$sw, $sp] = mycrms_scope_where('l');
    $L = mycrms_table('leads');
    $out = ['fu'=>[],'sv'=>[],'cl'=>[],'nl'=>[]];
    $q = function (string $sql, array $args) use ($wpdb) { return $wpdb->get_results($wpdb->prepare($sql, $args)); };
    foreach ($q('SELECT f.due_at t, f.title, f.status, l.id lid, l.name FROM ' . mycrms_table('followups') . " f JOIN $L l ON l.id=f.lead_id WHERE f.due_at>=%s AND f.due_at<%s AND $sw ORDER BY f.due_at LIMIT 1500", array_merge([$from, $to], $sp)) as $r) {
        if (str_starts_with((string) $r->title, 'Site visit')) { continue; } // shown as a site-visit item
        $out['fu'][substr($r->t, 0, 10)][] = $r; }
    foreach ($q("SELECT l.site_visit_at t, l.id lid, l.name FROM $L l WHERE l.site_visit_at>=%s AND l.site_visit_at<%s AND $sw ORDER BY l.site_visit_at LIMIT 1500", array_merge([$from, $to], $sp)) as $r) { $out['sv'][substr($r->t, 0, 10)][] = $r; }
    foreach ($q('SELECT c.called_at t, c.direction, c.disposition, c.duration_seconds, l.id lid, l.name FROM ' . mycrms_table('calls') . " c JOIN $L l ON l.id=c.lead_id WHERE c.called_at>=%s AND c.called_at<%s AND $sw ORDER BY c.called_at LIMIT 1500", array_merge([$from, $to], $sp)) as $r) { $out['cl'][substr($r->t, 0, 10)][] = $r; }
    foreach ($q("SELECT DATE(l.created_at) d, COUNT(*) c FROM $L l WHERE l.created_at>=%s AND l.created_at<%s AND $sw GROUP BY DATE(l.created_at)", array_merge([$from, $to], $sp)) as $r) { $out['nl'][$r->d] = (int) $r->c; }
    return $out;
}
function mycrms_render_calendar(): void {
    try {
        $today = current_time('Y-m-d');
        $uid = get_current_user_id();
        $view = mycrms_request_key($_GET, 'view', '');
        if (!in_array($view, ['week','month'], true)) { $view = get_user_meta($uid, 'mycrm_cal_view', true); }
        if (isset($_GET['month']) && preg_match('/^\d{4}-\d{2}$/', (string) $_GET['month']) && !isset($_GET['date'])) { $_GET['date'] = $_GET['month'] . '-01'; $view = 'month'; }
        if (!in_array($view, ['week','month'], true)) { $view = 'week'; }
        if (isset($_GET['view']) && in_array($_GET['view'], ['week','month'], true)) { update_user_meta($uid, 'mycrm_cal_view', $view); }
        $date = mycrms_request_text($_GET, 'date', $today);
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$dt || $dt->format('Y-m-d') !== $date) { $date = $today; $dt = new DateTimeImmutable($today); }
        $link = fn(string $v, string $d) => esc_url(add_query_arg(['view'=>$v,'date'=>$d, 'month'=>false]) . '#cal');
        if ($view === 'week') {
            $first = $dt->modify('monday this week'); if ($dt->format('N') === '7') { $first = $dt->modify('-6 days'); }
            $from = $first->format('Y-m-d'); $to = $first->modify('+7 days')->format('Y-m-d');
            $title = $first->format('j M') . ' – ' . $first->modify('+6 days')->format('j M Y');
            $prev = $first->modify('-7 days')->format('Y-m-d'); $next = $first->modify('+7 days')->format('Y-m-d');
        } else {
            $first = $dt->modify('first day of this month');
            $from = $first->format('Y-m-d'); $to = $first->modify('+1 month')->format('Y-m-d');
            $title = $first->format('F Y');
            $prev = $first->modify('-1 month')->format('Y-m-d'); $next = $first->modify('+1 month')->format('Y-m-d');
        }
        $rows = mycrms_cal_rows($from, $to);
        echo '<div class="card cal-card" id="cal"><div class="cal-bar"><h2>' . esc_html($title) . '</h2><div class="cal-ctl">'
            . '<span class="seg" role="group" aria-label="Calendar view"><a class="seg-btn' . ($view === 'week' ? ' on' : '') . '" href="' . $link('week', $date) . '">Week</a><a class="seg-btn' . ($view === 'month' ? ' on' : '') . '" href="' . $link('month', $date) . '">Month</a></span>'
            . '<span class="seg"><a class="seg-btn" href="' . $link($view, $prev) . '" aria-label="Previous">&larr;</a><a class="seg-btn" href="' . $link($view, $today) . '">Today</a><a class="seg-btn" href="' . $link($view, $next) . '" aria-label="Next">&rarr;</a></span>'
            . '<form class="cal-jump" method="get" action="' . esc_url(remove_query_arg(['date','month','view'])) . '#cal"><input type="hidden" name="view" value="' . esc_attr($view) . '">'
            . '<input type="date" name="date" value="' . esc_attr($date) . '" aria-label="Jump to date"><button class="btn btn-small btn-ghost" type="submit">Go</button></form></div></div>'
            . '<p class="cal-legend"><span class="cal-chip fu">Follow-up</span><span class="cal-chip sv">Site visit</span><span class="cal-chip cl">Call</span><span class="cal-chip nl">New leads</span></p>';
        $lead = fn($r) => esc_url(mycrms_url('leads/' . (int) $r->lid));
        $tm = fn($t) => esc_html(date('g:i a', strtotime($t)));
        if ($view === 'week') {
            echo '<div class="cal-week">';
            for ($i = 0; $i < 7; $i++) {
                $d = $first->modify("+$i days")->format('Y-m-d');
                $items = [];
                foreach ($rows['fu'][$d] ?? [] as $r) { $items[] = [$r->t, '<a class="cal-item fu' . ($r->status === 'done' ? ' done' : '') . '" href="' . $lead($r) . '"><b>' . $tm($r->t) . '</b> ' . esc_html($r->title ?: 'Follow-up') . '<small>' . esc_html($r->name) . '</small></a>']; }
                foreach ($rows['sv'][$d] ?? [] as $r) { $items[] = [$r->t, '<a class="cal-item sv" href="' . $lead($r) . '"><b>' . $tm($r->t) . '</b> Site visit<small>' . esc_html($r->name) . '</small></a>']; }
                foreach ($rows['cl'][$d] ?? [] as $r) { $items[] = [$r->t, '<a class="cal-item cl" href="' . $lead($r) . '"><b>' . $tm($r->t) . '</b> ' . esc_html(ucfirst((string) $r->direction)) . ' call · ' . (int) round($r->duration_seconds / 60) . ' min<small>' . esc_html($r->name) . '</small></a>']; }
                usort($items, fn($a, $b) => strcmp($a[0], $b[0]));
                echo '<div class="cal-col' . ($d === $today ? ' today' : '') . ($d < $today ? ' past' : '') . '"><div class="cal-col-head"><span>' . esc_html($first->modify("+$i days")->format('D')) . '</span><strong>' . esc_html($first->modify("+$i days")->format('j')) . '</strong></div>';
                if (!empty($rows['nl'][$d])) { echo '<a class="cal-item nl" href="' . esc_url(mycrms_url('leads', ['sort'=>'newest'])) . '">' . (int) $rows['nl'][$d] . ' new lead' . ($rows['nl'][$d] > 1 ? 's' : '') . '</a>'; }
                foreach ($items as $it) { echo $it[1]; }
                if (!$items && empty($rows['nl'][$d])) { echo '<p class="cal-none">—</p>'; }
                echo '</div>';
            }
            echo '</div>';
        } else {
            echo '<div class="calendar-grid">';
            foreach (['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $wd) { echo '<div class="calendar-head">' . $wd . '</div>'; }
            for ($k = 0; $k < (int) $first->format('N') - 1; $k++) { echo '<div class="calendar-blank"></div>'; }
            $days = (int) $first->format('t');
            for ($i = 1; $i <= $days; $i++) {
                $d = $first->format('Y-m-') . sprintf('%02d', $i);
                $chips = '';
                foreach ([['Follow-ups',count($rows['fu'][$d] ?? []),'fu'],['Visits',count($rows['sv'][$d] ?? []),'sv'],['Calls',count($rows['cl'][$d] ?? []),'cl'],['New',(int) ($rows['nl'][$d] ?? 0),'nl']] as [$lab,$n,$cls]) {
                    if ($n > 0) { $chips .= '<span class="cal-chip ' . $cls . '">' . esc_html($lab) . ' ' . $n . '</span>'; }
                }
                echo '<a class="calendar-day' . ($d === $today ? ' today' : '') . ($d < $today ? ' past' : '') . '" href="' . $link('week', $d) . '"><strong>' . $i . '</strong>' . $chips . '</a>';
            }
            echo '</div>';
        }
        echo '</div>';
    } catch (Throwable $e) { error_log('MyCRM calendar failed: ' . $e->getMessage()); }
}

add_action('admin_post_mycrms_calendar_ics', function () {
    try {
        if (!is_user_logged_in() || !mycrms_can_use() || mycrms_level() === 5) { wp_die('Not allowed.', '', 403); }
        global $wpdb;
        [$sw, $sp] = mycrms_scope_where('l');
        $rows = $wpdb->get_results($wpdb->prepare('SELECT f.id,f.title,f.due_at,l.name FROM ' . mycrms_table('followups') . ' f JOIN ' . mycrms_table('leads') . " l ON l.id=f.lead_id WHERE f.status='pending' AND f.title NOT LIKE 'Site visit%' AND $sw ORDER BY f.due_at LIMIT 500", $sp));
        $visits = $wpdb->get_results($wpdb->prepare('SELECT l.id,l.name,l.site_visit_at FROM ' . mycrms_table('leads') . " l WHERE l.site_visit_at >= %s AND $sw ORDER BY l.site_visit_at LIMIT 500", array_merge([current_time('Y-m-d 00:00:00')], $sp)));
        nocache_headers();
        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: attachment; filename="mycrm-calendar.ics"');
        $utc = fn($t) => (new DateTimeImmutable((string) $t, wp_timezone()))->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
        $esc = fn($t) => str_replace(["\\", ';', ',', "\r", "\n"], ["\\\\", '\\;', '\\,', ' ', ' '], (string) $t);
        echo "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//MyCRM//EN\r\n";
        foreach ((array)$visits as $v) {
            echo "BEGIN:VEVENT\r\nUID:visit-" . (int)$v->id . "@mycrm\r\nDTSTAMP:" . gmdate('Ymd\THis\Z') . "\r\nDTSTART:" . $utc($v->site_visit_at) . "\r\nSUMMARY:" . $esc('Site visit - ' . $v->name) . "\r\nEND:VEVENT\r\n";
        }
        foreach ((array)$rows as $r) {
            echo "BEGIN:VEVENT\r\nUID:followup-" . (int)$r->id . "@mycrm\r\nDTSTAMP:" . gmdate('Ymd\THis\Z') . "\r\nDTSTART:" . $utc($r->due_at) . "\r\nSUMMARY:" . $esc($r->title . ' - ' . $r->name) . "\r\nEND:VEVENT\r\n";
        }
        echo "END:VCALENDAR\r\n"; exit;
    } catch (Throwable $e) { error_log('MyCRM ICS failed: ' . $e->getMessage()); wp_die('Calendar export failed safely.'); }
});


/* ---------------- Call recording companion (v1.9.0) ---------------- */
function mycrms_throttle(string $key, int $max, int $window): bool {
    $k = 'mycrms_thr_' . substr(md5($key), 0, 24);
    $n = (int) get_transient($k);
    if ($n >= $max) { return false; }
    set_transient($k, $n + 1, $window);
    return true;
}
function mycrms_recording_exts(): array { return ['mp3','m4a','wav','ogg','amr','aac','3gp','opus']; }
function mycrms_device_config(): array {
    $s = mycrms_settings();
    return ['recording_path'=>$s['recording_path'],'max_upload_bytes'=>mycrms_max_upload(),
        'allowed_types'=>mycrms_recording_exts(),
        'upload_endpoint'=>rest_url('mycrm/v1/devices/recordings/upload'),
        'call_events_endpoint'=>rest_url('mycrm/v1/devices/call-events')];
}
function mycrms_recording_dir(): string {
    $u = wp_upload_dir();
    $dir = trailingslashit($u['basedir']) . 'mycrm-private/recordings';
    if (!is_dir($dir)) { wp_mkdir_p($dir); }
    foreach ([dirname($dir) . '/index.php', $dir . '/index.php'] as $g) { if (!file_exists($g)) { @file_put_contents($g, "<?php // Silence is golden.\n"); } }
    if (!file_exists(dirname($dir) . '/.htaccess')) { @file_put_contents(dirname($dir) . '/.htaccess', "Require all denied\nDeny from all\n"); }
    return $dir;
}
function mycrms_recording_mimes(): array {
    return ['mp3'=>'audio/mpeg','m4a'=>'audio/mp4','wav'=>'audio/wav','ogg'=>'audio/ogg','opus'=>'audio/ogg',
        'amr'=>'audio/amr','aac'=>'audio/aac','3gp'=>'audio/3gpp'];
}
/** Validate + move an uploaded audio file into private storage and link it to a call. */
function mycrms_store_recording(int $call_id, array $file) {
    global $wpdb;
    if ((int) ($file['size'] ?? 0) <= 0 || (int) $file['size'] > mycrms_max_upload()) {
        return new WP_Error('mycrms_rec_size','Recording must be between 1 byte and 25 MB.');
    }
    $ext = strtolower(pathinfo(sanitize_file_name((string) ($file['name'] ?? '')), PATHINFO_EXTENSION));
    if (!in_array($ext, mycrms_recording_exts(), true)) {
        return new WP_Error('mycrms_rec_type','Allowed types: ' . implode(', ', mycrms_recording_exts()) . '.');
    }
    $mime = function_exists('finfo_open') ? (string) finfo_file(finfo_open(FILEINFO_MIME_TYPE), $file['tmp_name']) : '';
    if ($mime !== '' && !preg_match('#^(audio/|video/mp4|video/3gpp|application/ogg|application/octet-stream)#', $mime)) {
        return new WP_Error('mycrms_rec_mime','The file is not an audio recording.');
    }
    $dir = mycrms_recording_dir();
    $name = $call_id . '-' . wp_generate_password(20, false, false) . '.' . $ext;
    if (!@move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        return new WP_Error('mycrms_rec_move','Could not store the recording.');
    }
    $old = (string) $wpdb->get_var($wpdb->prepare('SELECT recording_file FROM ' . mycrms_table('calls') . ' WHERE id=%d',$call_id));
    $wpdb->update(mycrms_table('calls'),['recording_file'=>$name,
        'recording_url'=>admin_url('admin-post.php?action=mycrms_recording&call=' . $call_id)],['id'=>$call_id]);
    if ($old !== '' && basename($old) === $old && is_file($dir . '/' . $old)) { @unlink($dir . '/' . $old); }
    return $name;
}
/** Authenticated, ownership-checked audio player with Range support. */
add_action('admin_post_mycrms_recording', function () {
    if (!is_user_logged_in() || !mycrms_can_use() || mycrms_level() === 5) { wp_die('Not allowed.', '', 403); }
    global $wpdb;
    $call = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('calls') . ' WHERE id=%d', (int) ($_GET['call'] ?? 0)));
    if (!$call || $call->recording_file === '') { wp_die('Recording not found.', '', 404); }
    $lead = (int) $call->lead_id ? mycrms_get_lead((int) $call->lead_id) : null;
    $ok = mycrms_level() <= 2 || ($lead ? mycrms_can_access_lead($lead) : (int) $call->user_id === get_current_user_id());
    if (!$ok) { wp_die('You cannot access this recording.', '', 403); }
    $dir = realpath(mycrms_recording_dir());
    $path = $dir ? realpath($dir . '/' . basename($call->recording_file)) : false;
    if (!$path || strpos($path, $dir . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) { wp_die('Recording file is missing.', '', 404); }
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if (empty($_SERVER['HTTP_RANGE']) || strpos((string) $_SERVER['HTTP_RANGE'], 'bytes=0-') === 0) { mycrms_audit('recording_played', 'call', (int) $call->id); }
    $size = filesize($path); $start = 0; $end = $size - 1;
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: ' . (mycrms_recording_mimes()[$ext] ?? 'application/octet-stream'));
    header('X-Content-Type-Options: nosniff'); header('Accept-Ranges: bytes');
    header('Cache-Control: private, max-age=0, no-store');
    header('Content-Disposition: inline; filename="call-' . (int) $call->id . '.' . $ext . '"');
    if (!empty($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', (string) $_SERVER['HTTP_RANGE'], $m)) {
        if ($m[1] !== '') { $start = (int) $m[1]; }
        if ($m[2] !== '') { $end = min($end, (int) $m[2]); }
        if ($m[1] === '' && $m[2] !== '') { $start = max(0, $size - (int) $m[2]); $end = $size - 1; }
        if ($start > $end || $start >= $size) { http_response_code(416); header('Content-Range: bytes */' . $size); exit; }
        http_response_code(206); header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
    }
    header('Content-Length: ' . ($end - $start + 1));
    $fh = fopen($path, 'rb'); fseek($fh, $start); $left = $end - $start + 1;
    while ($left > 0 && !feof($fh)) { $chunk = fread($fh, min(8192, $left)); echo $chunk; $left -= strlen($chunk); flush(); }
    fclose($fh); exit;
});
add_action('admin_post_mycrms_revoke_device', function () {
    mycrms_check_nonce('mycrms_revoke_device');
    global $wpdb;
    $d = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('devices') . ' WHERE id=%d', (int) ($_POST['device_id'] ?? 0)));
    if (!$d || (mycrms_level() > 2 && (int) $d->user_id !== get_current_user_id())) { wp_die('Not allowed.', '', 403); }
    $wpdb->update(mycrms_table('devices'),['status'=>'revoked','token_hash'=>'','pairing_code_hash'=>'','updated_at'=>mycrms_now()],['id'=>(int) $d->id]);
    mycrms_audit('device_revoked','device',(int) $d->id);
    mycrms_notice_redirect('call-app','Device disconnected. It can no longer upload data.');
});
function mycrms_ago(?string $dt): string {
    if (!$dt) { return 'never'; }
    $diff = current_time('timestamp') - strtotime($dt);
    if ($diff < 90) { return 'just now'; }
    if ($diff < 3600) { return floor($diff / 60) . ' min ago'; }
    if ($diff < 86400) { return floor($diff / 3600) . ' h ago'; }
    return floor($diff / 86400) . ' d ago';
}
function mycrms_page_call_app(): void {
    global $wpdb;
    $s = mycrms_settings(); $level = mycrms_level(); $me = get_current_user_id();
    $where = $level <= 2 ? '1=1' : $wpdb->prepare('d.user_id=%d', $me);
    $devices = $wpdb->get_results('SELECT d.* FROM ' . mycrms_table('devices') . " d WHERE $where AND d.status IN ('active','pending','revoked') ORDER BY d.id DESC LIMIT 50");
    $code = get_transient('mycrms_pair_show_' . $me);
    $active = 0; foreach ($devices as $d) { if ($d->status === 'active') { $active++; } }
    echo '<div class="page-head"><div><h1>Mobile App</h1><p class="subtitle">Install the CRM on your phone and connect the call-recording app so calls and recordings land on the lead timeline.</p></div>'
        . '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('guide') . '#call-app') . '">Open Guide</a></div>';
    if (!is_ssl() && !in_array(wp_parse_url(home_url(), PHP_URL_HOST), ['localhost','127.0.0.1'], true) && !str_ends_with((string) wp_parse_url(home_url(), PHP_URL_HOST), '.local')) {
        echo '<div class="guide-note">This site is not using HTTPS. The phone app sends its token and recordings over the network — enable HTTPS before real use.</div>';
    }
    $apk = mycrms_apk_info() ? mycrms_url('app.apk') : (string) $s['apk_url'];
    $presets = ['Samsung'=>'/storage/emulated/0/Recordings/Call','Xiaomi / Redmi / Poco'=>'/storage/emulated/0/MIUI/sound_recorder/call_rec','Google Dialer / Pixel'=>'/storage/emulated/0/Recordings','OnePlus / Oppo / Realme'=>'/storage/emulated/0/Music/Recordings/Call Recordings','Vivo / iQOO'=>'/storage/emulated/0/Record/Call'];
    $pair_link = $code ? 'mycrmapp://pair?server=' . rawurlencode(home_url('/')) . '&code=' . rawurlencode($code) : '';
    echo '<div class="grid-2 steps-grid">';
    // Get the app
    echo '<section class="card step"><h2>1. Get the app</h2>'
        . '<h3>CRM app (all features)</h3><p class="muted">Works on any phone, nothing to download. Built for small screens.</p>'
        . '<p><button class="btn" type="button" data-install-app hidden>Install CRM app</button> '
        . '<span class="muted" data-install-hint>Android: Chrome menu → <strong>Install app</strong>. iPhone: Share → <strong>Add to Home Screen</strong>.</span></p>'
        . '<h3>Call-recording app (Android APK)</h3>';
    if ($apk !== '') {
        $msg = 'Install the ' . mycrms_app_name() . ' call app on your phone: ' . $apk;
        echo '<p class="muted">Logs calls and uploads recordings to the lead timeline. Android may ask you to allow installs from this source.</p>'
            . '<p class="btn-row"><a class="btn" href="' . esc_url($apk) . '" rel="noopener">Download APK</a>'
            . '<button class="btn btn-ghost" type="button" data-share-title="' . esc_attr(mycrms_app_name() . ' call app') . '" data-share-url="' . esc_attr($apk) . '" data-share-text="' . esc_attr($msg) . '">Share</button>'
            . '<a class="btn btn-ghost" target="_blank" rel="noopener" href="' . esc_url('https://wa.me/?text=' . rawurlencode($msg)) . '">WhatsApp</a></p>'
            . '<label>APK link<span class="secret-field"><input id="apk-link" readonly value="' . esc_attr($apk) . '"><button class="btn btn-ghost btn-small" type="button" data-copy-target="apk-link">Copy</button></span></label>';
    } else {
        echo '<p class="muted">The APK is not published yet. Download, Share and WhatsApp buttons appear here once the link is added.</p>' . ($level === 1
            ? '<p><a class="btn btn-ghost" href="' . esc_url(mycrms_url('settings')) . '">Upload the APK in Settings → Mobile App</a></p>'
            : '<p class="muted">Ask the Owner to upload the APK.</p>');
    }
    echo '</section>';
    // Connect
    echo '<section class="card step"><h2>2. Connect this phone</h2>';
    if ($code) {
        echo '<p class="muted">Enter in the app (valid 15 minutes, one use). Or open the link on the phone with the app installed.</p>'
            . '<label>Server address' . mycrms_help('app.server') . '<span class="secret-field"><input id="app-server" readonly value="' . esc_attr(home_url('/')) . '">'
            . '<button class="btn btn-ghost btn-small" type="button" data-copy-target="app-server">Copy</button></span></label>'
            . '<label>Pairing code' . mycrms_help('app.pairing') . '<span class="secret-field"><input id="app-code" readonly class="pair-code" value="' . esc_attr($code) . '">'
            . '<button class="btn btn-ghost btn-small" type="button" data-copy-target="app-code">Copy</button></span></label>'
            . '<p class="btn-row"><a class="btn" href="' . esc_url($pair_link) . '">Open app and connect</a>'
            . '<button class="btn btn-ghost" type="button" data-share-title="Connect phone" data-share-url="' . esc_attr($pair_link) . '" data-share-text="' . esc_attr('Connect your phone to ' . mycrms_app_name() . ' (valid 15 min, one use): ' . $pair_link) . '">Share pairing link</button></p>';
    }
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="mycrms_pairing_code">';
    wp_nonce_field('mycrms_pairing_code');
    echo '<label>Phone name<input name="device_label" maxlength="60" placeholder="e.g. Ravi — Samsung A54"></label>';
    if ($level <= 2) {
        $opts = [];
        foreach (get_users(['role__in'=>['crm_owner','crm_manager','crm_team_leader','crm_sales','administrator'],'orderby'=>'display_name']) as $u) {
            if (get_user_meta($u->ID, 'mycrm_active', true) !== '0') { $opts[$u->ID] = $u->display_name; }
        }
        echo '<label>Connect for user'; mycrms_select('for_user', $opts, (string) $me); echo '</label>';
    }
    echo '<button class="btn" type="submit">' . ($code ? 'Generate a new code' : 'Generate pairing code') . '</button></form></section>';
    // Recording path
    echo '<section class="card step" id="recording-folder"><h2>3. Recording folder</h2>'
        . '<p class="muted">The folder on the phone where call recordings are saved. The app watches it and uploads each new file.</p>';
    if ($level === 1) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="mycrms_save_app_path">';
        wp_nonce_field('mycrms_save_app_path');
        echo '<label>Folder on the phone<input id="app-path" name="recording_path" maxlength="200" value="' . esc_attr($s['recording_path']) . '"></label>'
            . '<div class="chip-row" role="group" aria-label="Pick your phone brand">';
        foreach ($presets as $brand => $path) { echo '<button type="button" class="chip" data-path-set="' . esc_attr($path) . '">' . esc_html($brand) . '</button>'; }
        echo '</div><p class="btn-row"><button class="btn" type="submit">Save folder</button>'
            . '<button class="btn btn-ghost" type="button" data-copy-target="app-path">Copy</button></p></form>';
    } else {
        echo '<label>Folder on the phone<span class="secret-field"><input id="app-path" readonly value="' . esc_attr($s['recording_path']) . '">'
            . '<button class="btn btn-ghost btn-small" type="button" data-copy-target="app-path">Copy</button></span></label>';
    }
    echo '<details><summary>Not sure which folder? Common ones by brand</summary><div class="table-wrap"><table class="table"><tbody>';
    foreach ($presets as $brand => $path) { echo '<tr><td>' . esc_html($brand) . '</td><td><code>' . esc_html($path) . '</code></td></tr>'; }
    echo '</tbody></table></div><p class="muted">Open the phone’s Files app, find where the newest call recording is, and use that exact folder. Turn on call recording in the phone dialer first.</p></details></section>';
    // Verify
    echo '<section class="card step"><h2>4. Verify</h2>'
        . '<p><span class="badge ' . ($active ? 'status-available' : 'stage-attempted') . '">' . ($active ? $active . ' phone(s) connected' : 'No phone connected yet') . '</span></p>'
        . '<p class="muted">Make a test call. Within about a minute it shows in <a href="' . esc_url(mycrms_url('calls')) . '">Call Reports</a> and on the lead timeline, with an audio player once the recording uploads.</p></section>';
    // How-to
    echo '<section class="card step" style="grid-column:1/-1"><h2>How to connect — step by step</h2><ol>'
        . '<li>On the phone, turn on <strong>call recording</strong> in the dialer app (Phone → Settings → Call recording).</li>'
        . '<li>Install the <strong>call-recording app</strong> (Download APK above). Allow “install unknown apps” for your browser once.</li>'
        . '<li>On this page press <strong>Generate pairing code</strong>.</li>'
        . '<li>In the app: enter the <strong>server address</strong> and <strong>pairing code</strong>, or tap <strong>Open app and connect</strong> on the phone.</li>'
        . '<li>In the app set the <strong>recording folder</strong> from step 3, and allow <em>Phone</em>, <em>Call log</em> and <em>Files / Audio</em>.</li>'
        . '<li>Set the app’s battery mode to <strong>Unrestricted</strong> so it keeps uploading.</li>'
        . '<li>Make a test call. The phone must show here as <strong>Active</strong> under Connected phones.</li></ol>'
        . '<p><a class="btn btn-ghost" href="' . esc_url(mycrms_url('guide') . '#call-app') . '">Full mobile app guide</a></p></section>';
    echo '</div>';
    echo '<section class="card"><h2>Connected phones</h2>';
    if (!$devices) { echo '<p class="muted">No phones yet. Generate a pairing code in step 2.</p>'; }
    else {
        echo '<div class="table-wrap"><table class="table"><thead><tr><th>Phone</th><th>User</th><th>Status</th><th>Last seen</th><th></th></tr></thead><tbody>';
        foreach ($devices as $d) {
            $cls = $d->status === 'active' ? 'status-available' : ($d->status === 'pending' ? 'stage-attempted' : 'stage-rejected');
            echo '<tr><td>' . esc_html($d->name) . '</td><td>' . esc_html(mycrms_user_name((int) $d->user_id)) . '</td><td><span class="badge ' . $cls . '">' . esc_html(ucfirst($d->status)) . '</span></td><td>' . esc_html(mycrms_ago($d->last_seen_at)) . '</td><td>';
            if ($d->status !== 'revoked') {
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" onsubmit="return confirm(\'Disconnect this phone?\')"><input type="hidden" name="action" value="mycrms_revoke_device"><input type="hidden" name="device_id" value="' . (int) $d->id . '">';
                wp_nonce_field('mycrms_revoke_device');
                echo '<button class="btn btn-ghost btn-small" type="submit">Disconnect</button></form>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</section>';
    [$sw, $sp] = mycrms_scope_where('l');
    $recs = $wpdb->get_results($wpdb->prepare('SELECT c.*, l.name lead_name FROM ' . mycrms_table('calls') . ' c LEFT JOIN ' . mycrms_table('leads')
        . " l ON l.id=c.lead_id WHERE c.recording_file<>'' AND ($sw OR c.user_id=%d) ORDER BY c.id DESC LIMIT 10", array_merge($sp, [$me])));
    echo '<section class="card"><h2>Latest phone recordings</h2>';
    if (!$recs) { echo '<p class="muted">Recordings uploaded by the app will appear here.</p>'; }
    foreach ($recs as $r) {
        echo '<div class="list-row"><div><strong>' . esc_html($r->lead_name ?: 'Unmatched number') . '</strong><small class="muted">'
            . esc_html(mycrms_dt($r->called_at)) . ' · ' . esc_html(mycrms_user_name((int) $r->user_id)) . ' · ' . (int) round($r->duration_seconds / 60) . ' min</small></div>'
            . '<audio controls preload="none" src="' . esc_url($r->recording_url) . '"></audio></div>';
    }
    echo '</section>';
    echo '<section class="card"><h2>Privacy and consent</h2><p class="muted">Recordings are stored privately and played only to the caller, the lead owner, the team leader, and managers. Recording calls may need the other person’s consent under local law — tell customers calls may be recorded and respect Do Not Call requests.</p></section>';
}


/* ---------------- Guide (v1.9.0) ---------------- */
function mycrms_guide_shot(string $file, string $caption): void {
    if (!file_exists(MYCRMS_PATH . 'assets/guide/' . $file)) { return; }
    echo '<figure class="guide-shot"><img loading="lazy" src="' . esc_url(MYCRMS_URL . 'assets/guide/' . $file . '?ver=' . MYCRMS_VERSION) . '" alt="' . esc_attr($caption) . '"><figcaption>' . esc_html($caption) . '</figcaption></figure>';
}
function mycrms_page_guide(): void {
    $toc = ['day'=>'Your day in 5 steps','start'=>'Quick start','roles'=>'Roles and access','leads'=>'Leads','lead-page'=>'Lead page and stages','pipeline'=>'Pipeline','followups'=>'Follow-ups and calendar',
        'calls'=>'Calls and reports','call-app'=>'Mobile App','apk-publish'=>'Publish the APK (Owner)','landing'=>'Public landing page','whatsapp'=>'WhatsApp','automations'=>'Automations','settings'=>'Settings and updates','security'=>'Security and privacy','help'=>'Troubleshooting','api'=>'Phone app API (developers)'];
    echo '<div class="page-head"><div><h1>Guide</h1><p class="subtitle">How to use ' . esc_html(mycrms_app_name()) . ' — one page, with screenshots.</p></div>'
        . (mycrms_level() === 1 ? '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('settings')) . '">Back to Settings</a>' : '') . '</div>';
    echo '<div class="guide-layout"><nav class="guide-toc" aria-label="Guide sections">';
    foreach ($toc as $id => $label) { echo '<a href="#' . esc_attr($id) . '">' . esc_html($label) . '</a>'; }
    echo '</nav><div class="guide-body">';

    $lv = mycrms_level(); $mine = $lv === 1 ? 'owner' : ($lv === 2 || $lv === 3 ? 'manager' : 'sales');
    $days = [
      'sales'=>['Sales Executive',['Open <b>Follow-Ups</b>. Start with <b>Today &amp; Overdue</b>.','Tap <b>Call</b> beside a lead. Your phone dials.','Open the lead. In <b>Log Call</b>, tap what happened. Press <b>Save Call Log</b>.','Tap <b>WhatsApp</b> to send the filled message (needs customer consent).','Set <b>Next Follow-Up</b> with a chip like <b>Today 6 pm</b>.'],
        ['I cannot see a lead.'=>'You see only your own leads. Ask your manager.','Duplicate phone number.'=>'The lead already exists. Open it from the message.','No WhatsApp button.'=>'Edit the lead. Set WhatsApp consent to Yes.','Cannot save Rejected or Follow-Up.'=>'Fill the reason or date the form asks for.','My call has no recording.'=>'Check Mobile App shows Connected. Set phone battery to Unrestricted.']],
      'manager'=>['Manager',['Open <b>Dashboard</b>. Read new leads, overdue and follow-ups today.','Open <b>Leads</b>. Tick the new leads.','Pick a person in <b>Assign to</b>. Press <b>Bulk Assign</b>.','Open <b>Follow-Ups</b>. Check <b>Overdue</b> for each person.','Open <b>Reports</b> and <b>Call Reports</b>. Check calls, connect rate, conversions.'],
        ['Bulk Assign is grey.'=>'Tick at least one lead first.','Import skipped rows.'=>'Those phones already exist, or the phone is invalid.','Excel file rejected.'=>'Save it as CSV UTF-8 first.','A person cannot log in.'=>'Open <b>Team</b>. Check the user is active.','Numbers look wrong.'=>'Check the date range and user filter. Press <b>Filter</b>.']],
      'owner'=>['Owner',['Open <b>Settings &gt; General</b>. Set company name and logo. Press <b>Save Settings</b>.','Open <b>Team</b>. Press <b>Add User</b> for each manager and salesperson.','Open <b>Settings &gt; WhatsApp</b>. Add your business number and templates.','Open <b>Mobile App</b>. Press <b>Download APK</b>. Install it. Press <b>Generate pairing code</b>.','Open <b>Automations</b>. Edit a preset. <b>Validate</b>, <b>Test (Dry Run)</b>, then <b>Publish</b>.'],
        ['Check for Updates fails.'=>'The server needs internet. A private repo needs a token in <b>Settings &gt; Advanced</b>.','Phone says invalid code.'=>'Codes last 15 minutes and work once. Make a new one.','No APK to download.'=>'Press <b>Fetch latest APK</b> in <b>Settings &gt; Mobile App</b>.','Lost a phone.'=>'<b>Mobile App</b> &gt; <b>Disconnect</b> beside the phone.','Leads from ads do not arrive.'=>'Check the webhook key in <b>Settings &gt; Webhooks</b>. Regenerate it if unsure.']],
    ];
    echo '<section class="card" id="day"><h2>Your day in 5 steps</h2><p class="muted">Pick your role. Your own role opens first.</p>';
    foreach ([$mine] + array_diff(['sales','manager','owner'], [$mine]) as $k) {
        $d = $days[$k]; if (!is_array($d)) { continue; }
        echo '<details class="role-guide"' . ($k === $mine ? ' open' : '') . '><summary>' . esc_html($d[0]) . '</summary><ol>';
        foreach ($d[1] as $stp) { echo '<li>' . wp_kses($stp, ['b'=>[]]) . '</li>'; }
        echo '</ol><h3>Common problems</h3><ul>';
        foreach ($d[2] as $q => $a) { echo '<li><strong>' . esc_html($q) . '</strong> ' . wp_kses($a, ['b'=>[]]) . '</li>'; }
        echo '</ul></details>';
    }
    echo '<div class="guide-tip">Look for the <span class="hlp-sample">i</span> icon next to a field. Tap it to see what the field means. The round <b>?</b> button at the bottom-right opens quick answers.</div></section>';

    echo '<section class="card" id="start"><h2>Quick start</h2><ol>'
        . '<li>Open <code>/crm/</code> and log in with the email and password your manager gave you.</li>'
        . '<li><strong>On your phone:</strong> open the CRM in Chrome (Android) or Safari (iPhone), then <em>Install app</em> / <em>Add to Home Screen</em>. It opens full screen like an app. Needs HTTPS on the live site.</li>'
        . '<li>The <strong>Dashboard</strong> shows today’s work: new leads, follow-ups, overdue items, visits.</li>'
        . '<li>Open <strong>Leads</strong> to find a person. Tap <strong>Call</strong> to dial, or open the lead for the full story.</li>'
        . '<li>After every call, add a note or change the stage. If it is not in the CRM, it did not happen.</li>'
        . '<li>Check <strong>Follow-Ups</strong> every morning. Clear the overdue ones first.</li></ol>';
    mycrms_guide_shot('dashboard.jpg','Dashboard: counts, funnel and today’s work.');
    echo '<div class="guide-tip">Tip: use the search box at the top to find a lead by name, phone or city from any screen.</div></section>';

    echo '<section class="card" id="roles"><h2>Roles and access</h2><div class="table-wrap"><table class="table"><thead><tr><th>Level</th><th>Role</th><th>Sees</th><th>Can do</th></tr></thead><tbody>'
        . '<tr><td>1</td><td>Owner</td><td>Everything</td><td>Settings, users, updates, automations, reports</td></tr>'
        . '<tr><td>2</td><td>Manager</td><td>All leads</td><td>Assign, import, reports, team (levels 3–5)</td></tr>'
        . '<tr><td>3</td><td>Team Leader</td><td>Own team’s leads</td><td>Bulk assign inside the team, targets</td></tr>'
        . '<tr><td>4</td><td>Sales</td><td>Only leads assigned to them</td><td>Call, notes, follow-ups, stage changes</td></tr>'
        . '<tr><td>5</td><td>Channel Partner</td><td>Only leads they submitted</td><td>Add leads, view status (read-only)</td></tr>'
        . '</tbody></table></div><p class="muted">Access is checked on every screen and every save. Changing a lead ID in the address bar will not open someone else’s lead.</p></section>';

    echo '<section class="card" id="leads"><h2>Leads</h2><ul>'
        . '<li><strong>Add:</strong> <em>+ Add Lead</em>. Name and phone are required. A phone number that already exists is blocked and the existing lead is shown.</li>'
        . '<li><strong>Find:</strong> use Search, Stage, Source, Assigned User, City, Tag and Sort, then <em>Filter</em>.</li>'
        . '<li><strong>Bulk assign:</strong> tick the boxes, choose a user, press Assign. Every change is written to the timeline.</li>'
        . '<li><strong>Import:</strong> Import → upload a CSV (name, phone, email, city, source, product_interest). Duplicate phones are skipped.</li></ul>';
    mycrms_guide_shot('leads.jpg','Leads list with filters. Dropdowns, tick boxes and toggles use one consistent style across the CRM.');
    echo '</section>';

    echo '<section class="card" id="lead-page"><h2>Lead page and stages</h2><p>Left: profile and requirement. Middle: <strong>timeline</strong> (everything that happened) and call records with an audio player. Right: stage, WhatsApp and notes.</p>';
    mycrms_guide_shot('lead-detail.jpg','Lead page: timeline shows the phone-app call recording and the audio player.');
    echo '<h3>Stage rules the system enforces</h3><ul><li><strong>Rejected</strong> needs a rejection reason.</li><li><strong>Follow-Up</strong> needs a follow-up date.</li><li><strong>Site Visit Scheduled</strong> needs a visit date.</li><li><strong>Booked</strong> asks for the deal value.</li></ul></section>';

    echo '<section class="card" id="pipeline"><h2>Pipeline</h2><p>Each column is a stage. Use the <em>Move to</em> menu on a card (or drag it) to change the stage. The same stage rules apply.</p>';
    mycrms_guide_shot('pipeline.jpg','Pipeline board.');
    echo '</section>';

    echo '<section class="card" id="followups"><h2>Follow-ups and calendar</h2><p>Tabs: Today, Overdue, Upcoming, All Pending. Press <em>Mark Done</em> after the task. The calendar shows follow-ups, site visits, calls and new leads for each day. Click a day to see its tasks. Use Prev / Today / Next to move between months. You only see your own scope.</p>';
    mycrms_guide_shot('calendar.jpg','Calendar: colored chips show follow-ups, visits, calls and new leads.');
    echo '</section>';

    echo '<section class="card" id="calls"><h2>Calls and reports</h2><ul>'
        . '<li><strong>Manual log:</strong> on a lead, use <em>Log Call</em>: disposition, duration, notes, optional recording file or link, and the next follow-up date.</li>'
        . '<li><strong>Call Reports:</strong> calls per person, connect rate, talk time, recordings. Filter by date, caller, team, disposition. Export to CSV.</li></ul>';
    mycrms_guide_shot('call-reports.jpg','Call Reports.');
    echo '</section>';

    echo '<section class="card" id="call-app"><h2>Mobile App</h2><p>Two parts: the <strong>CRM app</strong> (install from the browser, all features) and the <strong>call-recording app</strong> (Android APK, sends each call and recording to the lead timeline with an audio player). Find both under <strong>Mobile App</strong> in the menu.</p>'
        . '<h3>Connect a phone — 5 steps</h3><ol>'
        . '<li>Open <a href="' . esc_url(mycrms_url('call-app')) . '">Mobile App</a> in the menu.</li>'
        . '<li><strong>Download APK</strong> and install it on the sales phone (allow “install unknown apps” for your browser once).</li>'
        . '<li>Turn on <strong>call recording</strong> in the phone’s own dialer app.</li>'
        . '<li>On the Mobile App page press <strong>Generate pairing code</strong>. Enter the <strong>server address</strong> and the <strong>8-letter code</strong> in the app. The code lasts 15 minutes and works once.</li>'
        . '<li>In the app set the <strong>recording folder</strong> shown on the page, and allow the permissions it asks for (phone, call log, files / audio). Make a test call.</li></ol>';
    mycrms_guide_shot('call-app.jpg','Mobile App page: download, pairing code, recording folder, connected phones.');
    echo '<h3>Where do phones save recordings?</h3><div class="table-wrap"><table class="table"><thead><tr><th>Phone</th><th>Usual folder</th></tr></thead><tbody>'
        . '<tr><td>Samsung</td><td><code>/storage/emulated/0/Recordings/Call</code></td></tr>'
        . '<tr><td>Xiaomi / Redmi / Poco</td><td><code>/storage/emulated/0/MIUI/sound_recorder/call_rec</code></td></tr>'
        . '<tr><td>Google Dialer / Pixel</td><td><code>/storage/emulated/0/Recordings</code></td></tr>'
        . '<tr><td>OnePlus / Oppo / Realme</td><td><code>/storage/emulated/0/Music/Recordings/Call Recordings</code></td></tr></tbody></table></div>'
        . '<p class="muted">Not sure? Open the phone’s Files app, find where the last call recording is, and put that exact path in <strong>Settings → Mobile App</strong> (Owner). Phones that use this path get it automatically from the server.</p>';
    mycrms_guide_shot('settings-callapp.jpg','Settings → Mobile App: the Owner sets the default recording folder and the APK download link.');
    echo '<h3>If a recording does not appear</h3><ul><li>Check the phone shows as <em>Connected</em> with a recent “Last seen”.</li><li>Open the recording folder in Files and make sure the file is there and ends in mp3, m4a, wav, amr, aac, ogg or 3gp (max 25 MB).</li><li>Battery saver can stop the app — set it to “Unrestricted”.</li><li>Lost phone? Press <strong>Disconnect</strong> next to it — it stops working immediately.</li></ul>'
        . '<h3>Need the APK?</h3><p>The Android source is in the GitHub repo (<code>android-app/</code>). On GitHub open <em>Actions → Build Android APK → Run workflow</em>, download <code>mycrm-call-app-apk</code>, then upload that <code>.apk</code> in <strong>Settings → Mobile App → Upload the APK to this server</strong>. It is stored on this server; team members log in, open Mobile App and press <strong>Download APK</strong> (a file named <code>mycrm-call-app.apk</code>).</p>'
        . '<div class="guide-note">Recording calls may need the other person’s consent under local law. Tell customers calls may be recorded, and respect Do Not Call requests.</div></section>';

    echo '<section class="card" id="apk-publish"><h2>Publish the APK (Owner)</h2>'
        . '<p>The Android app is built automatically on GitHub and stored on <strong>your</strong> server, so your team only ever downloads from your CRM.</p>'
        . '<ol><li>On GitHub, create a tag that starts with <code>app-v</code>, for example <code>app-v1.0.1</code>. GitHub builds the app (about 5 minutes) and attaches <code>mycrm-call-app.apk</code> to a Release.</li>'
        . '<li>In the CRM open <strong>Settings → Mobile App</strong> and press <strong>Fetch latest APK</strong>. The file is checked and stored privately.</li>'
        . '<li>Team members open <strong>Mobile App</strong> and press <strong>Download APK</strong>. Their phone asks once to allow installs from this source.</li></ol>'
        . '<p class="muted"><strong>Updating phones:</strong> repeat steps 1 and 2. A phone installs the new version over the old one only if both were signed with the same key. Add the key once as the GitHub secret <code>ANDROID_KEYSTORE_B64</code> (see the app README). Without it, users must uninstall the old app first.</p>'
        . '<p class="muted"><strong>If a build fails:</strong> open the failed run on GitHub (Actions tab). The error lines are shown as red annotations at the top.</p></section>';
    echo '<section class="card" id="landing"><h2>Public landing page</h2>'
        . '<p>Optional. In <strong>Settings → General → Public Landing Page</strong> tick <em>Show a public landing page</em>. Visitors then see a clean page with a Login button at your website home; team members who are already logged in go straight to the CRM.</p>'
        . '<ul><li>Edit the headline, tagline, demo WhatsApp number and contact email there.</li><li>It is <strong>off by default</strong> because it replaces your normal home page for visitors. To see the normal home page, add <code>?nolanding=1</code> to the address.</li><li>The page shows no customer data, no version numbers and no admin links.</li></ul></section>';
    echo '<section class="card" id="whatsapp"><h2>WhatsApp</h2><p><strong>Click-to-Chat</strong> (works now): the WhatsApp button on a lead opens WhatsApp with your template filled in. Templates and your business number are in Settings → WhatsApp. Placeholders: <code>{name}</code> <code>{property}</code> <code>{business_number}</code>.</p>'
        . '<p><strong>Business API</strong> (optional): add your Meta Phone Number ID, token and template name in Settings → WhatsApp, then press Test Connection. Leads must be <em>Opted in</em> before template messages are sent.</p></section>';

    echo '<section class="card" id="automations"><h2>Automations</h2><p>Automations do repeat work for you: assign new leads, send reminders, chase no-response leads, rescue rejected leads. Open <em>Automations</em>, press <em>Edit</em> on a preset or <em>New Workflow</em>.</p>';
    mycrms_guide_shot('workflow.jpg','Visual workflow: a trigger, then linked steps with arrows. Click a step to edit it.');
    echo '<ol><li>Click a step to edit it in the panel under the canvas. Drag steps to move them. <em>Auto-arrange</em> tidies the layout.</li>'
        . '<li><em>Add Step</em> adds a step after the selected one. Yes / No branches are green and red lines.</li>'
        . '<li>The green or yellow bar under the toolbar tells you what is still missing.</li>'
        . '<li>Press <strong>Validate</strong>, then <strong>Test (Dry Run)</strong> — a dry run changes nothing. Press <strong>Publish</strong> only when happy.</li></ol>'
        . '<div class="guide-tip">Safety built in: loop limits, quiet hours (9am–8pm) for messages, opt-out respect, a 7-day cap on marketing messages and an audit log.</div></section>';

    echo '<section class="card" id="settings"><h2>Settings and updates (Owner)</h2><ul>'
        . '<li><strong>General:</strong> company name, logo, business type (Broker, Developer or both).</li>'
        . '<li><strong>WhatsApp, Webhooks, Mobile App:</strong> described above. The webhook sends portal / ad leads into the CRM using a secret key.</li>'
        . '<li><strong>Updates:</strong> <em>Check for Updates</em> compares your version with the latest GitHub release. Update from WordPress → Plugins.</li>'
        . '<li><strong>Danger Zone:</strong> data is kept when the plugin is removed unless you tick the delete option.</li></ul></section>';

    echo '<section class="card" id="security"><h2>Security and privacy</h2><ul>'
        . '<li>Every screen and save checks your role. Sales users cannot open other people’s leads.</li>'
        . '<li>Phone recordings are stored in a private folder and played only through a logged-in, permission-checked link.</li>'
        . '<li>Phone app tokens are stored as hashes; pairing codes are single-use and expire in 15 minutes; pairing attempts are rate limited.</li>'
        . '<li>Passwords and API secrets are never shown again after saving. Put secrets in <code>wp-config.php</code> for the strongest setup.</li>'
        . '<li>Use HTTPS in production, strong unique passwords, and remove users who leave (Team → deactivate).</li></ul></section>';

    echo '<section class="card" id="help"><h2>Troubleshooting</h2><div class="table-wrap"><table class="table"><thead><tr><th>Problem</th><th>Fix</th></tr></thead><tbody>'
        . '<tr><td>A screen looks old after an update</td><td>Hard refresh: Cmd/Ctrl + Shift + R.</td></tr>'
        . '<tr><td>Check for Updates fails</td><td>Check internet access from the server. A private repo needs a token in Settings → Advanced.</td></tr>'
        . '<tr><td>“Duplicate phone number”</td><td>The lead exists. Open it from the message and update it instead.</td></tr>'
        . '<tr><td>Cannot save as Rejected / Follow-Up</td><td>Fill the reason or date the form asks for.</td></tr>'
        . '<tr><td>Phone app says invalid code</td><td>Codes expire in 15 minutes and work once. Generate a new one.</td></tr>'
        . '<tr><td>Cannot see a lead</td><td>You only see leads assigned to you (or your team). Ask your manager.</td></tr></tbody></table></div></section>';

    echo '<section class="card" id="api"><h2>Phone app API (developers)</h2><p class="muted">Base: <code>' . esc_html(rest_url('mycrm/v1/')) . '</code>. After pairing, send <code>X-CRM-Device-Token: &lt;token&gt;</code> on every call. Use HTTPS in production.</p>'
        . '<div class="table-wrap"><table class="table"><thead><tr><th>Endpoint</th><th>Purpose</th></tr></thead><tbody>'
        . '<tr><td><code>POST devices/pair</code> pairing_code, name</td><td>Returns device_token (once).</td></tr>'
        . '<tr><td><code>GET devices/config</code></td><td>Recording folder, max size, allowed types.</td></tr>'
        . '<tr><td><code>POST devices/heartbeat</code></td><td>Marks the phone online; returns config.</td></tr>'
        . '<tr><td><code>POST devices/call-events</code> phone, direction, disposition, duration_seconds, called_at, provider_call_id, consent</td><td>Creates the call and timeline entry; returns call_id and matched lead.</td></tr>'
        . '<tr><td><code>POST devices/recordings/upload</code> multipart: file + call_id (or provider_call_id)</td><td>Stores the audio privately and links it to the call. Max 25 MB.</td></tr></tbody></table></div>'
        . '<pre>curl -X POST -H "X-CRM-Device-Token: TOKEN" \\
  -F call_id=12 -F "file=@call.m4a" ' . esc_html(rest_url('mycrm/v1/devices/recordings/upload')) . '</pre></section>';
    echo '</div></div>';
}


/* ---------------- Installable app (PWA, v1.9.3) ---------------- */
function mycrms_pwa_output(string $what): void {
    nocache_headers();
    $base = wp_parse_url(mycrms_url(), PHP_URL_PATH) ?: '/crm/';
    if ($what === 'manifest.webmanifest') {
        header('Content-Type: application/manifest+json; charset=utf-8');
        $icon = fn($f, $sz, $purpose = 'any') => ['src'=>MYCRMS_URL . 'assets/icons/' . $f . '?ver=' . MYCRMS_VERSION,'sizes'=>$sz,'type'=>'image/png','purpose'=>$purpose];
        echo wp_json_encode(['name'=>mycrms_app_name() . ' CRM','short_name'=>mycrms_app_name(),'id'=>$base,'start_url'=>$base . '?source=pwa',
            'scope'=>$base,'display'=>'standalone','orientation'=>'portrait','background_color'=>'#0f0b24','theme_color'=>'#5b3df5',
            'description'=>'Real-estate CRM: leads, follow-ups, calls and site visits.',
            'icons'=>[$icon('icon-192.png','192x192'),$icon('icon-512.png','512x512'),$icon('icon-maskable-512.png','512x512','maskable')],
            'shortcuts'=>[['name'=>'Leads','url'=>$base . 'leads/'],['name'=>'Follow-Ups','url'=>$base . 'follow-ups/'],['name'=>'Add Lead','url'=>$base . 'leads/new/']]]);
        exit;
    }
    if ($what === 'sw.js') {
        header('Content-Type: application/javascript; charset=utf-8'); header('Service-Worker-Allowed: ' . $base);
        $v = MYCRMS_VERSION; $assets = MYCRMS_URL . 'assets/';
        echo 'const V=' . wp_json_encode('mycrm-' . $v) . ',OFFLINE=' . wp_json_encode($base . 'offline/') . ";\n"
            . "self.addEventListener('install',e=>{e.waitUntil(caches.open(V).then(c=>c.add(OFFLINE).catch(()=>{})).then(()=>self.skipWaiting()));});\n"
            . "self.addEventListener('activate',e=>{e.waitUntil(caches.keys().then(k=>Promise.all(k.filter(x=>x!==V).map(x=>caches.delete(x)))).then(()=>self.clients.claim()));});\n"
            . "self.addEventListener('fetch',e=>{const r=e.request;if(r.method!=='GET')return;const u=new URL(r.url);\n"
            . " if(u.pathname.startsWith('" . wp_parse_url($assets, PHP_URL_PATH) . "')){e.respondWith(caches.open(V).then(c=>c.match(r).then(h=>h||fetch(r).then(n=>{if(n.ok)c.put(r,n.clone());return n;}))));return;}\n"
            . " if(r.mode==='navigate'){e.respondWith(fetch(r).catch(()=>caches.match(OFFLINE)));}});\n";
        exit;
    }
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Offline</title>'
        . '<style>body{font-family:system-ui;background:#0f0b24;color:#fff;display:grid;place-items:center;min-height:100vh;margin:0;text-align:center;padding:24px}'
        . 'a,button{background:#5b3df5;color:#fff;border:0;border-radius:12px;padding:14px 22px;font-size:16px;font-weight:700;text-decoration:none}</style></head><body><div><h1>You are offline</h1>'
        . '<p>Leads and follow-ups need a connection. Check your internet and try again.</p><button onclick="location.reload()">Try again</button></div></body></html>';
    exit;
}


add_action('admin_post_mycrms_save_app_path', function () {
    mycrms_check_nonce('mycrms_save_app_path');
    if (mycrms_level() !== 1) { wp_die('Owner only.', '', 403); }
    $path = trim(mycrms_request_text($_POST, 'recording_path'));
    if (!preg_match('#^/[A-Za-z0-9 _./()\-]{1,198}$#', $path) || str_contains($path, '..')) {
        mycrms_notice_redirect('call-app', 'Folder path not valid. Use a path like /storage/emulated/0/Recordings/Call');
    }
    $s = mycrms_settings(); $s['recording_path'] = $path; update_option('mycrm_settings', $s, false);
    mycrms_audit('app_path_changed', 'settings', 0, $path);
    mycrms_notice_redirect('call-app', 'Recording folder saved. Phones pick it up within minutes.');
});


/* Hide user list from anonymous REST callers (username enumeration) — v1.9.5 */
add_filter('rest_endpoints', function ($endpoints) {
    if (!is_user_logged_in()) {
        foreach (array_keys($endpoints) as $route) {
            if (preg_match('#^/wp/v2/users#', $route)) { unset($endpoints[$route]); }
        }
    }
    return $endpoints;
});


/** Phone sends UTC with a trailing Z (2026-12-22T10:30:00Z); the CRM stores site-local time. */
function mycrms_device_time($value): string {
    $v = trim((string) $value);
    if ($v !== '' && preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?Z$/', $v)) {
        return get_date_from_gmt(str_replace('T', ' ', rtrim($v, 'Z')));
    }
    return $v;
}


/* ---------------- Hosted APK (v1.9.6) ---------------- */
function mycrms_apk_dir(): string {
    $u = wp_upload_dir();
    $dir = trailingslashit($u['basedir']) . 'mycrm-private/app';
    if (!is_dir($dir)) { wp_mkdir_p($dir); }
    if (!file_exists($dir . '/index.php')) { @file_put_contents($dir . '/index.php', "<?php // Silence is golden.\n"); }
    if (!file_exists(dirname($dir) . '/.htaccess')) { @file_put_contents(dirname($dir) . '/.htaccess', "Require all denied\nDeny from all\n"); }
    return $dir;
}
function mycrms_apk_path(): string {
    // Random file name: nginx ignores .htaccess, so the name itself must be unguessable.
    $f = preg_replace('/[^A-Za-z0-9._-]/', '', (string) (mycrms_settings()['apk_meta']['file'] ?? ''));
    return mycrms_apk_dir() . '/' . ($f !== '' ? $f : 'none.dat');
}
/** @return array{size_h:string,when:string,sha256:string,size:int}|null */
function mycrms_apk_info(): ?array {
    $m = (array) (mycrms_settings()['apk_meta'] ?? []);
    $path = mycrms_apk_path();
    if (!$m || !is_file($path)) { return null; }
    return ['size'=>(int) filesize($path),'size_h'=>size_format((int) filesize($path), 1),'sha256'=>(string) ($m['sha256'] ?? ''),'when'=>mycrms_dt((string) ($m['uploaded_at'] ?? ''))];
}
function mycrms_apk_remove(): void { $p = mycrms_apk_path(); if (is_file($p) && basename($p) !== 'none.dat') { @unlink($p); } }
/** Validate and store an uploaded APK. Owner only (caller checks). */
function mycrms_apk_store(array $file, bool $local = false) {
    if (mycrms_level() !== 1) { return new WP_Error('apk', 'Only the Owner can upload the APK.'); }
    if (!empty($file['error'])) { return new WP_Error('apk', 'APK upload failed (error ' . (int) $file['error'] . '). Check the server upload limit.'); }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || (!$local && !is_uploaded_file($tmp))) { return new WP_Error('apk', 'No file received.'); }
    if (strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION)) !== 'apk') { return new WP_Error('apk', 'File must end in .apk.'); }
    if ((int) $file['size'] > 150 * MB_IN_BYTES) { return new WP_Error('apk', 'APK is larger than 150 MB.'); }
    $fh = @fopen($tmp, 'rb'); $magic = $fh ? fread($fh, 4) : ''; if ($fh) { fclose($fh); }
    if ($magic !== "PK\x03\x04") { return new WP_Error('apk', 'This is not a valid APK (zip) file.'); }
    if (class_exists('ZipArchive')) {
        $z = new ZipArchive();
        if ($z->open($tmp) !== true || $z->locateName('AndroidManifest.xml') === false) { return new WP_Error('apk', 'APK has no AndroidManifest.xml.'); }
        $z->close();
    }
    $old = mycrms_apk_path();
    $fname = 'app-' . wp_generate_password(32, false) . '.dat';
    $dest = mycrms_apk_dir() . '/' . $fname;
    $ok = $local ? (@rename($tmp, $dest) || (@copy($tmp, $dest) && @unlink($tmp))) : @move_uploaded_file($tmp, $dest);
    if (!$ok) { return new WP_Error('apk', 'Could not save the APK on the server.'); }
    if (is_file($old) && basename($old) !== 'none.dat' && $old !== $dest) { @unlink($old); } // old file goes only after the new one is saved
    @chmod($dest, 0644);
    return ['file'=>$fname,'sha256'=>hash_file('sha256', $dest),'uploaded_at'=>mycrms_now(),'uploaded_by'=>get_current_user_id()];
}
/** Download the hosted APK. Logged-in CRM users (Owner..Sales) only. */
function mycrms_apk_output(): void {
    if (!is_user_logged_in()) { mycrms_redirect('login'); }
    if (mycrms_level() < 1 || mycrms_level() > 4) { wp_die('No access.', '', 403); }
    $path = mycrms_apk_path();
    if (!mycrms_apk_info()) { wp_die('The APK has not been uploaded yet. Ask the Owner.', 'APK not available', 404); }
    nocache_headers();
    header('Content-Type: application/vnd.android.package-archive');
    header('Content-Disposition: attachment; filename="mycrm-call-app.apk"');
    header('Content-Length: ' . filesize($path));
    header('X-Content-Type-Options: nosniff');
    while (ob_get_level()) { ob_end_clean(); }
    readfile($path);
    exit;
}
