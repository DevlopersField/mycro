<?php
/**
 * Website forms: builder, public hosted page and "connect your existing form".
 *
 * Forms live in the option mycrm_forms (not autoloaded), counters in mycrm_form_stats.
 * The public page is /?mycrm_form=<id>, so it needs no rewrite flush. It posts to itself and
 * hands the lead to mycrms_intake_process('website', ...) on the server: no key in the browser.
 */
if (!defined('ABSPATH')) { exit; }

/** type => label. Every type is used once, except the three "own question" types. */
function mycrms_form_field_types(): array {
    return ['name'=>'Name','phone'=>'Phone with country code','email'=>'Email','city'=>'City','budget'=>'Budget','bhk'=>'BHK',
        'preferred_location'=>'Preferred location','message'=>'Message','dropdown'=>'Dropdown','radio'=>'Radio buttons',
        'checkbox'=>'Checkboxes','whatsapp'=>'WhatsApp consent','utm'=>'Tracking (UTM), hidden'];
}
function mycrms_form_custom_types(): array { return ['dropdown','radio','checkbox']; }
/** Types whose answers may be picked from a list. */
function mycrms_form_option_types(): array { return ['dropdown','radio','checkbox','budget','city','preferred_location']; }
function mycrms_form_codes(): array { return ['+91','+971','+1','+44','+65','+61','+966','+974','+968','+973','+965']; }

/** One clean field, or null for an unknown type. Phone is always required; consent never is. */
function mycrms_form_clean_field(array $f): ?array {
    $types = mycrms_form_field_types();
    $type = is_string($f['type'] ?? null) ? $f['type'] : '';
    if (!isset($types[$type])) { return null; }
    $label = mb_substr(sanitize_text_field(is_string($f['label'] ?? null) ? $f['label'] : ''), 0, 120);
    if ($label === '') {
        $label = $type === 'whatsapp' ? 'I agree to get updates on WhatsApp' : $types[$type];
    }
    $options = [];
    if (in_array($type, mycrms_form_option_types(), true)) {
        foreach (preg_split('/\r\n|\r|\n/', is_string($f['options'] ?? null) ? $f['options'] : '') as $line) {
            $line = mb_substr(sanitize_text_field($line), 0, 80);
            if ($line !== '' && !in_array($line, $options, true) && count($options) < 30) { $options[] = $line; }
        }
    }
    $required = $type === 'phone' || (!empty($f['required']) && !in_array($type, ['whatsapp','utm'], true));
    return ['type'=>$type,'label'=>$label,'required'=>$required,'options'=>implode("\n", $options)];
}

/** Keeps order, drops repeats of one-time fields and choice fields with no choices, and makes sure there is a phone. */
function mycrms_form_clean_fields(array $rows): array {
    $out = []; $seen = [];
    foreach ($rows as $row) {
        $f = is_array($row) ? mycrms_form_clean_field($row) : null;
        if (!$f || count($out) >= 25) { continue; }
        if (in_array($f['type'], mycrms_form_custom_types(), true)) {
            if ($f['options'] === '') { continue; }
        } elseif (isset($seen[$f['type']])) { continue; }
        $seen[$f['type']] = true;
        $out[] = $f;
    }
    if (!isset($seen['phone'])) { array_unshift($out, mycrms_form_clean_field(['type'=>'phone'])); }
    return $out;
}

/** http(s) only, no control characters or spaces; anything else means "no redirect". */
function mycrms_form_clean_redirect(string $url): string {
    $url = trim($url);
    if (!preg_match('#^https?://[^\s\x00-\x1f\x7f]+$#i', $url)) { return ''; }
    return (string) esc_url_raw($url, ['http','https']);
}

function mycrms_form_blank(): array {
    $fields = [];
    foreach ([['name', true], ['phone', true], ['email', false], ['message', false], ['whatsapp', false], ['utm', false]] as [$type, $req]) {
        $fields[] = mycrms_form_clean_field(['type'=>$type,'required'=>$req]);
    }
    return ['name'=>'','status'=>'draft','fields'=>$fields,'button'=>'Send','thanks'=>'Thank you. We will contact you soon.',
        'redirect'=>'','captcha'=>false,'pipeline_id'=>'','stage'=>'','source'=>'website','campaign'=>'','assign'=>0];
}

function mycrms_forms_all(): array {
    $all = get_option('mycrm_forms', []);
    return is_array($all) ? $all : [];
}
function mycrms_form_get(string $id): ?array {
    $f = mycrms_forms_all()[$id] ?? null;
    return is_array($f) ? $f + mycrms_form_blank() : null;
}
function mycrms_forms_store(array $all): void { update_option('mycrm_forms', $all, false); }
function mycrms_form_new_id(): string { return 'f' . bin2hex(random_bytes(6)); }
function mycrms_form_public_url(string $id, array $args = []): string {
    return add_query_arg(['mycrm_form'=>$id] + $args, home_url('/'));
}

function mycrms_form_stats(): array {
    $all = get_option('mycrm_form_stats', []);
    return is_array($all) ? $all : [];
}
/** Adds one view or one submission. Locked so two visitors at once are both counted. */
function mycrms_form_bump(string $id, string $what): void {
    global $wpdb;
    $lock = $wpdb->prefix . 'mycrm_form_stats';
    $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 3)', $lock));
    wp_cache_delete('mycrm_form_stats', 'options');
    $all = mycrms_form_stats();
    $row = (array) ($all[$id] ?? []) + ['views'=>0,'subs'=>0,'last'=>''];
    $row[$what]++;
    if ($what === 'subs') { $row['last'] = mycrms_now(); }
    $all[$id] = $row;
    update_option('mycrm_form_stats', $all, false);
    $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
}

/* ---------------- Public page ---------------- */

/** "+91 9876543210", or '' when it cannot be a phone number. A typed "+..." wins over the code list. */
function mycrms_form_phone(string $code, string $number): string {
    $number = trim($number);
    if ($number === '' || !preg_match('/^\+?[0-9 ().\-]+$/', $number)) { return ''; }
    $digits = preg_replace('/\D+/', '', $number);
    if ($number[0] === '+') { return strlen($digits) >= 8 && strlen($digits) <= 15 ? '+' . $digits : ''; }
    $digits = ltrim($digits, '0');
    if (!in_array($code, mycrms_form_codes(), true)) { $code = '+91'; }
    $total = strlen($digits) + strlen($code) - 1;
    return strlen($digits) >= 7 && $total <= 15 ? $code . ' ' . $digits : '';
}

