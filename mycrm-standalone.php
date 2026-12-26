<?php
/**
 * Plugin Name: MyCRM - Real Estate CRM
 * Description: Full real-estate CRM (Broker + Developer) as a WordPress plugin with a proper standalone frontend at /crm/. Leads, funnel, bulk assign, follow-ups, site visits, call records + recording, WhatsApp, property/project inventory, team roles by level, CSV import, lead webhook.
 * Version: 1.40.0
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * Author: MyCRM
 * Text Domain: mycrm-standalone
 */
if (!defined('ABSPATH')) { exit; }
define('MYCRMS_VERSION', '1.40.0');
define('MYCRMS_PATH', plugin_dir_path(__FILE__));
define('MYCRMS_URL', plugin_dir_url(__FILE__));
require_once MYCRMS_PATH . 'inc/cache.php';
require_once MYCRMS_PATH . 'inc/theme.php';
require_once MYCRMS_PATH . 'inc/landing-home.php';
require_once MYCRMS_PATH . 'inc/public-pages.php';
require_once MYCRMS_PATH . 'inc/messages.php';
require_once MYCRMS_PATH . 'inc/huddle.php';
require_once MYCRMS_PATH . 'inc/danger.php';
require_once MYCRMS_PATH . 'inc/chat.php';
require_once MYCRMS_PATH . 'inc/data.php';
require_once MYCRMS_PATH . 'inc/p0.php';
require_once MYCRMS_PATH . 'inc/features.php';
require_once MYCRMS_PATH . 'inc/language.php';
require_once MYCRMS_PATH . 'inc/wa.php';
require_once MYCRMS_PATH . 'inc/phone.php';
require_once MYCRMS_PATH . 'inc/wa-setup.php';
require_once MYCRMS_PATH . 'inc/guide-connect.php';
require_once MYCRMS_PATH . 'inc/charts.php';
require_once MYCRMS_PATH . 'inc/reports.php';
require_once MYCRMS_PATH . 'inc/preview.php';
require_once MYCRMS_PATH . 'inc/access.php';
require_once MYCRMS_PATH . 'inc/intake.php';
require_once MYCRMS_PATH . 'inc/speed.php';
require_once MYCRMS_PATH . 'inc/campaigns.php';
require_once MYCRMS_PATH . 'inc/mobile.php';
require_once MYCRMS_PATH . 'inc/recordings.php';
require_once MYCRMS_PATH . 'inc/security.php';
require_once MYCRMS_PATH . 'inc/twofactor.php';
require_once MYCRMS_PATH . 'inc/today.php';
require_once MYCRMS_PATH . 'inc/pipeline.php';
require_once MYCRMS_PATH . 'inc/forms.php';
require_once MYCRMS_PATH . 'inc/integrations.php';
require_once MYCRMS_PATH . 'inc/connect.php';
require_once MYCRMS_PATH . 'inc/meta.php';
require_once MYCRMS_PATH . 'inc/google.php';
require_once MYCRMS_PATH . 'inc/quickadd.php';
require_once MYCRMS_PATH . 'inc/search.php';
require_once MYCRMS_PATH . 'inc/bin.php';
require_once MYCRMS_PATH . 'inc/export.php';
require_once MYCRMS_PATH . 'inc/bot.php';
require_once MYCRMS_PATH . 'inc/bot-admin.php';
require_once MYCRMS_PATH . 'inc/notify.php';
require_once MYCRMS_PATH . 'inc/wa-wizard.php';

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
    'loan_issue'=>'Loan / Finance Issue','other'=>'Other'] + mycrms_custom_list('reason'); }
function mycrms_sources(): array { return [
    'meta'=>'Meta (FB/Insta)','magicbricks'=>'MagicBricks','acres99'=>'99acres',
    'housing'=>'Housing','olx'=>'OLX','website'=>'Website','whatsapp'=>'WhatsApp',
    'walk_in'=>'Walk-in','referral'=>'Referral','channel_partner'=>'Channel Partner',
    'manual'=>'Manual','import'=>'Import','google_ads'=>'Google Ads','google_sheets'=>'Google Sheet','indiamart'=>'IndiaMART','justdial'=>'JustDial','other'=>'Other'] + mycrms_custom_list('source'); }
function mycrms_role_levels(): array { return [
    1=>['crm_owner','Owner'],2=>['crm_manager','Manager'],
    3=>['crm_team_leader','Team Leader'],4=>['crm_sales','Sales Executive'],
    5=>['crm_channel_partner','Channel Partner']]; }

function mycrms_table(string $n): string { global $wpdb; return $wpdb->prefix . 'crm_' . $n; }
function mycrms_now(): string { return current_time('mysql'); }
function mycrms_url(string $route = '', array $args = []): string {
    $route = preg_replace('#^call-app(?=$|[/\#])#', 'mobile-app', trim($route, '/')); // internal page key stays call-app
    $url = home_url('/crm/' . ($route ? $route . '/' : ''));
    return $args ? add_query_arg($args, $url) : $url;
}
/** Previous / Next links under a list. Nothing is printed when it all fits on one page. */
function mycrms_pager(string $route, array $keep, int $page, int $pages, string $key = 'pg'): void {
    if ($pages < 2) { return; }
    $link = fn(int $to, string $text) => '<a class="btn btn-small btn-ghost" href="'
        . esc_url(mycrms_url($route, array_map('rawurlencode', array_map('strval', $keep + [$key => $to])))) . '">' . $text . '</a>';
    echo '<nav class="pager" aria-label="Pages">' . ($page > 1 ? $link($page - 1, 'Previous') : '')
        . '<span>Page ' . (int) $page . ' of ' . (int) $pages . '</span>' . ($page < $pages ? $link($page + 1, 'Next') : '') . '</nav>';
}
/** [current page, number of pages, SQL offset] for a list of $total rows. */
function mycrms_paging(int $total, int $per_page, string $key = 'pg'): array {
    $pages = max(1, (int) ceil($total / $per_page));
    $page = min($pages, max(1, (int) ($_GET[$key] ?? 1)));
    return [$page, $pages, ($page - 1) * $per_page];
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
        'whatsapp_mode'=>'free', // 'api' = paid Cloud API sending, Owner's explicit choice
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
        'recording_path'=>'/storage/emulated/0/Recordings/Call','apk_url'=>'','apk_meta'=>[],'lead_only'=>'0',
        'landing_enabled'=>'0','landing_headline'=>'Find your right property, without the runaround.',
        'landing_tagline'=>'Tell us your requirement. Our team will call you with matching options and arrange your site visit.',
        'landing_whatsapp'=>'','landing_email'=>'','landing_show_app'=>'1','landing_noindex'=>'0'];
    $defaults += mycrms_language_defaults(); // Hindi / Hinglish texts and message links
    $defaults += mycrms_public_defaults(); // public pages: phone, address, on/off switches
    // Only current settings are returned; legacy keys from older builds are ignored.
    $out = array_intersect_key(wp_parse_args((array) get_option('mycrm_settings', []), $defaults), $defaults);
    foreach (mycrms_sealed_settings() as $name) {
        if (str_starts_with((string) $out[$name], 'enc:')) { $out[$name] = mycrms_meta_open(substr((string) $out[$name], 4), mycrms_secret_key()); }
    }
    return $out;
}

/* Provider tokens are stored encrypted (AES-256-GCM, key from the WordPress salts). Older plain values still read. */
function mycrms_sealed_settings(): array { return ['whatsapp_access_token','whatsapp_app_secret','github_token']; }
function mycrms_secret_key(): string { return hash('sha256', 'mycrm-settings|' . wp_salt('auth'), true); }
function mycrms_seal_settings($value) {
    if (!is_array($value) || !function_exists('openssl_encrypt')) { return $value; }
    foreach (mycrms_sealed_settings() as $name) {
        $plain = (string) ($value[$name] ?? '');
        if ($plain === '' || str_starts_with($plain, 'enc:')) { continue; }
        $sealed = mycrms_meta_seal($plain, mycrms_secret_key());
        if ($sealed !== '') { $value[$name] = 'enc:' . $sealed; }
    }
    return $value;
}
add_filter('pre_update_option_mycrm_settings', 'mycrms_seal_settings');
add_filter('pre_add_option_mycrm_settings', 'mycrms_seal_settings');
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
    return !mycrms_is_caller() || in_array($stage, mycrms_caller_stages(), true)
        || (str_starts_with($stage, 'st_') && !mycrms_is_won_stage($stage)); // Owner-made stages: callers may use all but Won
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
    $many = $count > 1 || !$lead;
    [$title, $text] = $many ? mycrms_message('bell_many', ['{count}'=>(string) $count]) : mycrms_message('bell_assigned', [], $lead);
    mycrms_notify_user($uid, $title, $text, $many ? 0 : $lead_id);
    if (get_user_meta($uid, 'mycrm_notify_new_lead', true) === '0') { return; }
    $u = get_userdata($uid);
    if (!$u) { return; }
    $vars = ['{team_name}'=>mycrms_person_name($u->display_name), '{link}'=>mycrms_url($many ? 'leads' : 'leads/' . $lead_id)];
    if ($many) { mycrms_message_mail($u->user_email, 'assigned_many', $vars + ['{count}'=>(string) $count]); }
    else { mycrms_message_mail($u->user_email, 'assigned', $vars, $lead); }
}
function mycrms_user_display(int $uid): string {
    if ($uid <= 0) { return 'Unassigned'; }
    return mycrms_user_name($uid) . ' (' . mycrms_designation_label($uid) . ')';
}
/** Who owns the lead, for list rows and pipeline cards. Nobody yet: an Assign button for roles that may assign. */
function mycrms_lead_owner_html($lead): string {
    $uid = (int) $lead->assigned_to;
    if ($uid <= 0 && mycrms_speed_can('assign') && mycrms_can_edit_lead($lead)) {
        return '<button type="button" class="btn btn-small btn-ghost assign-open" data-dialog-open="assign-dialog" data-lead="' . (int) $lead->id
            . '" data-name="' . esc_attr(mycrms_person_name($lead->name)) . '">' . mycrms_icon('user') . 'Assign to</button>';
    }
    $user = $uid > 0 ? get_userdata($uid) : null;
    return '<span class="lead-owner">' . ($user ? mycrms_avatar_html($user, 30) : '<span class="avatar-none" aria-hidden="true">–</span>')
        . '<span>' . esc_html(mycrms_user_display($uid)) . '</span></span>';
}
/** One dialog serves every Assign button. It posts to the bulk assign handler with a single lead. */
function mycrms_assign_dialog(): void {
    if (!mycrms_speed_can('assign')) { return; }
    $opts = []; foreach (mycrms_assignable_users() as $u) { $opts[$u->ID] = $u->display_name . ' (' . mycrms_designation_label($u->ID) . ')'; }
    echo '<dialog id="assign-dialog" class="stage-dialog confirm-dialog" aria-labelledby="assign-title"><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'
        . '<input type="hidden" name="action" value="mycrms_bulk_assign"><input type="hidden" name="lead_ids[]" value="">';
    wp_nonce_field('mycrms_bulk_assign');
    echo '<h2 id="assign-title">Assign lead</h2><p class="muted" data-assign-name></p><label>Assign to';
    mycrms_select('assign_to', $opts, '', 'Choose a team member', 'required');
    echo '</label><div class="form-actions"><button type="button" class="btn btn-ghost" data-dialog-close>Cancel</button><button class="btn" type="submit">Assign</button></div></form></dialog>';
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
    'lead.consent'=>'Did the customer agree to WhatsApp messages? Choose Opted in only after asking them.',
    'detail.timeline'=>'Every call, note, stage change and message for this lead, newest first.',
    'detail.matched'=>'Available properties that fit this lead budget, type, BHK and location.',
    'detail.disposition'=>'Result of the call, such as picked up, busy or wrong number.',
    'detail.duration'=>'How long the call lasted. Use 0 if nobody answered.',
    'detail.checklist'=>'Steps to complete before booking, such as KYC, token amount and agreement.',
    'calls.connect_pct'=>'Share of calls where the customer actually answered.',
    'team.role'=>'Decides what the person can see and do. Owner sees everything; Sales sees own leads.',
    'import.csv'=>'Spreadsheet saved as CSV. Needs name and phone columns. Duplicate phones are skipped.',
    'import.assign'=>'Give every imported lead to one person. Leave empty to assign later.',
    'set.landing'=>'The public pages of your business: landing page, privacy policy and contact details.',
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
    // Each button names its field, so a screen reader list does not read "Help, Help, Help".
    $names = [
        'leads.search'=>'Search', 'leads.assigned'=>'Assigned User', 'leads.col_followup'=>'Next Follow-Up',
        'lead.name'=>'Name', 'lead.phone'=>'Phone', 'lead.whatsapp'=>'WhatsApp', 'lead.bhk'=>'BHK', 'lead.budget'=>'Budget',
        'lead.rejection_reason'=>'Rejection Reason', 'lead.followup'=>'Next Follow-Up', 'lead.site_visit'=>'Site Visit Date',
        'lead.deal_value'=>'Deal Value', 'lead.assigned_to'=>'Assigned To', 'lead.consent'=>'WhatsApp Consent',
        'detail.timeline'=>'Timeline', 'detail.matched'=>'Matched Properties', 'detail.disposition'=>'Call Result',
        'detail.duration'=>'Duration', 'detail.checklist'=>'Booking Checklist', 'calls.connect_pct'=>'Connect %',
        'team.role'=>'Role Level', 'import.csv'=>'CSV File', 'import.assign'=>'Assign all to', 'set.landing'=>'Website and Public Pages',
        'set.webhook_key'=>'Webhook Key', 'set.github'=>'GitHub Repository', 'set.danger'=>'Danger Zone', 'auto.smartlist'=>'Smart Lists',
        'app.pairing'=>'Pairing code', 'app.server'=>'Server address', 'login.user'=>'Username or Email',
    ];
    $label = isset($names[$key]) ? 'Help: ' . $names[$key] : 'Help';
    return '<button type="button" class="hlp" data-hlp="' . esc_attr($all[$key]) . '" aria-label="' . esc_attr($label) . '" aria-expanded="false">'
        . '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10" fill="none" stroke="currentColor" stroke-width="2"/>'
        . '<path d="M12 11v6" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><circle cx="12" cy="7.5" r="1.3" fill="currentColor"/></svg></button>';
}
/** Quick answers shown in the floating Help panel. */
function mycrms_quick_help(): array {
    return [
    ['How do I start my day?','Open <b>Follow-Ups</b>. Clear <b>Overdue</b> first.'],
    ['How do I call a lead?','Press <b>Call</b>. Then use <b>Log Call</b> on the lead and tap what happened.'],
    ['How do I send WhatsApp?','Press <b>WhatsApp</b> on the lead, then Send in WhatsApp. No button? Set WhatsApp Consent to <b>Opted in</b>, only after the customer agrees.'],
    ['What is the WhatsApp Queue?','Messages waiting for you to send. Press <b>Send on WhatsApp</b>, send, then <b>I sent it — Done</b>.'],
    ['How do I set a reminder?','On the lead set <b>Next Follow-Up</b>, or tap a chip like <b>Today 6 pm</b>.'],
    ['How do I add a lead?','Open <b>Leads</b>, press <b>+ Add Lead</b>. Name and phone are needed.'],
    ['How do I change the stage?','Open the lead, pick a stage, press <b>Update Stage</b>. Rejected needs a reason.'],
    ['Why can I not see a lead?','You see only leads given to you. Ask your manager.'],
    ['How do I put the CRM on my phone?','Android: Chrome menu, then <b>Install app</b>. iPhone: Safari <b>Share</b>, then <b>Add to Home Screen</b>.'],
    ['I cannot find a screen.','Look under <b>More</b>. The Owner may have turned it off in Features &amp; Access.'],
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
        'chevron-right'=>'<path d="m9 18 6-6-6-6"/>',
        'chevron-down'=>'<path d="m6 9 6 6 6-6"/>',
        'edit'=>'<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        'trash'=>'<path d="M3 6h18M8 6V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2M19 6l-1 14a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1L5 6M10 11v6M14 11v6"/>',
        'camera'=>'<path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/>',
        'message'=>'<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'headphones'=>'<path d="M3 18v-6a9 9 0 0 1 18 0v6"/><path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3zM3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3z"/>',
        'mic'=>'<rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10v1a7 7 0 0 0 14 0v-1M12 18v4"/>',
        'video'=>'<rect x="2" y="6" width="14" height="12" rx="2"/><path d="m22 8-6 4 6 4z"/>',
        'screen'=>'<rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4M9 10l3-3 3 3M12 7v6"/>',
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
    $narrow = mycrms_access_scope(); // Features & Access may narrow a Manager or Team Leader
    if ($narrow !== null) { return mycrms_access_scope_allows($narrow, $lead, get_current_user_id()); }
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
    $narrow = mycrms_access_scope();
    if ($narrow !== null) { return mycrms_access_scope_where($narrow, $p); }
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
    if ($type === 'stage' && mycrms_skip_stage_activity($lead_id, $title, $desc)) { return; }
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
    if (!str_starts_with($title, 'Site visit')) { mycrms_sync_next_followup($lead_id); }
}
/** lead.next_followup_at = earliest pending follow-up (visit reminders excluded), or NULL. Call after any follow-up row change. */
function mycrms_sync_next_followup(int $lead_id): void {
    global $wpdb;
    $next = $wpdb->get_var($wpdb->prepare('SELECT MIN(due_at) FROM ' . mycrms_table('followups')
        . " WHERE lead_id=%d AND status='pending' AND title NOT LIKE %s", $lead_id, 'Site visit%'));
    $wpdb->update(mycrms_table('leads'), ['next_followup_at'=>$next ?: null], ['id'=>$lead_id]);
}
/** A newly picked date replaces older manual reminders. Automation tasks and visit reminders stay. */
function mycrms_cancel_replaced_followups(int $lead_id, string $keep_due): void {
    global $wpdb;
    $wpdb->query($wpdb->prepare('UPDATE ' . mycrms_table('followups')
        . " SET status='cancelled' WHERE lead_id=%d AND status='pending' AND title=%s AND due_at<>%s", $lead_id, 'Follow-up call', $keep_due));
}
/** One-time repair of leads whose next_followup_at disagrees with their follow-up rows. Safe to run again. */
add_action('init', function (): void {
    if (get_option('mycrms_fu_sync') === '1' || !get_option('mycrms_version')) { return; }
    global $wpdb;
    // Two first requests at once could both insert the missing rows in step 3.
    $lock = $wpdb->prefix . 'mycrms_fu_sync';
    if (!$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)', $lock))) { return; }
    $l = mycrms_table('leads'); $f = mycrms_table('followups');
    $open = 'l.stage NOT IN (' . mycrms_sql_stages(mycrms_closed_stages()) . ')';
    $pending = "SELECT lead_id, MIN(due_at) due FROM $f WHERE status='pending' AND title NOT LIKE 'Site visit%' GROUP BY lead_id";
    // 1. A pending follow-up exists: the lead shows the earliest one.
    $a = $wpdb->query("UPDATE $l l JOIN ($pending) p ON p.lead_id=l.id SET l.next_followup_at=p.due WHERE $open AND NOT (l.next_followup_at <=> p.due)");
    // 2. Lead date whose follow-up was already done or cancelled: stale, clear it.
    $b = $wpdb->query("UPDATE $l l SET l.next_followup_at=NULL WHERE $open AND l.next_followup_at IS NOT NULL"
        . " AND NOT EXISTS (SELECT 1 FROM $f x WHERE x.lead_id=l.id AND x.status='pending' AND x.title NOT LIKE 'Site visit%')"
        . " AND EXISTS (SELECT 1 FROM $f y WHERE y.lead_id=l.id AND y.status<>'pending' AND y.due_at=l.next_followup_at)");
    // 3. Lead date with no follow-up row at all: create the row so it appears in Follow-Ups.
    $c = $wpdb->query($wpdb->prepare("INSERT INTO $f (lead_id,user_id,title,due_at,status,created_at)"
        . " SELECT l.id, IF(l.assigned_to>0,l.assigned_to,l.created_by), 'Follow-up call', l.next_followup_at, 'pending', %s FROM $l l"
        . " WHERE $open AND l.next_followup_at IS NOT NULL AND (l.assigned_to>0 OR l.created_by>0)"
        . " AND NOT EXISTS (SELECT 1 FROM $f x WHERE x.lead_id=l.id AND x.status='pending' AND x.title NOT LIKE 'Site visit%%')", mycrms_now()));
    if ($a !== false && $b !== false && $c !== false) { update_option('mycrms_fu_sync', '1'); }
    $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
}, 20);
/** Display only (stored names are untouched). Title-cases all-caps / all-lowercase names, so "McDonald" stays as typed. */
function mycrms_person_name(?string $name): string {
    $name = (string) $name;
    return ($name === mb_strtoupper($name) || $name === mb_strtolower($name)) ? mb_convert_case($name, MB_CASE_TITLE, 'UTF-8') : $name;
}
function mycrms_user_name(int $id): string {
    if ($id <= 0) { return 'Unassigned'; }
    $u = get_userdata($id);
    return $u ? mycrms_person_name($u->display_name) : ('User #' . $id);
}
/** Who did something, for timeline and audit. No user means a form, webhook or scheduled task did it. */
function mycrms_actor_name(int $id): string { return $id <= 0 ? 'System' : mycrms_user_name($id); }
function mycrms_assignable_users(): array {
    $users = get_users(['role__in'=>['crm_owner','crm_manager','crm_team_leader','crm_sales','administrator'],
        'orderby'=>'display_name']);
    $users = array_values(array_filter($users, fn($u) => get_user_meta($u->ID, 'mycrm_active', true) !== '0'));
    foreach ($users as $u) { $u->display_name = mycrms_person_name($u->display_name); } // display only, never saved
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
    if (!isset($templates[$type])) { $type = 'welcome'; }
    $text = mycrms_template_in_language($type, $lead, (string) $templates[$type]['text']);
    $property_text = '';
    if ($property) {
        $property_text = mycrms_join([$property->title, mycrms_join([$property->bhk ? $property->bhk . ' BHK' : '', $property->location, $property->city], ', ')], ' — ')
            . ((float) $property->price > 0 ? '. Price: ' . mycrms_money($property->price) : '');
    }
    return mycrms_template_add_links($type, strtr($text, mycrms_shortcode_map($lead, $property_text)));
}
function mycrms_whatsapp_direct_link($lead, string $type = 'welcome', $property = null): string {
    $number = mycrms_whatsapp_number((string) ($lead->whatsapp ?: $lead->phone));
    return mycrms_wa_url($number, mycrms_render_whatsapp_template($type, $lead, $property));
}
function mycrms_whatsapp_link($lead, string $type = 'welcome', int $property_id = 0, string $text = ''): string {
    // Route through a nonce-protected handler so every WhatsApp action is logged.
    $url = add_query_arg([
        'action'=>'mycrms_whatsapp_click','lead_id'=>(int) $lead->id,
        'template'=>$type,'property_id'=>$property_id,
        '_wpnonce'=>wp_create_nonce('mycrms_whatsapp_click_' . (int) $lead->id),
    ], admin_url('admin-post.php'));
    // crm.js swaps in the address after #wa= so the tap itself opens WhatsApp, and logs it through the handler.
    // base64: esc_url() would strip the line breaks (%0A) out of a plain address.
    if (!empty($lead->phone) || !empty($lead->whatsapp)) {
        $property = null;
        if ($property_id > 0) {
            global $wpdb;
            $property = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('properties') . ' WHERE id=%d', $property_id));
        }
        $direct = $text !== '' ? mycrms_wa_url(mycrms_whatsapp_number((string) ($lead->whatsapp ?: $lead->phone)), $text)
            : mycrms_whatsapp_direct_link($lead, $type, $property);
        $url .= '#wa=' . rtrim(strtr(base64_encode($direct), '+/', '-_'), '=');
    }
    return $url;
}
function mycrms_redirect(string $route, array $args = []): void {
    // Drop a half-printed page so a mid-render redirect sends no body.
    if (ob_get_level() && !headers_sent()) { ob_clean(); }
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
    $result = dbDelta($sql);
    // dbDelta reports no errors, so confirm every declared column and index exists.
    if (!empty($parts) && !mycrms_table_matches(preg_split('/\s+/', trim($m[1]))[2], $parts)) { $GLOBALS['mycrms_dbdelta_failed'] = true; }
    return $result;
}
function mycrms_table_matches(string $table, array $parts): bool {
    global $wpdb;
    $columns = array_map('strtolower', (array) $wpdb->get_col("SHOW COLUMNS FROM $table"));
    $indexes = array_map('strtolower', (array) $wpdb->get_col("SHOW INDEX FROM $table", 2));
    foreach ($parts as $part) {
        if (preg_match('/^(?:UNIQUE\s+)?(?:KEY|INDEX)\s+`?(\w+)/i', $part, $k)) { $ok = in_array(strtolower($k[1]), $indexes, true); }
        elseif (preg_match('/^(?:PRIMARY|UNIQUE|FULLTEXT|SPATIAL|CONSTRAINT)\b/i', $part)) { continue; }
        else { $ok = in_array(strtolower(trim((string) strtok($part, " \t\r\n"), '`')), $columns, true); }
        if (!$ok) { error_log('MyCRM schema upgrade incomplete on ' . $table . ': ' . $part); return false; }
    }
    return true;
}
/* Normalised phone keys for a lead row. Empty until the key columns are confirmed, so writes never hit a missing column. */
function mycrms_phone_keys(string $phone, string $whatsapp): array {
    if (!get_option('mycrms_phone_cols')) { return []; }
    return ['phone_key'=>mycrms_phone_key($phone), 'whatsapp_key'=>mycrms_phone_key($whatsapp)];
}
/* Recomputes keys once per plugin version (an older version may have edited phones). Resumes from the stored id. */
function mycrms_phone_backfill(): void {
    global $wpdb;
    if (!get_option('mycrms_phone_cols')) { return; }
    $state = (array) get_option('mycrms_phone_bf', []);
    $last = ($state['version'] ?? '') === MYCRMS_VERSION ? $state['last'] : 0;
    if ($last === 'done') { return; }
    $leads = mycrms_table('leads'); $stop = time() + 10;
    do {
        $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT id, phone, whatsapp, phone_key, whatsapp_key FROM $leads WHERE id > %d ORDER BY id LIMIT 500", (int) $last));
        if ($wpdb->last_error !== '') { return; }
        foreach ($rows as $row) {
            $keys = mycrms_phone_keys((string) $row->phone, (string) $row->whatsapp);
            if ($row->phone_key !== $keys['phone_key'] || $row->whatsapp_key !== $keys['whatsapp_key']) {
                // Matching the old values skips a row edited since the SELECT; updated_at stays untouched.
                $wpdb->update($leads, $keys, ['id'=>$row->id,'phone'=>$row->phone,'whatsapp'=>$row->whatsapp]);
            }
            $last = (int) $row->id;
        }
        $more = count($rows) === 500;
    } while ($more && time() < $stop);
    update_option('mycrms_phone_bf', ['version'=>MYCRMS_VERSION, 'last'=>$more ? $last : 'done'], false);
}
function mycrms_activate(): void {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $GLOBALS['mycrms_dbdelta_failed'] = false;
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
        phone_key VARCHAR(10) DEFAULT NULL, whatsapp_key VARCHAR(10) DEFAULT NULL,
        alt_phone VARCHAR(32) DEFAULT '', alt_key VARCHAR(10) DEFAULT NULL,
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
        preferred_language VARCHAR(10) NOT NULL DEFAULT '',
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
        KEY phone_key (phone_key), KEY whatsapp_key (whatsapp_key), KEY alt_key (alt_key),
        KEY site_visit_at (site_visit_at)) $charset;");
    if (count((array) $wpdb->get_col("SHOW COLUMNS FROM $leads WHERE Field IN ('phone_key','whatsapp_key')")) === 2) {
        update_option('mycrms_phone_cols', 1);
        mycrms_phone_backfill();
    } else {
        delete_option('mycrms_phone_cols');
    }
    mycrms_dbdelta("CREATE TABLE $act (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, lead_id BIGINT UNSIGNED NOT NULL,
        user_id BIGINT UNSIGNED DEFAULT 0, type VARCHAR(40) NOT NULL, title VARCHAR(255) NOT NULL,
        description TEXT, old_value VARCHAR(120) DEFAULT '', new_value VARCHAR(120) DEFAULT '',
        created_at DATETIME NOT NULL, PRIMARY KEY  (id), KEY lead_id (lead_id),
        KEY lead_type (lead_id, type, created_at), KEY type_created (type, created_at)) $charset;");
    mycrms_dbdelta("CREATE TABLE $calls (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, lead_id BIGINT UNSIGNED NOT NULL,
        user_id BIGINT UNSIGNED DEFAULT 0, direction VARCHAR(20) DEFAULT 'outgoing',
        disposition VARCHAR(60) DEFAULT '', duration_seconds INT DEFAULT 0, notes TEXT,
        recording_url VARCHAR(500) DEFAULT '', provider VARCHAR(60) DEFAULT 'manual',
        provider_call_id VARCHAR(120) DEFAULT '', recording_file VARCHAR(190) DEFAULT '', consent TINYINT(1) NOT NULL DEFAULT 0, device_id BIGINT UNSIGNED DEFAULT 0, called_at DATETIME NOT NULL,
        created_at DATETIME NOT NULL, PRIMARY KEY  (id), KEY lead_id (lead_id), KEY user_id (user_id),
        KEY user_called (user_id, called_at), KEY called_at (called_at),
        KEY provider_call_id (provider_call_id), KEY device_called (device_id, called_at)) $charset;");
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
        area_sqft DECIMAL(10,2) DEFAULT 0, photos TEXT,
        amenities TEXT,
        status VARCHAR(30) DEFAULT 'available',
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
    $won_in = mycrms_sql_stages(mycrms_won_stages());
    $wpdb->query("UPDATE $leads l JOIN (SELECT lead_id, MIN(created_at) at FROM $act WHERE type='stage' AND title LIKE '%Booked / Won%' GROUP BY lead_id) a ON a.lead_id=l.id SET l.booked_at=a.at WHERE l.booked_at IS NULL AND l.stage IN ($won_in)");
    $wpdb->query("UPDATE $leads l JOIN (SELECT lead_id, MIN(created_at) at, MIN(user_id) uid FROM $act WHERE type='stage' AND title LIKE '%Site Visit Done%' GROUP BY lead_id) a ON a.lead_id=l.id SET l.site_visit_done_at=a.at, l.site_visit_done_by=a.uid WHERE l.site_visit_done_at IS NULL");
    $wpdb->query("UPDATE $leads SET whatsapp_opt_in=1 WHERE whatsapp_consent_status='opted_in'");
    $wpdb->query("UPDATE $leads SET whatsapp_opt_in=0 WHERE whatsapp_consent_status<>'opted_in'");
    // booked_at only counts while the lead is actually Booked; clear it when
    // the stage has moved on so Dashboard/Targets KPIs reconcile with stage.
    $wpdb->query("UPDATE $leads SET booked_at=NULL WHERE stage NOT IN ($won_in) AND booked_at IS NOT NULL");
    $wpdb->query("UPDATE $leads SET booked_at=updated_at WHERE booked_at IS NULL AND stage IN ($won_in)");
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
        KEY workflow_lead (workflow_id, lead_id), KEY wait_event (wait_event, status), KEY lead_status (lead_id, status)) $charset;");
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
        PRIMARY KEY  (id), KEY user_id (user_id), KEY status (status), KEY token_hash (token_hash)) $charset;");
    mycrms_dbdelta("CREATE TABLE $media (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, entity_type VARCHAR(40) NOT NULL,
        entity_id BIGINT UNSIGNED NOT NULL, role VARCHAR(40) NOT NULL DEFAULT 'gallery',
        attachment_id BIGINT UNSIGNED DEFAULT 0, url TEXT, alt_text VARCHAR(255) DEFAULT '',
        sort_order INT NOT NULL DEFAULT 0, is_cover TINYINT(1) NOT NULL DEFAULT 0,
        created_by BIGINT UNSIGNED DEFAULT 0, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
        PRIMARY KEY  (id), KEY entity (entity_type, entity_id, role), KEY attachment_id (attachment_id)) $charset;");
    $bookings = mycrms_table('bookings');
    mycrms_dbdelta("CREATE TABLE $bookings (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        lead_id BIGINT UNSIGNED NOT NULL,
        milestone VARCHAR(20) NOT NULL,
        amount DECIMAL(14,2) NOT NULL DEFAULT 0,
        event_date DATE DEFAULT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'pending',
        updated_by BIGINT UNSIGNED DEFAULT 0,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY lead_milestone (lead_id, milestone)) $charset;");
    mycrms_bin_create_table();
    mycrms_bot_create_tables();
    mycrms_alert_create_table();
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
    $s = mycrms_landing_first_run($s);
    update_option('mycrm_settings',$s,false);
    mycrms_home_purge_soon(); // the home page may be an old copy in a host cache
    // Rewrite rules can only be registered after WordPress initializes $wp_rewrite
    // (init). During activation/upgrade on plugins_loaded it may still be null,
    // so defer the flush to init instead of fataling.
    if (mycrms_rewrite_ready()) { mycrms_add_rewrite(); flush_rewrite_rules(); }
    else { update_option('mycrms_flush_rewrite', 1); }
    if (!wp_next_scheduled('mycrms_daily_report')) { wp_schedule_event(time(),'daily','mycrms_daily_report'); }
    if (!wp_next_scheduled('mycrms_automation_tick')) { wp_schedule_event(time() + 60,'mycrms_minute','mycrms_automation_tick'); }
    // A failed upgrade leaves the old version recorded so the self-check retries it.
    if (empty($GLOBALS['mycrms_dbdelta_failed'])) { update_option('mycrms_version', MYCRMS_VERSION); }
}
register_deactivation_hook(__FILE__, function () {
    wp_clear_scheduled_hook('mycrms_daily_report'); wp_clear_scheduled_hook('mycrms_automation_tick'); wp_clear_scheduled_hook('mycrms_daily_update_check');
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
    // Transient name carries a schema revision so a new table is created without a version bump.
    if (get_option('mycrms_version') === MYCRMS_VERSION && get_transient('mycrms_schema_ok_r8')) { return; }
    if (get_transient('mycrms_schema_check_lock_r6')) { return; }
    set_transient('mycrms_schema_check_lock_r6', 1, 5 * MINUTE_IN_SECONDS);
    $required_tables = ['leads','activities','calls','followups','properties','projects','teams',
        'audit_logs','targets','workflows','workflow_versions','workflow_runs','workflow_steps',
        'lead_tags','notifications','smart_lists','devices','media','bookings','bin','bot_chats','bot_messages','bot_faq','bot_unanswered','wa_alerts'];
    $missing = false;
    foreach ($required_tables as $table) {
        $full = mycrms_table($table);
        $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$full));
        if ($exists !== $full) { $missing = true; break; }
    }
    if (!$missing) {
        $required_columns = [
            'leads'=>['booked_at','site_visit_done_at','site_visit_done_by','email_opt_out','whatsapp_consent_status','whatsapp_consent_source','whatsapp_consent_at','visit_feedback','booking_checklist','archived','phone_key','whatsapp_key','alt_phone','alt_key','preferred_language'],
            'properties'=>['amenities'],
            'calls'=>['consent','device_id','recording_file'],
            'bin'=>['lead_id','phone_key','assigned_to','team_id','channel_partner_id','deleted_at','data'],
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
    if (!$missing) { set_transient('mycrms_schema_ok_r8', 1, 12 * HOUR_IN_SECONDS); }
}
add_action('admin_init','mycrms_schema_self_check',5);
// Lead webhooks, call events and cron jobs must not wait for someone to open an admin page after an update.
add_action('rest_api_init','mycrms_schema_self_check',1);
add_action('mycrms_automation_tick','mycrms_schema_self_check',1);
add_action('mycrms_automation_tick','mycrms_phone_backfill',2);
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
// ?paged= and ?tag= are WordPress query vars: without these, CRM pages answer 404 or get redirected.
add_filter('pre_handle_404', function ($handled, $query) { return isset($query->query_vars['mycrm_route']) ? true : $handled; }, 10, 2);
add_filter('redirect_canonical', function ($url) { return get_query_var('mycrm_route', null) !== null ? false : $url; });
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
        echo '<div class="toast ' . (!empty($flash['err']) ? 'toast-error' : 'toast-ok') . '" role="' . (!empty($flash['err']) ? 'alert' : 'status') . '">'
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
    $color = (string) (mycrms_stage($stage)['color'] ?? '');
    return '<span class="badge stage-' . esc_attr($stage) . ($color ? ' has-color" style="--stage:' . esc_attr($color) : '') . '">' . esc_html($label) . '</span>';
}
/** Lost stages that are a real rejection (counted as Rejected, with a reason). The built-in Junk stage is not one. */
function mycrms_rejected_stages(): array { return array_values(array_diff(mycrms_lost_stages(), ['junk'])); }
/** Nobody has worked these yet: New, Assigned, and the first stage of a pipeline that has no "new" key. */
function mycrms_fresh_stages(): array {
    $out = ['new','assigned'];
    foreach (array_keys(mycrms_pipelines()) as $pid) {
        if (!isset(mycrms_pipeline_stages((string) $pid)['new'])) { $out[] = mycrms_entry_stage((string) $pid); }
    }
    return array_values(array_unique($out));
}
/** An automation goal is reached in that stage, or, for a Won goal, in another pipeline's Won stage. */
function mycrms_goal_reached(string $goal, string $stage): bool {
    return $goal !== '' && ($goal === $stage || (mycrms_is_won_stage($goal) && mycrms_is_won_stage($stage)
        && mycrms_stage_pipeline($goal) !== mycrms_stage_pipeline($stage)));
}
/** A posted pipeline filter: a real pipeline id, or '' (also when there is only one pipeline). */
function mycrms_pipeline_filter(string $pid): string {
    $all = mycrms_pipelines();
    return count($all) > 1 && isset($all[$pid]) ? $pid : '';
}
/** Stage keys a stage filter means. '_won' and '_lost' cover every Won or rejected stage (Dashboard cards). */
function mycrms_stage_filter_keys(string $stage): array {
    if ($stage === '_won') { return mycrms_won_stages(); }
    return $stage === '_lost' ? mycrms_rejected_stages() : [$stage];
}
/** key => label, with the pipeline name on each when there is more than one. */
function mycrms_stage_choices(): array {
    $out = mycrms_stages();
    if (count(mycrms_pipelines()) < 2) { return $out; }
    $names = mycrms_pipeline_options();
    foreach (mycrms_stage_map() as $key => $st) { $out[$key] = $st['label'] . ' (' . ($names[$st['pipeline']] ?? '') . ')'; }
    return $out;
}
/** A stage dropdown, grouped by pipeline when there is more than one. */
function mycrms_stage_select(string $name, array $options, string $current = '', string $empty = '', string $attrs = ''): void {
    if (count(mycrms_pipelines()) < 2) { mycrms_select($name, $options, $current, $empty, $attrs); return; }
    $option = static fn($k, $label): string => '<option value="' . esc_attr((string) $k) . '"' . selected($current, (string) $k, false) . '>' . esc_html((string) $label) . '</option>';
    echo '<select name="' . esc_attr($name) . '" ' . $attrs . '>';
    if ($empty !== '') { echo '<option value="">' . esc_html($empty) . '</option>'; }
    foreach (mycrms_pipeline_options() as $pid => $title) {
        $mine = array_intersect_key($options, mycrms_pipeline_stages((string) $pid));
        if (!$mine) { continue; }
        echo '<optgroup label="' . esc_attr($title) . '" data-pipeline="' . esc_attr((string) $pid) . '">';
        foreach ($mine as $k => $label) { echo $option($k, $label); }
        echo '</optgroup>';
    }
    foreach (array_diff_key($options, mycrms_stages()) as $k => $label) { echo $option($k, $label); }
    echo '</select>';
}
/** Rule-based lead temperature (no AI): Hot / Warm / Cold from stage, recency, intent signals. */
function mycrms_lead_score($lead): array {
    $stage = (string) ($lead->stage ?? '');
    if (mycrms_is_closed_stage($stage)) { return ['score'=>0,'label'=>'','why'=>'']; }
    $built_in = ['new'=>10,'assigned'=>12,'attempted'=>15,'connected'=>30,'interested'=>45,'follow_up'=>40,'site_visit_scheduled'=>60,'site_visit_done'=>70,'negotiation'=>80,'nurture'=>8];
    $pts = $built_in[$stage] ?? (int) (mycrms_stage($stage)['prob'] ?? 10); // Owner-made stages score by their chance %
    $name = isset($built_in[$stage]) ? ucfirst(str_replace('_',' ',$stage)) : (string) (mycrms_stage($stage)['label'] ?? ucfirst(str_replace('_',' ',$stage)));
    $why = [$name . " +$pts"];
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
function mycrms_temp_badge($lead, bool $with_score = false): string {
    $r = mycrms_lead_score($lead);
    if ($r['label'] === '') { return ''; }
    return '<button type="button" class="temp temp-' . strtolower($r['label']) . '" data-score="' . (int) $r['score'] . '" data-why="' . esc_attr($r['why']) . '" aria-expanded="false" aria-label="' . esc_attr($r['label'] . ' lead, score ' . $r['score'] . ' of 100. Show how it is calculated') . '">' . esc_html($r['label'] . ($with_score ? ' · ' . (int) $r['score'] : '')) . '</button>';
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
/** A lead's budget for display; '' when there is none, so the row is left out. */
function mycrms_budget_text($lead): string {
    $min = (float) ($lead->budget_min ?? 0); $max = (float) ($lead->budget_max ?? 0);
    if ($min > 0 && $max > 0) { return mycrms_money($min) . ' – ' . mycrms_money($max); }
    if ($min > 0) { return 'From ' . mycrms_money($min); }
    if ($max > 0) { return 'Up to ' . mycrms_money($max); }
    $text = trim((string) ($lead->budget ?? ''));
    return preg_match('/^[₹0.,\s]*$/u', $text) ? '' : $text;
}
/** Money inputs are shown with Indian digit grouping (assets/js/polish.js): drop the commas before any handler reads them. */
function mycrms_strip_money_commas(): void {
    $action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';
    if (strpos($action, 'mycrms_') !== 0) { return; }
    $strip = fn($v) => is_string($v) ? str_replace(',', '', $v) : $v;
    foreach (['budget_min','budget_max','deal_value','price','bk_amount'] as $key) {
        if (isset($_POST[$key])) { $_POST[$key] = $strip($_POST[$key]); }
    }
    foreach (['targets','team_targets'] as $group) {
        if (!isset($_POST[$group]) || !is_array($_POST[$group])) { continue; }
        foreach ($_POST[$group] as $id => $row) {
            if (is_array($row) && isset($row['revenue'])) { $_POST[$group][$id]['revenue'] = $strip($row['revenue']); }
        }
    }
}
add_action('admin_init', 'mycrms_strip_money_commas', 0); // runs for both admin-post.php and admin-ajax.php
function mycrms_timezone(): DateTimeZone {
    // Same zone current_time() writes in. An unset site is moved to Asia/Kolkata once (inc/p0.php).
    return wp_timezone();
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
    $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s',(string) $v,mycrms_timezone())
        ?: DateTimeImmutable::createFromFormat('Y-m-d\TH:i',(string) $v,mycrms_timezone()); // re-displayed form input
    return $dt ? $dt->format('Y-m-d\TH:i') : '';
}
function mycrms_clean_dt($v): ?string {
    $v = sanitize_text_field((string) $v); if ($v === '') { return null; }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d\TH:i',$v,mycrms_timezone())
        ?: DateTimeImmutable::createFromFormat('Y-m-d H:i:s',$v,mycrms_timezone())
        ?: DateTimeImmutable::createFromFormat('Y-m-d H:i',$v,mycrms_timezone()); // pipeline drag dialog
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
/** Extra OR terms for a lead search, so a typed number also finds "+91 98200-12345". [sql, args], empty for text searches. */
function mycrms_search_phone_sql(string $q): array {
    if (!preg_match('/^[\d\s+().\-]+$/', $q) || !get_option('mycrms_phone_cols')) { return ['', []]; }
    $key = mycrms_phone_key($q);
    if (strlen($key) < 4) { return ['', []]; }
    $like = '%' . $key . '%';
    return [' OR phone_key LIKE %s OR whatsapp_key LIKE %s OR alt_key LIKE %s', [$like, $like, $like]];
}
function mycrms_find_duplicate(string $phone, int $exclude = 0) {
    global $wpdb; $key = mycrms_phone_key($phone); if (strlen($key) < 7) { return null; }
    $clean = fn(string $c) => 'REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(' . $c . ',\' \',\'\'),\'-\',\'\'),\'+\',\'\'),\'(\',\'\'),\')\',\'\'),\'.\',\'\')';
    // 10+ digit keys match as a suffix (country code tolerated); shorter keys must match exactly.
    $op = strlen($key) >= 10 ? 'LIKE' : '=';
    $val = strlen($key) >= 10 ? '%' . $wpdb->esc_like($key) : $key;
    $unkeyed = '';
    if (get_option('mycrms_phone_cols')) {
        $hit = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('leads')
            . ' WHERE id != %d AND (phone_key = %s OR whatsapp_key = %s) LIMIT 1', $exclude, $key, $key));
        if ($hit) { return $hit; }
        $unkeyed = ' AND (phone_key IS NULL OR whatsapp_key IS NULL)'; // rows the backfill has not reached
    }
    return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('leads')
        . ' WHERE id != %d AND (' . $clean('phone') . " $op %s OR " . $clean('whatsapp') . " $op %s)$unkeyed LIMIT 1",
        $exclude, $val, $val));
}
/**
 * The lead a phone call belongs to: its phone or WhatsApp number first, then its "Other number".
 * Duplicate checks and lead intake keep using mycrms_find_duplicate(): a family number never merges leads.
 */
function mycrms_find_by_number(string $phone) {
    if ($lead = mycrms_find_duplicate($phone)) { return $lead; }
    global $wpdb; $key = mycrms_phone_key($phone);
    if (strlen($key) < 7 || !get_option('mycrms_phone_cols')) { return null; }
    return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('leads')
        . ' WHERE alt_key = %s ORDER BY archived, COALESCE(last_activity_at, created_at) DESC, id DESC LIMIT 1', $key));
}
function mycrms_menu(): array {
    $level = mycrms_level(); $biz = mycrms_business();
    $m = [['','Dashboard','dashboard'],['leads','Leads','leads'],['pipeline','Pipeline','pipeline'],
        ['follow-ups','Follow-Ups','clock'],['whatsapp','WhatsApp Queue','message'],['site-visits','Site Visits','calendar'],['calls','Call Reports','phone'],
        ['properties','Properties','home']];
    if ($biz !== 'broker') { $m[] = ['projects','Projects','building']; }
    if ($level <= 3) { $m[] = ['targets','Targets','target']; $m[] = ['automations','Automations','pipeline']; }
    if ($level <= 4) { $m[] = ['chatbot','WhatsApp Chatbot','message']; }
    $m[] = ['whatsapp-alerts','WhatsApp Alerts','bell'];
    if ($level <= 4) { $m[] = ['reports','Reports','chart']; }
    if ($level <= 4) { $m[] = ['call-app','Mobile App','phone']; }
    if ($level <= 4) { $m[] = ['untouched','Untouched Leads','clock']; }
    if ($level <= 3) { $m[] = ['campaigns','Campaigns','message']; }
    if ($level <= 2) { $m[] = ['forms','Forms','upload']; $m[] = ['import','Import','upload']; $m[] = ['team','Team','team']; }
    if ($level === 1) { $m[] = ['integrations','Integrations','settings']; $m[] = ['lead-sources','Lead Sources','upload']; $m[] = ['messages','Messages','message']; $m[] = ['settings','Settings','settings']; }
    $m[] = ['guide','Guide','book']; $m[] = ['profile','Profile','user'];
    if ($level === 5) { $m = [['','Dashboard','dashboard'],['leads','My Leads','leads'],['properties','Properties','home']];
        if ($biz !== 'broker') { $m[] = ['projects','Projects','building']; }
        if (mycrms_alert_role_events(5)) { $m[] = ['whatsapp-alerts','WhatsApp Alerts','bell']; }
        $m[] = ['guide','Guide','book']; $m[] = ['profile','Profile','user']; }
    return mycrms_access_menu($m);
}
function mycrms_role_label(int $uid = 0): string {
    $u = $uid ? get_userdata($uid) : wp_get_current_user();
    if (!$u) { return ''; }
    if (in_array('administrator', (array) $u->roles, true)) { return 'Owner'; } // same name as the designation: an Administrator is the CRM Owner
    foreach (mycrms_role_levels() as $lvl => $r) { if (in_array($r[0], (array) $u->roles, true)) { return $r[1]; } }
    return 'User';
}

/** Seconds under a minute, otherwise minutes to one decimal. */
function mycrms_duration(float $seconds): string {
    return $seconds < 60 ? (int) round($seconds) . ' sec' : round($seconds / 60, 1) . ' min';
}

/* ---------------- App shell / router ---------------- */
/** Team page "Last Active": set on every CRM page view, written at most once in 5 minutes. */
function mycrms_touch_last_active(int $uid): void {
    $last = (string) get_user_meta($uid, 'mycrm_last_active', true);
    if ($last === '' || current_time('timestamp') - (int) strtotime($last) >= 5 * MINUTE_IN_SECONDS) {
        update_user_meta($uid, 'mycrm_last_active', mycrms_now());
    }
}
function mycrms_render_app(string $route): void {
    ob_start(); // pages may still redirect (deleted record, no access) after the shell has started printing
    $route = trim($route, '/');
    $parts = $route === '' ? [] : explode('/', $route);
    $page = $parts[0] ?? '';
    // /crm/call-app/ was renamed to /crm/mobile-app/. Old links redirect (query kept); permissions still use the call-app key.
    if ($page === 'call-app') { wp_safe_redirect(add_query_arg(array_map('rawurlencode', array_filter(wp_unslash($_GET), 'is_string')), mycrms_url('mobile-app')), 301); exit; }
    if ($page === 'mobile-app') { $page = $parts[0] = 'call-app'; }
    if ($page === 'login') { mycrms_login_page(); return; }
    if (!is_user_logged_in()) { mycrms_redirect('login'); }
    if (!mycrms_can_use()) {
        mycrms_head('No Access');
        echo '<div class="login-wrap"><div class="login-card"><h1>' . esc_html(mycrms_app_name()) . '</h1><p>Your account does not have CRM access. Contact your manager.</p><p><a class="btn" href="' . esc_url(wp_logout_url(mycrms_url('login'))) . '">Logout</a></p></div></div>';
        mycrms_foot(); return;
    }
    mycrms_touch_last_active(get_current_user_id());
    // The huddle window has no side menu: it stays open while the CRM is used in another tab.
    if ($page === 'huddle' && (isset($_GET['to']) || isset($_GET['join'])) && mycrms_huddle_allowed(get_current_user_id())) { mycrms_huddle_window(); return; }
    $level = mycrms_level();
    $gates = ['whatsapp-setup'=>1,'team'=>2,'import'=>2,'settings'=>1,'integrations'=>1,'messages'=>1,'forms'=>2,'pipelines'=>4,'reports'=>4,'targets'=>3,'automations'=>3,'call-app'=>4,'whatsapp'=>4,'chatbot'=>4,'access'=>1,'lead-sources'=>1,'untouched'=>4,'campaigns'=>3,'bin'=>2];
    if (isset($gates[$page]) && $level > $gates[$page]) { mycrms_notice_redirect('', 'You do not have access to that screen.', true); }
    if ($page === 'projects' && mycrms_business() === 'broker') { mycrms_notice_redirect('', 'Projects module is off in Broker mode. Change Business Type in Settings.', true); }
    if ($level === 5 && in_array($page, ['pipelines','pipeline','follow-ups','site-visits','calls','targets','reports'], true)) {
        mycrms_notice_redirect('leads', 'That screen is not available for Channel Partners.', true);
    }
    // Dashboard can never be turned off, so this redirect cannot loop.
    if (mycrms_access_route_denied($parts)) { mycrms_notice_redirect('', 'Your access settings do not include that screen.', true); }
    $titles = ['pipelines'=>'Edit pipeline','follow-ups'=>'Follow-Ups','calls'=>'Call Reports','call-app'=>'Mobile App','whatsapp'=>'WhatsApp Queue','chatbot'=>'WhatsApp Chatbot','whatsapp-alerts'=>'WhatsApp Alerts','whatsapp-setup'=>'WhatsApp Setup','access'=>'Features & Access']; // match the page headings
    $known = ['','leads','pipeline','follow-ups','whatsapp','chatbot','whatsapp-alerts','whatsapp-setup','site-visits','calls','properties','projects','reports','team','import','settings','access','lead-sources','call-app','guide','huddle','chat','profile','targets','automations','notifications','untouched','campaigns','integrations','messages','forms','pipelines','bin'];
    if ($page === 'bin' && !mycrms_bin_can()) { mycrms_notice_redirect('', 'You do not have access to that screen.', true); }
    if (!in_array($page, $known, true)) { status_header(404); $titles[$page] = 'Page not found'; } // matches the switch default below
    mycrms_head($titles[$page] ?? ucwords(str_replace('-', ' ', $page ?: 'Dashboard')));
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
        case 'bin': mycrms_page_bin(); break;
        case 'pipelines': mycrms_page_pipelines(); break;
        case 'integrations': mycrms_page_integrations($parts); break;
        case 'messages': mycrms_page_messages(); break;
        case 'forms': mycrms_page_forms($parts); break;
        case 'follow-ups': mycrms_page_followups(); break;
        case 'untouched': mycrms_page_untouched(); break;
        case 'campaigns': mycrms_page_campaigns($parts); break;
        case 'whatsapp': mycrms_page_wa_queue(); break;
        case 'chatbot': mycrms_page_chatbot($parts); break;
        case 'whatsapp-alerts': mycrms_page_alerts($parts); break;
        case 'whatsapp-setup': mycrms_page_wa_wizard($parts); break;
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
        case 'access': mycrms_page_access(); break;
        case 'lead-sources': mycrms_page_lead_sources(); break;
        case 'call-app': mycrms_page_call_app(); break;
        case 'guide': mycrms_page_guide(); break;
        case 'huddle': mycrms_page_huddle(); break;
        case 'chat': mycrms_page_chat(); break;
        case 'profile': mycrms_page_profile(); break;
        case 'targets': mycrms_page_targets(); break;
        case 'automations': mycrms_page_automations($parts); break;
        case 'notifications': mycrms_page_notifications(); break;
        default:
            echo '<div class="card"><h2>Page not found</h2><p>This address does not match any CRM screen.</p><p class="btn-row"><a class="btn" href="' . esc_url(mycrms_url()) . '">Go to Dashboard</a>';
            foreach (['leads'=>'Leads','follow-ups'=>'Follow-Ups','guide'=>'Guide'] as $slug => $label) {
                if (mycrms_level() === 5 && $slug === 'follow-ups') { continue; }
                echo ' <a class="btn btn-ghost" href="' . esc_url(mycrms_url($slug)) . '">' . esc_html($label) . '</a>';
            }
            echo '</p></div>';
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
    echo '<link rel="manifest" href="' . esc_url(mycrms_url('manifest.webmanifest')) . '"><meta name="theme-color" content="#101a33">'
        . '<meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes">'
        . '<meta name="apple-mobile-web-app-status-bar-style" content="' . ($theme === 'dark' ? 'black' : 'default') . '"><meta name="apple-mobile-web-app-title" content="' . esc_attr(mycrms_app_name()) . '">'
        . '<link rel="apple-touch-icon" href="' . esc_url(MYCRMS_URL . 'assets/icons/apple-touch-icon.png') . '">'
        . '<link rel="icon" type="image/png" href="' . esc_url(MYCRMS_URL . 'assets/icons/icon-192.png') . '">';
    echo '<meta name="robots" content="noindex,nofollow">';
    echo '<title>' . esc_html($title) . ' — ' . esc_html(mycrms_app_name()) . '</title>';
    echo '<link rel="stylesheet" href="' . esc_url(MYCRMS_URL . 'assets/css/crm.css?ver=' . MYCRMS_VERSION . '.' . (int) @filemtime(MYCRMS_PATH . 'assets/css/crm.css')) . '">';
    echo '<link rel="stylesheet" href="' . esc_url(MYCRMS_URL . 'assets/css/premium.css?ver=' . MYCRMS_VERSION . '.' . (int) @filemtime(MYCRMS_PATH . 'assets/css/premium.css')) . '">';
    echo '<link rel="stylesheet" href="' . esc_url(MYCRMS_URL . 'assets/css/features.css?ver=' . MYCRMS_VERSION . '.' . (int) @filemtime(MYCRMS_PATH . 'assets/css/features.css')) . '">';
    echo '<link rel="stylesheet" href="' . esc_url(MYCRMS_URL . 'assets/css/charts.css?ver=' . MYCRMS_VERSION . '.' . (int) @filemtime(MYCRMS_PATH . 'assets/css/charts.css')) . '">';
    echo '<link rel="stylesheet" href="' . esc_url(MYCRMS_URL . 'assets/css/polish.css?ver=' . MYCRMS_VERSION . '.' . (int) @filemtime(MYCRMS_PATH . 'assets/css/polish.css')) . '">';
    echo '<link rel="stylesheet" href="' . esc_url(MYCRMS_URL . 'assets/css/preview.css?ver=' . MYCRMS_VERSION . '.' . (int) @filemtime(MYCRMS_PATH . 'assets/css/preview.css')) . '">';
    echo '<script>if(!document.documentElement.dataset.themeSet&&window.matchMedia&&matchMedia("(prefers-color-scheme: dark)").matches&&'
        . json_encode($theme === 'light' && !get_user_meta(get_current_user_id(), 'mycrm_theme', true)) . '){document.documentElement.dataset.theme="dark";}</script>';
    foreach (['pipeline','forms','integrations','bot','alerts','wizard','messages'] as $css) { echo '<link rel="stylesheet" href="' . esc_url(MYCRMS_URL . 'assets/css/' . $css . '.css?ver=' . MYCRMS_VERSION . '.' . (int) @filemtime(MYCRMS_PATH . 'assets/css/' . $css . '.css')) . '">'; }
    echo mycrms_accent_css();
    echo mycrms_access_head();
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
    // Icons for Add, Edit and Delete buttons (assets/js/polish.js puts them in front of the label).
    echo '<script>window.MYCRM_ICONS=' . wp_json_encode(['add'=>mycrms_icon('plus'),'edit'=>mycrms_icon('edit'),'delete'=>mycrms_icon('trash')], JSON_HEX_TAG) . ';</script>';
    echo '<script>window.MYCRM_SW=' . wp_json_encode(['url'=>mycrms_url('sw.js'),'scope'=>wp_parse_url(mycrms_url(), PHP_URL_PATH)]) . ';</script>';
    echo '<script defer src="' . esc_url(MYCRMS_URL . 'assets/js/crm.js?ver=' . MYCRMS_VERSION . '.' . (int) @filemtime(MYCRMS_PATH . 'assets/js/crm.js')) . '"></script>';
    echo '<script defer src="' . esc_url(MYCRMS_URL . 'assets/js/premium.js?ver=' . MYCRMS_VERSION . '.' . (int) @filemtime(MYCRMS_PATH . 'assets/js/premium.js')) . '"></script>';
    echo '<script defer src="' . esc_url(MYCRMS_URL . 'assets/js/charts.js?ver=' . MYCRMS_VERSION . '.' . (int) @filemtime(MYCRMS_PATH . 'assets/js/charts.js')) . '"></script>';
    echo '<script defer src="' . esc_url(MYCRMS_URL . 'assets/js/polish.js?ver=' . MYCRMS_VERSION . '.' . (int) @filemtime(MYCRMS_PATH . 'assets/js/polish.js')) . '"></script>';
    // Sidebar More menu (every page) and Features & Access helpers.
    echo '<script defer src="' . esc_url(MYCRMS_URL . 'assets/js/access.js?ver=' . MYCRMS_VERSION . '.' . (int) @filemtime(MYCRMS_PATH . 'assets/js/access.js')) . '"></script>';
    if (is_user_logged_in() && mycrms_can_use()) { // business data for previews: team members only
        echo '<script>window.MYCRM_PV=' . wp_json_encode(mycrms_preview_config(), JSON_HEX_TAG | JSON_HEX_AMP) . ';</script>';
        echo '<script defer src="' . esc_url(MYCRMS_URL . 'assets/js/preview.js?ver=' . MYCRMS_VERSION . '.' . (int) @filemtime(MYCRMS_PATH . 'assets/js/preview.js')) . '"></script>';
    }
    mycrms_p0_foot();
    if (is_user_logged_in() && mycrms_team_mode(get_current_user_id()) !== 'off') { mycrms_huddle_script(); }
    echo '</body></html>';
}
function mycrms_shell_open(string $page): void {
    $user = wp_get_current_user();
    echo '<div class="app"><aside class="sidebar"><div class="sidebar-head"><a class="logo" href="' . esc_url(mycrms_url()) . '">' . mycrms_logo_html() . '<span class="brand-name">' . esc_html(mycrms_app_name()) . '</span></a>'
        . '<button class="icon-btn sidebar-toggle" type="button" aria-label="Collapse sidebar" aria-expanded="true">' . mycrms_icon('chevron-left') . '</button></div><nav>';
    $link = static function (array $item) use ($page): void {
        $active = ($page === $item[0]) ? ' active' : '';
        echo '<a class="nav-item' . $active . '" title="' . esc_attr($item[1]) . '"' . ($active ? ' aria-current="page"' : '') . ' href="' . esc_url(mycrms_url($item[0])) . '">' . mycrms_icon($item[2]) . '<span class="nav-label">' . esc_html($item[1]) . '</span></a>';
    };
    [$main_items, $more_items] = mycrms_access_split_menu(mycrms_menu());
    foreach ($main_items as $item) { $link($item); }
    if ($more_items) {
        echo '<details class="nav-more"' . (in_array($page, array_column($more_items, 0), true) ? ' open' : '') . '><summary class="nav-item" title="More">'
            . mycrms_icon('more') . '<span class="nav-label">More</span><span class="nav-more-end"><span class="nav-more-count">' . count($more_items) . '</span>' . mycrms_icon('chevron-down') . '</span></summary><div class="nav-more-list">';
        mycrms_nav_render($more_items, $link);
        echo '</div></details>';
    }
    echo '</nav><div class="version-tag">Version ' . esc_html(MYCRMS_VERSION) . '</div><div class="side-user profile-footer"><a class="side-profile" href="' . esc_url(mycrms_url('profile')) . '">' . mycrms_avatar_html($user, 40) . '<span class="profile-meta"><strong>' . esc_html(mycrms_person_name($user->display_name)) . '</strong><small>' . esc_html(mycrms_designation_label()) . '</small></span></a>'
        . '<a class="profile-logout" href="' . esc_url(wp_logout_url(mycrms_url('login'))) . '" title="Logout" aria-label="Logout">' . mycrms_icon('logout') . '<span>Logout</span></a></div></aside>';
    echo '<main class="main" id="crm-main"><header class="topbar"><button type="button" class="icon-btn topbar-back" id="crm-back" aria-label="Go back" title="Back">' . mycrms_icon('chevron-left') . '</button>'
        . '<div class="appbar-id"><a class="appbar-logo" href="' . esc_url(mycrms_url()) . '" tabindex="-1" aria-hidden="true">' . mycrms_logo_html() . '</a>'
        . '<div class="appbar-text"><a class="appbar-app" href="' . esc_url(mycrms_url()) . '">' . esc_html(mycrms_app_name()) . '</a></div></div>'
        . '<form class="top-search" method="get" action="' . esc_url(mycrms_url('leads')) . '">';
    echo mycrms_icon('search') . '<label class="sr-only" for="global-search">Search leads</label>'
        . '<input id="global-search" type="search" name="q" placeholder="Search leads… (press Enter)" enterkeyhint="search" value=""></form>';
    global $wpdb;
    $unread = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . mycrms_table('notifications')
        . ' WHERE user_id=%d AND is_read=0', get_current_user_id()));
    echo '<div class="top-actions"><a class="icon-btn" id="crm-bell" href="' . esc_url(mycrms_url('notifications'))
        . '" aria-label="Notifications (' . $unread . ' unread)">' . mycrms_icon('bell')
        . ($unread ? '<span class="badge">' . $unread . '</span>' : '') . '</a>'
        . '<button class="icon-btn" id="theme-toggle" type="button" aria-label="Toggle dark mode" data-ajax="'
        . esc_url(admin_url('admin-ajax.php')) . '" data-nonce="' . esc_attr(wp_create_nonce('mycrms_theme')) . '">'
        . mycrms_icon('sun') . '</button>'
        . (mycrms_chat_allowed(get_current_user_id()) ? '<a class="icon-btn has-count" id="crm-chat" href="' . esc_url(mycrms_url('chat')) . '" aria-label="Chat" title="Chat">' . mycrms_icon('message')
            . (($n = mycrms_chat_unread(get_current_user_id())['count']) ? '<span class="badge">' . (int) $n . '</span>' : '') . '</a>' : '')
        . (mycrms_huddle_allowed(get_current_user_id()) ? '<a class="icon-btn" href="' . esc_url(mycrms_url('huddle')) . '" aria-label="Huddle" title="Huddle">' . mycrms_icon('headphones') . '</a>' : '')
        . '<a class="btn" href="' . esc_url(mycrms_url('leads/new')) . '">'
        . mycrms_icon('plus') . 'Add Lead</a>';
    echo '<div class="profile-menu"><button class="top-user" type="button" aria-label="Your account" aria-haspopup="menu" aria-expanded="false">'
        . mycrms_avatar_html($user, 36) . '<span class="profile-meta"><strong>' . esc_html(mycrms_person_name($user->display_name))
        . '</strong><small>' . esc_html(mycrms_designation_label()) . '</small></span>' . mycrms_icon('chevron-down')
        . '</button><div class="profile-dropdown" role="menu" hidden>'
        . '<a role="menuitem" href="' . esc_url(mycrms_url('profile')) . '">' . mycrms_icon('user') . 'Profile</a>'
        . (mycrms_huddle_allowed(get_current_user_id()) ? '<a role="menuitem" href="' . esc_url(mycrms_url('huddle')) . '">' . mycrms_icon('headphones') . 'Huddle</a>' : '')
        . (mycrms_chat_allowed(get_current_user_id()) ? '<a role="menuitem" href="' . esc_url(mycrms_url('chat')) . '">' . mycrms_icon('message') . 'Chat</a>' : '')
        . '<a role="menuitem" href="' . esc_url(mycrms_url('profile') . '#tab-appearance') . '">' . mycrms_icon('sun') . 'Theme &amp; colors</a>'
        . '<button type="button" role="menuitem" class="menu-theme" data-theme-menu>' . mycrms_icon('sun') . 'Dark mode</button>'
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
    mycrms_quickadd_foot();
    mycrms_search_foot();
    if ($current === 'pipelines') { echo '<script defer src="' . esc_url(MYCRMS_URL . 'assets/js/pipeline.js?ver=' . MYCRMS_VERSION . '.' . (int) @filemtime(MYCRMS_PATH . 'assets/js/pipeline.js')) . '"></script>'; }
    if ($current === 'mobile-app') { $current = 'call-app'; } // menu slug
    echo '</div></main></div>';
    $sub = trim((string) get_query_var('mycrm_route', ''), '/');
    if (mycrms_level() !== 5 && in_array($sub, ['', 'leads', 'pipeline', 'follow-ups'], true)) {
        echo '<a class="fab" href="' . esc_url(mycrms_url('leads/new')) . '" aria-label="Add Lead">' . mycrms_icon('plus') . '</a>';
    }
    $items = [['','Dashboard','dashboard'],['leads','Leads','leads'],['follow-ups','Follow-Ups','clock'],['pipeline','Pipeline','pipeline']];
    if (mycrms_level() === 5) { $items = [['','Dashboard','dashboard'],['leads','My Leads','leads'],['properties','Properties','home']]; }
    $items = array_values(array_filter($items, static fn($i) => !mycrms_module_denied($i[0])));
    global $wpdb;
    $overdue = mycrms_level() === 5 ? 0 : mycrms_overdue_followup_count();
    $unread = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . mycrms_table('notifications')
        . ' WHERE user_id=%d AND is_read=0', get_current_user_id()));
    $badge = static function (int $n, string $what): string {
        return $n > 0 ? '<b class="nav-badge">' . ($n > 99 ? '99+' : $n) . '<span class="sr-only"> ' . esc_html($what) . '</span></b>' : '';
    };
    echo '<nav class="bottom-nav" aria-label="Mobile">';
    foreach ($items as $i) {
        $active = $current === $i[0];
        echo '<a class="' . ($active ? 'active' : '') . '"' . ($active ? ' aria-current="page"' : '')
            . ' href="' . esc_url(mycrms_url($i[0])) . '">' . mycrms_icon($i[2]) . '<span>' . esc_html($i[1]) . '</span>'
            . ($i[0] === 'follow-ups' ? $badge($overdue, 'overdue') : '') . '</a>';
    }
    $in_more = !in_array($current, array_column($items, 0), true); // this screen is opened from More
    echo '<button type="button"' . ($in_more ? ' class="active"' : '') . ' id="more-nav-button" aria-expanded="false" aria-controls="more-sheet">'
        . mycrms_icon('more') . '<span>More</span>' . $badge($unread, 'unread notifications') . '</button></nav>';
    echo '<div class="more-sheet" id="more-sheet" role="navigation" aria-label="More navigation">';
    echo '<div class="more-head"><strong>Menu</strong><button type="button" class="more-close" aria-label="Close menu">' . mycrms_icon('chevron-down') . '</button></div>';
    $sheet = array_values(array_filter(mycrms_menu(), static fn($i) => !in_array($i[0], array_column($items, 0), true)));
    mycrms_nav_render($sheet, static function (array $item) use ($current): void {
        echo '<a' . ($current === $item[0] ? ' class="active" aria-current="page"' : '') . ' href="' . esc_url(mycrms_url($item[0])) . '">' . mycrms_icon($item[2]) . '<span>' . esc_html($item[1]) . '</span></a>';
    });
    echo '<a href="' . esc_url(mycrms_url('notifications')) . '">' . mycrms_icon('bell') . '<span>Notifications</span>' . $badge($unread, 'unread') . '</a>';
    echo '<button type="button" data-open-help>' . mycrms_icon('book') . '<span>Quick help</span></button>';
    echo '<a href="' . esc_url(wp_logout_url(mycrms_url('login'))) . '">' . mycrms_icon('logout') . '<span>Logout</span></a></div>';
    echo '<div class="client-toasts" id="client-toasts" aria-live="polite"></div>';
}
/**
 * The site home: the landing page when it is on, for everyone, signed in or not. When it is off and
 * there is no home page of the owner, visitors go to the CRM login and CRM users to the CRM.
 * Priority 0, so it also comes before an older copy of the landing theme.
 */
add_action('template_redirect', function (): void {
    if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST) || is_feed() || is_preview() || is_customize_preview()) { return; }
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET','HEAD'], true) || !is_front_page()) { return; }
    if (get_query_var('mycrm_route', null) !== null && get_query_var('mycrm_route', null) !== '') { return; }
    if (isset($_GET['nolanding'])) { return; }
    $path = (string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    if (rtrim($path, '/') !== rtrim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/')) { return; }
    $s = mycrms_settings();
    $on = ($s['landing_enabled'] ?? '0') === '1';
    $ours = get_option('show_on_front') === 'page' && mycrms_public_key((int) get_option('page_on_front')) === 'landing';
    if (!$on && !$ours && !mycrms_home_is_empty()) { return; }
    if ($on) { mycrms_render_landing($s); exit; }
    // Switched off. A signed-in user without CRM access keeps the normal site.
    if (is_user_logged_in() && !mycrms_can_use()) { return; }
    do_action('litespeed_control_set_nocache', 'CRM landing page is off');
    nocache_headers(); wp_safe_redirect(mycrms_url(is_user_logged_in() ? '' : 'login'), 302); exit;
}, 0);
function mycrms_login_page(): void {
    if (is_user_logged_in() && mycrms_can_use()) { mycrms_redirect(''); }
    if (mycrms_request_key($_GET, 'step') === 'code') { mycrms_2fa_login_page(); return; }
    mycrms_head('Login');
    echo '<div class="login-wrap"><div class="login-card"><div class="logo center">' . mycrms_logo_html() . ' ' . esc_html(mycrms_app_name()) . '</div>';
    echo '<p class="muted center">Team login</p>';
    mycrms_render_flash();
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="mycrms_login">';
    wp_nonce_field('mycrms_login');
    echo '<label>Username or Email' . mycrms_help('login.user') . '<input name="log" required autocomplete="username"></label>';
    echo '<label>Password<input type="password" name="pwd" required autocomplete="current-password"></label>';
    echo '<label class="check"><input type="checkbox" name="remember" value="1"> Remember me</label>';
    echo '<button class="btn btn-block" type="submit">Login to CRM</button></form>';
    echo '<p class="muted center"><a href="' . esc_url(wp_lostpassword_url(mycrms_url('login'))) . '">Forgot password?</a></p>'
        . '<p class="muted center">Team members can download the Android app from <strong>Mobile App</strong> after logging in.</p>';
    $links = [];
    foreach (mycrms_public_links() as [$label, $url]) { $links[] = '<a href="' . esc_url($url) . '">' . esc_html($label) . '</a>'; }
    if ($links) { echo '<p class="muted center">' . implode(' · ', $links) . '</p>'; }
    echo '</div></div>';
    mycrms_foot();
}
add_action('admin_post_nopriv_mycrms_login', 'mycrms_handle_login');
add_action('admin_post_mycrms_login', 'mycrms_handle_login');
function mycrms_handle_login(): void {
    // A login form left open (second tab, back button, double tap) carries a guest nonce that
    // fails once signed in. Go to the Dashboard instead of queuing a "Security check failed" flash.
    if (is_user_logged_in() && mycrms_can_use()) { mycrms_redirect(''); }
    if (!isset($_POST['_wpnonce']) || !wp_verify_nonce(mycrms_request_text($_POST, '_wpnonce'), 'mycrms_login')) {
        mycrms_notice_redirect('login', 'Security check failed. Please try again.', true);
    }
    $login = mycrms_request_text($_POST, 'log');
    $user = wp_signon([
        'user_login' => $login,
        'user_password' => (string) wp_unslash($_POST['pwd'] ?? ''),
        'remember' => !empty($_POST['remember']),
    ], is_ssl());
    if (is_wp_error($user)) { // limits are counted in inc/security.php
        if ($user->get_error_code() === 'mycrm_locked') { mycrms_notice_redirect('login', $user->get_error_message(), true); }
        // Generic error: do not reveal whether the username/email exists.
        mycrms_notice_redirect('login', 'Invalid username/email or password.', true);
    }
    wp_set_current_user($user->ID);
    if (!mycrms_can_use()) { wp_logout(); mycrms_notice_redirect('login', 'This account does not have CRM access.', true); }
    update_user_meta($user->ID, 'mycrm_last_active', mycrms_now());
    mycrms_audit('login', 'user', (int) $user->ID);
    delete_transient(mycrms_flash_key()); // errors from before sign-in must not show on the Dashboard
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
            . esc_attr($item->alt_text ?: $title) . '" width="300" height="130" loading="lazy" decoding="async" onerror="this.closest(\'.media-thumb\').classList.add(\'broken\')"></button>';
    }
    return $html . '</div>';
}
/**
 * Make a smaller WebP copy of an uploaded JPG or PNG: turned upright, at most 1920px, camera data removed.
 * Returns the temporary file, or '' to keep the original (no WebP support, or anything went wrong).
 */
function mycrms_to_webp(string $path, string $mime): string {
    if (!in_array($mime, ['image/jpeg','image/png'], true) || !is_uploaded_file($path)) { return ''; }
    // GD stops with a fatal error on palette PNGs, so those are kept as they are.
    if ($mime === 'image/png' && ord((string) @file_get_contents($path, false, null, 25, 1)) === 3) { return ''; }
    if (!wp_image_editor_supports(['mime_type'=>'image/webp'])) { return ''; }
    $editor = wp_get_image_editor($path);
    if (is_wp_error($editor)) { return ''; }
    if (method_exists($editor, 'maybe_exif_rotate')) { $editor->maybe_exif_rotate(); }
    $size = $editor->get_size();
    if (max($size['width'], $size['height']) > 1920) { $editor->resize(1920, 1920, false); }
    $editor->set_quality(82);
    $saved = $editor->save(wp_tempnam('mycrm') . '.webp', 'image/webp');
    return is_wp_error($saved) ? '' : (string) $saved['path'];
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
    // The company logo stays as uploaded: some email programs cannot show WebP.
    $webp = $field === 'company_logo' ? '' : mycrms_to_webp((string) $file['tmp_name'], (string) $check['type']);
    if ($webp !== '') {
        $base = pathinfo(sanitize_file_name((string) $file['name']), PATHINFO_FILENAME) ?: 'photo';
        $attachment_id = media_handle_sideload(['name'=>$base . '.webp','tmp_name'=>$webp], 0);
        if (is_file($webp)) { @unlink($webp); }
    } else {
        $attachment_id = media_handle_upload($field,0,[],['test_form'=>false]);
    }
    if (is_wp_error($attachment_id)) {
        return ['ok'=>false,'message'=>$attachment_id->get_error_message()];
    }
    update_post_meta((int) $attachment_id, '_mycrm_upload', '1'); // lets uninstall.php find CRM uploads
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
    $alts = is_array($_POST['media_alt'] ?? null) ? wp_unslash($_POST['media_alt']) : []; // stored raw, or quotes gain a backslash per save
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
                    . '" alt="' . esc_attr($item->alt_text ?: $title) . '" width="200" height="110" loading="lazy" decoding="async">'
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
            . '" alt="Company logo" decoding="async"></span>';
    }
    return '<span class="logo-mark">M</span>';
}

function mycrms_avatar_html($user, int $size = 72, bool $photo = true): string {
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
    if ($photo && $custom !== '' && wp_http_validate_url($custom)) {
        return '<img class="avatar" width="' . $size . '" height="' . $size . '" src="' . esc_url($custom)
            . '" alt="" loading="lazy" onerror="this.remove()">';
    }
    $class = $size <= 38 ? ' avatar-small' : '';
    return '<span class="avatar avatar-initials' . $class . '" style="width:' . $size . 'px;height:' . $size
        . 'px" aria-hidden="true">' . esc_html($initials ?: 'U') . '</span>';
}
function mycrms_achievement_blank(): array {
    return ['calls'=>0,'connected'=>0,'talk_seconds'=>0,'site_visits'=>0,'bookings'=>0,'revenue'=>0.0];
}
/**
 * Month figures keyed by user ID, three grouped queries in total. $uid > 0 limits them to one user.
 * Calls count only when matched to a lead, and a missed incoming call from the phone is not a call made.
 */
function mycrms_achievements(string $month, int $uid = 0): array {
    global $wpdb;
    [, $start, $end] = mycrms_month_range($month);
    $connected = "'" . implode("','", mycrms_connected_dispositions()) . "'";
    $out = [];
    $run = function (string $select, string $table, string $user_col, string $date, string $extra = '') use ($wpdb, &$out, $uid, $start, $end): void {
        $args = [$start, $end];
        if ($uid > 0) { $extra .= " AND $user_col=%d"; $args[] = $uid; }
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT $user_col uid, $select FROM $table WHERE $date>=%s AND $date<%s$extra GROUP BY $user_col", $args), ARRAY_A) as $r) {
            $id = (int) $r['uid']; unset($r['uid']);
            $out[$id] = $out[$id] ?? mycrms_achievement_blank();
            foreach ($r as $k => $v) { $out[$id][$k] = $k === 'revenue' ? (float) $v : (int) $v; }
        }
    };
    $run('COUNT(*) calls, SUM(c.disposition IN (' . $connected . ')) connected, COALESCE(SUM(c.duration_seconds),0) talk_seconds',
        mycrms_table('calls') . ' c', 'c.user_id', 'c.called_at', ' AND c.lead_id>0 AND ' . mycrms_speed_call_where('c'));
    $run('COUNT(*) site_visits', mycrms_table('leads'), 'site_visit_done_by', 'site_visit_done_at');
    $run('COUNT(*) bookings, COALESCE(SUM(deal_value),0) revenue', mycrms_table('leads'), 'assigned_to', 'booked_at');
    return $out;
}
function mycrms_achievement(int $uid, string $month): array {
    return mycrms_achievements($month, $uid)[$uid] ?? mycrms_achievement_blank();
}
/** All target rows of a month, keyed "user_id:team_id". */
function mycrms_target_rows(string $month): array {
    global $wpdb;
    $out = [];
    foreach ((array) $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mycrms_table('targets') . ' WHERE period_month=%s', $month)) as $r) {
        $out[(int) $r->user_id . ':' . (int) $r->team_id] = $r;
    }
    return $out;
}
function mycrms_team_achievement(int $team_id, string $month, ?array $all = null): array {
    $total = mycrms_achievement_blank();
    $all = $all ?? mycrms_achievements($month);
    foreach (get_users(['meta_key'=>'mycrm_team_id','meta_value'=>$team_id]) as $u) {
        $a = $all[(int) $u->ID] ?? mycrms_achievement_blank();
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
    $pct = min(100, floor($achieved * 100 / $target));
    $class = $target <= 0 ? 'pace-none' : ($pct >= 100 || $pct >= ($pace > 0 ? $pace * 0.9 : 90) ? 'pace-green' : ($pct >= $pace * 0.65 ? 'pace-amber' : 'pace-red'));
    $a = $money ? mycrms_money($achieved) : number_format($achieved);
    $t = $money ? mycrms_money($target) : number_format($target);
    $real = (int) floor($achieved * 100 / $target);
    $left = $achieved >= $target ? 'Target met' : ($money ? mycrms_money($target - $achieved) : number_format($target - $achieved)) . ' to go';
    $status = $real >= 100 ? '✓ Target met' : ($class === 'pace-green' ? '✓ On pace' : ($class === 'pace-amber' ? '! Slightly behind' : '▼ Behind pace'));
    echo '<div class="progress-row"' . mycrms_chart_tip($label . "\n" . $a . ' of ' . $t . "\n" . $left . ($pace > 0 ? "\nExpected by today: " . (int) $pace . '%' : '')) . '><div><strong>' . esc_html($label) . '</strong><small>'
        . esc_html($a) . ' / ' . esc_html($t) . ' · ' . $real . '%</small></div>';
    echo '<div class="progress-track" role="progressbar" aria-label="' . esc_attr($label) . ' progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . (int) $pct . '"><i class="' . esc_attr($class) . '" style="width:' . (int) $pct . '%"></i>';
    if ($pace > 0 && $pace < 100) { echo '<span class="pace-marker" style="left:' . (int) $pace . '%" title="Month pace"></span>'; }
    echo '</div><span class="progress-status ' . esc_attr($class) . '">' . esc_html($status) . '</span></div>';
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
    echo '<p class="muted">Month pace marker: ' . (int) $pace . '% of the month has elapsed; progress should ideally reach the marker line on each bar. Talk time: '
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
    $all = mycrms_achievements($month);
    foreach ($users as $u) {
        if (get_user_meta($u->ID, 'mycrm_active', true) === '0') { continue; }
        $a = $all[(int) $u->ID] ?? mycrms_achievement_blank();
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
            . ' · ' . mycrms_plural((int) $mine['a']['calls'], 'call') . ' · '. (int) $mine['a']['connected'] . ' connected.</p>'
            : '<p class="muted">No activity yet this month.</p>';
    } else {
        foreach (array_slice($rows, 0, 10) as $i => $row) {
            echo '<div class="list-row"><div><strong>#' . ($i + 1) . ' ' . esc_html(mycrms_person_name($row['user']->display_name)) . '</strong>'
                . '<small>' . esc_html(mycrms_designation_label($row['user']->ID)) . ' · '
                . mycrms_plural((int) $row['a']['calls'], 'call') . ' · '. (int) $row['a']['connected'] . ' connected · '
                . mycrms_plural((int) $row['a']['site_visits'], 'visit') . ' · ' . mycrms_plural((int) $row['a']['bookings'], 'booking') . '</small></div></div>';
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
        . '<div style="flex:1;min-width:min(320px,100%)"><h1>' . esc_html(mycrms_person_name($user->display_name)) . '</h1>'
        . '<p class="subtitle">' . esc_html($user->user_email) . '</p><div class="chip-row">'
        . '<span class="badge designation">' . esc_html(mycrms_designation_label()) . '</span>'
        . (mycrms_role_label() !== mycrms_designation_label() ? '<span class="badge role">' . esc_html(mycrms_role_label()) . '</span>' : '')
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
        . '<button type="button" data-tab-button="notifications" aria-selected="false">Notifications</button>'
        . '<button type="button" data-tab-button="appearance" aria-selected="false">Appearance</button></div>';
    echo '<section class="card" data-tab-panel="profile"><h2>Profile Details</h2>'
        . '<form method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '">'
        . '<input type="hidden" name="action" value="mycrms_save_profile">';
    wp_nonce_field('mycrms_save_profile');
    echo '<div class="form-grid"><label>Display Name <span class="required">*</span><input name="display_name" required value="'
        . esc_attr(mycrms_person_name($user->display_name)) . '"></label>'
        . '<label>Phone<input name="phone" inputmode="tel" value="' . esc_attr($phone) . '"></label>'
        . '<label>Email <span class="required">*</span><input type="email" name="email" required value="'
        . esc_attr($user->user_email) . '" aria-describedby="email-help"><small id="email-help" class="muted">'
        . 'Email changes require confirmation from the new address.</small></label>'
        . '<div class="photo-field full" data-photo-field><span class="photo-now">' . mycrms_avatar_html($user, 88, false)
        . (get_user_meta($user->ID, 'mycrm_avatar_url', true) ? mycrms_avatar_html($user, 88) : '') . '</span><div><strong>Profile Photo</strong><div class="btn-row">'
        . '<label class="btn btn-small">' . mycrms_icon('camera') . 'Choose photo<input class="sr-only" type="file" name="avatar" accept="image/jpeg,image/png,image/webp,image/gif" aria-describedby="photo-help"></label>'
        . '<label class="btn btn-small btn-ghost photo-remove">' . mycrms_icon('trash') . '<span>Remove</span><input class="sr-only" type="checkbox" name="remove_avatar" value="1"></label></div>'
        . '<small id="photo-help" class="muted" aria-live="polite">JPG, PNG, WebP or GIF, maximum 2 MB. Without a photo your initials are shown.</small></div></div></div>'
        . '<dl class="dl"><dt>Role</dt><dd>' . esc_html(mycrms_role_label()) . '</dd>'
        . (mycrms_designation_label() !== mycrms_role_label() ? '<dt>Designation</dt><dd>' . esc_html(mycrms_designation_label()) . '</dd>' : '')
        . '<dt>Team</dt><dd>' . esc_html($teams[mycrms_team_id()] ?? 'No team') . '</dd></dl>'
        . '<div class="sticky-save"><button class="btn" type="submit">Save Profile</button></div></form></section>';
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
    mycrms_2fa_card();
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
    mycrms_appearance_panel();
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
    $all = mycrms_achievements($month); $targets = mycrms_target_rows($month);
    foreach ($users as $u) {
        $t = $targets[(int) $u->ID . ':0'] ?? null; $a = $all[(int) $u->ID] ?? mycrms_achievement_blank();
        echo '<tr><td><strong>' . esc_html(mycrms_person_name($u->display_name)) . '</strong><small>' . esc_html(mycrms_designation_label($u->ID)) . '</small></td>';
        foreach (['calls','connected','site_visits','bookings'] as $field) {
            echo '<td><input type="number" min="0" name="targets[' . (int) $u->ID . '][' . $field . ']" value="'
                . (int) ($t->{$field . '_target'} ?? 0) . '"></td>';
        }
        echo '<td><input type="number" min="0" step="any" name="targets[' . (int) $u->ID . '][revenue]" value="'
            . esc_attr((string) ($t->revenue_target ?? 0)) . '"></td>';
        echo '<td><div class="mc-meters">';
        foreach (['calls'=>'Calls','connected'=>'Connected','site_visits'=>'Visits','bookings'=>'Bookings'] as $field => $name) {
            echo '<span>' . mycrms_chart_meter((float) $a[$field], (float) ($t->{$field . '_target'} ?? 0), false, $name) . '</span>';
        }
        echo '<span>' . mycrms_chart_meter((float) $a['revenue'], (float) ($t->revenue_target ?? 0), true, 'Revenue') . '</span></div></td></tr>';
    }
    echo '</tbody></table></div>';
    $visible_teams = array_filter(mycrms_teams(), fn($team) => mycrms_level() !== 3 || (int) $team->id === mycrms_team_id());
    echo '<section class="card"><h2>Team Targets</h2>';
    if (!$visible_teams) { mycrms_empty_state('team', 'No teams yet', 'Create a team from the Team screen to set team targets.', 'Open Team', 'team'); }
    else { echo '<div class="table-wrap"><table class="table"><thead><tr><th>Team</th><th>Calls</th><th>Connected</th><th>Visits</th><th>Bookings</th><th>Revenue (₹)</th></tr></thead><tbody>';
    foreach (mycrms_teams() as $team) {
        if (mycrms_level() === 3 && (int) $team->id !== mycrms_team_id()) { continue; }
        $t = $targets['0:' . (int) $team->id] ?? null;
        echo '<tr><td><strong>' . esc_html($team->name) . '</strong></td>';
        foreach (['calls','connected','site_visits','bookings'] as $field) {
            echo '<td><input type="number" min="0" name="team_targets[' . (int) $team->id . '][' . $field . ']" value="'
                . (int) ($t->{$field . '_target'} ?? 0) . '"></td>';
        }
        echo '<td><input type="number" min="0" step="any" name="team_targets[' . (int) $team->id . '][revenue]" value="'
            . esc_attr((string) ($t->revenue_target ?? 0)) . '"></td></tr>';
    }
    echo '</tbody></table></div>'; }
    echo '</section>';
    $what = $visible_teams ? 'User and Team Targets' : 'User Targets';
    echo '<div class="card"><div class="form-actions"><button class="btn" type="submit">Save ' . esc_html($what) . '</button>';
    echo '<button class="btn btn-ghost" type="submit" name="copy_last_month" value="1">Copy Last Month\'s Targets</button></div>'
        . '<p class="muted">Save stores the ' . esc_html(strtolower($what)) . ' above for ' . esc_html(date_i18n('F Y', strtotime($month . '-01')))
        . '. Copy replaces them with last month\'s saved targets; unsaved edits are not kept.</p></div></form>';
}

/* ---------------- Dashboard ---------------- */
function mycrms_scoped_count(string $extra, array $params = []): int {
    global $wpdb; [$where, $args] = mycrms_scope_where();
    $sql = 'SELECT COUNT(*) FROM ' . mycrms_table('leads') . " WHERE $where AND $extra";
    $all = array_merge($args, $params);
    return (int) mycrms_cached('get_var', $all ? $wpdb->prepare($sql, $all) : $sql);
}
// One definition of a follow-up for every count and list. Site-visit reminder rows are left out:
// visits come only from leads.site_visit_at (Site Visits page), so the two can never disagree.
function mycrms_followup_from(int $user_id = 0): array {
    [$where, $args] = mycrms_scope_where('l');
    $sql = ' FROM ' . mycrms_table('followups') . ' f JOIN ' . mycrms_table('leads') . " l ON l.id=f.lead_id WHERE $where"
        . " AND f.status='pending' AND f.title NOT LIKE 'Site visit%%' AND l.archived=0 AND l.stage NOT IN (" . mycrms_sql_stages(mycrms_closed_stages()) . ')';
    if ($user_id > 0) { $sql .= ' AND f.user_id=%d'; $args[] = $user_id; }
    return [$sql, $args];
}
/** today = later today, overdue = time passed, upcoming = still ahead, due = dated today or overdue. today and overdue never overlap. */
function mycrms_followup_bucket(string $bucket): array {
    $today = current_time('Y-m-d'); $now = current_time('mysql');
    $start = $today . ' 00:00:00';
    $end = date('Y-m-d', strtotime($today . ' +1 day')) . ' 00:00:00';
    switch ($bucket) {
        case 'today': return ['f.due_at >= %s AND f.due_at < %s', [$now, $end]];
        case 'overdue': return ['f.due_at < %s', [$now]];
        case 'upcoming': return ['f.due_at >= %s', [$end]]; // from tomorrow, so the three tabs never overlap
        case 'due': return ['(f.due_at < %s OR (f.due_at >= %s AND f.due_at < %s))', [$now, $start, $end]];
        default: return ['1=1', []];
    }
}
function mycrms_followup_count(string $bucket, int $user_id = 0): int {
    global $wpdb; [$from, $args] = mycrms_followup_from($user_id); [$cond, $extra] = mycrms_followup_bucket($bucket);
    $sql = 'SELECT COUNT(*)' . $from . ' AND ' . $cond;
    $all = array_merge($args, $extra);
    return (int) $wpdb->get_var($all ? $wpdb->prepare($sql, $all) : $sql);
}
function mycrms_overdue_followup_count(): int {
    return mycrms_followup_count('overdue');
}
/* ---------------- Inline SVG charts v1.6 ---------------- */
function mycrms_chart_colors(): array {
    return ['#2f45b0','#128c4b','#d97706','#0284c7','#db2777','#7c3aed','#475467','#0f766e'];
}
function mycrms_area_chart(array $values, array $labels, string $title): string {
    return mycrms_chart_columns($values, $labels, $title, 'lead');
}
function mycrms_bar_chart(array $rows, string $title): string {
    return mycrms_chart_bars($rows, $title);
}
// Part-to-whole across many categories reads better as sorted bars with shares than as a donut.
function mycrms_donut_chart(array $rows, string $title): string {
    return mycrms_chart_bars($rows, $title, ['share'=>true, 'sort'=>true]);
}
/** Leads created per day over the last 14 days, one query on the created_at range: ['Y-m-d' => count]. */
function mycrms_daily_lead_counts(): array {
    global $wpdb;
    static $cache = [];
    $uid = get_current_user_id();
    if (isset($cache[$uid])) { return $cache[$uid]; }
    [$where, $args] = mycrms_scope_where();
    $args[] = date('Y-m-d', strtotime(current_time('Y-m-d') . ' -13 days')) . ' 00:00:00';
    $rows = mycrms_cached('get_results', $wpdb->prepare('SELECT DATE(created_at) d, COUNT(*) c FROM ' . mycrms_table('leads')
        . " WHERE $where AND created_at>=%s GROUP BY DATE(created_at)", $args));
    $out = [];
    foreach ((array) $rows as $r) { $out[$r->d] = (int) $r->c; }
    return $cache[$uid] = $out;
}
function mycrms_dashboard_charts(): void {
    global $wpdb; [$where,$args] = mycrms_scope_where();
    $values=[];$labels=[];
    $daily = mycrms_daily_lead_counts();
    for ($i=13;$i>=0;$i--) {
        $date = date('Y-m-d',strtotime(current_time('Y-m-d') . " -$i days"));
        $labels[] = date('d M',strtotime($date));
        $values[] = $daily[$date] ?? 0;
    }
    $source_rows=[];
    $sql='SELECT source k,COUNT(*) c FROM '.mycrms_table('leads')." WHERE $where GROUP BY source ORDER BY c DESC";
    foreach ($wpdb->get_results($args?$wpdb->prepare($sql,$args):$sql) as $r) {
        $source_rows[]=[mycrms_sources()[$r->k]??($r->k?:'Unknown'),(int)$r->c];
    }
    $call_rows=[];$call_dates=[];
    // One grouped query over the called_at index instead of one full scan per day.
    [$cw,$ca]=mycrms_scope_where('l');
    if (mycrms_level()===4) { $cw.=' AND c.user_id=%d'; $ca[]=get_current_user_id(); } // same rule as Call Reports; My Progress has no lead scope, so it keeps calls on leads since reassigned
    $ca[]=date('Y-m-d',strtotime(current_time('Y-m-d').' -6 days')).' 00:00:00';
    $sql='SELECT DATE(c.called_at) d,COUNT(*) n FROM '.mycrms_table('calls').' c JOIN '.mycrms_table('leads')
        ." l ON l.id=c.lead_id WHERE $cw AND c.called_at>=%s AND ".mycrms_speed_call_where('c')." GROUP BY DATE(c.called_at)";
    $calls_by_day=[];
    foreach ((array) $wpdb->get_results($wpdb->prepare($sql,$ca)) as $r) { $calls_by_day[$r->d]=(int)$r->n; }
    for ($i=6;$i>=0;$i--) {
        $date=date('Y-m-d',strtotime(current_time('Y-m-d')." -$i days"));
        $call_dates[]=date_i18n('D, d M',strtotime($date));
        $call_rows[]=[date('D',strtotime($date)),$calls_by_day[$date] ?? 0];
    }
    echo '<div class="grid-2"><section class="card"><h2>Leads Trend — 14 Days</h2>'
        . mycrms_area_chart($values,$labels,'Leads created in the last 14 days') . '</section>';
    echo '<section class="card"><h2>Lead Sources</h2>'
        . ($source_rows ? mycrms_donut_chart($source_rows,'Lead sources')
            : '<p class="muted">No source data yet.</p>') . '</section></div>';
    // Channel partners never see staff call activity; a turned-off Call Reports screen hides it too.
    if (mycrms_level()<5 && !mycrms_module_denied('calls')) {
        echo '<section class="card"><h2>Calls Per Day — 7 Days</h2>'
            . mycrms_chart_columns(array_column($call_rows,1), array_column($call_rows,0), 'Calls per day', 'call', $call_dates) . '</section>';
    }
}

function mycrms_page_dashboard(): void {
    global $wpdb;
    $today = current_time('Y-m-d');
    [$where, $args] = mycrms_scope_where();
    $start_today = $today . ' 00:00:00';
    $won_keys = mycrms_won_stages(); $lost_keys = mycrms_rejected_stages();
    $cards = [
        ['Total Leads', mycrms_scoped_count('1=1'), 'leads', []],
        ['New Today', mycrms_daily_lead_counts()[$today] ?? 0, 'leads', ['created'=>'today']],
        ['Follow-Ups Due Today', mycrms_followup_count('today'), 'follow-ups', ['tab'=>'today']],
        ['Overdue Follow-Ups', mycrms_overdue_followup_count(), 'follow-ups', ['tab'=>'overdue']],
        ['Site Visits Today', mycrms_scoped_count('archived=0 AND DATE(site_visit_at)=%s AND stage=%s',[$today, 'site_visit_scheduled']), 'site-visits', ['tab'=>'today']],
        ['Currently Booked / Won', mycrms_scoped_count('stage IN (' . mycrms_sql_stages($won_keys) . ')'), 'leads', ['stage'=>count($won_keys) === 1 ? $won_keys[0] : '_won']],
        ['Rejected', mycrms_scoped_count('stage IN (' . mycrms_sql_stages($lost_keys) . ')'), 'leads', ['stage'=>count($lost_keys) === 1 ? $lost_keys[0] : '_lost']],
    ];
    $yesterday = date('Y-m-d', strtotime($today . ' -1 day'));
    $new_yesterday = mycrms_daily_lead_counts()[$yesterday] ?? 0;
    $new_delta = $cards[1][1] - $new_yesterday;
    $trend = [];
    for ($i = 6; $i >= 0; $i--) {
        $trend[] = mycrms_daily_lead_counts()[date('Y-m-d', strtotime($today . " -$i days"))] ?? 0;
    }
    $max_trend = max(1, max($trend)); $points = [];
    foreach ($trend as $i => $value) { $points[] = ($i * 12) . ',' . (22 - round($value * 18 / $max_trend)); }
    $icons = ['leads','plus','clock','clock','calendar','check','chart'];
    $greet = (string) wp_get_current_user()->display_name;
    echo '<h1>Dashboard</h1><p class="subtitle">Hello, ' . esc_html(mycrms_person_name($greet)) . ' — here is your work for today.</p>';
    mycrms_render_today(); mycrms_intake_dashboard_alert(); mycrms_render_getting_started();
    echo '<div class="kpi-grid">';
    foreach ($cards as $index => $c) {
        // Channel partners cannot open these two screens, so the cards would only lead to an error.
        if (mycrms_level() === 5 && in_array($c[2], ['follow-ups', 'site-visits'], true)) { continue; }
        echo '<a class="kpi" href="' . esc_url(mycrms_url($c[2], $c[3])) . '"><span class="kpi-top">'
            . '<span class="kpi-icon">' . mycrms_icon($icons[$index] ?? 'dashboard') . '</span>';
        if ($index === 1) {
            echo '<svg class="sparkline" viewBox="0 0 75 25" aria-hidden="true"><polyline points="'
                . esc_attr(implode(' ', $points)) . '"/><circle cx="72" cy="' . esc_attr((string) (22 - round(end($trend) * 18 / $max_trend))) . '" r="2.5"/></svg>';
        }
        echo '</span><span class="label">' . esc_html($c[0]) . '</span><strong>' . (int) $c[1] . '</strong>';
        if ($index === 1) {
            echo '<span class="delta ' . ($new_delta >= 0 ? 'up' : 'down') . '">'
                . ($new_delta >= 0 ? '+' : '') . (int) $new_delta . ' vs yesterday</span>';
        }
        echo '</a>';
    }
    echo '</div>'; mycrms_dashboard_recordings();
    echo '<section class="card"><h2>Lead Funnel' . (count(mycrms_pipelines()) > 1 ? ' · ' . esc_html(mycrms_pipeline_options()[mycrms_default_pipeline_id()]) : '') . '</h2>';
    $sql = 'SELECT stage, COUNT(*) c FROM ' . mycrms_table('leads') . " WHERE $where GROUP BY stage";
    $rows = (array) mycrms_cached('get_results', $args ? $wpdb->prepare($sql, $args) : $sql);
    $counts = []; $total = 0;
    foreach ($rows as $r) { $counts[$r->stage] = (int) $r->c; $total += (int) $r->c; }
    if (!$total) { mycrms_empty_state('leads', 'No leads yet', 'Add your first lead to start building the funnel.', 'Add Lead', 'leads/new'); }
    // Counts are current-stage counts (same as Leads/Reports). Conversion
    // uses cumulative "reached at least this stage" totals along the
    // pipeline, so it is always 0-100 and never a fake 100% from a
    // zero-count previous stage. Exit stages show no conversion.
    if ($total) { echo mycrms_chart_funnel($counts); }
    echo '</section>'; mycrms_dashboard_charts(); echo '<div class="grid-2">'; mycrms_render_my_progress(); mycrms_render_leaderboard(); echo '</div><section class="card"><h2>Recent Activity</h2>';
    [$w2, $a2] = mycrms_scope_where('l');
    $sql = 'SELECT a.*, l.name lead_name FROM ' . mycrms_table('activities') . ' a JOIN ' . mycrms_table('leads')
        . " l ON l.id=a.lead_id WHERE $w2" . (mycrms_level() === 5 ? " AND a.type IN ('create','stage','assign')" : '') . " ORDER BY a.id DESC LIMIT 40";
    $acts = array_slice(mycrms_clean_activities((array) $wpdb->get_results($a2 ? $wpdb->prepare($sql, $a2) : $sql)), 0, 12);
    if (!$acts) { echo '<p class="muted">No activity yet.</p>'; }
    foreach ($acts as $a) {
        echo '<div class="list-row"><div><strong>' . esc_html($a->title) . '</strong> — <a href="' . esc_url(mycrms_url('leads/' . $a->lead_id)) . '">' . esc_html(mycrms_person_name($a->lead_name)) . '</a>';
        echo '<small class="muted">' . esc_html(mycrms_dt($a->created_at)) . (mycrms_level() === 5 ? '' : ' · ' . esc_html(mycrms_actor_name((int) $a->user_id))) . '</small></div></div>';
    }
    echo '</section>';
}

/* ---------------- Leads list / form ---------------- */
/** The Leads page filters as SQL, limited to the user's scope. The list and "Export leads" both use it. */
function mycrms_leads_filters(array $query): array {
    global $wpdb;
    $s = mycrms_request_text($query, 'q');
    $stage = mycrms_request_key($query, 'stage', ''); $source = mycrms_request_key($query, 'source', '');
    $campaign = mycrms_request_text($query, 'campaign');
    $assigned = (int) ($query['assigned'] ?? 0); $city = mycrms_request_text($query, 'city');
    $sort = mycrms_request_key($query, 'sort', 'newest'); $tag_filter = sanitize_key(mycrms_request_text($query, 'tag'));
    [$where, $args] = mycrms_scope_where();
    $conds = [$where];
    if ($s !== '') { $like = '%' . $wpdb->esc_like($s) . '%'; [$num_sql, $num_args] = mycrms_search_phone_sql($s); $conds[] = '(name LIKE %s OR phone LIKE %s OR alt_phone LIKE %s OR email LIKE %s OR city LIKE %s OR preferred_location LIKE %s' . $num_sql . ')'; array_push($args, $like, $like, $like, $like, $like, $like, ...$num_args); }
    if ($stage !== '' && (isset(mycrms_stages()[$stage]) || in_array($stage, ['_won','_lost'], true))) { $conds[] = 'stage IN (' . mycrms_sql_stages(mycrms_stage_filter_keys($stage)) . ')'; }
    $pipe = mycrms_pipeline_filter(mycrms_request_key($query, 'pipeline', ''));
    if ($pipe !== '') { $conds[] = 'stage IN (' . mycrms_sql_stages(array_keys(mycrms_pipeline_stages($pipe))) . ')'; }
    if ($source !== '' && isset(mycrms_sources()[$source])) { $conds[] = 'source=%s'; $args[] = $source; }
    if ($campaign !== '') { $conds[] = 'campaign=%s'; $args[] = $campaign; }
    if ($assigned > 0 && mycrms_level() <= 3) { $conds[] = 'assigned_to=%d'; $args[] = $assigned; }
    if ($city !== '') { $conds[] = 'city LIKE %s'; $args[] = '%' . $wpdb->esc_like($city) . '%'; }
    $created = mycrms_request_key($query, 'created', '');
    if ($created === 'today') { $created = current_time('Y-m-d'); } // Dashboard "New Today" link
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $created)) { $created = ''; }
    if ($created !== '') { $conds[] = 'DATE(created_at)=%s'; $args[] = $created; }
    $followup = mycrms_request_key($query, 'followup', '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $followup)) { $followup = ''; }
    if ($followup !== '') { $conds[] = 'DATE(next_followup_at)=%s'; $args[] = $followup; }
    if ($tag_filter !== '') {
        $conds[] = 'id IN (SELECT lead_id FROM ' . mycrms_table('lead_tags') . ' WHERE tag=%s)';
        $args[] = $tag_filter;
    }
    $order = ['newest'=>'id DESC','oldest'=>'id ASC','name'=>'name ASC, id DESC','followup'=>'next_followup_at IS NULL, next_followup_at ASC, id DESC'][$sort] ?? 'id DESC';
    return ['where_sql'=>implode(' AND ', $conds), 'args'=>$args, 'order'=>$order,
        // The cleaned values, to fill the filter form and links.
        'values'=>['q'=>$s,'pipeline'=>$pipe,'stage'=>$stage,'source'=>$source,'campaign'=>$campaign,'assigned'=>$assigned,
            'city'=>$city,'created'=>$created,'followup'=>$followup,'tag'=>$tag_filter,'sort'=>$sort]];
}
function mycrms_page_leads(): void {
    global $wpdb;
    $filters = mycrms_leads_filters($_GET);
    ['where_sql'=>$where_sql, 'args'=>$args, 'order'=>$order] = $filters;
    ['q'=>$s,'pipeline'=>$pipe,'stage'=>$stage,'source'=>$source,'campaign'=>$campaign,'assigned'=>$assigned,
        'city'=>$city,'created'=>$created,'followup'=>$followup,'tag'=>$tag_filter,'sort'=>$sort] = $filters['values'];
    $per_page = 50;
    $paged = max(1, (int) ($_GET['paged'] ?? 1));
    $count_sql = 'SELECT COUNT(*) FROM ' . mycrms_table('leads') . ' WHERE ' . $where_sql;
    $total_leads = (int) $wpdb->get_var($args ? $wpdb->prepare($count_sql, $args) : $count_sql);
    $pages = max(1, (int) ceil($total_leads / $per_page));
    $paged = min($paged, $pages);
    $sql = 'SELECT * FROM ' . mycrms_table('leads') . ' WHERE ' . $where_sql . ' ORDER BY ' . $order . ' LIMIT %d OFFSET %d';
    $leads = $wpdb->get_results($wpdb->prepare($sql, array_merge($args, [$per_page, ($paged - 1) * $per_page])));
    echo '<div class="page-head"><h1>Leads <small class="muted">(' . $total_leads . ')</small></h1><div>';
    if (mycrms_bin_can()) { echo '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('bin')) . '">Bin</a> '; }
    if ($total_leads && mycrms_speed_can('export') && mycrms_level() <= 4) { echo '<a class="btn btn-ghost" href="' . esc_url(mycrms_export_leads_url($filters['values'])) . '">Export leads</a> '; }
    if (mycrms_level() <= 2) { echo '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('import')) . '">CSV Import</a> '; }
    echo '<a class="btn" href="' . esc_url(mycrms_url('leads/new')) . '">+ Add Lead</a></div></div>';
    echo '<form class="filters card leads-filters" method="get" action="' . esc_url(mycrms_url('leads')) . '">';
    echo '<label>Search' . mycrms_help('leads.search') . '<input type="search" name="q" placeholder="Name / phone / email" value="' . esc_attr($s) . '"></label>';
    if (count(mycrms_pipelines()) > 1) { echo '<label>Pipeline'; mycrms_select('pipeline', mycrms_pipeline_options(), $pipe, 'All Pipelines'); echo '</label>'; }
    $filter_stages = mycrms_stages() + ($stage === '_won' ? ['_won'=>'All Won stages'] : ($stage === '_lost' ? ['_lost'=>'All Rejected / Lost stages'] : []));
    echo '<label>Stage'; mycrms_stage_select('stage', $filter_stages, $stage, 'All Stages'); echo '</label>';
    echo '<label>Source'; mycrms_select('source', mycrms_sources(), $source, 'All Sources'); echo '</label>';
    if ($campaign !== '') { echo '<label>Campaign<input name="campaign" value="' . esc_attr($campaign) . '"></label>'; }
    if (mycrms_level() <= 3) {
        $opts = []; foreach (mycrms_assignable_users() as $u) { $opts[$u->ID] = $u->display_name; }
        echo '<label>Assigned User' . mycrms_help('leads.assigned'); mycrms_select('assigned', $opts, (string) $assigned, 'All Users'); echo '</label>';
    }
    echo '<label>City<input name="city" placeholder="City" value="' . esc_attr($city) . '"></label>';
    echo '<label>Tag<input name="tag" value="' . esc_attr($tag_filter) . '" placeholder="hot, investor"></label>'; echo '<label>Sort'; mycrms_select('sort', ['newest'=>'Newest first','oldest'=>'Oldest first','name'=>'Name A–Z','followup'=>'Next follow-up'], $sort); echo '</label>';
    echo '<label>Next Follow-Up<input type="date" name="followup" value="' . esc_attr($followup) . '"></label>';
    echo '<label>Created Date<input type="date" name="created" value="' . esc_attr($created) . '"></label>';
    echo '<button class="btn" type="submit">Filter</button>';
    echo '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('leads')) . '">Reset</a></form>';
    mycrms_saved_views_bar();
    if (!$leads) { echo '<div class="card">'; mycrms_empty_state('leads', 'No leads found', 'Change the filters or add a new lead.', 'Add Lead', 'leads/new'); echo '</div>'; return; }
    $can_bulk = mycrms_level() <= 4;
    if ($can_bulk) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" id="bulk-form" data-no-loading>';
        echo '<input type="hidden" name="action" value="mycrms_bulk_action">'; wp_nonce_field('mycrms_bulk_action');
        echo '<div class="bulk-bar card"><label class="bulk-all"><input type="checkbox" id="select-all"> Select all</label><span id="bulk-count">0 selected</span>';
        mycrms_speed_bulk_controls(mycrms_export_leads_url($filters['values']));
        echo '</div>';
    }
    echo '<div class="card table-wrap"><table class="table"><thead><tr>';
    if ($can_bulk) { echo '<th class="sel-cell"><input type="checkbox" class="select-all-head" aria-label="Select all leads on this page"></th>'; }
    echo '<th>Lead</th><th>Requirement</th><th>Stage</th><th>Source</th><th>Assigned</th><th>Next Follow-Up' . mycrms_help('leads.col_followup') . '</th><th>Actions</th></tr></thead><tbody>';
    foreach ($leads as $lead) {
        echo '<tr>';
        if ($can_bulk) { echo '<td class="sel-cell"><input type="checkbox" class="lead-check" name="lead_ids[]" value="' . (int) $lead->id . '" aria-label="' . esc_attr('Select ' . $lead->name) . '"></td>'; }
        echo '<td><a href="' . esc_url(mycrms_url('leads/' . $lead->id)) . '"><strong>' . esc_html(mycrms_person_name($lead->name)) . '</strong></a><small>' . esc_html($lead->phone) . ($lead->city ? ' · ' . esc_html($lead->city) : '') . '</small></td>';
        $req = trim(ucfirst((string) $lead->requirement_type) . ' ' . ($lead->bhk ? $lead->bhk . ' BHK ' : '') . $lead->property_type);
        echo '<td>' . esc_html($req ?: '—') . '<small>' . esc_html($lead->preferred_location ?: $lead->project_interest) . ' ' . esc_html($lead->budget_max ? mycrms_money($lead->budget_max) : $lead->budget) . '</small></td>';
        echo '<td>' . mycrms_stage_badge($lead->stage) . ' ' . mycrms_temp_badge($lead) . '</td>';
        echo '<td>' . esc_html(mycrms_sources()[$lead->source] ?? $lead->source) . '</td>';
        echo '<td>' . mycrms_lead_owner_html($lead) . '</td>';
        $over = $lead->next_followup_at && strtotime($lead->next_followup_at) < current_time('timestamp') && !mycrms_is_closed_stage((string) $lead->stage);
        echo '<td class="' . ($over ? 'danger' : '') . '">' . esc_html(mycrms_dt($lead->next_followup_at) . ($over ? ' (overdue)' : '')) . '</td>';
        echo '<td class="row-actions">';
        if (mycrms_can_edit_lead($lead)) {
            echo '' . (mycrms_is_opted_out($lead) ? '<span class="badge stage-rejected">Opted out</span>' : '<a class="btn btn-small" href="tel:' . esc_attr(preg_replace('/[^0-9+]/', '', $lead->phone)) . '">Call</a>') . ' ';
            if (mycrms_can_whatsapp($lead)) { echo '<a class="btn btn-small btn-wa" target="_blank" rel="noopener" href="' . esc_url(mycrms_whatsapp_link($lead)) . '">WhatsApp</a>'; }
            else { echo '<span class="badge stage-rejected">' . esc_html(mycrms_consent_label($lead)) . '</span>'; }
        } else { echo '<a class="btn btn-small btn-ghost" href="' . esc_url(mycrms_url('leads/' . $lead->id)) . '">View Status</a>'; }
        echo '</td></tr>';
    }
    echo '</tbody></table></div>';
    if ($can_bulk) { echo '</form>'; }
    mycrms_assign_dialog();
    if ($pages > 1) {
        $base_args = array_filter(['q'=>$s,'pipeline'=>$pipe,'stage'=>$stage,'source'=>$source,'campaign'=>$campaign,'assigned'=>$assigned ?: null,'city'=>$city,'created'=>$created,'followup'=>$followup,'tag'=>$tag_filter,'sort'=>$sort !== 'newest' ? $sort : '']);
        echo '<nav class="pagination" aria-label="Leads pages">';
        if ($paged > 1) { echo '<a class="btn btn-ghost btn-small" href="' . esc_url(mycrms_url('leads', array_merge($base_args, ['paged'=>$paged - 1]))) . '">Previous</a>'; }
        echo '<span>Page ' . $paged . ' of ' . $pages . '</span>';
        if ($paged < $pages) { echo '<a class="btn btn-ghost btn-small" href="' . esc_url(mycrms_url('leads', array_merge($base_args, ['paged'=>$paged + 1]))) . '">Next</a>'; }
        echo '</nav>';
    }
}
function mycrms_lead_form($lead): void {
    $is_new = !$lead;
    $v = fn($k, $d = '') => (string) mycrms_old($k, $lead ? (string) ($lead->$k ?? $d) : $d);
    echo '<h1>' . ($is_new ? 'Add Lead' : 'Edit Lead — ' . esc_html($lead->name)) . '</h1>';
    echo '<form class="card form-grid" method="post" data-current="' . esc_attr($lead->stage ?? '') . '" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<div class="form-section"><h2>Contact</h2></div>';
    echo '<input type="hidden" name="action" value="mycrms_save_lead"><input type="hidden" name="lead_id" value="' . (int) ($lead->id ?? 0) . '">';
    wp_nonce_field('mycrms_save_lead');
    echo '<label>Name *' . mycrms_help('lead.name') . '<input name="name" required minlength="2" maxlength="190" value="' . esc_attr($v('name')) . '"></label>';
    echo '<label>Phone *' . mycrms_help('lead.phone') . '<input name="phone" type="tel" required maxlength="32" value="' . esc_attr($v('phone')) . '" placeholder="9876543210"></label>';
    $wa_value = $v('whatsapp') === $v('phone') && (!$lead || mycrms_consent_status($lead) === 'unknown') ? '' : $v('whatsapp');
    echo '<label>WhatsApp' . mycrms_help('lead.whatsapp') . '<input name="whatsapp" value="' . esc_attr($wa_value) . '" placeholder="Only if different from phone"></label>';
    echo '<label>Other number (family, office)<input name="alt_phone" type="tel" maxlength="32" value="' . esc_attr($v('alt_phone')) . '" placeholder="Optional. Calls to it are logged on this lead"></label>';
    echo '<label>Email<input type="email" name="email" value="' . esc_attr($v('email')) . '"></label>';
    echo '<label>City<input name="city" value="' . esc_attr($v('city')) . '"></label>';
    echo '<label>Company<input name="company" value="' . esc_attr($v('company')) . '"></label>';
    echo '<label>Source'; mycrms_select('source', mycrms_sources(), $v('source', 'manual')); echo '</label>';
    echo '<label>Campaign<input name="campaign" value="' . esc_attr($v('campaign')) . '"></label>';
    echo '<label>Requirement'; mycrms_select('requirement_type', ['buy'=>'Buy','rent'=>'Rent','sell'=>'Sell'], $v('requirement_type', 'buy')); echo '</label>';
    echo '<label>Property Type'; mycrms_select('property_type', ['flat'=>'Flat','villa'=>'Villa','plot'=>'Plot','commercial'=>'Commercial','office'=>'Office'], $v('property_type'), 'Select'); echo '</label>';
    echo '<label>BHK' . mycrms_help('lead.bhk'); mycrms_select('bhk', ['1'=>'1 BHK','2'=>'2 BHK','3'=>'3 BHK','4'=>'4 BHK','5+'=>'5+ BHK'], $v('bhk'), 'Select', 'aria-label="BHK"'); echo '</label>';
    echo '<label>Budget Min (₹)' . mycrms_help('lead.budget') . '<input type="number" step="any" min="0" name="budget_min" value="' . esc_attr($v('budget_min')) . '"></label>';
    echo '<label>Budget Max (₹)<input type="number" step="any" min="0" name="budget_max" value="' . esc_attr($v('budget_max')) . '"></label>';
    echo '<label>Preferred Location<input name="preferred_location" value="' . esc_attr($v('preferred_location')) . '"></label>';
    mycrms_language_select($v('preferred_language'));
    echo '<label>Project Interest<input name="project_interest" value="' . esc_attr($v('project_interest')) . '"></label>';
    echo '<label>Product Interest<input name="product_interest" value="' . esc_attr($v('product_interest')) . '"></label>';
    if (mycrms_level() !== 5) {
    $fresh_keys = mycrms_fresh_stages();
    $stage_options = mycrms_is_caller()
        ? array_filter(mycrms_stages(), static fn($k) => in_array($k, $fresh_keys, true) || mycrms_can_use_stage((string) $k), ARRAY_FILTER_USE_KEY)
        : mycrms_stages();
    // A caller editing a lead past their stages sees its real stage, so a plain save keeps it (never preselects "New").
    if ($lead && !isset($stage_options[$lead->stage]) && isset(mycrms_stages()[$lead->stage])) {
        $stage_options = array_filter(mycrms_stages(), static fn($k) => $k === $lead->stage || mycrms_can_use_stage((string) $k), ARRAY_FILTER_USE_KEY);
    }
    echo '<label>Stage'; mycrms_stage_select('stage', $stage_options, $v('stage', mycrms_entry_stage())); echo '</label>';
    echo '<label>Rejection Reason (if Rejected)' . mycrms_help('lead.rejection_reason'); mycrms_select('rejection_reason', mycrms_rejection_reasons(), $v('rejection_reason'), 'Select reason'); echo '</label>';
    echo '<label>Next Follow-Up' . mycrms_help('lead.followup') . '<input type="datetime-local" name="next_followup_at" value="' . esc_attr(mycrms_input_dt($v('next_followup_at'))) . '"></label>';
    echo '<label>Site Visit Date' . mycrms_help('lead.site_visit') . '<input type="datetime-local" name="site_visit_at" value="' . esc_attr(mycrms_input_dt($v('site_visit_at'))) . '"></label>';
    if (!mycrms_is_caller()) { echo '<label>Deal / Booked Value (₹)' . mycrms_help('lead.deal_value') . '<input type="number" step="any" min="0" name="deal_value" value="' . esc_attr($v('deal_value')) . '"></label>'; }
    }
    if (mycrms_level() <= 3) {
        $opts = []; foreach (mycrms_assignable_users() as $u) { $opts[$u->ID] = $u->display_name . ' (' . mycrms_designation_label($u->ID) . ')'; }
        // Keep a deactivated or moved assignee selectable, so a plain save does not unassign the lead.
        $current = (int) ($lead->assigned_to ?? 0);
        if ($current > 0 && !isset($opts[$current])) { $opts[$current] = mycrms_user_name($current) . ' (current assignee)'; }
        echo '<div class="form-section"><h2>Assignment and Stage</h2></div>'; echo '<label>Assigned To' . mycrms_help('lead.assigned_to'); mycrms_select('assigned_to', $opts, $v('assigned_to'), 'Unassigned'); echo '</label>';
    }
    $consent = $lead ? mycrms_consent_status($lead) : 'unknown';
    echo '<label>WhatsApp Consent' . mycrms_help('lead.consent'); mycrms_select('whatsapp_consent_status',
        ['unknown'=>'Unknown — not confirmed','opted_in'=>'Opted in','opted_out'=>'Opted out'],$v('whatsapp_consent_status', $consent));
    echo '<small>Unknown is not consent. Marketing/template automation requires Opted in.</small></label>';
    echo '<label class="full">Notes<textarea name="notes" rows="3">' . esc_textarea($v('notes')) . '</textarea></label>';
    echo '<div class="full form-actions"><button class="btn" type="submit">' . ($is_new ? 'Add Lead' : 'Save Lead') . '</button>';
    echo '<a class="btn btn-ghost" href="' . esc_url($is_new ? mycrms_url('leads') : mycrms_url('leads/' . $lead->id)) . '">Cancel</a></div></form>';
}

/* ---------------- Lead detail ---------------- */
function mycrms_page_lead_detail($lead): void {
    global $wpdb;
    echo '<div class="page-head"><div><h1>' . esc_html(mycrms_person_name($lead->name)) . ' ' . mycrms_stage_badge($lead->stage) . ' ' . mycrms_temp_badge($lead) . '</h1>';
    $alt = (string) ($lead->alt_phone ?? '');
    $alt_html = $alt === '' ? '' : ' · Other: ' . (mycrms_can_edit_lead($lead) && !mycrms_is_opted_out($lead)
        ? '<a data-alt-call href="tel:' . esc_attr(preg_replace('/[^0-9+]/', '', $alt)) . '">' . esc_html($alt) . '</a>' : esc_html($alt));
    echo '<p class="muted">' . esc_html($lead->phone) . $alt_html . ($lead->email ? ' · ' . esc_html($lead->email) : '') . ' · ' . esc_html(mycrms_sources()[$lead->source] ?? $lead->source) . ' · Assigned: ' . esc_html(mycrms_user_display((int) $lead->assigned_to)) . '</p></div>';
    echo '<div class="row-actions">';
    if (mycrms_can_edit_lead($lead)) {
        echo mycrms_is_opted_out($lead) ? '<span class="btn btn-ghost" aria-disabled="true">Call disabled — opted out</span>' : '<a class="btn" href="tel:' . esc_attr(preg_replace('/[^0-9+]/', '', $lead->phone)) . '">Call</a>';
        if (mycrms_can_whatsapp($lead)) {
            echo '<a class="btn btn-wa" target="_blank" rel="noopener" href="' . esc_url(mycrms_whatsapp_link($lead, 'welcome')) . '">WhatsApp</a>';
        } else { echo '<span class="badge stage-rejected">WhatsApp: ' . esc_html(mycrms_consent_label($lead)) . '</span>'; }
        echo '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('leads/' . $lead->id . '/edit')) . '">Edit</a>';
    } else { echo '<span class="badge">Read-only Channel Partner view</span>'; }
    echo '</div></div>';
    mycrms_qa_banner($lead);
    echo '<div class="lead-grid"><section class="card"><h2>Profile & Requirement</h2><dl class="dl">';
    $rows = ['City'=>$lead->city,'Company'=>$lead->company,'Requirement'=>mycrms_join([ucfirst((string) $lead->requirement_type), $lead->bhk ? $lead->bhk . ' BHK' : '', ucfirst((string) $lead->property_type)], ' '),
        'Budget'=>mycrms_budget_text($lead),
        'Preferred Location'=>$lead->preferred_location,'Project Interest'=>$lead->project_interest,
        'Preferred language'=>mycrms_languages()[mycrms_language_key((string) ($lead->preferred_language ?? ''))],
        'Campaign'=>$lead->campaign,'Call result'=>mycrms_dispositions()[$lead->disposition] ?? $lead->disposition,
        'Rejection Reason'=>mycrms_rejection_reasons()[$lead->rejection_reason] ?? $lead->rejection_reason,
        'Next Follow-Up'=>mycrms_dt($lead->next_followup_at),'Site Visit'=>mycrms_dt($lead->site_visit_at),
        'Deal Value'=>mycrms_is_caller() ? '' : mycrms_money($lead->deal_value),'WhatsApp Consent'=>mycrms_consent_label($lead),'Created'=>mycrms_dt($lead->created_at),'First Response'=>mycrms_speed_first_response_label($lead),'Notes'=>mycrms_level() === 5 ? '' : $lead->notes];
    foreach ($rows as $k => $val) { if (trim((string) $val) !== '' && $val !== '—') { echo '<dt>' . esc_html($k) . '</dt><dd>' . esc_html((string) $val) . '</dd>'; } }
    echo '</dl>';
    mycrms_render_matches($lead);
    echo '</section><section class="card"><h2>Timeline' . mycrms_help('detail.timeline') . '</h2>';
    $act_sql = 'SELECT * FROM ' . mycrms_table('activities') . ' WHERE lead_id=%d'
        . (mycrms_level() === 5 ? " AND type IN ('create','stage','assign')" : '')
        . ' ORDER BY id DESC LIMIT 60';
    $acts = $wpdb->get_results($wpdb->prepare($act_sql, $lead->id));
    if (!$acts) { echo '<p class="muted">No activity yet.</p>'; }
    foreach (mycrms_clean_activities((array) $acts) as $a) {
        echo '<div class="timeline-item"><strong>' . esc_html($a->title) . '</strong>';
        if ($a->description) { echo '<p>' . nl2br(esc_html($a->description)) . '</p>'; }
        echo '<small class="muted">' . esc_html(mycrms_dt($a->created_at)) . ' · ' . esc_html(mycrms_actor_name((int) $a->user_id)) . '</small></div>';
    }
    $calls = mycrms_level() === 5 ? [] : $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mycrms_table('calls') . ' WHERE lead_id=%d ORDER BY id DESC LIMIT 30', $lead->id));
    if ($calls) {
        echo '<h3>Call Records</h3>';
        foreach ($calls as $c) {
            echo '<div class="timeline-item"><strong>' . esc_html(mycrms_dispositions()[$c->disposition] ?? $c->disposition) . '</strong> · ' . esc_html(ucfirst($c->direction));
            echo ' · ' . esc_html(mycrms_duration((float) $c->duration_seconds));
            if ($c->notes) { echo '<p>' . nl2br(esc_html($c->notes)) . '</p>'; }
            echo mycrms_recording_player($c);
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
    if (mycrms_can_whatsapp($lead)) { echo '<div data-pv-lead="' . mycrms_preview_lead_attr($lead) . '"></div>'; }
    if (!mycrms_can_whatsapp($lead)) {
        echo '<p class="muted">' . (mycrms_is_opted_out($lead)
            ? 'This lead has opted out of WhatsApp messages.'
            : 'WhatsApp consent is unknown for this lead. Unknown is not consent; confirm opt-in before messaging.') . '</p>';
    } else {
        mycrms_language_quick_form($lead);
        echo '<div class="wa-actions">';
        foreach (mycrms_whatsapp_templates() as $key => $tpl) {
            if ($key === 'property') { continue; }
            echo '<a class="btn btn-wa btn-small" target="_blank" rel="noopener" href="'
                . esc_url(mycrms_whatsapp_link($lead, $key)) . '">Send ' . esc_html($tpl['label']) . '</a>';
        }
        echo '</div>';
        if (mycrms_whatsapp_connected() && mycrms_wa_paid() && !mycrms_is_caller()) {
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"' . mycrms_confirm_attrs('Send WhatsApp template', 'Send the approved WhatsApp template to "' . $lead->name . '"?', 'Send') . '>';
            echo '<input type="hidden" name="action" value="mycrms_whatsapp_api_send"><input type="hidden" name="lead_id" value="' . (int) $lead->id . '">';
            wp_nonce_field('mycrms_whatsapp_api_send');
            echo '<label class="check"><input type="checkbox" name="confirm_send" value="1" required> I confirm this lead has opted in</label>';
            echo '<button class="btn btn-block" type="submit">Send Approved Template via API</button></form>';
        } else {
            echo '<p class="muted">' . (mycrms_wa_paid() ? 'WhatsApp Business API: Not connected — Click-to-Chat is active.' : 'Free mode: messages are sent from your own WhatsApp.') . '</p>';
        }
        mycrms_wa_render_reply($lead);
    }
    echo '<hr>';
    // Stage change
    // After a server error, refill only the form that was submitted.
    $st = fn($k, $d = '') => (string) (mycrms_old('_form') === 'stage' ? mycrms_old($k, $d) : $d);
    $cl = fn($k, $d = '') => (string) (mycrms_old('_form') === 'call' ? mycrms_old($k, $d) : $d);
    echo '<form method="post" data-form="stage" data-current="' . esc_attr($lead->stage) . '" action="' . esc_url(admin_url('admin-post.php')) . '"><h3>Change Stage</h3>';
    echo '<input type="hidden" name="_form" value="stage"><input type="hidden" name="action" value="mycrms_stage_change"><input type="hidden" name="lead_id" value="' . (int) $lead->id . '">';
    wp_nonce_field('mycrms_stage_change');
    $stage_options = mycrms_is_caller()
        ? array_filter(mycrms_stages(), static fn($k) => $k === $lead->stage || mycrms_can_use_stage((string) $k), ARRAY_FILTER_USE_KEY)
        : mycrms_stages(); // the current stage stays listed, so the form never preselects a different one
    echo '<label>Stage'; mycrms_stage_select('stage', $stage_options, $st('stage', $lead->stage)); echo '</label>';
    echo '<label>Rejection Reason'; mycrms_select('rejection_reason', mycrms_rejection_reasons(), $st('rejection_reason', (string) $lead->rejection_reason), 'Select if Rejected'); echo '</label>';
    echo '<label>Follow-Up Date<input type="datetime-local" name="next_followup_at" value="' . esc_attr(mycrms_input_dt($st('next_followup_at', (string) $lead->next_followup_at))) . '"></label>';
    echo '<label>Site Visit Date' . mycrms_help('lead.site_visit') . '<input type="datetime-local" name="site_visit_at" value="' . esc_attr(mycrms_input_dt($st('site_visit_at', (string) $lead->site_visit_at))) . '"></label>';
    if (!mycrms_is_caller()) { echo '<label>Deal Value (₹)' . mycrms_help('lead.deal_value') . '<input type="number" step="any" min="0" name="deal_value" value="' . esc_attr($st('deal_value', (string) $lead->deal_value)) . '"></label>'; }
    echo '<button class="btn btn-block" type="submit">Update Stage</button></form><hr>';
    // Log call
    echo '<form id="quick-log" class="quick-log" method="post" enctype="multipart/form-data" data-form="call" data-tz-offset="' . (int) mycrms_timezone()->getOffset(new DateTime('now')) . '" action="' . esc_url(admin_url('admin-post.php')) . '"><h3>Log Call</h3>';
    echo '<input type="hidden" name="_form" value="call"><input type="hidden" name="action" value="mycrms_add_call"><input type="hidden" name="lead_id" value="' . (int) $lead->id . '">';
    wp_nonce_field('mycrms_add_call');
    $quick = ['connected'=>'Connected','rnr'=>'No answer','busy'=>'Busy','call_later'=>'Call later','interested'=>'Interested','site_visit_fixed'=>'Visit fixed','not_interested'=>'Not interested','wrong_number'=>'Wrong number'];
    echo '<div class="qchips" data-target="disposition" role="group" aria-label="Call outcome">';
    foreach ($quick as $k => $lab) { if (isset(mycrms_dispositions()[$k])) { echo '<button type="button" class="chip" data-val="' . esc_attr($k) . '">' . esc_html($lab) . '</button>'; } }
    echo '</div>';
    echo '<label>Call result' . mycrms_help('detail.disposition'); mycrms_select('disposition', mycrms_dispositions(), $cl('disposition', 'connected')); echo '</label>';
    echo '<label>Duration (minutes)' . mycrms_help('detail.duration') . '<input type="number" step="0.5" min="0" name="duration_minutes" value="' . esc_attr($cl('duration_minutes', '0')) . '"></label>';
    echo '<div class="qchips" data-target="duration_minutes" role="group" aria-label="Call length"><button type="button" class="chip" data-val="1">1 min</button><button type="button" class="chip" data-val="2">2 min</button><button type="button" class="chip" data-val="5">5 min</button><button type="button" class="chip" data-val="10">10 min</button></div>';
    echo '<label>Call Notes<textarea name="notes" rows="2" placeholder="What was discussed?">' . esc_textarea($cl('notes')) . '</textarea></label>';
    echo '<label>Next Follow-Up' . mycrms_help('lead.followup') . '<input type="datetime-local" name="next_followup_at" value="' . esc_attr(mycrms_input_dt($cl('next_followup_at'))) . '"></label>';
    echo '<div class="qchips" data-target="next_followup_at" role="group" aria-label="Quick follow-up"><button type="button" class="chip" data-days="0" data-at="18:00">Today 6 pm</button><button type="button" class="chip" data-days="1" data-at="11:00">Tomorrow 11 am</button><button type="button" class="chip" data-days="3" data-at="11:00">In 3 days</button><button type="button" class="chip" data-days="7" data-at="11:00">Next week</button></div>';
    echo '<details class="more"><summary>More: direction, recording</summary>';
    echo '<label>Direction'; mycrms_select('direction', ['outgoing'=>'Outgoing','incoming'=>'Incoming'], $cl('direction', 'outgoing')); echo '</label>';
    echo '<label>Recording Upload<input type="file" name="recording" accept="audio/*,.mp3,.m4a,.wav,.ogg,.amr,.aac,.3gp,.3gpp,.3g2,.opus,.mp4,.awb"></label>';
    echo '<label>OR Recording URL<input type="url" name="recording_url" value="' . esc_attr($cl('recording_url')) . '" placeholder="https://…"></label></details>';
    echo '<button class="btn btn-block" type="submit">Save Call Log</button></form><hr>';
    // Sticky action bar for phones: Call | WhatsApp | Log
    echo '<div class="lead-actionbar" role="toolbar" aria-label="Quick actions">'
        . (mycrms_is_opted_out($lead) ? '' : '<a class="btn" data-call href="tel:' . esc_attr(preg_replace('/[^0-9+]/', '', $lead->phone)) . '">Call</a>')
        . (mycrms_can_whatsapp($lead) ? '<a class="btn btn-wa" target="_blank" rel="noopener" href="' . esc_url(mycrms_whatsapp_link($lead)) . '">WhatsApp</a>'
            : (mycrms_is_opted_out($lead) ? '' : '<button type="button" class="btn btn-ghost btn-wa-off" aria-disabled="true" data-wa-why="WhatsApp needs consent. Tap Edit and set WhatsApp consent to Opted in.">WhatsApp</button>'))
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
    if (!mycrms_is_caller()) {
        $checklist = json_decode((string) ($lead->booking_checklist ?? ''),true) ?: [];
        echo '<h3>Booking Checklist' . mycrms_help('detail.checklist') . '</h3>';
        foreach (['token_received'=>'Token received','agreement'=>'Agreement signed','kyc'=>'KYC complete','loan'=>'Loan / payment plan','registration'=>'Registration scheduled'] as $key=>$label) {
            echo '<label class="check"><input type="checkbox" name="booking_checklist[]" value="' . esc_attr($key) . '"'
                . checked(in_array($key,$checklist,true),true,false) . '> ' . esc_html($label) . '</label>';
        }
        echo '<label class="check"><input type="checkbox" name="archived" value="1"'
            . checked((int) ($lead->archived ?? 0),1,false) . '> Archived</label>';
    }
    echo '<button class="btn btn-small" type="submit">Save Lead Details</button></form>';
    echo '<hr><h3>Tags</h3>';
    $tags = mycrms_lead_tags((int) $lead->id);
    if ($tags) {
        echo '<form method="post" class="row-actions" action="' . esc_url(admin_url('admin-post.php')) . '">'
            . '<input type="hidden" name="action" value="mycrms_lead_tag"><input type="hidden" name="lead_id" value="' . (int) $lead->id . '"><input type="hidden" name="remove_tag" value="1">';
        wp_nonce_field('mycrms_lead_tag');
        foreach ($tags as $tag) {
            echo '<button class="btn btn-small btn-ghost" type="submit" name="tag" value="' . esc_attr($tag) . '" aria-label="' . esc_attr('Remove tag ' . $tag) . '">Remove "' . esc_html($tag) . '"</button> ';
        }
        echo '</form>';
    }
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'
        . '<input type="hidden" name="action" value="mycrms_lead_tag"><input type="hidden" name="lead_id" value="' . (int) $lead->id . '">';
    wp_nonce_field('mycrms_lead_tag');
    echo '<label>Tag<input name="tag" placeholder="hot"></label><div class="form-actions">'
        . '<button class="btn btn-small" type="submit">Add Tag</button></div></form>';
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
    mycrms_render_lead_more($lead);
}

/** "More actions" under the lead: everyday shortcuts first, destructive actions fenced off in a danger zone. */
function mycrms_render_lead_more($lead): void {
    $row = function (string $title, string $help, string $control) {
        echo '<div class="action-row"><div><strong>' . esc_html($title) . '</strong><small>' . esc_html($help) . '</small></div>' . $control . '</div>';
    };
    $phone = preg_replace('/[^0-9+]/', '', (string) $lead->phone);
    echo '<details class="card lead-more"><summary><span><strong>More actions</strong><small>Edit, copy, print and delete</small></span>' . mycrms_icon('chevron-down') . '</summary><div class="action-list">';
    if (mycrms_can_edit_lead($lead)) {
        $row('Edit details', 'Change contact, requirement, budget or owner.', '<a class="btn btn-ghost btn-small" href="' . esc_url(mycrms_url('leads/' . (int) $lead->id . '/edit')) . '">Edit</a>');
    }
    $row('Copy phone number', (string) $lead->phone, '<button type="button" class="btn btn-ghost btn-small" data-copy-text="' . esc_attr($phone) . '">Copy</button>');
    $row('Copy lead link', 'Share this page with a team member who has access.', '<button type="button" class="btn btn-ghost btn-small" data-copy-text="' . esc_attr(mycrms_url('leads/' . (int) $lead->id)) . '">Copy</button>');
    $row('Print lead', 'Print or save this page as PDF.', '<button type="button" class="btn btn-ghost btn-small" data-print>Print</button>');
    echo '</div>';
    if (mycrms_level() <= 2 && !mycrms_access_denied('cap', 'delete')) {
        echo '<div class="danger-zone"><h3>Danger zone</h3>';
        echo '<div class="action-row"><div><strong>Delete this lead</strong><small>Moves it to the Bin with its calls, recordings, follow-ups and timeline. You can restore it for 30 days.</small></div>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"' . mycrms_confirm_attrs('Delete lead', 'Delete lead "' . $lead->name . '"? It goes to the Bin with its calls, recordings, follow-ups and timeline. You can restore it for 30 days.') . '>';
        echo '<input type="hidden" name="action" value="mycrms_delete_lead"><input type="hidden" name="lead_id" value="' . (int) $lead->id . '">';
        wp_nonce_field('mycrms_delete_lead');
        echo '<button class="btn btn-danger btn-small" type="submit">Delete Lead</button></form></div></div>';
    }
    echo '</details>';
}

/* ---------------- Pipeline ---------------- */
function mycrms_page_pipeline(): void {
    global $wpdb; [$where, $args] = mycrms_scope_where();
    $search = mycrms_request_text($_GET, 'q');
    $assigned = (int) ($_GET['assigned'] ?? 0);
    $conds = [$where];
    if ($search !== '') {
        $like = '%' . $wpdb->esc_like($search) . '%';
        [$num_sql, $num_args] = mycrms_search_phone_sql($search);
        $conds[] = '(name LIKE %s OR phone LIKE %s OR alt_phone LIKE %s OR city LIKE %s OR preferred_location LIKE %s' . $num_sql . ')';
        array_push($args, $like, $like, $like, $like, $like, ...$num_args);
    }
    if ($assigned > 0 && mycrms_level() <= 3) { $conds[] = 'assigned_to=%d'; $args[] = $assigned; }
    $where_sql = implode(' AND ', $conds);
    $count_sql = 'SELECT stage, COUNT(*) c FROM ' . mycrms_table('leads') . ' WHERE ' . $where_sql . ' GROUP BY stage';
    $count_rows = $wpdb->get_results($args ? $wpdb->prepare($count_sql, $args) : $count_sql);
    $counts = []; $total = 0;
    foreach ($count_rows as $r) { $counts[$r->stage] = (int) $r->c; $total += (int) $r->c; }
    $per_stage = 50;
    $pid = mycrms_request_key($_GET, 'pipeline');
    if (!isset(mycrms_pipelines()[$pid])) { $pid = mycrms_default_pipeline_id(); }
    $board = mycrms_pipeline_stages($pid);
    $total = array_sum(array_intersect_key($counts, $board));
    echo '<div class="page-head"><div><h1>Pipeline</h1><p class="muted"><strong>' . esc_html(mycrms_pipeline_options()[$pid]) . '</strong> · Use a card\'s stage menu, or drag it on a computer. Showing up to '
        . $per_stage . ' newest cards per stage; column counts show the full filtered total (' . $total . ').</p></div>'
        . '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('pipelines', ['p'=>$pid])) . '">' . (mycrms_can_edit_pipelines() ? 'Edit pipeline' : 'View stages') . '</a></div>';
    echo '<form class="filters card" method="get" action="' . esc_url(mycrms_url('pipeline')) . '">';
    if (count(mycrms_pipelines()) > 1) { mycrms_select('pipeline', mycrms_pipeline_options(), $pid, '', 'aria-label="Pipeline"'); }
    echo '<input type="search" name="q" aria-label="Search pipeline" placeholder="Search pipeline" value="' . esc_attr($search) . '">';
    if (mycrms_level() <= 3) {
        $opts = []; foreach (mycrms_assignable_users() as $u) { $opts[$u->ID] = $u->display_name . ' (' . mycrms_designation_label($u->ID) . ')'; }
        mycrms_select('assigned', $opts, (string) $assigned, 'All Users');
    }
    echo '<button class="btn" type="submit">Filter</button><a class="btn btn-ghost" href="' . esc_url(mycrms_url('pipeline')) . '">Reset</a></form>';
    echo '<div class="kanban" data-ajax="' . esc_url(admin_url('admin-ajax.php')) . '" data-nonce="'
        . esc_attr(wp_create_nonce('mycrms_stage_ajax')) . '">';
    foreach ($board as $key => $label) {
        $sql = 'SELECT * FROM ' . mycrms_table('leads') . ' WHERE ' . $where_sql
            . ' AND stage=%s ORDER BY id DESC LIMIT %d';
        $leads = $wpdb->get_results($wpdb->prepare($sql, array_merge($args, [$key, $per_stage])));
        $def = mycrms_stage($key);
        echo '<section class="kanban-col" data-stage="' . esc_attr($key) . '" data-needs="' . esc_attr(implode(' ', (array) ($def['require'] ?? []))) . '"'
            . (!empty($def['color']) ? ' style="--stage:' . esc_attr($def['color']) . '"' : '') . '><h3>' . esc_html($label)
            . ' <span>' . (int) ($counts[$key] ?? 0) . '</span></h3><div class="kanban-drop">';
        if (!$leads) { echo '<div class="kanban-empty">No leads in this stage.</div>'; }
        foreach ($leads as $lead) {
            // "Next" is the earlier of the follow-up and a still-scheduled visit. An old visit date is history, not next.
            $dates = array_filter([(string) $lead->next_followup_at, $lead->stage === 'site_visit_scheduled' ? (string) $lead->site_visit_at : '']);
            $next = $dates && !mycrms_is_closed_stage($lead->stage) ? min($dates) : '';
            $overdue = $next !== '' && strtotime($next) < current_time('timestamp');
            echo '<article class="kanban-card' . ($overdue ? ' overdue' : '') . '" draggable="true" data-lead="' . (int) $lead->id . '">';
            echo '<a href="' . esc_url(mycrms_url('leads/' . $lead->id)) . '"><strong>' . esc_html(mycrms_person_name($lead->name)) . '</strong></a> ' . mycrms_temp_badge($lead, true);
            echo '<small>' . esc_html(mycrms_join([(string) $lead->phone, (string) ($lead->preferred_location ?: $lead->city)])) . '</small>';
            if ($lead->budget_max) { echo '<small>Budget: ' . esc_html(mycrms_money($lead->budget_max) . ($lead->requirement_type === 'rent' ? '/mo' : '')) . '</small>'; }
            echo '<small class="kanban-next' . ($next === '' ? ' muted' : ($overdue ? ' danger' : '')) . '">' . esc_html($next === '' ? 'No next step' : 'Next: ' . mycrms_dt($next) . ($overdue ? ' (overdue)' : '')) . '</small>';
            echo '<div class="kanban-meta">' . mycrms_lead_owner_html($lead) . '</div>';
            echo '<label class="kanban-move">Move to<select class="stage-move" data-lead="' . (int) $lead->id . '">';
            echo '<option value="">Select stage</option>';
            foreach ($board as $stage_key => $stage_label) {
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
    mycrms_assign_dialog();
    echo '<dialog id="stage-dialog" class="stage-dialog" aria-labelledby="stage-dialog-title"><form method="dialog" id="stage-dialog-form" data-no-loading>';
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
    $user_filter = (int) ($_GET['user_id'] ?? 0);
    $filter_id = mycrms_level() <= 2 ? max(0, $user_filter) : 0;
    // No tab picked: open the overdue work first.
    $tab = mycrms_request_key($_GET, 'tab', '');
    if (!in_array($tab, ['today','overdue','upcoming','all'], true)) { $tab = mycrms_followup_count('overdue', $filter_id) ? 'overdue' : 'today'; }
    // One shared base condition for the list AND every tab badge, so the
    // counts can never disagree with the rows shown (incl. the user filter).
    [$base_from, $base_args] = mycrms_followup_from($filter_id);
    [$cond, $extra] = mycrms_followup_bucket($tab);
    $from = $base_from . ' AND ' . $cond;
    $list_args = array_merge($base_args, $extra);
    [$pg, $pages, $offset] = mycrms_paging(mycrms_followup_count($tab, $filter_id), 50);
    $sql = 'SELECT f.*, l.name lead_name, l.phone, l.whatsapp, l.whatsapp_opt_in, l.whatsapp_consent_status, l.preferred_language, l.stage'
        . $from . ' ORDER BY f.due_at ASC, f.id ASC LIMIT 50 OFFSET ' . $offset;
    $rows = $wpdb->get_results($list_args ? $wpdb->prepare($sql, $list_args) : $sql);
    if ($rows === null || $wpdb->last_error !== '') {
        // Upgraded DB may lack whatsapp_consent_status; retry without it
        // instead of showing an empty list under non-zero badges.
        error_log('MyCRM follow-ups query failed, retrying: ' . $wpdb->last_error);
        $sql = 'SELECT f.*, l.name lead_name, l.phone, l.whatsapp, l.stage'
            . $from . ' ORDER BY f.due_at ASC, f.id ASC LIMIT 50 OFFSET ' . $offset;
        $rows = $wpdb->get_results($list_args ? $wpdb->prepare($sql, $list_args) : $sql) ?: [];
        foreach ($rows as $r) { $r->whatsapp_opt_in = 0; $r->whatsapp_consent_status = 'unknown'; }
    }
    $tab_counts = [];
    foreach (['today','overdue','upcoming','all'] as $k) { $tab_counts[$k] = mycrms_followup_count($k, $filter_id); }
    echo '<h1>Follow-Ups</h1>'; mycrms_render_calendar($filter_id);
    echo '<p class="muted">Site visits are listed on <a href="' . esc_url(mycrms_url('site-visits', ['tab'=>'overdue'])) . '">Site Visits</a>.</p>';
    echo '<div class="tabs">';
    foreach (['today'=>'Later Today','overdue'=>'Overdue','upcoming'=>'After Today','all'=>'All Pending'] as $k => $label) {
        $tab_args = ['tab'=>$k]; if ($user_filter > 0) { $tab_args['user_id'] = $user_filter; }
        echo '<a class="' . ($tab === $k ? 'active' : '') . '" href="' . esc_url(mycrms_url('follow-ups', $tab_args)) . '">'
            . esc_html($label) . ' (' . (int) $tab_counts[$k] . ')</a>';
    }
    echo '</div>';
    if (mycrms_level() <= 2) {
        echo '<form class="filters card" method="get" action="' . esc_url(mycrms_url('follow-ups')) . '">';
        echo '<input type="hidden" name="tab" value="' . esc_attr($tab) . '">';
        $opts = []; foreach (mycrms_assignable_users() as $u) { $opts[$u->ID] = $u->display_name . ' (' . mycrms_designation_label($u->ID) . ')'; }
        echo '<label class="fu-assigned">Assigned User' . mycrms_help('leads.assigned'); mycrms_select('user_id', $opts, (string) $user_filter, 'All Users'); echo '</label>';
        echo '<button class="btn" type="submit">Filter</button></form>';
    }
    echo '<div class="card">';
    if (!$rows) { mycrms_empty_state('clock', 'No Follow-Ups here', 'Follow-Ups scheduled for this period will appear here.', 'View Leads', 'leads'); }
    foreach ($rows as $r) {
        $over = strtotime($r->due_at) < current_time('timestamp');
        echo '<div class="list-row"><div><a href="' . esc_url(mycrms_url('leads/' . $r->lead_id)) . '"><strong>' . esc_html(mycrms_person_name($r->lead_name)) . '</strong></a> ' . mycrms_stage_badge($r->stage);
        echo '<small class="' . ($over ? 'danger' : 'muted') . '">' . esc_html($r->title) . ' · ' . esc_html(mycrms_dt($r->due_at)) . ' · ' . esc_html(mycrms_user_name((int) $r->user_id)) . '</small></div>';
        echo '<div class="row-actions">' . (mycrms_is_opted_out($r) ? '<span class="badge stage-rejected">Opted out</span>' : '<a class="btn btn-small" href="tel:' . esc_attr(preg_replace('/[^0-9+]/', '', $r->phone)) . '">Call</a>') . '';
        if (mycrms_can_whatsapp($r)) {
            $fake_lead = (object) ['id'=>$r->lead_id,'name'=>$r->lead_name,'phone'=>$r->phone,'whatsapp'=>$r->whatsapp,'preferred_language'=>$r->preferred_language ?? ''];
            echo '<a class="btn btn-small btn-wa" target="_blank" rel="noopener" href="' . esc_url(mycrms_whatsapp_link($fake_lead, 'follow_up')) . '">WhatsApp</a>';
        } else {
            echo '<span class="badge stage-rejected">WhatsApp: ' . esc_html(mycrms_consent_label($r)) . '</span>';
        }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="inline-form">';
        echo '<input type="hidden" name="action" value="mycrms_complete_followup"><input type="hidden" name="followup_id" value="' . (int) $r->id . '">';
        wp_nonce_field('mycrms_complete_followup');
        echo '<button class="btn btn-small btn-ghost" type="submit">Mark Done</button></form></div></div>';
    }
    mycrms_pager('follow-ups', array_filter(['tab'=>$tab, 'user_id'=>$filter_id]), $pg, $pages);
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
    foreach (['today'=>'Due Today','overdue'=>'Overdue','upcoming'=>'Upcoming','all'=>'All Scheduled'] as $k => $label) {
        echo '<a class="' . ($tab === $k ? 'active' : '') . '" href="' . esc_url(mycrms_url('site-visits', ['tab'=>$k])) . '">' . esc_html($label) . '</a>';
    }
    echo '</div><div class="card">';
    if (!$rows) { mycrms_empty_state('calendar', 'No site visits here', 'Schedule a visit from a lead to see it here.', 'View Leads', 'leads'); }
    foreach ($rows as $lead) {
        echo '<div class="list-row"><div><a href="' . esc_url(mycrms_url('leads/' . $lead->id)) . '"><strong>' . esc_html(mycrms_person_name($lead->name)) . '</strong></a>' . mycrms_visit_badge($lead);
        $property =trim(($lead->bhk ? $lead->bhk . ' BHK ' : '') . ucfirst((string) $lead->property_type));
        $project = $lead->project_name ?: $lead->project_interest ?: $lead->product_interest;
        echo '<small class="muted">' . esc_html(mycrms_dt($lead->site_visit_at))
            . ($project ? ' · Project: ' . esc_html($project) : '')
            . ($property ? ' · Property: ' . esc_html($property) : '')
            . ($lead->preferred_location ? ' · ' . esc_html($lead->preferred_location) : '')
            . ' · ' . esc_html(mycrms_user_name((int) $lead->assigned_to)) . '</small>';
        mycrms_visit_actions($lead);
        echo '</div>';
        echo '<div class="row-actions">' . (mycrms_is_opted_out($lead) ? '<span class="badge stage-rejected">Opted out</span>' : '<a class="btn btn-small" href="tel:' . esc_attr(preg_replace('/[^0-9+]/', '', $lead->phone)) . '">Call</a>') . '';
        if (mycrms_can_whatsapp($lead)) {
            echo '<a class="btn btn-small btn-wa" target="_blank" rel="noopener" href="' . esc_url(mycrms_whatsapp_link($lead, 'site_visit')) . '">WhatsApp</a>';
        } else { echo '<span class="badge stage-rejected">WhatsApp: ' . esc_html(mycrms_consent_label($lead)) . '</span>'; }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="inline-form">';
        echo '<input type="hidden" name="action" value="mycrms_visit_done"><input type="hidden" name="lead_id" value="' . (int) $lead->id . '">';
        wp_nonce_field('mycrms_visit_done');
        echo mycrms_is_future($lead->site_visit_at)
            ? '<button class="btn btn-small btn-ghost" type="submit" disabled title="Available after the visit time">Visit Done</button></form></div></div>'
            : '<button class="btn btn-small btn-ghost" type="submit">Visit Done</button></form></div></div>';
    }
    echo '</div>';
}
function mycrms_call_filters(array $source): array {
    $source = array_filter($source, 'is_scalar'); // preset[]=x would raise "Array to string conversion"
    $preset = sanitize_key((string) ($source['preset'] ?? 'month'));
    if (!in_array($preset, ['today','yesterday','7d','month','last_month','custom','all'], true)) { $preset = 'month'; }
    $today = current_time('Y-m-d');
    $from = ''; $to = '';
    if ($preset === 'today') { $from = $today; $to = $today; }
    elseif ($preset === 'yesterday') { $from = $to = date('Y-m-d', strtotime($today . ' -1 day')); }
    elseif ($preset === '7d') { $from = date('Y-m-d', strtotime($today . ' -6 days')); $to = $today; }
    elseif ($preset === 'month') { $from = date('Y-m-01', strtotime($today)); $to = $today; }
    elseif ($preset === 'last_month') {
        $from = date('Y-m-01', strtotime(date('Y-m-01', strtotime($today)) . ' -1 month')); // from the 1st: 31 Mar minus a month is March
        $to = date('Y-m-t', strtotime($from));
    } elseif ($preset === 'custom') {
        $from = sanitize_text_field((string) ($source['from'] ?? ''));
        $to = sanitize_text_field((string) ($source['to'] ?? ''));
        if (!mycrms_valid_date($from)) { $from = $today; }
        if (!mycrms_valid_date($to) || $to < $from) { $to = $from; }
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
        echo '<div class="row-actions export-group">';
        foreach (['summary'=>'Export Summary CSV','list'=>'Export List CSV'] as $type => $label) {
            $url = add_query_arg(array_merge($f, ['action'=>'mycrms_export_calls','export_type'=>$type,
                '_wpnonce'=>wp_create_nonce('mycrms_export_calls')]), admin_url('admin-post.php'));
            echo '<a class="btn btn-ghost" href="' . esc_url($url) . '">' . esc_html($label) . '</a> ';
        }
        echo '</div>';
    }
    echo '</div>';
    if (!mycrms_cap_denied('recordings')) {
        echo '<nav class="tabs" aria-label="Show calls">';
        foreach (['' => 'All calls', 'yes' => 'With recordings'] as $value => $label) {
            echo '<a' . ($f['recording'] === $value ? ' class="active" aria-current="page"' : '') . ' href="'
                . esc_url(mycrms_url('calls', array_merge($f, ['recording'=>$value]))) . '">' . esc_html($label) . '</a>';
        }
        echo '</nav>';
    }
    echo '<form class="filters card call-filters" method="get" action="' . esc_url(mycrms_url('calls')) . '">';
    echo '<label>Period'; mycrms_select('preset', ['today'=>'Today','yesterday'=>'Yesterday','7d'=>'Last 7 Days','month'=>'This Month',
        'last_month'=>'Last Month','custom'=>'Custom','all'=>'All Time'], $f['preset']); echo '</label>';
    echo '<label>From<input type="date" name="from" value="' . esc_attr($f['from']) . '"></label><label>To<input type="date" name="to" value="' . esc_attr($f['to']) . '"></label>';
    if (mycrms_level() <= 3) {
        $opts = []; foreach (mycrms_assignable_users() as $u) { $opts[$u->ID] = $u->display_name . ' (' . mycrms_designation_label($u->ID) . ')'; }
        echo '<label>User'; mycrms_select('caller', $opts, (string) $f['caller'], 'All Callers'); echo '</label>';
    }
    if (mycrms_level() <= 2) {
        $opts = []; foreach (mycrms_teams() as $t) { $opts[$t->id] = $t->name; }
        echo '<label>Team'; mycrms_select('team', $opts, (string) $f['team'], 'All Teams'); echo '</label>';
    }
    echo '<label>Outcome'; mycrms_select('disposition', mycrms_dispositions(), $f['disposition'], 'All Outcomes'); echo '</label>';
    echo '<label>Direction'; mycrms_select('direction', ['outgoing'=>'Outgoing','incoming'=>'Incoming'], $f['direction'], 'All Directions'); echo '</label>';
    echo '<label>Recording'; mycrms_select('recording', ['yes'=>'Has Recording','no'=>'No Recording'], $f['recording'], 'All'); echo '</label>';
    echo '<button class="btn" type="submit">Filter</button><a class="btn btn-ghost" href="' . esc_url(mycrms_url('calls')) . '">Reset</a></form>';
    $asked_from = mycrms_request_text($_GET, 'from'); $asked_to = mycrms_request_text($_GET, 'to');
    if (($asked_from !== '' && $asked_from !== $f['from']) || ($asked_to !== '' && $asked_to !== $f['to'])) {
        echo '<p class="danger" role="status">The date range was adjusted. ' . ($f['preset'] === 'custom' ? 'The end date cannot be before the start date.' : 'Choose "Custom" to use your own dates.') . '</p>';
    }
    if (!mycrms_is_caller()) { echo '<p class="muted">Exports include every call matching the filters above (' . esc_html($f['from'] === '' ? 'all time' : $f['from'] . ' to ' . $f['to']) . '), not only this page. The call list export holds the newest 10,000 calls at most.</p>'; }
    $total_calls = array_sum(array_map(fn($r) => (int) $r->calls, $summary));
    $total_connected = array_sum(array_map(fn($r) => (int) $r->connected, $summary));
    echo '<div class="kpi-grid">'
        . '<div class="kpi"><span class="kpi-icon">' . mycrms_icon('phone') . '</span><span class="label">Total Calls (incl. missed)</span><strong>' . (int) $total_calls . '</strong></div>'
        . '<div class="kpi"><span class="kpi-icon">' . mycrms_icon('check') . '</span><span class="label">Connected</span><strong>' . (int) $total_connected . '</strong></div>'
        . '<div class="kpi"><span class="kpi-icon">' . mycrms_icon('chart') . '</span><span class="label">Connect Rate</span><strong>'
        . ($total_calls ? round($total_connected * 100 / $total_calls, 1) : 0) . '%</strong></div></div>';
    $caller_chart = mycrms_chart_callers($summary);
    if ($caller_chart !== '') { echo '<section class="card"><h2>Calls by Caller</h2>' . $caller_chart . '</section>'; }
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
            . '</td><td>' . round($r->talk / 60, 1) . ' min</td><td>' . ($r->calls ? mycrms_duration((float) $r->avg_duration) : '—')
            . '</td><td>' . (int) $r->recordings . '</td><td>' . esc_html(mycrms_dt($r->last_call)) . '</td></tr>';
    }
    echo '<tr><td><strong>Total</strong></td><td><strong>' . $tot['calls'] . '</strong></td><td><strong>' . $tot['connected']
        . '</strong></td><td><strong>' . ($tot['calls'] ? round($tot['connected'] * 100 / $tot['calls'], 1) : 0)
        . '%</strong></td><td><strong>' . $tot['unique'] . '</strong></td><td><strong>' . round($tot['talk'] / 60, 1)
        . ' min</strong></td><td></td><td><strong>' . $tot['recordings'] . '</strong></td><td></td></tr>';
    echo '</tbody></table></div>';
    if ($dispositions) {
        $disp_rows = [];
        foreach ($dispositions as $d) { $disp_rows[] = [mycrms_dispositions()[$d->k] ?? $d->k, (int) $d->c]; }
        echo '<h3>Call Result Breakdown</h3>' . mycrms_chart_bars($disp_rows, 'Call result breakdown', ['share'=>true, 'sort'=>true]);
    }
    echo '</section><section class="card"><h2>Call List (' . $total . ')</h2><div class="table-wrap"><table class="table">'
        . '<thead><tr><th>Lead</th><th>Caller</th><th>Call result</th><th>Duration</th><th>Notes</th><th>Recording</th><th>When</th></tr></thead><tbody>';
    if (!$rows) { echo '<tr><td colspan="7" class="muted">No calls match these filters.</td></tr>'; }
    foreach ($rows as $c) {
        echo '<tr><td><a href="' . esc_url(mycrms_url('leads/' . $c->lead_id)) . '"><strong>' . esc_html(mycrms_person_name($c->lead_name))
            . '</strong></a><small>' . esc_html($c->phone) . '</small></td>';
        echo '<td>' . esc_html(mycrms_user_display((int) $c->user_id)) . '</td>';
        echo '<td>' . esc_html(mycrms_dispositions()[$c->disposition] ?? $c->disposition)
            . '<small>' . esc_html(ucfirst($c->direction)) . '</small></td>';
        echo '<td>' . esc_html(mycrms_duration((float) $c->duration_seconds)) . '</td><td>' . esc_html($c->notes) . '</td>';
        echo '<td>' . (mycrms_recording_player($c) ?: '—') . '</td>';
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
    if (mycrms_cap_denied('whatsapp')) { return ''; }
    $cover = mycrms_cover_url('property',(int) $p->id,(string) $p->photos);
    $text = mycrms_join([$p->title, mycrms_join([$p->bhk ? $p->bhk . ' BHK' : '', $p->location, $p->city], ', ')], ' — ')
        . '. ' . ((float) $p->price > 0 ? 'Price: ' . mycrms_money($p->price) . '. ' : '') . ($p->description ?: '')
        . ($cover ? ' Photo: ' . $cover : '');
    return '<a class="btn btn-small btn-wa" target="_blank" rel="noopener" href="https://wa.me/?text='
        . rawurlencode(trim($text)) . '">Share on WhatsApp</a>';
}
function mycrms_page_properties(): void {
    global $wpdb;
    $match_id = (int) ($_GET['match'] ?? 0);
    if ($match_id > 0) { mycrms_page_property_matches($match_id); return; }
    $s = mycrms_request_text($_GET, 's') ?: mycrms_request_text($_GET, 'q'); $status = mycrms_request_key($_GET, 'status', '');
    $conds = ['1=1']; $args = [];
    if ($s !== '') { $like = '%' . $wpdb->esc_like($s) . '%'; $conds[] = '(title LIKE %s OR location LIKE %s OR city LIKE %s OR project_name LIKE %s)'; array_push($args, $like, $like, $like, $like); }
    if (in_array($status, ['available','sold','rented'], true)) { $conds[] = 'status=%s'; $args[] = $status; }
    $project_id = (int) ($_GET['project_id'] ?? 0);
    $project = $project_id > 0 ? $wpdb->get_row($wpdb->prepare('SELECT id,name FROM ' . mycrms_table('projects') . ' WHERE id=%d', $project_id)) : null;
    if ($project) { $conds[] = 'project_id=%d'; $args[] = (int) $project->id; }
    $where_sql = ' FROM ' . mycrms_table('properties') . ' WHERE ' . implode(' AND ', $conds);
    $total = (int) $wpdb->get_var($args ? $wpdb->prepare('SELECT COUNT(*)' . $where_sql, $args) : 'SELECT COUNT(*)' . $where_sql);
    [$pg, $pages, $offset] = mycrms_paging($total, 48);
    $sql = 'SELECT *' . $where_sql . ' ORDER BY id DESC LIMIT 48 OFFSET ' . $offset;
    $rows = $wpdb->get_results($args ? $wpdb->prepare($sql, $args) : $sql);
    echo '<div class="page-head"><h1>Properties</h1>';
    if (mycrms_level() <= 2) { echo '<a class="btn" href="' . esc_url(mycrms_url('properties/new')) . '">+ Add Property / Unit</a>'; }
    echo '</div><form class="filters card" method="get" action="' . esc_url(mycrms_url('properties')) . '">';
    echo '<label>Search<input type="search" name="s" placeholder="Title / location / project" value="' . esc_attr($s) . '"></label>';
    echo '<label>Status'; mycrms_select('status', ['available'=>'Available','sold'=>'Sold','rented'=>'Rented'], $status, 'All Status'); echo '</label>';
    if ($project) { echo '<input type="hidden" name="project_id" value="' . (int) $project->id . '">'; }
    echo '<button class="btn" type="submit">Filter</button></form>';
    if ($project) { echo '<p class="muted">Units in <strong>' . esc_html($project->name) . '</strong> · <a href="' . esc_url(mycrms_url('properties')) . '">Show all properties</a></p>'; }
    if (mycrms_level() <= 2) {
        echo '<form class="card" method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="mycrms_import_properties">'; wp_nonce_field('mycrms_import_properties');
        echo '<strong>Bulk upload properties (CSV)</strong><p class="muted"><a href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=mycrms_property_csv_sample'), 'mycrms_property_csv_sample')) . '">Download sample CSV</a>, fill it in, then upload it.</p>';
        echo '<input type="file" name="csv" accept=".csv" required data-csv-preview><div class="csv-preview" aria-live="polite"></div> <button class="btn btn-ghost" type="submit">Upload CSV</button></form>';
    }
    if (!$rows && $project) { echo '<div class="card"><p class="muted">No units are linked to this project yet.</p></div>'; return; }
    if (!$rows) { echo '<div class="card">'; mycrms_empty_state('home', 'No properties yet', 'Add inventory manually or upload a CSV file.', 'Add Property', 'properties/new'); echo '</div>'; return; }
    echo '<div class="prop-grid">';
    foreach ($rows as $p) {
        echo '<article class="card prop-card">';
        echo mycrms_media_gallery_html('property',(int) $p->id,(string) $p->photos,$p->title);
        echo '<div class="prop-body"><strong>' . esc_html($p->title) . '</strong>';
        echo '<span class="badge status-' . esc_attr($p->status) . '">' . esc_html(ucfirst($p->status)) . '</span>';
        echo '<p>' . esc_html(mycrms_join([mycrms_join([$p->bhk ? $p->bhk . ' BHK' : '', ucfirst((string) $p->property_type)], ' '), ucfirst((string) $p->listing_type)])) . '</p>';
        $where_line = mycrms_join([mycrms_join([$p->location, $p->city], ', '), $p->project_name, $p->unit_no ? 'Unit ' . $p->unit_no : '', (float) $p->area_sqft > 0 ? (float) $p->area_sqft . ' sqft' : '']);
        if ($where_line !== '') { echo '<p class="muted">' . esc_html($where_line) . '</p>'; }
        if (!empty($p->amenities)) { echo '<p class="muted">' . esc_html($p->amenities) . '</p>'; }
        if ((float) $p->price > 0) { echo '<p class="price">' . esc_html(mycrms_money($p->price)) . '</p>'; }
        echo '<div class="row-actions">' . mycrms_property_share_btn($p);
        echo '<a class="btn btn-small btn-ghost" href="' . esc_url(mycrms_url('properties', ['match'=>(int) $p->id])) . '">Matching leads</a>';
        if (mycrms_level() <= 2) { echo '<a class="btn btn-small btn-ghost" href="' . esc_url(mycrms_url('properties/' . $p->id)) . '">Edit</a>'; }
        echo '</div></div></article>';
    }
    echo '</div>';
    mycrms_pager('properties', array_filter(['s'=>$s, 'status'=>$status, 'project_id'=>$project ? (int) $project->id : 0]), $pg, $pages);
}
function mycrms_property_form($p): void {
    if (mycrms_level() > 2) { mycrms_notice_redirect('properties', 'Only Owner/Manager can edit properties.', true); }
    global $wpdb; $v = fn($k, $d = '') => (string) mycrms_old($k, $p ? (string) ($p->$k ?? $d) : $d);
    echo '<h1>' . ($p ? 'Edit Property' : 'Add Property / Unit') . '</h1>';
    echo '<form class="card form-grid" method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php?action=mycrms_save_property')) . '">';
    echo '<input type="hidden" name="action" value="mycrms_save_property"><input type="hidden" name="property_id" value="' . (int) ($p->id ?? 0) . '">';
    wp_nonce_field('mycrms_save_property');
    echo '<label>Title *<input name="title" required value="' . esc_attr($v('title')) . '" placeholder="3 BHK Flat in Green Heights"></label>';
    echo '<label>Listing Type'; mycrms_select('listing_type', ['sale'=>'Sale','rent'=>'Rent'], $v('listing_type', 'sale')); echo '</label>';
    echo '<label>Property Type *'; mycrms_select('property_type', ['flat'=>'Flat','villa'=>'Villa','plot'=>'Plot','commercial'=>'Commercial','office'=>'Office'], mycrms_norm_property_type($v('property_type')), 'Select', 'required'); echo '</label>';
    echo '<label>BHK' . mycrms_help('lead.bhk'); mycrms_select('bhk', ['1'=>'1 BHK','2'=>'2 BHK','3'=>'3 BHK','4'=>'4 BHK','5+'=>'5+ BHK'], (string) mycrms_norm_bhk($v('bhk')), 'Select', 'aria-label="BHK"'); echo '</label>';
    echo '<label>Price (₹) *<input type="number" step="any" min="1" required name="price" value="' . esc_attr($v('price')) . '"></label>';
    echo '<label>City *<input name="city" required value="' . esc_attr($v('city')) . '"></label>';
    echo '<label>Location<input name="location" value="' . esc_attr($v('location')) . '"></label>';
    echo '<label>Project Name<input name="project_name" value="' . esc_attr($v('project_name')) . '"></label>';
    $projects = $wpdb->get_results('SELECT id,name FROM ' . mycrms_table('projects') . ' ORDER BY name');
    $opts = []; foreach ($projects as $pr) { $opts[$pr->id] = $pr->name; }
    echo '<label>Linked Project (Developer)'; mycrms_select('project_id', $opts, $v('project_id'), 'None'); echo '</label>';
    echo '<label>Unit No<input name="unit_no" value="' . esc_attr($v('unit_no')) . '"></label>';
    echo '<label>Floor<input name="floor" value="' . esc_attr($v('floor')) . '"></label>';
    echo '<label>Area (sqft)<input type="number" step="any" min="1" name="area_sqft" value="' . esc_attr((float) $v('area_sqft') > 0 ? $v('area_sqft') : '') . '"></label>';
    echo '<label>Status'; mycrms_select('status', ['available'=>'Available','sold'=>'Sold','rented'=>'Rented'], $v('status', 'available')); echo '</label>';
    mycrms_media_manager_html('property',(int) ($p->id ?? 0),$v('title'));
    echo '<label class="full">External Photo URLs (one per line, optional)<textarea name="photos" rows="2">' . esc_textarea($v('photos')) . '</textarea></label>';
    echo '<label class="full">Amenities<input name="amenities" maxlength="500" value="' . esc_attr($v('amenities')) . '" placeholder="Lift, Parking, Gym, Garden"></label>';
    echo '<label class="full">Description<textarea name="description" rows="3">' . esc_textarea($v('description')) . '</textarea></label>';
    echo '<div class="full form-actions"><button class="btn" type="submit">Save Property</button><a class="btn btn-ghost" href="' . esc_url(mycrms_url('properties')) . '">Cancel</a></div></form>';
    if ($p) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"' . mycrms_confirm_attrs('Delete property', 'Delete property "' . $p->title . '" and its uploaded images? This cannot be undone.') . '>';
        echo '<input type="hidden" name="action" value="mycrms_delete_property"><input type="hidden" name="property_id" value="' . (int) $p->id . '">';
        wp_nonce_field('mycrms_delete_property');
        echo '<button class="btn btn-danger btn-small" type="submit">Delete Property</button></form>';
    }
}
function mycrms_page_projects(): void {
    global $wpdb;
    [$pg, $pages, $offset] = mycrms_paging((int) $wpdb->get_var('SELECT COUNT(*) FROM ' . mycrms_table('projects')), 24);
    $rows = $wpdb->get_results('SELECT p.*, (SELECT COUNT(*) FROM ' . mycrms_table('properties') . ' pr WHERE pr.project_id=p.id) units,'
        . ' (SELECT COUNT(*) FROM ' . mycrms_table('properties') . ' pr WHERE pr.project_id=p.id AND pr.status="available") available_units'
        . ' FROM ' . mycrms_table('projects') . ' p ORDER BY p.id DESC LIMIT 24 OFFSET ' . $offset);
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
        if ($developer_logo) { echo '<img class="developer-logo" src="' . esc_url(mycrms_media_url($developer_logo[0],'thumbnail')) . '" alt="' . esc_attr($p->developer_name) . ' logo" width="110" height="44" loading="lazy" decoding="async">'; }
        echo '<strong>' . esc_html($p->name) . '</strong>';
        echo '<span class="badge">' . esc_html(ucfirst($p->status)) . '</span>';
        $line = mycrms_join([$p->developer_name, mycrms_join([$p->location, $p->city], ', ')]);
        if ($line !== '') { echo '<p class="muted">' . esc_html($line) . '</p>'; }
        echo '<p>Units: <b>' . (int) $p->units . '</b> · Available: <b>' . (int) $p->available_units . '</b></p>';
        $possession = mycrms_possession_label((string) $p->possession_date);
        if ($possession !== '') { echo '<p class="muted">Possession: ' . esc_html($possession) . '</p>'; }
        echo '<div class="row-actions"><a class="btn btn-small" href="' . esc_url(mycrms_url('properties', ['project_id'=>(int) $p->id])) . '">View Units</a>';
        if (mycrms_level() <= 2) { echo '<a class="btn btn-small btn-ghost" href="' . esc_url(mycrms_url('projects/' . $p->id)) . '">Edit</a>'; }
        echo '</div></div></article>';
    }
    echo '</div>';
    mycrms_pager('projects', [], $pg, $pages);
}
function mycrms_project_form($p): void {
    if (mycrms_level() > 2) { mycrms_notice_redirect('projects', 'Only Owner/Manager can edit projects.', true); }
    $v = fn($k, $d = '') => (string) mycrms_old($k, $p ? (string) ($p->$k ?? $d) : $d);
    echo '<h1>' . ($p ? 'Edit Project': 'Add Project') . '</h1>';
    echo '<form class="card form-grid" method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="mycrms_save_project"><input type="hidden" name="project_id" value="' . (int) ($p->id ?? 0) . '">';
    wp_nonce_field('mycrms_save_project');
    echo '<label>Project Name *<input name="name" required value="' . esc_attr($v('name')) . '"></label>';
    echo '<label>Developer Name<input name="developer_name" value="' . esc_attr($v('developer_name')) . '"></label>';
    echo '<label>City<input name="city" value="' . esc_attr($v('city')) . '"></label>';
    echo '<label>Location<input name="location" value="' . esc_attr($v('location')) . '"></label>';
    $possession = $v('possession_date');
    echo '<label>Possession Date<input type="date" name="possession_date" value="' . esc_attr(mycrms_valid_date($possession) ? $possession : '') . '">'
        . ($possession !== '' && !mycrms_valid_date($possession) ? '<small>Saved as text: "' . esc_html($possession) . '". Pick a date to replace it; saving without one clears it.</small>' : '') . '</label>';
    echo '<label>Status'; mycrms_select('status', ['active'=>'Active','upcoming'=>'Upcoming','sold_out'=>'Sold Out','completed'=>'Completed'], $v('status', 'active')); echo '</label>';
    mycrms_media_manager_html('project',(int) ($p->id ?? 0),$v('name'));
    echo '<label>Developer Logo<input type="file" name="developer_logo" accept="image/*" data-image-preview><span class="upload-preview"></span></label>';
    echo '<label class="full">Description<textarea name="description" rows="3">' . esc_textarea($v('description')) . '</textarea></label>';
    echo '<div class="full form-actions"><button class="btn" type="submit">Save Project</button><a class="btn btn-ghost" href="' . esc_url(mycrms_url('projects')) . '">Cancel</a></div></form>';
    if ($p) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"' . mycrms_confirm_attrs('Delete project', 'Delete project "' . $p->name . '"? Its units stay and are unlinked. This cannot be undone.') . '>';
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
    if (!mycrms_valid_date($from)) { $from = date('Y-m-01', current_time('timestamp')); }
    if (!mycrms_valid_date($to) || $to < $from) { $to = max($from, current_time('Y-m-d')); }
    $from = max($from, date('Y-m-d', strtotime($to . ' -10 years'))); // the day-by-day breakdown needs a bounded range
    $asked_from = mycrms_request_text($_GET, 'from'); $asked_to = mycrms_request_text($_GET, 'to');
    $clamped = ($asked_from !== '' && $asked_from !== $from) || ($asked_to !== '' && $asked_to !== $to);
    $user_filter = (int) ($_GET['user_id'] ?? 0);
    $team_filter = (int) ($_GET['team_id'] ?? 0);
    $source_filter = mycrms_request_key($_GET, 'source', '');
    $group = mycrms_report_group(mycrms_request_key($_GET, 'group', ''), $from, $to);
    $pipe = mycrms_pipeline_filter(mycrms_request_key($_GET, 'pipeline', ''));
    $filters = ['user_id'=>$user_filter, 'team_id'=>$team_filter, 'source'=>isset(mycrms_sources()[$source_filter]) ? $source_filter : '', 'pipeline'=>$pipe];
    [$where, $args] = mycrms_scope_where();
    $conds = [$where, 'created_at>=%s', 'created_at<%s'];
    $args[] = $from . ' 00:00:00'; $args[] = date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00';
    if ($user_filter > 0 && mycrms_level() <= 3) { $conds[] = 'assigned_to=%d'; $args[] = $user_filter; }
    if ($team_filter > 0 && mycrms_level() <= 2) { $conds[] = 'team_id=%d'; $args[] = $team_filter; }
    if (isset(mycrms_sources()[$source_filter])) { $conds[] = 'source=%s'; $args[] = $source_filter; }
    if ($pipe !== '') { $conds[] = 'stage IN (' . mycrms_sql_stages(array_keys(mycrms_pipeline_stages($pipe))) . ')'; }
    $where_sql = implode(' AND ', $conds);
    $leads = mycrms_table('leads');
    $won_in = mycrms_sql_stages(mycrms_won_stages());
    $q = fn(string $sql) => (array) mycrms_cached('get_results', $wpdb->prepare($sql, $args));
    $total = (int) mycrms_cached('get_var', $wpdb->prepare("SELECT COUNT(*) FROM $leads WHERE $where_sql", $args));
    $junk = (int) mycrms_cached('get_var', $wpdb->prepare("SELECT COUNT(*) FROM $leads WHERE $where_sql AND stage='junk'", $args));
    $booked = (int) mycrms_cached('get_var', $wpdb->prepare("SELECT COUNT(*) FROM $leads WHERE $where_sql AND stage IN ($won_in)", $args));
    $denominator = max(0, $total - $junk);
    $conv = $denominator ? round($booked * 100 / $denominator, 1) : 0;
    $won = mycrms_is_caller() ? 0 : (float) mycrms_cached('get_var', $wpdb->prepare(
        "SELECT COALESCE(SUM(deal_value),0) FROM $leads WHERE $where_sql AND stage IN ($won_in)", $args));
    echo '<div class="page-head"><h1>Reports</h1>';
    if (!mycrms_is_caller()) {
        $export = add_query_arg(['action'=>'mycrms_export_reports','from'=>$from,'to'=>$to,'user_id'=>$user_filter,
            'team_id'=>$team_filter,'source'=>$source_filter,'pipeline'=>$pipe,'group'=>$group,'_wpnonce'=>wp_create_nonce('mycrms_export_reports')],
            admin_url('admin-post.php'));
        echo '<a class="btn btn-ghost" href="' . esc_url($export) . '">Export CSV</a>';
    }
    echo mycrms_speed_summary_button();
    echo '</div>';
    mycrms_report_period_bar($from, $to, $filters);
    echo '<form class="filters card" method="get" action="' . esc_url(mycrms_url('reports')) . '">';
    echo '<label>From<input type="date" name="from" value="' . esc_attr($from) . '"></label><label>To<input type="date" name="to" value="' . esc_attr($to) . '"></label>';
    if (mycrms_level() <= 3) {
        $opts = []; foreach (mycrms_assignable_users() as $u) { $opts[$u->ID] = $u->display_name . ' (' . mycrms_designation_label($u->ID) . ')'; }
        echo '<label>User'; mycrms_select('user_id', $opts, (string) $user_filter, 'All Users'); echo '</label>';
    }
    if (mycrms_level() <= 2) {
        $opts = []; foreach (mycrms_teams() as $t) { $opts[$t->id] = $t->name; }
        echo '<label>Team'; mycrms_select('team_id', $opts, (string) $team_filter, 'All Teams'); echo '</label>';
    }
    echo '<label>Source'; mycrms_select('source', mycrms_sources(), $source_filter, 'All Sources'); echo '</label>';
    if (count(mycrms_pipelines()) > 1) { echo '<label>Pipeline'; mycrms_select('pipeline', mycrms_pipeline_options(), $pipe, 'All Pipelines'); echo '</label>'; }
    echo '<label>Group by'; mycrms_select('group', ['day'=>'Day', 'week'=>'Week', 'month'=>'Month'], $group); echo '</label>';
    echo '<button class="btn" type="submit">Filter</button></form>';
    if ($clamped) { echo '<p class="danger" role="status">The date range was adjusted: showing ' . esc_html($from) . ' to ' . esc_html($to) . '. Dates must be real, the end date cannot be before the start date, and a range is at most 10 years.</p>'; }
    if (!mycrms_is_caller()) { echo '<p class="muted">Export CSV covers leads created ' . esc_html($from) . ' to ' . esc_html($to) . ' with the filters above, the day, week or month activity, plus target achievement for ' . esc_html(date_i18n('F Y', strtotime($from))) . '.</p>'; }
    mycrms_report_activity($from, $to, $group, $filters);
    echo '<h2 class="rp-title">Leads created in this period</h2><p class="muted">Where those leads stand now.</p>';
    echo '<div class="kpi-grid">';
    foreach ([['Total Leads',$total],['Currently Booked',$booked],['Conversion % (excl. Junk)',$conv . '%'],
        ['Booked Value',mycrms_is_caller() ? 'Hidden' : mycrms_money($won)]] as $c) {
        echo '<div class="kpi"><span>' . esc_html($c[0]) . '</span><strong>' . esc_html((string) $c[1]) . '</strong></div>';
    }
    echo '</div>';
    $stage_counts=[]; foreach ($q("SELECT stage k, COUNT(*) c FROM $leads WHERE $where_sql GROUP BY stage") as $r) { $stage_counts[$r->k]=(int)$r->c; }
    $stage_rows=[]; foreach ($pipe !== '' ? mycrms_pipeline_stages($pipe) : mycrms_stages() as $key=>$label) { $stage_rows[]=[$label,$stage_counts[$key] ?? 0]; }
    $source_chart=[]; foreach ($q("SELECT source k, COUNT(*) c FROM $leads WHERE $where_sql GROUP BY source ORDER BY c DESC") as $r) {
        $source_chart[]=[mycrms_sources()[$r->k]??$r->k,(int)$r->c];
    }
    echo '<div class="grid-2"><section class="card"><h2>Stage Distribution</h2>'
        . '<p class="muted">Bar length and % are out of all ' . (int) $total . ' leads in this view.</p>'
        . mycrms_chart_bars($stage_rows, 'Stage distribution', ['max'=>$total, 'share'=>true]) . '</section>'
        . '<section class="card"><h2>Source Mix</h2>'
        . ($source_chart ? '<p class="muted">Bar length and % are out of all ' . (int) $total . ' leads in this view.</p>'
            . mycrms_chart_bars($source_chart, 'Source mix', ['max'=>$total, 'share'=>true, 'sort'=>true]) : '<p class="muted">No data.</p>')
        . '</section></div><div class="grid-2">';
    $funnel_pid = $pipe !== '' ? $pipe : mycrms_default_pipeline_id();
    echo '<section class="card"><h2>Funnel (Stage-wise)' . (count(mycrms_pipelines()) > 1 ? ' · ' . esc_html(mycrms_pipeline_options()[$funnel_pid]) : '') . '</h2>' . mycrms_chart_funnel($stage_counts, $funnel_pid) . '</section>';
    $rows = []; foreach ($q("SELECT rejection_reason k, COUNT(*) c FROM $leads WHERE $where_sql AND stage IN (" . mycrms_sql_stages(mycrms_rejected_stages()) . ") AND rejection_reason<>'' GROUP BY rejection_reason ORDER BY c DESC") as $r) { $rows[] = [mycrms_rejection_reasons()[$r->k] ?? $r->k, $r->c]; }
    echo '<section class="card"><h2>Rejection Reasons</h2>' . mycrms_chart_bars($rows, 'Rejection reasons', ['share'=>true, 'sort'=>true, 'empty'=>'No rejected leads in this period.']) . '</section>';
    $rows = []; foreach ($q("SELECT source k, COUNT(*) c FROM $leads WHERE $where_sql GROUP BY source ORDER BY c DESC") as $r) { $rows[] = [mycrms_sources()[$r->k] ?? $r->k, $r->c]; }
    mycrms_report_card('Source-wise Leads', $rows);
    $rows = []; foreach ($q("SELECT assigned_to k, COUNT(*) c, SUM(stage IN ($won_in)) b FROM $leads WHERE $where_sql GROUP BY assigned_to ORDER BY c DESC") as $r) {
        $rows[] = [mycrms_user_display((int) $r->k) . ' · ' . (int) $r->b . ' booked', (int) $r->c]; }
    echo '<section class="card"><h2>User-wise Leads</h2>' . mycrms_chart_bars($rows, 'Leads by user', ['sort'=>true]) . '</section>';
    echo '</div>';
    mycrms_report_source_roi($where_sql, $args);
    mycrms_speed_report_card($where_sql, $args);
    // Target achievement for the month containing the report start date.
    $month = substr($from, 0, 7);
    $users = get_users(['role__in'=>['crm_owner','crm_manager','crm_team_leader','crm_sales','administrator'],'orderby'=>'display_name']);
    if (mycrms_level() === 3) { $users = array_values(array_filter($users, fn($u) => mycrms_team_id() > 0 && mycrms_team_id($u->ID) === mycrms_team_id())); }
    if (mycrms_level() === 4) { $users = array_values(array_filter($users, fn($u) => (int) $u->ID === get_current_user_id())); }
    echo '<section class="card"><h2>Target Achievement — ' . esc_html(date_i18n('F Y', strtotime($month . '-01'))) . '</h2>'
        . '<div class="table-wrap"><table class="table"><thead><tr><th>User / Team</th><th>Calls</th><th>Connected</th><th>Visits</th><th>Bookings</th><th>Revenue</th></tr></thead><tbody>';
    $cells = function (array $a, $t): string {
        $html = '';
        foreach (['calls','connected','site_visits','bookings'] as $field) {
            $html .= '<td>' . mycrms_chart_meter((float) $a[$field], (float) ($t->{$field . '_target'} ?? 0)) . '</td>';
        }
        return $html;
    };
    $all = mycrms_achievements($month); $targets = mycrms_target_rows($month);
    foreach ($users as $u) {
        $a = $all[(int) $u->ID] ?? mycrms_achievement_blank(); $t = $targets[(int) $u->ID . ':0'] ?? null;
        echo '<tr><td><strong>' . esc_html(mycrms_person_name($u->display_name)) . '</strong><small>' . esc_html(mycrms_designation_label($u->ID)) . '</small></td>'
            . $cells($a, $t)
            . '<td>' . (mycrms_is_caller() ? 'Hidden' : mycrms_chart_meter((float) $a['revenue'], (float) ($t->revenue_target ?? 0), true)) . '</td></tr>';
    }
    if (mycrms_level() <= 2) {
        foreach (mycrms_teams() as $team) {
            $a = mycrms_team_achievement((int) $team->id, $month, $all); $t = $targets['0:' . (int) $team->id] ?? null;
            echo '<tr><td><strong>' . esc_html($team->name) . ' (Team)</strong></td>'
                . $cells($a, $t)
                . '<td>' . mycrms_chart_meter((float) $a['revenue'], (float) ($t->revenue_target ?? 0), true) . '</td></tr>';
        }
    }
    echo '</tbody></table></div></section>';
}
/* ---------------- Team / Import / Settings ---------------- */
function mycrms_page_team(): void {
    global $wpdb;
    $users = get_users(['role__in'=>['crm_owner','crm_manager','crm_team_leader','crm_sales','crm_channel_partner','administrator'],'orderby'=>'display_name']);
    $teams = mycrms_teams(); $team_opts = []; foreach ($teams as $t) { $team_opts[$t->id] = $t->name; }
    $role_opts = [];
    foreach (mycrms_role_levels() as $lvl => $r) {
        if (mycrms_level() === 2 && $lvl < 3) { continue; }
        $role_opts[$r[0]] = 'Level ' . $lvl . ' — ' . $r[1];
    }
    $form = function (string $action) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="' . esc_attr($action) . '">';
        wp_nonce_field($action);
    };
    $head = function (string $title) {
        echo '<div class="dialog-head"><h2>' . esc_html($title) . '</h2><button type="button" class="btn btn-ghost btn-small" data-dialog-close aria-label="Close">✕</button></div>';
    };
    echo '<div class="page-head"><div><h1>Team</h1><p class="subtitle">Members, roles, teams and device pairing.</p></div><div class="row-actions">';
    $form('mycrms_pairing_code');
    echo '<button class="btn btn-ghost" type="submit">Device Pairing Code</button></form>'
        . '<button type="button" class="btn btn-ghost" data-dialog-open="team-create">Create Team</button>'
        . '<button type="button" class="btn" data-dialog-open="member-add">+ Add Member</button></div></div>';

    // Table rows are collected first so the Edit dialogs can sit outside the table.
    $rows = ''; $dialogs = '';
    foreach ($users as $u) {
        $lead_count = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . mycrms_table('leads') . ' WHERE assigned_to=%d OR channel_partner_id=%d', $u->ID, $u->ID));
        $active = get_user_meta($u->ID, 'mycrm_active', true) !== '0';
        $is_admin = in_array('administrator', (array) $u->roles, true);
        $cur_role = ''; foreach (mycrms_role_levels() as $r) { if (in_array($r[0], (array) $u->roles, true)) { $cur_role = $r[0]; } }
        $phone = (string) get_user_meta($u->ID, 'mycrm_phone', true);
        $last_active = get_user_meta($u->ID, 'mycrm_last_active', true);
        ob_start();
        echo '<tr data-role="' . esc_attr($cur_role) . '" data-team="' . (int) mycrms_team_id($u->ID) . '" data-status="' . ($active ? 'active' : 'inactive') . '">';
        echo '<td><div class="hud-cell"><span><strong>' . esc_html(mycrms_person_name($u->display_name)) . '</strong><small class="muted">' . esc_html($u->user_email) . '</small></span>'
            . ($active && (int) $u->ID !== get_current_user_id()
                ? mycrms_huddle_button((int) $u->ID, mycrms_person_name($u->display_name)) : '') . '</div></td>';
        echo '<td>' . esc_html($phone !== '' ? $phone : '—') . '</td>';
        echo '<td>' . esc_html(mycrms_role_label($u->ID)) . '</td>';
        // Same word as the Role column (Owner / Owner) reads as a duplicate.
        echo '<td>' . esc_html(mycrms_designation_label($u->ID) !== mycrms_role_label($u->ID) ? mycrms_designation_label($u->ID) : '—') . '</td>';
        echo '<td>' . esc_html($team_opts[mycrms_team_id($u->ID)] ?? '—') . '</td>';
        echo '<td>' . (int) $lead_count . '</td>';
        echo '<td><span class="badge ' . ($active ? 'stage-booked">Active' : 'stage-rejected">Deactivated') . '</span></td>';
        echo '<td>' . esc_html($last_active ? mycrms_dt($last_active) : 'Not recorded') . '</td><td>';
        if (!$is_admin && mycrms_can_manage_user((int) $u->ID)) {
            echo '<div class="row-actions"><button type="button" class="btn btn-small" data-dialog-open="member-' . (int) $u->ID . '">Edit</button>';
            foreach (['mycrms_toggle_user'=>$active ? 'Deactivate' : 'Reactivate', 'mycrms_reset_password'=>'Send Reset Link']
                + (mycrms_2fa_data((int) $u->ID) ? ['mycrms_reset_2fa'=>'Reset Two-step Login'] : []) as $action => $label) {
                $form($action);
                echo '<input type="hidden" name="user_id" value="' . (int) $u->ID . '"><button class="btn btn-small btn-ghost" type="submit">' . esc_html($label) . '</button></form>';
            }
            echo '</div>';
        } else {
            echo (int) $u->ID === get_current_user_id()
                ? '<a href="' . esc_url(mycrms_url('profile')) . '">Edit in Profile</a>'
                : '<span class="muted">Protected account</span>';
        }
        echo '</td></tr>';
        $rows .= ob_get_clean();
        if ($is_admin || !mycrms_can_manage_user((int) $u->ID)) { continue; }
        ob_start();
        echo '<dialog class="stage-dialog member-dialog" id="member-' . (int) $u->ID . '" aria-label="Edit member">';
        $head('Edit ' . mycrms_person_name($u->display_name));
        $form('mycrms_edit_user');
        echo '<input type="hidden" name="user_id" value="' . (int) $u->ID . '"><div class="member-grid">';
        echo '<label>Full Name <span class="required">*</span><input name="name" required maxlength="100" value="' . esc_attr(mycrms_person_name($u->display_name)) . '"></label>';
        echo '<label>Email<input type="email" value="' . esc_attr($u->user_email) . '" disabled></label>';
        echo '<label>Phone<input type="tel" name="phone" maxlength="20" value="' . esc_attr($phone) . '"></label>';
        echo '<label>Role Level'; mycrms_select('role', $role_opts, $cur_role); echo '</label>';
        echo '<label>Team'; mycrms_select('team_id', $team_opts, (string) mycrms_team_id($u->ID), 'No Team'); echo '</label>';
        echo '<label>Designation'; mycrms_select('designation', mycrms_designations(), mycrms_designation($u->ID)); echo '</label>';
        echo '</div><div class="form-actions"><button type="button" class="btn btn-ghost" data-dialog-close>Cancel</button><button class="btn" type="submit">Save</button></div></form></dialog>';
        $dialogs .= ob_get_clean();
    }

    echo '<div class="filters card" data-team-filters>';
    echo '<label>Search<input type="search" data-filter="q" placeholder="Name, email, phone"></label>';
    echo '<label>Role'; mycrms_select('f_role', $role_opts, '', 'All Roles'); echo '</label>';
    echo '<label>Team'; mycrms_select('f_team', $team_opts, '', 'All Teams'); echo '</label>';
    echo '<label>Status'; mycrms_select('f_status', ['active'=>'Active','inactive'=>'Deactivated'], '', 'All Statuses'); echo '</label>';
    echo '<button type="button" class="btn btn-ghost" data-filter-reset>Reset</button></div>';
    echo '<p class="muted" role="status"><span data-team-count>' . count($users) . '</span> of ' . count($users) . ' members</p>';
    echo '<div class="card table-wrap"><table class="table" id="team-table"><thead><tr><th>Name</th><th>Phone</th><th>Role</th><th>Designation</th><th>Team</th><th>Leads</th><th>Status</th><th>Last Active</th><th>Actions</th></tr></thead><tbody>'
        . $rows . '</tbody></table><p class="muted" data-team-empty hidden>No members match these filters.</p></div>';
    echo $dialogs;

    // A rejected Add Member submit reopens the dialog with the typed values.
    $failed = (string) mycrms_old('action_form');
    $error = $failed === 'member-add' ? (string) mycrms_old('form_error') : '';
    echo '<dialog class="stage-dialog member-dialog" id="member-add" aria-label="Add member"' . ($failed === 'member-add' ? ' data-dialog-auto' : '') . '>';
    $head('Add Member');
    if ($error !== '') { echo '<p class="danger" role="alert">' . esc_html($error) . '</p>'; }
    $form('mycrms_add_user');
    $role = (string) mycrms_old('role', 'crm_sales');
    echo '<input type="hidden" name="action_form" value="member-add"><div class="member-grid">';
    echo '<label>Full Name <span class="required">*</span><input name="name" required maxlength="100" value="' . esc_attr((string) mycrms_old('name')) . '"></label>';
    echo '<label>Email <span class="required">*</span><input type="email" name="email" required value="' . esc_attr((string) mycrms_old('email')) . '"></label>';
    echo '<label>Phone<input type="tel" name="phone" maxlength="20" value="' . esc_attr((string) mycrms_old('phone')) . '"></label>';
    echo '<label>Role Level' . mycrms_help('team.role'); mycrms_select('role', $role_opts, $role); echo '</label>';
    echo '<label>Team'; mycrms_select('team_id', $team_opts, (string) mycrms_old('team_id'), 'No Team'); echo '</label>';
    echo '<label>Designation'; mycrms_select('designation', mycrms_designations(), (string) mycrms_old('designation', mycrms_default_designation($role))); echo '</label>';
    echo '<label class="member-wide">Initial Password<input type="password" name="password" minlength="10" autocomplete="new-password"><small>Leave blank to generate one and email it.</small></label>';
    echo '</div><div class="form-actions"><button type="button" class="btn btn-ghost" data-dialog-close>Cancel</button><button class="btn" type="submit">Add Member</button></div></form></dialog>';

    echo '<dialog class="stage-dialog member-dialog" id="team-create" aria-label="Create team">';
    $head('Create Team');
    $form('mycrms_add_team');
    echo '<label>Team Name<input name="name" required placeholder="Team A — North Zone"></label>';
    if ($teams) { echo '<p class="muted">Existing: ' . esc_html(implode(', ', array_map(fn($t) => $t->name, $teams))) . '</p>'; }
    echo '<div class="form-actions"><button type="button" class="btn btn-ghost" data-dialog-close>Cancel</button><button class="btn" type="submit">Create Team</button></div></form></dialog>';
}
function mycrms_page_import(): void {
    echo '<h1>Import Leads (CSV)</h1><div class="card">';
    echo '<details><summary>CSV format help</summary><p>Use these column headings:</p><pre>name,phone,email,city,source,product_interest</pre><p>Optional: <code>preferred_language</code> (English, Hindi or Hinglish).</p></details>';
    echo '<p class="muted">Name and phone are required. Leads with duplicate phone numbers will be skipped. Source keys: ' . esc_html(implode(', ', array_keys(mycrms_sources()))) . '</p>';
    echo '<form method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="mycrms_import_leads">'; wp_nonce_field('mycrms_import_leads');
    echo '<label>CSV File' . mycrms_help('import.csv') . '<input type="file" name="csv" accept=".csv" required></label>';
    $opts = []; foreach (mycrms_assignable_users() as $u) { $opts[$u->ID] = $u->display_name; }
    echo '<label>Assign all to (optional)' . mycrms_help('import.assign'); mycrms_select('assign_to', $opts, '', 'Unassigned'); echo '</label>';
    echo '<button class="btn" type="submit">Import Leads</button></form>';
    echo '<p><a class="btn btn-ghost" href="' . esc_url(admin_url('admin-post.php?action=mycrms_sample_csv')) . '">Download sample CSV</a></p>';
    echo '<details><summary>Sample CSV</summary><pre>name,phone,email,city,source,product_interest
Ramesh Gupta,9876543210,ramesh@example.com,Delhi,meta,3 BHK Flat
Priya Sharma,9812345678,priya@example.com,Mumbai,magicbricks,2 BHK</pre></details></div>';
}
function mycrms_page_settings(): void {
    global $wpdb;
    $s = mycrms_settings();
    echo '<div class="page-head"><div><h1>Settings</h1><p class="subtitle">Business, WhatsApp, webhooks, templates, and advanced options.</p></div>'
        . '<span id="unsaved-note" class="badge" hidden>Unsaved changes</span><a class="btn btn-ghost" href="' . esc_url(mycrms_url('guide')) . '">Guide &amp; Docs</a></div>'
        . '<div class="tabs" data-tabs role="tablist" aria-label="Settings sections">'
        . '<button type="button" class="active" data-tab-button="general">General</button>'
        . '<button type="button" data-tab-button="website">Contact / Public Pages</button>'
        . '<button type="button" data-tab-button="whatsapp">WhatsApp</button>'
        . '<button type="button" data-tab-button="webhooks">Webhooks</button>'
        . '<button type="button" data-tab-button="callapp">Mobile App</button>'
        . '<button type="button" data-tab-button="advanced">Advanced' . (function_exists('mycrms_cached_update') && ($u = mycrms_cached_update()) && version_compare($u['version'], MYCRMS_VERSION, '>') ? ' <span class="badge">Update</span>' : '') . '</button><a class="tab-link" href="' . esc_url(mycrms_url('messages')) . '">Messages / Templates</a><a class="tab-link" href="' . esc_url(mycrms_url('profile') . '#tab-appearance') . '">Theme &amp; colors</a></div>';
    $available_update = function_exists('mycrms_cached_update') ? mycrms_cached_update() : null;
    echo '<section class="card update-section" data-setting-tab="advanced"><div><h2>Updates</h2><p class="muted">Current version: <strong>v' . esc_html(MYCRMS_VERSION) . '</strong>'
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
    mycrms_timezone_field();
    echo '<label data-setting-tab="general">Business Type';mycrms_select('business_type', ['broker'=>'Broker','developer'=>'Developer','both'=>'Both (Broker + Developer)'], $s['business_type']); echo '</label>';
    echo '<label class="check" data-setting-tab="general"><input type="checkbox" name="daily_report_email" value="1"' . checked($s['daily_report_email'], '1', false) . '> Daily email report to Owner/Manager</label>';

    mycrms_public_settings_fields($s);
    echo '<label class="full" data-setting-tab="webhooks">Automation webhook allow-list<input name="webhook_allowlist" maxlength="500" placeholder="hooks.zapier.com, example.com" value="' . esc_attr((string) get_option('mycrm_webhook_allowlist','')) . '"><small>Hosts the automation "Send webhook" step may call (https only, comma separated). Empty = webhooks are blocked.</small></label>';
    mycrms_wa_setup_fields($s);
    echo '<div class="full settings-section" data-setting-tab="whatsapp"><h3>Message texts and your number</h3><p class="muted">All texts and shortcodes are on one screen. Your WhatsApp number is with the contact details.</p>'
        . '<div class="btn-row"><a class="btn" href="' . esc_url(mycrms_url('messages')) . '">Edit messages</a><a class="btn btn-ghost" href="' . esc_url(mycrms_url('settings') . '#tab-website') . '">Edit contact details</a></div></div>';


    $wk_show = (string) get_transient('mycrms_wk_show_' . get_current_user_id());
    if ($wk_show !== '') { delete_transient('mycrms_wk_show_' . get_current_user_id()); }
    echo '<div class="full settings-section" id="settings-webhooks" data-setting-tab="webhooks"><h2>Lead Capture Webhook <span class="badge">Legacy</span></h2>';
    echo '<p><strong>For new connections use <a href="' . esc_url(mycrms_url('lead-sources')) . '">Lead Sources</a> or <a href="' . esc_url(mycrms_url('integrations')) . '">Integrations</a></strong>: each source gets its own URL and key.</p>'
        . '<p class="muted">This old address still works, so existing connections do not need a change:</p><pre>POST ' . esc_html(rest_url('mycrm/v1/leads/capture')) . "\n"
        . 'Header: X-CRM-Key: [masked below]' . "\n"
        . 'JSON: {"name":"Ramesh","phone":"9876543210","email":"","city":"Delhi","source":"meta","campaign":"","product_interest":"3 BHK","whatsapp_opt_in":true}</pre>'
        . '<label>Webhook Key' . mycrms_help('set.webhook_key') . '<span class="secret-field"><input id="webhook-key" type="password" readonly value="'
        . esc_attr($wk_show ?: str_repeat('•', 28) . substr((string) $s['webhook_key'], -4)) . '" autocomplete="off">'
        . ($wk_show ? '<button class="btn btn-ghost btn-small" type="button" data-secret-toggle="webhook-key">Reveal</button><button class="btn btn-ghost btn-small" type="button" data-copy-target="webhook-key">Copy</button>' : '')
        . '</span><small class="muted">' . ($wk_show ? 'Copy this key now. It is shown once.' : 'The key is hidden for safety. Press “Regenerate Webhook Key” to get a new one (shown once).') . '</small></label></div>';
    echo '<div class="full" data-setting-tab="callapp"><h2>Mobile App</h2>'
        . mycrms_apk_block()
        . '<p class="muted">Android companion app: logs calls and uploads recordings to the lead timeline. Step-by-step help is on the <a href="' . esc_url(mycrms_url('call-app')) . '">Mobile App</a> page and in the <a href="' . esc_url(mycrms_url('guide')) . '">Guide</a>.</p>'
        . '<label class="check"><input type="checkbox" name="lead_only" value="1"' . checked($s['lead_only'], '1', false) . '> Save only calls with CRM leads</label>'
        . '<p class="muted">When on, a phone call is saved only if the number matches a lead that staff member can access. Other numbers are sent to the CRM to be checked, then discarded. Calls ignored this way are not added later if the lead is created afterwards. Before turning this on, install the latest APK on every phone: older app versions stop syncing when a call is ignored.</p>'
        . '<label>Phone recording folder path<input name="recording_path" maxlength="200" value="' . esc_attr($s['recording_path']) . '" placeholder="/storage/emulated/0/Recordings/Call"><small>The folder on the phone where its dialer saves call recordings. The app watches this folder and uploads new files. Samsung: <code>/storage/emulated/0/Recordings/Call</code> · Xiaomi: <code>/storage/emulated/0/MIUI/sound_recorder/call_rec</code> · Google Dialer: <code>/storage/emulated/0/Recordings</code>.</small></label>'
        . '<label>Upload the APK to this server<input type="file" name="apk_file" accept=".apk,application/vnd.android.package-archive"><small>' . (mycrms_apk_info() ? 'Current file: <strong>' . esc_html(mycrms_apk_info()['size_h']) . '</strong>, uploaded ' . esc_html(mycrms_apk_info()['when']) . '. SHA-256 <code>' . esc_html(substr(mycrms_apk_info()['sha256'], 0, 16)) . '…</code> Uploading a new file replaces it.' : 'No APK uploaded yet.') . ' Max size: ' . esc_html(size_format(wp_max_upload_size())) . '. Logged-in CRM users download it from the Mobile App page.</small></label>'
        . (mycrms_apk_info() ? '<label class="check"><input type="checkbox" name="remove_apk" value="1"> Remove uploaded APK</label>' : '')
        . '<label>Or external APK link (HTTPS, used only if no file is uploaded)<input type="url" name="apk_url" value="' . esc_attr($s['apk_url']) . '" placeholder="https://…/mycrm-companion.apk"><small>Link to your signed companion APK (for example a GitHub Release asset). Shown as the Download button on the Call App page.</small></label></div>';
    echo '<div class="full" data-setting-tab="advanced"><h2>Updates Source</h2>'
        . '<p class="muted">GitHub releases are checked automatically (public repo needs no token). An update installs only if the ZIP matches its SHA-256 checksum, so each release needs its .sha256 file. Optional fallback when GitHub cannot be checked: an HTTPS release manifest signed with your RSA key. Keep the previous ZIP and a site backup for rollback.</p>'
        . '<label>GitHub Repository' . mycrms_help('set.github') . '<input name="github_repo" value="' . esc_attr($s['github_repo'] ?? 'DevlopersField/mycro') . '"></label>'
        . '<label>GitHub Token (optional — public repos need none)<input type="password" name="github_token" value="" placeholder="' . esc_attr(!empty($s['github_token']) ? 'Saved — leave blank to keep' : 'Fine-grained token, Contents read-only') . '" autocomplete="new-password"></label>'
        . '<label class="check"><input type="checkbox" name="clear_github_token" value="1"> Clear saved GitHub token</label>'
        . '<label>Release Manifest URL<input type="url" name="update_manifest_url" placeholder="https://example.com/mycrm/manifest.json" value="' . esc_attr($s['update_manifest_url'] ?? '') . '"></label>'
        . '<label>Update Public Key<textarea name="update_public_key" rows="5" placeholder="-----BEGIN PUBLIC KEY-----">' . esc_textarea($s['update_public_key'] ?? '') . '</textarea></label>'
        . '<p class="muted">Current version: ' . esc_html(MYCRMS_VERSION) . ' · Previous version: ' . esc_html((string) get_option('mycrms_previous_version','—')) . '</p></div>';
    echo '<div class="full danger-zone" data-setting-tab="advanced"><h2>Danger Zone' . mycrms_help('set.danger') . '</h2><p class="muted">Only enable this if CRM data should be permanently deleted on uninstall. It deletes nothing now; to empty the leads use <strong>Delete all leads</strong> below.</p>'; echo '<label class="check full"><input type="checkbox" name="delete_data_on_uninstall" value="1"' . checked($s['delete_data_on_uninstall'], '1', false) . '> Delete all CRM data when the plugin is uninstalled, including images uploaded through the CRM that are not used elsewhere on this site (leave off to retain data)</label>';
    echo '</div><div class="full form-actions sticky-save"><button class="btn" type="submit">Save Settings</button></div></form>';
    mycrms_danger_panel();

    echo '<div class="grid-2">';
    // Posted by the Test connection button in the WhatsApp setup steps (a form cannot sit inside the settings form).
    echo '<form id="mycrms-wa-test" style="display:none" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="mycrms_whatsapp_test">'; wp_nonce_field('mycrms_whatsapp_test');
    echo '</form>';
    echo '<form class="card" data-setting-tab="webhooks" method="post" action="' . esc_url(admin_url('admin-post.php')) . '"' . mycrms_confirm_attrs('Regenerate webhook key', 'Generate a new lead webhook key? The old key will stop working.', 'Regenerate') . '>';
    echo '<input type="hidden" name="action" value="mycrms_regen_webhook">'; wp_nonce_field('mycrms_regen_webhook');
    echo '<h2>Lead Webhook Key <span class="badge">Legacy</span></h2><p class="muted">Key of the old address above only. Lead Sources URLs have their own keys. Rotate it if it may have been exposed, then update every system that uses the old address.</p>';
    echo '<button class="btn btn-ghost" type="submit">Regenerate Webhook Key</button></form>';
    mycrms_regen_verify_form();
    echo '<form class="card" data-setting-tab="callapp" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'
        . '<input type="hidden" name="action" value="mycrms_apk_from_github">';
    wp_nonce_field('mycrms_apk_from_github');
    echo '<h2>Get the latest APK from GitHub</h2><p class="muted">Downloads the newest <code>mycrm-call-app.apk</code> from your GitHub Releases (repository set under Settings → Advanced) and stores it on this server. Your team then downloads it from the Mobile App page. Use this after every new app release.</p>'
        . '<button class="btn btn-ghost" type="submit">Fetch latest APK</button></form></div>';

    $audit = $wpdb->get_results('SELECT * FROM ' . mycrms_table('audit_logs') . ' ORDER BY id DESC LIMIT 20');
    $redis = !defined('MYCRM_REDIS_HOST') ? 'Off. To turn it on, add MYCRM_REDIS_HOST to wp-config.php.'
        : (mycrms_redis('GET', mycrms_cache_prefix() . 'gen') !== null || mycrms_redis('INCR', mycrms_cache_prefix() . 'gen') !== null
            ? 'Connected.' : 'Set up, but not reachable. The CRM works without it.');
    echo '<section class="card" data-setting-tab="advanced"><h2>Redis cache</h2><p class="muted">' . esc_html($redis) . '</p></section>';
    echo '<section class="card" data-setting-tab="advanced"><h2>Recent Audit Log</h2>';
    if (!$audit) { echo '<p class="muted">No audit events yet.</p>'; }
    foreach ($audit as $row) {
        $detail = mycrms_audit_detail($row);
        echo '<div class="list-row"><div><strong>' . esc_html(mycrms_audit_label((string) $row->action)) . '</strong>';
        echo '<small class="muted">' . esc_html(mycrms_dt($row->created_at)) . ' · ' . esc_html(mycrms_actor_name((int) $row->user_id))
            . ($detail !== '' ? ' · ' . esc_html($detail) : '') . '</small></div></div>';
    }
    echo '</section>';
}
/* ---------------- Handlers: leads ---------------- */
function mycrms_validate_stage(string $stage, string $reason, ?string $followup, ?string $visit): string {
    if (!isset(mycrms_stages()[$stage])) { return 'Invalid stage.'; }
    if (!mycrms_can_use_stage($stage)) { return 'Caller profile cannot use that stage.'; }
    $label = mycrms_stages()[$stage];
    if (mycrms_stage_requires($stage, 'reason') && ($reason === '' || !isset(mycrms_rejection_reasons()[$reason]))) {
        return 'A rejection reason is required when moving a lead to ' . $label . '.';
    }
    if (mycrms_stage_requires($stage, 'followup') && !$followup) { return 'A follow-up date is required for the ' . $label . ' stage.'; }
    if (mycrms_stage_requires($stage, 'visit') && !$visit) { return 'A site-visit date is required for the ' . $label . ' stage.'; }
    return '';
}
/** The posted date is the lead's saved one, left untouched, and it has already passed. */
function mycrms_is_stale_date(?string $posted, string $saved): bool {
    return $posted && substr($posted, 0, 16) === substr($saved, 0, 16) && strtotime($posted) < current_time('timestamp');
}
add_action('admin_post_mycrms_save_lead', function () {
    mycrms_check_nonce('mycrms_save_lead');
    global $wpdb;
    $id = (int) ($_POST['lead_id'] ?? 0);
    $existing = $id ? mycrms_get_lead($id) : null;
    if ($id && (!$existing || !mycrms_can_edit_lead($existing))) { wp_die('Cannot edit that lead.'); }
    $form_back = $id ? 'leads/' . $id . '/edit' : 'leads/new';
    $name = mycrms_request_text($_POST, 'name');
    $phone = mycrms_request_text($_POST, 'phone');
    $email_input = mycrms_request_email($_POST, 'email');
    $errors = mycrms_lead_field_errors();
    $budget_min = max(0, (float) ($_POST['budget_min'] ?? 0));
    $budget_max = max(0, (float) ($_POST['budget_max'] ?? 0));
    $dup = isset($errors['phone']) ? null : mycrms_find_duplicate($phone, $id);
    if ($dup) {
        $errors['phone'] = mycrms_can_access_lead($dup)
            ? ['message'=>'Duplicate phone number. This lead already exists: ' . $dup->name . ' (' . $dup->phone . ')',
                'url'=>mycrms_url('leads/' . $dup->id), 'link'=>'Open lead']
            : 'Duplicate phone number. This lead already exists in the CRM under another team or user.';
    }
    // A new or changed WhatsApp number must not be another lead's. The "Other number" may be shared (family).
    $wa_input = mycrms_request_text($_POST, 'whatsapp');
    if ($wa_input !== '' && !isset($errors['whatsapp']) && mycrms_phone_key($wa_input) !== mycrms_phone_key($phone)
        && (!$existing || mycrms_phone_key($wa_input) !== mycrms_phone_key((string) $existing->whatsapp))
        && ($wa_dup = mycrms_find_duplicate($wa_input, $id))) {
        $errors['whatsapp'] = mycrms_can_access_lead($wa_dup)
            ? ['message'=>'This WhatsApp number belongs to another lead: ' . $wa_dup->name . ' (' . $wa_dup->phone . ')',
                'url'=>mycrms_url('leads/' . $wa_dup->id), 'link'=>'Open lead']
            : 'This WhatsApp number belongs to a lead under another team or user.';
    }
    $stage = mycrms_request_key($_POST, 'stage', mycrms_entry_stage());
    $reason = mycrms_request_key($_POST, 'rejection_reason', '');
    $followup = mycrms_clean_dt(wp_unslash($_POST['next_followup_at'] ?? ''));
    $visit = mycrms_clean_dt(wp_unslash($_POST['site_visit_at'] ?? ''));
    // Callers may keep any current stage, but may only change to their own (New/Assigned only from those or theirs).
    $same_stage = $existing && $existing->stage === $stage;
    $fresh_keys = mycrms_fresh_stages();
    // A stage with an automatic follow-up fills the date, like the Stage button does.
    $auto_days = (int) (mycrms_stage($stage)['followup_days'] ?? 0);
    $stale = $existing && mycrms_is_stale_date($followup, (string) $existing->next_followup_at);
    if ($auto_days > 0 && (!$followup || $stale) && !$same_stage && !mycrms_is_closed_stage($stage)) { $followup = wp_date('Y-m-d 10:00:00', time() + $auto_days * DAY_IN_SECONDS); }
    if (mycrms_is_caller() && !$same_stage) {
        $allowed = mycrms_caller_stages();
        if (!$existing || in_array($existing->stage, array_merge($fresh_keys, $allowed), true)) { $allowed = array_merge($fresh_keys, $allowed); }
        if (!in_array($stage, $allowed, true) && !(str_starts_with($stage, 'st_') && mycrms_can_use_stage($stage))) { $errors['stage'] = 'Caller profile cannot use that stage.'; }
    }
    $err = mycrms_validate_stage($stage, $reason, $followup, $visit);
    if ($same_stage && !mycrms_can_use_stage($stage)) { // unchanged stage outside a caller's list: keep only the date rule
        $err = mycrms_stage_requires($stage, 'visit') && !$visit ? 'A site-visit date is required for the ' . (mycrms_stages()[$stage] ?? $stage) . ' stage.' : '';
    }
    // A Follow-Up lead whose reminder was marked done has no date; it must stay editable.
    $done_followup = $same_stage && mycrms_stage_requires($stage, 'followup') && !$existing->next_followup_at;
    if ($err && !$done_followup && !isset($errors['stage']) && !(mycrms_is_caller() && in_array($stage, $fresh_keys, true))) {
        $field = 'stage';
        foreach (['rejection reason'=>'rejection_reason','follow-up date is'=>'next_followup_at','site-visit date is'=>'site_visit_at'] as $needle=>$key) {
            if (str_contains($err, $needle)) { $field = $key; break; }
        }
        $errors[$field] = $err;
    }
    // Same rules as mycrms_apply_stage(), reported as field errors so typed values are kept.
    if (!isset($errors['stage']) && $stage === 'site_visit_done' && (!$existing || $existing->stage !== 'site_visit_done')) {
        if (!$existing || $existing->stage !== 'site_visit_scheduled') {
            $errors['stage'] = 'Schedule the site visit first, then mark it done.';
        } elseif (mycrms_is_future($visit ?: $existing->site_visit_at)) {
            $errors['stage'] = 'A future site visit cannot be marked done.';
        }
    }
    $level = mycrms_level();
    if (mycrms_stage_requires($stage, 'deal') && !$same_stage && $level !== 5 && !mycrms_is_caller()
        && !isset($errors['deal_value']) && (float) mycrms_request_text($_POST, 'deal_value') <= 0) {
        $errors['deal_value'] = 'Enter the booked deal value (₹) to mark this lead ' . ($stage === 'booked' ? 'Booked' : mycrms_stages()[$stage]) . '.';
    }
    if ($level === 5 && !$existing) {
        // Channel Partner submissions always enter as New and are assigned by the sales team.
        $stage = mycrms_entry_stage(); $reason = ''; $followup = null; $visit = null;
    }
    // Same past-date rule as mycrms_apply_stage(), only for new or changed values: an old date already saved may stay.
    foreach (['next_followup_at'=>[$followup, 300, 'Follow-up must be in the future. Pick a new date and time.'],
        'site_visit_at'=>[$visit, 3600, 'Site visit date must be in the future. Pick a new date and time.']] as $field=>[$value, $grace, $message]) {
        if (!$value || isset($errors[$field]) || substr($value, 0, 16) === substr((string) ($existing->$field ?? ''), 0, 16)) { continue; }
        if (strtotime($value) < current_time('timestamp') - $grace) { $errors[$field] = $message; }
    }
    // Moving into "Site visit scheduled" needs a coming date, even when the form posts back the lead's old one.
    if (!$same_stage && $stage === 'site_visit_scheduled' && $visit && !isset($errors['site_visit_at']) && strtotime($visit) < current_time('timestamp') - 3600) {
        $errors['site_visit_at'] = 'Site visit date must be in the future. Pick a new date and time.';
    }
    $assigned = $existing ? (int) $existing->assigned_to : 0;
    if ($level <= 3 && isset($_POST['assigned_to'])) {
        $assigned = (int) $_POST['assigned_to'];
        $unchanged = $existing && $assigned === (int) $existing->assigned_to; // may be deactivated or in another team
        if ($assigned > 0 && !$unchanged && !mycrms_is_assignable($assigned)) {
            $errors['assigned_to'] = 'Select an active user from your permitted team.';
        }
    }
    if ($errors) { mycrms_fail_form($form_back, $errors); }
    if ($level === 4 && !$existing) { $assigned = get_current_user_id(); }
    if ($level === 5) { $assigned = 0; }
    if ($stage === 'new' && $assigned > 0) { $stage = 'assigned'; }
    $team_id = $assigned ? mycrms_team_id($assigned) : ($existing ? (int) $existing->team_id : mycrms_team_id());
    // An unchanged assignee the editor cannot assign (moved team, deactivated) must not move the lead's team.
    if ($existing && $assigned > 0 && $assigned === (int) $existing->assigned_to && !mycrms_is_assignable($assigned)) { $team_id = (int) $existing->team_id; }
    $data = [
        'name'=>$name,'phone'=>$phone,
        'whatsapp'=>mycrms_request_text($_POST, 'whatsapp'), // blank = senders fall back to the phone; never copied for the user
        'email'=>$email_input,
        'city'=>mycrms_request_text($_POST, 'city'),
        'company'=>mycrms_request_text($_POST, 'company'),
        'source'=>$level === 5 && !$existing ? 'channel_partner' : (isset(mycrms_sources()[mycrms_request_key($_POST, 'source', '')]) ? mycrms_request_key($_POST, 'source') : 'manual'),
        'campaign'=>mycrms_request_text($_POST, 'campaign'),
        'product_interest'=>mycrms_request_text($_POST, 'product_interest'),
        'stage'=>$stage,'rejection_reason'=>in_array($stage, mycrms_rejected_stages(), true) ? $reason : '',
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
    $data += mycrms_phone_keys((string) $data['phone'], (string) $data['whatsapp']);
    // Only the lead form sends these fields: other savers must not blank them.
    if (isset($_POST['preferred_language'])) { $data['preferred_language'] = mycrms_language_key(mycrms_request_text($_POST, 'preferred_language')); }
    if (isset($_POST['alt_phone'])) {
        $data['alt_phone'] = mycrms_request_text($_POST, 'alt_phone');
        if (get_option('mycrms_phone_cols')) { $data['alt_key'] = mycrms_phone_key($data['alt_phone']); }
    }
    // Consent source and time record when consent was given: an edit that leaves the status alone keeps them.
    if ($existing && $data['whatsapp_consent_status'] === mycrms_consent_status($existing)) {
        unset($data['whatsapp_consent_source'], $data['whatsapp_consent_at']);
    }
    if ($level === 5 && $existing) { // a partner editing a lead cannot change consent or source
        foreach (['whatsapp_consent_status','whatsapp_opt_in','whatsapp_consent_source','whatsapp_consent_at','source'] as $keep) { $data[$keep] = $existing->$keep; }
    }
    $won = mycrms_is_won_stage($stage); $was_won = $existing && mycrms_is_won_stage((string) $existing->stage);
    if ($won && !$was_won) { $data['booked_at'] = mycrms_now(); }
    if (!$won && $was_won) { $data['booked_at'] = null; }
    if ($stage === 'site_visit_done' && (!$existing || $existing->stage !== 'site_visit_done')) {
        $data['site_visit_done_at'] = mycrms_now(); $data['site_visit_done_by'] = (int) $assigned ?: get_current_user_id(); // same credit as the stage button
    }
    if ($existing) {
        $result = $wpdb->update(mycrms_table('leads'), $data, ['id'=>$id]);
        if ($result === false) {
            mycrms_notice_redirect('leads/' . $id,
                mycrms_db_error('lead update') ?: 'Lead could not be saved.',true);
        }
        if ($existing->stage !== $stage && mycrms_is_closed_stage($stage)) {
            $wpdb->query($wpdb->prepare('UPDATE ' . mycrms_table('followups') . " SET status='cancelled' WHERE lead_id=%d AND status='pending'", $id));
            $wpdb->update(mycrms_table('leads'), ['next_followup_at'=>null], ['id'=>$id]);
        }
        if ($existing->stage !== $stage) {
            mycrms_log_activity($id, 'stage', 'Stage changed: ' . (mycrms_stages()[$existing->stage] ?? $existing->stage) . ' → ' . mycrms_stages()[$stage],
                in_array($stage, mycrms_rejected_stages(), true) ? 'Reason: ' . (mycrms_rejection_reasons()[$reason] ?? $reason) : '');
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
        $me = get_current_user_id(); $line = $data['name'] . ' (' . $data['phone'] . ')';
        if ($assigned > 0 && $assigned !== $me) { mycrms_notify_assigned($assigned, $id); }
        else { mycrms_notify_user($me, 'New lead added', $line, $id); } // bell only: no email about your own action
        $boss = mycrms_intake_owner();
        if ($boss > 0 && $boss !== $me && $boss !== $assigned) { mycrms_notify_user($boss, 'New lead added by ' . mycrms_user_name($me), $line, $id); }
        do_action('mycrms_event','lead_created',$id,['event_key'=>'lead_created_' . $id]);
        if ($assigned > 0) { do_action('mycrms_event','lead_assigned',$id,['event_key'=>'assigned_' . $id . '_' . $assigned]); }
    }
    // Follow-up rows follow the form: a changed or cleared date replaces the old reminder; an unchanged one adds nothing.
    $fu_changed = substr((string) $followup, 0, 16) !== substr((string) ($existing->next_followup_at ?? ''), 0, 16);
    if (!mycrms_is_closed_stage($stage)) {
        if ($existing && $fu_changed) {
            if ($followup) { mycrms_cancel_replaced_followups($id, $followup); }
            else {
                $wpdb->query($wpdb->prepare('UPDATE ' . mycrms_table('followups') . " SET status='cancelled' WHERE lead_id=%d AND status='pending' AND title NOT LIKE %s", $id, 'Site visit%'));
            }
        }
        $has_pending = (bool) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . mycrms_table('followups')
            . " WHERE lead_id=%d AND status='pending' AND title NOT LIKE %s LIMIT 1", $id, 'Site visit%'));
        if ($followup && ($fu_changed || !$has_pending)) { mycrms_create_followup($id, $assigned ?: get_current_user_id(), $followup); }
    }
    mycrms_sync_next_followup($id);
    if ($stage !== 'site_visit_scheduled') { mycrms_cancel_old_visit_reminders($id, ''); } // no stale visit reminders after an edit
    if ($visit && $stage === 'site_visit_scheduled' && $assigned > 0) {
        mycrms_cancel_old_visit_reminders($id, $visit);
        mycrms_create_followup($id, $assigned, $visit, 'Site visit — ' . $name);
    }
    // A stage or visit change made on this form starts and stops automations like the Stage button does.
    if ($existing && $existing->stage !== $stage) {
        do_action('mycrms_event','stage_changed',$id,['old_stage'=>$existing->stage,'stage'=>$stage,'rejection_reason'=>$reason,
            'event_key'=>'stage_' . $id . '_' . $stage . '_' . current_time('Y-m-d-H-i-s')]);
    }
    if ($stage === 'site_visit_scheduled' && $visit && (!$existing || $existing->stage !== $stage
        || substr((string) $visit, 0, 16) !== substr((string) $existing->site_visit_at, 0, 16))) {
        do_action('mycrms_event','site_visit_scheduled',$id,['event_key'=>'visit_sched_' . $id . '_' . strtotime($visit)]);
    }
    if ($existing && $stage === 'site_visit_done' && $existing->stage !== $stage) {
        do_action('mycrms_event','site_visit_done',$id,['event_key'=>'visit_done_' . $id . '_' . current_time('Y-m-d')]);
    }
    mycrms_notice_redirect('leads/' . $id, $existing ? 'Lead saved.' : 'Lead added.');
});
add_action('admin_post_mycrms_delete_lead', function () {
    mycrms_check_nonce('mycrms_delete_lead');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager can delete leads.'); }
    $gone = mycrms_get_lead((int) ($_POST['lead_id'] ?? 0));
    if (!$gone) { mycrms_notice_redirect('leads', 'Lead not found.', true); }
    $test = mycrms_intake_is_qa($gone);
    if (!mycrms_delete_lead_record($gone)) { mycrms_notice_redirect('leads/' . (int) $gone->id, 'The lead could not be deleted. Nothing was removed.', true); }
    mycrms_notice_redirect('leads', $test ? 'Test lead deleted for good.' : 'Lead moved to the Bin. You can restore it for 30 days.');
});
/** Moves a lead and its history to the Bin (inc/bin.php); $forever skips the Bin, for test leads. The caller checks permission. */
function mycrms_delete_lead_record($gone, bool $forever = false): bool {
    global $wpdb;
    $test = mycrms_intake_is_qa($gone); // test leads never stay in the Bin, whichever delete button was used
    if (!mycrms_bin_move($gone)) { return false; }
    if ($forever || $test) { mycrms_bin_erase((int) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . mycrms_table('bin') . ' WHERE lead_id=%d', (int) $gone->id))); }
    if ($test) { $list = mycrms_intake_qa_list(); unset($list[(int) $gone->id]); update_option('mycrm_intake_qa', $list, false); }
    return true;
}
function mycrms_apply_stage($lead, string $stage, string $reason, ?string $followup, ?string $visit, float $deal = -1): string {
    global $wpdb;
    $terminal = mycrms_is_closed_stage($stage);
    $won = mycrms_is_won_stage($stage); $was_won = mycrms_is_won_stage((string) $lead->stage);
    $days = (int) (mycrms_stage($stage)['followup_days'] ?? 0);
    if ($days > 0 && !$followup && !$terminal) { $followup = wp_date('Y-m-d 10:00:00', time() + $days * DAY_IN_SECONDS); }
    $fresh = mycrms_stage_requires($stage, 'followup');
    if (!$fresh) { $followup = $followup ?: $lead->next_followup_at; } // a stage that asks for a date must get a fresh one
    if ($terminal) { $followup = null; }
    $new_visit = $visit;
    $visit = $visit ?: $lead->site_visit_at;
    if ($stage === $lead->stage) {
        if ($stage === 'site_visit_scheduled' && $new_visit && substr($new_visit, 0, 16) !== substr((string) $lead->site_visit_at, 0, 16)) {
            return mycrms_reschedule_visit($lead, $new_visit);
        }
        return 'Lead is already in that stage.';
    }
    $err = mycrms_validate_stage($stage, $reason, $followup, $visit);
    if ($err) { return $err; }
    if ($fresh && $followup && strtotime((string) $followup) < current_time('timestamp') - 300) {
        return 'Follow-up must be in the future. Pick a new date and time.';
    }
    if ($stage === 'site_visit_scheduled' && strtotime((string) $visit) < current_time('timestamp') - 3600) {
        return 'Site visit date must be in the future. Pick a new date and time.';
    }
    if ($stage === 'site_visit_done' && $lead->stage !== 'site_visit_scheduled') {
        return 'Schedule the site visit first, then mark it done.';
    }
    if ($stage === 'site_visit_done' && mycrms_is_future($visit)) {
        return 'This visit is still in the future. Mark it done after the visit time, or reschedule it first.';
    }
    if (mycrms_stage_requires($stage, 'deal') && !mycrms_is_caller() && ($deal >= 0 ? $deal : (float) $lead->deal_value) <= 0) {
        return 'Enter the booked deal value (₹) to mark this lead ' . mycrms_stages()[$stage] . '.';
    }
    $data = ['stage'=>$stage,'rejection_reason'=>in_array($stage, mycrms_rejected_stages(), true) ? $reason : '',
        'next_followup_at'=>$followup,'site_visit_at'=>$visit,'updated_at'=>mycrms_now()];
    if ($deal >= 0 && !mycrms_is_caller()) { $data['deal_value'] = max(0, $deal); }
    if ($won && !$was_won) { $data['booked_at'] = mycrms_now(); }
    if (!$won && $was_won) { $data['booked_at'] = null; }
    if ($stage === 'site_visit_done' && $lead->stage !== 'site_visit_done') {
        $data['site_visit_done_at'] = mycrms_now(); $data['site_visit_done_by'] = (int) $lead->assigned_to ?: get_current_user_id();
    }
    $wpdb->query('START TRANSACTION');
    $result = $wpdb->update(mycrms_table('leads'), $data, ['id'=>$lead->id,'stage'=>$lead->stage]);
    if ($result === 0) { $wpdb->query('ROLLBACK'); return 'The stage was already changed. Refresh the page.'; } // double submit
    $verified_stage =$result === false ? '' : (string) $wpdb->get_var($wpdb->prepare(
        'SELECT stage FROM ' . mycrms_table('leads') . ' WHERE id=%d',$lead->id));
    if ($result === false || $verified_stage !== $stage) {
        $error = mycrms_db_error('stage update');
        $wpdb->query('ROLLBACK');
        return $error ?: 'Stage update could not be verified. No change was saved.';
    }
    mycrms_log_activity((int) $lead->id, 'stage',
        'Stage changed: ' . (mycrms_stages()[$lead->stage] ?? $lead->stage) . ' → ' . mycrms_stages()[$stage],
        $reason !== '' && in_array($stage, mycrms_rejected_stages(), true) ? 'Reason: ' . (mycrms_rejection_reasons()[$reason] ?? $reason) : '');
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
    // site_visit_done already cancelled every visit reminder above (and '' is not a valid DATETIME to compare).
    if ($stage === 'site_visit_scheduled') {
        $wpdb->query($wpdb->prepare('UPDATE ' . mycrms_table('followups') . " SET status='cancelled' WHERE lead_id=%d AND status='pending' AND title LIKE %s AND due_at<>%s",
            (int) $lead->id, 'Site visit%', (string) $visit));
    }
    if ($fresh && $followup) {
        $wpdb->query($wpdb->prepare('UPDATE ' . mycrms_table('followups') . " SET status='cancelled' WHERE lead_id=%d AND status='pending' AND title NOT LIKE %s AND due_at<>%s",
            (int) $lead->id, 'Site visit%', (string) $followup));
        mycrms_create_followup((int) $lead->id, $owner, $followup);
    }
    if ($stage === 'site_visit_scheduled' && $visit) { mycrms_create_followup((int) $lead->id, $owner, $visit, 'Site visit — ' . $lead->name); }
    // A new date given with any other open stage (form or automation) needs its own reminder row too.
    if (!$terminal && !$fresh && $followup && substr($followup, 0, 16) !== substr((string) $lead->next_followup_at, 0, 16)) {
        mycrms_cancel_replaced_followups((int) $lead->id, $followup);
        mycrms_create_followup((int) $lead->id, $owner, $followup);
    }
    // No owner (cron, unassigned lead) means no row could be created: keep the date just saved.
    if ($terminal || $owner > 0) { mycrms_sync_next_followup((int) $lead->id); }
    return '';
}
/** Change Stage form with the stage left as it is: saves a new follow-up date or deal value. Null = nothing to save. No automations. */
function mycrms_same_stage_edit($lead, ?string $followup, float $deal, string $reason = ''): ?string {
    global $wpdb;
    $new_date = $followup && !mycrms_is_closed_stage((string) $lead->stage)
        && substr($followup, 0, 16) !== substr((string) $lead->next_followup_at, 0, 16);
    $new_deal = $deal >= 0 && !mycrms_is_caller() && abs($deal - (float) $lead->deal_value) > 0.001;
    $new_reason = in_array($lead->stage, mycrms_rejected_stages(), true) && isset(mycrms_rejection_reasons()[$reason]) && $reason !== (string) $lead->rejection_reason;
    if (!$new_date && !$new_deal && !$new_reason) { return null; }
    if ($new_date && strtotime($followup) < current_time('timestamp') - 300) { return 'Follow-up must be in the future. Pick a new date and time.'; }
    if ($new_deal && $deal <= 0 && mycrms_stage_requires((string) $lead->stage, 'deal')) { return 'Enter the booked deal value (₹) for a ' . ($lead->stage === 'booked' ? 'Booked' : mycrms_stages()[$lead->stage]) . ' lead.'; }
    $data = ['updated_at'=>mycrms_now()];
    if ($new_date) { $data['next_followup_at'] = $followup; }
    if ($new_deal) { $data['deal_value'] = $deal; }
    if ($new_reason) { $data['rejection_reason'] = $reason; }
    if ($wpdb->update(mycrms_table('leads'), $data, ['id'=>$lead->id]) === false) {
        return mycrms_db_error('lead update') ?: 'Update failed. No change was saved.';
    }
    if ($new_date) {
        $owner = (int) $lead->assigned_to ?: get_current_user_id();
        if ($owner > 0) {
            // The date being replaced may belong to a row with another title.
            if ($lead->next_followup_at) {
                $wpdb->query($wpdb->prepare('UPDATE ' . mycrms_table('followups') . " SET status='cancelled' WHERE lead_id=%d AND status='pending' AND title NOT LIKE %s AND due_at=%s",
                    (int) $lead->id, 'Site visit%', (string) $lead->next_followup_at));
            }
            mycrms_cancel_replaced_followups((int) $lead->id, $followup);
            mycrms_create_followup((int) $lead->id, $owner, $followup);
        }
        mycrms_log_activity((int) $lead->id, 'followup', 'Follow-up date changed', $followup);
    }
    if ($new_deal) { mycrms_log_activity((int) $lead->id, 'stage', 'Deal value changed'); }
    if ($new_reason) { mycrms_log_activity((int) $lead->id, 'stage', 'Rejection reason changed', 'Reason: ' . mycrms_rejection_reasons()[$reason]); }
    mycrms_audit('lead_updated', 'lead', (int) $lead->id, 'follow-up date / deal value / rejection reason');
    return '';
}
function mycrms_pending_followup_ids(int $lead_id): array {
    global $wpdb;
    return array_map('intval', (array) $wpdb->get_col($wpdb->prepare('SELECT id FROM ' . mycrms_table('followups') . " WHERE lead_id=%d AND status='pending'", $lead_id)));
}
function mycrms_undo_key(int $lead_id): string { return 'mycrms_undo_' . get_current_user_id() . '_' . $lead_id; }
/** Pipeline Undo: puts back what the move changed, so date, reason and visit rules do not block it. */
function mycrms_undo_stage($lead, string $stage): string {
    global $wpdb;
    $snap = get_transient(mycrms_undo_key((int) $lead->id));
    if (!is_array($snap) || $snap['from']['stage'] !== $stage || $snap['to'] !== $lead->stage) { return 'Undo is no longer available. Open the lead to change the stage.'; }
    // No caller stage check: the snapshot is this user's own move. A later edit must not be overwritten.
    foreach ($snap['after'] ?? [] as $col => $value) {
        if ((string) $lead->$col !== (string) $value) { return 'Undo is no longer available. The lead was edited after the move.'; }
    }
    $data = $snap['from'] + ['updated_at'=>mycrms_now()];
    if (!$wpdb->update(mycrms_table('leads'), $data, ['id'=>$lead->id,'stage'=>$lead->stage])) { return 'The stage was already changed. Refresh the page.'; }
    foreach (['pending'=>$snap['cancelled'],'cancelled'=>$snap['created']] as $status=>$ids) {
        foreach ($ids as $fid) { $wpdb->update(mycrms_table('followups'), ['status'=>$status], ['id'=>$fid,'lead_id'=>$lead->id]); }
    }
    delete_transient(mycrms_undo_key((int) $lead->id));
    mycrms_log_activity((int) $lead->id, 'stage', 'Stage change undone: back to ' . (mycrms_stages()[$stage] ?? $stage));
    mycrms_audit('lead_stage_undone', 'lead', (int) $lead->id, $lead->stage . ' -> ' . $stage);
    // These stages have their own messages; an undo must not send them again.
    if (!in_array($stage, array_merge(['follow_up','site_visit_scheduled','site_visit_done'], mycrms_rejected_stages()), true)) {
        do_action('mycrms_event','stage_changed',(int) $lead->id,
            ['old_stage'=>$lead->stage,'stage'=>$stage,'rejection_reason'=>'',
             'event_key'=>'stage_' . $lead->id . '_' . $stage . '_' . current_time('Y-m-d-H-i-s')]);
    }
    return '';
}
add_action('admin_post_mycrms_stage_change', function () {
    mycrms_check_nonce('mycrms_stage_change');
    $lead = mycrms_get_lead((int) ($_POST['lead_id'] ?? 0));
    if (!$lead || !mycrms_can_edit_lead($lead)) { wp_die('Cannot edit that lead.'); }
    $stage = mycrms_request_key($_POST, 'stage', '');
    $followup = mycrms_clean_dt(wp_unslash($_POST['next_followup_at'] ?? ''));
    $visit = mycrms_clean_dt(wp_unslash($_POST['site_visit_at'] ?? ''));
    // The form posts the old date back. An overdue one must not stop a new stage's automatic follow-up.
    if ($stage !== $lead->stage && (int) (mycrms_stage($stage)['followup_days'] ?? 0) > 0 && mycrms_is_stale_date($followup, (string) $lead->next_followup_at)) { $followup = null; }
    $deal = isset($_POST['deal_value']) ? (float) $_POST['deal_value'] : -1;
    $negative = (float) ($_POST['deal_value'] ?? 0) < 0;
    $visit_moved = $stage === 'site_visit_scheduled' && $visit && substr($visit, 0, 16) !== substr((string) $lead->site_visit_at, 0, 16);
    // Checked before the same-stage save, so a bad visit date does not leave half the form saved.
    $bad_visit = $visit_moved && $stage === $lead->stage && strtotime($visit) < current_time('timestamp') - 3600;
    $edit = !$negative && !$bad_visit && $stage === $lead->stage
        ? mycrms_same_stage_edit($lead, $followup, $deal, mycrms_request_key($_POST, 'rejection_reason', '')) : null;
    if ($negative) {
        $err = 'Deal value must be zero or more.';
    } elseif ($bad_visit) {
        $err = 'Site visit date must be in the future. Pick a new date and time.';
    } elseif ($edit === null || ($edit === '' && $visit_moved)) {
        $err = mycrms_apply_stage($lead, $stage, mycrms_request_key($_POST, 'rejection_reason', ''), $followup, $visit, $deal);
    } else {
        $err = $edit;
    }
    if ($err) {
        $field = 'stage';
        foreach (['rejection reason'=>'rejection_reason','follow-up'=>'next_followup_at','deal value'=>'deal_value','site visit date'=>'site_visit_at','site-visit date'=>'site_visit_at'] as $needle=>$name) {
            if (stripos($err, $needle) !== false) { $field = $name; break; }
        }
        mycrms_fail_form('leads/' . $lead->id, [$field=>$err]);
    }
    mycrms_notice_redirect('leads/' . $lead->id, $edit === '' && !$visit_moved ? 'Lead updated.' : 'Stage updated to ' . mycrms_stages()[$stage] . '.');
});
add_action('wp_ajax_mycrms_stage_change', function () {
    if (!isset($_POST['_wpnonce']) || !wp_verify_nonce(mycrms_request_text($_POST, '_wpnonce'), 'mycrms_stage_ajax') || !mycrms_can_use()) {
        wp_send_json_error(['message'=>'Security check failed.'], 403);
    }
    $lead = mycrms_get_lead((int) ($_POST['lead_id'] ?? 0));
    if (!$lead || !mycrms_can_edit_lead($lead)) { wp_send_json_error(['message'=>'Cannot edit that lead.'], 403); }
    if (!empty($_POST['undo'])) {
        $err = mycrms_undo_stage($lead, mycrms_request_key($_POST, 'stage', ''));
        if ($err) { wp_send_json_error(['message'=>$err], 422); }
        wp_send_json_success(['message'=>'Stage change undone.','lead_id'=>(int) $lead->id,'card'=>mycrms_card_state((int) $lead->id)]);
    }
    $before = mycrms_pending_followup_ids((int) $lead->id);
    $err = (float) ($_POST['deal_value'] ?? 0) < 0 ? 'Deal value must be zero or more.' : mycrms_apply_stage($lead, mycrms_request_key($_POST, 'stage', ''), mycrms_request_key($_POST, 'rejection_reason', ''),
        mycrms_clean_dt(wp_unslash($_POST['next_followup_at'] ?? '')),
        mycrms_clean_dt(wp_unslash($_POST['site_visit_at'] ?? '')),
        isset($_POST['deal_value']) ? (float) $_POST['deal_value'] : -1);
    if ($err) { wp_send_json_error(['message'=>$err], 422); }
    $after = mycrms_pending_followup_ids((int) $lead->id);
    $from = [];
    foreach (['stage','rejection_reason','next_followup_at','site_visit_at','deal_value','booked_at','site_visit_done_at','site_visit_done_by'] as $col) { $from[$col] = $lead->$col; }
    $moved = mycrms_get_lead((int) $lead->id);
    $after_cols = [];
    foreach (['rejection_reason','next_followup_at','site_visit_at','deal_value'] as $col) { $after_cols[$col] = $moved->$col; }
    set_transient(mycrms_undo_key((int) $lead->id), ['from'=>$from,'after'=>$after_cols,'to'=>mycrms_request_key($_POST, 'stage', ''),
        'cancelled'=>array_values(array_diff($before, $after)),'created'=>array_values(array_diff($after, $before))], 10 * MINUTE_IN_SECONDS);
    wp_send_json_success(['message'=>'Stage updated.','previous_stage'=>$lead->stage,'lead_id'=>(int)$lead->id,
        'card'=>mycrms_card_state((int) $lead->id)]);
});
/** Fresh card state, so the moved Pipeline card does not need a reload. */
function mycrms_card_state(int $lead_id): array {
    $now_lead = mycrms_get_lead($lead_id);
    // Same rule as the board: the earlier of the follow-up and a still-scheduled visit, none once closed.
    $dates = array_filter([(string) $now_lead->next_followup_at, $now_lead->stage === 'site_visit_scheduled' ? (string) $now_lead->site_visit_at : '']);
    $next = $dates && !mycrms_is_closed_stage((string) $now_lead->stage) ? min($dates) : '';
    $moves = [];
    foreach (mycrms_pipeline_stages(mycrms_stage_pipeline((string) $now_lead->stage)) as $key => $label) {
        if ($key === $now_lead->stage || (mycrms_is_caller() && !mycrms_can_use_stage($key))) { continue; }
        $moves[] = [$key, $label];
    }
    $overdue = $next !== '' && strtotime($next) < current_time('timestamp');
    return ['next'=>$next ? mycrms_dt($next) . ($overdue ? ' (overdue)' : '') : '','moves'=>$moves,
        'overdue'=>$overdue,'temp'=>mycrms_temp_badge($now_lead, true)];
}
add_action('admin_post_mycrms_bulk_assign', function () {
    mycrms_check_nonce('mycrms_bulk_assign');
    mycrms_do_bulk_assign();
});
/** Also called by the leads-list bulk bar (inc/speed.php), which checks its own nonce. */
function mycrms_do_bulk_assign(): void {
    if (mycrms_level() > 3) { wp_die('Bulk assign is for Owner/Manager/Team Leader.'); }
    global $wpdb;
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['lead_ids'] ?? [])))));
    $assign_to = (int) ($_POST['assign_to'] ?? 0);
    if (!$ids || !$assign_to) { mycrms_notice_redirect('leads', 'Select at least one lead and choose a user.', true); }
    $allowed = array_map(fn($u) => $u->ID, mycrms_assignable_users());
    if (!in_array($assign_to, $allowed, true)) { mycrms_notice_redirect('leads', 'This user is not in your team.', true); }
    $done = 0; $same = 0; $last = 0;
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
        $done++; $last = $id;
    }
    if (!$done && !$same) { mycrms_back('leads', 'Nothing was assigned. These leads were deleted, or you cannot edit them.', true); }
    if ($done > 0) { mycrms_notify_assigned($assign_to, $done === 1 ? $last : 0, $done); }
    mycrms_audit('leads_bulk_assigned', 'user', $assign_to, $done . ' leads');
    mycrms_back('leads', mycrms_plural($done, 'lead') . ' assigned to ' . mycrms_user_name($assign_to) . '.' . ($same ? ' ' . mycrms_plural($same, 'lead') . ' already belonged to them.' : ''));
}
add_action('admin_post_mycrms_add_call', function () {
    mycrms_check_nonce('mycrms_add_call');
    global $wpdb;
    $lead = mycrms_get_lead((int) ($_POST['lead_id'] ?? 0));
    if (!$lead || !mycrms_can_edit_lead($lead)) { wp_die('Cannot edit that lead.'); }
    $disposition = mycrms_request_key($_POST, 'disposition', 'connected');
    if (!isset(mycrms_dispositions()[$disposition])) { $disposition = 'connected'; }
    $recording_url = esc_url_raw(wp_unslash($_POST['recording_url'] ?? ''), ['http','https']);
    if (!empty($_POST['recording_url']) && $recording_url === '') {
        mycrms_fail_form('leads/' . $lead->id, ['recording_url'=>'Enter a valid http/https recording URL.']);
    }
    if (!empty($_FILES['recording']['name'])) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        $file = $_FILES['recording'];
        if (!empty($file['error']) || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            mycrms_fail_form('leads/' . $lead->id, ['recording'=>'Recording upload failed. Please try again.']);
        }
        if ((int) ($file['size'] ?? 0) > mycrms_max_upload()) {
            mycrms_fail_form('leads/' . $lead->id, ['recording'=>'Recording must be ' . size_format(mycrms_max_upload()) . ' or smaller.']);
        }
        if ($bad = mycrms_recording_type_error($file)) {
            mycrms_fail_form('leads/' . $lead->id, ['recording'=>$bad->get_error_message()]);
        }
        $rec_file = $file; // stored privately after the call row exists
    }
    $notes = mycrms_request_textarea($_POST, 'notes');
    $direction = mycrms_request_key($_POST, 'direction', 'outgoing') === 'incoming' ? 'incoming' : 'outgoing';
    $duration = max(0, min(86400, (int) round((float) ($_POST['duration_minutes'] ?? 0) * 60)));
    $posted_fu = (string) mycrms_clean_dt(wp_unslash($_POST['next_followup_at'] ?? ''));
    if ($posted_fu !== '' && strtotime($posted_fu) < current_time('timestamp') - 300) { // same rule as a stage change
        mycrms_fail_form('leads/' . $lead->id, ['next_followup_at'=>'Follow-up must be in the future. Pick a new date and time.']);
    }
    // Double-submit guard: the same entry by the same user within a minute is one call. The lock serialises two taps.
    $lock = 'mycrms_call_' . (int) $lead->id . '_' . get_current_user_id();
    $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,10)', $lock));
    // Same lock as the phone app's call-events, so a manual log and a sync cannot both insert.
    $dev_lock = 'mycrms_devcall_' . get_current_user_id();
    $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,10)', $dev_lock));
    $lead = mycrms_get_lead((int) $lead->id); // re-read: the first submit may have just changed it
    // A closed lead gets no reminder: it would never show on the Follow-Ups page.
    $fu_dropped = $posted_fu !== '' && mycrms_is_closed_stage((string) $lead->stage);
    if ($fu_dropped) { $posted_fu = ''; }
    // A follow-up date not saved yet means this is a new entry. Checked on the rows: an earlier task may be the lead's "next" date.
    if (empty($rec_file) && $recording_url === ''
        && ($posted_fu === '' || $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . mycrms_table('followups')
            . " WHERE lead_id=%d AND status='pending' AND due_at=%s LIMIT 1", $lead->id, $posted_fu)))
        && $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . mycrms_table('calls')
            // A row merged with a phone-synced call keeps the phone's direction and duration.
            . " WHERE lead_id=%d AND user_id=%d AND provider='manual' AND disposition=%s AND notes=%s AND created_at>=%s AND (device_id>0 OR (direction=%s AND duration_seconds=%d)) LIMIT 1",
            $lead->id, get_current_user_id(), $disposition, $notes, date('Y-m-d H:i:s', current_time('timestamp') - 60), $direction, $duration))) {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $dev_lock));
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        mycrms_notice_redirect('leads/' . $lead->id, 'This call was already saved.');
    }
    // The phone may already have synced this call (ended in the last 30 minutes): update that row, do not add a second one.
    $talk = in_array($disposition, ['rnr','busy','switched_off'], true) ? ' AND duration_seconds=0'
        : ($disposition === 'call_later' ? '' : ' AND duration_seconds>0');
    $synced = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . mycrms_table('calls')
        . " WHERE lead_id=%d AND user_id=%d AND provider='companion' AND device_id>0 AND DATE_ADD(called_at, INTERVAL duration_seconds SECOND)>=%s"
        . $talk
        // A hand-attached file or URL must never replace audio the phone already uploaded: that call gets its own row.
        . (!empty($rec_file) || $recording_url !== '' ? " AND recording_file=''" : '')
        // "Incoming" is chosen on purpose, so it must match. "Outgoing" is the form default: a call of the other direction matches only if it just ended.
        . ' AND (direction=%s OR (%s=\'outgoing\' AND DATE_ADD(called_at, INTERVAL duration_seconds SECOND)>=%s))'
        . ' ORDER BY called_at DESC LIMIT 1',
        $lead->id, get_current_user_id(), date('Y-m-d H:i:s', current_time('timestamp') - 1800),
        $direction, $direction, date('Y-m-d H:i:s', current_time('timestamp') - 600)));
    if ($synced) {
        $merge = ['disposition'=>$disposition,'provider'=>'manual','created_at'=>mycrms_now()];
        if ($notes !== '') { $merge['notes'] = $notes; }
        if ($recording_url !== '') { $merge['recording_url'] = $recording_url; }
        $call_id = $wpdb->update(mycrms_table('calls'), $merge, ['id'=>$synced]) === false ? 0 : $synced;
    } else {
        $wpdb->insert(mycrms_table('calls'), ['lead_id'=>$lead->id,'user_id'=>get_current_user_id(),
            'direction'=>$direction,
            'disposition'=>$disposition,'duration_seconds'=>$duration,
            'notes'=>$notes,'recording_url'=>$recording_url,'provider'=>'manual',
            'called_at'=>mycrms_now(),'created_at'=>mycrms_now()]);
        $call_id = (int) $wpdb->insert_id; // take the id immediately
    }
    $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $dev_lock));
    if ($call_id <= 0) { mycrms_fail_form('leads/' . $lead->id, ['disposition'=>'Could not save the call. Please try again.']); }
    $rec_msg = '';
    if (!empty($rec_file)) {
        $saved = mycrms_store_recording($call_id, $rec_file);
        if (is_wp_error($saved)) { $rec_msg = ' Recording not saved: ' . $saved->get_error_message(); } else { $recording_url = 'stored'; }
    }
    $followup = $posted_fu ?: null;
    $stage = $lead->stage;
    // A call never moves a lead into another pipeline: each step applies only if the lead's pipeline has that stage.
    $mine = mycrms_pipeline_stages(mycrms_stage_pipeline((string) $stage));
    if (in_array($stage, mycrms_fresh_stages(), true)) {
        $next = in_array($disposition, ['connected','interested','callback','meeting_fixed','site_visit_fixed','send_whatsapp','send_email'], true) ? 'connected' : 'attempted';
        if (isset($mine[$next])) { $stage = $next; }
    }
    if ($disposition === 'interested' && in_array($stage, ['attempted','connected'], true) && isset($mine['interested'])) { $stage = 'interested'; }
    if ($followup && isset($mine['follow_up']) && !mycrms_is_closed_stage((string) $stage) && !in_array($stage, ['site_visit_scheduled','site_visit_done','negotiation'], true)) { $stage = 'follow_up'; }
    $data = ['disposition'=>$disposition,'stage'=>$stage,'updated_at'=>mycrms_now()];
    if ($followup) { $data['next_followup_at'] = $followup; }
    $wpdb->update(mycrms_table('leads'), $data, ['id'=>$lead->id]);
    if ($followup) {
        mycrms_cancel_replaced_followups((int) $lead->id, $followup);
        mycrms_create_followup((int) $lead->id, (int) $lead->assigned_to ?: get_current_user_id(), $followup);
    }
    $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
    mycrms_log_activity((int) $lead->id, 'call','Call logged: ' . mycrms_dispositions()[$disposition],
        $notes . ($recording_url ? "\nRecording attached." : ''));
    if ($stage !== $lead->stage) {
        mycrms_log_activity((int) $lead->id, 'stage', 'Stage changed: ' . (mycrms_stages()[$lead->stage] ?? $lead->stage) . ' → ' . mycrms_stages()[$stage], 'From call log');
        mycrms_audit('lead_stage_changed', 'lead', (int) $lead->id, $lead->stage . ' -> ' . $stage);
        do_action('mycrms_event','stage_changed',(int) $lead->id,
            ['old_stage'=>$lead->stage,'stage'=>$stage,'rejection_reason'=>'',
             'event_key'=>'stage_' . $lead->id . '_' . $stage . '_' . current_time('Y-m-d-H-i-s')]);
    }
    do_action('mycrms_event','call_logged',(int) $lead->id,['disposition'=>$disposition,'event_key'=>'call_' . $call_id]);
    mycrms_notice_redirect('leads/' . $lead->id, 'Call log saved.' . ($fu_dropped ? ' Follow-up not set: this lead is closed.' : '') . $rec_msg, $rec_msg !== '');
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
    if ($f->status !== 'pending') { mycrms_back('follow-ups', 'That follow-up was replaced or cancelled. Refresh the page.', true); } // stale tab
    mycrms_followup_finish($f); // shared with the phone app (inc/wa.php)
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
    if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) { // body dropped by PHP post size limit
        mycrms_notice_redirect('properties', 'The upload is too large for this server (limit ' . size_format(wp_max_upload_size()) . '). Nothing was saved.', true);
    }
    mycrms_check_nonce('mycrms_save_property');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager can edit properties.'); }
    global $wpdb; $id = (int) ($_POST['property_id'] ?? 0);
    $title = mycrms_request_text($_POST, 'title');
    $back = $id ? 'properties/' . $id : 'properties/new';
    $errors = mycrms_property_errors(wp_unslash($_POST));
    if ($title === '') { $errors = ['title'=>'Property title is required.'] + $errors; }
    $project_id = (int) ($_POST['project_id'] ?? 0);
    if ($project_id && !$wpdb->get_var($wpdb->prepare('SELECT id FROM ' . mycrms_table('projects') . ' WHERE id=%d', $project_id))) {
        $errors['project_id'] = 'Select a valid project.';
    }
    if ($errors) { mycrms_form_errors($back, $errors); }
    $photo_urls = []; $bad_links = 0;
    foreach (preg_split('/\R/', mycrms_request_textarea($_POST, 'photos')) as $line) {
        if (trim($line) === '') { continue; }
        $photo = esc_url_raw(trim($line), ['http','https']);
        // A real link has a host with a dot. "abc" would otherwise be saved as http://abc.
        if ($photo !== '' && preg_match('#^https?://[^/\s]+\.[^/\s]+#i', $photo)) { $photo_urls[] = $photo; } else { $bad_links++; }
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
        'amenities'=>mb_substr(mycrms_request_text($_POST, 'amenities'), 0, 500),
        'floor'=>mycrms_request_text($_POST, 'floor'),'area_sqft'=>max(0, (float) ($_POST['area_sqft'] ?? 0)),
        'photos'=>implode("\n", array_slice($photo_urls, 0, 20)),
        'status'=>in_array(mycrms_request_key($_POST, 'status', 'available'), ['available','sold','rented'], true) ? mycrms_request_key($_POST, 'status') : 'available',
        'description'=>mycrms_request_textarea($_POST, 'description'),'updated_at'=>mycrms_now()];
    $is_new = !$id;
    if ($id && !$wpdb->get_var($wpdb->prepare('SELECT id FROM ' . mycrms_table('properties') . ' WHERE id=%d', $id))) {
        mycrms_notice_redirect('properties', 'This property no longer exists. Nothing was saved.', true);
    }
    if ($id) { $ok = $wpdb->update(mycrms_table('properties'), $data, ['id'=>$id]); }
    else { $data['created_by'] = get_current_user_id(); $data['created_at'] = mycrms_now(); $ok = $wpdb->insert(mycrms_table('properties'), $data); $id = (int) $wpdb->insert_id; }
    if ($ok === false) { mycrms_notice_redirect($back, mycrms_db_error('property save') ?: 'Could not save the property.', true); }
    mycrms_update_media_from_post('property',$id);
    $media_messages = mycrms_save_media_uploads('property',$id,'images','gallery',$title);
    if ($bad_links) { $media_messages[] = mycrms_plural($bad_links, 'photo link') . ' not saved: a link must start with https:// and name a website.'; }
    mycrms_audit($is_new ? 'property_created' : 'property_updated', 'property', $id);
    mycrms_notice_redirect('properties', 'Property saved.' . ($media_messages ? ' Image warnings: ' . implode(' ', $media_messages) : ''), (bool) $media_messages);
});
add_action('admin_post_mycrms_delete_property', function () {
    mycrms_check_nonce('mycrms_delete_property');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager.'); }
    global $wpdb; $pid = (int) ($_POST['property_id'] ?? 0);
    $title = $wpdb->get_var($wpdb->prepare('SELECT title FROM ' . mycrms_table('properties') . ' WHERE id=%d', $pid));
    if ($title === null) { mycrms_notice_redirect('properties', 'Property not found.', true); }
    mycrms_audit('property_deleted', 'property', $pid, $title);
    foreach (mycrms_media_items('property',$pid) as $item) {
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
    $errors = [];
    if ($name === '') { $errors['name'] = 'Project name is required.'; }
    $possession = mycrms_request_text($_POST, 'possession_date');
    if ($possession !== '' && !mycrms_valid_date($possession)) { $errors['possession_date'] = 'Pick a valid possession date.'; }
    if ($errors) { mycrms_form_errors($id ? 'projects/' . $id : 'projects/new', $errors); }
    $data = ['name'=>$name,'developer_name'=>mycrms_request_text($_POST, 'developer_name'),
        'city'=>mycrms_request_text($_POST, 'city'),
        'location'=>mycrms_request_text($_POST, 'location'),
        'possession_date'=>$possession,
        'status'=>in_array(mycrms_request_key($_POST, 'status', 'active'), ['active','upcoming','sold_out','completed'], true) ? mycrms_request_key($_POST, 'status') : 'active',
        'description'=>mycrms_request_textarea($_POST, 'description'),'updated_at'=>mycrms_now()];
    $is_new = !$id;
    $old_name = $id ? (string) $wpdb->get_var($wpdb->prepare('SELECT name FROM ' . mycrms_table('projects') . ' WHERE id=%d', $id)) : '';
    if ($id) { $ok = $wpdb->update(mycrms_table('projects'), $data, ['id'=>$id]); }
    else { $data['created_at'] = mycrms_now(); $ok = $wpdb->insert(mycrms_table('projects'), $data); $id = (int) $wpdb->insert_id; }
    if ($ok === false) { mycrms_notice_redirect($is_new ? 'projects/new' : 'projects/' . $id, mycrms_db_error('project save') ?: 'Could not save the project.', true); }
    // Units copy the project name: carry a rename over, leaving names typed by hand alone.
    if ($old_name !== '' && $old_name !== $name) {
        $wpdb->update(mycrms_table('properties'), ['project_name'=>$name], ['project_id'=>$id, 'project_name'=>$old_name]);
    }
    mycrms_update_media_from_post('project',$id);
    $media_messages = mycrms_save_media_uploads('project',$id,'images','gallery',$name);
    if (!empty($_FILES['developer_logo']['name'])) {
        $_FILES['images'] = $_FILES['developer_logo'];
        $old_logos = mycrms_media_items('project',$id,'developer_logo');
        $media_messages = array_merge($media_messages,
            mycrms_save_media_uploads('project',$id,'images','developer_logo',$data['developer_name']));
        // One logo only: the card shows the first, so a replacement must remove the previous one.
        if (count(mycrms_media_items('project',$id,'developer_logo')) > count($old_logos)) {
            foreach ($old_logos as $item) {
                if ($item->attachment_id) { wp_delete_attachment((int) $item->attachment_id,true); }
                $wpdb->delete(mycrms_table('media'),['id'=>(int) $item->id]);
            }
        }
    }
    mycrms_audit($is_new ? 'project_created' : 'project_updated', 'project', $id);
    mycrms_notice_redirect('projects', 'Project saved.' . ($media_messages ? ' Image warnings: ' . implode(' ', $media_messages) : ''), (bool) $media_messages);
});
add_action('admin_post_mycrms_delete_project', function () {
    mycrms_check_nonce('mycrms_delete_project');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager.'); }
    global $wpdb; $id = (int) ($_POST['project_id'] ?? 0);
    $name = $wpdb->get_var($wpdb->prepare('SELECT name FROM ' . mycrms_table('projects') . ' WHERE id=%d', $id));
    if ($name === null) { mycrms_notice_redirect('projects', 'Project not found.', true); }
    mycrms_audit('project_deleted', 'project', $id, $name);
    $wpdb->update(mycrms_table('properties'), ['project_id'=>0], ['project_id'=>$id]);
    foreach (['gallery','developer_logo'] as $role) {
        foreach (mycrms_media_items('project',$id,$role) as $item) {
            if ($item->attachment_id) { wp_delete_attachment((int) $item->attachment_id,true); }
        }
    }
    $wpdb->delete(mycrms_table('media'),['entity_type'=>'project','entity_id'=>$id]);
    $wpdb->delete(mycrms_table('projects'), ['id'=>$id]);
    mycrms_notice_redirect('projects', 'Project deleted.');
});
/** $over receives the number of filled rows beyond the 5000 limit, so the caller can report them. */
function mycrms_read_csv(string $field, ?int &$over = null): array {
    $over = 0;
    if (empty($_FILES[$field]['tmp_name']) || !is_uploaded_file($_FILES[$field]['tmp_name'])) { return []; }
    if (!empty($_FILES[$field]['error']) || (int) ($_FILES[$field]['size'] ?? 0) > 5 * MB_IN_BYTES) { return []; }
    $name = sanitize_file_name($_FILES[$field]['name'] ?? '');
    if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'csv') { return []; }
    $check = wp_check_filetype_and_ext($_FILES[$field]['tmp_name'], $name,
        ['csv'=>'text/csv']);
    // Some hosts report CSV as text/plain; extension + parsed header are still enforced below.
    if (empty($check['ext'])) { return []; }
    $fh = fopen($_FILES[$field]['tmp_name'], 'r'); if (!$fh) { return []; }
    $header = fgetcsv($fh, null, ',', '"', ''); if (!$header) { fclose($fh); return []; }
    $header = array_map(fn($h) => sanitize_key(trim((string) $h)), $header);
    $name_headers = array_merge(['title','firstname'], mycrms_intake_aliases()['name']); // "Full Name", "Customer Name" etc.
    if (!array_intersect(array_map('mycrms_intake_norm', $header), $name_headers)) { fclose($fh); return []; }
    $rows = [];
    while (($line = fgetcsv($fh, null, ',', '"', '')) !== false) {
        if (count(array_filter($line, fn($c) => trim((string) $c) !== '')) === 0) { continue; }
        if (count($rows) >= 5000) { $over++; continue; }
        $row = [];
        // Our own export puts ' before = + - @ (spreadsheet formula guard): take it off again.
        foreach ($header as $i => $key) { $row[$key] = substr(trim((string) preg_replace('/^\'(?=[=+\-@\t\r])/', '', (string) ($line[$i] ?? ''))), 0, 1000); }
        $rows[] = $row;
    }
    fclose($fh); return $rows;
}
add_action('admin_post_mycrms_import_properties', function () {
    mycrms_check_nonce('mycrms_import_properties');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager.'); }
    global $wpdb; $rows = mycrms_read_csv('csv', $over);
    if (!$rows) { mycrms_notice_redirect('properties', 'The CSV file is invalid or empty.', true); }
    $done = 0; $skipped = 0; $why_skipped = [];
    // Link units to an existing project by name, so they show on the project card.
    $project_ids = [];
    foreach ((array) $wpdb->get_results('SELECT id,name FROM ' . mycrms_table('projects')) as $pr) { $project_ids[strtolower(trim((string) $pr->name))] = (int) $pr->id; }
    foreach ($rows as $r) {
        $title = sanitize_text_field($r['title'] ?? '');
        $price = mycrms_csv_price((string) ($r['price'] ?? ''));
        $type = mycrms_norm_property_type((string) ($r['property_type'] ?? ''));
        $bhk = mycrms_norm_bhk((string) ($r['bhk'] ?? ''));
        $check = ['price'=>$price,'city'=>$r['city'] ?? '','property_type'=>$type,'bhk'=>(string) $bhk];
        $errors = mycrms_property_errors($check);
        if ($title === '' || $errors) {
            $reason = $title === '' ? 'no title' : (isset($errors['price']) ? 'bad price' : (isset($errors['property_type']) ? 'unknown property type' : (isset($errors['city']) ? 'no city' : 'bad area or BHK')));
            $why_skipped[$reason] = ($why_skipped[$reason] ?? 0) + 1; $skipped++; continue;
        }
        // "2.5 BHK" or "1 RK" has no BHK option: keep the row and put the text in the description.
        $description = sanitize_textarea_field($r['description'] ?? '');
        if ($bhk === null) { $description = trim('BHK: ' . sanitize_text_field($r['bhk'] ?? '') . "\n" . $description); }
        $project_name = sanitize_text_field($r['project_name'] ?? '');
        $status = sanitize_key($r['status'] ?? '');
        $ok = $wpdb->insert(mycrms_table('properties'),['title'=>$title,
            'listing_type'=>sanitize_key($r['listing_type'] ?? 'sale') === 'rent' ? 'rent' : 'sale',
            'property_type'=>$type,'bhk'=>(string) $bhk,
            'price'=>(float) $price,
            'city'=>sanitize_text_field($r['city'] ?? ''),'location'=>sanitize_text_field($r['location'] ?? ''),
            'project_name'=>$project_name,'project_id'=>$project_ids[strtolower($project_name)] ?? 0,
            'status'=>in_array($status, ['available','sold','rented'], true) ? $status : 'available',
            'description'=>$description,'amenities'=>mb_substr(sanitize_text_field($r['amenities'] ?? ''), 0, 500),
            'created_by'=>get_current_user_id(),'created_at'=>mycrms_now(),'updated_at'=>mycrms_now()]);
        if ($ok === false) { $why_skipped['not saved'] = ($why_skipped['not saved'] ?? 0) + 1; $skipped++; } else { $done++; }
    }
    $why = [];
    foreach ($why_skipped as $reason => $count) { $why[] = $count . ' ' . $reason; }
    $why = $why ? ' (' . implode(', ', $why) . ')' : '';
    mycrms_audit('properties_imported', 'property', 0, $done . ' imported, ' . $skipped . ' skipped' . $why);
    mycrms_notice_redirect('properties', $done . ' properties imported, ' . $skipped . ' skipped' . $why . '.' . ($over ? ' ' . $over . ' rows over the 5000 limit were not read.' : ''));
});
add_action('admin_post_mycrms_import_leads', function () {
    mycrms_check_nonce('mycrms_import_leads');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager can import.'); }
    global $wpdb; $rows = mycrms_read_csv('csv', $over);
    if (!$rows) { mycrms_notice_redirect('import', 'The CSV file is invalid or empty.', true); }
    $assign_to = (int) ($_POST['assign_to'] ?? 0);
    if ($assign_to > 0 && !mycrms_is_assignable($assign_to)) { mycrms_notice_redirect('import', 'Select an active assignable user.', true); }
    $done = 0; $reasons = ['duplicate phone'=>0,'no name'=>0,'bad phone'=>0,'not saved'=>0];
    // Columns that nothing below reads are named in the result, so no data disappears unnoticed.
    $headers = array_combine(array_map('mycrms_intake_norm', array_keys($rows[0])), array_keys($rows[0]));
    // Every alias of a mapped field counts as read: any of them can supply a row's value.
    $mapped = array_intersect_key(mycrms_intake_aliases(), mycrms_intake_used(array_map('strval', array_keys($headers))));
    $alt_names = ['altphone','secondnumber','alternatephone','alternatenumber','othernumber'];
    $read = array_merge(['firstname','lastname','whatsapp','preferredlanguage','language','projectinterest'], $alt_names, ...array_values($mapped));
    $ignored = [];
    foreach ($headers as $norm => $header) {
        if (trim((string) $header) !== '' && !in_array((string) $norm, $read, true) && $header !== 'whatsapp_opt_in') { $ignored[] = (string) $header; }
    }
    @set_time_limit(300);
    // Existing phone keys are read once: mycrms_find_duplicate() scans the whole table, too slow per CSV row.
    $known = [];
    foreach ((array) $wpdb->get_results('SELECT phone, whatsapp FROM ' . mycrms_table('leads')) as $l) {
        $known[mycrms_phone_key((string) $l->phone)] = true; $known[mycrms_phone_key((string) $l->whatsapp)] = true;
    }
    foreach ($rows as $r) {
        // Same header names as the webhooks accept ("Mobile", "Phone Number", "Full Name"...).
        $f = mycrms_intake_map($r);
        $name = sanitize_text_field($f['name'] ?? ''); $phone = sanitize_text_field($f['phone'] ?? '');
        $wa = substr(sanitize_text_field(mycrms_intake_flatten($r)['whatsapp'] ?? ''), 0, 32);
        if (strlen(preg_replace('/\D+/', '', $wa)) < 7 || strlen(preg_replace('/\D+/', '', $wa)) > 15 || preg_match('/\dE\+\d/i', $wa)) { $wa = ''; }
        if ($phone === '') { $phone = $wa; }
        $digits = preg_replace('/\D+/', '', $phone);
        if ($name === '') { $reasons['no name']++; continue; }
        // "9.19877E+11" is Excel's scientific notation: the real number is already lost.
        if (strlen($digits) < 7 || strlen($digits) > 15 || preg_match('/\dE\+\d/i', $phone)) { $reasons['bad phone']++; continue; }
        if (isset($known[mycrms_phone_key($phone)]) || ($wa !== '' && isset($known[mycrms_phone_key($wa)]))) { $reasons['duplicate phone']++; continue; }
        $source = mycrms_source_key((string) ($f['source'] ?? ''), 'import');
        $phone = substr($phone, 0, 32);
        $wa = $wa !== '' ? $wa : $phone;
        $flat = mycrms_intake_flatten($r);
        [$columns, $bhk_note] = mycrms_intake_details($f);
        $notes = implode("\n", array_filter([sanitize_textarea_field($f['message'] ?? ''), $bhk_note]));
        $columns['project_interest'] = mb_substr(sanitize_text_field($flat['projectinterest'] ?? ''), 0, 190);
        $alt = '';
        foreach ($alt_names as $n) { if ($alt === '') { $alt = substr(sanitize_text_field($flat[$n] ?? ''), 0, 32); } }
        $alt_digits = strlen(preg_replace('/\D+/', '', $alt));
        if ($alt_digits < 7 || $alt_digits > 15 || preg_match('/\dE\+\d/i', $alt) || mycrms_phone_key($alt) === mycrms_phone_key($phone)) { $alt = ''; }
        if ($alt !== '' && get_option('mycrms_phone_cols')) { $columns += ['alt_phone'=>$alt, 'alt_key'=>mycrms_phone_key($alt)]; }
        $ins = $wpdb->insert(mycrms_table('leads'), ['name'=>$name,'phone'=>$phone,'whatsapp'=>$wa,
            'email'=>sanitize_email($f['email'] ?? ''),'city'=>sanitize_text_field($f['city'] ?? ''),
            'source'=>$source,'product_interest'=>sanitize_text_field($f['product_interest'] ?? ''),
            'campaign'=>sanitize_text_field($f['campaign'] ?? ''),'notes'=>$notes,
            'preferred_language'=>mycrms_language_key((string) ($flat['preferredlanguage'] ?? $flat['language'] ?? ''))] + $columns + [
            'stage'=>mycrms_entry_stage('', (bool) $assign_to),'assigned_to'=>$assign_to,
            'team_id'=>$assign_to ? mycrms_team_id($assign_to) : 0,
            'whatsapp_opt_in'=>isset($r['whatsapp_opt_in']) && in_array(strtolower(trim($r['whatsapp_opt_in'])), ['1','yes','true'], true) ? 1 : 0,
            'whatsapp_consent_status'=>!isset($r['whatsapp_opt_in']) || trim($r['whatsapp_opt_in']) === '' ? 'unknown'
                : (in_array(strtolower(trim($r['whatsapp_opt_in'])), ['1','yes','true'], true) ? 'opted_in' : 'opted_out'),
            'whatsapp_consent_source'=>isset($r['whatsapp_opt_in']) && trim($r['whatsapp_opt_in']) !== '' ? 'csv_import' : '',
            'whatsapp_consent_at'=>isset($r['whatsapp_opt_in']) && trim($r['whatsapp_opt_in']) !== '' ? mycrms_now() : null,
            'created_by'=>get_current_user_id(),'created_at'=>mycrms_now(),'updated_at'=>mycrms_now(),
            'last_activity_at'=>mycrms_now()] + mycrms_phone_keys($phone, $wa));
        $new_id = (int) $wpdb->insert_id;
        if ($ins === false || $new_id <= 0) { $reasons['not saved']++; continue; }
        $known[mycrms_phone_key($phone)] = true; $known[mycrms_phone_key($wa)] = true;
        mycrms_log_activity($new_id, 'create', 'Lead imported via CSV');
        do_action('mycrms_event', 'lead_created', $new_id, ['event_key'=>'lead_created_' . $new_id]);
        if ($assign_to > 0) { do_action('mycrms_event', 'lead_assigned', $new_id, ['event_key'=>'lead_assigned_' . $new_id . '_' . $assign_to]); }
        $done++;
    }
    if ($assign_to > 0 && $done > 0) { mycrms_notify_assigned($assign_to, 0, $done); }
    $why = [];
    foreach (array_filter($reasons) as $reason => $count) { $why[] = $count . ' ' . $reason; }
    $summary = mycrms_plural($done, 'lead') . ' imported, ' . array_sum($reasons) . ' skipped' . ($why ? ' (' . implode(', ', $why) . ')' : '') . '.'
        . ($over ? ' ' . $over . ' rows over the 5000 limit were NOT read: import them separately.' : '')
        . ($ignored ? ' Columns not imported: ' . mb_strimwidth(implode(', ', $ignored), 0, 200, '…') . '.' : '');
    mycrms_audit('leads_imported', 'lead', 0, $summary);
    mycrms_notice_redirect('leads', $summary);
});

/* ---------------- Handlers: team / settings ---------------- */
add_action('admin_post_mycrms_add_user', function () {
    mycrms_check_nonce('mycrms_add_user');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager can add users.'); }
    $fail = function (string $message) {
        $_POST['form_error'] = wp_slash($message);
        mycrms_fail_form('team', ['form'=>$message]);
    };
    $name = mycrms_request_text($_POST, 'name');
    $email = mycrms_request_email($_POST, 'email');
    $role = mycrms_request_key($_POST, 'role', 'crm_sales');
    $valid_roles = array_map(fn($r) => $r[0], mycrms_role_levels());
    if ($name === '' || !is_email($email) || !in_array($role, $valid_roles, true)) {
        $fail('Name, a valid email address, and a role are required.');
    }
    $role_level = array_search($role, array_map(fn($r) => $r[0], mycrms_role_levels()), true);
    if (mycrms_level() === 2 && ($role_level === false || $role_level < 3)) {
        $fail('Managers can add Team Leaders, Sales Executives, and Channel Partners only.');
    }
    $team_id = (int) ($_POST['team_id'] ?? 0);
    if ($team_id > 0 && !in_array($team_id, array_map(fn($t) => (int) $t->id, mycrms_teams()), true)) {
        $fail('Select a valid team.');
    }
    $phone = mycrms_request_text($_POST, 'phone');
    if (($phone_error = mycrms_alert_check_phone($phone, 0)[1]) !== '') { $fail($phone_error); }
    if (email_exists($email) || username_exists($email)) { $fail('This email address is already registered.'); }
    $password = (string) wp_unslash($_POST['password'] ?? '');
    $generated = $password === '';
    if ($generated) { $password = wp_generate_password(16, true); }
    elseif (strlen($password) < 10) { $fail('Password must be at least 10 characters, or leave it blank to auto-generate.'); }
    $uid = wp_insert_user(['user_login'=>$email,'user_email'=>$email,'display_name'=>$name,
        'first_name'=>$name,'user_pass'=>$password,'role'=>$role]);
    if (is_wp_error($uid)) { $fail($uid->get_error_message()); }
    update_user_meta($uid, 'mycrm_team_id', $team_id);
    mycrms_save_user_phone((int) $uid, $phone);
    update_user_meta($uid, 'mycrm_designation', mycrms_sanitize_designation($role, mycrms_request_key($_POST, 'designation', '')));
    update_user_meta($uid, 'mycrm_active', '1');
    if ($generated) {
        mycrms_message_mail($email, 'welcome_user', ['{team_name}'=>$name, '{link}'=>mycrms_url('login'), '{login_email}'=>$email, '{password}'=>$password]);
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
    if (isset($_POST['phone']) && ($error = mycrms_save_user_phone($uid, mycrms_request_text($_POST, 'phone'))) !== '') { mycrms_notice_redirect('team', $error . ' Nothing was saved.', true); }
    if ($role_level !== mycrms_user_level($uid) || $team_id !== mycrms_team_id($uid)) { mycrms_alert_access_changed($uid); }
    $user->set_role($role);
    $new_name = mycrms_request_text($_POST, 'name');
    // The form shows the title-cased name; sending it back unchanged must not rewrite the stored one.
    if ($new_name !== '' && $new_name !== $user->display_name && $new_name !== mycrms_person_name($user->display_name)) {
        wp_update_user(['ID'=>$uid,'display_name'=>$new_name]);
        $user->display_name = $new_name;
    }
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
    $msg = 'User updated: ' . mycrms_person_name($user->display_name);
    // Warn only: a Channel Partner sees only leads they submitted, so other assigned leads drop out of their view.
    if ($role === 'crm_channel_partner') {
        global $wpdb;
        $hidden = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . mycrms_table('leads')
            . ' WHERE assigned_to=%d AND COALESCE(channel_partner_id,0)<>%d', $uid, $uid));
        if ($hidden > 0) { $msg .= '. Warning: ' . $hidden . ' assigned lead(s) are no longer visible to this user. Reassign them.'; }
    }
    mycrms_notice_redirect('team', $msg);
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
    mycrms_notice_redirect('team', mycrms_user_name($uid) . ($active ? ' deactivated. Login is disabled and history is preserved.' : ' reactivated.'));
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
    mycrms_message_mail($user->user_email, 'password_reset', ['{team_name}'=>mycrms_person_name($user->display_name), '{reset_link}'=>$link, '{link}'=>mycrms_url('login')]);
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
    $public = static fn(array $all) => array_filter($all, static fn($k) => $k === 'app_name' || str_starts_with((string) $k, 'landing_') || str_starts_with((string) $k, 'page_'), ARRAY_FILTER_USE_KEY);
    $public_before = $public(mycrms_settings());
    $s = mycrms_public_settings_save($s);
    if (isset($_POST['webhook_allowlist'])) {
        $hosts = array_filter(array_map(fn($h) => preg_replace('/[^a-z0-9.\-]/', '', strtolower(trim($h))), explode(',', (string) wp_unslash($_POST['webhook_allowlist']))));
        update_option('mycrm_webhook_allowlist', implode(',', array_slice(array_unique($hosts), 0, 20)), false);
    }
    if (isset($_POST['whatsapp_mode'])) { $s['whatsapp_mode'] = $_POST['whatsapp_mode'] === 'api' ? 'api' : 'free'; }
    $s = mycrms_wa_apply_credentials($s, $_POST); // inc/wa-wizard.php, shared with WhatsApp Setup
    $s['whatsapp_template_name'] = mycrms_request_key($_POST, 'whatsapp_template_name', 'hello_world') ?: 'hello_world';
    $s['whatsapp_template_language'] = preg_replace('/[^A-Za-z_]/', '', mycrms_request_text($_POST, 'whatsapp_template_language', 'en_US')) ?: 'en_US';
    $s['lead_only'] = !empty($_POST['lead_only']) ? '1' : '0';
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
    if ($public_before != $public($s)) { mycrms_home_purge_soon(); }
    mycrms_public_ensure(); // Terms or Data Deletion switched on for the first time
    mycrms_save_timezone();
    if (!empty($_POST['remove_company_logo'])) {
        delete_option('mycrm_company_logo_id'); delete_option('mycrm_company_logo_url');
        mycrms_home_purge_soon();
    } elseif (!empty($_FILES['company_logo']['name'])) {
        $logo = mycrms_upload_image_field('company_logo',2 * MB_IN_BYTES);
        if ($logo['ok']) {
            update_option('mycrm_company_logo_id',$logo['attachment_id']);
            update_option('mycrm_company_logo_url',$logo['url']);
            mycrms_home_purge_soon();
        } else {
            mycrms_notice_redirect('settings','Logo upload failed: ' . $logo['message'],true);
        }
    }
    mycrms_audit('settings_updated', 'settings', 0, 'Business type: ' . $s['business_type']);
    if ($apk_error !== '') { mycrms_notice_redirect('settings', 'Other settings were saved, but the APK upload failed: ' . $apk_error, true); }
    $wrong = mycrms_public_errors();
    if ($wrong) { mycrms_notice_redirect('settings', implode(' ', $wrong) . ' The old value is kept. Everything else is saved.', true); }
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
    if (isset($_POST['phone']) && ($error = mycrms_save_user_phone((int) $user->ID, mycrms_request_text($_POST, 'phone'))) !== '') { mycrms_notice_redirect('profile', $error . ' Nothing was saved.', true); }
    if (!empty($_POST['remove_avatar'])) {
        delete_user_meta($user->ID,'mycrm_avatar_id'); delete_user_meta($user->ID,'mycrm_avatar_url');
    } elseif (!empty($_FILES['avatar']['name'])) {
        $avatar = mycrms_upload_image_field('avatar',2 * MB_IN_BYTES);
        if (!$avatar['ok']) { mycrms_notice_redirect('profile','Avatar upload failed: ' . $avatar['message'],true); }
        update_user_meta($user->ID,'mycrm_avatar_id',$avatar['attachment_id']);
        update_user_meta($user->ID,'mycrm_avatar_url',$avatar['url']);
    }
    if ($name === mycrms_person_name($user->display_name)) { $name = $user->display_name; } // unchanged title-cased field: keep stored spelling
    wp_update_user(['ID'=>$user->ID,'display_name'=>$name,'first_name'=>$name]);
    foreach (['daily_summary','followup_reminder','new_lead'] as $key) {
        update_user_meta($user->ID, 'mycrm_notify_' . $key, !empty($_POST['notify_' . $key]) ? '1' : '0');
    }
    $message = 'Profile saved.';
    if (strtolower($email) !== strtolower($user->user_email)) {
        if (email_exists($email)) { mycrms_notice_redirect('profile', 'That email address is already in use.', true); }
        $token = wp_generate_password(32, false);
        update_user_meta($user->ID, 'mycrm_pending_email', [
            'email'=>$email,'hash'=>hash('sha256', $token),'expires'=>time() + DAY_IN_SECONDS]);
        mycrms_message_mail($email, 'email_change', ['{team_name}'=>$name, '{confirm_link}'=>mycrms_url('profile', ['confirm_email'=>$token])]);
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
    mycrms_revoke_user_devices((int) $user->ID);
    wp_destroy_other_sessions();
    wp_set_current_user($user->ID);
    wp_set_auth_cookie($user->ID, false, is_ssl());
    mycrms_audit('password_changed', 'user', (int) $user->ID);
    mycrms_notice_redirect('profile', 'Password changed. Other sessions have been signed out. Pair your phone again.');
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
    fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM, so Excel reads non-ASCII text correctly.
    // Empty escape character: PHP's default backslash escape lets a value like a\",=1+1 break out into its own cell.
    fputcsv($out, array_map('mycrms_csv_cell', $header), ',', '"', '');
    foreach ($rows as $row) { fputcsv($out, array_map('mycrms_csv_cell', $row), ',', '"', ''); }
    fclose($out); exit;
}
add_action('admin_post_mycrms_export_calls', function () {
    if (!mycrms_can_use() || mycrms_is_caller() || mycrms_level() === 5
        || !wp_verify_nonce(mycrms_request_text($_GET, '_wpnonce'), 'mycrms_export_calls')) {
        wp_die('Export is not permitted.', '', 403);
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
            $c->direction,round($c->duration_seconds / 60, 1),$c->notes,mycrms_cap_denied('recordings') ? '' : $c->recording_url];
    }
    mycrms_send_csv('mycrm-calls.csv',
        ['Called At','Lead','Phone','Caller','Designation','Disposition','Direction','Duration Minutes','Notes','Recording URL'], $rows);
});
add_action('admin_post_mycrms_export_reports', function () {
    if (!mycrms_can_use() || mycrms_level() > 4 || mycrms_is_caller()
        || !wp_verify_nonce(mycrms_request_text($_GET, '_wpnonce'), 'mycrms_export_reports')) {
        wp_die('Export is not permitted.', '', 403);
    }
    global $wpdb;
    $from = mycrms_request_text($_GET, 'from', date('Y-m-01', current_time('timestamp')));
    $to = mycrms_request_text($_GET, 'to', current_time('Y-m-d'));
    if (!mycrms_valid_date($from)) { $from = date('Y-m-01', current_time('timestamp')); }
    if (!mycrms_valid_date($to) || $to < $from) { $to = max($from, current_time('Y-m-d')); } // same as the Reports page
    $from = max($from, date('Y-m-d', strtotime($to . ' -10 years')));
    [$where, $args] = mycrms_scope_where();
    $conds = [$where,'created_at>=%s','created_at<%s'];
    $args[] = $from . ' 00:00:00'; $args[] = date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00';
    $user_filter = (int) ($_GET['user_id'] ?? 0); $team_filter = (int) ($_GET['team_id'] ?? 0);
    $source_filter = mycrms_request_key($_GET, 'source', '');
    if ($user_filter > 0 && mycrms_level() <= 3) { $conds[] = 'assigned_to=%d'; $args[] = $user_filter; }
    if ($team_filter > 0 && mycrms_level() <= 2) { $conds[] = 'team_id=%d'; $args[] = $team_filter; }
    if (isset(mycrms_sources()[$source_filter])) { $conds[] = 'source=%s'; $args[] = $source_filter; }
    $pipe = mycrms_pipeline_filter(mycrms_request_key($_GET, 'pipeline', ''));
    if ($pipe !== '') { $conds[] = 'stage IN (' . mycrms_sql_stages(array_keys(mycrms_pipeline_stages($pipe))) . ')'; }
    $where_sql = implode(' AND ', $conds); $leads = mycrms_table('leads');
    $won_in = mycrms_sql_stages(mycrms_won_stages());
    $rows = [];
    foreach ($wpdb->get_results($wpdb->prepare(
        "SELECT stage, source, assigned_to, COUNT(*) c, SUM(stage IN ($won_in)) booked, COALESCE(SUM(CASE WHEN stage IN ($won_in) THEN deal_value END),0) value"
        . " FROM $leads WHERE $where_sql GROUP BY stage, source, assigned_to ORDER BY c DESC", $args)) as $r) {
        $rows[] = [mycrms_stages()[$r->stage] ?? $r->stage, mycrms_sources()[$r->source] ?? $r->source,
            mycrms_user_name((int) $r->assigned_to), mycrms_designation_label((int) $r->assigned_to),
            $r->c, $r->booked, $r->value];
    }
    $group = mycrms_report_group(mycrms_request_key($_GET, 'group', ''), $from, $to);
    array_push($rows, ...mycrms_report_csv_rows($from, $to, $group, ['user_id'=>$user_filter, 'team_id'=>$team_filter, 'source'=>$source_filter, 'pipeline'=>$pipe]));
    $month = substr($from, 0, 7);
    $rows[] = []; $rows[] = ['Target Achievement', $month];
    $users = get_users(['role__in'=>['crm_owner','crm_manager','crm_team_leader','crm_sales','administrator']]);
    if (mycrms_level() === 3) { $users = array_filter($users, fn($u) => mycrms_team_id() > 0 && mycrms_team_id($u->ID) === mycrms_team_id()); }
    if (mycrms_level() === 4) { $users = array_filter($users, fn($u) => (int) $u->ID === get_current_user_id()); }
    $all = mycrms_achievements($month); $targets = mycrms_target_rows($month);
    foreach ($users as $u) {
        $a = $all[(int) $u->ID] ?? mycrms_achievement_blank(); $t = $targets[(int) $u->ID . ':0'] ?? null;
        $rows[] =[mycrms_person_name($u->display_name),mycrms_designation_label($u->ID),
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
    if (!$lead || !mycrms_can_edit_lead($lead)) { wp_die('Cannot access that lead.', '', 403); }
    if (!isset($_GET['_wpnonce']) || !wp_verify_nonce(mycrms_request_text($_GET, '_wpnonce'), 'mycrms_whatsapp_click_' . (int) $lead->id)) {
        wp_die('Security check failed.', '', 403);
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
    // A browser prefetch or link preview is not a tap: it must not open the queue row or write the timeline.
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET'
        || preg_match('/prefetch|prerender|preview/i', ($_SERVER['HTTP_SEC_PURPOSE'] ?? '') . ($_SERVER['HTTP_PURPOSE'] ?? '') . ($_SERVER['HTTP_X_PURPOSE'] ?? '') . ($_SERVER['HTTP_X_MOZ'] ?? ''))) {
        status_header(204); exit;
    }
    mycrms_wa_link_opened($lead);
    mycrms_log_activity((int) $lead->id, 'whatsapp', 'WhatsApp Click-to-Chat opened: ' . (mycrms_wa_queue_custom_link($lead) !== '' ? 'Written message' : mycrms_whatsapp_templates()[$type]['label']),
        $property ? 'Property: ' . $property->title : '');
    mycrms_audit('whatsapp_click_to_chat', 'lead', (int) $lead->id, 'Template: ' . $type);
    mycrms_wa_redirect(mycrms_wa_queue_custom_link($lead) ?: mycrms_whatsapp_direct_link($lead, $type, $property));
});
function mycrms_whatsapp_api_request(string $method, string $path, array $body = []): array {
    // Last line of defence: templates are billed, so none leaves in Free mode.
    if (($body['type'] ?? '') === 'template' && !mycrms_wa_paid()) { return ['ok'=>false,'message'=>'Free mode: paid template messages are turned off.','code'=>0]; }
    $token = mycrms_whatsapp_token();
    if ($token === '') { return ['ok'=>false,'message'=>'WhatsApp access token is not configured.']; }
    $args = ['method'=>$method,'timeout'=>20,'headers'=>[
        'Authorization'=>'Bearer ' . $token,'Content-Type'=>'application/json']];
    if ($body) { $args['body'] = wp_json_encode($body); }
    $res = wp_remote_request('https://graph.facebook.com/v26.0/' . ltrim($path, '/'), $args);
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
    [$ok, $message] = mycrms_wa_run_test();
    mycrms_notice_redirect('settings', $message, !$ok);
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
    if (!mycrms_wa_paid()) { mycrms_notice_redirect('leads/' . $lead->id, 'Free mode: paid template messages are turned off.', true); }
    $settings = mycrms_settings();
    $result = mycrms_whatsapp_post_template($lead);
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
require_once MYCRMS_PATH . 'inc/automation.php';
function mycrms_page_notifications(): void {
    global $wpdb;
    [$pg, $pages, $offset] = mycrms_paging((int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '
        . mycrms_table('notifications') . ' WHERE user_id=%d', get_current_user_id())), 50);
    $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mycrms_table('notifications')
        . ' WHERE user_id=%d ORDER BY id DESC LIMIT 50 OFFSET %d', get_current_user_id(), $offset));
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
    mycrms_pager('notifications', [], $pg, $pages);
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
    if ($sub === 'funnels') { mycrms_funnels_page(); return; }
    mycrms_automation_assets();
    $rows = $wpdb->get_results('SELECT w.*, COUNT(r.id) enrolled_runs,'
        . ' SUM(r.status IN ("running","waiting","waiting_event")) active_runs,'
        . ' SUM(r.status="completed") completed_runs, SUM(r.status="exited") exited_runs,'
        . ' SUM(r.status="failed") failed_runs FROM ' . mycrms_table('workflows') . ' w LEFT JOIN '
        . mycrms_table('workflow_runs') . ' r ON r.workflow_id=w.id GROUP BY w.id ORDER BY w.is_preset DESC,w.id');
    echo '<div class="page-head"><div><h1>Automations</h1><p class="subtitle">Preset drafts are ready to review. '
        . 'Publish only after checking pools, templates, and timing.</p></div><div class="btn-row">';
    if (mycrms_level() <= 2) {
        echo '<a class="btn" href="' . esc_url(mycrms_url('automations/new')) . '">' . mycrms_icon('plus') . 'New Workflow</a> ';
    }
    if (mycrms_level() <= 2) { echo '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('automations/funnels')) . '">Funnels</a> '; }
    echo '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('automations/runs')) . '">Run Viewer</a></div></div>';
    mycrms_render_automation_health((array) $rows);
    // With one pipeline there is nothing to choose, so neither the filter nor the column is shown.
    $pipes = mycrms_pipeline_options();
    $pipe = mycrms_pipeline_filter(mycrms_request_key($_GET, 'pipeline', ''));
    $only_of = static function ($w): string { $p = mycrms_graph_decode($w->graph_json)['trigger']['pipeline'] ?? ''; return is_string($p) ? $p : ''; };
    if ($pipe !== '') { $rows = array_filter((array) $rows, static fn($w) => in_array($only_of($w), ['', $pipe], true)); }
    if (count($pipes) > 1) {
        echo '<form class="filters card" method="get" action="' . esc_url(mycrms_url('automations')) . '"><label>Pipeline';
        mycrms_select('pipeline', $pipes, $pipe, 'All Pipelines');
        echo '</label><button class="btn" type="submit">Filter</button><a class="btn btn-ghost" href="' . esc_url(mycrms_url('automations')) . '">Reset</a></form>';
    }
    echo '<section class="card"><div class="table-wrap"><table class="table"><thead><tr><th>Workflow</th><th>Trigger</th>'
        . (count($pipes) > 1 ? '<th>Pipeline</th>' : '')
        . '<th>Status</th><th>Enrolled</th><th>Active</th><th>Completed</th><th>Exited</th><th>Failed</th><th>Actions</th></tr></thead><tbody>';
    foreach ($rows as $w) {
        echo '<tr><td><strong>' . esc_html($w->name) . '</strong><small>' . esc_html($w->description) . '</small></td>'
            . '<td><span class="badge">' . esc_html(mycrms_trigger_label((string) $w->trigger_type)) . '</span></td>'
            . (count($pipes) > 1 ? '<td>' . esc_html($only_of($w) === '' ? 'All pipelines' : ($pipes[$only_of($w)] ?? 'Deleted pipeline')) . '</td>' : '')
            . '<td class="wf-state"><span class="badge">' . esc_html(ucfirst($w->status)) . '</span><small>' . ($w->status === 'published' ? '' : 'Not running · ') . 'v' . (int) $w->version . '</small></td>'
            . '<td><a href="' . esc_url(mycrms_url('automations/runs', ['workflow'=>(int) $w->id])) . '">' . (int) $w->enrolled_runs . '</a></td>'
            . '<td>' . (int) $w->active_runs . '</td><td>' . (int) $w->completed_runs . '</td>'
            . '<td>' . (int) $w->exited_runs . '</td><td>' . (int) $w->failed_runs . '</td><td class="row-actions">';
        if (mycrms_level() <= 2) {
            echo '<a class="btn btn-small" href="' . esc_url(mycrms_url('automations/' . $w->id)) . '">Edit</a>';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="inline-form">'
                . '<input type="hidden" name="action" value="mycrms_workflow_status">'
                . '<input type="hidden" name="workflow_id" value="' . (int) $w->id . '">';
            wp_nonce_field('mycrms_workflow_status');
            $invalid = $w->status === 'published' ? [] : mycrms_validate_graph(mycrms_graph_decode($w->graph_json));
            echo '<button class="btn btn-small btn-ghost" name="status" value="'
                . ($w->status === 'published' ? 'paused' : 'published') . '" type="submit"'
                . ($invalid ? ' disabled title="' . esc_attr(implode(' ', $invalid)) . '"' : '') . '>'
                . ($w->status === 'published' ? 'Pause' : 'Activate') . '</button></form>';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="inline-form">'
                . '<input type="hidden" name="action" value="mycrms_workflow_duplicate">'
                . '<input type="hidden" name="workflow_id" value="' . (int) $w->id . '">';
            wp_nonce_field('mycrms_workflow_duplicate');
            echo '<button class="btn btn-small btn-ghost" type="submit">Duplicate</button></form>';
        } else {
            echo '<span class="muted">Team runs only</span>';
        }
        echo '</td></tr>';
    }
    echo '</tbody></table></div></section>';
    if (mycrms_level() <= 2) { mycrms_render_templates(); }
    // Smart lists + routing report + device pairing summary
    $smart = mycrms_level() <= 2 ? $wpdb->get_results('SELECT * FROM ' . mycrms_table('smart_lists') . ' ORDER BY id DESC LIMIT 20') : [];
    echo '<div class="grid-2"><section class="card"><h2>Smart Lists' . mycrms_help('auto.smartlist') . '</h2>';
    if (!$smart) { echo '<p class="muted">No smart lists yet. Name one, pick its filters in the form below, then save.</p>'; }
    foreach ($smart as $list) {
        echo '<div class="list-row"><div><strong>' . esc_html($list->name) . '</strong><small>'
            . esc_html($list->filters_json) . '</small></div></div>';
    }
    if (mycrms_level() <= 2) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'
            . '<input type="hidden" name="action" value="mycrms_save_smart_list">';
        wp_nonce_field('mycrms_save_smart_list');
        echo '<label>Smart List Name<input name="name" required placeholder="Meta leads in Mumbai"></label>'
            . '<label>Stage'; mycrms_stage_select('stage',mycrms_stages(),'','Any Stage'); echo '</label>'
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
    $stash = mycrms_workflow_stash_take((int) ($workflow->id ?? 0));
    if ($stash) { $graph = $stash['graph']; }
    $name_value = $stash ? $stash['name'] : ($workflow->name ?? '');
    $desc_value = $stash ? $stash['description'] : ($workflow->description ?? '');
    mycrms_automation_assets();
    echo '<div class="page-head"><div><h1>' . ($workflow ? 'Edit Workflow' : 'New Workflow') . '</h1>'
        . '<p class="subtitle">Visual workflow: press + on a line to insert a step, + at a branch end to add one, click a step to edit, drag to move, Ctrl+scroll to zoom. Always Dry Run before Publish.</p></div><a class="btn btn-ghost" href="'
        . esc_url(mycrms_url('automations')) . '">Back</a></div>';
    if ($stash && !empty($stash['trace'])) { mycrms_render_trace($stash['trace'], $stash['lead_name']); }
    // A stash that matches what is saved is not an unsaved change.
    $unsaved = $stash && (!$workflow || $stash['name'] !== $workflow->name || $stash['description'] !== (string) $workflow->description
        || !mycrms_same_graph($stash['graph'], $workflow->graph_json));
    echo '<form class="card" method="post" action="' . esc_url(admin_url('admin-post.php')) . '" id="workflow-form" data-saved="' . (int) (bool) $workflow
        . '" data-status="' . esc_attr($workflow->status ?? '') . '" data-unsaved="' . (int) $unsaved . '">'
        . '<input type="hidden" name="action" value="mycrms_save_workflow">'
        . '<input type="hidden" name="workflow_id" value="' . (int) ($workflow->id ?? 0) . '">';
    wp_nonce_field('mycrms_save_workflow');
    echo '<div class="form-grid"><label>Workflow Name <span class="required">*</span><input name="name" required value="'
        . esc_attr($name_value) . '"></label>'
        . '<label>Description<input name="description" value="' . esc_attr($desc_value) . '"></label>';
    $only = mycrms_graph_decode($graph)['trigger']['pipeline'] ?? '';
    $only = is_string($only) ? $only : '';
    if (count(mycrms_pipelines()) > 1 || $only !== '') {
        $choices = mycrms_pipeline_options();
        if ($only !== '' && !isset($choices[$only])) { $choices[$only] = 'Deleted pipeline'; }
        echo '<label>Only for pipeline'; mycrms_select('trigger_pipeline', $choices, $only, 'All pipelines'); echo '</label>';
    }
    echo '</div>';
        echo '<div class="flow-toolbar"><label>Add Step<select id="new-node-type">';
    foreach (array_merge(...array_values(mycrms_node_registry())) as $type) {
        echo '<option value="' . esc_attr($type) . '">' . esc_html(ucfirst(str_replace(['followup','whatsapp','_'],['follow-up','WhatsApp',' '],$type))) . '</option>';
    }
    echo '</select></label><button class="btn btn-ghost" type="button" id="add-node">Add Step</button><button class="btn btn-ghost" type="button" id="arrange-nodes">Auto-arrange</button></div>';
    echo '<div class="flow-canvas" id="flow-canvas" data-registry="' . esc_attr(wp_json_encode(mycrms_node_registry())) . '" data-stages="' . esc_attr(wp_json_encode(mycrms_stage_choices())) . '" data-stage-groups="' . esc_attr(wp_json_encode(array_values(array_map(static fn($p) => ['label'=>(string) $p['name'],'stages'=>array_column($p['stages'], 'label', 'key')], mycrms_pipelines())))) . '" data-sources="' . esc_attr(wp_json_encode(mycrms_sources())) . '" data-fields="' . esc_attr(wp_json_encode(mycrms_updatable_fields())) . '"></div>';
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
add_action('admin_post_mycrms_mark_notifications_read', function () {
    mycrms_check_nonce('mycrms_mark_notifications_read');
    global $wpdb;
    $wpdb->update(mycrms_table('notifications'),['is_read'=>1],['user_id'=>get_current_user_id()]);
    mycrms_back('notifications','All notifications marked read.'); // the bell panel posts from any page
});
add_action('admin_post_mycrms_save_workflow', function () {
    mycrms_check_nonce('mycrms_save_workflow');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager can edit workflows.'); }
    global $wpdb;
    $id = (int) ($_POST['workflow_id'] ?? 0);
    $name = substr(mycrms_request_text($_POST,'name'),0,190);
    $raw = is_string($_POST['graph_json'] ?? null) ? substr(wp_unslash($_POST['graph_json']),0,200000) : '';
    $graph = mycrms_graph_decode($raw);
    // The "Only for pipeline" box wins over the JSON; it is absent when there is nothing to choose.
    if (isset($_POST['trigger_pipeline']) && is_array($graph['trigger'] ?? null)) {
        $only = mycrms_request_key($_POST, 'trigger_pipeline');
        if ($only !== (string) ($graph['trigger']['pipeline'] ?? '')) {
            if ($only === '') { unset($graph['trigger']['pipeline']); } else { $graph['trigger']['pipeline'] = $only; }
            $raw = (string) wp_json_encode($graph);
        }
    }
    $errors = $graph ? mycrms_validate_graph($graph) : ['The graph JSON is not valid.'];
    $action = mycrms_request_key($_POST,'save_action','save');
    $back = $id ? 'automations/' . $id : 'automations/new';
    // Keep what the user typed whenever we return without saving.
    $stash = ['id'=>$id,'name'=>$name,'description'=>mycrms_request_textarea($_POST,'description'),'graph'=>$raw];
    if ($name === '' || $errors) {
        mycrms_workflow_stash($stash);
        mycrms_notice_redirect($back, $name === '' ? 'Workflow name is required.' : implode(' ',$errors),true);
    }
    if ($action === 'validate') {
        mycrms_workflow_stash($stash);
        mycrms_notice_redirect($back,'Workflow is valid.');
    }
    if ($action === 'test') {
        [$where, $args] = mycrms_scope_where('l'); // only a lead this user may see: its name is shown on the screen
        $lead = mycrms_get_lead((int) $wpdb->get_var(mycrms_bot_sql('SELECT l.id FROM ' . mycrms_table('leads') . " l WHERE $where ORDER BY l.id DESC LIMIT 1", $args)));
        if (!$lead) {
            mycrms_workflow_stash($stash);
            mycrms_notice_redirect($back,'Dry run needs at least one lead. No side effects were created.',true);
        }
        mycrms_workflow_stash($stash + ['trace'=>mycrms_trace_graph($graph,$lead),'lead_name'=>(string) $lead->name]);
        $only = (string) ($graph['trigger']['pipeline'] ?? '');
        $skipped = $only !== '' && mycrms_stage_pipeline((string) $lead->stage) !== $only;
        mycrms_notice_redirect($back,'Dry run complete. No side effects were created.'
            . ($skipped ? ' Note: the test lead is not in the chosen pipeline, so this workflow would not enrol it.' : ''));
    }
    if (($action === 'pause' || $action === 'publish') && !$id) {
        mycrms_workflow_stash($stash);
        mycrms_notice_redirect($back,'Save the workflow before ' . ($action === 'pause' ? 'pausing' : 'publishing') . ' it.',true);
    }
    $status = $action === 'publish' ? 'published' : ($action === 'pause' ? 'paused' : 'draft');
    $graph = mycrms_funnel_sync_entry($graph);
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
    if (!empty(mycrms_graph_decode($workflow->graph_json)['funnel']) && str_contains((string) wp_get_referer(), 'automations/funnels')) {
        mycrms_notice_redirect('automations/funnels','Funnel ' . $status . ': ' . $workflow->name,false,['id'=>$id]);
    }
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
    $data = ['visit_feedback'=>mycrms_request_textarea($_POST,'visit_feedback'),'updated_at'=>mycrms_now()];
    // Callers have no booking access: their save leaves the checklist and Archived as they are.
    if (!mycrms_is_caller()) {
        $data['booking_checklist'] = wp_json_encode($checklist);
        $data['archived'] = !empty($_POST['archived']) ? 1 : 0;
    }
    $result = $wpdb->update(mycrms_table('leads'),$data,['id'=>$lead->id]);
    if ($result === false) {
        mycrms_notice_redirect('leads/' . $lead->id,mycrms_db_error('lead details update') ?: 'Could not save.',true);
    }
    mycrms_log_activity((int) $lead->id,'update','Visit feedback / booking checklist updated');
    mycrms_notice_redirect('leads/' . $lead->id,'Lead details saved.');
});
add_action('admin_post_mycrms_manual_enroll', function () {
    mycrms_check_nonce('mycrms_manual_enroll');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager can manually enroll leads.'); }
    $lead_id = (int) ($_POST['lead_id'] ?? 0); $lead = mycrms_get_lead($lead_id);
    if (!$lead || !mycrms_can_edit_lead($lead)) { wp_die('Cannot edit that lead.'); }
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
    if ($for && $for !== $uid && mycrms_can_pair_for($for)) { $uid = $for; }
    $code = strtoupper(wp_generate_password(8,false,false));
    $label = mb_substr(mycrms_request_text($_POST, 'device_label', 'Android phone'),0,60) ?: 'Android phone';
    $wpdb->insert(mycrms_table('devices'),[
        'user_id'=>$uid,'name'=>$label,'platform'=>'android',
        'pairing_code_hash'=>hash('sha256',$code),
        'pairing_expires_at'=>date('Y-m-d H:i:s',current_time('timestamp') + 15 * MINUTE_IN_SECONDS),
        'status'=>'pending','created_at'=>mycrms_now(),'updated_at'=>mycrms_now()]);
    mycrms_audit('device_pairing_code_created','device',(int) $wpdb->insert_id,'For user #' . $uid);
    set_transient('mycrms_pair_show_' . get_current_user_id(), $code, 15 * MINUTE_IN_SECONDS);
    mycrms_notice_redirect('call-app','Pairing code created. It is valid for 15 minutes and can be used once.');
});

/**
 * The approved template, in the lead's language when Meta has it. Meta has a code for Hindi but none for Hinglish,
 * so Hinglish leads get the default one. Error 132001 (no such translation) means nothing was sent.
 */
function mycrms_whatsapp_post_template($lead): array {
    $settings = mycrms_settings();
    $default = (string) $settings['whatsapp_template_language'];
    $code = mycrms_language_key((string) ($lead->preferred_language ?? '')) === 'hi' ? 'hi' : $default;
    $send = static fn(string $language): array => mycrms_whatsapp_api_request('POST', $settings['whatsapp_phone_number_id'] . '/messages', [
        'messaging_product'=>'whatsapp',
        'to'=>mycrms_whatsapp_number((string) ($lead->whatsapp ?: $lead->phone)),
        'type'=>'template',
        'template'=>['name'=>$settings['whatsapp_template_name'],
            'language'=>['code'=>$language],
            'components'=>[['type'=>'body','parameters'=>[['type'=>'text','text'=>$lead->name]]]]],
    ]);
    $result = $send($code);
    if ($code !== $default && !$result['ok'] && (int) ($result['data']['error']['code'] ?? 0) === 132001) { $result = $send($default); }
    return $result;
}
function mycrms_whatsapp_send_template($lead): array {
    $settings = mycrms_settings();
    $result = mycrms_whatsapp_post_template($lead);
    if (!$result['ok']) {
        mycrms_log_activity((int) $lead->id,'whatsapp','WhatsApp API template failed',$result['message']);
        // No 'code' means no answer from Meta (timeout): the message may still have gone.
        return ['ok'=>false,'unknown'=>!isset($result['code']),'message'=>'WhatsApp API send failed: ' . $result['message']];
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
            'send_whatsapp_template','notify','add_note','update_field','enroll_workflow','remove_workflow','webhook'],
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
    return array_merge($errors, mycrms_validate_automation_extras($graph));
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
                $node('email_price','send_email',['category'=>'marketing','subject'=>'New options within your budget','body'=>'Hi {name}, we have fresh options that may fit your budget. Reply to this email or call us.','allow_closed'=>'1'],'task_price'),
                $node('task_price','create_followup',['title'=>'Rejected rescue: price review','days'=>1,'allow_closed'=>'1'],'done'),
                $node('wait_timing','wait_delay',['days'=>60],'task_timing'),
                $node('task_timing','create_followup',['title'=>'Rejected rescue: timing check','days'=>0,'allow_closed'=>'1'],'done'),
                $node('chase_wait','wait_delay',['days'=>2],'chase_task'),
                $node('chase_task','create_followup',['title'=>'No-response chase call','days'=>0,'allow_closed'=>'1'],'done'),
                $node('wait_cooling','wait_delay',['days'=>90],'cooling_email'),
                $node('cooling_email','send_email',['allow_closed'=>'1','category'=>'marketing','subject'=>'Still looking for a property?','body'=>'Hi {name}, checking in after a break. We can share updated options whenever you are ready.'],'done'),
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
/**
 * One-time repair for already-seeded "Rejected Rescue" workflows (and copies of the template): their actions
 * run on rejected leads, so without allow_closed every action was skipped. Opt-out checks still apply.
 */
function mycrms_fix_rescue_preset(): void {
    if (get_option('mycrms_rescue_fix')) { return; }
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare('SELECT id, graph_json FROM ' . mycrms_table('workflows')
        . ' WHERE name LIKE %s', $wpdb->esc_like('Rejected Rescue') . '%'));
    if ($wpdb->last_error !== '') { return; } // table not ready: try again on a later request
    $ids = ['email_price','task_price','task_timing','chase_task','cooling_email'];
    foreach ((array) $rows as $row) {
        $graph = mycrms_graph_decode($row->graph_json);
        $changed = false;
        foreach ((array) ($graph['nodes'] ?? []) as $i => $node) {
            if (!in_array($node['id'] ?? '', $ids, true) || isset($node['config']['allow_closed'])) { continue; }
            $graph['nodes'][$i]['config']['allow_closed'] = '1';
            $changed = true;
        }
        if ($changed) {
            $wpdb->update(mycrms_table('workflows'), ['graph_json'=>wp_json_encode($graph),'updated_at'=>mycrms_now()], ['id'=>(int) $row->id]);
        }
    }
    update_option('mycrms_rescue_fix', 1);
}
add_action('init', 'mycrms_fix_rescue_preset', 20);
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
    mycrms_alert_bell($uid, $title, $body, $lead_id); // free WhatsApp alert (inc/notify.php)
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
        // 'unique' keeps two different tags added in the same minute from being treated as one event.
        do_action('mycrms_event', 'tag_added', $lead_id, ['tag'=>$tag,'unique'=>$tag . '_' . current_time('Y-m-d-H-i')]);
    }
}
function mycrms_remove_tag(int $lead_id, string $tag): void {
    global $wpdb;
    $wpdb->delete(mycrms_table('lead_tags'), ['lead_id'=>$lead_id,'tag'=>sanitize_key($tag)]);
}
/** Fills the shortcodes of a text from a lead. The list: mycrms_shortcodes(). */
function mycrms_placeholder(string $text, $lead): string { return strtr($text, mycrms_shortcode_map($lead)); }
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
            . ' WHERE assigned_to=%d AND stage NOT IN (' . mycrms_sql_stages(mycrms_closed_stages()) . ')', $uid));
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
    $since = date('Y-m-d H:i:s', current_time('timestamp') - 7 * DAY_IN_SECONDS);
    // A marketing message still waiting in the WhatsApp Queue counts too, or two campaigns could both reach the lead.
    return (int) $wpdb->get_var($wpdb->prepare('SELECT (SELECT COUNT(*) FROM ' . mycrms_table('activities')
        . " WHERE lead_id=%d AND type='automation_message' AND created_at>=%s) + (SELECT COUNT(*) FROM " . mycrms_table('wa_queue')
        . " WHERE lead_id=%d AND category='marketing' AND status='pending')", // however old: it can still be sent
        $lead_id, $since, $lead_id)) > 0;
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
    $only = (string) ($graph['trigger']['pipeline'] ?? '');
    if ($only !== '' && mycrms_stage_pipeline((string) $lead->stage) !== $only) {
        return ['ok'=>false,'message'=>'This workflow is only for the "' . (mycrms_pipeline_options()[$only] ?? $only) . '" pipeline.'];
    }
    $event_key = hash('sha256', $workflow_id . '|' . $lead_id . '|' . ($context['event_key'] ?? wp_generate_uuid4()));
    // A run started by hand on a rejected lead must also stop when the rejection is reversed.
    if (in_array($lead->stage, mycrms_rejected_stages(), true)) { $context['stage'] ??= $lead->stage; }
    if ($dry_run) {
        $trace = mycrms_trace_graph($graph,$lead,$context);
        return ['ok'=>true,'trace'=>$trace,'message'=>'Dry run valid: ' . count($trace) . ' steps. No side effects were created.'];
    }
    // Re-entry cooldown: one active/recent run per workflow+lead in 24 hours unless event key differs by trigger event.
    $recent = $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . mycrms_table('workflow_runs')
        . " WHERE workflow_id=%d AND lead_id=%d AND status IN ('running','waiting','waiting_event')",
        $workflow_id,$lead_id));
    if ($recent > 0 && empty($context['allow_reentry'])) {
        return ['ok'=>false,'message'=>'Lead is already active in this workflow.'];
    }
    if (empty($context['allow_reentry']) && ($blocked = mycrms_reentry_block($graph,$workflow_id,$lead_id)) !== '') {
        return ['ok'=>false,'message'=>$blocked];
    }
    // Checked here as well as by the unique key, so a repeated trigger stays quiet even on an older table.
    if ($wpdb->get_var($wpdb->prepare('SELECT id FROM ' . mycrms_table('workflow_runs') . ' WHERE event_key=%s LIMIT 1', $event_key))) {
        return ['ok'=>false,'message'=>'Duplicate event ignored by idempotency key.'];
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
    if (mycrms_goal_reached((string) $goal_stage, (string) $lead->stage) && $steps > 0) {
        $wpdb->update(mycrms_table('workflow_runs'),
            ['status'=>'completed','completed_at'=>mycrms_now(),'updated_at'=>mycrms_now()],['id'=>$run_id]);
        mycrms_step_log($run_id,$current,'goal','completed','Goal stage reached: ' . $goal_stage);
        return;
    }
    // Waiting runs must not message a lead whose situation changed: a cancelled site visit, or a rejection
    // that was reversed. Checked here so every way of changing the stage is covered.
    $stale = '';
    $types = array_column((array) ($graph['nodes'] ?? []), 'type');
    $by_hand = preg_match('/^(manual|enroll)_/', (string) ($context['event_key'] ?? ''));
    // A graph that waits for a no-show or a stage change is meant to carry on after the stage moves.
    $expects_move = in_array('change_stage', $types, true)
        || array_intersect(['site_visit_no_show','stage_changed'], array_column(array_column((array) ($graph['nodes'] ?? []), 'config'), 'event'));
    if (!$by_hand && !$expects_move && $workflow->trigger_type === 'site_visit_scheduled'
        && !in_array($lead->stage, ['site_visit_scheduled','site_visit_done'], true)) {
        $stale = 'Site visit no longer scheduled.';
    } elseif (!in_array('change_stage', $types, true) && in_array($context['stage'] ?? '', mycrms_rejected_stages(), true)
        && (!in_array($lead->stage, mycrms_rejected_stages(), true) || !empty($lead->archived))
        && array_filter(array_column(array_column((array) $graph['nodes'], 'config'), 'allow_closed'))) {
        $stale = 'Lead is no longer rejected.'; // applies to runs started by hand too
    }
    if ($stale !== '') {
        // Free the event key: restoring the same visit time must be able to enrol again.
        $wpdb->update(mycrms_table('workflow_runs'),
            ['status'=>'exited','event_key'=>$run->event_key . '_x' . $run_id,'completed_at'=>mycrms_now(),'updated_at'=>mycrms_now()],['id'=>$run_id]);
        mycrms_step_log($run_id,$current,'end','exited',$stale);
        return;
    }
    if (!empty($graph['stop_on_optout']) && mycrms_is_opted_out($lead)) { // funnels stop for good when the lead opts out
        $wpdb->update(mycrms_table('workflow_runs'),
            ['status'=>'exited','completed_at'=>mycrms_now(),'updated_at'=>mycrms_now()],['id'=>$run_id]);
        mycrms_step_log($run_id,$current,'end','exited','Lead opted out.');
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
                if (!empty($config['business_hours'])) { $when = mycrms_business_time(max($when, current_time('timestamp'))); }
                if ($when > current_time('timestamp') + 30) {
                    $wpdb->update(mycrms_table('workflow_runs'),[
                        'status'=>'waiting','current_node'=>$next,'step_count'=>$steps,
                        'next_run_at'=>date('Y-m-d H:i:s',$when),'updated_at'=>mycrms_now()],['id'=>$run_id]);
                    mycrms_step_log($run_id,$current,$type,'waiting','Resume at ' . date('Y-m-d H:i:s',$when));
                    return;
                }
                mycrms_step_log($run_id,$current,$type,'completed','Wait already elapsed.');
                // "A day before" a visit booked for this evening is too late: drop that message, do not send it at once.
                $offset = (int) ($config['offset_hours'] ?? 0) * HOUR_IN_SECONDS;
                if ($type === 'wait_until' && $offset < 0 && strtotime((string) ($lead->$field ?? ''))
                    && $when < current_time('timestamp') - min(12 * HOUR_IN_SECONDS, intdiv(-$offset, 2))
                    && in_array($nodes[$next]['type'] ?? '', ['send_email','send_whatsapp_template','notify'], true)) {
                    mycrms_step_log($run_id,$next,$nodes[$next]['type'],'completed','Skipped: too late for this reminder.');
                    $next = (string) ($nodes[$next]['next'] ?? '');
                }
            } elseif (in_array($type, ['send_email','send_whatsapp_template'], true) && ($context['quiet_node'] ?? '') === $current
                && preg_match('/^followup_(?:due|overdue)_(\d+)_/', (string) ($context['event_key'] ?? ''), $fm)
                && $wpdb->get_var($wpdb->prepare('SELECT status FROM ' . mycrms_table('followups') . ' WHERE id=%d', (int) $fm[1])) !== 'pending') {
                mycrms_step_log($run_id,$current,$type,'completed','Skipped: the follow-up was closed while waiting for 9am.');
            } else {
                $message = mycrms_execute_action($type,$config,$lead,$workflow,$run,$context);
                if (str_starts_with($message,'WAIT:')) {
                    $seconds = (int) substr($message,5);
                    $context['quiet_node'] = $current;
                    $wpdb->update(mycrms_table('workflow_runs'),[
                        'status'=>'waiting','current_node'=>$current,'step_count'=>$steps - 1,'context_json'=>wp_json_encode($context),
                        'next_run_at'=>date('Y-m-d H:i:s',current_time('timestamp') + $seconds),
                        'updated_at'=>mycrms_now()],['id'=>$run_id]);
                    mycrms_step_log($run_id,$current,$type,'waiting','Quiet hours: rescheduled.');
                    return;
                }
                mycrms_step_log($run_id,$current,$type,'completed',$message);
                if (str_ends_with($message, 'failed.')) { mycrms_speed_run_failed((int) $lead->id, $workflow, $message); }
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
            if ($status === 'failed') { mycrms_speed_run_failed((int) $lead->id, $workflow, $e->getMessage()); }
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
        && (mycrms_is_closed_stage((string) $lead->stage) || !empty($lead->archived))) {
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
            $title = mycrms_placeholder((string) ($config['title'] ?? 'Automation follow-up'),$lead);
            mycrms_create_followup((int) $lead->id,$owner,$due,$title);
            if ($workflow->trigger_type === 'followup_overdue') { mycrms_mark_escalation_task((int) $lead->id,$due,$title); }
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
            if (!empty($config['message'])) { // a funnel step with its own text: always queued for a person, never a paid template
                return mycrms_wa_queue_add($lead, 'custom', $category, (int) $lead->assigned_to ?: (int) $workflow->created_by,
                    mycrms_placeholder((string) $config['message'], $lead), 0, 'w' . (int) $workflow->id . ':' . sanitize_key((string) ($config['ref'] ?? '')));
            }
            if (mycrms_wa_paid() && mycrms_whatsapp_connected()) {
                $result = mycrms_whatsapp_send_template($lead);
                if ($category === 'marketing' && ($result['ok'] || !empty($result['unknown']))) {
                    mycrms_log_activity((int) $lead->id,'automation_message','Automation WhatsApp template');
                }
                return $result['message'];
            }
            return mycrms_wa_queue_add($lead, mycrms_wa_step_template($config, $workflow), $category,
                (int) $lead->assigned_to ?: (int) $workflow->created_by);
        case 'notify':
            $title = mycrms_placeholder((string) ($config['title'] ?? 'Automation alert'),$lead);
            $body = mycrms_placeholder((string) ($config['body'] ?? ''),$lead);
            $target = sanitize_key((string) ($config['target'] ?? 'assignee'));
            if ($target === 'managers') {
                foreach (get_users(['role__in'=>['crm_owner','crm_manager','administrator']]) as $u) {
                    $narrow = mycrms_access_scope((int) $u->ID);
                    if ($narrow !== null && !mycrms_access_scope_allows($narrow, $lead, (int) $u->ID)) { continue; }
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
        case 'update_field':
            return mycrms_action_update_field($config,$lead);
        case 'enroll_workflow':
            $result = mycrms_enroll((int) ($config['workflow_id'] ?? 0),(int) $lead->id,
                ['event_key'=>'enroll_' . $run->id . '_' . ($config['workflow_id'] ?? 0)],(int) $run->depth + 1);
            return $result['message'];
        case 'remove_workflow':
            $wpdb->update(mycrms_table('workflow_runs'),
                ['status'=>'exited','completed_at'=>mycrms_now(),'updated_at'=>mycrms_now()],
                ['workflow_id'=>(int) ($config['workflow_id'] ?? 0),'lead_id'=>$lead->id,'status'=>'waiting']); // finished runs keep their history
            $wpdb->update(mycrms_table('workflow_runs'),
                ['status'=>'exited','completed_at'=>mycrms_now(),'updated_at'=>mycrms_now()],
                ['workflow_id'=>(int) ($config['workflow_id'] ?? 0),'lead_id'=>$lead->id,'status'=>'waiting_event']);
            return 'Removed from workflow.';
        case 'webhook':
            $url = esc_url_raw((string) ($config['url'] ?? ''));
            $allow = array_filter(array_map('trim', explode(',', (string) get_option('mycrm_webhook_allowlist',''))));
            if (!$url || !str_starts_with($url, 'https://') || !$allow || !in_array(wp_parse_url($url,PHP_URL_HOST),$allow,true)) {
                return 'Webhook blocked: needs an https URL and a host in the allow-list (Settings → Webhooks).';
            }
            // No redirects: an allowed host must not be able to forward the call to a host outside the allow-list.
            $response = wp_safe_remote_post($url,['timeout'=>10,'redirection'=>0,'headers'=>['Content-Type'=>'application/json'],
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
            if (mycrms_goal_reached((string) ($graph['goal']['stage'] ?? ''), (string) $lead->stage)) {
                $wpdb->update(mycrms_table('workflow_runs'),
                    ['status'=>'completed','completed_at'=>mycrms_now(),'updated_at'=>mycrms_now()],['id'=>$run->id]);
                mycrms_step_log((int) $run->id,'goal','goal','completed','Goal reached via ' . $event);
            }
        }
    }
    // A new visit time replaces the reminders still waiting on the old one.
    if ($event === 'site_visit_scheduled') {
        $context['visit_key'] = (string) ($context['event_key'] ?? '');
        $old_runs = $wpdb->get_results($wpdb->prepare('SELECT r.id, r.context_json FROM ' . mycrms_table('workflow_runs')
            . ' r JOIN ' . mycrms_table('workflows') . " w ON w.id=r.workflow_id WHERE r.lead_id=%d AND w.trigger_type='site_visit_scheduled'"
            . " AND r.status IN ('waiting','waiting_event')",$lead_id));
        foreach ((array) $old_runs as $old) {
            $old_context = json_decode((string) $old->context_json, true) ?: [];
            if (($old_context['visit_key'] ?? $old_context['event_key'] ?? '') === $context['visit_key']) { continue; }
            $wpdb->update(mycrms_table('workflow_runs'),
                ['status'=>'exited','completed_at'=>mycrms_now(),'updated_at'=>mycrms_now()],['id'=>$old->id]);
            mycrms_step_log((int) $old->id,'','end','exited','Site visit rescheduled.');
            $context['event_key'] = $context['visit_key'] . '_' . time(); // moving back to an earlier time must enrol again
        }
    }
    $workflows = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mycrms_table('workflows')
        . " WHERE status='published' AND trigger_type=%s",$event));
    foreach ($workflows as $workflow) {
        if (!mycrms_funnel_accepts($workflow, $context)) { continue; }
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
    // Each recovery counts as an attempt, so a step that always crashes fails after 3 instead of repeating its sends.
    // (MySQL applies SET left to right: status reads the old attempts value.)
    $wpdb->query($wpdb->prepare('UPDATE ' . mycrms_table('workflow_runs')
        . " SET status=IF(attempts>=2,'failed','waiting'), attempts=attempts+1, next_run_at=%s WHERE status='running' AND updated_at<%s",
        mycrms_now(), date('Y-m-d H:i:s', current_time('timestamp') - 600)));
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
    // Nothing listens for follow-up events unless an automation uses them: skip the per-row queries.
    $listens = $wpdb->get_var('SELECT id FROM ' . mycrms_table('workflows')
            . " WHERE status='published' AND trigger_type IN ('followup_due','followup_overdue') LIMIT 1")
        || $wpdb->get_var('SELECT id FROM ' . mycrms_table('workflow_runs')
            . " WHERE status='waiting_event' AND wait_event IN ('followup_due','followup_overdue') LIMIT 1");
    if (!$listens) { return; }
    // Newly due first, then older overdue rows in rotation, so a large backlog cannot block new ones.
    $hour_ago = date('Y-m-d H:i:s', current_time('timestamp') - HOUR_IN_SECONDS);
    $followups = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mycrms_table('followups')
        . " WHERE status='pending' AND title NOT LIKE %s AND due_at<=%s AND due_at>%s ORDER BY due_at DESC LIMIT 100",'Site visit — %',mycrms_now(),$hour_ago));
    $cursor = (int) get_option('mycrms_fu_tick_cursor', 0);
    $older = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mycrms_table('followups')
        . " WHERE status='pending' AND title NOT LIKE %s AND due_at<=%s AND id>%d ORDER BY id LIMIT 100",'Site visit — %',$hour_ago,$cursor));
    update_option('mycrms_fu_tick_cursor', count((array) $older) === 100 ? (int) end($older)->id : 0, false);
    $own_tasks = array_map('intval', (array) get_option('mycrms_escalation_fups', []));
    foreach (array_merge((array) $followups, (array) $older) as $f) {
        $event = strtotime($f->due_at) < current_time('timestamp') - HOUR_IN_SECONDS ? 'followup_overdue' : 'followup_due';
        // A task created by an escalation must not escalate again, or it breeds tasks for ever.
        if ($event === 'followup_overdue' && in_array((int) $f->id, $own_tasks, true)) { continue; }
        // Overdue fires once per follow-up and due time (rescheduling re-arms it); due stays keyed by day.
        do_action('mycrms_event',$event,(int) $f->lead_id,
            ['event_key'=>$event . '_' . $f->id . '_' . ($event === 'followup_overdue' ? strtotime($f->due_at) : current_time('Y-m-d')),'unique'=>$f->id]);
    }
});
/** Remember a task made by a "follow-up overdue" workflow. Ids, not titles: manual follow-ups may share a title. */
function mycrms_mark_escalation_task(int $lead_id, string $due, string $title): void {
    global $wpdb;
    $id = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . mycrms_table('followups')
        . " WHERE lead_id=%d AND due_at=%s AND status='pending' AND title=%s ORDER BY id DESC LIMIT 1", $lead_id, $due, $title));
    if (!$id) { return; }
    $ids = (array) get_option('mycrms_escalation_fups', []);
    $ids[] = $id;
    update_option('mycrms_escalation_fups', array_slice(array_values(array_unique($ids)), -5000), false);
}
// The tick is scheduled on activation only; put it back if the cron entry is ever lost.
add_action('init', function (): void {
    if (!wp_next_scheduled('mycrms_automation_tick')) { wp_schedule_event(time() + 60,'mycrms_minute','mycrms_automation_tick'); }
}, 20);

add_action('rest_api_init', function () {
    register_rest_route('mycrm/v1', '/leads/capture', [
        'methods'=>'POST',
        'permission_callback'=>function (WP_REST_Request $req) {
            $given = (string) $req->get_header('X-CRM-Key');
            $expected = (string) mycrms_settings()['webhook_key'];
            // Failed keys are throttled per sender and minute. WordPress can call this twice per request, so count once.
            static $counted = false;
            $bad_key = 'mycrms_hook_bad_' . substr(hash_hmac('sha256', mycrms_client_ip(), wp_salt()), 0, 24) . '_' . intdiv(time(), MINUTE_IN_SECONDS);
            $bad = (int) get_transient($bad_key);
            // A valid key is never throttled: senders behind one proxy share an IP.
            if ($expected !== '' && $given !== '' && hash_equals($expected, $given)) { return true; }
            if ($bad >= 20) { return new WP_Error('mycrms_rate_limit', 'Rate limit exceeded.', ['status'=>429]); }
            if (!$counted) { $counted = true; set_transient($bad_key, $bad + 1, MINUTE_IN_SECONDS); }
            return false;
        },
        'callback'=>function (WP_REST_Request $req) {
            global $wpdb;
            $ip = mycrms_client_ip();
            // The minute is part of the key, so the window resets even under steady traffic.
            $rate_key = 'mycrms_hook_' . substr(hash_hmac('sha256', $ip, wp_salt()), 0, 24) . '_' . intdiv(time(), MINUTE_IN_SECONDS);
            $count = (int) get_transient($rate_key);
            if ($count >= 120) { return new WP_REST_Response(['status'=>'error','message'=>'Rate limit exceeded.'], 429); }
            set_transient($rate_key, $count + 1, MINUTE_IN_SECONDS);
            $scalar = function (string $key) use ($req): string {
                $value = $req->get_param($key);
                return is_scalar($value) ? mb_substr(sanitize_text_field((string) $value), 0, 500) : '';
            };
            $name = mb_substr($scalar('name'), 0, 190); // mb_: a byte cut through Hindi text makes the insert fail
            [$phone, $alt_phone] = mycrms_intake_phones($scalar('phone'));
            $email = sanitize_email($scalar('email'));
            if ($name === '' || $phone === '') {
                if ($phone === '') { mycrms_intake_alert_no_phone('Old capture URL', ['Name'=>$name,'Phone sent'=>$scalar('phone'),'Email'=>$email,'Project'=>$scalar('product_interest'),'Message'=>$scalar('message')]); }
                return new WP_REST_Response(['status'=>'error','message'=>'A name and valid phone number are required.'], 422);
            }
            if ($scalar('email') !== '' && !is_email($email)) {
                return new WP_REST_Response(['status'=>'error','message'=>'Enter a valid email address.'], 422);
            }
            // Enquiry text, requirement fields and custom form answers, read the same way as /intake.
            $payload = $req->get_json_params() ?: $req->get_body_params();
            $payload = is_array($payload) ? $payload : [];
            $f = mycrms_intake_map($payload);
            [$columns, $bhk_note] = mycrms_intake_details($f);
            $notes = implode("\n", array_filter([sanitize_textarea_field($f['message'] ?? ''), $bhk_note, mycrms_intake_extras($payload)]));
            // Two deliveries of one number at the same moment must not both insert (same lock as /intake).
            $lock = 'mycrm_in_' . md5(mycrms_phone_key($phone));
            $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock));
            $dup = mycrms_find_duplicate($phone);
            if ($dup) {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
                // A repeat enquiry is a buying signal: keep the owner, but record it and tell them.
                $via = mycrms_sources()[mycrms_source_key($scalar('source'), 'website')] ?? 'Website';
                $asked = implode(' · ', array_filter(['Budget'=>$columns['budget'],'BHK'=>$columns['bhk'],'Location'=>$columns['preferred_location']]));
                $details = mycrms_intake_repeat_details($dup, ['name'=>$name,'alt_phone'=>$alt_phone,'email'=>$email,'city'=>mb_substr($scalar('city'), 0, 120),
                    'company'=>$columns['company'],'product_interest'=>mb_substr($scalar('product_interest') ?: sanitize_text_field($f['product_interest'] ?? ''), 0, 190)]);
                mycrms_log_activity((int) $dup->id, 'note', 'New enquiry from existing lead', 'Source: ' . $via . ($notes !== '' ? ' — ' . $notes : '') . ($asked !== '' ? ' · Requirement: ' . $asked : '') . $details);
                $wpdb->update(mycrms_table('leads'), ['last_activity_at'=>mycrms_now(),'updated_at'=>mycrms_now()], ['id'=>(int) $dup->id]);
                mycrms_intake_alert_repeat($dup, $via);
                do_action('mycrms_event', 'webhook_received', (int) $dup->id, ['event_key'=>'webhook_' . $dup->id . '_' . microtime(true)]);
                return new WP_REST_Response(['status'=>'duplicate','lead_id'=>(int) $dup->id], 200);
            }
            $source = mycrms_source_key($scalar('source'), 'other');
            $assigned = (int) $req->get_param('assigned_to');
            if ($assigned > 0) {
                $level = mycrms_user_level($assigned);
                if ($level < 1 || $level > 4 || get_user_meta($assigned, 'mycrm_active', true) === '0') {
                    return new WP_REST_Response(['status'=>'error','message'=>'assigned_to must be an active CRM sales user.'], 422);
                }
            }
            // Nobody named by the sender: assign by turn, the same way as Lead Sources.
            $fallback = false;
            if ($assigned <= 0 && mycrms_intake_assign_on()) {
                $pool = mycrms_intake_pool();
                $assigned = $pool ? mycrms_round_robin($pool, 'intake') : 0;
                if (!$assigned) { $assigned = mycrms_intake_owner(); $fallback = $assigned > 0; }
            }
            $opt_raw = $req->get_param('whatsapp_opt_in');
            $opt_in = $opt_raw === null ? 0 : (filter_var($opt_raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ? 1 : 0);
            $consent_status = $opt_raw === null ? 'unknown' : ($opt_in ? 'opted_in' : 'opted_out');
            $wpdb->insert(mycrms_table('leads'), ['name'=>$name,'phone'=>$phone,'whatsapp'=>$phone,
                'email'=>$email,'city'=>mb_substr($scalar('city'), 0, 120),
                'source'=>$source,'campaign'=>mb_substr($scalar('campaign'), 0, 190),
                'product_interest'=>mb_substr($scalar('product_interest') ?: sanitize_text_field($f['product_interest'] ?? ''), 0, 190),
                'notes'=>$notes] + $columns + [
                'whatsapp_opt_in'=>$opt_in,'whatsapp_consent_status'=>$consent_status,
                'whatsapp_consent_source'=>$opt_raw === null ? '' : 'lead_webhook',
                'whatsapp_consent_at'=>$opt_raw === null ? null : mycrms_now(),
                'stage'=>mycrms_entry_stage('', (bool) $assigned),'assigned_to'=>$assigned,
                'team_id'=>$assigned ? mycrms_team_id($assigned) : 0,
                'created_at'=>mycrms_now(),'updated_at'=>mycrms_now(),'last_activity_at'=>mycrms_now()] + mycrms_phone_keys($phone, $phone)
                + ($alt_phone !== '' && get_option('mycrms_phone_cols') ? ['alt_phone'=>$alt_phone,'alt_key'=>mycrms_phone_key($alt_phone)] : []));
            $id = (int) $wpdb->insert_id;
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
            if (!$id) { return new WP_REST_Response(['status'=>'error','message'=>'Lead could not be created.'], 500); }
            mycrms_log_activity($id, 'create', 'Lead captured via webhook', 'Source: ' . (mycrms_sources()[$source] ?? $source) . ($notes !== '' ? ' — ' . $notes : ''));
            mycrms_audit('lead_webhook_created', 'lead', $id, 'Source: ' . $source);
            do_action('mycrms_event', 'lead_created', $id, ['event_key'=>'lead_created_' . $id]);
            if ($assigned > 0) {
                do_action('mycrms_event', 'lead_assigned', $id, ['event_key'=>'lead_assigned_' . $id . '_' . $assigned]);
                if ($fallback) { mycrms_notify_user($assigned, 'Lead given to you: nobody else can take it', $name . ' came in via the old capture URL. No one is available to take turns. Check Lead Sources.', $id); }
                else { mycrms_notify_assigned($assigned, $id); }
            } else {
                mycrms_notify_user(mycrms_intake_owner(), 'New lead has no owner', $name . ' came in via the old capture URL. Open it and assign someone.', $id);
            }
            do_action('mycrms_event', 'webhook_received', $id, ['event_key'=>'webhook_' . $id . '_' . microtime(true)]);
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
                    mycrms_wa_note_inbound($value); // "Message received" in WhatsApp Setup
                    foreach ((array) ($value['messages'] ?? []) as $message) {
                        $from = sanitize_text_field((string) ($message['from'] ?? ''));
                        $mid = sanitize_text_field((string) ($message['id'] ?? ''));
                        if ($mid !== '') { $mk = 'mycrms_wam_' . md5($mid); if (get_transient($mk)) { continue; } set_transient($mk, 1, DAY_IN_SECONDS); } // Meta retries: handle each message once, also the first one, whose lead is made below
                        $lead = $from ? mycrms_find_duplicate($from) : null;
                        if (!$lead) { continue; }
                        $type = sanitize_key((string) ($message['type'] ?? 'text')) ?: 'text';
                        $text = sanitize_textarea_field((string) ($message['text']['body'] ?? $message['button']['text'] ?? $message['interactive']['button_reply']['title'] ?? $message['interactive']['list_reply']['title'] ?? $message[$type]['caption'] ?? ''));
                        if ($text === '') { $text = '[' . $type . ']'; } // a photo or voice note: never an empty line in the timeline
                        if (mycrms_bot_is_stop($text)) {
                            $wpdb->update(mycrms_table('leads'), ['whatsapp_opt_in'=>0,'whatsapp_consent_status'=>'opted_out','whatsapp_consent_source'=>'whatsapp_stop','whatsapp_consent_at'=>mycrms_now(),'updated_at'=>mycrms_now()], ['id'=>$lead->id]);
                            mycrms_log_activity((int) $lead->id, 'whatsapp', 'WhatsApp opt-out received', $text);
                        } else {
                            mycrms_log_activity((int) $lead->id, 'whatsapp', 'WhatsApp message received', mb_substr($text, 0, 1000));
                        }
                    }
                    mycrms_bot_webhook($value); // WhatsApp assistant (inc/bot.php)
                    mycrms_alert_webhook($value); // delivery ticks of team alerts (inc/notify.php)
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
    mycrms_phone_register_routes($device_auth); // WhatsApp queue for the phone app (inc/phone.php)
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
            $claimed = $wpdb->update(mycrms_table('devices'),[
                'token_hash'=>hash('sha256',$token),'pairing_code_hash'=>'','status'=>'active',
                'name'=>mb_substr(sanitize_text_field((string) $req->get_param('name')),0,190) ?: $device->name,
                'last_seen_at'=>mycrms_now(),'updated_at'=>mycrms_now()],['id'=>$device->id,'status'=>'pending']);
            if (!$claimed) { return new WP_REST_Response(['status'=>'error','message'=>'Invalid or expired pairing code.'],403); } // used by another phone meanwhile
            return ['status'=>'paired','device_id'=>(int) $device->id,'device_token'=>$token];
        }]);
    register_rest_route('mycrm/v1','/devices/heartbeat',[
        'methods'=>'POST','permission_callback'=>$device_auth,
        'callback'=>function (WP_REST_Request $req) {
            global $wpdb;
            $wpdb->update(mycrms_table('devices'),['last_seen_at'=>mycrms_now(),'updated_at'=>mycrms_now()],
                ['id'=>(int) $req->get_param('_device_id')]);
            return ['status'=>'ok','server_time'=>mycrms_now(),'lead_only_ok'=>true,'team_mode'=>mycrms_team_mode((int) $req->get_param('_device_user_id')),'config'=>mycrms_device_config()];
        }]);
    // "Disconnect" in the app: the phone ends its own token, so a copied token is useless afterwards.
    register_rest_route('mycrm/v1','/devices/disconnect',[
        'methods'=>'POST','permission_callback'=>$device_auth,
        'callback'=>function (WP_REST_Request $req) {
            global $wpdb;
            $id = (int) $req->get_param('_device_id');
            $done = $wpdb->update(mycrms_table('devices'),['status'=>'revoked','token_hash'=>'','pairing_code_hash'=>'','updated_at'=>mycrms_now()],['id'=>$id]);
            if ($done === false) { return new WP_REST_Response(['status'=>'error','message'=>'Could not disconnect. Try again.'],500); }
            mycrms_audit('device_revoked','device',$id,'Disconnected from the phone');
            return ['status'=>'disconnected'];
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
            $uid = (int) $req->get_param('_device_user_id');
            $at = mycrms_clean_dt(mycrms_device_time($req->get_param('called_at'))) ?: '';
            $lock = 'mycrms_devcall_' . $uid; // overlapping retries must not both pass the duplicate check
            $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,10)', $lock));
            $dup = null;
            if ($pcid !== '') { // idempotent: the app may retry the same call
                // Same user + id + time also covers a phone that was paired again (new device id).
                $dup = $wpdb->get_row($wpdb->prepare('SELECT id,lead_id FROM ' . mycrms_table('calls') . ' WHERE provider_call_id=%s AND (device_id=%d OR (user_id=%d AND called_at=%s)) LIMIT 1',
                    $pcid,(int) $req->get_param('_device_id'),$uid,$at));
            } elseif ($at !== '') { // no id: only an exact repeat (same second, same length, same lead) counts
                $match = mycrms_find_by_number($phone);
                $dup = $wpdb->get_row($wpdb->prepare('SELECT id,lead_id FROM ' . mycrms_table('calls') . ' WHERE device_id=%d AND called_at=%s AND direction=%s AND duration_seconds=%d AND lead_id=%d LIMIT 1',
                    (int) $req->get_param('_device_id'),$at,sanitize_key((string) $req->get_param('direction')) === 'incoming' ? 'incoming' : 'outgoing',
                    max(0,min(86400,(int) $req->get_param('duration_seconds'))),$match ? (int) $match->id : 0));
            }
            if ($dup) {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
                return ['status'=>'ok','call_id'=>(int) $dup->id,'matched_lead_id'=>(int) $dup->lead_id,'unmatched'=>!(int) $dup->lead_id,'duplicate'=>true];
            }
            $lead = mycrms_find_by_number($phone);
            if ($lead) { // a phone may only log onto leads its own user may access
                $du = (int) $req->get_param('_device_user_id'); $dl = mycrms_user_level($du);
                $ok = $dl <= 2 || ($dl === 3 && ((int) $lead->assigned_to === $du || ((int) get_user_meta($du,'mycrm_team_id',true) > 0 && (int) $lead->team_id === (int) get_user_meta($du,'mycrm_team_id',true))))
                    || ($dl === 4 && (int) $lead->assigned_to === $du);
                $narrow = mycrms_access_scope($du);
                if ($narrow !== null) { $ok = mycrms_access_scope_allows($narrow, $lead, $du); }
                if (!$ok) { $lead = null; }
            }
            // A phone connected to two CRMs sends lead_only, so one company never keeps calls that belong to the other.
            if (!$lead && (mycrms_settings()['lead_only'] === '1' || !empty($req->get_param('lead_only')))) { // store nothing, and do not log the number
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
                return ['status'=>'ignored','call_id'=>0,'matched_lead_id'=>0,'unmatched'=>true,'ignored'=>true]; // 200: the app must not retry or stop
            }
            // Already logged by hand: fill in that row instead of adding a second one.
            if ($lead && $at !== '') {
                $dur = max(0,min(86400,(int) $req->get_param('duration_seconds')));
                $talk = $dur > 0 ? " AND disposition NOT IN ('rnr','busy','switched_off')" : " AND disposition IN ('rnr','busy','switched_off','call_later')";
                $manual = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . mycrms_table('calls')
                    . " WHERE user_id=%d AND lead_id=%d AND provider='manual' AND device_id=0 AND provider_call_id='' AND called_at BETWEEN %s AND %s" . $talk
                    . ' ORDER BY ABS(TIMESTAMPDIFF(SECOND,called_at,%s)) LIMIT 1',
                    $uid,(int) $lead->id,date('Y-m-d H:i:s', strtotime($at) - 120),date('Y-m-d H:i:s', strtotime($at) + $dur + 600),$at));
                // Disposition and notes stay as typed; provider stays 'manual'.
                if ($manual && $wpdb->update(mycrms_table('calls'),['device_id'=>(int) $req->get_param('_device_id'),'provider_call_id'=>$pcid,'duration_seconds'=>$dur,
                    'direction'=>sanitize_key((string) $req->get_param('direction')) === 'incoming' ? 'incoming' : 'outgoing',
                    'called_at'=>$at,'consent'=>!empty($req->get_param('consent')) ? 1 : 0],['id'=>$manual]) !== false) {
                    $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
                    return ['status'=>'ok','call_id'=>$manual,'matched_lead_id'=>(int) $lead->id,'unmatched'=>false,'merged'=>true];
                }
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
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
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
                $at = mycrms_clean_dt(mycrms_device_time($req->get_param('called_at'))) ?: '';
                $digits = preg_replace('/\D+/','',(string) $req->get_param('phone'));
                if ($at !== '' && strlen($digits) >= 7) {
                    $tail = '%' . $wpdb->esc_like(substr($digits,-9));
                    // Normalised keys also match formatted and WhatsApp numbers; the raw clause covers rows not yet backfilled.
                    $by_key = get_option('mycrms_phone_cols') ? $wpdb->prepare(' OR l.phone_key LIKE %s OR l.whatsapp_key LIKE %s OR l.alt_key LIKE %s', $tail, $tail, $tail) : '';
                    $call = $wpdb->get_row($wpdb->prepare('SELECT c.* FROM ' . mycrms_table('calls') . ' c LEFT JOIN ' . mycrms_table('leads')
                        . " l ON l.id=c.lead_id WHERE c.device_id=%d AND c.recording_file='' AND ABS(TIMESTAMPDIFF(MINUTE,c.called_at,%s))<=15"
                        . ' AND (l.phone LIKE %s OR c.notes LIKE %s' . $by_key . ') ORDER BY ABS(TIMESTAMPDIFF(SECOND,c.called_at,%s)) LIMIT 1',
                        $device_id,$at,$tail,$tail . '%',$at));
                }
            }
            if (!$call) { return new WP_REST_Response(['status'=>'error','message'=>'No matching call for this device. Send call-events first.'],404); }
            if (!(int) $call->lead_id) { return new WP_REST_Response(['status'=>'error','code'=>'unmatched','message'=>'Call is not linked to a lead; recording not stored.'],409); }
            $files = $req->get_file_params();
            $file = $files['file'] ?? null;
            // The app treats 422 as final and drops the recording: size errors are 413, server-side upload failures 500.
            $err = (int) ($file['error'] ?? UPLOAD_ERR_OK);
            if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
                return new WP_REST_Response(['status'=>'error','code'=>'too_large','message'=>'Recording is larger than this server allows (' . size_format(mycrms_max_upload()) . ').','max_bytes'=>mycrms_max_upload()],413);
            }
            if ($err !== UPLOAD_ERR_OK && $err !== UPLOAD_ERR_NO_FILE) {
                return new WP_REST_Response(['status'=>'error','message'=>'Upload failed on the server. Try again.'],500);
            }
            if (!$file || !empty($file['error']) || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
                return new WP_REST_Response(['status'=>'error','message'=>'file is required.'],422);
            }
            // A merged call that already has a recording file or URL attached by hand keeps it.
            if ($call->provider === 'manual' && ($call->recording_file !== '' || $call->recording_url !== '')) { return ['status'=>'ok','call_id'=>(int) $call->id]; }
            $saved = mycrms_store_recording((int) $call->id,$file);
            if (is_wp_error($saved)) { return new WP_REST_Response(['status'=>'error','message'=>$saved->get_error_message()], ['mycrms_rec_size'=>413,'mycrms_rec_move'=>500][$saved->get_error_code()] ?? 422); }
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
    $body = mycrms_speed_daily_summary($yesterday);
    $recipients = array_filter(get_users(['role__in'=>['crm_owner','crm_manager','administrator']]), fn($u) => get_user_meta($u->ID, 'mycrm_active', true) !== '0');
    foreach ($recipients as $r) {
        // The summary is company-wide, so a narrowed Manager does not get it.
        if (mycrms_access_scope((int) $r->ID) !== null) { continue; }
        if (get_user_meta($r->ID, 'mycrm_notify_daily_summary', true) !== '0') {
            mycrms_message_mail($r->user_email, 'daily_report', ['{date}'=>$yesterday, '{report}'=>$body]);
        }
    }
    $due = $wpdb->get_results($wpdb->prepare(
        'SELECT f.user_id, COUNT(*) c FROM ' . mycrms_table('followups')
        . " f WHERE f.status=%s AND DATE(f.due_at)=%s AND f.title NOT LIKE 'Site visit%%'"
        . ' AND f.lead_id NOT IN (SELECT id FROM ' . mycrms_table('leads') . ' WHERE archived=1) GROUP BY f.user_id',
        'pending', current_time('Y-m-d')));
    foreach ($due as $row) {
        if (get_user_meta($row->user_id, 'mycrm_notify_followup_reminder', true) === '0') { continue; }
        $u = get_userdata((int) $row->user_id);
        if ($u) { mycrms_message_mail($u->user_email, 'followups_due', ['{team_name}'=>mycrms_person_name($u->display_name), '{count}'=>(string) (int) $row->c, '{link}'=>mycrms_url('follow-ups')]); }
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
            'sections'=>['description'=>'MyCRM plugin update. The download is checked against its SHA-256 checksum.',
                'changelog'=>nl2br(esc_html($manifest['changelog'] ?: 'See release notes.'))]];
    } catch (Throwable $e) { return $result; }
}, 10, 3);
add_filter('upgrader_pre_download', function ($reply, $package, $upgrader, $hook_extra) {
    try {
        $manifest = mycrms_available_update();
        if (!$manifest || $package !== $manifest['download_url']) {
            // A stale MyCRM update offer must not fall through to WordPress's own download, which skips the checksum.
            if (($hook_extra['plugin'] ?? '') === plugin_basename(MYCRMS_PATH . 'mycrm-standalone.php')) {
                return new WP_Error('mycrms_update', 'This update could not be verified. Press Check for Updates, then try again.');
            }
            return $reply;
        }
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

function mycrms_cal_rows(string $from, string $to, int $user_id = 0): array {
    global $wpdb;
    [$sw, $sp] = mycrms_scope_where('l');
    $L = mycrms_table('leads');
    $out = ['fu'=>[],'sv'=>[],'cl'=>[],'nl'=>[]];
    // Assigned User filter: follow-ups and calls by who does them, visits and new leads by lead owner.
    $fw = $cw = $lw = $sw;
    if ($user_id > 0) { $fw .= ' AND f.user_id=' . $user_id; $cw .= ' AND c.user_id=' . $user_id; $lw .= ' AND l.assigned_to=' . $user_id; }
    $q = function (string $sql, array $args) use ($wpdb) { return $wpdb->get_results($wpdb->prepare($sql, $args)); };
    foreach ($q('SELECT f.due_at t, f.title, f.status, l.id lid, l.name FROM ' . mycrms_table('followups') . " f JOIN $L l ON l.id=f.lead_id WHERE f.due_at>=%s AND f.due_at<%s AND f.status<>'cancelled' AND $fw ORDER BY f.due_at LIMIT 1500", array_merge([$from, $to], $sp)) as $r) {
        if (str_starts_with((string) $r->title, 'Site visit')) { continue; } // shown as a site-visit item
        $out['fu'][substr($r->t, 0, 10)][] = $r; }
    foreach ($q("SELECT l.site_visit_at t, l.id lid, l.name FROM $L l WHERE l.site_visit_at>=%s AND l.site_visit_at<%s AND (l.stage='site_visit_scheduled' OR l.site_visit_done_at IS NOT NULL) AND $lw ORDER BY l.site_visit_at LIMIT 1500", array_merge([$from, $to], $sp)) as $r) { $out['sv'][substr($r->t, 0, 10)][] = $r; }
    foreach ($q('SELECT c.called_at t, c.direction, c.disposition, c.duration_seconds, l.id lid, l.name FROM ' . mycrms_table('calls') . " c JOIN $L l ON l.id=c.lead_id WHERE c.called_at>=%s AND c.called_at<%s AND $cw ORDER BY c.called_at LIMIT 1500", array_merge([$from, $to], $sp)) as $r) { $out['cl'][substr($r->t, 0, 10)][] = $r; }
    foreach ($q("SELECT DATE(l.created_at) d, COUNT(*) c FROM $L l WHERE l.created_at>=%s AND l.created_at<%s AND $lw GROUP BY DATE(l.created_at)", array_merge([$from, $to], $sp)) as $r) { $out['nl'][$r->d] = (int) $r->c; }
    return $out;
}
function mycrms_render_calendar(int $user_id = 0): void {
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
        $rows = mycrms_cal_rows($from, $to, $user_id);
        echo '<div class="card cal-card" id="cal"><div class="cal-bar"><h2>' . esc_html($title) . '</h2><div class="cal-ctl">'
            . '<span class="seg" role="group" aria-label="Calendar view"><a class="seg-btn' . ($view === 'week' ? ' on' : '') . '" href="' . $link('week', $date) . '">Week</a><a class="seg-btn' . ($view === 'month' ? ' on' : '') . '" href="' . $link('month', $date) . '">Month</a></span>'
            . '<span class="cal-nav"><a class="cal-arrow" href="' . $link($view, $prev) . '" aria-label="Previous ' . $view . '">' . mycrms_icon('chevron-left') . '</a><a class="cal-today" href="' . $link($view, $today) . '">Today</a><a class="cal-arrow" href="' . $link($view, $next) . '" aria-label="Next ' . $view . '">' . mycrms_icon('chevron-right') . '</a></span>'
            . '<form class="cal-jump" method="get" action="' . esc_url(remove_query_arg(['date','month','view'])) . '#cal"><input type="hidden" name="view" value="' . esc_attr($view) . '">'
            . ($user_id > 0 ? '<input type="hidden" name="user_id" value="' . $user_id . '">' : '')
            . '<input type="date" name="date" value="' . esc_attr($date) . '" aria-label="Jump to date"><button class="btn btn-small btn-ghost" type="submit">Go</button></form>'
            . (mycrms_speed_can('export') ? '<a class="btn btn-small btn-ghost" href="' . esc_url(admin_url('admin-post.php?action=mycrms_calendar_ics')) . '" title="Download follow-ups and site visits for Google, Apple or Outlook calendar">Export (.ics)</a>' : '')
            . '</div></div>'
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
                if (!empty($rows['nl'][$d])) { echo '<a class="cal-item nl" href="' . esc_url(mycrms_url('leads', ['created'=>$d])) . '">' . (int) $rows['nl'][$d] . ' new lead' . ($rows['nl'][$d] > 1 ? 's' : '') . '</a>'; }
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
                foreach ([['Follow-Ups',count($rows['fu'][$d] ?? []),'fu'],['Visits',count($rows['sv'][$d] ?? []),'sv'],['Calls',count($rows['cl'][$d] ?? []),'cl'],['New',(int) ($rows['nl'][$d] ?? 0),'nl']] as [$lab,$n,$cls]) {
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
        // Callers cannot export, same as the CSV exports.
        if (!is_user_logged_in() || !mycrms_can_use() || mycrms_level() === 5 || mycrms_is_caller()) { wp_die('Not allowed.', '', 403); }
        global $wpdb;
        [$sw, $sp] = mycrms_scope_where('l');
        $rows = $wpdb->get_results($wpdb->prepare('SELECT f.id,f.title,f.due_at,l.name FROM ' . mycrms_table('followups') . ' f JOIN ' . mycrms_table('leads') . " l ON l.id=f.lead_id WHERE f.status='pending' AND f.title NOT LIKE 'Site visit%' AND $sw ORDER BY f.due_at LIMIT 500", $sp));
        $visits = $wpdb->get_results($wpdb->prepare('SELECT l.id,l.name,l.site_visit_at FROM ' . mycrms_table('leads') . " l WHERE l.site_visit_at >= %s AND l.stage='site_visit_scheduled' AND $sw ORDER BY l.site_visit_at LIMIT 500", array_merge([current_time('Y-m-d 00:00:00')], $sp)));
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
function mycrms_recording_exts(): array { return ['mp3','m4a','wav','ogg','amr','aac','3gp','opus','mp4','3gpp','3g2','awb']; }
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
        'amr'=>'audio/amr','aac'=>'audio/aac','3gp'=>'audio/3gpp',
        'mp4'=>'audio/mp4','3gpp'=>'audio/3gpp','3g2'=>'audio/3gpp2','awb'=>'audio/amr-wb'];
}
/** Why this file is not accepted as a recording: a WP_Error, or null when it is fine. */
function mycrms_recording_type_error(array $file): ?WP_Error {
    $ext = strtolower(pathinfo(sanitize_file_name((string) ($file['name'] ?? '')), PATHINFO_EXTENSION));
    if (!in_array($ext, mycrms_recording_exts(), true)) {
        return new WP_Error('mycrms_rec_type','Allowed types: ' . implode(', ', mycrms_recording_exts()) . '.');
    }
    // Phone recorders write MP4 and 3GP containers that the server often reports as video.
    $mime = function_exists('finfo_open') ? (string) finfo_file(finfo_open(FILEINFO_MIME_TYPE), $file['tmp_name']) : '';
    if ($mime !== '' && !preg_match('#^(audio/|video/mp4|video/3gpp|video/x-m4v|application/ogg|application/octet-stream)#i', $mime)) {
        return new WP_Error('mycrms_rec_mime','The file is not an audio recording.');
    }
    return null;
}
/** Validate + move an uploaded audio file into private storage and link it to a call. */
function mycrms_store_recording(int $call_id, array $file) {
    global $wpdb;
    if ((int) ($file['size'] ?? 0) <= 0 || (int) $file['size'] > mycrms_max_upload()) {
        return new WP_Error('mycrms_rec_size','Recording must be between 1 byte and 25 MB.');
    }
    if ($bad = mycrms_recording_type_error($file)) { return $bad; }
    $ext = strtolower(pathinfo(sanitize_file_name((string) $file['name']), PATHINFO_EXTENSION));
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
    $ok = (mycrms_level() <= 2 && mycrms_access_scope() === null) || ($lead ? mycrms_can_access_lead($lead) : (int) $call->user_id === get_current_user_id());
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
    header('Content-Disposition: ' . (empty($_GET['download']) ? 'inline' : 'attachment') . '; filename="call-' . (int) $call->id . '.' . $ext . '"');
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
/** Own phone, or a phone of someone this user manages. A Manager may not disconnect an Owner's or another Manager's phone. */
function mycrms_can_revoke_device(int $uid): bool {
    if ($uid === get_current_user_id() || mycrms_level() === 1) { return true; }
    if (mycrms_level() !== 2) { return false; }
    $target = mycrms_user_level($uid);
    return $target === 0 || $target >= 3; // 0: the account lost its CRM role, its phone must still be removable
}
add_action('admin_post_mycrms_revoke_device', function () {
    mycrms_check_nonce('mycrms_revoke_device');
    global $wpdb;
    $d = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('devices') . ' WHERE id=%d', (int) ($_POST['device_id'] ?? 0)));
    if (!$d || !mycrms_can_revoke_device((int) $d->user_id)) { wp_die('Not allowed.', '', 403); }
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
    if ($code) { // a used or expired code must not stay on screen
        $open = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . mycrms_table('devices') . " WHERE pairing_code_hash=%s AND status='pending' AND pairing_expires_at>%s", hash('sha256', (string) $code), mycrms_now()));
        if (!$open) { delete_transient('mycrms_pair_show_' . $me); $code = false; }
    }
    $presets =['Samsung'=>'/storage/emulated/0/Recordings/Call','Xiaomi / Redmi / Poco'=>'/storage/emulated/0/MIUI/sound_recorder/call_rec','Google Dialer / Pixel'=>'/storage/emulated/0/Recordings','OnePlus / Oppo / Realme'=>'/storage/emulated/0/Music/Recordings/Call Recordings','Vivo / iQOO'=>'/storage/emulated/0/Record/Call'];
    mycrms_phone_pair_steps((string) $code, $devices); // download, scan, done (inc/phone.php)
    echo '<div class="grid-2 steps-grid">';
    // Recording path
    echo '<section class="card step" id="recording-folder"><h2>Recording folder</h2>'
        . '<p class="muted">The folder on the phone where call recordings are saved. The app watches it and uploads each new file. '
        . '<a href="' . esc_url(mycrms_url('guide') . '#find-recordings') . '">How to find this folder</a></p>';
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
    // How-to
    echo '<section class="card step"><h2>Troubleshooting</h2>'
        . '<details><summary>“Invalid or expired pairing code”</summary><p>Codes work once, for 15 minutes. Generate a new one.</p></details>'
        . '<details><summary>“Cannot reach server”</summary><p>The phone must open this address in its browser: <code>' . esc_html(home_url('/')) . '</code>. A local address (such as .local) works only if the phone can resolve it on the same network. Live sites need HTTPS.</p></details>'
        . '<details><summary>Phone shows “Not seen recently”</summary><p>Open the app and tap <strong>Sync now</strong>. Set battery to Unrestricted and keep mobile data or Wi-Fi on.</p></details>'
        . '<details><summary>Calls appear but no recording</summary><p>Turn on call recording in the dialer, check the recording folder, and allow All files access. Recordings attach only to calls with numbers that match a lead.</p></details>'
        . '<details><summary>A permission is greyed out</summary><p>Some Android versions block sideloaded apps. Open the phone’s Settings → Apps → the app → ⋮ menu → <strong>Allow restricted settings</strong>, then try again.</p></details>'
        . '<details><summary>Update will not install</summary><p>Open the file again and tap <strong>Update</strong>. Only if Android says <strong>App not installed</strong>: tap <strong>Sync now</strong> in the old app, uninstall it, install the new APK and pair again.</p></details>'
        . '<p><a class="btn btn-ghost" href="' . esc_url(mycrms_url('guide') . '#call-app') . '">Full mobile app guide</a></p></section>';
    echo '</div>';
    echo '<section class="card"><h2>Connected phones</h2>';
    if (!$devices) { echo '<p class="muted">No phones yet. Generate a pairing code in step 2.</p>'; }
    else {
        echo '<div class="table-wrap"><table class="table"><thead><tr><th>Phone</th><th>User</th><th>Status</th><th>Last seen</th><th></th></tr></thead><tbody>';
        foreach ($devices as $d) {
            $cls = $d->status === 'active' ? 'status-available' : ($d->status === 'pending' ? 'stage-attempted' : 'stage-rejected');
            echo '<tr><td>' . esc_html($d->name) . '</td><td>' . esc_html(mycrms_user_name((int) $d->user_id)) . '</td><td><span class="badge ' . $cls . '">' . esc_html(ucfirst($d->status)) . '</span></td><td>' . esc_html(mycrms_ago($d->last_seen_at)) . '</td><td>';
            if ($d->status !== 'revoked' && mycrms_can_revoke_device((int) $d->user_id)) {
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"' . mycrms_confirm_attrs('Disconnect phone', 'Disconnect phone "' . $d->name . '"? It stops syncing calls until paired again.', 'Disconnect') . '><input type="hidden" name="action" value="mycrms_revoke_device"><input type="hidden" name="device_id" value="' . (int) $d->id . '">';
                wp_nonce_field('mycrms_revoke_device');
                echo '<button class="btn btn-ghost btn-small" type="submit">Disconnect</button></form>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</section>';
    [$sw, $sp] = mycrms_scope_where('l');
    // Your own call stays listed after the lead is reassigned, but the lead's name does not.
    $recs = $wpdb->get_results($wpdb->prepare("SELECT c.*, CASE WHEN $sw THEN l.name END lead_name FROM " . mycrms_table('calls') . ' c LEFT JOIN ' . mycrms_table('leads')
        . " l ON l.id=c.lead_id WHERE c.recording_file<>'' AND ($sw OR c.user_id=%d) ORDER BY c.id DESC LIMIT 10", array_merge($sp, $sp, [$me])));
    mycrms_sync_panel((array) $devices);
    echo '<section class="card"><h2>Latest phone recordings</h2>';
    if (!$recs) { echo '<p class="muted">Recordings uploaded by the app will appear here.</p>'; }
    foreach ($recs as $r) {
        echo '<div class="list-row"><div><strong>' . esc_html($r->lead_name ?: ((int) $r->lead_id ? 'Lead now with someone else' : 'Unmatched number')) . '</strong><small class="muted">'
            . esc_html(mycrms_dt($r->called_at)) . ' · ' . esc_html(mycrms_user_name((int) $r->user_id)) . ' · ' . (int) round($r->duration_seconds / 60) . ' min</small></div>'
            . mycrms_recording_player($r) . '</div>';
    }
    echo '</section>';
    echo '<section class="card"><h2>Privacy and consent</h2><p class="muted">Recordings are stored privately and played only to the caller, the lead owner, the team leader, and managers. Recording calls may need the other person’s consent under local law — tell customers calls may be recorded and respect Do Not Call requests.</p></section>';
}


/* ---------------- Guide (v1.9.0) ---------------- */
function mycrms_guide_shot(string $file, string $caption): void {
    if (!file_exists(MYCRMS_PATH . 'assets/guide/' . $file)) { return; }
    // Phone shots stay narrow. filemtime busts the service-worker cache when a shot is retaken.
    $class = str_starts_with($file, 'phone-') ? 'guide-shot guide-shot-phone' : 'guide-shot';
    // Real size reserves the space, so jumping to a section does not drift while lazy images load.
    $size = wp_getimagesize(MYCRMS_PATH . 'assets/guide/' . $file);
    echo '<figure class="' . $class . '"><img loading="lazy" ' . ($size ? 'width="' . (int) $size[0] . '" height="' . (int) $size[1] . '" ' : '') . 'src="' . esc_url(MYCRMS_URL . 'assets/guide/' . $file . '?ver=' . MYCRMS_VERSION . '.' . (int) @filemtime(MYCRMS_PATH . 'assets/guide/' . $file)) . '" alt="' . esc_attr($caption) . '"><figcaption>' . esc_html($caption) . '</figcaption></figure>';
}
function mycrms_page_guide(): void {
    $toc = mycrms_guide_toc();
    echo '<div class="page-head"><div><h1>Guide</h1><p class="subtitle">How to use ' . esc_html(mycrms_app_name()) . '. Search, or pick a topic.</p></div>'
        . (mycrms_level() === 1 ? '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('settings')) . '">Back to Settings</a>' : '') . '</div>';
    mycrms_guide_search();
    echo '<div class="guide-layout"><nav class="guide-toc" aria-label="Guide sections">';
    foreach ($toc as $id => $label) { echo '<a href="#' . esc_attr($id) . '">' . wp_kses($label, []) . '</a>'; }
    echo '</nav><div class="guide-body">';

    mycrms_guide_setup_list();
    $lv = mycrms_level(); $mine = $lv === 1 ? 'owner' : ($lv === 2 || $lv === 3 ? 'manager' : 'sales');
    $days = [
      'sales'=>['Sales Executive',['Open <b>Follow-Ups</b>. Start with <b>Overdue</b>, then <b>Later Today</b>.','Press <b>Call</b> beside a lead. Your phone dials.','Open the lead. In <b>Log Call</b>, tap what happened. Press <b>Save Call Log</b>.','Open <b>WhatsApp Queue</b> (under <b>More</b>). Press <b>Send on WhatsApp</b>, send it, then <b>I sent it — Done</b>.','Set <b>Next Follow-Up</b> with a button like <b>Today 6 pm</b>.']],
      'manager'=>['Manager',['Open <b>Dashboard</b>. Read new leads, overdue and follow-ups today.','Open <b>Leads</b>. Tick the new leads.','Pick a person in <b>Assign to</b>. Press <b>Bulk Assign</b>.','Open <b>Follow-Ups</b>. Choose a person in <b>Assigned User</b>. Check <b>Overdue</b>.','Open <b>Reports</b> and <b>Call Reports</b> (under <b>More</b>). Check calls, connect rate and conversion.']],
      'owner'=>['Owner',['Open <b>Dashboard</b>. Read new leads, overdue and visits today.','Open <b>Untouched Leads</b> (under <b>More</b>). Give each lead to someone.','Open <b>WhatsApp Chatbot</b>, then <b>Train</b>. Answer what the bot could not.','Open <b>Lead Sources</b>. Check that no source shows an error.','Open <b>Reports</b>. Compare this week with the week before.']],
    ];
    echo '<section class="card" id="day"><h2>Your day in 5 steps</h2><p class="muted">Pick your role. Your own role opens first.</p>';
    foreach (array_unique(array_merge([$mine], ['sales','manager','owner'])) as $k) {
        $d = $days[$k];
        echo '<details class="role-guide"' . ($k === $mine ? ' open' : '') . '><summary>' . esc_html($d[0]) . '</summary><ol>';
        foreach ($d[1] as $stp) { echo '<li>' . wp_kses($stp, ['b'=>[]]) . '</li>'; }
        echo '</ol></details>';
    }
    echo '<div class="guide-tip">On a computer, look for the <span class="hlp-sample">i</span> icon next to a field. Click it to see what the field means. Phones do not show this icon. The round <b>?</b> button opens quick answers (on a phone: <b>More &gt; Quick help</b>).</div><p>Something not working? See <a href="#help">Troubleshooting</a>.</p></section>';

    echo '<section class="card" id="start"><h2>Log in and find your way</h2><ol>'
        . '<li>Open <code>/crm/</code>. Log in with your email or username and password.</li>'
        . '<li>Read the <strong>Dashboard</strong>. The <strong>Today</strong> list shows what needs you now.</li>'
        . '<li>Find a person in <strong>Leads</strong>, or type in the search box at the top. Suggestions show after a short pause. It also finds screens and settings.</li>'
        . '<li>Press <strong>Call</strong>, or open the lead to see the full story.</li>'
        . '<li>After every call, save a call log, a note or a new stage.</li></ol>'
        . '<p class="muted">The menu shows the main screens. Other screens are under <strong>More</strong>. Long lists are split into pages: use <strong>Previous</strong> and <strong>Next</strong> at the bottom.</p>';
    mycrms_guide_shot('dashboard.jpg','Dashboard: the Today list, with counts and charts below.');
    echo '</section>';

    // WhatsApp, call recording and the how-to steps live in inc/guide-connect.php.
    mycrms_guide_wa_setup();
    mycrms_guide_chatbot();
    mycrms_guide_alerts();
    mycrms_guide_whatsapp();
    mycrms_guide_howto(['wa-language']);
    echo '<section class="card" id="phone"><h2>Put the CRM on your phone</h2>'
        . '<p>The CRM has a phone layout. The bottom bar holds the daily screens. <strong>More</strong> holds the rest.</p>'
        . '<h3>Add to Home Screen: Android</h3><ol><li>Open the CRM in Chrome.</li><li>Open the Chrome menu.</li><li>Tap <strong>Install app</strong> or <strong>Add to Home screen</strong>.</li></ol>'
        . '<h3>Add to Home Screen: iPhone</h3><ol><li>Open the CRM in Safari.</li><li>Tap <strong>Share</strong>.</li><li>Tap <strong>Add to Home Screen</strong>, then <strong>Add</strong>.</li></ol>'
        . '<p class="muted">There is no iPhone app: Apple does not let apps read calls or recordings. On iPhone, save each call yourself in <strong>Log Call</strong>.</p>'
        . '<h3>Tips</h3><ul><li>Tap <strong>Filters</strong> to search and filter a list.</li><li>On a lead, the bar at the bottom has <strong>Call</strong>, <strong>WhatsApp</strong> and <strong>Log call</strong>.</li><li>You need internet, and a CRM address that starts with <code>https://</code>.</li></ul><div class="guide-phones">';
    mycrms_guide_shot('phone-dashboard.jpg','Phone: Dashboard and bottom bar.');
    mycrms_guide_shot('phone-leads.jpg','Phone: Leads list.');
    mycrms_guide_shot('phone-lead.jpg','Phone: a lead with the quick action bar.');
    echo '</div></section>';
    echo '<section class="card" id="call-app"><h2>Mobile App: start here</h2><p>The free Android app sends your calls and call recordings to the lead’s timeline. It also shows alerts, the WhatsApp Queue and this CRM.</p>'
        . '<h3>Set it up in this order</h3><ol><li><a href="#find-recordings">Turn on call recording and find the folder</a></li><li><a href="#app-install">Download and install the app</a></li><li><a href="#app-pair">Connect the phone</a></li>'
        . '<li><a href="#app-permissions">Allow permissions and make a test call</a></li></ol>'
        . '<p>Done when <a href="' . esc_url(mycrms_url('call-app')) . '">Mobile App</a> (under <strong>More</strong>) shows the phone as <strong>Active</strong>.</p>'
        . '<h3>Use it</h3><ul><li><a href="#app-recordings">Send and play recordings</a></li><li><a href="#app-alerts">Phone alerts</a></li><li><a href="#app-whatsapp">Send WhatsApp</a></li><li><a href="#app-crm">Open the CRM inside the app</a></li>'
        . '<li><a href="#app-update">Update the app</a></li><li><a href="#app-fix">Fix phone problems</a></li></ul>';
    mycrms_guide_shot('call-app.jpg','Mobile App page: download, pairing code, recording folder, connected phones.');
    mycrms_guide_shot('phone-app-recordings.jpg','Recordings tab in the phone app: status, player and Send to lead.');
    mycrms_guide_shot('phone-app-send.jpg','Send to lead: search by name or number.');
    mycrms_guide_shot('phone-app-home.jpg','Home tab of the phone app: open your CRM, Sync now, Test phone.');
    mycrms_guide_shot('dashboard-recordings.jpg','Dashboard: Recent call recordings.');
    mycrms_guide_shot('settings-callapp.jpg','Settings → Mobile App: the Owner sets the default recording folder and the APK download link.');
    echo '</section>';
    mycrms_guide_howto(['find-recordings','app-install','app-pair','app-permissions','app-recordings','app-alerts','app-whatsapp','app-crm','app-update','app-fix']);
    echo '<section class="card" id="leads"><h2>Leads</h2>'
        . '<h3>Add a lead</h3><ol><li>Press <strong>+ Add Lead</strong>.</li><li>Enter name and phone (required).</li><li>Optional: <strong>Other number (family, office)</strong>. Tap it on the lead page to call. Calls with it are logged on this lead. If another lead has it as their own number, that lead wins.</li><li>Add the requirement and budget, so matching works.</li><li>Press <strong>Add Lead</strong>.</li></ol>'
        . '<p class="muted">A phone number that already exists is blocked, and you are shown that lead.</p>'
        . '<h3>Find and save a view</h3><ol><li>Set Search, Stage, Source, City, Tag, dates or Sort. Press <strong>Filter</strong>.</li><li>Type a name in <strong>Name this view</strong>. Press <strong>Save view</strong>.</li><li>Tap the saved view next time. Press × to delete it.</li></ol>'
        . '<p class="muted">Saved views are yours only. You can keep 20. The list shows 50 leads on each page.</p>'
        . '<h3>Assign many (Team Leader and above)</h3><ol><li>Tick the leads.</li><li>Pick a person in <strong>Assign to</strong>.</li><li>Press <strong>Bulk Assign</strong>.</li></ol>'
        . '<h3>Import (Owner, Manager)</h3><ol><li>Press <strong>CSV Import</strong>.</li><li>Upload a CSV with name and phone. Optional: whatsapp, alt_phone (second number), preferred_language, email, city, source, product_interest, whatsapp_opt_in.</li><li>Duplicate or invalid phones are skipped.</li></ol>'
        . '<h3>Export</h3><ol><li>Set the filters. Press <strong>Filter</strong>.</li><li>Press <strong>Export leads</strong>. The file has every matching lead, on all pages.</li></ol>'
        . '<p class="muted">To export only some, tick them, open <strong>More actions</strong> and press <strong>Export selected</strong>. Some users do not see these buttons.</p>'
        . '<h3>Delete and restore (Owner, Manager)</h3><ol><li>A deleted lead goes to the <strong>Bin</strong> with its calls, notes, follow-ups, visits and recordings.</li><li>To get it back, open <strong>Leads</strong>, press <strong>Bin</strong>, then <strong>Restore</strong>. The Bin shows 50 on each page.</li><li>After 30 days it is removed for good, recordings too.</li></ol>'
        . '<p class="muted">A binned lead is hidden everywhere. If the same number enquires again, a new lead is made. Waiting WhatsApp messages and automations are not restarted.</p>';
    mycrms_guide_shot('leads.jpg','Leads list with filters and saved views.');
    echo '</section>';
    echo '<section class="card" id="lead-page"><h2>Lead page and stages</h2><p>The page shows the profile and matched properties, the <strong>timeline</strong> with call records, and the <strong>Actions</strong> panel.</p>';
    mycrms_guide_shot('lead-detail.jpg','Lead page: profile, matched properties, timeline and actions.');
    echo '<h3>Change stage</h3><ul><li><strong>Rejected</strong> needs a reason.</li><li><strong>Follow-Up</strong> needs a future date.</li><li><strong>Site Visit Scheduled</strong> needs a visit date.</li><li><strong>Booked / Won</strong> needs the deal value.</li></ul>'
        . '<h3>Matching</h3><ol><li>On a lead, see <strong>Matched Properties</strong>. They fit budget, type, BHK and location.</li><li>Tick up to 10. Press <strong>WhatsApp selected shortlist</strong>.</li><li>Press Send in WhatsApp.</li></ol>'
        . '<p class="muted">From the other side: on <strong>Properties</strong>, press <strong>Matching leads</strong>.</p>'
        . '<h3>Bookings and payments</h3><ol><li>Open <strong>Booking &amp; Payments</strong> on the lead.</li><li>Open Token, Agreement, Loan or Registration.</li><li>Enter amount, date and status. Press <strong>Save</strong>.</li></ol>'
        . '<p class="muted">This only records payments. It does not collect money. Channel Partners and callers do not see it.</p></section>';
    mycrms_guide_howto(['add-new']);
    echo '<section class="card" id="pipeline"><h2>Pipeline</h2><ol><li>Each column is a stage.</li><li>Drag a card, or use <strong>Move to</strong> on it and press <strong>Update Stage</strong>.</li><li>Fill any reason, date or value the stage needs.</li></ol>';
    mycrms_guide_shot('pipeline.jpg','Pipeline board.');
    echo '</section>';
    mycrms_guide_howto(['pipeline-editor']);
    echo '<section class="card" id="inventory"><h2>Properties and projects</h2>'
        . '<h3>Find and share a property</h3><ol><li>Open <strong>Properties</strong>.</li><li>Type a title, place or project in <strong>Search</strong>, or pick a <strong>Status</strong>. Press <strong>Filter</strong>.</li><li>Press <strong>Share on WhatsApp</strong> to send the details, or <strong>Matching leads</strong> to see who may buy or rent it.</li></ol>'
        . '<h3>Add a property (Owner, Manager)</h3><ol><li>Press <strong>+ Add Property / Unit</strong>.</li><li>Fill title, property type, price and city. Add photos if you have them.</li><li>Press <strong>Save Property</strong>.</li></ol>'
        . '<p class="muted">To add many at once, use <strong>Bulk upload properties (CSV)</strong> on the Properties screen.</p>'
        . '<h3>Projects</h3><ol><li>Open <strong>Projects</strong>. Each card shows total and available units.</li><li>Press <strong>View Units</strong> to see its properties.</li><li>Owner and Manager: press <strong>+ Add Project</strong> to add one.</li></ol>'
        . '<h3>Photos</h3><ul><li>Use JPG, PNG, WebP or GIF. Up to 5 MB each, 20 at a time.</li><li>JPG and PNG photos are made smaller and saved as WebP, so pages load faster. If your server cannot do this, the photo is kept as it is.</li><li>The company logo stays as you uploaded it.</li></ul>'
        . '<p class="muted">Properties shows 48 on each page. Projects shows 24. Projects are hidden when the business type is Broker.</p>';
    mycrms_guide_shot('properties.jpg','Properties: search, filter and property cards.');
    echo '</section>';
    echo '<section class="card" id="my-account"><h2>Profile and notifications</h2>'
        . '<h3>Your profile</h3><ol><li>Open <strong>Profile</strong> (under <strong>More</strong>).</li><li>In the <strong>Profile</strong> tab change your name, phone, email or photo. Press <strong>Save Profile</strong>. A new email must be confirmed from that inbox.</li>'
        . '<li>In <strong>Security</strong> change your password. Use 10 or more characters.</li><li>In <strong>Notifications</strong> choose which emails you get. Press <strong>Save Notifications</strong>.</li></ol>'
        . '<h3>Notifications</h3><ol><li>Open <strong>Notifications</strong> from the bell, or under <strong>More</strong> on a phone.</li><li>It lists assignments, follow-ups and automation alerts, 50 on each page.</li></ol>'
        . '<p class="muted">Want a dark screen? Press the sun button at the top, or type <strong>dark mode</strong> in the search box.</p></section>';
    echo '<section class="card" id="followups"><h2>Follow-Ups and visits</h2>'
        . '<h3>One phone, two CRMs</h3><ol><li>Open the second CRM, go to <strong>Mobile App</strong> and make a pairing code.</li><li>Open the link or scan the code on the phone and tap <strong>Add</strong>. Or in the app: Settings, <strong>Add another CRM</strong>.</li><li>Tap the name at the top of the app to switch.</li><li>Each CRM gets only the calls of its own leads. Both CRMs need version 1.33.1 or newer.</li></ol><h3>Colors and dark mode</h3><ol><li>Open <strong>My Profile</strong>, tab <strong>Appearance</strong>.</li><li>Or use <strong>Settings</strong> or the account menu, <strong>Theme &amp; colors</strong>. Tap a theme picture or mode to try it on the page, then <strong>Save appearance</strong>. Only you see it.</li></ol><h3>Huddle</h3><ol><li>Tap the headphones icon at the top, then <strong>Huddle</strong> next to a teammate (also on the <strong>Team</strong> page). They need the CRM open, or the phone app with <strong>Settings, Ring this phone</strong> switched on.</li><li>Buttons: Mute, Video, Share screen, Pencil, Leave. Both people can draw on the shared screen.</li><li>The pencil draws on the picture inside the huddle window, not on the real desktop. Phones cannot share their screen.</li><li>Sound and video go directly between the two browsers and are not recorded. A public address server (Google STUN) helps them find each other.</li></ol><h3>Team chat</h3><ol><li>Tap the message icon at the top (or <strong>Chat</strong> on the Team page), then pick a teammate.</li><li><strong>✓ Sent</strong> is saved; <strong>✓✓ Seen</strong> means they opened it.</li><li><strong>Clear chat</strong> removes it for you only.</li><li>On the phone, switch on <strong>Settings, Ring for huddles and messages</strong> to be told within seconds. Without it, the app checks about every 10 minutes.</li></ol><h3>Follow-Ups</h3><ol><li>Open <strong>Follow-Ups</strong>. Tabs: Later Today, Overdue, After Today, All Pending. A follow-up is in only one of the first three. Site visits are under Site Visits.</li><li>Call or message the lead.</li><li>Press <strong>Mark Done</strong>.</li></ol>'
        . '<p class="muted">Each tab shows 50 follow-ups on a page, oldest due first.</p>'
        . '<p class="muted">The calendar shows follow-ups, visits, calls and new leads. Tap an item to open it. In Month view, tap a day to see its week.</p>';
    mycrms_guide_shot('calendar.jpg','Follow-Ups calendar.');
    echo '<h3>Site visits</h3><ol><li>Set the stage to <strong>Site Visit Scheduled</strong> with a date.</li><li>Open <strong>Site Visits</strong>, or the lead.</li><li>Open <strong>Reschedule, no-show, feedback</strong>.</li>'
        . '<li><strong>Reschedule:</strong> pick the new time, then press Reschedule.</li><li><strong>Done + save feedback:</strong> after the visit time.</li><li><strong>No-show:</strong> after the visit time. The lead moves to Follow-Up for tomorrow 11 am.</li></ol></section>';
    echo '<section class="card" id="calls"><h2>Call Reports</h2>'
        . '<h3>Log a call</h3><ol><li>Open the lead.</li><li>In <strong>Log Call</strong>, tap the result and length.</li><li>Add notes and the next follow-up.</li><li>Press <strong>Save Call Log</strong>.</li></ol>'
        . '<h3>Read the reports</h3><ol><li>Open <strong>Call Reports</strong> (under <strong>More</strong>).</li><li>Filter by date, caller, team or result.</li><li>Export to CSV if you need a file.</li></ol>';
    mycrms_guide_shot('call-reports.jpg','Call Reports.');
    echo '</section>';
    mycrms_guide_call_recording();
    echo '<section class="card" id="reports"><h2>Charts and reports</h2><ul>'
        . '<li><strong>Reports by day, week or month:</strong> tap <strong>Today</strong>, <strong>This week</strong>, <strong>This month</strong> or pick your own dates. Choose <strong>Day</strong>, <strong>Week</strong> or <strong>Month</strong> for the breakdown.</li>'
        . '<li>Each total shows the change from the period before. <strong>Export CSV</strong> includes the breakdown.</li>'
        . '<li><strong>Dashboard:</strong> lead funnel, 14-day lead trend, lead sources and calls per day.</li>'
        . '<li><strong>Reports:</strong> stages, sources, rejection reasons, user leads, targets and <strong>Source ROI</strong>.</li>'
        . '<li><strong>Call Reports:</strong> calls by caller and results.</li>'
        . '<li>Point at or tap a bar to read the exact numbers.</li></ul>'
        . '<h3>Targets (Owner, Manager, Team Leader)</h3><ol><li>Open <strong>Targets</strong> (under <strong>More</strong>).</li><li>Pick the month. Press <strong>View</strong>.</li><li>Type the numbers for calls, visits, bookings and revenue. Press the <strong>Save</strong> button at the bottom.</li></ol></section>';
    echo '<section class="card" id="team"><h2>Team</h2><p>For the Owner and Managers. Open <strong>Team</strong> (under <strong>More</strong>).</p>'
        . '<h3>Add a member</h3><ol><li>Press <strong>+ Add Member</strong>.</li><li>Enter name, email and phone.</li><li>Pick <strong>Role Level</strong>, <strong>Team</strong> and <strong>Designation</strong>.</li><li>Type a password of 10 or more characters. Or leave it blank: the CRM makes one and emails it.</li><li>Press <strong>Add Member</strong>.</li></ol>'
        . '<h3>Manage the team</h3><ol><li>Use <strong>Search</strong>, <strong>Role</strong>, <strong>Team</strong> and <strong>Status</strong> above the table. <strong>Reset</strong> clears them.</li>'
        . '<li><strong>Create Team</strong> makes a new team.</li><li><strong>Edit</strong> changes name, phone, role, team or designation.</li>'
        . '<li><strong>Deactivate</strong> stops login and disconnects their phone. History stays.</li><li><strong>Send Reset Link</strong> emails a password link.</li></ol>'
        . '<p class="muted">Managers can add and edit Team Leaders, Sales Executives and Channel Partners only.</p>';
    mycrms_guide_shot('team.jpg','Team: filters, member table and Add Member.');
    echo '</section>';
    echo '<section class="card" id="roles"><h2>Roles and access</h2><div class="table-wrap"><table class="table"><thead><tr><th>Level</th><th>Role</th><th>Sees</th><th>Can do by default</th></tr></thead><tbody>'
        . '<tr><td>1</td><td>Owner</td><td>All leads</td><td>Everything, including Settings and Features &amp; Access</td></tr>'
        . '<tr><td>2</td><td>Manager</td><td>All leads</td><td>Assign, import, export, delete, reports, automations, inventory, team (levels 3–5)</td></tr>'
        . '<tr><td>3</td><td>Team Leader</td><td>Own team’s leads and own leads</td><td>Bulk assign, targets, export, reports</td></tr>'
        . '<tr><td>4</td><td>Sales Executive</td><td>Only leads assigned to them</td><td>Call, notes, follow-ups, stages, WhatsApp, reports, export</td></tr>'
        . '<tr><td>5</td><td>Channel Partner</td><td>Only leads they submitted</td><td>Add leads and view their status</td></tr>'
        . '</tbody></table></div><p class="muted">The Owner can narrow these in Features &amp; Access. A Sales Executive with the designation Caller, Telecaller or Pre-Sales has fewer stages and does not see deal money.</p></section>';
    echo '<section class="card" id="access"><h2>Features &amp; Access (Owner)</h2><p>Choose what the team sees and can do. Open <strong>Features &amp; Access</strong> (under <strong>More</strong>).</p>'
        . '<h3>Fast way: presets</h3><ul><li><strong>Simple:</strong> daily screens only.</li><li><strong>Standard:</strong> all screens on, short sidebar.</li><li><strong>Full:</strong> all screens on and shown in the sidebar.</li><li><strong>Reset to defaults:</strong> also clears your role, team and member rules.</li></ul>'
        . '<h3>Choose yourself</h3><ol><li><strong>On</strong> switches a screen on for everyone.</li><li><strong>Sidebar</strong> shows it directly. Without it, the screen sits under More.</li><li>Tick the role columns to allow each role.</li><li>Under <strong>Actions</strong>, choose who can delete, export, import, assign, send WhatsApp and more.</li><li><strong>Leads visible</strong> can narrow a Manager or Team Leader.</li><li>Press <strong>Save</strong>.</li></ol>'
        . '<h3>One team or one member</h3><ol><li>Go to <strong>Exceptions for one team or member</strong>.</li><li>Pick the name. Press <strong>Open</strong>.</li><li>Choose Inherit, Allow or Hide. Press <strong>Save exception</strong>.</li></ol>'
        . '<p class="muted">A member rule beats a team rule. Allow never gives more than the role can have. Turning a screen off also blocks its actions.</p>';
    mycrms_guide_shot('access.jpg','Features & Access: presets and the screen table.');
    echo '</section>';
    echo '<section class="card" id="grow"><h2>Lead sources, campaigns and funnels</h2>'
        . '<h3>Lead Sources (Owner)</h3><ol><li>Open <strong>Lead Sources</strong>.</li><li>Create a key for a source and copy its address into that provider. The site must be public and on HTTPS.</li><li>Press <strong>Send test</strong>. It saves no lead.</li><li>Revoke a key to stop that source.</li></ol>'
        . '<h3>Campaigns</h3><ol><li>Open <strong>Campaigns</strong>.</li><li>Choose who to include and write the message.</li><li>Press <strong>Preview</strong>, then <strong>Create</strong>.</li><li>Send each WhatsApp from <strong>WhatsApp Queue</strong>. Nothing sends by itself.</li></ol>'
        . '<h3>Funnels (Owner and Manager)</h3><ol><li>Open <strong>Automations</strong>, then <strong>Funnels</strong>.</li><li>Pick the starting stage, the goal stage and each step.</li><li>Press <strong>Test run</strong>, then <strong>Activate</strong>.</li></ol>'
        . '<h3>Untouched leads and bulk actions</h3><ol><li><strong>Untouched Leads</strong> lists leads nobody has contacted in time.</li><li>On <strong>Leads</strong>, tick rows to change stage, add a tag, export or queue WhatsApp.</li></ol></section>';
    mycrms_guide_howto(['website-form','add-form','connect-meta','connect-google','integrations']);
    echo '<section class="card" id="automations"><h2>Automations</h2><p>Automations do repeat work: assign new leads, make tasks, send reminders.</p>';
    mycrms_guide_shot('workflow.jpg','Visual workflow: a trigger, then linked steps.');
    echo '<h3>Start from a template (Owner, Manager)</h3><ol><li>Open <strong>Automations</strong> (under <strong>More</strong>).</li><li>In <strong>Template Gallery</strong> press <strong>Use template</strong>. It makes a draft.</li>'
        . '<li>Click a step to edit it. <strong>Add Step</strong> adds one.</li><li>Press <strong>Validate</strong>, then <strong>Test (Dry Run)</strong>. A dry run changes nothing.</li><li>Press <strong>Publish</strong>.</li></ol>'
        . '<p class="muted">Run Viewer shows what each run did. Team Leaders can view runs, not edit.</p>'
        . '<div class="guide-tip">Built-in limits: loop limits, automation messages between 9am and 8pm, opt-out respect, one marketing message per lead in 7 days.</div></section>';
    echo '<section class="card" id="settings"><h2>Settings (Owner)</h2><ul>'
        . '<li><strong>General:</strong> app name, logo, timezone, business type, daily report email.</li>'
        . '<li><strong>WhatsApp:</strong> WhatsApp Setup, message wording, paid messages (Advanced).</li>'
        . '<li><strong>Webhooks:</strong> property portals and ads send leads into the CRM automatically, using a secret key.</li>'
        . '<li><strong>Mobile App:</strong> recording folder and APK file.</li>'
        . '<li><strong>Advanced:</strong> update source, data deletion on uninstall, audit log.</li>'
        . '</ul><p>To update the CRM, see <a href="#crm-update">Update the CRM</a>.</p>'
        . '<h3>Faster screens with Redis (server admin, optional)</h3><p>The CRM works without it. If your hosting has Redis, your server admin can add these lines to <code>wp-config.php</code>. Port and password are needed only if your Redis uses them.</p>'
        . '<pre>define(\'MYCRM_REDIS_HOST\', \'127.0.0.1\');
define(\'MYCRM_REDIS_PORT\', 6379);
define(\'MYCRM_REDIS_PASSWORD\', \'your-password\');</pre>'
        . '<p class="muted">It caches counts and report numbers for a short time and clears them when something is saved. If Redis stops, the CRM carries on as normal.</p></section>';
    echo '<section class="card" id="landing"><h2>Website and public pages</h2>'
        . '<ol><li>Open <strong>Settings &gt; Contact / Public Pages</strong>.</li><li>Tick <em>Show the landing page at the site home</em>. Fill in headline, phone, WhatsApp, email and address.</li><li>Press <strong>Save Settings</strong>.</li><li>To change the page text, press <strong>Edit text</strong> on the same tab (WordPress administrator).</li></ol>'
        . '<p class="muted">Privacy Policy is public and linked from the landing page and the login screen. Empty details are not shown.</p></section>';
    mycrms_guide_howto(['crm-update']);
    echo '<section class="card" id="security"><h2>Security and privacy</h2><ul>'
        . '<li>Every screen and save checks your role. Sales users cannot open other people’s leads.</li>'
        . '<li>Phone recordings are stored in a private folder and played only through a logged-in, permission-checked link.</li>'
        . '<li>Phone app tokens are stored as hashes; pairing codes are single-use and expire in 15 minutes; pairing attempts are rate limited.</li>'
        . '<li>Passwords and API secrets are never shown again after saving. Put secrets in <code>wp-config.php</code> for the strongest setup.</li>'
        . '<li>Use HTTPS in production, strong unique passwords, and remove users who leave (Team → deactivate).</li></ul></section>';
    $fix = [
        'You cannot see a lead'=>'You see only leads given to you (or your team). Ask your manager.',
        'A screen or button is missing'=>'Look under <b>More</b>. Not there? The Owner may have turned it off in Features &amp; Access.',
        '“Duplicate phone number”'=>'The lead exists. Open it from the message.',
        'Cannot save as Rejected or Follow-Up'=>'Fill the reason or date the form asks for.',
        'No WhatsApp button on a lead'=>'Edit the lead. Set WhatsApp Consent to <b>Opted in</b>, only after the customer agrees.',
        'The chatbot does not reply'=>'Owner: open <b>WhatsApp Setup</b>, then <b>Ready</b>. Press <b>Fix</b> beside each open item.',
        'No WhatsApp alerts'=>'Send <b>Hi</b> to the business number. More: <a href="#alerts">WhatsApp Alerts</a>.',
        'A call has no recording'=>'Open <b>Mobile App</b>. Check your phone shows Active. More: <a href="#app-fix">Fix phone problems</a>.',
        'Phone app says invalid code'=>'Codes last 15 minutes and work once. Make a new one.',
        'No APK to download'=>'Owner: open <b>Settings &gt; Mobile App</b>. Press <b>Fetch latest APK</b> or upload the file.',
        'Lost a phone'=>'Open <b>Mobile App</b>. Press <b>Disconnect</b> beside it.',
        'Bulk Assign is grey'=>'Tick at least one lead first.',
        'A list looks too short'=>'Long lists are split into pages. Press <b>Next</b> at the bottom.',
        'Import skipped rows'=>'Those phones already exist, or the phone is not valid.',
        'Excel file rejected'=>'Save it as CSV UTF-8 first.',
        'A person cannot log in'=>'Open <b>Team</b>. Check the status is Active.',
        'Numbers in a report look wrong'=>'Check the dates and the user filter. Press <b>Filter</b>.',
        'Leads from ads do not arrive'=>'Owner: open <b>Lead Sources</b> or <b>Integrations</b>. Read the last error.',
        'A screen looks old after an update'=>'Reload with Cmd or Ctrl + Shift + R.',
        'Check for Updates fails'=>'The server needs internet. A private repo needs a token in <b>Settings &gt; Advanced</b>.',
    ];
    echo '<section class="card" id="help"><h2>Troubleshooting</h2><div class="table-wrap"><table class="table"><thead><tr><th>Problem</th><th>Fix</th></tr></thead><tbody>';
    foreach ($fix as $q => $a) { echo '<tr><td>' . esc_html($q) . '</td><td>' . wp_kses($a, ['b'=>[],'a'=>['href'=>[]]]) . '</td></tr>'; }
    echo '</tbody></table></div></section>';
    echo '<section class="card" id="api"><h2>Phone app API (developers)</h2><p class="muted">Base: <code>' . esc_html(rest_url('mycrm/v1/')) . '</code>. After pairing, send <code>X-CRM-Device-Token: &lt;token&gt;</code> on every call. Use HTTPS in production.</p>'
        . '<div class="table-wrap"><table class="table"><thead><tr><th>Endpoint</th><th>Purpose</th></tr></thead><tbody>'
        . '<tr><td><code>POST devices/pair</code> pairing_code, name</td><td>Returns device_token (once).</td></tr>'
        . '<tr><td><code>GET devices/config</code></td><td>Recording folder, max size, allowed types.</td></tr>'
        . '<tr><td><code>POST devices/heartbeat</code></td><td>Marks the phone online; returns config.</td></tr>'
        . '<tr><td><code>POST devices/disconnect</code></td><td>Revokes this phone\'s token.</td></tr>'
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
            'scope'=>$base,'display'=>'standalone','orientation'=>'portrait','background_color'=>'#101a33','theme_color'=>'#101a33',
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
            . "self.addEventListener('activate',e=>{e.waitUntil(caches.keys().then(k=>Promise.all(k.filter(x=>x!==V).map(x=>caches.delete(x)))).then(()=>self.registration.navigationPreload&&self.registration.navigationPreload.enable()).then(()=>self.clients.claim()));});\n"
            . "self.addEventListener('fetch',e=>{const r=e.request;if(r.method!=='GET')return;const u=new URL(r.url);\n"
            . " if(u.pathname.startsWith('" . wp_parse_url($assets, PHP_URL_PATH) . "')){e.respondWith(caches.open(V).then(c=>c.match(r).then(h=>h||fetch(r).then(n=>{if(n.ok)c.put(r,n.clone());return n;}))));return;}\n"
            . " if(r.mode==='navigate'){e.respondWith(Promise.resolve(e.preloadResponse).then(p=>p||fetch(r)).catch(()=>caches.match(OFFLINE)));}});\n";
        exit;
    }
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Offline</title>'
        . '<style>body{font-family:system-ui;background:#101a33;color:#fff;display:grid;place-items:center;min-height:100vh;margin:0;text-align:center;padding:24px}'
        . 'a,button{background:#2f45b0;color:#fff;border:0;border-radius:12px;padding:14px 22px;font-size:16px;font-weight:700;text-decoration:none}</style></head><body><div><h1>You are offline</h1>'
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
    // Returns 'Y-m-d H:i:s' in site time. Values without a zone are already site time.
    $v = trim((string) $value);
    if (ctype_digit($v) && strlen($v) >= 10) { // epoch seconds or milliseconds
        return wp_date('Y-m-d H:i:s', (int) (strlen($v) >= 13 ? substr($v, 0, -3) : $v));
    }
    if (!preg_match('/^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2})(:\d{2})?(?:\.\d+)?(Z|[+-]\d{2}:?\d{2})?$/', $v, $m)) { return $v; }
    $local = $m[1] . ' ' . $m[2] . (!empty($m[3]) ? $m[3] : ':00');
    if (empty($m[4])) { return $local; }
    try { return (new DateTimeImmutable($local . $m[4]))->setTimezone(wp_timezone())->format('Y-m-d H:i:s'); }
    catch (Exception $e) { return ''; }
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
    if (mycrms_level() < 1 || mycrms_level() > 4 || mycrms_module_denied('call-app')) { wp_die('No access.', '', 403); }
    $path = mycrms_apk_path();
    if (!mycrms_apk_info()) { wp_die('The APK has not been uploaded yet. Ask the Owner.', 'APK not available', 404); }
    nocache_headers();
    header('Content-Type: application/vnd.android.package-archive');
    $brand = sanitize_file_name(strtolower(mycrms_app_name()));
    header('Content-Disposition: attachment; filename="' . ($brand !== '' ? $brand : 'mycrm') . '-app.apk"');
    header('Content-Length: ' . filesize($path));
    header('X-Content-Type-Options: nosniff');
    while (ob_get_level()) { ob_end_clean(); }
    readfile($path);
    exit;
}
