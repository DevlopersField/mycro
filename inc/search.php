<?php
/**
 * Top search: also finds screens, settings and actions.
 * The list is built here, per user, so it never offers something the role cannot open.
 * The pages themselves still check access; this only decides what to show.
 */
if (!defined('ABSPATH')) { exit; }

/** Extra words people type for a menu screen, keyed by menu slug. */
function mycrms_search_words(): array {
    return [
        ''            => 'home overview summary today',
        'leads'       => 'enquiries customers contacts clients',
        'pipeline'    => 'board kanban funnel stages deals',
        'follow-ups'  => 'followup reminders tasks callbacks due overdue',
        'whatsapp'    => 'whats app wa messages queue send chat',
        'site-visits' => 'visit appointment calendar schedule meeting',
        'calls'       => 'call log recordings phone reports',
        'properties'  => 'property inventory flats units plots listings',
        'projects'    => 'project builder towers inventory',
        'targets'     => 'goals quota achievement',
        'automations' => 'workflow rules auto automatic',
        'reports'     => 'analytics charts stats performance',
        'call-app'    => 'mobile app android apk phone pair qr code recording folder',
        'untouched'   => 'not contacted pending sla missed',
        'campaigns'   => 'bulk message broadcast marketing',
        'forms'       => 'form website lead capture embed',
        'import'      => 'csv excel upload bulk add leads',
        'team'        => 'users staff members employees agents add user password reset roles',
        'integrations'=> 'connect meta facebook fb instagram google ads indiamart webhook api',
        'lead-sources'=> 'source portal 99acres 99 acres magicbricks housing justdial indiamart facebook fb google ads webhook api zapier pabbly',
        'messages'    => 'templates template shortcodes shortcode wording text whatsapp email sms alert welcome follow-up',
        'settings'    => 'setup configuration options preferences',
        'guide'       => 'help how to docs documentation manual tutorial support',
        'profile'     => 'my account me photo avatar name email',
        'access'      => 'permissions roles features modules hide show',
    ];
}

