<?php
/**
 * The Guide: search box, setup checklist, topic list, WhatsApp Setup, sending WhatsApp, call recording and the how-to steps.
 * The other sections are in mycrms_page_guide(), mycrms_guide_chatbot() and mycrms_guide_alerts().
 * Every CRM claim here describes current code (inc/wa.php, the call log form, the device API, apk/).
 * Meta, Google and legal facts were checked in December 2026; they change, so recheck before editing.
 */
if (!defined('ABSPATH')) { exit; }

/** Topic list: section id => label. assets/js/polish.js puts the links in page order. */
function mycrms_guide_toc(): array {
    return ['setup'=>'Set up in order','day'=>'Your day in 5 steps','start'=>'Log in and find your way',
        'wa-setup'=>'WhatsApp Setup (Owner)','chatbot'=>'WhatsApp Chatbot','alerts'=>'WhatsApp Alerts','whatsapp'=>'Send WhatsApp messages',
        'phone'=>'Put the CRM on your phone','call-app'=>'Mobile App: start here','leads'=>'Leads','lead-page'=>'Lead page and stages','pipeline'=>'Pipeline',
        'inventory'=>'Properties and projects','my-account'=>'Profile and notifications','followups'=>'Follow-Ups and visits','calls'=>'Call Reports','recording'=>'Call recording','reports'=>'Charts and reports','team'=>'Team','roles'=>'Roles and access',
        'access'=>'Features & Access (Owner)','grow'=>'Lead sources, campaigns and funnels','automations'=>'Automations','settings'=>'Settings (Owner)','landing'=>'Website and public pages',
        'security'=>'Security and privacy','help'=>'Troubleshooting','api'=>'Phone app API (developers)']
        + array_map(static fn(array $h): string => $h[0], mycrms_guide_howto_data());
}

/** The search box and its files. It searches this page only, in the browser; without JavaScript it stays hidden. */
function mycrms_guide_search(): void {
    $asset = static fn(string $f): string => esc_url(MYCRMS_URL . $f . '?ver=' . MYCRMS_VERSION . '.' . (int) @filemtime(MYCRMS_PATH . $f));
    echo '<link rel="stylesheet" href="' . $asset('assets/css/guide.css') . '"><script defer src="' . $asset('assets/js/guide.js') . '"></script>'
        . '<div class="gds" id="guide-search" role="search" aria-label="Guide" hidden><div class="gds-box">' . mycrms_icon('search')
        . '<input type="search" id="gds-input" placeholder="Search the Guide" aria-label="Search the Guide" autocomplete="off" autocapitalize="off" spellcheck="false" enterkeyhint="search" maxlength="80"'
        . ' role="combobox" aria-expanded="false" aria-autocomplete="list" aria-controls="gds-list"><button type="button" class="gds-clear" id="gds-clear" aria-label="Clear search" hidden>×</button></div>'
        . '<div class="gds-list" id="gds-list" role="listbox" aria-label="Guide results" hidden></div><p class="gds-status" id="gds-status" role="status"></p></div>';
}

/** Checklist at the top. Ticks are kept in this browser only (assets/js/guide.js). */
function mycrms_guide_setup_list(): void {
    $lists = [
        'owner'=>['Owner: set up the CRM', [
            ['Name and logo', 'Open <b>Settings &gt; General</b>. Press <b>Save Settings</b>.', 'settings'],
            ['Add your team', 'Open <b>Team</b>. Press <b>+ Add Member</b>.', 'team'],
            ['Choose what each role sees', 'Open <b>Features &amp; Access</b>. Pick a preset.', 'access'],
            ['Connect WhatsApp', 'Do the 4 steps. This starts the chatbot and team alerts.', 'wa-setup'],
            ['Bring in leads', 'Connect your website, ads or a form. Or import a CSV.', 'grow'],
            ['Turn on automations', 'Start from a template. Test it. Publish it.', 'automations'],
            ['Put the app on Android phones', 'Check <b>Mobile App</b> shows <b>Download APK</b>. Then the team can install it.', 'app-update'],
        ]],
        'team'=>['Everyone: set up yourself', [
            ['Log in', 'Open <b>Profile</b>. Check your phone number.', 'start'],
            ['Put the CRM on your phone', 'Add it to the Home Screen.', 'phone'],
            ['Android: get the phone app', 'Install it, connect it, allow permissions.', 'call-app'],
            ['Get WhatsApp alerts', 'Send <b>Hi</b> to the business number every morning.', 'alerts'],
        ]],
    ];
    if (mycrms_level() !== 1) { $lists = array_reverse($lists); }
    echo '<section class="card" id="setup"><h2>Set up in order</h2><p>Start at 1. Tick each step when it is done. Ticks are saved in this browser only.</p>';
    foreach ($lists as $key => [$title, $steps]) {
        echo '<h3>' . esc_html($title) . '</h3><ol class="gds-steps">';
        foreach ($steps as [$name, $text, $to]) {
            echo '<li><label class="gds-tick"><input type="checkbox" data-guide-tick="' . esc_attr($key . '-' . $to) . '"> <strong>' . esc_html($name) . '</strong></label><span>' . wp_kses($text, ['b'=>[]])
                . ' <a href="#' . esc_attr($to) . '" aria-label="' . esc_attr('Show steps: ' . $name) . '">Show steps</a></span></li>';
        }
        echo '</ol>';
    }
    echo '</section>';
}

