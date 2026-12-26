<?php
/**
 * WhatsApp Chatbot screens: /crm/chatbot/ (Inbox, Test, Train, Setup, Report) and its Guide section. Knowledge and Improver are in inc/bot-improve.php.
 *
 * The engine lives in inc/bot.php. This file only shows data, saves the owner's choices and calls the engine.
 * No secret is shown or saved here: WhatsApp credentials are in WhatsApp Setup (inc/wa-wizard.php).
 */
if (!defined('ABSPATH')) { exit; }

require_once __DIR__ . '/bot-improve.php';

const MYCRMS_BOT_LANGS = ['en'=>'English','hi'=>'Hindi','hinglish'=>'Hinglish'];

/* ---------------- Permissions and helpers ---------------- */

/** Tabs this user may open. Train and Report are for the Owner and Managers, the rest for the Owner. */
function mycrms_bot_tabs(): array {
    $level = mycrms_level();
    $tabs = ['inbox'=>'Inbox','test'=>'Test'];
    if ($level <= 2) { $tabs['train'] = 'Train'; }
    if ($level === 1) { $tabs += ['know'=>'Bot Knowledge','improve'=>'Talk Improver','setup'=>'Setup']; }
    if ($level <= 2) { $tabs['report'] = 'Report'; }
    return $tabs;
}

/** First lines of every POST handler: nonce, engine present, role level and module. */
function mycrms_bot_guard(string $action, int $max_level = 4): void {
    mycrms_check_nonce($action);
    if (mycrms_level() > $max_level || mycrms_module_denied('chatbot')) { wp_die('You do not have access to that action.', '', 403); }
    if (!function_exists('mycrms_bot_config')) { wp_die('The chatbot engine is not installed.'); }
}

function mycrms_bot_form(string $action, string $class = '', string $attrs = ''): void {
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"' . ($class !== '' ? ' class="' . esc_attr($class) . '"' : '') . $attrs . '>'
        . '<input type="hidden" name="action" value="' . esc_attr($action) . '">';
    wp_nonce_field($action, '_wpnonce', false);
}

/** Chats this user may see, as SQL. Needs the aliases c (chats) and l (leads, LEFT JOIN). */
function mycrms_bot_scope(): array {
    if (mycrms_level() <= 2 && mycrms_access_scope() === null) { return ['1=1', []]; }
    [$where, $args] = mycrms_scope_where('l');
    $args[] = get_current_user_id();
    return ["((l.id IS NOT NULL AND $where) OR (l.id IS NULL AND c.assigned_to=%d))", $args];
}
function mycrms_bot_from(): string {
    return ' FROM ' . mycrms_table('bot_chats') . ' c LEFT JOIN ' . mycrms_table('leads') . ' l ON l.id=c.lead_id';
}
/** wpdb::prepare() complains when there is nothing to prepare. */
function mycrms_bot_sql(string $sql, array $args): string {
    global $wpdb;
    return $args ? $wpdb->prepare($sql, $args) : $sql;
}

function mycrms_bot_get_chat(int $id) {
    global $wpdb;
    $chat = $id > 0 ? $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('bot_chats') . ' WHERE id=%d', $id)) : null;
    return $chat && mycrms_bot_chat_access($chat) ? $chat : null;
}

/** Why this user cannot reply in this chat, or '' when a reply is possible. Used by the screen and the handler. */
function mycrms_bot_reply_block($chat, $lead): string {
    if (mycrms_is_caller() || mycrms_cap_denied('whatsapp')) { return 'Your access does not include sending WhatsApp messages.'; }
    if (mycrms_bot_opted_out($chat, $lead)) { return 'This customer asked to stop messages. You cannot reply here.'; }
    if (!mycrms_whatsapp_connected()) { return 'WhatsApp is not connected yet. The Owner can connect it in WhatsApp Setup.'; }
    if ((int) mycrms_bot_window_left($chat) <= 0) { return 'Reply closed. WhatsApp allows free replies only for 24 hours after the customer’s last message. Wait for a new message, or call them.'; }
    return '';
}

function mycrms_bot_status_badge(string $status): string {
    [$class, $text] = ['bot'=>['status-available','Bot replies'],'human'=>['status-rented','Person replies'],'paused'=>['','Paused']][$status] ?? ['','Unknown'];
    return '<span class="badge ' . esc_attr($class) . '">' . esc_html($text) . '</span>';
}
/** Today: only the time. Older: the date. */
function mycrms_bot_time(?string $at): string {
    if (!$at) { return ''; }
    $full = mycrms_dt($at);
    return str_starts_with($at, current_time('Y-m-d')) ? trim((string) (explode(',', $full)[1] ?? $full)) : trim(explode(',', $full)[0]);
}
function mycrms_bot_name($chat): string { return trim((string) $chat->name) !== '' ? (string) $chat->name : (string) $chat->phone; }

/* ---------------- Page ---------------- */

