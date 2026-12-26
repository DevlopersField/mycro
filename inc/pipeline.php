<?php
/**
 * Pipelines and stages.
 *
 * Stored in one option. A lead keeps only its stage key (crm_leads.stage); the pipeline is the one
 * that owns that key, so no lead row changed when pipelines were added. The "default" pipeline starts
 * with the 13 original keys. Stages added later get keys like st_1a2b3c4d.
 */
if (!defined('ABSPATH')) { exit; }

/** Shown in the editor's color box for a stage that has no color of its own. */
const MYCRMS_STAGE_NO_COLOR = '#2f45b0';

/** Keys the CRM itself depends on (intake, visits, follow-ups, rejection). Rename and reorder, never delete. */
function mycrms_system_stages(): array { return ['new','assigned','follow_up','site_visit_scheduled','site_visit_done','booked','rejected']; }

function mycrms_stage_def(string $key, string $label, int $prob, string $type = 'open', array $require = [], int $days = 0, string $color = ''): array {
    return ['key'=>$key,'label'=>$label,'color'=>$color,'prob'=>$prob,'type'=>$type,'require'=>$require,'followup_days'=>$days];
}
function mycrms_default_pipeline_config(): array {
    $s = 'mycrms_stage_def';
    return ['default'=>'default','pipelines'=>['default'=>['name'=>'Sales pipeline','stages'=>[
        $s('new','New',10), $s('assigned','Assigned',12), $s('attempted','Attempted',15), $s('connected','Connected',30),
        $s('interested','Interested',45), $s('follow_up','Follow-Up',40,'open',['followup']),
        $s('site_visit_scheduled','Site Visit Scheduled',60,'open',['visit']), $s('site_visit_done','Site Visit Done',70),
        $s('negotiation','Negotiation',80), $s('booked','Booked / Won',100,'won',['deal']),
        $s('rejected','Rejected / Lost',0,'lost',['reason']), $s('junk','Junk / Invalid',0,'lost'), $s('nurture','Nurture / Future',8),
    ]]]];
}

/** The saved configuration, or the built-in one until the Owner changes something. */
function mycrms_pipeline_config(bool $reload = false): array {
    static $cfg = null;
    if ($cfg === null || $reload) {
        $saved = function_exists('get_option') ? get_option('mycrm_pipelines') : null;
        $cfg = is_array($saved) && !empty($saved['pipelines']) ? $saved : mycrms_default_pipeline_config();
        if (empty($cfg['pipelines'][$cfg['default'] ?? ''])) { $cfg['default'] = (string) array_key_first($cfg['pipelines']); }
    }
    return $cfg;
}
function mycrms_save_pipeline_config(array $cfg): void {
    update_option('mycrm_pipelines', $cfg, true);
    mycrms_pipeline_config(true);
}
/** id => pipeline, default first. */
function mycrms_pipelines(): array {
    $cfg = mycrms_pipeline_config();
    return [$cfg['default'] => $cfg['pipelines'][$cfg['default']]] + $cfg['pipelines'];
}
function mycrms_default_pipeline_id(): string { return (string) mycrms_pipeline_config()['default']; }
function mycrms_pipeline_options(): array { return array_map(static fn($p) => (string) $p['name'], mycrms_pipelines()); }

