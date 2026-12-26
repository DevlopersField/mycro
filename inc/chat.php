<?php
/**
 * Team chat: one-to-one text messages between CRM users, with sent and seen marks.
 * "Clear chat" hides the messages for the person who clears; a message both sides cleared is deleted.
 */
if (!defined('ABSPATH')) { exit; }

function mycrms_chat_table(): string {
    global $wpdb;
    $table = mycrms_table('dm');
    if (get_option('mycrm_dm_db') !== '1') {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta("CREATE TABLE $table (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  from_id BIGINT UNSIGNED NOT NULL,
  to_id BIGINT UNSIGNED NOT NULL,
  body TEXT NOT NULL,
  created_at INT UNSIGNED NOT NULL,
  seen_at INT UNSIGNED NOT NULL DEFAULT 0,
  del_from TINYINT UNSIGNED NOT NULL DEFAULT 0,
  del_to TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY inbox (to_id,seen_at),
  KEY pair (from_id,to_id,id)
) " . $wpdb->get_charset_collate() . ';');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) { update_option('mycrm_dm_db', '1'); }
    }
    return $table;
}

/** Unread messages for the badge and the notification: how many, and the newest one. */
function mycrms_chat_unread(int $uid): array {
    global $wpdb;
    $t = mycrms_chat_table();
    $row = $wpdb->get_row($wpdb->prepare("SELECT COUNT(*) AS n, MAX(id) AS last FROM $t WHERE to_id=%d AND seen_at=0 AND del_to=0", $uid));
    if (!$row || !$row->n) { return ['count'=>0, 'id'=>0]; }
    $m = $wpdb->get_row($wpdb->prepare("SELECT from_id, body FROM $t WHERE id=%d", $row->last));
    return ['count'=>(int) $row->n, 'id'=>(int) $row->last, 'peer'=>(int) $m->from_id,
        'from'=>mycrms_user_name((int) $m->from_id), 'text'=>mb_substr((string) $m->body, 0, 120)];
}

