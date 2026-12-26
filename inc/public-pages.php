<?php
/**
 * Public website: landing page at the site home, plus Contact, Privacy Policy, Terms and Data Deletion.
 *
 * The text of each page is a normal WordPress page, edited in the block editor. Business details
 * come from the CRM settings through shortcodes, so a change in Settings shows at once:
 * [vira_name] [vira_headline] [vira_subheadline] [vira_contact] [vira_form] [vira_updated].
 * A button or link to #call, #whatsapp, #email, #form or #login gets the real address from the settings,
 * and a button with no saved value is left out. Text typed over a shortcode wins over Settings.
 *
 * Each page is created once. A page the owner has, edited or deleted is never touched again.
 */
if (!defined('ABSPATH')) { exit; }

function mycrms_public_defaults(): array {
    return ['landing_phone'=>'', 'landing_address'=>'', 'page_contact'=>'1', 'page_privacy'=>'1', 'page_terms'=>'0', 'page_deletion'=>'0'];
}
/** [address, title, settings switch] */
function mycrms_public_types(): array {
    return [
        'landing'  => ['welcome', 'Welcome', 'landing_enabled'],
        'contact'  => ['contact', 'Contact', 'page_contact'],
        'privacy'  => ['privacy-policy', 'Privacy Policy', 'page_privacy'],
        'terms'    => ['terms', 'Terms', 'page_terms'],
        'deletion' => ['data-deletion', 'Data Deletion', 'page_deletion'],
    ];
}
function mycrms_public_on(string $key, ?array $s = null): bool {
    $s = $s ?? mycrms_settings();
    return ($s[mycrms_public_types()[$key][2]] ?? '0') === '1';
}
function mycrms_public_ids(): array { return (array) get_option('mycrms_public_pages', []); }

/** The page in use for a type: the recorded one, else a published page the owner made at that address. 0 = none. */
function mycrms_public_page_id(string $key): int {
    $id = (int) (mycrms_public_ids()[$key] ?? 0);
    if ($id && get_post_status($id) === 'publish') { return $id; }
    if ($key === 'landing') { return 0; }
    $page = get_page_by_path(mycrms_public_types()[$key][0]);
    return $page && $page->post_status === 'publish' ? (int) $page->ID : 0;
}
/** Which of these is this page? Only for pages made here; '' for any page of the owner. */
function mycrms_public_key(int $id): string {
    $key = $id ? (string) get_post_meta($id, '_mycrms_public', true) : '';
    return isset(mycrms_public_types()[$key]) ? $key : '';
}

/* ---------------- Details from Settings (an empty value is never shown) ---------------- */
function mycrms_public_phone(string $raw): string { return trim(substr((string) preg_replace('/[^0-9+() \-]/', '', $raw), 0, 24)); }

