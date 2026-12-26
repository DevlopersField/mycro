<?php
/**
 * Lead Sources: one webhook URL per provider, each with its own revocable key.
 *
 * POST /wp-json/mycrm/v1/intake/<source>?key=...
 *
 * Separate from /leads/capture, which keeps its own key and is not changed.
 * Only Google Ads and IndiaMART payloads follow published provider formats; every
 * other field name accepted here is a generic alias. Nothing connects to a provider
 * account: the user pastes the URL into the provider or an automation tool.
 */
if (!defined('ABSPATH')) { exit; }

/** source key => [label, lead source stamped, what the user must set up] */
function mycrms_intake_sources(): array {
    $relay = 'No direct connection. Ask your account manager whether they can POST enquiries to a URL. If not, use Zapier, Pabbly or Make (for example from the portal\'s lead emails) and POST to this URL.';
    return [
        '99acres'     => ['99acres', 'acres99', $relay],
        'magicbricks' => ['MagicBricks', 'magicbricks', $relay],
        'housing'     => ['Housing', 'housing', $relay],
        'meta'        => ['Meta lead forms (FB/Insta)', 'meta', 'Direct connection: open Integrations, then Facebook. Or use Zapier, Pabbly or Make with their Facebook Lead Ads trigger, then POST to this URL.'],
        'google_ads'  => ['Google Ads lead form', 'google_ads', 'In your Google Ads lead form asset, open the webhook delivery option. Paste this URL as the webhook URL and the key (the part after key=) as the key. Then send Google\'s test data.'],
        'indiamart'   => ['IndiaMART', 'indiamart', 'In Lead Manager, open Import/Export Leads, then Push API. Choose "Other", paste this URL and confirm the OTP. Needs a public HTTPS site and an IndiaMART seller account.'],
        'justdial'    => ['JustDial', 'justdial', $relay],
        'website'     => ['Your website form', 'website', 'Point your form plugin\'s webhook (or your developer\'s server code) at this URL. Keep the URL on the server: never put it in page HTML or browser JavaScript.'],
        'automation'  => ['Zapier / Pabbly / Make', 'other', 'Add a "Webhooks: POST" step (JSON or form data) with this URL. Send a "source" field (for example magicbricks) to stamp the real source.'],
    ];
}

/** CRM field => accepted names, compared without case, spaces or punctuation. */
function mycrms_intake_aliases(): array {
    return [
        'name'             => ['name','fullname','leadname','customername','clientname','contactname','sendername'],
        'first_name'       => ['firstname'],
        'last_name'        => ['lastname'],
        'phone'            => ['phone','phonenumber','mobile','mobilenumber','mobileno','contactnumber','contactno','whatsappnumber','sendermobile','senderphone','sendermobilealt'],
        'email'            => ['email','emailaddress','emailid','senderemail'],
        'city'             => ['city','sendercity'],
        'product_interest' => ['productinterest','propertyname','property','projectname','project','product','queryproductname'],
        'message'          => ['message','comments','comment','remarks','enquiry','query','requirement','querymessage','notes','note'],
        'budget'           => ['budget','budgetrange','yourbudget'],
        'bhk'              => ['bhk','bedrooms','configuration'],
        'preferred_location' => ['preferredlocation','preferredlocality','location','locality'],
        'company'          => ['company','companyname','sendercompany'],
        'campaign'         => ['campaign','campaignname','utmcampaign'],
        'source'           => ['source','leadsource','utmsource'],
        'external_id'      => ['leadid','leadgenid','externalid','uniquequeryid'],
        'whatsapp_opt_in'  => ['whatsappoptin'],
    ];
}
function mycrms_intake_norm(string $key): string { return preg_replace('/[^a-z0-9]/', '', strtolower($key)); }

/** Turns a payload into normalised name => scalar, including the known wrapper shapes. */
function mycrms_intake_flatten(array $payload, int $depth = 0): array {
    $flat = []; $nested = [];
    foreach ($payload as $key => $value) {
        $k = mycrms_intake_norm((string) $key);
        if (is_scalar($value)) {
            if ($k !== '' && !isset($flat[$k]) && trim((string) $value) !== '') { $flat[$k] = trim((string) $value); }
            continue;
        }
        if (!is_array($value) || $depth >= 3) { continue; }
        // Google "user_column_data", Meta Graph "field_data", and generic [{name|key|label, value}] lists.
        if (in_array($k, ['usercolumndata','fielddata','fields','answers'], true) && isset($value[0]) && is_array($value[0])) {
            $pairs = [];
            foreach ($value as $row) {
                if (!is_array($row)) { continue; }
                $n = $row['column_id'] ?? $row['name'] ?? $row['key'] ?? $row['label'] ?? '';
                $v = $row['string_value'] ?? $row['value'] ?? $row['values'][0] ?? '';
                if (is_scalar($n) && is_scalar($v)) { $pairs[(string) $n] = (string) $v; }
            }
            $nested[] = $pairs;
        } elseif (in_array($k, ['response','body','data','lead','fields','payload'], true)) { // "RESPONSE" is IndiaMART's wrapper
            $nested[] = $value;
        }
    }
    foreach ($nested as $child) { $flat += mycrms_intake_flatten($child, $depth + 1); }
    return $flat;
}

/** Pure mapping: payload => CRM fields (only those found). */
function mycrms_intake_map(array $payload): array {
    $flat = mycrms_intake_flatten($payload); $out = [];
    foreach (mycrms_intake_aliases() as $field => $names) {
        foreach ($names as $n) {
            if (isset($flat[$n])) { $out[$field] = mb_substr($flat[$n], 0, $field === 'message' ? 2000 : 190); break; }
        }
    }
    if (empty($out['name'])) {
        $full = trim(($out['first_name'] ?? '') . ' ' . ($out['last_name'] ?? ''));
        if ($full !== '') { $out['name'] = $full; }
    }
    unset($out['first_name'], $out['last_name']);
    if (empty($out['campaign']) && !empty($flat['campaignid'])) { $out['campaign'] = 'Campaign ' . $flat['campaignid']; }
    return $out;
}

/** Source key for a sent key or label ("99acres", "Google Ads"), else the fallback. */
function mycrms_source_key(string $raw, string $fallback): string {
    $want = mycrms_intake_norm($raw);
    if ($want === '') { return $fallback; }
    foreach (mycrms_sources() as $key => $label) {
        if ($want === mycrms_intake_norm($key) || $want === mycrms_intake_norm($label)) { return $key; }
    }
    return $fallback;
}

/** The accepted name each CRM field is read from, given the normalised names that are present. */
function mycrms_intake_used(array $names): array {
    $used = [];
    foreach (mycrms_intake_aliases() as $field => $aliases) {
        foreach ($aliases as $n) {
            if (in_array($n, $names, true)) { $used[$field] = $n; break; }
        }
    }
    return $used;
}

/** Mapped fields => requirement columns of the lead. A BHK value the form cannot hold is returned as a note. */
function mycrms_intake_details(array $f): array {
    $raw = sanitize_text_field($f['bhk'] ?? ''); $bhk = '';
    if (preg_match('/^([1-9])\s*\+?\s*(bhk|bed\w*)?\s*\+?$/i', $raw, $m)) { $bhk = (int) $m[1] >= 5 ? '5+' : $m[1]; }
    $columns = ['budget'=>mb_substr(sanitize_text_field($f['budget'] ?? ''), 0, 80),'bhk'=>$bhk,
        'preferred_location'=>mb_substr(sanitize_text_field($f['preferred_location'] ?? ''), 0, 190),
        'company'=>mb_substr(sanitize_text_field($f['company'] ?? ''), 0, 190)];
    return [$columns, $raw !== '' && $bhk === '' ? 'BHK: ' . $raw : ''];
}

