<?php
/**
 * Huddle: a one-to-one call between two CRM users, with screen share and a pencil.
 * Sound, video and drawing go browser to browser (WebRTC). The server only introduces the two
 * browsers: it keeps the offer and the answer until the huddle ends. Nothing is recorded.
 *
 * Some mobile and office networks block a direct link. A relay (TURN) server fixes that; add it in wp-config.php:
 *   define('MYCRM_TURN_URL', 'turn:turn.example.com:3478');
 *   define('MYCRM_TURN_USER', 'name');
 *   define('MYCRM_TURN_PASS', 'secret');
 */
if (!defined('ABSPATH')) { exit; }

const MYCRMS_HUDDLE_RING = 60; // seconds a call rings; browsers and phones ask every 15 to 30
const MYCRMS_HUDDLE_GONE = 25; // seconds without a sign of life before a huddle counts as over

function mycrms_huddle_table(): string {
    global $wpdb;
    $table = mycrms_table('huddles');
    if (get_option('mycrm_huddle_db') !== '1') {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta("CREATE TABLE $table (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  caller_id BIGINT UNSIGNED NOT NULL,
  callee_id BIGINT UNSIGNED NOT NULL,
  status VARCHAR(10) NOT NULL,
  offer MEDIUMTEXT NULL,
  answer MEDIUMTEXT NULL,
  created_at INT UNSIGNED NOT NULL,
  updated_at INT UNSIGNED NOT NULL,
  PRIMARY KEY  (id),
  KEY callee (callee_id,status),
  KEY caller (caller_id,status)
) " . $wpdb->get_charset_collate() . ';');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) { update_option('mycrm_huddle_db', '1'); }
    }
    return $table;
}

/** Team members only. Channel Partners are outside the company, so they are not in huddles. */
function mycrms_huddle_allowed(int $uid): bool {
    return mycrms_team_allowed($uid, 'huddle');
}
function mycrms_chat_allowed(int $uid): bool { return mycrms_team_allowed($uid, 'chat'); }
/** $module: huddle or chat, as switched in Features & Access. */
function mycrms_team_allowed(int $uid, string $module): bool {
    $level = $uid > 0 && get_userdata($uid) ? mycrms_user_level($uid) : 0;
    return $level >= 1 && $level <= 4 && !mycrms_module_denied($module, $uid);
}
/** How often this person's browser and phone ask: live = all the time, sync = only on a page load or phone sync, off = never. */
function mycrms_team_mode(int $uid): string {
    if (!mycrms_huddle_allowed($uid) && !mycrms_chat_allowed($uid)) { return 'off'; }
    return empty(mycrms_access_config()['live_off']) ? 'live' : 'sync';
}

function mycrms_huddle_online(int $uid): bool {
    return time() - (int) get_user_meta($uid, 'mycrm_huddle_seen', true) < 150; // a background tab may be slowed to one request a minute
}

/** Is this person ringing or talking right now? */
function mycrms_huddle_busy(int $uid): bool {
    global $wpdb;
    $t = mycrms_huddle_table(); $now = time();
    return (bool) $wpdb->get_var($wpdb->prepare("SELECT id FROM $t WHERE (caller_id=%d OR callee_id=%d) AND status IN ('ringing','active') AND updated_at>%d LIMIT 1",
        $uid, $uid, $now - MYCRMS_HUDDLE_GONE));
}

/**
 * One request from the browser. Every path checks that $uid is one of the two people.
 * @return array ['error'=>...] or the reply.
 */
