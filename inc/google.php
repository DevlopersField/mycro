<?php
/**
 * Google: one Google login with Google Sheets whose rows become leads.
 *
 * Flow: Connect -> Google sign-in (OAuth with PKCE) -> paste a sheet link -> pick the tab -> map columns.
 * The minute tick reads each sheet at its own interval. It only reads: nothing is ever written to Google.
 * Google Ads lead forms keep using their webhook URL (Lead Sources).
 *
 * The app: the Owner's own (saved in the CRM), else MYCRM_GOOGLE_CLIENT_ID and
 * MYCRM_GOOGLE_CLIENT_SECRET from wp-config.php.
 *
 * Options: mycrm_google (setup; secret and refresh tokens sealed) and mycrm_google_state (last sync, errors, log).
 */
if (!defined('ABSPATH')) { exit; }

const MYCRMS_GOOGLE_SCOPE = 'https://www.googleapis.com/auth/spreadsheets.readonly';
const MYCRMS_GOOGLE_MAX_ROWS = 10000;

/* ---------------- Pure helpers (tested offline) ---------------- */

/** [file id, tab id] from a sheet link or a bare id. ['', ''] when it is neither. */
function mycrms_google_parse_link(string $link): array {
    $link = trim($link);
    if (preg_match('~/spreadsheets/(?:u/\d+/)?d/([\w-]{20,100})~', $link, $m)) { return [$m[1], preg_match('/[#&?]gid=(\d+)/', $link, $g) ? $g[1] : '']; }
    return preg_match('/^[\w-]{20,100}$/', $link) ? [$link, ''] : ['', ''];
}

function mycrms_google_fields(): array {
    return mycrms_meta_fields() + ['campaign'=>'Campaign','ref'=>'Unique ID of the row'];
}
/** First choice for a column, from the names the webhooks accept. */
function mycrms_google_guess(string $header): string {
    $n = mycrms_intake_norm($header);
    foreach (mycrms_intake_aliases() as $field => $names) {
        if (in_array($n, $names, true) && isset(mycrms_google_fields()[$field])) { return $field; }
    }
    return in_array($n, ['leadid','leadgenid','uniqueid'], true) ? 'ref' : mycrms_meta_guess($header);
}

/** A cell as text. A phone number stored as a number must not become 9.19E+11. */
function mycrms_google_cell($v): string {
    if (is_float($v)) { return floor($v) === $v && abs($v) < 1e15 ? sprintf('%.0f', $v) : (string) $v; }
    if (is_bool($v)) { return $v ? 'yes' : 'no'; }
    return is_scalar($v) ? trim((string) $v) : '';
}

/**
 * Sheet values => ['rows'=>[id => ['data'=>[header=>text],'sig'=>fingerprint]], 'bad'=>rows without a phone, 'missing'=>mapped columns that are gone].
 * The id comes from the unique ID column, else from the phone number, so an edited, moved or sorted row keeps it.
 */
function mycrms_google_rows(string $sid, array $values, array $map): array {
    $headers = array_map('mycrms_google_cell', (array) ($values[0] ?? []));
    $out = ['rows'=>[],'bad'=>0,'missing'=>array_values(array_diff(array_keys(array_filter($map, static fn($f) => $f !== 'skip')), $headers))];
    foreach (array_slice($values, 1) as $row) {
        $data = [];
        foreach ($headers as $i => $h) { if ($h !== '' && !isset($data[$h])) { $data[$h] = mycrms_google_cell($row[$i] ?? ''); } }
        if (implode('', $data) === '') { continue; }
        $phone = ''; $ref = ''; $rest = []; $who = '';
        foreach ($data as $h => $v) {
            $to = $map[$h] ?? 'skip';
            if ($to === 'phone') { $phone = $phone !== '' ? $phone : mycrms_intake_phones($v)[0]; continue; }
            if ($to === 'ref') { $ref = $v; }
            if (in_array($to, ['name','first_name','email'], true)) { $who .= $v; }
            $rest[] = $h . '=' . $v;
        }
        if ($phone === '') { $out['bad']++; continue; }
        $id = $sid . ':' . ($ref !== '' ? 'r' . md5($ref) : 'p' . mycrms_phone_key($phone));
        if (isset($out['rows'][$id])) { continue; }
        $out['rows'][$id] = ['data'=>$data,'sig'=>$who !== '' ? md5(implode('|', $rest)) : ''];
    }
    return $out;
}

/** New ids of $rows, without rows that are a known row whose phone was edited. Returns [new ids, [old id => new id]]. Pure. */
function mycrms_google_diff(array $rows, array $known): array {
    $gone = [];
    foreach ($known as $id => $sig) { if ($sig !== '' && !isset($rows[$id])) { $gone[$sig] = $id; } }
    $new = []; $moved = [];
    foreach ($rows as $id => $row) {
        if (isset($known[$id])) { continue; }
        if ($row['sig'] !== '' && isset($gone[$row['sig']])) { $moved[$gone[$row['sig']]] = (string) $id; unset($gone[$row['sig']]); continue; }
        $new[] = (string) $id;
    }
    return [$new, $moved];
}

function mycrms_google_explain(string $error, int $http): string {
    if ($error === 'invalid_grant') { return 'This Google login has ended or its access was removed. Press Reconnect.'; }
    if (in_array($error, ['invalid_client','unauthorized_client'], true)) { return 'Google refused the app. Check the Client ID and Client Secret.'; }
    if ($http === 401) { return 'Google did not accept the login. Press Reconnect.'; }
    if ($http === 403) { return 'This Google account may not open the sheet, or the Google Sheets API is off in your Google Cloud project.'; }
    if ($http === 404) { return 'The sheet was not found. It may be deleted, or not shared with this Google account.'; }
    if ($http === 429 || $http >= 500) { return 'Google is busy. The CRM tries again by itself.'; }
    return $error !== '' ? 'Google said: ' . $error : 'Unexpected reply from Google.';
}

/* ---------------- Storage ---------------- */