/** Posted answers => [intake payload, errors by field index]. Pure apart from WordPress sanitizers. */
function mycrms_form_read(array $form, array $post): array {
    $payload = []; $errors = []; $extra = []; $message = '';
    $text = static fn($v, int $max = 190): string => is_string($v) ? mb_substr(sanitize_text_field($v), 0, $max) : '';
    foreach ($form['fields'] as $i => $f) {
        $type = $f['type']; $raw = $post['f'][$i] ?? '';
        $options = $f['options'] === '' ? [] : explode("\n", $f['options']);
        if ($type === 'utm') {
            foreach (['source','medium','campaign','term','content'] as $u) {
                $v = $text($post['utm_' . $u] ?? '', 100);
                if ($v === '') { continue; }
                $extra[] = 'utm_' . $u . ': ' . $v;
                if ($u === 'campaign') { $payload['campaign'] = $v; }
            }
            continue;
        }
        if ($type === 'whatsapp') {
            // Unticked sends nothing, so consent stays "unknown" instead of "opted out".
            if ($raw === '1') { $payload['whatsapp_opt_in'] = '1'; }
            continue;
        }
        if ($type === 'phone') {
            $value = mycrms_form_phone($text($post['code'] ?? '', 6), $text($raw, 32));
            if ($value === '') { $errors[$i] = 'Enter a valid phone number.'; } else { $payload['phone'] = $value; }
            continue;
        }
        if ($type === 'checkbox') {
            $value = implode(', ', array_values(array_intersect($options, array_map($text, is_array($raw) ? $raw : []))));
        } elseif ($type === 'message') {
            $value = is_string($raw) ? mb_substr(sanitize_textarea_field($raw), 0, 1200) : '';
        } else {
            $value = $text($raw);
            if ($options && !in_array($value, $options, true)) { $value = ''; }
        }
        if ($type === 'email' && $value !== '' && !is_email($value)) { $errors[$i] = 'Enter a valid email address.'; continue; }
        if ($value === '') {
            if ($f['required']) { $errors[$i] = 'Please fill this in.'; }
            continue;
        }
        if ($type === 'message') { $message = $value; }
        // Own questions go into the message, so a label like "Project" or "Source" cannot take over a lead field.
        elseif (in_array($type, mycrms_form_custom_types(), true)) { $extra[] = $f['label'] . ': ' . $value; }
        else { $payload[$type] = $value; }
    }
    $all = trim($message . ($extra ? "\n" . implode("\n", $extra) : ''));
    if ($all !== '') { $payload['message'] = $all; }
    return [$payload, $errors];
}

function mycrms_form_sign(string $data): string { return substr(hash_hmac('sha256', 'mycrm_form|' . $data, wp_salt()), 0, 20); }

/** '' when the form was open long enough, else what to tell the visitor. */
function mycrms_form_time_error(string $id, string $token): string {
    [$ts, $sig] = array_pad(explode('.', $token, 2), 2, '');
    if (!ctype_digit($ts) || !hash_equals(mycrms_form_sign($id . '|' . $ts), $sig)) { return 'Please press the button again.'; }
    $age = time() - (int) $ts;
    if ($age < 3) { return 'That was very fast. Wait a moment and press the button again.'; }
    return $age > DAY_IN_SECONDS ? 'This page was open too long. Please press the button again.' : '';
}

/** 10 sends per 10 minutes from one address. */
function mycrms_form_rate_limited(): bool {
    $key = 'mycrms_form_rate_' . substr(hash_hmac('sha256', mycrms_client_ip(), wp_salt()), 0, 24) . '_' . intdiv(time(), 600);
    $n = (int) get_transient($key);
    if ($n >= 10) { return true; }
    set_transient($key, $n + 1, 600);
    return false;
}

/** A browser form post from another website is refused. Requests without an Origin header are let through. */
function mycrms_form_origin_ok(string $origin, array $hosts): bool {
    if ($origin === '') { return true; }
    $p = parse_url($origin);
    if (empty($p['host'])) { return false; }
    $given = strtolower($p['host'] . (isset($p['port']) ? ':' . $p['port'] : ''));
    return in_array($given, array_map('strtolower', array_filter($hosts)), true);
}

function mycrms_form_headers(int $status): void {
    status_header($status);
    nocache_headers();
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('X-Robots-Tag: noindex, nofollow');
    // This one page is meant to sit inside other websites. Every CRM screen stays same-origin.
    header_remove('X-Frame-Options');
    header('Content-Security-Policy: frame-ancestors *');
}

function mycrms_form_page_open(string $title, bool $embed, string $redirect = ''): void {
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
        . '<meta name="robots" content="noindex,nofollow"><title>' . esc_html($title) . '</title>'
        . '<link rel="stylesheet" href="' . esc_url(MYCRMS_URL . 'assets/css/form-public.css?ver=' . MYCRMS_VERSION . '.' . (int) @filemtime(MYCRMS_PATH . 'assets/css/form-public.css')) . '">'
        . '</head><body class="' . ($embed ? 'embed' : 'hosted') . '"><main' . ($redirect !== '' ? ' data-redirect="' . esc_url($redirect) . '"' : '') . '>';
}
function mycrms_form_page_close(bool $embed): void {
    echo '</main>';
    if ($embed) { // tells the embedding page how tall we are, and where to go after sending
        echo '<script>(function(){var m=document.querySelector("main");function h(){parent.postMessage({mycrmForm:1,height:document.documentElement.offsetHeight},"*");}'
            . 'h();addEventListener("load",h);if(window.ResizeObserver){new ResizeObserver(h).observe(document.body);}'
            . 'if(m.dataset.redirect){parent.postMessage({mycrmForm:1,redirect:m.dataset.redirect},"*");}})();</script>';
    }
    echo '</body></html>';
}

