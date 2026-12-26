<?php
/**
 * WhatsApp alerts for team members. Free service messages only.
 *
 * CRM event or bell -> mycrms_alert_push() (kept for this request) -> shutdown -> mycrms_alert_process()
 *         -> mycrms_alert_add() (one row per person) -> mycrms_alert_deliver().
 * A message leaves only as plain text within 24 hours of that member's own last message to the business number.
 * Otherwise the row waits, and goes out when they send "Hi". A template is never sent from here.
 * The bell and email alerts are separate and are not changed by anything in this file.
 */
if (!defined('ABSPATH')) { exit; }

const MYCRMS_ALERT_BLOCKED = 'blocked: would be paid';

/* ---------------- Table and settings ---------------- */
function mycrms_alert_create_table(): void {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = mycrms_table('wa_alerts');
    mycrms_dbdelta("CREATE TABLE $table (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, user_id BIGINT UNSIGNED NOT NULL,
        event VARCHAR(20) NOT NULL DEFAULT '', ref VARCHAR(80) NOT NULL DEFAULT '',
        lead_id BIGINT UNSIGNED NOT NULL DEFAULT 0, line VARCHAR(255) NOT NULL DEFAULT '', body TEXT,
        urgent TINYINT(1) NOT NULL DEFAULT 0, status VARCHAR(12) NOT NULL DEFAULT 'queued',
        reason VARCHAR(190) NOT NULL DEFAULT '', wa_id VARCHAR(190) DEFAULT NULL, attempts INT UNSIGNED NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL, updated_at DATETIME DEFAULT NULL, sent_at DATETIME DEFAULT NULL,
        PRIMARY KEY  (id), UNIQUE KEY user_ref (user_id, event, ref), KEY user_status (user_id, status),
        KEY status (status), KEY wa_id (wa_id), KEY created_at (created_at)) " . $wpdb->get_charset_collate() . ';');
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) { update_option('mycrm_alert_db', '1'); }
}

/** event => [label, what it covers, lowest role level (highest number) that can ever get it]. */
function mycrms_alert_events(): array {
    return [
        'new_lead'=>['New leads','New leads, leads given to you and repeat enquiries',5],
        'won_lost'=>['Booked or lost','A lead is booked or rejected',5],
        'visit'=>['Site visits','A visit is booked, done or missed',4],
        'untouched'=>['Unassigned or untouched leads','Nobody owns the lead, or nobody has called it in time',3],
        'overdue'=>['Overdue follow-ups','One reminder a day',4],
        'bot'=>['Chatbot needs a person','A customer asks for a person or a call back',4],
        'daily'=>['Daily summary','Today’s numbers, once a day',4],
        'weekly'=>['Weekly summary','Monday to Sunday, sent on Sunday',4],
        'system'=>['System alerts','WhatsApp, ads or automation problems',1],
    ];
}
function mycrms_alert_default_matrix(): array {
    $lead = ['new_lead','visit','untouched','overdue','daily'];
    return [1=>['new_lead','won_lost','visit','bot','daily','weekly','system'], 2=>$lead, 3=>$lead, 4=>['new_lead','visit','overdue','bot'], 5=>[]];
}
function mycrms_alert_config(): array {
    $c = get_option('mycrm_alerts', []); $c = is_array($c) ? $c : [];
    $time = static fn($v, string $d): string => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $v) ? (string) $v : $d;
    $matrix = [];
    foreach (mycrms_alert_default_matrix() as $level => $default) {
        $on = isset($c['matrix'][$level]) ? (array) $c['matrix'][$level] : $default;
        $matrix[$level] = array_values(array_filter(array_keys(mycrms_alert_events()), static fn($e) => in_array($e, $on, true) && $level <= mycrms_alert_events()[$e][2]));
    }
    return ['matrix'=>$matrix,'daily_time'=>$time($c['daily_time'] ?? '', '20:00'),'overdue_time'=>$time($c['overdue_time'] ?? '', '10:00'),'urgent'=>empty($c['urgent']) ? 0 : 1];
}
/** One member's choices. 'off': events switched off. 'extra': events the Owner gave this person beyond their role. 'daily_time': own summary time, or ''. */
function mycrms_alert_prefs(int $uid): array {
    $p = get_user_meta($uid, 'mycrm_alerts', true); $p = is_array($p) ? $p : [];
    return ['on'=>(int) ($p['on'] ?? 1),'owner_off'=>empty($p['owner_off']) ? 0 : 1,'lang'=>in_array($p['lang'] ?? '', ['en','hi','hinglish'], true) ? $p['lang'] : 'en',
        'off'=>array_values(array_filter((array) ($p['off'] ?? []), 'is_string')),'from'=>(string) ($p['from'] ?? '22:00'),'to'=>(string) ($p['to'] ?? '08:00'),
        'extra'=>array_values(array_filter((array) ($p['extra'] ?? []), 'is_string')),'daily_time'=>mycrms_alert_time($p['daily_time'] ?? '')];
}
function mycrms_alert_role_events(int $level): array { return mycrms_alert_config()['matrix'][$level] ?? []; }
/** A valid HH:MM, or $else. */
function mycrms_alert_time($v, string $else = ''): string { return is_string($v) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : $else; }
/** Events this role may ever get. */
function mycrms_alert_ceiling(int $level): array { return $level < 1 ? [] : array_keys(array_filter(mycrms_alert_events(), static fn($e) => $level <= $e[2])); }
/** What this member may have: the role's events plus the Owner's extras for them. */
function mycrms_alert_allowed(int $uid): array {
    $level = mycrms_user_level($uid);
    return array_values(array_intersect(mycrms_alert_ceiling($level), array_merge(mycrms_alert_role_events($level), mycrms_alert_prefs($uid)['extra'])));
}
/** Active, switched on, and with a number to send to. */
function mycrms_alert_can(int $uid): bool {
    $p = mycrms_alert_prefs($uid);
    return mycrms_user_level($uid) > 0 && $p['on'] && !$p['owner_off'] && get_user_meta($uid, 'mycrm_active', true) !== '0' && !mycrms_module_denied('whatsapp-alerts', $uid)
        && strlen(mycrms_phone_key((string) get_user_meta($uid, 'mycrm_phone', true))) >= 7;
}
/** Events this member really gets now. */
function mycrms_alert_user_events(int $uid): array {
    return mycrms_alert_can($uid) ? array_values(array_diff(mycrms_alert_allowed($uid), mycrms_alert_prefs($uid)['off'])) : [];
}

/* ---------------- Schedules made by the Owner ---------------- */
/** what => label. */
function mycrms_alert_contents(): array {
    return ['summary'=>'Day summary (numbers)','week'=>'This week so far (numbers)','today'=>'Follow-ups due today','overdue'=>'Overdue follow-ups','visits'=>'Site visits today and missed','new'=>'Untouched leads'];
}
/** One clean schedule. 'who': r1..r4 for a role, u12 for a person. 'since': when its time was last set, so saving never sends an already passed time. */
function mycrms_alert_clean_schedule(array $c): array {
    $list = static fn($v): array => array_values(array_filter((array) $v, 'is_scalar'));
    return ['id'=>substr((string) preg_replace('/[^a-z0-9]/', '', strtolower((string) ($c['id'] ?? ''))), 0, 12),'name'=>mb_substr(trim(sanitize_text_field((string) ($c['name'] ?? ''))), 0, 60),
        'what'=>array_values(array_intersect(array_keys(mycrms_alert_contents()), $list($c['what'] ?? []))),'time'=>mycrms_alert_time($c['time'] ?? '', '09:00'),
        'days'=>array_values(array_intersect([1,2,3,4,5,6,7], array_map('intval', $list($c['days'] ?? [])))),
        'who'=>array_values(array_unique(array_filter(array_map('strval', $list($c['who'] ?? [])), static fn($w) => (bool) preg_match('/^(r[1-4]|u[1-9]\d*)$/', $w)))),
        'on'=>empty($c['on']) ? 0 : 1,'since'=>(string) ($c['since'] ?? '')];
}
function mycrms_alert_schedules(): array {
    $all = get_option('mycrm_alert_schedules', []); $out = [];
    foreach (is_array($all) ? $all : [] as $c) { $c = mycrms_alert_clean_schedule((array) $c); if ($c['id'] !== '') { $out[$c['id']] = $c; } }
    return $out;
}
/** Schedules that include this member, on any day. */
function mycrms_alert_plans(int $uid): array {
    $level = mycrms_user_level($uid);
    return $level < 1 || $level > 4 ? [] : array_filter(mycrms_alert_schedules(), static fn($c) => $c['on'] && (in_array('r' . $level, $c['who'], true) || in_array('u' . $uid, $c['who'], true)));
}
function mycrms_alert_days_text(array $days): string {
    if (count($days) === 7) { return 'Every day'; }
    if ($days === [1,2,3,4,5,6]) { return 'Mon to Sat'; }
    if ($days === [1,2,3,4,5]) { return 'Mon to Fri'; }
    return implode(', ', array_map(static fn($d) => ['','Mon','Tue','Wed','Thu','Fri','Sat','Sun'][$d], $days));
}
/** Is this schedule due for this member on this date? Channel Partners have no follow-ups or reports, so none for them. */
function mycrms_alert_scheduled(array $c, int $uid, string $date): bool {
    $level = mycrms_user_level($uid);
    return $c['on'] && $c['what'] && $level >= 1 && $level <= 4 && in_array((int) date('N', strtotime($date)), $c['days'], true)
        && $c['since'] < $date . ' ' . $c['time'] . ':00' && (in_array('r' . $level, $c['who'], true) || in_array('u' . $uid, $c['who'], true));
}
/** A schedule replaces the automatic summary or overdue reminder on its days, so nobody gets both. */
function mycrms_alert_covered(string $event, int $uid, string $date): bool {
    $what = ['daily'=>'summary','weekly'=>'week','overdue'=>'overdue'][$event] ?? '';
    foreach (mycrms_alert_schedules() as $c) { if (in_array($what, $c['what'], true) && mycrms_alert_scheduled($c, $uid, $date)) { return true; } }
    return false;
}
/** Off means off: what was still waiting is not sent later either. */
function mycrms_alert_clear(int $uid): void {
    global $wpdb;
    $wpdb->query($wpdb->prepare('UPDATE ' . mycrms_table('wa_alerts') . " SET status='skipped', reason='Alerts turned off', updated_at=%s WHERE user_id=%d AND status='queued'", mycrms_now(), $uid));
}
/** New role or team: what was written for the old one is never sent, and cannot be sent again from the Log. */
function mycrms_alert_access_changed(int $uid): void {
    global $wpdb;
    if (get_option('mycrm_alert_db') !== '1') { return; }
    $wpdb->query($wpdb->prepare('UPDATE ' . mycrms_table('wa_alerts') . " SET status='skipped', reason='Role or team changed', updated_at=%s WHERE user_id=%d AND status IN ('queued','failed')", mycrms_now(), $uid));
}
add_action('set_user_role', static function ($uid): void { mycrms_alert_access_changed((int) $uid); });
/** Business number as digits, or ''. */
function mycrms_alert_business_number(): string {
    $s = mycrms_settings();
    return preg_replace('/\D+/', '', (string) $s['whatsapp_display_number']) ?: mycrms_whatsapp_number((string) $s['whatsapp_business_number']);
}
function mycrms_alert_quiet(int $uid): bool {
    $p = mycrms_alert_prefs($uid); $now = current_time('H:i'); $a = $p['from']; $b = $p['to'];
    if ($a === '' || $b === '' || $a === $b) { return false; }
    return $a < $b ? $now >= $a && $now < $b : $now >= $a || $now < $b;
}
/** Runs $fn with that member's own access, so scope and counts are exactly what they see in the CRM. */
function mycrms_alert_as(int $uid, callable $fn) {
    $was = get_current_user_id();
    if ($was === $uid) { return $fn(); }
    wp_set_current_user($uid);
    try { return $fn(); } finally { wp_set_current_user($was); }
}

