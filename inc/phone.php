<?php
/**
 * Phone app: the WhatsApp queue API and the 3-step pairing screen.
 * Queue rules (scope, opt-out, consent, closed stages) are not repeated here: they live in inc/wa.php.
 * The person still taps Send inside WhatsApp; nothing is sent by the server.
 */
if (!defined('ABSPATH')) { exit; }

/* ---------------- WhatsApp queue for the phone ---------------- */
/** $device_auth is the same token check the other devices/* routes use. */
function mycrms_phone_register_routes(callable $device_auth): void {
    register_rest_route('mycrm/v1', '/devices/branding', ['methods'=>'GET', 'permission_callback'=>$device_auth, 'callback'=>'mycrms_phone_branding']);
    register_rest_route('mycrm/v1', '/devices/wa-queue', ['methods'=>'GET', 'permission_callback'=>$device_auth, 'callback'=>'mycrms_phone_queue']);
    register_rest_route('mycrm/v1', '/devices/wa-queue/done', ['methods'=>'POST', 'permission_callback'=>$device_auth, 'callback'=>'mycrms_phone_queue_done']);
    register_rest_route('mycrm/v1', '/devices/leads', ['methods'=>'GET', 'permission_callback'=>$device_auth, 'callback'=>'mycrms_phone_lead_search']);
    register_rest_route('mycrm/v1', '/devices/recordings/to-lead', ['methods'=>'POST', 'permission_callback'=>$device_auth, 'callback'=>'mycrms_phone_rec_to_lead']);
    register_rest_route('mycrm/v1', '/devices/leads/number', ['methods'=>'POST', 'permission_callback'=>$device_auth, 'callback'=>'mycrms_phone_lead_number']);
    register_rest_route('mycrm/v1', '/devices/alerts', ['methods'=>'GET', 'permission_callback'=>$device_auth, 'callback'=>'mycrms_phone_alerts']);
    register_rest_route('mycrm/v1', '/devices/alerts/read', ['methods'=>'POST', 'permission_callback'=>$device_auth, 'callback'=>'mycrms_phone_alerts_read']);
    register_rest_route('mycrm/v1', '/devices/app-version', ['methods'=>'GET', 'permission_callback'=>$device_auth, 'callback'=>'mycrms_phone_app_version']);
    register_rest_route('mycrm/v1', '/devices/app-download', ['methods'=>'GET', 'permission_callback'=>$device_auth, 'callback'=>'mycrms_phone_app_download']);
    mycrms_huddle_register_routes($device_auth);
}

/* ---------------- "Send to lead": a recording attached by hand ---------------- */
/** Acts as the phone's own user. Returns an error response, or null to go on. */
function mycrms_phone_rec_login(WP_REST_Request $req): ?WP_REST_Response {
    wp_set_current_user((int) $req->get_param('_device_user_id'));
    if (!mycrms_can_use() || mycrms_level() === 5 || mycrms_module_denied('call-app') || mycrms_module_denied('leads')) {
        return mycrms_phone_reply(['status'=>'error', 'message'=>'Sending recordings to leads is turned off for this user.'], 403);
    }
    return null;
}

/** Up to 15 leads this user can open on the web, by name or number. The number is masked. */
function mycrms_phone_lead_search(WP_REST_Request $req): WP_REST_Response {
    if ($denied = mycrms_phone_rec_login($req)) { return $denied; }
    if (!mycrms_throttle('leadq_' . (int) $req->get_param('_device_id'), 600, HOUR_IN_SECONDS)) {
        return mycrms_phone_reply(['status'=>'error', 'message'=>'Too many searches. Try again later.'], 429);
    }
    global $wpdb;
    [$where, $args] = mycrms_scope_where();
    $q = trim(sanitize_text_field((string) $req->get_param('q')));
    if ($q !== '') {
        $or = ['name LIKE %s']; $args[] = '%' . $wpdb->esc_like($q) . '%';
        $digits = preg_replace('/\D+/', '', $q);
        if (strlen($digits) >= 3 && !preg_match('/\p{L}/u', $q)) {
            $like = '%' . $wpdb->esc_like(strlen($digits) > 10 ? substr($digits, -10) : $digits) . '%';
            foreach (['phone', 'whatsapp', 'alt_phone', 'phone_key', 'whatsapp_key', 'alt_key'] as $col) { $or[] = "$col LIKE %s"; $args[] = $like; }
        }
        $where .= ' AND (' . implode(' OR ', $or) . ')';
    }
    $sql = 'SELECT id, name, phone FROM ' . mycrms_table('leads') . " WHERE $where AND archived=0 ORDER BY COALESCE(last_activity_at, created_at) DESC, id DESC LIMIT 15";
    $leads = [];
    foreach ($wpdb->get_results($args ? $wpdb->prepare($sql, $args) : $sql) as $l) {
        $d = preg_replace('/\D+/', '', (string) $l->phone);
        $leads[] = ['id'=>(int) $l->id, 'name'=>mycrms_person_name($l->name), 'phone'=>$d === '' ? '' : '••••••' . substr($d, -4)];
    }
    return mycrms_phone_reply(['status'=>'ok', 'leads'=>$leads]);
}

