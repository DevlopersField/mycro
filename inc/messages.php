<?php
/**
 * Messages: every text the CRM sends, and every shortcode, on one screen (/crm/messages/, Owner only).
 *
 * mycrms_shortcodes() is the one list of shortcodes. WhatsApp templates, emails, automations, campaigns and alerts all fill
 * them through mycrms_shortcode_map(), so a code works everywhere or nowhere.
 * Texts changed here: WhatsApp texts in mycrm_settings (as before), emails and alerts in the option mycrm_messages.
 */
if (!defined('ABSPATH')) { exit; }

/* ---------------- Shortcodes ---------------- */

/** code => [meaning, example, older name that also works]. These fill in from the lead, everywhere. */
function mycrms_shortcodes(): array {
    $s = mycrms_settings();
    return [
        '{name}'            => ['Lead\'s name', 'Ramesh Sharma', ''],
        '{phone}'           => ['Lead\'s phone number', '98765 43210', ''],
        '{email}'           => ['Lead\'s email', 'ramesh@example.com', ''],
        '{city}'            => ['Lead\'s city', 'Pune', ''],
        '{property}'        => ['Property you share, else what the lead asked for', '2 BHK, Baner', ''],
        '{stage}'           => ['Stage of the lead', 'Interested', ''],
        '{visit_date}'      => ['Date and time of the site visit', '28 Dec 2026, 11:00 am', '{site_visit_at}'],
        '{followup_date}'   => ['Date and time of the next follow-up', '27 Dec 2026, 4:00 pm', '{followup_at}'],
        '{agent_name}'      => ['Team member who has the lead', 'Priya', '{assignee}'],
        '{business_name}'   => ['Your business name', mycrms_app_name(), ''],
        '{business_number}' => ['Your WhatsApp number', mycrms_business_number($s) ?: '+91 98765 00000', ''],
    ];
}
/** The number customers see in messages: the one set for messages, else the public WhatsApp number. */
function mycrms_business_number(array $s): string {
    $own = trim((string) ($s['whatsapp_business_number'] ?? ''));
    if ($own !== '') { return $own; }
    $public = (string) preg_replace('/\D+/', '', (string) ($s['landing_whatsapp'] ?? ''));
    return $public !== '' ? '+' . $public : '';
}
/** code => value for one lead. $property: text of a property that is being shared. */
function mycrms_shortcode_map($lead, string $property = ''): array {
    $stage = (string) ($lead->stage ?? '');
    $map = ['{name}'=>(string) ($lead->name ?? '') ?: 'there','{phone}'=>(string) ($lead->phone ?? ''),'{email}'=>(string) ($lead->email ?? ''),
        '{city}'=>(string) ($lead->city ?? ''),'{stage}'=>(string) (mycrms_stages()[$stage] ?? $stage),
        '{visit_date}'=>mycrms_dt($lead->site_visit_at ?? null),'{followup_date}'=>mycrms_dt($lead->next_followup_at ?? null),
        '{agent_name}'=>mycrms_user_name((int) ($lead->assigned_to ?? 0)),
        '{property}'=>$property !== '' ? $property : ((string) ($lead->product_interest ?? '') ?: 'the property'),
        '{business_name}'=>mycrms_app_name(),'{business_number}'=>mycrms_business_number(mycrms_settings())];
    foreach (mycrms_shortcodes() as $code => [, , $old]) { if ($old !== '') { $map[$old] = $map[$code]; } }
    return $map;
}

/* ---------------- Emails and alerts ---------------- */