/** Custom form answers no CRM field takes, as "name: value" lines. Keys, tokens and provider ids are left out. */
function mycrms_intake_extras(array $payload): string {
    $flat = mycrms_intake_flatten($payload);
    $skip = array_merge(array_values(mycrms_intake_used(array_map('strval', array_keys($flat)))),
        ['campaignid','adgroupid','creativeid','formid','adid','adsetid','pageid','gclid','gclurl','apiversion','istest','code','status','assignedto','action']);
    $lines = [];
    foreach ($flat as $name => $value) {
        $name = (string) $name;
        if (in_array($name, $skip, true) || preg_match('/key$|keyid$|apikey|token(?!amount)|secret|password|passwd|nonce|^otp|otp$|signature|captcha/', $name)) { continue; }
        $lines[] = $name . ': ' . mb_substr(sanitize_text_field($value), 0, 200);
        if (count($lines) >= 20) { break; }
    }
    return mb_substr(implode("\n", $lines), 0, 1500);
}

/* ---------------- Config, keys, log ---------------- */

function mycrms_intake_config(): array {
    $c = get_option('mycrm_intake', []);
    return is_array($c) ? $c : [];
}
function mycrms_intake_key_valid(string $source, string $given): bool {
    $hash = (string) (mycrms_intake_config()['keys'][$source]['hash'] ?? '');
    return $hash !== '' && $given !== '' && hash_equals($hash, hash('sha256', $given));
}
/** Field names and reasons only: never keys, never submitted values. */
function mycrms_intake_record(string $source, string $result, string $detail, bool $received = true): void {
    $entry = ['at'=>mycrms_now(),'source'=>$source,'result'=>$result,'detail'=>mb_substr(sanitize_text_field($detail), 0, 300)];
    $log = (array) get_option('mycrm_intake_log', []);
    array_unshift($log, $entry);
    update_option('mycrm_intake_log', array_slice($log, 0, 50), false);
    // The last error has its own slot, so later successes do not hide it. Send test errors are not stored there.
    if ($result === 'refused' || ($received && in_array($result, ['invalid','error'], true))) {
        $errors = (array) get_option('mycrm_intake_error', []);
        $errors[$source] = $entry;
        update_option('mycrm_intake_error', $errors, false);
    }
    if (!$received) { return; }
    $last = (array) get_option('mycrm_intake_last', []);
    $last[$source] = $entry;
    update_option('mycrm_intake_last', $last, false);
}
/** Round-robin members: the Owner's picks, else every active Sales Executive and Team Leader. */
function mycrms_intake_pool(): array {
    $cfg = mycrms_intake_config();
    if (isset($cfg['assign']) && !$cfg['assign']) { return []; }
    $pool = !empty($cfg['pool']) ? mycrms_assign_pool(['user_ids'=>$cfg['pool']]) : mycrms_assign_pool([]);
    return array_values(array_filter($pool, static fn($uid) => mycrms_user_level((int) $uid) >= 1 && mycrms_user_level((int) $uid) <= 4
        && get_user_meta($uid, 'mycrm_active', true) !== '0' && !mycrms_module_denied('leads', (int) $uid)));
}

/* ---------------- Assignment ---------------- */

function mycrms_intake_assign_on(): bool {
    $cfg = mycrms_intake_config();
    return !isset($cfg['assign']) || (bool) $cfg['assign'];
}
function mycrms_intake_can_take(int $uid): bool {
    $level = $uid > 0 ? mycrms_user_level($uid) : 0;
    return $level >= 1 && $level <= 4 && get_user_meta($uid, 'mycrm_active', true) !== '0' && !mycrms_module_denied('leads', $uid);
}
/** The active Owner who gets leads nobody else can take. Always the same one: CRM Owner role first, then the oldest account. */
function mycrms_intake_owner(): int {
    $best = []; // [rank, user id]
    foreach (get_users(['role__in'=>['crm_owner','administrator']]) as $u) {
        $uid = (int) $u->ID;
        if (mycrms_user_level($uid) !== 1 || get_user_meta($uid, 'mycrm_active', true) === '0') { continue; }
        $rank = [in_array('crm_owner', (array) (get_userdata($uid)->roles ?? []), true) ? 0 : 1, $uid];
        if (!$best || $rank < $best) { $best = $rank; }
    }
    return $best ? $best[1] : 0;
}
/** Open leads from Lead Sources, forms and Meta that nobody owns. Company-wide: show it to Owner and Manager only. */
function mycrms_intake_unassigned_count(): int {
    global $wpdb;
    return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . mycrms_table('leads') . ' l WHERE l.assigned_to=0 AND l.archived=0 AND l.stage NOT IN ('
        . mycrms_sql_stages(mycrms_closed_stages()) . ') AND EXISTS (SELECT 1 FROM ' . mycrms_table('activities')
        . " a WHERE a.lead_id=l.id AND a.type='create' AND a.title LIKE %s)", $wpdb->esc_like('Lead captured via ') . '%'));
}
/** Problems with getting new leads to a person, as plain sentences. */
function mycrms_intake_warnings(): array {
    $out = [];
    if (!mycrms_intake_assign_on()) {
        $out[] = 'Automatic assignment is off. New leads from your sources stay unassigned.';
    } elseif (!mycrms_intake_pool()) {
        $owner = mycrms_intake_owner();
        $out[] = 'Nobody can take new leads by turn. ' . ($owner ? 'They go to the Owner (' . mycrms_user_name($owner) . ').' : 'No active Owner was found, so they stay unassigned.')
            . ' Add an active Sales Executive or Team Leader, or tick who takes turns.';
    }
    $count = mycrms_intake_unassigned_count();
    if ($count) { $out[] = mycrms_plural($count, 'open lead') . ' from your sources ' . ($count === 1 ? 'has' : 'have') . ' no owner.'; }
    return $out;
}
/** Dashboard card: unassigned intake leads. Prints nothing when there are none. */
function mycrms_intake_dashboard_alert(): void {
    if (!mycrms_is_manager() || mycrms_access_scope() !== null) { return; }
    $count = mycrms_intake_unassigned_count();
    if (!$count) { return; }
    echo '<section class="card"><h2>Unassigned new leads <span class="badge">' . (int) $count . '</span></h2><p class="muted">These came from your lead sources and have no owner. Open Leads and assign them.</p>'
        . '<a class="btn" href="' . esc_url(mycrms_url('leads')) . '">Open Leads</a></section>';
}

/* ---------------- QA test leads ---------------- */

/** An obviously fake number: no real Indian mobile starts with zeros. */
function mycrms_intake_qa_phone(): string { return '+91 00000 ' . str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT); }
function mycrms_intake_qa_fake(string $phone): bool { return str_starts_with(mycrms_phone_key($phone), '00000'); }
/** lead id => source key of the test leads made here. */
function mycrms_intake_qa_list(): array { return (array) get_option('mycrm_intake_qa', []); }
/** All three marks must match, so a real lead can never be deleted as a test lead. */
function mycrms_intake_is_qa($lead): bool {
    return $lead && isset(mycrms_intake_qa_list()[(int) $lead->id])
        && str_starts_with((string) $lead->name, 'QA TEST LEAD') && mycrms_intake_qa_fake((string) $lead->phone);
}

/* ---------------- Intake ---------------- */