function mycrms_public_contact(?array $s = null): array {
    $s = $s ?? mycrms_settings();
    $phone = mycrms_public_phone((string) ($s['landing_phone'] ?? ''));
    $dial = (string) preg_replace('/[^0-9+]/', '', $phone);
    $wa = (string) preg_replace('/\D+/', '', (string) ($s['landing_whatsapp'] ?? ''));
    return [
        'phone'    => $dial === '' ? '' : $phone,
        'email'    => is_email($s['landing_email'] ?? '') ? (string) $s['landing_email'] : '',
        'address'  => trim((string) ($s['landing_address'] ?? '')),
        'call'     => $dial === '' ? '' : 'tel:' . $dial,
        'whatsapp' => $wa === '' ? '' : 'https://wa.me/' . $wa,
    ];
}
/** Privacy, Terms and Data Deletion links that are switched on and published. */
function mycrms_public_links(): array {
    $s = mycrms_settings(); $out = [];
    foreach (['privacy', 'terms', 'deletion'] as $key) {
        if (!mycrms_public_on($key, $s)) { continue; }
        $id = mycrms_public_page_id($key);
        if ($id) { $out[$key] = [mycrms_public_types()[$key][1], (string) get_permalink($id)]; }
    }
    return $out;
}
/** The first live CRM form, for the Contact page. '' = none. */
function mycrms_public_form_id(): string {
    foreach (mycrms_forms_all() as $id => $f) { if (($f['status'] ?? '') === 'live') { return (string) $id; } }
    return '';
}
/** The Contact page, when it is on and has something to show. */
function mycrms_public_contact_page(array $s, array $c): string {
    $id = mycrms_public_on('contact', $s) ? mycrms_public_page_id('contact') : 0;
    return $id && (implode('', $c) !== '' || mycrms_public_form_id() !== '') ? (string) get_permalink($id) : '';
}
/** Where "Contact" leads: the Contact page, else the buttons of the landing page, else straight to a phone, chat or mail. */
function mycrms_public_contact_url(): string {
    $s = mycrms_settings(); $c = mycrms_public_contact($s);
    $page = mycrms_public_contact_page($s, $c);
    if ($page !== '') { return $page; }
    $direct = $c['call'] ?: ($c['whatsapp'] ?: ($c['email'] !== '' ? 'mailto:' . $c['email'] : ''));
    if ($direct === '') { return ''; }
    return mycrms_public_on('landing', $s) ? home_url('/#contact') : $direct;
}
/** The header button: [label, address]. A signed-in user without CRM access keeps "Login", to sign in as somebody else. */
function mycrms_public_entry(): array {
    return is_user_logged_in() && mycrms_can_use() ? ['Open CRM', mycrms_url()] : ['Login', mycrms_url('login')];
}
/** Header and footer of the public pages, for the theme and for the built-in layout. */
function mycrms_public_chrome(): array {
    $links = array_values(mycrms_public_links());
    $contact = mycrms_public_contact_url();
    if ($contact !== '') { $links[] = ['Contact', $contact]; }
    [$label, $login] = mycrms_public_entry();
    return ['name'=>mycrms_app_name(), 'logo'=>mycrms_company_logo_url(), 'home'=>home_url('/'), 'login'=>$login, 'login_label'=>$label, 'contact'=>$contact, 'links'=>$links];
}

/* ---------------- Shortcodes and links ---------------- */
add_shortcode('vira_name', fn() => esc_html(mycrms_app_name()));
add_shortcode('vira_headline', fn() => esc_html((string) (mycrms_settings()['landing_headline'] ?? '')));
add_shortcode('vira_subheadline', fn() => esc_html((string) (mycrms_settings()['landing_tagline'] ?? '')));
add_shortcode('vira_updated', fn() => esc_html((string) get_the_modified_date()));
add_shortcode('vira_contact', 'mycrms_public_contact_block');
add_shortcode('vira_form', 'mycrms_public_form_block');

function mycrms_public_contact_block(): string {
    $c = mycrms_public_contact(); $rows = [];
    if ($c['phone'] !== '') { $rows['Phone'] = '<a href="' . esc_attr($c['call']) . '">' . esc_html($c['phone']) . '</a>'; }
    if ($c['whatsapp'] !== '') { $rows['WhatsApp'] = '<a href="' . esc_url($c['whatsapp']) . '">+' . esc_html(substr($c['whatsapp'], strlen('https://wa.me/'))) . '</a>'; }
    if ($c['email'] !== '') { $rows['Email'] = '<a href="mailto:' . esc_attr($c['email']) . '">' . esc_html($c['email']) . '</a>'; }
    if ($c['address'] !== '') { $rows['Address'] = '<span>' . nl2br(esc_html($c['address'])) . '</span>'; }
    $rows['Website'] = '<a href="' . esc_url(home_url('/')) . '">' . esc_html((string) preg_replace('#^https?://#', '', untrailingslashit(home_url()))) . '</a>';
    $html = '<div class="vira-contact"><strong>' . esc_html(mycrms_app_name()) . '</strong><ul>';
    foreach ($rows as $label => $value) { $html .= '<li><b>' . $label . '</b>' . $value . '</li>'; }
    return $html . '</ul></div>';
}
/** [vira_form title="..."]: the first live CRM form. Nothing when there is none. */
function mycrms_public_form_block($atts = []): string {
    $id = mycrms_public_form_id();
    if ($id === '') { return ''; }
    $title = (string) (((array) $atts)['title'] ?? '');
    return '<div class="vira-form" id="form">' . ($title !== '' ? '<h2>' . esc_html($title) . '</h2>' : '') . mycrms_form_script_code($id) . '</div>';
}

