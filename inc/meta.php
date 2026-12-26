<?php
/**
 * Meta (Facebook / Instagram) Lead Ads: one Facebook login, its Pages and lead forms.
 *
 * Flow: Connect -> Facebook login -> tick Pages (their active forms are set up by themselves) -> Meta calls
 * /wp-json/mycrm/v1/meta/webhook -> the lead is fetched from Graph API -> mycrms_intake_process('meta').
 * The CRM also asks Meta for new leads every 15 minutes, because Meta does not call every app or website.
 *
 * The app: the Owner's own (saved in the CRM), else MYCRM_META_APP_ID, MYCRM_META_APP_SECRET and
 * MYCRM_META_LOGIN_CONFIG_ID from wp-config.php.
 *
 * Options: mycrm_meta (setup; secret and tokens sealed with AES-256-GCM), mycrm_meta_state (errors, log, waiting leads,
 * form lists) and mycrm_meta_imports (past-lead imports).
 */
if (!defined('ABSPATH')) { exit; }

/** Change here when Meta retires the version. */
const MYCRMS_META_VERSION = 'v27.0';

/* ---------------- Pure helpers (tested offline) ---------------- */

/** "v1:" + base64(iv 12 | tag 16 | cipher). Empty string on failure. */
function mycrms_meta_seal(string $plain, string $key): string {
    if ($plain === '') { return ''; }
    $iv = random_bytes(12); $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
    return $cipher === false ? '' : 'v1:' . base64_encode($iv . $tag . $cipher);
}

/** Empty string when the value is missing, altered or sealed with another key. */
function mycrms_meta_open(string $sealed, string $key): string {
    if (!str_starts_with($sealed, 'v1:')) { return ''; }
    $raw = base64_decode(substr($sealed, 3), true);
    if ($raw === false || strlen($raw) <= 28) { return ''; }
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $plain === false ? '' : $plain;
}

/** X-Hub-Signature-256 is "sha256=" + HMAC of the raw body with the app secret. */
function mycrms_meta_signature_ok(string $raw, string $header, string $secret): bool {
    return $secret !== '' && str_starts_with($header, 'sha256=')
        && hash_equals(hash_hmac('sha256', $raw, $secret), substr($header, 7));
}

/** CRM fields a form question can be sent to. */
function mycrms_meta_fields(): array {
    return ['name'=>'Full name','first_name'=>'First name','last_name'=>'Last name','phone'=>'Phone','email'=>'Email',
        'city'=>'City','budget'=>'Budget','bhk'=>'BHK','preferred_location'=>'Preferred location','company'=>'Company',
        'product_interest'=>'Project / property','message'=>'Message','notes'=>'Add to notes','skip'=>'Do not import'];
}

/** First choice shown for a question, from Meta's standard keys and common words. */
function mycrms_meta_guess(string $question): string {
    $n = preg_replace('/[^a-z]/', '', strtolower($question));
    $known = ['fullname'=>'name','name'=>'name','firstname'=>'first_name','lastname'=>'last_name','phonenumber'=>'phone',
        'phone'=>'phone','mobilenumber'=>'phone','mobile'=>'phone','workphonenumber'=>'phone','whatsappnumber'=>'phone','email'=>'email','workemail'=>'email','city'=>'city',
        'budget'=>'budget','yourbudget'=>'budget','bhk'=>'bhk','preferredlocation'=>'preferred_location','location'=>'preferred_location',
        'companyname'=>'company','message'=>'message'];
    return $known[$n] ?? 'notes';
}

/**
 * Graph lead object => intake payload.
 * $map: question key => CRM field. $labels: question key => question text (used in notes).
 */
function mycrms_meta_payload(array $lead, array $map, array $labels = []): array {
    $out = []; $notes = [];
    foreach ((array) ($lead['field_data'] ?? []) as $row) {
        if (!is_array($row) || !isset($row['name'])) { continue; }
        $q = (string) $row['name'];
        $value = trim(implode(', ', array_filter((array) ($row['values'] ?? []), 'is_scalar')));
        if ($value === '') { continue; }
        $field = (string) ($map[$q] ?? mycrms_meta_guess($q));
        if ($field === 'skip') { continue; }
        if ($field === 'notes') { $notes[] = ($labels[$q] ?? str_replace('_', ' ', $q)) . ': ' . $value; continue; }
        $out[$field] = isset($out[$field]) ? $out[$field] . ', ' . $value : $value;
    }
    if ($notes) { $out['message'] = implode("\n", array_merge(isset($out['message']) ? [$out['message']] : [], $notes)); }
    $campaign = (string) ($lead['campaign_name'] ?? $lead['ad_name'] ?? '');
    if ($campaign !== '') { $out['campaign'] = $campaign; }
    if (!empty($lead['id'])) { $out['external_id'] = (string) $lead['id']; }
    return $out;
}

/** The leadgen changes of one webhook body. */
function mycrms_meta_events(array $body): array {
    $out = [];
    if (($body['object'] ?? '') !== 'page') { return $out; }
    foreach ((array) ($body['entry'] ?? []) as $entry) {
        foreach ((array) ($entry['changes'] ?? []) as $change) {
            $v = (array) ($change['value'] ?? []);
            $id = preg_replace('/\D/', '', (string) ($v['leadgen_id'] ?? ''));
            if (($change['field'] ?? '') !== 'leadgen' || $id === '') { continue; }
            $out[$id] = ['page'=>preg_replace('/\D/', '', (string) ($v['page_id'] ?? $entry['id'] ?? '')),
                'form'=>preg_replace('/\D/', '', (string) ($v['form_id'] ?? ''))];
        }
    }
    return $out;
}

/** Meta error codes that only a new login (or permission) can fix. */
function mycrms_meta_is_auth_error(int $code): bool {
    return in_array($code, [10, 102, 190], true) || ($code >= 200 && $code <= 299);
}

/** What went wrong and what to do, in plain words. */
function mycrms_meta_explain(int $code, string $said): string {
    if (in_array($code, [102, 190], true)) { return 'This Facebook login has ended (password changed, or access removed). Press Reconnect.'; }
    if ($code === 10 || ($code >= 200 && $code <= 299)) { return 'A Facebook permission is missing. Press Reconnect and allow everything that is asked. ' . $said; }
    if (in_array($code, [4, 17, 32, 613], true)) { return 'Meta asked us to slow down. The CRM tries again by itself.'; }
    return $said;
}

/** Setup saved before 1.35 had one unnamed login. It becomes account "0". Pure. */
function mycrms_meta_upgrade(array $c): array {
    foreach ((array) ($c['pages'] ?? []) as $pid => $p) {
        if (!isset($p['token'])) { continue; }
        $c['pages'][$pid] = ['name'=>(string) $p['name'],'tokens'=>['0'=>$p['token']]];
        $c['accounts']['0'] = ['name'=>'Facebook login','at'=>0,'expires'=>0];
    }
    if (!empty($c['available'])) {
        $c['picks']['0'] = $c['available'];
        $c['accounts']['0'] = ['name'=>'Facebook login','at'=>0,'expires'=>0];
    }
    unset($c['available'], $c['live']);
    return $c;
}

/** First setup of a form from its questions. null when no question is a phone number. Pure. */
function mycrms_meta_auto_form(string $pid, array $form, int $now): ?array {
    $map = []; $labels = [];
    foreach ((array) ($form['questions'] ?? []) as $q) {
        $k = sanitize_text_field((string) ($q['key'] ?? ''));
        if ($k === '') { continue; }
        $type = (string) ($q['type'] ?? '');
        $guess = $type !== '' && $type !== 'CUSTOM' ? mycrms_meta_guess($type) : 'notes';
        $map[$k] = $guess !== 'notes' ? $guess : mycrms_meta_guess($k);
        $labels[$k] = sanitize_text_field((string) ($q['label'] ?? $k));
    }
    if (!in_array('phone', $map, true)) { return null; }
    return ['page'=>$pid,'name'=>sanitize_text_field((string) ($form['name'] ?? $form['id'] ?? '')),'map'=>$map,'labels'=>$labels,'stage'=>'','assign'=>0,'off'=>0,'since'=>$now];
}

/** Why Facebook gave no usable Page. $perms: permission => status. Pure. */
function mycrms_meta_no_page_reason(array $rows, array $perms, string $name): string {
    if ($perms && ($perms['pages_show_list'] ?? '') !== 'granted') { return 'Facebook did not allow the CRM to see your Pages (pages_show_list). Press Connect again and allow everything.'; }
    $names = implode(', ', array_filter(array_map(static fn($r) => (string) ($r['name'] ?? ''), $rows)));
    if ($rows) { return $name . ' has too little access to ' . ($names ?: 'the Page') . '. Ask a Page admin for full control, then press Connect again.'; }
    return $name . ' manages no Facebook Page, or no Page was ticked in the login window. Log in with the Page admin, press Connect again and tick the Page.';
}

/** Takes one login away. Returns [setup, removed pages]. Pure. */
function mycrms_meta_without_account(array $cfg, string $uid): array {
    $gone = [];
    foreach ($cfg['pages'] as $pid => $p) {
        if (!isset($p['tokens'][$uid])) { continue; }
        unset($cfg['pages'][$pid]['tokens'][$uid]);
        if (!$cfg['pages'][$pid]['tokens']) { $gone[$pid] = $p; unset($cfg['pages'][$pid]); }
    }
    unset($cfg['accounts'][$uid], $cfg['picks'][$uid]);
    return [$cfg, $gone];
}

/* ---------------- Storage ---------------- */

function mycrms_meta_key(): string { return hash_hmac('sha256', 'mycrm-meta-v1', wp_salt('auth') . wp_salt('secure_auth'), true); }

function mycrms_meta_config(): array {
    $c = get_option('mycrm_meta', []);
    return mycrms_meta_upgrade(is_array($c) ? $c : []) + ['app_id'=>'','secret'=>'','config_id'=>'','live_ok'=>0,'verify_token'=>'','hook'=>'','hook_note'=>'',
        'accounts'=>[],'picks'=>[],'pages'=>[],'forms'=>[]];
}
function mycrms_meta_save(array $cfg): void { update_option('mycrm_meta', $cfg, false); }
/** Read, change and write under a lock: a background check and the Owner may both change the setup. */
function mycrms_meta_change(callable $change): void {
    mycrms_connect_lock('meta_cfg', 5, static function () use ($change) {
        wp_cache_delete('mycrm_meta', 'options');
        mycrms_meta_save($change(mycrms_meta_config()));
        return true;
    });
}
/** The app in use: the Owner's own, else the one from wp-config.php. */
function mycrms_meta_app(): array {
    $cfg = mycrms_meta_config();
    if ($cfg['app_id'] !== '' && $cfg['secret'] !== '') {
        return ['id'=>(string) $cfg['app_id'],'secret'=>mycrms_meta_open((string) $cfg['secret'], mycrms_meta_key()),'config'=>(string) $cfg['config_id'],'own'=>true];
    }
    $const = static fn(string $n): string => defined($n) ? (string) constant($n) : '';
    return ['id'=>$const('MYCRM_META_APP_ID'),'secret'=>$const('MYCRM_META_APP_SECRET'),'config'=>$const('MYCRM_META_LOGIN_CONFIG_ID'),'own'=>false];
}
function mycrms_meta_has_app(): bool { $a = mycrms_meta_app(); return $a['id'] !== '' && $a['secret'] !== ''; }
function mycrms_meta_app_secret(): string { return mycrms_meta_app()['secret']; }
function mycrms_meta_app_token(): string { $a = mycrms_meta_app(); return $a['id'] . '|' . $a['secret']; }

