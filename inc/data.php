<?php
/** Data-integrity helpers: call reconciliation, activity cleanup, validation, readable audit log. */
if (!defined('ABSPATH')) { exit; }

/* ---------- Activity-only call logs -> calls rows ---------- */

/**
 * Creates the missing calls row for every "call" activity that has none, so Call Reports
 * matches the timeline. Idempotent: each activity is matched one-to-one against a calls row
 * of the same lead and user, and restored rows carry provider_call_id "activity-<id>".
 */
function mycrms_reconcile_calls(): int {
    global $wpdb;
    $calls = mycrms_table('calls');
    $acts = $wpdb->get_results('SELECT a.* FROM ' . mycrms_table('activities') . ' a JOIN ' . mycrms_table('leads')
        . " l ON l.id=a.lead_id WHERE a.type='call' ORDER BY a.id ASC");
    $used = []; $made = 0;
    $labels = array_flip(mycrms_dispositions());
    foreach ((array) $acts as $a) {
        $manual = str_starts_with((string) $a->title, 'Call logged: ');
        $device = (bool) preg_match('/^Call from phone app: (incoming|outgoing), (\d+) sec$/', (string) $a->title, $m);
        if (!$manual && !$device) { continue; }
        $rows = $wpdb->get_results($wpdb->prepare("SELECT id, provider_call_id FROM $calls WHERE lead_id=%d AND user_id=%d"
            . ' AND (provider_call_id=%s OR ABS(TIMESTAMPDIFF(SECOND, created_at, %s))<=60) ORDER BY id ASC',
            $a->lead_id, $a->user_id, 'activity-' . $a->id, $a->created_at));
        foreach ((array) $rows as $row) {
            if (!isset($used[$row->id])) { $used[$row->id] = true; continue 2; } // already has its call row
        }
        $direction = 'outgoing'; $duration = 0; $notes = '';
        if ($manual) {
            $disposition = $labels[substr((string) $a->title, strlen('Call logged: '))] ?? 'connected';
            $notes = trim(str_replace('Recording attached.', '', (string) $a->description));
        } else {
            $direction = $m[1]; $duration = min(86400, (int) $m[2]);
            $code = sanitize_key(str_replace('Disposition: ', '', (string) $a->description));
            $disposition = isset(mycrms_dispositions()[$code]) ? $code : 'connected';
        }
        $ok = $wpdb->insert($calls, ['lead_id'=>(int) $a->lead_id,'user_id'=>(int) $a->user_id,'direction'=>$direction,
            'disposition'=>$disposition,'duration_seconds'=>$duration,'notes'=>$notes,'recording_url'=>'',
            'provider'=>'reconciled','provider_call_id'=>'activity-' . (int) $a->id,
            'called_at'=>$a->created_at,'created_at'=>$a->created_at]);
        if ($ok) { $used[(int) $wpdb->insert_id] = true; $made++; }
    }
    return $made;
}
add_action('init', function () {
    if (!str_contains((string) ($_SERVER['REQUEST_URI'] ?? ''), '/crm')) { return; }
    // add_option is atomic, so parallel requests cannot run this twice.
    if (get_option('mycrms_calls_reconciled') || !add_option('mycrms_calls_reconciled', '1', '', false)) { return; }
    try {
        $made = mycrms_reconcile_calls();
        if ($made > 0) { mycrms_audit('calls_reconciled', 'call', 0, mycrms_plural($made, 'call record') . ' restored from timeline'); }
    } catch (Throwable $e) {
        delete_option('mycrms_calls_reconciled');
        error_log('MyCRM call reconcile failed: ' . $e->getMessage());
    }
}, 20);

/* ---------- Stage activity hygiene ---------- */

