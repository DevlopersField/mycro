<?php
/**
 * Form old-input and field errors, timezone setup, secret masking and confirm dialogs.
 */
if (!defined('ABSPATH')) { exit; }

/* ---------------- Old input and field errors ---------------- */
function mycrms_form_key(): string { return 'mycrms_form_' . get_current_user_id(); }

/**
 * Remember the submitted values and field errors, then go back to the form. Never returns.
 * $errors: field name => message, or field name => ['message'=>..., 'url'=>..., 'link'=>...].
 */
function mycrms_fail_form(string $route, array $errors): void {
    $old = [];
    foreach (wp_unslash($_POST) as $key => $value) {
        if (in_array($key, ['_wpnonce','_wp_http_referer','action'], true) || !is_scalar($value)
            || preg_match('/pass|pwd|secret|token/i', (string) $key)) { continue; }
        $old[$key] = mb_substr((string) $value, 0, 5000);
    }
    set_transient(mycrms_form_key(), ['route'=>trim($route, '/'),'errors'=>$errors,'old'=>$old], 5 * MINUTE_IN_SECONDS);
    $first = reset($errors);
    mycrms_set_flash((string) (is_array($first) ? $first['message'] : $first), true);
    mycrms_redirect($route);
    exit;
}

/** Stored failure for the page being rendered. Read once, then removed. */
function mycrms_form_state(): array {
    static $state = null;
    if ($state !== null) { return $state; }
    $state = ['errors'=>[],'old'=>[]];
    $saved = get_current_user_id() ? get_transient(mycrms_form_key()) : false;
    if (is_array($saved) && $saved['route'] === trim((string) get_query_var('mycrm_route'), '/')) {
        delete_transient(mycrms_form_key());
        $state = $saved;
    }
    return $state;
}

/** Value the user typed before a validation error, otherwise $default. Escape on output. */
function mycrms_old(string $key, $default = '') {
    $state = mycrms_form_state();
    return array_key_exists($key, $state['old']) ? $state['old'][$key] : $default;
}

function mycrms_valid_phone(string $phone): bool {
    $digits = strlen((string) preg_replace('/\D+/', '', $phone));
    return (bool) preg_match('/^\+?[0-9 ()\-.]+$/', $phone) && $digits >= 7 && $digits <= 15;
}

/** Field checks for the lead form, read from $_POST. */
function mycrms_lead_field_errors(): array {
    $errors = [];
    $name = mycrms_request_text($_POST, 'name');
    $length = mb_strlen($name);
    if ($length < 2 || $length > 190) { $errors['name'] = 'Enter a name between 2 and 190 characters.'; }
    $phone = mycrms_request_text($_POST, 'phone');
    if (!mycrms_valid_phone($phone)) { $errors['phone'] = 'Enter a phone number with 7 to 15 digits. Only digits, spaces, + - . ( ) are allowed.'; }
    $whatsapp = mycrms_request_text($_POST, 'whatsapp');
    if ($whatsapp !== '' && !mycrms_valid_phone($whatsapp)) { $errors['whatsapp'] = 'Enter a WhatsApp number with 7 to 15 digits, or leave it blank.'; }
    $alt = mycrms_request_text($_POST, 'alt_phone');
    if ($alt !== '' && !mycrms_valid_phone($alt)) { $errors['alt_phone'] = 'Enter a number with 7 to 15 digits, or leave it blank.'; }
    if (!empty($_POST['email']) && !is_email(mycrms_request_email($_POST, 'email'))) { $errors['email'] = 'Enter a valid email address.'; }
    foreach (['budget_min'=>'Minimum budget','budget_max'=>'Maximum budget','deal_value'=>'Deal value'] as $key => $label) {
        $raw = mycrms_request_text($_POST, $key);
        if ($raw !== '' && (!is_numeric($raw) || (float) $raw < 0)) { $errors[$key] = $label . ' must be zero or more.'; }
    }
    $min = (float) mycrms_request_text($_POST, 'budget_min');
    $max = (float) mycrms_request_text($_POST, 'budget_max');
    if ($min > 0 && $max > 0 && $min > $max) { $errors['budget_max'] = 'Maximum budget cannot be less than minimum budget.'; }
    return $errors;
}

/* ---------------- Timezone ---------------- */
// One time only: an untouched site (no city, offset 0) is switched to India time. Stored rows are not converted.
add_action('init', function (): void {
    if (get_option('mycrms_tz_upgraded')) { return; }
    if ((string) get_option('timezone_string') === '' && (float) get_option('gmt_offset') === 0.0) {
        update_option('timezone_string', 'Asia/Kolkata');
    }
    update_option('mycrms_tz_upgraded', '1');
}, 5);

function mycrms_tz_label(): string {
    return wp_timezone_string() . ' (' . wp_date('T') . ')';
}

function mycrms_timezone_field(): void {
    $current = (string) get_option('timezone_string');
    $options = [];
    if ($current === '' || !in_array($current, timezone_identifiers_list(), true)) {
        $options[''] = 'Keep current: ' . wp_timezone_string();
        $current = '';
    }
    foreach (timezone_identifiers_list() as $zone) { $options[$zone] = $zone; }
    echo '<label data-setting-tab="general">Timezone';
    mycrms_select('timezone_string', $options, $current);
    echo '<small>Used for follow-ups, site visits, reports and calendar export. Now: ' . esc_html(wp_date('d M Y, g:i a T'))
        . '. Changing it does not convert times already saved.</small></label>';
}

