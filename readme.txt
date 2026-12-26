=== MyCRM Standalone - Real Estate CRM ===
Contributors: MyCRM
Tags: crm, real estate, leads, whatsapp, follow-up
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 8.0
Stable tag: 1.40.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A proper standalone frontend real-estate CRM at /crm/ for Broker and Developer teams.

== Description ==

MyCRM runs inside WordPress for users, database, and security, while daily work happens in a standalone frontend CRM at /crm/. It includes lead management, a real-estate funnel, bulk assignment, follow-ups, site visits, call records and recordings, WhatsApp Click-to-Chat, optional WhatsApp Business API connection, properties/projects, reports, team roles, CSV import, and a lead-capture webhook.

V1 is a proper CRM with no AI runtime. No AI API key is required.

== Installation ==

This is a plugin, not a theme.

1. Go to Plugins > Add New Plugin > Upload Plugin.
2. Upload mycrm-standalone.zip and activate it.
3. Open yoursite.com/crm/ and log in as an Administrator.
4. Configure Business Type and WhatsApp in CRM Settings.
5. Add the team from the CRM Team screen.

== Frequently Asked Questions ==

= Why does theme upload say style.css is missing? =
The package is a plugin. Upload it under Plugins, not Appearance > Themes.

= Is WhatsApp Business API required? =
No. Click-to-Chat works immediately. The Business API connection is optional and requires Meta setup, a dedicated number, an access token, and an approved template.

= Is data deleted on uninstall? =
No, data is retained by default. The Owner can explicitly enable data deletion in CRM Settings before uninstalling. That also permanently removes images uploaded through the CRM, except those found in use elsewhere on the site.

== Changelog ==

= 1.40.0 =
* New Messages screen: every WhatsApp text, team email and alert in one place, with shortcode buttons and a live preview.
* One list of shortcodes that works everywhere. New: {visit_date}, {followup_date}, {agent_name}, {business_name}. The older names still work.
* Contact details are in one place: Settings > Contact / Public Pages. A wrong number or email is refused with a clear note.
* Public pages: the signed-in Owner sees "Edit contact details" on the page. Calmer design in the theme.
* A changed number shows on the public pages at once (host cache: within a minute).

= 1.39.0 =
* Landing page: new layout with three steps and your contact details. A landing page you edited yourself is not changed.
* New Contact page with phone, WhatsApp, email, address and your first live CRM form. Its entries become leads.
* Privacy Policy and Terms list phone, WhatsApp, email and address when they are saved in Settings > Website / Public Pages.
* Integrations: Connect and Manage show only what to fill in or press. The i shows only the steps.

= 1.38.0 =
* Integrations: no windows any more. Connect, Manage and the i open a panel below the row, one at a time. Back, Escape or Close closes it.
* Facebook: everything is in the panel: privacy link to copy, app details, Pages, forms, past leads. Option A is your own Page, Option B is Zapier, Pabbly or Make.
* Facebook: "Real leads ready" is shown only after you tick "App is Live".
* Website: Option A is this website, Option B is a different website or form.
* Login with Facebook or Google opens in the same tab. "Save and connect" does both in one step.
* The landing page and Privacy Policy open for everyone, also when you are logged in. The button shows "Login" to visitors and "Open CRM" to your team.
* The Privacy Policy page stays public even when its footer link is switched off.

= 1.37.0 =
* New: simple landing page with your business name, logo and Call, WhatsApp and Email buttons. It replaces the old sales page.
* New: public Privacy Policy page, plus optional Terms and Data Deletion pages, linked from the landing page and the login screen.
* New: Settings > Website / Public Pages for headline, contact details and on/off switches. Empty details are not shown.
* The text of these pages can be edited in the WordPress block editor.
* Landing page off: visitors go to the CRM login, unless the site has a home page of its own.

= 1.36.0 =
* Integrations: clean list. All setup steps, keys and URLs are behind the i of each row.
* One Facebook login and one Google login. If an older version saved several, one stays; leads are never deleted.
* Facebook: new leads are also checked every 15 minutes on live sites. The exact reason is shown when no Page is found.
* Website: shows which way is active (CRM form, your own form, or both) and lets you choose where each field goes.
* Google Ads: URL and key can be copied separately.