/** What #call, #whatsapp, #email and #login stand for. '' = nothing saved. */
function mycrms_public_targets(): array {
    $s = mycrms_settings(); $c = mycrms_public_contact($s);
    return ['#form'=>mycrms_public_form_id() !== '' ? mycrms_public_contact_page($s, $c) : '', '#call'=>$c['call'], '#whatsapp'=>$c['whatsapp'], '#email'=>$c['email'] !== '' ? 'mailto:' . $c['email'] : '', '#login'=>mycrms_public_entry()[1]];
}
function mycrms_public_fill_links(string $html, array $targets): string {
    // Signed in already: the standard "Login" text would be wrong. Text the owner wrote is kept.
    if (mycrms_public_entry()[0] !== 'Login') { $html = (string) preg_replace('~(<a\b[^>]*href="#login"[^>]*>)Login(?: \(for team\))?</a>~', '$1Open CRM</a>', $html); }
    foreach ($targets as $mark => $url) {
        if ($url !== '') { $html = str_replace('href="' . $mark . '"', 'href="' . esc_url($url, ['http','https','tel','mailto']) . '"', $html); }
    }
    return $html;
}
/** A button whose value is not saved is left out. */
function mycrms_public_button(string $html, array $targets): string {
    foreach ($targets as $mark => $url) {
        if ($url === '' && str_contains($html, 'href="' . $mark . '"')) { return ''; }
    }
    return mycrms_public_fill_links($html, $targets);
}
/** A block with the class "vira-if-contact" is left out when Settings holds no phone, WhatsApp, email or address. */
add_filter('render_block_core/group', static fn($html, $block) => str_contains((string) ($block['attrs']['className'] ?? ''), 'vira-if-contact') && mycrms_public_context()
    && implode('', mycrms_public_contact()) === '' ? '' : $html, 10, 2);
/** Only on the public pages, so "#email" on any other page stays an ordinary anchor. */
function mycrms_public_context(): bool { return !empty($GLOBALS['mycrms_public']) || mycrms_public_key((int) get_the_ID()) !== ''; }
add_filter('render_block_core/button', fn($html) => mycrms_public_context() ? mycrms_public_button((string) $html, mycrms_public_targets()) : $html);
add_filter('the_content', fn($html) => mycrms_public_context() ? mycrms_public_fill_links((string) $html, mycrms_public_targets()) : $html, 20);

