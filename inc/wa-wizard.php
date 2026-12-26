<?php
/**
 * WhatsApp Setup: /crm/whatsapp-setup/ (Owner). Four short steps: number, Meta webhook, chatbot, team alerts.
 *
 * Nothing is stored twice. The number and secrets go through mycrms_wa_apply_credentials() into mycrm_settings, the bot
 * into mycrm_bot, and team numbers into each profile. whatsapp_mode is never switched to paid here: chatbot replies and
 * alerts are free service messages, and templates stay blocked in Free mode.
 */
if (!defined('ABSPATH')) { exit; }

/* ---------------- Shared with Settings > WhatsApp ---------------- */

/** Puts the posted number, IDs and secrets into the settings array. A blank secret keeps the saved one. */
function mycrms_wa_apply_credentials(array $s, array $post): array {
    $s['whatsapp_business_number'] = substr(mycrms_request_text($post, 'whatsapp_business_number'), 0, 32);
    $s['whatsapp_phone_number_id'] = preg_replace('/\D+/', '', mycrms_request_text($post, 'whatsapp_phone_number_id'));
    $s['whatsapp_business_account_id'] = preg_replace('/\D+/', '', mycrms_request_text($post, 'whatsapp_business_account_id'));
    if (!empty($post['clear_whatsapp_secrets'])) {
        $s['whatsapp_access_token'] = ''; $s['whatsapp_app_secret'] = ''; $s['whatsapp_verify_token'] = '';
        $s['whatsapp_connection_status'] = 'not_connected'; $s['whatsapp_display_number'] = '';
    }
    foreach (['whatsapp_access_token','whatsapp_app_secret','whatsapp_verify_token'] as $key) {
        $value = is_string($post[$key] ?? null) ? trim(wp_unslash($post[$key])) : '';
        if ($value !== '') { $s[$key] = $value; }
    }
    if ($s['whatsapp_phone_number_id'] === '' || ($s['whatsapp_access_token'] === '' && mycrms_whatsapp_token() === '')) { $s['whatsapp_connection_status'] = 'not_connected'; }
    return $s;
}
/** Asks Meta for the saved number's details and stores the result. No message is sent. [ok, message]. */
function mycrms_wa_run_test(): array {
    $settings = mycrms_settings();
    if ($settings['whatsapp_phone_number_id'] === '' || mycrms_whatsapp_token() === '') { return [false, 'Save the Phone Number ID and access token before testing.']; }
    $result = mycrms_whatsapp_api_request('GET', $settings['whatsapp_phone_number_id'] . '?fields=display_phone_number,verified_name,quality_rating');
    $settings['whatsapp_last_tested_at'] = mycrms_now();
    if (!$result['ok']) {
        $settings['whatsapp_connection_status'] = 'not_connected';
        update_option('mycrm_settings', $settings, false);
        mycrms_audit('whatsapp_test_failed', 'settings', 0, $result['message']);
        return [false, 'WhatsApp connection test failed: ' . $result['message']];
    }
    $settings['whatsapp_connection_status'] = 'connected';
    $settings['whatsapp_display_number'] = sanitize_text_field((string) ($result['data']['display_phone_number'] ?? ''));
    update_option('mycrm_settings', $settings, false);
    mycrms_audit('whatsapp_connected', 'settings', 0, $settings['whatsapp_display_number']);
    return [true, 'WhatsApp Business API connected' . ($settings['whatsapp_display_number'] ? ': ' . $settings['whatsapp_display_number'] : '') . '.'];
}
/** Makes and saves a new verify token. It can be copied for one hour, then it is hidden. */
function mycrms_wa_new_verify_token(): void {
    $s = mycrms_settings(); $s['whatsapp_verify_token'] = wp_generate_password(32, false);
    update_option('mycrm_settings', $s, false);
    set_transient('mycrms_vt_show_' . get_current_user_id(), $s['whatsapp_verify_token'], HOUR_IN_SECONDS);
    mycrms_audit('verify_token_rotated', 'settings');
}

/* ---------------- Has Meta reached the CRM? ---------------- */