/** Call only from the settings save handler, after its nonce and role checks. */
function mycrms_save_timezone(): void {
    $zone = mycrms_request_text($_POST, 'timezone_string');
    if ($zone !== '' && in_array($zone, timezone_identifiers_list(), true)) {
        update_option('timezone_string', $zone);
        update_option('gmt_offset', '');
    }
}

/* ---------------- WhatsApp secrets ---------------- */
/** Last four characters only. Short values show no characters at all. */
function mycrms_secret_mask(string $value): string {
    if ($value === '') { return ''; }
    return '••••••••' . (strlen($value) >= 8 ? substr($value, -4) : '');
}

function mycrms_secret_field(string $label, string $name, string $value, string $empty_hint): void {
    $hint = $value === '' ? $empty_hint : 'Saved ' . mycrms_secret_mask($value) . ' — leave blank to keep';
    echo '<label data-setting-tab="whatsapp">' . esc_html($label) . '<input type="password" name="' . esc_attr($name)
        . '" value="" placeholder="' . esc_attr($hint) . '" autocomplete="new-password"></label>';
}

/** Verify token block: masked, except once right after it is regenerated (it has to be pasted into Meta). */
function mycrms_verify_token_display(): void {
    $key = 'mycrms_vt_show_' . get_current_user_id();
    $fresh = (string) get_transient($key);
    if ($fresh !== '') {
        delete_transient($key);
        echo '<p><strong>New verify token</strong> (copy it into Meta now. It is shown once.)</p><p class="secret-field">'
            . '<input id="verify-token" type="text" readonly value="' . esc_attr($fresh) . '" autocomplete="off">'
            . '<button class="btn btn-ghost btn-small" type="button" data-copy-target="verify-token">Copy</button></p>';
        return;
    }
    $saved = mycrms_secret_mask(mycrms_whatsapp_verify_token());
    echo '<p><strong>Verify token</strong></p><pre>' . esc_html($saved !== '' ? $saved : 'Not set') . '</pre>'
        . '<p class="muted">The saved token is hidden. Regenerate it below, or type your own above, then paste it in Meta.</p>';
}

function mycrms_regen_verify_form(): void {
    if (defined('MYCRM_WHATSAPP_VERIFY_TOKEN')) { return; }
    echo '<form class="card" data-setting-tab="whatsapp" method="post" action="' . esc_url(admin_url('admin-post.php')) . '"'
        . mycrms_confirm_attrs('Regenerate verify token', 'Create a new WhatsApp webhook verify token? Meta will need the new value the next time it verifies the webhook.', 'Regenerate') . '>'
        . '<input type="hidden" name="action" value="mycrms_regen_verify">';
    wp_nonce_field('mycrms_regen_verify');
    echo '<h2>Webhook Verify Token</h2><p class="muted">Creates a random token and shows it once.</p>'
        . '<button class="btn btn-ghost" type="submit">Regenerate Verify Token</button></form>';
}

add_action('admin_post_mycrms_regen_verify', function (): void {
    mycrms_check_nonce('mycrms_regen_verify');
    if (mycrms_level() !== 1) { wp_die('Settings are available to the Owner only.'); }
    if (defined('MYCRM_WHATSAPP_VERIFY_TOKEN')) { mycrms_notice_redirect('settings', 'The verify token is set in wp-config.php.', true); }
    mycrms_wa_new_verify_token();
    mycrms_notice_redirect('settings', 'A new verify token has been generated. See the WhatsApp tab.');
});

/* ---------------- Confirm dialog ---------------- */
/** Attributes for a form that must be confirmed. The onsubmit guard blocks submission if p0.js did not load. */
function mycrms_confirm_attrs(string $title, string $message, string $ok = 'Delete'): string {
    return ' data-confirm="' . esc_attr($message) . '" data-confirm-title="' . esc_attr($title)
        . '" data-confirm-ok="' . esc_attr($ok) . '" onsubmit="return !!window.mycrmConfirmReady"';
}

/* ---------------- Page footer ---------------- */
function mycrms_p0_foot(): void {
    $state = mycrms_form_state();
    echo '<style>.field-error{display:block;color:var(--danger);font-size:13px;font-weight:600;margin-top:4px}'
        . '[aria-invalid="true"]{border-color:var(--danger)!important}.tz-hint{display:block;opacity:.7;font-size:12px}'
        . '.confirm-dialog p{margin:8px 0 18px;overflow-wrap:anywhere}.confirm-dialog .form-actions{display:flex;gap:10px;justify-content:flex-end;flex-wrap:wrap}</style>';
    echo '<script>window.MYCRM_P0=' . wp_json_encode(['errors'=>(object) $state['errors'],'tz'=>mycrms_tz_label(),'form'=>(string) mycrms_old('_form')],
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>';
    echo '<script defer src="' . esc_url(MYCRMS_URL . 'assets/js/p0.js?ver=' . MYCRMS_VERSION . '.' . (int) @filemtime(MYCRMS_PATH . 'assets/js/p0.js')) . '"></script>';
}
