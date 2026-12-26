<?php
/**
 * WhatsApp assistant: rules, keywords, CRM data and Owner-trained answers. No AI, no service besides Meta's Cloud API.
 *
 * webhook -> mycrms_bot_webhook() -> mycrms_bot_handle() -> mycrms_bot_think() (decides, reads only)
 *         -> mycrms_bot_book() (CRM changes) -> mycrms_bot_send().
 * Prices, places and availability are always read from Properties and Projects, never written here.
 * Replies go out only inside the 24 hour service window. An opted-out customer never gets one.
 */
if (!defined('ABSPATH')) { exit; }
require_once __DIR__ . '/bot-brain.php'; // the Owner's rules, wording and notes
require_once __DIR__ . '/bot-doc.php'; // the whole brain as one document, examples and versions

/* ---------------- Tables and settings ---------------- */
function mycrms_bot_create_tables(): void {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    $chats = mycrms_table('bot_chats'); $messages = mycrms_table('bot_messages');
    $faq = mycrms_table('bot_faq'); $unanswered = mycrms_table('bot_unanswered');
    mycrms_dbdelta("CREATE TABLE $chats (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, phone_key VARCHAR(20) NOT NULL DEFAULT '',
        phone VARCHAR(32) NOT NULL DEFAULT '', name VARCHAR(190) NOT NULL DEFAULT '',
        lead_id BIGINT UNSIGNED NOT NULL DEFAULT 0, status VARCHAR(10) NOT NULL DEFAULT 'bot',
        lang VARCHAR(10) NOT NULL DEFAULT 'en', assigned_to BIGINT UNSIGNED NOT NULL DEFAULT 0,
        unread INT UNSIGNED NOT NULL DEFAULT 0, last_text VARCHAR(255) NOT NULL DEFAULT '',
        last_at DATETIME DEFAULT NULL, last_inbound_at DATETIME DEFAULT NULL, state TEXT,
        created_at DATETIME NOT NULL,
        PRIMARY KEY  (id), KEY phone_key (phone_key), KEY lead_id (lead_id), KEY assigned_to (assigned_to), KEY last_at (last_at)) $charset;");
    mycrms_dbdelta("CREATE TABLE $messages (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, chat_id BIGINT UNSIGNED NOT NULL,
        direction VARCHAR(3) NOT NULL DEFAULT 'in', sender VARCHAR(10) NOT NULL DEFAULT 'customer',
        user_id BIGINT UNSIGNED NOT NULL DEFAULT 0, body TEXT, wa_id VARCHAR(190) DEFAULT NULL,
        status VARCHAR(20) NOT NULL DEFAULT '', meta TEXT, created_at DATETIME NOT NULL,
        PRIMARY KEY  (id), UNIQUE KEY wa_id (wa_id), KEY chat_created (chat_id, created_at)) $charset;");
    mycrms_dbdelta("CREATE TABLE $faq (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, keywords TEXT, answer_en TEXT, answer_hi TEXT, answer_hinglish TEXT,
        active TINYINT(1) NOT NULL DEFAULT 1, hits INT UNSIGNED NOT NULL DEFAULT 0, created_at DATETIME NOT NULL,
        PRIMARY KEY  (id)) $charset;");
    mycrms_dbdelta("CREATE TABLE $unanswered (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, chat_id BIGINT UNSIGNED NOT NULL DEFAULT 0, question TEXT,
        lang VARCHAR(10) NOT NULL DEFAULT 'en', created_at DATETIME NOT NULL, done TINYINT(1) NOT NULL DEFAULT 0,
        PRIMARY KEY  (id), KEY done (done), KEY chat_id (chat_id)) $charset;");
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $chats)) === $chats) { update_option('mycrm_bot_db', '1'); }
}

/** Settings with defaults. The business name falls back to the CRM's own name; names are read at send time. */
function mycrms_bot_config(): array {
    $c = get_option('mycrm_bot', []);
    $c = (is_array($c) ? $c : []) + ['enabled'=>0,'bot_name'=>'','business_name'=>'','tone'=>'friendly','langs'=>['en','hi','hinglish'],
        'hours_from'=>'09:00','hours_to'=>'21:00','away_message'=>'','greeting'=>'','fallback'=>'','notify_phone'=>'','team_phone'=>'','max_per_hour'=>20,'blocked_words'=>''];
    if (trim((string) $c['business_name']) === '') { $c['business_name'] = mycrms_app_name(); }
    $c['langs'] = array_values(array_intersect(['en','hi','hinglish'], (array) $c['langs'])) ?: ['en'];
    return $c;
}

/* ---------------- Replies: every built-in text, in all three languages ---------------- */
/** key => [English, Hindi, Hinglish] */
function mycrms_bot_texts(): array {
    return [
    'greet' => ["{hi} {name}! I'm {bot,}from the {biz} team.\nWhich area are you looking for a property in?",
        "नमस्ते {name}! मैं {bot,}{biz} की टीम से बात कर रहा हूँ।\nआपको किस इलाके में प्रॉपर्टी चाहिए?",
        "Namaste {name}! Main {bot,}{biz} ki team se baat kar raha hoon.\nAapko kis area mein property chahiye?"],
    'greet_again' => ['{hi} {name}! How can I help you today?', 'नमस्ते {name}! बताइए, आज क्या मदद चाहिए?', 'Namaste {name}! Bataiye, aaj kya help chahiye?'],
    'intro' => ["{hi} {name}! I'm {bot,}from the {biz} team.", 'नमस्ते {name}! मैं {bot,}{biz} की टीम से बात कर रहा हूँ।', 'Namaste {name}! Main {bot,}{biz} ki team se baat kar raha hoon.'],
    'bot' => ["Yes, I'm the automated assistant of the {biz} team. I can share property details and arrange visits, and a team member can take over whenever you like.",
        'जी हाँ, मैं {biz} टीम का ऑटोमेटेड असिस्टेंट हूँ। प्रॉपर्टी की जानकारी और विज़िट में मदद मिल जाएगी, और जब चाहें हमारी टीम से बात हो सकती है।',
        'Haan ji, main {biz} team ka automated assistant hoon. Property ki jaankari aur visit mein help mil jayegi, aur jab chahein hamari team se baat ho sakti hai.'],
    'away' => ["Thanks for your message! Our team is available from {from} to {to}. We'll reply when we're back.",
        'आपके मैसेज के लिए धन्यवाद! हमारी टीम {from} से {to} तक उपलब्ध रहती है। उस समय आपको जवाब मिल जाएगा।',
        'Message ke liye dhanyavaad! Hamari team {from} se {to} tak available rehti hai. Us time aapko reply mil jayega.'],
    'fallback' => ["Sorry, I didn't quite get that. You can tell me the area, BHK and budget, or say \"call me\" and our team will ring you.",
        'माफ़ कीजिए, यह ठीक से समझ नहीं आया। इलाका, BHK और बजट बताइए, या "कॉल करो" लिखिए, हमारी टीम फ़ोन कर लेगी।',
        'Sorry, yeh theek se samajh nahi aaya. Area, BHK aur budget bataiye, ya "call karo" likhiye, hamari team phone kar legi.'],
    'human' => ["Sure, I'm passing this to our team. Someone will reply to you here.", 'ज़रूर, आपकी बात हमारी टीम तक पहुँचाई जा रही है। वे यहीं जवाब देंगे।', 'Zaroor, aapki baat hamari team tak pahunchayi ja rahi hai. Woh yahin reply karenge.'],
    'team_phone' => ['You can also call us at {phone}, {from} to {to}.', 'आप हमें {phone} पर कॉल भी कर सकते हैं, {from} से {to} तक।', 'Aap hamein {phone} par call bhi kar sakte hain, {from} se {to} tak.'],
    'sorry' => ["I'm sorry about this. I'm passing it to our team now, and someone will reply to you here.", 'इस परेशानी के लिए हमें खेद है। आपकी बात अभी हमारी टीम को दी जा रही है, वे यहीं जवाब देंगे।', 'Is pareshani ke liye sorry. Aapki baat abhi hamari team ko di ja rahi hai, woh yahin reply karenge.'],
    'deal' => ['Our team handles price discussions. I have passed this to them, and someone will reply to you here.', 'रेट की बातचीत हमारी टीम करती है। आपकी बात उन्हें दे दी गई है, वे यहीं जवाब देंगे।', 'Rate ki baat hamari team karti hai. Aapki baat unhe de di gayi hai, woh yahin reply karenge.'],
    'legal' => ["Our team will answer this properly, so I'm passing it to them. Please don't share any OTP, bank or ID details in this chat.", 'इसका सही जवाब हमारी टीम देगी, आपकी बात उन्हें दी जा रही है। कृपया यहाँ OTP, बैंक या ID की जानकारी न भेजें।', 'Iska sahi jawab hamari team degi, aapki baat unhe di ja rahi hai. Please yahan OTP, bank ya ID details na bhejein.'],
    'media' => ["Thanks, I've received it. Our team will take a look. If you're looking for a property, please type the area and budget.", 'धन्यवाद, यह मिल गया है। हमारी टीम इसे देख लेगी। प्रॉपर्टी चाहिए तो इलाका और बजट लिखकर भेजिए।', 'Thanks, yeh mil gaya hai. Hamari team ise dekh legi. Property chahiye toh area aur budget likhkar bhejiye.'],
    'close' => ["You're welcome! Message us here anytime.", 'धन्यवाद! जब भी ज़रूरत हो, यहीं मैसेज कीजिए।', 'Dhanyavaad! Jab bhi zaroorat ho, yahin message kijiye.'],
    'ok_no' => ['No problem. Tell me if you want a different area, size or budget.', 'कोई बात नहीं। दूसरा इलाका, साइज़ या बजट देखना हो तो बताइए।', 'Koi baat nahi. Doosra area, size ya budget dekhna ho toh bataiye.'],
    'found' => ['Here is what is available:', 'अभी ये उपलब्ध हैं:', 'Abhi yeh available hain:'],
    'found_many' => ['{n} options match. Here are 3:', '{n} विकल्प मिले। इनमें से 3 ये हैं:', '{n} options mile. Inmein se 3 yeh hain:'],
    'near' => ['Nothing exactly within your budget. The closest are:', 'ठीक आपके बजट में अभी कुछ नहीं है। सबसे करीब ये हैं:', 'Exact aapke budget mein abhi kuch nahi hai. Sabse kareeb yeh hain:'],
    'none' => ['Nothing in our list matches {want} right now. Shall our team call you when they find something suitable?', 'अभी हमारी लिस्ट में {want} के हिसाब से कुछ नहीं है। क्या हमारी टीम आपको कॉल करके विकल्प बताए?', 'Abhi hamari list mein {want} ke hisaab se kuch nahi hai. Kya hamari team aapko call karke options bataye?'],
    'empty' => ["I don't have any available property in my list right now. Shall our team call you?", 'अभी मेरी लिस्ट में कोई उपलब्ध प्रॉपर्टी नहीं है। क्या हमारी टीम आपको कॉल करे?', 'Abhi meri list mein koi available property nahi hai. Kya hamari team aapko call kare?'],
    'no_loc' => ["I don't have anything listed in {loc} right now. We have options in {places}. Would one of these work, or shall our team call you?", '{loc} में अभी हमारे पास कुछ लिस्टेड नहीं है। {places} में विकल्प हैं। इनमें से कोई चलेगा, या हमारी टीम कॉल करे?', '{loc} mein abhi hamare paas kuch listed nahi hai. {places} mein options hain. Inmein se koi chalega, ya hamari team call kare?'],
    'project' => ["{line}\nNo unit prices are listed for it yet. Shall our team call you with the details?", "{line}\nइसके यूनिट के दाम अभी लिस्टेड नहीं हैं। क्या हमारी टीम कॉल करके जानकारी दे?", "{line}\nIske unit ke rate abhi listed nahi hain. Kya hamari team call karke details de?"],
    'price' => ['{facts}', '{facts}', '{facts}'],
    'location' => ['{facts}', '{facts}', '{facts}'],
    'office' => ['Our office: {v}', 'हमारा ऑफ़िस: {v}', 'Hamara office: {v}'],
    'website' => ['Our website: {v}', 'हमारी वेबसाइट: {v}', 'Hamari website: {v}'],
    'areas' => ['We work in {v}. Which area do you prefer?', 'हम {v} में काम करते हैं। आपको कौन सा इलाका चाहिए?', 'Hum {v} mein kaam karte hain. Aapko kaunsa area chahiye?'],
    'timings' => ['Our team is available from {from} to {to}.', 'हमारी टीम {from} से {to} तक उपलब्ध रहती है।', 'Hamari team {from} se {to} tak available rehti hai.'],
    'n_usp' => ['Highlights: {v}', 'खास बातें: {v}', 'Khaas baatein: {v}'],
    'n_visit' => ['Visit timing: {v}', 'विज़िट का समय: {v}', 'Visit ka time: {v}'],
    'n_call' => ['Contact: {v}', 'संपर्क: {v}', 'Contact: {v}'],
    'visit_cancel' => ["Okay, I'm passing this to our team. Someone will confirm the cancellation here.", 'ठीक है, यह बात हमारी टीम को दी जा रही है। वे यहीं कैंसिल होने की पुष्टि करेंगे।', 'Theek hai, yeh baat hamari team ko di ja rahi hai. Woh yahin cancel hone ki confirmation denge.'],
    'stop' => ['', '', ''], // sent once after STOP, only when the Owner writes it
    'gone' => ['That one is no longer available. Shall I look for something similar?', 'वह अब उपलब्ध नहीं है। क्या वैसा ही कुछ और देखें?', 'Woh ab available nahi hai. Kya waisa hi kuch aur dekhein?'],
    'unknown' => ["I don't have that detail here. Shall our team call you with it?", 'यह जानकारी अभी मेरे पास नहीं है। क्या हमारी टीम कॉल करके बता दे?', 'Yeh detail abhi mere paas nahi hai. Kya hamari team call karke bata de?'],
    'sell' => ['Our team can help you with selling or letting your property. Shall they call you?', 'प्रॉपर्टी बेचने या किराए पर देने में हमारी टीम मदद करेगी। क्या वे आपको कॉल करें?', 'Property bechne ya rent par dene mein hamari team help karegi. Kya woh aapko call karein?'],
    'q_mode' => ['Are you looking to buy or rent?', 'खरीदना है या किराए पर चाहिए?', 'Kharidna hai ya rent par chahiye?'],
    'q_loc' => ['Which area do you prefer? We have options in {places}.', 'किस इलाके में चाहिए? हमारे पास {places} में विकल्प हैं।', 'Kis area mein chahiye? Hamare paas {places} mein options hain.'],
    'q_bhk' => ['How many BHK do you need?', 'कितने BHK चाहिए?', 'Kitne BHK chahiye?'],
    'q_budget' => ['What is your budget?', 'आपका बजट कितना है?', 'Aapka budget kitna hai?'],
    'q_pick' => ['Which one would you like to know more about?', 'किसके बारे में और जानना चाहेंगे?', 'Kiske baare mein aur jaanna chahenge?'],
    'q_visit' => ['Would you like to visit it?', 'क्या आप इसे देखने आना चाहेंगे?', 'Kya aap ise dekhne aana chahenge?'],
    'visit_when' => ['Which day and time suit you for the visit?', 'विज़िट के लिए कौन सा दिन और समय ठीक रहेगा?', 'Visit ke liye kaunsa din aur time theek rahega?'],
    'visit_time' => ['What time on {day} suits you?', '{day} को कितने बजे ठीक रहेगा?', '{day} ko kitne baje theek rahega?'],
    'visit_hours' => ['Please pick a coming day and a time between {from} and {to}.', 'कृपया आने वाला कोई दिन और {from} से {to} के बीच का समय बताइए।', 'Please aane wala koi din aur {from} se {to} ke beech ka time bataiye.'],
    'visit_ok' => ['Done {name}, your site visit is noted for {when}. Our team will confirm it with you.', 'ठीक है {name}, आपकी साइट विज़िट {when} के लिए नोट हो गई है। हमारी टीम आपसे कन्फ़र्म करेगी।', 'Theek hai {name}, aapki site visit {when} ke liye note ho gayi hai. Hamari team aapse confirm karegi.'],
    'cb_when' => ['Sure. What time should we call you?', 'ज़रूर। आपको किस समय कॉल करें?', 'Zaroor. Aapko kis time call karein?'],
    'cb_ok' => ['Done, our team has your call request for {when}.', 'ठीक है, {when} के लिए आपकी कॉल का अनुरोध हमारी टीम को दे दिया गया है।', 'Theek hai, {when} ke liye aapki call request hamari team ko de di gayi hai.'],
    'on_request' => ['price on request', 'दाम पूछने पर', 'price on request'],
    'month' => ['/month', '/महीना', '/month'],
    'possession' => ['possession {v}', 'पज़ेशन {v}', 'possession {v}'],
    'upto' => ['up to {v}', '{v} तक', '{v} tak'],
    'above' => ['from {v}', '{v} से ऊपर', '{v} se upar'],
    'this' => ['your requirement', 'आपकी ज़रूरत', 'aapki requirement'],
    ];
}
/** The Owner's wording of a built-in text, or '' for the ready-made one. Unsafe wording is never used. */
function mycrms_bot_custom(string $key, string $lang): string {
    $own = trim((string) (mycrms_bot_active()['texts'][$key][$lang] ?? ''));
    if ($own === '' || mycrms_bot_unsafe($own) !== '' || ($key === 'bot' && !mycrms_bot_honest($own))) { return ''; }
    static $ok = []; // the lists are read once per text, and only when something is switched off
    $know = array_filter(mycrms_bot_brain()['know'], static fn($k) => !empty($k['off']));
    if (!$know) { return $own; }
    $id = md5($own . wp_json_encode($know));
    return ($ok[$id] ??= mycrms_bot_sayable($own, mycrms_bot_inventory())) ? $own : '';
}
/** Fills {name}, {business} and the other placeholders, and tidies the gaps an empty one leaves. */
function mycrms_bot_fill(string $text, array $vars = []): string {
    $cfg = mycrms_bot_config(); $bot = trim((string) $cfg['bot_name']);
    if ($cfg['hours_from'] === $cfg['hours_to']) { // open all day: "12:00 am to 12:00 am" says nothing
        $text = (string) preg_replace('/,?(?: from| between)? \{from\}[^{}\n]{0,8}\{to\}(?: तक| tak| के बीच का| ke beech ka)?/u', '', $text);
    }
    $map = ['{hi}'=>$cfg['tone'] === 'professional' ? 'Hello' : 'Hi','{biz}'=>$cfg['business_name'],'{business}'=>$cfg['business_name'],'{bot,}'=>$bot === '' ? '' : $bot . ', ','{bot}'=>$bot,
        '{from}'=>mycrms_bot_clock((string) $cfg['hours_from']),'{to}'=>mycrms_bot_clock((string) $cfg['hours_to']),'{name}'=>'','{phone}'=>trim((string) $cfg['team_phone'])];
    foreach ($vars as $k => $v) { $map['{' . $k . '}'] = (string) $v; }
    return trim(preg_replace(['/ {2,}/', '/ +([!,.।])/u'], [' ', '$1'], strtr($text, $map)));
}
function mycrms_bot_t(string $key, string $lang, array $vars = []): string {
    $own = mycrms_bot_custom($key, $lang);
    if ($own !== '') { return mycrms_bot_fill($own, $vars); }
    $text = mycrms_bot_texts()[$key][['en'=>0,'hi'=>1,'hinglish'=>2][$lang] ?? 0];
    if (mycrms_bot_config()['tone'] !== 'professional' && in_array($key, ['greet_again','close'], true)) { $text .= ' 🙂'; }
    return mycrms_bot_fill($text, $vars);
}
/** Older Setup text (greeting, fallback, away_message) when it is written in $lang and was not replaced since, else ''. */
function mycrms_bot_legacy(string $option, string $key, string $lang, ?array $texts = null): string {
    $own = trim((string) mycrms_bot_config()[$option]);
    return $own === '' || isset(($texts ?? mycrms_bot_active()['texts'])[$key][$lang]) || mycrms_bot_lang($own) !== $lang ? '' : $own;
}
/** The Owner's own text when there is one in the customer's language, else the built-in one. */
function mycrms_bot_own(string $option, string $key, string $lang, array $vars = []): string {
    $own = mycrms_bot_legacy($option, $key, $lang);
    if ($own !== '' && ($hidden = mycrms_bot_hidden(mycrms_bot_inventory())) && mycrms_bot_find($own, $hidden) !== '') { $own = ''; }
    return $own === '' ? mycrms_bot_t($key, $lang, $vars) : mycrms_bot_fill($own, $vars);
}
function mycrms_bot_clock(string $hm): string { return date('g:i a', strtotime('2000-01-01 ' . (preg_match('/^\d{1,2}:\d{2}$/', $hm) ? $hm : '09:00'))); }
/** "Fri, 25 Dec, 5:00 pm" in the customer's language. */
function mycrms_bot_when(string $dt, string $lang, bool $time = true): string {
    $ts = strtotime($dt);
    $day = date('D, j M', $ts);
    if ($lang === 'hi') {
        $day = ['रविवार','सोमवार','मंगलवार','बुधवार','गुरुवार','शुक्रवार','शनिवार'][(int) date('w', $ts)] . ', ' . date('j', $ts) . ' '
            . ['जनवरी','फ़रवरी','मार्च','अप्रैल','मई','जून','जुलाई','अगस्त','सितंबर','अक्टूबर','नवंबर','दिसंबर'][(int) date('n', $ts) - 1];
    }
    return $day . ($time ? ', ' . date('g:i a', $ts) : '');
}