/** key => [group, title, where it is used, subject ('' = no subject), text, own codes: code => [meaning, example], codes that must stay, fills in from a lead]. */
function mycrms_message_defs(): array {
    $you = ['{team_name}'=>['Team member who gets the message', 'Priya']];
    $open = static fn(string $what, string $path) => ['{link}'=>[$what, mycrms_url($path)]];
    return [
        'assigned' => ['email', 'New lead given to a team member', 'Email to the team member, each time a lead is assigned.', 'New lead assigned in {business_name}',
            "Hi {team_name},\n\nA lead has been assigned to you: {name} ({phone}).\nOpen: {link}", $you + $open('Link to the lead', 'leads/12'), [], true],
        'assigned_many' => ['email', 'Several leads given at once', 'Email after a bulk assign or an import.', '{count} new leads assigned in {business_name}',
            "Hi {team_name},\n\n{count} leads have been assigned to you.\nOpen: {link}", $you + ['{count}'=>['Number of leads', '12']] + $open('Link to the leads list', 'leads'), [], false],
        'followups_due' => ['email', 'Follow-ups due today', 'Email each morning to people with follow-ups for today.', 'Follow-Ups due today',
            "Hi {team_name},\n\nYou have {count} follow-up(s) due today.\nOpen: {link}", $you + ['{count}'=>['Number of follow-ups', '4']] + $open('Link to Follow-Ups', 'follow-ups'), [], false],
        'daily_report' => ['email', 'Daily report', 'Email to Owner and Managers, when "Daily email report" is on in Settings, General.', 'Daily Report — {date}',
            '{report}', ['{date}'=>['Day of the report', '2026-12-25'],'{report}'=>['The numbers of the day', "New leads: 8\nCalls: 41\nBookings: 1"]], ['{report}'], false],
        'welcome_user' => ['email', 'New team member: login details', 'Email when you add a person on the Team page and the CRM makes the password.', 'Your {business_name} login',
            "Hi {team_name},\n\nYour CRM account is ready.\nLogin: {link}\nEmail: {login_email}\nTemporary password: {password}\n\nPlease change your password after logging in.",
            $you + $open('Login page', 'login') + ['{login_email}'=>['Email to log in with', 'priya@example.com'],'{password}'=>['Temporary password', '••••••••']], ['{link}', '{password}'], false],
        'password_reset' => ['email', 'Password reset', 'Email when you press Reset password on the Team page.', '{business_name} password reset',
            "Hi {team_name},\n\nPassword reset link:\n{reset_link}\n\nCRM login: {link}", $you + ['{reset_link}'=>['Link to set a new password', mycrms_url('login') . '?reset=…']] + $open('Login page', 'login'), ['{reset_link}'], false],
        'email_change' => ['email', 'Confirm a new email address', 'Email when a person changes the email in their Profile.', 'Confirm your {business_name} email change',
            "Hi {team_name},\n\nConfirm this email address for {business_name}:\n{confirm_link}\n\nThis link expires in 24 hours.", $you + ['{confirm_link}'=>['Link to confirm', mycrms_url('profile') . '?confirm=…']], ['{confirm_link}'], false],
        'bell_assigned' => ['alert', 'New lead given to you (bell)', 'Notification in the CRM and in the phone app.', 'New lead assigned', '{name} ({phone})', [], [], true],
        'bell_many' => ['alert', 'Several leads given to you (bell)', 'Notification in the CRM and in the phone app.', '{count} leads assigned to you', 'Open your leads list to see them.', ['{count}'=>['Number of leads', '12']], [], false],
    ];
}
/** Alert headings on WhatsApp that can be changed: key of mycrms_alert_words() => when it is sent. */
function mycrms_message_alert_defs(): array {
    return ['new_lead'=>'A new lead arrives','given'=>'A lead is given to this person','again'=>'A known lead asks again','nobody'=>'A new lead has no owner','untouched'=>'Nobody called a lead in time',
        'visit_new'=>'A site visit is booked','visit_done'=>'A site visit is done','visit_miss'=>'The customer did not come','won'=>'A lead is booked','lost'=>'A lead is rejected',
        'overdue'=>'Overdue follow-ups','bot'=>'The chatbot needs a person','daily'=>'Daily summary','weekly'=>'Weekly summary','hello'=>'Answer to "Hi"','clear'=>'Nothing left for today','off'=>'Answer to STOP'];
}
function mycrms_messages_saved(): array { $m = get_option('mycrm_messages', []); return is_array($m) ? $m : []; }