function mycrms_meta_state(): array {
    wp_cache_delete('mycrm_meta_state', 'options'); // another request may have just written it
    $s = get_option('mycrm_meta_state', []);
    $s = (is_array($s) ? $s : []) + ['errors'=>[],'last_lead_at'=>'','log'=>[],'queue'=>[],'checked'=>0,'polls'=>[],'lists'=>[]];
    if (!$s['errors'] && !empty($s['error'])) { $s['errors'] = ['0'=>$s['error']]; } // saved before 1.35
    $s['error'] = (string) (reset($s['errors']) ?: '');
    return $s;
}
/** Read, change and write under a lock: several webhooks can arrive together. */
function mycrms_meta_state_update(callable $change): void {
    global $wpdb;
    $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $wpdb->prefix . 'mycrm_meta'));
    $s = $change(mycrms_meta_state());
    unset($s['error']); // worked out from "errors"
    update_option('mycrm_meta_state', $s, false);
    $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $wpdb->prefix . 'mycrm_meta'));
}
/** Never pass tokens or submitted values here. */
function mycrms_meta_log(string $text): void {
    mycrms_meta_state_update(static function (array $s) use ($text): array {
        array_unshift($s['log'], ['at'=>mycrms_now(),'text'=>mb_substr(sanitize_text_field($text), 0, 300)]);
        $s['log'] = array_slice($s['log'], 0, 30);
        return $s;
    });
}
function mycrms_meta_notify_owners(string $title, string $body): void {
    foreach (get_users(['role__in'=>['crm_owner','administrator'],'fields'=>'ID']) as $uid) {
        mycrms_notify_user((int) $uid, $title, $body);
    }
}
/** Marks one login as broken. Owners are told once, when it changes. */
function mycrms_meta_set_error(string $uid, string $error): void {
    $was = (string) (mycrms_meta_state()['errors'][$uid] ?? '');
    $error = mb_substr(sanitize_text_field($error), 0, 300);
    if ($was === $error) { return; }
    mycrms_meta_state_update(static function (array $s) use ($uid, $error): array { $s['errors'][$uid] = $error; return $s; });
    $name = (string) (mycrms_meta_config()['accounts'][$uid]['name'] ?? 'Facebook login');
    mycrms_meta_log($name . ': ' . $error);
    if ($was === '') { mycrms_meta_notify_owners('Meta lead connection needs attention', $name . ': ' . $error . ' Open Integrations, then Facebook.'); }
}
function mycrms_meta_clear_error(string $uid): void {
    if (!isset(mycrms_meta_state()['errors'][$uid])) { return; }
    mycrms_meta_state_update(static function (array $s) use ($uid): array { unset($s['errors'][$uid]); return $s; });
}

/* ---------------- Graph API ---------------- */

/** Decoded JSON, or WP_Error whose data is Meta's numeric error code. */
function mycrms_meta_graph(string $method, string $path, array $params = [], string $token = '') {
    if ($token !== '') {
        $params['access_token'] = $token;
        $secret = mycrms_meta_app_secret();
        if ($secret !== '') { $params['appsecret_proof'] = hash_hmac('sha256', $token, $secret); }
    }
    $url = 'https://graph.facebook.com/' . MYCRMS_META_VERSION . '/' . ltrim($path, '/');
    $args = ['method'=>$method,'timeout'=>12,'redirection'=>0];
    if ($method === 'POST') { $args['body'] = $params; } else { $url .= '?' . http_build_query($params, '', '&'); }
    $res = wp_remote_request($url, $args);
    if (is_wp_error($res)) { return new WP_Error('meta_network', 'Could not reach Meta. Try again.', 0); }
    $body = json_decode((string) wp_remote_retrieve_body($res), true);
    if (!is_array($body) || isset($body['error']) || wp_remote_retrieve_response_code($res) >= 400) {
        $code = (int) ($body['error']['code'] ?? 0);
        return new WP_Error('meta_api', mycrms_meta_explain($code, 'Meta said: ' . sanitize_text_field((string) ($body['error']['message'] ?? 'unexpected reply'))), $code);
    }
    return $body;
}

/** All rows of a list edge (up to 500). */
function mycrms_meta_list(string $path, array $params, string $token) {
    $rows = [];
    for ($i = 0; $i < 5; $i++) {
        $res = mycrms_meta_graph('GET', $path, $params + ['limit'=>100], $token);
        if (is_wp_error($res)) { return $res; }
        $rows = array_merge($rows, (array) ($res['data'] ?? []));
        if (empty($res['paging']['next']) || empty($res['paging']['cursors']['after'])) { break; }
        $params['after'] = (string) $res['paging']['cursors']['after'];
    }
    return $rows;
}

/**
 * Runs $call(token) for a Page. A Page can belong to several logins: when one has ended, the next is tried,
 * so one broken login never stops a Page that another login still manages.
 */
function mycrms_meta_with_page(string $pid, callable $call) {
    $errors = mycrms_meta_state()['errors'];
    $tokens = (array) (mycrms_meta_config()['pages'][$pid]['tokens'] ?? []);
    uksort($tokens, static fn($a, $b) => isset($errors[$a]) <=> isset($errors[$b])); // working logins first
    $res = new WP_Error('meta_token', 'This Page is not connected.', 0);
    foreach ($tokens as $uid => $sealed) {
        $token = mycrms_meta_open((string) $sealed, mycrms_meta_key());
        if ($token === '') { $res = new WP_Error('meta_token', 'The saved login cannot be read. Press Reconnect.', 190); }
        else { $res = $call($token); }
        if (!is_wp_error($res)) { mycrms_meta_clear_error((string) $uid); return $res; }
        if (!mycrms_meta_is_auth_error((int) $res->get_error_data())) { return $res; }
        mycrms_meta_set_error((string) $uid, $res->get_error_message());
    }
    return $res;
}

/* ---------------- Leads ---------------- */

/** Where one form's leads go. */
function mycrms_meta_opts(array $form): array {
    $page = (string) (mycrms_meta_config()['pages'][$form['page'] ?? '']['name'] ?? '');
    $opts = ['via'=>'Meta form: ' . ($page !== '' ? $page . ' / ' : '') . ($form['name'] ?? ''),'source_stamp'=>'meta','assign'=>(int) ($form['assign'] ?? 0)];
    if (!empty($form['stage'])) { $opts['stage'] = (string) $form['stage']; }
    return $opts;
}

/**
 * One fetched lead => CRM. The same Meta lead is taken once, whichever login, webhook, check or import brings it.
 * $history: a past lead. It keeps its own date and starts no alerts or automations.
 * Returns [result, detail, lead_id]; result "seen" = already taken earlier.
 */
function mycrms_meta_take(array $lead, string $fid, array $form, bool $history = false): array {
    $id = preg_replace('/\D/', '', (string) ($lead['id'] ?? ''));
    if ($id === '') { return ['invalid', 'No lead id.', 0]; }
    $out = mycrms_connect_lock('lead_' . $id, 10, static function () use ($id, $lead, $fid, $form, $history): array {
        if (mycrms_ext_seen('meta', $id)) { return ['seen', 'Already in the CRM.', 0]; }
        $payload = mycrms_meta_payload($lead, (array) ($form['map'] ?? []), (array) ($form['labels'] ?? []));
        unset($payload['external_id']); // the table above remembers it, and for longer
        $opts = mycrms_meta_opts($form) + ['campaign'=>(string) ($payload['campaign'] ?? '')];
        if ($history) {
            $at = strtotime((string) ($lead['created_time'] ?? ''));
            $opts['history'] = $at ? wp_date('Y-m-d H:i:s', min($at, time()), mycrms_timezone()) : mycrms_now();
        }
        $r = mycrms_intake_process('meta', $payload, false, $opts);
        if (in_array($r[0], ['created','duplicate','repeat_delivery'], true)) { mycrms_ext_add('meta', $id, (int) $r[2], (string) $form['page'], $fid); }
        return $r;
    });
    return $out ?? ['error', 'Busy. The CRM tries again.', 0];
}

/** Adds a form the CRM has not seen before. False when it needs the Owner (no phone question). */
function mycrms_meta_add_form(string $pid, array $info): bool {
    $fid = preg_replace('/\D/', '', (string) ($info['id'] ?? ''));
    $form = $fid !== '' ? mycrms_meta_auto_form($pid, $info, time()) : null;
    if (!$form) { return false; }
    mycrms_meta_change(static function (array $c) use ($fid, $form): array { $c['forms'] += [$fid=>$form]; return $c; });
    return true;
}

/**
 * Handles one waiting lead. Returns true when it is finished and can leave the queue;
 * false keeps it for a later retry.
 */
function mycrms_meta_process_lead(string $id, array $item): bool {
    $cfg = mycrms_meta_config(); $pid = (string) $item['page']; $fid = (string) $item['form'];
    if (!isset($cfg['pages'][$pid])) { mycrms_meta_log('Lead ' . $id . ' ignored: its Page is not connected here.'); return true; }
    if (!isset($cfg['forms'][$fid])) { // a new form: set it up by itself when it asks for a phone number
        $info = mycrms_meta_with_page($pid, static fn(string $t) => mycrms_meta_graph('GET', $fid, ['fields'=>'id,name,questions'], $t));
        if (is_wp_error($info)) { mycrms_meta_log('Lead ' . $id . ' is waiting: its form could not be read. ' . $info->get_error_message()); return false; }
        if (!mycrms_meta_add_form($pid, $info)) {
            mycrms_meta_log('Lead ' . $id . ' is waiting: form ' . $fid . ' is not set up yet.');
            if (!get_transient('mycrms_meta_form_' . $fid)) {
                set_transient('mycrms_meta_form_' . $fid, 1, DAY_IN_SECONDS);
                mycrms_meta_notify_owners('A Meta lead form is not set up', 'A lead is waiting. Open Integrations, then Facebook, open the Page and set up the form.');
            }
            return false;
        }
        $cfg = mycrms_meta_config();
    }
    $form = $cfg['forms'][$fid] ?? null;
    if (!$form) { return false; }
    if (!empty($form['off'])) { return true; } // switched off by the Owner
    $lead = mycrms_meta_with_page($pid, static function (string $t) use ($id) {
        $lead = mycrms_meta_graph('GET', $id, ['fields'=>'id,created_time,field_data,form_id,ad_name,campaign_name'], $t);
        // Ad fields need more access than the answers do.
        return is_wp_error($lead) && (int) $lead->get_error_data() === 100 ? mycrms_meta_graph('GET', $id, ['fields'=>'id,created_time,field_data,form_id'], $t) : $lead;
    });
    if (is_wp_error($lead)) { mycrms_meta_log('Lead ' . $id . ' not fetched. ' . $lead->get_error_message()); return false; }
    return mycrms_meta_finish($id, mycrms_meta_take(['id'=>$id] + $lead, $fid, $form));
}