/** [number, other number] from a phone answer such as "98765 43210 / 91234 56780". ['', ''] when none is usable. */
function mycrms_intake_phones(string $raw): array {
    $len = static fn(string $p): int => strlen(preg_replace('/\D+/', '', $p));
    $ok = static fn(string $p): bool => $len($p) >= 7 && $len($p) <= 15;
    $raw = trim($raw);
    $good = array_values(array_filter(array_map('trim', (array) preg_split('~[/,;|&\n]|\bor\b~i', $raw)), $ok));
    // Two full mobile numbers typed with only a space between them.
    if (count($good) < 2 && $len($raw) >= 20 && preg_match_all('/(?:\+?91[\s-]?)?[6-9]\d{4}[\s-]?\d{5}/', $raw, $m) && count($m[0]) >= 2) { $good = $m[0]; }
    $alt = '';
    foreach (array_slice($good, 1) as $p) {
        if (mycrms_phone_key($p) !== mycrms_phone_key($good[0])) { $alt = $p; break; }
    }
    // A separator inside one number ("98765,43210") leaves no second number, so the whole answer is kept.
    $first = $alt === '' && $ok($raw) ? $raw : ($good[0] ?? '');
    return [mb_substr($first, 0, 32), mb_substr($alt, 0, 32)];
}

/** An enquiry with no usable number makes no lead, so the Owner gets what was sent. Once a day per sender. */
function mycrms_intake_alert_no_phone(string $via, array $sent): void {
    $sent = array_filter(array_map(static fn($v) => mb_substr(sanitize_text_field((string) $v), 0, 120), $sent), 'strlen');
    if (!$sent) { return; }
    $seen = 'mycrms_in_nophone_' . md5($via . '|' . wp_json_encode($sent));
    if (get_transient($seen)) { return; }
    set_transient($seen, 1, DAY_IN_SECONDS);
    $lines = [];
    foreach ($sent as $label => $value) { $lines[] = $label . ': ' . $value; }
    mycrms_notify_user(mycrms_intake_owner(), 'Enquiry without a usable phone number', 'No lead was created. Source: ' . $via . '. ' . implode(' · ', $lines));
}

/**
 * Keeps what a repeat enquiry says about the person: blank fields are filled, nothing typed by staff is replaced.
 * Returns the text for the timeline note.
 */
function mycrms_intake_repeat_details($dup, array $sent): string {
    global $wpdb;
    $labels = ['name'=>'Name','alt_phone'=>'Other number','email'=>'Email','city'=>'City','company'=>'Company','product_interest'=>'Project'];
    $note = ''; $fill = [];
    foreach ($labels as $col => $label) {
        $value = trim((string) ($sent[$col] ?? ''));
        $have = trim((string) ($dup->$col ?? ''));
        if ($value === '' || strcasecmp($value, $have) === 0) { continue; }
        $note .= ' · ' . $label . ': ' . $value;
        if ($col === 'name') { if (str_starts_with($have, 'Enquiry from ')) { $fill[$col] = $value; } }
        elseif ($col === 'alt_phone') {
            if ($have === '' && get_option('mycrms_phone_cols')) { $fill += ['alt_phone'=>$value,'alt_key'=>mycrms_phone_key($value)]; }
        } elseif ($have === '') { $fill[$col] = $value; }
    }
    if ($fill) { $wpdb->update(mycrms_table('leads'), $fill, ['id'=>(int) $dup->id]); }
    return $note;
}

/** Tells the lead's owner about a repeat enquiry, or the CRM Owner when nobody active holds it. */
function mycrms_intake_alert_repeat($dup, string $via): void {
    $uid = (int) $dup->assigned_to;
    if ($uid > 0 && mycrms_user_level($uid) >= 1 && get_user_meta($uid, 'mycrm_active', true) !== '0') {
        mycrms_notify_user($uid, 'Lead enquired again', $dup->name . ' sent a new enquiry via ' . $via . '.', (int) $dup->id);
        return;
    }
    mycrms_notify_user(mycrms_intake_owner(), 'Lead enquired again, nobody is handling it',
        $dup->name . ' sent a new enquiry via ' . $via . ($uid > 0 ? '. ' . mycrms_user_name($uid) . ' is not active.' : '. The lead has no owner.') . ' Assign it to someone.', (int) $dup->id);
}

/**
 * Returns [result, detail, lead_id]. result: created | duplicate | repeat_delivery | test | invalid | error.
 * A dry run reads only: no lead, no notification, no round-robin turn.
 * $opts, all optional, set by CRM code and never by the sender:
 *   stage (stage key to start in; wins over pipeline_id), pipeline_id (start at its entry stage),
 *   source_stamp (lead source key), campaign, via (label for the timeline), assign (user id; 0 = by turn, -1 = nobody),
 *   qa (marked test lead: fake number, no alerts to others, no automations or WhatsApp),
 *   history (local date and time: a past lead. It keeps that date and starts no alerts, automations or WhatsApp).
 */
