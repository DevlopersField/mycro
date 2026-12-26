<?php
/**
 * Call recordings on screen: the player, the Dashboard card, and phone sync health.
 * Upload and storage rules live in mycrm-standalone.php next to the device routes.
 */
if (!defined('ABSPATH')) { exit; }

/* ---------------- Player ---------------- */

/** Built from the stored file, so a changed domain or a move to https does not break old recordings. */
function mycrms_recording_src($call): string {
    return !empty($call->recording_file)
        ? admin_url('admin-post.php?action=mycrms_recording&call=' . (int) $call->id)
        : (string) $call->recording_url;
}

/** Audio player for one call row, or '' when there is nothing to play or the user may not play it. */
function mycrms_recording_player($call): string {
    if (mycrms_cap_denied('recordings')) { return ''; }
    $src = mycrms_recording_src($call);
    if ($src === '') { return ''; }
    $html = '<div class="rec-player"><audio controls preload="none" src="' . esc_url($src) . '"></audio>';
    $ext = strtolower(pathinfo((string) ($call->recording_file ?? ''), PATHINFO_EXTENSION));
    // Browsers cannot decode AMR (also the usual codec inside 3GP files), so always offer the file itself.
    if (in_array($ext, ['amr','awb','3gp','3gpp','3g2'], true)) {
        $html .= '<a class="btn btn-ghost btn-small" href="' . esc_url(add_query_arg('download', 1, $src)) . '">Download</a>'
            . '<small class="muted">If it does not play here, download it.</small>';
    }
    return $html . '</div>';
}

/* ---------------- Dashboard card ---------------- */

/** Newest calls with a recording, with the same visibility as Call Reports. */
function mycrms_dashboard_recordings(): void {
    if (mycrms_level() === 5 || mycrms_module_denied('calls') || mycrms_cap_denied('recordings')) { return; }
    global $wpdb;
    [$where, $args] = mycrms_call_where(mycrms_call_filters(['preset'=>'all','recording'=>'yes']));
    $sql = 'SELECT c.*, l.name lead_name FROM ' . mycrms_table('calls') . ' c JOIN ' . mycrms_table('leads')
        . " l ON l.id=c.lead_id WHERE $where ORDER BY c.called_at DESC, c.id DESC LIMIT 5";
    $rows = $wpdb->get_results($args ? $wpdb->prepare($sql, $args) : $sql);
    echo '<section class="card"><h2>Recent call recordings</h2>';
    if (!$rows) {
        echo '<p class="muted">No recordings yet. They appear here after the phone app uploads them. <a href="' . esc_url(mycrms_url('call-app')) . '">Check phone sync</a></p></section>';
        return;
    }
    foreach ($rows as $r) {
        echo '<div class="list-row"><div><a href="' . esc_url(mycrms_url('leads/' . $r->lead_id)) . '"><strong>' . esc_html(mycrms_person_name($r->lead_name)) . '</strong></a>'
            . '<small class="muted">' . esc_html(mycrms_dt($r->called_at)) . ' · ' . esc_html(mycrms_user_name((int) $r->user_id)) . ' · '
            . esc_html(mycrms_duration((float) $r->duration_seconds)) . '</small></div>' . mycrms_recording_player($r) . '</div>';
    }
    echo '<p><a class="btn btn-ghost btn-small" href="' . esc_url(mycrms_url('calls', ['preset'=>'all','recording'=>'yes'])) . '">All recordings</a></p></section>';
}

/* ---------------- Phone sync health ---------------- */

/** Per device id: rec_error, rec_error_at, call_error, call_error_at, ignored, app_status. */
function mycrms_sync_state(): array {
    return (array) get_option('mycrm_device_sync', []);
}
function mycrms_sync_save(int $device_id, array $set): void {
    $all = mycrms_sync_state();
    $all[$device_id] = array_merge((array) ($all[$device_id] ?? []), $set);
    update_option('mycrm_device_sync', $all, false);
}

/**
 * Notes what the phone's last request ended with, so the Owner can see why nothing arrives.
 * Only the CRM's own reason, the file type and the size are kept: no token, number, file name or content.
 */
add_filter('rest_post_dispatch', function ($response, $server, $request) {
    $routes = ['/mycrm/v1/devices/call-events'=>'call', '/mycrm/v1/devices/recordings/upload'=>'rec', '/mycrm/v1/devices/recordings/to-lead'=>'rec', '/mycrm/v1/devices/heartbeat'=>'beat'];
    $kind = $routes[$request->get_route()] ?? '';
    $token = (string) $request->get_header('X-CRM-Device-Token');
    if ($kind === '' || $token === '' || !$response instanceof WP_REST_Response) { return $response; }
    // Looked up by the token, never by _device_id: anyone can send that parameter, and this also runs for refused requests.
    global $wpdb;
    $device = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . mycrms_table('devices') . " WHERE token_hash=%s AND status='active'", hash('sha256', $token)));
    if (!$device) { return $response; }
    $data = (array) $response->get_data();
    $status = $response->get_status();
    if ($kind === 'beat') {
        // Optional: the app may send its own status line, for problems the server never sees (folder not found).
        $note = $request->get_param('app_status');
        if (is_string($note)) { mycrms_sync_save($device, ['app_status'=>mb_substr(sanitize_text_field($note), 0, 200)]); }
    } elseif ($status >= 400) {
        $why = (string) ($data['message'] ?? ('Error ' . $status));
        if ($kind === 'rec' && !empty($_FILES['file'])) {
            $ext = substr((string) preg_replace('/[^a-z0-9]/', '', strtolower(pathinfo((string) ($_FILES['file']['name'] ?? ''), PATHINFO_EXTENSION))), 0, 8);
            $why .= ' (file type: ' . ($ext !== '' ? $ext : 'none') . (empty($_FILES['file']['size']) ? '' : ', ' . size_format((int) $_FILES['file']['size'])) . ')';
        }
        mycrms_sync_save($device, [$kind . '_error'=>mb_substr(sanitize_text_field($why), 0, 250), $kind . '_error_at'=>mycrms_now()]);
    } elseif (!empty($data['ignored'])) {
        mycrms_sync_save($device, ['ignored'=>(int) (mycrms_sync_state()[$device]['ignored'] ?? 0) + 1]);
    } elseif (!empty(mycrms_sync_state()[$device][$kind . '_error'])) {
        mycrms_sync_save($device, [$kind . '_error'=>'', $kind . '_error_at'=>'']);
    }
    return $response;
}, 10, 3);