/** [subject, text] ready to send. $vars: the message's own codes. Values are never searched for codes again. */
function mycrms_message(string $key, array $vars = [], $lead = null): array {
    [, , , $subject, $body] = mycrms_message_defs()[$key];
    $saved = (array) (mycrms_messages_saved()[$key] ?? []);
    $map = $vars + ($lead ? mycrms_shortcode_map($lead) : ['{business_name}'=>mycrms_app_name(),'{business_number}'=>mycrms_business_number(mycrms_settings())]);
    $subject = strtr((string) ($saved['subject'] ?? $subject), $map);
    return [trim((string) preg_replace('/[\r\n]+/', ' ', $subject)), strtr((string) ($saved['body'] ?? $body), $map)];
}
function mycrms_message_mail(string $to, string $key, array $vars = [], $lead = null): bool {
    [$subject, $body] = mycrms_message($key, $vars, $lead);
    return (bool) wp_mail($to, $subject, $body);
}

/** What is wrong with a text, or ''. $own: codes of this message besides the general ones. Pure apart from the code list. */
function mycrms_message_problem(string $text, array $own, array $must, bool $lead): string {
    $ok = $own;
    foreach (mycrms_shortcodes() as $code => [, , $old]) { if ($lead || in_array($code, ['{business_name}', '{business_number}'], true)) { $ok[] = $code; if ($old !== '') { $ok[] = $old; } } }
    preg_match_all('/\{[^{}\s]{1,40}\}/u', $text, $m);
    $bad = array_values(array_unique(array_diff($m[0], $ok)));
    if ($bad) { return implode(', ', $bad) . (count($bad) > 1 ? ' do' : ' does') . ' not work here. Use the buttons below the text.'; }
    foreach ($must as $code) { if (!str_contains($text, $code)) { return $code . ' must stay in the text, or the message is useless.'; } }
    return '';
}