/** Called by the webhook after the signature check. Remembers when our own number last received a message. */
function mycrms_wa_note_inbound(array $value): void {
    $mine = (string) mycrms_settings()['whatsapp_phone_number_id'];
    if (empty($value['messages']) || $mine === '' || (string) ($value['metadata']['phone_number_id'] ?? '') !== $mine) { return; }
    $old = (array) get_option('mycrm_wa_last_in', []);
    if (($old['id'] ?? '') === $mine && strtotime((string) ($old['at'] ?? '')) > current_time('timestamp') - MINUTE_IN_SECONDS) { return; }
    update_option('mycrm_wa_last_in', ['id'=>$mine,'at'=>mycrms_now()], false);
}
/** Time of the last message received on the saved number, or ''. */
function mycrms_wa_last_in(): string {
    global $wpdb;
    $o = get_option('mycrm_wa_last_in', []);
    if (is_array($o) && !empty($o['at'])) { return ($o['id'] ?? '') === (string) mycrms_settings()['whatsapp_phone_number_id'] ? (string) $o['at'] : ''; }
    if (get_option('mycrm_bot_db') !== '1') { return ''; }
    $at = (string) $wpdb->get_var('SELECT MAX(created_at) FROM ' . mycrms_table('bot_messages') . " WHERE sender='customer'"); // chats from before this was recorded
    return strtotime($at) ? $at : '';
}

/* ---------------- State ---------------- */

/** Active members who can get at least one alert. */
function mycrms_wizard_people(): array {
    return array_values(array_filter(mycrms_alert_members(), static fn(int $uid): bool => get_user_meta($uid, 'mycrm_active', true) !== '0' && (mycrms_alert_allowed($uid) || mycrms_alert_plans($uid))));
}
/** What is needed: [step, text when done, text when missing, done]. */
function mycrms_wizard_checks(): array {
    $people = count(array_filter(mycrms_wizard_people(), static fn(int $uid): bool => mycrms_alert_can($uid) && (mycrms_alert_user_events($uid) || mycrms_alert_plans($uid))));
    return [
        [1, 'Number connected', 'Connect the number', mycrms_whatsapp_connected()],
        [1, 'App secret saved', 'Add the app secret', mycrms_whatsapp_app_secret() !== ''],
        [2, 'Website is public', 'Website needs https://', !mycrms_integrations_unreachable(rest_url())],
        [2, 'Meta token ready', 'Make the verify token', mycrms_whatsapp_verify_token() !== ''],
        [2, 'Message received', 'No message received yet', mycrms_wa_last_in() !== ''],
        [3, 'Chatbot is ON', 'Chatbot is OFF', !mycrms_module_denied('chatbot') && !empty(mycrms_bot_config()['enabled'])],
        [4, 'Alerts ON: ' . mycrms_plural($people, 'person', 'people'), 'Nobody gets alerts yet', $people > 0],
    ];
}
/** step => done */
function mycrms_wizard_done(array $checks): array {
    $done = [1=>true,2=>true,3=>true,4=>true];
    foreach ($checks as [$step, , , $ok]) { $done[$step] = $done[$step] && $ok; }
    return $done;
}
/** Button for other screens. Owner only. */
function mycrms_wizard_link(string $label = 'WhatsApp Setup', string $class = 'btn'): string {
    return mycrms_level() !== 1 || mycrms_module_denied('settings') ? '' : '<a class="' . esc_attr($class) . '" href="' . esc_url(mycrms_url('whatsapp-setup')) . '">' . esc_html($label) . '</a>';
}

/* ---------------- Screen ---------------- */

