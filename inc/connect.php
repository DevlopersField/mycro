<?php
/**
 * Shared parts of the one-click connections (Meta and Google, one login each):
 * the login, and the table that remembers every outside lead, so none is imported twice.
 */
if (!defined('ABSPATH')) { exit; }

/* ---------------- Outside leads already seen ---------------- */

/** source + ext_id is unique. lead_id 0 = seen, but it made no lead (rows skipped on purpose). */
function mycrms_ext_table(): string {
    global $wpdb;
    $table = mycrms_table('ext_leads');
    if (get_option('mycrm_ext_db') !== '1') {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta("CREATE TABLE $table (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  source VARCHAR(20) NOT NULL,
  ext_id VARCHAR(80) NOT NULL,
  lead_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  parent VARCHAR(40) NOT NULL DEFAULT '',
  form VARCHAR(40) NOT NULL DEFAULT '',
  sig CHAR(32) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY source_ext (source,ext_id),
  KEY parent (source,parent,form),
  KEY lead_id (lead_id)
) " . $wpdb->get_charset_collate() . ';');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) { update_option('mycrm_ext_db', '1'); }
    }
    return $table;
}
function mycrms_ext_seen(string $source, string $ext): bool {
    global $wpdb;
    return (bool) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . mycrms_ext_table() . ' WHERE source=%s AND ext_id=%s', $source, $ext));
}
function mycrms_ext_add(string $source, string $ext, int $lead_id, string $parent, string $form = '', string $sig = ''): void {
    global $wpdb;
    $wpdb->query($wpdb->prepare('INSERT IGNORE INTO ' . mycrms_ext_table() . ' (source,ext_id,lead_id,parent,form,sig,created_at) VALUES (%s,%s,%d,%s,%s,%s,%s)',
        $source, $ext, $lead_id, $parent, $form, $sig, mycrms_now()));
}
/** Leads received per parent (Page or sheet) and form: [parent => [form => count]]. The one count every screen shows. */
function mycrms_ext_counts(string $source): array {
    global $wpdb;
    $out = [];
    foreach ((array) $wpdb->get_results($wpdb->prepare('SELECT parent, form, COUNT(*) AS n FROM ' . mycrms_ext_table() . ' WHERE source=%s AND lead_id>0 GROUP BY parent, form', $source)) as $r) {
        $out[(string) $r->parent][(string) $r->form] = (int) $r->n;
    }
    return $out;
}
/** Runs $do while no other request works on the same thing. Returns null when it is busy. */
function mycrms_connect_lock(string $name, int $wait, callable $do) {
    global $wpdb;
    $key = 'mycrm_' . md5($wpdb->prefix . $name);
    if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $key, $wait)) !== '1') { return null; }
    try { return $do(); }
    finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $key)); }
}

/* ---------------- Login ---------------- */

