<?php
/**
 * Integrations hub: /crm/integrations/ (Owner only).
 *
 * One clean row per service: name, status, what is connected, leads, last sync, one button. Everything else is in the
 * row's panel, which opens below the row (never in a window). It has two sides: Connect or Manage shows what to fill in
 * or press, the (i) shows the steps. ?panel=<key>[&view=info] opens it, also without JavaScript.
 * Statuses come only from what the CRM has saved or received.
 */
if (!defined('ABSPATH')) { exit; }

/** True when an outside service cannot call this address: local or private host, or no HTTPS. Pure. */
function mycrms_integrations_unreachable(string $url): bool {
    $parts = parse_url($url);
    $host = strtolower(rtrim(trim((string) ($parts['host'] ?? ''), '[]'), '.'));
    if ($host === '' || strtolower((string) ($parts['scheme'] ?? '')) !== 'https') { return true; }
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        return !filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }
    return !str_contains($host, '.') || (bool) preg_match('/\.(local|localhost|test|example|invalid|internal|lan|home)$/', $host);
}

/** [number of leads, when the newest arrived ('' = none)] of a source, however they were added. QA test leads do not count. */
function mycrms_integrations_leads(string $source): array {
    global $wpdb;
    $stamp = (string) (mycrms_intake_sources()[$source][1] ?? $source);
    $captured = 'EXISTS (SELECT 1 FROM ' . mycrms_table('activities') . " a WHERE a.lead_id=l.id AND a.type='create' AND a.title LIKE %s)";
    // The automation URL stamps other sources, and a website form may too, so both are also found by their timeline title.
    if ($source === 'automation') { $where = $captured; $args = [$wpdb->esc_like('Lead captured via Zapier / Pabbly / Make') . '%']; }
    elseif ($source === 'website') { $where = "(l.source=%s OR $captured)"; $args = [$stamp, $wpdb->esc_like('Lead captured via Website form') . '%']; }
    else { $where = 'l.source=%s'; $args = [$stamp]; }
    $args[] = $wpdb->esc_like('QA TEST LEAD') . '%';
    $row = $wpdb->get_row($wpdb->prepare('SELECT COUNT(*) AS n, MAX(l.created_at) AS newest FROM ' . mycrms_table('leads') . " l WHERE $where AND l.name NOT LIKE %s", $args));
    return [(int) ($row->n ?? 0), (string) ($row->newest ?? '')];
}

/**
 * The one source of truth for a source's state, used by Integrations, Lead Sources and the Meta screen.
 * status: connected (something arrived) | ready (URL active, nothing yet) | error | none.
 */
function mycrms_source_health(string $source): array {
    $key = !empty(mycrms_intake_config()['keys'][$source]['hash']);
    $last = ((array) get_option('mycrm_intake_last', []))[$source] ?? null;
    $e = ((array) get_option('mycrm_intake_error', []))[$source] ?? null;
    $sync = (string) ($last['at'] ?? '');
    $error = $e ? mycrms_dt($e['at']) . ': ' . $e['detail'] : '';
    $status = $key ? 'ready' : 'none';
    // Built-in website forms post without a URL key.
    if ($last && ($key || $source === 'website')) { $status = in_array($last['result'], ['invalid','error','refused'], true) ? 'error' : 'connected'; }
    if ($source === 'meta') { // the direct connection counts as well as the relay URL
        [$direct, $detail] = mycrms_meta_status();
        $state = mycrms_meta_state();
        $checked = $state['checked'] ? wp_date('Y-m-d H:i:s', (int) $state['checked']) : '';
        $sync = max($sync, (string) $state['last_lead_at'], $checked);
        if ($direct === 'error') { $status = 'error'; $error = $detail; }
        elseif ($direct === 'connected' && $status !== 'error') { $status = 'connected'; }
    }
    [$n, $lead] = mycrms_integrations_leads($source);
    return ['status'=>$status, 'key'=>$key, 'error'=>$error, 'leads'=>$n,
        'last_lead'=>$lead !== '' ? mycrms_dt($lead) : '', 'last_sync'=>$sync !== '' ? mycrms_dt($sync) : ''];
}