/** May this user change the lead's fields? The same checks as the lead form on the web. */
function mycrms_phone_can_save_lead($lead): bool {
    return $lead && mycrms_can_edit_lead($lead) && !mycrms_access_action_denied('save_lead');
}

/**
 * Where a number stands for this lead:
 * have = already on it, taken = on another lead, replace = the lead has a different "Other number", new = can be added.
 */
function mycrms_phone_number_state($lead, string $key): string {
    global $wpdb;
    foreach ([$lead->phone, $lead->whatsapp, $lead->alt_phone ?? ''] as $own) {
        if (mycrms_phone_key((string) $own) === $key) { return 'have'; }
    }
    if (mycrms_find_duplicate($key, (int) $lead->id)) { return 'taken'; }
    if ($wpdb->get_var($wpdb->prepare('SELECT id FROM ' . mycrms_table('leads') . ' WHERE alt_key=%s AND id<>%d LIMIT 1', $key, (int) $lead->id))) { return 'taken'; }
    return trim((string) ($lead->alt_phone ?? '')) === '' ? 'new' : 'replace';
}

/**
 * POST lead_id + phone. Saves the number as the lead's "Other number", so later calls with it sync by themselves.
 * check=1 only reports the state. replace=1 is needed to overwrite a different "Other number".
 * A number that is on another lead is never moved.
 */
function mycrms_phone_lead_number(WP_REST_Request $req): WP_REST_Response {
    if ($denied = mycrms_phone_rec_login($req)) { return $denied; }
    global $wpdb;
    $fail = static fn(string $message, int $status) => mycrms_phone_reply(['status'=>'error', 'message'=>$message], $status);
    if (!mycrms_throttle('leadnum_' . (int) $req->get_param('_device_id'), 120, HOUR_IN_SECONDS)) { return $fail('Too many changes. Try again later.', 429); }
    $phone = sanitize_text_field((string) $req->get_param('phone'));
    if (!mycrms_valid_phone($phone)) { return $fail('That is not a phone number.', 422); }
    if (!get_option('mycrms_phone_cols')) { return $fail('This CRM cannot save a second number yet.', 409); }
    $lead = mycrms_get_lead((int) $req->get_param('lead_id'));
    // One answer for "no such lead" and "not yours", as for recordings.
    if (!mycrms_phone_can_save_lead($lead)) { return $fail('You cannot edit that lead.', 404); }
    $lock = 'mycrms_devnum'; // one at a time, so one number cannot land on two leads
    $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,10)', $lock));
    $lead = mycrms_get_lead((int) $lead->id);
    $state = mycrms_phone_number_state($lead, mycrms_phone_key($phone));
    $old = preg_replace('/\D+/', '', (string) ($lead->alt_phone ?? ''));
    $write = !$req->get_param('check') && ($state === 'new' || ($state === 'replace' && $req->get_param('replace')));
    $saved = !$write || $wpdb->update(mycrms_table('leads'),
        ['alt_phone'=>$phone, 'alt_key'=>mycrms_phone_key($phone), 'updated_at'=>mycrms_now()], ['id'=>(int) $lead->id]) !== false;
    $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
    if (!$saved) { return $fail('Could not save the number. Try again.', 500); }
    if ($write) { mycrms_log_activity((int) $lead->id, 'update', 'Other number saved from phone app'); }
    return mycrms_phone_reply(['status'=>'ok', 'state'=>$write ? 'saved' : $state,
        'old'=>$state === 'replace' && $old !== '' ? '••••••' . substr($old, -4) : '']);
}