/* ---------------- Reading a message ---------------- */
/** Lower case, one spelling for nukta letters and chandrabindu, Latin digits. */
function mycrms_bot_norm(string $t): string {
    $t = strtr($t, ["\u{0958}"=>'क',"\u{0959}"=>'ख',"\u{095A}"=>'ग',"\u{095B}"=>'ज',"\u{095C}"=>'ड',"\u{095D}"=>'ढ',"\u{095E}"=>'फ',"\u{093C}"=>'',"\u{0901}"=>"\u{0902}",
        "\u{200D}"=>'',"\u{200C}"=>'','०'=>'0','१'=>'1','२'=>'2','३'=>'3','४'=>'4','५'=>'5','६'=>'6','७'=>'7','८'=>'8','९'=>'9','’'=>"'",'–'=>'-']);
    return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower($t)));
}
/** Words only, padded with spaces, so whole words and phrases can be found with str_contains(). */
function mycrms_bot_flat(string $t): string {
    return ' ' . trim((string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', mycrms_bot_norm($t))) . ' ';
}
/** The first of "a|b|c" found in the message as a whole word or phrase, or ''. */
function mycrms_bot_has(string $text, string $words): string {
    $text = mycrms_bot_flat($text);
    foreach (explode('|', $words) as $w) {
        $w = mycrms_bot_flat($w);
        if (trim($w) !== '' && str_contains($text, $w)) { return trim($w); }
    }
    return '';
}
/** en | hi | hinglish. A message with no telling word ("2 bhk", "ok") keeps the language of the chat. */
function mycrms_bot_lang(string $text, string $last = 'en'): string {
    if (preg_match('/\p{Devanagari}/u', $text)) { return 'hi'; }
    if (mycrms_bot_has($text, 'kya|hai|hain|chahiye|chaiye|chahie|chahte|mujhe|muje|mujhko|aap|aapka|aapke|apka|kitna|kitne|kitni|mein|ka|ki|ke|ko|ho|hoon|nahi|nahin|nhi|haan|haanji|ghar|makan|dikhao|dikhaiye|dikha|batao|bataiye|bata|karo|kardo|karna|karni|karke|kar|kab|kahan|kaha|kaise|kaun|kaunsa|kiraya|kiraye|kiraaye|lena|leni|bhai|namaste|namaskar|aur|wala|wali|dekhna|dekhne|kal|aaj|parso|baje|abhi|accha|acha|theek|thik|shukriya|dhanyavad|dhanyavaad|hazar|hazaar|karod|kam|hum|humein|raha|rahi|sakta|sakte|kuch|koi|yeh|woh|daam|keemat|kimat|bechna|kharidna|pehla|dusra|doosra|shikayat|insaan') !== ''
        || preg_match('/ (?!(?:call|show|tell|send|give|help|text|contact|let|for|to|message|share|with|about|whatsapp|ring|email|reach|of) )[a-z0-9]+ me /', mycrms_bot_flat($text)) || preg_match('/ (?:number|details?|photos?|location|brochure) (?:do|dedo|de do|dijiye|bhejo) $/', mycrms_bot_flat($text))) { return 'hinglish'; } // "Noida me", "number do"
    if (mycrms_bot_has($text, 'the|is|are|am|what|when|where|which|who|how|want|need|i|my|me|you|your|please|for|of|can|could|do|does|looking|show|send|any|have|hello|thanks|thank|we|this|that|with|not|there|here|it|in|under|buy|tell|book|call|would|like|our|to|near')) { return 'en'; }
    return in_array($last, ['en','hi','hinglish'], true) ? $last : 'en';
}
/** A clear wish to get no more messages. The webhook uses this too. "Cancel" counts only alone: "cancel my visit" is about the visit. */
function mycrms_bot_is_stop(string $text): bool {
    $latin = strtolower(trim((string) preg_replace('/[^a-z ]/i', ' ', $text)));
    return (bool) preg_match('/\b(stop|unsubscribe|opt ?out|remove me)\b/', $latin)
        || (bool) preg_match('/^(?:(?:please|pls|plz) )?cancel(?: (?:please|pls|plz))?$/', trim(mycrms_bot_flat($text)))
        || (bool) preg_match('/\bcancel (?:(?:all|my|the|your|these|this) )*(?:whatsapp )?(?:messages?|msgs?|subscription|updates|alerts)\b/', $latin)
        || mycrms_bot_has($text, 'message band karo|message mat bhejo|message mat karo|msg mat karo|msg mat bhejo|मैसेज बंद करो|मैसेज बंद करें|मैसेज मत भेजो|मैसेज मत करो|मैसेज मत भेजिए') !== '';
}
/** Hindi and English number words in front of a unit become digits: "dedh crore" = "1.5 crore", "saadhe paanch baje" = "5:30 baje". */
function mycrms_bot_numbers(string $t): string {
    $t = mycrms_bot_norm($t);
    $n = ['one'=>1,'two'=>2,'three'=>3,'four'=>4,'five'=>5,'six'=>6,'seven'=>7,'eight'=>8,'nine'=>9,'ten'=>10,'twenty'=>20,'thirty'=>30,'forty'=>40,'fifty'=>50,'sixty'=>60,'seventy'=>70,'eighty'=>80,'ninety'=>90,
        'ek'=>1,'do'=>2,'teen'=>3,'tin'=>3,'char'=>4,'chaar'=>4,'paanch'=>5,'panch'=>5,'pach'=>5,'chhe'=>6,'chhah'=>6,'che'=>6,'saat'=>7,'sat'=>7,'aath'=>8,'ath'=>8,'nau'=>9,'das'=>10,'dus'=>10,'gyarah'=>11,'barah'=>12,'pandrah'=>15,
        'bees'=>20,'bis'=>20,'pachis'=>25,'pachchis'=>25,'tees'=>30,'tis'=>30,'paintis'=>35,'chalis'=>40,'chaalis'=>40,'paintalis'=>45,'pachas'=>50,'pachaas'=>50,'pachpan'=>55,'saath'=>60,'sath'=>60,'painsath'=>65,'sattar'=>70,'pachattar'=>75,'pachhattar'=>75,'assi'=>80,'pachasi'=>85,'nabbe'=>90,'pachanve'=>95,
        'एक'=>1,'दो'=>2,'तीन'=>3,'चार'=>4,'पांच'=>5,'छह'=>6,'छः'=>6,'छे'=>6,'सात'=>7,'आठ'=>8,'नौ'=>9,'दस'=>10,'ग्यारह'=>11,'बारह'=>12,'पंद्रह'=>15,'बीस'=>20,'पच्चीस'=>25,'तीस'=>30,'पैंतीस'=>35,'चालीस'=>40,'पैंतालीस'=>45,'पचास'=>50,'पचपन'=>55,'साठ'=>60,'पैंसठ'=>65,'सत्तर'=>70,'पचहत्तर'=>75,'अस्सी'=>80,'पचासी'=>85,'नब्बे'=>90,'पंचानवे'=>95,
        'dedh'=>1.5,'dhai'=>2.5,'dhaai'=>2.5,'adhai'=>2.5,'डेढ'=>1.5,'ढाई'=>2.5];
    $unit = '(?:bhk|बीएचके|बी एच के|bed|room|kamr|कमर|crore|cr\b|karod|karor|करोड|lakh|lac|लाख|thousand|hazar|hazaar|हजार|baje|बजे|am\b|pm\b)';
    $words = implode('|', array_map(static fn($w) => preg_quote((string) $w, '/'), array_keys($n)));
    $t = (string) preg_replace_callback('/(?<![\p{L}\p{M}])(' . $words . ')(?=\s+(?:(?:se|to|ya|or|से|या)\s+\S+\s+)?' . $unit . ')/u', static fn($m) => (string) $n[$m[1]], $t);
    $t = (string) preg_replace('/(?<![\p{L}\p{M}])(?:sava|sawa|सवा)\s+(?=' . $unit . ')/u', '1.25 ', $t);
    $t = (string) preg_replace_callback('/(?<![\p{L}\p{M}])(sadhe|saadhe|साढे|sava|sawa|सवा|paune|पौने)\s+(\d+)(?=\s+' . $unit . ')/u',
        static fn($m) => (string) ((int) $m[2] + (in_array($m[1], ['sadhe','saadhe','साढे'], true) ? 0.5 : (in_array($m[1], ['paune','पौने'], true) ? -0.25 : 0.25))), $t);
    return (string) preg_replace_callback('/(\d+)\.(25|5|75)(?=\s*(?:baje|बजे))/u', static fn($m) => $m[1] . ':' . ['25'=>'15','5'=>'30','75'=>'45'][$m[2]], $t);
}
/** Rupee amounts in a message: [min, max], 0 = not given. $asked: a bare number answers "what is your budget?". */
function mycrms_bot_budget(string $text, bool $asked = false, string $mode = ''): array {
    $t = mycrms_bot_numbers($text);
    $num = '(\d+(?:,\d+)*(?:\.\d+)?)'; $end = '(?![\p{L}\p{M}])';
    $cr = 'crores?|cr|karod|karor|करोड'; $lk = 'lakhs?|lacs?|लाख|l'; $th = 'thousand|hazaa?r|हजार|k';
    $all = "($cr|$lk|$th)$end";
    $val = static fn(string $n, string $u): float => (float) str_replace(',', '', $n)
        * (preg_match("/^(?:$cr)$/u", $u) ? 10000000 : (preg_match("/^(?:$lk)$/u", $u) ? 100000 : 1000));
    $t = (string) preg_replace("/$num\\s*(?:-|to|se|से|and|aur)\\s*$num\\s*$all/u", '$1 $3 $2 $3', $t); // "50-60 lakh"
    $t = (string) preg_replace_callback("/$num\\s*($cr)$end\\s*(?:and |aur )?$num\\s*($lk)$end/u", static fn($m) => ' ₹' . round($val($m[1], $m[2]) + $val($m[3], $m[4])) . ' ', $t); // "1 cr 20 lakh"
    $t = (string) preg_replace_callback("/(?<![\\d.,])$num\\s*$all/u", static fn($m) => ' ₹' . round($val($m[1], $m[2])) . ' ', $t);
    $t = (string) preg_replace_callback('/(?<![\d,])(\d{1,3}(?:,\d{2,3})+)(?![\d,]|\s*sq)/u', static fn($m) => ' ₹' . str_replace(',', '', $m[1]) . ' ', $t);
    $t = (string) preg_replace('/(?:₹|\brs\b\.?|\binr\b|\bbudget\b(?: is| hai)?|बजट)\s*(\d{4,9})(?!\d)/u', ' ₹$1 ', $t);
    if ($asked && !str_contains($t, '₹') && preg_match('/^\D*(\d+(?:\.\d+)?)\D*$/u', $t, $m) && !preg_match('/bhk|baje|बजे/u', $t)) {
        $v = (float) $m[1];
        $t = '₹' . round($v >= 1000 ? $v : $v * ($mode === 'rent' ? 1000 : ($v < 10 ? 10000000 : 100000)));
    }
    if (!preg_match_all('/₹(\d+)/u', $t, $m)) { return [0, 0]; }
    $v = array_map('intval', $m[1]);
    if (count($v) > 1) { return [min($v), max($v)]; }
    return mycrms_bot_has($text, 'above|more than|minimum|at least|se upar|se zyada|से ऊपर|से ज्यादा|कम से कम|kam se kam') !== '' ? [$v[0], 0] : [0, $v[0]];
}
/** "2", "2|3" or ''. */
function mycrms_bot_bhk(string $text, bool $asked = false): string {
    $t = mycrms_bot_numbers($text);
    $u = '(?:bhk|b h k|bk|beds?|bedrooms?|rooms?|kamr[ae]|कमरा|कमरे|बीएचके|बी एच के)';
    if (preg_match("/([1-9])\\s*(?:bhk\\s*)?(?:-|,|\\/|or|ya|to|या|से|se)\\s*([1-9])\\s*$u/u", $t, $m)) { $all = [$m[1], $m[2]]; }
    elseif (preg_match("/(?<!\\d)([1-9])(?:\\.5)?\\s*\\+?\\s*$u/u", $t, $m)) { $all = [$m[1]]; }
    elseif ($asked && preg_match('/^\D{0,12}([1-9])\D{0,12}$/u', $t, $m)) { $all = [$m[1]]; }
    else { return ''; }
    return implode('|', array_unique(array_map(static fn($n) => (int) $n >= 5 ? '5+' : $n, $all)));
}
/** ['Y-m-d' or '', 'H:i' or ''] from "kal shaam 5 baje", "Sunday 11 am", "25 dec". */
function mycrms_bot_date(string $text, bool $asked = false): array {
    $t = mycrms_bot_numbers($text); $now = current_time('timestamp'); $d = ''; $h = '';
    $is = static fn(string $w): bool => mycrms_bot_has($t, $w) !== '';
    if ($is('parso|parson|day after tomorrow|परसों')) { $d = date('Y-m-d', $now + 2 * DAY_IN_SECONDS); }
    elseif ($is('tomorrow|tmrw|tomorow|kal|कल')) { $d = date('Y-m-d', $now + DAY_IN_SECONDS); }
    elseif ($is('today|aaj|tonight|आज')) { $d = date('Y-m-d', $now); }
    else {
        foreach (['sunday|sun|ravivar|itwar|itvaar|रविवार|इतवार','monday|mon|somvar|somwar|सोमवार','tuesday|tue|mangalvar|mangalwar|मंगलवार','wednesday|wed|budhvar|budhwar|बुधवार',
            'thursday|thu|guruvar|guruwar|गुरुवार','friday|fri|shukravar|shukrawar|शुक्रवार','saturday|sat|shanivar|shaniwar|शनिवार'] as $w => $names) {
            if ($is($names)) { $d = date('Y-m-d', $now + ((($w - (int) date('w', $now) + 7) % 7) ?: 7) * DAY_IN_SECONDS); break; }
        }
        $mon = 'jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec'; $dm = [];
        if ($d === '') {
            if (preg_match("/\\b(\\d{1,2})(?:st|nd|rd|th)?\\s*($mon)[a-z]*/", $t, $m)) { $dm = [(int) $m[1], $m[2]]; }
            elseif (preg_match("/\\b($mon)[a-z]*\\s*(\\d{1,2})\\b/", $t, $m)) { $dm = [(int) $m[2], $m[1]]; }
            elseif (preg_match('~\b(\d{1,2})[/-](\d{1,2})(?:[/-]\d{2,4})?\b~', $t, $m)) { $dm = [(int) $m[1], (int) $m[2]]; }
        }
        if ($dm) {
            $month = is_int($dm[1]) ? $dm[1] : (int) array_search($dm[1], explode('|', $mon), true) + 1; $year = (int) date('Y', $now);
            if (checkdate($month, $dm[0], $year)) {
                $d = sprintf('%d-%02d-%02d', $year, $month, $dm[0]);
                if ($d < date('Y-m-d', $now)) { $d = ($year + 1) . substr($d, 4); }
            }
        }
    }
    $late = $is('shaam|sham|evening|raat|night|afternoon|dopahar|शाम|रात|दोपहर'); $early = $is('subah|subeh|morning|सुबह');
    if (preg_match("/(?<!\\d)(\\d{1,2})(?:[:.](\\d{2}))?\\s*(am|pm|a\\.m|p\\.m|baje|bje|बजे|o'?clock)/u", $t, $m) || preg_match('/(?<!\d)(\d{1,2}):(\d{2})(?!\d)/', $t, $m)
        || preg_match('/\bat (\d{1,2})(?!\d|\s*(?:lakh|lac|cr|bhk))/', $t, $m) || ($asked && preg_match('/^\D*(\d{1,2})\D*$/u', $t, $m))) {
        $hour = (int) $m[1]; $unit = (string) ($m[3] ?? '');
        $pm = $unit !== '' && $unit[0] === 'p'; $am = $unit !== '' && $unit[0] === 'a';
        if ($hour < 12 && ($pm || (!$am && ($late || (!$early && $hour <= 7))))) { $hour += 12; }
        elseif ($hour === 12 && $am) { $hour = 0; }
        if ($hour < 24 && (int) ($m[2] ?? 0) < 60) { $h = sprintf('%02d:%02d', $hour, (int) ($m[2] ?? 0)); }
    } elseif ($early) { $h = '11:00'; }
    elseif ($is('afternoon|dopahar|दोपहर')) { $h = '14:00'; }
    elseif ($is('evening|shaam|sham|शाम')) { $h = '17:00'; }
    return [$d, $h];
}

/* ---------------- What the CRM has ---------------- */
/** Available properties, and projects that can still be offered, minus what the Owner switched off. Nothing else may reach a reply. */
function mycrms_bot_inventory(): array {
    global $wpdb;
    $props = (array) $wpdb->get_results('SELECT id,title,listing_type,property_type,bhk,price,city,location,project_name,project_id,floor,area_sqft,status FROM '
        . mycrms_table('properties') . " WHERE status='available' ORDER BY id DESC LIMIT 2000");
    $props = array_values(array_filter($props, static fn($p) => $p->status === 'available'));
    $linked = array_flip(array_map(static fn($p) => (int) $p->project_id, $props));
    $projects = (array) $wpdb->get_results('SELECT id,name,city,location,possession_date,status FROM ' . mycrms_table('projects') . " WHERE status<>'sold_out' ORDER BY id DESC LIMIT 500");
    $projects = array_values(array_filter($projects, static fn($p) => in_array($p->status, ['active','upcoming','available'], true) || ($p->status === 'completed' && isset($linked[(int) $p->id]))));
    return mycrms_bot_know(['props'=>$props,'projects'=>$projects]);
}
/** Rough sound key, so a name typed in Devanagari finds the same name saved in English. */
function mycrms_bot_sound(string $w): string {
    $w = strtr(mycrms_bot_norm($w), ['अ'=>'a','आ'=>'a','इ'=>'i','ई'=>'i','उ'=>'u','ऊ'=>'u','ए'=>'e','ऐ'=>'ai','ओ'=>'o','औ'=>'au','ऑ'=>'o','ा'=>'a','ि'=>'i','ी'=>'i','ु'=>'u','ू'=>'u','े'=>'e','ै'=>'ai','ो'=>'o','ौ'=>'au','ॉ'=>'o','ृ'=>'ri','ऋ'=>'ri',
        'क'=>'k','ख'=>'kh','ग'=>'g','घ'=>'gh','च'=>'ch','छ'=>'ch','ज'=>'j','झ'=>'jh','ट'=>'t','ठ'=>'th','ड'=>'d','ढ'=>'dh','ण'=>'n','त'=>'t','थ'=>'th','द'=>'d','ध'=>'dh','न'=>'n','प'=>'p','फ'=>'f','ब'=>'b','भ'=>'bh','म'=>'m',
        'य'=>'y','र'=>'r','ल'=>'l','व'=>'v','श'=>'sh','ष'=>'sh','स'=>'s','ह'=>'h','ळ'=>'l','ं'=>'n','्'=>'','ः'=>'']);
    $w = strtr($w, ['ph'=>'f','x'=>'ks','c'=>'k','q'=>'k','w'=>'v','y'=>'i','z'=>'j','e'=>'i','o'=>'u','a'=>'','h'=>'','nb'=>'mb','np'=>'mp']);
    return (string) preg_replace('/(.)\1+/u', '$1', $w);
}
/** The longest of $names mentioned in the message, or ''. Allows one typo in longer words, and Hindi script. */
function mycrms_bot_find(string $text, array $names): string {
    $flat = mycrms_bot_flat($text); $list = [];
    foreach ($names as $n) { $f = trim(mycrms_bot_flat((string) $n)); if (mb_strlen($f) >= 3 && !is_numeric($f)) { $list[$f] = trim((string) $n); } }
    uksort($list, static fn($a, $b) => mb_strlen((string) $b) <=> mb_strlen((string) $a));
    foreach ($list as $f => $n) { if (str_contains($flat, " $f ")) { return $n; } }
    $words = explode(' ', trim($flat));
    foreach ($list as $f => $n) {
        $f = (string) $f; $len = count(explode(' ', $f)); $digits = preg_replace('/\D/', '', $f);
        for ($i = 0; $i + $len <= count($words); $i++) {
            $w = implode(' ', array_slice($words, $i, $len));
            if (preg_replace('/\D/', '', $w) !== $digits) { continue; }
            if (preg_match('/\p{Devanagari}/u', $w)) {
                $a = mycrms_bot_sound($w); $b = mycrms_bot_sound($f);
                if (strlen($b) >= 3 && ($a === $b || (min(strlen($a), strlen($b)) >= 5 && $a[0] === $b[0] && levenshtein($a, $b) <= 1))) { return $n; }
            } elseif (strlen($w) >= 5 && strlen($f) >= 5 && $w[0] === $f[0] && mycrms_bot_has($w, 'price|house|rooms|where|there|about') === '') {
                $dist = levenshtein($w, $f);
                if ($dist <= 1 || ($dist === 2 && count_chars($w, 1) === count_chars($f, 1))) { return $n; } // "dehli" is Delhi
            }
        }
    }
    return '';
}
function mycrms_bot_places(array $inv): array {
    $out = [];
    foreach (array_merge($inv['props'], $inv['projects']) as $p) {
        foreach (preg_split('~[,/|]~u', $p->location . ',' . $p->city) as $part) { $part = trim($part); if ($part !== '') { $out[mycrms_bot_flat($part)] = $part; } }
    }
    return array_values($out);
}
/** Up to four real places to suggest: cities when there are several, else areas. */
function mycrms_bot_places_text(array $inv): string {
    $of = static fn(string $k): array => array_values(array_unique(array_filter(array_map(static fn($p) => trim((string) $p->$k), array_merge($inv['props'], $inv['projects'])))));
    $cities = $of('city'); $areas = $of('location');
    return implode(', ', array_slice(count($cities) > 1 || !$areas ? $cities : $areas, 0, 4));
}
/** Properties that fit; $slack 1.15 also allows 15% above the budget. */
function mycrms_bot_match(array $props, array $w, float $slack = 1.0): array {
    $rows = array_values(array_filter($props, static function ($p) use ($w, $slack): bool {
        $price = (float) $p->price;
        if (!empty($w['mode']) && ($p->listing_type === 'rent') !== ($w['mode'] === 'rent')) { return false; }
        if (!empty($w['project']) && !str_contains(mycrms_bot_flat($p->project_name . ' ' . $p->title), mycrms_bot_flat($w['project']))
            && (empty($w['project_id']) || (int) $w['project_id'] !== (int) $p->project_id)) { return false; }
        if (!empty($w['loc']) && !str_contains(mycrms_bot_flat($p->location . ' ' . $p->city), mycrms_bot_flat($w['loc']))) { return false; }
        if (!empty($w['bhk']) && !in_array((string) $p->bhk, explode('|', $w['bhk']), true)) { return false; }
        if (!empty($w['type']) && mycrms_norm_property_type((string) $p->property_type) !== $w['type']) { return false; }
        if (!empty($w['max']) && $price > $w['max'] * $slack) { return false; }
        return empty($w['min']) || $price <= 0 || $price >= $w['min'];
    }));
    usort($rows, static fn($a, $b) => [(float) $a->price <= 0, $slack > 1 ? (float) $a->price : 0, -$a->id] <=> [(float) $b->price <= 0, $slack > 1 ? (float) $b->price : 0, -$b->id]);
    return $rows;
}
function mycrms_bot_price($p, string $lang): string {
    return (float) $p->price > 0 ? mycrms_money($p->price) . ($p->listing_type === 'rent' ? mycrms_bot_t('month', $lang) : '') : mycrms_bot_t('on_request', $lang);
}
function mycrms_bot_line($p, string $lang): string {
    $place = array_filter([(string) $p->location, (string) $p->city], static fn($v) => trim($v) !== '' && !str_contains(mycrms_bot_flat((string) $p->title), mycrms_bot_flat($v)));
    return mycrms_join([$p->title, (string) $p->bhk !== '' && !preg_match('/bhk/i', (string) $p->title) ? $p->bhk . ' BHK' : '', implode(', ', array_unique($place)), mycrms_bot_price($p, $lang)], ', ');
}
function mycrms_bot_project_line($p, string $lang): string {
    $when = mycrms_possession_label((string) $p->possession_date);
    return mycrms_join([$p->name, implode(', ', array_unique(array_filter([$p->location, $p->city]))), $when !== '' ? mycrms_bot_t('possession', $lang, ['v'=>$when]) : ''], ', ');
}
function mycrms_bot_want_text(array $w, string $lang): string {
    $out = mycrms_join([$w['project'] ?? '', !empty($w['bhk']) ? str_replace('|', '/', $w['bhk']) . ' BHK' : '', $w['type'] ?? '', $w['loc'] ?? '',
        !empty($w['max']) ? mycrms_bot_t('upto', $lang, ['v'=>mycrms_money($w['max'])]) : (!empty($w['min']) ? mycrms_bot_t('above', $lang, ['v'=>mycrms_money($w['min'])]) : '')], ', ');
    return $out !== '' ? $out : mycrms_bot_t('this', $lang);
}

/* ---------------- Deciding the reply (reads only) ---------------- */
/** New requirement details in the message, merged into $w. Returns the keys that were given. */
function mycrms_bot_extract(string $text, array &$w, array $inv, string $ask = ''): array {
    $new = [];
    $names = array_merge(array_map(static fn($p) => (string) $p->name, $inv['projects']), array_map(static fn($p) => (string) $p->project_name, $inv['props']), array_map(static fn($p) => (string) $p->title, $inv['props']));
    $new['project'] = mycrms_bot_find($text, $names);
    // A project called "Green Heights Noida" must not also set the area.
    $rest = $new['project'] !== '' ? str_replace(mycrms_bot_flat($new['project']), ' ', mycrms_bot_flat($text)) : $text;
    $new['loc'] = mycrms_bot_find($rest, mycrms_bot_places($inv));
    $new['bhk'] = mycrms_bot_bhk($text, $ask === 'bhk');
    $rent = mycrms_bot_has($text, 'rent|rental|lease|kiraya|kiraye|kiraaye|किराया|किराए|किराये|रेंट');
    $buy = mycrms_bot_has($text, 'buy|buying|purchase|for sale|kharidna|kharidni|khareedna|kharid|खरीदना|खरीदनी|खरीद');
    $new['mode'] = $rent !== '' && $buy === '' ? 'rent' : ($buy !== '' && $rent === '' ? 'buy' : '');
    [$min, $max] = mycrms_bot_budget($text, $ask === 'budget', $new['mode'] ?: (string) ($w['mode'] ?? ''));
    if ($min || $max) { $new['min'] = $min; $new['max'] = $max; }
    // The amount tells rent from buying, also when the chat was about the other one: "2 BHK for 1.5 crore" after a rent question.
    if ($new['mode'] === '' && ($max ?: $min)) { $new['mode'] = ($max ?: $min) < 300000 ? 'rent' : (($max ?: $min) >= 1500000 ? 'buy' : ''); }
    foreach (['flat'=>'flats?|apartments?|फ्लैट|अपार्टमेंट','villa'=>'villas?|bungalow|kothi|विला|बंगला|कोठी','plot'=>'plots?|zameen|jameen|प्लॉट|जमीन','office'=>'offices?|ऑफिस','commercial'=>'commercial|shops?|showroom|dukan|दुकान|शॉप'] as $type => $re) {
        if (preg_match('/ (?:' . $re . ') /u', mycrms_bot_flat($rest))) { $new['type'] = $type; break; }
    }
    $new = array_filter($new);
    if (isset($new['project'])) { // a named project starts a fresh question
        $id = 0;
        foreach ($inv['projects'] as $p) { if ($p->name === $new['project']) { $id = (int) $p->id; } }
        $w = ['mode'=>$w['mode'] ?? '','project_id'=>$id];
    } elseif (isset($new['loc'])) { unset($w['project'], $w['project_id']); }
    if (isset($new['min']) || isset($new['max'])) { unset($w['min'], $w['max']); }
    $w = array_filter($new + $w);
    return array_keys($new);
}
/** A place the customer named that is not in the CRM, or ''. */
function mycrms_bot_other_place(string $text, string $ask): string {
    $t = trim(mycrms_bot_flat($text));
    $skip = 'budget|my|the|your|this|that|range|rent|sale|mind|future|general|detail|details|touch|person|area|lakh|crore|kitne|kitna|hindi|english|hinglish|baare|bare|paas|rupees|morning|evening|please|good|which|ghar|flat|kya|location|metro|station|school|whatsapp|buying|renting|purchase|purchasing|investment|investing|property|properties|time|week|month|year|hafte|mahine|call|tell|send|show|give|help|text|message|contact|share|knowing|seeing|visiting'
        . '|जगह|इस|उस|किस|बजट|लाख|करोड|कितने|बारे|हिंदी|इलाके|एरिया|शहर|हजार|रेट|पास|महीने|हफ्ते|समय';
    if (preg_match('/ (?:in|near|around) ([a-z]{4,}(?: (?!with|for|under|at|on|near|please|budget|and|around|within)[a-z]{3,})?)/', " $t ", $m) || preg_match('/ ([a-z]{4,}) (?:mein|me|mai) /', " $t ", $m)
        || preg_match('/ ([\p{Devanagari}]{3,}) में /u', " $t ", $m)) {
        return mycrms_bot_has($skip, explode(' ', $m[1])[0]) === '' ? mb_convert_case($m[1], MB_CASE_TITLE, 'UTF-8') : '';
    }
    return $ask === 'loc' && preg_match('/^[\p{L}\p{M}]{3,}( [\p{L}\p{M}\p{N}]+)?$/u', $t)
        && mycrms_bot_has($t, $skip . '|yes|no|haan|nahi|okay|hi|hello|thanks|is|are|what|how|hai|hain|anything|anywhere|any|koi|kahin|kuch|options|option|home|house|parking|हां|नहीं|मदद|है|हैं|क्या|कोई|कहीं|कुछ|घर|नमस्ते|फ्लैट|प्रॉपर्टी') === '' ? mb_convert_case($t, MB_CASE_TITLE, 'UTF-8') : '';
}
/** Options for $st['want'] plus one next question. [reply, records, intent] */
function mycrms_bot_search(array $inv, array &$st, string $lang): array {
    $w = $st['want']; $st['shown'] = []; $st['focus'] = 0; $st['ask'] = '';
    $t = static fn(string $k, array $v = []): string => mycrms_bot_t($k, $lang, $v);
    $places = mycrms_bot_places_text($inv);
    if (!$inv['props'] && !$inv['projects']) { $st['ask'] = 'cb_offer'; return [$t('empty'), [], 'no_match']; }
    if (!array_diff_key($w, ['mode'=>1,'type'=>1]) && $places !== '' && !in_array('loc', $st['asked'], true)) {
        $st['ask'] = 'loc'; $st['asked'][] = 'loc';
        return [$t('q_loc', ['places'=>$places]), [], 'ask'];
    }
    $rows = mycrms_bot_match($inv['props'], $w); $near = false;
    if (!$rows && !empty($w['max'])) { $rows = mycrms_bot_match($inv['props'], $w, 1.15); $near = (bool) $rows; }
    if (!$rows) {
        $st['ask'] = 'cb_offer';
        foreach ($inv['projects'] as $p) {
            if (!empty($w['project']) ? $p->name !== $w['project'] : (empty($w['loc']) || !str_contains(mycrms_bot_flat($p->location . ' ' . $p->city), mycrms_bot_flat($w['loc'])))) { continue; }
            foreach ($inv['props'] as $u) { if ((int) $u->project_id === (int) $p->id) { continue 2; } } // it has units, and none of them fit
            return [$t('project', ['line'=>mycrms_bot_project_line($p, $lang) . mycrms_bot_note($p, 'usp', $lang, $inv)]), [['type'=>'project','id'=>(int) $p->id,'title'=>(string) $p->name]], 'show'];
        }
        return [$t('none', ['want'=>mycrms_bot_want_text($w, $lang)]), [], 'no_match'];
    }
    $top = array_slice($rows, 0, 3);
    $st['shown'] = array_map(static fn($p) => (int) $p->id, $top);
    if (count($top) === 1) { $st['focus'] = (int) $top[0]->id; }
    $lines = [];
    foreach ($top as $i => $p) { $lines[] = (count($top) > 1 ? ($i + 1) . '. ' : '') . mycrms_bot_line($p, $lang); }
    $many = static fn(string $k): bool => count(array_unique(array_map(static fn($p) => (string) $p->$k, $rows))) > 1;
    $st['ask'] = count($top) > 1 ? 'pick' : 'visit';
    // Ask only what narrows the list, and never the same thing twice.
    foreach (['mode'=>$many('listing_type'),'bhk'=>$many('bhk'),'budget'=>empty($w['min']) && empty($w['max']) && count($rows) > 3] as $slot => $useful) {
        if ($useful && empty($w[$slot]) && !in_array($slot, $st['asked'], true)) { $st['ask'] = $slot; $st['asked'][] = $slot; break; }
    }
    return [$t($near ? 'near' : (count($rows) > 3 ? 'found_many' : 'found'), ['n'=>count($rows)]) . "\n" . implode("\n", $lines) . (count($top) === 1 ? mycrms_bot_note($top[0], 'usp', $lang, $inv) : '') . "\n" . $t('q_' . $st['ask']),
        array_map(static fn($p) => ['type'=>'property','id'=>(int) $p->id,'title'=>(string) $p->title], $top), 'show'];
}
/** Answers a question about properties already shown, from their fields only. */
function mycrms_bot_facts(string $what, array $ids, array $inv, array &$st, string $lang): array {
    $rows = array_values(array_filter($inv['props'], static fn($p) => in_array((int) $p->id, $ids, true)));
    if (!$rows) { $st['shown'] = []; $st['focus'] = 0; $st['ask'] = 'search'; return [mycrms_bot_t('gone', $lang), [], 'gone']; }
    $lines = [];
    foreach ($rows as $p) {
        $when = '';
        foreach ($inv['projects'] as $pr) { if ((int) $pr->id === (int) $p->project_id) { $when = mycrms_possession_label((string) $pr->possession_date); } }
        $when = $when !== '' ? mycrms_bot_t('possession', $lang, ['v'=>$when]) : '';
        $size = (float) $p->area_sqft > 0 ? number_format_i18n((float) $p->area_sqft) . ' sq ft' : '';
        $fact = ['price'=>mycrms_bot_price($p, $lang),'location'=>implode(', ', array_unique(array_filter([$p->location, $p->city]))),'possession'=>$when,'size'=>$size,
            'details'=>mycrms_join([mycrms_bot_line($p, $lang), $size, (string) $p->floor !== '' ? 'Floor ' . $p->floor : '', $when], ', ')][$what] ?? '';
        if ($fact !== '') { $lines[] = $what === 'details' ? $fact : $p->title . ': ' . $fact; }
    }
    $records = array_map(static fn($p) => ['type'=>'property','id'=>(int) $p->id,'title'=>(string) $p->title], $rows);
    if (!$lines) { $st['ask'] = 'cb_offer'; return [mycrms_bot_t('unknown', $lang), $records, 'unknown_detail']; }
    $st['ask'] = count($rows) > 1 ? 'pick' : 'visit';
    $facts = implode("\n", $lines) . ($what === 'details' && count($rows) === 1 ? mycrms_bot_note($rows[0], 'usp', $lang, $inv) : '');
    if ($what === 'price' || $what === 'location') { $facts = mycrms_bot_t($what, $lang, ['facts'=>$facts]); }
    return [$facts . "\n" . mycrms_bot_t('q_' . $st['ask'], $lang), $records, $what];
}
/** The Owner's answer whose longest keyword is in the message: [id, answer] or null. */
function mycrms_bot_faq(string $text, string $lang, array $hidden = []): ?array {
    global $wpdb;
    $best = null; $len = 0;
    foreach ((array) $wpdb->get_results('SELECT id,keywords,answer_en,answer_hi,answer_hinglish FROM ' . mycrms_table('bot_faq') . ' WHERE active=1 ORDER BY id') as $f) {
        foreach (preg_split('/[,\n]+/', (string) $f->keywords) as $k) {
            if (mb_strlen($k) <= $len || mycrms_bot_has($text, str_replace('|', ' ', $k)) === '') { continue; }
            foreach ([$lang, $lang === 'hinglish' ? 'hi' : 'hinglish', 'en', 'hi'] as $l) {
                $answer = trim((string) $f->{'answer_' . $l});
                if ($answer !== '' && (!$hidden || mycrms_bot_find($answer, $hidden) === '')) { $best = [(int) $f->id, $answer]; $len = mb_strlen($k); break; }
            }
        }
    }
    return $best;
}
/** Why a person must take over: blocked | abuse | complaint | human | deal | legal | ''. $soft adds the last two, which an Owner's answer may cover. */
function mycrms_bot_escalation(string $text, bool $soft = true): string {
    $blocked = mycrms_bot_config()['blocked_words'];
    if (mycrms_bot_has($text, implode('|', preg_split('/[,\n|]+/', is_array($blocked) ? implode(',', $blocked) : (string) $blocked))) !== '') { return 'blocked'; }
    if (mycrms_bot_has($text, 'fuck|fucking|shit|bullshit|bastard|idiot|stupid|asshole|chutiya|chutiye|madarchod|bhenchod|behenchod|bhosdike|gandu|harami|kamina|kamine|saala|चूतिया|मादरचोद|भेनचोद|बहनचोद|गांडू|हरामी|कमीना|कमीने') !== '') { return 'abuse'; }
    if (mycrms_bot_has($text, 'complaint|complain|fraud|cheated|cheating|scam|worst|pathetic|useless|not happy|very bad|bad service|refund|shikayat|dhokha|dhoka|bakwas|ghatiya|शिकायत|धोखा|बकवास|घटिया|फ्रॉड|रिफंड') !== '') { return 'complaint'; }
    if (mycrms_bot_has($text, 'human|real person|agent|executive|manager|representative|talk to someone|speak to someone|talk to a person|speak to a person|talk to your team|insaan|kisi se baat|team se baat|baat karni|baat karna|baat karao|baat karwao|इंसान|एजेंट|मैनेजर|किसी से बात|टीम से बात|बात करनी|बात करना|बात कराओ|बात करवाओ') !== '') { return 'human'; }
    if (!$soft) { return ''; }
    if (mycrms_bot_has($text, 'discount|negotiate|negotiable|negotiation|best price|last price|final price|lowest price|best rate|last rate|final rate|less price|reduce price|kam karo|kam kardo|kam kar|kam ho|kam hoga|kam karoge|kuch kam|sasta karo|डिस्काउंट|छूट|कम करो|कम कर|कम हो|कम होगा|कुछ कम|मोलभाव') !== '') { return 'deal'; }
    return mycrms_bot_has($text, 'legal|lawyer|advocate|court|agreement|registry|registration|stamp duty|rera|title deed|token|booking amount|advance|payment|pay|paid|upi|bank|loan|emi|invoice|receipt|otp|aadhaar|aadhar|pan card|vakil|कानूनी|वकील|कोर्ट|एग्रीमेंट|रजिस्ट्री|रेरा|टोकन|एडवांस|पेमेंट|भुगतान|बैंक|लोन|ईएमआई|ओटीपी|आधार') !== '' ? 'legal' : '';
}
/** 'Y-m-d H:i' for a visit or call, or '' when the day/time cannot be used. */
function mycrms_bot_slot(string $day, string $time, bool $visit): string {
    $now = current_time('timestamp'); $c = mycrms_bot_config();
    if ($day === '') { $day = date('Y-m-d', strtotime(date('Y-m-d', $now) . ' ' . $time) > $now + ($visit ? HOUR_IN_SECONDS : 0) ? $now : $now + DAY_IN_SECONDS); }
    $ts = strtotime("$day $time");
    if (!$ts || $ts < $now + ($visit ? 30 * MINUTE_IN_SECONDS : 0) || $ts > $now + 60 * DAY_IN_SECONDS) { return ''; }
    if ($visit && $c['hours_from'] < $c['hours_to'] && ($time < $c['hours_from'] || $time > $c['hours_to'])) { return ''; }
    return date('Y-m-d H:i', $ts);
}

/** "Asha" from "Asha Rao", or '' when the profile name is not a usable name. */
function mycrms_bot_first_name(string $name): string { return preg_match('/^[\p{L}\p{M}]{2,20}(?=\s|$)/u', trim($name), $m) ? $m[0] : ''; }
/** The customer asks whether a machine or a person is writing. The answer is always the truth. */
function mycrms_bot_asks_bot(string $text): bool {
    $t = mycrms_bot_flat($text); $it = '(?:bot|robot|chatbot|chat bot|ai|machine|computer|automated|human|real person|real human|real)(?! estate)';
    return (bool) preg_match("/ (?:are|r) (?:you|u) (?:(?:a|an|the|really|just|some|kind|of|even|talking) ){0,3}$it /", $t)
        || (bool) preg_match("/ (?:is this|is it|am i|is that) (?:(?:a|an|the|really|just|talking|chatting|speaking|to|with) ){0,4}(?:bot|robot|chatbot|chat bot|ai|machine|computer|automated|human|real person|person) /", $t)
        || (bool) preg_match('/ (?:(?:bot|robot|chatbot|ai|insaan|insan|human|real person|बॉट|रोबोट|चैटबॉट|एआई|इंसान) (?:ho|hai|hain|हो|है|हैं)|(?:aap|tum|आप|तुम) (?:machine|computer|bot|robot|मशीन|बॉट|रोबोट)|(?:machine|मशीन) (?:ho|हो)|(?:kya aap|क्या आप) (?:ek |एक |sach mein |asli |असली )?(?:insaan|insan|human|इंसान|bot|बॉट)) /u', $t);
}
/** One message in, one decision out: the engine decides, then the Owner's examples and rules may change the words. Nothing is written here. */
function mycrms_bot_think(string $text, array $state, string $name = ''): array {
    return mycrms_bot_apply_rules($text, $state, mycrms_bot_apply_example($text, $state, mycrms_bot_decide($text, $state, $name) + ['name'=>$name]));
}
/** The engine's own decision. 'do' lists the CRM changes to make. */
function mycrms_bot_decide(string $text, array $state, string $name = ''): array {
    $cfg = mycrms_bot_config();
    $st = $state + ['want'=>[],'shown'=>[],'focus'=>0,'ask'=>'','asked'=>[],'miss'=>0,'greeted'=>0,'day'=>'','retry'=>0,'lang'=>'en'];
    $lang = mycrms_bot_lang($text, (string) $st['lang']);
    if (!in_array($lang, $cfg['langs'], true)) { // the closest language the Owner allows
        foreach (['en'=>['hinglish','hi'],'hi'=>['hinglish','en'],'hinglish'=>['hi','en']][$lang] as $l) { if (in_array($l, $cfg['langs'], true)) { $lang = $l; break; } }
    }
    $st['lang'] = $lang;
    $name = mycrms_bot_first_name($name);
    $t = static fn(string $k, array $v = []): string => mycrms_bot_t($k, $lang, $v + ['name'=>$name]);
    $ask = (string) $st['ask'];
    $done = static function (string $reply, string $intent, array $o = []) use (&$st, $lang, $t, $cfg): array {
        if (!in_array($intent, ['fallback','ack','stop'], true)) { $st['miss'] = 0; }
        if ($reply !== '' && trim((string) $cfg['team_phone']) !== '' && in_array($intent, ['escalate_human','no_match'], true)) { $reply .= "\n" . $t('team_phone', ['phone'=>trim((string) $cfg['team_phone'])]); }
        $body = $reply;
        if ($reply !== '' && !$st['greeted']) {
            $st['greeted'] = 1;
            if (!in_array($intent, ['greet','bot','stop'], true)) { $reply = $t('intro') . "\n" . $reply; }
        }
        return $o + ['reply'=>$reply,'body'=>$body,'lang'=>$lang,'intent'=>$intent,'escalate'=>false,'state'=>$st,'records'=>[],'do'=>[],'silent_reason'=>$reply === '' ? $intent : ''];
    };
    $has = static fn(string $w): bool => mycrms_bot_has($text, $w) !== '';
    if (mycrms_bot_is_stop($text)) { return $done(mycrms_bot_custom('stop', $lang), 'stop'); }
    if (preg_match('/^\[[a-z]+\]$/', $text)) { return $done($t('media'), 'media', ['do'=>[['notify','Customer sent a file on WhatsApp']]]); }

    $inv = mycrms_bot_inventory(); $w = (array) $st['want']; $hidden = mycrms_bot_hidden($inv);
    if ($hidden && !empty($w['project']) && in_array($w['project'], $hidden, true)) { unset($w['project'], $w['project_id']); $st['want'] = $w; } // switched off since
    // "2" after a list and "How many BHK?" is a BHK only when such a unit exists; otherwise it points at the list.
    if ($ask === 'bhk' && preg_match('/^\d$/', trim($text)) && !array_filter($inv['props'], static fn($p) => (string) $p->bhk === mycrms_bot_bhk($text, true))) { $ask = 'pick'; }
    $new = mycrms_bot_extract($text, $w, $inv, $ask);
    // Names of places and projects ("Court Road", "Bank Colony") must not trigger a hand-over.
    $plain = mycrms_bot_flat($text);
    foreach (['loc','project'] as $k) { if (in_array($k, $new, true)) { $plain = str_replace(mycrms_bot_flat((string) $w[$k]), ' ', $plain); } }
    $item = mycrms_bot_item($inv, $st, $w, in_array('project', $new, true)); // the property or project in question, for the Owner's notes
    $note = static fn(string $field): string => mycrms_bot_note($item, $field, $lang, $inv);
    $hand = static function (string $why) use (&$st, $done, $t, $note): array {
        $st['ask'] = '';
        return $done($t(['complaint'=>'sorry','abuse'=>'sorry','deal'=>'deal','legal'=>'legal','cancel'=>'visit_cancel'][$why] ?? 'human') . ($why === 'human' ? $note('call') : ''), 'escalate_' . $why, ['escalate'=>true]);
    };
    $why = mycrms_bot_escalation($plain, false);
    if (in_array($why, ['','human'], true) && mycrms_bot_asks_bot($text)) { return $done($t('bot'), 'bot'); }
    if ($why !== '') { return $hand($why); }
    if ($has('cancel|cancelled|कैंसिल|रद्द')) { return $hand('cancel'); } // a visit, call or booking: a person confirms it
    $why = mycrms_bot_escalation($plain);
    if ($faq = mycrms_bot_faq($text, $lang, $hidden)) { $st['ask'] = ''; return $done($faq[1], 'faq', ['faq'=>$faq[0],'soft'=>$why !== '','do'=>[['faq',$faq[0]]]]); }
    if ($why !== '') { return $hand($why); }
    if ($hidden && !in_array('project', $new, true) && mycrms_bot_find($text, $hidden) !== '') { $st['ask'] = 'cb_offer'; return $done($t('unknown'), 'unknown_detail'); } // switched off: say nothing about it
    foreach (['usp'=>['usp','usp|special|speciality|highlight|highlights|amenity|amenities|facility|facilities|features|khaas|khasiyat|suvidha|खास|खासियत|सुविधा|सुविधाएं'],
        'contact'=>['call','whom to call|who to call|who should i call|whom should i call|contact number|contact person|phone number|kisko call|kisse baat|number do|number dijiye|किसको कॉल|किससे बात|नंबर दो|नंबर दीजिए']] as $key => [$field, $list]) {
        if ($has($list) && ($line = $note($field)) !== '') {
            $st['want'] = $w; $st['ask'] = $key === 'usp' ? 'visit' : '';
            return $done(trim($line) . ($key === 'usp' ? "\n" . $t('q_visit') : ''), $key, ['records'=>[['type'=>isset($item->title) ? 'property' : 'project','id'=>(int) $item->id,'title'=>(string) ($item->title ?? $item->name)]]]);
        }
    }

    if (trim((string) $cfg['team_phone']) !== '' && $has('contact number|phone number|mobile number|whom to call|who to call|number do|number dijiye|number chahiye|kisko call|नंबर दो|नंबर दीजिए|नंबर चाहिए|किसको कॉल')) { $st['ask'] = ''; return $done($t('team_phone'), 'contact'); }
    $about = mycrms_bot_active()['identity']; // the business itself
    foreach (['office'=>['address','office address|your address|where is your office|where is the office|your office located|aapka office|aapke office|office kahan|office kaha|office kidhar|office ka address|ऑफिस कहां|ऑफिस का पता|आपका ऑफिस|आपके ऑफिस'],'website'=>['website','website|web site|वेबसाइट'],
        'areas'=>['areas','which areas do you|what areas do you|areas do you serve|areas do you cover|kin areas|kaunse areas|kaun se areas|kis kis area|किन इलाकों|कौन से इलाकों'],'timings'=>['','office time|office timing|office timings|office hours|working hours|office kab|ऑफिस कब|ऑफिस का समय']] as $key => [$field, $list]) {
        if (array_diff($new, ['type']) || !$has($list)) { continue; } // "office" is also a property type
        $v = $field === '' ? '' : trim((string) ($about[$field] ?? ''));
        if ($field !== '' && ($v === '' || mycrms_bot_identity_problem($field, $v) !== '' || ($hidden && mycrms_bot_find($v, $hidden) !== ''))) {
            if ($field === 'areas') { continue; } // the search below names the places in the CRM
            $st['ask'] = 'cb_offer'; return $done($t('unknown'), 'unknown_detail');
        }
        $st['ask'] = $key === 'areas' ? 'loc' : $ask;
        return $done($t($key, ['v'=>$v]), 'office');
    }

    $words = count(explode(' ', trim(mycrms_bot_flat($text)))); $short = $words <= 4;
    $no = $short && !$new && $has('no|nope|nah|nahi|nahin|nhi|not now|later|baad mein|baad me|नहीं|ना|बाद में');
    $yes = $short && !$new && !$no && ($has('yes|yeah|yep|yup|ok|okay|sure|haan|han|haa|ha|ji|theek|thik|please|kar do|kardo|chalega|bilkul|zaroor|हां|हा|जी|ठीक|ओके|बिल्कुल|जरूर') || str_contains($text, '👍'));
    $q = '';
    foreach (['photos'=>'photo|photos|pic|pics|picture|pictures|image|images|video|videos|brochure|floor plan|tasveer|फोटो|तस्वीर|वीडियो|ब्रोशर','possession'=>'possession|ready to move|handover|kab milega|kab milegi|पजेशन|कब मिलेगा|कब मिलेगी',
        'size'=>'size|sqft|sq ft|carpet|square feet|kitna bada|साइज|कितना बड़ा','location'=>'where|location|address|kahan|kaha|kidhar|कहां|किधर|लोकेशन|पता','price'=>'price|prices|rate|cost|how much|kitna|kitne ka|kitne ki|kitne|daam|dam|keemat|kimat|कीमत|दाम|रेट|प्राइस|कितना|कितने',
        'details'=>'detail|details|info|information|tell me more|more about|jankari|jaankari|available|availability|जानकारी|डिटेल|उपलब्ध'] as $key => $list) { if ($has($list)) { $q = $key; break; } }
    [$day, $time] = mycrms_bot_date($text, $ask === 'visit_time' || $ask === 'cb_time');

    if (!$new && $q === '' && $words <= 6 && $has('thanks|thank you|thankyou|thx|bye|good night|shukriya|dhanyavad|dhanyavaad|dhanyawad|धन्यवाद|शुक्रिया|थैंक्यू|बाय')) { $st['ask'] = ''; return $done($t('close'), 'close'); }
    if ($no && $ask !== '') { $st['ask'] = ''; $st['day'] = ''; return $done($t('ok_no'), 'declined'); }

    // Site visit
    $seen = $st['focus'] || $st['shown'];
    if ($has('visit|site dekhna|विजिट') || ($seen && !$new && $has('dekhna|dekhne|see it|come and see|come to see|देखना|देखने')) || ($ask === 'visit' && !$new && ($yes || $day !== '' || $time !== '') && !$has('call|callback|phone karo|कॉल|फोन'))
        || ($ask === 'visit_time' && !$new && ($day !== '' || $time !== '' || $q === '') && !$has('call|callback|कॉल'))) {
        $day = $day !== '' ? $day : (string) $st['day'];
        // "Price kya hai, visit kar sakte hain?" asks two things: answer the price first.
        $first = '';
        if ($q === 'price') {
            $ids = $st['focus'] ? [(int) $st['focus']] : array_map('intval', (array) $st['shown']);
            if (!$ids) {
                $ids = array_column(array_slice(array_values(array_filter($inv['props'], static fn($p) => $p->status === 'available'
                    && (empty($w['project']) || $p->project_name === $w['project']) && (empty($w['bhk']) || in_array((string) $p->bhk, explode('|', (string) $w['bhk']), true)))), 0, 3), 'id');
            }
            foreach ($inv['props'] as $p) {
                if (in_array((int) $p->id, array_map('intval', $ids), true)) { $first .= $p->title . ': ' . mycrms_bot_price($p, $lang) . "\n"; }
            }
        }
        $st['want'] = $w; $st['ask'] = 'visit_time'; $st['retry'] = $ask === 'visit_time' ? $st['retry'] + 1 : 0;
        if ($time !== '') {
            $slot = mycrms_bot_slot($day, $time, true);
            if ($slot !== '') { $st['ask'] = ''; $st['day'] = ''; return $done($first . $t('visit_ok', ['when'=>mycrms_bot_when($slot, $lang)]) . $note('call'), 'visit', ['do'=>[['visit',$slot]]]); }
            $day = '';
        }
        $st['day'] = $day;
        if ($st['retry'] > 2) { return $hand('human'); } // a person settles it; no endless questions
        if ($day !== '') { return $done($first . $t('visit_time', ['day'=>mycrms_bot_when($day, $lang, false)]) . $note('visit'), 'visit_ask'); }
        return $done($first . $t($time !== '' ? 'visit_hours' : 'visit_when') . $note('visit'), 'visit_ask');
    }
    // Call back
    if ($has('call|call me|callback|call back|phone karo|phone kar|phone karna|कॉल|फोन') || ($ask === 'cb_offer' && !$new && ($yes || $time !== '')) || ($ask === 'cb_time' && !$new && $q === '')) {
        $st['want'] = $w;
        if ($time === '' && $day === '' && $ask !== 'cb_time' && !$has('now|abhi|anytime|any time|kabhi bhi|asap|immediately|turant|अभी|कभी भी|तुरंत')) { $st['ask'] = 'cb_time'; return $done($t('cb_when'), 'callback_ask'); }
        $slot = $time !== '' || $day !== '' ? mycrms_bot_slot($day, $time !== '' ? $time : '11:00', false) : '';
        $slot = $slot !== '' ? $slot : date('Y-m-d H:i', current_time('timestamp') + 30 * MINUTE_IN_SECONDS);
        $st['ask'] = '';
        return $done($t('cb_ok', ['when'=>mycrms_bot_when($slot, $lang)]), 'callback', ['do'=>[['callback',$slot]]]);
    }
    if ($has('sell|selling|bechna|bechni|बेचना|बेचनी')) { $st['ask'] = 'cb_offer'; return $done($t('sell'), 'sell'); }

    // "2", "second one", "pehla wala"
    if (count($st['shown']) > 1 && !$new && $words <= 5) {
        foreach (['1|1st|first|pehla|pehli|pehle|pahla|पहला|पहली|पहले','2|2nd|second|dusra|dusri|doosra|doosri|दूसरा|दूसरी','3|3rd|third|teesra|teesri|tisra|तीसरा|तीसरी'] as $i => $list) {
            if (isset($st['shown'][$i]) && $has($list)) { $st['focus'] = (int) $st['shown'][$i]; $q = $q !== '' ? $q : 'details'; break; }
        }
    }
    $photos = $q === 'photos' ? [['notify','Customer asked for photos or a brochure on WhatsApp']] : [];
    if ($new) {
        $st['want'] = $w;
        if (in_array('project', $new, true) && in_array($q, ['possession','location'], true)) { // asked about the project itself
            foreach ($inv['projects'] as $p) {
                if ($p->name !== $w['project'] || ($q === 'possession' ? mycrms_possession_label((string) $p->possession_date) === '' : trim($p->location . $p->city) === '')) { continue; }
                $st['ask'] = 'visit';
                return $done(mycrms_bot_project_line($p, $lang) . "\n" . $t('q_visit'), $q, ['records'=>[['type'=>'project','id'=>(int) $p->id,'title'=>(string) $p->name]]]);
            }
            if ($q === 'possession') { $st['ask'] = 'cb_offer'; return $done($t('unknown'), 'unknown_detail'); }
        }
        $other = in_array('loc', $new, true) || in_array('project', $new, true) ? '' : mycrms_bot_other_place($text, '');
        if ($other === '') { [$reply, $records, $intent] = mycrms_bot_search($inv, $st, $lang); return $done($reply, $intent, ['records'=>$records,'do'=>$photos]); }
        unset($st['want']['loc']);
    } else {
        if ($q !== '' && $seen) {
            [$reply, $records, $intent] = mycrms_bot_facts($q, $st['focus'] ? [(int) $st['focus']] : array_map('intval', $st['shown']), $inv, $st, $lang);
            return $done($reply, $intent, ['records'=>$records,'do'=>$photos]);
        }
        $other = mycrms_bot_other_place($text, $ask);
    }
    if ($other !== '') {
        $places = mycrms_bot_places_text($inv); $st['ask'] = 'cb_offer';
        return $done($places === '' ? $t('empty') : $t('no_loc', ['loc'=>$other,'places'=>$places]), 'no_match');
    }
    if ($words <= 6 && $q === '' && $has('hi|hii|hiii|hello|helo|hey|good morning|good afternoon|good evening|namaste|namaskar|namaskaar|ram ram|नमस्ते|नमस्कार|हेलो|हैलो|हाय|राम राम')) {
        if ($st['greeted']) { return $done($t('greet_again'), 'greet'); }
        $st['ask'] = 'loc';
        return $done(mycrms_bot_own('greeting', 'greet', $lang, ['name'=>$name]), 'greet');
    }
    $any = $has('any|anything|anywhere|koi bhi|kuch bhi|kahin bhi|no preference|कोई भी|कुछ भी|कहीं भी');
    if (($yes && $ask === 'search') || ($any && $ask !== '') || $q !== '' || $has('property|properties|ghar|makan|house|home|homes|options|option|dikhao|dikhaiye|show|listing|listings|projects|project|प्रॉपर्टी|घर|मकान|दिखाओ|दिखाइए|विकल्प|प्रोजेक्ट')) {
        if ($any && $ask === 'loc') { $st['asked'][] = 'loc'; }
        [$reply, $records, $intent] = mycrms_bot_search($inv, $st, $lang);
        return $done($reply, $intent, ['records'=>$records,'do'=>$photos]);
    }
    if ($yes || trim(mycrms_bot_flat($text)) === '') { return $done('', 'ack'); } // "ok", an emoji: nothing to answer

    $unanswered = [['unanswered',$text]];
    if (++$st['miss'] >= 2) { $st['ask'] = ''; return $done($t('human'), 'escalate_unknown', ['escalate'=>true,'do'=>$unanswered]); }
    return $done(mycrms_bot_own('fallback', 'fallback', $lang), 'fallback', ['do'=>$unanswered]);
}

/* ---------------- Chats ---------------- */
function mycrms_bot_chat_row(int $id) {
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mycrms_table('bot_chats') . ' WHERE id=%d', $id));
}
/** Seconds left to write freely to this customer. 0 = closed. */
function mycrms_bot_window_left(object $chat): int {
    return empty($chat->last_inbound_at) ? 0 : max(0, strtotime((string) $chat->last_inbound_at) + DAY_IN_SECONDS - current_time('timestamp'));
}
function mycrms_bot_set_status(int $chat_id, string $status): void {
    global $wpdb;
    if (!in_array($status, ['bot','human','paused'], true)) { return; }
    $data = ['status'=>$status];
    if ($status === 'bot' && ($chat = mycrms_bot_chat_row($chat_id))) { // a fresh start, not an old half-finished question
        $data['state'] = wp_json_encode(['ask'=>'','miss'=>0,'retry'=>0] + (array) json_decode((string) $chat->state, true), JSON_UNESCAPED_UNICODE);
    }
    $wpdb->update(mycrms_table('bot_chats'), $data, ['id'=>$chat_id]);
}
/** Managers see every chat; others only chats of leads they can open. The chat's own assignee counts only while there is no lead: it is not updated when a lead moves. */
function mycrms_bot_chat_access(object $chat): bool {
    if (!mycrms_can_use()) { return false; }
    if (mycrms_is_manager() && mycrms_access_scope() === null) { return true; }
    $lead = (int) $chat->lead_id ? mycrms_get_lead((int) $chat->lead_id) : null;
    return $lead ? mycrms_can_access_lead($lead) : ((int) $chat->assigned_to > 0 && (int) $chat->assigned_to === get_current_user_id());
}
/** True when this customer asked us to stop. The lead decides; a number without a lead is remembered in the chat. */
function mycrms_bot_opted_out(object $chat, $lead): bool {
    $stopped = !empty(json_decode((string) $chat->state, true)['stop']);
    return $lead ? mycrms_is_opted_out($lead) || ($stopped && !mycrms_can_whatsapp($lead)) : $stopped;
}
/** Sends free text inside the 24 hour window and stores it. $sender: agent | bot. $bye: the one confirmation right after STOP. */
function mycrms_bot_send(int $chat_id, string $body, string $sender = 'agent', string $meta = '', bool $bye = false): array {
    global $wpdb;
    $fail = static fn(string $m): array => ['ok'=>false,'message'=>$m];
    $chat = mycrms_bot_chat_row($chat_id); $agent = $sender !== 'bot';
    if (!$chat) { return $fail('Chat not found.'); }
    if ($agent && (!mycrms_bot_chat_access($chat) || mycrms_level() === 5 || mycrms_is_caller())) { return $fail('You cannot reply in this chat.'); }
    $body = mb_substr(sanitize_textarea_field($body), 0, 4000);
    if ($body === '') { return $fail('Write a message first.'); }
    $lead = mycrms_find_duplicate((string) $chat->phone) ?: ((int) $chat->lead_id ? mycrms_get_lead((int) $chat->lead_id) : null);
    if (!$bye && mycrms_bot_opted_out($chat, $lead)) { return $fail('This customer has opted out. Nothing was sent.'); }
    if (mycrms_bot_window_left($chat) <= 0) { return $fail('The 24 hour reply window is closed. Nothing was sent.'); }
    if (!mycrms_whatsapp_connected()) { return $fail('WhatsApp Business API is not connected.'); }
    if (!mycrms_wa_reply_reserve(1, !$agent)) { return $fail('Monthly free reply limit reached. Nothing was sent.'); }
    $result = mycrms_whatsapp_api_request('POST', mycrms_settings()['whatsapp_phone_number_id'] . '/messages',
        ['messaging_product'=>'whatsapp','to'=>mycrms_whatsapp_number((string) $chat->phone),'type'=>'text','text'=>['body'=>$body]]);
    if (!$result['ok'] && isset($result['code'])) { mycrms_wa_reply_reserve(-1); } // Meta rejected it; after a timeout keep it counted
    $wpdb->insert(mycrms_table('bot_messages'), ['chat_id'=>$chat_id,'direction'=>'out','sender'=>$agent ? 'agent' : 'bot','user_id'=>$agent ? get_current_user_id() : 0,'body'=>$body,
        'wa_id'=>($result['data']['messages'][0]['id'] ?? '') ?: null,'status'=>$result['ok'] ? 'sent' : 'failed','meta'=>$result['ok'] ? $meta : (string) $result['message'],'created_at'=>mycrms_now()]);
    if (!$result['ok']) { return $fail('WhatsApp reply failed: ' . $result['message']); }
    $data = ['last_text'=>mb_substr($body, 0, 250),'last_at'=>mycrms_now()];
    if ($agent) {
        $data['unread'] = 0;
        if ($chat->status === 'bot') { $data['status'] = 'human'; } // a person took over: the bot must not talk across them
        if ($lead) {
            mycrms_log_activity((int) $lead->id, 'whatsapp', 'WhatsApp API reply sent', $body);
            mycrms_audit('whatsapp_api_reply', 'lead', (int) $lead->id);
        }
    }
    $wpdb->update(mycrms_table('bot_chats'), $data, ['id'=>$chat_id]);
    return ['ok'=>true,'message'=>'Sent.'];
}