/** Logs and alerts for one live lead. True when it is finished. */
function mycrms_meta_finish(string $id, array $r): bool {
    [$result, $detail] = $r;
    if ($result === 'seen') { return true; }
    mycrms_intake_record('meta', $result, $detail);
    if ($result === 'error') { mycrms_meta_log('Lead ' . $id . ' not saved. ' . $detail); return false; }
    if ($result === 'invalid') {
        if (!get_transient('mycrms_meta_bad_' . $id)) {
            set_transient('mycrms_meta_bad_' . $id, 1, 2 * DAY_IN_SECONDS);
            mycrms_meta_log('Lead ' . $id . ' not imported. ' . $detail);
            mycrms_meta_notify_owners('A Meta lead was not imported', 'It has no usable phone number. See it in Meta Leads Center. Lead id ' . $id . '.');
        }
        return true;
    }
    mycrms_meta_state_update(static function (array $s): array { $s['last_lead_at'] = mycrms_now(); return $s; });
    return true;
}

/** Works through waiting leads. $ids limits it to the ones just received; $all ignores the retry delay. */
function mycrms_meta_run_queue(array $ids = [], bool $all = false): void {
    $done = 0;
    foreach (mycrms_meta_state()['queue'] as $id => $item) {
        $id = (string) $id;
        if (($ids && !in_array($id, $ids, true)) || (!$ids && !$all && ($item['next'] ?? 0) > time())) { continue; }
        if (++$done > 20) { break; }
        $ok = mycrms_meta_process_lead($id, $item);
        mycrms_meta_state_update(static function (array $s) use ($id, $ok): array {
            if ($ok) { unset($s['queue'][$id]); return $s; }
            if (isset($s['queue'][$id])) {
                $tries = (int) ($s['queue'][$id]['tries'] ?? 0) + 1;
                $s['queue'][$id]['tries'] = $tries;
                $s['queue'][$id]['next'] = time() + min(6 * HOUR_IN_SECONDS, 60 * (2 ** min($tries, 9)));
            }
            return $s;
        });
    }
}

/** Forms that take leads: on, and on a connected Page. */
function mycrms_meta_active_forms(array $cfg): array {
    return array_filter($cfg['forms'], static fn($f) => empty($f['off']) && isset($cfg['pages'][$f['page']]));
}

/** Forms that start (again) take leads from now on. What came while they were off stays out: "Import Past Leads" is for that. */
function mycrms_meta_restart_forms(array $fids): void {
    if (!$fids) { return; }
    mycrms_meta_change(static function (array $c) use ($fids): array { foreach ($fids as $fid) { if (isset($c['forms'][$fid])) { $c['forms'][$fid]['since'] = time(); } } return $c; });
    mycrms_meta_state_update(static function (array $s) use ($fids): array { $s['polls'] = array_diff_key($s['polls'], array_flip($fids)); return $s; });
}

/** One page of a form's leads, newest first. $from and $to are Unix times. */
function mycrms_meta_form_leads(string $pid, string $fid, int $from, int $to, string $after, int $limit) {
    $filter = [['field'=>'time_created','operator'=>'GREATER_THAN','value'=>$from]];
    if ($to > 0) { $filter[] = ['field'=>'time_created','operator'=>'LESS_THAN','value'=>$to]; }
    $params = ['limit'=>$limit,'filtering'=>wp_json_encode($filter)] + ($after !== '' ? ['after'=>$after] : []);
    return mycrms_meta_with_page($pid, static function (string $t) use ($fid, $params) {
        $res = mycrms_meta_graph('GET', $fid . '/leads', ['fields'=>'id,created_time,field_data,ad_name,campaign_name'] + $params, $t);
        return is_wp_error($res) && (int) $res->get_error_data() === 100 ? mycrms_meta_graph('GET', $fid . '/leads', ['fields'=>'id,created_time,field_data'] + $params, $t) : $res;
    });
}

/** Asks Meta every 15 minutes for leads the webhook did not bring. A few forms at a time, so one run stays short. */
function mycrms_meta_poll(bool $now = false, string $only = ''): int {
    $cfg = mycrms_meta_config(); $new = 0; $stop = time() + 20;
    $every = 15 * MINUTE_IN_SECONDS;
    $polls = mycrms_meta_state()['polls'];
    $due = array_filter(mycrms_meta_active_forms($cfg), static fn($f, $fid) => ($only === '' || $f['page'] === $only)
        && ($now || time() - (int) ($polls[$fid]['at'] ?? $f['since'] ?? 0) >= $every), ARRAY_FILTER_USE_BOTH);
    foreach ($now ? $due : array_slice($due, 0, 5, true) as $fid => $form) {
        $fid = (string) $fid; $started = time(); $after = ''; $ok = true;
        if ($started >= $stop) { break; }
        // Ten minutes twice: Meta may list a lead a little late.
        $from = isset($polls[$fid]['ok']) ? max((int) $polls[$fid]['ok'] - 10 * MINUTE_IN_SECONDS, (int) ($form['since'] ?? 0)) : (int) ($form['since'] ?? $started - DAY_IN_SECONDS);
        do {
            $res = mycrms_meta_form_leads((string) $form['page'], $fid, $from, 0, $after, 50);
            if (is_wp_error($res)) { $ok = false; mycrms_meta_log($form['name'] . ': ' . $res->get_error_message()); break; }
            foreach ((array) ($res['data'] ?? []) as $lead) {
                $r = mycrms_meta_take((array) $lead, $fid, $form);
                if ($r[0] === 'created') { $new++; }
                if (!mycrms_meta_finish((string) ($lead['id'] ?? ''), $r)) { $ok = false; }
            }
            $after = !empty($res['paging']['next']) ? (string) ($res['paging']['cursors']['after'] ?? '') : '';
            if ($after !== '' && time() >= $stop) { $ok = false; break; } // the rest comes in the next run
        } while ($after !== '');
        mycrms_meta_state_update(static function (array $s) use ($fid, $started, $ok): array {
            $s['polls'][$fid] = ['at'=>$started,'ok'=>$ok ? $started : (int) ($s['polls'][$fid]['ok'] ?? 0)];
            if (!$s['polls'][$fid]['ok']) { unset($s['polls'][$fid]['ok']); }
            return $s;
        });
    }
    return $new;
}

/** Reads the forms of a Page again and switches on new active ones. Returns an error message or ''. */
function mycrms_meta_refresh_page(string $pid): string {
    $rows = mycrms_meta_with_page($pid, static fn(string $t) => mycrms_meta_list($pid . '/leadgen_forms', ['fields'=>'id,name,status,questions'], $t));
    if (is_wp_error($rows)) { return $rows->get_error_message(); }
    $known = mycrms_meta_config()['forms']; $forms = [];
    foreach ($rows as $f) {
        $fid = preg_replace('/\D/', '', (string) ($f['id'] ?? ''));
        $status = strtoupper((string) ($f['status'] ?? 'ACTIVE'));
        if ($fid === '' || $status === 'DELETED') { continue; }
        $forms[$fid] = ['name'=>sanitize_text_field((string) ($f['name'] ?? $fid)),'active'=>$status === 'ACTIVE'];
        if ($status === 'ACTIVE' && !isset($known[$fid])) { mycrms_meta_add_form($pid, $f); }
    }
    mycrms_meta_state_update(static function (array $s) use ($pid, $forms): array { $s['lists'][$pid] = ['at'=>time(),'forms'=>$forms]; return $s; });
    return '';
}

/** Every minute, but it does work only when something is waiting or due. */
add_action('mycrms_automation_tick', function (): void {
    mycrms_meta_single();
    $cfg = mycrms_meta_config();
    if (!$cfg['pages']) { return; }
    $state = mycrms_meta_state();
    if ($state['queue']) { mycrms_meta_run_queue(); }
    foreach (mycrms_meta_imports() as $job) { // an import goes on after its window is closed
        if ($job['status'] === 'running' && time() - (int) $job['step_at'] > 60) { mycrms_meta_import_step((string) $job['id']); break; }
    }
    if (time() - (int) $state['checked'] >= DAY_IN_SECONDS) {
        mycrms_meta_state_update(static function (array $s): array { $s['checked'] = time(); return $s; });
        mycrms_meta_check();
        foreach (array_slice(array_keys($cfg['pages']), 0, 10) as $pid) { mycrms_meta_refresh_page((string) $pid); }
        return;
    }
    mycrms_meta_poll();
});

/** Asks Meta about each Page and login. Returns the first error message or ''. */
function mycrms_meta_check(): string {
    $cfg = mycrms_meta_config(); $first = '';
    foreach ($cfg['pages'] as $pid => $page) {
        $res = mycrms_meta_with_page((string) $pid, static fn(string $t) => mycrms_meta_graph('GET', $pid . '/subscribed_apps', [], $t));
        if (!is_wp_error($res) && empty($res['data']) && $cfg['hook'] === 'ok') { // switched off on Meta's side: switch it on again
            $res = mycrms_meta_with_page((string) $pid, static fn(string $t) => mycrms_meta_graph('POST', $pid . '/subscribed_apps', ['subscribed_fields'=>'leadgen'], $t));
            mycrms_meta_log($page['name'] . (is_wp_error($res) ? ' no longer sends leads. ' . $res->get_error_message() : ' had stopped sending leads. It is on again.'));
        }
        if (is_wp_error($res) && $first === '') { $first = $page['name'] . ': ' . $res->get_error_message(); }
    }
    foreach (array_keys($cfg['accounts']) as $uid) {
        $error = mycrms_meta_check_account((string) $uid);
        if ($first === '') { $first = $error; }
        $left = mycrms_connect_days_left((int) (mycrms_meta_config()['accounts'][$uid]['expires'] ?? 0), time());
        if ($error === '' && $left !== null && in_array($left, [7, 3, 1], true)) {
            mycrms_meta_notify_owners('A Facebook login ends soon', $cfg['accounts'][$uid]['name'] . ': ' . mycrms_plural($left, 'day') . ' left. Open Integrations, then Facebook, and press Reconnect.');
        }
    }
    return $first;
}
/** Reads from Meta if this login still works and when it ends. */
function mycrms_meta_check_account(string $uid): string {
    foreach (mycrms_meta_config()['pages'] as $page) {
        if (!isset($page['tokens'][$uid])) { continue; }
        $token = mycrms_meta_open((string) $page['tokens'][$uid], mycrms_meta_key());
        if ($token === '') { mycrms_meta_set_error($uid, 'The saved login cannot be read. Press Reconnect.'); return 'The saved login cannot be read. Press Reconnect.'; }
        $res = mycrms_meta_graph('GET', 'debug_token', ['input_token'=>$token,'access_token'=>mycrms_meta_app_token()]);
        if (is_wp_error($res)) { return $res->get_error_message(); }
        $d = (array) ($res['data'] ?? []);
        if (empty($d['is_valid'])) { $msg = mycrms_meta_explain(190, ''); mycrms_meta_set_error($uid, $msg); return $msg; }
        $ends = array_filter([(int) ($d['expires_at'] ?? 0), (int) ($d['data_access_expires_at'] ?? 0)]);
        mycrms_meta_change(static function (array $c) use ($uid, $ends): array { if (isset($c['accounts'][$uid])) { $c['accounts'][$uid]['expires'] = $ends ? min($ends) : 0; } return $c; });
        mycrms_meta_clear_error($uid);
        return '';
    }
    return '';
}