function mycrms_google_config(): array {
    $c = get_option('mycrm_google', []);
    return (is_array($c) ? $c : []) + ['client_id'=>'','secret'=>'','accounts'=>[],'sheets'=>[]];
}
function mycrms_google_change(callable $change): void {
    mycrms_connect_lock('google_cfg', 5, static function () use ($change) {
        wp_cache_delete('mycrm_google', 'options');
        update_option('mycrm_google', $change(mycrms_google_config()), false);
        return true;
    });
}
function mycrms_google_app(): array {
    $cfg = mycrms_google_config();
    if ($cfg['client_id'] !== '' && $cfg['secret'] !== '') {
        return ['id'=>(string) $cfg['client_id'],'secret'=>mycrms_meta_open((string) $cfg['secret'], mycrms_meta_key()),'own'=>true];
    }
    $const = static fn(string $n): string => defined($n) ? (string) constant($n) : '';
    return ['id'=>$const('MYCRM_GOOGLE_CLIENT_ID'),'secret'=>$const('MYCRM_GOOGLE_CLIENT_SECRET'),'own'=>false];
}
function mycrms_google_has_app(): bool { $a = mycrms_google_app(); return $a['id'] !== '' && $a['secret'] !== ''; }
function mycrms_google_redirect_url(): string { return admin_url('admin-post.php?action=mycrms_google_oauth'); }

function mycrms_google_state(): array {
    wp_cache_delete('mycrm_google_state', 'options');
    $s = get_option('mycrm_google_state', []);
    return (is_array($s) ? $s : []) + ['sheets'=>[],'errors'=>[],'log'=>[]];
}
function mycrms_google_state_update(callable $change): void {
    mycrms_connect_lock('google_state', 5, static function () use ($change) { update_option('mycrm_google_state', $change(mycrms_google_state()), false); return true; });
}
/** Never pass tokens or cell values here. */
function mycrms_google_log(string $text): void {
    mycrms_google_state_update(static function (array $s) use ($text): array {
        array_unshift($s['log'], ['at'=>mycrms_now(),'text'=>mb_substr(sanitize_text_field($text), 0, 300)]);
        $s['log'] = array_slice($s['log'], 0, 30);
        return $s;
    });
}
/** '' clears it. Owners are told once, when a login breaks. */
function mycrms_google_account_error(string $sub, string $error): void {
    $was = (string) (mycrms_google_state()['errors'][$sub] ?? '');
    if ($was === $error) { return; }
    mycrms_google_state_update(static function (array $s) use ($sub, $error): array { if ($error === '') { unset($s['errors'][$sub]); } else { $s['errors'][$sub] = $error; } return $s; });
    if ($error === '') { return; }
    $name = (string) (mycrms_google_config()['accounts'][$sub]['email'] ?? 'Google login');
    mycrms_google_log($name . ': ' . $error);
    if ($was === '') { mycrms_meta_notify_owners('Google connection needs attention', $name . ': ' . $error . ' Open Integrations, then Google.'); }
}

/* ---------------- Google API ---------------- */

/** Decoded JSON, or WP_Error: code = Google's short error, data = HTTP status. */
function mycrms_google_call(string $method, string $url, array $body = [], string $token = '') {
    $args = ['method'=>$method,'timeout'=>20,'redirection'=>0,'limit_response_size'=>12 * MB_IN_BYTES,'headers'=>$token !== '' ? ['Authorization'=>'Bearer ' . $token] : []];
    if ($body) { $args['body'] = $body; }
    $res = wp_remote_request($url, $args);
    if (is_wp_error($res)) { return new WP_Error('network', 'Could not reach Google. The CRM tries again by itself.', 0); }
    $http = (int) wp_remote_retrieve_response_code($res);
    $json = json_decode((string) wp_remote_retrieve_body($res), true);
    if ($http >= 400 || !is_array($json)) {
        $error = is_array($json['error'] ?? null) ? (string) ($json['error']['message'] ?? '') : (string) ($json['error'] ?? '');
        return new WP_Error(is_array($json['error'] ?? null) ? 'api' : ($error ?: 'api'), mycrms_google_explain(sanitize_text_field($error), $http), $http);
    }
    return $json;
}
/** A working access token of one login, or WP_Error. It lives an hour, so it is kept sealed for 50 minutes. */
function mycrms_google_token(string $sub) {
    $key = 'mycrms_goog_' . md5($sub);
    $token = mycrms_meta_open((string) get_transient($key), mycrms_meta_key());
    if ($token !== '') { return $token; }
    $refresh = mycrms_meta_open((string) (mycrms_google_config()['accounts'][$sub]['refresh'] ?? ''), mycrms_meta_key());
    if ($refresh === '') { $msg = 'The saved login cannot be read. Press Reconnect.'; mycrms_google_account_error($sub, $msg); return new WP_Error('invalid_grant', $msg, 401); }
    $app = mycrms_google_app();
    $res = mycrms_google_call('POST', 'https://oauth2.googleapis.com/token', ['client_id'=>$app['id'],'client_secret'=>$app['secret'],'refresh_token'=>$refresh,'grant_type'=>'refresh_token']);
    if (is_wp_error($res)) {
        if (in_array($res->get_error_code(), ['invalid_grant','invalid_client','unauthorized_client'], true)) { mycrms_google_account_error($sub, $res->get_error_message()); }
        return $res;
    }
    $token = (string) ($res['access_token'] ?? '');
    set_transient($key, mycrms_meta_seal($token, mycrms_meta_key()), 50 * MINUTE_IN_SECONDS);
    mycrms_google_account_error($sub, '');
    return $token;
}
function mycrms_google_get(string $sub, string $path) {
    $token = mycrms_google_token($sub);
    if (is_wp_error($token)) { return $token; }
    $res = mycrms_google_call('GET', 'https://sheets.googleapis.com/v4/spreadsheets/' . $path, [], $token);
    if (is_wp_error($res) && (int) $res->get_error_data() === 401) { delete_transient('mycrms_goog_' . md5($sub)); } // next try fetches a new one
    return $res;
}
/** ['title'=>file name, 'tabs'=>[tab id => name]] or WP_Error. */
function mycrms_google_file(string $sub, string $file) {
    $res = mycrms_google_get($sub, rawurlencode($file) . '?fields=' . rawurlencode('properties.title,sheets.properties(sheetId,title,sheetType)'));
    if (is_wp_error($res)) { return $res; }
    $tabs = [];
    foreach ((array) ($res['sheets'] ?? []) as $t) {
        if (($t['properties']['sheetType'] ?? 'GRID') === 'GRID') { $tabs[(string) $t['properties']['sheetId']] = (string) $t['properties']['title']; }
    }
    return ['title'=>sanitize_text_field((string) ($res['properties']['title'] ?? 'Sheet')),'tabs'=>$tabs];
}
function mycrms_google_values(string $sub, string $file, string $tab, int $rows) {
    $range = "'" . str_replace("'", "''", $tab) . "'!A1:AZ" . $rows;
    $res = mycrms_google_get($sub, rawurlencode($file) . '/values/' . rawurlencode($range) . '?valueRenderOption=UNFORMATTED_VALUE&dateTimeRenderOption=FORMATTED_STRING');
    return is_wp_error($res) ? $res : (array) ($res['values'] ?? []);
}

