<?php
/**
 * Features & Access: which modules and actions each role, team and member gets.
 *
 * Everything here can only RESTRICT. The role checks already in each page and handler
 * remain the ceiling, so an "allow" override never grants more than the role could have,
 * and with no saved settings the CRM behaves exactly as before.
 */
if (!defined('ABSPATH')) { exit; }

/** key => [label, lowest role level (highest number) that can ever have it]. */
function mycrms_access_modules(): array {
    return [
        'dashboard'=>['Dashboard',5],'leads'=>['Leads',5],'pipeline'=>['Pipeline',4],'follow-ups'=>['Follow-Ups',4],
        'whatsapp'=>['WhatsApp Queue',4],'chatbot'=>['WhatsApp Chatbot',4],'whatsapp-alerts'=>['WhatsApp Alerts',5],'site-visits'=>['Site Visits',4],'calls'=>['Call Reports',4],
        'properties'=>['Properties',5],'projects'=>['Projects',5],'targets'=>['Targets',3],'automations'=>['Automations',3],
        'reports'=>['Reports',4],'call-app'=>['Mobile App',4],'import'=>['Import',2],'team'=>['Team',2],
        'settings'=>['Settings',1],'guide'=>['Guide',5],'profile'=>['Profile',5],'lead-sources'=>['Lead Sources',1],
        'untouched'=>['Untouched Leads',4],'campaigns'=>['Campaigns',3],'forms'=>['Forms',2],'integrations'=>['Integrations',1],'messages'=>['Messages',1],
        'huddle'=>['Huddle (team calls)',4],'chat'=>['Team Chat',4],
    ];
}
function mycrms_access_caps(): array {
    return [
        'delete'=>['Delete leads, properties, projects',2],'export'=>['Export (CSV and calendar)',4],'import'=>['Import CSV',2],
        'bulk_assign'=>['Bulk assign leads',3],'whatsapp'=>['Send WhatsApp',4],'recordings'=>['Play call recordings',4],
        'automations'=>['Create and publish automations',2],'team'=>['Add and manage users and teams',2],
        'inventory'=>['Add and edit properties and projects',2],
        'pipelines'=>['Edit pipelines and stages',2],
    ];
}
/** Capabilities that stay with the Owner until switched on for someone: saved as grants, not as denials. */
function mycrms_access_opt_in(): array { return ['pipelines']; }
/** Owner always; a Manager only when Features & Access allows it. */
function mycrms_can_edit_pipelines(): bool {
    $level = mycrms_level();
    return $level === 1 || ($level === 2 && !mycrms_cap_denied('pipelines'));
}
/** Narrower lead visibility a role may be limited to. Roles not listed keep their fixed scope. */
function mycrms_access_scopes(int $level): array {
    return [2=>['team'=>'Own team only','own'=>'Own leads only'], 3=>['own'=>'Own leads only']][$level] ?? [];
}
function mycrms_access_default_scope_label(int $level): string {
    return [1=>'All leads',2=>'All leads',3=>'Team leads',4=>'Own leads',5=>'Submitted leads'][$level] ?? '';
}
/** Sidebar entries shown directly. The rest are grouped under "More". */
function mycrms_access_default_main(): array {
    return ['dashboard','leads','follow-ups','site-visits','pipeline','properties'];
}
/** Never restrictable: Dashboard and Profile for everyone; Leads and Settings for the Owner. */
function mycrms_access_locked(string $kind, string $key, int $level): bool {
    if ($kind === 'mod') { return $key === 'dashboard' || $key === 'profile' || ($level === 1 && ($key === 'leads' || $key === 'settings')); }
    return $level === 1; // the Owner always keeps every capability
}

function mycrms_access_config(): array {
    $c = get_option('mycrm_access', []);
    return is_array($c) ? $c : [];
}

/* ---------------- Resolver (pure) ---------------- */

/** True when the saved settings take this module/capability away from someone whose role would otherwise have it. */
function mycrms_access_resolve(array $cfg, string $kind, string $key, int $level, int $team, int $uid): bool {
    $list = $kind === 'mod' ? mycrms_access_modules() : mycrms_access_caps();
    if (!isset($list[$key]) || $level < 1 || $level > $list[$key][1]) { return false; } // the role check in the CRM already refuses
    if (mycrms_access_locked($kind, $key, $level)) { return false; }
    if ($kind === 'mod' && in_array($key, (array) ($cfg['off'] ?? []), true)) { return true; }
    $state = $kind === 'cap' && in_array($key, mycrms_access_opt_in(), true)
        ? (in_array($key, (array) ($cfg['roles'][$level]['grant'] ?? []), true) ? 'allow' : 'deny')
        : (in_array($key, (array) ($cfg['roles'][$level][$kind] ?? []), true) ? 'deny' : 'allow');
    if ($level > 1) { // team first, then the member, so the member wins
        foreach ([$team > 0 ? ($cfg['teams'][$team] ?? []) : [], $cfg['users'][$uid] ?? []] as $o) {
            $v = $o[$kind][$key] ?? '';
            if ($v === 'allow' || $v === 'deny') { $state = $v; }
        }
    }
    return $state === 'deny';
}