function mycrms_intake_process(string $source, array $payload, bool $dry = false, array $opts = []): array {
    // Intake is the system acting: timeline and audit must not name whoever happens to be logged in.
    $me = get_current_user_id();
    if ($me) { wp_set_current_user(0); }
    try { return mycrms_intake_run($source, $payload, $dry, $opts); }
    finally { if ($me) { wp_set_current_user($me); } }
}
function mycrms_intake_run(string $source, array $payload, bool $dry, array $opts): array {
    global $wpdb;
    // Google Sheets has no webhook URL, so it is not in the Lead Sources list.
    $spec = mycrms_intake_sources()[$source] ?? ($source === 'google_sheets' ? ['Google Sheet', 'google_sheets', ''] : null);
    if (!$spec) { return ['error', 'Unknown lead source.', 0]; }
    $history = (string) ($opts['history'] ?? '');
    $qa = !empty($opts['qa']);
    $f = mycrms_intake_map($payload);
    if ($qa) {
        $f['name'] = 'QA TEST LEAD - do not call';
        if (!mycrms_intake_qa_fake((string) ($f['phone'] ?? ''))) { $f['phone'] = mycrms_intake_qa_phone(); }
        unset($f['email'], $f['external_id']);
    }
    [$phone, $alt_phone] = mycrms_intake_phones(sanitize_text_field($f['phone'] ?? ''));
    $external = sanitize_text_field($f['external_id'] ?? '');
    if ($phone === '') {
        if (!$dry && !$qa && $history === '') {
            mycrms_intake_alert_no_phone((string) (($opts['via'] ?? '') ?: $spec[0]), ['Name'=>$f['name'] ?? '','Phone sent'=>$f['phone'] ?? '','Email'=>$f['email'] ?? '','Project'=>$f['product_interest'] ?? '','Message'=>$f['message'] ?? '']);
        }
        $names = implode(', ', array_slice(array_map('strval', array_keys(mycrms_intake_flatten($payload))), 0, 30));
        return ['invalid', 'No valid phone number.' . ($external !== '' ? ' Provider lead id: ' . $external . '.' : '') . ' Fields received: ' . ($names ?: 'none'), 0];
    }
    // Google marks its "send test data" requests; a missing flag means a real lead.
    if ($source === 'google_ads' && filter_var($payload['is_test'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
        return ['test', 'Google test lead received and mapped. No lead created.', 0];
    }
    $seen = $external !== '' ? 'mycrms_in_' . md5($source . '|' . $external) : '';
    if ($seen && !$dry && get_transient($seen)) { return ['repeat_delivery', 'Same provider lead id already received. Ignored.', 0]; }

    $stamp = $spec[1];
    if ($source === 'automation' && !empty($f['source'])) {
        $stamp = mycrms_source_key($f['source'], $stamp);
    }
    $given = (string) ($opts['source_stamp'] ?? '');
    if (isset(mycrms_sources()[$given])) { $stamp = $given; }
    $via = mb_substr(sanitize_text_field((string) ($opts['via'] ?? '')), 0, 120);
    $captured = $via !== '' ? $via : $spec[0] . ' webhook';
    $via = $via !== '' ? $via : (mycrms_sources()[$stamp] ?? $spec[0]);
    $name = mb_substr(sanitize_text_field($f['name'] ?? ''), 0, 190) ?: 'Enquiry from ' . $spec[0];
    $message = sanitize_textarea_field($f['message'] ?? '');
    $campaign = (string) ($opts['campaign'] ?? '') !== '' ? (string) $opts['campaign'] : ($f['campaign'] ?? (mycrms_intake_config()['keys'][$source]['campaign'] ?? ''));
    $campaign = mb_substr(sanitize_text_field($campaign), 0, 190);
    [$columns, $bhk_note] = mycrms_intake_details($f);
    $notes = implode("\n", array_filter([$message, $bhk_note, mycrms_intake_extras($payload)]));

    // Two deliveries of one number at the same moment must not both insert.
    $lock = 'mycrm_in_' . md5(mycrms_phone_key($phone));
    if (!$dry) { $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock)); }
    try {
        $dup = mycrms_find_duplicate($phone);
        $want = (int) ($opts['assign'] ?? 0);
        $nobody = $want < 0;
        $want = mycrms_intake_can_take($want) ? $want : 0;
        $start = (string) ($opts['stage'] ?? '');
        $start = isset(mycrms_stages()[$start]) ? $start : '';
        $pipeline = (string) ($opts['pipeline_id'] ?? '');
        if ($dry) {
            $pool = mycrms_intake_pool();
            return ['test', 'Mapped: ' . implode(', ', array_keys($f)) . '. Source: ' . $via . ($campaign !== '' ? ', campaign: ' . $campaign : '') . '. '
                . ($dup ? 'This phone already exists, so it would be logged as a repeat enquiry.'
                    : 'Would create a lead' . ($nobody ? ' left unassigned.' : ($want ? ' for ' . mycrms_user_name($want) . '.'
                        : (!mycrms_intake_assign_on() ? ' left unassigned.' : ($pool ? ' and assign it by turn among ' . count($pool) . ' member(s).'
                        : (mycrms_intake_owner() ? ' for the Owner, because nobody can take turns.' : ' left unassigned.')))))) . ' Nothing was saved.', 0];
        }
        if ($qa && $dup && !mycrms_intake_is_qa($dup)) { return ['error', 'The test number matches a real lead. Nothing was saved.', 0]; }
        if ($dup && $history !== '') { return ['duplicate', 'Already in the CRM as lead #' . (int) $dup->id . '.', (int) $dup->id]; }
        if ($dup) {
            // A repeat enquiry is a buying signal: keep the owner, but record it and tell them.
            $details = $qa ? '' : mycrms_intake_repeat_details($dup, ['name'=>str_starts_with($name, 'Enquiry from ') ? '' : $name,'alt_phone'=>$alt_phone,
                'email'=>sanitize_email($f['email'] ?? ''),'city'=>mb_substr(sanitize_text_field($f['city'] ?? ''), 0, 120),'company'=>$columns['company'],
                'product_interest'=>mb_substr(sanitize_text_field($f['product_interest'] ?? ''), 0, 190)]);
            mycrms_log_activity((int) $dup->id, 'note', 'New enquiry from existing lead', 'Source: ' . $via . ($campaign !== '' ? ' · ' . $campaign : '') . ($notes !== '' ? ' — ' . $notes : '') . ($columns['budget'] !== '' ? ' · Budget: ' . $columns['budget'] : '') . ($columns['bhk'] !== '' ? ' · BHK: ' . $columns['bhk'] : '')
                . ($columns['preferred_location'] !== '' ? ' · Location: ' . $columns['preferred_location'] : '') . $details);
            if (mycrms_intake_is_qa($dup)) { return ['duplicate', 'Repeat enquiry logged on test lead #' . (int) $dup->id . '.', (int) $dup->id]; } // no alerts, no automations
            mycrms_intake_alert_repeat($dup, $via);
            if ($seen) { set_transient($seen, 1, 7 * DAY_IN_SECONDS); }
            do_action('mycrms_event', 'webhook_received', (int) $dup->id, ['event_key'=>'webhook_' . $dup->id . '_' . microtime(true)]);
            return ['duplicate', 'Repeat enquiry logged on lead #' . (int) $dup->id . '.', (int) $dup->id];
        }
        $assigned = $want; $fallback = false;
        if (!$assigned && !$nobody && mycrms_intake_assign_on()) {
            $pool = mycrms_intake_pool();
            // Test leads take their own turn counter, so they never move the real one.
            $assigned = $pool ? mycrms_round_robin($pool, $qa ? 'intake_qa' : 'intake') : 0;
            if (!$assigned) { $assigned = mycrms_intake_owner(); $fallback = $assigned > 0; }
        }
        $stage = $start !== '' ? $start : mycrms_entry_stage($pipeline, $assigned > 0);
        $opt = isset($f['whatsapp_opt_in']) ? filter_var($f['whatsapp_opt_in'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) : null;
        if ($qa) { $opt = false; } // opted out: the CRM will not WhatsApp a test lead
        $ok = $wpdb->insert(mycrms_table('leads'), ['name'=>$name,'phone'=>$phone,'whatsapp'=>$phone,
            'email'=>sanitize_email($f['email'] ?? ''),'city'=>mb_substr(sanitize_text_field($f['city'] ?? ''), 0, 120),
            'source'=>$stamp,'campaign'=>$campaign,
            'product_interest'=>mb_substr(sanitize_text_field($f['product_interest'] ?? ''), 0, 190),'notes'=>$notes] + $columns + [
            'whatsapp_opt_in'=>$opt ? 1 : 0,'whatsapp_consent_status'=>$opt === null ? 'unknown' : ($opt ? 'opted_in' : 'opted_out'),
            'whatsapp_consent_source'=>$opt === null ? '' : 'lead_webhook','whatsapp_consent_at'=>$opt === null ? null : mycrms_now(),
            'stage'=>$stage,'booked_at'=>mycrms_is_won_stage($stage) ? mycrms_now() : null,'assigned_to'=>$assigned,'team_id'=>$assigned ? mycrms_team_id($assigned) : 0,
            'created_at'=>$history !== '' ? $history : mycrms_now(),'updated_at'=>mycrms_now(),'last_activity_at'=>mycrms_now()] + mycrms_phone_keys($phone, $phone)
            + ($alt_phone !== '' && get_option('mycrms_phone_cols') ? ['alt_phone'=>$alt_phone,'alt_key'=>mycrms_phone_key($alt_phone)] : []));
        $id = $ok ? (int) $wpdb->insert_id : 0;
        if (!$id) { return ['error', 'The lead could not be saved (database error).', 0]; }
        if ($seen) { set_transient($seen, 1, 7 * DAY_IN_SECONDS); }
    } finally {
        if (!$dry) { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); }
    }
    mycrms_log_activity($id, 'create', 'Lead captured via ' . $captured, 'Source: ' . (mycrms_sources()[$stamp] ?? $spec[0]) . ($assigned ? ' · Assigned to ' . mycrms_user_name($assigned) : ''));
    if ($qa) {
        // No events and no alerts: nothing may act on a test lead.
        update_option('mycrm_intake_qa', [$id=>$source] + mycrms_intake_qa_list(), false);
        mycrms_add_tag($id, 'qa_test', false);
        // Marks it as already escalated, so managers are not alerted that nobody called it.
        $wpdb->insert(mycrms_table('activities'), ['lead_id'=>$id,'user_id'=>0,'type'=>'sla_escalation',
            'title'=>'QA test lead: no alerts','description'=>'','created_at'=>mycrms_now()]);
        mycrms_audit('intake_qa_created', 'lead', $id, 'Source: ' . $source);
    } elseif ($history !== '') {
        // Same mark as a test lead: managers are not alerted that nobody called an old lead.
        $wpdb->insert(mycrms_table('activities'), ['lead_id'=>$id,'user_id'=>0,'type'=>'sla_escalation',
            'title'=>'Past lead imported: no alerts','description'=>'','created_at'=>mycrms_now()]);
    } else {
        mycrms_audit('lead_webhook_created', 'lead', $id, 'Source: ' . $stamp);
        do_action('mycrms_event', 'lead_created', $id, ['event_key'=>'lead_created_' . $id]);
        if ($assigned > 0) { do_action('mycrms_event', 'lead_assigned', $id, ['event_key'=>'lead_assigned_' . $id . '_' . $assigned]); }
        if ($fallback) {
            mycrms_notify_user($assigned, 'Lead given to you: nobody else can take it', $name . ' came in via ' . $via . '. No one is available to take turns. Check Lead Sources.', $id);
        } elseif ($assigned > 0) {
            mycrms_notify_assigned($assigned, $id);
        } else {
            mycrms_notify_user(mycrms_intake_owner(), 'New lead has no owner', $name . ' came in via ' . $via . '. Open it and assign someone.', $id);
        }
        do_action('mycrms_event', 'webhook_received', $id, ['event_key'=>'webhook_' . $id . '_' . microtime(true)]);
    }
    return ['created','Lead #' . $id . ' created' . ($assigned ? ' and assigned to ' . mycrms_user_name($assigned) : ', unassigned') . '.', $id];
}

