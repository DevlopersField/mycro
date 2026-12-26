<?php
/**
 * Settings > WhatsApp: a link to WhatsApp Setup (inc/wa-wizard.php) and, under Advanced, paid templates and
 * every connection field. Nothing here calls Meta or sends a message; the Test connection button posts to the
 * Owner-only mycrms_whatsapp_test handler.
 */
if (!defined('ABSPATH')) { exit; }

/** One plain settings input. The pattern is only a first check; saving cleans the value again. */
function mycrms_wa_setup_input(string $label, string $name, string $value, string $pattern, string $help, string $attrs = ''): void {
    echo '<label>' . esc_html($label) . '<input name="' . esc_attr($name) . '" value="' . esc_attr($value) . '" pattern="' . esc_attr($pattern)
        . '" title="' . esc_attr($help) . '" autocomplete="off" ' . $attrs . '><small class="muted">' . esc_html($help) . '</small></label>';
}

/** A secret input that never prints the saved value. */
function mycrms_wa_setup_secret(string $label, string $name, string $saved, string $pattern, string $help): void {
    $hint = $saved === '' ? 'Paste here' : 'Saved ' . mycrms_secret_mask($saved) . ' — leave blank to keep';
    echo '<label>' . esc_html($label) . '<input type="password" name="' . esc_attr($name) . '" value="" placeholder="' . esc_attr($hint)
        . '" pattern="' . esc_attr($pattern) . '" title="' . esc_attr($help) . '" autocomplete="new-password"><small class="muted">' . esc_html($help) . '</small></label>';
}

/** Current state as [badge class, text, detail]. Read from saved settings only. */
function mycrms_wa_setup_status(array $s): array {
    $free = !mycrms_wa_paid();
    if ($free && !mycrms_whatsapp_connected() && $s['whatsapp_phone_number_id'] === '') {
        return ['stage-attempted', 'Not connected', 'You can send from your own phone. The chatbot and alerts need WhatsApp Setup.'];
    }
    $tested = $s['whatsapp_last_tested_at'] ? 'Last tested: ' . mycrms_dt($s['whatsapp_last_tested_at']) : '';
    if (mycrms_whatsapp_connected()) {
        return ['status-available', $free ? 'Connected. Paid messages are OFF' : 'Connected. Paid messages are ON', trim($s['whatsapp_display_number'] . ' ' . $tested)];
    }
    if ($s['whatsapp_phone_number_id'] === '' || mycrms_whatsapp_token() === '') {
        return ['stage-attempted', 'Setup not finished', 'Phone Number ID and access token are still needed.'];
    }
    return $tested === ''
        ? ['stage-attempted', 'Not tested yet', 'Save, then press Test connection.']
        : ['stage-attempted', 'Last test failed or settings were cleared', $tested . '. Check the ID and token, save, then test again.'];
}