/** Starts a login: a random state that works once, for this user, for 15 minutes. Returns [state, PKCE challenge]. */
function mycrms_connect_begin(string $provider): array {
    $state = bin2hex(random_bytes(20)); $verifier = bin2hex(random_bytes(32));
    set_transient('mycrms_oauth_' . $provider . '_' . get_current_user_id(),
        ['state'=>$state,'verifier'=>$verifier], 15 * MINUTE_IN_SECONDS);
    return [$state, rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=')];
}
/** The saved login when the state matches, else null. It is used up either way. */
function mycrms_connect_take(string $provider): ?array {
    $key = 'mycrms_oauth_' . $provider . '_' . get_current_user_id();
    $saved = get_transient($key);
    delete_transient($key);
    return is_array($saved) && hash_equals((string) $saved['state'], mycrms_request_text($_GET, 'state')) ? $saved : null;
}
/** A question asked in place, below the button: no window opens. assets/js/integrations.js shows it; without it nothing is sent. */
function mycrms_connect_ask(string $message, string $ok): string {
    return ' data-ask="' . esc_attr($message) . '" data-ask-ok="' . esc_attr($ok) . '" onsubmit="return !!window.mycrmAskReady"';
}

/** One login per service: the ids to take away when an older version saved several. Keeps the working one with most in use. Pure. */
function mycrms_connect_extra(array $used, array $errors): array {
    if (count($used) < 2) { return []; }
    $keep = null;
    foreach ($used as $id => $n) { if ($keep === null || (isset($errors[$id]) ? -1 : $n) > (isset($errors[$keep]) ? -1 : $used[$keep])) { $keep = $id; } }
    return array_map('strval', array_keys(array_diff_key($used, [$keep=>1])));
}

function mycrms_connect_ago(int $time): string {
    if ($time <= 0) { return 'never'; }
    return time() - $time < 60 ? 'just now' : human_time_diff($time) . ' ago';
}
/** Whole days until a login ends. null = no known end. */
function mycrms_connect_days_left(int $expires, int $now): ?int { return $expires > 0 ? (int) floor(($expires - $now) / DAY_IN_SECONDS) : null; }

/** Own drawings of the service marks, so nothing is loaded from other sites. */
function mycrms_connect_logo(string $key): string {
    $svg = static fn(string $body, string $box = '0 0 24 24') => '<svg viewBox="' . $box . '" aria-hidden="true">' . $body . '</svg>';
    $text = static fn(string $t, string $bg, string $fg = '#fff') => '<svg viewBox="0 0 40 40" aria-hidden="true"><rect width="40" height="40" rx="9" fill="' . $bg . '"/><text x="20" y="21" text-anchor="middle" dominant-baseline="middle" fill="' . $fg . '" font-size="' . (strlen($t) > 1 ? 15 : 21) . '" font-weight="700">' . $t . '</text></svg>';
    switch ($key) {
        case 'meta': return $svg('<path fill="none" stroke="#0866ff" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" d="M12 12.5C10 9 8.700 6.500 6.300 6.500 3.900 6.500 2 9.800 2 13.500c0 2.500 1.100 4 3 4 2.300 0 4-2.700 7-7.500 1.700-2.600 3.200-3.500 5-3.500 2.900 0 5 3.300 5 7 0 2.500-1.100 4-3 4-2.300 0-4.200-1.900-7-5Z"/>');
        case 'facebook': return $svg('<circle cx="12" cy="12" r="11" fill="#1666e0"/><path fill="#fff" d="M13.200 22.500v-8.200h2.600l.5-3.100h-3.100V9.300c0-.9.4-1.700 1.700-1.700h1.500V4.900s-1.200-.2-2.400-.2c-2.500 0-4 1.500-4 4.100v2.400H7.200v3.100H10v8.200Z"/>');
        case 'google': return $svg('<path fill="#4285f4" d="M22 12.200c0-.7-.1-1.400-.2-2H12v3.900h5.600a4.800 4.800 0 0 1-2 3.100v2.600h3.300c1.900-1.800 3.100-4.500 3.100-7.600Z"/><path fill="#34a853" d="M12 22c2.700 0 5-.9 6.800-2.400l-3.300-2.600c-.9.600-2.100 1-3.500 1a6 6 0 0 1-5.700-4.100H2.900v2.600A10 10 0 0 0 12 22Z"/><path fill="#fbbc05" d="M6.300 13.900a6 6 0 0 1 0-3.800V7.500H2.900a10 10 0 0 0 0 9Z"/><path fill="#ea4335" d="M12 6c1.500 0 2.900.5 3.900 1.500l2.900-2.900A10 10 0 0 0 2.900 7.500l3.400 2.600A6 6 0 0 1 12 6Z"/>');
        case 'whatsapp': return $svg('<path fill="#1fae57" d="M12 2a10 10 0 0 0-8.600 15L2 22l5.100-1.300A10 10 0 1 0 12 2Z"/><path fill="#fff" d="M8.500 6.900c-.3 0-.7.1-1 .5-.4.400-1.100 1.100-1.100 2.600s1.100 3 1.300 3.200c.200.200 2.200 3.500 5.500 4.700 2.700 1 3.300.6 3.900.5.600-.1 1.800-.8 2.100-1.500.200-.700.200-1.300.1-1.500-.1-.200-.300-.200-.600-.400l-2.100-1c-.300-.1-.500-.2-.700.1l-1 1.200c-.200.200-.300.200-.600.100-1.700-.8-2.900-1.600-4-3.500-.200-.400 0-.500.200-.700l.7-.9c.1-.200.1-.400 0-.600l-.9-2.200c-.300-.600-.500-.600-.8-.600Z"/>');
        case 'website': return $svg('<circle cx="12" cy="12" r="9.500" fill="none" stroke="#4f46e5" stroke-width="1.800"/><path fill="none" stroke="#4f46e5" stroke-width="1.800" d="M2.500 12h19M12 2.500c5 5.500 5 13.500 0 19c-5-5.500-5-13.500 0-19Z"/>');
        case 'api': return $svg('<path fill="none" stroke="#526078" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="m8 7-5 5 5 5m8-10 5 5-5 5M14 4l-4 16"/>');
        case 'housing': return $text('H', '#6b3fa0');
        case '99acres': return $text('99', '#b4531f');
        case 'magicbricks': return $text('MB', '#b3261e');
        case 'justdial': return $text('JD', '#1f6f8b');
        case 'indiamart': return $text('IM', '#3b4a9c');
        case 'google_ads': return $text('Ad', '#1a73e8');
        case 'automation': return $text('Z', '#c2410c');
    }
    return $text('?', '#526078');
}

function mycrms_connect_crumbs(array $trail): void {
    echo '<nav class="int-crumbs" aria-label="Breadcrumb"><a href="' . esc_url(mycrms_url('integrations')) . '">Integrations</a>';
    foreach ($trail as $label => $route) {
        echo '<span aria-hidden="true">›</span>' . ($route !== '' ? '<a href="' . esc_url(mycrms_url($route)) . '">' . esc_html((string) $label) . '</a>' : '<strong aria-current="page">' . esc_html((string) $label) . '</strong>');
    }
    echo '</nav>';
}
function mycrms_connect_script(): void {
    echo '<script defer src="' . esc_url(MYCRMS_URL . 'assets/js/integrations.js?ver=' . MYCRMS_VERSION . '.' . (int) @filemtime(MYCRMS_PATH . 'assets/js/integrations.js')) . '"></script>';
}
/** Pipeline stage and person for new leads of one form or sheet. */
function mycrms_connect_routing_fields(array $saved): void {
    $pipes = mycrms_pipeline_options(); $stages = []; $users = [];
    foreach (mycrms_stage_map() as $key => $st) { $stages[$key] = (count($pipes) > 1 ? ($pipes[$st['pipeline']] ?? '') . ': ' : '') . $st['label']; }
    foreach (mycrms_assignable_users() as $u) { $users[$u->ID] = $u->display_name; }
    echo '<label>Pipeline and first stage';
    mycrms_select('stage', $stages, (string) ($saved['stage'] ?? ''), 'Default pipeline, first stage');
    echo '</label><label>Assign to';
    mycrms_select('assign', $users, (string) (($saved['assign'] ?? 0) ?: ''), 'By turn (Lead Sources settings)');
    echo '</label>';
}
function mycrms_connect_routing_posted(): array {
    $stage = mycrms_request_key($_POST, 'stage');
    $assign = (int) mycrms_request_text($_POST, 'assign');
    return ['stage'=>isset(mycrms_stages()[$stage]) ? $stage : '','assign'=>mycrms_is_assignable($assign) ? $assign : 0];
}