function mycrms_is_noop_stage(string $title): bool {
    return (bool) preg_match('/^Stage changed: (.+) → \1$/u', $title);
}
/** True when this stage entry must not be written: no change, or a repeat of the latest one (double submit). */
function mycrms_skip_stage_activity(int $lead_id, string $title, string $desc): bool {
    global $wpdb;
    if (mycrms_is_noop_stage($title)) { return true; }
    $last = $wpdb->get_row($wpdb->prepare('SELECT title, description, created_at FROM ' . mycrms_table('activities')
        . " WHERE lead_id=%d AND type='stage' ORDER BY id DESC LIMIT 1", $lead_id));
    return $last && $last->title === $title && (string) $last->description === $desc
        && strtotime(mycrms_now()) - strtotime((string) $last->created_at) < 600;
}
/** Hides historic no-op and repeated stage entries (display only; rows are kept). Input is newest first. */
function mycrms_clean_activities(array $acts): array {
    $out = []; $last_stage = [];
    foreach ($acts as $a) {
        if ($a->type === 'stage') {
            if (mycrms_is_noop_stage((string) $a->title)) { continue; }
            $sig = $a->title . '|' . $a->description;
            if (($last_stage[$a->lead_id] ?? '') === $sig) { continue; }
            $last_stage[$a->lead_id] = $sig;
        }
        if ($a->type === 'assign' || $a->type === 'create') { // older rows stored the raw all-caps name
            $fix = static fn($m) => $m[1] . mycrms_person_name($m[2]);
            $a->title = preg_replace_callback('/(assigned to )([^·\n]+)$/iu', $fix, (string) $a->title);
            if (isset($a->description)) { $a->description = preg_replace_callback('/(assigned to )([^·\n]+)$/iu', $fix, (string) $a->description); }
        }
        $out[] = $a;
    }
    return $out;
}

/* ---------- Site visits ---------- */

function mycrms_is_future(?string $dt): bool {
    return $dt && strtotime($dt) > current_time('timestamp');
}
/** '' for upcoming visits, "Overdue" for earlier today, "Missed" for previous days. */
function mycrms_visit_flag(?string $dt): string {
    if (!$dt || mycrms_is_future($dt)) { return ''; }
    return substr($dt, 0, 10) === current_time('Y-m-d') ? 'Overdue' : 'Missed';
}
function mycrms_visit_badge($lead): string {
    if (($lead->stage ?? '') !== 'site_visit_scheduled') { return ''; }
    $flag = mycrms_visit_flag($lead->site_visit_at ?? null);
    return $flag ? ' <span class="badge stage-rejected">' . esc_html($flag) . '</span>' : '';
}
/** Cancels pending visit reminders that no longer match the visit time. */
function mycrms_cancel_old_visit_reminders(int $lead_id, string $keep_due): void {
    global $wpdb;
    $wpdb->query($wpdb->prepare('UPDATE ' . mycrms_table('followups') . " SET status='cancelled' WHERE lead_id=%d AND status='pending' AND title LIKE %s AND due_at<>%s",
        $lead_id, 'Site visit%', $keep_due !== '' ? $keep_due : '1000-01-01 00:00:00')); // '' is an error against DATETIME in strict mode
}
/** New date for an already scheduled visit. Not a stage change, so it is logged as a visit event. */
function mycrms_reschedule_visit($lead, string $visit): string {
    global $wpdb;
    if (strtotime($visit) < current_time('timestamp') - 3600) { return 'Site visit date must be in the future. Pick a new date and time.'; }
    if ($wpdb->update(mycrms_table('leads'), ['site_visit_at'=>$visit,'updated_at'=>mycrms_now()], ['id'=>$lead->id]) === false) {
        return 'The visit could not be rescheduled.';
    }
    mycrms_cancel_old_visit_reminders((int) $lead->id, $visit);
    mycrms_create_followup((int) $lead->id, (int) $lead->assigned_to ?: get_current_user_id(), $visit, 'Site visit — ' . $lead->name);
    mycrms_log_activity((int) $lead->id, 'visit', 'Site visit rescheduled', 'New time: ' . mycrms_dt($visit));
    mycrms_audit('site_visit_rescheduled', 'lead', (int) $lead->id, mycrms_dt($visit));
    do_action('mycrms_event', 'site_visit_scheduled', (int) $lead->id, ['event_key'=>'visit_sched_' . $lead->id . '_' . strtotime($visit)]);
    return '';
}

/* ---------- Property / project validation ---------- */