= 1.35.2 =
* Integrations: Meta shows Connect until you log in with Facebook, also when a Lead Sources URL for Meta is active.

= 1.35.1 =
* Meta: a form or Page that is switched on again starts from now. Leads that came while it was off no longer arrive as new.
* Integrations: last sync per form, and "Review pending" on the list.

= 1.35.0 =
* Integrations is one clear list with Connect and Manage.
* Meta: log in with Facebook in a popup, tick Pages, done. Several Facebook accounts at the same time. A lead is never added twice.
* Meta: import past leads by date with progress and history. Past leads start no messages or automations.
* Meta: where instant delivery is not possible, the CRM checks for new leads every 15 minutes.
* Google: log in with Google and turn rows of Google Sheets into leads. Several Google accounts at the same time.
* Each login shows its health, with Reconnect when it has ended.

= 1.34.6 =
* Landing page: switched on by itself when the WordPress home page is still empty. A real home page is never replaced.
* Landing page: after an update or a change of its settings, LiteSpeed and the Hostinger CDN are told to drop old copies of the home page.

= 1.34.5 =
* Features & Access: the switches no longer show a tick in dark mode.

= 1.34.4 =
* Two-step login with an authenticator app and backup codes (Profile > Security). Owners and Managers can reset it on the Team page.
* Features & Access: switch Huddle and Team Chat on or off, and stop the repeated checks for calls and messages (app 2.9.3).
* Features & Access: grouped screens, search, switches, and column names and Save that stay in view.
* Central lead access check on every CRM form, before the form's own check.
* New database indexes for phone sync, automations and the lead timeline.

= 1.33.2 =
* Fewer server requests: browsers and phones (app 2.9.2) check for huddles and messages every 15 to 30 seconds. A huddle rings for 60 seconds.

= 1.33.1 =
* Fixes: an answered huddle stops ringing in every tab, chat keeps Hindi and emoji joiners, Leads table names no longer break by letter.

= 1.33.0 =
* Team chat: one-to-one messages with sent and seen marks, Clear chat, unread badge and phone notifications (app 2.9.0).

= 1.32.0 =
* Huddle: one-to-one voice and video between team members, screen share and a shared pencil.
* The phone app (2.6.0) can ring for huddles.
* Settings > Advanced > Delete all leads (Owner, type DELETE).
* Huddle button on the Team page. Charts, scrollbars and highlights follow the chosen color theme.

= 1.31.0 =
* One phone app can connect to several CRMs (app 2.5.0). A CRM then gets only calls with its own leads.
* The app download is named after your CRM.
* Profile > Appearance: light, dark or device mode, and six color themes.
* Huddle: declining or hanging up stops it for both and closes the window. The phone no longer gets a cached "no call".
* Sidebar arrow and other fixed purples follow the color theme.
* Settings and Profile tabs have their own address: a refresh or Save stays on the tab.

= 1.30.0 =
* Property amenities and a sample CSV. Bad photo links are refused. Search finds properties, projects and forms by name.
* Follow-up tabs no longer overlap. Lead form keeps the WhatsApp consent after an error. Chatbot answers the price when a visit is asked in the same message.

= 1.29.0 =
* Optional Redis cache for counts and reports (set MYCRM_REDIS_HOST in wp-config.php).
* JPG and PNG photos are saved as WebP, at most 1920px.
* Pages for follow-ups, properties, projects, notifications and the Bin.
* Search waits for a pause in typing. Less layout shift. Guide and screenshots updated.

= 1.28.0 =
* Security fixes for WhatsApp numbers, chat access, alert loops and queued alerts.
* Guide search and setup checklist. Bot, webhook and screen fixes.

= 1.27.0 =
* One WhatsApp Setup screen in 4 steps. Shorter guides.

= 1.26.0 =
* Bot Brain and Update Bot.
* WhatsApp Alerts: people, schedules, guide.
* Automations screen shows why a workflow is not running.
* Photo upload, period arrows, button icons, Assign to on lead cards, notification sheet.
* App 2.4.4: notifications arrive with the app closed (every 10 to 17 minutes).

