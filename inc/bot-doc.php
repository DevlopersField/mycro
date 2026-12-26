<?php
/**
 * Bot Brain: one document with everything the WhatsApp bot knows, and its numbered versions.
 *
 * Forms and the document edit the draft (option mycrm_bot_brain). "Update Bot" or auto-update checks the draft and
 * copies its words to mycrm_bot_live, which the bot reads. Older versions are in mycrm_bot_versions.
 * Prices, availability, "Bot can talk about this" and the Setup screen are always read live, in every version.
 * Nothing here is written to a file: downloads are built on request for the Owner.
 */
if (!defined('ABSPATH')) { exit; }
require_once __DIR__ . '/bot-examples.php';

const MYCRMS_BOT_VERSIONS = 10; // older versions kept
const MYCRMS_BOT_IDENTITY = ['areas'=>['Areas served',300],'address'=>['Office address',300],'website'=>['Website',200]];

/* ---------------- Versions ---------------- */
/** The versioned part of a brain: words only. */
function mycrms_bot_words(array $b): array {
    $out = [];
    foreach (['rules','texts','identity','examples'] as $part) { $out[$part] = (array) ($b[$part] ?? []); }
    return $out;
}
/** What the bot uses now: the live version's words with today's notes and switches. Before the first version, the draft. */
function mycrms_bot_active(): array {
    $draft = mycrms_bot_brain(); $live = get_option('mycrm_bot_live', []);
    return is_array($live) && is_array($live['words'] ?? null) ? mycrms_bot_words($live['words']) + ['know'=>$draft['know']] : $draft;
}
function mycrms_bot_update_state(): array { return (array) get_option('mycrm_bot_update', []) + ['auto'=>1,'error'=>'','sig'=>'']; }

/** Problems that stop an update. */
function mycrms_bot_validate(array $w): array {
    $bad = []; $titles = array_merge(...array_values(mycrms_bot_text_groups()));
    foreach ($w['rules'] as $r) {
        if (!is_array($r) || !in_array($r['act'] ?? '', ['reply','escalate','never'], true)) { $bad[] = 'A rule is broken. Delete it and write it again.'; continue; }
        if ($p = mycrms_bot_rule_problem($r)) { $bad[] = mycrms_bot_rule_title($r) . ': ' . $p; }
    }
    foreach ($w['texts'] as $key => $langs) {
        foreach (isset($titles[$key]) ? (array) $langs : [] as $say) { if ((string) $say !== '' && ($p = mycrms_bot_text_problem($key, (string) $say))) { $bad[] = 'Message “' . $titles[$key] . '”: ' . $p; } }
    }
    foreach ($w['examples'] as $e) {
        if (is_array($e) && !empty($e['gone'])) { continue; }
        if ($p = mycrms_bot_example_problem((array) $e)) { $bad[] = 'Example “' . mb_substr((string) (array_values(array_filter((array) ($e['say'] ?? [])))[0] ?? ''), 0, 40) . '”: ' . $p; }
    }
    foreach ($w['identity'] as $k => $v) { if ($p = mycrms_bot_identity_problem((string) $k, (string) $v)) { $bad[] = $p; } }
    return $bad;
}
function mycrms_bot_rule_problem(array $r): string {
    if ($r['act'] === 'never') { return mb_strlen(trim(mycrms_bot_flat((string) ($r['phrase'] ?? '')))) < 4 ? 'Write the words the bot must never say, at least 4 letters.' : ''; }
    if (trim(mycrms_bot_flat((string) ($r['words'] ?? ''))) === '' && !isset(mycrms_bot_kinds()[$r['intent'] ?? ''])) { return 'Write the customer’s words, or choose what the message is about.'; }
    if ($r['act'] === 'escalate') { return ''; }
    $say = array_filter((array) ($r['reply'] ?? []));
    foreach ($say as $s) { if ($p = mycrms_bot_problem((string) $s, MYCRMS_BOT_TOKENS)) { return $p; } }
    return $say ? '' : 'Write a reply in at least one language.';
}
/** Why this wording of a ready-made message cannot be used, or ''. */
function mycrms_bot_text_problem(string $key, string $say): string {
    [$allowed, $must] = mycrms_bot_text_tokens($key);
    if ($p = mycrms_bot_problem($say, $allowed)) { return $p; }
    foreach ($must as $m) { if (!str_contains($say, $m)) { return 'Keep ' . $m . ' in the message. The bot puts CRM details there.'; } }
    return $key === 'bot' && !mycrms_bot_honest($say) ? 'When a customer asks, the bot must say clearly that it is a bot or automated.' : '';
}
function mycrms_bot_identity_problem(string $k, string $v): string {
    if ($v === '' || !isset(MYCRMS_BOT_IDENTITY[$k])) { return ''; }
    if ($k === 'website') { return preg_match('~^(https?://)?([a-z0-9-]+\.)+[a-z]{2,}(/\S*)?$~i', $v) ? '' : 'Website: write an address like www.example.com.'; }
    $p = mycrms_bot_problem($k === 'address' ? (string) preg_replace('/([\p{L}\p{M}][ ,\-]+)[1-9]\d{5}(?!\d)/u', '$1', $v, 1) : $v, []); // a PIN code is fine
    return $p === '' ? '' : MYCRMS_BOT_IDENTITY[$k][0] . ': ' . $p;
}
/** Things worth fixing that do not stop an update. */
function mycrms_bot_warnings(array $w, string $old_brand): array {
    $c = mycrms_bot_config(); $out = []; $say = [];
    if (trim((string) $c['team_phone']) === '') { $out[] = 'No team calling number. Add it in Setup.'; }
    foreach ($w['rules'] as $r) { $say = array_merge($say, array_values((array) ($r['reply'] ?? []))); }
    foreach ($w['examples'] as $e) { $say = array_merge($say, array_values((array) ($e['reply'] ?? []))); }
    $all = $say;
    foreach ($w['texts'] as $langs) { $all = array_merge($all, array_values((array) $langs)); }
    if ($old_brand !== '' && $old_brand !== $c['business_name']) {
        foreach ($all as $s) { if (mycrms_bot_has((string) $s, str_replace('|', ' ', $old_brand)) !== '') { $out[] = 'Some of your words still have the old name “' . $old_brand . '”. Write {business} there.'; break; } }
    }
    if ($say && ($hidden = mycrms_bot_hidden(mycrms_bot_inventory(), true))) {
        foreach ($say as $s) { if (($n = mycrms_bot_find((string) $s, $hidden)) !== '') { $out[] = 'A rule or example names “' . $n . '”, which is sold or switched off. The bot skips it.'; break; } }
    }
    return $out;
}