/* ---------------- Sync ---------------- */

/** Reads one sheet and adds its new rows. Returns [message, is error, leads added]. */
function mycrms_google_sync(string $sid): array {
    $r = mycrms_connect_lock('sheet_' . $sid, 0, static fn() => mycrms_google_sync_run($sid));
    return $r ?? ['This sheet is being read right now.', false, 0];
}
function mycrms_google_sync_run(string $sid): array {
    global $wpdb;
    $sheet = mycrms_google_config()['sheets'][$sid] ?? null;
    if (!$sheet) { return ['Unknown sheet.', true, 0]; }
    $old = (array) (mycrms_google_state()['sheets'][$sid] ?? []);
    $save = static function (array $new) use ($sid): void {
        mycrms_google_state_update(static function (array $s) use ($sid, $new): array { $s['sheets'][$sid] = ['at'=>time()] + $new + ($s['sheets'][$sid] ?? []); return $s; });
    };
    $fail = static function (string $msg) use ($save, $sheet, $old): array {
        $save(['error'=>$msg]);
        if (($old['error'] ?? '') !== $msg) { mycrms_google_log($sheet['title'] . ': ' . $msg); }
        return [$msg, true, 0];
    };
    $values = mycrms_google_values($sheet['account'], $sheet['file'], $sheet['tab'], MYCRMS_GOOGLE_MAX_ROWS + 1);
    if (is_wp_error($values) && (int) $values->get_error_data() === 400) { // the tab was renamed: find it by its id
        $file = mycrms_google_file($sheet['account'], $sheet['file']);
        if (is_wp_error($file)) { return $fail($file->get_error_message()); }
        $tab = $file['tabs'][$sheet['gid']] ?? '';
        if ($tab === '') { return $fail('The tab "' . $sheet['tab'] . '" was deleted from the sheet.'); }
        mycrms_google_change(static function (array $c) use ($sid, $tab): array { if (isset($c['sheets'][$sid])) { $c['sheets'][$sid]['tab'] = $tab; } return $c; });
        $values = mycrms_google_values($sheet['account'], $sheet['file'], $tab, MYCRMS_GOOGLE_MAX_ROWS + 1);
    }
    if (is_wp_error($values)) { return $fail($values->get_error_message()); }
    $hash = md5((string) wp_json_encode($values) . wp_json_encode($sheet['map']));
    if (($old['hash'] ?? '') === $hash) { $save(['error'=>'','ok'=>time()]); return ['Up to date. No new rows.', false, 0]; }

    $read = mycrms_google_rows($sid, $values, $sheet['map']);
    $phone = (string) array_search('phone', $sheet['map'], true);
    if (in_array($phone, $read['missing'], true)) { return $fail('The column "' . $phone . '" is not in the first row any more. Open Settings of this sheet and map the columns again.'); }
    $known = [];
    foreach ((array) $wpdb->get_results($wpdb->prepare('SELECT ext_id, sig FROM ' . mycrms_ext_table() . " WHERE source='google_sheets' AND parent=%s", $sid)) as $k) { $known[(string) $k->ext_id] = (string) $k->sig; }

    if (empty($sheet['started']) && $sheet['first'] === 'new') { // "only new rows": remember today's rows without making leads
        foreach ($read['rows'] as $id => $row) { mycrms_ext_add('google_sheets', (string) $id, 0, $sid, '', $row['sig']); $known[$id] = $row['sig']; }
    }
    [$new, $moved] = mycrms_google_diff($read['rows'], $known);
    foreach ($moved as $from => $to) {
        $wpdb->update(mycrms_ext_table(), ['ext_id'=>$to], ['source'=>'google_sheets','ext_id'=>$from]);
        $lead_id = (int) $wpdb->get_var($wpdb->prepare('SELECT lead_id FROM ' . mycrms_ext_table() . " WHERE source='google_sheets' AND ext_id=%s", $to));
        if ($lead_id && mycrms_get_lead($lead_id)) { mycrms_log_activity($lead_id, 'note', 'Phone number changed in the Google Sheet', 'The number in the CRM was not changed. Check which one is right.'); }
    }
    foreach ($read['rows'] as $id => $row) { // keep fingerprints current, so a later phone edit is still recognised
        if (isset($known[$id]) && $known[$id] !== $row['sig']) { $wpdb->update(mycrms_ext_table(), ['sig'=>$row['sig']], ['source'=>'google_sheets','ext_id'=>(string) $id]); }
    }
    $history = empty($sheet['started']); $added = 0; $stop = time() + 20; $left = count($new); $labels = array_combine(array_keys($sheet['map']), array_keys($sheet['map']));
    $opts = ['via'=>'Google Sheet: ' . $sheet['title'] . ' / ' . $sheet['tab'],'source_stamp'=>'google_sheets','assign'=>(int) $sheet['assign']]
        + ($sheet['stage'] !== '' ? ['stage'=>$sheet['stage']] : []) + ($history ? ['history'=>mycrms_now()] : []);
    foreach (array_slice($new, 0, 200) as $id) {
        if (time() >= $stop) { break; }
        $cells = [];
        foreach ($read['rows'][$id]['data'] as $h => $v) { $cells[] = ['name'=>$h,'values'=>[$v]]; }
        $map = array_map(static fn($f) => $f === 'ref' ? 'skip' : $f, $sheet['map']);
        $map += array_fill_keys(array_keys($read['rows'][$id]['data']), 'skip'); // a column added later is not imported until it is mapped
        [$result, $detail, $lead_id] = mycrms_intake_process('google_sheets', mycrms_meta_payload(['field_data'=>$cells], $map, $labels), false, $opts);
        if ($result === 'error') { return $fail($detail); }
        mycrms_ext_add('google_sheets', $id, $lead_id, $sid, '', $read['rows'][$id]['sig']);
        if ($result === 'created') { $added++; }
        $left--;
    }
    if ($left <= 0 && $history) {
        mycrms_google_change(static function (array $c) use ($sid): array { if (isset($c['sheets'][$sid])) { $c['sheets'][$sid]['started'] = 1; } return $c; });
    }
    $over = count($values) > MYCRMS_GOOGLE_MAX_ROWS;
    $save(['error'=>$over ? 'The sheet has more than ' . MYCRMS_GOOGLE_MAX_ROWS . ' rows. Rows below that are not read. Move old rows to another tab.' : '',
        'ok'=>time(),'rows'=>count($read['rows']) + $read['bad'],'bad'=>$read['bad'],'left'=>max(0, $left),'hash'=>$left > 0 ? '' : $hash]);
    return [mycrms_plural($added, 'new lead') . ' added.' . ($left > 0 ? ' ' . $left . ' more rows follow by themselves.' : ''), false, $added];
}