/* ---------------- The 24 hour window ---------------- */
/** ['at','key','to'] of the member's last message, only while their profile still has the same number. */
function mycrms_alert_last_in(int $uid): array {
    $w = get_user_meta($uid, 'mycrm_wa_in', true);
    return is_array($w) && !empty($w['at']) && ($w['key'] ?? '') === mycrms_phone_key((string) get_user_meta($uid, 'mycrm_phone', true)) ? $w : [];
}
/** Seconds left. Closes five minutes early, so nothing is sent on the edge. */
function mycrms_alert_window_left(int $uid): int {
    $w = mycrms_alert_last_in($uid);
    return $w ? max(0, strtotime((string) $w['at']) + DAY_IN_SECONDS - 5 * MINUTE_IN_SECONDS - current_time('timestamp')) : 0;
}
/** Alerts stop at 80% of the monthly free messages, in every mode, so customers can still get replies. */
function mycrms_alert_limit(): int { return (int) (MYCRMS_WA_REPLY_CAP * 0.8); }

/* ---------------- Words ---------------- */
/** key => [English, Hindi, Hinglish], with the Owner's words from the Messages screen unless $original. */
function mycrms_alert_words(bool $original = false): array {
    $words = [
        'new_lead'=>['New lead','नई लीड','Nayi lead'],'given'=>['Lead given to you','आपको लीड दी गई','Aapko lead di gayi'],
        'again'=>['Lead enquired again','लीड ने फिर पूछताछ की','Lead ne phir enquiry ki'],
        'won_lost'=>['Booked or lost','बुक या कैंसल','Booked ya lost'],'won'=>['Lead booked','लीड बुक हुई','Lead book ho gayi'],'lost'=>['Lead lost','लीड रिजेक्ट हुई','Lead reject ho gayi'],
        'visit'=>['Site visits','साइट विज़िट','Site visits'],'visit_new'=>['Site visit booked','साइट विज़िट तय हुई','Site visit book hui'],
        'visit_done'=>['Site visit done','साइट विज़िट हो गई','Site visit ho gayi'],'visit_miss'=>['Customer did not come for the visit','ग्राहक विज़िट पर नहीं आए','Customer visit par nahi aaye'],
        'untouched'=>['Lead not contacted yet','लीड से अभी बात नहीं हुई','Lead se abhi baat nahi hui'],'nobody'=>['New lead, nobody assigned','नई लीड, किसी को नहीं दी गई','Nayi lead, kisi ko assign nahi'],
        'overdue'=>['Overdue follow-ups','बाकी फ़ॉलो-अप','Overdue follow-ups'],'bot'=>['A customer needs you on WhatsApp','ग्राहक को WhatsApp पर आपकी ज़रूरत है','Customer ko WhatsApp par aapki zaroorat hai'],
        'daily'=>['Daily summary','आज का सार','Daily summary'],'weekly'=>['Weekly summary','हफ़्ते का सार','Weekly summary'],'system'=>['System alert','सिस्टम अलर्ट','System alert'],'test'=>['Test alert','टेस्ट अलर्ट','Test alert'],
        'test_text'=>['WhatsApp alerts work on this number.','इस नंबर पर WhatsApp अलर्ट चल रहे हैं।','Is number par WhatsApp alerts chal rahe hain.'],
        'name'=>['Name','नाम','Naam'],'phone'=>['Phone','फ़ोन','Phone'],'source'=>['Source','सोर्स','Source'],'need'=>['Needs','ज़रूरत','Zaroorat'],
        'owner'=>['Assigned to','किसके पास','Kiske paas'],'none'=>['Nobody yet','अभी कोई नहीं','Abhi koi nahi'],'when'=>['Time','समय','Time'],'reason'=>['Reason','कारण','Reason'],
        'leads'=>['New leads','नई लीड','Nayi leads'],'calls'=>['Calls','कॉल','Calls'],'connected'=>['connected','बात हुई','connected'],'visits'=>['Visits done','विज़िट हुई','Visits hui'],
        'bookings'=>['Bookings','बुकिंग','Bookings'],'later'=>['Follow-ups still due today','आज के बाकी फ़ॉलो-अप','Aaj ke bache follow-ups'],
        'today'=>['Follow-ups today','आज के फ़ॉलो-अप','Aaj ke follow-ups'],'open'=>['Open','खोलें','Kholein'],
        'hello'=>['Alerts are on for the next 24 hours. Send Hi every day to keep them free.','अगले 24 घंटे अलर्ट चालू हैं। इन्हें मुफ़्त रखने के लिए रोज़ Hi भेजें।','Agle 24 ghante alerts on hain. Free rakhne ke liye roz Hi bhejein.'],
        'fresh'=>['New leads, not contacted yet','नई लीड, अभी बात नहीं हुई','Nayi leads, abhi baat nahi hui'],'schedule'=>['Scheduled alerts','तय समय के अलर्ट','Scheduled alerts'],
        'missed'=>['While you were away','इस बीच','Is beech'],'more'=>['and {n} more in CRM','और {n} CRM में','aur {n} CRM mein'],
        'clear'=>['No follow-ups or visits left for today.','आज कोई फ़ॉलो-अप या विज़िट बाकी नहीं।','Aaj koi follow-up ya visit baaki nahi.'],
        'off'=>['WhatsApp alerts are off. Send START to turn them on.','WhatsApp अलर्ट बंद हैं। चालू करने के लिए START भेजें।','WhatsApp alerts band hain. On karne ke liye START bhejein.'],
    ];
    if ($original) { return $words; }
    foreach ((array) (mycrms_messages_saved()['alert'] ?? []) as $key => $langs) {
        foreach (['en', 'hi', 'hinglish'] as $i => $lang) { if (isset($words[$key]) && is_string($langs[$lang] ?? null)) { $words[$key][$i] = $langs[$lang]; } }
    }
    return $words;
}
function mycrms_alert_t(string $key, string $lang): string {
    $w = mycrms_alert_words()[$key] ?? [$key, $key, $key];
    return $w[['en'=>0,'hi'=>1,'hinglish'=>2][$lang] ?? 0];
}
/** One tidy line: names from forms can hold line breaks or be very long. */
function mycrms_alert_short(string $s, int $max = 110): string { return mb_strimwidth(trim((string) preg_replace('/\s+/u', ' ', $s)), 0, $max, '…', 'UTF-8'); }
function mycrms_alert_title(string $key, string $lang, string $extra = ''): string {
    return '*' . mycrms_alert_t($key, $lang) . '*' . ($extra !== '' ? ' · ' . $extra : '') . "\n" . mycrms_app_name();
}
function mycrms_alert_when(string $dt): string { return $dt === '' || !strtotime($dt) ? '' : date('D, j M, g:i a', strtotime($dt)); }

/** [short line for the digest, full message] about one lead. */
function mycrms_alert_lead_text(string $kind, object $lead, string $lang, string $extra = '', bool $cp = false): array {
    $t = static fn(string $k): string => mycrms_alert_t($k, $lang);
    $name = mycrms_alert_short(mycrms_person_name((string) $lead->name), 60); $phone = mycrms_alert_short((string) $lead->phone, 32);
    $source = (string) (mycrms_sources()[$lead->source ?? ''] ?? ($lead->source ?? ''));
    $rows = ['name'=>$name,'phone'=>$phone]; $tail = $source;
    if (in_array($kind, ['new_lead','given','again','nobody','untouched'], true)) {
        $bhk = trim((string) ($lead->bhk ?? ''));
        $rows += ['source'=>$source,'need'=>mycrms_alert_short(mycrms_join([$bhk === '' ? '' : (preg_match('/bhk/i', $bhk) ? $bhk : $bhk . ' BHK'), ucfirst(str_replace('_', ' ', (string) ($lead->property_type ?? ''))),
            $lead->preferred_location ?? '', mycrms_budget_text($lead), $lead->product_interest ?? ''], ', '), 200)];
    } elseif (str_starts_with($kind, 'visit')) { $rows['when'] = $tail = mycrms_alert_when((string) ($lead->site_visit_at ?? '')); }
    elseif ($kind === 'lost') { $rows['reason'] = $tail = (string) (mycrms_rejection_reasons()[$lead->rejection_reason ?? ''] ?? ''); }
    elseif ($kind === 'won') { $tail = ''; }
    if (!$cp) { $rows['owner'] = (int) $lead->assigned_to > 0 ? mycrms_user_name((int) $lead->assigned_to) : $t('none'); }
    $body = mycrms_alert_title($kind, $lang) . "\n";
    if ($kind === 'bot') { $rows = ['name'=>$name,'phone'=>$phone]; $tail = mycrms_alert_short($extra, 50); }
    foreach ($rows as $k => $v) { if (trim((string) $v) !== '') { $body .= "\n" . $t($k) . ': ' . $v; } }
    if ($kind === 'bot' && $extra !== '') { $body .= "\n" . mycrms_alert_short($extra, 300); }
    $line = mycrms_join([$name, $phone, $tail], ', ');
    // The group heading already says "New leads" or "Site visits": name the kind only when it adds something.
    if (!in_array($kind, ['new_lead','bot'], true)) { $line = $t($kind) . ': ' . $line; }
    return [mycrms_alert_short($line), $body . "\n" . mycrms_url('leads/' . (int) $lead->id)];
}

/* ---------------- What happened (collected during the request) ---------------- */
function mycrms_alert_push(string $kind, int $lead_id, int $uid = 0, string $text = ''): void {
    $key = $kind . '|' . $lead_id . '|' . $uid . ($lead_id ? '' : '|' . md5($text));
    $GLOBALS['mycrms_alerts'][$key] = ['kind'=>$kind,'lead_id'=>$lead_id,'uid'=>$uid,'text'=>$text,'actor'=>get_current_user_id()];
}
/** Every source (form, import, webhooks, ads, chatbot) ends in this event. Runs last: an automation may just have assigned the lead. */
add_action('mycrms_event', function (string $event, int $lead_id, array $context = []): void {
    $kind = ['lead_created'=>'new_lead','lead_assigned'=>'given','site_visit_scheduled'=>'visit_new','site_visit_done'=>'visit_done','site_visit_no_show'=>'visit_miss'][$event] ?? '';
    if ($event === 'stage_changed') {
        $new = (string) ($context['stage'] ?? ''); $old = (string) ($context['old_stage'] ?? '');
        if (mycrms_is_won_stage($new) && !mycrms_is_won_stage($old)) { $kind = 'won'; }
        elseif (in_array($new, mycrms_rejected_stages(), true) && !in_array($old, mycrms_rejected_stages(), true)) { $kind = 'lost'; }
    }
    if ($kind !== '') { mycrms_alert_push($kind, $lead_id); }
}, 99, 3);

/** Bell titles that also go to WhatsApp: start of the title => kind. Everything else stays in the bell only. */
function mycrms_alert_bell_titles(): array {
    return ['Untouched lead: '=>'untouched','New lead assigned'=>'given','Lead enquired again'=>'again',
        'WhatsApp chat needs you'=>'bot','Call back asked on WhatsApp'=>'bot','Site visit asked on WhatsApp'=>'bot','Customer asked for photos'=>'bot','WhatsApp assistant reached its hourly limit'=>'bot',
        'WhatsApp assistant could not reply'=>'system','WhatsApp bot update failed'=>'system','WhatsApp automatic send failed'=>'system','Automation failed: '=>'system','Enquiry without a usable phone number'=>'system','Meta lead'=>'system','A Meta lead'=>'system'];
}
function mycrms_alert_bell(int $uid, string $title, string $body, int $lead_id): void {
    foreach (mycrms_alert_bell_titles() as $start => $kind) {
        if (!str_starts_with($title, $start)) { continue; }
        if ($kind !== 'system' && $kind !== 'bot' && !$lead_id) { return; }
        // The visit event already reports a booked visit.
        if ($start === 'Site visit asked on WhatsApp' && isset($GLOBALS['mycrms_alerts']['visit_new|' . $lead_id . '|0'])) { return; }
        // With a lead, its name and phone are printed already: keep only what the customer wrote.
        if ($kind === 'bot' && $lead_id) { $body = (string) preg_replace('/^[^\n]*?\(\+?[\d\s-]{7,}\): /u', '', $body); }
        mycrms_alert_push($kind, $kind === 'system' ? 0 : $lead_id, $uid, $kind === 'system' ? $title . "\n" . $body : ($kind === 'bot' ? $body : ''));
        return;
    }
}
/** After the page or webhook has answered, so nobody waits for WhatsApp. */
add_action('shutdown', function (): void {
    $items = (array) ($GLOBALS['mycrms_alerts'] ?? []); $GLOBALS['mycrms_alerts'] = [];
    if (!$items || get_option('mycrm_alert_db') !== '1' || !mycrms_whatsapp_connected()) { return; }
    ignore_user_abort(true);
    if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); }
    elseif (function_exists('litespeed_finish_request')) { litespeed_finish_request(); }
    @set_time_limit(120);
    try { mycrms_alert_process(array_values($items)); } catch (Throwable $e) { error_log('WhatsApp alerts failed: ' . $e->getMessage()); }
}, 100);