/** A call on this lead that already holds exactly this audio, or null. Sizes first, so few files are read. */
function mycrms_phone_same_recording(int $lead_id, string $tmp): ?object {
    global $wpdb;
    $size = (int) filesize($tmp); $hash = (string) sha1_file($tmp); $dir = mycrms_recording_dir();
    foreach ($wpdb->get_results($wpdb->prepare('SELECT id, lead_id, recording_file FROM ' . mycrms_table('calls') . " WHERE lead_id=%d AND recording_file<>''", $lead_id)) as $c) {
        $path = $dir . '/' . basename((string) $c->recording_file);
        if (is_file($path) && (int) filesize($path) === $size && sha1_file($path) === $hash) { return $c; }
    }
    return null;
}

/**
 * POST file + lead_id (+ called_at, duration_seconds). Stores the recording on a call of that lead,
 * so it shows on the timeline, Call Reports and the Dashboard. The same file is never stored twice.
 */
function mycrms_phone_rec_to_lead(WP_REST_Request $req): WP_REST_Response {
    if ($denied = mycrms_phone_rec_login($req)) { return $denied; }
    global $wpdb;
    $fail = static fn(string $message, int $status, string $code = '') => mycrms_phone_reply(['status'=>'error', 'code'=>$code, 'message'=>$message], $status);
    $device_id = (int) $req->get_param('_device_id'); $uid = get_current_user_id();
    if (!mycrms_throttle('rec_' . $device_id, 120, HOUR_IN_SECONDS)) { return $fail('Upload rate limit reached.', 429); }
    $too_large = 'Recording is larger than this server allows (' . size_format(mycrms_max_upload()) . ').';
    if (empty($_FILES['file']) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) { return $fail($too_large, 413, 'too_large'); }
    $lead = mycrms_get_lead((int) $req->get_param('lead_id'));
    // One answer for "no such lead" and "not yours", so numbers of other users' leads cannot be probed.
    if (!$lead || !mycrms_can_edit_lead($lead)) { return $fail('That lead is not available to you.', 404, 'no_lead'); }
    $files = $req->get_file_params(); $file = $files['file'] ?? null;
    $err = (int) ($file['error'] ?? UPLOAD_ERR_OK);
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) { return $fail($too_large, 413, 'too_large'); }
    if ($err !== UPLOAD_ERR_OK && $err !== UPLOAD_ERR_NO_FILE) { return $fail('Upload failed on the server. Try again.', 500); }
    if (!$file || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) { return $fail('file is required.', 422); }
    if ((int) $file['size'] <= 0) { return $fail('The file is empty.', 422); }
    if ((int) $file['size'] > mycrms_max_upload()) { return $fail($too_large, 413, 'too_large'); }
    if ($bad = mycrms_recording_type_error($file)) { return $fail($bad->get_error_message(), 422); }

    $calls = mycrms_table('calls');
    $key = 'file-' . sha1_file($file['tmp_name']);
    $lock = 'mycrms_devcall_' . $uid; // the same lock as call-events: two taps must not both pass the checks
    $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,10)', $lock));
    $done = static function (array $data, int $status = 200) use ($wpdb, $lock): WP_REST_Response {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        return mycrms_phone_reply($data, $status);
    };
    $same = $wpdb->get_row($wpdb->prepare("SELECT id, lead_id, recording_file FROM $calls WHERE provider_call_id=%s AND user_id=%d AND recording_file<>'' LIMIT 1", $key, $uid))
        ?: mycrms_phone_same_recording((int) $lead->id, $file['tmp_name']);
    if ($same) {
        $on = mycrms_get_lead((int) $same->lead_id);
        $name = $on && mycrms_can_access_lead($on) ? mycrms_person_name($on->name) : 'another lead';
        return $done(['status'=>'ok', 'duplicate'=>true, 'call_id'=>(int) $same->id, 'lead_name'=>$name]);
    }

    $dur = max(0, min(86400, (int) $req->get_param('duration_seconds')));
    $at = mycrms_clean_dt(mycrms_device_time($req->get_param('called_at'))) ?: mycrms_now();
    if ($at > mycrms_now()) { $at = mycrms_now(); }
    // A call of this user on this lead that is still without audio, around the file's time, takes it: no second entry.
    $call_id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM $calls WHERE lead_id=%d AND user_id=%d AND recording_file='' AND recording_url='' AND duration_seconds>0"
        . ' AND ABS(TIMESTAMPDIFF(SECOND,called_at,%s))<=300 ORDER BY ABS(TIMESTAMPDIFF(SECOND,called_at,%s)) LIMIT 1', (int) $lead->id, $uid, $at, $at));
    $new = !$call_id;
    if ($new) {
        $wpdb->insert($calls, ['lead_id'=>(int) $lead->id, 'user_id'=>$uid, 'direction'=>'outgoing', 'disposition'=>'connected', 'duration_seconds'=>$dur,
            'notes'=>'Recording sent by hand from the phone app.', 'provider'=>'companion', 'provider_call_id'=>$key, 'consent'=>0,
            'device_id'=>$device_id, 'called_at'=>$at, 'created_at'=>mycrms_now()]);
        $call_id = (int) $wpdb->insert_id;
        if (!$call_id) { return $done(['status'=>'error', 'message'=>'Could not save the call. Try again.'], 500); }
    }
    $saved = mycrms_store_recording($call_id, $file);
    if (is_wp_error($saved)) {
        if ($new) { $wpdb->delete($calls, ['id'=>$call_id]); }
        return $done(['status'=>'error', 'message'=>$saved->get_error_message()], $saved->get_error_code() === 'mycrms_rec_move' ? 500 : 422);
    }
    mycrms_log_activity((int) $lead->id, 'call', 'Call recording sent from phone'); // no file name: it often carries someone's number
    return $done(['status'=>'ok', 'duplicate'=>false, 'call_id'=>$call_id, 'lead_name'=>mycrms_person_name($lead->name)]);
}

