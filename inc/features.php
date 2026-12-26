<?php
/**
 * Property-lead matching, saved lead views, booking/payment tracker,
 * site visit outcomes and source-wise ROI.
 */
if (!defined('ABSPATH')) { exit; }

/** Opens a POST form to admin-post.php with its nonce. */
function mycrms_post_form(string $action, int $lead_id = 0, string $attrs = ''): string {
    return '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" ' . $attrs . '>'
        . '<input type="hidden" name="action" value="' . esc_attr($action) . '">'
        . ($lead_id ? '<input type="hidden" name="lead_id" value="' . $lead_id . '">' : '')
        . wp_nonce_field($action, '_wpnonce', true, false);
}

/** Nonce-checked POST on a lead the current user may edit. */
function mycrms_editable_lead_from_post(string $action) {
    mycrms_check_nonce($action);
    $lead = mycrms_get_lead((int) ($_POST['lead_id'] ?? 0));
    if (!$lead || !mycrms_can_edit_lead($lead)) { wp_die('Cannot edit that lead.'); }
    return $lead;
}

/* ---------- Property <-> lead matching ---------- */

/** Short list of the points on which a property fits a lead. */
function mycrms_match_reasons($lead, $p): array {
    $why = [];
    if ((float) $lead->budget_max > 0 && (float) $p->price > 0) { $why[] = (float) $p->price <= (float) $lead->budget_max ? 'Within budget' : 'Slightly above budget'; }
    if ($lead->property_type && strcasecmp($lead->property_type, (string) $p->property_type) === 0) { $why[] = 'Type'; }
    if ($lead->bhk && $lead->bhk === $p->bhk) { $why[] = 'BHK'; }
    if ($lead->preferred_location && $p->location && (stripos($p->location, $lead->preferred_location) !== false || stripos($lead->preferred_location, $p->location) !== false)) { $why[] = 'Location'; }
    elseif ($lead->city && strcasecmp($lead->city, (string) $p->city) === 0) { $why[] = 'City'; }
    return $why;
}

/** Available properties that fit the lead, best fit first. */
function mycrms_matching_properties($lead, int $limit = 8): array {
    global $wpdb;
    $conds = ["status='available'", 'listing_type=%s']; $args = [$lead->requirement_type === 'rent' ? 'rent' : 'sale'];
    if ($lead->city) { $conds[] = "(city='' OR city LIKE %s OR location LIKE %s OR LOCATE(city, %s)>0)"; array_push($args, '%' . $wpdb->esc_like($lead->city) . '%', '%' . $wpdb->esc_like($lead->city) . '%', (string) $lead->city); }
    elseif ($lead->preferred_location) { $like = '%' . $wpdb->esc_like($lead->preferred_location) . '%'; $conds[] = '(city LIKE %s OR location LIKE %s)'; array_push($args, $like, $like); }
    if ($lead->property_type) { $conds[] = "(property_type='' OR property_type=%s)"; $args[] = $lead->property_type; }
    if ($lead->bhk) { $conds[] = "(bhk='' OR bhk=%s)"; $args[] = $lead->bhk; }
    if ($lead->budget_max > 0) { $conds[] = '(price=0 OR price<=%f)'; $args[] = (float) $lead->budget_max * 1.15; }
    if ($lead->budget_min > 0) { $conds[] = '(price=0 OR price>=%f)'; $args[] = (float) $lead->budget_min * 0.7; }
    $rows = (array) $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mycrms_table('properties') . ' WHERE ' . implode(' AND ', $conds) . ' ORDER BY id DESC LIMIT 500', $args));
    usort($rows, fn($a, $b) => [count(mycrms_match_reasons($lead, $b)), (int) $b->id] <=> [count(mycrms_match_reasons($lead, $a)), (int) $a->id]);
    return array_slice($rows, 0, $limit);
}

