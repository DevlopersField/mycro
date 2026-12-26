<?php
/**
 * Dashboard "Today" list, Owner getting-started checklist and menu grouping.
 * Read-only: every button links to screens and handlers that do their own permission checks.
 */
if (!defined('ABSPATH')) { exit; }

/* ---------------- Menu order and groups ---------------- */

/** Heading => menu keys, in the order shown under "More". Unknown (new) screens go under Settings. */
function mycrms_nav_groups(): array {
    return [
        'Work'=>['dashboard','leads','follow-ups','site-visits','whatsapp','chatbot','whatsapp-alerts','pipeline','pipelines','properties','projects','untouched','calls'],
        'Grow'=>['reports','targets','forms','campaigns','automations'],
        'Settings'=>['import','team','integrations','lead-sources','messages','call-app','settings','access'],
        'Help'=>['guide','profile'],
    ];
}
function mycrms_nav_group(string $key): string {
    $key = $key === '' ? 'dashboard' : $key;
    foreach (mycrms_nav_groups() as $heading => $keys) { if (in_array($key, $keys, true)) { return $heading; } }
    return 'Settings';
}
/** Daily screens first, then work, growth, settings and help. */
function mycrms_nav_sort(array $menu): array {
    $order = array_merge(...array_values(mycrms_nav_groups()));
    $rank = static function (array $item) use ($order): int {
        $i = array_search($item[0] === '' ? 'dashboard' : $item[0], $order, true);
        if ($i === false) { $i = array_search('access', $order, true); }
        return (int) $i;
    };
    usort($menu, static fn($a, $b) => $rank($a) <=> $rank($b));
    return $menu;
}
/** Prints menu items with a small heading wherever the group changes. */
function mycrms_nav_render(array $items, callable $link): void {
    $last = '';
    foreach (mycrms_nav_sort($items) as $item) {
        $group = mycrms_nav_group($item[0]);
        if ($group !== $last) { echo '<span class="nav-group">' . esc_html($group) . '</span>'; $last = $group; }
        $link($item);
    }
}

/* ---------------- Today ---------------- */

/** Open New/Assigned leads that nobody has called or messaged yet and that have nothing scheduled in the lists above. */
function mycrms_today_new(array $skip_ids, int $limit): array {
    global $wpdb;
    [$where, $args] = mycrms_scope_where('l');
    $sql = ' FROM ' . mycrms_table('leads') . " l WHERE $where AND l.archived=0 AND l.stage IN (" . mycrms_sql_stages(mycrms_fresh_stages()) . ')'
        . ' AND NOT EXISTS (SELECT 1 FROM ' . mycrms_table('calls') . ' c WHERE c.lead_id=l.id AND ' . mycrms_speed_call_where('c') . ')'
        . ' AND NOT EXISTS (SELECT 1 FROM ' . mycrms_table('activities') . ' a WHERE a.lead_id=l.id AND ' . mycrms_speed_contact_where('a') . ')';
    if ($skip_ids) {
        $sql .= ' AND l.id NOT IN (' . implode(',', array_fill(0, count($skip_ids), '%d')) . ')';
        $args = array_merge($args, $skip_ids);
    }
    $count = 'SELECT COUNT(*)' . $sql;
    $total = (int) $wpdb->get_var($args ? $wpdb->prepare($count, $args) : $count);
    if (!$total) { return [[], 0]; }
    $args[] = $limit;
    $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT l.*, l.created_at item_at, 'New lead' item_kind" . $sql . ' ORDER BY l.created_at DESC LIMIT %d', $args));
    return [$rows, $total];
}