/** Key from ?key=, the X-CRM-Key header, or Google's google_key body field. */
function mycrms_intake_request_allowed(WP_REST_Request $req): bool {
    $source = (string) ($req->get_url_params()['source'] ?? '');
    if (!isset(mycrms_intake_sources()[$source])) { return false; }
    $given = [$req->get_query_params()['key'] ?? '', $req->get_header('X-CRM-Key')];
    if ($source === 'google_ads') { $given[] = $req->get_json_params()['google_key'] ?? ''; }
    foreach ($given as $key) {
        if (is_string($key) && mycrms_intake_key_valid($source, $key)) { return true; }
    }
    if (!get_transient('mycrms_in_bad_' . $source)) { // one entry per 10 minutes, so strangers cannot flood the log
        set_transient('mycrms_in_bad_' . $source, 1, 10 * MINUTE_IN_SECONDS);
        mycrms_intake_record($source, 'refused', 'Missing, wrong or revoked key.', false);
    }
    return false;
}

function mycrms_intake_rest(WP_REST_Request $req): WP_REST_Response {
    $source = (string) $req->get_url_params()['source'];
    // The minute is part of the key: set_transient() renews the timeout on each request, so one key would never reset under steady traffic.
    $rate_key = 'mycrms_in_rate_' . substr(hash_hmac('sha256', mycrms_client_ip(), wp_salt()), 0, 24) . '_' . intdiv(time(), MINUTE_IN_SECONDS);
    $count = (int) get_transient($rate_key);
    if ($count >= 120) { return new WP_REST_Response(['status'=>'error','message'=>'Rate limit exceeded.'], 429); }
    set_transient($rate_key, $count + 1, MINUTE_IN_SECONDS);
    $payload = $req->get_json_params() ?: $req->get_body_params();
    $payload = is_array($payload) ? $payload : [];
    if ($source === 'website') { // the Owner's own form: its fields can be sent to chosen CRM fields
        mycrms_website_remember_fields($payload);
        $payload = mycrms_website_apply_map($payload, (array) (mycrms_intake_config()['website_map'] ?? []));
    }
    [$result, $detail, $id] = mycrms_intake_process($source, $payload);
    mycrms_intake_record($source, $result, $detail);
    // IndiaMART retries any non-200 and switches the push off after long failure, so a bad record is logged, not refused.
    $code = ['created'=>201,'invalid'=>422,'error'=>500][$result] ?? 200;
    if ($source === 'indiamart' && $result !== 'error') { $code = 200; }
    if ($source === 'google_ads') { // Google expects 200 with {} or an error "message"
        return $code < 300 ? new WP_REST_Response((object) [], 200) : new WP_REST_Response(['message'=>$detail], $code);
    }
    $body = ['status'=>$result];
    if ($id) { $body['lead_id'] = $id; } elseif ($result !== 'created') { $body['message'] = $detail; }
    return new WP_REST_Response($body, $code);
}

add_action('rest_api_init', function (): void {
    register_rest_route('mycrm/v1', '/intake/(?P<source>[a-z0-9_]+)', [
        'methods'=>'POST','permission_callback'=>'mycrms_intake_request_allowed','callback'=>'mycrms_intake_rest',
    ]);
});

/* ---------------- Owner actions ---------------- */

function mycrms_intake_guard(string $action): void {
    mycrms_check_nonce($action);
    if (mycrms_level() !== 1) { wp_die('Lead Sources is for the Owner only.', '', 403); }
}
function mycrms_intake_posted_source(): string {
    $source = mycrms_request_key($_POST, 'source');
    if (!isset(mycrms_intake_sources()[$source])) { mycrms_notice_redirect('lead-sources', 'Unknown lead source.', true); }
    return $source;
}

add_action('admin_post_mycrms_intake_key', function (): void {
    mycrms_intake_guard('mycrms_intake_key');
    $source = mycrms_intake_posted_source();
    $label = mycrms_intake_sources()[$source][0];
    $cfg = mycrms_intake_config();
    if (mycrms_request_key($_POST, 'op') === 'revoke') {
        unset($cfg['keys'][$source]['hash'], $cfg['keys'][$source]['last4']);
        update_option('mycrm_intake', $cfg, false);
        mycrms_audit('intake_key_revoked', 'settings', 0, $source);
        mycrms_notice_redirect('lead-sources', $label . ' key revoked. Its URL no longer accepts leads.', false, ['tab'=>$source]);
    }
    $key = wp_generate_password(32, false);
    $old = (array) ($cfg['keys'][$source] ?? []);
    $cfg['keys'][$source] = ['hash'=>hash('sha256', $key),'last4'=>substr($key, -4),'made'=>mycrms_now(),'rotated'=>!empty($old['hash'])] + $old;
    update_option('mycrm_intake', $cfg, false);
    set_transient('mycrms_in_show_' . get_current_user_id(), [$source, $key], 5 * MINUTE_IN_SECONDS);
    mycrms_audit('intake_key_created', 'settings', 0, $source);
    mycrms_notice_redirect('lead-sources', $label . ' URL created. Copy it now: it is shown once.', false, ['tab'=>$source]);
});

add_action('admin_post_mycrms_intake_save', function (): void {
    mycrms_intake_guard('mycrms_intake_save');
    $cfg = mycrms_intake_config();
    $cfg['assign'] = !empty($_POST['assign']);
    $cfg['pool'] = array_values(array_filter(array_map('intval', (array) ($_POST['pool'] ?? []))));
    foreach (array_keys(mycrms_intake_sources()) as $source) {
        $campaign = $_POST['campaign'][$source] ?? '';
        $cfg['keys'][$source]['campaign'] = is_string($campaign) ? mb_substr(sanitize_text_field(wp_unslash($campaign)), 0, 190) : '';
    }
    update_option('mycrm_intake', $cfg, false);
    mycrms_notice_redirect('lead-sources', 'Lead source settings saved.');
});