= 1.25.0 =
* WhatsApp Chatbot (no AI): inbox, test chat, training, Talk Improver, Bot Knowledge.
* Free WhatsApp alerts for the team, inside the 24-hour window.
* WhatsApp Queue, Chatbot and Alerts moved under More.

= 1.24.0 =
* Pipelines: filter and columns in Automations, pipeline box in Add Lead and Forms; board stage changes ask before saving; every card shows its next step.
* Integrations and Lead Sources show the same status, with last lead, last sync and last error. Meta steps are previewed.
* Forms can leave leads unassigned; form leads are recorded as System; test leads are clearly marked and delete for good.
* Updates moved to Settings > Advanced; old capture webhook marked Legacy.
* Screens: sidebar, lead page, Today panel, dark mode ticks, "Last active", permission to edit pipelines.

= 1.23.0 =
* New: "Export leads" (every filtered lead, all pages) and a Bin that keeps deleted leads for 30 days.
* Fixed: enquiries and phone numbers no longer lost; WhatsApp queue checks before sending; no repeat follow-up messages; consent record kept on lead edits; phone search, due counts and Kanban dates.
* Security: phone access limits, Disconnect revokes the phone, unauthenticated sync option write blocked.
* Phone app 2.4.0: alerts, in-app update, printing, safer recording matching and retries.
* Screens: bulk actions layout, single tick and drop-down arrows, updated Guide.

= 1.22.0 =
* Call recordings: more file types accepted, "Recent call recordings" on the Dashboard, "With recordings" tab in Call Reports, phone sync status on Mobile App.
* Phone app 2.3.0: Recordings tab with player and Send to lead, folder browser, Test screen, Open CRM inside the app, CRM name and logo.
* Leads: a second number (family, office), also used to match calls.
* Phone layout: app name and profile in the top bar, More sheet, search finds screens and actions.
* Security: author pages hidden, wp-login.php attempt limit, phones disconnected on password change.

= 1.21.0 =
* Pipelines: several pipelines, editable stages (name, order, colour, chance, Open/Won/Lost, required fields, auto follow-up). Deleting a stage asks where its leads go.
* "+ Add new" inside the Source, Stage, Lost reason and Pipeline dropdowns.
* Integrations page, direct Meta Lead Ads connection (needs your own Meta app and public HTTPS), form builder with hosted page, embed and QR.
* Lead intake: the Owner gets leads nobody can take, per-source last error, one-click QA test lead. Old /leads/capture marked deprecated.
* WhatsApp and GitHub tokens are stored encrypted. Rolling back to 1.20.0 means entering them again.

= 1.20.0 =
* Dashboard opens with "Today"; simpler daily-first menu; Owner getting-started checklist.
* Phone app 2.0: guided pairing, status screen, WhatsApp queue sent from your own phone.
* WhatsApp setup wizard (Free or official Meta Cloud API) and a step-by-step Guide.

= 1.19.0 =
* Faster duplicate-phone checks using indexed phone columns.
* Fixes: lead edit no longer resets stage or assignee; stage undo and follow-up date edits; reports and targets; CSV and webhook intake; automations; campaigns; call merging; mobile layout and accessibility.
* New: optional "lead calls only" upload setting (off by default; update the phone app first).

= 1.18.0 =
* Reports: quick periods, day / week / month breakdown, comparison with the previous period, breakdown in the CSV.

= 1.17.1 =
* Full QA pass: security, pipeline move, save prompt, automations on lead edit, performance, phone and desktop layout, Android fixes.

= 1.17.0 =
* WhatsApp and call recording guide, app download block and QR, app restyle, follow-up sync, duplicate-call guard, loading skeleton, drag to close, UI fixes.

= 1.16.0 =
* Features & Access, WhatsApp Queue (free mode), Campaigns, Funnels, Lead Sources, Untouched Leads, bulk actions, new charts and Guide.

= 1.15.1 =
* App-style phone layout, new colour palette and switches, form and date fixes.

