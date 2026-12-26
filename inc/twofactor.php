<?php
/**
 * Two-step login: a 6-digit code from an authenticator app after the password (TOTP, RFC 6238).
 * Each person switches it on in Profile > Security. Works for the CRM login and for wp-login.php.
 *
 * Locked out: an Owner or Manager can reset it on the Team page. If the Owner is locked out and has no
 * backup codes, add this to wp-config.php, sign in, then remove it:  define('MYCRM_2FA_OFF', true);
 */
if (!defined('ABSPATH')) { exit; }

const MYCRMS_2FA_COOKIE = 'mycrm_2fa';

/* ---------------- Codes ---------------- */
function mycrms_base32(string $bytes): string {
    $bits = ''; $out = '';
    foreach (str_split($bytes) as $c) { $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT); }
    foreach (str_split($bits, 5) as $five) { $out .= 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'[bindec(str_pad($five, 5, '0'))]; }
    return $out;
}
function mycrms_totp(string $secret, int $step): string {
    $hash = hash_hmac('sha1', pack('J', $step), $secret, true);
    $at = ord($hash[19]) & 15;
    return str_pad((string) ((unpack('N', substr($hash, $at, 4))[1] & 0x7fffffff) % 1000000), 6, '0', STR_PAD_LEFT);
}
/** The time step a code belongs to, or 0. One step of clock difference is allowed; a used step never works again. */
function mycrms_totp_match(string $secret, string $code, int $now, int $last = 0): int {
    if (!preg_match('/^\d{6}$/D', $code)) { return 0; }
    $current = intdiv($now, 30);
    foreach ([$current, $current - 1, $current + 1] as $step) {
        if ($step > $last && hash_equals(mycrms_totp($secret, $step), $code)) { return $step; }
    }
    return 0;
}

