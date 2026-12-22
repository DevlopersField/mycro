# MyCRM QA Report — v1.9.5 (full functional + security pass, as Owner on leadcrm.local)
| Area | Test | Result |
|---|---|---|
| Leads | create; duplicate phone blocked (shows existing); empty / bad phone / bad email rejected | Pass |
| Stage rules | Rejected needs reason; Follow-Up needs date; Site Visit Scheduled needs date; invalid stage rejected | Pass |
| Stage rules | Booked without deal value was accepted | **Fixed** (now required) |
| Calls | javascript: recording URL rejected; https accepted; next follow-up date saved | Pass |
| XSS | note with img/onerror, lead name with HTML, property title with script tag stored escaped | Pass |
| Import | CSV import skips duplicates/blank rows; .php file rejected | Pass |
| Bulk assign | assigns selected leads with history; empty selection rejected | Pass |
| Properties / Projects | save, validation (title/name required), negative price clamped to 0 | Pass |
| Webhook /leads/capture | no key 401, wrong key 401, valid 201, duplicate returns existing id, bad phone/name 422, bad JSON 400, SQLi-style input safe | Pass |
| Device API | no token 401; pair/heartbeat/config/call-events/upload | Pass |
| Device API | retried call-event created a duplicate call | **Fixed** (idempotent by provider_call_id) |
| Role isolation (simulated users, no accounts created) | manager all; sales sees only own; other sales sees 0; CP sees only own; SQL scope == access check | Pass |
| Automations | Validate / Dry Run pass on preset; empty graph rejected | Pass |
| Automations | only direct self-loops were detected | **Fixed** (any loop without Wait rejected) |
| Security | /wp-json/wp/v2/users listed usernames to anonymous callers | **Fixed** |
| Security | QA-REPORT.md was publicly downloadable from the plugin folder | **Fixed** (not shipped) |
| Security | CSV formula escaping missed tab / CR | **Fixed** |
| Privacy | deleting a lead left call recordings on disk | **Fixed** |
| Private recordings dir direct URL | 403 | Pass |
| Not tested | non-Owner login in browser (no accounts, none created); Android app on a device; PWA install (needs HTTPS) | Open |

# MyCRM QA Report — v1.9.4 (Mobile App page)
| Check | Result |
|---|---|
| Menu + Settings tab renamed Mobile App | Pass |
| Save recording folder (Owner); bad path `/storage/../etc` rejected; value restored | Pass |
| APK set: Download, Share, WhatsApp (wa.me), Copy render; hidden when no APK | Pass |
| 11 screens at 360px: no horizontal scroll | Pass |
| Guide clipped text at 390/360px | Fixed (grid minmax(0,1fr), scrollable TOC) |
| Top-right user chip cut at 360px | Fixed |

# MyCRM QA Report — v1.9.3 (phone app / PWA)
| Check | Result |
|---|---|
| manifest.webmanifest 200, correct type, 3 icons incl. maskable | Pass |
| sw.js 200, Service-Worker-Allowed /crm/; caches static assets only, never private pages | Pass |
| Offline page served | Pass |
| Install button on Call App page; hint text fallback | Pass |
| Phone filters collapse behind "Filters" (count badge when active) at 390px | Pass |
| Service worker registration in browser | Not testable on http://leadcrm.local (needs HTTPS) |
| Android APK | Not built (no Android SDK here) |

# MyCRM QA Report — v1.9.2 (call recording + security review)

## Call recording companion — live end-to-end test (REST + browser)
| Test | Result |
|---|---|
| Pair with wrong code | 403 generic message — Pass |
| Re-use a pairing code | Rejected — Pass |
| Device endpoint with no token | 401 — Pass |
| call-events creates call + timeline entry | Pass (after DB fix) |
| Upload .php file | Rejected (allow-list) — Pass |
| Upload for unknown / other device's call | 404 — Pass |
| Upload valid WAV | Stored privately, linked to call — Pass |
| Direct URL to private folder | 403 — Pass |
| Stream while logged out | 400 (no nopriv action) — Pass |
| Stream logged in: 200 audio/wav, nosniff, no-store; Range -> 206 | Pass |
| Lead page shows audio player + timeline row | Pass |
| Call Reports counts recording | Pass |

## Security review (v1.9.x)
| Area | Check | Result |
|---|---|---|
| AuthZ | 45+ admin-post/ajax handlers: nonce + capability + ownership | Pass |
| AuthZ | Recording player: login, not Channel Partner, owner/manager/caller/lead-scope | Pass |
| Device auth | Token stored as SHA-256; revoke clears token; pairing code single-use, 15 min | Pass |
| Brute force | /devices/pair rate-limited (8 / 15 min / IP); uploads 120 / h / device | Added |
| Uploads | Extension allow-list, finfo MIME check, 25 MB cap, random filename, private dir, path traversal guard (realpath + basename) | Pass |
| Injection | All variable SQL via $wpdb->prepare; no eval/exec/unserialize | Pass |
| XSS | Output escaped; guide content is static | Pass |
| Privacy | Settings secrets masked; recordings no-store; uninstall deletes recordings when opted in | Pass |
| Transport | HTTPS warning shown on Call App page when site is not HTTPS | Added |
| Removed risk | /devices/recordings/complete let a device attach any URL to any call | Disabled (410) |
| Infra note | Nginx servers should also block /wp-content/uploads/mycrm-private/ (Apache uses .htaccess) | Documented |

## DB upgrade bug (P0)
`dbDelta` reads one column per line. Table SQL had several columns per line, so columns after the first on a line were never added on upgrade (calls.consent, device_id; plus noise on wp_crm_media). Fixed with `mycrms_dbdelta()` that normalises every definition. Verified: calls now has recording_file, consent, device_id; no SQL errors in log.