/** Which event this item is for the current user, or '' when they should not get it. */
function mycrms_alert_match(array $item, $lead, int $uid, array $events): string {
    $kind = $item['kind']; $has = static fn(string $e): string => in_array($e, $events, true) ? $e : ''; $level = mycrms_level();
    if ($kind === 'system') { return $item['uid'] === $uid ? $has('system') : ''; }
    if (!$lead) { return $kind === 'bot' && ($item['uid'] === $uid || $level === 1) ? $has('bot') : ''; }
    if (!mycrms_can_access_lead($lead) || mycrms_module_denied('leads')) { return ''; }
    $owner = (int) $lead->assigned_to; $team = mycrms_team_id();
    // A Manager who leads a team is told about that team and about leads nobody owns, not every other team.
    if ($level === 2 && $team > 0 && $owner > 0 && $owner !== $uid && (int) $lead->team_id !== $team) { return ''; }
    switch ($kind) {
        case 'new_lead': return $has('new_lead') ?: ($owner > 0 ? '' : $has('untouched'));
        case 'given': return $owner === $uid ? $has('new_lead') : '';
        case 'again': return $item['uid'] === $uid ? $has('new_lead') : '';
        case 'untouched': return $item['uid'] === $uid ? $has('untouched') : '';
        case 'bot': return $has('bot');
        case 'won': return $item['actor'] !== $uid && mycrms_is_won_stage((string) $lead->stage) ? $has('won_lost') : ''; // undone in the same step: nothing to say
        case 'lost': return $item['actor'] !== $uid && in_array($lead->stage, mycrms_rejected_stages(), true) ? $has('won_lost') : '';
        default: return $item['actor'] !== $uid ? $has('visit') : '';
    }
}
function mycrms_alert_members(): array {
    return array_map(static fn($u): int => (int) $u->ID, (array) get_users(['role__in'=>['administrator','crm_owner','crm_manager','crm_team_leader','crm_sales','crm_channel_partner']]));
}
function mycrms_alert_process(array $items): void {
    global $wpdb;
    // A brand-new lead already covers "given to you".
    $new = array_flip(array_column(array_filter($items, static fn($i) => $i['kind'] === 'new_lead'), 'lead_id'));
    $items = array_filter($items, static fn($i) => $i['kind'] !== 'given' || !isset($new[$i['lead_id']]));
    $leads = [];
    foreach (array_chunk(array_unique(array_filter(array_map('intval', array_column($items, 'lead_id')))), 500) as $ids) {
        foreach ((array) $wpdb->get_results('SELECT * FROM ' . mycrms_table('leads') . ' WHERE id IN (' . implode(',', $ids) . ')') as $l) { $leads[(int) $l->id] = $l; }
    }
    $urgent = mycrms_alert_config()['urgent']; $day = current_time('Ymd');
    foreach (mycrms_alert_members() as $uid) {
        $events = mycrms_alert_user_events($uid);
        if (!$events) { continue; }
        $lang = mycrms_alert_prefs($uid)['lang'];
        $found = mycrms_alert_as($uid, static function () use ($items, $leads, $uid, $events): array {
            $out = [];
            foreach ($items as $item) {
                $lead = $leads[$item['lead_id']] ?? null;
                if ($item['lead_id'] && !$lead) { continue; } // deleted meanwhile
                $event = mycrms_alert_match($item, $lead, $uid, $events);
                if ($event !== '') { $out[$event][$item['kind'] . $item['lead_id'] . md5($item['lead_id'] ? '' : $item['text'])] = [$item, $lead]; }
            }
            return $out;
        });
        $added = false; $cp = mycrms_user_level($uid) === 5;
        foreach ($found as $event => $list) {
            $rows = [];
            foreach (array_slice($list, 0, 3) as [$item, $lead]) {
                $kind = $event === 'untouched' && $item['kind'] === 'new_lead' ? 'nobody' : $item['kind'];
                if ($lead) {
                    [$line, $body] = mycrms_alert_lead_text($kind, $lead, $lang, $item['text'], $cp);
                    // "new" and "given" share a key, so one lead is announced to a person once a day at most.
                    $ref = (in_array($kind, ['new_lead','given','nobody'], true) ? 'lead' : $kind) . '_' . (int) $lead->id . '_'
                        . (str_starts_with($kind, 'visit') ? strtotime((string) $lead->site_visit_at) . '_' : '') . ($kind === 'bot' ? current_time('YmdHi') : $day);
                } else {
                    $line = mycrms_alert_short($item['text']); $ref = $kind . '_' . md5($item['text']) . '_' . current_time('YmdH');
                    $body = mycrms_alert_title($kind, $lang) . "\n\n" . mb_substr($item['text'], 0, 600) . "\n" . mycrms_url($kind === 'bot' ? 'chatbot' : 'notifications');
                }
                $rows[] = [$ref, $lead ? (int) $lead->id : 0, $line, $body];
            }
            if (count($list) > 3) { // an import or a busy minute: one message, not hundreds
                $n = count($list); $title = mycrms_alert_t($event, $lang);
                $body = mycrms_alert_title($event, $lang, (string) $n) . "\n";
                foreach ($rows as $r) { $body .= "\n• " . $r[2]; }
                $body .= "\n" . str_replace('{n}', (string) ($n - 3), mycrms_alert_t('more', $lang)) . ': ' . mycrms_url($event === 'untouched' && !$cp ? 'untouched' : ($event === 'visit' ? 'site-visits' : ($event === 'system' ? 'notifications' : 'leads')));
                $rows = [['many_' . md5(implode(',', array_keys($list)) . $day), 0, $title . ': ' . $n, $body, array_column($rows, 1)]];
            }
            foreach ($rows as $row) {
                [$ref, $lead_id, $line, $body] = $row;
                $added = mycrms_alert_add($uid, $event, $ref, $lead_id, $line, $body, $urgent && $event === 'new_lead', $row[4] ?? null) || $added;
            }
        }
        if ($added) { mycrms_alert_deliver($uid); }
    }
}

/* ---------------- Queue and sending ---------------- */
/** False when the same alert was stored for this person before. $ids: leads named in a list; kept in front of the body and checked again by mycrms_alert_sift(). */
function mycrms_alert_add(int $uid, string $event, string $ref, int $lead_id, string $line, string $body, bool $urgent = false, ?array $ids = null): bool {
    global $wpdb;
    if ($ids !== null) { $body = '[leads:' . implode(',', array_unique(array_filter(array_map('intval', $ids)))) . "]\n" . $body; }
    return $wpdb->query($wpdb->prepare('INSERT IGNORE INTO ' . mycrms_table('wa_alerts') . " (user_id,event,ref,lead_id,line,body,urgent,status,created_at) VALUES (%d,%s,%s,%d,%s,%s,%d,'queued',%s)",
        $uid, $event, mb_substr($ref, 0, 80), $lead_id, mb_substr($line, 0, 250), mb_substr($body, 0, 4000), $urgent ? 1 : 0, mycrms_now())) === 1;
}
/** Why nothing may be sent to this member right now, or ''. */
function mycrms_alert_block(int $uid): string {
    if (mycrms_alert_window_left($uid) <= 0) { return MYCRMS_ALERT_BLOCKED; }
    if (!mycrms_whatsapp_connected()) { return 'WhatsApp is not connected'; }
    return mycrms_wa_reply_count() >= mycrms_alert_limit() ? MYCRMS_ALERT_BLOCKED . ' (monthly free limit)' : '';
}
/**
 * Checks stored alerts again just before they leave. Returns [rows to send, id => why not].
 * A list that names a lead this person can no longer open is cut down to its short line, which has only numbers.
 */