function mycrms_page_chatbot(array $parts): void {
    $tabs = mycrms_bot_tabs();
    $tab = (string) ($parts[1] ?? '') ?: 'inbox';
    if (!isset($tabs[$tab])) { mycrms_notice_redirect('chatbot', 'You do not have access to that screen.', true); }
    if (!function_exists('mycrms_bot_config') || !function_exists('mycrms_bot_handle') || get_option('mycrm_bot_db') !== '1') {
        echo '<div class="page-head"><h1>WhatsApp Chatbot</h1></div><section class="card empty-state"><p>The chatbot is not ready yet. Reload this page in a minute.</p></section>';
        return;
    }
    $chat = null;
    if ($tab === 'inbox' && !empty($_GET['chat'])) {
        $chat = mycrms_bot_get_chat(absint($_GET['chat']));
        if (!$chat) { mycrms_notice_redirect('chatbot', 'That chat was not found, or it belongs to someone else.', true); }
    }
    $on = !empty(mycrms_bot_config()['enabled']);
    echo '<div class="bot-page' . ($chat ? ' has-chat' : '') . '"><div class="page-head"><div><h1>WhatsApp Chatbot</h1><p class="subtitle">Answers customers from your CRM.</p></div>'
        . '<div class="btn-row"><span class="badge ' . ($on ? 'status-available' : 'status-sold') . '">' . ($on ? 'Bot is ON' : 'Bot is OFF') . '</span>' . mycrms_wizard_link('WhatsApp Setup', 'btn btn-ghost') . '</div></div><nav class="tabs" aria-label="Chatbot sections">';
    foreach ($tabs as $key => $label) {
        echo '<a' . ($key === $tab ? ' class="active" aria-current="page"' : '') . ' href="' . esc_url(mycrms_url('chatbot' . ($key === 'inbox' ? '' : '/' . $key))) . '">' . esc_html($label) . '</a>';
    }
    echo '</nav>';
    switch ($tab) {
        case 'test': mycrms_bot_tab_test(); break;
        case 'train': mycrms_bot_tab_train(); break;
        case 'know': mycrms_bot_tab_know(); break;
        case 'improve': mycrms_bot_tab_improve(); break;
        case 'setup': mycrms_bot_tab_setup(); break;
        case 'report': mycrms_bot_tab_report(); break;
        default: mycrms_bot_tab_inbox($chat);
    }
    echo '</div><script>document.querySelectorAll(".bot-page>.tabs .active,.bot-chips .on").forEach(function(a){var p=a.parentNode;p.scrollLeft=a.offsetLeft-p.offsetLeft-(p.clientWidth-a.offsetWidth)/2;});</script>';
}

/* ---------------- Inbox ---------------- */

function mycrms_bot_tab_inbox($chat): void {
    global $wpdb;
    if ($chat && (int) $chat->unread > 0) {
        $wpdb->update(mycrms_table('bot_chats'), ['unread'=>0], ['id'=>(int) $chat->id]);
        $chat->unread = 0;
    }
    $filter = mycrms_request_key($_GET, 'f');
    $filters = [''=>['All',''],'unread'=>['Unread',' AND c.unread>0'],'human'=>['Needs a person'," AND c.status='human'"]];
    if (!isset($filters[$filter])) { $filter = ''; }
    $per = 50; $page = max(1, absint($_GET['pg'] ?? 1));
    [$where, $args] = mycrms_bot_scope();
    $rows = (array) $wpdb->get_results(mycrms_bot_sql('SELECT c.*' . mycrms_bot_from() . " WHERE $where" . $filters[$filter][1]
        . ' ORDER BY COALESCE(c.last_at,c.created_at) DESC, c.id DESC LIMIT ' . ($per + 1) . ' OFFSET ' . (($page - 1) * $per), $args));
    $more = count($rows) > $per;
    $rows = array_filter(array_slice($rows, 0, $per), 'mycrms_bot_chat_access');
    $lead = $chat && (int) $chat->lead_id ? mycrms_get_lead((int) $chat->lead_id) : null;
    if ($lead && !mycrms_can_access_lead($lead)) { $lead = null; }

    echo '<div class="bot-inbox' . ($lead ? ' with-lead' : '') . '"><section class="card bot-list" aria-label="Chats"><div class="bot-filter">';
    foreach ($filters as $key => $f) {
        echo '<a' . ($key === $filter ? ' class="on" aria-current="true"' : '') . ' href="' . esc_url(mycrms_url('chatbot', $key === '' ? [] : ['f'=>$key])) . '">' . esc_html($f[0]) . '</a>';
    }
    echo '</div><div class="bot-rows">';
    if (!$rows) {
        echo '<div class="empty-state"><p>' . ($filter === '' ? 'No chats yet. A chat appears here when a customer sends a WhatsApp message to your business number.' : 'Nothing here.') . '</p>'
            . ($filter === '' ? '<p><a class="btn btn-ghost" href="' . esc_url(mycrms_url('chatbot/test')) . '">Try the bot now</a></p>' : '') . '</div>';
    }
    foreach ($rows as $r) {
        $link = array_filter(['chat'=>(int) $r->id,'f'=>$filter,'pg'=>$page > 1 ? $page : 0]);
        echo '<div class="bot-row' . ((int) $r->unread ? ' unread' : '') . ($chat && (int) $chat->id === (int) $r->id ? ' on' : '') . '"><div class="bot-row-top"><a class="bot-open" href="' . esc_url(mycrms_url('chatbot', $link)) . '">'
            . esc_html(mycrms_bot_name($r)) . '</a><time>' . esc_html(mycrms_bot_time($r->last_at)) . '</time></div><span class="bot-last">' . esc_html(mb_substr((string) $r->last_text, 0, 120)) . '</span>'
            . '<div class="bot-tags">' . mycrms_bot_status_badge((string) $r->status) . '<span class="badge">' . esc_html(MYCRMS_BOT_LANGS[$r->lang] ?? 'English') . '</span>'
            . ((int) $r->lead_id ? '<a href="' . esc_url(mycrms_url('leads/' . (int) $r->lead_id)) . '">Lead</a>' : '')
            . ((int) $r->unread ? '<span class="bot-unread">' . (int) $r->unread . '<span class="sr-only"> unread</span></span>' : '') . '</div></div>';
    }
    echo '</div>';
    if ($page > 1 || $more) {
        $base = $filter === '' ? [] : ['f'=>$filter];
        echo '<div class="bot-filter">' . ($page > 1 ? '<a href="' . esc_url(mycrms_url('chatbot', $base + ['pg'=>$page - 1])) . '">Newer</a>' : '')
            . ($more ? '<a href="' . esc_url(mycrms_url('chatbot', $base + ['pg'=>$page + 1])) . '">Older</a>' : '') . '</div>';
    }
    echo '</section>';

    if ($chat) { mycrms_bot_chat_view($chat, $lead); }
    else { echo '<section class="card empty-state bot-pick"><p>Choose a chat to read it and reply.</p></section>'; }
    echo '</div>';
    // New messages: reload quietly, but never while someone is typing or reading older messages.
    echo '<script>(function(){var m=document.querySelector(".bot-msgs");if(m)m.scrollTop=m.scrollHeight;'
        . 'setInterval(function(){var t=document.querySelector(".bot-reply textarea");'
        . 'if(document.hidden||(t&&(t.value!==""||document.activeElement===t))||document.querySelector("dialog[open],.more-sheet.open"))return;'
        . 'if(m&&m.scrollHeight-m.scrollTop-m.clientHeight>80)return;location.reload();},30000);})();</script>';
}

