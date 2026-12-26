<?php
/**
 * Two Owner-only chatbot tabs: Bot Knowledge (what it may talk about, with notes) and Talk Improver
 * (practice with reasons, rules, message wording, review list, history). The logic is in inc/bot-brain.php.
 */
if (!defined('ABSPATH')) { exit; }

/** Back to a Talk Improver screen with a note. */
function mycrms_bot_done(string $view, string $msg, bool $err = false, array $args = []): void {
    mycrms_notice_redirect('chatbot/improve', $msg, $err, ($view === '' ? [] : ['view'=>$view]) + $args);
}
/** The first problem in owner-written words, or ''. */
function mycrms_bot_problem(string $text, array $tokens): string {
    if ($bad = mycrms_bot_bad_tokens($text, $tokens)) { return 'Unknown placeholder: ' . implode(', ', $bad) . '. You can use ' . implode(' ', $tokens) . '.'; }
    return mycrms_bot_unsafe($text);
}
const MYCRMS_BOT_TOKENS = ['{name}','{business}','{bot}','{from}','{to}','{phone}'];

/** One textarea per language behind three small tabs. $name: field prefix. $only: show one language. */
function mycrms_bot_lang_fields(string $name, array $values, string $on = 'en', string $only = '', int $max = 1000): void {
    static $n = 0; $n++;
    if ($only !== '') {
        echo '<label>Reply in ' . esc_html(MYCRMS_BOT_LANGS[$only]) . '<textarea name="' . esc_attr($name . '_' . $only) . '" rows="3" maxlength="' . $max . '">' . esc_textarea((string) ($values[$only] ?? '')) . '</textarea></label>';
        return;
    }
    echo '<div class="bot-lt">';
    foreach (MYCRMS_BOT_LANGS as $lang => $label) {
        $id = "bot-lt-$n-$lang";
        echo '<input type="radio" class="sr-only" id="' . esc_attr($id) . '" name="lt' . $n . '" value="' . esc_attr($lang) . '"' . checked($lang, $on, false) . '><label for="' . esc_attr($id) . '">' . esc_html($label) . '</label>';
    }
    foreach (MYCRMS_BOT_LANGS as $lang => $label) {
        echo '<textarea name="' . esc_attr($name . '_' . $lang) . '" rows="3" maxlength="' . $max . '" aria-label="' . esc_attr($label) . '">' . esc_textarea((string) ($values[$lang] ?? '')) . '</textarea>';
    }
    echo '</div>';
}

/* ---------------- Bot Knowledge ---------------- */