/* ---------------- Storage ---------------- */
function mycrms_2fa_seal(string $secret): string {
    if (!function_exists('openssl_encrypt')) { return 'p:' . base64_encode($secret); }
    $iv = random_bytes(12); $tag = '';
    $box = openssl_encrypt($secret, 'aes-256-gcm', hash('sha256', 'mycrm_2fa' . wp_salt('auth'), true), OPENSSL_RAW_DATA, $iv, $tag);
    return 'g:' . base64_encode($iv . $tag . $box);
}
/** '' when it cannot be read, for example after the wp-config.php keys changed. Backup codes still work then. */
function mycrms_2fa_unseal(string $sealed): string {
    $raw = (string) base64_decode(substr($sealed, 2), true);
    if (str_starts_with($sealed, 'p:')) { return $raw; }
    if (!str_starts_with($sealed, 'g:') || strlen($raw) < 29 || !function_exists('openssl_decrypt')) { return ''; }
    return (string) openssl_decrypt(substr($raw, 28), 'aes-256-gcm', hash('sha256', 'mycrm_2fa' . wp_salt('auth'), true), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
}
function mycrms_2fa_data(int $uid): array {
    $d = get_user_meta($uid, 'mycrm_2fa', true);
    return is_array($d) && !empty($d['secret']) ? $d : [];
}
function mycrms_2fa_on(int $uid): bool {
    return !(defined('MYCRM_2FA_OFF') && MYCRM_2FA_OFF) && mycrms_2fa_data($uid) !== [];
}
/** Checks an app code or a backup code, and uses it up. */
function mycrms_2fa_check(int $uid, string $typed): bool {
    $d = mycrms_2fa_data($uid);
    if (!$d) { return false; }
    $code = strtoupper((string) preg_replace('/[\s-]+/', '', $typed));
    $secret = mycrms_2fa_unseal((string) $d['secret']);
    $step = $secret === '' ? 0 : mycrms_totp_match($secret, $code, time(), (int) ($d['last'] ?? 0));
    if ($step) {
        $d['last'] = $step;
        update_user_meta($uid, 'mycrm_2fa', $d);
        return true;
    }
    if (!preg_match('/^[A-Z2-7]{10}$/D', $code)) { return false; }
    $hash = hash('sha256', $code); // 50 random bits: a plain hash cannot be guessed back
    foreach ((array) ($d['codes'] ?? []) as $i => $saved) {
        if (hash_equals((string) $saved, $hash)) {
            unset($d['codes'][$i]);
            update_user_meta($uid, 'mycrm_2fa', $d);
            mycrms_audit('2fa_backup_used', 'user', $uid, count($d['codes']) . ' left');
            return true;
        }
    }
    return false;
}
/** Wrong codes: 5 per person and address, 20 per person, in 15 minutes. */
function mycrms_2fa_keys(int $uid): array {
    return ['mycrms_2fa_bad_' . substr(hash_hmac('sha256', $uid . '|' . mycrms_client_ip(), wp_salt()), 0, 32), 'mycrms_2fa_badu_' . $uid];
}
function mycrms_2fa_locked(int $uid): bool {
    [$pair, $all] = mycrms_2fa_keys($uid);
    return (int) get_transient($pair) >= 5 || (int) get_transient($all) >= 20;
}
function mycrms_2fa_failed(int $uid): void {
    foreach (mycrms_2fa_keys($uid) as $key) { set_transient($key, (int) get_transient($key) + 1, 15 * MINUTE_IN_SECONDS); }
}

/* ---------------- Login ---------------- */
function mycrms_2fa_cookie(string $value, int $expires): void {
    if (headers_sent()) { return; }
    setcookie(MYCRMS_2FA_COOKIE, $value, ['expires'=>$expires, 'path'=>'/', 'secure'=>is_ssl(), 'httponly'=>true, 'samesite'=>'Lax']);
}
/** The person whose password was just accepted in this browser, or null. */
function mycrms_2fa_waiting(): ?array {
    $token = $_COOKIE[MYCRMS_2FA_COOKIE] ?? '';
    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) { return null; }
    $key = 'mycrms_2fa_' . substr(hash('sha256', $token), 0, 40);
    $wait = get_transient($key);
    return is_array($wait) && !empty($wait['uid']) ? $wait + ['key'=>$key] : null;
}
// Last of all login checks, so the password, the lock and a switched-off account come first.
add_filter('authenticate', function ($user, $login = '') {
    // An empty login name means WordPress is reading an existing session cookie, not a new sign-in.
    if (!($user instanceof WP_User) || (string) $login === '' || !mycrms_2fa_on((int) $user->ID)) { return $user; }
    $crm = doing_action('admin_post_nopriv_mycrms_login') || doing_action('admin_post_mycrms_login');
    if (!$crm && !did_action('login_init')) {
        return new WP_Error('mycrm_2fa', 'This account uses two-step login. Sign in on the CRM login page.');
    }
    $token = bin2hex(random_bytes(32));
    set_transient('mycrms_2fa_' . substr(hash('sha256', $token), 0, 40), ['uid'=>(int) $user->ID,
        'pass'=>hash('sha256', (string) $user->user_pass), 'remember'=>!empty($_POST['remember']) || !empty($_POST['rememberme'])], 10 * MINUTE_IN_SECONDS);
    mycrms_2fa_cookie($token, time() + 10 * MINUTE_IN_SECONDS);
    mycrms_redirect('login', ['step'=>'code']);
}, 100, 2);