/** Open leads in the user's scope whose requirement fits the property. */
function mycrms_matching_leads($p, int $limit = 50): array {
    global $wpdb;
    [$where, $args] = mycrms_scope_where();
    $conds = [$where, 'stage NOT IN (' . mycrms_sql_stages(mycrms_closed_stages()) . ')', 'archived=0'];
    $conds[] = $p->listing_type === 'rent' ? "requirement_type='rent'" : "requirement_type<>'rent'";
    // A lead with no requirement at all would "match" everything, so it is left out.
    $conds[] = "(budget_max>0 OR budget_min>0 OR bhk<>'' OR property_type<>'' OR city<>'' OR preferred_location<>'')";
    if ($p->property_type) { $conds[] = "(property_type='' OR property_type=%s)"; $args[] = $p->property_type; }
    if ($p->bhk) { $conds[] = "(bhk='' OR bhk=%s)"; $args[] = $p->bhk; }
    if ((float) $p->price > 0) {
        $conds[] = '(budget_max=0 OR budget_max>=%f)'; $args[] = (float) $p->price / 1.15;
        $conds[] = '(budget_min=0 OR budget_min<=%f)'; $args[] = (float) $p->price / 0.7;
    }
    // A lead without a city is held to its preferred location, the same as forward matching.
    if ($p->city) { $conds[] = "((city='' AND (preferred_location='' OR %s LIKE CONCAT('%%',preferred_location,'%%') OR %s LIKE CONCAT('%%',preferred_location,'%%'))) OR city LIKE %s OR (%s<>'' AND preferred_location LIKE %s))"; array_push($args, (string) $p->city, (string) $p->location, '%' . $wpdb->esc_like($p->city) . '%', (string) $p->location, '%' . $wpdb->esc_like((string) $p->location) . '%'); }
    $args[] = $limit;
    return (array) $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mycrms_table('leads') . ' WHERE ' . implode(' AND ', $conds) . ' ORDER BY id DESC LIMIT %d', $args));
}

/** Matched properties on the lead page, with an optional multi-property WhatsApp shortlist. */
function mycrms_render_matches($lead): void {
    $matches = mycrms_matching_properties($lead);
    echo '<h3>Matched Properties' . mycrms_help('detail.matched') . '</h3>';
    if (!$matches) { echo '<p class="muted">No matching properties found. <a href="' . esc_url(mycrms_url('properties')) . '">View properties</a>.</p>'; return; }
    $can_wa = mycrms_can_edit_lead($lead) && mycrms_can_whatsapp($lead);
    if ($can_wa) { echo mycrms_post_form('mycrms_shortlist', (int) $lead->id, 'target="_blank"'); }
    foreach ($matches as $p) {
        $line = mycrms_join([$p->bhk ? $p->bhk . ' BHK' : '', mycrms_join([$p->location, $p->city], ', '), (float) $p->price > 0 ? mycrms_money($p->price) : '']);
        echo '<div class="list-row"><label class="match-item">';
        if ($can_wa) { echo '<input type="checkbox" name="property_ids[]" value="' . (int) $p->id . '">'; }
        echo '<span><strong>' . esc_html($p->title) . '</strong><small>' . esc_html($line) . '</small><small class="muted">' . esc_html(implode(' · ', mycrms_match_reasons($lead, $p))) . '</small></span></label>';
        echo ($can_wa ? '<a class="btn btn-small btn-wa" target="_blank" rel="noopener" href="' . esc_url(mycrms_whatsapp_link($lead, 'property', (int) $p->id)) . '">Send</a>' : mycrms_property_share_btn($p)) . '</div>';
    }
    if ($can_wa) { echo '<p><button class="btn btn-small btn-wa" type="submit">WhatsApp selected shortlist</button></p><p class="muted">Opens WhatsApp with the message filled in. You press Send.</p></form>'; }
    else { echo '<p class="muted">Shortlist messaging needs WhatsApp consent: ' . esc_html(mycrms_consent_label($lead)) . '.</p>'; }
}