/** key => definition (with 'pipeline' added) for every stage of every pipeline. */
function mycrms_stage_map(): array {
    // Built once per configuration: every card and row asks for it several times.
    static $for = null, $map = [];
    $cfg = mycrms_pipeline_config();
    if ($cfg === $for) { return $map; }
    $for = $cfg; $map = [];
    foreach (mycrms_pipelines() as $pid => $p) {
        foreach ($p['stages'] as $st) { $map[$st['key']] = $st + ['pipeline'=>(string) $pid]; }
    }
    return $map;
}
/** key => label for all pipelines. A name used twice is told apart by its pipeline. */
function mycrms_stages(): array {
    $out = []; $seen = []; $names = mycrms_pipeline_options();
    foreach (mycrms_stage_map() as $key => $st) {
        $label = (string) $st['label'];
        if (isset($seen[$label])) { $label .= ' (' . ($names[$st['pipeline']] ?? '') . ')'; }
        $seen[(string) $st['label']] = true;
        $out[$key] = $label;
    }
    return $out;
}
/** key => label of one pipeline, in board order. */
function mycrms_pipeline_stages(string $pid = ''): array {
    $all = mycrms_pipelines();
    $p = $all[$pid] ?? $all[mycrms_default_pipeline_id()];
    return array_column($p['stages'], 'label', 'key');
}
function mycrms_stage(string $key): array { return mycrms_stage_map()[$key] ?? []; }
function mycrms_stage_pipeline(string $key): string { return (string) (mycrms_stage($key)['pipeline'] ?? mycrms_default_pipeline_id()); }
function mycrms_stage_type(string $key): string { return (string) (mycrms_stage($key)['type'] ?? 'open'); }
function mycrms_stage_requires(string $key, string $what): bool { return in_array($what, (array) (mycrms_stage($key)['require'] ?? []), true); }

/** Stage keys of the given types: 'open', 'won', 'lost'. */
function mycrms_stage_keys(string ...$types): array {
    $out = [];
    foreach (mycrms_stage_map() as $key => $st) { if (in_array($st['type'], $types, true)) { $out[] = $key; } }
    return $out;
}
function mycrms_won_stages(): array { return mycrms_stage_keys('won'); }
function mycrms_lost_stages(): array { return mycrms_stage_keys('lost'); }
function mycrms_closed_stages(): array { return mycrms_stage_keys('won','lost'); }
function mycrms_is_won_stage(string $key): bool { return mycrms_stage_type($key) === 'won'; }
function mycrms_is_lost_stage(string $key): bool { return mycrms_stage_type($key) === 'lost'; }
function mycrms_is_closed_stage(string $key): bool { return mycrms_stage_type($key) !== 'open'; }

/** "'a','b'" for use inside SQL IN (...). Keys are restricted to [a-z0-9_]. Never empty. */
function mycrms_sql_stages(array $keys): string {
    $keys = array_filter(array_map(static fn($k) => preg_replace('/[^a-z0-9_]/', '', (string) $k), $keys));
    return "'" . implode("','", $keys ?: ['__none__']) . "'";
}

/** Where a brand-new lead starts. 'assigned' is used when the pipeline has it and the lead has an owner. */
function mycrms_entry_stage(string $pid = '', bool $assigned = false): string {
    $stages = mycrms_pipeline_stages($pid);
    if ($assigned && isset($stages['assigned']) && isset($stages['new'])) { return 'assigned'; }
    foreach (array_keys($stages) as $key) { if (mycrms_stage_type($key) === 'open') { return $key; } }
    return (string) array_key_first($stages);
}

/* ---------------- Changes ---------------- */

function mycrms_new_stage_key(): string { return 'st_' . bin2hex(random_bytes(4)); }