function mycrms_alert_sift(int $uid, array $rows): array {
    $events = mycrms_alert_user_events($uid); $plans = mycrms_alert_can($uid) ? mycrms_alert_plans($uid) : [];
    return mycrms_alert_as($uid, static function () use ($rows, $events, $plans): array {
        $keep = []; $gone = []; $seen = [];
        $open = static function (int $id) use (&$seen): bool {
            if (!isset($seen[$id])) { $lead = mycrms_get_lead($id); $seen[$id] = $lead && mycrms_can_access_lead($lead); }
            return $seen[$id];
        };
        foreach ($rows as $r) {
            $event = (string) $r->event; $many = str_starts_with((string) $r->ref, 'many_') && $event !== 'system';
            if ($event === 'schedule' ? !isset($plans[explode('_', (string) $r->ref)[0]]) : ($event !== 'test' && !in_array($event, $events, true))) { $gone[(int) $r->id] = 'This alert is no longer on'; continue; }
            if ((int) $r->lead_id && !$open((int) $r->lead_id)) { $gone[(int) $r->id] = 'This lead is no longer yours'; continue; }
            $listed = preg_match('/^\[leads:([\d,]*)\]\n/', (string) $r->body, $m) === 1;
            if ($listed) { $r->body = substr((string) $r->body, strlen($m[0])); }
            if ($listed || $many || in_array($event, ['schedule','overdue'], true)) { // no list stored (saved by an older version): treated as not safe
                $ids = $listed ? array_filter(array_map('intval', explode(',', $m[1]))) : []; $ok = array_filter($ids, $open);
                if ($many && $ids && !$ok) { $gone[(int) $r->id] = 'These leads are no longer yours'; continue; }
                if (!$listed || count($ok) < count($ids)) { $r->body = mycrms_app_name() . "\n" . $r->line . "\n" . mycrms_url('whatsapp-alerts/log'); }
            }
            $keep[] = $r;
        }
        return [$keep, $gone];
    });
}
/** The only place that sends. Returns [status, reason, WhatsApp message id]; status 'queued' = nothing left, try later. */
function mycrms_alert_send(int $uid, string $text): array {
    if (($why = mycrms_alert_block($uid)) !== '') { return ['queued', $why, '']; }
    if (!mycrms_wa_reply_reserve(1)) { return ['queued', MYCRMS_ALERT_BLOCKED . ' (monthly free limit)', '']; }
    $r = mycrms_whatsapp_api_request('POST', mycrms_settings()['whatsapp_phone_number_id'] . '/messages',
        ['messaging_product'=>'whatsapp','to'=>(string) mycrms_alert_last_in($uid)['to'],'type'=>'text','text'=>['body'=>mb_substr($text, 0, 4000),'preview_url'=>false]]);
    if ($r['ok']) { return ['sent', '', sanitize_text_field((string) ($r['data']['messages'][0]['id'] ?? ''))]; }
    if (!isset($r['code'])) { return ['failed', 'No answer from WhatsApp. It may have been sent.', '']; } // not repeated by itself, so nobody gets it twice
    mycrms_wa_reply_reserve(-1);
    if ((int) ($r['data']['error']['code'] ?? 0) === 131047) { delete_user_meta($uid, 'mycrm_wa_in'); return ['queued', MYCRMS_ALERT_BLOCKED, '']; }
    return [(int) $r['code'] === 429 || (int) $r['code'] >= 500 ? 'queued' : 'failed', mb_substr((string) $r['message'], 0, 180), ''];
}
function mycrms_alert_mark(array $ids, array $result): void {
    global $wpdb;
    if (!$ids) { return; }
    [$status, $reason, $wa_id] = $result;
    if ($status === 'queued' && !str_starts_with($reason, MYCRMS_ALERT_BLOCKED)) { // a real try that failed: three tries, then a person decides
        $wpdb->query($wpdb->prepare('UPDATE ' . mycrms_table('wa_alerts') . " SET status=IF(attempts>=3,'failed','queued'), reason=%s, updated_at=%s WHERE id IN (" . implode(',', array_map('intval', $ids)) . ')', $reason, mycrms_now()));
        return;
    }
    $wpdb->query($wpdb->prepare('UPDATE ' . mycrms_table('wa_alerts') . ' SET status=%s, reason=%s, wa_id=' . ($wa_id !== '' ? '%s' : "NULLIF(%s,'')") . ', updated_at=%s, sent_at=' . ($status === 'sent' ? '%s' : "NULLIF(%s,'')")
        . ' WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')', $status, $reason, $wa_id, mycrms_now(), $status === 'sent' ? mycrms_now() : ''));
}
/** Oldest first, grouped by event, at most 15 lines. */
function mycrms_alert_digest(array $rows, string $lang): string {
    $total = count($rows); $groups = [];
    foreach (array_slice($rows, 0, 15) as $r) { $groups[$r->event][] = $r; }
    $out = '*' . mycrms_alert_t('missed', $lang) . '* (' . $total . ')';
    foreach ($groups as $event => $list) {
        $out .= "\n\n*" . mycrms_alert_t($event, $lang) . '*';
        foreach ($list as $r) { $out .= "\n• " . $r->line . ' (' . date('j M, g:i a', strtotime((string) $r->created_at)) . ')'; }
    }
    return $out . ($total > 15 ? "\n\n" . str_replace('{n}', (string) ($total - 15), mycrms_alert_t('more', $lang)) . ': ' : "\n\n" . mycrms_alert_t('open', $lang) . ': ') . mycrms_url('whatsapp-alerts/log');
}
/**
 * Sends what is waiting for one person. $awake: they just wrote to us, so quiet hours do not hold anything back.
 * With $head everything goes in one message: head, missed list, tail. Otherwise up to 3 single messages, or one list.
 */
function mycrms_alert_deliver(int $uid, bool $awake = false, string $head = '', string $tail = ''): void {
    global $wpdb;
    $table = mycrms_table('wa_alerts'); $lock = 'mycrm_alert_' . $uid;
    if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock)) !== '1') { return; }
    try {
        $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE user_id=%d AND status='queued' ORDER BY id LIMIT 500", $uid));
        if (($why = mycrms_alert_block($uid)) !== '') {
            $wpdb->query($wpdb->prepare("UPDATE $table SET reason=%s WHERE user_id=%d AND status='queued' AND reason<>%s", $why, $uid, $why));
            return;
        }
        if (!$awake && mycrms_alert_quiet($uid)) {
            $held = array_filter($rows, static fn($r) => !(int) $r->urgent);
            $rows = array_values(array_filter($rows, static fn($r) => (int) $r->urgent === 1));
            if ($held) { $wpdb->query($wpdb->prepare("UPDATE $table SET reason='Quiet hours' WHERE user_id=%d AND status='queued' AND urgent=0 AND reason<>'Quiet hours'", $uid)); }
        }
        // The lead may have moved to someone else, or been deleted, and choices may have changed, while the alert was waiting.
        [$rows, $gone] = mycrms_alert_sift($uid, $rows);
        foreach (array_unique($gone) as $why) { mycrms_alert_mark(array_keys($gone, $why, true), ['skipped', $why, '']); }
        if (!$rows && $head === '') { return; }
        $lang = mycrms_alert_prefs($uid)['lang'];
        $batches = $head !== '' || count($rows) > 3 ? [$rows] : array_map(static fn($r) => [$r], $rows);
        foreach ($batches as $batch) {
            $ids = array_map(static fn($r): int => (int) $r->id, $batch);
            if ($ids) { $wpdb->query($wpdb->prepare("UPDATE $table SET status='sending', attempts=attempts+1, updated_at=%s WHERE id IN (" . implode(',', $ids) . ')', mycrms_now())); }
            $text = $head === '' && count($batch) === 1 ? (string) $batch[0]->body
                : implode("\n\n", array_filter([$head, $batch ? mycrms_alert_digest($batch, $lang) : '', $tail], static fn($s) => $s !== ''));
            $result = mycrms_alert_send($uid, $text);
            mycrms_alert_mark($ids, $result);
            if ($result[0] === 'queued') { break; }
        }
    } finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); }
}

/* ---------------- A member writes to the business number ---------------- */
function mycrms_alert_word(string $text): string {
    $t = trim((string) preg_replace('/[^\p{L}\p{M}\s]+/u', ' ', mb_strtolower($text)));
    if (preg_match('/^(stop|unsubscribe|band karo|बंद करो|बंद)$/u', $t)) { return 'stop'; }
    if (preg_match('/^(start|chalu|chalu karo|चालू|चालू करो)$/u', $t)) { return 'start'; }
    // Only a bare greeting: "Hi, I am away right now" is an automatic reply, not a person asking for the list.
    return preg_match('/^(h+i+|hello+|helo|hlo|hey+|namaste|namaskar|good morning|good evening|नमस्ते|नमस्कार|हाय|हेलो|हैलो)(\s+(ji|जी))?$/u', $t) ? 'hi' : '';
}
/** One answer to a member in 10 minutes, so two automatic replies cannot keep each other going. $must: STOP or START that changed something. */
function mycrms_alert_may_answer(int $uid, bool $must): bool {
    $now = (int) current_time('timestamp');
    if (!$must && $now - (int) get_user_meta($uid, 'mycrm_wa_hi', true) < 10 * MINUTE_IN_SECONDS) { return false; }
    update_user_meta($uid, 'mycrm_wa_hi', $now);
    return true;
}
add_action('mycrms_bot_team_inbound', 'mycrms_alert_inbound', 10, 4);
function mycrms_alert_inbound(int $uid, string $phone, string $text, string $wa_id = ''): void {
    if (get_option('mycrm_alert_db') !== '1') { return; }
    update_user_meta($uid, 'mycrm_wa_in', ['at'=>mycrms_now(),'key'=>mycrms_phone_key($phone),'to'=>mycrms_whatsapp_number('+' . ltrim($phone, '+'))]);
    $word = mycrms_alert_word($text); $prefs = mycrms_alert_prefs($uid); $lang = $prefs['lang']; $was = (bool) $prefs['on'];
    if ($word === 'stop' || $word === 'start') {
        $prefs['on'] = $word === 'start' ? 1 : 0;
        update_user_meta($uid, 'mycrm_alerts', $prefs);
    }
    if ($prefs['owner_off']) { return; } // the Owner's choice wins over START
    if (!$prefs['on']) {
        if ($word === 'stop') { mycrms_alert_clear($uid); }
        if ($word !== '' && mycrms_alert_may_answer($uid, $was)) { mycrms_alert_send($uid, mycrms_app_name() . "\n" . mycrms_alert_t('off', $lang)); }
        return;
    }
    if (!mycrms_alert_can($uid) || !(mycrms_alert_user_events($uid) || mycrms_alert_plans($uid))) { return; } // nothing is set up for this person
    if ($word === '' || !mycrms_alert_may_answer($uid, !$was)) { mycrms_alert_deliver($uid, true); return; }
    mycrms_alert_deliver($uid, true, '*' . mycrms_app_name() . "*\n" . mycrms_alert_t('hello', $lang), mycrms_alert_today($uid, $lang));
}
/** key => [text, count, lead ids] of non-empty lists, from the same query as the Dashboard "Today" list. Call as the member: screens they cannot open are left out. */
function mycrms_alert_lists(array $keys, string $lang): array {
    $groups = mycrms_today_groups(5); $out = [];
    foreach (['overdue'=>['overdue','follow-ups'],'today'=>['today','follow-ups'],'visits'=>['visit','site-visits'],'new'=>['fresh','untouched']] as $key => [$word, $route]) {
        [, $rows, $total] = $groups[$key] ?? ['', [], 0];
        if (!$total || !in_array($key, $keys, true) || mycrms_module_denied($route) || mycrms_module_denied('leads')) { continue; }
        $text = '*' . mycrms_alert_t($word, $lang) . '* (' . (int) $total . ')';
        foreach ($rows as $r) { $text .= "\n• " . mycrms_alert_short(mycrms_join([mycrms_person_name((string) $r->name), $r->phone, mycrms_alert_when((string) $r->item_at)], ', ')); }
        $out[$key] = [$text . "\n" . ($total > count($rows) ? str_replace('{n}', (string) ($total - count($rows)), mycrms_alert_t('more', $lang)) . ': ' : '') . mycrms_url($route), (int) $total, array_map(static fn($r): int => (int) $r->id, $rows)];
    }
    return $out;
}
function mycrms_alert_today(int $uid, string $lang): string {
    if (mycrms_user_level($uid) === 5) { return ''; }
    return implode("\n\n", array_column(mycrms_alert_as($uid, static fn(): array => mycrms_alert_lists(['overdue','today','visits'], $lang)), 0)) ?: mycrms_alert_t('clear', $lang);
}
/** Delivery ticks from Meta. A late "sent" never moves a message backwards. */
function mycrms_alert_webhook(array $value): void {
    global $wpdb;
    if (get_option('mycrm_alert_db') !== '1') { return; }
    $table = mycrms_table('wa_alerts');
    foreach ((array) ($value['statuses'] ?? []) as $s) {
        $status = sanitize_key((string) ($s['status'] ?? '')); $id = sanitize_text_field((string) ($s['id'] ?? ''));
        $before = ['sent'=>"'sending'",'delivered'=>"'sending','sent'",'read'=>"'sending','sent','delivered'",'failed'=>"'sending','sent'"][$status] ?? '';
        if ($id === '' || $before === '') { continue; }
        $error = (array) ($s['errors'][0] ?? []);
        if ($status === 'failed' && (int) ($error['code'] ?? 0) === 131047) { // the window had closed at Meta: wait for the next Hi
            $uid = (int) $wpdb->get_var($wpdb->prepare("SELECT user_id FROM $table WHERE wa_id=%s LIMIT 1", $id));
            if ($uid) {
                delete_user_meta($uid, 'mycrm_wa_in');
                $wpdb->query($wpdb->prepare("UPDATE $table SET status='queued', reason=%s, wa_id=NULL, sent_at=NULL, updated_at=%s WHERE wa_id=%s AND status IN ($before)", MYCRMS_ALERT_BLOCKED, mycrms_now(), $id));
            }
            continue;
        }
        $why = $status === 'failed' ? mb_substr(sanitize_text_field((string) ($error['title'] ?? $error['message'] ?? 'WhatsApp could not deliver it')), 0, 180) : '';
        $wpdb->query($wpdb->prepare("UPDATE $table SET status=%s, reason=%s, updated_at=%s WHERE wa_id=%s AND status IN ($before)", $status, $why, mycrms_now(), $id));
    }
}