/** The phone app shows and searches the lead name of what it uploaded. Only a lead the phone's user may open. */
add_filter('rest_post_dispatch', function ($response, $server, $request) {
    if ($request->get_route() !== '/mycrm/v1/devices/recordings/upload' || !$response instanceof WP_REST_Response || $response->get_status() !== 200) { return $response; }
    $data = (array) $response->get_data();
    $uid = (int) $request->get_param('_device_user_id');
    if (($data['status'] ?? '') !== 'ok' || empty($data['call_id']) || !$uid) { return $response; }
    global $wpdb;
    $lead = mycrms_get_lead((int) $wpdb->get_var($wpdb->prepare('SELECT lead_id FROM ' . mycrms_table('calls') . ' WHERE id=%d', (int) $data['call_id'])));
    wp_set_current_user($uid);
    if ($lead && mycrms_can_access_lead($lead)) { $data['lead_name'] = mycrms_person_name($lead->name); $response->set_data($data); }
    return $response;
}, 11, 3);

/** One block per connected phone: what arrived, what did not, and why. */
function mycrms_sync_panel(array $devices): void {
    global $wpdb;
    $active = array_filter($devices, static fn($d) => $d->status === 'active');
    if (!$active) { return; }
    $state = mycrms_sync_state();
    echo '<section class="card" id="sync-status"><h2>Phone sync status</h2>';
    foreach ($active as $d) {
        $id = (int) $d->id; $uid = (int) $d->user_id; $s = (array) ($state[$id] ?? []);
        $n = $wpdb->get_row($wpdb->prepare('SELECT COUNT(*) calls, COALESCE(SUM(lead_id=0),0) unmatched, COALESCE(SUM(recording_file<>\'\'),0) recs,'
            . ' COALESCE(SUM(lead_id>0 AND duration_seconds>0),0) talked, MAX(created_at) last_call FROM ' . mycrms_table('calls') . ' WHERE device_id=%d', $id));
        $calls = (int) $n->calls; $recs = (int) $n->recs; $unmatched = (int) $n->unmatched; $ignored = (int) ($s['ignored'] ?? 0);
        $level = mycrms_user_level($uid);
        $hints = [];
        if ($level < 1 || $level > 4 || get_user_meta($uid, 'mycrm_active', true) === '0') { $hints[] = 'This user is switched off, so the CRM refuses everything from this phone.'; }
        elseif (mycrms_module_denied('call-app', $uid)) { $hints[] = 'The mobile app is turned off for this user (Features & Access).'; }
        if (!$d->last_seen_at || current_time('timestamp') - strtotime($d->last_seen_at) > HOUR_IN_SECONDS) {
            $hints[] = 'The phone has not contacted the CRM for over an hour. Open the app, tap Sync now, and set battery to Unrestricted.';
        }
        if (!$calls && !$ignored) { $hints[] = 'No calls received yet. In the app, allow the Call log permission, make a test call and tap Sync now.'; }
        elseif (!$recs && (int) $n->talked) { $hints[] = 'Calls arrive, but no recording has reached the CRM. Check that call recording is on in the dialer and that the app shows the correct recording folder.'; }
        if ($unmatched || $ignored) { $hints[] = ($unmatched + $ignored) . ' call(s) were with numbers that are not a lead this user can open. Recordings are kept only for lead calls. Add the number as a lead before you call.'; }
        echo '<div class="sync-phone"><p><strong>' . esc_html($d->name) . '</strong> <span class="muted">· ' . esc_html(mycrms_user_name($uid)) . '</span></p><dl class="apk-facts">';
        $facts = ['Last sync'=>mycrms_ago($d->last_seen_at), 'Calls received'=>$calls, 'Recordings received'=>$recs, 'Not a lead'=>$unmatched + $ignored,
            'Last call'=>$n->last_call ? mycrms_ago($n->last_call) : 'never'];
        foreach ($facts as $k => $v) { echo '<div><dt>' . esc_html($k) . '</dt><dd>' . esc_html((string) $v) . '</dd></div>'; }
        echo '</dl>';
        foreach (['rec_error'=>'Last recording refused', 'call_error'=>'Last call refused'] as $key => $label) {
            if (!empty($s[$key])) { echo '<p class="danger">' . esc_html($label . ' ' . mycrms_ago($s[$key . '_at'] ?? '') . ': ' . $s[$key]) . '</p>'; }
        }
        if (!empty($s['app_status'])) { echo '<p class="muted">Phone says: ' . esc_html($s['app_status']) . '</p>'; }
        foreach ($hints as $h) { echo '<p class="muted">' . esc_html($h) . '</p>'; }
        echo '</div>';
    }
    echo '<p class="muted">Largest recording this server accepts: ' . esc_html(size_format(mycrms_max_upload())) . '.</p></section>';
}