/** Acts as the phone's own user, so lead scope is the same as on the web. Returns an error response, or null to go on. */
function mycrms_phone_login(WP_REST_Request $req): ?WP_REST_Response {
    wp_set_current_user((int) $req->get_param('_device_user_id'));
    if (mycrms_module_denied('call-app') || mycrms_module_denied('whatsapp') || mycrms_cap_denied('whatsapp')) {
        return new WP_REST_Response(['ok'=>false, 'message'=>'WhatsApp on the phone is turned off for this user.'], 403);
    }
    return null;
}

/** Customer names and numbers must never be kept by a cache. */
function mycrms_phone_reply(array $data, int $status = 200): WP_REST_Response {
    $res = new WP_REST_Response($data, $status);
    $res->header('Cache-Control', 'no-store, private');
    return $res;
}

function mycrms_phone_queue(WP_REST_Request $req): WP_REST_Response {
    if ($denied = mycrms_phone_login($req)) { return $denied; }
    [$list] = mycrms_wa_queue_items();
    // Same as the web queue: nothing can be sent in quiet hours.
    if (mycrms_quiet_hours_delay() > 0) {
        return mycrms_phone_reply(['ok'=>true, 'items'=>[], 'left'=>count($list), 'note'=>'Quiet hours: send between 9am and 8pm.']);
    }
    $items = [];
    foreach ($list as $item) {
        $lead = $item['lead'];
        $items[] = [
            'key'=>$item['queue_id'] ? 'q' . $item['queue_id'] : 'f' . $item['followup_id'],
            'lead_id'=>(int) $lead->id,
            'name'=>mycrms_person_name($lead->name),
            'phone'=>mycrms_whatsapp_number((string) ($lead->whatsapp ?: $lead->phone)),
            'text'=>mycrms_wa_item_text($item),
            'why'=>(string) $item['why'],
        ];
    }
    return mycrms_phone_reply(['ok'=>true, 'items'=>$items, 'left'=>count($items)]);
}

function mycrms_phone_queue_done(WP_REST_Request $req): WP_REST_Response {
    if ($denied = mycrms_phone_login($req)) { return $denied; }
    global $wpdb;
    $action = (string) $req->get_param('action');
    if (!in_array($action, ['sent', 'skip'], true)) { return mycrms_phone_reply(['ok'=>false, 'message'=>'action must be sent or skip.'], 400); }
    $gone = ['ok'=>false, 'message'=>'That message is not available.'];
    if (!preg_match('/^([qf])([1-9]\d{0,17})$/D', (string) $req->get_param('key'), $m)) { return mycrms_phone_reply($gone, 404); }
    $id = (int) $m[2];
    if ($m[1] === 'q') {
        if (!mycrms_wa_queue_finish($id, $action === 'sent' ? 'sent' : 'skipped')) { return mycrms_phone_reply($gone, 404); }
    } else {
        $f = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('followups') . ' WHERE id=%d', $id));
        $lead = $f ? mycrms_get_lead((int) $f->lead_id) : null;
        // Same access rules as the web buttons: Skip is a queue action, Done completes the follow-up.
        if (!$lead || !mycrms_can_edit_lead($lead)) { return mycrms_phone_reply($gone, 404); }
        if ($action === 'skip') { mycrms_wa_skip_followup($id); }
        elseif ($f->status === 'pending') {
            // The message has gone: it is recorded even for a user who may not complete follow-ups, so it is not offered again.
            mycrms_wa_followup_sent((int) $lead->id);
            if (!mycrms_access_action_denied('complete_followup')) { mycrms_followup_finish($f); }
        }
        elseif ($f->status !== 'done') { return mycrms_phone_reply($gone, 404); } // replaced or cancelled; 'done' is a safe retry
    }
    [$list] = mycrms_wa_queue_items();
    return mycrms_phone_reply(['ok'=>true, 'left'=>count($list)]);
}

