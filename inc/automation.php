<?php
/**
 * Automations: templates, re-enrollment, quiet-hours waits, "update field" action,
 * side-effect free dry run, template gallery, duplicate and run history.
 */
if (!defined('ABSPATH')) { exit; }

function mycrms_automation_assets(): void {
    // Printed inside the page body so the deferred script runs before the deferred crm.js in the footer.
    $ver = static fn(string $f): string => MYCRMS_VERSION . '.' . (int) @filemtime(MYCRMS_PATH . $f);
    echo '<link rel="stylesheet" href="' . esc_url(MYCRMS_URL . 'assets/css/automation.css?ver=' . $ver('assets/css/automation.css')) . '">';
    echo '<script defer src="' . esc_url(MYCRMS_URL . 'assets/js/automation.js?ver=' . $ver('assets/js/automation.js')) . '"></script>';
}

/** Lead fields the "update lead field" action may write. Stage, owner and consent have their own guarded paths. */
function mycrms_updatable_fields(): array {
    return [
        'city'=>'City','source'=>'Source','campaign'=>'Campaign','company'=>'Company',
        'product_interest'=>'Product interest','project_interest'=>'Project interest',
        'preferred_location'=>'Preferred location','property_type'=>'Property type','bhk'=>'BHK',
        'budget_min'=>'Budget (min)','budget_max'=>'Budget (max)',
    ];
}
function mycrms_field_value(string $field, $value): string|float|null {
    if (!isset(mycrms_updatable_fields()[$field]) || !is_scalar($value)) { return null; }
    $value = trim((string) $value);
    if ($field === 'budget_min' || $field === 'budget_max') { return is_numeric($value) && $value >= 0 ? (float) $value : null; }
    if ($field === 'source') { return isset(mycrms_sources()[$value]) ? $value : null; }
    return substr(sanitize_text_field($value), 0, $field === 'bhk' ? 20 : ($field === 'property_type' ? 40 : 120));
}
function mycrms_action_update_field(array $config, $lead): string {
    global $wpdb;
    $field = sanitize_key((string) ($config['field'] ?? ''));
    $value = mycrms_field_value($field, $config['value'] ?? '');
    if ($value === null) { return 'Skipped: field or value not allowed.'; }
    $done = $wpdb->update(mycrms_table('leads'), [$field=>$value, 'updated_at'=>mycrms_now()], ['id'=>$lead->id]);
    if ($done === false) { return 'Lead field update failed.'; }
    mycrms_log_activity((int) $lead->id, 'update', 'Automation updated ' . mycrms_updatable_fields()[$field], (string) $value);
    return mycrms_updatable_fields()[$field] . ' updated.';
}

/** Validation for features added on top of the original graph format. Old graphs have none of these keys. */
function mycrms_validate_automation_extras(array $graph): array {
    $errors = [];
    if (isset($graph['reentry'])) {
        $mode = is_array($graph['reentry']) ? ($graph['reentry']['mode'] ?? '') : '';
        if (!in_array($mode, ['not_active','once','cooldown'], true)) { $errors[] = 'Invalid re-enrollment rule.'; }
        elseif ($mode === 'cooldown' && (int) ($graph['reentry']['days'] ?? 0) < 1) { $errors[] = 'Re-enrollment cooldown needs at least 1 day.'; }
    }
    $only = $graph['trigger']['pipeline'] ?? '';
    if ($only !== '' && (!is_string($only) || !isset(mycrms_pipelines()[$only]))) { $errors[] = 'The pipeline chosen for this workflow no longer exists. Choose it again.'; }
    $has_action = false;
    foreach ((array) ($graph['nodes'] ?? []) as $node) {
        $type = (string) ($node['type'] ?? '');
        $config = (array) ($node['config'] ?? []);
        if (in_array($type, mycrms_node_registry()['actions'], true)) { $has_action = true; }
        // Same required settings the editor flags, enforced on Validate / Save / Activate.
        if ($type === 'change_stage' && !isset(mycrms_stages()[(string) ($config['stage'] ?? '')])) {
            $errors[] = 'Node ' . $node['id'] . ': choose a stage.';
        } elseif ($type === 'change_stage' && mycrms_stage_requires((string) $config['stage'], 'reason') && empty($config['rejection_reason'])) {
            $errors[] = 'Node ' . $node['id'] . ': ' . ($config['stage'] === 'rejected' ? 'Rejected' : mycrms_stages()[$config['stage']]) . ' needs a reason.';
        }
        if (($type === 'add_tag' || $type === 'remove_tag') && empty($config['tag'])) { $errors[] = 'Node ' . $node['id'] . ': choose a tag.'; }
        if ($type !== 'update_field') { continue; }
        if (mycrms_field_value(sanitize_key((string) ($config['field'] ?? '')), $config['value'] ?? '') === null) {
            $errors[] = 'Node ' . $node['id'] . ': choose a lead field and a valid value.';
        }
    }
    if (!$has_action) { $errors[] = 'Add at least one action step.'; }
    return $errors;
}