= 1.15.0 =
* Timezone, secret masking, delete confirmation, form value and data accuracy fixes.
* Mobile app layout, premium automations, property matching, saved views, booking tracker, source ROI, amounts in words.
= 1.14.0 =
* Easier to use: small (i) help icons beside 30 fields and headings explain what each one means. Tap or hover to read.
* New floating ? Help button with 8 quick answers and a link to the full Guide.
* Guide now opens with Your day in 5 steps for Sales, Manager and Owner, with common problems.

= 1.13.0 =
* Security: deactivated users are logged out and phone tokens revoked at once; Owners cannot edit each other or administrators; pairing codes limited to active Team Leader/Sales users; per-account login throttle; webhook key hidden after first view; settings no longer autoload; XML-RPC off; recordings from manual call logs stored privately; recording playback checks lead access.
* Fixes: closing a lead cancels its pending reminders; follow-up dates must be in the future; Site Visit Done needs a scheduled visit; deleting a lead removes its automation runs, notifications and recordings; CSV import and webhook leads now start automations and notify the assignee; bulk assign skips leads already owned and sends one alert; paused automations stop; closed leads get no automated messages; failed emails are not logged as sent; WhatsApp number cleanup; calendar and dashboard visit counts only count scheduled visits.
* Performance: new database indexes; heavy backfill runs once per version.


= 1.12.1 =
* Back button at the top-left of every CRM screen: goes back one page, or to the dashboard if there is no earlier page. Hidden on the dashboard.

= 1.12.0 =
* Faster call logging on the lead page: one-tap outcome chips, call length chips, follow-up chips (Today 6 pm / Tomorrow 11 am / In 3 days / Next week), the recording fields tucked under "More", a sticky Call | WhatsApp | Log call bar on phones, and the call length is filled in automatically when you come back from a phone call.

= 1.11.1 =
* Updater: reads the release list and picks the newest plugin release (tag vX.Y.Z), so Android app releases (tag app-vX.Y.Z) can never hide plugin updates.

= 1.11.0 =
* New: optional public landing page at the site home (Settings > General), branded login text, Guide sections for APK publishing and the landing page.
* New: Settings > Mobile App "Fetch latest APK" pulls the APK built by GitHub onto your server.
* Security/isolation: channel partners no longer see staff leaderboard or staff names; team leaders without a team no longer see other users' numbers; smart lists and routing report limited to managers.
* Fixes (from a 20-agent review): lead pagination keeps search/tag/sort; duplicate phone matching handles (), dots and spaces; property search works; site visit date must be in the future and reschedule cancels the old reminder; completing a follow-up clears Overdue; calendar export uses the site time zone; recording upload limit follows the real PHP limit; settings no longer lose edits when the APK upload fails; automation runs cannot double-run and recover when stuck; graph validation rejects malformed JSON safely; mobile navigation gap at 821-900px closed; focus outlines and tap targets improved.

= 1.10.0 =
* Security: phone call events only attach to leads the phone's user may access; revoked/inactive users' phones stop working; automation webhooks need an https allow-listed host (Settings > Webhooks); updates require a .sha256 release asset.
* New: Hot / Warm / Cold lead temperature (rule-based) on leads list, pipeline and lead page; hover shows why.
* Android app: pairing link asks for confirmation, https required (local hosts allowed), per-call sync saving, number-based recording match, fallback folders, battery button.

= 1.9.10 =
* Calendar: Week view (default) and Month view, Prev / Today / Next, jump to any date (old weeks/months included), your last view is remembered. Week view lists every follow-up, site visit and call with time and lead; month cells open that week.
* Filter bars: all controls same height, one even row (pipeline fixed).

= 1.9.9 =
* Sidebar: even spacing between items. Item height now scales with screen height (30-48px) so every item fits without scrolling, collapsed or expanded. Profile link hidden from the desktop sidebar (the profile card below already opens it).

= 1.9.8 =
* Fix: collapsing the left sidebar no longer hides page content under the rail (content now starts beside it). Collapsed rail and expanded sidebar fit short screens: compact items, all icons visible, profile/logout pinned at the bottom, no scrollbar on the rail.