/** 'team' or 'own' when lead visibility is narrowed; null keeps the role's normal scope. */
function mycrms_access_resolve_scope(array $cfg, int $level, int $team, int $uid): ?string {
    $options = mycrms_access_scopes($level);
    if (!$options) { return null; }
    $v = (string) ($cfg['roles'][$level]['scope'] ?? '');
    foreach ([$team > 0 ? ($cfg['teams'][$team] ?? []) : [], $cfg['users'][$uid] ?? []] as $o) {
        if (!empty($o['scope'])) { $v = (string) $o['scope']; }
    }
    return isset($options[$v]) ? $v : null;
}

/* ---------------- Current / given user ---------------- */

function mycrms_access_denied(string $kind, string $key, int $uid = 0): bool {
    $level = $uid ? mycrms_user_level($uid) : mycrms_level();
    $uid = $uid ?: get_current_user_id();
    return mycrms_access_resolve(mycrms_access_config(), $kind, $key, $level, mycrms_team_id($uid), $uid);
}
function mycrms_module_denied(string $key, int $uid = 0): bool { return mycrms_access_denied('mod', $key === '' ? 'dashboard' : $key, $uid); }
function mycrms_cap_denied(string $key, int $uid = 0): bool { return mycrms_access_denied('cap', $key, $uid); }
function mycrms_access_scope(int $uid = 0): ?string {
    $level = $uid ? mycrms_user_level($uid) : mycrms_level();
    $uid = $uid ?: get_current_user_id();
    return mycrms_access_resolve_scope(mycrms_access_config(), $level, mycrms_team_id($uid), $uid);
}
/** SQL condition for a narrowed scope; same shape as mycrms_scope_where(). */
function mycrms_access_scope_where(string $scope, string $prefix): array {
    $team = mycrms_team_id();
    if ($scope === 'team' && $team > 0) {
        return ["(({$prefix}team_id = %d AND {$prefix}team_id > 0) OR {$prefix}assigned_to = %d)", [$team, get_current_user_id()]];
    }
    return ["{$prefix}assigned_to = %d", [get_current_user_id()]];
}
function mycrms_access_scope_allows(string $scope, $lead, int $uid): bool {
    if ((int) $lead->assigned_to === $uid) { return true; }
    $team = mycrms_team_id($uid);
    return $scope === 'team' && $team > 0 && (int) $lead->team_id === $team;
}

/* ---------------- Enforcement ---------------- */

