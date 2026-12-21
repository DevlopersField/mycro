# MyCRM Product Roadmap and Release Gates

## Operating Model

MyCRM is managed as one senior product team:

- **Product Manager:** roadmap, scope control, prioritization, and release criteria.
- **Expert WordPress Plugin Developer:** secure architecture, WordPress standards, backward-compatible
  migrations, performance, i18n, readme, and uninstall standards.
- **QA Lead:** test matrix, L1–L5 role isolation, regression checklist, edge cases, staging verification,
  and `QA-REPORT.md` for every release.

No release is called final until staging tests pass.

## Current Release

**v1.6.2 UI/UX Minimal Pro — staging candidate**

Included: proper CRM, Broker + Developer, five role levels, security hardening, WhatsApp Click-to-Chat,
optional WhatsApp Business API connection, profile/designations, targets/progress, call reports,
UI/UX polish, audit log, and QA report.

Current gate: install v1.4.0 on leadcrm.local/staging and re-audit every screen live, including Reports
no-overflow widths, Profile/avatar/secrets, target empty states, toasts, accessibility, dark mode,
profile security, caller restrictions, targets/call-report reconciliation, roles, WhatsApp, recording,
email delivery, mobile layout, and upgrade data preservation.

## Version Plan

### V1.x — Stabilization

- Bug fixes from staging and controlled team testing.
- Security and performance patches.
- Small UX improvements that do not change the core workflow.
- No AI runtime.
- No major scope expansion.

### V1.5 — Automation Core (current)

- Workflow engine, presets, routing, tags/smart lists, notifications, and companion API foundation.

### V1.6 — UI/UX Minimal Pro (current)

- Minimal professional UI, charts, trust fixes, and screen polish.
- Existing automation remains stable without scope expansion.

### Phase 3 — GHL-style Automation Expansion

- Visual canvas polish, deeper journeys, conversations, and companion APK MVP.

### V2 — Conversations and Growth

- WhatsApp shared inbox, broadcasts, booking pages, payments/payment links, PWA.
- Cloud telephony: click-to-call bridge, automatic call logs/recordings, IVR, missed-call leads.
- Direct portal integrations and push notifications.
- Requires Meta/provider approvals and production credentials.

### V3 — Optional AI Modules

- Lead summaries and next-action suggestions.
- AI-assisted follow-up drafting.
- AI calling or voice workflows where legally and operationally appropriate.
- AI remains optional and separately configured; core CRM must continue without it.

## Bug Severity

- **P0 Blocker:** data loss, security/role leakage, login/install failure, or core workflow unusable.
  Fix immediately and release a patch after regression testing.
- **P1 Major:** important workflow broken or incorrect with no reasonable workaround.
  Fix in the next patch release.
- **P2 Minor:** cosmetic issue, small UX friction, or edge case with a workaround.
  Schedule by user impact.

## Release Checklist

1. Reproduce and classify every reported issue.
2. Fix with the smallest safe change.
3. Run PHP/JavaScript syntax and static security checks.
4. Regression-test affected screens and all five role levels.
5. Update `QA-REPORT.md`, README, readme.txt, and changelog.
6. Bump the patch version for code changes.
7. Rebuild and verify the zip structure.
8. Deliver with: what changed, what was tested, known limitations, and exact next test steps.

## Staging Result Format

For each issue, record:

- Test step and user role
- Expected result
- Actual result
- Screenshot or exact error
- Severity: P0, P1, or P2
- Status: Open, Fixed, Verified, or Deferred with version target