= 1.9.7 =
* Workflow builder: "+" buttons on every connector line (insert a step between two steps) and at every open branch end (Yes / No / cases / timeout), searchable step picker with icons and descriptions, per-step icons and summaries, hover Duplicate / Delete (delete re-connects the flow), zoom controls (- 100% + Fit, Ctrl+scroll), smart auto-layout after inserts.

= 1.9.6 =
* APK is hosted on your own server: Owner uploads it in Settings -> Mobile App (validated .apk, unguessable private file name, SHA-256 shown). Logged-in CRM users download it as mycrm-call-app.apk from the Mobile App page (Download / Share / WhatsApp / Copy link). Replace or remove anytime.

= 1.9.5 =
* QA: Booked now needs a deal value; deleting a lead also removes its call recordings and tags.
* Automations: Validate now detects multi-step loops that do not pass through a Wait step.
* Phone API: call-events are idempotent (retry-safe); times sent as UTC (Z) are converted to site time.
* Security: anonymous REST user list hidden (username enumeration); CSV export escapes tab/CR formulas; internal QA report no longer shipped in the plugin zip.
* Android app source + GitHub Action that builds the APK (repo: android-app/).

= 1.9.4 =
* "Call App" is now "Mobile App": install the CRM as a phone app, download / share (native share, WhatsApp, copy) the call-recording APK, pair a phone, set the recording folder.
* Owner can save the phone recording folder from the Mobile App page, with brand presets (Samsung, Xiaomi, Google, OnePlus/Oppo/Realme, Vivo).
* Step-by-step connect guide on the page and in /crm/guide/. Guide and top bar fixed for 360px phones.

= 1.9.3 =
* Installable phone app (PWA): manifest, service worker (assets only; private pages never cached), icons, Install button, offline page, safe-area support.
* Mobile: collapsible filters with active count; pairing deep link for the Android recording app.

= 1.9.2 =
* New: Call Recording App page (/crm/call-app/): APK download slot, pairing code, recording-folder path, connected phones with Disconnect, latest recordings.
* New: phone recordings upload (multipart) to a PRIVATE folder; played only through a permission-checked, Range-capable link.
* New: Settings -> Call App tab (recording folder path + APK URL). Device config endpoint; heartbeat returns config.
* New: Guide page (/crm/guide/) with screenshots, linked from Settings and the sidebar.
* Fix (P0): database upgrades silently skipped columns (dbDelta needs one column per line) - calls.consent/device_id/recording_file missing, call-events failed. All tables now normalised.
* Security: pairing rate limit, recording upload ownership + type + size checks, deprecated URL-injection endpoint, uninstall removes private recordings.

= 1.8.8 =
* UI (P1): every filter input/select was ~150px tall (flex-basis bug in column labels). Fixed globally.
* New form-control system: custom select chevron, tick checkboxes, toggle switches for option rows, radios, file and date pickers, focus rings, dark mode.
* Topbar user chip no longer overflows; minimum text size 11.5px.

= 1.8.7 =
* Follow-Ups: calendar moved under the page title; shows calls and new leads per day (role-scoped).
* Dashboard: funnel percentage text no longer overlaps.

= 1.8.6 =
* Fix (P0): Update check returned 502 on macOS/Local (PHP-FPM SIGABRT on dual-stack DNS lookup for github.com). GitHub requests now force IPv4.

= 1.8.5 =
* Fix (P1): Check for Updates froze on "Checking..." (hidden input named action shadowed form.action).
* Settings: Test WhatsApp / Regenerate key / Audit log now show only on their own tab.
* Mobile: 40px+ tap targets for table/list links. Canvas: branch labels no longer overlap.

= 1.8.4 =
* Automations: typed step forms (stage, delay, assignment, email, notify...), token chips, grouped step palette, live validation bar.

= 1.8.3 =
* Fix: Settings form lacked multipart encoding, so company logo upload never saved.
* Settings: clearer updater labels (token optional).

= 1.8.2 =
* Security: calendar and .ics export now respect role/team/CP scope (previously leaked all follow-ups).
* Calendar: month navigation; .ics now includes site visits.
* Updater: works on public repo without token.
* Automations: new visual workflow canvas (linked nodes, connector lines, inspector, auto-arrange). Old canvas never drew lines.