/* ---------------- Past leads ---------------- */

/** id => import, newest first. */
function mycrms_meta_imports(): array {
    wp_cache_delete('mycrm_meta_imports', 'options');
    return (array) get_option('mycrm_meta_imports', []);
}
function mycrms_meta_import_save(array $job): void {
    $all = mycrms_meta_imports();
    update_option('mycrm_meta_imports', array_slice([$job['id']=>$job] + array_diff_key($all, [$job['id']=>1]), 0, 20, true), false);
}
/** Works on one page of 25 leads. The browser calls it again and again; without a browser the minute tick does. */
function mycrms_meta_import_step(string $id): ?array {
    global $wpdb;
    return mycrms_connect_lock('meta_import', 0, static function () use ($id, $wpdb): ?array {
        $job = mycrms_meta_imports()[$id] ?? null;
        if (!$job || $job['status'] !== 'running') { return $job; }
        $job['step_at'] = time();
        $fid = (string) ($job['forms'][$job['i']] ?? '');
        $form = mycrms_meta_config()['forms'][$fid] ?? null;
        if ($form && isset(mycrms_meta_config()['pages'][$form['page']])) {
            $res = mycrms_meta_form_leads((string) $form['page'], $fid, (int) $job['from'], (int) $job['to'], (string) $job['after'], 25);
            if (is_wp_error($res)) {
                $job['tries']++;
                $job['error'] = $form['name'] . ': ' . $res->get_error_message();
                if ($job['tries'] >= 3 || mycrms_meta_is_auth_error((int) $res->get_error_data())) { $job['status'] = 'stopped'; }
                mycrms_meta_import_save($job);
                return $job;
            }
            $job['tries'] = 0; $job['error'] = '';
            foreach ((array) ($res['data'] ?? []) as $lead) {
                $job['found']++;
                [$result, , $lead_id] = mycrms_meta_take((array) $lead, $fid, $form, true);
                if ($result === 'created') {
                    $job['imported']++;
                    $who = (int) $wpdb->get_var($wpdb->prepare('SELECT assigned_to FROM ' . mycrms_table('leads') . ' WHERE id=%d', $lead_id));
                    if ($who) { $job['who'][$who] = ($job['who'][$who] ?? 0) + 1; }
                } elseif (in_array($result, ['seen','duplicate','repeat_delivery'], true)) { $job['duplicates']++; }
                else { $job['failed']++; }
            }
            $job['after'] = !empty($res['paging']['next']) ? (string) ($res['paging']['cursors']['after'] ?? '') : '';
        } else { $job['after'] = ''; }
        if ($job['after'] === '') { $job['i']++; }
        if ($job['i'] >= count($job['forms'])) {
            $job['status'] = 'done';
            foreach ($job['who'] as $uid => $n) { mycrms_notify_user((int) $uid, 'Past leads added', mycrms_plural((int) $n, 'past Meta lead') . ' assigned to you. Open your leads list to see them.', 0); }
            mycrms_audit('meta_import_done', 'lead', 0, $job['imported'] . ' imported, ' . $job['duplicates'] . ' duplicates, ' . $job['failed'] . ' failed');
        }
        mycrms_meta_import_save($job);
        return $job;
    });
}

/* ---------------- Webhook ---------------- */

function mycrms_meta_webhook_url(): string { return rest_url('mycrm/v1/meta/webhook'); }
function mycrms_meta_redirect_url(): string { return admin_url('admin-post.php?action=mycrms_meta_oauth'); }

add_action('rest_api_init', function (): void {
    register_rest_route('mycrm/v1', '/meta/webhook', [
        ['methods'=>'GET','permission_callback'=>'__return_true','callback'=>function (WP_REST_Request $req) {
            // PHP turns "hub.mode" into "hub_mode".
            $saved = (string) mycrms_meta_config()['verify_token'];
            $given = $req->get_param('hub_verify_token');
            if ($saved === '' || $req->get_param('hub_mode') !== 'subscribe' || !is_string($given) || !hash_equals($saved, $given)) {
                return new WP_REST_Response(['message'=>'Verification failed.'], 403);
            }
            while (ob_get_level()) { ob_end_clean(); } // Meta needs the bare challenge, not a JSON-quoted string
            status_header(200); header('Content-Type: text/plain; charset=utf-8');
            echo preg_replace('/[^0-9A-Za-z_-]/', '', (string) $req->get_param('hub_challenge')); exit;
        }],
        ['methods'=>'POST',
            'permission_callback'=>static fn(WP_REST_Request $req) => strlen($req->get_body()) <= 262144
                && mycrms_meta_signature_ok($req->get_body(), (string) $req->get_header('X-Hub-Signature-256'), mycrms_meta_app_secret()),
            'callback'=>function (WP_REST_Request $req) {
                $events = mycrms_meta_events((array) json_decode($req->get_body(), true));
                if (!$events) { return new WP_REST_Response(['status'=>'ignored'], 200); }
                // Stored first, so a failure while fetching never loses the lead.
                $dropped = [];
                mycrms_meta_state_update(static function (array $s) use ($events, &$dropped): array {
                    foreach ($events as $id => $e) { $s['queue'][$id] = ($s['queue'][$id] ?? []) + $e + ['tries'=>0,'next'=>time() + 120]; }
                    if (count($s['queue']) > 2000) { // a stuck queue must not grow without end, but never lose leads quietly
                        $dropped = array_map('strval', array_keys(array_slice($s['queue'], 0, -2000, true)));
                        $s['queue'] = array_slice($s['queue'], -2000, null, true);
                    }
                    return $s;
                });
                if ($dropped) {
                    mycrms_meta_log('Waiting list is full. Not imported, get these from Meta Leads Center: ' . implode(', ', $dropped));
                    if (!get_transient('mycrms_meta_full')) {
                        set_transient('mycrms_meta_full', 1, HOUR_IN_SECONDS);
                        mycrms_meta_notify_owners('Meta leads are being lost', 'The waiting list is full. Open Integrations, then Facebook, fix the connection, and download older leads from Meta Leads Center.');
                    }
                }
                mycrms_meta_run_queue(array_map('strval', array_keys($events)));
                return new WP_REST_Response(['status'=>'received'], 200);
            }],
    ]);
});

/**
 * Tells Meta where to send new leads. One Meta app can call only ONE website, so an address of another website is
 * never replaced without being asked. Returns ['ok' | 'local' | 'other' | 'fail', note].
 */
function mycrms_meta_hook_setup(bool $replace = false): array {
    if (mycrms_integrations_unreachable(mycrms_meta_webhook_url())) { return ['local', 'Meta cannot reach this address (' . (string) wp_parse_url(home_url(), PHP_URL_HOST) . '). It needs a public https domain.']; }
    $app = mycrms_meta_app(); $token = mycrms_meta_app_token();
    $now = mycrms_meta_graph('GET', $app['id'] . '/subscriptions', ['access_token'=>$token]);
    foreach (is_wp_error($now) ? [] : (array) ($now['data'] ?? []) as $sub) {
        $url = (string) ($sub['callback_url'] ?? '');
        if (($sub['object'] ?? '') === 'page' && $url !== '' && $url !== mycrms_meta_webhook_url() && !$replace) {
            return ['other', 'This Meta app already sends leads to ' . (string) wp_parse_url($url, PHP_URL_HOST) . '. One app can serve one website.'];
        }
    }
    $res = mycrms_meta_graph('POST', $app['id'] . '/subscriptions', ['object'=>'page','fields'=>'leadgen','include_values'=>'true',
        'callback_url'=>mycrms_meta_webhook_url(),'verify_token'=>mycrms_meta_config()['verify_token'],'access_token'=>$token]);
    return is_wp_error($res) ? ['fail', $res->get_error_message()] : ['ok', ''];
}
/** Sets up the webhook and switches every connected Page on. Returns problems as text. */
function mycrms_meta_hook_apply(bool $replace = false): string {
    mycrms_meta_change(static function (array $c): array { $c['verify_token'] = $c['verify_token'] ?: wp_generate_password(32, false); return $c; });
    [$hook, $note] = mycrms_meta_hook_setup($replace); $failed = [];
    if ($hook === 'ok') { // with another website's app a Page is never switched on: its leads would go there
        foreach (mycrms_meta_config()['pages'] as $pid => $page) {
            $res = mycrms_meta_with_page((string) $pid, static fn(string $t) => mycrms_meta_graph('POST', $pid . '/subscribed_apps', ['subscribed_fields'=>'leadgen'], $t));
            if (is_wp_error($res)) { $failed[] = $page['name'] . ': ' . $res->get_error_message(); }
        }
        if ($failed) { $hook = 'fail'; $note = implode('; ', $failed); }
    }
    mycrms_meta_change(static function (array $c) use ($hook, $note): array { $c['hook'] = $hook; $c['hook_note'] = mb_substr($note, 0, 300); return $c; });
    return $hook === 'ok' ? '' : $note;
}
/** Switches Pages off at Meta, with the setup they had before they were removed. */
function mycrms_meta_unsubscribe(array $pages): void {
    foreach ($pages as $pid => $page) {
        $token = mycrms_meta_open((string) reset($page['tokens']), mycrms_meta_key());
        if ($token !== '') { mycrms_meta_graph('DELETE', $pid . '/subscribed_apps', [], $token); }
    }
}

/** Deletes one login. Its Pages stop, its leads stay. */
function mycrms_meta_drop_account(string $uid): void {
    mycrms_meta_unsubscribe(mycrms_meta_without_account(mycrms_meta_config(), $uid)[1]);
    mycrms_meta_change(static fn(array $c): array => mycrms_meta_without_account($c, $uid)[0]);
    mycrms_meta_clear_error($uid);
}
/** Versions before 1.36 allowed several logins. One stays. */
function mycrms_meta_single(): void {
    $cfg = mycrms_meta_config();
    if (count($cfg['accounts']) < 2) { return; }
    $used = [];
    foreach (array_keys($cfg['accounts']) as $uid) { $used[$uid] = count(array_filter($cfg['pages'], static fn($p) => isset($p['tokens'][$uid]))); }
    foreach (mycrms_connect_extra($used, mycrms_meta_state()['errors']) as $uid) {
        $name = (string) $cfg['accounts'][$uid]['name'];
        mycrms_meta_drop_account($uid);
        mycrms_meta_log($name . ' was disconnected: the CRM now uses one Facebook login.');
        mycrms_meta_notify_owners('One Facebook login is used now', $name . ' was disconnected. Its leads stay. Open Integrations, then Facebook, to check your Pages.');
    }
}

/* ---------------- Owner actions ---------------- */

/** Back to the Facebook panel. $sub: '' | /page/<id> | /import (parts of the panel) | /form/<ids> (its own page). */
function mycrms_meta_back(string $msg, bool $err = false, string $sub = ''): void {
    if (str_starts_with($sub, '/form/')) { mycrms_notice_redirect('integrations/meta' . $sub, $msg, $err); }
    $open = $sub === '/import' ? 'import' : (str_starts_with($sub, '/page/') ? 'p' . substr($sub, 6) : '');
    mycrms_notice_redirect('integrations', $msg, $err, ['panel'=>'meta'] + ($open !== '' ? ['open'=>$open] : []));
}