/* ---------------- Alerts for the phone ---------------- */
/**
 * The phone user's unread CRM notifications, new leads not contacted yet, and follow-ups due.
 * Same scope and same counts as the Dashboard. No phone numbers: these are shown as phone notifications.
 */
function mycrms_phone_alerts(WP_REST_Request $req): WP_REST_Response {
    wp_set_current_user((int) $req->get_param('_device_user_id'));
    if (!mycrms_can_use() || mycrms_module_denied('call-app')) { return mycrms_phone_reply(['status'=>'error', 'message'=>'Alerts are turned off for this user.'], 403); }
    global $wpdb;
    $uid = get_current_user_id(); $partner = mycrms_level() === 5;
    $table = mycrms_table('notifications');
    $unread = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE user_id=%d AND is_read=0", $uid));
    $list = [];
    foreach ($wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE user_id=%d ORDER BY id DESC LIMIT 30", $uid)) as $n) {
        $lead_id = (int) $n->lead_id;
        $list[] = ['id'=>(int) $n->id, 'title'=>(string) $n->title, 'body'=>(string) $n->body, 'when'=>mycrms_dt($n->created_at), 'unread'=>!(int) $n->is_read,
            'url'=>$lead_id ? mycrms_url('leads/' . $lead_id) : mycrms_url('notifications')];
    }
    $leads = $partner || mycrms_module_denied('leads');
    $item = static fn(string $key, $lead): array => ['key'=>$key, 'name'=>mycrms_person_name($lead->name), 'url'=>mycrms_url('leads/' . (int) $lead->lead_id)];
    $new = []; $new_total = 0;
    if (!$leads && !mycrms_module_denied('untouched')) {
        [$rows, $new_total] = mycrms_today_new([], 20);
        foreach ($rows as $r) { $r->lead_id = $r->id; $new[] = $item('new:' . (int) $r->id, $r); }
    }
    $due = ['today'=>[0, []], 'overdue'=>[0, []]];
    if (!$leads && !mycrms_module_denied('follow-ups')) {
        foreach (array_keys($due) as $bucket) {
            [$from, $args] = mycrms_followup_from(); [$cond, $extra] = mycrms_followup_bucket($bucket);
            // Newest first, so a long overdue list still reports what has just fallen due.
            $rows = (array) $wpdb->get_results($wpdb->prepare('SELECT f.id, f.lead_id, l.name' . $from . ' AND ' . $cond . ' ORDER BY f.due_at DESC LIMIT 20', array_merge($args, $extra)));
            $due[$bucket] = [mycrms_followup_count($bucket), array_map(static fn($r) => $item(($bucket === 'today' ? 'due:' : 'over:') . (int) $r->id, $r), $rows)];
        }
    }
    return mycrms_phone_reply(['status'=>'ok', 'unread'=>$unread, 'notifications'=>$list,
        'counts'=>['new'=>(int) $new_total, 'today'=>$due['today'][0], 'overdue'=>$due['overdue'][0]],
        'items'=>['new'=>$new, 'today'=>$due['today'][1], 'overdue'=>$due['overdue'][1]],
        'urls'=>['unread'=>mycrms_url('notifications'), 'new'=>mycrms_url('untouched'),
            'today'=>mycrms_url('follow-ups', ['tab'=>'today']), 'overdue'=>mycrms_url('follow-ups', ['tab'=>'overdue'])]]);
}