/** Returns a reason when the workflow's re-enrollment rule blocks this lead, else ''. */
function mycrms_reentry_block(array $graph, int $workflow_id, int $lead_id): string {
    global $wpdb;
    $mode = $graph['reentry']['mode'] ?? 'not_active';
    if ($mode !== 'once' && $mode !== 'cooldown') { return ''; }
    $sql = 'SELECT COUNT(*) FROM ' . mycrms_table('workflow_runs') . ' WHERE workflow_id=%d AND lead_id=%d';
    $args = [$workflow_id, $lead_id];
    if ($mode === 'cooldown') {
        $sql .= ' AND started_at>=%s';
        $args[] = date('Y-m-d H:i:s', current_time('timestamp') - max(1, (int) ($graph['reentry']['days'] ?? 1)) * DAY_IN_SECONDS);
    }
    if (!(int) $wpdb->get_var($wpdb->prepare($sql, $args))) { return ''; }
    return $mode === 'once' ? 'Lead has already been through this workflow.' : 'Lead is inside the re-enrollment cooldown.';
}

/** Push a timestamp (site local) into the 9:00-20:00 window. */
function mycrms_business_time(int $when): int {
    $hour = (int) date('G', $when);
    if ($hour >= 9 && $hour < 20) { return $when; }
    $nine = strtotime(date('Y-m-d', $when) . ' 09:00:00');
    return $hour >= 20 ? $nine + DAY_IN_SECONDS : $nine;
}

/* ---------------- Dry run ---------------- */
function mycrms_describe_node(array $node): string {
    $c = (array) ($node['config'] ?? []);
    $s = static fn(string $k, string $d = ''): string => isset($c[$k]) && is_scalar($c[$k]) ? (string) $c[$k] : $d;
    switch ($node['type'] ?? '') {
        case 'wait_delay':
            $parts = [];
            foreach (['days','hours','minutes'] as $u) { if (!empty($c[$u])) { $parts[] = (int) $c[$u] . ' ' . $u; } }
            return 'Wait ' . ($parts ? implode(' ', $parts) : '0 minutes') . (empty($c['business_hours']) ? '' : ', then resume 9am-8pm only');
        case 'wait_until': return 'Wait until ' . str_replace('_', ' ', $s('field', 'site_visit_at')) . ' (' . (int) $s('offset_hours', '0') . 'h offset)';
        case 'wait_event': return 'Wait for ' . str_replace('_', ' ', $s('event', 'event')) . ', timeout ' . (int) $s('timeout_hours', '24') . 'h';
        case 'if_else': return 'Check ' . str_replace('_', ' ', $s('field', 'stage')) . ' ' . str_replace('_', ' ', $s('operator', 'equals'))
            . ' ' . implode(', ', array_map('strval', (array) ($c['value'] ?? '')));
        case 'switch': return 'Branch by ' . str_replace('_', ' ', $s('field', 'source'));
        case 'assign': return 'Assign owner (' . str_replace('_', ' ', $s('mode', 'round_robin')) . ')';
        case 'change_stage': return 'Move to stage ' . (mycrms_stages()[$s('stage')] ?? $s('stage', '?'));
        case 'add_tag': return 'Add tag ' . $s('tag');
        case 'remove_tag': return 'Remove tag ' . $s('tag');
        case 'update_field': return 'Set ' . str_replace('_', ' ', $s('field', '?')) . ' to ' . $s('value');
        case 'create_followup': return 'Create task "' . $s('title', 'Automation follow-up') . '" due in ' . (int) $s('days', '0') . ' days';
        case 'send_email': return 'Email: ' . $s('subject', 'Update from our team');
        case 'send_whatsapp_template': return 'WhatsApp message (queued in Free mode)';
        case 'notify': return 'Notify ' . ($s('target', 'assignee') === 'managers' ? 'managers' : 'lead owner') . ': ' . $s('title', 'Automation alert');
        case 'add_note': return 'Add a timeline note';
        case 'enroll_workflow': return 'Enroll in workflow #' . (int) $s('workflow_id', '0');
        case 'remove_workflow': return 'Exit workflow #' . (int) $s('workflow_id', '0');
        case 'webhook': return 'POST to webhook';
        case 'goal': return 'Goal reached';
        case 'end': return 'End';
    }
    return str_replace('_', ' ', (string) ($node['type'] ?? ''));
}