function mycrms_form_render(string $id, array $form, bool $embed, array $post = [], array $errors = [], string $notice = ''): void {
    $old = static fn($v): string => is_string($v) ? $v : '';
    $token = $old($post['ts'] ?? '');
    if (mycrms_form_time_error($id, $token) !== '' && !str_starts_with($notice, 'That was very fast')) {
        $token = time() . '.' . mycrms_form_sign($id . '|' . time());
    }
    mycrms_form_page_open($form['name'], $embed);
    echo '<h1>' . esc_html($form['name']) . '</h1>';
    if ($notice !== '') { echo '<p class="notice" role="alert">' . esc_html($notice) . '</p>'; }
    echo '<form method="post" action="' . esc_url(mycrms_form_public_url($id, $embed ? ['embed'=>1] : [])) . '" accept-charset="utf-8">'
        . '<input type="hidden" name="ts" value="' . esc_attr($token) . '">'
        . '<div class="hp" aria-hidden="true"><label>Leave this empty<input name="website_url" tabindex="-1" autocomplete="off"></label></div>';
    foreach ($form['fields'] as $i => $f) {
        $type = $f['type']; $n = 'f[' . $i . ']'; $val = $post['f'][$i] ?? '';
        if ($type === 'utm') {
            foreach (['source','medium','campaign','term','content'] as $u) {
                $v = $old($post['utm_' . $u] ?? ($_GET['utm_' . $u] ?? ''));
                echo '<input type="hidden" name="utm_' . $u . '" value="' . esc_attr(mb_substr(sanitize_text_field(wp_unslash($v)), 0, 100)) . '">';
            }
            continue;
        }
        $options = $f['options'] === '' ? [] : explode("\n", $f['options']);
        $req = $f['required'] ? ' required' : '';
        $star = $f['required'] ? ' <span class="req" aria-hidden="true">*</span>' : '';
        $err = isset($errors[$i]) ? '<span class="error">' . esc_html($errors[$i]) . '</span>' : '';
        $label = esc_html($f['label']) . $star;
        if ($type === 'whatsapp') {
            echo '<label class="check"><input type="checkbox" name="' . $n . '" value="1"' . checked($val, '1', false) . '> <span>' . $label . '</span></label>';
        } elseif ($type === 'radio' || $type === 'checkbox') {
            echo '<fieldset><legend>' . $label . '</legend>';
            foreach ($options as $k => $o) {
                $on = $type === 'radio' ? $val === $o : in_array($o, (array) $val, true);
                echo '<label class="check"><input type="' . $type . '" name="' . $n . ($type === 'checkbox' ? '[]' : '') . '" value="' . esc_attr($o) . '"'
                    . ($on ? ' checked' : '') . ($type === 'radio' && $k === 0 ? $req : '') . '> <span>' . esc_html($o) . '</span></label>';
            }
            echo $err . '</fieldset>';
        } elseif ($type === 'phone') {
            $code = $old($post['code'] ?? '+91');
            echo '<fieldset><legend>' . $label . '</legend><div class="phone"><select name="code" aria-label="Country code">';
            foreach (mycrms_form_codes() as $c) { echo '<option' . selected($code, $c, false) . '>' . esc_html($c) . '</option>'; }
            echo '</select><input type="tel" name="' . $n . '" value="' . esc_attr($old($val)) . '" inputmode="tel" autocomplete="tel-national" maxlength="24" aria-label="' . esc_attr($f['label']) . '" required></div>' . $err . '</fieldset>';
        } else {
            echo '<label>' . $label;
            if ($options || $type === 'bhk') {
                $options = $options ?: ['1','2','3','4','5+'];
                echo '<select name="' . $n . '"' . $req . '><option value="">Choose</option>';
                foreach ($options as $o) { echo '<option value="' . esc_attr($o) . '"' . selected($val, $o, false) . '>' . esc_html($o) . '</option>'; }
                echo '</select>';
            } elseif ($type === 'message') {
                echo '<textarea name="' . $n . '" rows="3" maxlength="1200"' . $req . '>' . esc_textarea($old($val)) . '</textarea>';
            } else {
                $auto = ['name'=>'name','email'=>'email','city'=>'address-level2'][$type] ?? 'off';
                echo '<input type="' . ($type === 'email' ? 'email' : 'text') . '" name="' . $n . '" value="' . esc_attr($old($val)) . '" maxlength="190" autocomplete="' . $auto . '"' . $req . '>';
            }
            echo $err . '</label>';
        }
    }
    if ($form['captcha']) {
        $a = random_int(1, 9); $b = random_int(1, 9);
        echo '<label>What is ' . $a . ' + ' . $b . '? <span class="req" aria-hidden="true">*</span><input name="answer" inputmode="numeric" maxlength="2" autocomplete="off" required></label>'
            . '<input type="hidden" name="sum" value="' . $a . '.' . $b . '.' . mycrms_form_sign($id . '|sum|' . $a . '.' . $b) . '">';
    }
    echo '<button type="submit">' . esc_html($form['button'] ?: 'Send') . '</button></form>';
    mycrms_form_page_close($embed);
}

function mycrms_form_captcha_ok(string $id, string $sum, string $answer): bool {
    [$a, $b, $sig] = array_pad(explode('.', $sum, 3), 3, '');
    return ctype_digit($a) && ctype_digit($b) && hash_equals(mycrms_form_sign($id . '|sum|' . $a . '.' . $b), $sig)
        && trim($answer) === (string) ((int) $a + (int) $b);
}

function mycrms_form_message_page(int $status, string $title, string $text, bool $embed, string $redirect = ''): void {
    mycrms_form_headers($status);
    mycrms_form_page_open($title, $embed, $redirect);
    echo '<h1>' . esc_html($title) . '</h1><p>' . nl2br(esc_html($text)) . '</p>';
    if ($redirect !== '') { echo '<p><a class="button" href="' . esc_url($redirect) . '" target="_top">Continue</a></p>'; }
    mycrms_form_page_close($embed);
}