/** The second screen of /crm/login/. */
function mycrms_2fa_login_page(): void {
    if (!mycrms_2fa_waiting()) { mycrms_notice_redirect('login', 'Please sign in again.', true); }
    mycrms_head('Login code');
    echo '<div class="login-wrap"><div class="login-card"><div class="logo center">' . mycrms_logo_html() . ' ' . esc_html(mycrms_app_name()) . '</div>'
        . '<p class="muted center">Open your authenticator app and type the 6-digit code.</p>';
    mycrms_render_flash();
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="mycrms_2fa_login">';
    wp_nonce_field('mycrms_2fa_login');
    echo '<label>Code<input name="code" required autofocus maxlength="14" inputmode="numeric" autocomplete="one-time-code"></label>'
        . '<button class="btn btn-block" type="submit">Continue</button></form>'
        . '<details><summary>No phone? Use a backup code</summary><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="mycrms_2fa_login">';
    wp_nonce_field('mycrms_2fa_login', '_wpnonce', true);
    echo '<label>Backup code<input name="code" required maxlength="14" autocomplete="off" autocapitalize="characters"></label><button class="btn btn-block btn-ghost" type="submit">Use backup code</button></form>'
        . '<p class="muted">No backup codes left? Ask your Owner or Manager to reset two-step login on the Team page.</p></details>'
        . '<p class="muted center"><a href="' . esc_url(mycrms_url('login')) . '">Start again</a></p></div></div>';
    mycrms_foot();
}
function mycrms_2fa_login(): void {
    if (!wp_verify_nonce(mycrms_request_text($_POST, '_wpnonce'), 'mycrms_2fa_login')) { mycrms_notice_redirect('login', 'Security check failed. Please try again.', true); }
    $wait = mycrms_2fa_waiting();
    $user = $wait ? get_userdata((int) $wait['uid']) : false;
    // A password changed in the meantime makes this sign-in worthless.
    if (!$user || !hash_equals((string) $wait['pass'], hash('sha256', (string) $user->user_pass))) { mycrms_notice_redirect('login', 'That took too long. Please sign in again.', true); }
    $uid = (int) $user->ID;
    if (mycrms_2fa_locked($uid)) { mycrms_notice_redirect('login', 'Too many wrong codes. Please wait 15 minutes and try again.', true); }
    if (!mycrms_2fa_check($uid, mycrms_request_text($_POST, 'code'))) {
        mycrms_2fa_failed($uid);
        mycrms_notice_redirect('login', 'Wrong code. Check that the time on your phone is set automatically.', true, ['step'=>'code']);
    }
    delete_transient($wait['key']);
    mycrms_2fa_cookie('', time() - DAY_IN_SECONDS);
    delete_transient(mycrms_2fa_keys($uid)[0]);
    wp_set_current_user($uid);
    if (!mycrms_can_use()) { wp_set_current_user(0); mycrms_notice_redirect('login', 'This account does not have CRM access.', true); }
    wp_set_auth_cookie($uid, !empty($wait['remember']), is_ssl());
    do_action('wp_login', $user->user_login, $user);
    update_user_meta($uid, 'mycrm_last_active', mycrms_now());
    mycrms_audit('login', 'user', $uid, 'Two-step login');
    delete_transient(mycrms_flash_key());
    mycrms_redirect('');
}
add_action('admin_post_nopriv_mycrms_2fa_login', 'mycrms_2fa_login');
add_action('admin_post_mycrms_2fa_login', 'mycrms_2fa_login');