/* ---------------- Acting on a decision ---------------- */
/** The active person who handles this chat, else the Owner. */
function mycrms_bot_owner($lead): int {
    $uid = $lead ? (int) $lead->assigned_to : 0;
    return mycrms_intake_can_take($uid) ? $uid : mycrms_intake_owner();
}
function mycrms_bot_alert(object $chat, $lead, string $title, string $text): void {
    mycrms_notify_user(mycrms_bot_owner($lead), $title, ($lead ? $lead->name : ($chat->name ?: 'Customer')) . ' (' . $chat->phone . '): ' . mb_substr($text, 0, 300), $lead ? (int) $lead->id : 0);
}
/** Books the visit or call the way the CRM does. False = it was not saved, so the customer must not be told it was. */
function mycrms_bot_book(string $what, string $slot, $lead, string $about): bool {
    global $wpdb;
    if (!$lead) { return false; }
    $due = $slot . ':00'; $id = (int) $lead->id;
    if ($what === 'visit' && !mycrms_is_closed_stage((string) $lead->stage) && !in_array($lead->stage, ['site_visit_done','negotiation'], true)) {
        if ($lead->stage === 'site_visit_scheduled' && substr((string) $lead->site_visit_at, 0, 16) === $slot) { return true; }
        if (mycrms_apply_stage($lead, 'site_visit_scheduled', '', null, $due) === '') {
            mycrms_log_activity($id, 'visit', 'Site visit booked by the WhatsApp assistant', mycrms_join([mycrms_dt($due), $about]));
            return true;
        }
    }
    // Closed or later-stage leads keep their stage: a person decides, so they get a dated task.
    $title = $what === 'visit' ? 'Confirm WhatsApp visit request' : 'Call back (asked on WhatsApp)';
    mycrms_create_followup($id, mycrms_bot_owner($lead), $due, $title);
    if (!$wpdb->get_var($wpdb->prepare('SELECT id FROM ' . mycrms_table('followups') . " WHERE lead_id=%d AND due_at=%s AND title=%s AND status='pending'", $id, $due, $title))) { return false; }
    mycrms_log_activity($id, 'note', $title, mycrms_join([mycrms_dt($due), $about]));
    return true;
}
/** Fills the lead's empty requirement fields. What a person typed is never replaced, unless this chat created the lead. */
function mycrms_bot_fill_lead($lead, array $w, string $lang, bool $own): void {
    global $wpdb;
    $set = [];
    foreach (['bhk'=>str_contains($w['bhk'] ?? '', '|') ? '' : ($w['bhk'] ?? ''),'budget_max'=>(int) ($w['max'] ?? 0),'budget_min'=>(int) ($w['min'] ?? 0),'preferred_location'=>$w['loc'] ?? '',
        'property_type'=>$w['type'] ?? '','product_interest'=>mb_substr($w['project'] ?? '', 0, 190),'preferred_language'=>$lang === 'en' ? '' : $lang] as $col => $v) {
        $have = $lead->$col ?? '';
        $same = is_int($v) ? (int) (float) $have === $v : (string) $have === $v;
        if ($v && !$same && ($own || (is_int($v) ? (float) $have <= 0 : (string) $have === ''))) { $set[$col] = $v; }
    }
    if ($own && !empty($w['mode']) && ($lead->requirement_type ?? '') !== $w['mode']) { $set['requirement_type'] = $w['mode']; }
    if ($set) { $wpdb->update(mycrms_table('leads'), $set + ['updated_at'=>mycrms_now()], ['id'=>(int) $lead->id]); }
}
function mycrms_bot_open(array $cfg): bool {
    $now = current_time('H:i'); $a = (string) $cfg['hours_from']; $b = (string) $cfg['hours_to'];
    return $a === $b || ($a < $b ? $now >= $a && $now < $b : $now >= $a || $now < $b);
}
/** The active CRM user whose Owner-confirmed phone is this number, or 0. */
function mycrms_bot_team_user(string $phone): int {
    global $wpdb;
    $key = mycrms_phone_key($phone);
    if (strlen($key) < 7) { return 0; }
    foreach ((array) $wpdb->get_results("SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key='mycrm_phone' AND meta_value<>'' ORDER BY user_id") as $row) {
        $uid = (int) $row->user_id;
        if (mycrms_phone_key((string) $row->meta_value) === $key && mycrms_user_level($uid) > 0 && mycrms_phone_confirmed($uid, (string) $row->meta_value) && get_user_meta($uid, 'mycrm_active', true) !== '0') { return $uid; }
    }
    return 0;
}
function mycrms_bot_silent(string $why, array $state = []): array {
    return ['reply'=>'','lang'=>(string) ($state['lang'] ?? 'en'),'intent'=>'','escalate'=>false,'state'=>$state,'records'=>[],'silent_reason'=>$why];
}

