<?php
/**
 * Reports: quick periods, day / week / month breakdown and comparison with the previous period.
 * Numbers here are counted by the date the thing happened (lead created, call made, visit done, booking made).
 */
if (!defined('ABSPATH')) { exit; }

/** Quick period buttons: key => [label, from, to, group]. Weeks start on Monday. */
function mycrms_report_presets(): array {
    $today = new DateTimeImmutable(current_time('Y-m-d'));
    $week = $today->modify('-' . ((int) $today->format('N') - 1) . ' days');
    $month = $today->modify('first day of this month');
    $f = fn(DateTimeImmutable $d) => $d->format('Y-m-d');
    return [
        'today' => ['Today', $f($today), $f($today), 'day'],
        'yesterday' => ['Yesterday', $f($today->modify('-1 day')), $f($today->modify('-1 day')), 'day'],
        'week' => ['This week', $f($week), $f($today), 'day'],
        'last_week' => ['Last week', $f($week->modify('-7 days')), $f($week->modify('-1 day')), 'day'],
        'month' => ['This month', $f($month), $f($today), 'day'],
        'last_month' => ['Last month', $f($month->modify('-1 month')), $f($month->modify('-1 day')), 'week'],
        'year' => ['This year', $today->format('Y') . '-01-01', $f($today), 'month'],
    ];
}