function mycrms_bot_tab_know(): void {
    global $wpdb;
    $kinds = ['projects'=>'Projects','properties'=>'Properties','brain'=>'Bot Brain','examples'=>'Examples']; $kind = mycrms_request_key($_GET, 'kind');
    if (!isset($kinds[$kind])) { $kind = 'projects'; }
    mycrms_bot_update_card('know');
    echo '<div class="bot-filter bot-chips">';
    foreach ($kinds as $k => $label) {
        echo '<a' . ($k === $kind ? ' class="on" aria-current="true"' : '') . ' href="' . esc_url(mycrms_url('chatbot/know', ['kind'=>$k])) . '">' . esc_html($label) . '</a>';
    }
    echo '</div>';
    if ($kind === 'brain') { mycrms_bot_view_doc(); return; }
    if ($kind === 'examples') { mycrms_bot_view_examples(); return; }
    $s = mycrms_request_text($_GET, 's'); $per = 30; $page = max(1, absint($_GET['pg'] ?? 1));
    $col = $kind === 'projects' ? 'name' : 'title';
    $where = '1=1'; $args = [];
    if ($s !== '') { $like = '%' . $wpdb->esc_like($s) . '%'; $where = "($col LIKE %s OR city LIKE %s OR location LIKE %s)"; $args = [$like,$like,$like]; }
    $open = $kind === 'projects' ? "status<>'sold_out'" : "status='available'";
    $rows = (array) $wpdb->get_results(mycrms_bot_sql('SELECT * FROM ' . mycrms_table($kind) . " WHERE $where ORDER BY ($open) DESC, id DESC LIMIT " . ($per + 1) . ' OFFSET ' . (($page - 1) * $per), $args));
    $more = count($rows) > $per; $rows = array_slice($rows, 0, $per);
    $know = mycrms_bot_brain()['know'];

    echo '<p class="muted">Choose what the bot may talk about. Your notes help it answer. Prices always come from the CRM.</p><form class="bot-copy bot-find" method="get" action="' . esc_url(mycrms_url('chatbot/know')) . '"><input type="hidden" name="kind" value="' . esc_attr($kind) . '"><input type="search" name="s" aria-label="Search" placeholder="Search name or area" value="' . esc_attr($s) . '"><button class="btn btn-ghost" type="submit">Search</button></form><section class="card">';
    if (!$rows) { echo '<p class="muted">' . ($s !== '' ? 'Nothing found.' : 'Nothing here yet. Add ' . esc_html($kind) . ' in the CRM first.') . '</p>'; }
    foreach ($rows as $r) {
        $key = ($kind === 'projects' ? 'j' : 'p') . (int) $r->id; $k = (array) ($know[$key] ?? []);
        $sold = $kind === 'projects' ? $r->status === 'sold_out' : $r->status !== 'available';
        $parent = $kind === 'properties' && !empty($know['j' . (int) $r->project_id]['off']);
        $hidden = '<input type="hidden" name="key" value="' . esc_attr($key) . '"><input type="hidden" name="s" value="' . esc_attr($s) . '"><input type="hidden" name="pg" value="' . $page . '">';
        echo '<div class="bot-know"><div class="bot-know-top"><div><strong>' . esc_html((string) $r->$col) . '</strong><small>' . esc_html(implode(', ', array_unique(array_filter([(string) $r->location, (string) $r->city])))) . '</small></div>';
        if ($sold || $parent) { echo '<span class="badge">' . ($sold ? 'Not available' : 'Project is off') . '</span>'; }
        else {
            mycrms_bot_form('mycrms_bot_know');
            echo $hidden . '<input type="hidden" name="toggle" value="1"><label class="check"><input type="checkbox" name="on" value="1" onchange="this.form.submit()"' . checked(empty($k['off']), true, false) . '><span>Bot can talk about this</span></label><noscript><button class="btn btn-small" type="submit">Save</button></noscript></form>';
        }
        $filled = array_filter([$k['usp'] ?? '', $k['visit'] ?? '', $k['call'] ?? '']);
        echo '</div><details><summary>' . ($filled ? 'Notes (' . count($filled) . ')' : 'Add notes') . '</summary>';
        mycrms_bot_form('mycrms_bot_know');
        echo $hidden . '<label>Why buy it<textarea name="usp" rows="2" maxlength="300" placeholder="Near metro, park view, club house">' . esc_textarea((string) ($k['usp'] ?? '')) . '</textarea></label>'
            . '<label>Visit timing<input name="visit" maxlength="120" placeholder="Every day, 10 am to 6 pm" value="' . esc_attr((string) ($k['visit'] ?? '')) . '"></label>'
            . '<label>Whom to call<input name="call" maxlength="120" placeholder="Name and phone number" value="' . esc_attr((string) ($k['call'] ?? '')) . '"></label><button class="btn btn-small" type="submit">Save notes</button></form></details></div>';
    }
    echo '</section>';
    if ($page > 1 || $more) {
        $base = array_filter(['kind'=>$kind,'s'=>$s]);
        echo '<div class="bot-filter bot-chips">' . ($page > 1 ? '<a href="' . esc_url(mycrms_url('chatbot/know', $base + ['pg'=>$page - 1])) . '">Back</a>' : '') . ($more ? '<a href="' . esc_url(mycrms_url('chatbot/know', $base + ['pg'=>$page + 1])) . '">Next</a>' : '') . '</div>';
    }
    echo '<p class="muted">Customers can see these notes. When a project is off, the bot also stays quiet about its units.</p>';
}
add_action('admin_post_mycrms_bot_know', function (): void {
    mycrms_bot_guard('mycrms_bot_know', 1);
    global $wpdb;
    $key = mycrms_request_key($_POST, 'key'); $project = str_starts_with($key, 'j');
    $back = array_filter(['kind'=>$project ? 'projects' : 'properties','s'=>mycrms_request_text($_POST, 's'),'pg'=>absint($_POST['pg'] ?? 0)]);
    $name = preg_match('/^[pj]\d+$/', $key) ? (string) $wpdb->get_var($wpdb->prepare('SELECT ' . ($project ? 'name' : 'title') . ' FROM ' . mycrms_table($project ? 'projects' : 'properties') . ' WHERE id=%d', (int) substr($key, 1))) : '';
    if ($name === '') { mycrms_notice_redirect('chatbot/know', 'That item was not found.', true, $back); }
    $k = (array) (mycrms_bot_brain()['know'][$key] ?? []);
    if (!empty($_POST['toggle'])) {
        $on = !empty($_POST['on']); $k['off'] = $on ? 0 : 1;
        $msg = $on ? 'The bot can talk about it: ' . $name : 'The bot stays quiet about it: ' . $name;
    } else {
        foreach (['usp'=>300,'visit'=>120,'call'=>120] as $f => $max) {
            $k[$f] = mb_substr(mycrms_request_textarea($_POST, $f), 0, $max);
            if ($bad = mycrms_bot_problem($k[$f], [])) { mycrms_notice_redirect('chatbot/know', 'Not saved. ' . $bad, true, $back); }
        }
        $msg = 'Notes saved: ' . $name;
    }
    $k = array_filter($k);
    mycrms_bot_brain_save(['know'=>[$key=>$k ?: null]], $msg);
    mycrms_notice_redirect('chatbot/know', $msg, false, $back);
});

/* ---------------- Talk Improver ---------------- */

function mycrms_bot_tab_improve(): void {
    $views = [''=>'Practice','rules'=>'Rules','messages'=>'Messages','review'=>'Review','history'=>'History'];
    $view = mycrms_request_key($_GET, 'view');
    if (!isset($views[$view])) { $view = ''; }
    mycrms_bot_update_card('improve');
    echo '<div class="bot-filter bot-chips">';
    foreach ($views as $k => $label) { echo '<a' . ($k === $view ? ' class="on" aria-current="true"' : '') . ' href="' . esc_url(mycrms_url('chatbot/improve', $k === '' ? [] : ['view'=>$k])) . '">' . esc_html($label) . '</a>'; }
    echo '</div>';
    switch ($view) {
        case 'rules': mycrms_bot_view_rules(); break;
        case 'messages': mycrms_bot_view_messages(); break;
        case 'review': mycrms_bot_view_review(); break;
        case 'history': mycrms_bot_view_history(); break;
        default: mycrms_bot_view_practice();
    }
}