/**
 * Walk the whole path a lead would take. Read only: nothing is sent, written or scheduled.
 * Waits are assumed to elapse and awaited events to happen.
 */
function mycrms_trace_graph(array $graph, $lead, array $context = []): array {
    $nodes = [];
    foreach ((array) ($graph['nodes'] ?? []) as $node) { $nodes[$node['id']] = $node; }
    $sim = clone $lead;
    $goal = (string) ($graph['goal']['stage'] ?? '');
    $current = (string) ($graph['nodes'][0]['id'] ?? '');
    $trace = []; $count = 0;
    while ($current !== '' && isset($nodes[$current])) {
        if (++$count > 50) { $trace[] = ['id'=>$current,'text'=>'Stopped','note'=>'50 step cap reached (loop).']; break; }
        $node = $nodes[$current]; $type = $node['type']; $config = (array) ($node['config'] ?? []);
        $next = (string) ($node['next'] ?? ''); $note = '';
        if ($type === 'if_else') {
            $yes = mycrms_eval_condition($sim, $config, $context);
            $next = $yes ? (string) ($node['yes'] ?? $next) : (string) ($node['no'] ?? '');
            $note = $yes ? 'Takes the Yes path.' : 'Takes the No path.';
        } elseif ($type === 'switch') {
            $value = (string) mycrms_condition_value($sim, sanitize_key((string) ($config['field'] ?? 'source')), $context);
            $next = (string) (($node['cases'] ?? [])[$value] ?? $next);
            $note = 'Value is "' . $value . '".';
        } elseif (str_starts_with($type, 'wait_')) {
            $note = $type === 'wait_event' ? 'Assumes the event happens before the timeout.' : 'Assumes the wait has passed.';
        } elseif (in_array($type, ['send_email','send_whatsapp_template','create_followup'], true) && empty($config['allow_closed'])
            && (mycrms_is_closed_stage((string) $sim->stage) || !empty($sim->archived))) {
            $note = 'Would be skipped: lead is ' . ($sim->stage ?: 'closed') . '.';
        } elseif ($type === 'send_email') {
            $note = (!$sim->email || !empty($sim->email_opt_out)) ? 'Would be skipped: no email or opted out.' : 'Would send (quiet hours and marketing cap apply).';
        } elseif ($type === 'send_whatsapp_template') {
            $note = mycrms_can_whatsapp($sim) ? (empty($config['message']) && mycrms_wa_paid() && mycrms_whatsapp_connected() ?'Would send (quiet hours and marketing cap apply).' : 'Would add to the WhatsApp Queue.') : 'Would be skipped: no WhatsApp consent.';
        } elseif ($type === 'assign') {
            if ((int) $sim->assigned_to > 0 && empty($config['reassign']) && empty($config['user_id'])) { $note = 'Would be skipped: lead already has an owner.'; }
            elseif ($sim->stage === 'new') { $sim->stage = 'assigned'; }
        } elseif ($type === 'change_stage') {
            $sim->stage = sanitize_key((string) ($config['stage'] ?? $sim->stage));
        } elseif ($type === 'update_field') {
            $field = sanitize_key((string) ($config['field'] ?? ''));
            $value = mycrms_field_value($field, $config['value'] ?? '');
            if ($value === null) { $note = 'Would be skipped: field or value not allowed.'; } else { $sim->$field = $value; }
        }
        $trace[] = ['id'=>$current,'text'=>mycrms_describe_node($node),'note'=>$note];
        if ($type === 'end' || $type === 'goal') { break; }
        if (mycrms_goal_reached((string) $goal, (string) $sim->stage) && ($type === 'change_stage' || str_starts_with($type, 'wait_'))) {
            $trace[] = ['id'=>$current,'text'=>'Goal reached','note'=>'Run completes here: lead is at the goal stage.'];
            break;
        }
        $current = $next;
    }
    return $trace;
}

