<?php
/**
 * Chart renderers: plain HTML + CSS (assets/css/charts.css), tooltips in assets/js/charts.js.
 * Every value is printed in the markup, so charts stay readable without JavaScript.
 */
if (!defined('ABSPATH')) { exit; }

/** Lakh / Crore rupees for charts: unlike mycrms_money(), zero is a real value here. */
function mycrms_chart_money($v): string {
    return (float) $v > 0 ? mycrms_money($v) : '₹0';
}
function mycrms_chart_empty(string $text): string {
    return '<div class="mc-empty"><span class="mc-empty-art" aria-hidden="true"><i></i><i></i><i></i></span><p>' . esc_html($text) . '</p></div>';
}
/** Attributes for a mark that shows a tooltip on hover, tap and keyboard focus. */
function mycrms_chart_tip(string $tip): string {
    return ' data-tip="' . esc_attr($tip) . '" tabindex="0"';
}
function mycrms_chart_legend(array $items): string {
    $html = '<ul class="mc-legend">';
    foreach ($items as $class => $label) { $html .= '<li><i class="mc-key ' . esc_attr($class) . '" aria-hidden="true"></i>' . esc_html($label) . '</li>'; }
    return $html . '</ul>';
}

/**
 * Horizontal bars for comparing categories. Rows are [label, value].
 * Options: money, percent, share (add % of total), sort, empty.
 */
function mycrms_chart_bars(array $rows, string $title, array $o = []): string {
    $o += ['money'=>false, 'percent'=>false, 'share'=>false, 'sort'=>false, 'max'=>0, 'empty'=>'No data for this period yet.'];
    $values = array_map(fn($r) => (float) $r[1], $rows);
    if (!$values || max($values) <= 0) { return mycrms_chart_empty($o['empty']); }
    if ($o['sort']) { usort($rows, fn($a, $b) => (float) $b[1] <=> (float) $a[1]); }
    $max = max(max($values), (float) $o['max']); $total = array_sum($values);
    $html = '<ul class="mc-bars" aria-label="' . esc_attr($title) . '">';
    foreach ($rows as $row) {
        $v = (float) $row[1];
        $text = $o['money'] ? mycrms_chart_money($v) : ($o['percent'] ? round($v, 1) . '%' : number_format($v));
        $share = $o['share'] ? round($v * 100 / $total, 1) . '%' : '';
        $html .= '<li' . mycrms_chart_tip($row[0] . "\n" . $text . ($share !== '' ? ' · ' . $share . ' of total' : '')) . '>'
            . '<span class="mc-name">' . esc_html((string) $row[0]) . '</span>'
            . '<span class="mc-val"><b>' . esc_html($text) . '</b>' . ($share !== '' ? ' <small>' . esc_html($share) . '</small>' : '') . '</span>'
            . '<span class="mc-track" aria-hidden="true">' . ($v > 0 ? '<i style="width:' . round($v * 100 / $max, 2) . '%"></i>' : '') . '</span></li>';
    }
    return $html . '</ul>';
}