---

# Earlier: v1.8.8 (live browser QA, Owner session)

Live run: 20 routes HTTP 200, no PHP notices; no horizontal overflow at 360/768/1440 on 18 screens; console clean on Automations.

| # | Area | Finding | Severity | Status |
|---|---|---|---|---|
| L0 | Updater | Check for Updates -> 502: PHP-FPM SIGABRT on AAAA DNS lookup for github.com (macOS/Local). Probe: IPv4-only curl = 200 | P0 | Fixed 1.8.6 (CURLOPT_IPRESOLVE_V4 for GitHub hosts); verified 200 in 649 ms |
| L0b | DB | Schema missing booked_at/site_visit_done_at/whatsapp_consent_status (1632 SQL errors in log before upgrade) | P0 | Self-repair ran on version bump; errors stopped |
| L7 | Follow-Ups | Calendar rendered above the page title, cluttered zero counts | P3 | Fixed 1.8.7: weekday grid, chips, calls + new leads, role-scoped |
| L8 | Dashboard | Funnel % text overlapped ("1 (10%)100% conv.") | P3 | Fixed 1.8.7 |
| U1 | UI all screens | Every filter input/select ~150px tall: `.filters input{flex:1 1 150px}` inside column-flex label made 150px the HEIGHT | P1 | Fixed 1.8.8 (global) |
| U2 | UI forms | Inconsistent selects/checkboxes/toggles/file/date controls | P2 | Fixed 1.8.8: unified control system, tick checkboxes, toggle switches, radios, dark mode |
| U3 | Topbar | Search double border; user chip overflowed <=1100px | P3 | Fixed 1.8.8 |
| U4 | Responsive | Sweep 20 screens x 11 widths (320-1920): no horizontal scroll, no overlap; re-sweep after fix: 100 combos clean | — | Pass |
| L1 | Settings | Check for Updates froze: hidden `action` input shadowed `form.action` -> TypeError | P1 | Fixed 1.8.5 |
| L2 | Automations | Add-node select rendered 150px tall and listed triggers as steps | P2 | Fixed 1.8.4 |
| L3 | Automations | Raw JSON per step | P2 | Fixed 1.8.4: typed forms, token chips, validation bar |
| L4 | Automations | Branch labels overlapped on Switch | P3 | Fixed 1.8.5 |
| L5 | Mobile | Table/list links 18px tall | P2 | Fixed 1.8.5 |
| L6 | Settings | Test/Regenerate/Audit visible on all tabs | P3 | Fixed 1.8.5 |

| # | Area | Finding | Severity | Status |
|---|---|---|---|---|
| 1 | Settings | Form missing `enctype=multipart/form-data`; logo upload silently ignored | P1 | Fixed |
| 2 | Settings | Updater labels said token required for private repo | P2 | Fixed |
| 3 | Calendar/ICS | Not role-scoped (data leak) | P0 | Fixed in 1.8.2 |
| 4 | Updater | Refused to check without token on public repo | P1 | Fixed in 1.8.2 |
| 5 | Automations | Canvas read nodes as object; connector lines never drew | P1 | Fixed in 1.8.2 (new visual builder) |
| 6 | Handlers | 45 admin_post/ajax handlers: nonce + capability + ownership | — | Pass |
| 7 | Funnel | Rejected reason / follow-up date / visit date enforced; duplicate phone blocked | — | Pass |
| 8 | Settings access | Owner-only gate on route and save handler | — | Pass |
| 9 | Settings UX | Test/Regenerate cards show on every tab | P3 | Open |

Pending live checks: Settings tabs, save/validation, Check for Updates, responsive 360–1440, console errors.

---

# MyCRM QA Report — v1.2.0

Date: 21 December 2026  
Scope: Security hardening, WhatsApp linking, UI/UX polish, and release readiness.  
Standing product rules verified: proper CRM only, no AI runtime, Broker + Developer, five role levels,
standalone frontend at `/crm/`, English-only UI and documentation.

## Verification Method

This release was verified by line-by-line code review, static security checks, PHP syntax parsing for
every PHP file, JavaScript syntax checking, and zip-structure inspection.

A live WordPress site and Meta WhatsApp credentials were not available in the development workspace.
Therefore, browser/database/Meta tests that require a running WordPress installation are marked
**Manual staging verification required** rather than being falsely reported as passed. They must be run
on staging before production rollout with real leads.

## Static Checks

- PHP syntax: **Pass** (`mycrm-standalone.php`, `uninstall.php`)
- JavaScript syntax: **Pass** (`assets/js/crm.js`)
- Version consistency: **Pass** (plugin header, constant, README, readme.txt = 1.2.0)
- AI runtime references: **Pass** (none found)
- Form actions mapped to handlers: **Pass**
- State-changing handlers verify nonces: **Pass**
- Security/WhatsApp/UI static assertions: **27/27 Pass** after accounting for the named login handler

## Security Findings Fixed

