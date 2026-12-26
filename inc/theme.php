<?php
/**
 * Appearance: each person picks light, dark or the device setting, and a color theme.
 * Stored per user (mycrm_theme, mycrm_accent), so it follows them to the phone app's CRM screen too.
 */
if (!defined('ABSPATH')) { exit; }

/**
 * key => [name, light [brand, strong, soft, sidebar, sidebar 2], dark [brand, fill, strong, soft, sidebar, sidebar 2]].
 * "indigo" is the built-in look and adds no CSS. White text on every light brand and dark fill stays readable.
 */
function mycrms_accents(): array {
    return [
        'indigo'   => ['Indigo', ['#2f45b0','#22348a','#ebeefa','#101a33','#1c2848'], ['#a3b3ff','#4657c4','#c2ccff','#222a4a','#0b0f19','#1a2135']],
        'teal'     => ['Teal', ['#0f6e6e','#0a5252','#e3f4f4','#0b2424','#133838'], ['#7fd8d8','#11706f','#a9e8e8','#173435','#081717','#122b2b']],
        'green'    => ['Forest', ['#1f7a45','#165a33','#e6f4ec','#0d2417','#173a26'], ['#86dba8','#1f7a45','#b0eac7','#183325','#09170f','#132b1d']],
        'plum'     => ['Plum', ['#7a2e7f','#5b2160','#f6ebf7','#250f27','#3c1a40'], ['#e0a6e4','#8b3a90','#f0c8f2','#342039','#170919','#2b132e']],
        'orange'   => ['Sunset', ['#a84a0b','#83390a','#fcefe4','#2a1608','#432411'], ['#ffb784','#a84a0b','#ffd2b0','#3a2718','#190d05','#2f1a0c']],
        'graphite' => ['Graphite', ['#374151','#1f2937','#eceef2','#111418','#252a32'], ['#cbd5e1','#4b5563','#e2e8f0','#2b313c','#0a0c0f','#1a1e25']],
    ];
}

function mycrms_user_accent(): string {
    $key = get_current_user_id() ? (string) get_user_meta(get_current_user_id(), 'mycrm_accent', true) : '';
    return isset(mycrms_accents()[$key]) ? $key : 'indigo';
}

/** The chosen colors, printed after the style sheets. Empty for the built-in look. */
function mycrms_accent_css(): string {
    $key = mycrms_user_accent();
    if ($key === 'indigo') { return ''; }
    [, $l, $d] = mycrms_accents()[$key];
    return '<style>' . mycrms_accent_rules('html:root', $l, $d) . '</style>';
}

function mycrms_accent_rules(string $root, array $l, array $d): string {
    return $root . '{--brand:' . $l[0] . ';--brand-fill:' . $l[0] . ';--brand-dark:' . $l[1] . ';--brand-soft:' . $l[2] . ';--sidebar:' . $l[3] . ';--sidebar-2:' . $l[4] . '}'
        . $root . '[data-theme="dark"]{--brand:' . $d[0] . ';--brand-fill:' . $d[1] . ';--brand-dark:' . $d[2] . ';--brand-soft:' . $d[3] . ';--sidebar:' . $d[4] . ';--sidebar-2:' . $d[5] . '}';
}

/** A small drawing of the CRM: side menu, button, highlighted row. */
function mycrms_look_mock(): string {
    return '<span class="look-mock" aria-hidden="true"><span class="lm-side"><i></i><i class="on"></i><i></i><i></i></span>'
        . '<span class="lm-main"><span class="lm-top"><b></b><em></em></span><span class="lm-card"><i></i><i></i></span><span class="lm-row"></span></span></span>';
}

/** The "Appearance" panel on the Profile page. */
function mycrms_appearance_panel(): void {
    $mode = (string) get_user_meta(get_current_user_id(), 'mycrm_theme', true);
    $mode = in_array($mode, ['light','dark'], true) ? $mode : 'system';
    $accent = mycrms_user_accent();
    echo '<section class="card" data-tab-panel="appearance" hidden><h2>Appearance</h2><p class="muted">Only you see your choice.</p>'
        . '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="mycrms_save_appearance">';
    wp_nonce_field('mycrms_save_appearance');
    // Rules for trying a theme on this page before saving it.
    echo '<style>';
    foreach (mycrms_accents() as $key => [, $l, $d]) { echo mycrms_accent_rules('html:root[data-accent="' . esc_attr($key) . '"]', $l, $d); }
    echo '</style><p class="muted">Pick one to try it. It changes the side menu, buttons, links and highlights.</p>';
    echo '<fieldset class="look-row"><legend>Color theme</legend>';
    foreach (mycrms_accents() as $key => [$name, $l, $d]) {
        $vars = '--ls:' . $l[3] . ';--lb:' . $l[0] . ';--lf:' . $l[2] . ';--lsd:' . $d[4] . ';--lbd:' . $d[1] . ';--lfd:' . $d[3];
        echo '<label class="look-pick look-card" style="' . esc_attr($vars) . '"><input type="radio" name="accent" value="' . esc_attr($key) . '"' . checked($accent, $key, false) . '>'
            . '<span>' . mycrms_look_mock() . esc_html($name) . '</span></label>';
    }
    echo '</fieldset><fieldset class="look-row"><legend>Mode</legend>';
    foreach (['system'=>'Same as device','light'=>'Light','dark'=>'Dark'] as $key => $label) {
        echo '<label class="look-pick"><input type="radio" name="mode" value="' . esc_attr($key) . '"' . checked($mode, $key, false) . '><span>' . esc_html($label) . '</span></label>';
    }
    echo '</fieldset><p class="look-unsaved" role="status" hidden>Preview only. Save to keep it.</p>'
        . '<button class="btn" type="submit">Save appearance</button></form></section>';
    echo '<script>(function(){var f=document.querySelector(\'[data-tab-panel="appearance"] form\'),d=document.documentElement;'
        . 'f.addEventListener("change",function(){var v=new FormData(f),m=v.get("mode");'
        . 'd.dataset.accent=v.get("accent");d.dataset.theme=m==="system"?(matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light"):m;'
        . 'f.querySelector(".look-unsaved").hidden=false;});})();</script>';
}

add_action('admin_post_mycrms_save_appearance', function (): void {
    mycrms_check_nonce('mycrms_save_appearance');
    $uid = get_current_user_id();
    if (!mycrms_can_use()) { wp_die('Not allowed.', '', 403); }
    $mode = mycrms_request_key($_POST, 'mode', 'system'); $accent = mycrms_request_key($_POST, 'accent', 'indigo');
    if (in_array($mode, ['light','dark'], true)) { update_user_meta($uid, 'mycrm_theme', $mode); } else { delete_user_meta($uid, 'mycrm_theme'); }
    update_user_meta($uid, 'mycrm_accent', isset(mycrms_accents()[$accent]) ? $accent : 'indigo');
    mycrms_notice_redirect('profile', 'Appearance saved.');
});