/** Columns for counts over days. $tips are the full date labels, $labels the short axis labels. */
function mycrms_chart_columns(array $values, array $labels, string $title, string $unit, array $tips = [], string $per = 'day'): string {
    $n = count($values);
    if (!$n || max($values) <= 0) { return mycrms_chart_empty('No ' . $unit . 's in these ' . $n . ' ' . $per . 's.'); }
    $peak = max($values);
    // Round the axis top to an even "nice" number so the middle gridline is a whole count.
    $step = 2;
    foreach ([1, 2, 5, 10, 20, 25, 50, 100, 200, 250, 500, 1000, 2000, 2500, 5000, 10000, 25000, 50000] as $s) {
        $step = $s; if ($s * 2 >= $peak) { break; }
    }
    $top = max(2, (int) ceil($peak / $step) * $step); if ($top % 2) { $top++; }
    $peak_at = array_search($peak, $values);
    $total = array_sum($values);
    $every = $n > 7 ? (int) ceil(($n - 1) / 3) : 1;
    $html = '<figure class="mc-cols' . ($n > 7 ? ' is-dense' : '') . '"><figcaption class="mc-summary"><b>' . esc_html(number_format($total)) . '</b> '
        . esc_html($unit . ($total == 1 ? '' : 's')) . ' · ' . esc_html(number_format($total / $n, 1)) . ' a ' . esc_html($per) . ' on average</figcaption>'
        . '<div class="mc-plot" role="group" aria-label="' . esc_attr($title) . '">'
        . '<div class="mc-axis" aria-hidden="true"><span>' . esc_html(number_format($top)) . '</span><span>' . esc_html(number_format($top / 2)) . '</span><span>0</span></div>'
        . '<div class="mc-area">';
    foreach (array_values($values) as $i => $v) {
        $full = (string) ($tips[$i] ?? $labels[$i]);
        $direct = $n <= 7 || $i === $peak_at || $i === $n - 1;
        // Last and first always show; the ones between are spaced so they never touch.
        $tick = $every === 1 || $i === 0 || $i === $n - 1 || ($i % $every === 0 && $n - 1 - $i >= $every / 2 + 1);
        $html .= '<div class="mc-col"' . mycrms_chart_tip($full . "\n" . number_format($v) . ' ' . $unit . ($v == 1 ? '' : 's'))
            . ' aria-label="' . esc_attr($full . ': ' . $v . ' ' . $unit . ($v == 1 ? '' : 's')) . '" role="img">'
            . '<span class="mc-stem" style="height:' . round($v * 100 / $top, 2) . '%">' . ($direct && $v > 0 ? '<b>' . esc_html(number_format($v)) . '</b>' : '') . '</span>'
            . ($tick ? '<span class="mc-tick" aria-hidden="true">' . esc_html((string) $labels[$i]) . '</span>' : '') . '</div>';
    }
    return $html . '</div></div></figure>';
}

/** Sales funnel: how many leads reached each pipeline stage, and how many sit there now. */
function mycrms_chart_funnel(array $counts, string $pid = ''): string {
    if (!isset(mycrms_pipelines()[$pid])) { $pid = mycrms_default_pipeline_id(); }
    $stages = mycrms_pipeline_stages($pid);
    if (count(mycrms_pipelines()) > 1) { $counts = array_intersect_key($counts, $stages); } // other pipelines' leads are not in this funnel
    $total = array_sum($counts);
    if (!$total) { return mycrms_chart_empty('No leads in this view yet.'); }
    // Open and Won stages in board order. Lost stages and the built-in Nurture stage are shown below as outside.
    $pipeline = array_values(array_filter(array_keys($stages), static fn($k) => $k !== 'nurture' && !mycrms_is_lost_stage((string) $k)));
    $reached = []; $running = 0;
    foreach (array_reverse($pipeline) as $key) { $running += $counts[$key] ?? 0; $reached[$key] = $running; }
    $base = max(1, $reached[$pipeline[0] ?? ''] ?? 0);
    $html = mycrms_chart_legend(['is-solid'=>'In this stage now', 'is-soft'=>'Now further on'])
        . '<ol class="mc-funnel" aria-label="Lead funnel">';
    foreach ($pipeline as $pos => $key) {
        $label = $stages[$key] ?? $key; $here = $counts[$key] ?? 0; $all = $reached[$key];
        $prev = $pos > 0 ? $reached[$pipeline[$pos - 1]] : 0;
        $conversion = $prev > 0 ? min(100, round($all * 100 / $prev)) : null;
        $tip = $label . "\n" . $here . ' here now (' . round($here * 100 / $total) . '% of all leads)' . "\n" . $all . ' now at this stage or beyond'
            . ($conversion !== null ? "\n" . $conversion . '% of the previous stage' : '');
        $html .= '<li' . mycrms_chart_tip($tip) . '><span class="mc-name">' . esc_html($label) . '</span>'
            . '<span class="mc-val"><b>' . (int) $here . '</b> here <small>· ' . (int) $all . ' at or past'
            . ($conversion !== null ? ' · ' . (int) $conversion . '% of previous' : '') . '</small></span>'
            . '<span class="mc-track" aria-hidden="true">'
            . ($here > 0 ? '<i style="width:' . round($here * 100 / $base, 2) . '%"></i>' : '')
            . ($all > $here ? '<i class="is-soft" style="width:' . round(($all - $here) * 100 / $base, 2) . '%"></i>' : '')
            . '</span></li>';
    }
    $html .= '</ol><p class="muted">Based on each lead\'s current stage. A lead moved back (for example out of Booked) no longer counts here, though its timeline still shows the change.</p>';
    $exits = [];
    foreach ($stages as $key => $label) {
        if (!in_array($key, $pipeline, true)) { $exits[] = [$label, $counts[$key] ?? 0]; }
    }
    if ($exits && array_sum(array_column($exits, 1)) > 0) {
        $html .= '<h3 class="mc-sub">Outside the pipeline</h3>' . mycrms_chart_bars($exits, 'Leads outside the pipeline', ['max'=>$base]); // same scale as the funnel above
    }
    return $html;
}