/** group => [title, rows, total, "view all" route, route args] */
function mycrms_today_groups(int $limit = 8): array {
    global $wpdb;
    $today = current_time('Y-m-d');
    [$where, $args] = mycrms_scope_where('l');
    $groups = []; $seen = [];
    // Follow-ups and visits are staff work: a Channel Partner does not see them.
    $work = mycrms_level() === 5 ? [] : ['overdue'=>['Overdue follow-ups','f.due_at < %s'], 'today'=>['Follow-ups due today','f.due_at >= %s AND f.due_at < %s']];
    foreach ($work as $key => $def) {
        [$from, $f_args] = mycrms_followup_from();
        $f_extra = $key === 'overdue' ? [current_time('mysql')] : [current_time('mysql'), date('Y-m-d', strtotime($today . ' +1 day')) . ' 00:00:00'];
        $f_args = array_merge($f_args, $f_extra);
        $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT l.*, f.due_at item_at, 'Follow-up' item_kind" . $from . ' AND ' . $def[1] . ' ORDER BY f.due_at ASC LIMIT %d', array_merge($f_args, [$limit])));
        $total = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*)' . $from . ' AND ' . $def[1], $f_args));
        foreach ($rows as $r) { $seen[] = (int) $r->id; }
        $groups[$key] = [$def[0], $rows, $total, 'follow-ups', ['tab'=>$key]];
    }
    // Site visits have their own group: today's and the missed ones, oldest first.
    if (mycrms_level() !== 5) {
        $visit_from = ' FROM ' . mycrms_table('leads') . " l WHERE $where AND l.archived=0 AND l.stage='site_visit_scheduled' AND DATE(l.site_visit_at) <= %s";
        $v_args = array_merge($args, [$today]);
        $visits = (array) $wpdb->get_results($wpdb->prepare("SELECT l.*, l.site_visit_at item_at, 'Visit' item_kind" . $visit_from . ' ORDER BY l.site_visit_at ASC LIMIT %d', array_merge($v_args, [$limit])));
        $visit_total = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*)' . $visit_from, $v_args));
        foreach ($visits as $r) { $seen[] = (int) $r->id; }
        $groups['visits'] = ['Site visits today and missed', $visits, $visit_total, 'site-visits', ['tab'=>'all']];
    }
    if (mycrms_level() !== 5 && !mycrms_module_denied('untouched')) {
        [$rows, $total] = mycrms_today_new(array_values(array_unique($seen)), $limit);
        $groups['new'] = ['New, not contacted yet', $rows, $total, 'untouched', []];
    }
    return $groups;
}

function mycrms_today_row($lead): void {
    $url = mycrms_url('leads/' . $lead->id);
    $late = $lead->item_kind !== 'New lead' && strtotime((string) $lead->item_at) < current_time('timestamp');
    $when = $lead->item_kind === 'New lead' ? 'Added ' . mycrms_dt($lead->item_at) : $lead->item_kind . ': ' . mycrms_dt($lead->item_at);
    echo '<div class="list-row today-row"><div><a href="' . esc_url($url) . '"><strong>' . esc_html(mycrms_person_name($lead->name)) . '</strong></a> ' . mycrms_stage_badge($lead->stage)
        . ($lead->item_kind === 'Visit' ? mycrms_visit_badge($lead) : '')
        . '<small class="' . ($late ? 'danger' : 'muted') . '">' . esc_html(mycrms_join([$when, mycrms_level() <= 3 ? mycrms_user_name((int) $lead->assigned_to) : ''])) . '</small></div>';
    echo '<div class="row-actions">';
    if (mycrms_can_edit_lead($lead)) {
        if (mycrms_is_opted_out($lead)) { echo '<span class="badge stage-rejected">Opted out</span>'; }
        else {
            echo '<a class="btn btn-small" href="tel:' . esc_attr(preg_replace('/[^0-9+]/', '', (string) $lead->phone)) . '">Call</a>';
            if (!mycrms_cap_denied('whatsapp')) {
                if (mycrms_can_whatsapp($lead)) {
                    $template = ['Visit'=>'site_visit','Follow-up'=>'follow_up'][$lead->item_kind] ?? 'welcome';
                    echo '<a class="btn btn-small btn-wa" target="_blank" rel="noopener" href="' . esc_url(mycrms_whatsapp_link($lead, $template)) . '">WhatsApp</a>';
                } else {
                    // No recorded consent: send them to the lead to record it rather than hiding why the button is missing.
                    echo '<a class="btn btn-small btn-ghost today-wa-off" href="' . esc_url($url) . '" title="' . esc_attr('WhatsApp: ' . mycrms_consent_label($lead)) . '">No WhatsApp consent</a>';
                }
            }
        }
        echo '<a class="btn btn-small btn-ghost" href="' . esc_url($url . '#quick-log') . '">Update</a>';
    }
    echo '</div></div>';
}