add_action('admin_post_mycrms_shortlist', function () {
    global $wpdb;
    $lead = mycrms_editable_lead_from_post('mycrms_shortlist');
    if (!mycrms_can_whatsapp($lead)) { mycrms_notice_redirect('leads/' . $lead->id, 'This lead has not opted in to WhatsApp.', true); }
    $ids = array_slice(array_filter(array_map('intval', (array) ($_POST['property_ids'] ?? []))), 0, 10);
    if (!$ids) { mycrms_notice_redirect('leads/' . $lead->id, 'Select at least one property.', true); }
    $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mycrms_table('properties') . ' WHERE status=\'available\' AND id IN (' . implode(',', array_fill(0, count($ids), '%d')) . ')', $ids));
    if (!$rows) { mycrms_notice_redirect('leads/' . $lead->id, 'The selected properties are no longer available.', true); }
    $lines = []; $n = 0;
    foreach ((array) $rows as $p) {
        $lines[] = ++$n . '. ' . mycrms_join([$p->title, mycrms_join([$p->bhk ? $p->bhk . ' BHK' : '', $p->location, $p->city], ', '), (float) $p->price > 0 ? mycrms_money($p->price) : ''], ' — ');
    }
    $text = mycrms_template_add_links('property', mycrms_shortlist_intro($lead) . "\n" . implode("\n", $lines));
    mycrms_log_activity((int) $lead->id, 'whatsapp', 'WhatsApp shortlist opened', implode("\n", $lines));
    mycrms_audit('whatsapp_click_to_chat', 'lead', (int) $lead->id, 'Shortlist of ' . $n);
    mycrms_wa_redirect(mycrms_wa_url(mycrms_whatsapp_number((string) ($lead->whatsapp ?: $lead->phone)), $text));
});

/** "Matching leads" view opened from a property. */
function mycrms_page_property_matches(int $property_id): void {
    // This view lists leads, so it follows the Leads screen permission, not only Properties.
    if (mycrms_module_denied('leads')) { mycrms_notice_redirect('properties', 'Your access settings do not include Leads.', true); }
    $p = mycrms_require_property($property_id);
    $leads = mycrms_matching_leads($p);
    echo '<div class="page-head"><div><h1>Matching leads</h1><p class="muted">' . esc_html(mycrms_join([$p->title, $p->bhk ? $p->bhk . ' BHK' : '', mycrms_join([$p->location, $p->city], ', '), (float) $p->price > 0 ? mycrms_money($p->price) : ''])) . '</p></div>'
        . '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('properties')) . '">All properties</a></div><div class="card">';
    if (!$leads) { echo '<p class="muted">No open lead fits this property yet.</p>'; }
    foreach ($leads as $lead) {
        echo '<div class="list-row"><div><a href="' . esc_url(mycrms_url('leads/' . $lead->id)) . '"><strong>' . esc_html(mycrms_person_name($lead->name)) . '</strong></a> ' . mycrms_stage_badge($lead->stage)
            . '<small class="muted">' . esc_html(implode(' · ', mycrms_match_reasons($lead, $p))) . '</small></div><div class="row-actions">';
        if (mycrms_can_edit_lead($lead) && mycrms_can_whatsapp($lead)) { echo '<a class="btn btn-small btn-wa" target="_blank" rel="noopener" href="' . esc_url(mycrms_whatsapp_link($lead, 'property', (int) $p->id)) . '">Send on WhatsApp</a>'; }
        else { echo '<span class="badge">WhatsApp: ' . esc_html(mycrms_consent_label($lead)) . '</span>'; }
        echo '</div></div>';
    }
    echo '</div>';
}

/* ---------- Saved views on Leads (per user) ---------- */