/** [badge class, label] of a status. */
function mycrms_integrations_badge(string $status): array {
    return ['connected'=>['status-available','Connected'],'ready'=>['','Ready'],'error'=>['status-sold','Error']][$status] ?? ['','Not connected'];
}

/** Services that post to a private URL: key => [name, steps]. */
function mycrms_integrations_webhooks(): array {
    $portal = static fn(string $who) => ['Press Create URL. Copy it: it is shown once.',
        'Ask your ' . $who . ' account manager: "Can you send (POST) every enquiry to this URL?"',
        'If they say no, use Zapier, Pabbly or Make: start from the enquiry email of ' . $who . ', then POST to this URL.',
        'Send one enquiry and check it in Leads.'];
    return [
        'housing'     => ['Housing.com', $portal('Housing')],
        '99acres'     => ['99acres', $portal('99acres')],
        'magicbricks' => ['MagicBricks', $portal('MagicBricks')],
        'indiamart'   => ['IndiaMART', ['Press Create URL. Copy it: it is shown once.', 'In IndiaMART Lead Manager, open Import/Export Leads, then Push API.', 'Choose "Other", paste the URL and confirm the OTP.']],
        'justdial'    => ['JustDial', $portal('JustDial')],
        'automation'  => ['Zapier / Pabbly / Make', ['Press Create URL. Copy it: it is shown once.', 'In your tool, add a "Webhooks: POST" step with this URL.', 'Send name and phone. Add "source" to say where the lead came from.']],
    ];
}

/* ---------------- Panels below the rows ---------------- */

/** Which side of the panel the address asks for: do | info. */
function mycrms_integrations_view(): string { return mycrms_request_key($_GET, 'view') === 'info' ? 'info' : 'do'; }
/** A link that opens one side of the panel of its row, and closes it when pressed again. */
function mycrms_integrations_toggle(string $key, string $view, string $class, string $inner, string $label): void {
    $open = mycrms_request_key($_GET, 'panel') === $key && mycrms_integrations_view() === $view;
    echo '<a role="button" class="' . esc_attr($class) . '" href="' . esc_url(mycrms_url('integrations', $open ? [] : ['panel'=>$key] + ($view === 'info' ? ['view'=>'info'] : []))) . '" data-panel="' . esc_attr($key) . '" data-view="' . $view . '" aria-controls="int-panel-' . esc_attr($key) . '" aria-expanded="' . ($open ? 'true' : 'false') . '" aria-label="' . esc_attr($label) . '">' . $inner . '</a>';
}
function mycrms_integrations_panel(string $key, string $title, bool $on, callable $body, callable $info): void {
    $view = mycrms_integrations_view();
    echo '<div class="int-panel" id="int-panel-' . esc_attr($key) . '" role="region" tabindex="-1" aria-labelledby="int-title-' . esc_attr($key) . '"' . (mycrms_request_key($_GET, 'panel') === $key ? '' : ' hidden') . '>'
        . '<div class="int-panel-head"><h2 id="int-title-' . esc_attr($key) . '">' . '<span data-side="do"' . ($view === 'do' ? '' : ' hidden') . '>' . esc_html(($on ? 'Manage ' : 'Connect ') . $title) . '</span><span data-side="info"' . ($view === 'info' ? '' : ' hidden') . '>' . esc_html('How to connect ' . $title) . '</span></h2><a role="button" class="btn btn-ghost btn-small" href="' . esc_url(mycrms_url('integrations')) . '" data-panel-close>Close</a></div><div data-side="do"' . ($view === 'do' ? '' : ' hidden') . '>';
    $body();
    echo '</div><div data-side="info"' . ($view === 'info' ? '' : ' hidden') . '>';
    $info();
    mycrms_integrations_toggle($key, 'do', 'btn', $on ? 'Go to Manage' : 'Go to Connect', ($on ? 'Go to Manage ' : 'Go to Connect ') . $title);
    echo '</div></div>';
}
/** The public privacy page, for the Meta app. */
function mycrms_integrations_privacy_row(): void {
    $id = mycrms_public_page_id('privacy');
    if (!$id) {
        echo '<p><strong>Privacy link:</strong> Create privacy page first. <a href="' . esc_url(mycrms_url('settings') . '#tab-website') . '">Open Settings, Public Pages</a></p>';
        return;
    }
    $url = (string) get_permalink($id);
    mycrms_meta_copy_row('int-privacy', 'Privacy link', $url, true);
}
function mycrms_integrations_steps(array $steps): void {
    echo '<h3>Steps</h3><ol>';
    foreach ($steps as $step) { echo '<li>' . esc_html($step) . '</li>'; }
    echo '</ol>';
}
function mycrms_integrations_reach_note(): void {
    if (!mycrms_integrations_unreachable(rest_url())) { return; }
    echo '<p class="int-warn" role="note"><strong>This CRM is on a local or non-https address.</strong> Other services cannot send leads here. Use your live https website.</p>';
}