/** Button names must match inc/wa-wizard.php. */
function mycrms_guide_wa_setup(): void {
    $list = static function (string $title, array $items, string $id = ''): void {
        echo '<h3' . ($id !== '' ? ' id="' . esc_attr($id) . '"' : '') . '>' . esc_html($title) . '</h3><ol>';
        foreach ($items as $i) { echo '<li>' . wp_kses($i, ['b'=>[],'code'=>[]]) . '</li>'; }
        echo '</ol>';
    };
    echo '<section class="card" id="wa-setup"><h2>WhatsApp Setup (Owner)</h2><p>Connect one business number. The chatbot answers customers and the team gets free alerts on it. You need a public <strong>https://</strong> CRM address and a Meta (Facebook) account.</p><p>'
        . mycrms_wizard_link('Open WhatsApp Setup') . '</p>';
    $list('Get a number', ['Use a spare number, or buy a new SIM. It must receive an OTP by SMS or call.', 'It must not be in use on WhatsApp now.', 'You add it in Meta (next steps). The CRM cannot create a number.'], 'get-number');
    echo '<div class="guide-note" id="number-on-whatsapp"><strong>Is the number already on WhatsApp?</strong> Back up its chats. Then delete that WhatsApp account in the phone app. You lose its chats and groups there. To keep them, use another number.</div>';
    $list('In Meta: add your number and copy 4 things', ['Open <b>developers.facebook.com/apps</b>. Create a <b>WhatsApp</b> app.', 'Open <b>API Setup</b>. Add your number and enter the OTP. Copy the <b>Phone Number ID</b> and the <b>WhatsApp Business Account ID</b>.',
        'Open <b>Business settings &gt; System users</b>. Assign your app and WhatsApp account. Make a token with <code>whatsapp_business_messaging</code> and <code>whatsapp_business_management</code>. Copy it.', 'Open <b>App settings &gt; Basic</b>. Copy the <b>App secret</b>.'], 'add-number');
    $list('In the CRM: do the 4 steps', ['Open <b>Settings &gt; WhatsApp</b>. Press <b>Open WhatsApp Setup</b>.', '<b>1 Number:</b> paste the number, both IDs, the token and the secret. Press <b>Save and test</b>.',
        '<b>2 Meta:</b> copy the <b>Callback URL</b> and the <b>Verify token</b>. In your Meta app open <b>WhatsApp &gt; Configuration</b>, paste both and press <b>Verify and save</b>. Beside <b>messages</b> press <b>Subscribe</b>.',
        'Send <b>Hi</b> to your number from any phone. <b>Message received</b> changes to Yes.', '<b>3 Bot:</b> tick <b>Bot replies to customers</b>. Type a bot name. Press <b>Save</b>.', '<b>4 Team:</b> add each person’s WhatsApp number. Tick <b>Alerts</b>. If you see <b>Confirm: this number is theirs</b>, check the number and tick it. Press <b>Save</b>.',
        '<b>Ready:</b> press <b>Fix</b> beside anything still open.']);
    $list('Make your chat link', ['In WhatsApp Setup open <b>Ready</b>. Under <b>Your chat link</b> press <b>Copy</b>.', 'Put it on your website, ads, Instagram or visiting card. A tap opens a chat with you.',
        'Or write it yourself: <code>https://wa.me/</code>, then country code and number, no plus or spaces. Example: <code>https://wa.me/919876543210?text=Hi</code>'], 'chat-link');
    echo '<p class="muted">The chatbot and alerts are free. Paid template messages stay OFF unless you turn them on in Settings.</p></section>';
}

/** One option card. $steps and $facts may use <b>, <code> and <a href> only. */
function mycrms_guide_option(string $title, string $cost, array $steps, array $facts): void {
    $tags = ['b'=>[], 'code'=>[], 'a'=>['href'=>[]]];
    echo '<div class="guide-option"><h3>' . esc_html($title) . '</h3><p><span class="badge">' . esc_html($cost) . '</span></p><h4>Set up</h4><ol>';
    foreach ($steps as $step) { echo '<li>' . wp_kses($step, $tags) . '</li>'; }
    echo '</ol>';
    foreach ($facts as $label => $text) { echo '<h4>' . esc_html($label) . '</h4><p>' . wp_kses($text, $tags) . '</p>'; }
    echo '</div>';
}