function mycrms_view_keys(): array { return ['q','pipeline','stage','source','assigned','city','tag','sort','created','followup','campaign']; }
function mycrms_saved_views(): array {
    $v = get_user_meta(get_current_user_id(), 'mycrm_views', true);
    return is_array($v) ? $v : [];
}
function mycrms_view_filters(array $src): array {
    $out = [];
    foreach (mycrms_view_keys() as $k) {
        $val = mycrms_request_text($src, $k);
        if ($val !== '' && $val !== '0' && !($k === 'sort' && $val === 'newest')) { $out[$k] = $val; }
    }
    return $out;
}
function mycrms_saved_views_bar(): void {
    $current = mycrms_view_filters($_GET); $views = mycrms_saved_views();
    if (!$views && !$current) { return; }
    echo '<div class="saved-views">';
    foreach ($views as $id => $view) {
        $active = $view['filters'] == $current;
        echo '<span class="view-chip' . ($active ? ' active' : '') . '"><a href="' . esc_url(mycrms_url('leads', $view['filters'])) . '"' . ($active ? ' aria-current="true"' : '') . '>' . esc_html($view['name']) . '</a>'
            . mycrms_post_form('mycrms_delete_view') . '<input type="hidden" name="view_id" value="' . esc_attr($id) . '"><button type="submit" aria-label="' . esc_attr('Delete saved view ' . $view['name']) . '">×</button></form></span>';
    }
    if ($current) {
        echo mycrms_post_form('mycrms_save_view', 0, 'class="view-save"');
        foreach ($current as $k => $val) { echo '<input type="hidden" name="' . esc_attr($k) . '" value="' . esc_attr($val) . '">'; }
        echo '<input name="view_name" required maxlength="40" placeholder="Name this view" aria-label="Saved view name"><button class="btn btn-small btn-ghost" type="submit">Save view</button></form>';
    }
    echo '</div>';
}
add_action('admin_post_mycrms_save_view', function () {
    mycrms_check_nonce('mycrms_save_view');
    $name = mb_substr(mycrms_request_text($_POST, 'view_name'), 0, 40); $filters = mycrms_view_filters($_POST);
    if ($name === '' || !$filters) { mycrms_back('leads', 'Apply a filter and name the view first.', true); }
    $views = mycrms_saved_views();
    if (count($views) >= 20) { mycrms_back('leads', 'You can keep 20 saved views. Delete one first.', true); }
    $views['v' . wp_generate_password(8, false)] = ['name'=>$name, 'filters'=>$filters];
    update_user_meta(get_current_user_id(), 'mycrm_views', wp_slash($views));
    mycrms_notice_redirect('leads', 'View saved.', false, $filters);
});
add_action('admin_post_mycrms_delete_view', function () {
    mycrms_check_nonce('mycrms_delete_view');
    $views = mycrms_saved_views();
    unset($views[mycrms_request_text($_POST, 'view_id')]);
    update_user_meta(get_current_user_id(), 'mycrm_views', wp_slash($views));
    mycrms_back('leads', 'View deleted.');
});

/* ---------- Booking / payment tracker ---------- */

function mycrms_booking_milestones(): array { return ['token'=>'Token','agreement'=>'Agreement','loan'=>'Loan','registration'=>'Registration']; }
function mycrms_booking_statuses(): array { return ['pending'=>'Pending','done'=>'Completed','cancelled'=>'Cancelled']; }
function mycrms_can_track_booking($lead): bool { return mycrms_level() < 5 && !mycrms_is_caller() && mycrms_can_edit_lead($lead); }

function mycrms_render_booking($lead): void {
    global $wpdb;
    if (!mycrms_can_track_booking($lead)) { return; }
    $saved = [];
    foreach ((array) $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mycrms_table('bookings') . ' WHERE lead_id=%d', $lead->id)) as $r) { $saved[$r->milestone] = $r; }
    echo '<hr><h3>Booking &amp; Payments</h3>';
    foreach (mycrms_booking_milestones() as $key => $label) {
        $r = $saved[$key] ?? null;
        $summary = $r ? mycrms_join([(float) $r->amount > 0 ? mycrms_money($r->amount) : '', $r->event_date ? date_i18n('d M Y', strtotime($r->event_date)) : '', mycrms_booking_statuses()[$r->status] ?? $r->status]) : 'Not recorded';
        echo '<details class="more"><summary><strong class="milestone-label">' . esc_html($label) . '</strong> <span class="muted">' . esc_html($summary) . '</span></summary>'
            . mycrms_post_form('mycrms_save_booking', (int) $lead->id) . '<input type="hidden" name="milestone" value="' . esc_attr($key) . '">'
            . '<label>Amount (₹)<input type="number" step="any" min="0" max="999999999999" name="bk_amount" value="' . esc_attr($r && (float) $r->amount > 0 ? (float) $r->amount : '') . '"></label>'
            . '<label>Date<input type="date" name="event_date" value="' . esc_attr($r->event_date ?? '') . '"></label><label>Status';
        mycrms_select('status', mycrms_booking_statuses(), $r->status ?? 'pending');
        echo '</label><button class="btn btn-small" type="submit">Save ' . esc_html($label) . '</button></form></details>';
    }
}
add_action('admin_post_mycrms_save_booking', function () {
    global $wpdb;
    $lead = mycrms_editable_lead_from_post('mycrms_save_booking');
    if (!mycrms_can_track_booking($lead)) { wp_die('You cannot record payments.'); }
    $key = mycrms_request_key($_POST, 'milestone'); $status = mycrms_request_key($_POST, 'status', 'pending');
    $date = mycrms_request_text($_POST, 'event_date'); $raw = mycrms_request_text($_POST, 'bk_amount');
    $back = 'leads/' . $lead->id;
    if (!isset(mycrms_booking_milestones()[$key], mycrms_booking_statuses()[$status])) { mycrms_notice_redirect($back, 'Invalid booking entry.', true); }
    if ($raw !== '' && (!is_numeric($raw) || (float) $raw < 0 || (float) $raw > 999999999999)) { mycrms_notice_redirect($back, 'Enter a valid amount.', true); }
    if ($date !== '' && !mycrms_valid_date($date)) { mycrms_notice_redirect($back, 'Enter a valid date.', true); }
    $ok = $wpdb->replace(mycrms_table('bookings'), ['lead_id'=>(int) $lead->id, 'milestone'=>$key, 'amount'=>(float) $raw,
        'event_date'=>$date ?: null, 'status'=>$status, 'updated_by'=>get_current_user_id(), 'updated_at'=>mycrms_now()]);
    if ($ok === false) { mycrms_notice_redirect($back, mycrms_db_error('booking save') ?: 'Could not save.', true); }
    // No amount in the timeline: callers can read it but must not see money.
    mycrms_log_activity((int) $lead->id, 'update', 'Booking tracker: ' . mycrms_booking_milestones()[$key] . ' — ' . mycrms_booking_statuses()[$status]);
    mycrms_audit('booking_updated', 'lead', (int) $lead->id, mycrms_booking_milestones()[$key] . ': ' . mycrms_booking_statuses()[$status]);
    mycrms_notice_redirect($back, mycrms_booking_milestones()[$key] . ' saved.');
});

