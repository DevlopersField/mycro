<?php
/**
 * Sign-in limits, username privacy, phone tokens after a password change, and response headers.
 */
if (!defined('ABSPATH')) { exit; }

/* ---------------- Usernames stay private ---------------- */
// Priority 0: before redirect_canonical turns ?author=1 into /author/<username>/.
add_action('template_redirect', function (): void {
    if (!is_user_logged_in() && (is_author() || isset($_GET['author']))) {
        status_header(404); nocache_headers();
        wp_die('Page not found.', 'Not found', ['response'=>404]);
    }
}, 0);
add_filter('wp_sitemaps_add_provider', fn($provider, $name) => $name === 'users' ? false : $provider, 10, 2);

/* ---------------- Sign-in limits (CRM login and wp-login.php) ---------------- */
/**
 * 5 failures per IP and account, 30 per account, in 15 minutes. Refused tries are not counted,
 * so one outside address adds at most 5 to the account and cannot lock its owner out.
 * @return string[] [per IP and account, per account]
 */
function mycrms_login_keys(string $login): array {
    $login = strtolower(trim($login));
    $user = get_user_by('login', $login) ?: (is_email($login) ? get_user_by('email', $login) : false);
    $account = $user ? 'u' . $user->ID : $login; // the name and the email of one account share a limit
    return ['mycrms_login_' . substr(hash_hmac('sha256', $account . '|' . mycrms_client_ip(), wp_salt()), 0, 32),
        'mycrms_loginacct_' . md5($account)];
}
// After WordPress has checked the password (priority 20), so a locked account stays locked even with the right one.
add_filter('authenticate', function ($user, $login = '') {
    if ((string) $login === '') { return $user; }
    [$pair, $account] = mycrms_login_keys((string) $login);
    if ((int) get_transient($pair) >= 5 || (int) get_transient($account) >= 30) {
        return new WP_Error('mycrm_locked', 'Too many failed login attempts. Please wait 15 minutes and try again.');
    }
    return $user;
}, 99, 2);
add_action('wp_login_failed', function ($login, $error = null): void {
    if ((string) $login === '' || ($error instanceof WP_Error && in_array($error->get_error_code(), ['mycrm_locked', 'mycrm_2fa'], true))) { return; }
    foreach (mycrms_login_keys((string) $login) as $key) { set_transient($key, (int) get_transient($key) + 1, 15 * MINUTE_IN_SECONDS); }
}, 10, 2);
add_action('wp_login', function ($login): void { delete_transient(mycrms_login_keys((string) $login)[0]); });

/* ---------------- Password changed: connected phones must pair again ---------------- */
function mycrms_revoke_user_devices(int $uid): void {
    global $wpdb;
    $n = $wpdb->query($wpdb->prepare('UPDATE ' . mycrms_table('devices')
        . " SET status='revoked', token_hash='', pairing_code_hash='', updated_at=%s WHERE user_id=%d AND status<>'revoked'", mycrms_now(), $uid));
    if ($n) { mycrms_audit('devices_revoked', 'user', $uid, 'Password changed'); }
}
// Not the wp_set_password hook: WordPress also calls that to re-hash an unchanged password at login.
add_action('after_password_reset', function ($user): void { mycrms_revoke_user_devices((int) $user->ID); });
add_action('profile_update', function ($uid, $old): void {
    $now = get_userdata((int) $uid);
    if ($now && $old && (string) $old->user_pass !== (string) $now->user_pass) { mycrms_revoke_user_devices((int) $uid); }
}, 10, 2);

/* ---------------- Headers on CRM responses ---------------- */
add_action('init', function (): void {
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    $action = is_string($_REQUEST['action'] ?? null) ? $_REQUEST['action'] : '';
    if (headers_sent() || !(preg_match('#/crm(/|\?|$)#', $uri) || str_contains($uri, 'mycrm') || str_starts_with($action, 'mycrms_'))) { return; }
    header_remove('X-Powered-By');
    if (is_ssl()) { header('Strict-Transport-Security: max-age=31536000'); }
}, 0);
