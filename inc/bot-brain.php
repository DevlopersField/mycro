<?php
/**
 * What the Owner teaches the WhatsApp assistant besides answers: rules, message wording and per-property notes.
 *
 * One option holds the draft: 'rules' => [id => rule], 'texts' => [key => [lang => text]], 'know' => ['p12'|'j7' => [off, usp, visit, call]],
 * 'identity' => [areas, address, website], 'examples' => [id => example]. The bot reads the live version of it: mycrms_bot_active() in inc/bot-doc.php.
 * Every save keeps the old value in the history option, so it can be undone.
 * Rules only change words. STOP, hand-overs, the on/off switch, bookings, prices and availability stay with the engine.
 */
if (!defined('ABSPATH')) { exit; }

const MYCRMS_BOT_HISTORY = 40;

/* ---------------- Storage and history ---------------- */
function mycrms_bot_brain(): array {
    $b = get_option('mycrm_bot_brain', []);
    $b = is_array($b) ? $b : [];
    foreach (['rules','texts','know','identity','examples'] as $part) { $b[$part] = (array) ($b[$part] ?? []); }
    return $b;
}
/** $changes: [part => [key => new value, or null to remove]]. $publish: let auto-update make it live. */
function mycrms_bot_brain_save(array $changes, string $label, bool $publish = true): void {
    $b = mycrms_bot_brain(); $old = [];
    foreach ($changes as $part => $rows) {
        foreach ($rows as $key => $value) {
            $old[$part][$key] = $b[$part][$key] ?? null;
            if ($value === null) { unset($b[$part][$key]); } else { $b[$part][$key] = $value; }
        }
    }
    $history = (array) get_option('mycrm_bot_history', []);
    array_unshift($history, ['id'=>bin2hex(random_bytes(4)),'at'=>mycrms_now(),'user'=>get_current_user_id(),'label'=>mb_substr($label, 0, 150),'old'=>$old]);
    update_option('mycrm_bot_brain', $b, false);
    update_option('mycrm_bot_history', array_slice($history, 0, MYCRMS_BOT_HISTORY), false);
    mycrms_audit('bot_changed', 'bot', 0, $label);
    if ($publish && !empty(mycrms_bot_update_state()['auto'])) { mycrms_bot_update('auto'); }
}
function mycrms_bot_undo(string $id): bool {
    foreach ((array) get_option('mycrm_bot_history', []) as $h) {
        if ($h['id'] === $id) { mycrms_bot_brain_save((array) $h['old'], 'Undo: ' . preg_replace('/^(Undo: )+/', '', (string) $h['label'])); return true; }
    }
    return false;
}