/* ---------- Site visit outcomes ---------- */

function mycrms_visit_actions($lead): void {
    if (($lead->stage ?? '') !== 'site_visit_scheduled' || !mycrms_can_edit_lead($lead)) { return; }
    $future = mycrms_is_future($lead->site_visit_at);
    echo '<details class="more visit-more"><summary>Reschedule, no-show, feedback</summary>' . mycrms_post_form('mycrms_visit_outcome', (int) $lead->id)
        . '<label>New visit time<input type="datetime-local" name="new_time"></label>'
        . '<label>Visit feedback<textarea name="feedback" rows="2" placeholder="What did they like or object to?"></textarea></label>'
        . '<div class="row-actions">'
        . '<button class="btn btn-small" type="submit" name="op" value="reschedule">Reschedule</button>'
        . '<button class="btn btn-small btn-ghost" type="submit" name="op" value="done"' . disabled($future, true, false) . '>Done + save feedback</button>'
        . '<button class="btn btn-small btn-ghost" type="submit" name="op" value="noshow"' . disabled($future, true, false) . '>No-show</button>'
        . '</div></form></details>';
}
add_action('admin_post_mycrms_visit_outcome', function () {
    global $wpdb;
    $lead = mycrms_editable_lead_from_post('mycrms_visit_outcome');
    $back = 'leads/' . $lead->id;
    $op = mycrms_request_key($_POST, 'op'); $feedback = mycrms_request_textarea($_POST, 'feedback');
    if ($lead->stage !== 'site_visit_scheduled') { mycrms_back($back, 'This lead has no scheduled visit.', true); }
    if ($op === 'reschedule') {
        $time = mycrms_clean_dt(mycrms_request_text($_POST, 'new_time'));
        $err = $time ? mycrms_reschedule_visit($lead, $time) : 'Pick the new visit time.';
        $msg = 'Visit rescheduled.';
    } elseif ($op === 'done') {
        $err = mycrms_can_use_stage('site_visit_done') ? mycrms_apply_stage($lead, 'site_visit_done', '', null, null) : 'You cannot mark visits done.';
        $msg = 'Site visit marked done.';
    } elseif ($op === 'noshow') {
        $due = date('Y-m-d', strtotime('+1 day', current_time('timestamp'))) . ' 11:00:00';
        if (mycrms_is_future($lead->site_visit_at)) { $err = 'The visit time has not passed yet.'; }
        else { $err = mycrms_can_use_stage('follow_up') ? mycrms_apply_stage($lead, 'follow_up', '', $due, null) : 'You cannot record a no-show.'; }
        if (!$err) {
            mycrms_log_activity((int) $lead->id, 'visit', 'Site visit: no-show', 'Visit time: ' . mycrms_dt($lead->site_visit_at) . '. Follow-up set for ' . mycrms_dt($due));
            do_action('mycrms_event', 'site_visit_no_show', (int) $lead->id, ['event_key'=>'visit_noshow_' . $lead->id . '_' . strtotime((string) $lead->site_visit_at)]);
        }
        $msg = 'No-show recorded. Follow-up set for tomorrow 11 am.';
    } else { $err = 'Unknown visit action.'; $msg = ''; }
    if (!$err && $feedback !== '') {
        $entry = date_i18n('d M Y', current_time('timestamp')) . ': ' . $feedback;
        $wpdb->update(mycrms_table('leads'), ['visit_feedback'=>trim($entry . "\n" . (string) $lead->visit_feedback), 'updated_at'=>mycrms_now()], ['id'=>$lead->id]);
        mycrms_log_activity((int) $lead->id, 'visit', 'Visit feedback', $feedback);
    }
    mycrms_back($back, $err ?: $msg, (bool) $err);
});