function mycrms_bot_chat_view($chat, $lead): void {
    global $wpdb;
    $id = (int) $chat->id;
    $messages = array_reverse((array) $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mycrms_table('bot_messages') . ' WHERE chat_id=%d ORDER BY id DESC LIMIT 200', $id)));
    echo '<section class="card bot-chat" aria-label="Chat"><header class="bot-chat-head"><a class="bot-back" href="' . esc_url(mycrms_url('chatbot')) . '" aria-label="Back to all chats">‹</a>'
        . '<div><strong>' . esc_html(mycrms_bot_name($chat)) . '</strong><small>' . esc_html((string) $chat->phone) . '</small></div>' . mycrms_bot_status_badge((string) $chat->status) . '<div class="bot-actions">';
    foreach (['human'=>'Take over','bot'=>'Give back to bot','paused'=>'Pause'] as $status => $label) {
        if ($chat->status === $status) { continue; }
        mycrms_bot_form('mycrms_bot_status');
        echo '<input type="hidden" name="chat_id" value="' . $id . '"><button class="btn btn-small' . ($status === 'human' ? '' : ' btn-ghost') . '" type="submit" name="status" value="' . esc_attr($status) . '">' . esc_html($label) . '</button></form>';
    }
    echo '</div></header><div class="bot-msgs" tabindex="0" role="log" aria-label="Messages">';
    if (!$messages) { echo '<p class="bot-note">No messages yet.</p>'; }
    if (count($messages) === 200) { echo '<p class="bot-note">Showing the last 200 messages.</p>'; }
    foreach ($messages as $m) {
        $sender = in_array($m->sender, ['customer','bot','agent'], true) ? $m->sender : 'bot';
        $who = $sender === 'customer' ? 'Customer' : ($sender === 'bot' ? 'Bot' : ((int) $m->user_id ? mycrms_user_name((int) $m->user_id) : 'Team'));
        echo '<div class="bot-msg ' . esc_attr($sender) . '"><b>' . esc_html($who) . '</b><p>' . esc_html((string) $m->body) . '</p><small>' . esc_html(mycrms_dt($m->created_at))
            . ($m->status === 'failed' ? ' · <span class="bot-fail">Not sent</span>' : ($sender !== 'customer' && in_array($m->status, ['sent','delivered','read'], true) ? ' · ' . esc_html(ucfirst($m->status)) : '')) . '</small></div>';
    }
    echo '</div>';
    $block = mycrms_bot_reply_block($chat, $lead);
    if ($block !== '') { echo '<p class="bot-closed">' . esc_html($block) . '</p>'; }
    else {
        mycrms_bot_form('mycrms_bot_reply', 'bot-reply');
        echo '<input type="hidden" name="chat_id" value="' . $id . '"><textarea name="message" rows="1" maxlength="1000" required aria-label="Your reply" placeholder="Type a reply"></textarea><button class="btn btn-wa" type="submit">Send</button></form>';
    }
    echo '</section>';
    if (!$lead) { return; }
    $min = (float) $lead->budget_min; $max = (float) $lead->budget_max;
    $budget = $min > 0 && $max > 0 ? mycrms_money($min) . ' to ' . mycrms_money($max) : ($max > 0 ? 'Up to ' . mycrms_money($max) : ($min > 0 ? 'From ' . mycrms_money($min) : (string) $lead->budget));
    echo '<aside class="card bot-lead"><details><summary>Lead: ' . esc_html((string) $lead->name) . '</summary><dl><dt>Stage</dt><dd>' . mycrms_stage_badge((string) $lead->stage) . '</dd>';
    foreach (['Budget'=>$budget,'BHK'=>(string) $lead->bhk,'Location'=>(string) ($lead->preferred_location ?: $lead->city),
        'Site visit'=>$lead->site_visit_at ? mycrms_dt($lead->site_visit_at) : '','Assigned to'=>(int) $lead->assigned_to ? mycrms_user_name((int) $lead->assigned_to) : ''] as $label => $value) {
        echo '<dt>' . esc_html($label) . '</dt><dd>' . esc_html($value !== '' ? $value : 'Not known') . '</dd>';
    }
    echo '</dl><a class="btn btn-ghost btn-block" href="' . esc_url(mycrms_url('leads/' . (int) $lead->id)) . '">Open lead</a></details></aside>'
        . '<script>if(matchMedia("(min-width:901px)").matches)document.querySelector(".bot-lead details").open=true;</script>';
}