/* ---------------- Save ---------------- */
add_action('admin_post_mycrms_save_messages', static function (): void {
    mycrms_check_nonce('mycrms_save_messages');
    if (mycrms_level() !== 1) { wp_die('Messages are for the Owner only.', '', 403); }
    $read = static fn($v, int $max): string => is_string($v) ? trim(mb_substr(sanitize_textarea_field(wp_unslash($v)), 0, $max)) : '';
    $errors = []; $typed = [];
    // WhatsApp texts stay in mycrm_settings, where the phone app and older versions look for them.
    $s = mycrms_settings(); $codes = array_keys(mycrms_shortcodes());
    foreach (mycrms_message_wa_fields() as $field => [$label, $needed]) {
        if (!isset($_POST[$field])) { continue; }
        $text = $read($_POST[$field], 1000);
        $why = $text === '' ? ($needed ? 'The text is empty.' : '') : mycrms_message_problem($text, [], [], true);
        if ($why !== '') { $errors[$field] = $why; $typed[$field] = $text; } else { $s[$field] = $text; }
    }
    foreach (array_keys(mycrms_template_settings()) as $type) {
        foreach (['image', 'video'] as $kind) {
            $field = 'whatsapp_media_' . $type . '_' . $kind;
            if (!isset($_POST[$field]) || !is_string($_POST[$field])) { continue; }
            // Not sanitize_text_field(): it deletes "%20" and the like, which breaks the link.
            $s[$field] = esc_url_raw(substr(trim(wp_unslash($_POST[$field])), 0, 500), ['https', 'http']);
        }
    }
    update_option('mycrm_settings', $s, false);

    $saved = mycrms_messages_saved(); $posted = (array) ($_POST['msg'] ?? []);
    foreach (mycrms_message_defs() as $key => [, , , $subject, $body, $own, $must, $lead]) {
        if (!isset($posted[$key]) || !is_array($posted[$key])) { continue; }
        $new = ['subject'=>str_replace("\n", ' ', $read($posted[$key]['subject'] ?? '', 190)),'body'=>$read($posted[$key]['body'] ?? '', 3000)];
        $why = $new['subject'] === '' || $new['body'] === '' ? 'Subject and text are both needed.'
            : (mycrms_message_problem($new['subject'], array_keys($own), [], $lead) ?: mycrms_message_problem($new['body'], array_keys($own), $must, $lead));
        if ($why !== '') { $errors['msg_' . $key] = $why; $typed['msg_' . $key] = $new; continue; }
        if ($new === ['subject'=>$subject,'body'=>$body]) { unset($saved[$key]); } else { $saved[$key] = $new; } // unchanged: a later version may improve it
    }
    $words = mycrms_alert_words(true);
    foreach ((array) ($_POST['alert'] ?? []) as $key => $langs) {
        if (!isset(mycrms_message_alert_defs()[$key]) || !is_array($langs)) { continue; }
        foreach (['en', 'hi', 'hinglish'] as $i => $lang) {
            $text = str_replace("\n", ' ', $read($langs[$lang] ?? '', 160));
            if ($text === '' || $text === $words[$key][$i]) { unset($saved['alert'][$key][$lang]); } else { $saved['alert'][$key][$lang] = $text; }
        }
        if (empty($saved['alert'][$key])) { unset($saved['alert'][$key]); }
    }
    if (empty($saved['alert'])) { unset($saved['alert']); }
    update_option('mycrm_messages', $saved, false);
    mycrms_audit('messages_saved', 'settings');
    if ($errors) {
        set_transient('mycrms_msg_err_' . get_current_user_id(), [$errors, $typed], 5 * MINUTE_IN_SECONDS);
        mycrms_notice_redirect('messages', mycrms_plural(count($errors), 'message') . ' not saved. See the red note. Everything else is saved.', true);
    }
    mycrms_notice_redirect('messages', 'Messages saved.');
});

/* ---------------- Screen: /crm/messages/ ---------------- */

/** WhatsApp text settings: field => [label, may not be empty]. */
function mycrms_message_wa_fields(): array {
    $out = [];
    foreach (mycrms_template_settings() as [$base, $label]) {
        $out[$base] = [$label, true];
        foreach (['hi'=>'Hindi', 'hinglish'=>'Hinglish'] as $lang => $name) { $out[$base . '_' . $lang] = [$label . ', ' . $name, false]; }
    }
    return $out;
}
/** Buttons that put a code into the text. */
function mycrms_message_chips(array $codes): string {
    $h = '<div class="msg-chips" role="group" aria-label="Put a shortcode into the text">';
    foreach ($codes as $code => $meaning) { $h .= '<button type="button" class="token-chip" data-insert="' . esc_attr($code) . '" title="' . esc_attr($meaning) . '">' . esc_html($code) . '</button>'; }
    return $h . '</div>';
}
function mycrms_message_open(string $title, string $used, bool $error, bool $changed): void {
    echo '<details class="msg-item"' . ($error ? ' open' : '') . '><summary><span><strong>' . esc_html($title) . '</strong>' . ($changed ? ' <span class="badge">Changed</span>' : '') . '<small>' . esc_html($used) . '</small></span></summary>';
}
/** One text box with its buttons, preview and "Original text". */
function mycrms_message_area(string $name, string $label, string $value, string $default, array $codes, string $error, string $kind): void {
    echo '<div class="msg-area" data-msg="' . esc_attr($kind) . '"><div><label>' . esc_html($label) . '<textarea name="' . esc_attr($name) . '" rows="5" maxlength="' . ($kind === 'wa' ? 1000 : 3000) . '" data-default="' . esc_attr($default) . '"' . ($error !== '' ? ' aria-invalid="true"' : '') . '>' . esc_textarea($value) . '</textarea></label>'
        . ($error !== '' ? '<p class="field-error" role="alert">' . esc_html($error) . '</p>' : '') . mycrms_message_chips($codes)
        . ($default !== '' ? '<button type="button" class="link-btn" data-original>Use the original text</button>' : '') . '</div><div class="msg-preview"></div></div>';
}