/** Every minute, but a sheet is read only when its own interval is over. */
add_action('mycrms_automation_tick', function (): void {
    mycrms_google_single();
    $cfg = mycrms_google_config();
    if (!$cfg['sheets']) { return; }
    $state = mycrms_google_state(); $stop = time() + 25;
    foreach ($cfg['sheets'] as $sid => $sheet) {
        $s = $state['sheets'][$sid] ?? [];
        // A broken login is tried once an hour; Reconnect starts it at once.
        $every = isset($state['errors'][$sheet['account']]) ? HOUR_IN_SECONDS : (!empty($s['left']) ? 0 : max(5, (int) $sheet['every']) * MINUTE_IN_SECONDS);
        if (!empty($sheet['paused']) || time() - (int) ($s['at'] ?? 0) < $every) { continue; }
        mycrms_google_sync((string) $sid);
        if (time() >= $stop) { return; }
    }
});

/** Deletes one login and its sheets, and tells Google to end it. Leads stay. */
function mycrms_google_drop_account(string $sub): void {
    $token = mycrms_meta_open((string) (mycrms_google_config()['accounts'][$sub]['refresh'] ?? ''), mycrms_meta_key());
    if ($token !== '') { wp_remote_post('https://oauth2.googleapis.com/revoke', ['timeout'=>8,'body'=>['token'=>$token]]); }
    delete_transient('mycrms_goog_' . md5($sub));
    mycrms_google_account_error($sub, '');
    mycrms_google_change(static function (array $c) use ($sub): array {
        unset($c['accounts'][$sub]);
        $c['sheets'] = array_filter($c['sheets'], static fn($s) => (string) $s['account'] !== $sub);
        return $c;
    });
}
/** Versions before 1.36 allowed several logins. One stays. */
function mycrms_google_single(): void {
    $cfg = mycrms_google_config();
    if (count($cfg['accounts']) < 2) { return; }
    $used = [];
    foreach (array_keys($cfg['accounts']) as $sub) { $used[$sub] = count(array_filter($cfg['sheets'], static fn($s) => (string) $s['account'] === (string) $sub)); }
    foreach (mycrms_connect_extra($used, mycrms_google_state()['errors']) as $sub) {
        $name = (string) $cfg['accounts'][$sub]['email'];
        mycrms_google_drop_account($sub);
        mycrms_google_log($name . ' was disconnected: the CRM now uses one Google login.');
        mycrms_meta_notify_owners('One Google login is used now', $name . ' was disconnected. Its leads stay. Open Integrations, then Google, to check your sheets.');
    }
}

/* ---------------- Owner actions ---------------- */

function mycrms_google_back(string $msg, bool $err = false, string $sub = '', array $args = []): void { mycrms_notice_redirect('integrations' . ($sub !== '' ? '/google' . $sub : ''), $msg, $err, $sub !== '' ? $args : ['panel'=>'google']); }

/** Google sends the Owner back here. */
add_action('admin_post_mycrms_google_oauth', function (): void {
    if (mycrms_level() !== 1) { wp_die('Integrations are for the Owner only.', '', 403); }
    $login = mycrms_connect_take('google');
    $end = static function (string $msg, bool $err = true): void { mycrms_google_back($msg, $err); };
    if (!$login) { $end('The login link expired. Press Connect again.'); }
    $code = mycrms_request_text($_GET, 'code');
    if ($code === '') { $end('Google login was cancelled. Nothing was changed.'); }
    $app = mycrms_google_app();
    $res = mycrms_google_call('POST', 'https://oauth2.googleapis.com/token', ['client_id'=>$app['id'],'client_secret'=>$app['secret'],'code'=>$code,
        'code_verifier'=>$login['verifier'],'redirect_uri'=>mycrms_google_redirect_url(),'grant_type'=>'authorization_code']);
    if (is_wp_error($res)) { $end($res->get_error_message()); }
    if (!in_array(MYCRMS_GOOGLE_SCOPE, explode(' ', (string) ($res['scope'] ?? '')), true)) { $end('Google Sheets access was not ticked. Press Connect again and tick "See all your Google Sheets spreadsheets".'); }
    // The ID token comes straight from Google over TLS, so its payload can be read without checking the signature.
    $me = (array) json_decode((string) base64_decode(strtr((string) (explode('.', (string) ($res['id_token'] ?? ''))[1] ?? ''), '-_', '+/')), true);
    $sub = preg_replace('/\D/', '', (string) ($me['sub'] ?? ''));
    foreach (mycrms_google_config()['accounts'] as $id => $old) {
        if ((string) $id === $sub || $sub === '') { continue; }
        wp_remote_post('https://oauth2.googleapis.com/revoke', ['timeout'=>8,'body'=>['token'=>(string) ($res['access_token'] ?? '')]]);
        $end('The CRM is connected as ' . $old['email'] . '. Log in with that account, or press Disconnect first. Nothing was changed.');
    }
    $refresh = mycrms_meta_seal((string) ($res['refresh_token'] ?? ''), mycrms_meta_key());
    if ($sub === '' || $refresh === '') { $end('Google did not give lasting access. Press Connect again.'); }
    $acc = ['email'=>sanitize_email((string) ($me['email'] ?? '')) ?: 'Google login','name'=>sanitize_text_field((string) ($me['name'] ?? '')),'refresh'=>$refresh,'at'=>time()];
    mycrms_google_change(static function (array $c) use ($sub, $acc): array { $c['accounts'][$sub] = $acc; return $c; });
    delete_transient('mycrms_goog_' . md5($sub));
    mycrms_google_account_error($sub, '');
    mycrms_audit('google_login', 'settings', 0, $acc['email']);
    $end('Connected as ' . $acc['email'] . '. Now add a sheet.', false);
});