/** Facebook Login sends the Owner back here. */
add_action('admin_post_mycrms_meta_oauth', function (): void {
    if (mycrms_level() !== 1) { wp_die('Integrations are for the Owner only.', '', 403); }
    $login = mycrms_connect_take('meta');
    $end = static function (string $msg, bool $err = true): void { mycrms_meta_back($msg, $err); };
    if (!$login) { $end('The login link expired. Press Connect again.'); }
    $code = mycrms_request_text($_GET, 'code');
    if ($code === '') { $end('Facebook login was cancelled. Nothing was changed.'); }
    $app = mycrms_meta_app();
    $client = ['client_id'=>$app['id'],'client_secret'=>$app['secret']];
    $short = mycrms_meta_graph('GET', 'oauth/access_token', $client + ['redirect_uri'=>mycrms_meta_redirect_url(),'code'=>$code]);
    if (is_wp_error($short)) { $end($short->get_error_message()); }
    // Page tokens taken from a long-lived user token do not expire on a date. The user token is not kept.
    $long = mycrms_meta_graph('GET', 'oauth/access_token', $client + ['grant_type'=>'fb_exchange_token','fb_exchange_token'=>(string) ($short['access_token'] ?? '')]);
    if (is_wp_error($long)) { $end($long->get_error_message()); }
    $user = (string) ($long['access_token'] ?? '');
    $me = mycrms_meta_graph('GET', 'me', ['fields'=>'id,name'], $user);
    if (is_wp_error($me)) { $end($me->get_error_message()); }
    $uid = preg_replace('/\D/', '', (string) ($me['id'] ?? ''));
    if ($uid === '') { $end('Facebook did not say who logged in. Try again.'); }
    $name = sanitize_text_field((string) ($me['name'] ?? 'Facebook login'));
    foreach (mycrms_meta_config()['accounts'] as $id => $acc) { // '0' is a login saved before 1.35: the new one takes its place
        if (!in_array((string) $id, ['0', $uid], true)) { $end('The CRM is connected as ' . $acc['name'] . ', but you logged in as ' . $name . '. Log in as ' . $acc['name'] . ', or press Disconnect first. Nothing was changed.'); }
    }
    $rows = mycrms_meta_list('me/accounts', ['fields'=>'id,name,access_token'], $user);
    if (is_wp_error($rows)) { $end($rows->get_error_message()); }
    $asked = mycrms_meta_graph('GET', 'me/permissions', [], $user);
    $perms = is_wp_error($asked) ? [] : array_column((array) ($asked['data'] ?? []), 'status', 'permission');
    $picks = [];
    foreach ($rows as $row) {
        $id = preg_replace('/\D/', '', (string) ($row['id'] ?? ''));
        if ($id === '' || empty($row['access_token'])) { continue; }
        $picks[$id] = ['name'=>sanitize_text_field((string) ($row['name'] ?? $id)),'token'=>mycrms_meta_seal((string) $row['access_token'], mycrms_meta_key())];
    }
    if (!$picks) { $end(mycrms_meta_no_page_reason($rows, $perms, $name)); }
    $gone = [];
    mycrms_meta_change(static function (array $c) use ($uid, $name, $picks, &$gone): array {
        foreach ($picks as $pid => $p) {
            if (!isset($c['pages'][$pid])) { continue; }
            $c['pages'][$pid]['name'] = $p['name'];
            if (isset($c['pages'][$pid]['tokens'][$uid]) || isset($c['pages'][$pid]['tokens']['0'])) { // reconnect: fresh token
                unset($c['pages'][$pid]['tokens']['0']);
                $c['pages'][$pid]['tokens'][$uid] = $p['token'];
            }
        }
        $c['accounts'][$uid] = ['name'=>$name,'at'=>time(),'expires'=>0];
        $c['picks'][$uid] = $picks;
        [$c, $gone] = mycrms_meta_without_account($c, '0');
        return $c;
    });
    mycrms_meta_unsubscribe($gone);
    mycrms_meta_clear_error($uid); mycrms_meta_clear_error('0');
    mycrms_audit('meta_login', 'settings', 0, count($picks) . ' page(s)');
    $no = array_keys($perms, 'declined', true);
    if ($no) { $end('Connected, but these permissions were not allowed: ' . implode(', ', $no) . '. Leads may not arrive. Press Reconnect to allow them.'); }
    $end('Connected as ' . $name . '. Tick your Pages and press Save.', false);
});

