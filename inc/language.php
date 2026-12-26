<?php
/**
 * Per-lead preferred language (English, Hindi, Hinglish) for WhatsApp messages,
 * and the optional image and video links added to each message.
 * The texts are edited on the Messages screen (inc/messages.php). English is the existing template; an empty Hindi or Hinglish box falls back to it.
 */
if (!defined('ABSPATH')) { exit; }

/** '' is English, so every existing lead keeps the old wording. */
function mycrms_languages(): array { return [''=>'English', 'hi'=>'Hindi', 'hinglish'=>'Hinglish']; }

/** Template key => [setting that holds its English text, label]. */
function mycrms_template_settings(): array {
    return [
        'welcome'=>['whatsapp_welcome_template', 'Welcome'],
        'follow_up'=>['whatsapp_followup_template', 'Follow-up'],
        'site_visit'=>['whatsapp_site_visit_template', 'Site Visit'],
        'property'=>['whatsapp_property_template', 'Property Share'],
    ];
}

/** Built-in texts. They apply only while the setting was never saved. */
function mycrms_language_defaults(): array {
    $links = [];
    foreach (array_keys(mycrms_template_settings()) as $type) {
        $links['whatsapp_media_' . $type . '_image'] = '';
        $links['whatsapp_media_' . $type . '_video'] = '';
    }
    return $links + [
        'whatsapp_welcome_template_hi'=>'नमस्ते {name} जी, आपकी पूछताछ के लिए धन्यवाद। हम आपकी किस तरह मदद कर सकते हैं?',
        'whatsapp_followup_template_hi'=>'नमस्ते {name} जी, आपकी प्रॉपर्टी पूछताछ के बारे में बात करनी थी। आपसे बात करने का सही समय कब रहेगा?',
        'whatsapp_site_visit_template_hi'=>'नमस्ते {name} जी, आपकी साइट विज़िट तय हो गई है। रास्ता जानना हो या समय बदलना हो तो कृपया हमें बताएँ।',
        'whatsapp_property_template_hi'=>'नमस्ते {name} जी, आपकी ज़रूरत के हिसाब से एक प्रॉपर्टी भेज रहे हैं: {property}',
        'whatsapp_welcome_template_hinglish'=>'Hi {name} ji, enquiry ke liye thank you. Hum aapki kaise help kar sakte hain?',
        'whatsapp_followup_template_hinglish'=>'Hi {name} ji, aapki property enquiry ka follow-up hai. Baat karne ka sahi time kab rahega?',
        'whatsapp_site_visit_template_hinglish'=>'Hi {name} ji, aapki site visit schedule ho gayi hai. Directions chahiye ya time change karna ho to batayein.',
        'whatsapp_property_template_hinglish'=>'Hi {name} ji, aapki requirement ke hisaab se ek property share kar rahe hain: {property}',
    ];
}

/** "Hindi", "hi", "Hinglish"... from a form or CSV. Anything else is English. */
function mycrms_language_key(string $value): string {
    $value = strtolower(trim($value));
    if (in_array($value, ['hi','hindi','हिंदी','हिन्दी'], true)) { return 'hi'; }
    return $value === 'hinglish' ? 'hinglish' : '';
}

/** The template in the lead's language, or $english when there is none. */
function mycrms_template_in_language(string $type, $lead, string $english): string {
    $lang = mycrms_language_key((string) ($lead->preferred_language ?? ''));
    $base = mycrms_template_settings()[$type][0] ?? '';
    if ($lang === '' || $base === '') { return $english; }
    $text = (string) (mycrms_settings()[$base . '_' . $lang] ?? '');
    return trim($text) !== '' ? $text : $english;
}

/** Adds the template's image and video links, each on its own line. WhatsApp shows a link, not an attachment. */
function mycrms_template_add_links(string $type, string $text): string {
    $s = mycrms_settings();
    foreach (['image','video'] as $kind) {
        $url = (string) ($s['whatsapp_media_' . $type . '_' . $kind] ?? '');
        if ($url !== '' && !str_contains($text, $url)) { $text .= "\n" . $url; }
    }
    return $text;
}

/** First line of the property shortlist message. */
function mycrms_shortlist_intro($lead): string {
    $intro = ['hi'=>'नमस्ते %s जी, आपके लिए कुछ विकल्प:', 'hinglish'=>'Hi %s ji, aapke liye kuch options hain:'];
    return sprintf($intro[mycrms_language_key((string) ($lead->preferred_language ?? ''))] ?? 'Hi %s, here are some options for you:', $lead->name);
}

/**
 * Sends the browser to WhatsApp. wp_redirect() removes %0A, which joins a message's lines
 * (and its links) into one. The URL is built here from digits and rawurlencode() only.
 */
function mycrms_wa_redirect(string $url): void {
    header('Location: ' . str_replace(["\r", "\n"], '', $url), true, 302);
    exit;
}

/* ---------------- Database ---------------- */
// Own flag: the general schema check does not run on the CRM screens or form posts.
add_action('init', function (): void {
    if (get_option('mycrm_lang_db') === '1') { return; }
    global $wpdb;
    $leads = mycrms_table('leads');
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $leads)) !== $leads) { return; } // activation creates it
    if (!$wpdb->get_var("SHOW COLUMNS FROM $leads LIKE 'preferred_language'")) {
        $wpdb->query("ALTER TABLE $leads ADD COLUMN preferred_language VARCHAR(10) NOT NULL DEFAULT ''");
    }
    if ($wpdb->get_var("SHOW COLUMNS FROM $leads LIKE 'preferred_language'")) { update_option('mycrm_lang_db', '1'); }
}, 6);

/* ---------------- Screens ---------------- */
function mycrms_language_select(string $current): void {
    echo '<label>Preferred language (WhatsApp messages)';
    mycrms_select('preferred_language', mycrms_languages(), mycrms_language_key($current));
    echo '</label>';
}

/** Lead page: change the language next to the Send buttons. */
function mycrms_language_quick_form($lead): void {
    if (!mycrms_can_edit_lead($lead)) { return; }
    echo '<form method="post" class="lang-form" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="mycrms_lead_language">'
        . '<input type="hidden" name="lead_id" value="' . (int) $lead->id . '">' . wp_nonce_field('mycrms_lead_language', '_wpnonce', true, false);
    mycrms_language_select((string) ($lead->preferred_language ?? ''));
    echo '<button class="btn btn-ghost btn-small" type="submit">Save language</button></form>';
}

add_action('admin_post_mycrms_lead_language', function (): void {
    global $wpdb;
    $lead = mycrms_editable_lead_from_post('mycrms_lead_language');
    $lang = mycrms_language_key(mycrms_request_text($_POST, 'preferred_language'));
    $wpdb->update(mycrms_table('leads'), ['preferred_language'=>$lang, 'updated_at'=>mycrms_now()], ['id'=>$lead->id]);
    mycrms_log_activity((int) $lead->id, 'note', 'Preferred language: ' . mycrms_languages()[$lang]);
    mycrms_notice_redirect('leads/' . $lead->id, 'Language saved. Messages will use ' . mycrms_languages()[$lang] . '.');
});