/** admin-post / AJAX action (without "mycrms_") => [modules it belongs to, capabilities it needs]. */
function mycrms_access_actions(): array {
    $map = [];
    foreach (['save_lead','stage_change','add_call','add_note','complete_followup','visit_done','lead_tag','lead_extras',
        'save_booking','visit_outcome','save_view','delete_view','lead_language'] as $a) { $map[$a] = [['leads'],[]]; }
    foreach (['save_workflow','workflow_status','workflow_revert','workflow_template','workflow_duplicate','save_smart_list','manual_enroll'] as $a) {
        $map[$a] = [['automations'],['automations']];
    }
    foreach (['add_user','edit_user','toggle_user','reset_password','reset_2fa','add_team'] as $a) { $map[$a] = [['team'],['team']]; }
    return $map + [
        'delete_lead'=>[['leads'],['delete']],'bulk_assign'=>[['leads'],['bulk_assign']],
        'whatsapp_click'=>[['leads'],['whatsapp']],'whatsapp_api_send'=>[['leads'],['whatsapp']],
        'wa_reply'=>[['leads'],['whatsapp']],'shortlist'=>[['leads'],['whatsapp']],'wa_queue'=>[['whatsapp'],['whatsapp']],
        'save_property'=>[['properties'],['inventory']],'delete_property'=>[['properties'],['inventory','delete']],
        'save_project'=>[['projects'],['inventory']],'delete_project'=>[['projects'],['inventory','delete']],
        'import_properties'=>[['properties'],['import','inventory']],
        'import_leads'=>[['import'],['import']],'sample_csv'=>[['import'],['import']],
        'save_targets'=>[['targets'],[]],'export_calls'=>[['calls'],['export']],'export_reports'=>[['reports'],['export']],
        'intake_key'=>[['lead-sources'],[]],'intake_save'=>[['lead-sources'],[]],'intake_test'=>[['lead-sources'],[]],
        'calendar_ics'=>[[],['export']],'recording'=>[[],['recordings']],'pairing_code'=>[['call-app'],[]],
        'bulk_action'=>[['leads'],[]],'save_sla'=>[['untouched'],[]],'save_campaign'=>[['campaigns'],[]],
        'campaign_cancel'=>[['campaigns'],[]],'save_funnel'=>[['automations'],['automations']],
        'bot_reply'=>[['chatbot'],['whatsapp']],'bot_status'=>[['chatbot'],[]],'bot_test'=>[['chatbot'],[]],'bot_faq'=>[['chatbot'],[]],
        'bot_unanswered'=>[['chatbot'],[]],'bot_setup'=>[['chatbot'],[]],'bot_toggle'=>[['chatbot'],[]],
        'bot_rule'=>[['chatbot'],[]],'bot_text'=>[['chatbot'],[]],'bot_know'=>[['chatbot'],[]],'bot_undo'=>[['chatbot'],[]],'bot_review'=>[['chatbot'],[]],
        'bot_update'=>[['chatbot'],[]],'bot_doc'=>[['chatbot'],[]],'bot_doc_get'=>[['chatbot'],['export']],'bot_example'=>[['chatbot'],[]],
        'alert_prefs'=>[['whatsapp-alerts'],[]],'alert_person'=>[['whatsapp-alerts'],[]],'alert_schedule'=>[['whatsapp-alerts'],[]],'alert_setup'=>[['whatsapp-alerts'],[]],'alert_resend'=>[['whatsapp-alerts'],[]],'alert_test'=>[['whatsapp-alerts'],[]],
        'wa_setup_number'=>[['settings'],[]],'wa_setup_free'=>[['settings'],[]],'wa_setup_token'=>[['settings'],[]],'wa_setup_status'=>[['settings'],[]],'wa_setup_bot'=>[['settings','chatbot'],[]],'wa_setup_team'=>[['settings','whatsapp-alerts'],[]],
        'restore_lead'=>[['leads'],['delete']],'export_leads'=>[['leads'],['export']],
    ];
}
function mycrms_access_action_denied(string $action): bool {
    [$mods, $caps] = mycrms_access_actions()[$action] ?? [[],[]];
    foreach ($mods as $m) { if (mycrms_module_denied($m)) { return true; } }
    foreach ($caps as $c) { if (mycrms_cap_denied($c)) { return true; } }
    return false;
}
/** Runs before the handler itself (priority 1). Nonce and role checks still happen in the handler. */
function mycrms_access_gate(string $action): void {
    if (!is_user_logged_in() || !mycrms_can_use()) { return; } // the handler refuses these itself
    $denied = mycrms_access_action_denied($action);
    if (!$denied && mycrms_access_scope() !== null) {
        // Two handlers act on any lead id by role alone, and the workflow test reads the newest lead.
        if ($action === 'delete_lead' || $action === 'manual_enroll') {
            $lead = mycrms_get_lead((int) ($_POST['lead_id'] ?? 0));
            $denied = $lead && !mycrms_can_access_lead($lead);
        }
        if ($action === 'save_workflow' && mycrms_request_key($_POST, 'save_action') === 'test') { $denied = true; }
    }
    if (!$denied) { return; }
    mycrms_audit('access_denied', 'action', 0, $action);
    $message = 'Your access settings do not allow this. Ask the CRM Owner.';
    if (wp_doing_ajax()) { wp_send_json_error(['message'=>$message], 403); }
    wp_die(esc_html($message), '', 403);
}
foreach (array_keys(mycrms_access_actions()) as $mycrms_action) {
    foreach (['admin_post_','wp_ajax_'] as $mycrms_prefix) {
        add_action($mycrms_prefix . 'mycrms_' . $mycrms_action, static function () use ($mycrms_action): void {
            mycrms_access_gate($mycrms_action);
        }, 1);
    }
}
unset($mycrms_action, $mycrms_prefix);

/**
 * Row-level guard. MySQL has no row-level security, so this runs before every CRM form and AJAX handler:
 * a request that names a lead, or something that belongs to one, stops here unless the user may see that lead.
 * The handlers still make their own (often stricter) check.
 */