| Area | Finding | Result |
|---|---|---|
| Team Leader scope | A Team Leader with no team could match `team_id = 0` leads in lists/reports | Fixed |
| Channel Partner workflow | CP could change stage, log calls, and add notes on submitted leads | Fixed: read-only status view; handlers enforce edit guard |
| Manager user management | Manager could deactivate or reset Owner/Admin and create another Manager | Fixed: Managers manage Levels 3–5 only |
| Assignment validation | Crafted requests could assign leads to inactive or out-of-team users | Fixed |
| Login | No throttling and account-specific error messages | Fixed: 5 failures / 15 minutes, generic error |
| Notices | Reflected notice text in URLs | Fixed: server-side flash messages |
| Uploads | Recording/CSV validation was incomplete | Fixed: size limits, extension/MIME checks, random recording filename, CSV row cap |
| Webhook | Limited payload validation and no rate limit | Fixed: scalar/length/phone/email/assignee validation and rate limiting |
| WhatsApp consent | No opt-in/out enforcement | Fixed: consent flag, UI/API blocking, STOP webhook handling |
| Secrets | WhatsApp secrets could be exposed in UI | Fixed: masked fields, blank-to-keep, clear option, wp-config constants preferred |
| Privacy | CRM pages could be indexed/cached | Fixed: noindex, no-store, nosniff, referrer and frame headers |
| Auditability | Sensitive actions were not centrally logged | Fixed: audit-log table and Owner-visible recent audit log |
| Uninstall | No uninstall handler | Fixed: data retained by default; deletion only after explicit Owner opt-in |

## Test Matrix

| # | Area | Test | Result |
|---:|---|---|---|
| 1 | Install | Zip contains one top-level plugin folder and installs through Plugins > Upload | Pass — structure verified |
| 2 | Install | Uploading under Themes produces the expected WordPress theme error | Pass — documented; plugin must not be installed as a theme |
| 3 | Activation | Tables, roles, rewrite rules, webhook key, and cron are created | Code-verified; manual staging verification required |
| 4 | Upgrade | v1.1.1 data preserved; consent column and audit table added additively | Code-verified; manual staging verification required |
| 5 | Deactivation | Cron cleared, data retained | Code-verified |
| 6 | Uninstall | Data retained unless Owner explicitly enabled deletion | Code-verified |
| 7 | Login | Valid CRM user reaches `/crm/` | Manual staging verification required |
| 8 | Login | Invalid credentials show a generic error | Fixed / code-verified |
| 9 | Login | Five failures trigger a 15-minute lockout | Fixed / code-verified |
| 10 | Login | Deactivated user cannot log in | Code-verified |
| 11 | Access | Logged-out `/crm/*` redirects to `/crm/login` | Code-verified |
| 12 | Access | CRM roles are redirected away from wp-admin; admin bar hidden | Code-verified |
| 13 | Owner L1 | Settings, Team, all leads, reports, delete | Code-verified |
| 14 | Manager L2 | All leads/import/reports; cannot manage Owner/Admin/Manager | Fixed / code-verified |
| 15 | Team Leader L3 | Only own team or personally assigned leads | Fixed / code-verified |
| 16 | Team Leader L3 | No-team leader cannot see no-team leads | Fixed / code-verified |
| 17 | Sales L4 | Only assigned leads; ID tampering blocked | Code-verified |
| 18 | Channel Partner L5 | Only submitted leads; read-only status; no Team/Settings/Import/Reports | Fixed / code-verified |
| 19 | Leads | Create/edit/search/filter/pagination | Code-verified; pagination added |
| 20 | Leads | Duplicate phone blocked without leaking another team's lead details | Code-verified |
| 21 | Funnel | Rejected requires reason | Code-verified |
| 22 | Funnel | Follow-Up requires date | Code-verified |
| 23 | Funnel | Site Visit Scheduled requires date | Code-verified |
| 24 | Bulk assign | 10 leads assigned; pending follow-ups move to new owner | Code-verified; manual staging verification required |
| 25 | Call log | Disposition, duration, notes, next follow-up, stage transition | Code-verified |
| 26 | Recording | Audio upload, MIME/size validation, random filename, playback | Fixed / code-verified; playback requires staging |
| 27 | WhatsApp A | Welcome/Follow-up/Site Visit/Property templates open Click-to-Chat | Code-verified |
| 28 | WhatsApp A | Click action is logged to timeline and audit log | Fixed / code-verified |
| 29 | WhatsApp consent | Opted-out lead cannot use Click-to-Chat or API send | Fixed / code-verified |
| 30 | WhatsApp B | Empty credentials show “Not connected — Click-to-Chat is active” | Code-verified |
| 31 | WhatsApp B | Invalid credentials fail gracefully on Test Connection | Code-verified; live Meta response requires staging credentials |
| 32 | WhatsApp B | Valid credentials connect and approved template sends after confirmation | Manual Meta staging verification required |
| 33 | WhatsApp webhook | GET verification uses constant-time token comparison | Code-verified |
| 34 | WhatsApp webhook | POST requires valid Meta HMAC signature | Fixed / code-verified |
| 35 | WhatsApp webhook | Inbound message/status/STOP updates lead timeline and consent | Code-verified; live Meta event requires staging |
| 36 | Follow-ups | Today/Overdue/Upcoming and Mark Done ownership | Code-verified |
| 37 | Site visits | Today/Overdue/Upcoming and Visit Done | Code-verified |
| 38 | Kanban | Drag-drop stage change, counts, rule prompts, error handling | Code-verified; browser test required |
| 39 | Properties | CRUD, search, status, WhatsApp share, matched leads | Code-verified |
| 40 | Projects | CRUD, linked units, available count | Code-verified |
| 41 | CSV properties | Valid import; invalid/oversized file rejected; row cap | Fixed / code-verified |
| 42 | CSV leads | Duplicate/invalid rows skipped; assignment validated | Fixed / code-verified |
| 43 | Team | Add user, role/team validation, generated password email | Fixed / code-verified; email delivery requires staging |
| 44 | Team | Deactivate/reactivate and password reset authorization | Fixed / code-verified |
| 45 | Lead webhook | Valid key creates lead; duplicate returns existing ID | Code-verified |
| 46 | Lead webhook | Missing/wrong key rejected; invalid payload rejected; rate limit | Fixed / code-verified |
| 47 | Reports | Funnel/rejection/source/user/calls/conversion/booked value use scoped data | Code-verified; manual count comparison required on staging |
| 48 | Settings | Save, masked secrets, clear secrets, webhook rotation, audit log | Fixed / code-verified |
| 49 | Mobile | Bottom navigation, tap targets, table-to-card layout | Code-verified; device/browser test required |
| 50 | Accessibility | Labels, visible focus, aria-current, status toasts, reduced motion | Improved / code-verified |
| 51 | Edge cases | Empty data, long names, special characters, invalid phone/email/budget | Validation and escaping code-verified |
| 52 | Large CSV | 5 MB and 5,000-row limits | Fixed / code-verified |
| 53 | Privacy | Noindex/no-store/security headers on `/crm/` | Fixed / code-verified |
| 54 | AI policy | No AI runtime, API calls, keys, or AI UI in V1 | Pass |