function mycrms_render_today(): void {
    $groups = mycrms_today_groups();
    $total = array_sum(array_column($groups, 2));
    echo '<section class="card today-card" id="today"><div class="today-head"><h2>Today</h2>';
    foreach ($groups as $key => $g) {
        if ($g[2]) { echo '<a class="today-chip is-' . esc_attr($key) . '" href="#today-' . esc_attr($key) . '"><b>' . (int) $g[2] . '</b> ' . esc_html(['overdue'=>'overdue','today'=>'due today','visits'=>$g[2] === 1 ? 'site visit' : 'site visits','new'=>'new'][$key] ?? strtolower($g[0])) . '</a>'; }
    }
    // Unread notifications sit in the same strip as the work counts.
    global $wpdb;
    $unread = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . mycrms_table('notifications') . ' WHERE user_id=%d AND is_read=0', get_current_user_id()));
    if ($unread) { echo '<a class="today-chip is-unread" href="' . esc_url(mycrms_url('notifications')) . '"><b>' . $unread . '</b> unread</a>'; }
    echo '</div>';
    if (!$total) {
        echo '<p class="today-clear">' . mycrms_icon('check') . ' All clear. Nothing needs you right now.</p>';
        if (!mycrms_module_denied('leads')) { echo '<p><a class="btn" href="' . esc_url(mycrms_url('leads/new')) . '">Add Lead</a></p>'; }
        echo '</section>';
        return;
    }
    foreach ($groups as $key => $g) {
        [$title, $rows, $count, $route, $route_args] = $g;
        if (!$count) { continue; }
        echo '<div class="today-group is-' . esc_attr($key) . '" id="today-' . esc_attr($key) . '"><h3>' . esc_html($title) . ' <span>' . (int) $count . '</span></h3>';
        foreach ($rows as $lead) { mycrms_today_row($lead); }
        if ($count > count($rows) && !mycrms_module_denied($route) && !(mycrms_level() === 5)) {
            echo '<a class="today-more" href="' . esc_url(mycrms_url($route, $route_args)) . '">View all ' . (int) $count . '</a>';
        }
        echo '</div>';
    }
    echo '</section>';
}

/* ---------------- Getting started (Owner) ---------------- */

/** [done, label, button, route, module] — each step ticks itself from real data. */
function mycrms_start_steps(): array {
    global $wpdb;
    $s = mycrms_settings();
    $has = static fn(string $table, string $cond = '1=1'): bool => (bool) $wpdb->get_var('SELECT 1 FROM ' . mycrms_table($table) . " WHERE $cond LIMIT 1");
    $sources = false;
    foreach ((array) (mycrms_intake_config()['keys'] ?? []) as $k) { if (!empty($k['hash'])) { $sources = true; } }
    return [
        [$s['app_name'] !== 'MyCRM' || mycrms_company_logo_url() !== '', 'Add your company name or logo', 'Set up', 'settings', 'settings'],
        [$has('leads'), 'Add your first lead', 'Add Lead', 'leads/new', 'leads'],
        [(bool) get_users(['role__in'=>['crm_manager','crm_team_leader','crm_sales','crm_channel_partner'],'number'=>1,'fields'=>'ID']), 'Add your team', 'Add member', 'team', 'team'],
        [$s['whatsapp_business_number'] !== '' || $s['whatsapp_connection_status'] === 'connected', 'Set up WhatsApp', 'Set up', 'whatsapp-setup', 'settings'],
        [$has('devices', "status='active'"), 'Connect a phone for call logging', 'Connect', 'call-app', 'call-app'],
        [$has('calls'), 'Log your first call', 'Open leads', 'leads', 'leads'],
        [$sources, 'Get leads in automatically (optional)', 'Lead Sources', 'lead-sources', 'lead-sources'],
    ];
}

function mycrms_render_getting_started(): void {
    if (mycrms_level() !== 1) { return; }
    $steps = array_values(array_filter(mycrms_start_steps(), static fn($s) => !mycrms_module_denied($s[4])));
    $done = count(array_filter($steps, static fn($s) => $s[0]));
    if (!$steps || $done === count($steps)) { return; }
    usort($steps, static fn($a, $b) => (int) $a[0] <=> (int) $b[0]); // next step on top
    echo '<details class="card start-card" open><summary><h2>Getting started</h2><span class="start-count">' . $done . ' of ' . count($steps) . ' done</span></summary>'
        . '<progress max="' . count($steps) . '" value="' . $done . '" aria-label="Setup progress"></progress><ul>';
    $next = true;
    foreach ($steps as [$ok, $label, $button, $route]) {
        echo '<li class="' . ($ok ? 'is-done' : '') . '"><span class="start-tick">' . ($ok ? mycrms_icon('check') . '<span class="sr-only">Done:</span>' : '') . '</span><span class="start-label">' . esc_html($label) . '</span>';
        if (!$ok) { echo '<a class="btn btn-small' . ($next ? '' : ' btn-ghost') . '" href="' . esc_url(mycrms_url($route)) . '">' . esc_html($button) . '</a>'; $next = false; }
        echo '</li>';
    }
    echo '</ul></details>';
    // Runs right after the card, so a collapsed one never flashes open. The choice is kept in this browser.
    echo '<script>(function(d){var k="mycrmStartClosed";try{if(localStorage.getItem(k)==="1")d.open=false;}catch(e){}'
        . 'd.addEventListener("toggle",function(){try{localStorage.setItem(k,d.open?"0":"1");}catch(e){}});})(document.currentScript.previousElementSibling);</script>';
}