/* ---------------- What owner-written words may not do ---------------- */
/** Why this text cannot be used, or ''. Prices and property lists come only from the CRM; discounts only from a person. */
function mycrms_bot_unsafe(string $text): string {
    $t = (string) preg_replace('/\{[a-z_]+\}/', ' ', mycrms_bot_norm($text));
    if (mycrms_bot_has($t, 'discount|discounts|cashback|percent|special price|offer price|free of cost|for free|absolutely free|muft|guaranteed return|guaranteed returns|assured return|assured returns|best price|lowest price|final price|price kam|rate kam|kam kar denge|sasta|डिस्काउंट|छूट|मुफ्त|कैशबैक|प्रतिशत|कम कर देंगे|सस्ता') !== '' || preg_match('/\d\s*%/', $t)) {
        return 'Do not write discounts, offers or guarantees. Your team handles price talks.';
    }
    $n = (string) preg_replace_callback('/\+?\d[\d \-]{8,14}\d/', static fn($m) => in_array(strlen((string) preg_replace('/\D/', '', $m[0])), [10,11,12,13], true) ? ' ' : $m[0], $t); // phone numbers are fine
    $n = (string) preg_replace('/(?:pin ?code|pin|पिन)\D{0,4}\d{6}(?!\d)/u', ' ', $n);
    if (mycrms_bot_budget($n) !== [0, 0] || preg_match('/₹|(?<![\p{L}\d])(?:rs|inr|rupees|रुपये|रुपए)(?![\p{L}\p{M}])|(?<![\p{L}\d])\d{5,9}(?!\d)/u', $n)) {
        return 'Do not write prices or amounts. The bot reads prices from your CRM.';
    }
    foreach (preg_split('/(?<=[.!?।\n])/u', $t) as $s) {
        if (str_contains($s, '?')) { continue; }
        $claims = mycrms_bot_has($s, 'available|we have|hamare paas|उपलब्ध|हमारे पास') !== '' && mycrms_bot_has($s, 'no|not|nothing|don\'t|nahi|nahin|नहीं') === ''
            && mycrms_bot_has($s, 'flat|flats|apartment|apartments|villa|villas|plot|plots|shop|shops|office|offices|property|properties|house|फ्लैट|विला|प्लॉट|दुकान|प्रॉपर्टी|मकान') !== '';
        if ($claims || mycrms_bot_bhk($s) !== '') { return 'Do not write which properties are available. The bot reads them from your CRM.'; }
    }
    return '';
}
/** False when an answer to "are you a bot?" hides that it is one. */
function mycrms_bot_honest(string $text): bool {
    return mycrms_bot_has($text, 'bot|robot|chatbot|automated|automatic|बॉट|रोबोट|चैटबॉट|ऑटोमेटेड|ऑटोमैटिक') !== ''
        && mycrms_bot_has($text, 'no|not|never|nahi|nahin|nhi|human|real person|insaan|insan|नहीं|इंसान') === '';
}
/** Key words the way they are stored: "a, b, c". */
function mycrms_bot_keywords(string $words): string { return mb_substr(trim((string) preg_replace('/\s*[,\n|]+\s*/u', ', ', $words), ', '), 0, 500); }
/** Placeholders in the text that are not in $allowed. */
function mycrms_bot_bad_tokens(string $text, array $allowed): array {
    preg_match_all('/\{[^{}\s]*\}/u', $text, $m);
    return array_values(array_diff(array_unique($m[0]), $allowed));
}
/** Names the assistant must not say: items switched off, and with $sold also sold ones. Names shared with a visible item are left out. */
function mycrms_bot_hidden(array $inv, bool $sold = false): array {
    global $wpdb;
    $off = array_filter(mycrms_bot_brain()['know'], static fn($k) => !empty($k['off']));
    if (!$off && !$sold) { return []; }
    $ids = static fn(array $rows): array => array_flip(array_map(static fn($r) => (int) $r->id, $rows));
    $props = $ids($inv['props']); $projects = $ids($inv['projects']); $names = [];
    foreach ((array) $wpdb->get_results('SELECT id,title,status,city,location FROM ' . mycrms_table('properties') . ' ORDER BY id DESC LIMIT 5000') as $p) {
        if (!isset($props[(int) $p->id]) && ($sold || $p->status === 'available' || isset($off['p' . (int) $p->id]))) { $names[(string) $p->title] = $p->city . ' ' . $p->location; }
    }
    foreach ((array) $wpdb->get_results('SELECT id,name,status,city,location FROM ' . mycrms_table('projects') . ' ORDER BY id DESC LIMIT 1000') as $p) {
        if (!isset($projects[(int) $p->id]) && (isset($off['j' . (int) $p->id]) || ($sold && $p->status === 'sold_out'))) { $names[(string) $p->name] = $p->city . ' ' . $p->location; }
    }
    $visible = implode('|', array_map('mycrms_bot_flat', array_merge(mycrms_bot_places($inv), array_map(static fn($p) => $p->title . ' | ' . $p->project_name, $inv['props']), array_map(static fn($p) => (string) $p->name, $inv['projects']))));
    $out = [];
    foreach ($names as $name => $place) {
        $flat = mycrms_bot_flat((string) $name);
        if (str_contains($visible, $flat)) { continue; }
        // "2 BHK Flat in Baner" is a description, not a name.
        $skip = explode(' ', trim(mycrms_bot_flat($place)) . ' bhk flat flats apartment villa plot shop office house property for sale rent in at near new the and resale furnished semi ready');
        $rest = array_filter(explode(' ', trim($flat)), static fn($w) => mb_strlen($w) > 2 && !is_numeric($w) && !in_array($w, $skip, true));
        if ($rest) { $out[] = (string) $name; }
    }
    return $out;
}
/** True when owner-written words may be sent now: safe, and naming nothing that is switched off (or, for rules, sold). */
function mycrms_bot_sayable(string $text, array $inv, bool $sold = false): bool {
    if (mycrms_bot_unsafe($text) !== '') { return false; }
    $hidden = mycrms_bot_hidden($inv, $sold);
    return !$hidden || mycrms_bot_find($text, $hidden) === '';
}

