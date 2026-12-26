<?php
/**
 * Visual previews for message templates (assets/js/preview.js draws them).
 * Read-only: nothing here sends or stores a message.
 */
if (!defined('ABSPATH')) { exit; }

/** JSON data for the preview script. Every value is drawn with textContent, never as HTML. */
function mycrms_preview_config(): array {
    $s = mycrms_settings();
    $host = preg_replace('/^www\./', '', strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST)));
    $wa = [];
    foreach (mycrms_whatsapp_templates() as $key => $t) { $wa[$key] = ['label'=>$t['label'],'text'=>(string) $t['text']]; }
    return [
        'business'=>mycrms_app_name(),
        'logo'=>mycrms_company_logo_url(),
        // The same defaults and filters wp_mail() uses, so the preview names the real sender.
        'fromName'=>(string) apply_filters('wp_mail_from_name', 'WordPress'),
        'fromEmail'=>(string) apply_filters('wp_mail_from', 'wordpress@' . $host),
        'api'=>mycrms_wa_paid() && mycrms_whatsapp_connected(),
        'templateName'=>(string) $s['whatsapp_template_name'],
        'templateLanguage'=>(string) $s['whatsapp_template_language'],
        'templates'=>$wa,
        'samples'=>mycrms_preview_samples(),
        'tokens'=>array_keys(mycrms_shortcodes()),
    ];
}

/** Shortcode => sample value, older names included. */
function mycrms_preview_samples(): array {
    $out = [];
    foreach (mycrms_shortcodes() as $code => [, $example, $old]) { $out[$code] = $example; if ($old !== '') { $out[$old] = $example; } }
    return $out;
}

/** Trigger and steps of a gallery template, for the small flow drawing. */
function mycrms_preview_graph(array $graph): array {
    $trigger = (string) ($graph['trigger']['type'] ?? '');
    $steps = [];
    foreach ($graph['nodes'] as $node) {
        $config = (array) ($node['config'] ?? []);
        if ($node['type'] === 'send_whatsapp_template') {
            $config['wa_template'] = mycrms_wa_step_template($config, (object) ['trigger_type'=>$trigger]);
        }
        $steps[] = ['type'=>(string) $node['type'],'config'=>$config];
    }
    return ['trigger'=>$trigger,'steps'=>$steps];
}

/** Lead page: the exact click-to-chat texts for this lead. */
function mycrms_preview_lead_attr($lead): string {
    $out = [];
    foreach (mycrms_whatsapp_templates() as $key => $t) {
        if ($key === 'property') { continue; }
        $out[] = ['label'=>$t['label'],'text'=>mycrms_render_whatsapp_template($key, $lead)];
    }
    return esc_attr((string) wp_json_encode($out, JSON_HEX_AMP));
}