function mycrms_guide_whatsapp(): void {
    // Inline so the styles arrive with the page, even while the service worker holds an older stylesheet.
    echo '<style>.guide-options{display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:12px;margin:12px 0}'
        . '.guide-option{border:1px solid var(--line);border-radius:12px;padding:14px;min-width:0}'
        . '.guide-option h3{margin:0 0 6px}.guide-option h4{margin:12px 0 4px}.guide-option p{margin:0}</style>';

    echo '<section class="card" id="whatsapp"><h2>Send WhatsApp messages</h2><p>Message a customer only after they agree. Set <strong>WhatsApp Consent</strong> to Opted in on the lead. Pick one of these three ways.</p>'
        . '<div class="guide-options">';
    mycrms_guide_option('1. Phone app', 'Free', [
        'Install <b>WhatsApp Business</b> (or WhatsApp) on your phone and register your number.',
        'Open the CRM on the same phone.',
        'Open <b>WhatsApp Queue</b>. Under <b>Open WhatsApp links in</b>, keep <b>WhatsApp app</b>.',
        'Send each message as shown in <b>Using the WhatsApp Queue</b> below.',
    ], [
        'How it works in the CRM' => 'Automations, campaigns and due follow-ups put messages in the Queue with the text ready. You send each one.',
        'Limits' => 'Nothing sends by itself. The CRM cannot see if you pressed Send, and cannot see replies.',
    ]);
    mycrms_guide_option('2. WhatsApp Web on a computer', 'Free', [
        'Open <code>web.whatsapp.com</code> on the computer.',
        'On your phone, open WhatsApp, then <b>Linked devices</b>, then <b>Link a device</b>.',
        'Scan the code on the computer screen.',
        'In the CRM, open <b>WhatsApp Queue</b>. Under <b>Open WhatsApp links in</b>, choose <b>WhatsApp Web</b>. This is saved for this browser only.',
    ], [
        'How it works in the CRM' => 'Same Queue as the phone. Typing and checking many messages is faster on a computer.',
        'Limits' => 'You still send each message yourself. If you use the WhatsApp desktop app, keep the choice on <b>WhatsApp app</b>.',
    ]);
    mycrms_guide_option('3. Cloud API (Owner)', 'Free replies; templates are paid', [
        'Do <a href="#wa-setup">WhatsApp Setup</a>. The chatbot and team alerts then work, free.',
        'Only for paid automatic messages: add a payment method in Meta. Create a template with <b>exactly one</b> variable for the customer’s name.',
        'Then open <b>Settings &gt; WhatsApp &gt; Advanced</b>. Turn paid messages <b>ON</b> and type the template name.',
    ], [
        'How it works in the CRM' => 'With paid messages ON, automation WhatsApp steps send the approved template by themselves. Customer replies appear on the lead. A reply of STOP marks the lead Opted out. Campaigns and funnel messages still go to the Queue.',
        'Limits' => 'Meta charges for each delivered template. Other replies are possible only within 24 hours of the customer’s last message: the first 1,000 per number each month are free. Meta Business verification may be required.',
    ]);
    echo '</div>';

    echo '<h3>Free tools inside WhatsApp Business</h3><ul>'
        . '<li><strong>Quick replies:</strong> up to 50 saved answers. Type <code>/</code> in a chat.</li>'
        . '<li><strong>Greeting and away messages:</strong> automatic first reply and after-hours reply.</li>'
        . '<li><strong>Labels</strong> (called lists in some places): sort your chats.</li>'
        . '<li><strong>Broadcast lists:</strong> up to 256 people in one list. Only people who saved your number receive it. Some countries also have a monthly limit.</li></ul>'
        . '<p class="muted">These work inside WhatsApp only. The CRM does not read or control them.</p>'
        . '<h3>One number on both the app and the Cloud API</h3><p>Meta calls this <strong>coexistence</strong>. A Meta Solution Partner or Tech Provider must connect it for you. Broadcast lists are switched off and group chats are not synced. This CRM has no built-in sign-up for it and it has not been tested with this CRM.</p>'
        . '<div class="guide-note">Do not use unofficial WhatsApp apps, bots or bulk senders. They break WhatsApp’s terms and your number can be banned.</div>';

    echo '<h3>Using the WhatsApp Queue</h3><ol><li>Open <strong>WhatsApp Queue</strong>. It lists automation messages and due follow-ups.</li><li>Check the preview. Press <strong>Send on WhatsApp</strong>.</li><li>Press Send in WhatsApp.</li><li>Come back. Press <strong>I sent it — Done</strong>, or <strong>Skip</strong>.</li></ol>'
        . '<p class="muted">The CRM cannot see whether you pressed Send, so press Done yourself. Queue sending pauses from 8pm to 9am. In Free mode, if a customer says stop, set their consent to Opted out yourself.</p>';
    mycrms_guide_shot('whatsapp-queue.jpg','WhatsApp Queue: preview, Send, then Done.');
    mycrms_guide_shot('phone-queue.jpg','Phone: WhatsApp Queue.');
    echo '<h3>What is free and what is paid</h3><div class="table-wrap"><table class="table"><thead><tr><th>Free</th><th>Paid (billed by Meta)</th></tr></thead><tbody><tr>'
        . '<td>Customer messages to you. Messages you send yourself from the Queue or a button. With the Cloud API: up to 1,000 non-template replies per number each month, within 24 hours of the customer’s last message.</td>'
        . '<td>Template messages sent through the Cloud API. Replies after the free 1,000. Meta has a free window for customers who come from Click to WhatsApp ads.</td></tr></tbody></table></div>'
        . '<p class="muted">Meta sets these rules and prices and can change them. Check Meta before you turn on the Cloud API.</p>'
        . '<h3>Templates and previews</h3><ol><li>Owner: open <strong>Messages</strong> (under <strong>More</strong>).</li><li>Open a message and edit it. The shortcode buttons put in the name, property, visit date and more.</li><li>Watch the preview under the box. Press <strong>Save Settings</strong>.</li></ol>'
        . '<p class="muted">Previews also show on the lead page, in the Queue and in Automations. A preview is never a sent message.</p>';
    mycrms_guide_shot('template-preview.jpg','Settings: template boxes with live previews.');
    echo '</section>';
}