/** A small picture of the CRM data, to say what changed since the last version. */
function mycrms_bot_facts_now(): array {
    global $wpdb;
    $inv = mycrms_bot_inventory(); $items = []; $c = mycrms_bot_config();
    foreach ($inv['projects'] as $p) { $items['j' . (int) $p->id] = ['', md5((string) wp_json_encode($p))]; }
    foreach ($inv['props'] as $p) { $q = clone $p; unset($q->price); $items['p' . (int) $p->id] = [(string) (float) $p->price, md5((string) wp_json_encode($q))]; }
    return ['items'=>$items,'brand'=>(string) $c['business_name'],'setup'=>md5((string) wp_json_encode(array_diff_key($c, ['enabled'=>1,'business_name'=>1]))),
        'faq'=>md5((string) wp_json_encode($wpdb->get_results('SELECT id,keywords,answer_en,answer_hi,answer_hinglish FROM ' . mycrms_table('bot_faq') . ' WHERE active=1 ORDER BY id')))];
}
/** "3 prices changed", "1 rule added" ... Empty when nothing changed. */
function mycrms_bot_diff(array $w0, array $f0, array $w1, array $f1): array {
    $out = []; $n = [];
    $count = static function (string $one, string $many, string $what) use (&$n): void { $n["$one|$many|$what"] = ($n["$one|$many|$what"] ?? 0) + 1; };
    if ($f0) {
        if ($f0['brand'] !== $f1['brand']) { $out[] = 'Business name is now ' . $f1['brand']; }
        if ($f0['setup'] !== $f1['setup']) { $out[] = 'Setup changed'; }
        if ($f0['faq'] !== $f1['faq']) { $out[] = 'Taught answers changed'; }
        foreach ($f0['items'] + $f1['items'] as $k => $x) {
            [$one, $many] = $k[0] === 'j' ? ['project','projects'] : ['property','properties'];
            $a = $f0['items'][$k] ?? null; $b = $f1['items'][$k] ?? null;
            if (!$a) { $count($one, $many, 'added'); } elseif (!$b) { $count($one, $many, 'no longer offered'); }
            else { if ($a[0] !== $b[0]) { $count('price', 'prices', 'changed'); } if ($a[1] !== $b[1]) { $count($one, $many, 'updated'); } }
        }
    }
    foreach (['rules'=>['rule','rules'],'texts'=>['message','messages'],'examples'=>['example','examples'],'identity'=>['office detail','office details']] as $part => [$one, $many]) {
        foreach ($w0[$part] + $w1[$part] as $k => $x) {
            $a = $w0[$part][$k] ?? null; $b = $w1[$part][$k] ?? null;
            if ($a != $b) { $count($one, $many, $b === null || !empty($b['gone']) ? 'removed' : ($a === null ? 'added' : 'changed')); }
        }
    }
    foreach ($n as $k => $num) { [$one, $many, $what] = explode('|', $k); $out[] = $num . ' ' . ($num === 1 ? $one : $many) . ' ' . $what; }
    return $out;
}
/**
 * Checks the draft and makes it the live version. $how: manual | auto | rollback. Returns [ok, message].
 * Auto-updates less than a minute apart share one version.
 */