/* ---------------- Summaries and reminders (WP cron, every minute) ---------------- */
/** The date to run for, or ''. A run missed at night (no visitors, so no cron) is still made the next day. */
function mycrms_alert_due(string $now, string $time, string $last): string {
    $due = substr($now, 11, 5) >= $time ? substr($now, 0, 10) : date('Y-m-d', strtotime(substr($now, 0, 10) . ' -1 day'));
    return $last < $due ? $due : '';
}
/** [date label, short numbers, full numbers]: the Reports numbers for these dates, plus the Dashboard follow-up counts when it is about today. Call as the member. */
function mycrms_alert_numbers(string $from, string $to, string $lang, bool $now): array {
    $t = static fn(string $k): string => mycrms_alert_t($k, $lang);
    $n = mycrms_report_total(mycrms_report_daily($from, $to, ['user_id'=>0,'team_id'=>0,'source'=>'','pipeline'=>'']));
    $text = $t('leads') . ': ' . $n['leads'] . "\n" . $t('calls') . ': ' . $n['calls'] . ' (' . $n['connected'] . ' ' . $t('connected') . ")\n"
        . $t('visits') . ': ' . $n['visits'] . "\n" . $t('bookings') . ': ' . $n['bookings'] . ($n['value'] > 0 && !mycrms_is_caller() ? ' (' . mycrms_money($n['value']) . ')' : '');
    if ($now) { $text .= "\n" . $t('later') . ': ' . mycrms_followup_count('today') . "\n" . $t('overdue') . ': ' . mycrms_overdue_followup_count(); }
    return [$from === $to ? date('D, j M Y', strtotime($to)) : date('j M', strtotime($from)) . ' – ' . date('j M Y', strtotime($to)),
        $t('leads') . ' ' . $n['leads'] . ', ' . $t('calls') . ' ' . $n['calls'] . ', ' . $t('visits') . ' ' . $n['visits'] . ', ' . $t('bookings') . ' ' . $n['bookings'],
        $text . "\n" . mycrms_url('reports', ['from'=>$from,'to'=>$to])];
}
/** The automatic reminder or summary. [line, message, lead ids when it lists leads], or [] when there is nothing to say. Call as the member. */
function mycrms_alert_auto_text(string $event, string $date, string $lang): array {
    if ($event === 'overdue') {
        $list = mycrms_alert_lists(['overdue'], $lang)['overdue'] ?? null;
        return $list ? [date('D, j M', strtotime($date)) . ': ' . $list[1], mycrms_app_name() . "\n" . $list[0], $list[2]] : [];
    }
    if (mycrms_module_denied('reports')) { return []; }
    [$label, $short, $text] = mycrms_alert_numbers($event === 'weekly' ? date('Y-m-d', strtotime($date . ' -6 days')) : $date, $date, $lang, $event === 'daily' && $date === current_time('Y-m-d'));
    return [$label . ': ' . $short, mycrms_alert_title($event, $lang, $label) . "\n\n" . $text];
}
function mycrms_alert_run(string $event, string $date, array $members): void {
    foreach ($members as $uid) {
        if (!in_array($event, mycrms_alert_user_events($uid), true) || mycrms_alert_covered($event, $uid, $date)) { continue; }
        $lang = mycrms_alert_prefs($uid)['lang'];
        $made = mycrms_alert_as($uid, static fn(): array => mycrms_alert_auto_text($event, $date, $lang));
        if ($made && mycrms_alert_add($uid, $event, $event . '_' . $date, 0, $made[0], $made[1], false, $made[2] ?? null)) { mycrms_alert_deliver($uid); }
    }
}
/** [line, message, lead ids] of a schedule, or [] when every list is empty. Lists show the work of now, so an older date gives only the numbers. Call as the member. */
function mycrms_alert_schedule_text(string $name, array $what, string $date, string $lang): array {
    $today = $date === current_time('Y-m-d'); $label = date('D, j M', strtotime($date)); $parts = []; $short = []; $ids = [];
    if (!mycrms_module_denied('reports')) {
        if (in_array('summary', $what, true)) { [, $line, $text] = mycrms_alert_numbers($date, $date, $lang, $today); $parts[] = $text; $short[] = $line; }
        if (in_array('week', $what, true)) {
            $monday = date('Y-m-d', strtotime($date . ' -' . ((int) date('N', strtotime($date)) - 1) . ' days'));
            [$range, $line, $text] = mycrms_alert_numbers($monday, $date, $lang, false); $parts[] = '*' . $range . "*\n" . $text; $short[] = $range . ': ' . $line;
        }
    }
    foreach ($today ? mycrms_alert_lists($what, $lang) : [] as $key => [$text, $total, $listed]) {
        $parts[] = $text; $ids = array_merge($ids, $listed); $short[] = mycrms_alert_t(['overdue'=>'overdue','today'=>'today','visits'=>'visit','new'=>'fresh'][$key], $lang) . ' ' . $total;
    }
    return $parts ? [mycrms_alert_short($name . ', ' . $label . ': ' . implode('; ', $short), 200), '*' . $name . '* · ' . $label . "\n" . mycrms_app_name() . "\n\n" . implode("\n\n", $parts), $ids] : [];
}
/** Two schedules at the same minute: a person in both gets each part once, from the first one. */
function mycrms_alert_run_schedule(array $c, string $date, array $members): void {
    foreach ($members as $uid) {
        if (!mycrms_alert_can($uid) || !mycrms_alert_scheduled($c, $uid, $date)) { continue; }
        $what = $c['what'];
        foreach (mycrms_alert_schedules() as $id => $other) {
            if ($id === $c['id']) { break; }
            if ($other['time'] === $c['time'] && mycrms_alert_scheduled($other, $uid, $date)) { $what = array_diff($what, $other['what']); }
        }
        if (!$what) { continue; }
        $lang = mycrms_alert_prefs($uid)['lang'];
        $made = mycrms_alert_as($uid, static fn(): array => mycrms_alert_schedule_text($c['name'], $what, $date, $lang));
        if ($made && mycrms_alert_add($uid, 'schedule', $c['id'] . '_' . $date, 0, $made[0], $made[1], false, $made[2])) { mycrms_alert_deliver($uid); }
    }
}
add_action('mycrms_automation_tick', function (): void {
    if (get_option('mycrm_alert_db') !== '1') { return; }
    try { mycrms_alert_tick(); } catch (Throwable $e) { error_log('WhatsApp alerts failed: ' . $e->getMessage()); }
}, 30);
function mycrms_alert_tick(): void {
    global $wpdb;
    if (!mycrms_whatsapp_connected() || (string) $wpdb->get_var("SELECT GET_LOCK('mycrm_alert_tick', 0)") !== '1') { return; }
    try {
        $table = mycrms_table('wa_alerts'); $cfg = mycrms_alert_config(); $now = mycrms_now(); $today = substr($now, 0, 10);
        $run = (array) get_option('mycrm_alerts_run', []);
        $members = mycrms_alert_members(); $before = $run; $jobs = [];
        $due = mycrms_alert_due($now, $cfg['overdue_time'], (string) ($run['overdue'] ?? ''));
        if ($due !== '') {
            if (!empty($run['overdue']) && $due === $today) { $jobs[] = ['overdue', $due, $members]; }
            $run['overdue'] = $due;
        }
        // The summary runs per person, because each may have an own time. No date yet = start from the next set time.
        $seen = [];
        foreach ($members as $uid) {
            $time = mycrms_alert_prefs($uid)['daily_time'] ?: $cfg['daily_time'];
            $seen[$uid] = (string) ($run['daily_by'][$uid] ?? $run['daily'] ?? '') ?: mycrms_alert_due($now, $time, '');
            $due = mycrms_alert_due($now, $time, $seen[$uid]);
            if ($due === '') { continue; }
            $seen[$uid] = $due; $jobs[] = ['daily', $due, [$uid]];
            if (date('N', strtotime($due)) === '7') { $jobs[] = ['weekly', $due, [$uid]]; }
        }
        $run['daily_by'] = $seen;
        $run['daily'] = mycrms_alert_due($now, $cfg['daily_time'], (string) ($run['daily'] ?? '')) ?: $run['daily'];
        $plans = [];
        foreach (mycrms_alert_schedules() as $id => $c) {
            $plans[$id] = (string) ($run['schedules'][$id] ?? '');
            $due = $c['on'] ? mycrms_alert_due($now, $c['time'], $plans[$id]) : '';
            if ($due !== '') { $plans[$id] = $due; $jobs[] = [$c, $due, $members]; }
        }
        $run['schedules'] = $plans;
        if ($run !== $before) { update_option('mycrm_alerts_run', $run, false); } // saved first: a crash must not repeat it every minute
        foreach ($jobs as [$job, $due, $who]) { is_array($job) ? mycrms_alert_run_schedule($job, $due, $who) : mycrms_alert_run($job, $due, $who); }
        // Stopped in the middle (server restart): not sent again by itself, so nobody gets it twice.
        $wpdb->query($wpdb->prepare("UPDATE $table SET status='failed', reason='Stopped midway. It may have been sent.' WHERE status='sending' AND updated_at<%s", date('Y-m-d H:i:s', strtotime($now) - 600)));
        if (($run['prune'] ?? '') !== $today) {
            $run['prune'] = $today; update_option('mycrm_alerts_run', $run, false);
            $wpdb->query($wpdb->prepare("DELETE FROM $table WHERE created_at<%s", date('Y-m-d H:i:s', strtotime($now) - 90 * DAY_IN_SECONDS)));
        }
        foreach ((array) $wpdb->get_col("SELECT DISTINCT user_id FROM $table WHERE status='queued'") as $uid) {
            if (mycrms_alert_window_left((int) $uid) > 0 && mycrms_alert_can((int) $uid)) { mycrms_alert_deliver((int) $uid); }
        }
    } finally { $wpdb->get_var("SELECT RELEASE_LOCK('mycrm_alert_tick')"); }
}