/** The chosen grouping, made coarser when the range would give an unreadable number of rows. */
function mycrms_report_group(string $asked, string $from, string $to): string {
    $days = (int) (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days + 1;
    if (!in_array($asked, ['day', 'week', 'month'], true)) { $asked = $days <= 31 ? 'day' : ($days <= 120 ? 'week' : 'month'); }
    if ($asked === 'day' && $days > 92) { $asked = 'week'; }
    if ($asked === 'week' && $days > 731) { $asked = 'month'; }
    return $asked;
}

/** The period just before. A month-to-date or whole month compares with the month before it; a week-to-date with the same weekdays a week earlier. */
function mycrms_report_previous(string $from, string $to): array {
    $a = new DateTimeImmutable($from); $b = new DateTimeImmutable($to);
    // A single day ("Today" on the 1st) is not a month-to-date: it compares with the day before.
    if ($from !== $to && $a->format('d') === '01' && $a->format('Y-m') === $b->format('Y-m')) {
        $start = $a->modify('-1 month');
        $whole = $b->format('d') === $b->format('t');
        $day = $whole ? (int) $start->format('t') : min((int) $b->format('d'), (int) $start->format('t'));
        return [$start->format('Y-m-d'), $start->format('Y-m-') . str_pad((string) $day, 2, '0', STR_PAD_LEFT)];
    }
    $days = (int) $a->diff($b)->days + 1;
    if ($days > 1 && $days < 7 && $a->format('N') === '1') {
        return [$a->modify('-7 days')->format('Y-m-d'), $b->modify('-7 days')->format('Y-m-d')];
    }
    return [$a->modify('-' . $days . ' days')->format('Y-m-d'), $a->modify('-1 day')->format('Y-m-d')];
}

/**
 * Activity per calendar day, limited to what this user may see and to the report filters.
 * Returns ['Y-m-d' => ['leads','calls','connected','visits','bookings','value']].
 */
function mycrms_report_daily(string $from, string $to, array $filters): array {
    global $wpdb;
    $start = $from . ' 00:00:00';
    $end = (new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
    $leads = mycrms_table('leads');
    $level = mycrms_level();
    $user = $level <= 3 ? (int) $filters['user_id'] : 0;
    $blank = ['leads' => 0, 'calls' => 0, 'connected' => 0, 'visits' => 0, 'bookings' => 0, 'value' => 0.0];
    $out = [];

    // One query per metric; the same lead scope and filters apply to each.
    $run = function (string $select, string $join, string $date, string $user_col, bool $own_only = false, string $extra = '') use ($wpdb, $leads, $level, $user, $filters, $start, $end) {
        [$where, $args] = mycrms_scope_where('l');
        $conds = [$where, "$date>=%s", "$date<%s"];
        array_push($args, $start, $end);
        if ($user > 0) { $conds[] = "$user_col=%d"; $args[] = $user; }
        if ($own_only && $level === 4) { $conds[] = "$user_col=%d"; $args[] = get_current_user_id(); }
        if ($level <= 2 && (int) $filters['team_id'] > 0) { $conds[] = 'l.team_id=%d'; $args[] = (int) $filters['team_id']; }
        if (isset(mycrms_sources()[$filters['source']])) { $conds[] = 'l.source=%s'; $args[] = $filters['source']; }
        if (!empty($filters['pipeline'])) { $conds[] = 'l.stage IN (' . mycrms_sql_stages(array_keys(mycrms_pipeline_stages((string) $filters['pipeline']))) . ')'; }
        if ($extra !== '') { $conds[] = $extra; }
        $from_sql = $join !== '' ? $join : "$leads l";
        return (array) $wpdb->get_results($wpdb->prepare(
            "SELECT DATE($date) d, $select FROM $from_sql WHERE " . implode(' AND ', $conds) . " GROUP BY DATE($date)", $args));
    };
    $add = function (array $rows, array $keys) use (&$out, $blank) {
        foreach ($rows as $r) {
            if (!isset($out[$r->d])) { $out[$r->d] = $blank; }
            foreach ($keys as $k) { $out[$r->d][$k] += $k === 'value' ? (float) $r->$k : (int) $r->$k; }
        }
    };
    $connected = "'" . implode("','", mycrms_connected_dispositions()) . "'";
    $calls = mycrms_table('calls') . " c JOIN $leads l ON l.id=c.lead_id";
    $add($run('COUNT(*) leads', '', 'l.created_at', 'l.assigned_to'), ['leads']);
    $add($run("COUNT(*) calls, SUM(c.disposition IN ($connected)) connected", $calls, 'c.called_at', 'c.user_id', true, mycrms_speed_call_where('c')), ['calls', 'connected']);
    $add($run('COUNT(*) visits', '', 'l.site_visit_done_at', 'l.site_visit_done_by'), ['visits']);
    $add($run('COUNT(*) bookings, COALESCE(SUM(l.deal_value),0) value', '', 'l.booked_at', 'l.assigned_to'), ['bookings', 'value']);
    return $out;
}

/** Sum the days into day, week (Monday) or month buckets. Empty periods stay in as zeros. */
function mycrms_report_buckets(array $daily, string $from, string $to, string $group): array {
    $blank = ['leads' => 0, 'calls' => 0, 'connected' => 0, 'visits' => 0, 'bookings' => 0, 'value' => 0.0];
    $buckets = [];
    $end = new DateTimeImmutable($to);
    for ($d = new DateTimeImmutable($from); $d <= $end; $d = $d->modify('+1 day')) {
        $key = $group === 'month' ? $d->format('Y-m') : ($group === 'week' ? $d->format('o-W') : $d->format('Y-m-d'));
        if (!isset($buckets[$key])) { $buckets[$key] = ['first' => $d, 'last' => $d] + $blank; }
        $buckets[$key]['last'] = $d;
        foreach ($daily[$d->format('Y-m-d')] ?? [] as $k => $v) { $buckets[$key][$k] += $v; }
    }
    foreach ($buckets as &$b) {
        $first = $b['first']->getTimestamp(); $last = $b['last']->getTimestamp();
        if ($group === 'month') {
            $b['label'] = gmdate('M Y', $first); $b['tick'] = gmdate('M', $first);
        } elseif ($group === 'week') {
            $b['label'] = gmdate('j M', $first) . ($first !== $last ? ' – ' . gmdate('j M', $last) : ''); $b['tick'] = gmdate('j M', $first);
        } else {
            $b['label'] = gmdate('D, j M', $first); $b['tick'] = gmdate('j M', $first);
        }
    }
    unset($b);
    return array_values($buckets);
}

function mycrms_report_total(array $daily): array {
    $t = ['leads' => 0, 'calls' => 0, 'connected' => 0, 'visits' => 0, 'bookings' => 0, 'value' => 0.0];
    foreach ($daily as $day) { foreach ($t as $k => $v) { $t[$k] += $day[$k]; } }
    return $t;
}

/** Quick period buttons above the filter form. Other filters are kept. */
function mycrms_report_period_bar(string $from, string $to, array $filters): void {
    echo '<nav class="rp-chips" aria-label="Report period">';
    foreach (mycrms_report_presets() as [$label, $a, $b, $group]) {
        $on = $a === $from && $b === $to;
        $url = add_query_arg(array_filter(['from' => $a, 'to' => $b, 'group' => $group] + $filters), mycrms_url('reports'));
        // Two buttons can cover the same dates (on a Monday "Today" equals "This week"): mark only the first.
        static $marked = false;
        $current = $on && !$marked; if ($current) { $marked = true; }
        echo '<a href="' . esc_url($url) . '"' . ($current ? ' class="is-on" aria-current="page"' : '') . '>' . esc_html($label) . '</a>';
    }
    echo '</nav>';
}

/** Activity totals with change from the previous period, a chart and a table by day, week or month. */
function mycrms_report_activity(string $from, string $to, string $group, array $filters): void {
    $daily = mycrms_report_daily($from, $to, $filters);
    [$pf, $pt] = mycrms_report_previous($from, $to);
    $now = mycrms_report_total($daily);
    $before = mycrms_report_total(mycrms_report_daily($pf, $pt, $filters));
    $hide = mycrms_is_caller();
    $day = fn(string $d) => gmdate('j M Y', strtotime($d . ' UTC'));
    $metrics = ['leads' => 'New Leads', 'calls' => 'Calls', 'connected' => 'Connected', 'visits' => 'Visits Done', 'bookings' => 'Bookings', 'value' => 'Booking Value'];

    echo '<h2 class="rp-title">Activity, ' . esc_html($from === $to ? $day($from) : $day($from) . ' to ' . $day($to)) . '</h2>'
        . '<p class="muted">Compared with ' . esc_html($pf === $pt ? $day($pf) : $day($pf) . ' to ' . $day($pt)) . '.</p><div class="kpi-grid rp-kpis">';
    foreach ($metrics as $k => $label) {
        if ($k === 'value' && $hide) { continue; }
        $diff = $now[$k] - $before[$k];
        $text = $k === 'value' ? mycrms_money((float) $now[$k]) : number_format($now[$k]);
        $change = !$diff ? 'No change' : ($diff > 0 ? '▲ ' : '▼ ') . ($k === 'value' ? mycrms_money((float) abs($diff)) : number_format(abs($diff)));
        echo '<div class="kpi"><span>' . esc_html($label) . '</span><strong>' . esc_html($text) . '</strong>'
            . '<small class="rp-delta' . ($diff > 0 ? ' is-up' : ($diff < 0 ? ' is-down' : '')) . '">' . esc_html($change) . '</small></div>';
    }
    echo '</div>';

    $buckets = mycrms_report_buckets($daily, $from, $to, $group);
    $names = ['day' => 'Daily', 'week' => 'Weekly', 'month' => 'Monthly'];
    $keep = array_filter(['from' => $from, 'to' => $to] + $filters);
    echo '<section class="card"><div class="rp-head"><h2>' . esc_html($names[$group]) . ' breakdown</h2><nav class="rp-chips" aria-label="Group by">';
    foreach (['day' => 'Day', 'week' => 'Week', 'month' => 'Month'] as $g => $label) {
        $allowed = mycrms_report_group($g, $from, $to) === $g;
        if ($allowed) {
            echo '<a href="' . esc_url(add_query_arg($keep + ['group' => $g], mycrms_url('reports'))) . '"' . ($g === $group ? ' class="is-on" aria-current="page"' : '') . '>' . esc_html($label) . '</a>';
        }
    }
    echo '</nav></div>';
    if (count($buckets) > 1) {
        echo '<div class="grid-2">';
        foreach (['leads' => 'New lead', 'calls' => 'Call'] as $k => $unit) {
            echo '<div><h3>' . esc_html($unit . 's') . '</h3>' . mycrms_chart_columns(array_column($buckets, $k), array_column($buckets, 'tick'),
                $names[$group] . ' ' . strtolower($unit) . 's', strtolower($unit), array_column($buckets, 'label'), $group) . '</div>';
        }
        echo '</div>';
    }
    $cell = fn(string $k, $v) => $k === 'value' ? ($v > 0 ? mycrms_money((float) $v) : '—') : number_format($v);
    echo '<div class="table-wrap"><table class="table rp-table"><thead><tr><th>' . esc_html(ucfirst($group)) . '</th>';
    foreach ($metrics as $k => $label) { if (!($k === 'value' && $hide)) { echo '<th>' . esc_html($label) . '</th>'; } }
    echo '</tr></thead><tbody>';
    // Newest first: the latest day is what gets checked most.
    foreach (array_reverse($buckets) as $b) {
        echo '<tr><td><strong>' . esc_html($b['label']) . '</strong></td>';
        foreach ($metrics as $k => $label) {
            if (!($k === 'value' && $hide)) { echo '<td data-label="' . esc_attr($label) . '">' . esc_html($cell($k, $b[$k])) . '</td>'; }
        }
        echo '</tr>';
    }
    echo '</tbody><tfoot><tr><th>Total</th>';
    foreach ($metrics as $k => $label) { if (!($k === 'value' && $hide)) { echo '<th data-label="' . esc_attr($label) . '">' . esc_html($cell($k, $now[$k])) . '</th>'; } }
    echo '</tr></tfoot></table></div></section>';
}

/** The same breakdown as extra CSV rows. */
function mycrms_report_csv_rows(string $from, string $to, string $group, array $filters): array {
    $rows = [[], ['Activity by ' . $group, 'New Leads', 'Calls', 'Connected', 'Visits Done', 'Bookings', 'Booking Value']];
    foreach (mycrms_report_buckets(mycrms_report_daily($from, $to, $filters), $from, $to, $group) as $b) {
        $rows[] = [$b['label'], $b['leads'], $b['calls'], $b['connected'], $b['visits'], $b['bookings'], $b['value']];
    }
    return $rows;
}