function mycrms_form_public(): void {
    $id = isset($_GET['mycrm_form']) && is_string($_GET['mycrm_form']) ? sanitize_key(wp_unslash($_GET['mycrm_form'])) : '';
    $embed = !empty($_GET['embed']);
    $form = $id !== '' ? mycrms_form_get($id) : null;
    if (!$form || $form['status'] !== 'live') {
        mycrms_form_message_page(404, 'Form not available', 'This form is closed or the link is wrong.', $embed);
        return;
    }
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $done_url = mycrms_form_public_url($id, ['done'=>1] + ($embed ? ['embed'=>1] : []));
    $redirect = mycrms_form_clean_redirect((string) $form['redirect']);

    if ($method !== 'POST') {
        if (!empty($_GET['done'])) {
            mycrms_form_message_page(200, 'Sent', (string) $form['thanks'], $embed, $embed ? $redirect : '');
            return;
        }
        $agent = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        if ($method === 'GET' && !mycrms_can_use() && !preg_match('/bot|crawl|spider|preview/i', $agent)) { mycrms_form_bump($id, 'views'); }
        mycrms_form_headers(200);
        mycrms_form_render($id, $form, $embed);
        return;
    }

    $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    if (!mycrms_form_origin_ok($origin, [(string) wp_parse_url(home_url(), PHP_URL_HOST) . (($p = wp_parse_url(home_url(), PHP_URL_PORT)) ? ':' . $p : ''), (string) ($_SERVER['HTTP_HOST'] ?? '')])) {
        mycrms_form_message_page(403, 'Not sent', 'Please open the form again and retry.', $embed);
        return;
    }
    if (mycrms_form_rate_limited()) {
        header('Retry-After: 600');
        mycrms_form_message_page(429, 'Please wait', 'Too many tries. Please try again in a few minutes.', $embed);
        return;
    }
    $post = wp_unslash($_POST);
    // A filled hidden box means a bot. It gets the normal thank-you and nothing is saved.
    if (!empty($post['website_url'])) { wp_redirect($done_url, 303); return; }

    [$payload, $errors] = mycrms_form_read($form, $post);
    $notice = mycrms_form_time_error($id, is_string($post['ts'] ?? null) ? $post['ts'] : '');
    if ($notice === '' && $form['captcha'] && !mycrms_form_captcha_ok($id, is_string($post['sum'] ?? null) ? $post['sum'] : '', is_string($post['answer'] ?? null) ? $post['answer'] : '')) {
        $notice = 'The sum is not right. Please try again.';
    }
    if ($errors && $notice === '') { $notice = 'Please check the marked fields.'; }
    if ($notice !== '' || empty($payload['phone'])) {
        mycrms_form_headers(422);
        mycrms_form_render($id, $form, $embed, $post, $errors, $notice ?: 'Enter your phone number.');
        return;
    }
    if ($form['campaign'] !== '') { $payload['campaign'] = $form['campaign']; }
    $opts = ['via'=>'Website form: ' . $form['name']];
    if (isset(mycrms_sources()[$form['source']])) { $opts['source_stamp'] = $form['source']; }
    if ($form['campaign'] !== '') { $opts['campaign'] = $form['campaign']; }
    if ($form['stage'] !== '' && isset(mycrms_stages()[$form['stage']])) { $opts['stage'] = $form['stage']; }
    if ($form['pipeline_id'] !== '' && isset(mycrms_pipeline_options()[$form['pipeline_id']])) { $opts['pipeline_id'] = $form['pipeline_id']; }
    if ((int) $form['assign'] !== 0) { $opts['assign'] = (int) $form['assign']; } // -1 = nobody
    [$result, $detail] = mycrms_intake_process('website', $payload, false, $opts);
    mycrms_intake_record('website', $result, $detail);
    if ($result === 'invalid' || $result === 'error') {
        mycrms_form_headers($result === 'invalid' ? 422 : 500);
        mycrms_form_render($id, $form, $embed, $post, [], $result === 'invalid' ? 'Enter a valid phone number.' : 'Could not send. Please try again.');
        return;
    }
    // New and repeat numbers get exactly the same answer, so nobody can test whether a number is known.
    mycrms_form_bump($id, 'subs');
    wp_redirect(!$embed && $redirect !== '' ? $redirect : $done_url, 303);
}

add_action('init', function (): void {
    if (!isset($_GET['mycrm_form']) || is_admin()) { return; }
    mycrms_form_public();
    exit;
}, 30);

/* ---------------- Owner / Manager actions ---------------- */

function mycrms_forms_allowed(): bool {
    $level = mycrms_level();
    return ($level === 1 || $level === 2) && !mycrms_module_denied('forms');
}
function mycrms_forms_guard(string $action): void {
    mycrms_check_nonce($action);
    if (!mycrms_forms_allowed()) { wp_die('Forms are for the Owner and Manager.', '', 403); }
}

add_action('admin_post_mycrms_form_save', function (): void {
    mycrms_forms_guard('mycrms_form_save');
    $all = mycrms_forms_all();
    $id = mycrms_request_key($_POST, 'id');
    if ($id !== '' && !isset($all[$id])) { mycrms_notice_redirect('forms', 'That form no longer exists.', true); }
    $form = ($all[$id] ?? []) + mycrms_form_blank();
    $form['name'] = mb_substr(mycrms_request_text($_POST, 'name'), 0, 80) ?: 'Website enquiry';
    $form['status'] = mycrms_request_key($_POST, 'status') === 'live' ? 'live' : 'draft';
    $form['fields'] = mycrms_form_clean_fields((array) wp_unslash($_POST['fields'] ?? []));
    $form['button'] = mb_substr(mycrms_request_text($_POST, 'button'), 0, 40) ?: 'Send';
    $form['thanks'] = mb_substr(mycrms_request_textarea($_POST, 'thanks'), 0, 500) ?: mycrms_form_blank()['thanks'];
    $typed = trim((string) wp_unslash($_POST['redirect'] ?? ''));
    $form['redirect'] = mycrms_form_clean_redirect($typed);
    $form['captcha'] = !empty($_POST['captcha']);
    $source = mycrms_request_key($_POST, 'source');
    $form['source'] = isset(mycrms_sources()[$source]) ? $source : 'website';
    $form['campaign'] = mb_substr(mycrms_request_text($_POST, 'campaign'), 0, 190);
    $pid = mycrms_request_key($_POST, 'pipeline_id');
    $form['pipeline_id'] = isset(mycrms_pipeline_options()[$pid]) ? $pid : '';
    $stage = mycrms_request_key($_POST, 'stage');
    $form['stage'] = isset(mycrms_stages()[$stage]) ? $stage : '';
    if ($form['stage'] !== '') { $form['pipeline_id'] = mycrms_stage_pipeline($form['stage']); }
    $assign = (int) ($_POST['assign'] ?? 0);
    $form['assign'] = $assign === -1 || mycrms_is_assignable($assign) ? $assign : 0;
    if ($id === '') { $id = mycrms_form_new_id(); }
    $all[$id] = $form;
    mycrms_forms_store($all);
    mycrms_audit('form_saved', 'settings', 0, $form['name']);
    $bad = $typed !== '' && $form['redirect'] === '';
    mycrms_notice_redirect('forms/' . $id, $bad ? 'Saved, but the redirect link was not used. It must start with https:// or http://.' : 'Form saved.', $bad);
});