## Known Limitations / Phase 2

- WhatsApp shared team inbox, broadcasts, and automated reminder sequences are not included.
- Cloud telephony automatic call recording is not included; manual recording upload/URL is supported.
- Recordings use WordPress uploads with random filenames. They are not served through a private
  download controller, so a person who obtains the direct file URL may be able to open it. For highly
  sensitive recordings, use private object storage or a protected media plugin in a later phase.
- Login throttling is application-level. A web application firewall or host-level rate limiting is
  still recommended for production.
- Full translation files are not bundled; the plugin declares its text domain and loads translations
  from `languages/` when provided.
- Live WordPress, email delivery, browser/device, and Meta API tests remain staging tasks.

## Release Recommendation

Release v1.2.0 for staging and controlled team testing. Before production rollout with real leads,
complete the manual staging items above, especially role isolation with real test users, recording
playback, email delivery, reports against a manual count, and WhatsApp Business API testing with the
actual Meta app/number/template.

---

# MyCRM QA Report — v1.3.0

Date: 21 December 2026  
Scope: Profile, designations/caller profile, targets/progress, call reports, and P1 fixes.

## Verification Method

Verified by code review, static assertions, PHP syntax parsing, JavaScript syntax checking, and zip
inspection. The user's `leadcrm.local` site is local-only and unreachable from the cloud browser, so
live WordPress/Meta/browser tests are **not** claimed as passed. Staging verification remains required.

## Static Results

- PHP syntax: **Pass** (`mycrm-standalone.php`, `uninstall.php`)
- JavaScript syntax: **Pass**
- v1.3 static assertions: **26/26 Pass**
- Version consistency: **Pass** (1.3.0)
- AI runtime references: **Pass** (none)

## v1.3 Test Matrix

| Area | Test | Result |
|---|---|---|
| Profile | L1–L5 can open `/crm/profile`; no user ID accepted, tampering impossible | Code-verified |
| Profile | Avatar/Gravatar with initials fallback; role/team/designation read-only | Code-verified |
| Profile | Display name/phone/notification preferences save | Code-verified; staging required |
| Profile | Email change requires confirmation link to new address | Code-verified; email delivery staging required |
| Password | Wrong current password rejected | Code-verified |
| Password | Minimum 10 chars and confirmation match enforced | Code-verified |
| Password | Other sessions destroyed; current session retained; audit logged | Code-verified; staging required |
| Designations | Team add/edit validates designation against role | Code-verified |
| Designations | Broker L4 default Broker Agent; Developer/Both default Sales Executive | Code-verified |
| Caller | Stage limited to Attempted/Connected/Interested/Follow-Up/Rejected server-side | Code-verified |
| Caller | Cannot mark Booked, see/edit deal value, export, or send WhatsApp API template | Code-verified |
| Caller | Own leads, call log, follow-ups, WhatsApp Click-to-Chat remain available | Code-verified |
| Admin label | WordPress Administrator labelled Administrator, not Owner | Fixed / code-verified |
| Targets | Additive `crm_targets` table with unique user/team/month | Code-verified; migration staging required |
| Targets | L1–L2 set all; L3 own team only; copy last month scoped | Code-verified |
| Achievement | Calls/connected/talk/visits/bookings/revenue definitions implemented | Code-verified; manual reconciliation required |
| Timestamps | `booked_at`, `site_visit_done_at/by` set on stage transition; activity backfill | Code-verified |
| Dashboard | My Progress bars, pace marker, red/amber/green; CP submitted stats | Code-verified |
| Leaderboard | L1–L3 list; L4 own rank only | Code-verified |
| Call Reports | Date presets/custom, caller/team/disposition/direction/recording filters | Code-verified |
| Call Reports | Per-caller summary, connect %, unique leads, talk/avg, recordings, last call | Code-verified; totals reconciliation required |
| Call Reports | Pagination replaces silent 200 cap; disposition breakdown | Fixed / code-verified |
| Exports | Summary/list/report CSV role-scoped, nonce-protected, audit logged, formula-safe | Code-verified; staging required |
| P1 | Site Visits WhatsApp opt-out enforced | Fixed |
| P1 | KPI deep links; Follow-Ups Today excludes overdue; Site Visits Today stage-aware | Fixed |
| P1 | Pipeline per-stage counts accurate, filter, touch stage menu, rejection dropdown, Booked deal value | Fixed; browser staging required |
| P1 | Reports date/user/team/source filters, CSV export, conversion excludes Junk | Fixed |
| P1 | Follow-Ups WhatsApp, tab counts, manager user filter | Fixed |
| P1 | Mobile bottom-nav active state | Fixed |
| Upgrade | v1.2.0 to v1.3.0 additive migration preserves existing data | Code-verified; staging required |
| Zip | One top-level plugin folder; installs via Plugins > Upload | Structure verified |