add_action('admin_post_mycrms_intake_test', function (): void {
    mycrms_intake_guard('mycrms_intake_test');
    $source = mycrms_intake_posted_source();
    $raw = trim((string) wp_unslash($_POST['sample'] ?? ''));
    $payload = $raw === '' ? ['name'=>'Test Enquiry','phone'=>'+91 90000 00000','message'=>'Sample'] : json_decode(substr($raw, 0, 20000), true);
    if (!is_array($payload)) { mycrms_notice_redirect('lead-sources', 'The sample is not valid JSON.', true); }
    [$result, $detail] = mycrms_intake_process($source, $payload, true);
    mycrms_intake_record($source, $result === 'test' ? 'send-test' : $result, $detail, false);
    mycrms_notice_redirect('lead-sources', 'Test: ' . $detail, $result !== 'test', ['tab'=>$source]);
});

/**
 * One real run through intake: key, new lead, repeat delivery, assignment, timeline. Returns [passed, report].
 * The URL or key is optional: only its hash is stored, so it can be checked only if pasted.
 */
function mycrms_intake_qa_run(string $source, string $given): array {
    global $wpdb;
    $has_key = !empty(mycrms_intake_config()['keys'][$source]['hash']);
    if ($given !== '') {
        if (preg_match('/[?&]key=([A-Za-z0-9]+)/', $given, $m)) { $given = $m[1]; }
        if (!mycrms_intake_key_valid($source, $given)) { return [false, 'Key: the pasted URL or key is wrong or revoked. No test lead was made.']; }
        $key = 'Key: correct.';
    } else {
        $key = $has_key ? 'Key: one is active (paste the URL to check it).' : 'Key: none yet, so outside senders are refused.';
    }
    $payload = ['phone'=>mycrms_intake_qa_phone(),'message'=>'QA test lead. Safe to delete.'];
    $opts = ['qa'=>true,'campaign'=>'QA test'];
    [$result, $detail, $id] = mycrms_intake_process($source, $payload, false, $opts);
    if ($result !== 'created') { return [false, $key . ' Save: failed. ' . $detail]; }
    [$again, , $again_id] = mycrms_intake_process($source, $payload, false, $opts);
    $repeat = $again === 'duplicate' && $again_id === $id;
    $logged = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . mycrms_table('activities') . " WHERE lead_id=%d AND type IN ('create','note')", $id));
    $lead = mycrms_get_lead($id);
    $owner = $lead ? (int) $lead->assigned_to : 0;
    $assigned = $owner > 0 || !mycrms_intake_assign_on();
    return [$repeat && $assigned && $logged >= 2 && $lead, $key . ' Save: lead #' . $id . ' created. Repeat number: ' . ($repeat ? 'caught, no second lead.' : 'NOT caught.')
        . ' Assignment: ' . ($owner ? mycrms_user_name($owner) . ' (no alert sent).' : 'unassigned' . (mycrms_intake_assign_on() ? '. No one can take it.' : ' (assignment is off).'))
        . ' Timeline: ' . $logged . ' entries. Delete the test lead when done.'];
}

add_action('admin_post_mycrms_intake_qa', function (): void {
    mycrms_intake_guard('mycrms_intake_qa');
    if (mycrms_request_key($_POST, 'op') === 'delete') {
        $id = (int) ($_POST['lead_id'] ?? 0);
        $lead = $id > 0 ? mycrms_get_lead($id) : null;
        if (!mycrms_intake_is_qa($lead)) { mycrms_notice_redirect('lead-sources', 'That is not a QA test lead, so it was not deleted.', true); }
        mycrms_delete_lead_record($lead, true); // a test lead does not belong in the Bin
        $list = mycrms_intake_qa_list();
        unset($list[$id]);
        update_option('mycrm_intake_qa', $list, false);
        mycrms_notice_redirect('lead-sources', 'Test lead deleted.');
    }
    $source = mycrms_intake_posted_source();
    [$ok, $report] = mycrms_intake_qa_run($source, trim(mycrms_request_text($_POST, 'check')));
    mycrms_intake_record($source, $ok ? 'qa-pass' : 'qa-fail', $report, false);
    mycrms_notice_redirect('lead-sources', 'QA test: ' . $report, !$ok);
});

/* ---------------- Screen ---------------- */

function mycrms_intake_form_open(string $action, string $class = '', string $attrs = ''): void {
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="' . esc_attr($class) . '"' . $attrs . '>'
        . '<input type="hidden" name="action" value="' . esc_attr($action) . '">';
    wp_nonce_field($action);
}

/* ---------------- Screen: which source, which campaign ---------------- */