/** One button that posts to a Lead Sources action and comes back to the open panel. */
function mycrms_integrations_key_button(string $source, string $panel, string $op, string $label, string $class, string $attrs = ''): void {
    mycrms_intake_form_open($op === 'test' ? 'mycrms_intake_test' : 'mycrms_intake_key', 'int-inline', $attrs);
    echo '<input type="hidden" name="source" value="' . esc_attr($source) . '"><input type="hidden" name="mycrm_return" value="integrations"><input type="hidden" name="panel" value="' . esc_attr($panel) . '">'
        . ($op !== 'test' ? '<input type="hidden" name="op" value="' . esc_attr($op) . '">' : '') . '<button class="' . esc_attr($class) . '" type="submit">' . esc_html($label) . '</button></form>';
}
/** The private URL of one source: made here, shown once, then hidden. */
function mycrms_integrations_url_block(string $source, string $panel, bool $status = true): void {
    $show = get_transient('mycrms_in_show_' . get_current_user_id());
    $h = mycrms_source_health($source); [$class, $label] = mycrms_integrations_badge($h['status']);
    if ($status && $source !== 'website') {
        echo '<p><span class="badge ' . esc_attr($class) . '">' . esc_html($label) . '</span> <span class="muted">Last lead: ' . esc_html($h['last_lead'] ?: 'none yet') . '</span></p>';
        if ($h['status'] === 'error') { echo '<p class="int-last-error">' . esc_html($h['error']) . '</p>'; }
    }
    if (is_array($show) && $show[0] === $source) {
        delete_transient('mycrms_in_show_' . get_current_user_id());
        $url = rest_url('mycrm/v1/intake/' . $source);
        echo '<div class="int-new"><p><strong>Copy it now. It is shown once and works like a password.</strong></p>';
        mycrms_meta_copy_row('int-url-' . $source, $source === 'google_ads' ? 'Webhook URL' : 'Your private URL', $source === 'google_ads' ? $url : add_query_arg('key', $show[1], $url));
        if ($source === 'google_ads') { mycrms_meta_copy_row('int-key-' . $source, 'Key', (string) $show[1]); }
        echo '</div>';
    } elseif ($h['key']) {
        echo '<p class="muted">Your URL is active. It is hidden for safety. Lost it? Make a new one.</p>';
    }
    echo '<div class="btn-row">';
    mycrms_integrations_key_button($source, $panel, 'create', $h['key'] ? 'New URL' : 'Create URL', 'btn btn-small' . ($h['key'] ? ' btn-ghost' : ''),
        $h['key'] ? mycrms_connect_ask('The current URL stops working at once.', 'Make new URL') : '');
    if ($h['key']) {
        mycrms_integrations_key_button($source, $panel, 'test', 'Test', 'btn btn-ghost btn-small');
        mycrms_integrations_key_button($source, $panel, 'revoke', 'Disconnect', 'btn btn-ghost btn-small', mycrms_connect_ask('The URL stops taking leads. Leads already in the CRM stay.', 'Yes, disconnect'));
        echo '<a class="btn btn-ghost btn-small" href="' . esc_url(mycrms_url('lead-sources', ['tab'=>$source])) . '">Log and assignment</a>';
    }
    echo '</div>' . ($h['key'] ? '<p class="muted">Test checks the CRM only. It saves no lead.</p>' : '');
}
/** Key and test buttons pressed in a panel come back to that panel. The Lead Sources handler does the work and checks the Owner. */
foreach (['mycrms_intake_key', 'mycrms_intake_test'] as $mycrms_action) {
    add_action('admin_post_' . $mycrms_action, static function () use ($mycrms_action): void {
        if (mycrms_request_key($_POST, 'mycrm_return') !== 'integrations') { return; }
        mycrms_check_nonce($mycrms_action);
        $panel = mycrms_request_key($_POST, 'panel');
        add_filter('wp_redirect', static fn() => mycrms_url('integrations', ['panel'=>$panel]));
    }, 1);
}
unset($mycrms_action);