/** Cleans posted stage rows. Existing keys are kept; anything else becomes a new key. */
function mycrms_clean_stages(array $rows, array $old): array {
    $known = array_column($old, null, 'key'); $out = [];
    foreach ($rows as $row) {
        if (!is_array($row)) { continue; }
        $label = mb_substr(sanitize_text_field((string) ($row['label'] ?? '')), 0, 40);
        $key = (string) ($row['key'] ?? '');
        if (!isset($known[$key])) { $key = ''; }
        if ($label === '') { if ($key === '') { continue; } $label = $known[$key]['label']; }
        $key = $key ?: mycrms_new_stage_key();
        $type = in_array($row['type'] ?? '', ['open','won','lost'], true) ? $row['type'] : 'open';
        if (in_array($key, ['booked'], true)) { $type = 'won'; }
        if ($key === 'rejected') { $type = 'lost'; }
        if (in_array($key, ['new','assigned','follow_up','site_visit_scheduled','site_visit_done'], true)) { $type = 'open'; }
        $require = array_values(array_intersect(['reason','followup','visit','deal'], array_map('strval', (array) ($row['require'] ?? []))));
        if ($key === 'follow_up' && !in_array('followup', $require, true)) { $require[] = 'followup'; }
        if ($key === 'site_visit_scheduled' && !in_array('visit', $require, true)) { $require[] = 'visit'; }
        if ($key === 'rejected' && !in_array('reason', $require, true)) { $require[] = 'reason'; }
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($row['color'] ?? '')) ? strtolower($row['color']) : '';
        // A color box cannot be empty: it posts the placeholder for a stage with no color of its own, which must stay so.
        if ($color === MYCRMS_STAGE_NO_COLOR && ($known[$key]['color'] ?? '') === '') { $color = ''; }
        $out[$key] = mycrms_stage_def($key, $label, max(0, min(100, (int) ($row['prob'] ?? 0))), $type, $require,
            max(0, min(90, (int) ($row['followup_days'] ?? 0))), $color);
    }
    return array_values($out);
}

/** booked_at is set exactly while a lead sits in a Won stage, which is what Targets and Reports count. */
function mycrms_resync_booked(): void {
    global $wpdb;
    $leads = mycrms_table('leads'); $won = mycrms_sql_stages(mycrms_won_stages());
    $wpdb->query("UPDATE $leads SET booked_at=updated_at WHERE booked_at IS NULL AND stage IN ($won)");
    $wpdb->query("UPDATE $leads SET booked_at=NULL WHERE booked_at IS NOT NULL AND stage NOT IN ($won)");
}

/** A stage turned into Won or Lost must not keep reminding about the leads already in it. */
function mycrms_cancel_closed_followups(): void {
    global $wpdb;
    $leads = mycrms_table('leads'); $closed = mycrms_sql_stages(mycrms_closed_stages());
    $wpdb->query('UPDATE ' . mycrms_table('followups') . " f JOIN $leads l ON l.id=f.lead_id SET f.status='cancelled' WHERE f.status='pending' AND l.stage IN ($closed)");
    $wpdb->query("UPDATE $leads SET next_followup_at=NULL WHERE next_followup_at IS NOT NULL AND stage IN ($closed)");
}

function mycrms_stage_lead_count(array $keys): int {
    global $wpdb;
    return (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . mycrms_table('leads') . ' WHERE stage IN (' . mycrms_sql_stages($keys) . ')');
}

/** Moves every lead in $from to $to, with a timeline line each. Returns false on a database error. */
function mycrms_move_stage_leads(array $from, string $to): bool {
    global $wpdb;
    $leads = mycrms_table('leads'); $in = mycrms_sql_stages($from);
    $title = 'Stage changed by a pipeline edit → ' . (mycrms_stages()[$to] ?? $to);
    $ok = $wpdb->query($wpdb->prepare('INSERT INTO ' . mycrms_table('activities')
        . " (lead_id,user_id,type,title,description,created_at) SELECT id,%d,'stage',%s,'',%s FROM $leads WHERE stage IN ($in)",
        get_current_user_id(), $title, mycrms_now()));
    if ($ok !== false && mycrms_is_closed_stage($to)) {
        $ok = $wpdb->query('UPDATE ' . mycrms_table('followups') . " f JOIN $leads l ON l.id=f.lead_id SET f.status='cancelled' WHERE f.status='pending' AND l.stage IN ($in)");
        if ($ok !== false) { $ok = $wpdb->query("UPDATE $leads SET next_followup_at=NULL WHERE stage IN ($in)"); }
    }
    if ($ok !== false) { $ok = $wpdb->query($wpdb->prepare("UPDATE $leads SET stage=%s, updated_at=%s WHERE stage IN ($in)", $to, mycrms_now())); }
    return $ok !== false;
}