function mycrms_guide_call_recording(): void {
    echo '<section class="card" id="recording"><h2>Call recording</h2><p>The CRM does not record calls. Your phone or a phone service records, and the CRM stores or links the audio. Pick one of these three ways.</p>'
        . '<div class="guide-options">';
    mycrms_guide_option('1. Automatic: phone recorder + call app', 'Free. Android only', [
        'In your phone’s dialer, turn on automatic call recording. Make one test call and find the file in the Files app.',
        'Install the phone app and connect it. Follow <a href="#call-app">Mobile App</a>.',
        'Make a test call to a lead’s number, then press <b>Sync now</b>.',
    ], [
        'How sync works' => 'Automatic: about every 15 minutes, when you open the app, or when you press <b>Sync now</b>. The app sends new calls, then finds each call’s file by the number or time in its name, or by when it was saved. It keeps looking for 7 days.',
        'Other recordings' => 'In the app’s <b>Recordings</b> tab tap <b>Send to lead</b>, search the lead by name or number and confirm. It works for calls with any number, and for files made before pairing.',
        'Limits' => 'Automatic upload happens only when the number (the lead’s phone, WhatsApp or <b>Other number</b>) matches a lead you can access. The app sends <b>every</b> new call to the CRM, personal calls too, so use a work phone or SIM. Some phones have no recorder, or play a notice to both people. Battery savers can delay sync.',
    ]);
    mycrms_guide_option('2. Manual upload', 'Free. Any phone or computer', [
        'Record the call with your phone’s recorder, if it has one.',
        'Open the lead in the CRM.',
        'In <b>Log Call</b>, open <b>More: direction, recording</b>.',
        'Choose the file under <b>Recording Upload</b>.',
        'Press <b>Save Call Log</b>.',
    ], [
        'How it works in the CRM' => 'The audio is saved privately and linked to that call on the lead timeline.',
        'Limits' => 'You do it for each call. Use mp3, m4a, wav, ogg, amr or aac, up to ' . esc_html(size_format(mycrms_max_upload())) . ' on this server.',
    ]);
    mycrms_guide_option('3. Cloud telephony service', 'Paid: monthly and call charges', [
        'Choose an Indian cloud telephony provider. Ask for price, number rent, per-minute charges, GST and how long recordings are kept.',
        'Complete the provider’s business checks and get your calling number.',
        'Turn on recording and a “this call is recorded” message in the provider’s panel.',
        'After a call, copy the recording link into <b>Log Call &gt; OR Recording URL</b>. Press <b>Save Call Log</b>.',
    ], [
        'How it works in the CRM' => 'The CRM keeps the link only. It has no automatic connection to any provider.',
        'Limits' => 'The link stops working when the provider deletes the file, and may need the provider’s login.',
    ]);
    echo '</div>'
        . '<div class="guide-note"><strong>Consent (India, not legal advice).</strong> Recording a call you are part of is generally treated as allowed. Business use of customer data also falls under the Digital Personal Data Protection Act: notice and consent duties are due from 13 May 2027. So tell the customer at the start that the call is recorded, stop if they object, and ask a lawyer about your case.</div>'
        . '<p class="muted">More help with the call app, phone folders and missing recordings: see <a href="#call-app">Mobile App</a>.</p></section>';
}

/**
 * The how-to sections: id => [menu label, heading, [sub-heading => steps], note].
 * Plain English, short numbered steps. For the app-* ones apk/USER-GUIDE.md says the same: change both together.
 * Button names must match inc/mobile.php, the Settings page and apk/.../MainActivity.kt. <b>, <code> and <a href> only.
 */