function mycrms_bot_update(string $how, string $note = ''): array {
    $words = mycrms_bot_words(mycrms_bot_brain()); $state = mycrms_bot_update_state(); $live = (array) get_option('mycrm_bot_live', []);
    $errors = mycrms_bot_validate($words); $before = (string) $state['error'];
    $state['sig'] = mycrms_bot_sig(); $state['error'] = $errors[0] ?? '';
    update_option('mycrm_bot_update', $state, false);
    if ($errors) {
        if ($how === 'auto' && $before !== $errors[0]) {
            mycrms_notify_user(mycrms_intake_owner(), 'WhatsApp bot update failed', $errors[0] . ' The bot still uses the last good version. Open Talk Improver to fix it.');
        }
        return [false, 'Not updated. ' . $errors[0] . (count($errors) > 1 ? ' And ' . (count($errors) - 1) . ' more.' : '') . ' The bot still uses the last good version.'];
    }
    $facts = mycrms_bot_facts_now(); $saved = (array) get_option('mycrm_bot_facts', []) + ['now'=>[],'before'=>[]];
    $old = mycrms_bot_words((array) ($live['words'] ?? [])); $versions = array_values((array) get_option('mycrm_bot_versions', []));
    $diff = mycrms_bot_diff($old, $saved['now'], $words, $facts);
    if ($live && !$diff) { return [true, 'The bot is already up to date.']; }
    $warn = mycrms_bot_warnings($words, (string) ($live['brand'] ?? ''));
    if ($how === 'auto' && $versions && ($live['how'] ?? '') === 'auto' && strtotime(mycrms_now()) - strtotime((string) $live['at']) < MINUTE_IN_SECONDS) {
        $diff = mycrms_bot_diff(mycrms_bot_words((array) $versions[0]['words']), $saved['before'], $words, $facts) ?: ['No difference'];
        $n = (int) $live['n'];
    } else {
        if ($live) { array_unshift($versions, $live); $saved['before'] = $saved['now']; }
        $n = (int) ($live['n'] ?? 0) + 1;
    }
    if (!$live) { $diff = ['First version']; }
    if ($note !== '') { array_unshift($diff, $note); }
    update_option('mycrm_bot_versions', array_slice($versions, 0, MYCRMS_BOT_VERSIONS), false);
    update_option('mycrm_bot_facts', ['now'=>$facts,'before'=>$saved['before']], false);
    update_option('mycrm_bot_live', ['n'=>$n,'at'=>mycrms_now(),'user'=>get_current_user_id(),'how'=>$how,'diff'=>$diff,'warn'=>$warn,'brand'=>$facts['brand'],'words'=>$words], false);
    if ($how !== 'auto') { mycrms_audit('bot_updated', 'bot', $n, 'Version ' . $n . ': ' . implode(', ', $diff)); }
    return [true, 'Bot updated to version ' . $n . '. ' . implode(', ', $diff) . '.'];
}
/** Puts an older version's words back as a new version. Prices, availability and the on/off switches of projects stay as they are today. */
function mycrms_bot_rollback(int $n): array {
    foreach ((array) get_option('mycrm_bot_versions', []) as $v) {
        if ((int) $v['n'] !== $n) { continue; }
        $words = mycrms_bot_words((array) $v['words']);
        if ($bad = mycrms_bot_validate($words)) { return [false, 'Not changed. ' . $bad[0]]; }
        $now = mycrms_bot_words(mycrms_bot_brain()); $changes = [];
        foreach ($words as $part => $rows) { foreach ($rows + $now[$part] as $k => $x) { if (($rows[$k] ?? null) != ($now[$part][$k] ?? null)) { $changes[$part][$k] = $rows[$k] ?? null; } } }
        if ($changes) { mycrms_bot_brain_save($changes, 'Went back to version ' . $n, false); }
        return mycrms_bot_update('rollback', 'Went back to version ' . $n);
    }
    return [false, 'That version is not kept any more.'];
}
/** Changes whenever anything the bot knows changes. One light query per table. */
function mycrms_bot_sig(): string {
    global $wpdb;
    $s = wp_json_encode([mycrms_bot_brain(), array_diff_key(mycrms_bot_config(), ['enabled'=>1])]);
    foreach (['properties'=>'title,listing_type,property_type,bhk,price,city,location,project_name,project_id,floor,area_sqft,status','projects'=>'name,city,location,possession_date,status','bot_faq'=>'keywords,answer_en,answer_hi,answer_hinglish,active'] as $table => $cols) {
        $cols = implode(',', array_map(static fn($c) => "COALESCE($c,'')", explode(',', $cols)));
        $s .= '|' . $wpdb->get_var("SELECT CONCAT(COUNT(*),'-',COALESCE(SUM(CRC32(CONCAT_WS('|',id,$cols))),0)) FROM " . mycrms_table($table));
    }
    return md5($s);
}
/** Once a minute, and only when something changed. */
function mycrms_bot_auto_tick(): void {
    if (get_option('mycrm_bot_db') !== '1') { return; }
    $state = mycrms_bot_update_state();
    if (!empty($state['auto']) && $state['sig'] !== mycrms_bot_sig()) { mycrms_bot_update('auto'); }
}
add_action('mycrms_automation_tick', 'mycrms_bot_auto_tick', 50);