/* ---------------- Website ---------------- */

/** Which way is in use: [live CRM forms (id => form), own form URL active, label]. */
function mycrms_website_ways(): array {
    $live = array_filter(mycrms_forms_all(), static fn($f) => ($f['status'] ?? '') === 'live');
    $own = !empty(mycrms_intake_config()['keys']['website']['hash']);
    return [$live, $own, $live && $own ? 'CRM form and your own form' : ($live ? 'CRM form' : ($own ? 'Your own form' : ''))];
}
/** Sends the fields of the Owner's own form to the CRM fields chosen for them. Other fields keep the automatic choice. Pure. */
function mycrms_website_apply_map(array $payload, array $map): array {
    if (!$map) { return $payload; }
    $out = []; $rest = [];
    foreach (mycrms_intake_flatten($payload) as $name => $value) {
        $to = (string) ($map[$name] ?? '');
        if ($to === 'skip') { continue; }
        if ($to === '') { $rest[$name] = $value; continue; }
        if ($to === 'notes') { $to = 'message'; $value = $name . ': ' . $value; }
        $out[$to] = isset($out[$to]) ? $out[$to] . ($to === 'message' ? "\n" : ' ') . $value : $value;
    }
    return $out + $rest;
}
/** Remembers the names (never the answers) of the fields the Owner's own form sends, for the choice in the panel. */
function mycrms_website_remember_fields(array $payload): void {
    $old = (array) get_option('mycrm_website_fields', []);
    $names = array_filter(array_map('strval', array_keys(mycrms_intake_flatten($payload))),
        static fn(string $n) => strlen($n) <= 60 && !preg_match('/key$|token|secret|password|passwd|nonce|otp$|captcha/', $n));
    $new = array_slice(array_values(array_unique(array_merge($old, $names))), 0, 40);
    if ($new !== $old) { update_option('mycrm_website_fields', $new, false); }
}
add_action('admin_post_mycrms_website_map', static function (): void {
    mycrms_intake_guard('mycrms_website_map');
    $posted = (array) wp_unslash($_POST['map'] ?? []); $map = [];
    foreach ((array) get_option('mycrm_website_fields', []) as $name) {
        $to = is_scalar($posted[$name] ?? null) ? (string) $posted[$name] : '';
        if (isset(mycrms_meta_fields()[$to])) { $map[$name] = $to; }
    }
    $cfg = mycrms_intake_config(); $cfg['website_map'] = $map;
    update_option('mycrm_intake', $cfg, false);
    mycrms_audit('website_map_saved', 'settings');
    mycrms_notice_redirect('integrations', 'Fields saved.', false, ['panel'=>'website']);
});