function mycrms_row_guard_leads(array $in): array {
    global $wpdb;
    $ids = [];
    $int = static fn(string $k): int => is_scalar($in[$k] ?? null) ? (int) $in[$k] : 0;
    if ($int('lead_id') > 0) { $ids[] = $int('lead_id'); }
    foreach (['followup_id'=>'followups', 'queue_id'=>'wa_queue', 'call'=>'calls', 'call_id'=>'calls'] as $key => $table) {
        if ($int($key) > 0) { $ids[] = (int) $wpdb->get_var($wpdb->prepare('SELECT lead_id FROM ' . mycrms_table($table) . ' WHERE id=%d', $int($key))); }
    }
    return array_values(array_unique(array_filter($ids)));
}
function mycrms_row_guard(array $in): bool {
    foreach (mycrms_row_guard_leads($in) as $id) {
        $lead = mycrms_get_lead($id);
        if ($lead && !mycrms_can_access_lead($lead)) { return false; } // a missing lead is the handler's "not found"
    }
    return true;
}
add_action('admin_init', function (): void {
    $action = $_REQUEST['action'] ?? '';
    if (!is_string($action) || !str_starts_with($action, 'mycrms_') || !is_user_logged_in() || !mycrms_can_use()) { return; }
    if (!in_array(basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')), ['admin-post.php', 'admin-ajax.php'], true)) { return; }
    // Both sources: a handler may read either one.
    if (mycrms_row_guard((array) $_GET) && mycrms_row_guard((array) $_POST)) { return; }
    mycrms_audit('access_denied', 'action', 0, substr($action, 7));
    if (wp_doing_ajax()) { wp_send_json_error(['message'=>'You cannot access that lead.'], 403); }
    wp_die('You cannot access that lead.', '', 403);
}, 1);

/** Phone app uploads: the device token has already been checked when this filter runs. */
add_filter('rest_dispatch_request', function ($result, $request, $route) {
    if (!in_array($route, ['/mycrm/v1/devices/call-events','/mycrm/v1/devices/recordings/upload'], true)) { return $result; }
    $uid = (int) $request->get_param('_device_user_id');
    if ($uid && mycrms_module_denied('call-app', $uid)) {
        return new WP_REST_Response(['status'=>'error','message'=>'The mobile app is turned off for this user.'], 403);
    }
    return $result;
}, 10, 3);

/** Page routes. $parts is the /crm/ path split on "/". */
function mycrms_access_route_denied(array $parts): bool {
    $page = (string) ($parts[0] ?? ''); $sub = (string) ($parts[1] ?? '');
    if (isset(mycrms_access_modules()[$page]) && mycrms_module_denied($page)) { return true; }
    if (($page === 'properties' || $page === 'projects') && $sub !== '') { return mycrms_cap_denied('inventory'); }
    if ($page === 'automations' && $sub !== '' && $sub !== 'runs') { return mycrms_cap_denied('automations'); }
    if ($page === 'whatsapp-setup') { return mycrms_module_denied('settings'); }
    if ($page === 'import') { return mycrms_cap_denied('import'); }
    return false;
}

/* ---------------- Menu ---------------- */

function mycrms_access_menu(array $menu): array {
    $menu = array_values(array_filter($menu, static fn($i) => !mycrms_module_denied($i[0])));
    if (mycrms_level() === 1) { $menu[] = ['access','Features & Access','settings']; }
    return $menu;
}
/** [shown in the sidebar, grouped under "More"] */
function mycrms_access_split_menu(array $menu): array {
    $main = mycrms_access_config()['main'] ?? mycrms_access_default_main();
    $out = [[], []];
    foreach (mycrms_nav_sort($menu) as $item) { $out[in_array($item[0] === '' ? 'dashboard' : $item[0], (array) $main, true) ? 0 : 1][] = $item; }
    return $out;
}

/* ---------------- Hide controls the user cannot use ---------------- */

/** Stylesheet link plus hide rules. Cosmetic only: the gates above are what enforce. */
function mycrms_access_head(): string {
    $out = '<link rel="stylesheet" href="' . esc_url(MYCRMS_URL . 'assets/css/access.css?ver=' . MYCRMS_VERSION . '.' . (int) @filemtime(MYCRMS_PATH . 'assets/css/access.css')) . '">'
        . '<link rel="stylesheet" href="' . esc_url(MYCRMS_URL . 'assets/css/today.css?ver=' . MYCRMS_VERSION . '.' . (int) @filemtime(MYCRMS_PATH . 'assets/css/today.css')) . '">';
    if (!is_user_logged_in() || !mycrms_can_use()) { return $out; }
    $url = static fn(string $route): string => str_replace(['\\','"','<','>'], '', mycrms_url($route));
    $hide = [];
    foreach (array_keys(mycrms_access_modules()) as $m) {
        if ($m === 'dashboard' || !mycrms_module_denied($m)) { continue; }
        $hide[] = 'a[href^="' . $url($m) . '"]';
        if ($m === 'leads') { array_push($hide, '.top-search', '.fab'); }
    }
    foreach (array_keys(mycrms_access_actions()) as $a) {
        if (!mycrms_access_action_denied($a)) { continue; }
        if ($a === 'bulk_assign') { continue; } // its form wraps the whole table; the assign controls are not rendered at all
        $hide[] = 'form:has(input[name="action"][value="mycrms_' . $a . '"])';
        $hide[] = 'a[href*="action=mycrms_' . $a . '"]';
    }
    if (mycrms_cap_denied('inventory')) {
        foreach (['properties','projects'] as $m) {
            $hide[] = 'a[href="' . $url($m . '/new') . '"]';
            $hide[] = '.row-actions a.btn-ghost[href^="' . $url($m) . '"]:not([href*="?"])';
        }
    }
    if (mycrms_cap_denied('automations')) { $hide[] = 'a[href="' . $url('automations/new') . '"]'; }
    if (mycrms_cap_denied('import')) { $hide[] = 'a[href="' . $url('import') . '"]'; }
    // One rule per selector, so a browser without :has() drops only that rule.
    if ($hide) { $out .= '<style>' . implode('', array_map(static fn($s) => $s . '{display:none!important}', $hide)) . '</style>'; }
    return $out;
}

/* ---------------- Saving ---------------- */

/** Role matrix, global toggles and sidebar layout from the main form. Checked means on. */
function mycrms_access_sanitize_roles(array $cfg, array $in): array {
    $cfg['off'] = []; $cfg['main'] = []; $cfg['roles'] = [];
    $cfg['live_off'] = empty($in['live']); // inc/huddle.php: mycrms_team_mode()
    foreach (mycrms_access_modules() as $key => $m) {
        if (empty($in['on'][$key]) && !mycrms_access_locked('mod', $key, 2)) { $cfg['off'][] = $key; }
        if (!empty($in['main'][$key])) { $cfg['main'][] = $key; }
    }
    if (!empty($in['main']['access'])) { $cfg['main'][] = 'access'; }
    foreach ([1,2,3,4,5] as $level) {
        foreach (['mod'=>mycrms_access_modules(), 'cap'=>mycrms_access_caps()] as $kind => $list) {
            foreach ($list as $key => $item) {
                if ($level > $item[1] || mycrms_access_locked($kind, $key, $level)) { continue; }
                // Unchecked boxes are not posted, so "absent" means denied.
                if ($kind === 'cap' && in_array($key, mycrms_access_opt_in(), true)) {
                    if (!empty($in['role'][$level][$kind][$key])) { $cfg['roles'][$level]['grant'][] = $key; }
                } elseif (empty($in['role'][$level][$kind][$key])) { $cfg['roles'][$level][$kind][] = $key; }
            }
        }
        $scope = (string) ($in['role'][$level]['scope'] ?? '');
        if (isset(mycrms_access_scopes($level)[$scope])) { $cfg['roles'][$level]['scope'] = $scope; }
    }
    return $cfg;
}
/** One team or member override: inherit (not stored) / allow / deny. */
function mycrms_access_sanitize_override(array $in): array {
    $out = [];
    foreach (['mod'=>mycrms_access_modules(), 'cap'=>mycrms_access_caps()] as $kind => $list) {
        foreach ($list as $key => $item) {
            $v = $in[$kind][$key] ?? '';
            if (($v === 'allow' || $v === 'deny') && !mycrms_access_locked($kind, $key, 2)) { $out[$kind][$key] = $v; }
        }
    }
    $scope = (string) ($in['scope'] ?? '');
    if (in_array($scope, ['default','team','own'], true)) { $out['scope'] = $scope; }
    return $out;
}
/** Presets change which modules are on and where they sit. Role, team and member rules are kept, except on reset. */
function mycrms_access_preset(array $cfg, string $preset): array {
    if ($preset === 'reset') { return []; }
    if ($preset === 'simple') {
        $cfg['off'] = ['pipeline','whatsapp','calls','projects','targets','automations','reports','call-app','import','campaigns','huddle','chat'];
        $cfg['main'] = ['dashboard','leads','follow-ups','site-visits','properties'];
    } elseif ($preset === 'standard') {
        unset($cfg['off'], $cfg['main']);
    } elseif ($preset === 'full') {
        $cfg['off'] = [];
        $cfg['main'] = array_merge(array_keys(mycrms_access_modules()), ['access']);
    }
    return $cfg;
}

add_action('admin_post_mycrms_save_access', function (): void {
    mycrms_check_nonce('mycrms_save_access');
    if (mycrms_level() !== 1) { wp_die('Features & Access is for the Owner only.', '', 403); }
    $in = wp_unslash($_POST);
    $cfg = mycrms_access_config();
    $section = mycrms_request_key($_POST, 'section');
    $args = [];
    if (empty($in['complete'])) { // the last field of every form: missing means PHP truncated the request
        mycrms_notice_redirect('access', 'The form arrived incomplete. Nothing was changed.', true);
    }
    if ($section === 'preset') {
        $preset = mycrms_request_key($_POST, 'preset');
        if (!in_array($preset, ['simple','standard','full','reset'], true)) { mycrms_notice_redirect('access', 'Unknown preset.', true); }
        $cfg = mycrms_access_preset($cfg, $preset);
        $detail = 'Preset: ' . $preset;
    } elseif ($section === 'roles') {
        $cfg = mycrms_access_sanitize_roles($cfg, $in);
        $detail = 'Roles and modules. Off: ' . (implode(', ', $cfg['off']) ?: 'none');
    } elseif ($section === 'override') {
        $type = mycrms_request_key($_POST, 'target_type') === 'teams' ? 'teams' : 'users';
        $id = (int) ($_POST['target_id'] ?? 0);
        $valid = $type === 'teams'
            ? in_array($id, array_map(static fn($t) => (int) $t->id, mycrms_teams()), true)
            : mycrms_user_level($id) > 1;
        if (!$valid) { mycrms_notice_redirect('access', 'Pick a valid team or member.', true); }
        $override = empty($in['clear']) ? mycrms_access_sanitize_override($in) : [];
        if ($override) { $cfg[$type][$id] = $override; } else { unset($cfg[$type][$id]); }
        $args = ['target'=>($type === 'teams' ? 't' : 'u') . $id];
        $detail = ($type === 'teams' ? 'Team ' : 'User ') . $id . ': ' . (wp_json_encode($override) ?: '');
    } else {
        mycrms_notice_redirect('access', 'Nothing to save.', true);
    }
    update_option('mycrm_access', $cfg, false);
    mycrms_audit('access_changed', 'settings', 0, $detail);
    mycrms_notice_redirect('access', 'Access settings saved.', false, $args);
});

/* ---------------- Screen ---------------- */

function mycrms_access_form_open(string $section, string $class = '', string $attrs = ''): void {
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="' . esc_attr($class) . '" ' . $attrs . '>'
        . '<input type="hidden" name="action" value="mycrms_save_access"><input type="hidden" name="section" value="' . esc_attr($section) . '">';
    wp_nonce_field('mycrms_save_access');
}
function mycrms_access_box(string $name, bool $checked, string $label, bool $disabled = false): string {
    return '<label class="ax-box"><input type="checkbox" name="' . esc_attr($name) . '" value="1"' . checked($checked, true, false)
        . ($disabled ? ' disabled' : '') . '><span class="sr-only">' . esc_html($label) . '</span></label>';
}

/** The Screens table follows the side menu's groups. A screen missing from the menu groups goes under Settings. */
function mycrms_access_groups(): array {
    $menu = mycrms_nav_groups(); $all = array_keys(mycrms_access_modules());
    $groups = ['Work'=>$menu['Work'], 'Team talk'=>['huddle','chat']] + $menu;
    $groups['Settings'] = array_merge($groups['Settings'], array_diff($all, array_merge(...array_values($groups))));
    return array_filter(array_map(static fn($keys) => array_values(array_intersect($keys, $all)), $groups));
}
function mycrms_page_access(): void {
    if (mycrms_level() !== 1) { mycrms_notice_redirect('', 'You do not have access to that screen.', true); }
    $cfg = mycrms_access_config();
    $roles = []; foreach (mycrms_role_levels() as $lvl => $r) { $roles[$lvl] = $r[1]; }
    $off = (array) ($cfg['off'] ?? []);
    $main = (array) ($cfg['main'] ?? mycrms_access_default_main());

    echo '<div class="page-head"><div><h1>Features &amp; Access</h1><p class="subtitle">Choose what your team sees and can do. Only the Owner can open this screen.</p></div></div>';

    mycrms_access_form_open('preset', 'card ax-presets');
    echo '<h2>Quick presets</h2><p class="muted">Simple keeps the daily screens only. Standard turns everything on with a short sidebar. Full also shows every entry in the sidebar. Presets keep your role, team and member rules; Reset clears them.</p><div class="ax-row">';
    foreach (['simple'=>'Simple','standard'=>'Standard','full'=>'Full'] as $k => $label) {
        echo '<button class="btn btn-ghost" type="submit" name="preset" value="' . esc_attr($k) . '">' . esc_html($label) . '</button>';
    }
    echo '<button class="btn btn-ghost ax-reset" type="submit" name="preset" value="reset" data-ax-confirm="Reset all features and access rules to the defaults?">Reset to defaults</button></div>'
        . '<input type="hidden" name="complete" value="1"></form>';

    mycrms_access_form_open('roles', 'ax-form', 'data-ax-form');
    echo '<section class="card"><div class="ax-head"><div><h2>Screens</h2><p class="muted">Off hides a screen for everyone and blocks its actions. The role columns decide who sees it. A dash means that role can never have it.</p></div>'
        . '<label class="ax-find">Find a screen<input type="search" data-ax-find placeholder="Type a name" autocomplete="off"></label></div>'
        . '<div class="ax-scroll"><table class="ax-table ax-screens"><thead><tr><th scope="col">Screen</th><th scope="col">On</th><th scope="col">In sidebar</th>';
    foreach ($roles as $label) { echo '<th scope="col">' . esc_html($label) . '</th>'; }
    echo '</tr></thead>';
    $row = static function (string $key, array $m) use ($cfg, $roles, $off, $main): void {
        $locked_all = mycrms_access_locked('mod', $key, 2);
        echo '<tr><th scope="row">' . esc_html($m[0]) . '</th><td class="ax-on">' . mycrms_access_box("on[$key]", $locked_all || !in_array($key, $off, true), $m[0] . ' on', $locked_all)
            . '</td><td>' . (in_array($key, ['huddle','chat'], true) ? '<small class="muted">Top bar</small>' : mycrms_access_box("main[$key]", in_array($key, $main, true), $m[0] . ' in sidebar')) . '</td>';
        foreach ($roles as $lvl => $label) {
            if ($lvl > $m[1]) { echo '<td><span aria-hidden="true">—</span><span class="sr-only">Not available</span></td>'; continue; }
            $locked = mycrms_access_locked('mod', $key, $lvl);
            echo '<td>' . mycrms_access_box("role[$lvl][mod][$key]", $locked || !in_array($key, (array) ($cfg['roles'][$lvl]['mod'] ?? []), true), $label . ': ' . $m[0], $locked) . '</td>';
        }
        echo '</tr>';
    };
    foreach (mycrms_access_groups() as $heading => $keys) {
        echo '<tbody><tr class="ax-group"><th colspan="' . (3 + count($roles)) . '" scope="rowgroup">' . esc_html($heading) . '</th></tr>';
        foreach ($keys as $key) { $row($key, mycrms_access_modules()[$key]); }
        if ($heading === 'Settings') {
            echo '<tr><th scope="row">Features &amp; Access</th><td><small class="muted">Owner</small></td><td>' . mycrms_access_box('main[access]', in_array('access', $main, true), 'Features and Access in sidebar') . '</td>' . str_repeat('<td></td>', count($roles)) . '</tr>';
        }
        echo '</tbody>';
    }
    echo '</table></div><p class="muted" data-ax-none hidden>No screen has that name.</p></section><section class="card"><h2>Huddle and chat: server requests</h2><label class="check"><input type="checkbox" name="live" value="1"' . checked(empty($cfg['live_off']), true, false) . '> Check for calls and messages all the time (every 15 to 30 seconds)</label>'
        . '<p class="muted">Untick to save server requests. New messages then show when a CRM page opens, when Refresh is pressed in Chat, or when the phone app syncs (about every 10 minutes). A huddle rings only if the other person opens a CRM page within a minute.</p>'
        . '</section><section class="card"><h2>Actions</h2><p class="muted">What each role may do, and which leads it sees.</p><div class="ax-scroll"><table class="ax-table"><thead><tr><th scope="col">Can</th>';
    foreach ($roles as $label) { echo '<th scope="col">' . esc_html($label) . '</th>'; }
    echo '</tr></thead><tbody>';
    foreach (mycrms_access_caps() as $key => $c) {
        echo '<tr><th scope="row">' . esc_html($c[0]) . '</th>';
        foreach ($roles as $lvl => $label) {
            if ($lvl > $c[1]) { echo '<td><span aria-hidden="true">—</span><span class="sr-only">Not available</span></td>'; continue; }
            $locked = mycrms_access_locked('cap', $key, $lvl);
            // The role's own setting, without team or member exceptions.
            echo '<td>' . mycrms_access_box("role[$lvl][cap][$key]", !mycrms_access_resolve(['roles'=>$cfg['roles'] ?? []], 'cap', $key, $lvl, 0, 0), $label . ': ' . $c[0], $locked) . '</td>';
        }
        echo '</tr>';
    }
    echo '<tr><th scope="row">Leads visible</th>';
    foreach ($roles as $lvl => $label) {
        $options = mycrms_access_scopes($lvl);
        echo '<td>';
        if (!$options) { echo '<small class="muted">' . esc_html(mycrms_access_default_scope_label($lvl)) . '</small>'; }
        else { mycrms_select("role[$lvl][scope]", $options, (string) ($cfg['roles'][$lvl]['scope'] ?? ''), mycrms_access_default_scope_label($lvl), 'aria-label="' . esc_attr($label . ': leads visible') . '"'); }
        echo '</td>';
    }
    echo '</tr></tbody></table></div></section><div class="ax-bar"><button class="btn" type="submit">Save changes</button><span class="badge" role="status" data-ax-unsaved hidden>Unsaved changes</span></div>'
        . '<input type="hidden" name="complete" value="1"></form>';

    mycrms_access_overrides_card($cfg);
}

function mycrms_access_overrides_card(array $cfg): void {
    $teams = []; foreach (mycrms_teams() as $t) { $teams['t' . (int) $t->id] = 'Team: ' . $t->name; }
    $members = [];
    foreach (get_users(['role__in'=>['crm_manager','crm_team_leader','crm_sales','crm_channel_partner'],'orderby'=>'display_name']) as $u) {
        if (mycrms_user_level((int) $u->ID) > 1) { $members['u' . (int) $u->ID] = mycrms_person_name($u->display_name) . ' (' . mycrms_role_label((int) $u->ID) . ')'; }
    }
    $targets = $teams + $members;
    $target = mycrms_request_key($_GET, 'target');
    if (!isset($targets[$target])) { $target = ''; }

    echo '<section class="card" id="ax-overrides"><h2>Exceptions for one team or member</h2><p class="muted">"Inherit" follows the role. A member rule beats a team rule. "Allow" cannot exceed what the role can ever have, and cannot turn on a screen that is off for everyone.</p>';
    $have = [];
    foreach (['teams'=>'t','users'=>'u'] as $type => $p) {
        foreach (array_keys((array) ($cfg[$type] ?? [])) as $id) { if (isset($targets[$p . $id])) { $have[$p . $id] = $targets[$p . $id]; } }
    }
    if ($have) {
        echo '<p class="ax-row">';
        foreach ($have as $k => $label) { echo '<a class="btn btn-small btn-ghost" href="' . esc_url(mycrms_url('access', ['target'=>$k])) . '#ax-overrides">' . esc_html($label) . '</a>'; }
        echo '</p>';
    }
    echo '<form method="get" action="' . esc_url(mycrms_url('access')) . '#ax-overrides" class="ax-row"><label>Team or member';
    mycrms_select('target', $targets, $target, 'Select…');
    echo '</label><button class="btn btn-ghost" type="submit">Open</button></form>';
    if ($target === '') { echo '</section>'; return; }

    $type = $target[0] === 't' ? 'teams' : 'users';
    $id = (int) substr($target, 1);
    $current = (array) ($cfg[$type][$id] ?? []);
    $level = $type === 'users' ? mycrms_user_level($id) : 2; // a team can hold any non-Owner role
    mycrms_access_form_open('override', '', 'data-ax-form');
    echo '<input type="hidden" name="target_type" value="' . esc_attr($type) . '"><input type="hidden" name="target_id" value="' . $id . '"><h3>' . esc_html($targets[$target]) . '</h3><div class="ax-grid">';
    $choices = ['allow'=>'Allow','deny'=>'Hide'];
    foreach (['mod'=>mycrms_access_modules(), 'cap'=>mycrms_access_caps()] as $kind => $list) {
        foreach ($list as $key => $item) {
            if (mycrms_access_locked($kind, $key, 2) || ($type === 'users' && $level > $item[1]) || $item[1] < 2) { continue; }
            echo '<label>' . esc_html($item[0]);
            mycrms_select($kind . '[' . $key . ']', $choices, (string) ($current[$kind][$key] ?? ''), 'Inherit');
            echo '</label>';
        }
    }
    $scopes = $type === 'users' ? mycrms_access_scopes($level) : ['team'=>'Own team only','own'=>'Own leads only'];
    if ($scopes) {
        echo '<label>Leads visible';
        mycrms_select('scope', ['default'=>'Role maximum'] + $scopes, (string) ($current['scope'] ?? ''), 'Inherit');
        echo '</label>';
    }
    echo '</div><div class="ax-row ax-save"><button class="btn" type="submit">Save exception</button><button class="btn btn-ghost" type="submit" name="clear" value="1">Remove exception</button>'
        . '<span class="badge" data-ax-unsaved hidden>Unsaved changes</span></div><input type="hidden" name="complete" value="1"></form></section>';
}