/** The chat named in the form, or stop. */
function mycrms_bot_posted_chat() {
    $chat = mycrms_bot_get_chat(absint($_POST['chat_id'] ?? 0));
    if (!$chat) { wp_die('You cannot open that chat.', '', 403); }
    return $chat;
}
add_action('admin_post_mycrms_bot_reply', function (): void {
    mycrms_bot_guard('mycrms_bot_reply');
    $chat = mycrms_bot_posted_chat();
    $to = ['chat'=>(int) $chat->id];
    $block = mycrms_bot_reply_block($chat, (int) $chat->lead_id ? mycrms_get_lead((int) $chat->lead_id) : null);
    if ($block !== '') { mycrms_notice_redirect('chatbot', $block, true, $to); }
    $text = mb_substr(mycrms_request_textarea($_POST, 'message'), 0, 1000);
    if ($text === '') { mycrms_notice_redirect('chatbot', 'Write a message first.', true, $to); }
    $result = mycrms_bot_send((int) $chat->id, $text, 'agent');
    if (empty($result['ok'])) { mycrms_notice_redirect('chatbot', 'Not sent: ' . sanitize_text_field((string) ($result['message'] ?? 'WhatsApp refused the message.')), true, $to); }
    mycrms_notice_redirect('chatbot', 'Reply sent.', false, $to);
});
add_action('admin_post_mycrms_bot_status', function (): void {
    mycrms_bot_guard('mycrms_bot_status');
    $chat = mycrms_bot_posted_chat();
    $status = mycrms_request_key($_POST, 'status');
    $done = ['human'=>'You took over. The bot stays quiet in this chat.','bot'=>'The bot answers this chat again.','paused'=>'Chat paused. The bot stays quiet.'];
    if (!isset($done[$status])) { wp_die('Unknown choice.'); }
    mycrms_bot_set_status((int) $chat->id, $status);
    mycrms_audit('bot_chat_' . $status, 'bot_chat', (int) $chat->id);
    mycrms_notice_redirect('chatbot', $done[$status], false, ['chat'=>(int) $chat->id]);
});

/* ---------------- Test ---------------- */

function mycrms_bot_test_key(): string { return 'mycrm_bot_test_' . get_current_user_id(); }

function mycrms_bot_tab_test(): void {
    echo '<div class="bot-test"><p class="muted">Type like a customer. The bot answers here only. No WhatsApp message is sent and no lead is saved. It also works on this computer before your site is live.</p>';
    mycrms_bot_simulator((array) (((array) get_transient(mycrms_bot_test_key()))['log'] ?? []));
    echo '</div>';
}
/** The practice chat. $back: improve = stay on Talk Improver and link each reply to its reasons. */
function mycrms_bot_simulator(array $log, string $back = '', int $pick = -1): void {
    $stay = $back === '' ? '' : '<input type="hidden" name="back" value="' . esc_attr($back) . '">';
    echo '<section class="card bot-chat"><header class="bot-chat-head"><div><strong>Practice chat</strong><small>You are the customer</small></div>';
    mycrms_bot_form('mycrms_bot_test');
    echo $stay . '<button class="btn btn-ghost btn-small" type="submit" name="reset" value="1">Start again</button></form></header><div class="bot-msgs" tabindex="0" role="log" aria-label="Practice messages">';
    if (!$log) { echo '<p class="bot-note">Try: “2 BHK in Wakad under 80 lakh”, “price kya hai?” or “I want to visit on Sunday”.</p>'; }
    foreach (array_values($log) as $i => $m) {
        $me = ($m['who'] ?? '') === 'me';
        echo '<div class="bot-msg ' . ($me ? 'customer' : 'bot') . ($i === $pick ? ' on' : '') . '"><b>' . ($me ? 'You (customer)' : 'Bot') . '</b><p>' . esc_html((string) ($m['text'] ?? '')) . '</p>'
            . (!empty($m['info']) ? '<small>' . esc_html((string) $m['info']) . '</small>' : '')
            . ($back !== '' && !empty($m['x']) ? '<a href="' . esc_url(mycrms_url('chatbot/improve', ['m'=>$i]) . '#why') . '">Why? Fix it</a>' : '') . '</div>';
    }
    echo '</div>';
    mycrms_bot_form('mycrms_bot_test', 'bot-reply');
    echo $stay . '<textarea name="message" rows="1" maxlength="1000" required aria-label="Message as a customer" placeholder="Type as a customer"></textarea><button class="btn" type="submit">Send</button></form></section>'
        . '<script>(function(){var m=document.querySelector(".bot-msgs"),t=document.querySelector(".bot-reply textarea");m.scrollTop=m.scrollHeight;if(matchMedia("(min-width:901px)").matches)t.focus();'
        . 't.addEventListener("keydown",function(e){if(e.key==="Enter"&&!e.shiftKey&&!e.isComposing&&matchMedia("(min-width:901px)").matches){e.preventDefault();t.form.requestSubmit();}});})();</script>';
}
add_action('admin_post_mycrms_bot_test', function (): void {
    mycrms_bot_guard('mycrms_bot_test');
    $key = mycrms_bot_test_key();
    $to = mycrms_request_key($_POST, 'back') === 'improve' && mycrms_level() === 1 ? 'chatbot/improve' : 'chatbot/test';
    if (!empty($_POST['reset'])) { delete_transient($key); mycrms_redirect($to); }
    $text = mb_substr(mycrms_request_textarea($_POST, 'message'), 0, 1000);
    if ($text === '') { mycrms_notice_redirect($to, 'Write a message first.', true); }
    $sim = empty($_POST['fresh']) ? (array) get_transient($key) : [];
    $r = (array) mycrms_bot_handle('910000000000', $text, '', true, (array) ($sim['state'] ?? []));
    $reply = trim((string) ($r['reply'] ?? ''));
    $info = ['Language: ' . (MYCRMS_BOT_LANGS[$r['lang'] ?? ''] ?? 'English')];
    if (!empty($r['intent'])) { $info[] = 'Understood as: ' . str_replace('_', ' ', (string) $r['intent']); }
    if (!empty($r['records'])) { $info[] = 'CRM records used: ' . count((array) $r['records']); }
    if (!empty($r['escalate'])) { $info[] = 'Would call a person'; }
    $log = (array) ($sim['log'] ?? []);
    $log[] = ['who'=>'me','text'=>$text];
    $log[] = ['who'=>'bot','text'=>$reply !== '' ? $reply : 'No reply. ' . str_replace('_', ' ', (string) ($r['silent_reason'] ?? '')), 'info'=>implode(' · ', $info)] + ($to === 'chatbot/improve' ? ['x'=>mycrms_bot_breakdown($text, $r)] : []);
    set_transient($key, ['state'=>(array) ($r['state'] ?? []),'log'=>array_slice($log, -60)], HOUR_IN_SECONDS);
    mycrms_redirect($to);
});