function mycrms_page_wa_wizard(array $parts): void {
    $checks = mycrms_wizard_checks(); $done = mycrms_wizard_done($checks);
    $names = [1=>'Number', 2=>'Meta', 3=>'Bot', 4=>'Team', 'done'=>'Ready'];
    $now = (string) ($parts[1] ?? '');
    if (!isset($names[$now])) { $now = (string) (array_search(false, $done, true) ?: 'done'); }
    echo '<div class="wz"><div class="page-head"><h1>WhatsApp Setup</h1></div><nav aria-label="Setup steps"><ol class="wz-steps">';
    foreach ($names as $key => $name) {
        $ok = $key === 'done' ? !in_array(false, $done, true) : $done[$key];
        echo '<li class="' . ($ok ? 'ok' : '') . '"><a href="' . esc_url(mycrms_url('whatsapp-setup/' . $key)) . '"' . ((string) $key === $now ? ' aria-current="step"' : '') . '><span class="wz-dot" aria-hidden="true">' . ($ok ? '✓' : ($key === 'done' ? '★' : (int) $key)) . '</span>'
            . esc_html($name) . ($ok ? '<span class="sr-only"> (done)</span>' : '') . '</a></li>';
    }
    echo '</ol></nav>';
    if ($now === '1') { mycrms_wizard_number(); }
    elseif ($now === '2') { mycrms_wizard_meta(); }
    elseif ($now === '3') { mycrms_wizard_bot(); }
    elseif ($now === '4') { mycrms_wizard_team(); }
    else { mycrms_wizard_ready($checks); }
    echo '</div>';
}
function mycrms_wizard_nav(int $step): void {
    echo '<div class="wz-nav">' . ($step > 1 ? '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('whatsapp-setup/' . ($step - 1))) . '">Back</a>' : '<span></span>')
        . '<a class="btn btn-ghost" href="' . esc_url(mycrms_url('whatsapp-setup/' . ($step < 4 ? $step + 1 : 'done'))) . '">' . ($step < 4 ? 'Next' : 'Finish') . '</a></div>';
}
/** Shown only when paid templates were switched on in Settings. */
function mycrms_wizard_paid_note(): void {
    if (!mycrms_wa_paid()) { return; }
    echo '<div class="wz-warn"><p><strong>Paid messages are ON.</strong> The bot and alerts do not need them.</p>' . mycrms_post_form('mycrms_wa_setup_free') . '<button class="btn btn-ghost" type="submit">Turn paid OFF</button></form></div>';
}

function mycrms_wizard_number(): void {
    $s = mycrms_settings();
    echo '<section class="card"><div class="wz-head"><h2>1. Connect your number</h2><span class="badge ' . (mycrms_whatsapp_connected() ? 'status-available">Connected' : 'status-rented">Not connected') . '</span></div>'
        . '<details class="wz-more"><summary>Where do I find these?</summary><p>No number yet? Buy a new SIM. It must receive an OTP by SMS or call.</p><ol><li>Open <a href="https://developers.facebook.com/apps" target="_blank" rel="noopener">Meta Apps</a>. Create a <b>WhatsApp</b> app.</li>'
        . '<li><b>API Setup</b>: add a spare number. Copy the two IDs.</li><li><b>Business settings &gt; System users</b>: assign your app and WhatsApp account. Make a token with <code>whatsapp_business_messaging</code> and <code>whatsapp_business_management</code>.</li>'
        . '<li><b>App settings &gt; Basic</b>: copy the App secret.</li></ol></details>' . mycrms_post_form('mycrms_wa_setup_number');
    mycrms_wa_setup_input('Business number', 'whatsapp_business_number', (string) ($s['whatsapp_business_number'] ?: $s['whatsapp_display_number']), '\s*\+?[0-9][0-9\s\-]{7,20}', 'Customers and team message this number.', 'inputmode="tel" placeholder="+91 98765 43210"');
    mycrms_wa_setup_input('Phone Number ID', 'whatsapp_phone_number_id', (string) $s['whatsapp_phone_number_id'], '\s*[0-9]{8,30}\s*', 'From Meta. Digits only.', 'inputmode="numeric" required');
    mycrms_wa_setup_input('Account ID', 'whatsapp_business_account_id', (string) $s['whatsapp_business_account_id'], '\s*[0-9]{8,30}\s*', 'WhatsApp Business Account ID.', 'inputmode="numeric"');
    mycrms_wa_setup_secret('Access token', 'whatsapp_access_token', mycrms_whatsapp_token(), '\s*\S{30,}\s*', 'Long-lasting token, not the temporary one.');
    mycrms_wa_setup_secret('App secret', 'whatsapp_app_secret', mycrms_whatsapp_app_secret(), '\s*[A-Za-z0-9]{16,}\s*', 'Letters and numbers.');
    echo '<button class="btn wz-main" type="submit">Save and test</button></form>';
    mycrms_wizard_paid_note();
    echo '</section>';
    mycrms_wizard_nav(1);
}

function mycrms_wizard_meta(): void {
    $last = mycrms_wa_last_in(); $to = mycrms_alert_business_number();
    $fixed = defined('MYCRM_WHATSAPP_VERIFY_TOKEN') && MYCRM_WHATSAPP_VERIFY_TOKEN; $saved = mycrms_whatsapp_verify_token();
    $show = (string) get_transient('mycrms_vt_show_' . get_current_user_id()); $show = $saved !== '' && hash_equals($saved, $show) ? $show : '';
    echo '<section class="card"><h2>2. Paste in Meta</h2>';
    if (mycrms_integrations_unreachable(rest_url())) { echo '<div class="wz-warn" role="alert"><p><strong>Meta cannot reach this website.</strong> Use your live <b>https://</b> website.</p></div>'; }
    echo '<ol class="wz-do"><li>In your Meta app, open <b>WhatsApp &gt; Configuration</b>.</li><li>Paste these two. Press <b>Verify and save</b>.</li></ol>'
        . '<label for="wz-url">Callback URL</label><div class="wz-copy"><input id="wz-url" type="text" readonly value="' . esc_attr(rest_url('mycrm/v1/whatsapp/webhook')) . '"><button class="btn" type="button" data-copy-target="wz-url">Copy</button></div>';
    if ($show !== '') {
        echo '<label for="wz-token">Verify token</label><div class="wz-copy"><input id="wz-token" type="text" readonly autocomplete="off" value="' . esc_attr($show) . '"><button class="btn" type="button" data-copy-target="wz-token">Copy</button></div><small class="muted">Copy it now. It hides after one hour.</small>';
    } elseif ($fixed) {
        echo '<p><b>Verify token:</b> it is in wp-config.php.</p>';
    } else {
        echo mycrms_post_form('mycrms_wa_setup_token', 0, $saved !== '' ? mycrms_confirm_attrs('New verify token', 'Make a new token? Then paste it in Meta again.', 'Make new token') : '') . '<label for="wz-token">Verify token</label><div class="wz-copy"><input id="wz-token" type="text" readonly disabled value="' . esc_attr($saved !== '' ? 'Saved and hidden' : 'Not made yet') . '">'
            . '<button class="btn" type="submit">' . ($saved !== '' ? 'New token' : 'Make token') . '</button></div></form>';
    }
    echo '<ol class="wz-do" start="3"><li>Beside <b>messages</b>, press <b>Subscribe</b>.</li><li>Send <b>Hi</b> to your business number from any phone.</li></ol>'
        . '<div class="wz-live' . ($last !== '' ? ' ok' : '') . '" id="wz-live" role="status" data-nonce="' . esc_attr(wp_create_nonce('mycrms_wa_setup_status')) . '"><span>Message received</span><strong>' . ($last !== '' ? 'Yes' : 'Not yet') . '</strong><small>' . ($last !== '' ? esc_html(mycrms_dt($last)) : 'Checking…') . '</small></div>'
        . ($to !== '' ? '<a class="btn btn-wa wz-main" target="_blank" rel="noopener" href="' . esc_url('https://wa.me/' . $to . '?text=Hi') . '">Send Hi</a>' : '') . '</section>';
    if ($last === '') { // looks for the first message for ten minutes, only while this page is in view
        echo '<script>(function(){var b=document.getElementById("wz-live"),n=0,s=b.querySelector("small"),t=setInterval(function(){if(document.hidden)return;if(++n>120){clearInterval(t);s.textContent="Reload to check again.";return;}'
            . 'fetch(' . wp_json_encode(admin_url('admin-ajax.php')) . ',{method:"POST",credentials:"same-origin",body:new URLSearchParams({action:"mycrms_wa_setup_status",_wpnonce:b.dataset.nonce})}).then(function(r){return r.json();}).then(function(j){'
            . 'if(!j.success||!j.data.at)return;clearInterval(t);b.classList.add("ok");b.querySelector("strong").textContent="Yes";s.textContent=j.data.at;}).catch(function(){});},5000);})();</script>';
    }
    mycrms_wizard_nav(2);
}

function mycrms_wizard_bot(): void {
    echo '<section class="card"><h2>3. Chatbot</h2>';
    if (mycrms_module_denied('chatbot')) {
        echo '<p>The chatbot is turned off in <a href="' . esc_url(mycrms_url('access')) . '">Features &amp; Access</a>.</p></section>'; mycrms_wizard_nav(3); return;
    }
    $c = mycrms_bot_config(); $missing = mycrms_bot_missing();
    if ($missing) {
        $first = mycrms_wizard_done(mycrms_wizard_checks())[1] ? 2 : 1; // where the first missing thing is filled in
        echo '<div class="wz-warn"><p><strong>Do first:</strong> ' . esc_html(implode(', ', $missing)) . '.</p><a class="btn btn-small" href="' . esc_url(mycrms_url('whatsapp-setup/' . $first)) . '">Go to step ' . $first . '</a></div>';
    }
    echo mycrms_post_form('mycrms_wa_setup_bot') . '<label class="check wz-switch"><input type="checkbox" name="enabled" value="1"' . checked(!empty($c['enabled']), true, false) . '> <span>Bot replies to customers</span></label>'
        . '<label>Bot name<input name="bot_name" maxlength="60" required placeholder="Priya" value="' . esc_attr((string) $c['bot_name']) . '"></label>'
        . '<label>Team calling number<input name="team_phone" type="tel" maxlength="20" pattern="\s*\+?[0-9][0-9\s\-]{6,18}" title="Digits only, like +91 98765 43210" placeholder="+91 98765 43210" value="' . esc_attr((string) $c['team_phone']) . '"><small class="muted">Given to customers who want a person.</small></label>'
        . '<button class="btn wz-main" type="submit">Save</button></form><p><a href="' . esc_url(mycrms_url('chatbot/test')) . '">Try the bot</a></p></section>';
    mycrms_wizard_nav(3);
}

function mycrms_wizard_team(): void {
    echo '<section class="card"><h2>4. Team alerts</h2>';
    if (mycrms_module_denied('whatsapp-alerts')) {
        echo '<p>Alerts are turned off in <a href="' . esc_url(mycrms_url('access')) . '">Features &amp; Access</a>.</p></section>'; mycrms_wizard_nav(4); return;
    }
    echo '<p>Add each person’s own WhatsApp number.</p>' . mycrms_post_form('mycrms_wa_setup_team');
    foreach (mycrms_wizard_people() as $uid) {
        $p = mycrms_alert_prefs($uid); $name = mycrms_user_name($uid);
        echo '<fieldset class="wz-person"><legend>' . esc_html($name) . ' <small class="muted">' . esc_html(mycrms_role_label($uid)) . '</small></legend>'
            . '<input type="tel" name="phone[' . (int) $uid . ']" inputmode="tel" maxlength="20" aria-label="' . esc_attr('WhatsApp number of ' . $name) . '" placeholder="+91 98765 43210" value="' . esc_attr((string) get_user_meta($uid, 'mycrm_phone', true)) . '">'
            . (mycrms_phone_confirmed($uid) ? '' : '<label class="check"><input type="checkbox" name="confirm[' . (int) $uid . ']" value="1"> <span>Confirm: this number is theirs</span></label>')
            . '<label class="check"><input type="checkbox" name="on[' . (int) $uid . ']" value="1"' . checked($p['on'] && !$p['owner_off'], true, false) . '> <span>Alerts</span></label></fieldset>';
    }
    echo '<button class="btn wz-main" type="submit">Save</button></form><p><a href="' . esc_url(mycrms_url('team')) . '">Add a team member</a></p></section>';
    $to = mycrms_alert_business_number();
    echo '<section class="card"><h2>Send Hi every day</h2><p>Each person sends <b>Hi</b> once a day' . ($to !== '' ? ' to <b>+' . esc_html($to) . '</b>' : '') . '. Free alerts then come for 24 hours.</p>';
    if ($to !== '') {
        $link = 'https://wa.me/' . $to . '?text=Hi';
        echo '<div class="btn-row"><a class="btn btn-wa" target="_blank" rel="noopener" href="' . esc_url($link) . '">Send Hi</a>'
            . '<a class="btn btn-ghost" target="_blank" rel="noopener" href="' . esc_url('https://wa.me/?text=' . rawurlencode('For daily ' . mycrms_app_name() . ' alerts, open this link every morning and send Hi: ' . $link)) . '">Tell my team</a></div>';
    } else { echo '<p><a href="' . esc_url(mycrms_url('whatsapp-setup/1')) . '">Add the business number first</a></p>'; }
    echo '</section>';
    mycrms_wizard_nav(4);
}

/** A link customers tap to start a chat with the business number. */
function mycrms_wizard_chat_link(): void {
    $to = mycrms_alert_business_number();
    if ($to === '') { return; }
    $link = 'https://wa.me/' . $to . '?text=Hi';
    echo '<section class="card"><h2>Your chat link</h2><p>Share it on your website, ads and visiting card. It opens a chat with your number.</p>'
        . '<div class="wz-copy"><input id="wz-chat" type="text" readonly aria-label="Chat link" value="' . esc_attr($link) . '"><button class="btn" type="button" data-copy-target="wz-chat">Copy</button></div>'
        . '<p><a class="btn btn-wa" target="_blank" rel="noopener" href="' . esc_url($link) . '">Test the link</a></p></section>';
}

function mycrms_wizard_ready(array $checks): void {
    $left = count(array_filter($checks, static fn($c) => !$c[3]));
    echo '<section class="card wz-ready' . ($left ? '' : ' ok') . '"><h2>' . ($left ? $left . ' left to do' : '✓ Ready') . '</h2><ul>';
    foreach ($checks as [$step, $yes, $no, $ok]) {
        echo '<li class="' . ($ok ? 'ok' : '') . '"><span aria-hidden="true">' . ($ok ? '✓' : '!') . '</span><b>' . esc_html($ok ? $yes : $no) . '</b>' . ($ok ? '' : '<a class="btn btn-small" href="' . esc_url(mycrms_url('whatsapp-setup/' . $step)) . '">Fix</a>') . '</li>';
    }
    echo '</ul>' . (mycrms_wa_paid() ? '' : '<p>Paid messages are OFF.</p>') . '</section>';
    mycrms_wizard_paid_note();
    mycrms_wizard_chat_link();
    echo '<div class="btn-row"><a class="btn btn-ghost" href="' . esc_url(mycrms_url('chatbot')) . '">Chatbot</a><a class="btn btn-ghost" href="' . esc_url(mycrms_url('whatsapp-alerts')) . '">Alerts</a><a class="btn btn-ghost" href="' . esc_url(mycrms_url('settings') . '#tab-whatsapp') . '">Advanced</a></div>';
}

/* ---------------- Saving ---------------- */

/** First line of every handler. */
function mycrms_wizard_guard(string $action): void {
    mycrms_check_nonce($action);
    if (mycrms_level() !== 1) { wp_die('Only the Owner can set up WhatsApp.', '', 403); }
}
add_action('admin_post_mycrms_wa_setup_number', function (): void {
    mycrms_wizard_guard('mycrms_wa_setup_number');
    $old = mycrms_settings(); $s = mycrms_wa_apply_credentials($old, $_POST);
    if ($s['whatsapp_phone_number_id'] !== $old['whatsapp_phone_number_id']) { $s['whatsapp_connection_status'] = 'not_connected'; $s['whatsapp_display_number'] = ''; }
    update_option('mycrm_settings', $s, false);
    if (mycrms_whatsapp_verify_token() === '') { mycrms_wa_new_verify_token(); }
    mycrms_audit('settings_updated', 'settings', 0, 'WhatsApp number');
    if ($s['whatsapp_phone_number_id'] === '' || mycrms_whatsapp_token() === '') { mycrms_notice_redirect('whatsapp-setup/1', 'Saved. Now add the Phone Number ID and access token.', true); }
    [$ok, $message] = mycrms_wa_run_test();
    if (!$ok) { mycrms_notice_redirect('whatsapp-setup/1', 'Saved. ' . $message, true); }
    $s = mycrms_settings();
    if ($s['whatsapp_business_number'] === '' && $s['whatsapp_display_number'] !== '') { $s['whatsapp_business_number'] = $s['whatsapp_display_number']; update_option('mycrm_settings', $s, false); }
    if (mycrms_whatsapp_app_secret() === '') { mycrms_notice_redirect('whatsapp-setup/1', 'Connected. Now add the App secret.', true); }
    mycrms_notice_redirect('whatsapp-setup/2', 'Number connected.');
});
add_action('admin_post_mycrms_wa_setup_free', function (): void {
    mycrms_wizard_guard('mycrms_wa_setup_free');
    $s = mycrms_settings(); $s['whatsapp_mode'] = 'free';
    update_option('mycrm_settings', $s, false);
    mycrms_audit('settings_updated', 'settings', 0, 'Paid WhatsApp messages off');
    mycrms_notice_redirect('whatsapp-setup', 'Paid messages are OFF.');
});
add_action('admin_post_mycrms_wa_setup_token', function (): void {
    mycrms_wizard_guard('mycrms_wa_setup_token');
    if (defined('MYCRM_WHATSAPP_VERIFY_TOKEN')) { mycrms_notice_redirect('whatsapp-setup/2', 'The verify token is set in wp-config.php.', true); }
    mycrms_wa_new_verify_token();
    mycrms_notice_redirect('whatsapp-setup/2', 'Token ready. Copy it into Meta.');
});
add_action('wp_ajax_mycrms_wa_setup_status', function (): void {
    mycrms_wizard_guard('mycrms_wa_setup_status');
    $at = mycrms_wa_last_in();
    wp_send_json_success(['at'=>$at !== '' ? mycrms_dt($at) : '']);
});
add_action('admin_post_mycrms_wa_setup_bot', function (): void {
    mycrms_wizard_guard('mycrms_wa_setup_bot');
    $c = (array) get_option('mycrm_bot', []);
    $c['bot_name'] = mb_substr(mycrms_request_text($_POST, 'bot_name'), 0, 60);
    $c['team_phone'] = mycrms_bot_clean_phone(mycrms_request_text($_POST, 'team_phone'));
    update_option('mycrm_bot', $c, false);
    mycrms_audit('bot_setup_saved', 'settings');
    $on = !empty($_POST['enabled']);
    if ($on !== !empty($c['enabled']) && ($error = mycrms_bot_set_enabled($on)) !== '') { mycrms_notice_redirect('whatsapp-setup/3', 'Saved, but the bot is OFF. ' . $error, true); }
    mycrms_notice_redirect('whatsapp-setup/4', $on ? 'The bot is ON.' : 'Saved. The bot is OFF.');
});
add_action('admin_post_mycrms_wa_setup_team', function (): void {
    mycrms_wizard_guard('mycrms_wa_setup_team');
    $phones = (array) ($_POST['phone'] ?? []); $switch = (array) ($_POST['on'] ?? []); $errors = [];
    foreach (mycrms_wizard_people() as $uid) {
        if (!is_string($phones[$uid] ?? null)) { continue; }
        $phone = mycrms_request_text($phones, (string) $uid); $on = !empty($switch[$uid]); $confirm = !empty(((array) ($_POST['confirm'] ?? []))[$uid]); $p = mycrms_alert_prefs($uid);
        if (!$confirm && $phone === (string) get_user_meta($uid, 'mycrm_phone', true) && $on === ($p['on'] && !$p['owner_off'])) { continue; } // nothing changed for this person
        if (($error = mycrms_alert_save_person($uid, $phone, $on, $confirm)) !== '') { $errors[] = mycrms_user_name($uid) . ': ' . $error; }
    }
    mycrms_notice_redirect('whatsapp-setup/4', $errors ? 'Not saved for ' . implode(' ', $errors) : 'Team saved. Now send Hi.', (bool) $errors);
});