/* ---------------- Notes on projects and properties ---------------- */
/** Removes what is switched off and puts the Owner's notes on the rest. A unit uses its project's note when it has none. */
function mycrms_bot_know(array $inv): array {
    $know = mycrms_bot_brain()['know'];
    $by_id = []; $off = [];
    foreach ($inv['projects'] as $p) {
        if (!empty($know['j' . (int) $p->id]['off'])) { $off[(int) $p->id] = mycrms_bot_flat((string) $p->name); }
        $p->notes = $by_id[(int) $p->id] = (array) ($know['j' . (int) $p->id] ?? []);
    }
    $inv['projects'] = array_values(array_filter($inv['projects'], static fn($p) => !isset($off[(int) $p->id])));
    $inv['props'] = array_values(array_filter($inv['props'], static function ($p) use ($know, $off): bool {
        if (!empty($know['p' . (int) $p->id]['off']) || !empty($know['j' . (int) $p->project_id]['off'])) { return false; }
        foreach ($off as $name) { if (trim($name) !== '' && str_contains(mycrms_bot_flat($p->project_name . ' | ' . $p->title), $name)) { return false; } }
        return true;
    }));
    foreach ($inv['props'] as $p) { $p->notes = array_filter((array) ($know['p' . (int) $p->id] ?? [])) + ($by_id[(int) $p->project_id] ?? []); }
    return $inv;
}
/** The one property or project the chat is about, or null. */
function mycrms_bot_item(array $inv, array $st, array $w, bool $named) {
    $focus = (int) ($st['focus'] ?: (count($st['shown']) === 1 ? $st['shown'][0] : 0));
    if (!$named && $focus) { foreach ($inv['props'] as $p) { if ((int) $p->id === $focus) { return $p; } } }
    if (empty($w['project'])) { return null; }
    foreach ($inv['projects'] as $p) { if ($p->name === $w['project']) { return $p; } }
    foreach ($inv['props'] as $p) { if ($p->title === $w['project'] || $p->project_name === $w['project']) { return $p; } }
    return null;
}
/** "\nVisit timing: ..." from the notes of $item, or ''. $field: usp | visit | call. */
function mycrms_bot_note($item, string $field, string $lang, array $inv): string {
    $v = $item ? trim((string) ($item->notes[$field] ?? '')) : '';
    return $v !== '' && mycrms_bot_sayable($v, $inv) ? "\n" . mycrms_bot_t('n_' . $field, $lang, ['v'=>$v]) : '';
}

