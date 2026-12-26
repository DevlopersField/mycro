<?php
/**
 * "+ Add new" inside dropdowns: Source, Lost reason, Stage, Pipeline.
 * Saved once in an option, so every screen that lists them shows the new item.
 */
if (!defined('ABSPATH')) { exit; }

/** Owner-added items: kind (source|reason) => key => label. */
function mycrms_custom_list(string $kind): array {
    $all = function_exists('get_option') ? get_option('mycrm_custom_' . $kind, []) : [];
    return is_array($all) ? $all : [];
}

/** Stages and pipelines follow "Edit pipelines and stages" (Owner unless granted); sources and reasons also Manager. */
function mycrms_quickadd_allowed(string $kind): bool {
    $level = mycrms_level();
    return in_array($kind, ['source','reason'], true) ? ($level === 1 || $level === 2) : (in_array($kind, ['stage','pipeline'], true) && mycrms_can_edit_pipelines());
}

/** Returns [key, label] of the new (or already existing) item, or a string with the reason it failed. */
function mycrms_quickadd(string $kind, string $label, string $pipeline = '') {
    $label = mb_substr(trim($label), 0, 40);
    if ($label === '') { return 'Type a name first.'; }
    if ($kind === 'source' || $kind === 'reason') {
        $existing = $kind === 'source' ? mycrms_sources() : mycrms_rejection_reasons();
        foreach ($existing as $key => $have) { if (strcasecmp($have, $label) === 0) { return [(string) $key, $have]; } }
        $key = substr(sanitize_key(str_replace(' ', '_', remove_accents($label))), 0, 40);
        // Keys starting with '_' are the screens' own choices (__add__, _won).
        if ($key === '' || isset($existing[$key]) || is_numeric($key) || str_starts_with($key, '_')) { $key = 'c_' . bin2hex(random_bytes(4)); }
        update_option('mycrm_custom_' . $kind, mycrms_custom_list($kind) + [$key=>$label], true);
        return [$key, $label];
    }
    $cfg = mycrms_pipeline_config();
    if ($kind === 'pipeline') {
        foreach ($cfg['pipelines'] as $id => $p) { if (strcasecmp($p['name'], $label) === 0) { return [(string) $id, $p['name']]; } }
        $id = 'p_' . bin2hex(random_bytes(4));
        $cfg['pipelines'][$id] = ['name'=>$label,'stages'=>[
            mycrms_stage_def(mycrms_new_stage_key(), 'New', 10), mycrms_stage_def(mycrms_new_stage_key(), 'In progress', 40),
            mycrms_stage_def(mycrms_new_stage_key(), 'Won', 100, 'won', ['deal']), mycrms_stage_def(mycrms_new_stage_key(), 'Lost', 0, 'lost', ['reason']),
        ]];
        mycrms_save_pipeline_config($cfg);
        return [$id, $label];
    }
    if (!isset($cfg['pipelines'][$pipeline])) { $pipeline = $cfg['default']; }
    foreach ($cfg['pipelines'][$pipeline]['stages'] as $st) { if (strcasecmp($st['label'], $label) === 0) { return [$st['key'], $st['label']]; } }
    $key = mycrms_new_stage_key();
    $stages = $cfg['pipelines'][$pipeline]['stages'];
    $at = count($stages);
    foreach ($stages as $i => $st) { if ($st['type'] !== 'open') { $at = $i; break; } } // before Won and Lost
    array_splice($stages, $at, 0, [mycrms_stage_def($key, $label, 20)]);
    $cfg['pipelines'][$pipeline]['stages'] = $stages;
    mycrms_save_pipeline_config($cfg);
    return [$key, mycrms_stages()[$key]];
}

add_action('wp_ajax_mycrms_quickadd', function (): void {
    if (!check_ajax_referer('mycrms_quickadd', '_wpnonce', false)) { wp_send_json_error(['message'=>'Session expired. Refresh the page.'], 403); }
    $kind = mycrms_request_key($_POST, 'kind');
    if (!mycrms_quickadd_allowed($kind)) { wp_send_json_error(['message'=>'You cannot add this. Ask the Owner.'], 403); }
    $done = mycrms_quickadd($kind, mycrms_request_text($_POST, 'label'), mycrms_request_key($_POST, 'pipeline'));
    if (is_string($done)) { wp_send_json_error(['message'=>$done]); }
    mycrms_audit('quick_add', 'settings', 0, $kind . ': ' . $done[1]);
    wp_send_json_success(['key'=>$done[0],'label'=>$done[1]]);
});

/** Printed in the page footer for users who may add something. */
function mycrms_quickadd_foot(): void {
    $kinds = array_values(array_filter(['source','reason','stage','pipeline'], 'mycrms_quickadd_allowed'));
    if (!$kinds) { return; }
    $data = ['url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('mycrms_quickadd'),'kinds'=>$kinds,
        'pipelines'=>mycrms_pipeline_options(),'stagePipeline'=>array_map(static fn($s) => $s['pipeline'], mycrms_stage_map())];
    echo '<script>window.MYCRM_ADD=' . wp_json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>';
    echo '<script defer src="' . esc_url(MYCRMS_URL . 'assets/js/quickadd.js?ver=' . MYCRMS_VERSION . '.' . (int) @filemtime(MYCRMS_PATH . 'assets/js/quickadd.js')) . '"></script>';
}