/** Automations, funnels and saved views that name a removed stage must name its replacement. */
function mycrms_replace_stage_refs(array $from, string $to): void {
    global $wpdb;
    $tables = [['workflows','graph_json'], ['workflow_versions','graph_json'], ['smart_lists','filters_json'], ['campaigns','segment_json']];
    foreach (array_diff($from, mycrms_system_stages()) as $old) {
        foreach ($tables as [$table, $col]) {
            $full = mycrms_table($table);
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $full)) !== $full) { continue; }
            $wpdb->query($wpdb->prepare("UPDATE $full SET $col=REPLACE($col,%s,%s)", '"' . $old . '"', '"' . $to . '"'));
        }
        // Saved views are per user; the stage value sits inside a serialised array, so rewrite it through the API.
        foreach ((array) get_users(['meta_key'=>'mycrm_views','fields'=>'ID']) as $uid) {
            $views = get_user_meta($uid, 'mycrm_views', true);
            if (!is_array($views)) { continue; }
            $changed = false;
            array_walk_recursive($views, static function (&$v, $k) use ($old, $to, &$changed): void { if ($k === 'stage' && $v === $old) { $v = $to; $changed = true; } });
            if ($changed) { update_user_meta($uid, 'mycrm_views', wp_slash($views)); }
        }
    }
}

/* ---------------- Owner actions ---------------- */

function mycrms_pipeline_back(string $pid, string $msg, bool $err = false): void {
    mycrms_notice_redirect('pipelines', $msg, $err, ['p'=>$pid]);
}