/* ---------------- Default page text ---------------- */
function mycrms_public_h(string $text): string { return "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . $text . "</h2>\n<!-- /wp:heading -->\n\n"; }
function mycrms_public_p(string $text): string { return "<!-- wp:paragraph -->\n<p>" . $text . "</p>\n<!-- /wp:paragraph -->\n\n"; }
function mycrms_public_contact_section(): string {
    return mycrms_public_h('Contact us') . "<!-- wp:shortcode -->\n[vira_contact]\n<!-- /wp:shortcode -->\n";
}
function mycrms_public_content(string $key): string {
    $h = 'mycrms_public_h'; $p = 'mycrms_public_p';
    if ($key === 'landing') {
        $button = fn(string $mark, string $label, string $class) => '<!-- wp:button' . ($class !== '' ? ' {"className":"' . $class . '"}' : '') . " -->\n"
            . '<div class="wp-block-button' . ($class !== '' ? ' ' . $class : '') . '"><a class="wp-block-button__link wp-element-button" href="' . $mark . '">' . $label . "</a></div>\n<!-- /wp:button -->\n";
        $buttons = fn(string $id, string $inner) => "<!-- wp:buttons {\"layout\":{\"type\":\"flex\",\"justifyContent\":\"center\"}} -->\n<div class=\"wp-block-buttons\"" . ($id !== '' ? ' id="' . $id . '"' : '') . '>' . $inner . "</div>\n<!-- /wp:buttons -->\n";
        $band = fn(string $class, string $inner) => '<!-- wp:group {"className":"' . $class . "\"} -->\n<div class=\"wp-block-group " . $class . '">' . $inner . "</div>\n<!-- /wp:group -->\n\n";
        $title = fn(string $text) => "<!-- wp:heading {\"textAlign\":\"center\"} -->\n<h2 class=\"wp-block-heading has-text-align-center\">" . $text . "</h2>\n<!-- /wp:heading -->\n\n";
        $step = fn(string $head, string $text) => "<!-- wp:column -->\n<div class=\"wp-block-column\"><!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\">" . $head . "</h3>\n<!-- /wp:heading -->\n\n" . trim(mycrms_public_p($text)) . "</div>\n<!-- /wp:column -->\n\n";
        return $band('vira-band vira-band-top', "<!-- wp:heading {\"textAlign\":\"center\",\"level\":1} -->\n<h1 class=\"wp-block-heading has-text-align-center\">[vira_headline]</h1>\n<!-- /wp:heading -->\n\n"
                . "<!-- wp:paragraph {\"align\":\"center\"} -->\n<p class=\"has-text-align-center\">[vira_subheadline]</p>\n<!-- /wp:paragraph -->\n\n"
                . $buttons('contact', $button('#call', 'Call us', '') . $button('#whatsapp', 'WhatsApp us', 'is-style-outline') . $button('#email', 'Email us', 'is-style-outline')))
            . $band('vira-band', $title('How it works') . "<!-- wp:columns {\"className\":\"vira-steps\"} -->\n<div class=\"wp-block-columns vira-steps\">"
                . $step('Tell us your requirement', 'Location, budget and type of property.') . $step('Get matching options', 'Our team calls you and shares options that fit.') . $step('Visit the property', 'We arrange the site visit at a time that suits you.') . "</div>\n<!-- /wp:columns -->\n")
            . $band('vira-band vira-band-top vira-if-contact', $title('Talk to us') . "<!-- wp:shortcode -->\n[vira_contact]\n<!-- /wp:shortcode -->\n\n" . $buttons('', $button('#form', 'Send your requirement', '')))
            . "<!-- wp:paragraph {\"align\":\"center\"} -->\n<p class=\"has-text-align-center\"><a href=\"#login\">Login (for team)</a></p>\n<!-- /wp:paragraph -->\n";
    }
    if ($key === 'contact') {
        return $p('Tell us what you are looking for. Our team will get back to you.')
            . "<!-- wp:shortcode -->\n[vira_contact]\n<!-- /wp:shortcode -->\n\n<!-- wp:shortcode -->\n[vira_form]\n<!-- /wp:shortcode -->\n";
    }
    if ($key === 'privacy') {
        return $p('Last updated: [vira_updated]')
            . $p('[vira_name] ("we", "us") respects your privacy. This page explains what information we collect, why we collect it, and how you can contact us.')
            . $h('Information we collect') . $p('When you fill a form on our website, Facebook, Instagram, or Google, or contact us by phone or WhatsApp, we may collect your name, phone number, email address, and your property requirement (such as location, budget, and property type).')
            . $h('Why we collect it') . $p('We use this information only to contact you about your enquiry, share suitable property options, arrange site visits, and provide our services.')
            . $h('What we do not do') . $p('We do not sell your personal information. We do not share it with outside companies for their marketing.')
            . $h('Who can see your information') . $p('Only our own team members who handle your enquiry can see your information in our CRM system.')
            . $h('How long we keep it') . $p('We keep your information while we are helping you, and as needed for our records. You can ask us to delete it at any time.')
            . $h('Your choices') . $p('You can ask us to show, correct, or delete your information. Contact us and we will respond within 7 working days.')
            . $h('Cookies') . $p('Our website may use basic cookies needed for the site to work properly.')
            . $h('Changes to this policy') . $p('If we change this policy, we will update this page and change the date above.')
            . mycrms_public_contact_section();
    }
    if ($key === 'terms') {
        return $p('Last updated: [vira_updated]')
            . $p('These terms apply when you use this website or send an enquiry to [vira_name].')
            . $h('Property information') . $p('Prices, sizes, availability and other details can change. Please confirm them with our team, and check all documents, before you decide or pay.')
            . $h('Your enquiry') . $p('Please give correct contact details. When you send an enquiry, you agree that our team may contact you about it by phone, WhatsApp or email.')
            . $h('Changes to these terms') . $p('If we change these terms, we will update this page and change the date above.')
            . mycrms_public_contact_section();
    }
    return $p('Last updated: [vira_updated]')
        . $p('You can ask [vira_name] to delete the personal information we hold about you.')
        . $h('How to ask') . $p('Contact us using the details below. Write "Delete my data" and give the name and phone number you used with us.')
        . $h('What happens next') . $p('We will respond within 7 working days. We delete your information, unless we must keep some of it for our records by law.')
        . mycrms_public_contact_section();
}

/* ---------------- Creating the pages, once ---------------- */
/** The draft that WordPress itself makes, never saved by anybody. */
function mycrms_public_is_untouched_draft($page): bool {
    return $page->post_status === 'draft' && $page->post_modified_gmt === $page->post_date_gmt
        && str_contains((string) $page->post_content, 'privacy-policy-tutorial');
}
/** Page ID, or 0 when it could not be made. */
function mycrms_public_create(string $key): int {
    [$slug, $title] = mycrms_public_types()[$key];
    // The landing page is never an existing page: it would become the front of the site.
    $have = $key === 'landing' ? null : get_page_by_path($slug);
    if ($have && !($key === 'privacy' && mycrms_public_is_untouched_draft($have))) { return (int) $have->ID; }
    $post = ['post_type'=>'page', 'post_status'=>'publish', 'post_title'=>$title, 'post_name'=>$slug,
        'post_content'=>mycrms_public_content($key), 'comment_status'=>'closed', 'ping_status'=>'closed'];
    if ($have) { $post['ID'] = (int) $have->ID; }
    $id = $have ? wp_update_post(wp_slash($post)) : wp_insert_post(wp_slash($post));
    if (!$id || is_wp_error($id)) { return 0; }
    update_post_meta((int) $id, '_mycrms_public', $key);
    return (int) $id;
}
/** Sites that still have the old sales text of the CRM get the text for customers. */
function mycrms_public_new_defaults(array $s): array {
    if (($s['landing_headline'] ?? '') === 'Every real-estate lead. One place. Closed on WhatsApp.') { $s['landing_headline'] = 'Find your right property, without the runaround.'; }
    if (($s['landing_tagline'] ?? '') === 'Lead tracking, follow-ups, call recording and automations for brokers and developers.') {
        $s['landing_tagline'] = 'Tell us your requirement. Our team will call you with matching options and arrange your site visit.';
    }
    return $s;
}
/** The landing page of 1.37 and 1.38, never edited, gets the new layout. An edited one stays as it is. */
function mycrms_public_new_landing(int $id): void {
    $page = $id ? get_post($id) : null;
    if ($page && md5((string) $page->post_content) === '0d1ea31830d7ae6cfbbda5655377f318') { wp_update_post(wp_slash(['ID'=>$id, 'post_content'=>mycrms_public_content('landing')])); }
}
add_action('init', 'mycrms_public_ensure', 30);
function mycrms_public_ensure(): void {
    $made = mycrms_public_ids();
    $s = null; $missing = [];
    foreach (array_keys(mycrms_public_types()) as $key) {
        if (array_key_exists($key, $made)) { continue; }
        // Terms and Data Deletion are made when they are first switched on.
        if (($key === 'terms' || $key === 'deletion') && !mycrms_public_on($key, $s = $s ?? mycrms_settings())) { continue; }
        $missing[] = $key;
    }
    if (!$missing) { return; }
    // Two requests at the same moment must not make every page twice.
    if (!add_option('mycrms_public_lock', time(), '', false)) {
        if (time() - (int) get_option('mycrms_public_lock') > 60) { delete_option('mycrms_public_lock'); }
        return;
    }
    if (!$made) { update_option('mycrm_settings', mycrms_public_new_defaults(mycrms_settings()), false); }
    if (isset($made['landing']) && in_array('contact', $missing, true)) { mycrms_public_new_landing((int) $made['landing']); }
    foreach ($missing as $key) {
        $id = mycrms_public_create($key);
        if ($id) { $made[$key] = $id; }
    }
    update_option('mycrms_public_pages', $made, true);
    // WordPress links its own login screen to the privacy page.
    $privacy = (int) ($made['privacy'] ?? 0);
    if ($privacy && get_post_status($privacy) === 'publish' && get_post_status((int) get_option('wp_page_for_privacy_policy')) !== 'publish') {
        update_option('wp_page_for_privacy_policy', $privacy);
    }
    delete_option('mycrms_public_lock');
    mycrms_home_purge_soon();
}
/* An edited page must not wait 7 days in a host cache. */
add_action('save_post_page', function ($id): void { if (mycrms_public_key((int) $id) !== '') { mycrms_home_purge_soon(); } });

/* ---------------- Showing the pages ---------------- */
function mycrms_public_cache_headers(): void {
    if (is_user_logged_in()) { // the page shows "Open CRM": no shared cache may keep it
        do_action('litespeed_control_set_nocache', 'CRM public page, signed in');
        if (!headers_sent()) { nocache_headers(); header('X-LiteSpeed-Cache-Control: no-cache'); }
        return;
    }
    if (headers_sent()) { return; }
    do_action('litespeed_control_set_ttl', 60, 'CRM public page'); // else LiteSpeed Cache keeps it for 7 days
    header('Cache-Control: public, max-age=0, must-revalidate, s-maxage=60'); // a changed number shows at once, on a host cache within a minute
    header('Vary: Cookie');
}
// Also a page of the owner that uses the theme header, which has the same button.
add_action('template_redirect', function (): void { if (is_user_logged_in() && (is_front_page() || is_page())) { mycrms_public_cache_headers(); } }, 1);
/** The layout of the theme when it has one, else the built-in layout. */
function mycrms_public_template(): string {
    $theme = locate_template('page-templates/public.php');
    return $theme !== '' ? $theme : MYCRMS_PATH . 'inc/public-template.php';
}
/** Puts together what the layout prints. $id 0 = the default text (the landing page was deleted). */
function mycrms_public_prepare(int $id, bool $front, string $key): void {
    global $post;
    $s = mycrms_settings();
    $page = $id ? get_post($id) : null;
    if ($page) { $post = $page; setup_postdata($page); }
    $GLOBALS['mycrms_public'] = ['front'=>$front, 'title'=>$front ? '' : get_the_title($page),
        'head_title'=>mycrms_app_name() . ' — ' . ($front ? (string) $s['landing_headline'] : get_the_title($page)),
        'description'=>$front ? (string) $s['landing_tagline'] : '', 'noindex'=>$front && ($s['landing_noindex'] ?? '0') === '1'];
    $GLOBALS['mycrms_public']['content'] = post_password_required($page) ? get_the_password_form($page)
        : mycrms_public_owner_bar($id) . apply_filters('the_content', $page ? $page->post_content : mycrms_public_content($key));
}
/** Only the signed-in Owner sees this line: straight to the place where numbers and texts are changed. */
function mycrms_public_owner_bar(int $id): string {
    if (!is_user_logged_in() || mycrms_level() !== 1) { return ''; }
    return '<div class="vira-owner"><span>Only you see this line.</span><a href="' . esc_url(mycrms_url('settings') . '#tab-website') . '">Edit contact details</a>'
        . ($id && current_user_can('edit_post', $id) ? '<a href="' . esc_url((string) get_edit_post_link($id, 'raw')) . '">Edit page text</a>' : '') . '</div>';
}
/** In the block editor: say where the numbers come from, with a link. */
add_action('enqueue_block_editor_assets', static function (): void {
    $id = (int) ($_GET['post'] ?? 0);
    if (mycrms_public_key($id) === '' || mycrms_level() !== 1) { return; }
    wp_add_inline_script('wp-notices', 'window.addEventListener("load",function(){wp.data.dispatch("core/notices").createInfoNotice(' . wp_json_encode('Words in [brackets] and the Call, WhatsApp and Email buttons are filled from the CRM settings.')
        . ',{id:"mycrm-contact",isDismissible:true,actions:[{label:"Edit contact details",url:' . wp_json_encode(mycrms_url('settings') . '#tab-website', JSON_HEX_TAG) . '}]});});');
});
function mycrms_render_landing(array $s): void {
    mycrms_public_cache_headers();
    if (($s['landing_noindex'] ?? '0') === '1' && !headers_sent()) { header('X-Robots-Tag: noindex, nofollow'); }
    status_header(200);
    mycrms_public_prepare(mycrms_public_page_id('landing'), true, 'landing');
    include mycrms_public_template();
}
add_filter('pre_get_document_title', fn($title) => !empty($GLOBALS['mycrms_public']) ? $GLOBALS['mycrms_public']['head_title'] : $title, 30);
function mycrms_public_head_meta(): void {
    $d = $GLOBALS['mycrms_public'] ?? null;
    if (!$d) { return; }
    if ($d['description'] !== '') {
        echo '<meta name="description" content="' . esc_attr($d['description']) . '">' . "\n"
            . '<meta property="og:type" content="website"><meta property="og:title" content="' . esc_attr(mycrms_app_name()) . '">'
            . '<meta property="og:description" content="' . esc_attr($d['description']) . '"><meta property="og:url" content="' . esc_url(home_url('/')) . '">' . "\n";
    }
    if ($d['noindex']) { echo '<meta name="robots" content="noindex,nofollow">' . "\n"; }
}
add_action('wp_head', 'mycrms_public_head_meta', 2);

/* The pages made here use the public layout. Terms and Data Deletion, switched off, are gone for visitors. Privacy stays. */
add_action('template_redirect', function (): void {
    if (!is_page() || is_front_page()) { return; }
    $key = mycrms_public_key((int) get_queried_object_id());
    if ($key === '' || current_user_can('edit_pages')) { return; }
    if ($key === 'landing') { nocache_headers(); wp_safe_redirect(home_url('/'), 302); exit; } // one address for the landing page
    if ($key !== 'privacy' && !mycrms_public_on($key)) {
        global $wp_query;
        $wp_query->set_404(); $wp_query->posts = []; $wp_query->post_count = 0; // else the theme still lists the page text
        status_header(404); nocache_headers();
    }
}, 2);
add_filter('template_include', function ($template) {
    if (!is_page() || is_404()) { return $template; }
    $id = (int) get_queried_object_id(); $key = mycrms_public_key($id);
    if ($key === '') { return $template; }
    mycrms_public_cache_headers();
    mycrms_public_prepare($id, false, $key);
    return mycrms_public_template();
}, 20);

/* ---------------- Settings > Contact / Public Pages ---------------- */
function mycrms_public_settings_fields(array $s): void {
    $text = fn(string $label, string $name, int $max, string $type = 'text', string $hint = '') => '<label>' . $label
        . '<input type="' . $type . '" name="' . $name . '" maxlength="' . $max . '" value="' . esc_attr($s[$name] ?? '') . '">' . ($hint !== '' ? '<small>' . $hint . '</small>' : '') . '</label>';
    $check = fn(string $name, string $label) => '<label class="check"><input type="checkbox" name="' . $name . '" value="1"' . checked($s[$name] ?? '0', '1', false) . '> ' . $label . '</label>';
    echo '<div class="full settings-section" id="contact-details" data-setting-tab="website"><h2>Contact details' . mycrms_help('set.landing') . '</h2>'
        . '<p class="muted">Change a number here and it changes everywhere: landing page, Contact, Privacy Policy, Terms and the buttons. Empty ones are not shown.</p>'
        . $text('Phone', 'landing_phone', 24, 'tel', 'For example +91 98765 43210.') . $text('WhatsApp number', 'landing_whatsapp', 20, 'tel', 'With country code. A 10-digit number gets 91 in front.')
        . $text('Email', 'landing_email', 120, 'email')
        . '<label>Address<textarea name="landing_address" rows="3" maxlength="300">' . esc_textarea($s['landing_address'] ?? '') . '</textarea></label>'
        . $text('Other WhatsApp number for messages (optional)', 'whatsapp_business_number', 32, 'tel', 'Fills {business_number} in your messages. Empty: the WhatsApp number above.')
        . '<p class="muted">Business name: <strong>' . esc_html(mycrms_app_name()) . '</strong>. Change the name and logo on the <strong>General</strong> tab. Message texts: <a href="' . esc_url(mycrms_url('messages')) . '">Messages</a>.</p></div>'
        . '<div class="full settings-section" data-setting-tab="website"><h2>Public pages</h2>'
        . $check('landing_enabled', 'Show the landing page at the site home')
        . '<small class="muted">Off: visitors go straight to the CRM login. A home page that you made yourself in WordPress is kept. Privacy Policy stays public.</small>'
        . $text('Headline', 'landing_headline', 120) . $text('Sub-headline', 'landing_tagline', 220)
        . $check('page_contact', 'Show Contact page') . $check('page_privacy', 'Link to Privacy Policy') . $check('page_terms', 'Show Terms') . $check('page_deletion', 'Show Data Deletion')
        . $check('landing_noindex', 'Hide the landing page from search engines (noindex)');
    echo '<h3>Page text</h3><p class="muted">Edit it in the WordPress block editor. A word in [brackets] is filled from these settings. If you type your own text over it, that spot no longer follows Settings.</p><ul>';
    foreach (mycrms_public_types() as $key => [$slug, $title]) {
        $name = $key === 'landing' ? 'Landing page' : $title;
        $id = (int) (mycrms_public_ids()[$key] ?? 0);
        $id = $id && get_post_status($id) && get_post_status($id) !== 'trash' ? $id : mycrms_public_page_id($key);
        if (!$id) {
            $note = isset(mycrms_public_ids()[$key]) ? ($key === 'landing' ? 'page deleted, the default text is shown' : 'page deleted. Make a page with the address /' . $slug . '/ to bring it back')
                : 'made when you switch it on and save';
            echo '<li>' . esc_html($name . ': ' . $note) . '</li>'; continue;
        }
        echo '<li>' . esc_html($name) . ': ' . (get_post_status($id) !== 'publish' ? '<strong>not published yet</strong> ' : '')
            . '<a href="' . esc_url($key === 'landing' ? home_url('/') : (string) get_permalink($id)) . '" target="_blank" rel="noopener">View</a>'
            . (current_user_can('edit_post', $id) ? ' · <a href="' . esc_url((string) get_edit_post_link($id, 'raw')) . '">Edit text</a>' : '') . '</li>';
    }
    echo '</ul></div>';
}
/** Contact details that were refused at this save, as sentences. */
function mycrms_public_errors(): array { return (array) ($GLOBALS['mycrms_public_errors'] ?? []); }
/** Call only from the settings save handler, after its nonce and role checks. A wrong number or email keeps the old value. */
function mycrms_public_settings_save(array $s): array {
    $GLOBALS['mycrms_public_errors'] = [];
    foreach (['landing_enabled', 'landing_noindex', 'page_contact', 'page_privacy', 'page_terms', 'page_deletion'] as $key) { $s[$key] = !empty($_POST[$key]) ? '1' : '0'; }
    $hl = mb_substr(mycrms_request_text($_POST, 'landing_headline'), 0, 120); if ($hl !== '') { $s['landing_headline'] = $hl; }
    $tg = mb_substr(mycrms_request_text($_POST, 'landing_tagline'), 0, 220); if ($tg !== '') { $s['landing_tagline'] = $tg; }
    $phone = mycrms_request_text($_POST, 'landing_phone');
    if ($phone === '' || mycrms_valid_phone($phone)) { $s['landing_phone'] = mycrms_public_phone($phone); }
    else { $GLOBALS['mycrms_public_errors'][] = 'The phone number needs 7 to 15 digits.'; }
    $typed = mycrms_request_text($_POST, 'landing_whatsapp'); $wa = $typed === '' ? '' : mycrms_whatsapp_number($typed);
    if ($typed === '' || (mycrms_valid_phone($typed) && strlen($wa) >= 11 && strlen($wa) <= 15)) { $s['landing_whatsapp'] = $wa; }
    else { $GLOBALS['mycrms_public_errors'][] = 'The WhatsApp number needs the country code and the full number.'; }
    $typed = mycrms_request_text($_POST, 'landing_email'); $email = mycrms_request_email($_POST, 'landing_email');
    if ($typed === '' || is_email($email)) { $s['landing_email'] = $typed === '' ? '' : $email; }
    else { $GLOBALS['mycrms_public_errors'][] = 'The email address is not right.'; }
    $s['landing_address'] = mb_substr(mycrms_request_textarea($_POST, 'landing_address'), 0, 300);
    return $s;
}