/** Period, campaign and form filters from the address. */
function mycrms_ls_filters(): array {
    $days = (int) ($_GET['days'] ?? 0);
    return ['days'=>in_array($days, [1,7,30,90], true) ? $days : 0,
        'campaign'=>mycrms_request_text($_GET, 'campaign'), 'via'=>mycrms_request_text($_GET, 'via')];
}
/** [SQL condition on leads alias l, arguments] for one source tab ('' = all) and the filters. */
function mycrms_ls_where(string $stamp, array $f): array {
    $conds = ['l.archived=0']; $args = [];
    if ($stamp !== '') { $conds[] = 'l.source=%s'; $args[] = $stamp; }
    if ($f['days']) { $conds[] = 'l.created_at>=%s'; $args[] = wp_date('Y-m-d 00:00:00', time() - ($f['days'] - 1) * DAY_IN_SECONDS); }
    if ($f['campaign'] !== '') { $conds[] = 'l.campaign=%s'; $args[] = $f['campaign'] === '-' ? '' : $f['campaign']; }
    if ($f['via'] !== '') {
        $conds[] = 'EXISTS (SELECT 1 FROM ' . mycrms_table('activities') . " a WHERE a.lead_id=l.id AND a.type='create' AND a.title=%s)";
        $args[] = $f['via'];
    }
    return [implode(' AND ', $conds), $args];
}
function mycrms_ls_query(string $sql, array $args, string $method = 'get_results') {
    global $wpdb;
    return $wpdb->$method($args ? $wpdb->prepare($sql, $args) : $sql);
}
/** Scrolling strip of sources with their lead counts. */
function mycrms_ls_tabs(string $tab, array $counts): void {
    echo '<nav class="ls-tabs" aria-label="Lead source">';
    $items = ['' => ['All sources', array_sum($counts)]];
    foreach (mycrms_intake_sources() as $key => $spec) { $items[$key] = [$spec[0], $key === 'automation' ? null : (int) ($counts[$spec[1]] ?? 0)]; }
    foreach ($items as $key => [$label, $n]) {
        $on = (string) $key === $tab;
        echo '<a class="ls-tab' . ($on ? ' active' : '') . '"' . ($on ? ' aria-current="page"' : '') . ' href="' . esc_url(mycrms_url('lead-sources', $key === '' ? [] : ['tab'=>$key])) . '">'
            . esc_html($label) . ($n === null ? '' : ' <b>' . (int) $n . '</b>') . '</a>';
    }
    echo '</nav>';
}
/** Filters and the campaign-by-campaign comparison for the chosen source. */
function mycrms_ls_results(string $tab, string $stamp, array $f): void {
    $leads = mycrms_table('leads'); $act = mycrms_table('activities');
    [$base, $base_args] = mycrms_ls_where($stamp, ['days'=>0,'campaign'=>'','via'=>'']);
    $campaigns = (array) mycrms_ls_query("SELECT DISTINCT l.campaign FROM $leads l WHERE $base AND l.campaign<>'' ORDER BY l.campaign LIMIT 200", $base_args, 'get_col');
    $vias = (array) mycrms_ls_query("SELECT DISTINCT a.title FROM $act a JOIN $leads l ON l.id=a.lead_id WHERE $base AND a.type='create' ORDER BY a.title LIMIT 200", $base_args, 'get_col');

    echo '<form class="filters card ls-filters" method="get" action="' . esc_url(mycrms_url('lead-sources')) . '">';
    if ($tab !== '') { echo '<input type="hidden" name="tab" value="' . esc_attr($tab) . '">'; }
    echo '<label>Period'; mycrms_select('days', [1=>'Today',7=>'Last 7 days',30=>'Last 30 days',90=>'Last 90 days'], (string) $f['days'], 'All time'); echo '</label>';
    $opts = []; foreach ($campaigns as $c) { $opts[$c] = $c; }
    echo '<label>Campaign'; mycrms_select('campaign', $opts + ['-'=>'No campaign'], $f['campaign'], 'All campaigns'); echo '</label>';
    $opts = []; foreach ($vias as $v) { $opts[$v] = preg_replace('/^Lead captured via | webhook$/', '', $v); }
    echo '<label>Page / form'; mycrms_select('via', $opts, $f['via'], 'All pages and forms'); echo '</label>';
    echo '<button class="btn" type="submit">Filter</button><a class="btn btn-ghost" href="' . esc_url(mycrms_url('lead-sources', $tab === '' ? [] : ['tab'=>$tab])) . '">Reset</a></form>';

    [$where, $args] = mycrms_ls_where($stamp, $f);
    $won = mycrms_sql_stages(mycrms_won_stages()); $lost = mycrms_sql_stages(mycrms_lost_stages());
    $rows = (array) mycrms_ls_query("SELECT l.source, l.campaign, COUNT(*) c, SUM(l.stage IN ($won)) w, SUM(l.stage IN ($lost)) x FROM $leads l WHERE $where GROUP BY l.source, l.campaign ORDER BY c DESC LIMIT 100", $args);
    $total = 0; $wins = 0; $losses = 0;
    foreach ($rows as $r) { $total += (int) $r->c; $wins += (int) $r->w; $losses += (int) $r->x; }
    echo '<div class="ls-stats">';
    foreach (['Leads'=>$total, 'Open'=>$total - $wins - $losses, 'Won'=>$wins, 'Won %'=>($total ? round($wins * 100 / $total, 1) : 0) . '%'] as $label => $value) {
        echo '<div class="stat-tile"><strong>' . esc_html((string) $value) . '</strong><span>' . esc_html($label) . '</span></div>';
    }
    echo '</div><section class="card"><h2>Campaigns</h2>';
    if (!$rows) { echo '<p class="muted">No leads match these filters.</p></section>'; return; }
    $max = max(array_map(static fn($r) => (int) $r->c, $rows)); $names = mycrms_sources();
    foreach ($rows as $r) {
        $link = mycrms_url('leads', array_filter(['source'=>$r->source, 'campaign'=>$r->campaign]));
        echo '<a class="ls-camp" href="' . esc_url($link) . '"><span class="ls-camp-name">' . esc_html($r->campaign !== '' ? $r->campaign : 'No campaign')
            . ($tab === '' ? ' <small class="muted">' . esc_html($names[$r->source] ?? $r->source) . '</small>' : '') . '</span>'
            . '<span class="ls-camp-num"><b>' . (int) $r->c . '</b> leads · ' . (int) $r->w . ' won · ' . esc_html((string) round($r->w * 100 / max(1, (int) $r->c))) . '%</span>'
            . '<span class="ls-bar" aria-hidden="true"><i style="width:' . esc_attr((string) round($r->c * 100 / $max)) . '%"></i></span></a>';
    }
    echo '</section>';
}

/** Key, test and QA controls of one source. */
function mycrms_ls_source_card(string $source, array $spec): void {
    $cfg = mycrms_intake_config();
    $last = (array) get_option('mycrm_intake_last', []);
    $errors = (array) get_option('mycrm_intake_error', []);
        $k = (array) ($cfg['keys'][$source] ?? []);
        $on = !empty($k['hash']);
        $l = $last[$source] ?? null;
        $e = $errors[$source] ?? null;
        $made = empty($k['made']) ? 'date not recorded' : (!empty($k['rotated']) ? 'replaced ' : 'created ') . mycrms_dt($k['made']);
        $h = mycrms_source_health($source);
        [$class, $text] = mycrms_integrations_badge($h['status']);
        echo '<section class="card"><h2>' . esc_html($spec[0]) . ' <span class="badge ' . esc_attr($class) . '">' . esc_html($text) . '</span> <span class="badge">' . ($on ? 'Key ends ' . esc_html($k['last4']) : 'No key') . '</span></h2>'
            . '<p>' . esc_html($spec[2]) . '</p><p class="muted" style="overflow-wrap:anywhere">Endpoint: <code>' . esc_html(rest_url('mycrm/v1/intake/' . $source)) . '</code>'
            . ($on ? '<br>Key: ' . esc_html($made) : '')
            . '<br>Last lead: ' . esc_html($h['last_lead'] ?: 'none yet') . ' · Last sync: ' . esc_html($h['last_sync'] ?: 'never')
            . '<br>Last received: ' . ($l ? esc_html(mycrms_dt($l['at']) . ' — ' . $l['result'] . ': ' . $l['detail']) : 'nothing yet')
            . '<br>Last error: ' . ($e ? esc_html(mycrms_dt($e['at']) . ' — ' . $e['detail']) : 'none recorded') . '</p>';
        mycrms_intake_form_open('mycrms_intake_key', '', $on ? mycrms_confirm_attrs('Change key', 'The current URL will stop working immediately.', 'Continue') : '');
        echo '<input type="hidden" name="source" value="' . esc_attr($source) . '"><button class="btn btn-small" type="submit" name="op" value="create">' . ($on ? 'Replace URL' : 'Create URL') . '</button> '
            . ($on ? '<button class="btn btn-ghost btn-small" type="submit" name="op" value="revoke">Revoke</button>' : '') . '</form>';
        mycrms_intake_form_open('mycrms_intake_test');
        echo '<input type="hidden" name="source" value="' . esc_attr($source) . '"><details><summary>Send test</summary><p class="muted">Checks mapping, duplicate and assignment inside the CRM. Saves no lead. It does not prove the provider can reach your site.</p>'
            . '<label>Sample JSON (optional)<textarea name="sample" rows="3" placeholder=\'{"full_name":"Asha","mobile":"9876543210"}\'></textarea></label><button class="btn btn-ghost btn-small" type="submit">Send test</button></details></form>';
        mycrms_intake_form_open('mycrms_intake_qa');
        echo '<input type="hidden" name="source" value="' . esc_attr($source) . '"><details><summary>Create QA test lead</summary><p class="muted">Saves a real, clearly marked lead with a fake number, then sends it again to check the repeat rule. No automations or WhatsApp. Delete it after.</p>'
            . '<label>Your URL or key (optional, to check it)<input type="password" name="check" autocomplete="off"></label><button class="btn btn-small" type="submit" name="op" value="create">Create QA test lead</button></details></form></section>';
    }