/* ---------------- Rules ---------------- */
/** Kinds of message a rule may be tied to. Hand-overs, STOP and the "are you a bot" answer are not here on purpose. */
function mycrms_bot_kinds(): array {
    return ['greet'=>'Greeting','ask'=>'Bot asks the area','show'=>'Matching properties','no_match'=>'No match','price'=>'Price','location'=>'Location','possession'=>'Possession','size'=>'Size','details'=>'More details',
        'usp'=>'Highlights','contact'=>'Whom to call','office'=>'Your office','unknown_detail'=>'Detail not in CRM','gone'=>'No longer available','visit_ask'=>'Asks visit time','callback_ask'=>'Asks call time','sell'=>'Wants to sell','faq'=>'Taught answer','close'=>'Closing','declined'=>'Customer says no','fallback'=>'Not understood'];
}
/** Rules in the order they are tried: the draft's, or those given. */
function mycrms_bot_rules(?array $rules = null): array {
    $rules = $rules ?? mycrms_bot_brain()['rules'];
    uasort($rules, static fn($a, $b) => ($a['pri'] ?? 0) <=> ($b['pri'] ?? 0));
    return $rules;
}
function mycrms_bot_rule_hit(array $rule, string $text, string $intent): bool {
    $words = trim((string) ($rule['words'] ?? '')); $kind = (string) ($rule['intent'] ?? '');
    if ($words === '' && $kind === '') { return false; }
    if ($intent === 'escalate_unknown') { // only the customer's own words may answer this; else the hand-over stays
        if ($words === '') { return false; }
        $intent = 'fallback';
    }
    return ($kind === '' || $kind === $intent) && ($words === '' || mycrms_bot_has($text, implode('|', preg_split('/[,\n|]+/', $words))) !== '');
}
/** Applies the Owner's rules to the engine's decision $r. */
function mycrms_bot_apply_rules(string $text, array $state, array $r): array {
    $r += ['rule'=>'','faq'=>0,'example'=>''];
    $intent = (string) $r['intent']; $rules = mycrms_bot_rules(mycrms_bot_active()['rules']);
    if (!$rules || in_array($intent, ['stop','bot','media'], true)) { return $r; }
    $lang = $r['lang']; $inv = null;
    $fixed = str_starts_with($intent, 'escalate_') && $intent !== 'escalate_unknown'; // a person was asked for: no rule changes that
    $booked = in_array($intent, ['visit','callback'], true);
    foreach ($fixed ? [] : $rules as $id => $rule) {
        $act = $rule['act'] ?? '';
        if (empty($rule['on']) || !in_array($act, ['reply','escalate'], true) || !mycrms_bot_rule_hit($rule, $text, $intent)) { continue; }
        if ($act === 'escalate') {
            $r['rule'] = $id; $r['escalate'] = true;
            if (!$booked) { $r = mycrms_bot_reword($r, mycrms_bot_t('human', $lang), $state); $r['intent'] = 'escalate_rule'; $r['state']['ask'] = ''; $r['records'] = []; }
            break;
        }
        $say = trim((string) ($rule['reply'][$lang] ?? ''));
        // A booking confirmation must stay true, and an answer that covers a price or legal question is the Owner's taught answer.
        if ($say === '' || $booked || !empty($r['soft'])) { continue; }
        $inv = $inv ?? mycrms_bot_inventory();
        if (!mycrms_bot_sayable($say, $inv, true)) { continue; }
        $name = mycrms_bot_first_name((string) ($r['name'] ?? ''));
        $r = mycrms_bot_reword($r, mycrms_bot_fill($say, ['name'=>$name]), $state);
        $r['rule'] = $id; $r['escalate'] = false; $r['records'] = [];
        $by_words = trim((string) $rule['words']) !== '';
        if ($by_words) { $r['state']['miss'] = 0; }
        if (($rule['intent'] ?? '') === '') { // the customer did not see the engine's own question or list
            foreach (['ask'=>'','shown'=>[],'focus'=>0,'asked'=>[],'day'=>'','retry'=>0] as $k => $empty) { $r['state'][$k] = $state[$k] ?? $empty; }
        }
        $r['do'] = array_values(array_filter($r['do'], static fn($d) => $d[0] === 'notify' || ($d[0] === 'unanswered' && !$by_words)));
        if ($intent === 'escalate_unknown') { $r['intent'] = 'fallback'; }
        break;
    }
    // "Never say this": checked last, on whatever is about to be sent.
    $banned = array_filter($rules, static fn($x) => !empty($x['on']) && ($x['act'] ?? '') === 'never' && mb_strlen(trim(mycrms_bot_flat((string) ($x['phrase'] ?? '')))) >= 4);
    $hit = static function (string $say) use ($banned): string {
        foreach ($banned as $id => $x) { if (str_contains(mycrms_bot_flat($say), mycrms_bot_flat((string) $x['phrase']))) { return (string) $id; } }
        return '';
    };
    if (($id = $hit($r['body'])) !== '') {
        $say = $r['escalate'] || $booked ? '' : mycrms_bot_t('unknown', $lang); $ask = 'cb_offer';
        if ($say === '' || $hit($say) !== '') { $say = mycrms_bot_t('human', $lang); $say = $hit($say) !== '' ? '' : $say; $r['escalate'] = true; $ask = ''; }
        $r = mycrms_bot_reword($r, $say, $state);
        $r['state'] = ['ask'=>$ask,'shown'=>[],'focus'=>0] + $r['state'];
        $r['rule'] = $id; $r['records'] = [];
        if ($say === '') { $r['silent_reason'] = 'never_say'; }
    }
    return $r;
}
/** Puts other words in the decision. The first message still says who is writing. */
function mycrms_bot_reword(array $r, string $say, array $state): array {
    $r['body'] = $say;
    $r['reply'] = $say !== '' && empty($state['greeted']) && $r['intent'] !== 'greet' ? mycrms_bot_t('intro', $r['lang'], ['name'=>'']) . "\n" . $say : $say;
    $r['state']['greeted'] = $say !== '' ? 1 : ($r['state']['greeted'] ?? 0);
    $r['silent_reason'] = '';
    return $r;
}