/** Sends the user back to a form with errors, keeping typed values when inc/p0.php provides that. */
function mycrms_form_errors(string $route, array $errors): void {
    if (function_exists('mycrms_fail_form')) { mycrms_fail_form($route, $errors); }
    mycrms_back($route, implode(' ', $errors), true);
}
function mycrms_property_errors(array $in): array {
    $errors = [];
    $price = trim((string) ($in['price'] ?? '')); $area = trim((string) ($in['area_sqft'] ?? '')); $bhk = trim((string) ($in['bhk'] ?? ''));
    if (!is_numeric($price) || (float) $price <= 0) { $errors['price'] = 'Enter a price greater than 0.'; }
    if (trim((string) ($in['city'] ?? '')) === '') { $errors['city'] = 'City is required.'; }
    if (trim((string) ($in['property_type'] ?? '')) === '') { $errors['property_type'] = 'Select a property type.'; }
    if ($area !== '' && (!is_numeric($area) || (float) $area <= 0)) { $errors['area_sqft'] = 'Area must be greater than 0, or left blank.'; }
    if ($bhk !== '' && (float) $bhk <= 0) { $errors['bhk'] = 'BHK must be greater than 0, or left blank.'; }
    return $errors;
}
/** CSV price to a plain number: accepts ₹/Rs/INR, commas and Cr/Lakh. '' when not understood. */
function mycrms_csv_price(string $v): string {
    $v = preg_replace('/₹|\brs\.?|\binr\b|\/-|[,\s]/iu', '', trim($v));
    $v = rtrim((string) $v, '.'); // "1.5 Cr."
    if (!preg_match('/^(\d+(?:\.\d+)?)(cr|crores?|l|lac|lacs|lakh|lakhs)?$/i', (string) $v, $m)) { return ''; }
    $unit = strtolower($m[2] ?? '');
    $mult = $unit === '' ? 1 : ($unit[0] === 'c' ? 10000000 : 100000);
    return (string) round((float) $m[1] * $mult, 2);
}
/** "3 BHK" to '3' and 5 or more to '5+'. '' for blank, null when not understood. */
function mycrms_norm_bhk(string $v): ?string {
    $v = strtolower(trim($v));
    if ($v === '' || $v === '-') { return ''; }
    if (!preg_match('/^(\d+)(?:\.0+)?\s*\+?\s*(?:bhk|bed|beds|bedrooms?)?$/', $v, $m) || (int) $m[1] < 1) { return null; }
    return (int) $m[1] >= 5 ? '5+' : (string) (int) $m[1];
}
/** Maps common words to the allowed property types; '' when unknown. */
function mycrms_norm_property_type(string $v): string {
    $v = sanitize_key(str_replace([' ', '-'], '_', trim($v)));
    $map = ['flat'=>'flat','flats'=>'flat','apartment'=>'flat','apartments'=>'flat','apt'=>'flat',
        'builder_floor'=>'flat','independent_floor'=>'flat','penthouse'=>'flat','studio'=>'flat','studio_apartment'=>'flat','residential_plot'=>'plot','villa'=>'villa','villas'=>'villa',
        'house'=>'villa','independent_house'=>'villa','bungalow'=>'villa','plot'=>'plot','plots'=>'plot','land'=>'plot',
        'commercial'=>'commercial','shop'=>'commercial','showroom'=>'commercial','retail'=>'commercial','office'=>'office','office_space'=>'office'];
    return $map[$v] ?? '';
}
function mycrms_valid_date(string $v): bool {
    return (bool) preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])
        && (int) $m[1] >= 1950 && (int) $m[1] <= 2100;
}
/** Display text for a possession value; older free text is kept only when it reads like "Dec 2027" or "Q4 2027". */
function mycrms_possession_label(string $v): string {
    if (mycrms_valid_date($v)) { return date_i18n('d M Y', strtotime($v)); }
    return preg_match('/^([A-Za-z]{3,9}|Q[1-4])\s+\d{4}$/', $v) ? $v : '';
}

/** Joins only the non-empty parts. */
function mycrms_join(array $parts, string $sep = ' · '): string {
    return implode($sep, array_filter(array_map(fn($p) => trim((string) $p), $parts), fn($p) => $p !== ''));
}

/* ---------- Readable audit log ---------- */