function mycrms_website_panel(): void {
    [$live, $own, $label] = mycrms_website_ways();
    mycrms_integrations_reach_note();
    echo '<p><strong>Active now:</strong> ' . esc_html($label ?: 'nothing yet') . '. You can use both options.</p><div class="int-cols"><section class="int-box"><h3>Option A: this website</h3><p class="muted">A form made in the CRM.</p>';
    foreach ($live as $id => $f) {
        echo '<details><summary>' . esc_html($f['name']) . '</summary>';
        mycrms_meta_copy_row('int-form-' . $id, 'Link', mycrms_form_public_url((string) $id), true);
        mycrms_meta_copy_row('int-code-' . $id, 'Code for a page', mycrms_form_script_code((string) $id));
        echo '<p><a href="' . esc_url(mycrms_url('forms/' . $id . '/publish')) . '">Iframe and QR code</a></p></details>';
    }
    echo '<div class="btn-row"><a class="btn' . ($live ? ' btn-ghost' : '') . ' btn-small" href="' . esc_url(mycrms_url('forms/new')) . '">Build a form</a><a class="btn btn-ghost btn-small" href="' . esc_url(mycrms_url('forms')) . '">All forms</a></div></section>'
        . '<section class="int-box"><h3>Option B: a different website or form</h3><p class="muted">The form you already have sends its leads to this URL.</p>';
    mycrms_integrations_url_block('website', 'website');
    $seen = (array) get_option('mycrm_website_fields', []);
    if ($seen) {
        $map = (array) (mycrms_intake_config()['website_map'] ?? []);
        echo '<details><summary>Where each field goes</summary>';
        mycrms_intake_form_open('mycrms_website_map', 'form-grid');
        foreach ($seen as $name) {
            echo '<label>' . esc_html((string) $name);
            mycrms_select('map[' . $name . ']', mycrms_meta_fields(), (string) ($map[$name] ?? ''), 'Automatic');
            echo '</label>';
        }
        echo '<div class="full"><button class="btn btn-small" type="submit">Save fields</button></div></form></details>';
    }
    echo '</section></div>';
}
function mycrms_website_info(): void {
    echo '<div class="int-cols"><section class="int-box"><h3>Option A: this website</h3><ol><li>Press Build a form. Save it, press Publish, then Make it live.</li><li>Share the link, or paste the code into a page of your website.</li><li>Send the form once and check Leads.</li></ol></section>'
        . '<section class="int-box"><h3>Option B: a different website or form</h3><ol><li>Press Create URL. Copy it: it is shown once.</li><li>Paste it as the webhook of your form. <a href="' . esc_url(mycrms_url('forms/connect')) . '">Steps for Elementor, Contact Form 7, WPForms and others</a>.</li><li>Send that form once and check Leads.</li></ol></section></div>'
        . '<p class="muted">Leads get the source Website. A known phone number is never added twice. Who gets the leads: <a href="' . esc_url(mycrms_url('lead-sources')) . '">Lead Sources</a>.</p>';
}

/* ---------------- The list ---------------- */