add_action('admin_post_mycrms_meta', function (): void {
    mycrms_intake_guard('mycrms_meta');
    $op = mycrms_request_key($_POST, 'op');
    $cfg = mycrms_meta_config();
    $digits = static fn(string $k): string => preg_replace('/\D/', '', mycrms_request_text($_POST, $k));
    $pid = $digits('page_id'); $fid = $digits('form_id'); $uid = $digits('account');

    if ($op === 'app') {
        $app_id = $digits('app_id');
        $secret = trim(mycrms_request_text($_POST, 'app_secret'));
        if (strlen($app_id) < 5) { mycrms_meta_back('The App ID is a long number.', true); }
        if ($secret !== '' && !preg_match('/^[A-Za-z0-9]{16,128}$/', $secret)) { mycrms_meta_back('The App Secret has letters and numbers only.', true); }
        if ($secret === '' && $cfg['secret'] === '') { mycrms_meta_back('Paste the App Secret.', true); }
        $sealed = $secret !== '' ? mycrms_meta_seal($secret, mycrms_meta_key()) : $cfg['secret'];
        if ($sealed === '') { mycrms_meta_back('This server could not encrypt the secret, so nothing was saved.', true); }
        $config_id = $digits('config_id');
        mycrms_meta_change(static function (array $c) use ($app_id, $sealed, $config_id): array {
            if ($c['app_id'] !== $app_id) { $c['live_ok'] = 0; } // another app: the Owner has to say again that it is Live
            return ['app_id'=>$app_id,'secret'=>$sealed,'config_id'=>$config_id,'verify_token'=>$c['verify_token'] ?: wp_generate_password(32, false)] + $c;
        });
        mycrms_audit('meta_app_saved', 'settings');
        if (empty($_POST['go'])) { mycrms_meta_back('App saved.'); }
        $op = 'connect'; // "Save and connect"
    }

    if ($op === 'live') {
        $on = !empty($_POST['live_ok']) ? 1 : 0;
        mycrms_meta_change(static function (array $c) use ($on): array { $c['live_ok'] = $on; return $c; });
        mycrms_audit($on ? 'meta_live_on' : 'meta_live_off', 'settings');
        mycrms_meta_back($on ? 'Saved: your app is Live.' : 'Saved: your app is not Live.');
    }

    if ($op === 'connect') {
        if (!mycrms_meta_has_app()) { mycrms_meta_back('Save the App ID and App Secret first.', true); }
        $app = mycrms_meta_app();
        [$state] = mycrms_connect_begin('meta');
        $args = ['client_id'=>$app['id'],'redirect_uri'=>mycrms_meta_redirect_url(),'state'=>$state,'response_type'=>'code'];
        // Facebook Login for Business takes a configuration ID instead of a permission list.
        if ($app['config'] !== '') { $args['config_id'] = $app['config']; }
        else { $args['scope'] = 'pages_show_list,pages_read_engagement,pages_manage_metadata,pages_manage_ads,leads_retrieval,ads_management'; $args['auth_type'] = 'rerequest'; }
        wp_redirect('https://www.facebook.com/' . MYCRMS_META_VERSION . '/dialog/oauth?' . http_build_query($args, '', '&'));
        exit;
    }

    if ($op === 'pages') {
        $all = (array) ($cfg['picks'][$uid] ?? []);
        $picked = array_intersect_key($all, array_flip(array_map('strval', array_filter((array) ($_POST['pages'] ?? []), 'is_scalar'))));
        if (!$all) { mycrms_meta_back('Press Connect again to choose Pages.', true); }
        if (!$picked) { mycrms_meta_back('Tick at least one Page. To stop completely, use Disconnect.', true); }
        $gone = [];
        mycrms_meta_change(static function (array $c) use ($uid, $picked, &$gone): array {
            foreach ($c['pages'] as $p => $page) { // Pages of this login that are not ticked any more
                if (!isset($page['tokens'][$uid]) || isset($picked[$p])) { continue; }
                unset($c['pages'][$p]['tokens'][$uid]);
                if (!$c['pages'][$p]['tokens']) { $gone[$p] = $page; unset($c['pages'][$p]); }
            }
            foreach ($picked as $p => $page) {
                $c['pages'][$p] = ['name'=>$page['name'],'tokens'=>[$uid=>$page['token']] + (array) ($c['pages'][$p]['tokens'] ?? [])];
            }
            unset($c['picks'][$uid]); // tokens of Pages that were not picked are not kept
            return $c;
        });
        mycrms_meta_unsubscribe($gone);
        $back = array_diff_key($picked, $cfg['pages']); // Pages that were not connected until now
        mycrms_meta_restart_forms(array_keys(array_filter($cfg['forms'], static fn($f) => isset($back[$f['page']]))));
        $problem = mycrms_meta_hook_apply();
        foreach (array_keys($picked) as $p) {
            $error = mycrms_meta_refresh_page((string) $p);
            if ($error !== '') { mycrms_meta_log($picked[$p]['name'] . ': ' . $error); }
        }
        mycrms_meta_check_account($uid);
        mycrms_audit('meta_pages_connected', 'settings', 0, implode(', ', array_column($picked, 'name')));
        mycrms_meta_run_queue([], true);
        $cfg = mycrms_meta_config();
        $on = count(array_filter(mycrms_meta_active_forms($cfg), static fn($f) => isset($picked[$f['page']])));
        mycrms_meta_back(mycrms_plural(count($picked), 'Page') . ' connected, ' . mycrms_plural($on, 'form') . ' on. New leads come in ' . ($problem === '' ? 'by themselves.' : 'every 15 minutes.'));
    }

    if ($op === 'form') {
        if ($fid === '' || !isset($cfg['pages'][$pid])) { mycrms_meta_back('Unknown form.', true); }
        $info = mycrms_meta_with_page($pid, static fn(string $t) => mycrms_meta_graph('GET', $fid, ['fields'=>'id,name,questions'], $t));
        if (is_wp_error($info)) { mycrms_meta_back($info->get_error_message(), true); }
        $posted = (array) wp_unslash($_POST['map'] ?? []);
        $map = []; $labels = [];
        foreach ((array) ($info['questions'] ?? []) as $q) {
            $k = sanitize_text_field((string) ($q['key'] ?? ''));
            if ($k === '') { continue; }
            $to = is_scalar($posted[$k] ?? null) ? (string) $posted[$k] : '';
            $map[$k] = isset(mycrms_meta_fields()[$to]) ? $to : mycrms_meta_guess($k);
            $labels[$k] = sanitize_text_field((string) ($q['label'] ?? $k));
        }
        if (!in_array('phone', $map, true)) { mycrms_meta_back('Send one question to Phone. A lead needs a phone number.', true, '/form/' . $pid . '-' . $fid); }
        $form = ['page'=>$pid,'name'=>sanitize_text_field((string) ($info['name'] ?? $fid)),'map'=>$map,'labels'=>$labels,'off'=>0,
            'since'=>(int) ($cfg['forms'][$fid]['since'] ?? time())] + mycrms_connect_routing_posted();
        mycrms_meta_change(static function (array $c) use ($fid, $form): array { $c['forms'][$fid] = $form; return $c; });
        if (!empty($cfg['forms'][$fid]['off'])) { mycrms_meta_restart_forms([$fid]); }
        mycrms_audit('meta_form_saved', 'settings', 0, $form['name']);
        mycrms_meta_run_queue([], true);
        mycrms_meta_back('Form saved. New leads from it come into the CRM.', false, '/page/' . $pid);
    }

    if ($op === 'form_on' || $op === 'form_off') {
        if (!isset($cfg['forms'][$fid])) { mycrms_meta_back('Set up the form first.', true); }
        mycrms_meta_change(static function (array $c) use ($fid, $op): array { $c['forms'][$fid]['off'] = $op === 'form_off' ? 1 : 0; return $c; });
        if ($op === 'form_on' && !empty($cfg['forms'][$fid]['off'])) { mycrms_meta_restart_forms([$fid]); }
        mycrms_meta_back($op === 'form_off' ? 'Form is off. Its new leads are not imported.' : 'Form is on from now. For leads that came while it was off, use Import Past Leads.', false, '/page/' . $cfg['forms'][$fid]['page']);
    }

    if ($op === 'test') {
        $form = $cfg['forms'][$fid] ?? null;
        if (!$form) { mycrms_meta_back('Set up the form first.', true); }
        $sample = ['id'=>'','field_data'=>[]];
        foreach ($form['map'] as $q => $to) {
            $value = ['phone'=>'+91 90000 00000','email'=>'test@example.com','name'=>'Test Lead','first_name'=>'Test','last_name'=>'Lead'][$to] ?? 'Sample';
            $sample['field_data'][] = ['name'=>(string) $q,'values'=>[$value]];
        }
        [$result, $detail] = mycrms_intake_process('meta', mycrms_meta_payload($sample, $form['map'], $form['labels']), true, mycrms_meta_opts($form));
        mycrms_meta_back('Test inside the CRM: ' . $detail, $result !== 'test', '/page/' . $form['page']);
    }

    if ($op === 'sync') {
        if (!isset($cfg['pages'][$pid])) { mycrms_meta_back('Unknown Page.', true); }
        $error = mycrms_meta_refresh_page($pid);
        if ($error !== '') { mycrms_meta_back($error, true, '/page/' . $pid); }
        $new = mycrms_meta_poll(true, $pid);
        mycrms_meta_back($new ? mycrms_plural($new, 'new lead') . ' added.' : 'Up to date. No new leads.', false, '/page/' . $pid);
    }

    if ($op === 'hook') {
        $problem = mycrms_meta_hook_apply(!empty($_POST['replace']));
        mycrms_meta_back($problem === '' ? 'Instant leads are on.' : $problem, $problem !== '');
    }

    if ($op === 'check') {
        $error = mycrms_meta_check();
        if ($error === '') { mycrms_meta_run_queue([], true); }
        mycrms_meta_back($error === '' ? 'Meta connection is working.' : $error, $error !== '');
    }

    if ($op === 'import') {
        foreach (mycrms_meta_imports() as $job) { if ($job['status'] === 'running') { mycrms_meta_back('An import is already running. Wait until it is done.', true, '/import'); } }
        $day = static function (string $k, string $time): int {
            $d = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', mycrms_request_text($_POST, $k) . ' ' . $time, mycrms_timezone());
            return $d ? $d->getTimestamp() : 0;
        };
        $from = $day('from', '00:00:00'); $to = $day('to', '23:59:59');
        if (!$from || !$to || $from >= $to) { mycrms_meta_back('Choose a first and a last day.', true, '/import'); }
        $what = mycrms_request_text($_POST, 'what'); // '' = all, "p<page>" or "f<form>"
        $forms = array_filter($cfg['forms'], static fn($f) => isset($cfg['pages'][$f['page']]));
        if (str_starts_with($what, 'p')) { $forms = array_filter($forms, static fn($f) => $f['page'] === substr($what, 1)); }
        elseif (str_starts_with($what, 'f')) { $forms = array_intersect_key($forms, [substr($what, 1)=>1]); }
        else { $forms = array_filter($forms, static fn($f) => empty($f['off'])); }
        if (!$forms) { mycrms_meta_back('There is no form that is set up. Open a Page and set up a form first.', true, '/import'); }
        $first = reset($forms);
        $label = $what === '' ? 'All Pages' : (str_starts_with($what, 'p') ? $cfg['pages'][$first['page']]['name'] : $first['name']);
        mycrms_meta_import_save(['id'=>bin2hex(random_bytes(6)),'at'=>mycrms_now(),'by'=>get_current_user_id(),'from'=>$from - 1,'to'=>$to + 1,'label'=>$label,
            'forms'=>array_map('strval', array_keys($forms)),'i'=>0,'after'=>'','found'=>0,'imported'=>0,'duplicates'=>0,'failed'=>0,'tries'=>0,'who'=>[],'status'=>'running','error'=>'','step_at'=>0]);
        mycrms_audit('meta_import_started', 'lead', 0, $label);
        mycrms_meta_back('Import started.', false, '/import');
    }

    if ($op === 'import_stop') {
        $job = mycrms_meta_imports()[mycrms_request_key($_POST, 'job')] ?? null;
        if ($job && $job['status'] === 'running') { $job['status'] = 'stopped'; $job['error'] = 'Stopped by you. Leads already imported stay.'; mycrms_meta_import_save($job); }
        mycrms_meta_back('Import stopped.', false, '/import');
    }

    if ($op === 'page_off') {
        if (!isset($cfg['pages'][$pid])) { mycrms_meta_back('Unknown Page.', true); }
        mycrms_meta_unsubscribe([$pid=>$cfg['pages'][$pid]]);
        mycrms_meta_change(static function (array $c) use ($pid): array { unset($c['pages'][$pid]); return $c; });
        mycrms_audit('meta_page_disconnected', 'settings', 0, $cfg['pages'][$pid]['name']);
        mycrms_meta_back($cfg['pages'][$pid]['name'] . ' is disconnected. Its leads stay in the CRM.');
    }

    if ($op === 'disconnect') {
        if (!isset($cfg['accounts'][$uid])) { mycrms_meta_back('Unknown login.', true); }
        mycrms_meta_drop_account($uid);
        mycrms_audit('meta_disconnected', 'settings', 0, $cfg['accounts'][$uid]['name']);
        mycrms_meta_back($cfg['accounts'][$uid]['name'] . ' is disconnected and its saved login is deleted. Leads stay in the CRM.');
    }

    if ($op === 'forget') {
        mycrms_meta_unsubscribe($cfg['pages']);
        mycrms_meta_save([]);
        mycrms_meta_state_update(static function (array $s): array { $s['queue'] = []; $s['errors'] = []; $s['lists'] = []; $s['polls'] = []; return $s; });
        mycrms_audit('meta_app_removed', 'settings');
        mycrms_meta_back('Meta app details and all logins removed. Leads stay in the CRM.');
    }

    mycrms_meta_back('Unknown action.', true);
});

/** Calls from assets/js/integrations.js. */
foreach (['import'=>static function (): array {
    $job = mycrms_meta_import_step(mycrms_request_key($_POST, 'job'));
    if (!$job) { return ['wait'=>1]; } // the minute tick is working on it
    return array_intersect_key($job, array_flip(['status','found','imported','duplicates','failed','error'])) + ['percent'=>(int) round(100 * $job['i'] / max(1, count($job['forms'])))];
}, 'refresh'=>static function (): array {
    $pid = preg_replace('/\D/', '', mycrms_request_text($_POST, 'page_id'));
    return ['error'=>isset(mycrms_meta_config()['pages'][$pid]) ? mycrms_meta_refresh_page($pid) : ''];
}] as $what => $do) {
    add_action('wp_ajax_mycrms_meta_' . $what, static function () use ($do): void {
        if (!check_ajax_referer('mycrms_meta', '_wpnonce', false) || !mycrms_can_use() || mycrms_level() !== 1) { wp_send_json_error(['message'=>'Not allowed.'], 403); }
        wp_send_json_success($do());
    });
}

/* ---------------- The Facebook panel in /crm/integrations/ ---------------- */

/** One-button form posting to the Meta handler. */
function mycrms_meta_button(string $op, string $label, string $class = 'btn', array $hidden = [], string $attrs = ''): void {
    mycrms_intake_form_open('mycrms_meta', 'int-inline', ($op === 'connect' ? ' data-connect data-no-loading' : '') . $attrs);
    foreach (['op'=>$op] + $hidden as $k => $v) { echo '<input type="hidden" name="' . esc_attr($k) . '" value="' . esc_attr((string) $v) . '">'; }
    echo '<button class="' . esc_attr($class) . '" type="submit">' . esc_html($label) . '</button></form>';
}

function mycrms_meta_copy_row(string $id, string $label, string $value, bool $open = false): void {
    echo '<label for="' . esc_attr($id) . '">' . esc_html($label) . '</label><p class="int-copy"><input id="' . esc_attr($id) . '" type="text" readonly value="' . esc_attr($value) . '">'
        . '<button class="btn btn-ghost btn-small" type="button" data-copy-target="' . esc_attr($id) . '">Copy</button>'
        . ($open ? '<a class="btn btn-ghost btn-small" href="' . esc_url($value) . '" target="_blank" rel="noopener">Open</a>' : '') . '</p>';
}

/** [status, detail]: status is connected | error | none. */
function mycrms_meta_status(): array {
    $cfg = mycrms_meta_config(); $state = mycrms_meta_state();
    $errors = array_intersect_key($state['errors'], $cfg['accounts']);
    if ($errors) { return ['error', $cfg['accounts'][array_key_first($errors)]['name'] . ': ' . reset($errors)]; }
    if (!$cfg['pages']) { return ['none', mycrms_meta_has_app() ? 'No Page connected yet.' : 'Not set up.']; }
    if (!mycrms_meta_active_forms($cfg)) { return ['none', 'Page connected. Set up a lead form to start.']; }
    return ['connected', implode(', ', array_column($cfg['pages'], 'name'))];
}

/** "11 active · 4 archived · 15 forms · 206 leads · Synced 5 mins ago" */
function mycrms_meta_page_line(string $pid, array $state, array $counts): string {
    $list = $state['lists'][$pid] ?? null; $n = array_sum($counts[$pid] ?? []);
    if (!$list) { return mycrms_plural($n, 'lead') . ' · Forms not read yet'; }
    $active = count(array_filter($list['forms'], static fn($f) => $f['active'])); $all = count($list['forms']);
    return $active . ' active · ' . ($all > $active ? ($all - $active) . ' archived · ' : '') . mycrms_plural($all, 'form') . ' · ' . mycrms_plural($n, 'lead')
        . ' · Synced ' . mycrms_connect_ago((int) $list['at']);
}
function mycrms_meta_last_sync(array $state): int {
    return max(array_merge([(int) $state['checked']], array_column($state['polls'], 'at'), array_column($state['lists'], 'at')));
}