add_action('admin_post_mycrms_form_op', function (): void {
    mycrms_forms_guard('mycrms_form_op');
    $all = mycrms_forms_all();
    $id = mycrms_request_key($_POST, 'id');
    $op = mycrms_request_key($_POST, 'op');
    if (!isset($all[$id])) { mycrms_notice_redirect('forms', 'That form no longer exists.', true); }
    $name = (string) $all[$id]['name'];
    if ($op === 'duplicate') {
        $new = mycrms_form_new_id();
        $all[$new] = ['name'=>mb_substr($name . ' copy', 0, 80),'status'=>'draft'] + $all[$id];
        mycrms_forms_store($all);
        mycrms_notice_redirect('forms/' . $new, 'Form copied. The copy is a draft.');
    }
    if ($op === 'delete') {
        unset($all[$id]);
        mycrms_forms_store($all);
        $stats = mycrms_form_stats(); unset($stats[$id]);
        update_option('mycrm_form_stats', $stats, false);
        mycrms_audit('form_deleted', 'settings', 0, $name);
        mycrms_notice_redirect('forms', 'Form deleted. Its leads are kept.');
    }
    if ($op === 'live' || $op === 'draft') {
        $all[$id]['status'] = $op;
        mycrms_forms_store($all);
        mycrms_notice_redirect('forms/' . $id . '/publish', $op === 'live' ? 'The form is live.' : 'The form is now a draft. Its link is closed.');
    }
    mycrms_notice_redirect('forms', 'Unknown action.', true);
});

/** The test lead made from this screen, only while intake still recognises it as a QA lead. */
function mycrms_form_qa_lead() {
    $id = (int) get_option('mycrm_form_qa', 0);
    $lead = $id > 0 ? mycrms_get_lead($id) : null;
    return mycrms_intake_is_qa($lead) ? $lead : null;
}

add_action('admin_post_mycrms_form_qa', function (): void {
    mycrms_forms_guard('mycrms_form_qa');
    $plugin = mycrms_request_key($_POST, 'plugin');
    $args = ['plugin'=>$plugin];
    $lead = mycrms_form_qa_lead();
    if (mycrms_request_key($_POST, 'op') === 'delete') {
        if (!$lead) { delete_option('mycrm_form_qa'); mycrms_notice_redirect('forms/connect', 'No test lead to delete. Nothing was removed.', true, $args); }
        mycrms_delete_lead_record($lead, true); // a test lead does not belong in the Bin
        $list = mycrms_intake_qa_list(); unset($list[(int) $lead->id]);
        update_option('mycrm_intake_qa', $list, false);
        delete_option('mycrm_form_qa');
        mycrms_notice_redirect('forms/connect', 'Test lead deleted.', false, $args);
    }
    if ($lead) { mycrms_notice_redirect('forms/connect', 'Delete the current test lead first.', true, $args); }
    // qa: intake gives it a marked name and a fake number, and sends no alerts or automations.
    [$result, $detail, $id] = mycrms_intake_process('website',
        ['phone'=>mycrms_intake_qa_phone(),'message'=>'Made by the form connection test.'], false,
        ['qa'=>true,'via'=>'Website form connection test']);
    // Only a lead this request created is remembered.
    if ($result !== 'created' || !$id) { mycrms_notice_redirect('forms/connect', 'Test lead not made: ' . $detail, true, $args); }
    update_option('mycrm_form_qa', (int) $id, false);
    mycrms_notice_redirect('forms/connect', 'Test lead created.', false, $args);
});

/** The Lead Sources key action normally returns to Lead Sources. From the connect screen, come back here. */
add_action('admin_post_mycrms_intake_key', function (): void {
    if (mycrms_request_key($_POST, 'mycrm_return') !== 'forms') { return; }
    mycrms_check_nonce('mycrms_intake_key'); // the key itself is made, and the Owner checked, by the Lead Sources handler
    $plugin = mycrms_request_key($_POST, 'plugin');
    add_filter('wp_redirect', static fn() => mycrms_url('forms/connect', ['plugin'=>$plugin]));
}, 1);

/* ---------------- Screens: /crm/forms/ ---------------- */

function mycrms_page_forms(array $parts): void {
    if (!mycrms_forms_allowed()) { echo '<div class="card"><p>Forms are for the Owner and Manager.</p></div>'; return; }
    $a = (string) ($parts[1] ?? '');
    if ($a === 'connect') { mycrms_form_connect_screen(); return; }
    if ($a === 'new') { mycrms_form_builder('', mycrms_form_blank()); return; }
    if ($a !== '') {
        $form = mycrms_form_get(sanitize_key($a));
        if (!$form) { echo '<div class="card"><p>That form was not found.</p><a class="btn" href="' . esc_url(mycrms_url('forms')) . '">All forms</a></div>'; return; }
        if (($parts[2] ?? '') === 'publish') { mycrms_form_publish_screen(sanitize_key($a), $form); return; }
        mycrms_form_builder(sanitize_key($a), $form);
        return;
    }
    mycrms_form_list();
}

function mycrms_form_action_form(string $action, array $hidden, string $attrs = ''): string {
    $h = '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"' . $attrs . '><input type="hidden" name="action" value="' . esc_attr($action) . '">';
    foreach ($hidden as $k => $v) { $h .= '<input type="hidden" name="' . esc_attr($k) . '" value="' . esc_attr((string) $v) . '">'; }
    return $h . wp_nonce_field($action, '_wpnonce', true, false);
}

function mycrms_form_list(): void {
    echo '<div class="page-head"><div><h1>Forms</h1><p class="subtitle">Make a form for your website, or connect one you already have.</p></div>'
        . '<div class="btn-row"><a class="btn btn-ghost" href="' . esc_url(mycrms_url('forms/connect')) . '">Connect existing form</a><a class="btn" href="' . esc_url(mycrms_url('forms/new')) . '">New form</a></div></div>';
    $all = mycrms_forms_all(); $stats = mycrms_form_stats();
    if (!$all) { echo '<div class="card"><p>No forms yet. Press "New form" to make one.</p></div>'; return; }
    foreach ($all as $id => $f) {
        $s = (array) ($stats[$id] ?? []) + ['views'=>0,'subs'=>0,'last'=>''];
        $live = ($f['status'] ?? '') === 'live';
        echo '<section class="card fm-item"><h2>' . esc_html($f['name']) . ' <span class="badge ' . ($live ? 'fm-live' : '') . '">' . ($live ? 'Live' : 'Draft') . '</span></h2>'
            . '<p class="muted">' . mycrms_plural((int) $s['subs'], 'submission') . ' · Last: ' . ($s['last'] ? esc_html(mycrms_dt($s['last'])) : 'none yet');
        if ($s['views'] > 0) { echo ' · Conversion: ' . esc_html((string) min(100, round(100 * $s['subs'] / $s['views'], 1))) . '% of ' . mycrms_plural((int) $s['views'], 'view'); }
        echo '</p><div class="btn-row"><a class="btn btn-small" href="' . esc_url(mycrms_url('forms/' . $id)) . '">Edit</a>'
            . '<a class="btn btn-ghost btn-small" href="' . esc_url(mycrms_url('forms/' . $id . '/publish')) . '">Publish</a>'
            . mycrms_form_action_form('mycrms_form_op', ['id'=>$id,'op'=>'duplicate']) . '<button class="btn btn-ghost btn-small" type="submit">Duplicate</button></form>'
            . mycrms_form_action_form('mycrms_form_op', ['id'=>$id,'op'=>'delete'], mycrms_confirm_attrs('Delete form', 'Delete "' . $f['name'] . '"? Its link stops working. Leads are kept.'))
            . '<button class="btn btn-ghost btn-small" type="submit">Delete</button></form></div></section>';
    }
}