/** One request from the browser. Every query is limited to messages between $uid and one teammate. */
function mycrms_chat_op(int $uid, string $op, array $in): array {
    global $wpdb;
    if (!mycrms_chat_allowed($uid)) { return ['error'=>'Not allowed.']; }
    $t = mycrms_chat_table(); $now = time();
    $peer = (int) ($in['peer'] ?? 0);
    if ($peer === $uid || !mycrms_chat_allowed($peer)) { return ['error'=>'This person cannot be messaged.']; }

    if ($op === 'send') {
        $body = trim((string) preg_replace('/[\x00-\x09\x0B-\x1F\x7F\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '',
            wp_check_invalid_utf8((string) ($in['body'] ?? '')))); // no control or direction-override characters; joiners stay (Hindi, emoji)
        if ($body === '') { return ['error'=>'Type a message.']; }
        if (mb_strlen($body) > 2000) { return ['error'=>'Message is too long (2000 characters at most).']; }
        if (!mycrms_throttle('dm_' . $uid, 60, MINUTE_IN_SECONDS)) { return ['error'=>'Too many messages. Wait a minute.']; }
        $wpdb->insert($t, ['from_id'=>$uid, 'to_id'=>$peer, 'body'=>$body, 'created_at'=>$now]);
        return $wpdb->insert_id ? ['id'=>(int) $wpdb->insert_id] : ['error'=>'Message not sent. Try again.'];
    }
    if ($op === 'thread') {
        if (!empty($in['seen'])) { // only when the chat is really on screen
            $wpdb->query($wpdb->prepare("UPDATE $t SET seen_at=%d WHERE to_id=%d AND from_id=%d AND seen_at=0", $now, $uid, $peer));
        }
        // Nothing new since the browser's last look: answer with one small query and no messages.
        $sig = implode(':', (array) $wpdb->get_row($wpdb->prepare("SELECT COUNT(*), COALESCE(MAX(id),0), COALESCE(SUM(seen_at>0),0) FROM $t
            WHERE (from_id=%d AND to_id=%d AND del_from=0) OR (from_id=%d AND to_id=%d AND del_to=0)", $uid, $peer, $peer, $uid), ARRAY_N));
        if (($in['have'] ?? '') === $sig) { return ['same'=>true, 'live'=>mycrms_team_mode($uid) === 'live', 'online'=>mycrms_huddle_online($peer)]; }
        $rows = $wpdb->get_results($wpdb->prepare("SELECT id,from_id,body,created_at,seen_at FROM $t
            WHERE (from_id=%d AND to_id=%d AND del_from=0) OR (from_id=%d AND to_id=%d AND del_to=0) ORDER BY id DESC LIMIT 200", $uid, $peer, $peer, $uid));
        $messages = [];
        foreach (array_reverse($rows) as $m) {
            $messages[] = ['id'=>(int) $m->id, 'mine'=>(int) $m->from_id === $uid, 'text'=>(string) $m->body,
                'at'=>(int) $m->created_at, 'seen'=>(int) $m->seen_at > 0];
        }
        return ['sig'=>$sig, 'messages'=>$messages, 'live'=>mycrms_team_mode($uid) === 'live', 'online'=>mycrms_huddle_online($peer)];
    }
    if ($op === 'clear') {
        $wpdb->query($wpdb->prepare("UPDATE $t SET del_from=1 WHERE from_id=%d AND to_id=%d", $uid, $peer));
        $wpdb->query($wpdb->prepare("UPDATE $t SET del_to=1, seen_at=IF(seen_at=0,%d,seen_at) WHERE to_id=%d AND from_id=%d", $now, $uid, $peer));
        $wpdb->query("DELETE FROM $t WHERE del_from=1 AND del_to=1");
        return ['ok'=>true];
    }
    return ['error'=>'Unknown request.'];
}

add_action('wp_ajax_mycrms_chat', function (): void {
    if (!wp_verify_nonce(mycrms_request_text($_POST, '_wpnonce'), 'mycrms_chat')) { wp_send_json_error('Refresh the page and try again.', 403); }
    $in = ['peer'=>(int) ($_POST['peer'] ?? 0), 'seen'=>!empty($_POST['seen']), 'have'=>mycrms_request_text($_POST, 'have'),
        'body'=>isset($_POST['body']) && is_string($_POST['body']) ? wp_unslash($_POST['body']) : '']; // checked in mycrms_chat_op
    $out = mycrms_chat_op(get_current_user_id(), mycrms_request_key($_POST, 'op', ''), $in);
    isset($out['error']) ? wp_send_json_error($out['error']) : wp_send_json_success($out);
});

/** /crm/chat : people on the left, the conversation on the right. */
function mycrms_page_chat(): void {
    global $wpdb;
    $me = get_current_user_id();
    if (!mycrms_chat_allowed($me)) { echo '<section class="card"><p>Chat is for team members.</p></section>'; return; }
    $t = mycrms_chat_table();
    $with = (int) ($_GET['with'] ?? 0);
    if ($with === $me || !mycrms_chat_allowed($with)) { $with = 0; }
    $people = [];
    foreach (get_users(['fields'=>['ID']]) as $u) {
        $id = (int) $u->ID;
        if ($id === $me || !mycrms_chat_allowed($id)) { continue; }
        $last = $wpdb->get_row($wpdb->prepare("SELECT id,body FROM $t WHERE (from_id=%d AND to_id=%d AND del_from=0) OR (from_id=%d AND to_id=%d AND del_to=0) ORDER BY id DESC LIMIT 1", $me, $id, $id, $me));
        $unread = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE to_id=%d AND from_id=%d AND seen_at=0 AND del_to=0", $me, $id));
        $people[] = ['id'=>$id, 'name'=>mycrms_person_name(mycrms_user_name($id)), 'last'=>$last ? (int) $last->id : 0,
            'text'=>$last ? (string) $last->body : '', 'unread'=>$unread, 'online'=>mycrms_huddle_online($id)];
    }
    usort($people, static fn($a, $b) => ($b['last'] <=> $a['last']) ?: strcasecmp($a['name'], $b['name']));
    echo '<div class="chat' . ($with ? ' open' : '') . '" data-with="' . $with . '" data-ajax="' . esc_url(admin_url('admin-ajax.php')) . '" data-nonce="' . esc_attr(wp_create_nonce('mycrms_chat')) . '">'
        . '<aside class="chat-people card"><h1>Chat</h1>';
    if (!$people) { echo '<p class="muted">No teammates yet. Add people on the Team page.</p>'; }
    $current = null;
    foreach ($people as $p) {
        if ($p['id'] === $with) { $current = $p; }
        echo '<a class="chat-person' . ($p['id'] === $with ? ' active' : '') . '" data-peer="' . $p['id'] . '" href="' . esc_url(mycrms_url('chat', ['with'=>$p['id']])) . '">'
            . mycrms_avatar_html(get_userdata($p['id']), 40) . '<span class="chat-who"><strong>' . esc_html($p['name']) . ($p['online'] ? '<i class="hud-dot on" title="Online"></i>' : '')
            . '</strong><small class="muted">' . esc_html($p['text'] !== '' ? mb_substr($p['text'], 0, 40) : 'No messages yet') . '</small></span>'
            . ($p['unread'] ? '<span class="chat-unread">' . $p['unread'] . '</span>' : '') . '</a>';
    }
    echo '</aside><section class="chat-room card">';
    if (!$current) {
        echo '<p class="chat-empty muted">Pick a teammate to start chatting.</p>';
    } else {
        echo '<header class="chat-head"><a class="icon-btn chat-back" href="' . esc_url(mycrms_url('chat')) . '" aria-label="Back to people">' . mycrms_icon('chevron-left') . '</a>'
            . '<span class="chat-who"><strong>' . esc_html($current['name']) . '</strong><small class="muted" id="chat-online">' . ($current['online'] ? 'Online' : 'Offline') . '</small></span>'
            . mycrms_huddle_button($current['id'], $current['name'], false)
            . '<button type="button" class="btn btn-small btn-ghost" id="chat-refresh"' . (mycrms_team_mode($me) === 'live' ? ' hidden' : '') . '>Refresh</button>'
            . '<button type="button" class="btn btn-small btn-ghost" id="chat-clear">Clear chat</button></header>'
            . '<div class="chat-log" id="chat-log" role="log" aria-live="polite" aria-label="Messages"></div>'
            . '<form class="chat-form" id="chat-form"><label class="sr-only" for="chat-text">Message</label>'
            . '<textarea id="chat-text" rows="1" maxlength="2000" placeholder="Type a message" enterkeyhint="send" required></textarea>'
            . '<button class="btn" type="submit">Send</button></form><p class="chat-error" id="chat-error" role="alert" hidden></p>';
    }
    echo '</section></div><script defer src="' . esc_url(MYCRMS_URL . 'assets/js/chat.js?ver=' . MYCRMS_VERSION . '.' . (int) @filemtime(MYCRMS_PATH . 'assets/js/chat.js')) . '"></script>';
}