/** WhatsApp inside the settings form. The fields stay here, under Advanced, because this form saves them too. */
function mycrms_wa_setup_fields(array $s): void {
    $paid = mycrms_wa_paid();
    [$class, $title, $detail] = mycrms_wa_setup_status($s);
    echo '<div class="full settings-section" id="settings-whatsapp" data-setting-tab="whatsapp"><div class="wz-cta"><div><h2>WhatsApp</h2>'
        . '<p><span class="badge ' . esc_attr($class) . '">' . esc_html($title) . '</span> <span class="muted">' . esc_html($detail) . '</span></p></div>'
        . mycrms_wizard_link('Open WhatsApp Setup') . '</div><p class="muted">Number, chatbot and team alerts in 4 short steps.</p></div>';

    echo '<div class="full settings-section" data-setting-tab="whatsapp"><details class="wz-adv" id="wa-wizard"><summary>Advanced: paid messages and connection details</summary>'
        . '<h3>Paid template messages</h3>'
        . '<label class="check"><input type="radio" name="whatsapp_mode" value="free"' . checked($paid, false, false) . '> <span><strong>OFF (free)</strong><br>'
        . '<small class="muted">The chatbot and alerts work. You send other messages from the WhatsApp Queue.</small></span></label>'
        . '<label class="check"><input type="radio" name="whatsapp_mode" value="api"' . checked($paid, true, false) . '> <span><strong>ON (Meta bills you)</strong><br>'
        . '<small class="muted">Automations send your approved template by themselves. Needs a payment method in Meta.</small></span></label>';
    mycrms_wa_setup_input('Approved Template Name', 'whatsapp_template_name', (string) $s['whatsapp_template_name'], '\s*[a-z0-9_]+\s*', 'Only for paid messages. The template needs exactly one variable: the customer\'s name.');
    mycrms_wa_setup_input('Template Language', 'whatsapp_template_language', (string) $s['whatsapp_template_language'], '\s*[a-z]{2,3}(_[A-Z]{2,4})?\s*', 'A language code, such as en, en_US or hi.');

    echo '<h3>Connection details</h3><p class="muted">Easier in WhatsApp Setup.</p>';
    mycrms_wa_setup_input('Phone Number ID', 'whatsapp_phone_number_id', (string) $s['whatsapp_phone_number_id'], '\s*[0-9]{8,30}\s*', 'Digits only. Not the phone number itself.', 'inputmode="numeric"');
    mycrms_wa_setup_input('WhatsApp Business Account ID', 'whatsapp_business_account_id', (string) $s['whatsapp_business_account_id'], '\s*[0-9]{8,30}\s*', 'Digits only.', 'inputmode="numeric"');
    mycrms_wa_setup_secret('Access Token', 'whatsapp_access_token', mycrms_whatsapp_token(), '\s*\S{30,}\s*', 'One long line with no spaces.');
    mycrms_wa_setup_secret('App Secret', 'whatsapp_app_secret', mycrms_whatsapp_app_secret(), '\s*[A-Za-z0-9]{16,}\s*', 'Letters and numbers only.');
    mycrms_wa_setup_secret('Webhook Verify Token', 'whatsapp_verify_token', mycrms_whatsapp_verify_token(), '\s*\S{8,}\s*', 'Your own password. The same text goes into Meta.');
    mycrms_verify_token_display();
    echo '<p><strong>Callback URL</strong></p><p class="secret-field"><input id="wa-callback" type="text" readonly value="' . esc_attr(rest_url('mycrm/v1/whatsapp/webhook')) . '">'
        . '<button class="btn btn-ghost btn-small" type="button" data-copy-target="wa-callback">Copy</button></p>'
        . '<p><button class="btn btn-ghost" type="submit" form="mycrms-wa-test" formnovalidate>Test connection</button> <span class="muted">Save first. No message is sent.</span></p>'
        . '<label class="check"><input type="checkbox" name="clear_whatsapp_secrets" value="1"> Clear the saved token, app secret and verify token</label>'
        . '<p class="muted">Developers: you can define <code>MYCRM_WHATSAPP_ACCESS_TOKEN</code>, <code>MYCRM_WHATSAPP_APP_SECRET</code> and <code>MYCRM_WHATSAPP_VERIFY_TOKEN</code> in wp-config.php.</p>'
        . '<h3>Free limit</h3><p class="muted">Up to 1,000 free replies per number each month, only within 24 hours of the person\'s last message.</p>'
        . '<h3>Run timed alerts and automations on time (free)</h3><p class="muted">Add this cron job in your hosting panel:</p>'
        . '<pre>*/5 * * * * curl -s "' . esc_html(site_url('wp-cron.php?doing_wp_cron')) . '" &gt;/dev/null 2&gt;&amp;1</pre></details>';
    // A wrong value inside the closed part would block Save with no visible message: open it.
    echo '<script>document.getElementById("wa-wizard").addEventListener("invalid",function(){this.open=true;},true);</script></div>';
}