/** Badge of the row. "Real leads ready" only after the Owner said that the app is Live: the CRM cannot see it by itself. Pure. */
function mycrms_meta_badge(array $cfg, bool $broken): array {
    if ($broken) { return ['status-sold', 'Reconnect needed']; }
    if (!$cfg['pages']) { return ['', 'Pick your Page']; }
    return $cfg['live_ok'] ? ['status-available', 'Real leads ready'] : ['', 'Page connected'];
}

function mycrms_meta_panel(): void {
    $cfg = mycrms_meta_config(); $state = mycrms_meta_state(); $has_app = mycrms_meta_has_app();
    mycrms_integrations_reach_note();
    if ($cfg['accounts']) {
        foreach ($cfg['accounts'] as $uid => $acc) { mycrms_meta_account_card((string) $uid, $acc, $cfg, $state); }
        foreach ($cfg['picks'] as $uid => $picks) {
            if (!isset($cfg['accounts'][$uid])) { continue; }
            echo '<section class="int-box int-pick" id="pick"><h3>Tick your Pages</h3><p class="muted">Their active lead forms are switched on for you.</p>';
            mycrms_intake_form_open('mycrms_meta');
            echo '<input type="hidden" name="op" value="pages"><input type="hidden" name="account" value="' . esc_attr((string) $uid) . '">';
            $first = !array_filter($cfg['pages'], static fn($p) => isset($p['tokens'][$uid]));
            foreach ($picks as $pid => $page) {
                echo '<label class="check"><input type="checkbox" name="pages[]" value="' . esc_attr((string) $pid) . '"' . checked($first || isset($cfg['pages'][$pid]), true, false) . '> ' . esc_html($page['name']) . '</label>';
            }
            echo '<button class="btn" type="submit">Save Pages</button></form></section>';
        }
        if ($cfg['pages']) { mycrms_meta_pages_card($cfg, $state); mycrms_meta_import_block($cfg); }
        mycrms_meta_live_block($cfg);
        echo '<details><summary>Setup and app details</summary>';
        mycrms_meta_setup_block($cfg);
        echo '</details><details><summary>Option B: Zapier, Pabbly or Make</summary>';
        mycrms_meta_relay_block();
        echo '</details>';
        mycrms_meta_log_card($state);
        return;
    }
    echo '<section class="int-box"><h3>Option A: your own Facebook Page</h3>';
    mycrms_meta_setup_block($cfg);
    if ($has_app) { mycrms_meta_live_block($cfg); }
    echo '<div class="int-sticky">';
    if ($has_app) { mycrms_meta_button('connect', 'Connect with Facebook'); }
    else { echo '<button class="btn" type="submit" form="meta-app-form" name="go" value="1">Save and connect with Facebook</button>'; }
    echo '</div></section><section class="int-box"><h3>Option B: Zapier, Pabbly or Make</h3><p class="muted">No Meta app needed.</p>';
    mycrms_meta_relay_block();
    echo '</section>';
    mycrms_meta_log_card($state);
}

/** The (i) side: steps only. */
function mycrms_meta_info(): void {
    echo '<section class="int-box"><h3>Option A: your own Facebook Page</h3><p>You need one Meta app of your own, and admin access to the Page.</p><ol><li>Create an app at <a href="https://developers.facebook.com/apps" target="_blank" rel="noopener">developers.facebook.com</a>. Add <strong>Facebook Login</strong> and <strong>Webhooks</strong>.</li>'
        . '<li>Press Connect on this row. Copy the privacy link into the app: App settings, Basic.</li><li>Copy the redirect URI into the app: Facebook Login settings.</li><li>Copy the App ID and App Secret from the app into the CRM: App settings, Basic.</li>'
        . '<li>Press Connect with Facebook. Allow everything and tick your Page.</li><li>Send a test lead with the <a href="https://developers.facebook.com/tools/lead-ads-testing" target="_blank" rel="noopener">Lead Ads Testing Tool</a>.</li><li>In Meta, switch the app to <strong>Live</strong>. Then tick "App is Live" in the CRM.</li></ol>'
        . '<p class="int-warn"><strong>Development:</strong> test leads only. <strong>Live:</strong> leads of real customers.</p></section>'
        . '<section class="int-box"><h3>Option B: Zapier, Pabbly or Make</h3><p>No Meta app needed. These tools may cost money.</p><ol><li>Press Create URL. Copy it: it is shown once.</li><li>In your tool, choose the trigger "Facebook Lead Ads: new lead" and log in there.</li><li>Add a "Webhooks: POST" step with this URL. Send name and phone.</li><li>Send one test lead and check Leads.</li></ol></section>';
}

/** Links to copy on the left, app fields on the right. */
function mycrms_meta_setup_block(array $cfg): void {
    $app = mycrms_meta_app(); $secret = $app['own'] ? $app['secret'] : '';
    echo '<div class="int-cols"><section>';
    mycrms_integrations_privacy_row();
    mycrms_meta_copy_row('meta-redirect', 'Redirect URI', mycrms_meta_redirect_url());
    echo '</section><section>';
    mycrms_intake_form_open('mycrms_meta', '', ' id="meta-app-form"');
    if (mycrms_meta_has_app() && !$app['own']) { echo '<p>The app comes from <code>wp-config.php</code>. Fill this only to use another app.</p>'; }
    echo '<input type="hidden" name="op" value="app"><label>App ID<input name="app_id" inputmode="numeric" required autocomplete="off" value="' . esc_attr($cfg['app_id']) . '"></label>'
        . '<label>App Secret<input type="password" name="app_secret" autocomplete="new-password" placeholder="' . esc_attr($secret !== '' ? 'Saved ' . mycrms_secret_mask($secret) . ' — leave blank to keep' : 'Paste here') . '"></label>'
        . '<details' . ($cfg['config_id'] !== '' ? ' open' : '') . '><summary>Facebook Login for Business (optional)</summary><label>Login configuration ID<input name="config_id" inputmode="numeric" autocomplete="off" value="' . esc_attr($cfg['config_id']) . '"></label></details>'
        . '<button class="btn btn-ghost btn-small" type="submit">Save app</button></form>';
    if ($cfg['verify_token'] !== '') {
        echo '<details><summary>Webhook details</summary><p class="muted">The CRM sets this up for you. Use it only if Meta asks: Webhooks, Page, field <code>leadgen</code>.</p>';
        mycrms_meta_copy_row('meta-callback', 'Callback URL', mycrms_meta_webhook_url());
        mycrms_meta_copy_row('meta-verify', 'Webhook token', (string) $cfg['verify_token']);
        echo '</details>';
    }
    if ($cfg['pages'] || $app['own']) {
        echo '<div class="btn-row">';
        if ($cfg['pages']) { mycrms_meta_button('check', 'Test connection', 'btn btn-ghost btn-small'); }
        if ($app['own']) { mycrms_meta_button('forget', 'Remove app and login', 'btn btn-ghost btn-small', [], mycrms_connect_ask('The App ID, secret, Facebook login and form settings are deleted. New Facebook leads stop. Leads already in the CRM stay.', 'Yes, remove')); }
        echo '</div>';
    }
    echo '</section></div>';
}
/** What Development and Live mean, and the Owner's own word that the app is Live. */
function mycrms_meta_live_block(array $cfg): void {
    echo '<section class="int-box' . ($cfg['live_ok'] ? '' : ' int-warn') . '"><h3>' . ($cfg['live_ok'] ? 'Your app is Live' : 'Is your Meta app Live?') . '</h3><p><strong>Development:</strong> test leads only. <strong>Live:</strong> leads of real customers. You switch it in Meta, at the top of your app.</p>';
    mycrms_intake_form_open('mycrms_meta', 'int-live');
    echo '<input type="hidden" name="op" value="live"><label class="check"><input type="checkbox" name="live_ok" value="1"' . checked(!empty($cfg['live_ok']), true, false) . '> App is Live</label><button class="btn btn-ghost btn-small" type="submit">Save</button></form></section>';
}
function mycrms_meta_relay_block(): void {
    mycrms_integrations_url_block('meta', 'meta', false);
}

function mycrms_meta_account_card(string $uid, array $acc, array $cfg, array $state): void {
    $error = (string) ($state['errors'][$uid] ?? '');
    $left = mycrms_connect_days_left((int) $acc['expires'], time());
    $pages = array_filter($cfg['pages'], static fn($p) => isset($p['tokens'][$uid]));
    [$class, $label] = mycrms_meta_badge($cfg, $error !== '');
    echo '<section class="int-box int-account' . ($error !== '' ? ' int-error' : '') . '"><span class="int-logo is-round">' . mycrms_connect_logo('facebook') . '</span><div class="int-main"><h3>' . esc_html($acc['name']) . ' <span class="badge ' . $class . '">' . esc_html($label) . '</span></h3>';
    if ($error !== '') { echo '<p class="int-last-error" role="alert">' . esc_html($error) . ' Leads wait at Meta. Nothing is lost.</p>'; }
    elseif ($left !== null && $left <= 14) { echo '<p class="int-soon">This login ends in ' . esc_html(mycrms_plural(max(0, $left), 'day')) . '. Press Reconnect to renew it.</p>'; }
    else { echo '<p class="muted">' . esc_html(mycrms_plural(count($pages), 'Page') . ($left !== null ? ' · Login good for ' . mycrms_plural($left, 'day') : '')) . '</p>'; }
    echo '</div><div class="btn-row">';
    if ($error !== '' || ($left !== null && $left <= 14)) { mycrms_meta_button('connect', 'Reconnect', 'btn'); }
    else { mycrms_meta_button('connect', 'Change Pages', 'btn btn-ghost'); }
    mycrms_meta_button('disconnect', 'Disconnect', 'btn btn-ghost', ['account'=>$uid], mycrms_connect_ask(($pages ? 'New leads from ' . implode(', ', array_column($pages, 'name')) . ' will stop. ' : '') . 'The saved login is deleted. Leads already in the CRM stay.', 'Yes, disconnect'));
    echo '</div></section>';
}