/* ---------------- The document ---------------- */
/** The whole brain as plain data. The .json download is this; the .md download is the same thing written out. */
function mycrms_bot_doc(): array {
    global $wpdb;
    $b = mycrms_bot_brain(); $c = mycrms_bot_config(); $langs = array_keys(MYCRMS_BOT_LANGS);
    $doc = ['format'=>'mycrm-bot-brain','version'=>(int) (((array) get_option('mycrm_bot_live', []))['n'] ?? 0),
        'setup'=>['brand'=>(string) $c['business_name'],'bot_name'=>(string) $c['bot_name'],'team_number'=>(string) $c['team_phone'],'office_hours'=>$c['hours_from'] . ' to ' . $c['hours_to']],
        'identity'=>[],'scripts'=>[],'rules'=>[],'examples'=>[],'answers'=>[],'projects'=>[],'properties'=>[]];
    foreach (MYCRMS_BOT_IDENTITY as $k => $x) { $doc['identity'][$k] = (string) ($b['identity'][$k] ?? ''); }
    foreach (mycrms_bot_text_groups() as $keys) { foreach ($keys as $key => $title) { foreach ($langs as $l) { $doc['scripts'][$key][$l] = mycrms_bot_text_now($key, $l); } } }
    foreach (mycrms_bot_rules() as $id => $r) {
        $doc['rules'][] = ['id'=>(string) $id,'do'=>$r['act'],'on'=>empty($r['on']) ? 'no' : 'yes','words'=>(string) ($r['words'] ?? ''),'about'=>(string) ($r['intent'] ?? ''),'never_say'=>(string) ($r['phrase'] ?? '')] + ['reply'=>(array) ($r['reply'] ?? [])];
    }
    foreach (mycrms_bot_examples($b['examples']) as $id => $e) { $doc['examples'][] = ['id'=>(string) $id] + $e; }
    foreach ((array) $wpdb->get_results('SELECT keywords,answer_en,answer_hi,answer_hinglish FROM ' . mycrms_table('bot_faq') . ' WHERE active=1 ORDER BY id LIMIT 500') as $f) {
        $doc['answers'][] = ['words'=>(string) $f->keywords,'en'=>(string) $f->answer_en,'hi'=>(string) $f->answer_hi,'hinglish'=>(string) $f->answer_hinglish];
    }
    $inv = mycrms_bot_inventory(); $notes = static fn($p): array => array_filter(['why_buy'=>(string) ($p->notes['usp'] ?? ''),'visit_timing'=>(string) ($p->notes['visit'] ?? ''),'whom_to_call'=>(string) ($p->notes['call'] ?? '')]);
    foreach ($inv['projects'] as $p) { $doc['projects'][] = ['id'=>(int) $p->id,'name'=>(string) $p->name,'area'=>implode(', ', array_unique(array_filter([$p->location, $p->city]))),'status'=>(string) $p->status,'possession'=>mycrms_possession_label((string) $p->possession_date)] + $notes($p); }
    foreach ($inv['props'] as $p) {
        $doc['properties'][] = ['id'=>(int) $p->id,'name'=>(string) $p->title,'project'=>(string) $p->project_name,'area'=>implode(', ', array_unique(array_filter([$p->location, $p->city]))),'for'=>(string) $p->listing_type,'type'=>(string) $p->property_type,
            'bhk'=>(string) $p->bhk,'price'=>(float) $p->price,'size_sqft'=>(float) $p->area_sqft] + $notes($p);
    }
    return $doc;
}
function mycrms_bot_doc_md(array $doc): string {
    $line = static fn(string $k, string $v): string => "- $k: " . trim((string) preg_replace('/\R/u', "\n    ", $v)) . "\n";
    $titles = array_merge(...array_values(mycrms_bot_text_groups())); $s = $doc['setup'];
    $md = "# Bot Brain\n> Change the words after each “:”. Start a new line of the same text with 4 spaces. Prices and properties come from the CRM.\n\n## Identity\n"
        . "> The first four lines are changed in Setup.\n" . $line('brand', $s['brand']) . $line('bot name', $s['bot_name']) . $line('team number', $s['team_number']) . $line('office hours', $s['office_hours']);
    foreach ($doc['identity'] as $k => $v) { $md .= $line($k, $v); }
    $md .= "\n## Scripts\n> Words in { } are filled in by the bot.\n";
    foreach ($doc['scripts'] as $key => $langs) { $md .= "\n### $key ({$titles[$key]})\n"; foreach ($langs as $l => $v) { $md .= $line($l, $v); } }
    $md .= "\n## Rules\n> do: reply, escalate or never. The first rule that fits is used. For a new rule write “### new”.\n";
    foreach ($doc['rules'] as $r) {
        $md .= "\n### {$r['id']}\n" . $line('do', $r['do']) . $line('on', $r['on']);
        if ($r['do'] === 'never') { $md .= $line('never say', $r['never_say']); continue; }
        $md .= $line('words', $r['words']) . $line('about', $r['about']);
        foreach ($r['reply'] as $l => $v) { $md .= $line($l, (string) $v); }
    }
    $md .= "\n## Examples\n> How the bot should talk. For a new example write “### new”. Topics: " . implode(', ', array_keys(mycrms_bot_topics())) . ".\n";
    foreach ($doc['examples'] as $e) {
        $md .= "\n### {$e['id']}\n" . $line('topic', $e['topic']);
        foreach (array_keys(MYCRMS_BOT_LANGS) as $l) { if (($e['say'][$l] ?? '') !== '') { $md .= $line("$l customer", $e['say'][$l]) . $line("$l bot", $e['reply'][$l] ?? ''); } }
    }
    $md .= "\n## Taught answers\n> Made by the CRM. Change these in Train.\n";
    foreach ($doc['answers'] as $a) { $md .= "\n### " . trim((string) preg_replace('/\s+/u', ' ', $a['words'])) . "\n"; foreach (array_keys(MYCRMS_BOT_LANGS) as $l) { if ($a[$l] !== '') { $md .= $line($l, $a[$l]); } } }
    $md .= "\n## Projects and properties\n> Made by the CRM. Change these in Projects, Properties and Bot Knowledge.\n";
    foreach (array_merge($doc['projects'], $doc['properties']) as $p) {
        $p['price'] = isset($p['price']) ? ($p['price'] > 0 ? mycrms_money($p['price']) . ($p['for'] === 'rent' ? '/month' : '') : 'on request') : '';
        $md .= '- ' . trim((string) preg_replace('/\s+/u', ' ', implode(' | ', array_filter(array_map('strval', array_diff_key($p, ['id'=>1])), static fn($v) => $v !== '' && $v !== '0')))) . "\n";
    }
    return $md;
}
/** Reads a .md document. Returns [data with only the sections present, error]. */
function mycrms_bot_doc_parse(string $raw): array {
    $out = []; $section = ''; $row = null; $last = null; $started = false;
    $sections = ['identity'=>'identity','scripts'=>'scripts','rules'=>'rules','examples'=>'examples','taught answers'=>'skip','projects and properties'=>'skip'];
    foreach (preg_split('/\R/u', $raw) ?: [] as $i => $l) {
        $fail = static fn(string $m): array => [[], 'Line ' . ($i + 1) . ': ' . $m];
        if (!$started) { if (trim($l) === '') { continue; } if (trim($l) !== '# Bot Brain') { return [[], 'This is not a Bot Brain file. The first line must be “# Bot Brain”.']; } $started = true; continue; }
        if (preg_match('/^## +(.+?)\s*$/u', $l, $m)) {
            $section = $sections[mb_strtolower($m[1])] ?? '';
            if ($section === '') { return $fail('unknown section “' . $m[1] . '”.'); }
            if (isset($out[$section])) { return $fail('the section “' . $m[1] . '” is there two times.'); }
            if ($section !== 'skip') { $out[$section] = []; }
            unset($row, $last); $row = null; $last = null; continue;
        }
        if ($section === 'skip' || trim($l) === '' || str_starts_with($l, '>')) { continue; }
        if (preg_match('/^###\s+([A-Za-z0-9_]+)\s*(?:\(.*)?$/u', $l, $m) && in_array($section, ['scripts','rules','examples'], true)) {
            unset($row, $last); $last = null; $id = strtolower($m[1]);
            if ($section === 'scripts') { if (isset($out['scripts'][$id])) { return $fail('“' . $id . '” is there two times.'); } $out['scripts'][$id] = []; $row = &$out['scripts'][$id]; }
            else { $out[$section][] = ['id'=>$id]; $row = &$out[$section][count($out[$section]) - 1]; }
            continue;
        }
        if (preg_match('/^(?: {2,}|\t)(.*)$/u', $l, $m) && $last !== null) { $last .= "\n" . trim($m[1]); continue; }
        if (!preg_match('/^- ([a-z ]+): ?(.*)$/iu', $l, $m)) { return $fail('cannot read “' . mb_substr(trim($l), 0, 40) . '”. Start it with “- name: ” or with 4 spaces.'); }
        $k = strtolower(trim($m[1])); $v = trim($m[2]); unset($last);
        if ($section === 'identity') {
            if (isset(MYCRMS_BOT_IDENTITY[$k])) { $out['identity'][$k] = $v; $last = &$out['identity'][$k]; }
            elseif (in_array($k, ['brand','bot name','team number','office hours'], true)) { $out['setup'][str_replace(' ', '_', $k)] = $v; $last = null; }
            else { return $fail('unknown detail “' . $k . '”.'); }
            continue;
        }
        if ($row === null) { return $fail('write a “### name” line first.'); }
        $lang = isset(MYCRMS_BOT_LANGS[$k]);
        if ($section === 'scripts' && $lang) { $row[$k] = $v; $last = &$row[$k]; }
        elseif ($section === 'rules' && $lang) { $row['reply'][$k] = $v; $last = &$row['reply'][$k]; }
        elseif ($section === 'rules' && in_array($k, ['do','on','words','about','never say'], true)) { $k = str_replace(' ', '_', $k); $row[$k] = $v; $last = &$row[$k]; }
        elseif ($section === 'examples' && $k === 'topic') { $row['topic'] = $v; $last = null; }
        elseif ($section === 'examples' && preg_match('/^(en|hi|hinglish) (customer|bot)$/', $k, $m)) { $f = $m[2] === 'bot' ? 'reply' : 'say'; $row[$f][$m[1]] = $v; $last = &$row[$f][$m[1]]; }
        else { return $fail('unknown word “' . $k . '”.'); }
    }
    unset($row, $last, $out['skip']);
    return array_intersect_key($out, ['identity'=>1,'scripts'=>1,'rules'=>1,'examples'=>1]) ? [$out, ''] : [[], 'The file has no sections the bot can read.'];
}
/** Turns a parsed document into changes of the draft. Returns [changes, error, note]. Nothing is saved here. */
function mycrms_bot_doc_changes(array $doc): array {
    $b = mycrms_bot_brain(); $changes = []; $long = '';
    $str = static function ($v, int $max) use (&$long): string {
        $v = is_scalar($v) ? trim(sanitize_textarea_field((string) $v)) : '';
        if (mb_strlen($v) > $max) { $long = 'This text is too long (most ' . $max . ' letters): “' . mb_substr($v, 0, 40) . '…”'; }
        return $v;
    };
    $langs = static fn($row, int $max): array => array_filter(array_map(static fn($l) => $str(((array) $row)[$l] ?? '', $max), array_combine($k = array_keys(MYCRMS_BOT_LANGS), $k)), static fn($v) => $v !== '');
    $flat = static fn(string $s): string => trim((string) preg_replace('/\s+/u', ' ', $s));
    foreach (array_intersect_key((array) ($doc['identity'] ?? []), MYCRMS_BOT_IDENTITY) as $k => $v) {
        $v = $str($v, MYCRMS_BOT_IDENTITY[$k][1]);
        if ($p = mycrms_bot_identity_problem($k, $v)) { return [[], $p, '']; }
        if ($v !== (string) ($b['identity'][$k] ?? '')) { $changes['identity'][$k] = $v !== '' ? $v : null; }
    }
    $titles = array_merge(...array_values(mycrms_bot_text_groups()));
    foreach ((array) ($doc['scripts'] ?? []) as $key => $row) {
        if (!isset($titles[$key])) { return [[], 'Unknown script “' . $key . '”.', '']; }
        $texts = $old = (array) ($b['texts'][$key] ?? []);
        foreach (array_keys(MYCRMS_BOT_LANGS) as $l) {
            if (!is_array($row) || !isset($row[$l])) { continue; }
            $say = $str($row[$l], 1000);
            if ($flat($say) === $flat(mycrms_bot_text_now($key, $l))) { continue; }
            if ($say === '' || $flat($say) === $flat(mycrms_bot_text_default($key, $l))) { $texts[$l] = ''; continue; }
            if ($p = mycrms_bot_text_problem($key, $say)) { return [[], $titles[$key] . ' (' . MYCRMS_BOT_LANGS[$l] . '): ' . $p, '']; }
            $texts[$l] = $say;
        }
        if ($texts !== $old) { $changes['texts'][$key] = $texts; }
    }
    if (isset($doc['rules'])) {
        $now = mycrms_bot_rules(); $new = [];
        foreach ((array) $doc['rules'] as $r) {
            $r = (array) $r; $id = is_scalar($r['id'] ?? '') ? (string) ($r['id'] ?? '') : '';
            $id = isset($now[$id]) && !isset($new[$id]) ? $id : 'r' . bin2hex(random_bytes(4));
            $act = $str($r['do'] ?? '', 20); $intent = $str($r['about'] ?? '', 40); $never = $act === 'never';
            if (!in_array($act, ['reply','escalate','never'], true)) { return [[], 'In a rule, “do” must be reply, escalate or never.', '']; }
            if ($intent !== '' && !isset(mycrms_bot_kinds()[$intent])) { return [[], 'In a rule, “about: ' . $intent . '” is not known. Use one of: ' . implode(', ', array_keys(mycrms_bot_kinds())) . '.', '']; }
            $rule = ['act'=>$act,'words'=>$never ? '' : mycrms_bot_keywords($str($r['words'] ?? '', 500)),'intent'=>$never ? '' : $intent,'reply'=>$act === 'reply' ? $langs($r['reply'] ?? [], 1000) : [],
                'phrase'=>$never ? $str($r['never_say'] ?? '', 300) : '','on'=>in_array(strtolower($str($r['on'] ?? 'yes', 10)), ['no','off','0'], true) ? 0 : 1];
            if ($p = mycrms_bot_rule_problem($rule)) { return [[], 'Rule “' . mb_substr($rule['words'] . $rule['phrase'], 0, 40) . '”: ' . $p, '']; }
            $new[$id] = $rule;
        }
        if (count($new) > 100) { return [[], 'You can have 100 rules at most.', '']; }
        $same = array_map('strval', array_keys($new)) === array_map('strval', array_keys($now)); $n = 0;
        foreach ($new as $id => $rule) { $rule['pri'] = $same ? (int) ($now[$id]['pri'] ?? 0) : ++$n; if ($rule != ($now[$id] ?? null)) { $changes['rules'][$id] = $rule; } }
        foreach (array_diff_key($now, $new) as $id => $x) { $changes['rules'][$id] = null; }
    }
    if (isset($doc['examples'])) {
        $now = mycrms_bot_examples($b['examples']); $base = mycrms_bot_example_defaults(); $new = [];
        foreach ((array) $doc['examples'] as $e) {
            $e = (array) $e; $id = is_scalar($e['id'] ?? '') ? (string) ($e['id'] ?? '') : '';
            $id = (isset($now[$id]) || isset($base[$id])) && !isset($new[$id]) ? $id : 'x' . bin2hex(random_bytes(4));
            $new[$id] = ['topic'=>$str($e['topic'] ?? '', 20),'say'=>$langs($e['say'] ?? [], 200),'reply'=>$langs($e['reply'] ?? [], 1000)];
            if ($p = mycrms_bot_example_problem($new[$id])) { return [[], 'Example “' . mb_substr((string) (array_values($new[$id]['say'])[0] ?? $id), 0, 40) . '”: ' . $p, '']; }
        }
        if (count($new) > 200) { return [[], 'You can have 200 examples at most.', '']; }
        foreach ($new as $id => $e) { if ($e != ($now[$id] ?? null)) { $changes['examples'][$id] = $e == ($base[$id] ?? null) ? null : $e; } }
        foreach (array_diff_key($now, $new) as $id => $x) { $changes['examples'][$id] = isset($base[$id]) ? ['gone'=>1] : null; }
    }
    if ($long !== '') { return [[], $long, '']; }
    $setup = mycrms_bot_doc_setup_differs((array) ($doc['setup'] ?? []));
    return [$changes, '', $setup ? ' Brand, bot name, team number and hours stay the same: change them in Setup.' : ''];
}
function mycrms_bot_doc_setup_differs(array $given): bool {
    $c = mycrms_bot_config();
    foreach (['brand'=>$c['business_name'],'bot_name'=>$c['bot_name'],'team_number'=>$c['team_phone'],'office_hours'=>$c['hours_from'] . ' to ' . $c['hours_to']] as $k => $v) {
        if (isset($given[$k]) && (!is_scalar($given[$k]) || trim((string) $given[$k]) !== trim((string) $v))) { return true; }
    }
    return false;
}
/** Saves a document (.md or .json text). Everything is checked first: one mistake and nothing changes. Returns [ok, message]. */
function mycrms_bot_doc_save(string $raw, string $label): array {
    $raw = (string) preg_replace('/^\xEF\xBB\xBF/', '', $raw);
    if (!mb_check_encoding($raw, 'UTF-8') || trim($raw) === '') { return [false, 'The file is empty or not a text file.']; }
    if (ltrim($raw)[0] === '{') {
        $doc = json_decode($raw, true);
        if (!is_array($doc)) { return [false, 'The JSON is broken: ' . json_last_error_msg() . '.']; }
        if (($doc['format'] ?? '') !== 'mycrm-bot-brain') { return [false, 'This is not a Bot Brain file.']; }
        foreach (['identity','scripts','rules','examples'] as $k) { if (isset($doc[$k]) && !is_array($doc[$k])) { return [false, 'The part “' . $k . '” is broken.']; } }
        if (!array_intersect_key($doc, ['identity'=>1,'scripts'=>1,'rules'=>1,'examples'=>1])) { return [false, 'The file has no parts the bot can read.']; }
    } else {
        [$doc, $error] = mycrms_bot_doc_parse($raw);
        if ($error !== '') { return [false, $error]; }
    }
    [$changes, $error, $note] = mycrms_bot_doc_changes($doc);
    if ($error !== '') { return [false, $error]; }
    if (!$changes) { return [true, 'Nothing to change.' . $note]; }
    mycrms_bot_brain_save($changes, $label);
    $auto = !empty(mycrms_bot_update_state()['auto']);
    return [true, 'Saved.' . ($auto ? ' The bot uses it now.' : ' Press Update Bot to use it.') . $note];
}