function mycrms_page_lead_sources(): void {
    if (mycrms_level() !== 1) { mycrms_notice_redirect('', 'You do not have access to that screen.', true); }
    $cfg = mycrms_intake_config();
    $sources = mycrms_intake_sources();
    $tab = mycrms_request_key($_GET, 'tab');
    if (!isset($sources[$tab])) { $tab = ''; }
    // The Zapier / Pabbly / Make URL stamps whatever source it is told, so its tab is not narrowed to one.
    $stamp = $tab === '' || $tab === 'automation' ? '' : $sources[$tab][1];
    $show = get_transient('mycrms_in_show_' . get_current_user_id());
    delete_transient('mycrms_in_show_' . get_current_user_id());

    echo '<div class="page-head"><div><h1>Lead Sources</h1><p class="subtitle">Where your leads come from, and which campaigns work.</p></div></div>';
    [$where, $args] = mycrms_ls_where('', mycrms_ls_filters());
    $counts = [];
    foreach ((array) mycrms_ls_query('SELECT l.source, COUNT(*) c FROM ' . mycrms_table('leads') . " l WHERE $where GROUP BY l.source", $args) as $r) { $counts[$r->source] = (int) $r->c; }
    mycrms_ls_tabs($tab, $counts);

    $warnings = mycrms_intake_warnings();
    if ($warnings) {
        echo '<section class="card" role="alert"><h2>Check assignment</h2>';
        foreach ($warnings as $w) { echo '<p class="danger">' . esc_html($w) . '</p>'; }
        echo '</section>';
    }
    if (is_array($show)) {
        $url = add_query_arg('key', $show[1], rest_url('mycrm/v1/intake/' . $show[0]));
        echo '<section class="card"><h2>New URL for ' . esc_html(mycrms_intake_sources()[$show[0]][0]) . '</h2><p class="muted">Copy it now. It is shown once and works like a password.</p>'
            . '<input id="intake-url" type="text" readonly value="' . esc_attr($url) . '"> <button class="btn btn-ghost btn-small" type="button" data-copy-target="intake-url">Copy</button></section>';
    }

    $tests = [];
    foreach (mycrms_intake_qa_list() as $id => $src) {
        $lead = mycrms_get_lead((int) $id);
        if (mycrms_intake_is_qa($lead)) { $tests[] = [$lead, $src]; }
    }
    if ($tests) {
        echo '<section class="card"><h2>QA test leads</h2><p class="muted">Fake leads made by the test button. They count in reports until you delete them.</p>';
        foreach ($tests as [$lead, $src]) {
            echo '<div class="list-row"><div><a href="' . esc_url(mycrms_url('leads/' . $lead->id)) . '"><strong>Lead #' . (int) $lead->id . '</strong></a> <span class="badge">QA test</span>'
                . '<small class="muted">' . esc_html((mycrms_intake_sources()[$src][0] ?? $src) . ' · ' . $lead->phone) . '</small></div>';
            mycrms_intake_form_open('mycrms_intake_qa', '', mycrms_confirm_attrs('Delete test lead', 'Delete this QA test lead and its history?'));
            echo '<input type="hidden" name="lead_id" value="' . (int) $lead->id . '"><button class="btn btn-ghost btn-small" type="submit" name="op" value="delete">Delete test lead</button></form></div>';
        }
        echo '</section>';
    }

    mycrms_ls_results($tab, $stamp, mycrms_ls_filters());

    if ($tab !== '') {
        mycrms_ls_source_card($tab, $sources[$tab]);
    } else {
        echo '<section class="card"><h2>Connections</h2>';
        foreach ($sources as $key => $spec) {
            $h = mycrms_source_health($key);
            [$class, $text] = mycrms_integrations_badge($h['status']);
            echo '<a class="ls-camp" href="' . esc_url(mycrms_url('lead-sources', ['tab'=>$key])) . '"><span class="ls-camp-name">' . esc_html($spec[0]) . '</span>'
                . '<span class="badge ' . esc_attr($class) . '">' . esc_html($text) . '</span><small class="muted">'
                . ($h['last_lead'] === '' && $h['last_sync'] === '' ? 'Nothing received yet'
                    : esc_html('Last lead: ' . ($h['last_lead'] ?: 'none yet') . ' · Last sync: ' . ($h['last_sync'] ?: 'never'))) . '</small></a>';
        }
        echo '</section>';
    mycrms_intake_form_open('mycrms_intake_save', 'card');
    echo '<h2>Assignment and campaigns</h2><label class="check"><input type="checkbox" name="assign" value="1"' . checked($cfg['assign'] ?? true, true, false) . '> Assign new leads by turn and alert the assignee</label>'
        . '<p class="muted">Tick who takes turns. Tick nobody to include all active Sales Executives and Team Leaders.</p>';
    foreach (mycrms_assignable_users() as $u) {
        echo '<label class="check"><input type="checkbox" name="pool[]" value="' . (int) $u->ID . '"' . checked(in_array((int) $u->ID, (array) ($cfg['pool'] ?? []), true), true, false) . '> ' . esc_html($u->display_name) . '</label>';
    }
    echo '<h3>Default campaign (used when the enquiry has none)</h3><div class="form-grid">';
    foreach (mycrms_intake_sources() as $source => $spec) {
        echo '<label>' . esc_html($spec[0]) . '<input name="campaign[' . esc_attr($source) . ']" maxlength="190" value="' . esc_attr((string) ($cfg['keys'][$source]['campaign'] ?? '')) . '"></label>';
    }
    echo '</div><button class="btn" type="submit">Save</button></form>';

    echo '<section class="card"><h2>Old capture URL <span class="badge">Deprecated</span></h2><p class="muted" style="overflow-wrap:anywhere"><code>POST ' . esc_html(rest_url('mycrm/v1/leads/capture'))
        . '</code></p><p>It still works, so nothing breaks today. For new connections use the URL of the matching source above. Move old ones when you can.</p></section>';

        mycrms_intake_docs_card();
    }

    echo '<section class="card"><h2>Recent activity and errors</h2>';
    $log = array_filter((array) get_option('mycrm_intake_log', []), static fn($e) => $tab === '' || ($e['source'] ?? '') === $tab);
    if (!$log) { echo '<p class="muted">Nothing yet.</p></section>'; return; }
    foreach ($log as $e) {
        echo '<div class="list-row"><div style="min-width:0;overflow-wrap:anywhere"><strong>' . esc_html($sources[$e['source']][0] ?? $e['source']) . '</strong> <span class="badge">' . esc_html($e['result']) . '</span>'
            . '<small class="muted">' . esc_html(mycrms_dt($e['at']) . ' — ' . $e['detail']) . '</small></div></div>';
    }
    echo '</section>';
}

function mycrms_intake_docs_card(): void {
    echo '<section class="card"><h2>API notes</h2>'
        . '<p><code>POST &lt;endpoint&gt;?key=&lt;key&gt;</code> with JSON or form data. The key may instead be sent in an <code>X-CRM-Key</code> header, which keeps it out of server access logs.</p>'
        . '<p>A phone number (7 to 15 digits) is required. A missing name is filled in from the source. Limit: 120 requests a minute per sender.</p>'
        . '<p>Replies: <code>201</code> created, <code>200</code> repeat, <code>401</code>/<code>403</code> bad key, <code>422</code> no usable phone, <code>429</code> too many. Google Ads gets <code>200 {}</code>. IndiaMART always gets <code>200</code> unless saving fails.</p>'
        . '<h3>Accepted field names</h3><p class="muted">These are generic aliases, not a portal\'s official format. Case, spaces, _ and - are ignored.</p><ul>';
    foreach (mycrms_intake_aliases() as $field => $names) {
        echo '<li><strong>' . esc_html($field) . '</strong>: ' . esc_html(implode(', ', $names)) . '</li>';
    }
    echo '</ul><p class="muted">Also read: Google Ads <code>user_column_data</code> and IndiaMART <code>RESPONSE</code> (their published formats), and generic <code>data</code>, <code>lead</code>, <code>fields</code> or <code>field_data</code> wrappers. <code>source</code> is only used on the Zapier / Pabbly / Make URL.</p></section>';
}