add_action('admin_post_mycrms_google', function (): void {
    mycrms_intake_guard('mycrms_google');
    $op = mycrms_request_key($_POST, 'op');
    $cfg = mycrms_google_config();
    $sub = preg_replace('/\D/', '', mycrms_request_text($_POST, 'account'));
    $sid = mycrms_request_key($_POST, 'sheet');

    if ($op === 'app') {
        $id = trim(mycrms_request_text($_POST, 'client_id')); $secret = trim(mycrms_request_text($_POST, 'client_secret'));
        if (!preg_match('/^[\w.-]+\.apps\.googleusercontent\.com$/', $id)) { mycrms_google_back('The Client ID ends with .apps.googleusercontent.com.', true); }
        if ($secret === '' && $cfg['secret'] === '') { mycrms_google_back('Paste the Client Secret.', true); }
        $sealed = $secret !== '' ? mycrms_meta_seal($secret, mycrms_meta_key()) : $cfg['secret'];
        if ($sealed === '') { mycrms_google_back('This server could not encrypt the secret, so nothing was saved.', true); }
        mycrms_google_change(static fn(array $c): array => ['client_id'=>$id,'secret'=>$sealed] + $c);
        mycrms_audit('google_app_saved', 'settings');
        if (empty($_POST['go'])) { mycrms_google_back('App saved.'); }
        $op = 'connect'; // "Save and connect"
    }

    if ($op === 'connect') {
        if (!mycrms_google_has_app()) { mycrms_google_back('Save the Client ID and Client Secret first.', true); }
        [$state, $challenge] = mycrms_connect_begin('google');
        $args = ['client_id'=>mycrms_google_app()['id'],'redirect_uri'=>mycrms_google_redirect_url(),'response_type'=>'code','state'=>$state,
            'scope'=>'openid email profile ' . MYCRMS_GOOGLE_SCOPE,'access_type'=>'offline','prompt'=>'consent select_account',
            'code_challenge'=>$challenge,'code_challenge_method'=>'S256'];
        $hint = (string) ($cfg['accounts'][$sub]['email'] ?? '');
        if ($hint !== '') { $args['login_hint'] = $hint; $args['prompt'] = 'consent'; }
        wp_redirect('https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($args, '', '&', PHP_QUERY_RFC3986));
        exit;
    }

    if ($op === 'sheet') {
        $old = $cfg['sheets'][$sid] ?? null;
        $file = $old['file'] ?? mycrms_google_parse_link(mycrms_request_text($_POST, 'file'))[0];
        $gid = $old['gid'] ?? preg_replace('/\D/', '', mycrms_request_text($_POST, 'gid'));
        $sub = $old['account'] ?? $sub;
        if (!isset($cfg['accounts'][$sub]) || $file === '' || $gid === '') { mycrms_google_back('Choose the sheet again.', true); }
        $info = mycrms_google_file($sub, $file);
        if (is_wp_error($info)) { mycrms_google_back($info->get_error_message(), true); }
        if (!isset($info['tabs'][$gid])) { mycrms_google_back('That tab is not in the sheet any more.', true); }
        $head = mycrms_google_values($sub, $file, $info['tabs'][$gid], 1);
        if (is_wp_error($head)) { mycrms_google_back($head->get_error_message(), true); }
        $posted = array_values((array) wp_unslash($_POST['map'] ?? [])); $map = [];
        foreach (array_map('mycrms_google_cell', (array) ($head[0] ?? [])) as $i => $h) {
            if ($h === '' || isset($map[$h])) { continue; }
            $to = is_scalar($posted[$i] ?? null) ? (string) $posted[$i] : '';
            $map[$h] = isset(mycrms_google_fields()[$to]) ? $to : mycrms_google_guess($h);
        }
        $id = substr(md5($file . ':' . $gid), 0, 12);
        if (!in_array('phone', $map, true)) { mycrms_google_back('Send one column to Phone. A lead needs a phone number.', true, $old ? '/sheet/' . $id : '/add', $old ? [] : ['account'=>$sub,'link'=>$file,'gid'=>$gid]); }
        if (!$old && isset($cfg['sheets'][$id])) { mycrms_google_back('This tab is already connected.', true); }
        $every = (int) mycrms_request_text($_POST, 'every');
        $row = ['account'=>$sub,'file'=>$file,'gid'=>$gid,'title'=>$info['title'],'tab'=>$info['tabs'][$gid],'map'=>$map,'every'=>in_array($every, [5,15,60], true) ? $every : 15,
            'paused'=>(int) ($old['paused'] ?? 0),'first'=>$old['first'] ?? (mycrms_request_key($_POST, 'first') === 'all' ? 'all' : 'new'),'started'=>(int) ($old['started'] ?? 0)] + mycrms_connect_routing_posted();
        mycrms_google_change(static function (array $c) use ($id, $row): array { $c['sheets'][$id] = $row; return $c; });
        mycrms_audit('google_sheet_saved', 'settings', 0, $row['title'] . ' / ' . $row['tab']);
        [$msg, $err] = $row['paused'] ? ['It is paused.', false] : mycrms_google_sync($id);
        mycrms_google_back('Sheet saved. ' . $msg, $err);
    }

    if (in_array($op, ['pause','resume','sync','sheet_off'], true)) {
        if (!isset($cfg['sheets'][$sid])) { mycrms_google_back('Unknown sheet.', true); }
        if ($op === 'sync') { [$msg, $err] = mycrms_google_sync($sid); mycrms_google_back($msg, $err); }
        mycrms_google_change(static function (array $c) use ($op, $sid): array {
            if ($op === 'sheet_off') { unset($c['sheets'][$sid]); } else { $c['sheets'][$sid]['paused'] = $op === 'pause' ? 1 : 0; }
            return $c;
        });
        if ($op === 'sheet_off') { mycrms_google_state_update(static function (array $s) use ($sid): array { unset($s['sheets'][$sid]); return $s; }); mycrms_audit('google_sheet_removed', 'settings', 0, $cfg['sheets'][$sid]['title']); }
        mycrms_google_back(['pause'=>'Sheet paused.','resume'=>'Sheet is on again. Rows added meanwhile will come in.','sheet_off'=>'Sheet disconnected. Its leads stay in the CRM.'][$op]);
    }

    if ($op === 'disconnect' || $op === 'forget') {
        if ($op === 'disconnect' && !isset($cfg['accounts'][$sub])) { mycrms_google_back('Unknown login.', true); }
        foreach ($op === 'forget' ? array_keys($cfg['accounts']) : [$sub] as $s) { mycrms_google_drop_account((string) $s); }
        if ($op === 'forget') { mycrms_google_change(static fn(array $c): array => []); }
        mycrms_audit($op === 'forget' ? 'google_app_removed' : 'google_disconnected', 'settings');
        mycrms_google_back($op === 'forget' ? 'Google app and login removed. Leads stay in the CRM.' : 'Disconnected and the saved login is deleted. Leads stay in the CRM.');
    }

    mycrms_google_back('Unknown action.', true);
});

/* ---------------- The Google panel in /crm/integrations/ ---------------- */

function mycrms_google_button(string $op, string $label, string $class = 'btn', array $hidden = [], string $attrs = ''): void {
    mycrms_intake_form_open('mycrms_google', 'int-inline', ($op === 'connect' ? ' data-connect data-no-loading' : '') . $attrs);
    foreach (['op'=>$op] + $hidden as $k => $v) { echo '<input type="hidden" name="' . esc_attr($k) . '" value="' . esc_attr((string) $v) . '">'; }
    echo '<button class="' . esc_attr($class) . '" type="submit">' . esc_html($label) . '</button></form>';
}

/** Same shape as mycrms_source_health(). */
function mycrms_google_health(): array {
    $cfg = mycrms_google_config(); $state = mycrms_google_state();
    $states = array_intersect_key($state['sheets'], $cfg['sheets']);
    $error = '';
    foreach (array_intersect_key($state['errors'], $cfg['accounts']) as $sub => $e) { $error = $cfg['accounts'][$sub]['email'] . ': ' . $e; break; }
    foreach ($states as $sid => $s) { if ($error === '' && !empty($s['error'])) { $error = $cfg['sheets'][$sid]['title'] . ': ' . $s['error']; } }
    $sync = $states ? max(array_map(static fn($s) => (int) ($s['ok'] ?? 0), $states)) : 0;
    $n = 0; foreach (mycrms_ext_counts('google_sheets') as $tabs) { $n += array_sum($tabs); }
    $ads = !empty(mycrms_intake_config()['keys']['google_ads']['hash']) ? 'Google Ads form is active' : '';
    $sheets = $cfg['sheets'] ? mycrms_integrations_names(array_column($cfg['sheets'], 'title')) : 'No sheet added yet';
    return ['status'=>$error !== '' ? 'error' : ($cfg['sheets'] ? 'connected' : 'none'),'error'=>$error,'leads'=>$n,'last_sync'=>$sync ? wp_date('d M Y, g:i a', $sync, mycrms_timezone()) : '',
        'detail'=>implode(' · ', array_filter($cfg['accounts'] ? [reset($cfg['accounts'])['email'], $sheets, $ads] : [$ads]))];
}

function mycrms_google_panel(): void {
    $cfg = mycrms_google_config(); $state = mycrms_google_state(); $counts = mycrms_ext_counts('google_sheets');
    if (mycrms_integrations_unreachable(mycrms_google_redirect_url())) { echo '<p class="int-warn" role="note"><strong>This CRM is on a local or non-https address.</strong> Google login works only on your live https website.</p>'; }
    foreach ($cfg['accounts'] as $sub => $acc) {
        $sub = (string) $sub; $error = (string) ($state['errors'][$sub] ?? '');
        $sheets = array_filter($cfg['sheets'], static fn($s) => (string) $s['account'] === $sub);
        echo '<section class="int-box int-account' . ($error !== '' ? ' int-error' : '') . '"><span class="int-logo is-round">' . mycrms_connect_logo('google') . '</span><div class="int-main"><h3>' . esc_html($acc['email']) . ' '
            . ($error !== '' ? '<span class="badge status-sold">Reconnect needed</span>' : '<span class="badge status-available">Connected</span>') . '</h3>'
            . ($error !== '' ? '<p class="int-last-error" role="alert">' . esc_html($error) . ' Rows added meanwhile come in afterwards. Nothing is lost.</p>' : '<p class="muted">' . esc_html(mycrms_plural(count($sheets), 'sheet')) . '</p>') . '</div><div class="btn-row">';
        if ($error !== '') { mycrms_google_button('connect', 'Reconnect', 'btn', ['account'=>$sub]); }
        mycrms_google_button('disconnect', 'Disconnect', 'btn btn-ghost', ['account'=>$sub], mycrms_connect_ask(
            ($sheets ? mycrms_plural(count($sheets), 'sheet') . ' will stop sending leads: ' . implode(', ', array_column($sheets, 'title')) . '. ' : '') . 'The saved login is deleted. Leads already in the CRM stay.', 'Yes, disconnect'));
        echo '</div></section><section class="int-box"><h3>Sheets</h3>';
        foreach ($sheets as $sid => $s) {
            $st = (array) ($state['sheets'][$sid] ?? []); $bad = (int) ($st['bad'] ?? 0);
            $badge = !empty($s['paused']) ? '">Paused' : (!empty($st['error']) || $error !== '' ? 'status-sold">Error' : 'status-available">On');
            echo '<div class="int-item"><span class="int-main"><strong>' . esc_html($s['title'] . ' / ' . $s['tab']) . ' <span class="badge ' . $badge . '</span></strong><small>'
                . esc_html(mycrms_plural(array_sum($counts[$sid] ?? []), 'lead') . ' · Read every ' . $s['every'] . ' minutes · Synced ' . mycrms_connect_ago((int) ($st['ok'] ?? 0))) . '</small>'
                . (!empty($st['left']) ? '<small>' . (int) $st['left'] . ' rows are still coming in.</small>' : '')
                . ($bad ? '<small>' . esc_html(mycrms_plural($bad, 'row')) . ' without a usable phone number: not imported.</small>' : '')
                . (!empty($st['error']) ? '<small class="int-last-error">' . esc_html($st['error']) . '</small>' : '') . '</span><div class="btn-row">'
                . '<a class="btn btn-ghost btn-small" href="' . esc_url(mycrms_url('integrations/google/sheet/' . $sid)) . '">Settings</a>';
            mycrms_google_button('sync', 'Sync now', 'btn btn-ghost btn-small', ['sheet'=>$sid]);
            mycrms_google_button(empty($s['paused']) ? 'pause' : 'resume', empty($s['paused']) ? 'Pause' : 'Resume', 'btn btn-ghost btn-small', ['sheet'=>$sid]);
            mycrms_google_button('sheet_off', 'Disconnect', 'btn btn-ghost btn-small', ['sheet'=>$sid], mycrms_connect_ask('New rows of ' . $s['title'] . ' stop coming in. Its ' . mycrms_plural(array_sum($counts[$sid] ?? []), 'lead') . ' stay in the CRM.', 'Yes, disconnect'));
            echo '</div></div>';
        }
        if ($error === '') {
            echo '<form method="get" action="' . esc_url(mycrms_url('integrations/google/add')) . '"><input type="hidden" name="account" value="' . esc_attr($sub) . '"><label for="google-link">Add a sheet: paste its link</label><p class="int-copy"><input id="google-link" type="url" name="link" required placeholder="https://docs.google.com/spreadsheets/d/…"><button class="btn" type="submit">Add</button></p><p class="muted">The first row must hold the column names.</p></form>';
        }
        echo '</section><details><summary>Setup and app details</summary>';
        mycrms_google_setup_block($cfg);
        echo '</details>';
    }
    if (!$cfg['accounts']) {
        echo '<section class="int-box"><h3>Google Sheets</h3><p class="muted">New rows of your sheet become leads. The CRM only reads the sheet.</p>';
        mycrms_google_setup_block($cfg);
        echo '<div class="int-sticky">';
        if (mycrms_google_has_app()) { mycrms_google_button('connect', 'Connect with Google'); }
        else { echo '<button class="btn" type="submit" form="google-app-form" name="go" value="1">Save and connect with Google</button>'; }
        echo '</div></section>';
    }
    echo '<section class="int-box"><h3>Google Ads lead form</h3><p class="muted">Needs no login. Google sends each lead to your private URL.</p>';
    mycrms_integrations_url_block('google_ads', 'google');
    echo '</section>';
    mycrms_meta_log_card($state);
}

/** The (i) side: steps only. */
function mycrms_google_info(): void {
    echo '<div class="int-cols"><section class="int-box"><h3>Google Sheets</h3><ol><li>Open <a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener">Google Cloud</a>. Make a project and turn on the <strong>Google Sheets API</strong>.</li>'
        . '<li>Set up the consent screen. Add your own email as a test user.</li><li>Create an OAuth client of type Web application. Paste the redirect URI: press Connect on this row to copy it.</li><li>Copy the Client ID and Client Secret into the CRM.</li><li>Press Connect with Google, then add your sheet.</li></ol>'
        . '<p class="int-warn"><strong>Good to know:</strong> while the project is in Testing, Google ends the login after 7 days. Press Reconnect when the CRM asks. No row is lost.</p></section>'
        . '<section class="int-box"><h3>Google Ads lead form</h3><ol><li>Press Create URL. Copy the URL and the key: they are shown once.</li><li>In Google Ads, open your lead form asset, then the webhook option.</li><li>Paste the Webhook URL and the Key.</li><li>Press "Send test data" in Google Ads.</li></ol></section></div>';
}

/** The link to copy on the left, app fields on the right. */
function mycrms_google_setup_block(array $cfg): void {
    $app = mycrms_google_app(); $secret = $app['own'] ? $app['secret'] : '';
    echo '<div class="int-cols"><section>';
    mycrms_meta_copy_row('google-redirect', 'Redirect URI', mycrms_google_redirect_url());
    echo '</section><section>';
    mycrms_intake_form_open('mycrms_google', '', ' id="google-app-form"');
    if (mycrms_google_has_app() && !$app['own']) { echo '<p>The app comes from <code>wp-config.php</code>. Fill this only to use another app.</p>'; }
    echo '<input type="hidden" name="op" value="app"><label>Client ID<input name="client_id" required autocomplete="off" value="' . esc_attr($cfg['client_id']) . '"></label>'
        . '<label>Client Secret<input type="password" name="client_secret" autocomplete="new-password" placeholder="' . esc_attr($secret !== '' ? 'Saved ' . mycrms_secret_mask($secret) . ' — leave blank to keep' : 'Paste here') . '"></label>'
        . '<button class="btn btn-ghost btn-small" type="submit">Save app</button></form>';
    if ($app['own']) { echo '<div class="btn-row">'; mycrms_google_button('forget', 'Remove app and login', 'btn btn-ghost btn-small', [], mycrms_connect_ask('The Google login and sheet connections are deleted. New rows stop coming in. Leads already in the CRM stay.', 'Yes, remove')); echo '</div>'; }
    echo '</section></div>';
}

/** Paste a link, pick the tab, map the columns: three short steps on one address. */
function mycrms_google_add_screen(): void {
    $cfg = mycrms_google_config();
    $sub = preg_replace('/\D/', '', mycrms_request_text($_GET, 'account')); $link = mycrms_request_text($_GET, 'link');
    [$file, $gid] = mycrms_google_parse_link($link);
    if (isset($_GET['gid'])) { $gid = preg_replace('/\D/', '', mycrms_request_text($_GET, 'gid')); }
    mycrms_connect_crumbs(['Google'=>'integrations/google', 'Add a sheet'=>'']);
    echo '<div class="page-head"><div><h1>Add a sheet</h1><p class="subtitle">' . esc_html((string) ($cfg['accounts'][$sub]['email'] ?? '')) . '</p></div></div>';
    if (!isset($cfg['accounts'][$sub])) { echo '<div class="card"><p>Connect a Google account first.</p><a class="btn" href="' . esc_url(mycrms_url('integrations/google')) . '">Open Google</a></div>'; return; }
    $info = $file !== '' ? mycrms_google_file($sub, $file) : null;
    $error = is_wp_error($info) ? $info->get_error_message() : ($link !== '' && $file === '' ? 'That is not a Google Sheets link.' : '');
    if ($error !== '' || !$info) {
        echo '<form class="card" method="get" action="' . esc_url(mycrms_url('integrations/google/add')) . '"><input type="hidden" name="account" value="' . esc_attr($sub) . '"><label>Link of the sheet<input type="url" name="link" required placeholder="https://docs.google.com/spreadsheets/d/…" value="' . esc_attr($link) . '"></label>'
            . ($error !== '' ? '<p class="int-last-error" role="alert">' . esc_html($error) . '</p>' : '') . '<p class="muted">Open the sheet in Google and copy the address from the browser. The first row must hold the column names.</p><button class="btn" type="submit">Next</button></form>';
        return;
    }
    if (!isset($info['tabs'][$gid]) && count($info['tabs']) === 1) { $gid = (string) array_key_first($info['tabs']); }
    if (!isset($info['tabs'][$gid])) {
        echo '<form class="card" method="get" action="' . esc_url(mycrms_url('integrations/google/add')) . '"><input type="hidden" name="account" value="' . esc_attr($sub) . '"><input type="hidden" name="link" value="' . esc_attr($file) . '"><label>Tab of "' . esc_html($info['title']) . '"';
        mycrms_select('gid', $info['tabs']);
        echo '</label><button class="btn" type="submit">Next</button></form>';
        return;
    }
    mycrms_google_map_form(['account'=>$sub,'file'=>$file,'gid'=>$gid,'title'=>$info['title'],'tab'=>$info['tabs'][$gid],'map'=>[],'every'=>15], '');
}

function mycrms_google_sheet_screen(string $sid): void {
    $sheet = mycrms_google_config()['sheets'][$sid] ?? null;
    mycrms_connect_crumbs(['Google'=>'integrations/google', $sheet ? $sheet['title'] : 'Sheet'=>'']);
    if (!$sheet) { echo '<div class="card"><p>This sheet is not connected.</p></div>'; return; }
    echo '<div class="page-head"><div><h1>' . esc_html($sheet['title']) . '</h1><p class="subtitle">Tab: ' . esc_html($sheet['tab']) . '</p></div></div>';
    mycrms_google_map_form($sheet, $sid);
}

function mycrms_google_map_form(array $sheet, string $sid): void {
    $rows = mycrms_google_values($sheet['account'], $sheet['file'], $sheet['tab'], 2);
    if (is_wp_error($rows)) { echo '<section class="card int-error"><p>' . esc_html($rows->get_error_message()) . '</p></section>'; return; }
    $headers = array_map('mycrms_google_cell', (array) ($rows[0] ?? []));
    if (!array_filter($headers, 'strlen')) { echo '<section class="card"><p>The first row of this tab is empty. Put the column names there, for example: Name, Phone, Email.</p></section>'; return; }
    mycrms_intake_form_open('mycrms_google', 'card');
    echo '<input type="hidden" name="op" value="sheet"><input type="hidden" name="sheet" value="' . esc_attr($sid) . '"><input type="hidden" name="account" value="' . esc_attr($sheet['account']) . '"><input type="hidden" name="file" value="' . esc_attr($sheet['file']) . '"><input type="hidden" name="gid" value="' . esc_attr($sheet['gid']) . '">'
        . '<h2>' . esc_html($sheet['title'] . ' / ' . $sheet['tab']) . '</h2><p class="muted">Say where each column goes. One column must go to Phone.</p><div class="form-grid">';
    foreach ($headers as $i => $h) {
        if ($h === '') { echo '<input type="hidden" name="map[' . (int) $i . ']" value="skip">'; continue; }
        $sample = mycrms_google_cell($rows[1][$i] ?? '');
        echo '<label>' . esc_html($h) . ($sample !== '' ? ' <small class="muted">e.g. ' . esc_html(mb_strimwidth($sample, 0, 30, '…')) . '</small>' : '');
        mycrms_select('map[' . (int) $i . ']', mycrms_google_fields(), (string) ($sheet['map'][$h] ?? ($sid !== '' ? 'skip' : mycrms_google_guess($h))));
        echo '</label>';
    }
    echo '</div><h2>New leads</h2><div class="form-grid">';
    mycrms_connect_routing_fields($sheet);
    echo '<label>Read the sheet every';
    mycrms_select('every', [5=>'5 minutes', 15=>'15 minutes', 60=>'60 minutes'], (string) $sheet['every']);
    echo '</label></div>';
    if ($sid === '') {
        echo '<fieldset class="int-first"><legend>Rows already in the sheet</legend><label class="check"><input type="radio" name="first" value="new" checked> Only bring in rows added from now on</label>'
            . '<label class="check"><input type="radio" name="first" value="all"> Import them too (no WhatsApp messages or automations start for them)</label></fieldset>';
    }
    echo '<button class="btn" type="submit">' . ($sid === '' ? 'Connect sheet' : 'Save') . '</button></form>';
}