add_action('admin_post_mycrms_pipeline', function (): void {
    mycrms_check_nonce('mycrms_pipeline');
    if (!mycrms_can_edit_pipelines()) { wp_die('You cannot edit pipelines. Ask the CRM Owner.', '', 403); }
    $cfg = mycrms_pipeline_config();
    $op = mycrms_request_key($_POST, 'op');
    $pid = mycrms_request_key($_POST, 'pipeline');
    $name = mb_substr(mycrms_request_text($_POST, 'name'), 0, 60);

    if ($op === 'create') {
        if ($name === '') { mycrms_pipeline_back($cfg['default'], 'Give the pipeline a name.', true); }
        $new = 'p_' . bin2hex(random_bytes(4));
        $k = 'mycrms_new_stage_key';
        $cfg['pipelines'][$new] = ['name'=>$name,'stages'=>[
            mycrms_stage_def($k(),'New',10), mycrms_stage_def($k(),'In progress',40),
            mycrms_stage_def($k(),'Won',100,'won',['deal']), mycrms_stage_def($k(),'Lost',0,'lost',['reason']),
        ]];
        mycrms_save_pipeline_config($cfg);
        mycrms_audit('pipeline_created', 'settings', 0, $name);
        mycrms_pipeline_back($new, 'Pipeline created. Change its stages below.');
    }
    if (!isset($cfg['pipelines'][$pid])) { mycrms_pipeline_back($cfg['default'], 'That pipeline no longer exists.', true); }
    $p = $cfg['pipelines'][$pid];

    if ($op === 'duplicate') {
        $new = 'p_' . bin2hex(random_bytes(4));
        $stages = array_map(static function ($st) { $st['key'] = mycrms_new_stage_key(); return $st; }, $p['stages']);
        $cfg['pipelines'][$new] = ['name'=>mb_substr($p['name'] . ' copy', 0, 60),'stages'=>$stages];
        mycrms_save_pipeline_config($cfg);
        mycrms_pipeline_back($new, 'Pipeline copied.');
    }
    if ($op === 'default') {
        $cfg['default'] = $pid;
        mycrms_save_pipeline_config($cfg);
        mycrms_pipeline_back($pid, 'New leads now start in "' . $p['name'] . '".');
    }
    if ($op === 'save') {
        if ($name !== '') { $cfg['pipelines'][$pid]['name'] = $name; }
        $stages = mycrms_clean_stages((array) wp_unslash($_POST['stages'] ?? []), $p['stages']);
        // A row that did not arrive is not a delete: deleting is its own step, which asks where leads go.
        $have = array_column($stages, 'key');
        foreach ($p['stages'] as $st) { if (!in_array($st['key'], $have, true)) { $stages[] = $st; } }
        if (!array_filter($stages, static fn($s) => $s['type'] === 'open')) { mycrms_pipeline_back($pid, 'A pipeline needs at least one Open stage.', true); }
        $cfg['pipelines'][$pid]['stages'] = $stages;
        mycrms_save_pipeline_config($cfg);
        mycrms_resync_booked();
        mycrms_cancel_closed_followups();
        mycrms_audit('pipeline_saved', 'settings', 0, $cfg['pipelines'][$pid]['name']);
        mycrms_pipeline_back($pid, 'Pipeline saved.');
    }
    if ($op === 'delete_stage' || $op === 'delete_pipeline') {
        if ($op === 'delete_stage') {
            $key = mycrms_request_key($_POST, 'stage');
            if (!in_array($key, array_column($p['stages'], 'key'), true)) { mycrms_pipeline_back($pid, 'That stage no longer exists.', true); }
            if (in_array($key, mycrms_system_stages(), true)) { mycrms_pipeline_back($pid, 'The CRM needs this stage. You can rename or move it, not delete it.', true); }
            $rest = array_values(array_filter($p['stages'], static fn($s) => $s['key'] !== $key));
            if (!array_filter($rest, static fn($s) => $s['type'] === 'open')) { mycrms_pipeline_back($pid, 'A pipeline needs at least one Open stage.', true); }
            $from = [$key]; $label = mycrms_stages()[$key];
        } else {
            if ($pid === 'default' || $pid === $cfg['default']) { mycrms_pipeline_back($pid, 'The first pipeline and the default pipeline cannot be deleted.', true); }
            $from = array_column($p['stages'], 'key'); $label = $p['name'];
        }
        $count = mycrms_stage_lead_count($from);
        $to = mycrms_request_key($_POST, 'move_to');
        $valid = isset(mycrms_stages()[$to]) && !in_array($to, $from, true);
        if ($count && !$valid) { mycrms_pipeline_back($pid, 'Choose where to move the ' . mycrms_plural($count, 'lead') . ' first. Nothing was deleted.', true); }
        if (!$valid) { $to = $op === 'delete_stage' ? mycrms_entry_stage($pid) : mycrms_entry_stage(); }
        if (in_array($to, $from, true)) { $others = array_diff(array_keys(mycrms_pipeline_stages($pid)), $from); $to = (string) reset($others); }
        global $wpdb;
        $wpdb->query('START TRANSACTION');
        if ($count && !mycrms_move_stage_leads($from, $to)) { $wpdb->query('ROLLBACK'); mycrms_pipeline_back($pid, 'The leads could not be moved, so nothing was deleted.', true); }
        mycrms_replace_stage_refs($from, $to);
        $wpdb->query('COMMIT');
        if ($op === 'delete_stage') { $cfg['pipelines'][$pid]['stages'] = $rest; }
        else {
            unset($cfg['pipelines'][$pid]);
            // An automation limited to the deleted pipeline is paused, so it cannot silently start applying to every pipeline.
            $wpdb->query($wpdb->prepare('UPDATE ' . mycrms_table('workflows') . " SET status='paused' WHERE status='published' AND graph_json LIKE %s",
                '%' . $wpdb->esc_like('"pipeline":"' . $pid . '"') . '%'));
            foreach (['workflows','workflow_versions'] as $table) {
                $wpdb->query($wpdb->prepare('UPDATE ' . mycrms_table($table) . ' SET graph_json=REPLACE(graph_json,%s,%s)', '"pipeline":"' . $pid . '"', '"pipeline":""'));
            }
        }
        mycrms_save_pipeline_config($cfg);
        mycrms_resync_booked();
        mycrms_audit('pipeline_stage_deleted', 'settings', 0, $label . ($count ? ' · ' . $count . ' leads moved' : ''));
        mycrms_pipeline_back($op === 'delete_stage' ? $pid : $cfg['default'], '"' . $label . '" deleted.' . ($count ? ' ' . mycrms_plural($count, 'lead') . ' moved.' : ''));
    }
    mycrms_pipeline_back($pid, 'Unknown action.', true);
});