function mycrms_page_messages(): void {
    if (mycrms_level() !== 1) { mycrms_notice_redirect('', 'You do not have access to that screen.', true); }
    $s = mycrms_settings(); $saved = mycrms_messages_saved(); $all = mycrms_shortcodes();
    [$errors, $typed] = (array) get_transient('mycrms_msg_err_' . get_current_user_id()) + [[], []];
    $errors = (array) $errors; $typed = (array) $typed;
    delete_transient('mycrms_msg_err_' . get_current_user_id());
    $lead_codes = array_map(static fn($c) => $c[0], $all);
    $general = array_intersect_key($lead_codes, ['{business_name}'=>1, '{business_number}'=>1]);
    $defaults = mycrms_language_defaults() + mycrms_message_wa_originals();

    echo '<div class="page-head"><div><h1>Messages</h1><p class="subtitle">Every text the CRM sends. Saving sends nothing.</p></div></div>'
        . '<nav class="msg-nav" aria-label="On this page"><a href="#msg-codes">Shortcodes</a><a href="#msg-wa">WhatsApp</a><a href="#msg-email">Emails</a><a href="#msg-alert">Alerts</a><a href="#msg-more">Automations, campaigns, chatbot</a></nav>';

    echo '<section class="card" id="msg-codes"><h2>Shortcodes</h2><p class="muted">A shortcode is filled in by itself when the message is made. They work in WhatsApp messages, automations, campaigns and lead emails. Press one to copy it.</p><div class="msg-codes">';
    foreach ($all as $code => [$meaning, $example, $old]) {
        echo '<div class="msg-code"><button type="button" class="token-chip" data-copy-code="' . esc_attr($code) . '" aria-label="Copy ' . esc_attr($code) . '">' . esc_html($code) . '</button><span>' . esc_html($meaning)
            . '<small>Example: ' . esc_html($example) . ($old !== '' ? ' · ' . esc_html($old) . ' works too' : '') . '</small></span></div>';
    }
    echo '</div><details><summary>Codes that work in one message only</summary><div class="msg-codes">';
    $one = [];
    foreach (mycrms_message_defs() as [, $title, , , , $own]) { foreach ($own as $code => [$meaning]) { $one[$code][$meaning][] = $title; } }
    foreach ($one as $code => $uses) {
        echo '<div class="msg-code"><code>' . esc_html($code) . '</code><span>';
        foreach ($uses as $meaning => $titles) { echo '<span>' . esc_html($meaning) . '</span><small>' . esc_html(implode(', ', $titles)) . '</small>'; }
        echo '</span></div>';
    }
    echo '</div></details></section>';

    echo '<form method="post" id="msg-form" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="mycrms_save_messages">';
    wp_nonce_field('mycrms_save_messages');

    echo '<section class="card" id="msg-wa"><h2>WhatsApp to customers</h2><p class="muted">The WhatsApp buttons and the WhatsApp Queue use these. The lead\'s language picks the text. An empty Hindi or Hinglish box sends the English text.</p>';
    $where = ['welcome'=>'First message to a new lead.','follow_up'=>'Follow-ups and the WhatsApp Queue.','site_visit'=>'A visit is booked, and visit reminders.','property'=>'Share button of a property.'];
    foreach (mycrms_template_settings() as $type => [$base, $label]) {
        $bad = array_intersect_key($errors, [$base=>1, $base . '_hi'=>1, $base . '_hinglish'=>1]);
        mycrms_message_open($label, $where[$type] ?? '', (bool) $bad, (string) $s[$base] !== (string) ($defaults[$base] ?? ''));
        mycrms_message_area($base, 'English', (string) ($typed[$base] ?? $s[$base]), (string) ($defaults[$base] ?? ''), $lead_codes, (string) ($errors[$base] ?? ''), 'wa');
        echo '<details' . (count($bad) > (isset($bad[$base]) ? 1 : 0) ? ' open' : '') . '><summary>Hindi, Hinglish, image and video</summary>';
        foreach (['hi'=>'Hindi', 'hinglish'=>'Hinglish'] as $lang => $name) {
            $f = $base . '_' . $lang;
            mycrms_message_area($f, $name, (string) ($typed[$f] ?? $s[$f] ?? ''), (string) ($defaults[$f] ?? ''), $lead_codes, (string) ($errors[$f] ?? ''), 'wa');
        }
        foreach (['image'=>'Image link (optional)', 'video'=>'Video link (optional)'] as $kind => $name) {
            $f = 'whatsapp_media_' . $type . '_' . $kind;
            echo '<label>' . esc_html($name) . '<input type="url" name="' . esc_attr($f) . '" maxlength="500" placeholder="https://" value="' . esc_attr((string) ($s[$f] ?? '')) . '"></label>';
        }
        echo '<p class="muted">Links are added at the end of the message. WhatsApp shows them as links, not as files.</p></details></details>';
    }
    echo '</section>';

    foreach (['email'=>['Emails', 'The CRM sends these to your team. Emails to leads are in Automations and Campaigns. The CRM sends no SMS.'], 'alert'=>['Alerts to your team', 'Bell and phone app first, then the WhatsApp alerts.']] as $group => [$heading, $text]) {
        echo '<section class="card" id="msg-' . $group . '"><h2>' . esc_html($heading) . '</h2><p class="muted">' . esc_html($text) . '</p>';
        foreach (mycrms_message_defs() as $key => [$in, $title, $used, $subject, $body, $own, , $lead]) {
            if ($in !== $group) { continue; }
            $now = (array) ($typed['msg_' . $key] ?? $saved[$key] ?? []) + ['subject'=>$subject,'body'=>$body];
            $error = (string) ($errors['msg_' . $key] ?? '');
            mycrms_message_open($title, $used, $error !== '', isset($saved[$key]));
            $sample = array_map(static fn($c) => $c[1], $own);
            echo '<div class="msg-mail" data-sample="' . esc_attr((string) wp_json_encode((object) $sample)) . '"><label>' . ($group === 'email' ? 'Subject' : 'Title') . '<input name="msg[' . esc_attr($key) . '][subject]" maxlength="190" data-default="' . esc_attr($subject) . '" value="' . esc_attr((string) $now['subject']) . '"></label>';
            mycrms_message_area('msg[' . $key . '][body]', 'Text', (string) $now['body'], $body, array_map(static fn($c) => $c[0], $own) + ($lead ? $lead_codes : $general), $error, $group === 'email' ? 'mail' : 'bell');
            echo '</div></details>';
        }
        if ($group === 'alert') {
            $words = mycrms_alert_words(true);
            mycrms_message_open('WhatsApp alerts: first line', 'Name, phone, time and link are added below it by themselves. Who gets which alert: WhatsApp Alerts.', false, !empty($saved['alert']));
            echo '<div class="msg-words"><div class="msg-word msg-word-head"><span>Sent when</span><span>English</span><span>Hindi</span><span>Hinglish</span></div>';
            foreach (mycrms_message_alert_defs() as $key => $when) {
                echo '<div class="msg-word"><span>' . esc_html($when) . '</span>';
                foreach (['en'=>'English', 'hi'=>'Hindi', 'hinglish'=>'Hinglish'] as $lang => $name) {
                    $i = ['en'=>0, 'hi'=>1, 'hinglish'=>2][$lang];
                    echo '<input name="alert[' . esc_attr($key) . '][' . $lang . ']" maxlength="160" aria-label="' . esc_attr($when . ', ' . $name) . '" placeholder="' . esc_attr($words[$key][$i]) . '" value="' . esc_attr((string) ($saved['alert'][$key][$lang] ?? $words[$key][$i])) . '">';
                }
                echo '</div>';
            }
            echo '</div><p class="muted">Empty a box to get the original words back.</p></details>';
        }
        echo '</section>';
    }
    echo '<div class="msg-save"><button class="btn" type="submit">Save messages</button></div></form>';

    echo '<section class="card" id="msg-more"><h2>Automations, campaigns, chatbot</h2><p class="muted">These texts belong to their own screen. The same shortcodes work there.</p>';
    foreach (mycrms_message_workflows() as [$id, $name, $status, $texts]) {
        echo '<div class="list-row"><div><strong>' . esc_html($name) . '</strong> <span class="badge">' . esc_html(ucfirst($status)) . '</span><small class="muted">' . esc_html(mb_strimwidth(implode(' · ', $texts), 0, 160, '…')) . '</small></div><a class="btn btn-ghost btn-small" href="' . esc_url(mycrms_url('automations/' . $id)) . '">Edit</a></div>';
    }
    foreach ([['Campaigns and funnels', 'Messages to many leads.', 'campaigns'], ['WhatsApp Chatbot', 'Answers to customers. It has its own codes, shown there.', 'chatbot'], ['Paid WhatsApp template', 'The text is kept at Meta. The CRM only knows its name.', 'settings#tab-whatsapp']] as [$name, $what, $route]) {
        [$path, $hash] = array_pad(explode('#', $route), 2, '');
        echo '<div class="list-row"><div><strong>' . esc_html($name) . '</strong><small class="muted">' . esc_html($what) . '</small></div><a class="btn btn-ghost btn-small" href="' . esc_url(mycrms_url($path) . ($hash !== '' ? '#' . $hash : '')) . '">Open</a></div>';
    }
    echo '</section><script defer src="' . esc_url(MYCRMS_URL . 'assets/js/messages.js?ver=' . MYCRMS_VERSION . '.' . (int) @filemtime(MYCRMS_PATH . 'assets/js/messages.js')) . '"></script>';
}
/** The built-in English WhatsApp texts. */
function mycrms_message_wa_originals(): array {
    return ['whatsapp_welcome_template'=>'Hi {name}, thank you for your enquiry. How can we help you today?',
        'whatsapp_followup_template'=>'Hi {name}, following up on your property enquiry. When is a good time to talk?',
        'whatsapp_site_visit_template'=>'Hi {name}, your site visit is scheduled. Please let us know if you need directions or a time change.',
        'whatsapp_property_template'=>'Hi {name}, sharing a property that may match your requirement: {property}'];
}
/** Workflows that write to somebody: [id, name, status, texts]. */
function mycrms_message_workflows(): array {
    global $wpdb; $out = [];
    foreach ((array) $wpdb->get_results('SELECT id, name, status, graph_json FROM ' . mycrms_table('workflows') . ' ORDER BY name LIMIT 100') as $w) {
        $texts = [];
        foreach ((array) (mycrms_graph_decode((string) $w->graph_json)['nodes'] ?? []) as $node) {
            $c = (array) ($node['config'] ?? []); $type = (string) ($node['type'] ?? '');
            if ($type === 'send_email') { $texts[] = 'Email: ' . (string) ($c['subject'] ?? ''); }
            if ($type === 'send_whatsapp_template') { $texts[] = 'WhatsApp: ' . ((string) ($c['message'] ?? '') ?: 'text from this screen'); }
            if ($type === 'notify') { $texts[] = 'Alert: ' . (string) ($c['title'] ?? ''); }
        }
        if ($texts) { $out[] = [(int) $w->id, (string) $w->name, (string) $w->status, $texts]; }
    }
    return $out;
}