function mycrms_guide_howto_data(): array {
    return [
        'find-recordings' => ['Find call recordings', 'Where are call recordings saved?', [
            'On the phone: find the folder' => [
                'Turn on automatic call recording in the phone’s dialer (Phone app &gt; Settings &gt; Call recording).',
                'Make a short test call.',
                'Open <b>Files</b> (or <b>My Files</b>) and tap <b>Audio</b> or <b>Recent</b>. Find the newest file.',
                'Long press it, open <b>Details</b>, and read the <b>Path</b>. The folder is everything before the file name.',
                'Easier: in the app open the <b>Settings</b> tab. Under <b>Recording folder</b> tap <b>Browse</b>, then <b>Find automatically</b>. Tap <b>Use</b> on the folder with your newest recording.',
                'Or type the folder in <b>Where your phone saves call recordings</b> and tap <b>Save</b>.',
            ],
            'Usual folders (start with /storage/emulated/0/)' => [
                'Samsung: <code>Recordings/Call</code>',
                'Xiaomi, Redmi, Poco: <code>MIUI/sound_recorder/call_rec</code>',
                'OnePlus, Oppo, Realme: <code>Music/Recordings/Call Recordings</code>',
                'Vivo, iQOO: <code>Record/Call</code>',
                'Google Phone or Pixel: <code>Recordings</code>. Some Google Phone recordings are private to that app and cannot be uploaded.',
            ],
            'In the CRM: play a recording' => [
                'Open the lead. The recording is on that call in the timeline.',
                'Or open <b>Call Reports</b> to see calls with recordings.',
                'The files are kept privately on your server, in <code>wp-content/uploads/mycrm-private/recordings</code>. Include that folder in your backups.',
            ],
        ], 'No recording in the folder means the phone did not record. The CRM does not record calls itself. Folders differ by phone.'],
        'app-install' => ['Get the phone app', 'Download and install the app (Android)', [
            'Download' => [
                'On your Android phone, open the CRM and log in.',
                'Open <b>Mobile App</b> (under <b>More</b>).',
                'Tap <b>Download APK</b>.',
            ],
            'Install' => [
                'Open the downloaded file <code>mycrm-call-app.apk</code>.',
                'If Android blocks it, tap <b>Settings</b>. Turn on <b>Allow from this source</b>. This is the “install unknown apps” switch.',
                'Go back. Tap <b>Install</b>.',
                'Tap <b>Open</b>.',
            ],
        ], 'No iPhone app. On iPhone, use the CRM in Safari. No Download button? Ask the Owner to publish the APK.'],
        'app-pair' => ['Connect the phone', 'Pair the phone with the CRM', [
            'Get a code (install the app first)' => [
                'In the CRM, open <b>Mobile App</b>.',
                'Under <b>2. Scan the QR code</b>, press <b>Generate pairing code</b>. It works once, for 15 minutes.',
            ],
            'Way 1: QR code (CRM open on a computer)' => [
                'Open the camera on the phone.',
                'Scan the QR code on the computer screen.',
                'Tap the link. The app opens.',
                'Check the address is your CRM. Tap <b>Connect</b>.',
            ],
            'Way 2: type the code' => [
                'On the computer, open <b>QR not working? Type it in the app</b>.',
                'Open the app on the phone.',
                'Type the <b>CRM address</b> and the <b>Pairing code</b>.',
                'Tap <b>Connect</b>.',
            ],
            'Way 3: CRM open on the same phone' => [
                'Tap <b>Open app and connect</b>.',
                'Tap <b>Connect</b>.',
            ],
        ], 'Done when the phone says Connected. The CRM page shows <b>Phone connected ✓</b>.'],
        'app-permissions' => ['Allow permissions', 'Allow permissions, and why', [
            'The app asks one at a time' => [
                '<b>Call log</b>: tap <b>Allow</b>. Why: calls show on the lead’s timeline.',
                '<b>Audio files</b>: tap <b>Allow</b>. Why: recordings are audio files.',
                '<b>All files access</b>: tap <b>Allow</b>, switch the app on, come back. Why: the app must open your recording folder.',
                '<b>Notifications</b> (Android 13 and newer): tap <b>Allow</b>. Why: the phone alerts you about new leads and follow-ups.',
                '<b>Background sync</b>: tap <b>Allow</b>. Why: the phone must not put the app to sleep.',
                'Tap <b>Go to Home</b>.',
                'Make a test call to a lead. Tap <b>Sync now</b>.',
            ],
            'Skipped one with “Not now”?' => [
                'Open the <b>Home</b> tab.',
                'Under <b>Needs your attention</b>, tap <b>Fix</b>.',
            ],
        ], 'Switch greyed out? Open phone Settings, Apps, the app, the ⋮ menu, then <b>Allow restricted settings</b>. The app sends every new call to the CRM, personal calls too, unless the Owner limits it. A work phone or SIM is best.'],
        'app-recordings' => ['Recordings in the phone app', 'Recordings: sync, play and Send to lead', [
            'Automatic sync' => [
                'Call a lead with call recording on in the dialer.',
                'Wait about 15 minutes, open the app, or tap <b>Sync now</b>.',
                'The recording is on the lead’s timeline, in <b>Call Reports</b> and on the Dashboard.',
                'Only a number that is a lead you can open goes by itself. A lead’s <b>Other number</b> counts too.',
            ],
            'Play on the phone' => [
                'Open the <b>Recordings</b> tab. Each file shows <b>Uploaded</b>, <b>Waiting to upload</b> or <b>Not sent</b> with the reason.',
                'Tap <b>Play</b> or <b>Pause</b>. Drag the bar to move.',
                'If the phone cannot play a format, tap <b>Open with another app</b>.',
            ],
            'Send to lead (any recording not uploaded)' => [
                'Tap <b>Send to lead</b> on the file.',
                'Type the lead’s name or number. Tap the lead.',
                'Read the question <b>Send to lead?</b>. It names the file and the lead. Tap <b>Send</b>.',
                'The file then shows <b>Uploaded to</b> and the lead’s name. It cannot be sent twice.',
            ],
            'Test screen' => [
                'Tap <b>Test phone</b> on the Home tab, or <b>Test this phone</b> in <b>Settings</b>.',
                'On each check with a cross, tap <b>Fix</b> or <b>Sync now</b>. The test adds nothing to the CRM.',
            ],
        ], 'The number you called and the recording do not have to match for <b>Send to lead</b>. Check you picked the right person before you tap <b>Send</b>.'],
        'app-crm' => ['Open the CRM in the app', 'Use the CRM inside the phone app', [
            'Open it' => [
                'On the <b>Home</b> tab tap the <b>Open</b> button with your CRM’s name on it.',
                'Sign in with your CRM username and password. You stay signed in if you turn on <b>Remember me</b>.',
                'The phone’s Back button closes an open menu or pop-up, then goes back one page, then returns to the app. The arrow at the top returns at once.',
            ],
            'Good to know' => [
                'Call, WhatsApp and links to other sites open in their own apps.',
                'Downloads go to the phone’s <b>Downloads</b> folder.',
                '<b>Print</b> works in the app too.',
                '<b>Disconnect</b> in the app also signs the CRM out.',
            ],
        ], 'Changed your CRM password? Your phones are disconnected for safety. Pair them again.'],
        'app-alerts' => ['Phone alerts', 'Alerts for new leads and follow-ups', [
            'Turn them on' => [
                'Tap <b>Allow</b> when the app asks for <b>Notifications</b>.',
                'Skipped it? Tap the bell at the top of the app, then <b>Turn on</b>.',
            ],
            'Change the sound' => [
                'In the app, open <b>Settings</b>. Under <b>Notifications</b>, tap <b>Notification sound</b>.',
                'On the phone page that opens, pick the sound and vibration.',
                'Come back and tap <b>Send test notification</b> to hear it.',
            ],
            'Read them' => [
                'The phone alerts you about new leads, follow-ups due today and overdue follow-ups. Tap an alert to open it in the CRM.',
                'Tap the bell for the full list. Tap <b>Mark all read</b> when done.',
            ],
        ], 'The app checks about every 15 minutes and when you open it, so an alert can be late. The lock screen never shows the lead’s name.'],
        'wa-language' => ['Hindi, Hinglish and links', 'Message language, image and video links', [
            'Set a lead’s language' => [
                'Open the lead. Pick <b>English</b>, <b>Hindi</b> or <b>Hinglish</b> under <b>Preferred language</b>. It saves at once.',
                'For a CSV import, add a <code>preferred_language</code> column.',
            ],
            'Owner: write the texts and add links' => [
                'Open <b>Messages</b> (under <b>More</b>). Open a message, then <b>Hindi, Hinglish, image and video</b>.',
                'Open a message. Write the Hindi and Hinglish text. An empty box sends the English text.',
                'Paste an <b>Image link</b> or <b>Video link</b> if you want one. It must start with <code>https://</code>.',
                'Press <b>Save Settings</b>.',
            ],
        ], 'Links go at the end of the message. WhatsApp sends them as links, not as attached files.'],
        'app-whatsapp' => ['WhatsApp from the phone', 'Send WhatsApp from your phone', [
            'In the phone app' => [
                'Open the app. Tap the <b>WhatsApp</b> tab.',
                'Read the message.',
                'Tap <b>Send on WhatsApp</b>. WhatsApp opens with the text ready.',
                'Tap send inside WhatsApp.',
                'Come back. Tap <b>Yes, sent</b>. Not sending? Tap <b>Skip</b>.',
                'Tap <b>Refresh</b> for new messages.',
            ],
        ], 'No app? Open <b>WhatsApp Queue</b> in the phone browser: see <a href="#whatsapp">Send WhatsApp messages</a>. Nothing sends by itself. The CRM cannot see your chats. Sending pauses from 8pm to 9am. Send only to customers who agreed.'],
        'app-update' => ['Update the phone app', 'Publish and update the phone app', [
            'Owner: put the new app on the CRM' => [
                'Open <b>Settings</b>, then <b>Mobile App</b>.',
                'Either press <b>Fetch latest APK</b>.',
                'Or choose the <code>.apk</code> under <b>Upload the APK to this server</b>, then press <b>Save Settings</b>.',
                'Tell the team to update.',
            ],
            'Fetch from GitHub (developer)' => [
                'Create a tag that starts with <code>app-v</code>, for example <code>app-v1.0.1</code>.',
                'Wait for GitHub to build and attach <code>mycrm-call-app.apk</code>. Then press <b>Fetch latest APK</b>.',
                'Always use the same signing key (GitHub secret <code>ANDROID_KEYSTORE_B64</code>). Without it, phones must uninstall first.',
            ],
            'Everyone: update inside the app' => [
                'Open the app. If <b>Update available</b> shows on the Home tab, tap <b>Update</b>.',
                'The first time, the app says <b>Allow updates once</b>. Tap <b>Open settings</b>, switch it on, come back and tap <b>Update</b> again.',
                'Confirm when Android asks. Your settings and pairing stay.',
                'To look for a new version now, open the <b>Settings</b> tab and tap <b>Check for update</b>.',
            ],
            'Older app with no update button' => [
                'In the app, tap <b>Sync now</b>. Wait a minute.',
                'In the CRM, open <b>Mobile App</b>. Tap <b>Download APK</b>.',
                'Open the file. Tap <b>Update</b> or <b>Install</b>. Do not remove the old app first.',
                'Open the app. Check the Home tab says Connected.',
            ],
            'Only if Android says “App not installed”' => [
                'Tap <b>Sync now</b> in the old app. Unsent calls are lost when you remove it.',
                'Uninstall the old app.',
                'Install the new file.',
                'Pair again. Allow permissions again.',
            ],
        ], 'Uninstall is needed only when the new file is signed with a different key.'],
        'crm-update' => ['Update the CRM', 'Update the CRM plugin (Owner)', [
            'From the CRM' => [
                'Back up the site first: files and database.',
                'Open <b>Settings &gt; Advanced</b>. Find <b>Updates</b>.',
                'Press <b>Check for Updates</b>.',
                'If a new version shows, press <b>Update Now</b>.',
                'Reload the CRM. Check the version number.',
            ],
            'With a zip file' => [
                'Back up first.',
                'In WordPress admin, open <b>Plugins</b>, <b>Add New</b>, <b>Upload Plugin</b>.',
                'Choose the zip. Press <b>Install Now</b>.',
                'Press <b>Replace current with uploaded</b>.',
            ],
        ], 'Do not delete the plugin to update it.'],
        'app-fix' => ['Phone problems', 'Fix phone problems', [
            '“Cannot reach server”, or a <code>.local</code> address' => [
                'Open the server address in the phone’s browser. No page means the app cannot reach it either.',
                'A <code>.local</code> address is usually only on your computer. A phone does not know it.',
                'Put the CRM on a real web address with <code>https://</code>. Pair with that address.',
            ],
            '“The address must start with https://”' => [
                'Your address starts with <code>http://</code>. Turn on HTTPS (SSL) at your web host.',
                'Use the <code>https://</code> address. Plain <code>http</code> works only for test names like <code>.local</code>.',
            ],
            'Calls or recordings not syncing' => [
                'Check mobile data or Wi-Fi is on.',
                'Open the app. Tap <b>Sync now</b>.',
                'Read <b>Needs your attention</b> on the Home tab. Tap <b>Fix</b> or <b>Try again</b>.',
                'No recording? Turn on call recording in the phone dialer. Check the recording folder. The number must match a lead. Otherwise use <b>Send to lead</b> in the <b>Recordings</b> tab.',
                'App asks you to connect again? Pair again.',
            ],
            '“Invalid or expired pairing code”' => [
                'In the CRM, press <b>Generate a new code</b>.',
                'Use it within 15 minutes. It works once.',
            ],
        ], 'Lost a phone? Open <b>Mobile App</b> in the CRM. Press <b>Disconnect</b> beside it.'],
        'pipeline-editor' => ['Edit your pipeline', 'Pipeline editor (Owner)', [
            'Open the editor' => [
                'Open <b>Pipeline</b>. Press <b>Edit pipeline</b>.',
                'Pick a pipeline tab at the top. The star marks the default: new leads start there.',
            ],
            'Change stages' => [
                'Change the name, colour, chance % or type (<b>Open</b>, <b>Won</b>, <b>Lost</b>).',
                'Tick what the CRM must ask for when a lead enters: reason, follow-up date, visit date or deal value.',
                'Drag a stage, or use the arrows, to change the order.',
                'Press <b>+ Add stage</b> for a new one.',
                'Press <b>Save pipeline</b>.',
            ],
            'Delete a stage' => [
                'Open <b>Delete a stage</b> and tap the stage.',
                'If it has leads, choose where they move. Then press <b>Delete stage</b>.',
            ],
            'More than one pipeline' => [
                'Under <b>New pipeline</b>, type a name and press <b>Create pipeline</b>.',
                'Or use <b>Duplicate</b> to copy one. <b>Make default</b> sends new leads there.',
            ],
        ], 'Leads are never deleted. Some stages can be renamed or moved but not deleted, because the CRM needs them. Managers and others can only view.'],
        'add-new' => ['Add new in dropdowns', '“+ Add new” in dropdowns', [
            'Add a choice while you work' => [
                'Open a <b>Source</b>, <b>Stage</b>, lost reason or <b>Pipeline</b> dropdown in a form.',
                'Pick <b>+ Add new…</b> at the bottom.',
                'Type the name. For a stage, pick the pipeline if asked.',
                'Press <b>+ Add</b>. It is chosen for you.',
            ],
        ], 'The new choice is saved once and shows on every screen. Owner and Manager can add sources and lost reasons. Only the Owner can add stages and pipelines. Filter dropdowns do not have this choice.'],
        'website-form' => ['Connect your website form', 'Connect your website form (Owner)', [
            'Get the address' => [
                'Open <b>Forms</b> (under <b>More</b>). Press <b>Connect existing form</b>.',
                'Pick your form plugin at the top.',
                'Press <b>Create URL</b>. Copy it now. It is shown once and works like a password.',
            ],
            'Connect the form' => [
                'Follow the steps shown for your plugin. Give the <b>Code for your developer</b> to your developer if needed.',
                'Send at least a <b>phone</b> field. The screen lists the other field names.',
                'Send one entry from your website, then check <b>Leads</b>.',
            ],
            'Check it' => [
                'On the same screen, press <b>Create QA test lead</b>. It saves a marked lead with a fake number.',
                'Press <b>Delete test lead</b> when done.',
                'Nothing arrives? Open <b>Lead Sources</b>. Read <b>Last received</b> and <b>Last error</b> under <b>Your website form</b>.',
            ],
        ], 'Keep the URL on the server. Never put it in page code that visitors can see. The website must be able to reach the CRM, so a <code>.local</code> address will not work from a live site. The old <code>/leads/capture</code> address still works but is deprecated.'],
        'add-form' => ['Add a form', 'Add a form (Owner, Manager)', [
            'Make the form' => [
                'Open <b>Forms</b> (under <b>More</b>). Press <b>New form</b>.',
                'Add your fields. <b>+ Add field</b> adds one. Drag or use the arrows to reorder. Phone stays on the form.',
                'Under <b>After sending</b>, set the button text and a thank-you message or a redirect link.',
                'Under <b>Where leads go</b>, pick pipeline, stage, source, campaign and who gets them.',
                'Press <b>Save form</b>.',
            ],
            'Publish it' => [
                'Press <b>Publish</b>, then <b>Make it live</b>.',
                'Share the link or QR code. Or copy the script or iframe code into your website.',
                'Open the form yourself, send one entry, and check <b>Leads</b>.',
            ],
        ], 'A draft form does not accept entries. <b>Set to draft</b> closes a live form. Deleting a form keeps its leads.'],
        'connect-meta' => ['Connect Meta', 'Connect Meta lead forms (Owner)', [
            'Connect' => [
                'Open <b>Integrations</b> (under <b>More</b>). On <b>Facebook</b>, press <b>Connect</b>. A panel opens below the row.',
                'First time? Press the <b>i</b> for the steps and follow Option A. Then press <b>Connect with Facebook</b>, log in and allow every permission.',
                'Back in the CRM, tick your Pages and press <b>Save Pages</b>. Active lead forms are switched on for you.',
                'The CRM uses one Facebook account. For another one, press <b>Disconnect</b> first. Leads stay.',
            ],
            'Change a form' => [
                'In the Facebook panel, open the Page. Press <b>Settings</b> on a form to choose fields, first stage and who gets the leads.',
                'Press <b>Turn off</b> for a form you do not want.',
                'Press <b>Import Past Leads</b> for older leads. It is safe to run again. No WhatsApp messages or automations start for past leads.',
            ],
            'One-time setup (once for this CRM)' => [
                'Facebook allows a login button only for a registered app. Press the <b>i</b> on the Facebook row for the steps.',
                'Paste the privacy link of your website into the Meta app. The panel shows it with a <b>Copy</b> button.',
                'In Development mode Facebook gives test leads only. For real customers, switch the app to <b>Live</b> in Meta, then tick <b>App is Live</b> in the panel.',
                'Instant leads need a public https domain. The CRM also checks for new leads every 15 minutes.',
                'One Meta app can send instant leads to one website only.',
            ],
        ], '<b>Reconnect needed</b> means the Facebook login has ended, for example after a new password. Press <b>Reconnect</b>: waiting leads then come in. Cannot do the Meta app? Use Option B in the panel: Zapier, Pabbly or Make.'],
        'connect-google' => ['Connect Google Sheets', 'Connect Google Sheets (Owner)', [
            'Connect' => [
                'Open <b>Integrations</b>. On <b>Google</b>, press <b>Connect</b>. A panel opens below the row. Press <b>Connect with Google</b> and tick the access to your sheets.',
                'Under <b>Sheets</b>, paste the link of the sheet and press <b>Add</b>. The first row must hold the column names.',
                'Say where each column goes. One column must be <b>Phone</b>. Press <b>Connect sheet</b>.',
            ],
            'Good to know' => [
                'A row is known by its phone number, so editing or sorting rows adds nothing twice. If you have an ID column, set it to <b>Unique ID of the row</b>.',
                'The CRM only reads the sheet. It never changes it.',
                '<b>Pause</b> stops a sheet. After <b>Resume</b>, rows added meanwhile come in.',
            ],
            'One-time setup (once for this CRM)' => [
                'Google also needs a registered app. Press the <b>i</b> on the Google row for the steps.',
                'Add your own email as a test user. In Testing, Google ends the login after 7 days: press <b>Reconnect</b> when asked.',
            ],
        ], 'Google login needs a public https domain. It does not work on a .local address.'],
        'integrations' => ['Integrations overview', 'Integrations overview (Owner)', [
            'Where to look' => [
                'Open <b>Integrations</b> (under <b>More</b>). Each service has one row. Press <b>Connect</b> or <b>Manage</b>. A panel opens below the row: fill in and connect there. The <b>i</b> shows only the steps. Press again to close it. Connecting is optional: the CRM works without it.',
                '<b>Connected</b> means the CRM has really received or confirmed something. <b>Error</b> shows the last problem.',
            ],
            'What connects how' => [
                '<b>Facebook</b> and <b>Google Sheets</b>: log in with one click, after the one-time setup.',
                '<b>Google Ads</b> and <b>IndiaMART</b>: they send leads to your private URL.',
                '<b>99acres, MagicBricks, Housing, JustDial</b>: no direct link. Ask them to send to your URL, or use Zapier, Pabbly or Make.',
                '<b>Website</b>: build a form in the CRM, connect your own form, or use both.',
                '<b>WhatsApp Cloud API</b>: set it up in <b>Settings</b>.',
                '<b>Email</b> and <b>Google Calendar</b>: no direct connection. Email goes through WordPress. Visits can be downloaded as a calendar file.',
            ],
            'Check assignment' => [
                'Open <b>Lead Sources</b>. A warning at the top tells you when new leads have no one to take them.',
                'If nobody can take turns, new leads go to the Owner. If assignment is off, they stay unassigned. The Owner gets an alert either way.',
            ],
        ], 'A private URL works like a password. Disconnect or replace it if it leaks.'],
    ];
}

/** Prints the chosen how-to sections, in the order given. */
function mycrms_guide_howto(array $ids): void {
    $tags = ['b'=>[], 'code'=>[], 'a'=>['href'=>[]]];
    $all = mycrms_guide_howto_data();
    foreach ($ids as $id) {
        [, $title, $groups, $note] = $all[$id];
        echo '<section class="card" id="' . esc_attr($id) . '"><h2>' . esc_html($title) . '</h2>';
        foreach ($groups as $head => $steps) {
            echo '<h3>' . wp_kses($head, $tags) . '</h3><ol>';
            foreach ($steps as $step) { echo '<li>' . wp_kses($step, $tags) . '</li>'; }
            echo '</ol>';
        }
        echo '<p class="muted">' . wp_kses($note, $tags) . '</p></section>';
    }
}