/* ---------------- Editor stash: keeps unsaved edits across Validate / Dry Run / errors ---------------- */
function mycrms_workflow_stash(array $data): void {
    set_transient('mycrms_wf_stash_' . get_current_user_id(), $data, 5 * MINUTE_IN_SECONDS);
}
function mycrms_workflow_stash_take(int $id): ?array {
    $key = 'mycrms_wf_stash_' . get_current_user_id();
    $data = get_transient($key);
    if (!is_array($data) || (int) ($data['id'] ?? -1) !== $id) { return null; }
    delete_transient($key);
    return $data;
}
/** Compare graphs ignoring canvas positions and key order. */
function mycrms_same_graph($a, $b): bool {
    $strip = static function ($json): array {
        $g = mycrms_graph_decode($json);
        foreach ((array) ($g['nodes'] ?? []) as $i => $node) { if (is_array($node)) { unset($g['nodes'][$i]['x'], $g['nodes'][$i]['y']); } }
        return $g;
    };
    return $strip($a) == $strip($b);
}
function mycrms_render_trace(array $trace, string $lead_name): void {
    echo '<section class="card wf-trace"><h2>Dry run for ' . esc_html($lead_name) . '</h2>'
        . '<p class="muted">Nothing was sent, saved or changed.</p><ol class="wf-timeline">';
    foreach ($trace as $step) {
        echo '<li><strong>' . esc_html($step['text']) . '</strong> <code>' . esc_html($step['id']) . '</code>'
            . ($step['note'] !== '' ? '<small>' . esc_html($step['note']) . '</small>' : '') . '</li>';
    }
    echo '</ol></section>';
}