## Known Limitations

- Live staging tests are still required for WordPress sessions, email confirmation/delivery, browser
  drag/drop and dialog behavior, target/report reconciliation, and Meta WhatsApp API behavior.
- Target achievement uses WordPress site timezone month boundaries. Confirm the site timezone in
  WordPress Settings > General before comparing manual counts.
- Historical booked/site-visit timestamps are backfilled only where stage activity records exist.
- Recordings remain in WordPress uploads with random filenames; private storage is a later phase.


## v1.3.1 Hotfix

- Fixed fatal error reported on LocalWP during plugin install/upgrade: `add_rewrite_rule()` was called from the activation/upgrade path on `plugins_loaded`, before `$wp_rewrite` exists. Rewrite registration is now guarded and the flush is deferred to `init`.

## Regression Tests Added After v1.3.1 P0

| Area | Test | Required Result |
|---|---|---|
| Activation | Fresh install and activation on LocalWP | No fatal; plugin activates |
| Upgrade | Replace v1.3.0 with v1.3.1 while `mycrms_version` differs, triggering migration on `plugins_loaded` | No `add_rule()` on null fatal; data preserved |
| Rewrite | First request after upgrade reaches `init` | Deferred flush runs once; `/crm/` and `/crm/login` resolve |
| Deactivation | Deactivate and reactivate | No rewrite fatal; data retained; `/crm/` resolves after reactivation |
| Stage counts | Same user/role/filters: compare Dashboard funnel, Leads stage filter totals, Pipeline column counts, Reports funnel | Counts reconcile exactly |
| Installed build | Confirm Settings/About version and screens match delivered zip | Installed version is the version under test |

---

# MyCRM QA Report — v1.4.0 UI/UX Pro

Date: 21 December 2026  
Scope: Full UI/UX redesign using free system assets only; P1 live-audit fixes; accessibility; dark mode.

## Verification Method

Verified by code review, CSS responsive review, static assertions, PHP syntax parsing, JavaScript
syntax checking, and zip inspection. Live visual regression must be completed after installation on
`leadcrm.local`/staging through the user's Chrome; it is not claimed as passed here.

## Static Results

- PHP syntax: **Pass**
- JavaScript syntax: **Pass**
- v1.4 static assertions: **28/28 Pass**
- External CDN/framework/font requests: **None**
- AI runtime references: **None**

## v1.4 Test Matrix

| Area | Test | Result |
|---|---|---|
| Design system | Single token palette, spacing/radii/shadows, stage badges | Code/CSS verified |
| Icons | Inline SVG module icons, no emoji/glyph duplication | Code-verified |
| Profile | Avatar upload, initials fallback, no broken Gravatar image | Fixed / code-verified |
| Profile | Header chips, stat tiles, completeness ring, tabs | Code-verified |
| Profile | Password show/hide, strength meter, notification switches | Code-verified |
| Identity | Sidebar/topbar show display name + designation; business label is Broker + Developer | Fixed |
| Reports | Grid wraps with minmax(min(420px,100%),1fr); body overflow-x hidden | CSS verified at 1280/1024/768/390 by review; live check required |
| Secrets | Webhook key masked with reveal/copy; tokens/passwords masked | Fixed / code-verified |
| Targets | 0/0 shows No target set with CTA; pace marker explained; progress bars | Fixed |
| Pipeline | Stage colors, counts, empty columns, assignee avatar, budget, next action, overdue highlight | Code-verified |
| Toasts | Client toast + aria-live replaces alert() | Fixed |
| Accessibility | Skip link, labels, progressbar values, focus, table scope/data labels, 44px targets | Code-verified; live keyboard/contrast check required |
| Mobile | Bottom nav icons+labels, More sheet, FAB hidden for CP, labeled table cards | Code-verified; device check required |
| Dashboard | KPI icons, yesterday delta, sparkline, funnel conversion, empty state | Code-verified |
| Leads | Labeled filters, sort, BHK unit, assignee designation, bulk bar on selection | Code-verified |
| Forms | Grouped sections, required markers, sticky save | Code-verified |
| Call Reports | KPI strip, disposition donut, connect-rate bars, avg dash when empty | Code-verified |
| Empty states | Properties/Projects/Site Visits/Follow-Ups/Leads/Dashboard | Code-verified |
| Settings | Section tabs, masked secrets, template preview/count, unsaved note, danger zone | Code-verified |
| Team | Search, distinct role/designation pills, last-active | Code-verified |
| Dark mode | Token theme, prefers-color-scheme initial, topbar toggle persisted in user meta | Code-verified; live contrast check required |
| Upgrade | v1.3.1 to v1.4.0 additive user-meta only, data preserved | Code-verified; staging required |
| Zip | One top-level plugin folder | Structure verified |

## Known Limitations

- Settings tabs navigate to sections within one save form; this preserves one atomic settings save.
- Avatar uploads use WordPress uploads with random filenames.
- Live visual regression, keyboard navigation, screen-reader, and dark-mode contrast checks remain
  staging tasks through the user's Chrome.

---

# MyCRM QA Report — v1.5.0 Automation Core

Date: 21 December 2026  
Scope: Automation engine, presets, builder, routing, tags/smart lists, notifications, companion API foundation.

## Verification Method