add_action('mycrms_lead_actions', function ($lead) {
    if (($lead->stage ?? '') === 'site_visit_scheduled') { echo '<hr><h3>Site Visit</h3>'; mycrms_visit_actions($lead); }
    mycrms_render_booking($lead);
});

/* ---------- Source ROI (Reports) ---------- */

/** $where_sql/$args are the Reports page's own scoped, filtered lead conditions. */
function mycrms_report_source_roi(string $where_sql, array $args): void {
    global $wpdb;
    $won_in = mycrms_sql_stages(mycrms_won_stages());
    $rows = $wpdb->get_results($wpdb->prepare("SELECT source, COUNT(*) leads, SUM(site_visit_done_at IS NOT NULL) visits, SUM(stage IN ($won_in)) bookings,"
        . " SUM(IF(stage IN ($won_in), deal_value, 0)) value FROM " . mycrms_table('leads') . " WHERE $where_sql GROUP BY source ORDER BY value DESC, bookings DESC, leads DESC", $args));
    $money = !mycrms_is_caller();
    echo '<section class="card"><h2>Source ROI</h2>';
    if (!$rows) { echo '<p class="muted">No data available.</p></section>'; return; }
    $conv = []; $value = [];
    foreach ($rows as $r) {
        $name = mycrms_sources()[$r->source] ?? $r->source;
        $conv[] = [$name, round($r->bookings * 100 / max(1, $r->leads), 1)];
        $value[] = [$name, (float) $r->value];
    }
    echo '<div class="mc-pair">';
    if ($money) { echo '<div><h3>Booked value by source</h3>' . mycrms_chart_bars($value, 'Booked value by source', ['money'=>true, 'sort'=>true, 'empty'=>'No booked value in this period.']) . '</div>'; }
    echo '<div><h3>Conversion by source</h3>' . mycrms_chart_bars($conv, 'Conversion by source', ['percent'=>true, 'sort'=>true, 'empty'=>'No bookings in this period.']) . '</div></div>';
    echo '<div class="table-wrap"><table class="table"><thead><tr><th>Source</th><th>Leads</th><th>Visits</th><th>Bookings</th><th>Conversion</th>' . ($money ? '<th>Booked value</th><th>Value per lead</th>' : '') . '</tr></thead><tbody>';
    foreach ($rows as $r) {
        $cells = ['Source'=>mycrms_sources()[$r->source] ?? $r->source, 'Leads'=>(int) $r->leads, 'Visits'=>(int) $r->visits, 'Bookings'=>(int) $r->bookings,
            'Conversion'=>round($r->bookings * 100 / max(1, $r->leads), 1) . '%'];
        if ($money) { $cells['Booked value'] = mycrms_money($r->value); $cells['Value per lead'] = mycrms_money($r->value / max(1, $r->leads)); }
        echo '<tr>';
        foreach ($cells as $label => $val) { echo '<td data-label="' . esc_attr($label) . '">' . esc_html((string) $val) . '</td>'; }
        echo '</tr>';
    }
    echo '</tbody></table></div></section>';
}