/** Every Page with its forms. */
function mycrms_meta_pages_card(array $cfg, array $state): void {
    $counts = mycrms_ext_counts('meta'); $total = 0; $stale = []; $open = mycrms_request_key($_GET, 'open');
    foreach ($cfg['pages'] as $pid => $p) {
        $total += array_sum($counts[$pid] ?? []);
        if (time() - (int) ($state['lists'][$pid]['at'] ?? 0) > 10 * MINUTE_IN_SECONDS) { $stale[] = (string) $pid; }
    }
    echo '<section class="int-box" id="meta-pages"' . ($stale ? ' data-refresh="' . esc_attr(implode(',', $stale)) . '" data-nonce="' . esc_attr(wp_create_nonce('mycrms_meta')) . '" data-url="' . esc_url(admin_url('admin-ajax.php')) . '"' : '') . '>'
        . '<h3>Pages and forms</h3><p class="muted"><span class="int-line">' . esc_html(mycrms_plural($total, 'total lead') . ' · Last sync ' . mycrms_connect_ago(mycrms_meta_last_sync($state))) . '</span> · <a href="' . esc_url(mycrms_url('leads', ['source'=>'meta'])) . '">View leads</a></p>';
    if ($stale) { echo '<p class="int-busy" role="status" hidden><i aria-hidden="true"></i>Updating Pages and lead counts…</p>'; }
    if ($state['queue']) { echo '<p>' . esc_html(mycrms_plural(count($state['queue']), 'lead')) . ' waiting to be imported. The CRM tries again by itself.</p>'; }
    if ($cfg['hook'] !== 'ok') {
        echo '<p>New leads come in every 15 minutes, not instantly.' . ($cfg['hook'] !== 'local' ? ' ' . esc_html((string) $cfg['hook_note']) : '') . '</p>';
        if ($cfg['hook'] === 'other') { mycrms_meta_button('hook', 'Send leads here instead', 'btn btn-ghost btn-small', ['replace'=>1], mycrms_connect_ask('The other website stops getting instant leads from this Meta app.', 'Yes, send here')); }
        elseif ($cfg['hook'] !== 'local') { mycrms_meta_button('hook', 'Turn on instant leads', 'btn btn-ghost btn-small'); }
    }
    foreach ($cfg['pages'] as $pid => $p) {
        $pid = (string) $pid; $broken = !array_diff_key($p['tokens'], $state['errors']);
        echo '<details class="int-page" id="meta-p' . esc_attr($pid) . '"' . ($open === 'p' . $pid || (count($cfg['pages']) === 1 && $open === '') ? ' open' : '') . '><summary><span class="int-main"><strong>' . esc_html($p['name']) . ($broken ? ' <span class="badge status-sold">Paused</span>' : '') . '</strong><small class="int-line">'
            . esc_html(mycrms_meta_page_line($pid, $state, $counts)) . '</small></span></summary>';
        mycrms_meta_page_forms($pid, $cfg, $state, $counts);
        echo '</details>';
    }
    echo '</section>';
}
/** The forms of one Page, each with a switch and its settings. */
function mycrms_meta_page_forms(string $pid, array $cfg, array $state, array $counts): void {
    $forms = (array) ($state['lists'][$pid]['forms'] ?? []);
    foreach ($cfg['forms'] as $fid => $f) { if ($f['page'] === $pid && !isset($forms[$fid])) { $forms[$fid] = ['name'=>$f['name'],'active'=>false]; } }
    foreach (['Active forms'=>true, 'Archived forms'=>false] as $title => $active) {
        $rows = array_filter($forms, static fn($f) => $f['active'] === $active);
        if (!$rows && !$active) { continue; }
        echo '<h4>' . esc_html($title . ' (' . count($rows) . ')') . '</h4>';
        if (!$rows) { echo '<p>This Page has no active lead form. Create one in Meta Ads Manager, then press Sync now.</p>'; }
        foreach ($rows as $fid => $f) {
            $set = $cfg['forms'][$fid] ?? null; $on = $set && empty($set['off']);
            $line = mycrms_plural((int) ($counts[$pid][$fid] ?? 0), 'lead');
            if ($set) { $line .= ' · ' . ($set['stage'] !== '' ? (mycrms_stages()[$set['stage']] ?? 'First stage') : 'First stage') . ' · ' . ($set['assign'] ? mycrms_user_name((int) $set['assign']) : 'By turn')
                . (!empty($state['polls'][$fid]['ok']) ? ' · Synced ' . mycrms_connect_ago((int) $state['polls'][$fid]['ok']) : ''); }
            echo '<div class="int-item"><span class="int-main"><strong>' . esc_html($f['name']) . ' <span class="badge ' . ($on ? 'status-available">On' : ($set ? '">Off' : '">Needs setup')) . '</span></strong><small>' . esc_html($line) . '</small></span><div class="btn-row">'
                . '<a class="btn btn-small' . ($set ? ' btn-ghost' : '') . '" href="' . esc_url(mycrms_url('integrations/meta/form/' . $pid . '-' . $fid)) . '">' . ($set ? 'Settings' : 'Set up') . '</a>';
            if ($set) {
                mycrms_meta_button($on ? 'form_off' : 'form_on', $on ? 'Turn off' : 'Turn on', 'btn btn-ghost btn-small', ['form_id'=>$fid]);
                mycrms_meta_button('test', 'Test', 'btn btn-ghost btn-small', ['form_id'=>$fid]);
            }
            echo '</div></div>';
        }
    }
    echo '<div class="btn-row">';
    mycrms_meta_button('sync', 'Sync now', 'btn btn-small', ['page_id'=>$pid]);
    mycrms_meta_button('page_off', 'Disconnect Page', 'btn btn-ghost btn-small', ['page_id'=>$pid], mycrms_connect_ask('New leads from this Page will stop. The ' . mycrms_plural(array_sum($counts[$pid] ?? []), 'lead') . ' already in the CRM stay.', 'Yes, disconnect'));
    echo '</div><p class="muted">Test looks at the fields inside the CRM only. It saves no lead.</p>';
}

function mycrms_meta_import_block(array $cfg): void {
    $jobs = mycrms_meta_imports(); $running = array_filter($jobs, static fn($j) => $j['status'] === 'running');
    echo '<details class="int-box" id="meta-import"' . ($running || mycrms_request_key($_GET, 'open') === 'import' ? ' open' : '') . '><summary>Import Past Leads</summary>';
    if ($running) {
        $j = reset($running);
        echo '<div class="int-progress" data-job="' . esc_attr($j['id']) . '" data-nonce="' . esc_attr(wp_create_nonce('mycrms_meta')) . '" data-url="' . esc_url(admin_url('admin-ajax.php')) . '"><h4>Importing: ' . esc_html($j['label']) . '</h4>'
            . '<progress max="100" value="0" aria-label="Import progress"></progress><p role="status">Starting…</p><p class="muted">You can close this page. The import goes on, only slower.</p>';
        mycrms_meta_button('import_stop', 'Stop', 'btn btn-ghost btn-small', ['job'=>$j['id']]);
        echo '</div>';
    } else {
        $what = [];
        foreach ($cfg['pages'] as $pid => $p) {
            $what['p' . $pid] = $p['name'] . ': all forms';
            foreach ($cfg['forms'] as $fid => $f) { if ($f['page'] === (string) $pid) { $what['f' . $fid] = $p['name'] . ': ' . $f['name']; } }
        }
        mycrms_intake_form_open('mycrms_meta', 'form-grid');
        echo '<input type="hidden" name="op" value="import"><label>From<input type="date" name="from" required value="' . esc_attr(wp_date('Y-m-d', time() - 30 * DAY_IN_SECONDS, mycrms_timezone())) . '" max="' . esc_attr(current_time('Y-m-d')) . '"></label>'
            . '<label>To<input type="date" name="to" required value="' . esc_attr(current_time('Y-m-d')) . '" max="' . esc_attr(current_time('Y-m-d')) . '"></label><label>Leads of';
        mycrms_select('what', $what, '', 'All forms that are on');
        echo '</label><div class="full"><ul class="muted"><li>Safe to run again: a lead is never added twice.</li><li>No WhatsApp message or automation starts for past leads.</li><li>Meta keeps leads for about 90 days.</li></ul><button class="btn" type="submit">Start import</button></div></form>';
    }
    if ($jobs) { echo '<h4>Import history</h4>'; }
    foreach ($jobs as $j) {
        $day = static fn(int $t) => wp_date('d M Y', $t, mycrms_timezone());
        echo '<div class="int-item"><span class="int-main"><strong>' . esc_html($j['label']) . ' <span class="badge ' . (['done'=>'status-available">Done','running'=>'">Running'][$j['status']] ?? 'status-sold">Stopped') . '</span></strong><small>' . esc_html(mycrms_dt($j['at']) . ' · ' . mycrms_user_name((int) $j['by']) . ' · Leads from ' . $day($j['from'] + 1) . ' to ' . $day($j['to'] - 1)) . '</small><small>'
            . esc_html($j['found'] . ' found · ' . $j['imported'] . ' imported · ' . $j['duplicates'] . ' duplicates · ' . $j['failed'] . ' failed') . '</small>' . ($j['error'] !== '' ? '<small class="int-last-error">' . esc_html($j['error']) . '</small>' : '') . '</span></div>';
    }
    echo '</details>';
}
function mycrms_meta_log_card(array $state): void {
    if (!$state['log']) { return; }
    echo '<details><summary>Activity and error log</summary>';
    foreach ($state['log'] as $row) { echo '<p><span class="muted">' . esc_html(mycrms_dt($row['at'])) . '</span><br>' . esc_html($row['text']) . '</p>'; }
    echo '</details>';
}

/** /crm/integrations/meta/form/<page>-<form>/ */
function mycrms_meta_form_screen(string $ids): void {
    $cfg = mycrms_meta_config();
    [$pid, $fid] = array_pad(array_map(static fn($v) => preg_replace('/\D/', '', $v), explode('-', $ids, 2)), 2, '');
    $page = $cfg['pages'][$pid] ?? null;
    if ($fid === '' || !$page) { mycrms_connect_crumbs(['Facebook'=>'integrations/meta', 'Form'=>'']); echo '<div class="card"><p>Form not found.</p></div>'; return; }
    $info = mycrms_meta_with_page($pid, static fn(string $t) => mycrms_meta_graph('GET', $fid, ['fields'=>'id,name,questions'], $t));
    $saved = $cfg['forms'][$fid] ?? [];
    $name = is_wp_error($info) ? (string) ($saved['name'] ?? 'Form') : (string) ($info['name'] ?? 'Lead form');
    mycrms_connect_crumbs(['Facebook'=>'integrations/meta', $page['name']=>'integrations/meta/page/' . $pid, $name=>'']);
    if (is_wp_error($info)) { echo '<div class="card int-error"><p>' . esc_html($info->get_error_message()) . '</p></div>'; return; }
    echo '<div class="page-head"><div><h1>' . esc_html($name) . '</h1><p class="subtitle">Say where each answer goes and who gets the lead.</p></div></div>';
    mycrms_intake_form_open('mycrms_meta', 'card');
    echo '<input type="hidden" name="op" value="form"><input type="hidden" name="page_id" value="' . esc_attr($pid) . '"><input type="hidden" name="form_id" value="' . esc_attr($fid) . '"><div class="form-grid">';
    $auto = mycrms_meta_auto_form($pid, $info, 0)['map'] ?? [];
    foreach ((array) ($info['questions'] ?? []) as $q) {
        $k = sanitize_text_field((string) ($q['key'] ?? ''));
        if ($k === '') { continue; }
        echo '<label>' . esc_html((string) ($q['label'] ?? $k));
        mycrms_select('map[' . $k . ']', mycrms_meta_fields(), (string) ($saved['map'][$k] ?? $auto[$k] ?? mycrms_meta_guess($k)));
        echo '</label>';
    }
    echo '</div><h2>New leads</h2><div class="form-grid">';
    mycrms_connect_routing_fields($saved);
    echo '</div><button class="btn" type="submit">Save form</button></form>';
}