Verified by code review, static assertions, PHP syntax parsing, JavaScript syntax checking, and zip
inspection. Live WordPress cron/email/Meta/device tests require staging and are not claimed as passed.

## Static Results

- PHP syntax: **Pass**
- JavaScript syntax: **Pass**
- v1.5 static assertions: **29/29 Pass**
- AI runtime references: **None**

## v1.5 Test Matrix

| Area | Test | Result |
|---|---|---|
| Schema | Workflows/versions/runs/steps/tags/notifications/smart lists/devices additive tables | Code-verified; migration staging required |
| Graph | Version, trigger, node IDs/types, edges, switch cases, cycle-through-wait validation | Code-verified |
| Triggers | Lead created/assigned/stage/call/tag/webhook/follow-up/visit dispatch | Code-verified |
| Conditions | If/else and switch fields/operators | Code-verified |
| Waits | Delay, until date-field offset, wait-for-event timeout | Code-verified; cron staging required |
| Goal exit | Goal stage completes active runs | Code-verified |
| Opt-out | WhatsApp/email opt-out blocks message actions; unsubscribe endpoint | Code-verified |
| Frequency cap | Marketing touch max 1/lead/7 days | Code-verified |
| Quiet hours | Message actions reschedule outside 9am–8pm | Code-verified |
| Loop safety | 50 steps, 90 days, depth cap, active re-entry block | Code-verified |
| Dry run | Validates and reports first node with no side effects | Code-verified |
| Permissions | L1/L2 create/publish; L3 team runs only | Code-verified |
| Presets | Six drafts seeded only when no workflows exist | Code-verified |
| Routing | Round-robin lock/state, least-loaded, timeline audit | Code-verified; concurrency staging required |
| Builder | Node-list builder, JSON advanced view, validate/test/publish/pause/revert | Code-verified; browser staging required |
| Runs | Run viewer with step log | Code-verified |
| Tags/lists | Lead tags, tag filter, smart lists, manual enroll | Code-verified |
| Notifications | Bell unread count, list, mark read | Code-verified |
| Device API | Pairing code hash/expiry, token hash auth, heartbeat/call/recording endpoints | Code-verified; APK staging later |
| Upgrade | v1.4.0 to v1.5.0 additive, data preserved | Code-verified; staging required |
| Zip | One top-level plugin folder | Structure verified |

## Known Limitations

- Builder is a clean vanilla node-list builder with branching; visual canvas polish is v1.6.
- Execution uses a WP-Cron minute queue, not Action Scheduler. Production should ensure WP-Cron or
  a real server cron hits the site every minute.
- WhatsApp template action uses the existing approved template configuration; per-node template
  selection is a later enhancement.
- Recording init is a documented placeholder; recording complete accepts a URL. Private upload
  storage and APK recording are companion-phase work.
- Email deliverability depends on WordPress mail/SMTP configuration.

---

# MyCRM QA Report — v1.5.1 Media Management

Date: 21 December 2026

## Static Results

- PHP syntax: **Pass**
- JavaScript syntax: **Pass**
- v1.5.1 static assertions: **15/15 Pass**

## Media Test Matrix

| Area | Test | Result |
|---|---|---|
| Property | Multiple upload, gallery, cover, reorder, alt, delete | Code-verified; staging upload required |
| Project | Banner/gallery and developer logo | Code-verified |
| Profile | Avatar preview/replace/remove, initials fallback | Code-verified |
| Company | Logo on login/sidebar/email | Code-verified |
| Team | Admin-set avatar | Code-verified |
| Security | MIME/extension validation, 5 MB gallery / 2 MB avatar-logo limits, nonce + role gates | Code-verified |
| Invalid/oversized | Rejected with message, valid files continue | Code-verified; staging required |
| Delete permission | Only Owner/Manager property/project save path can delete media | Code-verified |
| Gallery order | sort_order persisted and cover remains selected | Code-verified |
| Upgrade | Existing photo URLs and avatar URL preserved as fallback | Code-verified |
| UX | Drag-drop, preview, lightbox, lazy loading, broken-image fallback | Code-verified; browser staging required |

## Deferred

Lead document/photo attachments are deferred. WordPress uploads are public by URL, so ID proof and
other private documents need a private storage/download controller before they can be offered safely.

---

# MyCRM QA Report — v1.5.2 P0 Schema Hotfix

Date: 21 December 2026  
Bug: Site Visit Done and Booked stages did not persist on upgraded leadcrm.local database; lead
creation redirected to `/crm/leads/0/` with false success.

## Fix

- Schema self-check runs on `init` and `admin_init`, regardless of the version option.
- Verifies all required CRM tables and critical columns, including `booked_at`,
  `site_visit_done_at`, `site_visit_done_by`, `email_opt_out`, call `consent`, and `device_id`.
- Runs additive dbDelta migration when anything is missing.
- Lead insert/update, stage update, and bulk assignment check `$wpdb` return values and
  `last_error`; failures show a real error notice and do not log false stage success.
- Existing Booked/Site Visit Done records backfill timestamps from activity or `updated_at`, so
  Targets achieved definitions can count them.

## Static Results

- PHP syntax: **Pass**
- v1.5.2 static assertions: **10/10 Pass**

## Regression Tests Required on leadcrm.local

1. Upgrade from the current site database without deleting data.
2. Open `/crm/` once to trigger schema self-check.
3. Create a lead directly in Booked stage; confirm redirect contains a real lead ID and reload persists.
4. Move Dummy Lead to Site Visit Done by lead form; reload and confirm persistence.
5. Move another Dummy Lead to Booked by Kanban; reload and confirm persistence.
6. Open Targets for the current month; confirm site visits/bookings/revenue achieved counts update.
7. Fresh install test: activate on clean WordPress, create Booked lead, move to Site Visit Done.
8. Upgrade-from-old-schema test: remove booked/site-visit columns in a disposable copy, install
   v1.5.2, open `/crm/`, confirm columns are repaired and stages persist.