/* ---------------- Screen ---------------- */
function mycrms_alert_waiting(int $uid): int {
    global $wpdb;
    return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . mycrms_table('wa_alerts') . " WHERE user_id=%d AND status='queued'", $uid));
}
/** "Open (5h)" or "Closed (3 waiting)". */
function mycrms_alert_badge(int $uid): string {
    $left = mycrms_alert_window_left($uid); $n = mycrms_alert_waiting($uid);
    $text = $left > 0 ? 'Open (' . ($left >= HOUR_IN_SECONDS ? intdiv($left, HOUR_IN_SECONDS) . 'h' : max(1, intdiv($left, 60)) . 'm') . ($n ? ', ' . $n . ' queued' : '') . ')' : 'Closed (' . $n . ' queued)';
    return '<span class="badge ' . ($left > 0 ? 'status-available' : 'status-rented') . '">' . esc_html($text) . '</span>';
}
function mycrms_page_alerts(array $parts): void {
    $tabs = ['mine'=>'My alerts','log'=>'Log'] + (mycrms_level() === 1 ? ['people'=>'People','schedules'=>'Schedules','team'=>'Team rules'] : []);
    $tab = (string) ($parts[1] ?? '') ?: 'mine';
    if (!isset($tabs[$tab])) { mycrms_notice_redirect('whatsapp-alerts', 'You do not have access to that screen.', true); }
    echo '<div class="al-page"><div class="page-head"><div><h1>WhatsApp Alerts</h1><p class="subtitle">Free alerts on your own WhatsApp. <a href="' . esc_url(mycrms_url('guide') . '#alerts') . '">Guide</a></p></div>' . mycrms_wizard_link('WhatsApp Setup', 'btn btn-ghost') . '</div><nav class="tabs" aria-label="WhatsApp Alerts sections">';
    foreach ($tabs as $key => $label) {
        echo '<a' . ($key === $tab ? ' class="active" aria-current="page"' : '') . ' href="' . esc_url(mycrms_url('whatsapp-alerts' . ($key === 'mine' ? '' : '/' . $key))) . '">' . esc_html($label) . '</a>';
    }
    echo '</nav>';
    if (get_option('mycrm_alert_db') !== '1') { echo '<section class="card"><p>Alerts are not ready yet. Reload this page in a minute.</p></section></div>'; return; }
    if ($tab === 'log') { mycrms_alert_tab_log(); } elseif ($tab === 'people') { mycrms_alert_tab_people(); } elseif ($tab === 'schedules') { mycrms_alert_tab_schedules(); } elseif ($tab === 'team') { mycrms_alert_tab_team(); } else { mycrms_alert_tab_mine(); }
    echo '</div>';
}
/** Steps for every team member, with the button that opens WhatsApp. Used on My alerts and in the Guide. */
function mycrms_alert_hi_steps(): string {
    $to = mycrms_alert_business_number();
    return '<ol><li>Every morning, send <b>Hi</b> ' . ($to !== '' ? 'to <b>+' . esc_html($to) . '</b>' : 'to the business WhatsApp number') . '.</li>'
        . '<li>Use the phone saved in your profile.</li><li>Free alerts come for 24 hours. Missed ones come first.</li></ol>'
        . ($to !== '' ? '<p><a class="btn btn-wa" target="_blank" rel="noopener" href="' . esc_url('https://wa.me/' . $to . '?text=Hi') . '">Send Hi on WhatsApp</a></p>'
            : '<p class="muted">The business number is missing. The Owner can add it in WhatsApp Setup.</p>');
}
function mycrms_alert_tab_mine(): void {
    $me = get_current_user_id(); $uid = $me;
    if (mycrms_level() === 1 && !empty($_GET['member'])) {
        $uid = absint($_GET['member']);
        if (mycrms_user_level($uid) < 1) { mycrms_notice_redirect('whatsapp-alerts/people', 'That member was not found.', true); }
    }
    $p = mycrms_alert_prefs($uid); $open = mycrms_alert_window_left($uid) > 0;
    $owner = mycrms_level() === 1; $allowed = mycrms_alert_allowed($uid); $plans = mycrms_alert_plans($uid);
    $role = $owner ? mycrms_alert_ceiling(mycrms_user_level($uid)) : $allowed; // the Owner can give one person more than the role gets
    if ($uid !== $me) { echo '<p><a href="' . esc_url(mycrms_url('whatsapp-alerts/people')) . '">Back to People</a></p><h2>Alerts for ' . esc_html(mycrms_user_name($uid)) . '</h2>'; }
    echo '<section class="card al-status"><div class="al-head"><h2>Free alerts</h2>' . mycrms_alert_badge($uid) . '</div>';
    if (!mycrms_whatsapp_connected()) {
        echo '<p>WhatsApp is not connected yet, so no alerts are sent.' . (mycrms_level() === 1 ? '</p><p>' . mycrms_wizard_link('Connect WhatsApp') : ' Ask the Owner.') . '</p>';
    } elseif (strlen(mycrms_phone_key((string) get_user_meta($uid, 'mycrm_phone', true))) < 7) {
        echo $uid === $me ? '<p>Add your WhatsApp number to your profile first.</p><p><a class="btn" href="' . esc_url(mycrms_url('profile')) . '">Open Profile</a></p>' : '<p>This member has no phone number. Add it in People.</p>';
    } elseif (!mycrms_phone_confirmed($uid)) {
        echo '<p>' . ($owner ? 'Confirm this number in <a href="' . esc_url(mycrms_url('whatsapp-alerts/people')) . '">People</a> first.' : 'The Owner must confirm your number first. Until then, alerts wait.') . '</p>';
    } elseif ($uid === $me) {
        echo '<p>' . ($open ? 'Alerts reach you now.' : 'Waiting alerts arrive after you send Hi.') . '</p>'
            . ($open ? mycrms_post_form('mycrms_alert_test') . '<button class="btn btn-ghost" type="submit">Send me a test</button></form>' : '');
        $hi = !$p['owner_off'] && ($allowed || $plans);
    } else { echo '<p>Only this member can open the window, by sending <b>Hi</b> from their own phone.</p>'; }
    echo '</section>';
    if (!empty($hi)) { echo '<section class="card"><h2>Send Hi every day</h2>' . mycrms_alert_hi_steps() . '</section>'; }
    if ($p['owner_off']) { echo '<section class="card"><p>The Owner has turned off WhatsApp alerts for ' . ($uid === $me ? 'you' : 'this member') . '.</p></section>'; return; }
    if ($plans) {
        echo '<section class="card"><h2>Schedules</h2><p class="muted">Set by the Owner.</p>';
        foreach ($plans as $c) { echo '<div class="list-row"><div><strong>' . esc_html($c['name']) . '</strong><small>' . esc_html(date('g:i a', strtotime('2000-01-01 ' . $c['time'])) . ' · ' . mycrms_alert_days_text($c['days'])) . '</small></div></div>'; }
        echo '</section>';
    }
    if (!$role && !$plans) { echo '<section class="card"><p>The Owner has not turned on any WhatsApp alerts for this role.</p></section>'; return; }
    echo mycrms_post_form('mycrms_alert_prefs', 0, 'class="card"') . '<input type="hidden" name="member" value="' . (int) $uid . '"><h2>What to send</h2>'
        . '<label class="check"><input type="checkbox" name="on" value="1"' . checked($p['on'], 1, false) . '> WhatsApp alerts on</label>';
    foreach ($role as $e) {
        [$label, $about] = mycrms_alert_events()[$e];
        echo '<label class="check"><input type="checkbox" name="ev[]" value="' . esc_attr($e) . '"' . checked(in_array($e, $allowed, true) && !in_array($e, $p['off'], true), true, false) . '><span>' . esc_html($label) . '<small class="muted">' . esc_html($about) . '</small></span></label>';
    }
    echo '<details class="wz-adv"><summary>Advanced: language and quiet hours</summary><label>Language'; mycrms_select('lang', ['en'=>'English','hi'=>'हिन्दी','hinglish'=>'Hinglish'], $p['lang']);
    echo '</label><div class="al-times"><label>Quiet from<input type="time" name="from" value="' . esc_attr($p['from']) . '"></label><label>Quiet until<input type="time" name="to" value="' . esc_attr($p['to']) . '"></label>'
        . (in_array('daily', $role, true) ? '<label>Daily summary at<input type="time" name="daily_time" value="' . esc_attr($p['daily_time'] ?: mycrms_alert_config()['daily_time']) . '"></label>' : '') . '</div>'
        . '<p class="muted">Alerts wait in quiet hours. Empty = no quiet hours.</p></details><button class="btn" type="submit">Save</button></form>';
}
function mycrms_alert_tab_schedules(): void {
    $all = mycrms_alert_schedules(); $edit = mycrms_request_key($_GET, 'edit');
    $roles = []; foreach (mycrms_role_levels() as $level => [, $name]) { if ($level <= 4) { $roles['r' . $level] = $name; } }
    $people = []; foreach (mycrms_alert_members() as $uid) { if (mycrms_user_level($uid) <= 4 && get_user_meta($uid, 'mycrm_active', true) !== '0') { $people['u' . $uid] = mycrms_user_name($uid); } }
    if ($edit !== '') {
        if ($edit !== 'new' && !isset($all[$edit])) { mycrms_notice_redirect('whatsapp-alerts/schedules', 'That schedule was not found.', true); }
        $c = $all[$edit] ?? ['id'=>'','name'=>'','what'=>['today','overdue'],'time'=>'09:00','days'=>[1,2,3,4,5,6],'who'=>[],'on'=>1];
        $kept = get_transient('mycrms_sched_' . get_current_user_id()); // a form that could not be saved comes back as it was typed
        if (is_array($kept)) { delete_transient('mycrms_sched_' . get_current_user_id()); if ($kept['id'] === $c['id']) { $c = $kept; } }
        $box = static fn(string $name, string $v, string $label, bool $on): string => '<label class="check"><input type="checkbox" name="' . esc_attr($name) . '[]" value="' . esc_attr($v) . '"' . checked($on, true, false) . '> ' . esc_html($label) . '</label>';
        echo '<p><a href="' . esc_url(mycrms_url('whatsapp-alerts/schedules')) . '">Back to Schedules</a></p>' . mycrms_post_form('mycrms_alert_schedule', 0, 'class="card"') . '<input type="hidden" name="op" value="save"><input type="hidden" name="id" value="' . esc_attr($c['id']) . '">'
            . '<h2>' . ($c['id'] === '' ? 'New schedule' : 'Edit schedule') . '</h2><label>Name<input name="name" maxlength="60" required placeholder="Morning follow-ups" value="' . esc_attr($c['name']) . '"></label><h3>What to send</h3>';
        foreach (mycrms_alert_contents() as $k => $label) { echo $box('what', $k, $label, in_array($k, $c['what'], true)); }
        echo '<h3>When</h3><label>Time<input type="time" name="time" required value="' . esc_attr($c['time']) . '"></label><div class="al-days" role="group" aria-label="Days">';
        foreach (['','Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $d => $label) { if ($d) { echo '<label><input type="checkbox" name="days[]" value="' . (int) $d . '"' . checked(in_array($d, $c['days'], true), true, false) . '><span>' . esc_html($label) . '</span></label>'; } }
        echo '</div><h3>Who gets it</h3>';
        foreach ($roles as $k => $label) { echo $box('who', $k, 'All: ' . $label, in_array($k, $c['who'], true)); }
        $picked = array_intersect(array_keys($people), $c['who']);
        echo '<details class="al-role"' . ($picked ? ' open' : '') . '><summary>Or pick people <span class="muted">' . (count($picked) ?: '') . '</span></summary>';
        foreach ($people as $k => $label) { echo $box('who', $k, $label, in_array($k, $c['who'], true)); }
        echo '</details><label class="check"><input type="checkbox" name="on" value="1"' . checked($c['on'], 1, false) . '> Schedule on</label><button class="btn" type="submit">Save</button></form>';
        return;
    }
    echo '<section class="card"><h2>Alert schedules</h2><p>Send lists at set times. Different people, different times.</p>'
        . '<a class="btn" href="' . esc_url(mycrms_url('whatsapp-alerts/schedules', ['edit'=>'new'])) . '">Add schedule</a></section>';
    foreach ($all as $id => $c) {
        $who = array_values(array_intersect_key($roles + $people, array_flip($c['who'])));
        $form = static fn(string $op, string $attrs = ''): string => mycrms_post_form('mycrms_alert_schedule', 0, $attrs) . '<input type="hidden" name="op" value="' . $op . '"><input type="hidden" name="id" value="' . esc_attr($id) . '">';
        echo '<section class="card al-person"><div class="al-head"><div><strong>' . esc_html($c['name']) . '</strong><small class="muted">' . esc_html(date('g:i a', strtotime('2000-01-01 ' . $c['time'])) . ' · ' . mycrms_alert_days_text($c['days'])) . '</small></div><span class="badge ' . ($c['on'] ? 'status-available">ON' : 'status-sold">OFF') . '</span></div>'
            . '<p>' . esc_html(implode(', ', array_intersect_key(mycrms_alert_contents(), array_flip($c['what'])))) . '<br><span class="muted">To: ' . esc_html(implode(', ', $who) ?: 'nobody') . '</span></p>'
            . '<div class="btn-row"><a class="btn btn-ghost" href="' . esc_url(mycrms_url('whatsapp-alerts/schedules', ['edit'=>$id])) . '">Edit</a>' . $form('test') . '<button class="btn btn-ghost" type="submit">Test to me</button></form>'
            . $form('delete', mycrms_confirm_attrs('Delete schedule', 'Delete this schedule? Nobody will get it any more.')) . '<button class="btn btn-ghost" type="submit">Delete</button></form></div></section>';
    }
}
function mycrms_alert_tab_team(): void {
    $c = mycrms_alert_config();
    echo mycrms_post_form('mycrms_alert_setup', 0, 'class="card"') . '<h2>Who gets what</h2><p class="muted">People only hear about leads they can open.</p>';
    foreach (mycrms_role_levels() as $level => [, $name]) {
        echo '<details class="al-role"' . ($level === 1 ? ' open' : '') . '><summary>' . esc_html($name) . ' <span class="muted">' . (count($c['matrix'][$level]) ? count($c['matrix'][$level]) . ' on' : 'None') . '</span></summary>';
        foreach (mycrms_alert_events() as $e => [$label, $about, $max]) {
            if ($level > $max) { continue; }
            echo '<label class="check"><input type="checkbox" name="m[' . (int) $level . '][]" value="' . esc_attr($e) . '"' . checked(in_array($e, $c['matrix'][$level], true), true, false) . '><span>' . esc_html($label) . '<small class="muted">' . esc_html($about) . '</small></span></label>';
        }
        echo '</details>';
    }
    echo '<div class="al-times"><label>Daily summary at<input type="time" name="daily_time" required value="' . esc_attr($c['daily_time']) . '"></label><label>Overdue reminder at<input type="time" name="overdue_time" required value="' . esc_attr($c['overdue_time']) . '"></label></div>'
        . '<label class="check"><input type="checkbox" name="urgent" value="1"' . checked($c['urgent'], 1, false) . '><span>New leads are urgent<small class="muted">Send them in quiet hours too</small></span></label>'
        . '<button class="btn" type="submit">Save</button></form>';
    echo '<p class="muted">' . (int) mycrms_wa_reply_count() . ' free messages used this month, customers included. Alerts wait after ' . mycrms_alert_limit() . ', so customer replies are never blocked by them.</p>';
}
/** Owner: who gets alerts, and on which number. */
function mycrms_alert_tab_people(): void {
    $to = mycrms_alert_business_number();
    echo '<section class="card"><h2>Who gets WhatsApp alerts</h2><p>Add the number, turn alerts on. Each person sends <b>Hi</b> every day to '
        . ($to !== '' ? '<a href="' . esc_url('https://wa.me/' . $to . '?text=Hi') . '" target="_blank" rel="noopener">+' . esc_html($to) . '</a>' : 'the business number (add it in <a href="' . esc_url(mycrms_url('whatsapp-setup')) . '">WhatsApp Setup</a>)') . '.</p></section>';
    foreach (mycrms_alert_members() as $uid) {
        $p = mycrms_alert_prefs($uid); $on = $p['on'] && !$p['owner_off']; $phone = (string) get_user_meta($uid, 'mycrm_phone', true); $note = '';
        if (get_user_meta($uid, 'mycrm_active', true) === '0') { $note = 'Account is inactive: nothing is sent.'; }
        elseif (strlen(mycrms_phone_key($phone)) < 7) { $note = 'Add a number to start.'; }
        elseif (!mycrms_phone_confirmed($uid)) { $note = 'Number not confirmed. If it belongs to this person, press Confirm number.'; }
        elseif ($on && !mycrms_alert_allowed($uid) && !mycrms_alert_plans($uid)) { $note = 'No alerts chosen yet. Press Events and times.'; }
        elseif ($on && mycrms_module_denied('whatsapp-alerts', $uid)) { $note = 'WhatsApp Alerts is turned off for this person in Features & Access.'; }
        echo mycrms_post_form('mycrms_alert_person', 0, 'class="card al-person"') . '<input type="hidden" name="member" value="' . (int) $uid . '">'
            . '<div class="al-head"><div><strong>' . esc_html(mycrms_user_name($uid)) . '</strong><small class="muted">' . esc_html(mycrms_role_label($uid)) . '</small></div>' . mycrms_alert_badge($uid) . '</div>'
            . '<label>WhatsApp number<input type="tel" name="phone" inputmode="tel" maxlength="20" placeholder="+91 98765 43210" value="' . esc_attr($phone) . '"></label>'
            . '<label class="check"><input type="checkbox" name="on" value="1"' . checked($on, true, false) . '> WhatsApp alerts</label>'
            . ($note !== '' ? '<p class="muted">' . esc_html($note) . '</p>' : '')
            . '<p class="muted">' . esc_html(mycrms_join([in_array('daily', mycrms_alert_user_events($uid), true) ? 'Summary ' . mycrms_bot_clock($p['daily_time'] ?: mycrms_alert_config()['daily_time']) : '', $p['from'] !== '' && $p['to'] !== '' ? 'Quiet ' . mycrms_bot_clock($p['from']) . ' to ' . mycrms_bot_clock($p['to']) : 'No quiet hours', ($plans = count(mycrms_alert_plans($uid))) ? mycrms_plural($plans, 'schedule') : ''])) . '</p>'
            . '<div class="btn-row"><button class="btn" type="submit">Save</button>' . (mycrms_phone_confirmed($uid) ? '' : '<button class="btn" type="submit" name="confirm" value="1">Confirm number</button>') . '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('whatsapp-alerts', ['member'=>$uid])) . '">Events and times</a></div></form>';
    }
}
/** [number to save, error]. Empty is allowed: it removes the number. */
function mycrms_alert_check_phone(string $phone, int $uid): array {
    $phone = trim($phone);
    if ($phone === '') { return ['', '']; }
    $n = preg_match('/^\+?[\d\s().-]+$/', $phone) ? mycrms_whatsapp_number($phone) : '';
    if (strlen($n) < 10 || strlen($n) > 15) { return ['', 'Enter a valid WhatsApp number, with country code if it is not Indian.']; }
    foreach (mycrms_alert_members() as $other) {
        if ($other !== $uid && mycrms_phone_key((string) get_user_meta($other, 'mycrm_phone', true)) === mycrms_phone_key($n)) { return ['', 'This number is already used by ' . mycrms_user_name($other) . '.']; }
    }
    if ($lead = mycrms_find_duplicate($n)) { // a customer's number on a team profile would hide that customer's messages
        return ['', mycrms_level() === 1 ? 'This number belongs to the lead ' . mycrms_person_name((string) $lead->name) . '. If it is a team member, delete that lead first.' : 'This number cannot be used. Ask the Owner.'];
    }
    return ['+' . $n, ''];
}
/** True when the Owner saved or confirmed this number. Only then are messages from it treated as a team member's. An Owner's own number needs no second person. */
function mycrms_phone_confirmed(int $uid, ?string $phone = null): bool {
    $key = mycrms_phone_key($phone ?? (string) get_user_meta($uid, 'mycrm_phone', true));
    return $key === '' || mycrms_user_level($uid) === 1 || (string) get_user_meta($uid, 'mycrm_phone_ok', true) === $key;
}
/** The one way to save a team member's number. $confirm: the Owner confirms the number as it is. Returns the error, or ''. */
function mycrms_save_user_phone(int $uid, string $phone, bool $confirm = false): string {
    $owner = mycrms_level() === 1;
    if ($phone === (string) get_user_meta($uid, 'mycrm_phone', true) && !($confirm && $owner)) { return ''; } // an untouched number is never rewritten
    [$phone, $error] = mycrms_alert_check_phone($phone, $uid);
    if ($error !== '') { return $error; }
    update_user_meta($uid, 'mycrm_phone', $phone);
    if ($owner) { update_user_meta($uid, 'mycrm_phone_ok', mycrms_phone_key($phone)); mycrms_audit('phone_confirmed', 'user', $uid); }
    return '';
}
function mycrms_alert_tab_log(): void {
    global $wpdb;
    $owner = mycrms_level() === 1; $me = get_current_user_id(); $names = ['queued'=>'Queued','sent'=>'Sent','delivered'=>'Delivered','read'=>'Read','failed'=>'Failed','skipped'=>'Skipped'];
    $status = mycrms_request_key($_GET, 'status'); $status = isset($names[$status]) ? $status : '';
    $member = $owner ? absint($_GET['member'] ?? 0) : $me; $page = max(1, absint($_GET['pg'] ?? 1)); $per = 30;
    $where = ['1=1']; $args = [];
    if ($member) { $where[] = 'user_id=%d'; $args[] = $member; }
    if ($status !== '') { $where[] = 'status=%s'; $args[] = $status; }
    array_push($args, $per + 1, ($page - 1) * $per);
    $rows = (array) $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mycrms_table('wa_alerts') . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT %d OFFSET %d', $args));
    $more = count($rows) > $per; $rows = array_slice($rows, 0, $per);
    echo '<form class="card al-filter" method="get" action="' . esc_url(mycrms_url('whatsapp-alerts/log')) . '"><label>Status'; mycrms_select('status', $names, $status, 'All'); echo '</label>';
    if ($owner) {
        $people = []; foreach (mycrms_alert_members() as $uid) { $people[$uid] = mycrms_user_name($uid); }
        echo '<label>Member'; mycrms_select('member', $people, (string) $member, 'Everyone'); echo '</label>';
    }
    echo '<button class="btn" type="submit">Filter</button></form><section class="card">';
    if (!$rows) { mycrms_empty_state('message', 'No alerts here', 'Alerts sent or waiting for WhatsApp appear here.'); }
    foreach ($rows as $r) {
        $class = ['failed'=>'stage-rejected','queued'=>'','sending'=>'','skipped'=>''][$r->status] ?? 'status-available';
        $why = (string) $r->reason;
        if ($r->status === 'queued' && $why === MYCRMS_ALERT_BLOCKED) { $why = 'Goes out free after the next Hi'; }
        elseif (str_starts_with($why, MYCRMS_ALERT_BLOCKED)) { $why = 'Waits: monthly free limit reached'; }
        echo '<div class="list-row al-row"><div><strong>' . esc_html(mycrms_alert_events()[$r->event][0] ?? ($r->event === 'schedule' ? 'Schedule' : 'Test')) . '</strong> <span class="badge ' . $class . '">' . esc_html($names[$r->status] ?? 'Sending') . '</span>'
            . '<p>' . esc_html($r->line) . '</p><small class="muted">' . esc_html(mycrms_join([$owner ? mycrms_user_name((int) $r->user_id) : '', mycrms_dt($r->created_at), $why])) . '</small></div>';
        if ($r->status !== 'sending' && $r->status !== 'skipped' && mycrms_alert_window_left((int) $r->user_id) > 0) {
            echo mycrms_post_form('mycrms_alert_resend') . '<input type="hidden" name="id" value="' . (int) $r->id . '"><button class="btn btn-small btn-ghost" type="submit">' . ($r->status === 'queued' ? 'Send now' : 'Resend') . '</button></form>';
        }
        echo '</div>';
    }
    $link = static fn(int $n): string => esc_url(mycrms_url('whatsapp-alerts/log', array_filter(['status'=>$status,'member'=>$owner ? $member : 0,'pg'=>$n])));
    if ($page > 1 || $more) { echo '<p class="btn-row">' . ($page > 1 ? '<a class="btn btn-ghost" href="' . $link($page - 1) . '">Newer</a>' : '') . ($more ? '<a class="btn btn-ghost" href="' . $link($page + 1) . '">Older</a>' : '') . '</p>'; }
    echo '</section><p class="muted">Kept for 90 days.</p>';
}

/* ---------------- Saving ---------------- */
add_action('admin_post_mycrms_alert_prefs', function (): void {
    mycrms_check_nonce('mycrms_alert_prefs');
    $me = get_current_user_id(); $uid = absint($_POST['member'] ?? 0) ?: $me;
    if ($uid !== $me && (mycrms_level() !== 1 || mycrms_user_level($uid) < 1)) { wp_die('You can change only your own alerts.', '', 403); }
    $old = mycrms_alert_prefs($uid); $role = mycrms_alert_role_events(mycrms_user_level($uid)); $allowed = mycrms_alert_allowed($uid); $extra = $old['extra'];
    $on = array_map('sanitize_key', array_filter((array) ($_POST['ev'] ?? []), 'is_string'));
    if (mycrms_level() === 1) { // only the Owner can go beyond the role
        $extra = array_values(array_diff(array_intersect(mycrms_alert_ceiling(mycrms_user_level($uid)), $on), $role));
        $allowed = array_merge($role, $extra);
    }
    $daily = array_key_exists('daily_time', $_POST) ? mycrms_alert_time(mycrms_request_text($_POST, 'daily_time')) : $old['daily_time'];
    $time = static function (string $k): string { $v = mycrms_request_text($_POST, $k); return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : ''; };
    update_user_meta($uid, 'mycrm_alerts', ['on'=>empty($_POST['on']) ? 0 : 1,'owner_off'=>$old['owner_off'],'lang'=>mycrms_request_key($_POST, 'lang', 'en'),
        // Choices for events the role does not get now are kept for later.
        'off'=>array_values(array_unique(array_merge(array_diff($old['off'], $allowed, $on), array_diff($allowed, $on)))),'from'=>$time('from'),'to'=>$time('to'),
        'extra'=>$extra,'daily_time'=>$daily === mycrms_alert_config()['daily_time'] ? '' : $daily]); // same as the team time: keep following it
    if (empty($_POST['on'])) { mycrms_alert_clear($uid); }
    mycrms_notice_redirect('whatsapp-alerts', 'Alerts saved.', false, $uid === $me ? [] : ['member'=>$uid]);
});
add_action('admin_post_mycrms_alert_setup', function (): void {
    mycrms_check_nonce('mycrms_alert_setup');
    if (mycrms_level() !== 1) { wp_die('Only the Owner can change team rules.', '', 403); }
    $c = ['matrix'=>[],'daily_time'=>mycrms_request_text($_POST, 'daily_time'),'overdue_time'=>mycrms_request_text($_POST, 'overdue_time'),'urgent'=>empty($_POST['urgent']) ? 0 : 1];
    foreach (array_keys(mycrms_alert_default_matrix()) as $level) {
        $c['matrix'][$level] = array_values(array_intersect(array_keys(mycrms_alert_events()), array_map('sanitize_key', array_filter((array) ($_POST['m'][$level] ?? []), 'is_string'))));
    }
    update_option('mycrm_alerts', $c, false);
    mycrms_audit('alerts_saved');
    mycrms_notice_redirect('whatsapp-alerts/team', 'Team rules saved.');
});
/** Saves one member's number and switch. Returns the error, or ''. */
function mycrms_alert_save_person(int $uid, string $phone, bool $on, bool $confirm = false): string {
    if (($error = mycrms_save_user_phone($uid, $phone, $confirm)) !== '') { return $error; }
    $p = mycrms_alert_prefs($uid);
    $p['owner_off'] = $on ? 0 : 1;
    if ($on) { $p['on'] = 1; }
    update_user_meta($uid, 'mycrm_alerts', $p);
    if (!$on) { mycrms_alert_clear($uid); }
    mycrms_audit('alerts_person_saved', 'user', $uid, 'Alerts ' . ($on ? 'on' : 'off'));
    return '';
}
add_action('admin_post_mycrms_alert_person', function (): void {
    mycrms_check_nonce('mycrms_alert_person');
    if (mycrms_level() !== 1) { wp_die('Only the Owner can choose who gets alerts.', '', 403); }
    $uid = absint($_POST['member'] ?? 0);
    if (!in_array($uid, mycrms_alert_members(), true)) { mycrms_notice_redirect('whatsapp-alerts/people', 'That member was not found.', true); }
    $on = !empty($_POST['on']); $error = mycrms_alert_save_person($uid, mycrms_request_text($_POST, 'phone'), $on, !empty($_POST['confirm']));
    if ($error !== '') { mycrms_notice_redirect('whatsapp-alerts/people', $error, true); }
    if ($on && (string) get_user_meta($uid, 'mycrm_phone', true) === '') { mycrms_notice_redirect('whatsapp-alerts/people', mycrms_user_name($uid) . ' saved, but there is no number yet. Add it to send alerts.', true); }
    mycrms_notice_redirect('whatsapp-alerts/people', mycrms_user_name($uid) . ' saved. Alerts are ' . ($on ? 'ON.' : 'OFF.'));
});
/** Sends one stored row again. The person asked for it, so quiet hours do not apply; the window always does. */
function mycrms_alert_resend(object $row): array {
    global $wpdb;
    $uid = (int) $row->user_id;
    if (mycrms_alert_window_left($uid) <= 0) { return ['queued', 'The free window is closed. Send Hi first. Nothing was sent.', '']; }
    [$keep, $gone] = mycrms_alert_sift($uid, [$row]);
    if (!$keep) { return ['failed', reset($gone) . '. Nothing was sent.', '']; }
    // Claimed first, so two taps or the cron cannot send it twice.
    if ($wpdb->query($wpdb->prepare('UPDATE ' . mycrms_table('wa_alerts') . " SET status='sending', attempts=attempts+1, updated_at=%s WHERE id=%d AND status=%s", mycrms_now(), (int) $row->id, (string) $row->status)) !== 1) { return ['failed', 'It is already being sent.', '']; }
    $result = mycrms_alert_send($uid, (string) $row->body);
    mycrms_alert_mark([(int) $row->id], $result);
    return $result;
}
add_action('admin_post_mycrms_alert_resend', function (): void {
    mycrms_check_nonce('mycrms_alert_resend');
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('wa_alerts') . ' WHERE id=%d', absint($_POST['id'] ?? 0)));
    if (!$row || (mycrms_level() !== 1 && (int) $row->user_id !== get_current_user_id()) || in_array($row->status, ['sending','skipped'], true)) { mycrms_back('whatsapp-alerts/log', 'That alert is not available.', true); }
    [$status, $why] = mycrms_alert_resend($row);
    mycrms_back('whatsapp-alerts/log', $status === 'sent' ? 'Sent.' : $why, $status !== 'sent');
});
function mycrms_alert_send_test(int $uid, string $line, string $body): array {
    global $wpdb;
    $ref = 'test_' . wp_generate_password(12, false);
    mycrms_alert_add($uid, 'test', $ref, 0, $line, $body);
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('wa_alerts') . " WHERE user_id=%d AND event='test' AND ref=%s", $uid, $ref));
    return $row ? mycrms_alert_resend($row) : ['failed', 'The test could not be saved.', ''];
}
add_action('admin_post_mycrms_alert_schedule', function (): void {
    mycrms_check_nonce('mycrms_alert_schedule');
    if (mycrms_level() !== 1) { wp_die('Only the Owner can change schedules.', '', 403); }
    $to = 'whatsapp-alerts/schedules'; $all = mycrms_alert_schedules(); $id = mycrms_request_key($_POST, 'id'); $op = mycrms_request_key($_POST, 'op'); $old = $all[$id] ?? null;
    if (!$old && ($id !== '' || $op !== 'save')) { mycrms_notice_redirect($to, 'That schedule was not found.', true); }
    if ($op === 'delete') {
        unset($all[$id]); update_option('mycrm_alert_schedules', array_values($all), false);
        mycrms_audit('alert_schedule_deleted', '', 0, $old['name']);
        mycrms_notice_redirect($to, 'Schedule deleted.');
    }
    if ($op === 'test') { // the Owner's own data, to the Owner's own number
        $uid = get_current_user_id();
        if (!mycrms_throttle('alert_test_' . $uid, 5, HOUR_IN_SECONDS)) { mycrms_notice_redirect($to, 'Too many tests. Try again in an hour.', true); }
        if (mycrms_alert_window_left($uid) <= 0) { mycrms_notice_redirect($to, 'The free window is closed. Send Hi first.', true); }
        $made = mycrms_alert_schedule_text($old['name'], $old['what'], current_time('Y-m-d'), mycrms_alert_prefs($uid)['lang']);
        if (!$made) { mycrms_notice_redirect($to, 'Nothing to send right now: these lists are empty.'); }
        [$status, $why] = mycrms_alert_send_test($uid, $made[0], $made[1]);
        mycrms_notice_redirect($to, $status === 'sent' ? 'Test sent. Check your WhatsApp.' : $why, $status !== 'sent');
    }
    if ($op !== 'save') { mycrms_notice_redirect($to, 'Unknown action.', true); }
    if (!$old && count($all) >= 20) { mycrms_notice_redirect($to, 'You can have up to 20 schedules.', true); }
    $c = mycrms_alert_clean_schedule(['id'=>$id !== '' ? $id : strtolower(wp_generate_password(8, false)),'name'=>mycrms_request_text($_POST, 'name'),'time'=>mycrms_request_text($_POST, 'time'),
        'what'=>$_POST['what'] ?? [],'days'=>$_POST['days'] ?? [],'who'=>$_POST['who'] ?? [],'on'=>!empty($_POST['on'])]);
    $miss = $c['name'] === '' ? 'Write a name.' : (!$c['what'] ? 'Choose what to send.' : (!$c['days'] ? 'Choose at least one day.' : (!$c['who'] ? 'Choose who gets it.' : '')));
    if ($miss !== '') { set_transient('mycrms_sched_' . get_current_user_id(), ['id'=>$id] + $c, 5 * MINUTE_IN_SECONDS); mycrms_notice_redirect($to, $miss . ' Nothing was saved.', true, ['edit'=>$id !== '' ? $id : 'new']); }
    $c['since'] = $old && $old['time'] === $c['time'] && $old['on'] === $c['on'] ? $old['since'] : mycrms_now();
    $all[$c['id']] = $c; update_option('mycrm_alert_schedules', array_values($all), false);
    mycrms_audit('alert_schedule_saved', '', 0, $c['name']);
    mycrms_notice_redirect($to, 'Schedule saved.');
});
add_action('admin_post_mycrms_alert_test', function (): void {
    mycrms_check_nonce('mycrms_alert_test');
    $uid = get_current_user_id(); $lang = mycrms_alert_prefs($uid)['lang'];
    if (!mycrms_throttle('alert_test_' . $uid, 5, HOUR_IN_SECONDS)) { mycrms_back('whatsapp-alerts', 'Too many tests. Try again in an hour.', true); }
    if (mycrms_alert_window_left($uid) <= 0) { mycrms_back('whatsapp-alerts', 'The free window is closed. Send Hi first.', true); }
    [$status, $why] = mycrms_alert_send_test($uid, 'Test alert', mycrms_alert_title('test', $lang) . "\n\n" . mycrms_alert_t('test_text', $lang));
    mycrms_back('whatsapp-alerts', $status === 'sent' ? 'Test sent. Check your WhatsApp.' : $why, $status !== 'sent');
});