/** Everything the current user can jump to. Each entry: t title, s section, k extra words, i icon, u address or a action. */
function mycrms_search_items(): array {
    $level = mycrms_level();
    $items = [];
    $add = static function (string $title, string $section, string $words, string $icon, string $url, string $action = '') use (&$items): void {
        $items[] = ['t' => $title, 's' => $section, 'k' => $words, 'i' => $icon, 'u' => $url, 'a' => $action];
    };
    $words = mycrms_search_words();
    $open = []; // screens this user has in the menu
    foreach (mycrms_menu() as [$slug, $label, $icon]) {
        if (($slug === 'import' && mycrms_cap_denied('import')) || ($slug === 'projects' && mycrms_business() === 'broker')) { continue; }
        $open[$slug] = true;
        $add($label, 'Screen', $words[$slug] ?? '', $icon, mycrms_url($slug));
    }

    if (isset($open['leads']) && !mycrms_access_action_denied('save_lead')) {
        $add('Add lead', 'Leads', 'new lead create enquiry customer', 'plus', mycrms_url('leads/new'));
    }
    if ($level <= 4 && !mycrms_module_denied('pipeline')) {
        $add($level === 1 ? 'Edit pipeline' : 'View pipeline stages', 'Pipeline', 'stages stage status steps rename', 'pipeline', mycrms_url('pipelines'));
    }
    if (isset($open['properties']) && $level <= 2 && !mycrms_cap_denied('inventory')) {
        $add('Add property', 'Properties', 'new flat unit plot listing', 'plus', mycrms_url('properties/new'));
    }
    if (isset($open['projects']) && $level <= 2 && !mycrms_cap_denied('inventory')) {
        $add('Add project', 'Projects', 'new builder tower', 'plus', mycrms_url('projects/new'));
    }
    if (mycrms_forms_allowed()) {
        $add('Add form', 'Forms', 'new form create website builder', 'plus', mycrms_url('forms/new'));
        $add('Connect existing form', 'Forms', 'elementor contact form 7 cf7 wpforms website', 'upload', mycrms_url('forms/connect'));
    }
    if (isset($open['integrations'])) {
        $add('Connect Facebook (Meta)', 'Integrations', 'fb facebook insta instagram meta lead ads', 'settings', mycrms_url('integrations', ['panel'=>'meta']));
        $add('Import past Meta leads', 'Integrations', 'old history facebook import', 'upload', mycrms_url('integrations', ['panel'=>'meta','open'=>'import']));
        $add('Connect Google Sheets', 'Integrations', 'google sheet excel spreadsheet rows gmail login', 'settings', mycrms_url('integrations', ['panel'=>'google']));
    }
    if (isset($open['lead-sources'])) {
        foreach (mycrms_intake_sources() as $key => $spec) {
            $extra = ['99acres' => '99 acres', 'magicbricks' => 'magic bricks', 'housing' => 'housing.com', 'meta' => 'fb facebook instagram', 'google_ads' => 'adwords', 'indiamart' => 'india mart', 'justdial' => 'just dial', 'website' => 'site form webhook', 'automation' => 'zapier pabbly make webhook'][$key] ?? '';
            $add($spec[0], 'Lead Sources', $extra . ' source portal api url connect', 'upload', mycrms_url('lead-sources', ['tab' => $key]));
        }
    }
    if (isset($open['settings'])) {
        $add('WhatsApp Setup', 'Settings', 'whats app wa connect number chatbot bot alerts webhook token easy start', 'message', mycrms_url('whatsapp-setup'));
        foreach ([
            'general'  => ['General settings', 'company branding logo app name business type timezone daily email'],
            'website'  => ['Contact / Public Pages', 'business number whatsapp landing page home contact page privacy policy terms data deletion phone email address headline public site'],
            'whatsapp' => ['WhatsApp settings', 'whats app wa api paid template'],
            'webhooks' => ['Webhooks', 'webhook api key lead capture url zapier allow list'],
            'callapp'  => ['Mobile App settings', 'apk upload android phone app recording call'],
            'advanced' => ['Advanced settings', 'updates update github audit log delete data danger version'],
        ] as $tab => [$title, $extra]) {
            $add($title, 'Settings', $extra, 'settings', mycrms_url('settings') . '#tab-' . $tab);
        }
    }

    if (isset($open['profile'])) {
        if (mycrms_chat_allowed(get_current_user_id())) $add('Chat', 'Team', 'message text teammate talk', 'message', mycrms_url('chat'));
        if (mycrms_huddle_allowed(get_current_user_id())) $add('Huddle', 'Team', 'call talk voice video screen share pencil teammate', 'headphones', mycrms_url('huddle'));
        $add('Two-step login', 'Profile', '2fa two factor authenticator otp code security', 'user', mycrms_url('profile') . '#tab-security');
        $add('Change password', 'Profile', 'security reset login', 'user', mycrms_url('profile') . '#tab-security');
        $add('Appearance and color theme', 'Profile', 'theme colour color dark light look style', 'sun', mycrms_url('profile') . '#tab-appearance');
        $add('Notification preferences', 'Profile', 'alerts email notify', 'bell', mycrms_url('profile') . '#tab-notifications');
    }
    // Properties, projects and forms by name.
    global $wpdb;
    if (isset($open['properties'])) {
        foreach ((array) mycrms_cached('get_results', 'SELECT title, city, location FROM ' . mycrms_table('properties') . ' ORDER BY id DESC LIMIT 200') as $p) {
            $add((string) $p->title, 'Property', $p->location . ' ' . $p->city, 'home', mycrms_url('properties', ['s'=>rawurlencode((string) $p->title)]));
        }
    }
    if (isset($open['projects'])) {
        foreach ((array) mycrms_cached('get_results', 'SELECT id, name, city, developer_name FROM ' . mycrms_table('projects') . ' ORDER BY id DESC LIMIT 200') as $p) {
            $add((string) $p->name, 'Project', $p->developer_name . ' ' . $p->city, 'building', mycrms_url('properties', ['project_id'=>(int) $p->id]));
        }
    }
    if (mycrms_forms_allowed()) {
        foreach (mycrms_forms_all() as $id => $f) { $add((string) ($f['name'] ?? ''), 'Form', 'website enquiry', 'upload', mycrms_url('forms/' . $id)); }
    }

    $add('Notifications', 'Screen', 'alerts bell unread', 'bell', mycrms_url('notifications'));

    // Actions. The theme title is set in the browser, where the current theme is known.
    $add('Dark mode', 'Action', 'dark mode light mode theme night day appearance colour color black white', 'sun', '', 'theme');
    if ($level <= 4 && !mycrms_module_denied('call-app')) {
        $apk = mycrms_apk_info() ? mycrms_url('app.apk') : (string) (mycrms_settings()['apk_url'] ?? '');
        $add('Download phone app', 'Action', 'apk android mobile install call recording app', 'phone', $apk !== '' ? $apk : mycrms_url('call-app'));
    }
    $add('Install app', 'Action', 'add to home screen pwa shortcut', 'phone', '', 'install');
    $add('Quick help', 'Action', 'help guide how support', 'book', '', 'help');
    $add('Logout', 'Action', 'log out sign out signout exit', 'logout', html_entity_decode(wp_logout_url(mycrms_url('login')), ENT_QUOTES));
    return $items;
}

function mycrms_search_foot(): void {
    if (!is_user_logged_in() || !mycrms_can_use()) { return; }
    $items = mycrms_search_items();
    $icons = [];
    foreach ($items as $item) { $icons[$item['i']] = $icons[$item['i']] ?? mycrms_icon($item['i']); }
    $icons['search'] = mycrms_icon('search');
    $data = ['leads' => !mycrms_module_denied('leads'), 'items' => $items, 'icons' => $icons];
    $asset = static fn(string $file): string => esc_url(MYCRMS_URL . $file . '?ver=' . MYCRMS_VERSION . '.' . (int) @filemtime(MYCRMS_PATH . $file));
    echo '<link rel="stylesheet" href="' . $asset('assets/css/search.css') . '">'
        . '<script type="application/json" id="gs-data">' . wp_json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP) . '</script>'
        . '<script defer src="' . $asset('assets/js/search.js') . '"></script>';
}