/* ---------------- Templates ---------------- */
function mycrms_extra_templates(): array {
    $n = static function (string $id, string $type, array $config = [], string $next = '', array $extra = []): array {
        return array_merge(['id'=>$id,'type'=>$type,'config'=>$config,'next'=>$next], $extra);
    };
    return [
        ['WhatsApp New-Lead Welcome','Queue a welcome message for every new lead who agreed to WhatsApp.',
            ['version'=>1,'trigger'=>['type'=>'lead_created'],'reentry'=>['mode'=>'once'],'nodes'=>[
                $n('wa','send_whatsapp_template',['category'=>'utility','wa_template'=>'welcome'],'done'),
                $n('done','end'),
            ]]],
        ['WhatsApp Follow-up Reminder','When a follow-up falls due, queue a follow-up message.',
            ['version'=>1,'trigger'=>['type'=>'followup_due'],'reentry'=>['mode'=>'cooldown','days'=>2],'nodes'=>[
                $n('wa','send_whatsapp_template',['category'=>'utility','wa_template'=>'follow_up'],'done'),
                $n('done','end'),
            ]]],
        ['WhatsApp Site-Visit Reminder','Queue a reminder one day before a site visit.',
            ['version'=>1,'trigger'=>['type'=>'site_visit_scheduled'],'goal'=>['stage'=>'site_visit_done'],'nodes'=>[
                $n('wait','wait_until',['field'=>'site_visit_at','offset_hours'=>-24],'wa'),
                $n('wa','send_whatsapp_template',['category'=>'utility','wa_template'=>'site_visit'],'done'),
                $n('done','end'),
            ]]],
        ['Speed-to-Lead','Assign a new lead instantly, task a call, and alert managers if nobody connects in 15 minutes.',
            ['version'=>1,'trigger'=>['type'=>'lead_created'],'goal'=>['stage'=>'connected'],'reentry'=>['mode'=>'once'],'nodes'=>[
                $n('assign','assign',['mode'=>'round_robin'],'alert'),
                $n('alert','notify',['target'=>'assignee','title'=>'Call now: {name}','body'=>'New lead {name} ({phone}). Call within 5 minutes.'],'task'),
                $n('task','create_followup',['title'=>'First call to {name}','days'=>0],'wait'),
                $n('wait','wait_delay',['minutes'=>15],'check'),
                $n('check','if_else',['field'=>'stage','operator'=>'in','value'=>['new','assigned']],'',['yes'=>'escalate','no'=>'done']),
                $n('escalate','notify',['target'=>'managers','title'=>'Lead not contacted','body'=>'{name} has waited 15 minutes.'],'done'),
                $n('done','end'),
            ]]],
        ['Post-Site-Visit Closing','Follow through after a visit until the booking happens.',
            ['version'=>1,'trigger'=>['type'=>'site_visit_done'],'goal'=>['stage'=>'booked'],'nodes'=>[
                $n('feedback','create_followup',['title'=>'Collect visit feedback from {name}','days'=>0],'wait1'),
                $n('wait1','wait_delay',['days'=>1,'business_hours'=>'1'],'thanks'),
                $n('thanks','send_email',['category'=>'utility','subject'=>'Thank you for visiting','body'=>'Hi {name}, thank you for your site visit. Reply with any questions on price, payment plan or loan.'],'wait2'),
                $n('wait2','wait_delay',['days'=>2,'business_hours'=>'1'],'close'),
                $n('close','create_followup',['title'=>'Closing call: {name}','days'=>0],'wait3'),
                $n('wait3','wait_delay',['days'=>4,'business_hours'=>'1'],'manager'),
                $n('manager','notify',['target'=>'managers','title'=>'Visit not yet converted','body'=>'{name} visited a week ago and has not booked.'],'done'),
                $n('done','goal'),
            ]]],
        ['Stale Lead Reactivation','Re-engage leads that have not moved for 14 days.',
            ['version'=>1,'trigger'=>['type'=>'stage_changed'],'goal'=>['stage'=>'booked'],'nodes'=>[
                $n('wait','wait_delay',['days'=>14,'business_hours'=>'1'],'check'),
                $n('check','if_else',['field'=>'days_in_stage','operator'=>'gte','value'=>14],'',['yes'=>'email','no'=>'done']),
                $n('email','send_email',['category'=>'marketing','subject'=>'Still looking for a property?','body'=>'Hi {name}, we have new options. Reply and we will shortlist them for you.'],'task'),
                $n('task','create_followup',['title'=>'Reactivation call: {name}','days'=>1],'done'),
                $n('done','end'),
            ]]],
        ['Booking Payment Reminder','Remind the team and the buyer about payments after a booking.',
            ['version'=>1,'trigger'=>['type'=>'stage_changed'],'nodes'=>[
                $n('is_booked','if_else',['field'=>'stage','operator'=>'equals','value'=>'booked'],'',['yes'=>'wait1','no'=>'done']),
                $n('wait1','wait_delay',['days'=>3,'business_hours'=>'1'],'email'),
                $n('email','send_email',['category'=>'utility','allow_closed'=>'1','subject'=>'Your booking: payment reminder','body'=>'Hi {name}, a reminder to complete the next payment for your booking. Reply if you have already paid.'],'task'),
                $n('task','create_followup',['title'=>'Confirm booking payment: {name}','days'=>2,'allow_closed'=>'1'],'done'),
                $n('done','end'),
            ]]],
        ['Missed-Call Follow-Up','After an unanswered call: retry task, then a WhatsApp message in business hours.',
            ['version'=>1,'trigger'=>['type'=>'call_logged'],'goal'=>['stage'=>'connected'],'reentry'=>['mode'=>'cooldown','days'=>2],'nodes'=>[
                $n('check','if_else',['field'=>'disposition','operator'=>'in','value'=>['rnr','busy','switched_off']],'',['yes'=>'task','no'=>'done']),
                $n('task','create_followup',['title'=>'Call back {name}','days'=>0],'wait'),
                $n('wait','wait_delay',['hours'=>2,'business_hours'=>'1'],'wa'),
                $n('wa','send_whatsapp_template',['category'=>'utility'],'done'),
                $n('done','end'),
            ]]],
    ];
}
function mycrms_template_library(): array {
    $out = [];
    foreach (array_merge(mycrms_extra_templates(), mycrms_preset_graphs()) as $t) { $out[sanitize_title($t[0])] = $t; }
    return $out;
}
/** "lead_created" -> "Lead created". */
function mycrms_trigger_label(string $key): string {
    return ucfirst(str_replace(['followup', '_'], ['follow-up', ' '], $key));
}
function mycrms_render_templates(): void {
    echo '<section class="card" id="templates"><h2>Template Gallery</h2><p class="muted">One click creates a draft copy. Review it, then publish.</p><div class="wf-gallery">';
    foreach (mycrms_template_library() as $key => $t) {
        echo '<article class="wf-template" data-pv-graph="' . esc_attr((string) wp_json_encode(mycrms_preview_graph($t[2]), JSON_HEX_AMP)) . '"><h3>' . esc_html($t[0]) . '</h3><p>' . esc_html($t[1]) . '</p>'
            . '<small>Trigger: ' . esc_html(mycrms_trigger_label((string) $t[2]['trigger']['type'])) . ' · '. count($t[2]['nodes']) . ' steps</small>'
            . '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'
            . '<input type="hidden" name="action" value="mycrms_workflow_template">'
            . '<input type="hidden" name="template" value="' . esc_attr($key) . '">';
        wp_nonce_field('mycrms_workflow_template');
        echo '<button class="btn btn-small" type="submit">Use template</button></form></article>';
    }
    echo '</div></section>';
}
function mycrms_insert_draft(string $name, string $description, string $graph_json, string $trigger): int {
    global $wpdb;
    $wpdb->insert(mycrms_table('workflows'), [
        'name'=>substr($name, 0, 190),'description'=>$description,'status'=>'draft','trigger_type'=>$trigger,
        'graph_json'=>$graph_json,'version'=>1,'is_preset'=>0,'created_by'=>get_current_user_id(),
        'created_at'=>mycrms_now(),'updated_at'=>mycrms_now()]);
    return (int) $wpdb->insert_id;
}
add_action('admin_post_mycrms_workflow_template', function () {
    mycrms_check_nonce('mycrms_workflow_template');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager can create workflows.'); }
    $t = mycrms_template_library()[mycrms_request_key($_POST, 'template', '')] ?? null;
    if (!$t) { mycrms_notice_redirect('automations', 'Template not found.', true); }
    $id = mycrms_insert_draft($t[0], $t[1], wp_json_encode($t[2]), $t[2]['trigger']['type']);
    if (!$id) { mycrms_notice_redirect('automations', 'Could not create the workflow.', true); }
    mycrms_audit('workflow_draft', 'workflow', $id, $t[0]);
    mycrms_notice_redirect('automations/' . $id, 'Draft created from template. Review it before publishing.');
});
add_action('admin_post_mycrms_workflow_duplicate', function () {
    mycrms_check_nonce('mycrms_workflow_duplicate');
    if (mycrms_level() > 2) { wp_die('Only Owner/Manager can duplicate workflows.'); }
    global $wpdb;
    $w = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('workflows') . ' WHERE id=%d', (int) ($_POST['workflow_id'] ?? 0)));
    if (!$w) { mycrms_notice_redirect('automations', 'Workflow not found.', true); }
    $id = mycrms_insert_draft($w->name . ' (copy)', (string) $w->description, (string) $w->graph_json, (string) $w->trigger_type);
    if (!$id) { mycrms_notice_redirect('automations', 'Could not duplicate the workflow.', true); }
    mycrms_audit('workflow_duplicated', 'workflow', $id, $w->name);
    mycrms_notice_redirect('automations/' . $id, 'Duplicated as a draft.');
});