/** POST id (one notification) or all=1. Only the phone user's own rows. */
function mycrms_phone_alerts_read(WP_REST_Request $req): WP_REST_Response {
    wp_set_current_user((int) $req->get_param('_device_user_id'));
    if (!mycrms_can_use() || mycrms_module_denied('call-app')) { return mycrms_phone_reply(['status'=>'error', 'message'=>'Alerts are turned off for this user.'], 403); }
    global $wpdb;
    $id = (int) $req->get_param('id');
    if ($id <= 0 && !$req->get_param('all')) { return mycrms_phone_reply(['status'=>'error', 'message'=>'id or all is required.'], 400); }
    $where = ['user_id'=>get_current_user_id()];
    if ($id > 0) { $where['id'] = $id; }
    $wpdb->update(mycrms_table('notifications'), ['is_read'=>1], $where);
    return mycrms_phone_reply(['status'=>'ok']);
}

/* ---------------- In-app update ---------------- */
/** Who may download the APK on the web may update on the phone. */
function mycrms_phone_app_denied(WP_REST_Request $req): ?WP_REST_Response {
    wp_set_current_user((int) $req->get_param('_device_user_id'));
    if (mycrms_level() < 1 || mycrms_level() > 4 || mycrms_module_denied('call-app')) { return mycrms_phone_reply(['status'=>'error', 'message'=>'No access to the app file.'], 403); }
    return null;
}

/** The APK hosted on this CRM. versionCode 0 = none published. */
function mycrms_phone_app_version(WP_REST_Request $req): WP_REST_Response {
    if ($denied = mycrms_phone_app_denied($req)) { return $denied; }
    $info = mycrms_apk_info();
    $m = $info ? mycrms_apk_manifest(mycrms_apk_path()) : [];
    return mycrms_phone_reply(['status'=>'ok', 'versionCode'=>(int) ($m['versionCode'] ?? 0), 'versionName'=>$info ? mycrms_apk_version(mycrms_apk_path()) : '',
        'package'=>(string) ($m['package'] ?? ''), 'size'=>$info ? $info['size'] : 0, 'sha256'=>$info ? $info['sha256'] : '']);
}

function mycrms_phone_app_download(WP_REST_Request $req) {
    if ($denied = mycrms_phone_app_denied($req)) { return $denied; }
    if (!mycrms_apk_info()) { return mycrms_phone_reply(['status'=>'error', 'message'=>'No app file is published.'], 404); }
    if (!mycrms_throttle('apk_' . (int) $req->get_param('_device_id'), 20, HOUR_IN_SECONDS)) { return mycrms_phone_reply(['status'=>'error', 'message'=>'Too many downloads. Try again later.'], 429); }
    $path = mycrms_apk_path();
    nocache_headers();
    header('Content-Type: application/vnd.android.package-archive');
    header('Content-Length: ' . filesize($path));
    header('X-Content-Type-Options: nosniff');
    while (ob_get_level()) { ob_end_clean(); }
    readfile($path);
    exit;
}

/* ---------------- Pairing screen ---------------- */
/** Plain-words reason why a phone cannot use this site address, or '' when it can. */
function mycrms_phone_address_problem(string $url): string {
    $host = strtolower(trim((string) wp_parse_url($url, PHP_URL_HOST), '[]'));
    $is_ip = (bool) filter_var($host, FILTER_VALIDATE_IP);
    $local = $host === 'localhost' || preg_match('/\.(local|test|localhost|internal|lan)$/', $host)
        || ($is_ip && !filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))
        || (!$is_ip && !str_contains($host, '.'));
    if ($local) { return 'Your phone cannot open this address. It works only on this computer or office network. Put the CRM on a real website address that starts with https:// and then connect the phone.'; }
    if (wp_parse_url($url, PHP_URL_SCHEME) !== 'https') { return 'The phone app only connects to secure addresses. Ask your hosting company to turn on SSL, so the address starts with https://.'; }
    return '';
}

/**
 * May the current user connect a phone for another user? That phone acts as the user and sees their leads,
 * so a Manager narrowed to own leads may not, and one narrowed to a team only inside that team.
 */
function mycrms_can_pair_for(int $uid): bool {
    if (mycrms_level() > 2 || !mycrms_can_manage_user($uid) || get_user_meta($uid, 'mycrm_active', true) === '0') { return false; }
    $level = mycrms_user_level($uid);
    if ($level < 3 || $level > 4) { return false; }
    $narrow = mycrms_access_scope();
    return $narrow === null || ($narrow === 'team' && mycrms_team_id() > 0 && mycrms_team_id($uid) === mycrms_team_id());
}