/** "A, B +2" */
function mycrms_integrations_names(array $names): string {
    return implode(', ', array_slice($names, 0, 2)) . (count($names) > 2 ? ' +' . (count($names) - 2) : '');
}
/** One row with its panel below it. $health['badge'] = [class, label] replaces the normal badge. */
function mycrms_integrations_row(string $key, string $name, array $health, bool $on, callable $panel, callable $info): void {
    [$class, $label] = $health['badge'] ?? mycrms_integrations_badge($health['status']);
    $facts = [];
    if ($health['status'] !== 'none' || !empty($health['leads'])) {
        if (isset($health['leads'])) { $facts[] = mycrms_plural((int) $health['leads'], 'lead'); }
        if (($health['last_sync'] ?? '') !== '') { $facts[] = 'Last sync: ' . $health['last_sync']; }
    }
    echo '<div class="int-row" data-service="' . esc_attr($key) . '"><span class="int-logo">' . mycrms_connect_logo($key) . '</span><span class="int-main"><strong>' . esc_html($name) . ' <span class="badge ' . esc_attr($class) . '">' . esc_html($label) . '</span></strong>'
        . (($health['detail'] ?? '') !== '' ? '<small>' . esc_html($health['detail']) . '</small>' : '')
        . ($facts ? '<small>' . esc_html(implode(' · ', $facts)) . '</small>' : '')
        . ($health['status'] === 'error' && ($health['error'] ?? '') !== '' ? '<small class="int-last-error">' . esc_html($health['error']) . '</small>' : '') . '</span>';
    mycrms_integrations_toggle($key, 'do', 'btn' . ($on ? ' btn-ghost' : ''), $on ? 'Manage' : 'Connect', ($on ? 'Manage ' : 'Connect ') . $name);
    mycrms_integrations_toggle($key, 'info', 'int-i', '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9.200" fill="none" stroke="currentColor" stroke-width="1.800"/><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" d="M12 11v5.500M12 7.400v.1"/></svg>', 'How to connect ' . $name);
    echo '</div>';
    mycrms_integrations_panel($key, $name, $on, $panel, $info);
}
/** Opens an address of an older version, or a saved link, in the right panel. */
function mycrms_integrations_goto(string $panel, string $open = ''): void { mycrms_redirect('integrations', ['panel'=>$panel] + ($open !== '' ? ['open'=>$open] : [])); }