---

# MyCRM QA Report — v1.5.3 Live QA Hotfix

Date: 21 December 2026

## Verified Against v1.5.2

Already present: Automations navigation, notification bell, property/project media, masked webhook
and WhatsApp secrets, dashboard drill-downs, leads bulk/sort, grouped lead form, Pipeline cards,
Call Reports summary/exports, ordered funnel, targets progress, settings sections, profile security.

## Fixed in v1.5.3

- Atomic stage transition: transaction, update, reload verification, timeline/audit, commit;
  rollback and real error on failure.
- Metrics reconciliation: Dashboard overdue count uses pending follow-up records, matching the
  Follow-Ups Overdue tab. Follow-Ups default tab is Today & Overdue so overdue work is not hidden.
- Timezone: stored local datetimes are parsed/displayed with the WordPress site timezone.
- Consent: three states — unknown, opted in, opted out. New leads default to unknown; unknown is
  not consent for marketing/template automation. STOP sets opted out.

## Static Results

- PHP syntax: **Pass**
- JavaScript syntax: **Pass**
- v1.5.3 static assertions: **9/9 Pass**

## Regression Tests Required

1. Install v1.5.3 on leadcrm.local; confirm Automations nav and notification bell appear.
2. Dummy Lead 07 → Site Visit Done; reload; stage persists; Targets site visits increase.
3. Dummy Lead 10 → Booked; reload; stage persists; Targets bookings/revenue increase.
4. Create overdue follow-up; Dashboard overdue count equals Follow-Ups Overdue tab count.
5. Set WordPress timezone to Asia/Kolkata; create follow-up for 10:00 AM; display remains 10:00 AM.
6. Add lead without consent selection; status is Consent unknown, not Opted in.
7. Verify secrets remain masked in Settings.

## Remaining P1 Backlog

Booking checklist, visit feedback/outcome fields, Pipeline undo, import mapping/preview, and richer
report charts remain product enhancements for the next planned release; they are not claimed in v1.5.3.

---

# MyCRM QA Report — v1.6.0 UI/UX Minimal Pro

Date: 21 December 2026  
Priority: UI/UX first; automation expansion deferred to Phase 3. Existing automation remains stable.

## Static Results

- PHP syntax: **Pass**
- JavaScript syntax: **Pass**
- v1.6 static assertions: **11/11 Pass**
- External chart library/CDN: **None**
- AI runtime: **None**

## Test Matrix

| Area | Result |
|---|---|
| P0 stage persistence | Atomic transaction + verification retained |
| Metrics reconciliation | Dashboard/Follow-Ups overdue same pending records |
| Timezone | WordPress timezone parsing/display |
| Consent | Unknown/opted-in/opted-out with source/timestamp |
| Charts | Leads trend, source donut, calls/day, stage distribution, source mix |
| Minimal UI | Tokens, whitespace, unified controls, responsive CSS review 390/768/1280 |
| Lead detail | Booking checklist, visit feedback, archive |
| Pipeline | Undo after stage move |
| Import | CSV preview before import |
| Security | Existing nonce/capability/escaping/upload checks retained |
| Upgrade | Additive columns only; data preserved by design |

## Live Tests Required

Install on leadcrm.local and verify Dummy Lead 07/10 stage persistence, dashboard chart totals
against Leads/Reports, overdue reconciliation, Asia/Kolkata display, mobile widths, dark mode,
Pipeline undo, CSV preview, and role isolation.

---

# MyCRM QA Report — v1.6.1 Fatal Hotfix

Date: 21 December 2026  
Bug: `TypeError: array_merge() Argument #2 must be of type array, string given` during preset seeding.

## Fix

- Corrected both preset `if_else` nodes to pass `['yes'=>..., 'no'=>...]`.
- Hardened the node builder closure with typed parameters and an array cast.
- Wrapped preset seeding and activation seeding in `try/catch (Throwable)` with `error_log`.
- Audited `array_merge` and spread calls for array type safety.

## Static Results

- PHP syntax: **Pass**
- JavaScript syntax: **Pass**
- v1.6.1 static assertions: **6/6 Pass**

## Activation Smoke Tests Required

1. Fresh install on clean WordPress: activate, open `/crm/`, confirm no fatal.
2. Delete plugin files, reinstall v1.6.1, activate, confirm data/settings behavior is expected.
3. Upgrade existing leadcrm.local from the broken v1.6.0 state; confirm site loads and presets seed once.
4. Open Automations; confirm six preset drafts exist and no duplicate seeding on reload.

---

# MyCRM QA Report — v1.6.2 Branding and Shell Polish

Date: 21 December 2026

## Changes

- Default app display name: **MyCRM**.
- White-label App Name and logo in Settings; reflected in sidebar, login, browser title, and email subjects/body labels.
- Removed the business-type tag under the logo.
- Top bar profile avatar, name, designation, and Profile/Logout dropdown.
- Collapsible sidebar icon rail with tooltips and persisted browser preference.
- Logout integrated into the sidebar profile footer card.
- Cleaner custom select chevron, date/time inputs, thin scrollbars, unified SVG icon sizing/stroke.

## Static Results

- PHP syntax: **Pass**
- JavaScript syntax: **Pass**
- v1.6.2 static assertions: **10/10 Pass**
- Defensive Throwable guards retained.

## Live Tests Required