/* ---------------- Screens ---------------- */
/** The Update Bot card on top of Bot Knowledge and Talk Improver. $tab: know | improve. */
function mycrms_bot_update_card(string $tab): void {
    $live = (array) get_option('mycrm_bot_live', []); $s = mycrms_bot_update_state(); $older = (array) get_option('mycrm_bot_versions', []); $back = '<input type="hidden" name="back" value="' . esc_attr($tab) . '">';
    $pending = $live && mycrms_bot_words((array) $live['words']) != mycrms_bot_words(mycrms_bot_brain());
    echo '<section class="card bot-upd"><div class="bot-switch"><div><h2>' . ($live ? 'Version ' . (int) $live['n'] : 'No version yet') . '</h2><p class="muted">'
        . esc_html($live ? ($live['how'] === 'auto' ? 'Auto-updated ' : 'Updated ') . mycrms_dt($live['at']) : 'Press Update Bot to make the first one.') . '</p></div>';
    mycrms_bot_form('mycrms_bot_update');
    echo $back . '<button class="btn" type="submit" name="do" value="update">Update Bot</button></form></div>';
    if ($live) { echo '<p>' . esc_html(implode(', ', (array) $live['diff'])) . '</p>'; }
    if ($s['error'] !== '') { echo '<p class="bot-fail" role="alert">Last update failed. ' . esc_html((string) $s['error']) . ' The bot still uses the last good version.</p>'; }
    elseif ($pending) { echo '<p><strong>You have changes the bot does not use yet. Press Update Bot.</strong></p>'; }
    foreach ((array) ($live['warn'] ?? []) as $w) { echo '<p class="muted">Check: ' . esc_html($w) . '</p>'; }
    mycrms_bot_form('mycrms_bot_update');
    echo $back . '<input type="hidden" name="do" value="auto"><label class="check"><input type="checkbox" name="on" value="1" onchange="this.form.submit()"' . checked(!empty($s['auto']), true, false) . '><span>Auto-update when something changes</span></label><noscript><button class="btn btn-small" type="submit">Save</button></noscript></form>';
    if ($older) {
        echo '<details><summary>Older versions</summary><p class="muted">Going back changes only words. Prices, availability and switched-off projects stay as they are today.</p>';
        foreach ($older as $v) {
            echo '<div class="bot-qa bot-hist"><div><p><strong>Version ' . (int) $v['n'] . '</strong> ' . esc_html(implode(', ', (array) $v['diff'])) . '</p><small class="muted">' . esc_html(mycrms_dt($v['at'])) . '</small></div>';
            mycrms_bot_form('mycrms_bot_update', '', mycrms_confirm_attrs('Go back to version ' . (int) $v['n'], 'The bot will use the words of that version.', 'Go back'));
            echo $back . '<input type="hidden" name="do" value="rollback"><input type="hidden" name="n" value="' . (int) $v['n'] . '"><button class="btn btn-ghost btn-small" type="submit">Go back</button></form></div>';
        }
        echo '</details>';
    }
    echo '</section>';
}
add_action('admin_post_mycrms_bot_update', function (): void {
    mycrms_bot_guard('mycrms_bot_update', 1);
    $to = mycrms_request_key($_POST, 'back') === 'know' ? 'chatbot/know' : 'chatbot/improve'; $do = mycrms_request_key($_POST, 'do');
    if ($do === 'rollback') { [$ok, $msg] = mycrms_bot_rollback(absint($_POST['n'] ?? 0)); }
    elseif ($do === 'auto') {
        $on = !empty($_POST['on']); $ok = true;
        // Without a live version the bot reads the draft, so make one before auto-update stops.
        if (!$on && !get_option('mycrm_bot_live')) { [$ok, $msg] = mycrms_bot_update('manual'); }
        if ($ok) {
            update_option('mycrm_bot_update', ['auto'=>$on ? 1 : 0] + mycrms_bot_update_state(), false);
            mycrms_audit($on ? 'bot_auto_update_on' : 'bot_auto_update_off', 'bot');
            $msg = $on ? 'Auto-update is ON.' : 'Auto-update is OFF. Press Update Bot after you change something.';
            if ($on) { [$ok, $m] = mycrms_bot_update('auto'); if (!$ok) { $msg .= ' ' . $m; } }
        }
    } else { [$ok, $msg] = mycrms_bot_update('manual'); }
    mycrms_notice_redirect($to, $msg, !$ok);
});