/** One field in the builder. $i is __i__ in the templates the "Add field" button copies. */
function mycrms_form_row($i, array $f): string {
    $n = 'fields[' . $i . ']'; $type = $f['type']; $types = mycrms_form_field_types();
    $h = '<li class="fm-field" draggable="true" data-type="' . esc_attr($type) . '"><input type="hidden" name="' . $n . '[type]" value="' . esc_attr($type) . '">'
        . '<div class="fm-head"><strong>' . esc_html($types[$type]) . '</strong><span class="fm-move">'
        . '<button type="button" class="icon-btn" data-fm="up" aria-label="Move up">↑</button><button type="button" class="icon-btn" data-fm="down" aria-label="Move down">↓</button>'
        . ($type === 'phone' ? '' : '<button type="button" class="icon-btn" data-fm="remove" aria-label="Remove field">×</button>') . '</span></div>';
    if ($type === 'utm') { return $h . '<p class="muted">Visitors do not see this. It saves utm_source, utm_medium and utm_campaign from the page link.</p></li>'; }
    $h .= '<label>' . ($type === 'whatsapp' ? 'Consent text' : 'Label') . '<input name="' . $n . '[label]" maxlength="120" value="' . esc_attr($f['label']) . '"></label>';
    if (in_array($type, mycrms_form_option_types(), true)) {
        $needed = in_array($type, mycrms_form_custom_types(), true);
        $h .= '<label>Choices, one per line' . ($needed ? '' : ' (leave empty for a text box)') . '<textarea name="' . $n . '[options]" rows="3"' . ($needed ? ' required' : '') . '>' . esc_textarea($f['options']) . '</textarea></label>';
    }
    if ($type === 'phone') { $h .= '<p class="muted">Always required.</p>'; }
    elseif ($type === 'whatsapp') { $h .= '<p class="muted">Always optional. If not ticked, consent stays "unknown".</p>'; }
    else { $h .= '<label class="check"><input type="checkbox" name="' . $n . '[required]" value="1"' . checked($f['required'], true, false) . '> Required</label>'; }
    return $h . '</li>';
}