Change App Name/logo in Settings and verify sidebar/login/title/email; collapse/expand sidebar and reload;
open profile dropdown; logout from top bar and sidebar footer; check selects/date fields/scrollbars at
390/768/1280 widths and dark mode.

---

# MyCRM QA Report — v1.6.3 Default Name Update

Date: 21 December 2026

- Default product display name changed from Greek Homes CRM to **MyCRM**.
- White-label App Name remains changeable anytime in Settings and applies to sidebar, login, browser title, and emails.
- Existing custom App Name values already saved in Settings are preserved; change it in Settings if an older default was saved.

---

# MyCRM QA Report — v1.6.4 Live QA Fixes

Date: 21 December 2026

## P0 Fixes

- Existing Booked/Site Visit Done timeline mismatches are repaired on upgrade from stage activity.
- Same-stage transitions are rejected; atomic verified transitions retained.
- WhatsApp consent is single-source (`whatsapp_consent_status`); legacy false opted-out records without source return to unknown.
- Call and WhatsApp actions are disabled/hidden for explicitly opted-out leads.
- Team password and WhatsApp token/secret fields remain password-type masked inputs.

## P1/P2 Fixes

- Version shown in sidebar; business label is Broker + Developer.
- Asia/Kolkata fallback when WordPress timezone is UTC.
- Funnel conversion capped at 100%; source chart includes all sources/Unknown.
- Bell icon with unread + overdue badge.
- Settings unsaved banner starts hidden; tabs filter sections.
- Compact Leads filters, responsive lead-detail grid, cleaner select/date/file/scrollbar/icon styling.
- MyCRM default, white-label Settings name, sidebar collapse, top profile dropdown, footer logout retained.

## Static Results

- PHP syntax: **Pass**
- JavaScript syntax: **Pass**
- v1.6.4 static assertions: **11/11 Pass**

## Live Regression Required

Upgrade leadcrm.local, verify Dummy 07 = Site Visit Done and Dummy 10 = Booked after reload,
Dashboard/Reports/Targets reconcile, consent list/detail match, opted-out Call disabled,
Settings tabs, bell badge, IST times, and 390/768/1280 layouts.

---

# MyCRM QA Report — v1.6.5 Final Name and Responsive QA

Date: 21 December 2026

- Final default display name: **MyCRM**. White-label App Name remains changeable anytime in Settings.
- Existing custom App Name values already saved are preserved.
- Responsive CSS reviewed for 360, 390, 768, 1024, 1280, and 1440 widths.
- Hover, focus-visible, overflow, table/Kanban scrolling, and reduced-motion behavior reviewed.
- Page inventory checked: Dashboard, Leads, Pipeline, Follow-Ups, Site Visits, Properties, Projects,
  Reports, Targets, Call Reports, Team, Settings, Profile, Automations, Notifications.
- PHP syntax: **Pass**. JavaScript syntax: **Pass**. Static assertions: **8/8 Pass**.
- Live device/browser verification on leadcrm.local remains required before final sign-off.

---

# MyCRM QA Report — v1.7.0 Private Signed Updates

Date: 21 December 2026

- Optional HTTPS release manifest + RSA public key in Settings → Advanced.
- WordPress Plugins update integration; no plugin-editor edits.
- Manifest signature and downloaded ZIP SHA-256 verified before installation.
- Previous version recorded; rollback requires previous ZIP/site backup.
- PHP syntax: **Pass**. JavaScript syntax: **Pass**. Static assertions: **9/9 Pass**.
- Live update test requires a real HTTPS manifest, signed test release, and staging backup.

---

# MyCRM QA Report — v1.7.1 GitHub Private Release Updater

Date: 21 December 2026

- Repository prefilled: `DevlopersField/mycro`.
- Masked GitHub token field; blank keeps saved token; clear option included.
- Check Update Now clears update caches and reports the latest release.
- WordPress update transient integration with authenticated GitHub ZIP asset download.
- Optional `.sha256` release asset verification; signed-manifest fallback retained.
- PHP syntax: **Pass**. JavaScript syntax: **Pass**. Static assertions: **9/9 Pass**.
- Live test: install v1.7.1 once manually, save token, publish a newer test release, update from Plugins.

# MyCRM v1.7.2 QA
- Visible Updates section + banner + Update Now. No silent auto-update.
- Sticky sidebar/topbar; cleaner search/filters/forms/checkbox/radio.
- PHP/JS syntax pass; static checks 5/5.

# MyCRM v1.7.3 502 Hotfix
- Root risk removed: update banner/settings no longer call GitHub/manifest on page load; cached result only.
- Remote checks only on explicit Check for Updates / WP update transient, 3s timeout, negative cache.
- Schema/activation check admin-only, version-gated, throttled. No frontend heavy work.
- PHP/JS syntax pass.

# MyCRM v1.7.4 QA
- Plugins list + CRM Settings update injection. Sidebar arrow/sticky scroll. PHP/JS pass.

# MyCRM v1.7.5 QA
- No remote HTTP on plugins.php/init. Cached update only; daily cron + explicit check. PHP pass.

# MyCRM v1.7.6 QA
- AJAX update check 5s fail-safe JSON. No schema/remote on plugins.php. PHP/JS pass.

# MyCRM v1.7.8 QA
- Search param q fix, sticky shell, controls/toggles/filters/pipeline responsive polish. Live QA pending.

# MyCRM v1.8.0 QA
- Fixed sidebar/topbar, visual flow canvas drag/connectors, UI polish. Live QA pending.

# v1.8.0 Calendar
- Month calendar counts, ICS export endpoint. Google OAuth sync foundation pending credentials.