function mycrms_page_integrations(array $parts): void {
    if (mycrms_level() !== 1) { mycrms_notice_redirect('', 'You do not have access to that screen.', true); }
    mycrms_meta_single(); mycrms_google_single();
    [$sub, $what, $id] = [(string) ($parts[1] ?? ''), (string) ($parts[2] ?? ''), (string) ($parts[3] ?? '')];
    if ($sub === 'meta' && $what === 'form') { mycrms_meta_form_screen($id); return; }
    if ($sub === 'google' && $what === 'add') { mycrms_google_add_screen(); return; }
    if ($sub === 'google' && $what === 'sheet') { mycrms_google_sheet_screen(sanitize_key($id)); return; }
    if ($sub === 'meta') { mycrms_integrations_goto('meta', $what === 'import' ? 'import' : ($what === 'page' ? 'p' . preg_replace('/\D/', '', $id) : '')); }
    if ($sub === 'google') { mycrms_integrations_goto('google'); }
    $hooks = mycrms_integrations_webhooks();

    echo '<div class="page-head"><div><h1>Integrations</h1></div></div><section class="card int-list int-hub">';

    // Facebook: the row is about the login. A Lead Sources URL for Meta is Option B in the panel.
    $cfg = mycrms_meta_config(); $state = mycrms_meta_state(); $meta = mycrms_source_health('meta');
    if ($cfg['accounts']) {
        $n = 0; foreach (mycrms_ext_counts('meta') as $forms) { $n += array_sum($forms); }
        $sync = $cfg['pages'] ? mycrms_meta_last_sync($state) : 0;
        $broken = (bool) array_intersect_key($state['errors'], $cfg['accounts']);
        $meta = ['leads'=>$n,'last_sync'=>$sync ? wp_date('d M Y, g:i a', $sync, mycrms_timezone()) : '','badge'=>mycrms_meta_badge($cfg, $broken),
            'detail'=>reset($cfg['accounts'])['name'] . ' · ' . ($cfg['pages'] ? mycrms_integrations_names(array_column($cfg['pages'], 'name')) : 'No Page picked yet')] + $meta;
        if (!$broken && $meta['status'] === 'error') { $meta['badge'] = null; }
    } else { $meta = ['status'=>'none','detail'=>$meta['key'] ? 'Zapier URL for Facebook is active' : '']; }
    mycrms_integrations_row('meta', 'Facebook', $meta, (bool) $cfg['accounts'], 'mycrms_meta_panel', 'mycrms_meta_info');
    mycrms_integrations_row('google', 'Google', mycrms_google_health(), (bool) mycrms_google_config()['accounts'], 'mycrms_google_panel', 'mycrms_google_info');

    [, , $way] = mycrms_website_ways(); $web = mycrms_source_health('website');
    $web['detail'] = $way !== '' ? 'Active: ' . $way : '';
    if ($web['status'] === 'none' && $way !== '') { $web['status'] = 'ready'; }
    mycrms_integrations_row('website', 'Website', $web, $way !== '', 'mycrms_website_panel', 'mycrms_website_info');

    // WhatsApp: status from the existing setup.
    $s = mycrms_settings(); [, , $wa_detail] = mycrms_wa_setup_status($s);
    $wa = mycrms_whatsapp_connected() ? 'connected' : ($s['whatsapp_last_tested_at'] && mycrms_whatsapp_token() !== '' ? 'error' : 'none');
    mycrms_integrations_row('whatsapp', 'WhatsApp Business', ['status'=>$wa,'error'=>$wa === 'error' ? $wa_detail : '','last_sync'=>$s['whatsapp_last_tested_at'] ? mycrms_dt($s['whatsapp_last_tested_at']) : ''], $wa !== 'none', static function () use ($wa): void {
        mycrms_integrations_reach_note();
        echo '<p>One business number for the chatbot and team alerts.</p>';
        echo '<p><a class="btn" href="' . esc_url(mycrms_url('whatsapp-setup')) . '">' . ($wa === 'none' ? 'Start WhatsApp Setup' : 'Open WhatsApp Setup') . '</a></p>';
    }, static fn() => mycrms_integrations_steps(['Take a phone number that is not used in a WhatsApp app.', 'Press Connect, then Start WhatsApp Setup. It guides you through the IDs, the token and the webhook.', 'Send a test message at the end.']));

    foreach ($hooks as $key => [$name, $steps]) {
        $h = mycrms_source_health((string) $key);
        mycrms_integrations_row((string) $key, $name, $h, $h['key'], static function () use ($key): void {
            mycrms_integrations_reach_note();
            echo '<section class="int-box"><h3>Your URL</h3>';
            mycrms_integrations_url_block((string) $key, (string) $key);
            echo '</section>';
        }, static fn() => mycrms_integrations_steps($steps));
    }

    $keys = array_filter((array) (mycrms_intake_config()['keys'] ?? []), static fn($k) => !empty($k['hash'])); $urls = count($keys);
    mycrms_integrations_row('api', 'API / Webhooks', ['status'=>$urls ? 'ready' : 'none','detail'=>$urls ? mycrms_plural($urls, 'private URL') . ' active' : ''], $urls > 0, static function () use ($keys): void {
        mycrms_integrations_reach_note();
        echo '<section class="int-box">';
        mycrms_meta_copy_row('int-api', 'Address', rest_url('mycrm/v1/intake/') . '<source>');
        if ($keys) { echo '<p><strong>Active:</strong> ' . esc_html(implode(', ', array_map(static fn($k) => (string) (mycrms_intake_sources()[$k][0] ?? $k), array_map('strval', array_keys($keys))))) . '</p>'; }
        echo '<a class="btn btn-small" href="' . esc_url(mycrms_url('lead-sources')) . '">Open Lead Sources</a></section>';
    }, static function (): void {
        echo '<p>For your developer. Each source has its own private URL.</p>';
        mycrms_integrations_steps(['Open Lead Sources and pick a source.', 'Press Create URL. Copy it: it is shown once.', 'Send a POST request with JSON or form data. Phone is needed.', 'Press Send test, then look at the log on the same page.']);
        echo '<p class="muted">The key may also be sent in the <code>X-CRM-Key</code> header. Field names and replies are listed in Lead Sources.</p>';
    });
    echo '</section>';
    mycrms_connect_script();
}