/* ---------------- Why the bot said it ---------------- */
/** [confidence, why] in plain words, for the practice screen. */
function mycrms_bot_explain(array $r): array {
    $intent = (string) $r['intent']; $rule = mycrms_bot_active()['rules'][$r['rule'] ?? ''] ?? null;
    if ($rule) {
        if ($rule['act'] === 'never') { return ['High','The normal reply had words you told the bot never to say.']; }
        return ['High', ($rule['act'] === 'escalate' ? 'Your rule passes this to a person.' : 'Your rule gave this reply.')];
    }
    if (!empty($r['example'])) { return ['High','The customer’s words match your example dialogue.']; }
    $why = ['office'=>['High','It used your office details.'],'faq'=>['High','The customer’s words match an answer you taught.'],'greet'=>['High','The customer said hello.'],'show'=>['High','These CRM records fit what the customer asked.'],'bot'=>['High','The customer asked if this is a bot. It always tells the truth.'],
        'stop'=>['High','The customer asked to stop messages.'],'opted_out'=>['High','The customer asked to stop messages earlier.'],'visit'=>['High','The customer gave a day and time for the visit.'],'callback'=>['High','The customer asked for a call.'],
        'visit_ask'=>['High','The customer wants a visit, but the day or time is missing.'],'callback_ask'=>['High','The customer wants a call, but the time is missing.'],'close'=>['High','The customer said thanks or bye.'],
        'usp'=>['High','It used your note in Bot Knowledge.'],'contact'=>['High','It used your note in Bot Knowledge.'],'media'=>['High','The customer sent a file. The bot cannot read files.'],
        'price'=>['High','It read the saved price in your CRM.'],'location'=>['High','It read the saved location in your CRM.'],'possession'=>['High','It read the possession date in your CRM.'],'size'=>['High','It read the saved size in your CRM.'],'details'=>['High','It read the saved details in your CRM.'],
        'ask'=>['Medium','It needs one more detail before it can search.'],'no_match'=>['Medium','Nothing in your CRM fits this.'],'unknown_detail'=>['Medium','This detail is not in your CRM, or the item is switched off.'],'gone'=>['Medium','That property is not available now.'],
        'sell'=>['Medium','The customer wants to sell or let a property.'],'declined'=>['Medium','The customer said no.'],
        'escalate_deal'=>['High','Price talks go to a person.'],'escalate_legal'=>['High','Legal and payment questions go to a person.'],'escalate_human'=>['High','The customer asked for a person.'],'escalate_complaint'=>['High','Complaints go to a person.'],
        'escalate_abuse'=>['High','Rude words. A person takes over.'],'escalate_blocked'=>['High','It has a word from your “always call a person” list.'],'escalate_cancel'=>['High','The customer wants to cancel something. A person confirms it.'],
        'escalate_unknown'=>['Low','It did not understand two times, so a person takes over.'],'ack'=>['Low','Nothing to answer, like “ok”.']][$intent] ?? ['Low','It did not find any word it knows.'];
    return $why;
}
/** What is saved beside each bot message, for the weekly numbers and the review list. */
function mycrms_bot_meta(array $r, string $text): string {
    $own = $r['intent'] !== 'away';
    return (string) wp_json_encode(array_filter(['i'=>$r['intent'],'r'=>$own ? ($r['rule'] ?? '') : '','f'=>$own ? (int) ($r['faq'] ?? 0) : 0,'e'=>empty($r['escalate']) ? 0 : 1,'l'=>$r['lang'],'q'=>mb_substr($text, 0, 200)]), JSON_UNESCAPED_UNICODE);
}