/**
 * Handles one customer message. $simulate: reads live data, writes and sends nothing, carries state in $sim_state.
 * In a live call $sim_state may hold only ['name'=>WhatsApp profile name].
 */
function mycrms_bot_handle(string $phone, string $text, string $wa_id = '', bool $simulate = false, array $sim_state = []): array {
    global $wpdb;
    $text = mb_substr(trim(sanitize_textarea_field($text)), 0, 2000);
    if ($simulate) { // working hours, the on/off switch and the hourly limit are left out, so it can always be tested
        if (!empty($sim_state['stop'])) { return mycrms_bot_silent('opted_out', $sim_state); }
        $r = mycrms_bot_think($text, $sim_state, (string) ($sim_state['name'] ?? ''));
        if ($r['intent'] === 'stop') { $r['state']['stop'] = 1; $r['silent_reason'] = $r['reply'] === '' ? 'opted_out' : ''; }
        unset($r['do']);
        return $r;
    }
    $key = mycrms_phone_key($phone);
    if (strlen($key) < 7) { return mycrms_bot_silent('bad_number'); }
    if ($uid = mycrms_bot_team_user($phone)) { // a colleague, not a customer: no chat, no lead, no reply
        $seen = 'mycrms_bot_team_' . md5($wa_id);
        if ($wa_id !== '' && get_transient($seen)) { return mycrms_bot_silent('duplicate'); }
        if ($wa_id !== '') { set_transient($seen, 1, DAY_IN_SECONDS); }
        do_action('mycrms_bot_team_inbound', $uid, $phone, $text, $wa_id);
        return mycrms_bot_silent('team_member');
    }
    $lock = 'mycrm_bot_' . $key; // two quick messages are answered one after the other
    $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 15)', $lock));
    try { return mycrms_bot_live($phone, $text, $wa_id, mb_substr(sanitize_text_field((string) ($sim_state['name'] ?? '')), 0, 190)); }
    finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); }
}
function mycrms_bot_live(string $phone, string $text, string $wa_id, string $name): array {
    global $wpdb;
    $cfg = mycrms_bot_config(); $chats = mycrms_table('bot_chats'); $messages = mycrms_table('bot_messages');
    $key = mycrms_phone_key($phone); $phone = mb_substr('+' . ltrim($phone, '+'), 0, 32);
    $chat = $wpdb->get_row($wpdb->prepare("SELECT * FROM $chats WHERE phone_key=%s ORDER BY id DESC LIMIT 1", $key));
    if (!$cfg['enabled'] && !$chat) { return mycrms_bot_silent('bot_off'); } // off: open chats keep their history, nothing new starts
    if (!$chat) {
        $chat = $wpdb->insert($chats, ['phone_key'=>$key,'phone'=>$phone,'name'=>$name,'state'=>'{}','created_at'=>mycrms_now()]) ? mycrms_bot_chat_row((int) $wpdb->insert_id) : null;
        if (!$chat) { return mycrms_bot_silent('error'); }
    }
    $id = (int) $chat->id;
    $added = $wpdb->query($wa_id !== '' // the unique wa_id drops Meta's repeat deliveries
        ? $wpdb->prepare("INSERT IGNORE INTO $messages (chat_id,direction,sender,body,wa_id,status,created_at) VALUES (%d,'in','customer',%s,%s,'received',%s)", $id, $text, $wa_id, mycrms_now())
        : $wpdb->prepare("INSERT INTO $messages (chat_id,direction,sender,body,status,created_at) VALUES (%d,'in','customer',%s,'received',%s)", $id, $text, mycrms_now()));
    if ($added !== 1) { return mycrms_bot_silent($added === false ? 'error' : 'duplicate'); }

    $state = (array) json_decode((string) $chat->state, true);
    $lead = mycrms_find_duplicate($phone);
    $stop = mycrms_bot_is_stop($text);
    if ($stop) {
        // The webhook has just marked the lead; an older opt-out means this customer was already told.
        $first = empty($state['stop']) && (!$lead || !mycrms_is_opted_out($lead) || strtotime((string) ($lead->whatsapp_consent_at ?? '')) >= current_time('timestamp') - 2 * MINUTE_IN_SECONDS);
        $state['stop'] = 1;
        if ($lead && !mycrms_is_opted_out($lead)) { // Hindi wording the webhook rule does not know
            $wpdb->update(mycrms_table('leads'), ['whatsapp_opt_in'=>0,'whatsapp_consent_status'=>'opted_out','whatsapp_consent_source'=>'whatsapp_stop','whatsapp_consent_at'=>mycrms_now(),'updated_at'=>mycrms_now()], ['id'=>$lead->id]);
            mycrms_log_activity((int) $lead->id, 'whatsapp', 'WhatsApp opt-out received', $text);
        }
    } elseif ($lead && mycrms_can_whatsapp($lead)) { unset($state['stop']); }
    if (!$lead && !$stop && $cfg['enabled']) {
        // A binned lead's opt-out still counts. Otherwise consent stays unknown: writing to us is not a yes to marketing.
        $old = json_decode((string) $wpdb->get_var($wpdb->prepare('SELECT data FROM ' . mycrms_table('bin') . ' WHERE phone_key=%s OR whatsapp_key=%s ORDER BY id DESC LIMIT 1', $key, $key)), true);
        $out = !empty($state['stop']) || ($old['lead']['whatsapp_consent_status'] ?? '') === 'opted_out';
        $made = mycrms_intake_process('automation', ['name'=>$name ?: 'WhatsApp enquiry','phone'=>$phone,'message'=>$text] + ($out ? ['whatsapp_opt_in'=>'0'] : []),
            false, ['source_stamp'=>'whatsapp','via'=>'WhatsApp']);
        $lead = !empty($made[2]) ? mycrms_get_lead((int) $made[2]) : null;
        if ($lead) {
            $state['own'] = $made[0] === 'created' ? 1 : 0;
            mycrms_log_activity((int) $lead->id, 'whatsapp', 'WhatsApp message received', mb_substr($text, 0, 1000));
        }
        if ($out) { $state['stop'] = 1; }
    }
    $save = ['last_text'=>mb_substr($text, 0, 250),'last_at'=>mycrms_now(),'last_inbound_at'=>mycrms_now(),'unread'=>(int) $chat->unread + 1,'lead_id'=>$lead ? (int) $lead->id : 0,
        'assigned_to'=>$lead ? (int) $lead->assigned_to : (int) $chat->assigned_to,'state'=>wp_json_encode($state, JSON_UNESCAPED_UNICODE)] + ($name !== '' ? ['name'=>$name] : []);
    $wpdb->update($chats, $save, ['id'=>$id]);
    $chat = (object) ($save + (array) $chat);

    if ($stop && $first && $cfg['enabled'] && $chat->status === 'bot') {
        $lang = mycrms_bot_lang($text, (string) $chat->lang); $bye = mycrms_bot_custom('stop', $lang);
        if ($bye !== '') { mycrms_bot_send($id, mycrms_bot_fill($bye), 'bot', '', true); }
    }
    if ($stop || mycrms_bot_opted_out($chat, $lead)) { return mycrms_bot_silent('opted_out', $state); }
    if (!$cfg['enabled']) { return mycrms_bot_silent('bot_off', $state); }
    if ($chat->status !== 'bot') { return mycrms_bot_silent((string) $chat->status, $state); }
    if ((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $messages WHERE chat_id=%d AND sender='bot' AND created_at>=%s", $id, date('Y-m-d H:i:s', current_time('timestamp') - HOUR_IN_SECONDS))) >= max(1, (int) $cfg['max_per_hour'])) {
        if (!get_transient('mycrms_bot_max_' . $id)) {
            set_transient('mycrms_bot_max_' . $id, 1, HOUR_IN_SECONDS);
            mycrms_bot_alert($chat, $lead, 'WhatsApp assistant reached its hourly limit', $text);
        }
        return mycrms_bot_silent('hourly_limit', $state);
    }

    // After two quiet days an old question or list no longer means anything.
    if ((int) ($state['at'] ?? 0) < current_time('timestamp') - 2 * DAY_IN_SECONDS) { $state = array_diff_key($state, array_flip(['ask','shown','focus','asked','day','miss','retry','greeted'])); }
    $state['at'] = current_time('timestamp');
    $r = mycrms_bot_think($text, $state, $name ?: (string) $chat->name);
    if (!mycrms_bot_open($cfg)) {
        // Closed: one away message a day. A hand-over is still passed on; a booking is not made.
        $today = current_time('Y-m-d'); $sent = ($state['away'] ?? '') === $today;
        $state['away'] = $today; $state['lang'] = $r['lang'];
        $r = ['reply'=>$sent ? '' : mycrms_bot_own('away_message', 'away', $r['lang']),'intent'=>'away','state'=>$state,'records'=>[],'do'=>[],'silent_reason'=>$sent ? 'away' : ''] + $r;
    }
    foreach ($r['do'] as [$what, $value]) {
        if ($what === 'faq') { $wpdb->query($wpdb->prepare('UPDATE ' . mycrms_table('bot_faq') . ' SET hits=hits+1 WHERE id=%d', $value)); }
        elseif ($what === 'unanswered') { $wpdb->insert(mycrms_table('bot_unanswered'), ['chat_id'=>$id,'question'=>mb_substr($value, 0, 500),'lang'=>$r['lang'],'created_at'=>mycrms_now()]); }
        elseif ($what === 'notify') { mycrms_bot_alert($chat, $lead, $value, $text); }
        else { // visit | callback
            $about = (string) ($r['state']['want']['project'] ?? '');
            if ($focus = (int) $r['state']['focus']) { $about = (string) $wpdb->get_var($wpdb->prepare('SELECT title FROM ' . mycrms_table('properties') . ' WHERE id=%d', $focus)); }
            if (mycrms_bot_book($what, $value, $lead, $about)) {
                mycrms_bot_alert($chat, $lead, $what === 'visit' ? 'Site visit asked on WhatsApp' : 'Call back asked on WhatsApp', mycrms_join([mycrms_dt($value . ':00'), $about]));
            } else { $r = ['reply'=>mycrms_bot_t('human', $r['lang']),'intent'=>'escalate_unsaved','escalate'=>true] + $r; }
        }
    }
    if ($lead) { mycrms_bot_fill_lead($lead, (array) ($r['state']['want'] ?? []), $r['lang'], !empty($state['own'])); }
    $wpdb->update($chats, ['lang'=>$r['lang'],'state'=>wp_json_encode($r['state'], JSON_UNESCAPED_UNICODE)] + ($r['escalate'] ? ['status'=>'human'] : []), ['id'=>$id]);
    if ($r['escalate']) {
        mycrms_bot_alert($chat, $lead, 'WhatsApp chat needs you', $text);
        if ($lead) { mycrms_log_activity((int) $lead->id, 'note', 'WhatsApp assistant handed the chat to the team', mb_substr($text, 0, 500)); }
    }
    if ($r['reply'] !== '') {
        $sent = mycrms_bot_send($id, $r['reply'], 'bot', mycrms_bot_meta($r, $text));
        if (!$sent['ok']) {
            $r['reply'] = ''; $r['silent_reason'] = $sent['message'];
            if (!get_transient('mycrms_bot_fail')) { // one alert an hour, so a bad token does not flood the bell
                set_transient('mycrms_bot_fail', 1, HOUR_IN_SECONDS);
                mycrms_notify_user(mycrms_intake_owner(), 'WhatsApp assistant could not reply', $sent['message'], $lead ? (int) $lead->id : 0);
            }
        }
    }
    unset($r['do']);
    return $r;
}

/** Called once per change block by the WhatsApp webhook, after its own STOP and timeline handling. Never throws. */
function mycrms_bot_webhook(array $value): void {
    global $wpdb;
    if (get_option('mycrm_bot_db') !== '1') { return; }
    $to = (string) ($value['metadata']['phone_number_id'] ?? ''); $mine = (string) mycrms_settings()['whatsapp_phone_number_id'];
    if ($to !== '' && $mine !== '' && $to !== $mine) { return; } // another number of the same Meta account
    foreach ((array) ($value['messages'] ?? []) as $m) {
        try {
            $type = sanitize_key((string) ($m['type'] ?? 'text')) ?: 'text'; $from = preg_replace('/\D+/', '', (string) ($m['from'] ?? ''));
            if ($from === '' || in_array($type, ['reaction','system','ephemeral','unsupported'], true)) { continue; }
            $text = trim((string) ($m['text']['body'] ?? $m['button']['text'] ?? $m['interactive']['button_reply']['title'] ?? $m['interactive']['list_reply']['title'] ?? $m[$type]['caption'] ?? ''));
            $name = '';
            foreach ((array) ($value['contacts'] ?? []) as $c) { if ((string) ($c['wa_id'] ?? '') === $from) { $name = (string) ($c['profile']['name'] ?? ''); } }
            mycrms_bot_handle($from, $text !== '' ? $text : '[' . $type . ']', sanitize_text_field((string) ($m['id'] ?? '')), false, ['name'=>$name]);
        } catch (Throwable $e) { error_log('WhatsApp assistant failed: ' . $e->getMessage()); }
    }
    foreach ((array) ($value['statuses'] ?? []) as $s) {
        $status = sanitize_key((string) ($s['status'] ?? '')); $wa_id = sanitize_text_field((string) ($s['id'] ?? ''));
        if ($wa_id !== '' && in_array($status, ['sent','delivered','read','failed'], true)) { // late updates never move a message backwards
            $wpdb->query($wpdb->prepare('UPDATE ' . mycrms_table('bot_messages') . " SET status=%s WHERE wa_id=%s AND direction='out' AND status<>'read' AND NOT (status='delivered' AND %s='sent')", $status, $wa_id, $status));
        }
    }
}