/* ---------------- Profile > Security ---------------- */
function mycrms_2fa_back(string $msg, bool $err = false): void {
    mycrms_set_flash($msg, $err);
    wp_safe_redirect(mycrms_url('profile') . '#tab-security'); exit;
}
function mycrms_2fa_form(string $action, string $fields, string $button, string $class = 'btn'): string {
    return '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="' . esc_attr($action) . '">'
        . wp_nonce_field($action, '_wpnonce', true, false) . $fields . '<button class="' . esc_attr($class) . '" type="submit">' . esc_html($button) . '</button></form>';
}
function mycrms_2fa_card(): void {
    $uid = get_current_user_id();
    $password = '<label>Current Password <span class="required">*</span><input type="password" name="current_password" required autocomplete="current-password"></label>';
    echo '<section class="card" data-tab-panel="security" hidden><h2>Two-step Login</h2>';
    $codes = get_transient('mycrms_2fa_show_' . $uid);
    if (is_array($codes)) {
        delete_transient('mycrms_2fa_show_' . $uid);
        echo '<div class="notice" role="status"><strong>Save these backup codes now. They are shown only once.</strong><p>Each code works one time, when you do not have your phone.</p><pre>'
            . esc_html(implode("\n", array_map(static fn($c) => substr($c, 0, 5) . '-' . substr($c, 5), $codes))) . '</pre></div>';
    }
    if ($d = mycrms_2fa_data($uid)) {
        echo '<p><span class="badge stage-booked">On</span> A code from your phone is needed after your password. Backup codes left: ' . count((array) ($d['codes'] ?? [])) . '.</p>'
            . '<details><summary>Turn off</summary>' . mycrms_2fa_form('mycrms_2fa_off', $password, 'Turn off two-step login', 'btn btn-ghost') . '</details>'
            . '<p class="muted">New phone or no backup codes left? Turn it off, then on again.</p></section>';
        return;
    }
    $pending = (string) get_transient('mycrms_2fa_new_' . $uid);
    $secret = $pending === '' ? '' : mycrms_2fa_unseal($pending);
    if ($secret === '') {
        echo '<p>Off. Turn it on so a stolen password is not enough to open the CRM.</p>' . mycrms_2fa_form('mycrms_2fa_start', $password, 'Turn on') . '</section>';
        return;
    }
    $key = mycrms_base32($secret); $name = mycrms_app_name();
    $link = 'otpauth://totp/' . rawurlencode(mb_substr($name, 0, 30) . ':' . mb_substr((string) wp_get_current_user()->user_login, 0, 40)) . '?secret=' . $key . '&issuer=' . rawurlencode(mb_substr($name, 0, 30));
    $qr = mycrms_qr_svg($link, 'QR code for the authenticator app');
    echo '<ol><li>Install Google Authenticator or Microsoft Authenticator on your phone.</li><li>In that app, scan this code.</li><li>Type the 6 digits it shows.</li></ol>'
        . ($qr !== '' ? '<figure class="qr-box">' . $qr . '</figure>' : '')
        . '<details' . ($qr === '' ? ' open' : '') . '><summary>Cannot scan? Type this key</summary><p><code>' . esc_html(trim(chunk_split($key, 4, ' '))) . '</code></p></details>'
        . mycrms_2fa_form('mycrms_2fa_confirm', '<label>6-digit code<input name="code" required maxlength="7" inputmode="numeric" autocomplete="one-time-code"></label>', 'Confirm and turn on') . '</section>';
}
/** Stops here unless the current password was typed. */
function mycrms_2fa_password(): WP_User {
    $user = wp_get_current_user();
    if (!mycrms_throttle('2fa_pw_' . $user->ID, 8, 15 * MINUTE_IN_SECONDS)) { mycrms_2fa_back('Too many tries. Please wait 15 minutes.', true); }
    if (!wp_check_password((string) wp_unslash($_POST['current_password'] ?? ''), $user->user_pass, $user->ID)) { mycrms_2fa_back('Current password is incorrect.', true); }
    return $user;
}
add_action('admin_post_mycrms_2fa_start', function (): void {
    mycrms_check_nonce('mycrms_2fa_start');
    $user = mycrms_2fa_password();
    if (mycrms_2fa_data((int) $user->ID)) { mycrms_2fa_back('Two-step login is already on.', true); }
    set_transient('mycrms_2fa_new_' . $user->ID, mycrms_2fa_seal(random_bytes(20)), 15 * MINUTE_IN_SECONDS);
    mycrms_2fa_back('Now scan the code with your authenticator app.');
});
add_action('admin_post_mycrms_2fa_confirm', function (): void {
    mycrms_check_nonce('mycrms_2fa_confirm');
    $uid = get_current_user_id();
    $pending = (string) get_transient('mycrms_2fa_new_' . $uid);
    $secret = $pending === '' ? '' : mycrms_2fa_unseal($pending);
    if ($secret === '' || mycrms_2fa_data($uid)) { mycrms_2fa_back('That took too long. Please start again.', true); }
    $step = mycrms_totp_match($secret, (string) preg_replace('/\s+/', '', mycrms_request_text($_POST, 'code')), time());
    if (!$step) { mycrms_2fa_back('Wrong code. Check that the time on your phone is set automatically.', true); }
    $codes = [];
    for ($i = 0; $i < 8; $i++) { $codes[] = substr(mycrms_base32(random_bytes(7)), 0, 10); }
    update_user_meta($uid, 'mycrm_2fa', ['secret'=>$pending, 'last'=>$step, 'codes'=>array_map(static fn($c) => hash('sha256', $c), $codes)]);
    delete_transient('mycrms_2fa_new_' . $uid);
    set_transient('mycrms_2fa_show_' . $uid, $codes, 5 * MINUTE_IN_SECONDS);
    wp_destroy_other_sessions(); // those were opened with the password alone
    mycrms_audit('2fa_on', 'user', $uid);
    mycrms_2fa_back('Two-step login is on. Save your backup codes.');
});
add_action('admin_post_mycrms_2fa_off', function (): void {
    mycrms_check_nonce('mycrms_2fa_off');
    $user = mycrms_2fa_password();
    delete_user_meta($user->ID, 'mycrm_2fa');
    mycrms_audit('2fa_off', 'user', (int) $user->ID);
    mycrms_2fa_back('Two-step login is off.');
});
/** Team page: for a person who lost the phone and the backup codes. */
add_action('admin_post_mycrms_reset_2fa', function (): void {
    mycrms_check_nonce('mycrms_reset_2fa');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager.'); }
    $uid = (int) ($_POST['user_id'] ?? 0);
    if (!mycrms_can_manage_user($uid)) { mycrms_notice_redirect('team', 'You cannot manage that user.', true); }
    delete_user_meta($uid, 'mycrm_2fa');
    mycrms_audit('2fa_reset', 'user', $uid);
    mycrms_notice_redirect('team', 'Two-step login reset for ' . mycrms_user_name($uid) . '. They sign in with the password only until they turn it on again.');
});