/** Calls per caller, split into connected and not connected. Rows are the Call Reports summary rows. */
function mycrms_chart_callers(array $summary): string {
    $max = 0;
    foreach ($summary as $r) { $max = max($max, (int) $r->calls); }
    if (!$max) { return ''; }
    usort($summary, fn($a, $b) => (int) $b->calls <=> (int) $a->calls);
    $html = mycrms_chart_legend(['is-solid'=>'Connected', 'is-soft'=>'Not connected']) . '<ul class="mc-bars" aria-label="Calls by caller">';
    foreach ($summary as $r) {
        $calls = (int) $r->calls; $ok = min($calls, (int) $r->connected); $name = mycrms_user_name((int) $r->user_id);
        $rate = $calls ? round($ok * 100 / $calls, 1) : 0;
        $html .= '<li' . mycrms_chart_tip($name . "\n" . $calls . ' calls' . "\n" . $ok . ' connected (' . $rate . '%)' . "\n" . ($calls - $ok) . ' not connected') . '>'
            . '<span class="mc-name">' . esc_html($name) . '</span>'
            . '<span class="mc-val"><b>' . $calls . '</b> <small>' . esc_html($rate . '% connected') . '</small></span>'
            . '<span class="mc-track" aria-hidden="true">' . ($ok ? '<i style="width:' . round($ok * 100 / $max, 2) . '%"></i>' : '')
            . ($calls > $ok ? '<i class="is-soft" style="width:' . round(($calls - $ok) * 100 / $max, 2) . '%"></i>' : '') . '</span></li>';
    }
    return $html . '</ul>';
}

/** Small "achieved / target" meter for table cells. */
function mycrms_chart_meter(float $achieved, float $target, bool $money = false, string $label = ''): string {
    $fmt = fn(float $v) => $money ? mycrms_chart_money($v) : number_format($v);
    $head = ($label !== '' ? '<small class="mc-meter-label">' . esc_html($label) . '</small>' : '')
        . '<span class="mc-meter-num"><b>' . esc_html($fmt($achieved)) . '</b>';
    if ($target <= 0) { return '<span class="mc-meter">' . $head . '</span><small>No target</small></span>'; }
    $pct = (int) floor($achieved * 100 / $target);
    $tip = ($label !== '' ? $label . "\n" : '') . $fmt($achieved) . ' of ' . $fmt($target) . "\n"
        . ($achieved >= $target ? 'Target met' : $fmt($target - $achieved) . ' to go');
    return '<span class="mc-meter"' . mycrms_chart_tip($tip) . '>' . $head . ' / ' . esc_html($fmt($target)) . '</span>'
        . '<span class="mc-track" aria-hidden="true">' . ($pct > 0 ? '<i class="' . ($pct >= 100 ? 'is-met' : '') . '" style="width:' . min(100, $pct) . '%"></i>' : '') . '</span>'
        . '<small>' . ($pct >= 100 ? '✓ ' : '') . $pct . '%</small></span>';
}