function mycrms_bot_doc_key(): string { return 'mycrm_bot_doc_' . get_current_user_id(); }
function mycrms_bot_doc_hash(): string { return md5((string) wp_json_encode(mycrms_bot_words(mycrms_bot_brain()))); }
function mycrms_bot_view_doc(): void {
    $md = mycrms_bot_doc_md(mycrms_bot_doc()); $kept = get_transient(mycrms_bot_doc_key()); // text that could not be saved
    echo '<section class="card bot-doc"><h2>Bot Brain</h2><p class="muted">Everything the bot knows, in one document.</p><div class="btn-row">';
    foreach (['md'=>'Download .md','json'=>'Download .json'] as $type => $label) { mycrms_bot_form('mycrms_bot_doc_get'); echo '<button class="btn btn-ghost btn-small" type="submit" name="type" value="' . $type . '">' . $label . '</button></form>'; }
    echo '</div><details' . ($kept ? ' open' : '') . '><summary>Edit</summary>';
    mycrms_bot_form('mycrms_bot_doc');
    echo ($kept ? '<p class="bot-fail">Your last text was not saved. Fix it here and save again.</p>' : '') . '<input type="hidden" name="hash" value="' . esc_attr(mycrms_bot_doc_hash()) . '"><textarea name="doc" rows="20" spellcheck="false" aria-label="Bot Brain document">' . esc_textarea($kept ? (string) $kept : $md) . '</textarea>'
        . '<small class="muted">A rule or example you remove here is deleted. The last two sections are made by the CRM.</small><div class="btn-row"><button class="btn" type="submit">Save</button>' . ($kept ? '<button class="btn btn-ghost" type="submit" name="drop" value="1">Throw away</button>' : '') . '</div></form></details><details><summary>Import a file</summary>';
    echo str_replace('<form ', '<form enctype="multipart/form-data" ', mycrms_bot_capture(static fn() => mycrms_bot_form('mycrms_bot_doc')));
    echo '<input type="hidden" name="import" value="1"><label>.md or .json file<input type="file" name="brain" accept=".md,.json,.txt" required></label><p class="muted">A file with a mistake is refused, and nothing changes.</p><button class="btn btn-small" type="submit">Import</button></form></details></section><section class="card bot-doc">';
    $open = false; $new = static function () use (&$open): void { if ($open) { echo '</details>'; } $open = true; };
    foreach (explode("\n", $md) as $l) {
        if (str_starts_with($l, '## ')) { $new(); echo '<details><summary>' . esc_html(substr($l, 3)) . '</summary>'; }
        elseif (str_starts_with($l, '### ')) { echo '<h3>' . esc_html(substr($l, 4)) . '</h3>'; }
        elseif (str_starts_with($l, '> ')) { if ($open) { echo '<p class="muted">' . esc_html(substr($l, 2)) . '</p>'; } }
        elseif (preg_match('/^- ([a-z ]+): (.*)$/', $l, $m)) { echo '<p><b>' . esc_html(ucfirst($m[1])) . '</b> ' . esc_html($m[2]) . '</p>'; }
        elseif (trim($l) !== '' && !str_starts_with($l, '# ')) { echo '<p>' . esc_html(ltrim($l, '- ')) . '</p>'; }
    }
    echo ($open ? '</details>' : '') . '</section>';
}
function mycrms_bot_capture(callable $f): string { ob_start(); $f(); return (string) ob_get_clean(); }
add_action('admin_post_mycrms_bot_doc_get', function (): void {
    mycrms_bot_guard('mycrms_bot_doc_get', 1);
    $json = mycrms_request_key($_POST, 'type') === 'json'; $doc = mycrms_bot_doc();
    mycrms_audit('bot_brain_downloaded', 'bot');
    nocache_headers();
    header('Content-Type: ' . ($json ? 'application/json' : 'text/markdown') . '; charset=utf-8');
    header('Content-Disposition: attachment; filename="bot-brain.' . ($json ? 'json' : 'md') . '"');
    header('X-Content-Type-Options: nosniff');
    echo $json ? wp_json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) : mycrms_bot_doc_md($doc);
    exit;
});
add_action('admin_post_mycrms_bot_doc', function (): void {
    mycrms_bot_guard('mycrms_bot_doc', 1);
    $to = ['kind'=>'brain'];
    if (!empty($_POST['import'])) {
        $f = (array) ($_FILES['brain'] ?? []); $tmp = (string) ($f['tmp_name'] ?? '');
        if (($f['error'] ?? 1) !== 0 || !is_uploaded_file($tmp)) { mycrms_notice_redirect('chatbot/know', 'Choose a file first.', true, $to); }
        if ((int) filesize($tmp) > 1048576 || !preg_match('/\.(md|json|txt)$/i', (string) ($f['name'] ?? ''))) { mycrms_notice_redirect('chatbot/know', 'Not imported. Use a .md or .json file under 1 MB.', true, $to); }
        [$ok, $msg] = mycrms_bot_doc_save((string) file_get_contents($tmp), 'Bot Brain file imported');
        if ($ok) { delete_transient(mycrms_bot_doc_key()); }
        mycrms_notice_redirect('chatbot/know', $ok ? $msg : 'Not imported. ' . $msg . ' The bot still uses the old brain.', !$ok, $to);
    }
    if (!empty($_POST['drop'])) { delete_transient(mycrms_bot_doc_key()); mycrms_notice_redirect('chatbot/know', 'Thrown away.', false, $to); }
    $raw = mycrms_request_textarea($_POST, 'doc');
    [$ok, $msg] = mycrms_request_text($_POST, 'hash') === mycrms_bot_doc_hash() ? mycrms_bot_doc_save($raw, 'Bot Brain document edited') : [false, 'The brain was changed somewhere else after you opened it. Check your text and save again.'];
    if ($ok) { delete_transient(mycrms_bot_doc_key()); } else { set_transient(mycrms_bot_doc_key(), mb_substr($raw, 0, 500000), HOUR_IN_SECONDS); }
    mycrms_notice_redirect('chatbot/know', $ok ? $msg : 'Not saved. ' . $msg, !$ok, $to);
});