function mycrms_audit_label(string $action): string {
    $map = ['login'=>'Signed in','lead_created'=>'Lead added','lead_assigned'=>'Lead assigned','lead_stage_changed'=>'Lead stage changed',
        'lead_deleted'=>'Lead deleted','leads_bulk_assigned'=>'Leads bulk assigned','leads_imported'=>'Leads imported',
        'lead_webhook_created'=>'Lead received from website or portal','properties_imported'=>'Properties imported',
        'user_added'=>'User added','user_updated'=>'User updated','user_activated'=>'User activated','user_deactivated'=>'User deactivated',
        'password_reset_sent'=>'Password reset link sent','password_changed'=>'Password changed','2fa_on'=>'Two-step login turned on','2fa_off'=>'Two-step login turned off','2fa_reset'=>'Two-step login reset','2fa_backup_used'=>'Login backup code used','devices_revoked'=>'Phones disconnected','settings_updated'=>'Settings saved',
        'apk_uploaded'=>'Mobile app file uploaded','apk_removed'=>'Mobile app file removed','apk_fetched_from_github'=>'Mobile app downloaded from GitHub',
        'app_path_changed'=>'Recording folder changed','webhook_key_rotated'=>'Webhook key changed','intake_key_created'=>'Lead source URL created','intake_key_revoked'=>'Lead source key revoked','device_pairing_code_created'=>'Phone pairing code created',
        'device_revoked'=>'Phone disconnected','recording_played'=>'Call recording played','calls_exported'=>'Call report exported',
        'reports_exported'=>'Report exported','calls_reconciled'=>'Call records repaired','whatsapp_click_to_chat'=>'WhatsApp chat opened',
        'whatsapp_api_sent'=>'WhatsApp template sent','whatsapp_api_send_failed'=>'WhatsApp send failed','whatsapp_connected'=>'WhatsApp connected',
        'whatsapp_test_failed'=>'WhatsApp test failed','site_visit_rescheduled'=>'Site visit rescheduled','booking_updated'=>'Booking tracker updated'];
    return $map[$action] ?? ucfirst(str_replace('_', ' ', $action));
}
function mycrms_audit_detail($row): string {
    global $wpdb;
    $d = (string) $row->details;
    $d = preg_replace('/\b[a-f0-9]{32,64}\b/i', '', $d); // checksums mean nothing to a reader
    $d = preg_replace_callback('/^([a-z_]+) -> ([a-z_]+)$/', fn($m) => (mycrms_stages()[$m[1]] ?? $m[1]) . ' → ' . (mycrms_stages()[$m[2]] ?? $m[2]), $d);
    $d = preg_replace_callback('/user #(\d+)/i', fn($m) => mycrms_user_name((int) $m[1]), $d);
    $d = preg_replace_callback('/^Source: (\w+)/', fn($m) => 'Source: ' . (mycrms_sources()[$m[1]] ?? $m[1]), $d);
    $d = preg_replace_callback('/crm_[a-z_]+/', function ($m) {
        foreach (mycrms_role_levels() as $r) { if ($r[0] === $m[0]) { return $r[1]; } }
        return $m[0];
    }, $d);
    $d = preg_replace_callback('/team: (\d+)/', function ($m) {
        foreach (mycrms_teams() as $t) { if ((int) $t->id === (int) $m[1]) { return 'team: ' . $t->name; } }
        return 'no team';
    }, $d);
    $name = '';
    $id = (int) $row->object_id;
    if ($id > 0 && $row->object_type === 'user') { $name = mycrms_user_name($id); }
    elseif ($id > 0 && in_array($row->object_type, ['lead','property','project'], true)) {
        $table = ['lead'=>'leads','property'=>'properties','project'=>'projects'][$row->object_type];
        $col = $table === 'properties' ? 'title' : 'name';
        $name = (string) $wpdb->get_var($wpdb->prepare("SELECT $col FROM " . mycrms_table($table) . ' WHERE id=%d', $id));
    }
    return mycrms_join([$name, trim($d)]);
}

/* ---------- Sample import file ---------- */

add_action('admin_post_mycrms_property_csv_sample', function () {
    mycrms_check_nonce('mycrms_property_csv_sample');
    if (mycrms_level() < 1 || mycrms_level() > 2) { wp_die('Only Owner/Manager can import.', '', 403); }
    mycrms_send_csv('mycrm-sample-properties.csv', ['title','listing_type','property_type','bhk','price','city','location','project_name','status','amenities','description'], [
        ['3 BHK Flat, Green Heights','sale','flat','3','8500000','Delhi','Dwarka','Green Heights','available','Lift, Parking, Gym','Park facing']]);
});
add_action('admin_post_mycrms_sample_csv', function () {
    if (mycrms_level() < 1 || mycrms_level() > 2) { wp_die('Only Owner/Manager can import.', '', 403); }
    mycrms_send_csv('mycrm-sample-leads.csv', ['name','phone','email','city','source','product_interest'], [
        ['Ramesh Gupta','9876543210','ramesh@example.com','Delhi','meta','3 BHK Flat'],
        ['Priya Sharma','9812345678','priya@example.com','Mumbai','magicbricks','2 BHK']]);
});