/* ---------------- "Is it running?" panel ---------------- */
/** Plain reasons why automations do nothing, late or only partly. Read only. $rows: workflow rows (name, status, graph_json). */
function mycrms_automation_health(array $rows, ?int $next_tick, int $now): array {
    $live = array_filter($rows, static fn($w) => $w->status === 'published');
    $out = [];
    if ($rows && !$live) {
        $out[] = 'Nothing is running. All ' . count($rows) . ' workflows are Draft or Paused, and those never start. '
            . (mycrms_level() <= 2 ? 'Press Activate on each workflow you want to use.' : 'Ask an Owner or Manager to activate one.');
    }
    $whatsapp = []; $no_pool = [];
    foreach ($live as $w) {
        foreach ((array) (mycrms_graph_decode($w->graph_json)['nodes'] ?? []) as $node) {
            $config = (array) ($node['config'] ?? []);
            if (($node['type'] ?? '') === 'send_whatsapp_template') { $whatsapp[$w->name] = 1; }
            if (($node['type'] ?? '') === 'assign' && empty($config['user_id']) && !mycrms_assign_pool($config)) { $no_pool[$w->name] = 1; }
        }
    }
    if ($no_pool) { $out[] = 'No one to assign leads to in: ' . implode(', ', array_keys($no_pool)) . '. Add an active Sales or Team Leader user in Team.'; }
    if ($whatsapp && !(mycrms_wa_paid() && mycrms_whatsapp_connected())) {
        $out[] = 'WhatsApp is not in automatic mode, so WhatsApp steps only add messages to the WhatsApp Queue. A person must press Send there.';
    }
    $late = $next_tick === null ? 0 : intdiv($now - $next_tick, MINUTE_IN_SECONDS);
    if ($next_tick === null || $late >= 15) {
        $out[] = ($next_tick === null ? 'The background runner is not scheduled.' : 'The background runner is ' . $late . ' minutes late.')
            . ' Waits, reminders and follow-up triggers run late when nobody opens the site. Add this cron job in your hosting panel, every 5 minutes: curl -s "'
            . site_url('wp-cron.php?doing_wp_cron') . '" >/dev/null 2>&1';
    }
    return $out;
}
function mycrms_render_automation_health(array $rows): void {
    $next = wp_next_scheduled('mycrms_automation_tick');
    $problems = mycrms_automation_health($rows, $next ? (int) $next : null, time());
    if (!$problems) { return; }
    echo '<section class="card wf-health" role="status"><strong>Check your automations</strong><ul>';
    foreach ($problems as $p) { echo '<li>' . esc_html($p) . '</li>'; }
    echo '</ul></section>';
}