= 1.8.1 =
* Public-repo updater: GitHub token optional.

= 1.8.0 =
* Fixed sticky sidebar/topbar, UI polish, visual automation flow canvas with connectors and drag nodes.

= 1.7.9 =
* Updater hard timeout, private-repo token fast-fail, failure cache.

= 1.7.8 =
* UI/UX QA pass: search fix, sticky shell, controls, toggles, filters, responsive polish.

= 1.7.7 =
* Clean scrollbars, fixed sticky sidebar independent scroll, edge collapse arrow visible when closed.
* P0: Follow-Ups list and tab badges now share one query (including the user filter), with a fallback query and schema repair for upgraded databases missing consent columns.
* Update check: hard 5-second remote timeouts, visible inline error/status message, no silent hang.
* Dashboard funnel: all stages in pipeline order with cumulative conversion (never a fake 100%); Reports funnel sorted by pipeline order.
* Timeline: consecutive duplicate stage transitions collapsed; booked_at cleared when a lead leaves Booked; activation no longer forces stage/consent from old history.
* WhatsApp consent: single source of truth (unknown/opted in/opted out) in Leads list, lead detail, Follow-Ups and Site Visits; CSV/webhook imports sync consent status.
* Secrets (WhatsApp token/app secret/verify token, webhook key, GitHub token, Team initial password) are masked password fields.
* Settings no longer shows "Unsaved changes" on load; visible aligned checkboxes; compact labelled Leads filters; Site Visits show project/property; Profile stray character removed; designation now matches role (Administrator = Owner).

= 1.7.6 =
* AJAX fail-safe update check, no heavy schema work on plugins.php, Throwable guards.

= 1.7.5 =
* 502 fix: zero remote HTTP on plugins/init page load; cached transient only, daily async update check.

= 1.7.4 =
* Plugins list update injection, visible CRM Update button, sidebar collapse arrow, independent sticky sidebar scroll.

= 1.7.3 =
* 502 hotfix: no remote update HTTP on CRM page load, cached banner only, short update timeouts with negative cache, schema/activation checks admin-only and throttled.

= 1.7.2 =
* Visible Updates section and update banner with Update Now button; sticky sidebar/topbar; cleaner search, filters, forms, checkboxes and radios.

= 1.7.1 =
* GitHub Releases updater for private repository DevlopersField/mycro with masked token, Check Update Now, authenticated ZIP asset download, optional SHA-256 asset, and signed-manifest fallback.

= 1.7.0 =
* Optional private one-click updates from an HTTPS signed release manifest, with RSA signature and ZIP SHA-256 verification before install. See UPDATE-MECHANISM.md.

= 1.6.5 =
* Final default display name is MyCRM, changeable anytime in Settings white-label branding.
* Responsive and interaction QA polish for 360/390/768/1024/1280/1440 widths, hover and focus states.

= 1.6.4 =
* QA fixes: stage-history repair for Booked/Site Visit Done, same-stage guard, single-source WhatsApp consent, Call/WhatsApp disabled for opted-out leads, funnel conversion cap, source reconciliation, bell overdue badge, Settings tab filtering, IST fallback timezone, version in UI, and cleaner filters/detail/file controls.

= 1.6.3 =
* Default product display name changed to MyCRM. App Name remains white-label and changeable anytime in Settings.

= 1.6.2 =
* Default display name is MyCRM, white-label app name/logo in Settings.
* Removed business-type tag under logo; added top profile dropdown, collapsible sidebar, integrated profile-footer logout, cleaner selects/date inputs/scrollbars, and unified SVG icons.

= 1.6.1 =
* P0 fatal hotfix: corrected preset if/else branch arguments, hardened node builder typing, and wrapped preset seeding/activation in Throwable guards so seeding can never fatal the site.