/* ---------------- Guide ---------------- */
function mycrms_guide_alerts(): void {
    $list = static function (string $title, array $items, string $tag = 'ul'): void {
        echo '<h3>' . esc_html($title) . '</h3><' . $tag . '>';
        foreach ($items as $i) { echo '<li>' . wp_kses($i, ['b'=>[],'code'=>[]]) . '</li>'; }
        echo '</' . $tag . '>';
    };
    echo '<section class="card" id="alerts"><h2>WhatsApp Alerts</h2><p>New leads, visits and summaries on your own WhatsApp, free.</p>';
    echo '<h3>Quick start: Send Hi every day</h3>' . mycrms_alert_hi_steps();
    $list('1. Set up (Owner, one time)', ['Connect the number first: steps 1 and 2 of <b>WhatsApp Setup</b>.', 'In step 4, add each person’s number and turn <b>Alerts</b> on.', 'Press <b>Tell my team</b> to share the Hi link.'], 'ol');
    echo '<p>' . mycrms_wizard_link('Open WhatsApp Setup') . '</p>';
    $list('2. Different people, different times (Owner)', ['Open <b>Schedules</b>. Press <b>Add schedule</b>.', 'Choose what, time, days and people. Press <b>Save</b>.', 'Press <b>Test to me</b>.', 'On its days, a schedule replaces the automatic summary or overdue reminder. Empty lists are not sent.'], 'ol');
    $list('3. Choose alerts', ['For yourself: <b>My alerts</b>.', 'For one person: <b>People &gt; Events and times</b> (Owner).', 'For a role: <b>Team rules</b> (Owner).'], 'ol');
    $list('4. No alert?', ['Badge says <b>Closed</b>? Send Hi.', 'Send only the word <b>Hi</b>, from the number saved in the CRM.', 'New number? The Owner opens <b>People</b> and presses <b>Confirm number</b>.', 'Check that alerts are on, and your quiet hours.', 'No reply to Hi? The Owner opens <b>WhatsApp Setup</b> and checks <b>Message received</b>.', 'Timed alert late? Ask your hosting to open <code>' . esc_html(home_url('/wp-cron.php')) . '</code> every 5 minutes.'], 'ol');
    $list('Good to know', ['Hi opens 24 free hours. After that, alerts wait for your next Hi.', 'Send <b>STOP</b> to turn alerts off, <b>START</b> to turn them on.', 'Paid messages are never used. Alerts stop for the month after ' . mycrms_alert_limit() . ' messages, so customers still get replies.', 'The <b>Log</b> shows what was sent and why something waits.']);
    echo '</section>';
}
