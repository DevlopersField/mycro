=== MyCRM Standalone - Real Estate CRM ===
Contributors: MyCRM
Tags: crm, real estate, leads, whatsapp, follow-up
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 8.0
Stable tag: 1.14.0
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
No, data is retained by default. The Owner can explicitly enable data deletion in CRM Settings before uninstalling.

== Changelog ==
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