function mycrms_form_builder(string $id, array $form): void {
    echo '<div class="page-head"><div><h1>' . ($id ? 'Edit form' : 'New form') . '</h1><p class="subtitle">Add fields, choose where leads go, then publish.</p></div><div class="btn-row">'
        . '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('forms')) . '">All forms</a>'
        . ($id ? '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('forms/' . $id . '/publish')) . '">Publish</a>' : '') . '</div></div>';
    echo mycrms_form_action_form('mycrms_form_save', ['id'=>$id]);
    echo '<section class="card"><div class="form-grid"><label>Form name (visitors see it)<input name="name" maxlength="80" required value="' . esc_attr($form['name']) . '"></label><label>Status';
    mycrms_select('status', ['draft'=>'Draft (link closed)','live'=>'Live'], $form['status']);
    echo '</label></div></section>';

    echo '<section class="card"><h2>Fields</h2><p class="muted">Drag or use the arrows to reorder.</p><ol class="fm-fields" id="fm-fields">';
    foreach ($form['fields'] as $i => $f) { echo mycrms_form_row($i, $f); }
    echo '</ol><div class="fm-add"><label>Add a field<select id="fm-type" data-add="">';
    foreach (mycrms_form_field_types() as $type => $label) { echo '<option value="' . esc_attr($type) . '">' . esc_html($label) . '</option>'; }
    echo '</select></label><button type="button" class="btn btn-ghost" id="fm-add">+ Add field</button></div>';
    foreach (mycrms_form_field_types() as $type => $label) {
        echo '<template data-fm-template="' . esc_attr($type) . '">' . mycrms_form_row('__i__', mycrms_form_clean_field(['type'=>$type])) . '</template>';
    }
    echo '</section>';

    echo '<section class="card"><h2>After sending</h2><div class="form-grid"><label>Button text<input name="button" maxlength="40" value="' . esc_attr($form['button']) . '"></label>'
        . '<label>Redirect to this link (optional)<input type="url" name="redirect" maxlength="500" placeholder="https://" value="' . esc_attr($form['redirect']) . '"></label>'
        . '<label class="full">Thank-you message (shown when there is no redirect)<textarea name="thanks" rows="2" maxlength="500">' . esc_textarea($form['thanks']) . '</textarea></label></div>'
        . '<label class="check"><input type="checkbox" name="captcha" value="1"' . checked($form['captcha'], true, false) . '> Ask a simple sum to stop spam</label></section>';

    echo '<section class="card"><h2>Where leads go</h2><div class="form-grid"><label>Pipeline';
    mycrms_select('pipeline_id', mycrms_pipeline_options(), $form['pipeline_id'], 'Default pipeline');
    echo '</label><label>Stage<select name="stage"><option value="">First stage of the pipeline</option>';
    foreach (mycrms_pipeline_options() as $pid => $pname) {
        echo '<optgroup label="' . esc_attr($pname) . '" data-pipeline="' . esc_attr((string) $pid) . '"' . ((string) $pid === mycrms_default_pipeline_id() ? ' data-default' : '') . '>';
        foreach (mycrms_pipeline_stages((string) $pid) as $key => $label) { echo '<option value="' . esc_attr((string) $key) . '"' . selected($form['stage'], (string) $key, false) . '>' . esc_html($label) . '</option>'; }
        echo '</optgroup>';
    }
    echo '</select></label><label>Source';
    mycrms_select('source', mycrms_sources(), $form['source']);
    echo '</label><label>Campaign (optional)<input name="campaign" maxlength="190" value="' . esc_attr($form['campaign']) . '"></label><label>Assign to';
    $people = [-1=>'Nobody (leave unassigned)'];
    foreach (mycrms_assignable_users() as $u) { $people[(int) $u->ID] = $u->display_name; }
    mycrms_select('assign', $people, $form['assign'] ? (string) $form['assign'] : '', 'Take turns (normal)');
    echo '</label></div><p class="muted">The Stage list shows the stages of the chosen pipeline.</p></section>'
        . '<div class="btn-row fm-save"><button class="btn" type="submit">Save form</button></div></form>';
    echo '<script defer src="' . esc_url(MYCRMS_URL . 'assets/js/forms.js?ver=' . MYCRMS_VERSION . '.' . (int) @filemtime(MYCRMS_PATH . 'assets/js/forms.js')) . '"></script>';
}

/** The code that shows a form on any website. */
function mycrms_form_script_code(string $id): string {
    return '<script async src="' . esc_url(MYCRMS_URL . 'assets/js/form-embed.js') . '" data-form="' . esc_attr(esc_url_raw(mycrms_form_public_url($id))) . '"></script>';
}
/** A read-only box with a Copy button. */
function mycrms_form_copy_box(string $id, string $label, string $value, int $rows = 0): void {
    echo '<label>' . esc_html($label) . ($rows
        ? '<textarea class="fm-code" id="' . esc_attr($id) . '" rows="' . $rows . '" readonly spellcheck="false">' . esc_textarea($value) . '</textarea>'
        : '<input id="' . esc_attr($id) . '" type="text" readonly value="' . esc_attr($value) . '">')
        . '</label><p><button class="btn btn-ghost btn-small" type="button" data-copy-target="' . esc_attr($id) . '">Copy</button></p>';
}

function mycrms_form_publish_screen(string $id, array $form): void {
    $live = $form['status'] === 'live';
    echo '<div class="page-head"><div><h1>Publish: ' . esc_html($form['name']) . '</h1><p class="subtitle">' . ($live ? 'Live. Anyone with the link can send it.' : 'Draft. The link and codes below do not work yet.') . '</p></div>'
        . '<div class="btn-row"><a class="btn btn-ghost" href="' . esc_url(mycrms_url('forms')) . '">All forms</a><a class="btn btn-ghost" href="' . esc_url(mycrms_url('forms/' . $id)) . '">Edit</a></div></div>';
    echo mycrms_form_action_form('mycrms_form_op', ['id'=>$id,'op'=>$live ? 'draft' : 'live']) . '<p><button class="btn' . ($live ? ' btn-ghost' : '') . '" type="submit">' . ($live ? 'Set to draft' : 'Make it live') . '</button></p></form>';
    $url = mycrms_form_public_url($id);
    echo '<section class="card"><h2>Link</h2>';
    mycrms_form_copy_box('fm-url', 'Share this link', $url);
    if ($live) { echo '<p><a class="btn btn-ghost btn-small" href="' . esc_url($url) . '" target="_blank" rel="noopener">Open the form</a></p>'; }
    echo '</section><section class="card"><h2>Put it on a website</h2>';
    mycrms_form_copy_box('fm-js', 'Script (best: fits the height, keeps UTM tags, can redirect)',
        mycrms_form_script_code($id), 4);
    mycrms_form_copy_box('fm-iframe', 'Iframe (if the site does not allow scripts)',
        '<iframe src="' . esc_attr(esc_url_raw(mycrms_form_public_url($id, ['embed'=>1]))) . '" title="' . esc_attr($form['name']) . '" style="width:100%;height:700px;border:0" loading="lazy"></iframe>', 4);
    echo '<p class="muted">With the iframe, set the height yourself, and visitors press "Continue" to reach the redirect link.</p></section>';
    $qr = function_exists('mycrms_qr_svg') ? mycrms_qr_svg($url, 'QR code for the form') : '';
    if ($qr !== '') { echo '<section class="card"><h2>QR code</h2><figure class="qr-box">' . $qr . '<figcaption class="muted">Scan to open the form.</figcaption></figure></section>'; }
    $host = (string) wp_parse_url($url, PHP_URL_HOST);
    if (preg_match('/(\.local|\.test|^localhost|^127\.|^192\.168\.|^10\.)/', $host)) {
        echo '<p class="muted">This CRM is on a local address. People outside your network cannot open these links until the site is online.</p>';
    }
}

/* ---------------- Connect an existing form ---------------- */

/** Server-side code per builder. The URL holds the key, so it stays in wp-config.php or on the server. */
function mycrms_form_snippet(string $plugin): string {
    $send = "    wp_remote_post(MYCRM_FORM_URL, ['timeout' => 5, 'body' => ";
    if ($plugin === 'elementor') {
        return "add_action('elementor_pro/forms/new_record', function (\$record, \$handler) {\n"
            . "    if (\$record->get_form_settings('form_name') !== 'My form') { return; } // your form's name\n"
            . "    \$data = [];\n    foreach (\$record->get('fields') as \$id => \$field) { \$data[\$field['title'] ?: \$id] = \$field['value']; }\n"
            . $send . "\$data]);\n}, 10, 2);";
    }
    if ($plugin === 'cf7') {
        return "add_action('wpcf7_mail_sent', function (\$form) {\n"
            . "    \$s = WPCF7_Submission::get_instance();\n    if (!\$s) { return; }\n"
            . "    \$data = [];\n    foreach (\$s->get_posted_data() as \$k => \$v) {\n"
            . "        if (\$k[0] === '_') { continue; }\n"
            . "        \$data[str_replace('your-', '', \$k)] = is_array(\$v) ? implode(', ', \$v) : \$v;\n    }\n"
            . $send . "\$data]);\n});";
    }
    if ($plugin === 'wpforms') {
        return "add_action('wpforms_process_complete', function (\$fields, \$entry, \$form_data, \$entry_id) {\n"
            . "    \$data = []; // key = the field's label, for example Name, Phone, Email\n"
            . "    foreach (\$fields as \$f) { \$data[\$f['name']] = \$f['value']; }\n"
            . $send . "\$data]);\n}, 10, 4);";
    }
    return "<?php // Runs on YOUR server when your own HTML form posts to this file.\n"
        . "\$ch = curl_init('PASTE_YOUR_CRM_URL');\n"
        . "curl_setopt_array(\$ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5,\n"
        . "    CURLOPT_POSTFIELDS => http_build_query([\n"
        . "        'name'    => \$_POST['name'] ?? '',\n        'phone'   => \$_POST['phone'] ?? '',\n"
        . "        'email'   => \$_POST['email'] ?? '',\n        'message' => \$_POST['message'] ?? '',\n    ])]);\n"
        . "curl_exec(\$ch);\ncurl_close(\$ch);\necho 'Thank you.';";
}

/** plugin => [label, steps (plain text), whether a PHP snippet is offered]. */
function mycrms_form_connect_plugins(): array {
    return [
        'elementor' => ['Elementor', [
            'You need Elementor Pro. The free Elementor has no form widget with webhooks.',
            'Edit the page, click the form, open "Actions After Submit" and add "Webhook".',
            'Open the "Webhook" section, paste the CRM URL, and keep "Advanced Data" off.',
            'Give the fields clear labels: Name, Phone, Email, Message.',
            'Update the page and send your form once with a test number.',
        ], true],
        'cf7' => ['Contact Form 7', [
            'Contact Form 7 has no built-in webhook. Use an add-on such as "CF7 to Webhook", or the code below.',
            'With the add-on: edit the form, open the "Webhook" tab, turn it on and paste the CRM URL.',
            'Name the form tags name, phone, email and message, for example [tel* phone]. Default names like your-name are not read as the name.',
            'Save and send your form once with a test number.',
        ], true],
        'wpforms' => ['WPForms', [
            'WPForms webhooks need the Webhooks add-on, which needs the Elite licence. With any other plan (including free), use the code below.',
            'With the add-on: edit the form, open Settings, then Webhooks, and enable it.',
            'Request URL: the CRM URL. Method: POST. Format: JSON.',
            'In Request Body add the keys name, phone, email and message, and pick the matching field for each.',
            'Save and send your form once with a test number.',
        ], true],
        'html' => ['Custom HTML', [
            'Do not post from the browser straight to the CRM URL: visitors could read your key.',
            'Make your form post to a PHP file on your own server, and use the code below.',
            'No server? Use a CRM form from the Forms screen instead.',
        ], true],
        'other' => ['Other', [
            'Look in your form tool for "Webhook", or connect it with Zapier, Pabbly or Make.',
            'Method: POST. Format: JSON or form data. URL: the CRM URL.',
            'Send at least a phone number, with the field names below.',
        ], false],
    ];
}

function mycrms_form_connect_screen(): void {
    $plugins = mycrms_form_connect_plugins();
    $plugin = mycrms_request_key($_GET, 'plugin');
    if (!isset($plugins[$plugin])) { $plugin = 'elementor'; }
    [$label, $steps, $code] = $plugins[$plugin];
    $owner = mycrms_level() === 1;

    echo '<div class="page-head"><div><h1>Connect existing form</h1><p class="subtitle">Send enquiries from a form you already have into the CRM.</p></div>'
        . '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('forms')) . '">All forms</a></div><div class="tabs">';
    foreach ($plugins as $k => $p) { echo '<a class="' . ($k === $plugin ? 'active' : '') . '" href="' . esc_url(mycrms_url('forms/connect', ['plugin'=>$k])) . '">' . esc_html($p[0]) . '</a>'; }
    echo '</div>';

    echo '<section class="card"><h2>1. Get the CRM URL</h2>';
    $show = $owner ? get_transient('mycrms_in_show_' . get_current_user_id()) : false;
    if (is_array($show) && $show[0] === 'website') {
        delete_transient('mycrms_in_show_' . get_current_user_id());
        echo '<p><strong>Copy it now. It is shown once and works like a password.</strong></p>';
        mycrms_form_copy_box('fm-hook', 'CRM URL', add_query_arg('key', $show[1], rest_url('mycrm/v1/intake/website')));
    }
    $on = !empty(mycrms_intake_config()['keys']['website']['hash']);
    if (!$owner) {
        echo '<p class="muted">' . ($on ? 'A URL exists. Ask the Owner for it, or for a new one.' : 'Ask the Owner to create the URL.') . '</p>';
    } else {
        echo '<p class="muted">' . ($on ? 'A URL already exists and cannot be shown again. Making a new one stops the old one, also for any form that uses it now.' : 'No URL yet.') . '</p>';
        echo mycrms_form_action_form('mycrms_intake_key', ['source'=>'website','op'=>'create','mycrm_return'=>'forms','plugin'=>$plugin],
            $on ? mycrms_confirm_attrs('New URL', 'The current website URL will stop working immediately.', 'Continue') : '')
            . '<button class="btn btn-small" type="submit">' . ($on ? 'Make a new URL' : 'Create URL') . '</button></form>';
    }
    echo '</section>';

    echo '<section class="card"><h2>2. Set up ' . esc_html($label) . '</h2><ol class="fm-steps">';
    foreach ($steps as $s) { echo '<li>' . esc_html($s) . '</li>'; }
    echo '</ol>';
    if ($code) {
        echo '<details' . ($plugin === 'html' ? ' open' : '') . '><summary>Code for your developer</summary>';
        if ($plugin !== 'html') {
            echo '<p class="muted">First add this line to wp-config.php of the website that has the form, with your CRM URL. Then add the code in a code snippets plugin or child theme.</p>';
            mycrms_form_copy_box('fm-const', 'wp-config.php', "define('MYCRM_FORM_URL', 'PASTE_YOUR_CRM_URL');");
        }
        mycrms_form_copy_box('fm-snippet', 'Server code', mycrms_form_snippet($plugin), 12);
        echo '</details>';
    }
    echo '</section>';

    echo '<section class="card"><h2>3. Field names</h2><p class="muted">Use one of these names. Capital letters, spaces, _ and - do not matter. Phone is needed. Other fields are saved in the lead notes.</p>';
    $aliases = mycrms_intake_aliases();
    foreach (['name'=>'Name','phone'=>'Phone','email'=>'Email','city'=>'City','budget'=>'Budget','bhk'=>'BHK','preferred_location'=>'Preferred location','message'=>'Message','campaign'=>'Campaign','whatsapp_opt_in'=>'WhatsApp consent (1 = yes)'] as $key => $title) {
        echo '<div class="list-row"><div><strong>' . esc_html($title) . '</strong><small class="fm-wrap">' . esc_html(implode(', ', $aliases[$key] ?? [$key])) . '</small></div></div>';
    }
    echo '</section>';

    $lead = mycrms_form_qa_lead();
    echo '<section class="card"><h2>4. Test</h2><p class="muted">This makes a test lead inside the CRM. It does not prove your website can reach the CRM: for that, send your own form once and check Lead Sources.</p>';
    if ($lead) {
        echo '<p><a class="btn btn-ghost btn-small" href="' . esc_url(mycrms_url('leads/' . (int) $lead->id)) . '">Open test lead #' . (int) $lead->id . '</a></p>'
            . mycrms_form_action_form('mycrms_form_qa', ['op'=>'delete','plugin'=>$plugin]) . '<button class="btn btn-small" type="submit">Delete test lead</button></form>';
    } else {
        echo mycrms_form_action_form('mycrms_form_qa', ['op'=>'create','plugin'=>$plugin]) . '<button class="btn btn-small" type="submit">Create QA test lead</button></form>';
    }
    echo '</section>';
}