function mycrms_huddle_op(int $uid, string $op, array $in): array {
    global $wpdb;
    $calls = mycrms_huddle_allowed($uid);
    if (!$calls && $op !== 'incoming') { return ['error'=>'Not allowed.']; }
    $mode = mycrms_team_mode($uid);
    if ($mode === 'off') { return ['id'=>0, 'chat'=>['count'=>0, 'id'=>0], 'mode'=>$mode]; } // tells open pages and phones to stop asking
    $t = mycrms_huddle_table(); $now = time();
    $sdp = static function ($v): string { $v = is_string($v) ? $v : ''; return strlen($v) <= 60000 && str_starts_with($v, 'v=0') ? $v : ''; };

    if ($op === 'incoming') {
        if ($now - (int) get_user_meta($uid, 'mycrm_huddle_seen', true) >= 30) { update_user_meta($uid, 'mycrm_huddle_seen', $now); }
        $row = !$calls ? null : $wpdb->get_row($wpdb->prepare("SELECT id,caller_id FROM $t WHERE callee_id=%d AND status='ringing' AND created_at>%d AND updated_at>%d ORDER BY id DESC LIMIT 1",
            $uid, $now - MYCRMS_HUDDLE_RING, $now - MYCRMS_HUDDLE_GONE));
        $chat = mycrms_chat_allowed($uid) ? mycrms_chat_unread($uid) : ['count'=>0, 'id'=>0]; // the same request tells the page and the phone about new messages
        return $row ? ['id'=>(int) $row->id, 'from'=>mycrms_user_name((int) $row->caller_id), 'chat'=>$chat, 'mode'=>$mode] : ['id'=>0, 'chat'=>$chat, 'mode'=>$mode];
    }

    if ($op === 'start') {
        $to = (int) ($in['to'] ?? 0); $offer = $sdp($in['sdp'] ?? '');
        if ($to === $uid || !mycrms_huddle_allowed($to) || $offer === '') { return ['error'=>'This person cannot be called.']; }
        if (!mycrms_throttle('huddle_' . $uid, 30, 10 * MINUTE_IN_SECONDS)) { return ['error'=>'Too many huddles. Wait a few minutes.']; }
        $wpdb->query($wpdb->prepare("DELETE FROM $t WHERE created_at<%d", $now - DAY_IN_SECONDS));
        // My own earlier huddle (a closed window) is over.
        $wpdb->query($wpdb->prepare("UPDATE $t SET status='ended',offer=NULL,answer=NULL WHERE (caller_id=%d OR callee_id=%d) AND status IN ('ringing','active')", $uid, $uid));
        if (mycrms_huddle_busy($to)) { return ['error'=>mycrms_user_name($to) . ' is in another huddle.']; }
        $wpdb->insert($t, ['caller_id'=>$uid, 'callee_id'=>$to, 'status'=>'ringing', 'offer'=>$offer, 'created_at'=>$now, 'updated_at'=>$now]);
        return ['id'=>(int) $wpdb->insert_id];
    }

    $id = (int) ($in['id'] ?? 0);
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE id=%d AND (caller_id=%d OR callee_id=%d)", $id, $uid, $uid));
    if (!$row) { return ['error'=>'Huddle not found.']; }
    $live = in_array($row->status, ['ringing','active'], true);

    if ($op === 'offer') {
        if ((int) $row->callee_id !== $uid || $row->status !== 'ringing' || $now - (int) $row->created_at > MYCRMS_HUDDLE_RING
            || $now - (int) $row->updated_at >= MYCRMS_HUDDLE_GONE) { return ['error'=>'This huddle has ended.']; } // the caller's window is gone
        return ['sdp'=>(string) $row->offer, 'peer'=>mycrms_user_name((int) $row->caller_id)];
    }
    if ($op === 'answer') {
        $answer = $sdp($in['sdp'] ?? '');
        if ((int) $row->callee_id !== $uid || $row->status !== 'ringing' || $answer === '') { return ['error'=>'This huddle has ended.']; }
        // Only while it still rings: a second window, or a caller who just left, must not be overwritten.
        $done = $wpdb->update($t, ['status'=>'active', 'answer'=>$answer, 'updated_at'=>$now], ['id'=>$id, 'status'=>'ringing']);
        return $done === 1 ? ['ok'=>true] : ['error'=>'This huddle has ended.'];
    }
    if ($op === 'state') { // the sign of life from both windows
        if ($live && $row->status === 'ringing' && $now - (int) $row->created_at > MYCRMS_HUDDLE_RING) { $op = 'end'; $row->status = 'missed'; }
        else {
            // Only the caller keeps a ringing huddle alive.
            if ($live && ($row->status === 'active' || (int) $row->caller_id === $uid)) { $wpdb->update($t, ['updated_at'=>$now], ['id'=>$id]); }
            return ['status'=>$row->status, 'sdp'=>(int) $row->caller_id === $uid && $row->status === 'active' ? (string) $row->answer : ''];
        }
    }
    if ($op === 'decline') { // only a ringing huddle: a late "Decline" must not cut a call joined elsewhere
        if ((int) $row->callee_id === $uid) { $wpdb->update($t, ['status'=>'declined', 'offer'=>null, 'updated_at'=>$now], ['id'=>$id, 'status'=>'ringing']); }
        return ['ok'=>true];
    }
    if ($op === 'end') {
        $status = $row->status === 'missed' ? 'missed' : ((int) $row->callee_id === $uid && $row->status === 'ringing' ? 'declined' : 'ended');
        if ($live || $row->status === 'missed') { $wpdb->update($t, ['status'=>$status, 'offer'=>null, 'answer'=>null, 'updated_at'=>$now], ['id'=>$id]); }
        return ['status'=>$status];
    }
    return ['error'=>'Unknown request.'];
}