/* ---------------- Screen: /crm/pipelines/ ---------------- */

function mycrms_pipeline_form(string $pid, string $op, string $attrs = '', string $class = ''): string {
    return '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="' . esc_attr($class) . '" ' . $attrs . '>'
        . '<input type="hidden" name="action" value="mycrms_pipeline"><input type="hidden" name="op" value="' . esc_attr($op) . '">'
        . '<input type="hidden" name="pipeline" value="' . esc_attr($pid) . '">' . wp_nonce_field('mycrms_pipeline', '_wpnonce', true, false);
}

/** One editable stage. $i is the row number, or __i__ in the template the "Add stage" button copies. */
function mycrms_pipeline_row($i, array $st, bool $edit): string {
    $n = 'stages[' . $i . ']'; $off = $edit ? '' : ' disabled';
    $h = '<li class="pl-stage" draggable="' . ($edit ? 'true' : 'false') . '"><input type="hidden" name="' . $n . '[key]" value="' . esc_attr($st['key']) . '">';
    if ($edit) {
        $h .= '<span class="pl-move"><button type="button" class="icon-btn" data-pl="up" aria-label="Move up">↑</button>'
            . '<button type="button" class="icon-btn" data-pl="down" aria-label="Move down">↓</button></span>';
    }
    $h .= '<label class="pl-name">Stage name<input name="' . $n . '[label]" maxlength="40" required value="' . esc_attr($st['label']) . '"' . $off . '></label>'
        . '<label>Color<input type="color" name="' . $n . '[color]" value="' . esc_attr($st['color'] ?: MYCRMS_STAGE_NO_COLOR) . '"' . $off . '></label>'
        . '<label>Chance %<input type="number" min="0" max="100" name="' . $n . '[prob]" value="' . (int) $st['prob'] . '"' . $off . '></label>'
        . '<label>Type<select name="' . $n . '[type]"' . $off . '>';
    foreach (['open'=>'Open','won'=>'Won','lost'=>'Lost'] as $k => $label) { $h .= '<option value="' . $k . '"' . selected($st['type'], $k, false) . '>' . $label . '</option>'; }
    $h .= '</select></label><fieldset class="pl-rules"><legend>Ask for, when a lead enters</legend>';
    foreach (['reason'=>'Lost reason','followup'=>'Follow-up date','visit'=>'Visit date','deal'=>'Deal value'] as $k => $label) {
        $h .= '<label class="check"><input type="checkbox" name="' . $n . '[require][]" value="' . $k . '"' . checked(in_array($k, $st['require'], true), true, false) . $off . '> ' . $label . '</label>';
    }
    return $h . '</fieldset><label>Auto follow-up after (days, 0 = off)<input type="number" min="0" max="90" name="' . $n . '[followup_days]" value="' . (int) $st['followup_days'] . '"' . $off . '></label></li>';
}