/* ---------------- Run history ---------------- */
function mycrms_automation_runs(): void {
    global $wpdb;
    $statuses = ['running'=>'Running','waiting'=>'Waiting','waiting_event'=>'Waiting for event','completed'=>'Completed','exited'=>'Exited','failed'=>'Failed'];
    $status = isset($_GET['status']) ? sanitize_key(wp_unslash($_GET['status'])) : '';
    if (!isset($statuses[$status])) { $status = ''; }
    $wf = isset($_GET['workflow']) ? absint($_GET['workflow']) : 0;
    $q = isset($_GET['q']) ? sanitize_text_field(wp_unslash($_GET['q'])) : '';
    $page = max(1, isset($_GET['pg']) ? absint($_GET['pg']) : 1);
    $per = 25;

    $where = ['1=1']; $args = [];
    if (mycrms_level() > 2 || mycrms_access_scope() !== null) { [$sw, $sa] = mycrms_scope_where('l'); $where[] = $sw; $args = array_merge($args, $sa); }
    if ($status !== '') { $where[] = 'r.status=%s'; $args[] = $status; }
    if ($wf) { $where[] = 'r.workflow_id=%d'; $args[] = $wf; }
    if ($q !== '') { $where[] = 'l.name LIKE %s'; $args[] = '%' . $wpdb->esc_like($q) . '%'; }
    $args[] = $per + 1; $args[] = ($page - 1) * $per;
    $runs = $wpdb->get_results($wpdb->prepare('SELECT r.*, w.name workflow_name, w.graph_json, l.name lead_name FROM '
        . mycrms_table('workflow_runs') . ' r JOIN ' . mycrms_table('workflows') . ' w ON w.id=r.workflow_id JOIN '
        . mycrms_table('leads') . ' l ON l.id=r.lead_id WHERE ' . implode(' AND ', $where) . ' ORDER BY r.id DESC LIMIT %d OFFSET %d', $args));
    $more = count($runs) > $per;
    $runs = array_slice($runs, 0, $per);

    mycrms_automation_assets();
    echo '<div class="page-head"><div><h1>Automation Runs</h1><p class="subtitle">Open a run to see each step.</p></div>'
        . '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('automations')) . '">Back</a></div>';
    echo '<form class="card filters wf-filters" method="get" action="' . esc_url(mycrms_url('automations/runs')) . '">';
    echo '<label>Status'; mycrms_select('status', $statuses, $status, 'Any status'); echo '</label>';
    $options = [];
    foreach ($wpdb->get_results('SELECT id,name FROM ' . mycrms_table('workflows') . ' ORDER BY name') as $w) { $options[$w->id] = $w->name; }
    echo '<label>Workflow'; mycrms_select('workflow', $options, $wf ? (string) $wf : '', 'All workflows'); echo '</label>';
    echo '<label>Lead name<input type="search" name="q" value="' . esc_attr($q) . '"></label>'
        . '<button class="btn" type="submit">Filter</button></form>';
    if (!$runs) {
        echo '<section class="card">';
        mycrms_empty_state('pipeline', 'No runs found', 'Change the filters, or publish a workflow and wait for its trigger.');
        echo '</section>'; return;
    }
    $ids = array_map(static fn($r) => (int) $r->id, $runs);
    $steps = [];
    foreach ($wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mycrms_table('workflow_steps') . ' WHERE run_id IN ('
        . implode(',', array_fill(0, count($ids), '%d')) . ') ORDER BY id', $ids)) as $s) { $steps[$s->run_id][] = $s; }
    echo '<section class="card">';
    foreach ($runs as $run) {
        $labels = [];
        foreach ((array) (mycrms_graph_decode($run->graph_json)['nodes'] ?? []) as $node) {
            if (is_array($node) && isset($node['id'], $node['type'])) { $labels[$node['id']] = mycrms_describe_node($node); }
        }
        echo '<details class="wf-run"><summary><span class="wf-status is-' . esc_attr($run->status) . '">' . esc_html($statuses[$run->status] ?? $run->status) . '</span>'
            . '<strong>' . esc_html($run->lead_name) . '</strong><span>' . esc_html($run->workflow_name) . '</span>'
            . '<small>' . esc_html(mycrms_dt($run->started_at)) . ' · ' . (int) $run->step_count . ' steps</small></summary>';
        if (in_array($run->status, ['waiting','waiting_event'], true)) {
            $until = $run->status === 'waiting' ? $run->next_run_at : $run->timeout_at;
            echo '<p class="muted">' . esc_html($run->status === 'waiting' ? 'Resumes ' : 'Times out ') . esc_html(mycrms_dt($until)) . '</p>';
        }
        echo '<p><a href="' . esc_url(mycrms_url('leads/' . $run->lead_id)) . '">Open lead</a></p><ol class="wf-timeline">';
        foreach ($steps[$run->id] ?? [] as $step) {
            echo '<li class="is-' . esc_attr($step->status) . '"><strong>' . esc_html($labels[$step->node_id] ?? str_replace('_', ' ', $step->node_type)) . '</strong> '
                . '<span class="badge">' . esc_html($step->status) . '</span><small>'
                . ($step->message !== '' ? esc_html($step->message) . ' · ' : '') . esc_html(mycrms_dt($step->created_at)) . '</small></li>';
        }
        echo '</ol></details>';
    }
    $base = array_filter(['status'=>$status, 'workflow'=>$wf, 'q'=>$q]);
    echo '<div class="form-actions">';
    if ($page > 1) { echo '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('automations/runs', $base + ['pg'=>$page - 1])) . '">Newer</a>'; }
    if ($more) { echo '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('automations/runs', $base + ['pg'=>$page + 1])) . '">Older</a>'; }
    echo '</div></section>';
}