add_action('wp_ajax_mycrms_huddle', function (): void {
    if (!wp_verify_nonce(mycrms_request_text($_POST, '_wpnonce'), 'mycrms_huddle')) { wp_send_json_error('Refresh the page and try again.', 403); }
    $in = ['to'=>(int) ($_POST['to'] ?? 0), 'id'=>(int) ($_POST['id'] ?? 0),
        'sdp'=>isset($_POST['sdp']) && is_string($_POST['sdp']) ? wp_unslash($_POST['sdp']) : '']; // checked in mycrms_huddle_op
    $out = mycrms_huddle_op(get_current_user_id(), mycrms_request_key($_POST, 'op', ''), $in);
    isset($out['error']) ? wp_send_json_error($out['error']) : wp_send_json_success($out);
});

/** Settings for assets/js/huddle.js. */
function mycrms_huddle_config(): array {
    $ice = [['urls'=>'stun:stun.l.google.com:19302']];
    if (defined('MYCRM_TURN_URL')) {
        $ice[] = ['urls'=>(string) MYCRM_TURN_URL, 'username'=>defined('MYCRM_TURN_USER') ? (string) MYCRM_TURN_USER : '',
            'credential'=>defined('MYCRM_TURN_PASS') ? (string) MYCRM_TURN_PASS : ''];
    }
    $me = get_current_user_id(); $live = mycrms_team_mode($me) === 'live';
    return ['ajax'=>admin_url('admin-ajax.php'), 'nonce'=>wp_create_nonce('mycrms_huddle'), 'url'=>mycrms_url('huddle'), 'ice'=>$ice, 'user'=>$me,
        'live'=>$live, 'now'=>$live ? null : mycrms_huddle_op($me, 'incoming', [])]; // not live: the page brings the answer, so it need not ask
}

function mycrms_huddle_script(): void {
    echo '<script>window.MYCRM_HUDDLE=' . wp_json_encode(mycrms_huddle_config(), JSON_HEX_TAG | JSON_HEX_AMP) . ';</script>'
        . '<script defer src="' . esc_url(MYCRMS_URL . 'assets/js/huddle.js?ver=' . MYCRMS_VERSION . '.' . (int) @filemtime(MYCRMS_PATH . 'assets/js/huddle.js')) . '"></script>';
}

/** The "Huddle" pill: green dot when the person is in the CRM now. */
function mycrms_huddle_button(int $id, string $name, bool $chat = true): string {
    $me = get_current_user_id();
    $chat = $chat && mycrms_chat_allowed($me) && mycrms_chat_allowed($id);
    $call = mycrms_huddle_allowed($me) && mycrms_huddle_allowed($id);
    if (!$chat && !$call) { return ''; }
    $online = mycrms_huddle_online($id);
    $tip = $online ? 'Start a huddle with ' . $name : $name . ' is offline and may not hear it ring';
    $link = $chat ? '<a class="hud-call" href="' . esc_url(mycrms_url('chat', ['with'=>$id])) . '" aria-label="' . esc_attr('Chat with ' . $name) . '">' . mycrms_icon('message') . '<span>Chat</span></a>' : '';
    if (!$call) { return '<span class="hud-acts">' . $link . '</span>'; }
    return '<span class="hud-acts">' . $link . '<button type="button" class="hud-call' . ($online ? ' on' : '') . '" data-huddle="' . $id . '" title="' . esc_attr($tip) . '" aria-label="' . esc_attr($tip) . '">'
        . mycrms_icon('headphones') . '<span>Huddle</span></button></span>';
}

/** /crm/huddle : pick a teammate. */
function mycrms_page_huddle(): void {
    $me = get_current_user_id();
    echo '<div class="page-head"><div><h1>Huddle</h1><p class="subtitle">Talk with a teammate, share your screen and draw on it.</p></div></div>';
    if (!mycrms_huddle_allowed($me)) { echo '<section class="card"><p>Huddles are for team members.</p></section>'; return; }
    $people = [];
    foreach (get_users(['fields'=>['ID']]) as $u) {
        $id = (int) $u->ID;
        if ($id !== $me && mycrms_huddle_allowed($id)) { $people[] = [mycrms_huddle_online($id), mycrms_person_name(mycrms_user_name($id)), $id]; }
    }
    usort($people, static fn($a, $b) => ($b[0] <=> $a[0]) ?: strcasecmp($a[1], $b[1]));
    echo '<section class="card hud-list">';
    if (!$people) { echo '<p class="muted">No teammates yet. Add people on the Team page.</p></section>'; return; }
    if (count($people) > 8) { echo '<input type="search" class="hud-find" placeholder="Find a teammate" aria-label="Find a teammate">'; }
    foreach ($people as [$online, $name, $id]) {
        echo '<div class="hud-person">' . mycrms_avatar_html(get_userdata($id), 40) . '<span class="hud-name"><strong>' . esc_html($name)
            . '</strong><small class="muted"><span class="hud-dot' . ($online ? ' on' : '') . '" aria-hidden="true"></span>' . ($online ? 'Online' : 'Offline') . '</small></span>'
            . mycrms_huddle_button($id, $name) . '</div>';
    }
    echo '<p class="muted">They hear it ring when the CRM is open, or when "Ring this phone" is on in the phone app.</p></section>';
}