/** The three steps: download, scan, done. $code is the open pairing code of this user, or ''. */
function mycrms_phone_pair_steps(string $code, array $devices): void {
    global $wpdb;
    $level = mycrms_level(); $me = get_current_user_id();
    echo '<div class="page-head"><div><h1>Mobile App</h1><p class="subtitle">Connect your phone in 3 steps. Calls, recordings and the WhatsApp Queue then work from it.</p></div>'
        . '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('guide') . '#call-app') . '">Open Guide</a></div>';
    $problem = mycrms_phone_address_problem(home_url('/'));
    if ($problem !== '') {
        echo '<div class="guide-note" role="alert"><strong>' . esc_html($problem) . '</strong><br>Current address: <code>' . esc_html(home_url('/')) . '</code></div>';
    }

    echo '<section class="card step"><h2>1. Download the app</h2>' . mycrms_apk_block()
        . '<p class="muted">Allow “install unknown apps” for your browser once. Turn on call recording in the phone dialer (Phone → Settings → Call recording).</p>'
        . '<details><summary>iPhone, or no app needed?</summary><p class="muted">The CRM itself works in any phone browser.</p>'
        . '<p><button class="btn" type="button" data-install-app hidden>Install CRM app</button> '
        . '<span class="muted" data-install-hint>Android: Chrome menu → <strong>Install app</strong>. iPhone: Share → <strong>Add to Home Screen</strong>.</span></p></details></section>';

    echo '<section class="card step"><h2>2. Scan the QR code</h2>';
    if ($code !== '') {
        $link = 'mycrmapp://pair?server=' . rawurlencode(home_url('/')) . '&code=' . rawurlencode($code);
        $qr = mycrms_qr_svg($link, 'QR code to connect the phone app');
        if ($qr !== '') { echo '<figure class="qr-box">' . $qr . '<figcaption class="muted">In the app tap Scan QR code (or use the phone camera). Works once, for 15 minutes.</figcaption></figure>'; }
        echo '<p class="btn-row"><a class="btn" href="' . esc_url($link, ['mycrmapp']) . '">Open app and connect</a>'
            . '<button class="btn btn-ghost" type="button" data-share-title="Connect phone" data-share-url="' . esc_attr($link) . '" data-share-text="' . esc_attr('Connect your phone to ' . mycrms_app_name() . ' (valid 15 min, one use): ' . $link) . '">Share pairing link</button></p>'
            . '<details><summary>QR not working? Type it in the app</summary>'
            . '<label>Server address' . mycrms_help('app.server') . '<span class="secret-field"><input id="app-server" readonly value="' . esc_attr(home_url('/')) . '">'
            . '<button class="btn btn-ghost btn-small" type="button" data-copy-target="app-server">Copy</button></span></label>'
            . '<label>Pairing code' . mycrms_help('app.pairing') . '<span class="secret-field"><input id="app-code" readonly class="pair-code" value="' . esc_attr($code) . '">'
            . '<button class="btn btn-ghost btn-small" type="button" data-copy-target="app-code">Copy</button></span></label></details>';
    } else {
        echo '<p class="muted">Press the button to show your QR code.</p>';
    }
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="mycrms_pairing_code">';
    wp_nonce_field('mycrms_pairing_code');
    echo '<label>Phone name<input name="device_label" maxlength="60" placeholder="e.g. Ravi — Samsung A54"></label>';
    if ($level <= 2) {
        $opts = [];
        foreach (get_users(['role__in'=>['crm_owner','crm_manager','crm_team_leader','crm_sales','administrator'],'orderby'=>'display_name']) as $u) {
            // Same rule as the handler.
            if (($u->ID === $me && get_user_meta($u->ID, 'mycrm_active', true) !== '0') || mycrms_can_pair_for((int) $u->ID)) { $opts[$u->ID] = mycrms_person_name($u->display_name); }
        }
        echo '<label>Connect for user'; mycrms_select('for_user', $opts, (string) $me); echo '</label>';
    }
    echo '<button class="btn" type="submit">' . ($code !== '' ? 'Generate a new code' : 'Generate pairing code') . '</button></form></section>';

    echo '<section class="card step"><h2>3. Done</h2>';
    $waiting = $code === '' ? 0 : (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . mycrms_table('devices') . " WHERE pairing_code_hash=%s AND status='pending'", hash('sha256', $code)));
    if ($waiting) {
        $url = add_query_arg(['action'=>'mycrms_pair_status', 'device_id'=>$waiting, '_ajax_nonce'=>wp_create_nonce('mycrms_pair_status')], admin_url('admin-ajax.php'));
        echo '<p><span class="badge stage-attempted" id="pair-status" role="status" data-url="' . esc_attr($url) . '">Waiting for the phone…</span></p>'
            . '<script>(function(){var el=document.getElementById("pair-status"),n=0;function ask(){fetch(el.getAttribute("data-url"),{credentials:"same-origin",cache:"no-store"})'
            . '.then(function(r){return r.json();}).then(function(j){var s=j&&j.data&&j.data.status;'
            . 'if(s==="paired"){el.textContent="Phone connected ✓";el.className="badge status-available";setTimeout(function(){location.reload();},2000);}'
            . 'else if(s==="expired"){el.textContent="Code expired. Generate a new one.";}else{next();}}).catch(next);}'
            . 'function next(){if(++n<300){setTimeout(ask,3000);}}next();})();</script>';
    }
    $mine = array_filter($devices, static fn($d) => $d->status === 'active' && (int) $d->user_id === $me);
    foreach ($mine as $d) {
        $stale = !$d->last_seen_at || current_time('timestamp') - strtotime($d->last_seen_at) > HOUR_IN_SECONDS;
        echo '<p><strong>' . esc_html($d->name) . '</strong> <span class="badge ' . ($stale ? 'stage-attempted' : 'status-available') . '">' . ($stale ? 'Not seen recently' : 'Connected ✓') . '</span>'
            . '<br><small class="muted">Last seen ' . esc_html(mycrms_ago($d->last_seen_at)) . '</small></p>';
    }
    if (!$mine && !$waiting) { echo '<p class="muted">Your phone is not connected yet.</p>'; }
    echo '<p class="muted">In the app tap <strong>Allow</strong> for each permission, including <strong>Background sync</strong>. Then make a test call to a lead: it shows in <a href="' . esc_url(mycrms_url('calls')) . '">Call Reports</a> after <strong>Sync now</strong> (or about 15 minutes).</p>'
        . '<details><summary>What the permissions are for</summary><ul>'
        . '<li><strong>Call log</strong>: reads number, time and length of calls.</li>'
        . '<li><strong>Music and audio</strong> (or Files) and <strong>All files access</strong>: finds the recording file.</li>'
        . '<li><strong>Notifications</strong>: alerts you about new leads and follow-ups.</li>'
        . '<li><strong>Background sync</strong>: keeps uploading when the app is closed.</li></ul></details></section>';
}