= 1.6.0 =
* UI/UX Minimal Pro: cleaner spacing, typography, cards, tables, forms, and mobile layout.
* Free inline SVG charts: leads trend, source donut, calls per day, stage distribution, and source mix.
* Booking checklist, visit feedback, lead archive, Pipeline undo, and CSV import preview.
* Consent source/timestamp tracking. Existing automation engine remains stable; GHL-style expansion is Phase 3.

= 1.5.3 =
* Atomic stage transition with database verification and rollback on failure.
* Dashboard overdue follow-ups now use the same pending follow-up records as the Follow-Ups screen; Today tab includes overdue items.
* Timezone-safe display/input handling using the WordPress site timezone.
* Three-state WhatsApp consent: unknown, opted in, opted out. Unknown is no longer treated as consent.

= 1.5.2 =
* P0 hotfix: schema self-check on init/admin verifies required tables/columns regardless of version option and repairs missing booked_at/site_visit_done columns.
* Lead create/update, stage change, and bulk assignment now check database results and show the real error instead of false success.
* Backfills booked/site-visit timestamps for existing stage records so Targets achieved counts reconcile.

= 1.5.1 =
* Property/project image galleries using WordPress media attachments: multiple upload, cover selection, reorder, alt text, delete, lightbox, and WhatsApp cover-photo sharing.
* Developer logo, company branding logo, profile avatar replace/remove, and admin-set team avatars.
* Image MIME/size validation, responsive WordPress sizes, lazy loading, drag-drop preview, and broken-image fallback.

= 1.5.0 =
* Automation Core: workflow engine, graph JSON v1, node registry, WP-Cron queue, retries, idempotency, quiet hours, frequency cap, goal exits, and loop protection.
* Six preset draft workflows: assignment routing, rejected rescue, no-response chase, site visit reminders, follow-up SLA, welcome/nurture.
* Node-list builder with validation, dry-run, publish/pause, version snapshots/revert, and run viewer.
* Tags, smart lists, in-app notifications, round-robin/least-loaded routing with audit timeline.
* Companion device foundation: pairing codes and REST APIs for heartbeat, call events, and recording completion.

= 1.4.0 =
* UI/UX Pro design system using free system assets only: design tokens, inline SVG icons, dark mode, toasts, and accessibility improvements.
* Profile redesign with avatar upload/initials fallback, stat tiles, tabs, password strength/show-hide, and notification switches.
* Dashboard KPI icons/delta/sparkline, funnel conversion, target empty states, Pipeline card/color/empty-state improvements.
* Reports overflow fix, Call Reports KPI/donut/connect-rate bars, Leads sorting/labels/BHK/bulk state.
* Settings masked secrets with reveal/copy, template preview/count, unsaved indicator, sticky save, and danger zone.
* Mobile bottom navigation with More sheet, Add Lead FAB, labeled table cards, and 44px touch targets.

= 1.3.1 =
* Fix: fatal error on activation/upgrade when rewrite rules were registered before WordPress initialized $wp_rewrite. Rewrite flush is now deferred to init.

= 1.3.0 =
* Profile for all roles with confirmed email change, secure password change, notification preferences, and month stats.
* Designations and server-enforced Caller/Telecaller/Pre-Sales restrictions.
* Monthly user/team targets, dashboard progress, leaderboard, and target achievement reporting.
* Call Reports filters, per-caller summary, disposition breakdown, pagination, and CSV exports.
* P1 fixes for KPI deep links/counts, Pipeline limits/dialogs, report filters/conversion, follow-up WhatsApp/counts, Site Visit opt-out, and mobile active navigation.

= 1.2.0 =
* Security hardening: role isolation, Channel Partner read-only workflow, Manager user-management limits, login rate limiting, flash notices, upload validation, audit log, privacy headers.
* WhatsApp: business number, four Click-to-Chat templates, opt-in/out handling, optional Business API connection test, approved-template sending, signed webhook handling.
* UI/UX: pagination, mobile card tables, focus states, bulk-action feedback, Kanban drag feedback.
* Added uninstall safeguard, WordPress readme, and QA report.

= 1.1.1 =
* English-only plugin UI, README, and test checklist.

= 1.1.0 =
* Removed AI runtime from V1.

= 1.0.0 =
* Initial standalone frontend CRM.