function mycrms_bot_view_examples(): void {
    $own = mycrms_bot_brain()['examples']; $all = mycrms_bot_examples($own); $topics = mycrms_bot_topics();
    $form = static function (string $id, array $e, string $button) use ($topics): void {
        mycrms_bot_form('mycrms_bot_example');
        echo '<input type="hidden" name="id" value="' . esc_attr($id) . '"><label>About';
        mycrms_select('topic', array_map(static fn($t) => $t[0], $topics), (string) ($e['topic'] ?? 'other'));
        echo '</label><p class="bot-label">Customer writes</p>'; mycrms_bot_lang_fields('say', (array) ($e['say'] ?? []), 'en', '', 200);
        echo '<p class="bot-label">Bot replies</p>'; mycrms_bot_lang_fields('reply', (array) ($e['reply'] ?? []));
        echo '<div class="btn-row"><button class="btn btn-small" type="submit">' . esc_html($button) . '</button>';
    };
    echo '<p class="muted">Short examples of how the bot talks. When you change or add one, the bot uses your reply for the same customer message. Property, price and booking replies always come from the CRM.</p><section class="card"><details><summary>Add an example</summary>';
    $form('', [], 'Save example'); echo '</div></form></details></section><section class="card bot-texts"><h2>Examples (' . count($all) . ')</h2>';
    foreach ($all as $id => $e) {
        $live = $topics[$e['topic'] ?? ''][1] ?? false; $say = array_values(array_filter((array) $e['say']))[0] ?? '';
        echo '<details><summary><span>' . esc_html($say) . '<small class="muted">' . esc_html($topics[$e['topic'] ?? ''][0] ?? '') . '</small></span>' . (isset($own[$id]) ? '<span class="badge">' . ($live ? 'Yours, in use' : 'Yours') . '</span>' : '') . '</summary>';
        if (!$live) { echo '<p class="muted">' . (($e['topic'] ?? '') === 'deal' ? 'A person takes over here.' : 'The bot answers this from the CRM.') . ' This example only shows the style. Change the live words in <a href="' . esc_url(mycrms_url('chatbot/improve', ['view'=>'messages'])) . '">Messages</a>.</p>'; }
        $form((string) $id, $e, 'Save');
        echo '<button class="btn btn-ghost btn-small" type="submit" name="delete" value="1" formnovalidate>Delete</button></div></form></details>';
    }
    echo '</section>';
}
add_action('admin_post_mycrms_bot_example', function (): void {
    mycrms_bot_guard('mycrms_bot_example', 1);
    $to = ['kind'=>'examples']; $id = mycrms_request_key($_POST, 'id'); $base = mycrms_bot_example_defaults(); $all = mycrms_bot_examples(mycrms_bot_brain()['examples']);
    if ($id !== '' && !isset($all[$id])) { mycrms_notice_redirect('chatbot/know', 'That example was not found.', true, $to); }
    if (!empty($_POST['delete'])) {
        if ($id !== '') { mycrms_bot_brain_save(['examples'=>[$id=>isset($base[$id]) ? ['gone'=>1] : null]], 'Example deleted'); }
        mycrms_notice_redirect('chatbot/know', 'Example deleted. You can undo it in Talk Improver > History.', false, $to);
    }
    $e = ['topic'=>mycrms_request_key($_POST, 'topic'),'say'=>[],'reply'=>[]];
    foreach (array_keys(MYCRMS_BOT_LANGS) as $l) {
        foreach (['say'=>200,'reply'=>1000] as $f => $max) { $v = mb_substr(mycrms_request_textarea($_POST, $f . '_' . $l), 0, $max); if ($v !== '') { $e[$f][$l] = $v; } }
    }
    if ($bad = mycrms_bot_example_problem($e)) { mycrms_notice_redirect('chatbot/know', 'Not saved. ' . $bad, true, $to); }
    if ($id === '' && count($all) >= 200) { mycrms_notice_redirect('chatbot/know', 'You have 200 examples. Delete one first.', true, $to); }
    $id = $id !== '' ? $id : 'x' . bin2hex(random_bytes(4));
    if ($e != ($all[$id] ?? null)) { mycrms_bot_brain_save(['examples'=>[$id=>$e == ($base[$id] ?? null) ? null : $e]], 'Example saved: ' . mb_substr((string) array_values($e['say'])[0], 0, 80)); }
    mycrms_notice_redirect('chatbot/know', 'Example saved.', false, $to);
});