function mycrms_bot_view_practice(): void {
    $log = array_values((array) (((array) get_transient(mycrms_bot_test_key()))['log'] ?? []));
    $pick = isset($_GET['m']) ? absint($_GET['m']) : count($log) - 1;
    if (empty($log[$pick]['x'])) { $pick = count($log) - 1; }
    echo '<div class="bot-improve"><div class="bot-test">';
    mycrms_bot_simulator($log, 'improve', $pick);
    echo '</div><section class="card bot-why" id="why" aria-label="Why the bot said this">';
    $x = (array) ($log[$pick]['x'] ?? []);
    if (!$x) { echo '<h2>Why this reply?</h2><p class="muted">Write a message as a customer. The reason shows here, and you can fix the reply.</p></section></div>'; return; }
    $rules = mycrms_bot_active()['rules']; $rule = (array) ($rules[$x['rule']] ?? []);
    $used = $rule ? 'Rule: ' . mycrms_bot_rule_title($rule) : ($x['faq'] ? 'Taught answer #' . (int) $x['faq'] : (!empty($x['example']) ? 'Your example dialogue' : 'None'));
    echo '<h2>Why this reply?</h2><p>' . esc_html($x['why']) . '</p><dl>';
    foreach (['Customer wrote'=>$x['text'],'Language'=>MYCRMS_BOT_LANGS[$x['lang']] ?? 'English','Understood as'=>mycrms_bot_kinds()[$x['intent']] ?? ucfirst(str_replace(['escalate_','_'], ['Person needed: ',' '], $x['intent'])),
        'Requirement'=>$x['want'] !== '' ? $x['want'] : 'Nothing yet','CRM records'=>$x['records'] ? implode(', ', $x['records']) : 'None','Rule or answer'=>$used] as $label => $v) { echo '<dt>' . esc_html($label) . '</dt><dd>' . esc_html($v) . '</dd>'; }
    echo '<dt>Confidence</dt><dd><span class="badge ' . esc_attr(['High'=>'status-available','Medium'=>'status-rented','Low'=>'status-sold'][$x['conf']] ?? '') . '">' . esc_html($x['conf']) . '</span></dd></dl><h3>Make it better</h3>';

    $words = '<label>When the customer writes<textarea name="words" rows="2" maxlength="500">' . esc_textarea($x['text']) . '</textarea><small class="muted">Keep only the key words. Put a comma between different ways to ask.</small></label>';
    $fixed = str_starts_with($x['intent'], 'escalate_') && !in_array($x['intent'], ['escalate_unknown','escalate_rule'], true);
    $booked = in_array($x['intent'], ['visit','callback'], true);
    $lang = isset(MYCRMS_BOT_LANGS[$x['lang']]) ? $x['lang'] : 'en';
    $live = mycrms_bot_unsafe($x['body']) !== '';

    if ($rule) { echo '<p><a class="btn btn-small" href="' . esc_url(mycrms_url('chatbot/improve', ['view'=>'rules','edit'=>$x['rule']])) . '">Edit this rule</a></p>'; }
    elseif (!empty($x['example'])) { echo '<p><a class="btn btn-small" href="' . esc_url(mycrms_url('chatbot/know', ['kind'=>'examples'])) . '">Edit the example</a></p>'; }
    elseif ($x['faq']) { echo '<p><a class="btn btn-small" href="' . esc_url(mycrms_url('chatbot/train', ['edit'=>(int) $x['faq']]) . '#teach') . '">Edit this answer</a></p>'; }
    if ($fixed || $booked || in_array($x['intent'], ['bot','media','stop','opted_out'], true)) {
        echo '<p class="muted">' . ($fixed ? 'This always goes to a person. ' : '') . 'You can change its words in <a href="' . esc_url(mycrms_url('chatbot/improve', ['view'=>'messages'])) . '">Messages</a>.</p>';
        if (!$booked) { echo '</section></div>'; return; }
    } else {
        if (!$rule && !$x['faq']) {
            echo '<details><summary>Edit this reply</summary>';
            mycrms_bot_form('mycrms_bot_rule');
            echo '<input type="hidden" name="act" value="reply"><input type="hidden" name="from" value="practice">' . $words;
            mycrms_bot_lang_fields('reply', [$lang=>$live ? '' : $x['body']], $lang, $lang);
            echo ($live ? '<p class="muted">The old reply had live prices or properties, so it is not copied. Write only your own words. To keep the list, change its heading in Messages.</p>' : '') . '<button class="btn btn-small" type="submit">Save for ' . esc_html(MYCRMS_BOT_LANGS[$lang]) . '</button></form></details>';
        }
        if (!$x['faq']) {
            echo '<details><summary>Add as FAQ</summary>';
            mycrms_bot_form('mycrms_bot_faq');
            echo '<input type="hidden" name="from" value="improve"><input type="hidden" name="active" value="1"><label>When the customer writes<textarea name="keywords" rows="2" maxlength="500">' . esc_textarea($x['text']) . '</textarea></label>';
            mycrms_bot_lang_fields('answer', [$lang=>$live ? '' : $x['body']], $lang);
            echo '<button class="btn btn-small" type="submit">Save answer</button></form></details>';
        }
    }
    if ($x['body'] !== '') {
        echo '<details><summary>Never say this</summary>';
        mycrms_bot_form('mycrms_bot_rule');
        echo '<input type="hidden" name="act" value="never"><input type="hidden" name="from" value="practice"><label>Words the bot must never say<textarea name="phrase" rows="2" maxlength="300">' . esc_textarea(mb_substr($x['body'], 0, 300)) . '</textarea><small class="muted">Keep only the bad part. The bot will offer a call from your team instead.</small></label><button class="btn btn-small" type="submit">Save</button></form></details>';
    }
    if (empty($x['escalate'])) {
        echo '<details><summary>Send to a person instead</summary>';
        mycrms_bot_form('mycrms_bot_rule');
        echo '<input type="hidden" name="act" value="escalate"><input type="hidden" name="from" value="practice">' . $words . '<button class="btn btn-small" type="submit">Save</button></form></details>';
    }
    echo '</section></div>';
}
/** What the practice screen shows about one decision. */
function mycrms_bot_breakdown(string $text, array $r): array {
    [$conf, $why] = mycrms_bot_explain($r + ['rule'=>'']);
    $w = (array) ($r['state']['want'] ?? []);
    $want = array_filter([['buy'=>'Buy','rent'=>'Rent'][$w['mode'] ?? ''] ?? '', array_diff_key($w, ['mode'=>1,'project_id'=>1]) ? mycrms_bot_want_text($w, 'en') : '']);
    return ['text'=>$text,'body'=>(string) ($r['body'] ?? $r['reply']),'lang'=>(string) $r['lang'],'intent'=>(string) ($r['intent'] ?: $r['silent_reason']),'want'=>implode(', ', $want),'records'=>array_column((array) $r['records'], 'title'),
        'rule'=>(string) ($r['rule'] ?? ''),'faq'=>(int) ($r['faq'] ?? 0),'example'=>(string) ($r['example'] ?? ''),'conf'=>$conf,'why'=>$why,'escalate'=>!empty($r['escalate'])];
}