/** The huddle window itself (?to=user or ?join=huddle): no side menu, so browsing the CRM does not drop the call. */
function mycrms_huddle_window(): void {
    $to = (int) ($_GET['to'] ?? 0); $join = (int) ($_GET['join'] ?? 0);
    mycrms_head('Huddle');
    $button = static fn(string $id, string $label, string $icon, string $class = '') => '<button type="button" class="hud-btn ' . $class . '" id="' . $id . '" aria-pressed="false">'
        . mycrms_icon($icon) . '<span>' . esc_html($label) . '</span></button>';
    echo '<main class="hud" id="crm-main" data-to="' . $to . '" data-join="' . $join . '" data-peer="' . esc_attr($to && mycrms_huddle_allowed($to) ? mycrms_person_name(mycrms_user_name($to)) : '') . '">'
        . '<header class="hud-head"><strong id="hud-peer">Huddle</strong><span id="hud-status" role="status">Starting…</span></header>'
        . '<div class="hud-stage" id="hud-stage"><div class="hud-idle" id="hud-idle"></div>'
        . '<video id="hud-screen" autoplay playsinline muted hidden></video><canvas id="hud-ink" hidden aria-label="Drawing on the shared screen"></canvas>'
        . '<div class="hud-cams"><video id="hud-them" autoplay playsinline hidden></video><video id="hud-me" autoplay playsinline muted hidden></video></div></div>'
        . '<div class="hud-pens" id="hud-pens" hidden role="toolbar" aria-label="Pencil">';
    foreach (['#e11d48'=>'Red','#f59e0b'=>'Yellow','#16a34a'=>'Green','#2563eb'=>'Blue'] as $hex => $name) {
        echo '<button type="button" class="hud-color" data-color="' . esc_attr($hex) . '" style="background:' . esc_attr($hex) . '" aria-label="' . esc_attr($name) . ' pencil"></button>';
    }
    echo '<button type="button" class="btn btn-small btn-ghost" id="hud-clear">Clear drawing</button></div>'
        . '<audio id="hud-audio" autoplay></audio><nav class="hud-bar" aria-label="Huddle controls">'
        . $button('hud-mic', 'Mute', 'mic') . $button('hud-cam', 'Video', 'video') . $button('hud-share', 'Share screen', 'screen')
        . $button('hud-draw', 'Pencil', 'edit') . $button('hud-leave', 'Leave', 'phone', 'leave') . '</nav></main>';
    mycrms_huddle_script();
    echo '</body></html>';
}

/* The phone app asks whether to ring (GET devices/huddle) and can decline. Joining happens on the CRM page. */
function mycrms_huddle_register_routes(callable $auth): void {
    register_rest_route('mycrm/v1', '/devices/huddle', ['methods'=>'GET', 'permission_callback'=>$auth,
        'callback'=>static function (WP_REST_Request $req) {
            // A cached "nobody is calling" would stop the phone ringing (LiteSpeed caches REST by default).
            nocache_headers();
            if (!headers_sent()) { header('X-LiteSpeed-Cache-Control: no-cache'); }
            do_action('litespeed_control_set_nocache', 'huddle ring');
            $out = mycrms_huddle_op((int) $req->get_param('_device_user_id'), 'incoming', []);
            if (isset($out['error'])) { return ['id'=>0]; }
            if (!empty($out['chat']['id'])) { $out['chat']['url'] = add_query_arg('with', (int) $out['chat']['peer'], mycrms_url('chat')); }
            if ($out['id']) { $out['url'] = add_query_arg('join', (int) $out['id'], mycrms_url('huddle')); }
            return $out;
        }]);
    register_rest_route('mycrm/v1', '/devices/huddle/decline', ['methods'=>'POST', 'permission_callback'=>$auth,
        'callback'=>static function (WP_REST_Request $req) {
            $out = mycrms_huddle_op((int) $req->get_param('_device_user_id'), 'decline', ['id'=>(int) $req->get_param('id')]);
            return ['status'=>isset($out['error']) ? 'error' : 'ok'];
        }]);
}