function mycrms_page_pipelines(): void {
    $edit = mycrms_can_edit_pipelines();
    $all = mycrms_pipelines(); $default = mycrms_default_pipeline_id();
    $pid = mycrms_request_key($_GET, 'p');
    if (!isset($all[$pid])) { $pid = $default; }
    $p = $all[$pid];

    echo '<div class="page-head"><div><h1>Edit pipeline</h1><p class="subtitle">' . ($edit ? 'Pipelines are your sales paths. Stages are the steps in each one.' : 'Read only. Ask the Owner to change pipelines.') . '</p></div>'
        . '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('pipeline', ['pipeline'=>$pid])) . '">Back to board</a></div>';
    echo '<div class="tabs">';
    foreach ($all as $id => $row) {
        echo '<a class="' . ($id === $pid ? 'active' : '') . '" href="' . esc_url(mycrms_url('pipelines', ['p'=>$id])) . '">' . esc_html($row['name']) . ($id === $default ? ' ★' : '') . '</a>';
    }
    echo '</div>';

    echo mycrms_pipeline_form($pid, 'save', 'id="pl-form"', 'card') . '<label>Pipeline name<input name="name" maxlength="60" required value="' . esc_attr($p['name']) . '"' . ($edit ? '' : ' disabled') . '></label>';
    echo '<h2>Stages</h2>' . ($edit ? '<p class="muted">Drag or use the arrows to reorder. Press Save when done.</p>' : '') . '<ol class="pl-stages" id="pl-stages">';
    foreach ($p['stages'] as $i => $st) { echo mycrms_pipeline_row($i, $st, $edit); }
    echo '</ol>';
    if ($edit) {
        echo '<template id="pl-template">' . mycrms_pipeline_row('__i__', mycrms_stage_def('', '', 20), true) . '</template>'
            . '<div class="btn-row"><button type="button" class="btn btn-ghost" id="pl-add">+ Add stage</button><button type="submit" class="btn">Save pipeline</button></div>';
    }
    echo '</form>';
    if (!$edit) { return; }

    $targets = static function (array $exclude): array { return array_diff_key(mycrms_stages(), array_flip($exclude)); };
    echo '<section class="card"><h2>Delete a stage</h2><p class="muted">Leads are never deleted. You choose where they go. Stages the CRM needs are not listed.</p>';
    foreach ($p['stages'] as $st) {
        if (in_array($st['key'], mycrms_system_stages(), true)) { continue; }
        $count = mycrms_stage_lead_count([$st['key']]);
        echo '<details><summary>' . esc_html($st['label']) . ' · ' . mycrms_plural($count, 'lead') . '</summary>'
            . mycrms_pipeline_form($pid, 'delete_stage', mycrms_confirm_attrs('Delete stage', 'Delete the stage "' . $st['label'] . '"?' . ($count ? ' Its leads move to the stage you chose.' : '')))
            . '<input type="hidden" name="stage" value="' . esc_attr($st['key']) . '">';
        if ($count) { echo '<label>Move its leads to'; mycrms_select('move_to', $targets([$st['key']]), '', 'Choose a stage', 'required'); echo '</label>'; }
        echo '<button class="btn btn-ghost" type="submit">Delete stage</button></form></details>';
    }
    echo '</section>';

    echo '<section class="card"><h2>This pipeline</h2><div class="btn-row">';
    if ($pid !== $default) { echo mycrms_pipeline_form($pid, 'default') . '<button class="btn btn-ghost" type="submit">Make default</button></form>'; }
    echo mycrms_pipeline_form($pid, 'duplicate') . '<button class="btn btn-ghost" type="submit">Duplicate</button></form></div>';
    if ($pid !== 'default' && $pid !== $default) {
        $keys = array_column($p['stages'], 'key'); $count = mycrms_stage_lead_count($keys);
        echo '<details><summary>Delete this pipeline · ' . mycrms_plural($count, 'lead') . '</summary>'
            . mycrms_pipeline_form($pid, 'delete_pipeline', mycrms_confirm_attrs('Delete pipeline', 'Delete the pipeline "' . $p['name'] . '"?' . ($count ? ' Its leads move to the stage you chose.' : '')));
        if ($count) { echo '<label>Move its leads to'; mycrms_select('move_to', $targets($keys), '', 'Choose a stage', 'required'); echo '</label>'; }
        echo '<button class="btn btn-ghost" type="submit">Delete pipeline</button></form></details>';
    } else {
        echo '<p class="muted">The first pipeline and the default pipeline cannot be deleted.</p>';
    }
    echo '</section>';

    echo mycrms_pipeline_form($pid, 'create', '', 'card') . '<h2>New pipeline</h2><label>Name<input name="name" maxlength="60" required placeholder="For example: Rentals"></label>'
        . '<button class="btn" type="submit">Create pipeline</button></form>';
}
