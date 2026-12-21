# MyCRM Standalone — Real Estate CRM (WordPress Plugin)

A proper standalone frontend CRM at **yoursite.com/crm/** for both Broker and Developer teams.
Users, database, and security remain inside WordPress, while daily work happens in the frontend CRM.
wp-admin is required only to install and activate the plugin.

**V1 is a proper CRM with no AI runtime.** The plugin was developed with AI assistance, but running
the CRM requires no AI feature, external AI API call, or API key. AI features will be added as
optional modules in future versions.

## Installation

This is a **WordPress plugin, not a theme**. Do not upload it under Appearance > Themes.

1. In WordPress admin, go to **Plugins > Add New Plugin > Upload Plugin**.
2. Select `mycrm-standalone.zip`, then click **Install Now** and **Activate**.
3. Open **yoursite.com/crm/** in your browser.
4. Log in as a WordPress Administrator. You will have Owner access (Level 1).
5. In **Settings**, choose the Business Type: Broker, Developer, or Both (default: Both).
6. Add users from the **Team** screen: Manager, Team Leader, Sales Executive, or Channel Partner.
   If the password field is left blank, a password is generated and emailed to the user.
7. Ask the team to log in at **yoursite.com/crm/login**. CRM users are redirected away from wp-admin.

> If `/crm/` returns a 404 error, go to **Settings > Permalinks** and click **Save Changes** to refresh
> the rewrite rules. The permalink structure must not be set to Plain.

## Role Levels

| Level | Role | Access |
|---|---|---|
| 1 | Owner | Everything: settings, team, all leads and reports, delete |
| 2 | Manager | All leads, bulk assignment, import, reports, properties/projects, add Level 3–5 users |
| 3 | Team Leader | Only their team's leads; assign within the team |
| 4 | Sales Executive | Only assigned leads; calls, WhatsApp, follow-ups, and site visits |
| 5 | Channel Partner | Only their submitted leads and property/project availability |

To create a team, use **Team > Create Team**, then select that team when adding or editing a user.
Place each Team Leader in the team whose leads they should be able to see.

## Features in v1.6.2 UI/UX Minimal Pro

- Profile for every role: avatar/initials, name, phone, confirmed email change, secure password
  change, notification preferences, designation/team, and personal month stats
- Designations including Caller/Telecaller/Pre-Sales with server-enforced caller restrictions
- Monthly user/team targets, dashboard progress with pace marker, leaderboard, and target achievement
- Call Reports with date/caller/team/disposition/direction/recording filters, per-caller summary,
  disposition breakdown, pagination, and role-scoped CSV exports
- Minimal Pro UI: generous whitespace, unified cards/tables/forms, inline SVG charts
  (leads trend, source donut, calls per day, stage distribution, source mix), Pipeline undo,
  booking checklist, visit feedback, archive, and CSV preview.
- Media management: property/project galleries with cover, reorder, alt text and delete;
  developer logo; profile/team avatars; company logo on login/sidebar/email; drag-drop preview
  and lightbox. Lead document attachments are deferred until private-file access is built.
- Automation Core: workflow engine, preset drafts, node-list builder, run viewer, tags/smart lists,
  in-app notifications, round-robin/least-loaded routing, quiet hours, frequency cap, and goal exits
- Companion foundation: device pairing codes and REST APIs for pairing, heartbeat, call events,
  and recording completion; Android APK is a later phase
- UI/UX Pro design system: free system assets only, inline SVG icons, dark mode, toasts, accessible
  focus/labels/progress bars, mobile bottom navigation with More sheet and Add Lead FAB
- Redesigned Profile with avatar upload/initials fallback, stat tiles, tabs, password strength,
  show/hide controls, and notification switches
- Dashboard KPI icons, yesterday delta, 7-day sparkline, funnel conversion, and designed empty states
- Call Reports KPI strip, disposition donut, connect-rate bars, and grouped CSV exports
- Settings sections with masked secrets, reveal/copy, template preview/count, unsaved indicator,
  sticky save, and separated danger zone
- Dashboard KPI cards, funnel, today's follow-ups/site visits, and recent activity
- Leads: add, edit, search, filter, duplicate-phone blocking, and bulk assignment (10+ at once)
- Real-estate funnel: New → Assigned → Attempted → Connected → Interested → Follow-Up →
  Site Visit Scheduled → Site Visit Done → Negotiation → Booked / Rejected / Junk / Nurture
- Enforced rules: Rejected requires a reason, Follow-Up requires a date, and
  Site Visit Scheduled requires a visit date
- Pipeline Kanban board with drag-and-drop stage changes; funnel rules still apply
- Lead detail: profile and requirement, timeline, Call (`tel:`), WhatsApp (`wa.me` template),
  call logging (disposition, duration, notes, recording upload/URL and player, next follow-up),
  notes, and matched properties
- Follow-Ups and Site Visits screens: Today, Overdue, Upcoming; Mark Done and Visit Done
- Properties: inventory, search/filter, CSV bulk upload, WhatsApp sharing, and status
- Projects and units in Developer/Both mode, with available-unit counts
- Reports: funnel, rejection reasons, sources, user-wise leads, calls per user, conversion, booked value
- CSV lead import with duplicate skipping, lead-capture webhook, and daily email report via WP-Cron
- WhatsApp: business number, Welcome/Follow-up/Site Visit/Property Click-to-Chat templates,
  lead opt-in/out enforcement, optional Business API connection, and approved-template sending
- Security: nonce, capability, and ownership/team/channel-partner checks throughout; prepared SQL;
  login rate limiting; audit log; upload validation; privacy/noindex headers; CRM roles redirected
  from wp-admin; admin bar hidden; deactivated users blocked from login
- Mobile: bottom navigation, large tap targets, and one-tap Call/WhatsApp actions

## WhatsApp Setup

### Mode A — Click-to-Chat (active immediately)

In **Settings > WhatsApp**, enter the business WhatsApp number and review the Welcome, Follow-up,
Site Visit, and Property Share templates. Supported placeholders are `{name}`, `{property}`, and
`{business_number}`. Lead and property buttons open WhatsApp with the selected message prefilled.
Every click is logged in the lead timeline. Leads marked as opted out cannot be messaged from the CRM.

### Mode B — WhatsApp Business API (optional)

To connect the official API, the Owner needs:

1. A Meta developer app and WhatsApp Business Account.
2. A dedicated phone number registered to WhatsApp Cloud API.
3. The Phone Number ID and WhatsApp Business Account ID.
4. A permanent access token and the Meta app secret.
5. An approved message template. The default template name is `hello_world` with language `en_US`;
   change these in Settings to match the approved template in Meta.
6. The webhook callback URL shown in CRM Settings, plus the verify token, configured in
   Meta App Dashboard > WhatsApp > Configuration.

Save the settings, then click **Test Connection**. The test validates credentials with Meta and does
not send a message. After a successful test, an approved template can be sent from a lead page only
after explicit confirmation and only to an opted-in lead. Inbound messages, delivery statuses, and
STOP/unsubscribe opt-outs are logged through the signed Meta webhook.

For stronger security, store secrets in `wp-config.php` instead of the database:

```php
define('MYCRM_WHATSAPP_ACCESS_TOKEN', '...');
define('MYCRM_WHATSAPP_APP_SECRET', '...');
define('MYCRM_WHATSAPP_VERIFY_TOKEN', '...');
```

## Upgrading

Upload the new zip through **Plugins > Add New Plugin > Upload Plugin** and choose **Replace current
with uploaded** when WordPress asks. Existing leads, users, properties, projects, and settings are
preserved. Version 1.4.0 is a UI/UX release with additive user-meta preferences only. Existing CRM data is preserved.


## Lead Capture Webhook

Use this endpoint for Meta, MagicBricks, 99acres, Housing, OLX, and website leads.
The Settings screen shows the endpoint URL and key.

```bash
curl -X POST https://yoursite.com/wp-json/mycrm/v1/leads/capture \
  -H "Content-Type: application/json" \
  -H "X-CRM-Key: YOUR_KEY_FROM_SETTINGS" \
  -d '{"name":"Ramesh Gupta","phone":"9876543210","city":"Delhi","source":"meta","product_interest":"3 BHK Flat"}'
```

If the phone number already exists, the response returns the existing `lead_id` with
`status: duplicate`.

## CSV Formats

Lead import header: `name,phone,email,city,source,product_interest`

Property upload header: `title,listing_type,property_type,bhk,price,city,location,project_name,status,description`

## Test Checklist After Upload

1. Open `/crm/`. Does the dashboard load? Is `/crm/login` branded correctly?
2. Add a Sales user from Team, log in as that user, and confirm wp-admin redirects to `/crm/`.
3. Add a lead, then try the same phone number again. Is the duplicate blocked?
4. Select 10 leads and bulk-assign them to the Sales user.
5. Confirm the Sales user sees only their leads. Try changing a lead ID in the URL; access must be blocked.
6. On a lead, log a call with a recording and play it back. Confirm the WhatsApp button opens the correct number.
7. Set a follow-up date and stage. Does it appear under Follow-Ups > Today?
8. Schedule a site visit. Does it appear under Site Visits, and does Visit Done work?
9. Try Rejected without a reason; it must be blocked. Then save it with a reason.
10. Drag a card in Pipeline to change its stage.
11. Add a property and share it on WhatsApp. Does a matching property appear on the lead page?
12. In Developer/Both mode, add a project and units. Is the available-unit count correct?
13. Test CSV import and confirm the duplicate-skip count.
14. Test the webhook with curl. Confirm an incorrect key is rejected.
15. Verify the report numbers manually.

## Future Versions

- WhatsApp shared inbox, broadcasts, and automated reminder sequences. V1.2.0 includes Click-to-Chat,
  the optional Business API connection, approved-template sending, and signed webhook logging.
- Cloud telephony with automatic call recording (for example, Exotel or MyOperator).
  This requires provider KYC. V1 supports manual recording upload/URL, and the
  `crm_calls.provider` column is ready for the integration.
- Direct portal capture, round-robin assignment, and push notifications.
- AI features such as summaries, next-action suggestions, and AI calling as optional modules.
- Mobile app/PWA, post-sale ledger and demands, and payments.

## Notes

- Deactivating or uninstalling the plugin does not delete CRM data by default. Data deletion on
  uninstall happens only if the Owner explicitly enables that option in Settings first.
- The `[mycrm_dashboard]` shortcode adds a CRM login/dashboard link to any page.
- The daily email report can be enabled in Settings. WP-Cron must run on the site.


## Automation Guide

Open **Automations**. Six preset workflows are seeded as drafts: Instant Assignment Routing,
Rejected Rescue, No-Response Chase, Site Visit Reminders, Follow-Up SLA Escalation, and
Welcome + Nurture Drip. Review pools/templates/timing, click **Validate**, run **Test (Dry Run)**,
then **Activate**. Create a test lead and open **Run Viewer** to inspect every step.

Message actions respect 9am–8pm quiet hours, WhatsApp/email opt-outs, and a marketing cap of
one touch per lead per 7 days. WhatsApp template actions use the connected Business API; when it
is not connected, the automation creates a Click-to-Chat task for the assignee.

Companion API foundation endpoints under `/wp-json/mycrm/v1/devices/`: `pair`, `heartbeat`,
`call-events`, `recordings/init`, and `recordings/complete`. Pairing codes are generated from Team
and expire in 15 minutes. Device tokens are stored only as hashes.