/* ---------------- Train ---------------- */

function mycrms_bot_tab_train(): void {
    global $wpdb;
    $faq = mycrms_table('bot_faq'); $asked = mycrms_table('bot_unanswered');
    [$where, $args] = mycrms_bot_scope(); // a narrowed Manager sees only questions from their own chats
    $scoped = $where === '1=1' ? '1=1' : 'q.chat_id IN (SELECT c.id' . mycrms_bot_from() . " WHERE $where)";
    $edit = !empty($_GET['edit']) ? $wpdb->get_row($wpdb->prepare("SELECT * FROM $faq WHERE id=%d", absint($_GET['edit']))) : null;
    $teach = !$edit && !empty($_GET['teach']) ? $wpdb->get_row($wpdb->prepare("SELECT q.* FROM $asked q WHERE q.id=%d AND q.done=0 AND $scoped", array_merge([absint($_GET['teach'])], $args))) : null;

    echo '<div class="grid-2"><section class="card" id="teach"><h2>' . ($edit ? 'Edit answer' : 'Teach a new answer') . '</h2>';
    if ($teach) { echo '<p class="guide-tip">A customer asked: <strong>' . esc_html((string) $teach->question) . '</strong></p>'; }
    mycrms_bot_form('mycrms_bot_faq');
    echo '<input type="hidden" name="faq_id" value="' . (int) ($edit->id ?? 0) . '"><input type="hidden" name="unanswered_id" value="' . (int) ($teach->id ?? 0) . '">'
        . '<label>When the customer writes these words<textarea name="keywords" rows="2" maxlength="500" required placeholder="parking, car parking, gaadi parking">' . esc_textarea((string) ($edit->keywords ?? $teach->question ?? '')) . '</textarea>'
        . '<small class="muted">Put a comma between different ways to ask. Short words work best.</small></label>';
    foreach (['en'=>'Yes, every flat has one covered parking.','hi'=>'हाँ, हर फ्लैट के साथ एक पार्किंग है।','hinglish'=>'Haan, har flat ke saath ek parking hai.'] as $lang => $example) {
        echo '<label>Answer in ' . esc_html(MYCRMS_BOT_LANGS[$lang]) . '<textarea name="answer_' . esc_attr($lang) . '" rows="3" maxlength="1000" placeholder="' . esc_attr($example) . '">' . esc_textarea((string) ($edit->{'answer_' . $lang} ?? '')) . '</textarea></label>';
    }
    echo '<p class="muted">Fill at least one answer. Fill all three if you can.</p>'
        . '<label class="check"><input type="checkbox" name="active" value="1"' . checked(!$edit || (int) $edit->active === 1, true, false) . '> Use this answer</label>'
        . '<div class="form-actions"><button class="btn" type="submit">Save answer</button>' . ($edit || $teach ? '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('chatbot/train')) . '">Cancel</a>' : '') . '</div></form></section>';

    $open = (array) $wpdb->get_results(mycrms_bot_sql("SELECT q.* FROM $asked q WHERE q.done=0 AND $scoped ORDER BY q.id DESC LIMIT 50", $args));
    echo '<section class="card"><h2>Questions the bot could not answer</h2>';
    if (!$open) { echo '<p class="muted">None. New ones appear here by themselves.</p>'; }
    foreach ($open as $q) {
        echo '<div class="bot-qa"><p><strong>' . esc_html((string) $q->question) . '</strong></p><small class="muted">' . esc_html((MYCRMS_BOT_LANGS[$q->lang] ?? 'English') . ' · ' . mycrms_dt($q->created_at)) . '</small><div class="btn-row">'
            . '<a class="btn btn-small" href="' . esc_url(mycrms_url('chatbot/train', ['teach'=>(int) $q->id]) . '#teach') . '">Teach</a>';
        mycrms_bot_form('mycrms_bot_unanswered');
        echo '<input type="hidden" name="id" value="' . (int) $q->id . '"><button class="btn btn-ghost btn-small" type="submit">Ignore</button></form></div></div>';
    }
    echo '</section></div>';

    $rows = (array) $wpdb->get_results("SELECT * FROM $faq ORDER BY active DESC, hits DESC, id DESC LIMIT 500");
    echo '<section class="card"><h2>Answers you taught (' . count($rows) . ')</h2>';
    if (!$rows) { echo '<p class="muted">None yet. Start with: parking, loan, possession date, office address, documents.</p>'; }
    foreach ($rows as $r) {
        echo '<div class="bot-qa"><p><strong>' . esc_html((string) $r->keywords) . '</strong> ' . ((int) $r->active ? '' : '<span class="badge">Off</span>') . '</p>';
        $missing = [];
        foreach (MYCRMS_BOT_LANGS as $lang => $label) {
            $answer = trim((string) $r->{'answer_' . $lang});
            if ($answer === '') { $missing[] = $label; } else { echo '<p><span class="badge">' . esc_html($label) . '</span> ' . esc_html($answer) . '</p>'; }
        }
        echo '<small class="muted">Used ' . mycrms_plural((int) $r->hits, 'time') . ($missing ? ' · Missing: ' . esc_html(implode(', ', $missing)) : '') . '</small><div class="btn-row">'
            . '<a class="btn btn-ghost btn-small" href="' . esc_url(mycrms_url('chatbot/train', ['edit'=>(int) $r->id]) . '#teach') . '">Edit</a>';
        mycrms_bot_form('mycrms_bot_faq', '', mycrms_confirm_attrs('Delete answer', 'The bot will forget this answer.'));
        echo '<input type="hidden" name="faq_id" value="' . (int) $r->id . '"><input type="hidden" name="delete" value="1"><button class="btn btn-ghost btn-small" type="submit">Delete</button></form></div></div>';
    }
    echo '</section>';
}
add_action('admin_post_mycrms_bot_faq', function (): void {
    mycrms_bot_guard('mycrms_bot_faq', 2);
    global $wpdb;
    $table = mycrms_table('bot_faq'); $id = absint($_POST['faq_id'] ?? 0);
    if (!empty($_POST['delete'])) {
        $wpdb->delete($table, ['id'=>$id]);
        mycrms_audit('bot_answer_deleted', 'bot_faq', $id);
        mycrms_notice_redirect('chatbot/train', 'Answer deleted.');
    }
    $row = ['keywords'=>mb_substr(trim((string) preg_replace('/\s*[,\n]+\s*/u', ', ', mycrms_request_textarea($_POST, 'keywords')), ', '), 0, 500)];
    foreach (array_keys(MYCRMS_BOT_LANGS) as $lang) { $row['answer_' . $lang] = mb_substr(mycrms_request_textarea($_POST, 'answer_' . $lang), 0, 1000); }
    $row['active'] = empty($_POST['active']) ? 0 : 1;
    if (mycrms_request_key($_POST, 'from') === 'improve') { // made from a bot reply: it must not freeze today's price
        if (mycrms_level() !== 1) { wp_die('You do not have access to that action.', '', 403); }
        if ($row['keywords'] === '' || $row['answer_en'] . $row['answer_hi'] . $row['answer_hinglish'] === '') { mycrms_bot_done('', 'Write the customer’s words and at least one answer.', true); }
        foreach (array_keys(MYCRMS_BOT_LANGS) as $lang) { if ($bad = mycrms_bot_unsafe($row['answer_' . $lang])) { mycrms_bot_done('', 'Not saved. ' . $bad, true); } }
        $ok = $wpdb->insert($table, $row + ['hits'=>0,'created_at'=>mycrms_now()]);
        if ($ok) { mycrms_audit('bot_answer_saved', 'bot_faq', (int) $wpdb->insert_id); }
        mycrms_bot_done('', $ok ? 'Answer saved. Send the message again to see it.' : 'Could not save the answer. Try again.', !$ok);
    }
    if ($id && !$wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE id=%d", $id))) { mycrms_notice_redirect('chatbot/train', 'That answer was deleted. Nothing was saved.', true); }
    $asked = absint($_POST['unanswered_id'] ?? 0);
    $back = $id ? ['edit'=>$id] : ($asked ? ['teach'=>$asked] : []);
    if ($row['keywords'] === '' || $row['answer_en'] . $row['answer_hi'] . $row['answer_hinglish'] === '') {
        mycrms_notice_redirect('chatbot/train', 'Write the customer’s words and at least one answer.', true, $back);
    }
    $ok = $id ? $wpdb->update($table, $row, ['id'=>$id]) : $wpdb->insert($table, $row + ['hits'=>0,'created_at'=>mycrms_now()]);
    if ($ok === false) { mycrms_notice_redirect('chatbot/train', 'Could not save the answer. Try again.', true, $back); }
    mycrms_audit('bot_answer_saved', 'bot_faq', $id ?: (int) $wpdb->insert_id);
    if ($asked) { mycrms_bot_close_question($asked); }
    mycrms_notice_redirect('chatbot/train', 'Answer saved. Try it in the Test tab.');
});
/** Marks a question done, only if it came from a chat this user may see. */
function mycrms_bot_close_question(int $id): bool {
    global $wpdb;
    $chat_id = $wpdb->get_var($wpdb->prepare('SELECT chat_id FROM ' . mycrms_table('bot_unanswered') . ' WHERE id=%d', $id));
    if ($chat_id === null || (mycrms_access_scope() !== null && !mycrms_bot_get_chat((int) $chat_id))) { return false; }
    return $wpdb->update(mycrms_table('bot_unanswered'), ['done'=>1], ['id'=>$id]) !== false;
}
add_action('admin_post_mycrms_bot_unanswered', function (): void {
    mycrms_bot_guard('mycrms_bot_unanswered', 2);
    $ok = mycrms_bot_close_question(absint($_POST['id'] ?? 0));
    mycrms_notice_redirect('chatbot/train', $ok ? 'Question removed from the list.' : 'That question was not found.', !$ok);
});

/* ---------------- Setup (Owner) ---------------- */

/** What the bot needs before it can be turned on, as short titles of the parts that are not done. */
function mycrms_bot_missing(): array {
    $s = mycrms_settings();
    return array_keys(array_filter([
        'Phone Number ID and token'=>$s['whatsapp_phone_number_id'] === '' || mycrms_whatsapp_token() === '',
        'App secret'=>mycrms_whatsapp_app_secret() === '',
        'Connection test'=>!mycrms_whatsapp_connected(),
        'Public https:// website'=>mycrms_integrations_unreachable(rest_url()),
        'Verify token'=>mycrms_whatsapp_verify_token() === '',
    ]));
}
/** Turns the bot on or off. Returns why it could not, or ''. */
function mycrms_bot_set_enabled(bool $on): string {
    if ($on && ($missing = mycrms_bot_missing())) { return 'Finish first: ' . implode(', ', $missing) . '.'; }
    $c = (array) get_option('mycrm_bot', []);
    $c['enabled'] = $on ? 1 : 0;
    update_option('mycrm_bot', $c, false);
    mycrms_audit($on ? 'bot_on' : 'bot_off', 'settings');
    return '';
}
function mycrms_bot_clean_phone(string $phone): string { return mb_substr((string) preg_replace('/[^0-9+]/', '', $phone), 0, 20); }

function mycrms_bot_tab_setup(): void {
    $c = mycrms_bot_config(); $on = !empty($c['enabled']); $missing = mycrms_bot_missing();
    echo '<section class="card bot-switch"><div><h2>The bot is ' . ($on ? 'ON' : 'OFF') . '</h2><p class="muted">' . esc_html($missing ? 'Missing: ' . implode(', ', $missing) . '.' : ($on ? 'It answers new messages.' : 'Everything is ready.')) . '</p></div>';
    if ($missing && !$on) { echo mycrms_wizard_link('Finish setup'); }
    else {
        mycrms_bot_form('mycrms_bot_toggle');
        echo '<button class="btn' . ($on ? ' btn-danger' : '') . '" type="submit" name="enabled" value="' . ($on ? '0' : '1') . '">' . ($on ? 'Turn OFF' : 'Turn ON') . '</button></form>';
    }
    echo '</section>';
    if ($on && $missing) { echo '<section class="card int-warning" role="alert"><strong>The bot is ON but cannot work yet.</strong><p>' . mycrms_wizard_link('Finish setup') . '</p></section>'; }

    $v = static fn(string $k): string => is_array($c[$k] ?? '') ? implode(', ', $c[$k]) : (string) ($c[$k] ?? '');
    echo '<section class="card" id="bot-words"><h2>Name and number</h2>';
    mycrms_bot_form('mycrms_bot_setup');
    echo '<div class="form-grid"><label>Bot name<input name="bot_name" maxlength="60" required value="' . esc_attr($v('bot_name')) . '"></label>'
        . '<label>Team calling number<input name="team_phone" type="tel" maxlength="20" pattern="\s*\+?[0-9][0-9\s\-]{6,18}" title="Digits only, like +91 98765 43210" placeholder="+91 98765 43210" value="' . esc_attr($v('team_phone')) . '"><small class="muted">Given to customers who want a person.</small></label></div>'
        . '<details id="bot-adv"><summary>Advanced: hours, languages, limits</summary><div class="form-grid"><label>Business name<input name="business_name" maxlength="100" required value="' . esc_attr($v('business_name')) . '"></label><label>Way of talking';
    mycrms_select('tone', mycrms_bot_tones(), $v('tone'));
    echo '</label><fieldset class="bot-langs full"><legend>Languages</legend>';
    foreach (MYCRMS_BOT_LANGS as $k => $label) { echo '<label class="check"><input type="checkbox" name="langs[]" value="' . esc_attr($k) . '"' . checked(in_array($k, (array) ($c['langs'] ?? []), true), true, false) . '> ' . esc_html($label) . '</label>'; }
    echo '</fieldset><label>Office opens<input type="time" name="hours_from" required value="' . esc_attr($v('hours_from')) . '"></label><label>Office closes<input type="time" name="hours_to" required value="' . esc_attr($v('hours_to')) . '"><small class="muted">Same time in both = open all day.</small></label>'
        . '<label>Most replies to one customer in an hour<input type="number" name="max_per_hour" min="1" max="100" required value="' . esc_attr($v('max_per_hour')) . '"></label>'
        . '<label class="full">Words that always call a person<textarea name="blocked_words" rows="2" maxlength="1000" placeholder="black money, media, police">' . esc_textarea($v('blocked_words')) . '</textarea><small class="muted">Put a comma between words.</small></label>'
        . '<p class="full"><a href="' . esc_url(mycrms_url('chatbot/improve', ['view'=>'messages'])) . '">Change the greeting and other messages</a></p></div></details>'
        . '<button class="btn" type="submit">Save</button></form></section>'
        // A wrong value inside the closed part would block Save with no visible message: open it.
        . '<script>document.getElementById("bot-adv").addEventListener("invalid",function(){this.open=true;},true);</script>';
}
function mycrms_bot_tones(): array { return ['friendly'=>'Friendly','professional'=>'Professional']; }

add_action('admin_post_mycrms_bot_setup', function (): void {
    mycrms_bot_guard('mycrms_bot_setup', 1);
    $c = (array) get_option('mycrm_bot', []);
    foreach (['bot_name'=>60,'business_name'=>100] as $k => $max) { $c[$k] = mb_substr(mycrms_request_text($_POST, $k), 0, $max); }
    if ($c['business_name'] === mycrms_app_name()) { $c['business_name'] = ''; } // follows the App Name in Settings
    $c['blocked_words'] = mb_substr(mycrms_request_textarea($_POST, 'blocked_words'), 0, 1000);
    $tone = mycrms_request_key($_POST, 'tone');
    $c['tone'] = isset(mycrms_bot_tones()[$tone]) ? $tone : 'friendly';
    $langs = array_filter((array) ($_POST['langs'] ?? []), 'is_string');
    $c['langs'] = array_values(array_intersect(array_keys(MYCRMS_BOT_LANGS), $langs)) ?: ['en'];
    foreach (['hours_from','hours_to'] as $k) {
        $time = mycrms_request_text($_POST, $k);
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) { mycrms_notice_redirect('chatbot/setup', 'Enter the opening and closing time.', true); }
        $c[$k] = $time;
    }
    $c['team_phone'] = mycrms_bot_clean_phone(mycrms_request_text($_POST, 'team_phone'));
    $c['max_per_hour'] = min(100, max(1, absint($_POST['max_per_hour'] ?? 1)));
    update_option('mycrm_bot', $c, false);
    mycrms_audit('bot_setup_saved', 'settings');
    mycrms_notice_redirect('chatbot/setup', 'Saved.');
});
add_action('admin_post_mycrms_bot_toggle', function (): void {
    mycrms_bot_guard('mycrms_bot_toggle', 1);
    $on = mycrms_request_key($_POST, 'enabled') === '1';
    if (($error = mycrms_bot_set_enabled($on)) !== '') { mycrms_notice_redirect('chatbot/setup', 'Not turned on. ' . $error, true); }
    mycrms_notice_redirect('chatbot/setup', $on ? 'The bot is ON.' : 'The bot is OFF.');
});

/* ---------------- Report (Owner and Managers) ---------------- */

function mycrms_bot_tab_report(): void {
    global $wpdb;
    $ranges = ['today'=>['Today',0],'week'=>['Last 7 days',6],'month'=>['Last 30 days',29]];
    $range = mycrms_request_key($_GET, 'range', 'today');
    if (!isset($ranges[$range])) { $range = 'today'; }
    $from = date('Y-m-d', strtotime(current_time('Y-m-d') . ' -' . $ranges[$range][1] . ' days')) . ' 00:00:00';
    [$where, $args] = mycrms_bot_scope();
    $args = array_merge([$from], $args);
    $messages = ' FROM ' . mycrms_table('bot_messages') . ' m JOIN ' . mycrms_table('bot_chats') . ' c ON c.id=m.chat_id LEFT JOIN ' . mycrms_table('leads') . " l ON l.id=c.lead_id WHERE m.created_at>=%s AND $where";
    $n = (array) $wpdb->get_row($wpdb->prepare("SELECT COUNT(DISTINCT CASE WHEN m.sender='customer' THEN m.chat_id END) chats, SUM(m.sender='bot' AND m.status<>'failed') bot,"
        . " SUM(m.sender='agent' AND m.status<>'failed') agent" . $messages, $args), ARRAY_A);
    [$lead_where, $lead_args] = mycrms_scope_where('l');
    // The engine writes this timeline note each time it hands a chat to the team.
    $escalated = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . mycrms_table('activities') . ' a JOIN ' . mycrms_table('leads') . " l ON l.id=a.lead_id WHERE a.created_at>=%s AND a.title='WhatsApp assistant handed the chat to the team' AND $lead_where", array_merge([$from], $lead_args)));
    $langs = (array) $wpdb->get_results($wpdb->prepare('SELECT c.lang, COUNT(DISTINCT c.id) n' . $messages . " AND m.sender='customer' GROUP BY c.lang", $args), OBJECT_K);
    $leads = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . mycrms_table('leads') . " l WHERE l.created_at>=%s AND l.archived=0 AND l.source='whatsapp' AND $lead_where", array_merge([$from], $lead_args)));
    $visits = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(DISTINCT l.id)' . $messages . " AND m.sender='customer' AND l.site_visit_at>=%s", array_merge($args, [$from])));

    echo '<nav class="tabs" aria-label="Period">';
    foreach ($ranges as $key => $r) { echo '<a' . ($key === $range ? ' class="active" aria-current="page"' : '') . ' href="' . esc_url(mycrms_url('chatbot/report', ['range'=>$key])) . '">' . esc_html($r[0]) . '</a>'; }
    echo '</nav><div class="kpi-grid">';
    foreach (['Customers who wrote'=>$n['chats'] ?? 0,'Replies by the bot'=>$n['bot'] ?? 0,'Replies by your team'=>$n['agent'] ?? 0,'Times passed to a person'=>$escalated,'New leads from WhatsApp'=>$leads,'Chat customers with a site visit'=>$visits] as $label => $value) {
        echo '<div class="kpi"><span class="label">' . esc_html($label) . '</span><strong>' . (int) $value . '</strong></div>';
    }
    echo '</div><section class="card"><h2>Languages</h2>';
    $total = array_sum(array_map(static fn($r) => (int) $r->n, $langs));
    if (!$total) { echo '<p class="muted">No customer messages in this period.</p>'; }
    foreach ($total ? MYCRMS_BOT_LANGS : [] as $key => $label) {
        $count = (int) ($langs[$key]->n ?? 0);
        echo '<div class="list-row"><strong>' . esc_html($label) . '</strong><span>' . mycrms_plural($count, 'chat') . ' (' . (int) round($count * 100 / $total) . '%)</span></div>';
    }
    echo '</section>';
}