/* ---------------- Rules ---------------- */

function mycrms_bot_rule_title(array $rule): string {
    if (($rule['act'] ?? '') === 'never') { return 'Never say “' . mb_substr((string) $rule['phrase'], 0, 80) . '”'; }
    $kind = mycrms_bot_kinds()[$rule['intent'] ?? ''] ?? ''; $words = (string) ($rule['words'] ?? '');
    return 'If ' . implode(' and ', array_filter([$words !== '' ? '“' . mb_substr($words, 0, 80) . '”' : '', $kind !== '' ? 'it is: ' . $kind : '']));
}
function mycrms_bot_view_rules(): void {
    $rules = mycrms_bot_rules(); $stats = mycrms_bot_week();
    $id = mycrms_request_key($_GET, 'edit'); $e = $rules[$id] ?? null; $act = $e['act'] ?? 'reply';
    echo '<p class="muted">The first rule that fits is used. Rules cannot change STOP, prices, bookings, or chats that must go to a person.</p>'
        . '<section class="card"><details' . ($e || !$rules ? ' open' : '') . ' id="rule"><summary>' . ($e ? 'Edit rule' : 'New rule') . '</summary>';
    mycrms_bot_form('mycrms_bot_rule', 'bot-rule-form');
    echo '<input type="hidden" name="id" value="' . esc_attr($e ? $id : '') . '"><label>What to do';
    mycrms_select('act', ['reply'=>'Send my reply','escalate'=>'Send to a person','never'=>'Never say some words'], $act);
    echo '</label><div class="bot-if"><label>If the customer writes<textarea name="words" rows="2" maxlength="500" placeholder="parking, car parking">' . esc_textarea((string) ($e['words'] ?? '')) . '</textarea></label><label>And the message is about';
    mycrms_select('intent', mycrms_bot_kinds(), (string) ($e['intent'] ?? ''), 'Anything');
    echo '</label></div><div class="bot-then"><p class="bot-label">Then reply</p>';
    mycrms_bot_lang_fields('reply', (array) ($e['reply'] ?? []));
    echo '<small class="muted">An empty language uses the normal reply. You can use ' . esc_html(implode(' ', MYCRMS_BOT_TOKENS)) . '</small></div>'
        . '<label class="bot-never">Words the bot must never say<textarea name="phrase" rows="2" maxlength="300">' . esc_textarea((string) ($e['phrase'] ?? '')) . '</textarea></label>'
        . '<div class="form-actions"><button class="btn" type="submit">Save rule</button>' . ($e ? '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('chatbot/improve', ['view'=>'rules'])) . '">Cancel</a>' : '') . '</div></form></details></section><section class="card"><h2>Your rules (' . count($rules) . ')</h2>';
    if (!$rules) { echo '<p class="muted">None yet. You can also make one from Practice: press “Edit this reply”.</p>'; }
    $n = 0; $total = count($rules);
    foreach ($rules as $rid => $r) {
        $n++; $on = !empty($r['on']); $hidden = '<input type="hidden" name="id" value="' . esc_attr($rid) . '">';
        echo '<div class="bot-qa' . ($on ? '' : ' off') . '"><p><strong>' . esc_html(mycrms_bot_rule_title($r)) . '</strong></p>';
        if ($r['act'] === 'escalate') { echo '<p>Then: send to a person</p>'; }
        foreach ($r['act'] === 'reply' ? (array) $r['reply'] : [] as $lang => $say) { if ($say !== '') { echo '<p><span class="badge">' . esc_html(MYCRMS_BOT_LANGS[$lang] ?? $lang) . '</span> ' . esc_html($say) . '</p>'; } }
        echo '<small class="muted">Used ' . mycrms_plural((int) ($stats['rules'][$rid] ?? 0), 'time') . ' this week</small><div class="btn-row bot-tools">';
        mycrms_bot_form('mycrms_bot_rule');
        echo $hidden . '<button class="btn btn-ghost btn-small" type="submit" name="do" value="' . ($on ? 'off">Turn off' : 'on">Turn on') . '</button><button class="btn btn-ghost btn-small" type="submit" name="do" value="up" aria-label="Move up"' . ($n === 1 ? ' disabled' : '') . '>↑</button><button class="btn btn-ghost btn-small" type="submit" name="do" value="down" aria-label="Move down"' . ($n === $total ? ' disabled' : '') . '>↓</button></form>'
            . '<a class="btn btn-ghost btn-small" href="' . esc_url(mycrms_url('chatbot/improve', ['view'=>'rules','edit'=>$rid]) . '#rule') . '">Edit</a>';
        mycrms_bot_form('mycrms_bot_rule', '', mycrms_confirm_attrs('Delete rule', 'The bot will stop using this rule. You can undo it in History.'));
        echo $hidden . '<button class="btn btn-ghost btn-small" type="submit" name="do" value="delete">Delete</button></form></div>';
        if ($r['act'] !== 'never') {
            $sample = trim((string) (preg_split('/[,\n]+/', (string) $r['words'])[0] ?? '')) ?: (['greet'=>'Hi','ask'=>'I want a flat','close'=>'Thanks','sell'=>'I want to sell my flat','visit_ask'=>'I want to visit','callback_ask'=>'Call me'][$r['intent']] ?? '');
            mycrms_bot_form('mycrms_bot_test', 'bot-copy');
            echo '<input type="hidden" name="back" value="improve"><input type="hidden" name="fresh" value="1"><input name="message" maxlength="1000" required aria-label="Test message" placeholder="Test message" value="' . esc_attr($sample) . '"><button class="btn btn-small" type="submit">Test</button></form>';
        }
        echo '</div>';
    }
    echo '</section>';
}
add_action('admin_post_mycrms_bot_rule', function (): void {
    mycrms_bot_guard('mycrms_bot_rule', 1);
    $rules = mycrms_bot_rules(); $id = mycrms_request_key($_POST, 'id'); $do = mycrms_request_key($_POST, 'do');
    if ($do !== '') {
        if (!isset($rules[$id])) { mycrms_bot_done('rules', 'That rule was not found.', true); }
        $title = mycrms_bot_rule_title($rules[$id]);
        if ($do === 'delete') { mycrms_bot_brain_save(['rules'=>[$id=>null]], 'Rule deleted: ' . $title); mycrms_bot_done('rules', 'Rule deleted. You can undo it in History.'); }
        if ($do === 'on' || $do === 'off') { mycrms_bot_brain_save(['rules'=>[$id=>['on'=>$do === 'on' ? 1 : 0] + $rules[$id]]], 'Rule turned ' . $do . ': ' . $title); mycrms_bot_done('rules', 'Rule turned ' . $do . '.'); }
        $ids = array_keys($rules); $at = array_search($id, $ids, true); $other = $ids[$at + ($do === 'up' ? -1 : 1)] ?? '';
        if ($other !== '' && in_array($do, ['up','down'], true)) {
            mycrms_bot_brain_save(['rules'=>[$id=>['pri'=>$rules[$other]['pri']] + $rules[$id],$other=>['pri'=>$rules[$id]['pri']] + $rules[$other]]], 'Rule moved ' . $do . ': ' . $title);
        }
        mycrms_bot_done('rules', 'Order saved.');
    }
    $from = mycrms_request_key($_POST, 'from') === 'practice' ? '' : 'rules'; $back = $id !== '' ? ['edit'=>$id] : [];
    $act = mycrms_request_key($_POST, 'act'); $intent = mycrms_request_key($_POST, 'intent');
    if (!in_array($act, ['reply','escalate','never'], true)) { wp_die('Unknown choice.'); }
    $words = mycrms_bot_keywords(mycrms_request_textarea($_POST, 'words'));
    $rule = ['act'=>$act,'words'=>$words,'intent'=>isset(mycrms_bot_kinds()[$intent]) ? $intent : '','reply'=>[],'phrase'=>''];
    if ($act === 'never') {
        $rule['words'] = $rule['intent'] = ''; $rule['phrase'] = mb_substr(mycrms_request_textarea($_POST, 'phrase'), 0, 300);
        if (mb_strlen(trim(mycrms_bot_flat($rule['phrase']))) < 4) { mycrms_bot_done($from, 'Write the words the bot must never say, at least 4 letters.', true, $back); }
    } elseif (trim(mycrms_bot_flat($words)) === '' && $rule['intent'] === '') { mycrms_bot_done($from, 'Write the customer’s words, or choose what the message is about.', true, $back); }
    // "Edit this reply" twice, or in another language, updates the same rule.
    if ($id === '') { foreach ($rules as $rid => $r) { if ([$r['act'],$r['words'],$r['intent'],$r['phrase']] === [$act,$rule['words'],$rule['intent'],$rule['phrase']]) { $id = (string) $rid; break; } } }
    $old = $rules[$id] ?? null;
    if ($act === 'reply') {
        $hidden = null;
        foreach (array_keys(MYCRMS_BOT_LANGS) as $lang) {
            $say = isset($_POST['reply_' . $lang]) ? mb_substr(mycrms_request_textarea($_POST, 'reply_' . $lang), 0, 1000) : (string) ($old['reply'][$lang] ?? '');
            if ($say === '') { continue; }
            if ($bad = mycrms_bot_problem($say, MYCRMS_BOT_TOKENS)) { mycrms_bot_done($from, 'Not saved. ' . $bad, true, $back); }
            $hidden = $hidden ?? mycrms_bot_hidden(mycrms_bot_inventory(), true);
            if ($hidden && ($name = mycrms_bot_find($say, $hidden)) !== '') { mycrms_bot_done($from, 'Not saved. “' . $name . '” is sold or switched off, so the bot may not talk about it.', true, $back); }
            $rule['reply'][$lang] = $say;
        }
        if (!$rule['reply']) { mycrms_bot_done($from, 'Write a reply in at least one language.', true, $back); }
    }
    if (!$old && count($rules) >= 100) { mycrms_bot_done($from, 'You have 100 rules. Delete one first.', true); }
    $pris = array_map(static fn($r) => (int) $r['pri'], $rules);
    // A correction made in Practice goes on top, or an older rule could keep hiding it.
    $rule += ['on'=>$old ? (int) $old['on'] : 1,'pri'=>$old ? (int) $old['pri'] : ($pris ? ($from === '' ? min($pris) - 1 : max($pris) + 1) : 1)];
    $id = $old ? $id : 'r' . bin2hex(random_bytes(4));
    mycrms_bot_brain_save(['rules'=>[$id=>$rule]], 'Rule saved: ' . mycrms_bot_rule_title($rule));
    mycrms_bot_done($from, 'Rule saved.' . ($from === '' ? ' Send the message again to see the new reply.' : ''));
});

/* ---------------- Messages: the wording of every ready-made text ---------------- */

/** group => [key => title] */
function mycrms_bot_text_groups(): array {
    return ['Hello and goodbye'=>['greet'=>'Greeting','greet_again'=>'Greeting, second time','intro'=>'Who is writing (first line)','close'=>'Closing','ok_no'=>'Customer says no','away'=>'Office is closed','stop'=>'After STOP (once)','bot'=>'“Are you a bot?”'],
        'Asking the requirement'=>['q_mode'=>'Buy or rent','q_loc'=>'Area','q_bhk'=>'BHK','q_budget'=>'Budget','q_pick'=>'Which one','q_visit'=>'Want to visit'],
        'Property match'=>['found'=>'Match','found_many'=>'Many matches','near'=>'Close to the budget','none'=>'No match','no_loc'=>'No match in that area','empty'=>'No property at all','project'=>'Project without unit prices','gone'=>'No longer available'],
        'Price and location'=>['price'=>'Price','on_request'=>'No price saved','location'=>'Location','deal'=>'Price talk'],
        'Visit and call'=>['visit_when'=>'Ask day and time','visit_time'=>'Ask only the time','visit_hours'=>'Time not possible','visit_ok'=>'Visit noted','visit_cancel'=>'Visit cancelled','cb_when'=>'Ask call time','cb_ok'=>'Call noted'],
        'Person needed'=>['human'=>'Passing to a person','team_phone'=>'Your phone number','sorry'=>'Complaint','legal'=>'Legal or payment'],
        'Does not know'=>['fallback'=>'Not understood','unknown'=>'Detail not saved','media'=>'Customer sent a file','sell'=>'Wants to sell'],
        'Your office'=>['office'=>'Office address','website'=>'Website','areas'=>'Areas you serve','timings'=>'Office hours'],
        'Small words'=>['month'=>'Per month','possession'=>'Possession','upto'=>'Up to','above'=>'From','this'=>'Your requirement','n_usp'=>'Note: why buy','n_visit'=>'Note: visit timing','n_call'=>'Note: whom to call']];
}
/** The ready-made text as the Owner should see it. */
function mycrms_bot_text_default(string $key, string $lang): string {
    $c = mycrms_bot_config();
    return strtr(mycrms_bot_texts()[$key][['en'=>0,'hi'=>1,'hinglish'=>2][$lang]], ['{hi}'=>$c['tone'] === 'professional' ? 'Hello' : 'Hi','{biz}'=>'{business}','{bot,}'=>trim((string) $c['bot_name']) === '' ? '' : '{bot}, ']);
}
/** The wording in use now: the Owner's, older Setup text, or the ready-made one. */
function mycrms_bot_text_now(string $key, string $lang): string {
    $own = trim((string) (mycrms_bot_brain()['texts'][$key][$lang] ?? ''));
    if ($own !== '') { return $own; }
    $option = ['greet'=>'greeting','fallback'=>'fallback','away'=>'away_message'][$key] ?? '';
    return ($option !== '' ? mycrms_bot_legacy($option, $key, $lang, mycrms_bot_brain()['texts']) : '') ?: mycrms_bot_text_default($key, $lang);
}
/** [placeholders this text may use, placeholders it must keep] */
function mycrms_bot_text_tokens(string $key): array {
    preg_match_all('/\{[a-z]+\}/', mycrms_bot_text_default($key, 'en'), $m);
    return [array_values(array_unique(array_merge($m[0], $key === 'team_phone' ? [] : ['{name}','{business}','{bot}','{from}','{to}']))), array_values(array_intersect(array_unique($m[0]), ['{facts}','{line}','{when}','{v}','{phone}']))];
}
function mycrms_bot_view_messages(): void {
    $open = mycrms_request_key($_GET, 'key');
    echo '<p class="muted">Change the words of any ready-made message. Words in { } are filled in by the bot.</p>';
    foreach (mycrms_bot_text_groups() as $group => $keys) {
        echo '<section class="card bot-texts"><h2>' . esc_html($group) . '</h2>';
        foreach ($keys as $key => $title) {
            $now = []; $changed = false;
            foreach (array_keys(MYCRMS_BOT_LANGS) as $lang) { $now[$lang] = mycrms_bot_text_now($key, $lang); $changed = $changed || $now[$lang] !== mycrms_bot_text_default($key, $lang); }
            echo '<details id="t-' . esc_attr($key) . '"' . ($open === $key ? ' open' : '') . '><summary><span>' . esc_html($title) . '</span>' . ($changed ? '<span class="badge">Changed</span>' : '') . '</summary>';
            mycrms_bot_form('mycrms_bot_text');
            echo '<input type="hidden" name="key" value="' . esc_attr($key) . '">';
            mycrms_bot_lang_fields('text', $now);
            echo '<small class="muted">' . ($key === 'stop' ? 'Empty: the bot stays silent after STOP. If you write something, it is sent one time only. ' : '') . 'You can use ' . esc_html(implode(' ', mycrms_bot_text_tokens($key)[0])) . '</small><div class="btn-row"><button class="btn btn-small" type="submit">Save</button>'
                . ($changed ? '<button class="btn btn-ghost btn-small" type="submit" name="reset" value="1">Reset to default</button>' : '') . '</div></form></details>';
        }
        echo '</section>';
    }
}
add_action('admin_post_mycrms_bot_text', function (): void {
    mycrms_bot_guard('mycrms_bot_text', 1);
    $key = mycrms_request_key($_POST, 'key'); $title = array_merge(...array_values(mycrms_bot_text_groups()))[$key] ?? '';
    if ($title === '') { wp_die('Unknown message.'); }
    $back = ['key'=>$key]; $reset = !empty($_POST['reset']);
    $texts = (array) (mycrms_bot_brain()['texts'][$key] ?? []); $before = $texts;
    foreach (array_keys(MYCRMS_BOT_LANGS) as $lang) {
        if ($reset) { $texts[$lang] = ''; continue; } // '' = ready-made text, also when Setup holds an older one
        if (!isset($_POST['text_' . $lang])) { continue; }
        $say = mb_substr(mycrms_request_textarea($_POST, 'text_' . $lang), 0, 1000); $flat = static fn(string $s): string => trim((string) preg_replace('/\s+/u', ' ', $s));
        if ($flat($say) === $flat(mycrms_bot_text_now($key, $lang))) { continue; }
        if ($say === '' || $flat($say) === $flat(mycrms_bot_text_default($key, $lang))) { $texts[$lang] = ''; continue; }
        if ($bad = mycrms_bot_text_problem($key, $say)) { mycrms_bot_done('messages', 'Not saved (' . MYCRMS_BOT_LANGS[$lang] . '). ' . $bad, true, $back); }
        $texts[$lang] = $say;
    }
    if ($texts !== $before) { mycrms_bot_brain_save(['texts'=>[$key=>$texts]], ($reset ? 'Message reset: ' : 'Message changed: ') . $title); }
    mycrms_bot_done('messages', $reset ? 'Back to the ready-made message.' : 'Message saved.', false, $back);
});

/* ---------------- Review and weekly numbers ---------------- */

/** Counts of the last 7 days from the notes saved beside each bot message. */
function mycrms_bot_week(): array {
    global $wpdb;
    $out = ['rules'=>[],'faqs'=>[],'match'=>0,'none'=>0,'handed'=>[]];
    $rows = (array) $wpdb->get_results($wpdb->prepare('SELECT m.id,m.chat_id,m.meta,m.created_at FROM ' . mycrms_table('bot_messages') . " m WHERE m.sender='bot' AND m.status<>'failed' AND m.created_at>=%s AND m.meta LIKE %s ORDER BY m.id DESC LIMIT 5000", date('Y-m-d H:i:s', current_time('timestamp') - WEEK_IN_SECONDS), '{%'));
    foreach ($rows as $r) {
        $m = (array) json_decode((string) $r->meta, true); $i = (string) ($m['i'] ?? '');
        if (!empty($m['r'])) { $out['rules'][$m['r']] = ($out['rules'][$m['r']] ?? 0) + 1; }
        if (!empty($m['f'])) { $out['faqs'][$m['f']] = ($out['faqs'][$m['f']] ?? 0) + 1; }
        if ($i === 'show') { $out['match']++; } elseif ($i === 'no_match') { $out['none']++; }
        if (!empty($m['e']) && empty($m['ok']) && $i !== 'escalate_unknown' && count($out['handed']) < 30) { $out['handed'][] = (object) ['id'=>(int) $r->id,'chat_id'=>(int) $r->chat_id,'intent'=>$i,'question'=>(string) ($m['q'] ?? ''),'lang'=>(string) ($m['l'] ?? 'en'),'created_at'=>$r->created_at]; }
    }
    arsort($out['rules']); arsort($out['faqs']);
    return $out;
}
function mycrms_bot_view_review(): void {
    global $wpdb;
    $w = mycrms_bot_week(); $asked = mycrms_table('bot_unanswered'); $since = date('Y-m-d H:i:s', current_time('timestamp') - WEEK_IN_SECONDS);
    $top = (array) $wpdb->get_results($wpdb->prepare("SELECT LOWER(TRIM(question)) question, COUNT(*) n FROM $asked WHERE created_at>=%s GROUP BY LOWER(TRIM(question)) ORDER BY n DESC LIMIT 5", $since));
    $rules = mycrms_bot_brain()['rules']; $total = $w['match'] + $w['none'];
    echo '<section class="card"><h2>Last 7 days</h2><div class="bot-week"><div><h3>Property found</h3>';
    if (!$total) { echo '<p class="muted">No property questions yet.</p>'; }
    else { echo '<p><strong>' . (int) round($w['match'] * 100 / $total) . '%</strong> found</p><meter min="0" max="' . $total . '" value="' . $w['match'] . '" aria-label="Property found"></meter><small class="muted">' . $w['match'] . ' found, ' . $w['none'] . ' not found</small>'; }
    echo '</div><div><h3>Most asked, not answered</h3>';
    if (!$top) { echo '<p class="muted">None.</p>'; }
    foreach ($top as $q) { echo '<p>' . esc_html(mb_substr((string) $q->question, 0, 80)) . ' <span class="badge">' . (int) $q->n . '</span></p>'; }
    echo '</div><div><h3>Most used rules</h3>';
    $used = array_slice(array_intersect_key($w['rules'], $rules), 0, 5, true);
    if (!$used) { echo '<p class="muted">None.</p>'; }
    foreach ($used as $id => $n) { echo '<p>' . esc_html(mycrms_bot_rule_title($rules[$id])) . ' <span class="badge">' . (int) $n . '</span></p>'; }
    echo '</div></div></section>';

    $open = (array) $wpdb->get_results("SELECT * FROM $asked WHERE done=0 ORDER BY id DESC LIMIT 30");
    foreach (['Bot could not answer'=>['q',$open],'Sent to a person this week'=>['m',$w['handed']]] as $title => [$kind, $rows]) {
        echo '<section class="card"><h2>' . esc_html($title) . '</h2>';
        if (!$rows) { echo '<p class="muted">Nothing to check.</p>'; }
        foreach ($rows as $q) {
            echo '<div class="bot-qa"><p><strong>' . esc_html((string) $q->question) . '</strong></p><small class="muted">' . esc_html(mycrms_join([ucfirst(str_replace(['escalate_','_'], ['',' '], (string) ($q->intent ?? ''))), MYCRMS_BOT_LANGS[$q->lang] ?? 'English', mycrms_dt($q->created_at)], ' · ')) . '</small><div class="btn-row">';
            mycrms_bot_form('mycrms_bot_test');
            echo '<input type="hidden" name="back" value="improve"><input type="hidden" name="fresh" value="1"><input type="hidden" name="message" value="' . esc_attr((string) $q->question) . '"><button class="btn btn-small" type="submit">Improve</button></form>'
                . ((int) $q->chat_id ? '<a class="btn btn-ghost btn-small" href="' . esc_url(mycrms_url('chatbot', ['chat'=>(int) $q->chat_id])) . '">Open chat</a>' : '');
            mycrms_bot_form('mycrms_bot_review');
            echo '<input type="hidden" name="kind" value="' . esc_attr($kind) . '"><input type="hidden" name="id" value="' . (int) $q->id . '"><button class="btn btn-ghost btn-small" type="submit">Done</button></form></div></div>';
        }
        echo '</section>';
    }
}
add_action('admin_post_mycrms_bot_review', function (): void {
    mycrms_bot_guard('mycrms_bot_review', 1);
    global $wpdb;
    $id = absint($_POST['id'] ?? 0);
    if (mycrms_request_key($_POST, 'kind') === 'q') { $ok = mycrms_bot_close_question($id); }
    else {
        $table = mycrms_table('bot_messages');
        $meta = json_decode((string) $wpdb->get_var($wpdb->prepare("SELECT meta FROM $table WHERE id=%d AND sender='bot'", $id)), true);
        $ok = is_array($meta) && $wpdb->update($table, ['meta'=>(string) wp_json_encode(['ok'=>1] + $meta, JSON_UNESCAPED_UNICODE)], ['id'=>$id]) !== false;
    }
    mycrms_bot_done('review', $ok ? 'Done.' : 'That item was not found.', !$ok);
});

/* ---------------- History ---------------- */

function mycrms_bot_view_history(): void {
    $rows = (array) get_option('mycrm_bot_history', []);
    echo '<section class="card"><h2>Last changes</h2>';
    if (!$rows) { echo '<p class="muted">No changes yet.</p>'; }
    foreach ($rows as $h) {
        echo '<div class="bot-qa bot-hist"><div><p>' . esc_html((string) $h['label']) . '</p><small class="muted">' . esc_html(mycrms_user_name((int) $h['user']) . ' · ' . mycrms_dt($h['at'])) . '</small></div>';
        mycrms_bot_form('mycrms_bot_undo', '', mycrms_confirm_attrs('Undo this change', 'This puts back what was there before this change. Later changes to the same item are replaced too.', 'Undo'));
        echo '<input type="hidden" name="id" value="' . esc_attr((string) $h['id']) . '"><button class="btn btn-ghost btn-small" type="submit">Undo</button></form></div>';
    }
    echo '</section>';
}
add_action('admin_post_mycrms_bot_undo', function (): void {
    mycrms_bot_guard('mycrms_bot_undo', 1);
    $ok = mycrms_bot_undo(mycrms_request_key($_POST, 'id'));
    mycrms_bot_done('history', $ok ? 'Change undone.' : 'That change is too old to undo.', !$ok);
});