/** Asked every few seconds by step 3 while a QR code is on screen. */
add_action('wp_ajax_mycrms_pair_status', function (): void {
    check_ajax_referer('mycrms_pair_status');
    if (mycrms_level() < 1 || mycrms_level() > 4 || mycrms_module_denied('call-app')) { wp_send_json_error([], 403); }
    global $wpdb;
    $d = $wpdb->get_row($wpdb->prepare('SELECT user_id, status, pairing_expires_at FROM ' . mycrms_table('devices') . ' WHERE id=%d', (int) ($_GET['device_id'] ?? 0)));
    if (!$d || !mycrms_can_revoke_device((int) $d->user_id)) { wp_send_json_error([], 404); }
    $status = $d->status === 'active' ? 'paired' : ($d->status === 'pending' && $d->pairing_expires_at > mycrms_now() ? 'waiting' : 'expired');
    wp_send_json_success(['status'=>$status]);
});

/** The CRM's name and logo, so the phone app and its home screen shortcut can follow them. */
function mycrms_phone_branding(): WP_REST_Response {
    $logo = '';
    $path = (int) get_option('mycrm_company_logo_id', 0) ? get_attached_file((int) get_option('mycrm_company_logo_id', 0)) : '';
    if ($path && is_file($path) && filesize($path) < 5 * MB_IN_BYTES && function_exists('imagecreatefromstring')) {
        $src = @imagecreatefromstring((string) file_get_contents($path));
        if ($src) {
            $size = 192; $w = imagesx($src); $h = imagesy($src); $scale = min($size / $w, $size / $h) * 0.8;
            $out = imagecreatetruecolor($size, $size);
            imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255)); // launchers need an opaque square
            imagecopyresampled($out, $src, (int) (($size - $w * $scale) / 2), (int) (($size - $h * $scale) / 2), 0, 0, (int) ($w * $scale), (int) ($h * $scale), $w, $h);
            ob_start(); imagepng($out); $logo = base64_encode((string) ob_get_clean());
        }
    }
    return new WP_REST_Response(['name'=>mycrms_app_name(), 'logo'=>$logo], 200);
}