/* ---------------- Guide ---------------- */

function mycrms_guide_chatbot(): void {
    $list = static function (string $title, array $items, string $tag = 'ul'): void {
        echo '<h3>' . esc_html($title) . '</h3><' . $tag . '>';
        foreach ($items as $i) { echo '<li>' . wp_kses($i, ['b'=>[],'code'=>[]]) . '</li>'; }
        echo '</' . $tag . '>';
    };
    echo '<section class="card" id="chatbot"><h2>WhatsApp Chatbot</h2><p>The bot answers customers from your CRM. It follows fixed rules. It is not AI.</p>';
    echo '<p>Not connected yet? Do <a href="#wa-setup">WhatsApp Setup</a> first.</p>';
    $list('1. Test', ['Open <b>Test</b>. Type like a customer.', 'Nothing is sent or saved.'], 'ol');
    $list('2. Teach', ['Open <b>Train</b>. Write the customer’s words, with commas.', 'Write the answer. Press <b>Save answer</b>.', 'Check <b>Questions the bot could not answer</b> often. Press <b>Teach</b>.'], 'ol');
    $list('3. Take over a chat', ['Open <b>Inbox</b>. Choose a chat.', 'Press <b>Take over</b>. You reply, the bot stops.', 'Press <b>Give back to bot</b> when done.'], 'ol');
    $list('4. Choose what it says (Owner)', ['<b>Bot Knowledge</b>: turn a project or property off, or add notes. Customers can see notes.', '<b>Talk Improver</b>: practise, fix a reply, change messages, undo.', '<b>Bot Brain</b>: all words in one document. If a check fails, the bot keeps the last good version.'], 'ol');
    $list('Who gets an answer', ['A customer messages your number: the bot replies.', 'A team member messages it: no bot. They get their <b>alerts</b>.'], 'ul');
    $list('Rules', ['Free replies work for <b>24 hours</b> after the customer’s last message.', '<b>STOP</b> from a customer stops the bot. Do not message them again.', 'The bot never makes up a price or discount. Bargaining and complaints go to a person.', 'It cannot read voice notes or photos.', 'Asked “are you a bot?”, it always says yes.', 'The WhatsApp display name can be changed only in Meta.', 'Never use unofficial bots or bulk senders. WhatsApp can ban your number.']);
    echo '</section>';
}
