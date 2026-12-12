# Vendor Credential Desk - Product Requirements Document

## Overview

- **Summary**: A WordPress-native vendor credential and renewal workflow for small organizations. It centralizes vendors, requirement profiles, credential versions, reviewer decisions, account-free vendor uploads, controlled reminder digests, exception reporting, and portable CSV records.
- **Purpose**: Replace the inbox/spreadsheet/document-calendar workflow with an explainable system that shows what is missing or expired, why it needs action, who reviewed it, and what was requested from the vendor.
- **Target Users**: Property managers, contractors/facilities teams, event organizers, and the WordPress agencies supporting them. The initial product is horizontal enough to serve these segments but uses vendor/credential language rather than insurance-coverage adjudication.
- **Commercial model hypothesis**: Free core for a small vendor count; paid annual licences for more vendors, advanced reporting/export, additional profiles/sites, and agency features. Pricing remains unvalidated; suggested tests are $179–$399/year for single organizations and $499+/year for agencies.

## Goals

1. Reduce vendor onboarding friction with one account-free, mobile-friendly checklist and upload link.
2. Prevent reminder spam through consolidation, throttles, duplicate suppression, caps, pause controls, and a complete message log.
3. Make every "needs action" result explainable without reading email histories.
4. Preserve document versions and reviewer decisions as portable audit evidence.
5. Enable low-risk spreadsheet migration and complete data export.
6. Provide local pilot metrics for request-to-upload conversion and message volume.
7. Establish measurable audience validation before expensive AI, CRM, or multi-property development.

## Non-Goals

- No AI/OCR extraction, automatic insurance-limit comparison, endorsement interpretation, or approval decision.
- No claim of guaranteed insurance coverage adequacy, legal compliance, or regulatory certification.
- No native Procore, QuickBooks, Xero, Salesforce, HubSpot, Zapier, Dokan, WooCommerce, or ActiveCampaign integration in the initial release.
- No vendor billing, insurance purchasing, agent account portal, payments, or marketplace.
- No mobile app, GPS attendance, background screening, document e-signature, or full contract lifecycle.
- No multi-tenant SaaS, external telemetry, or mandatory vendor WordPress accounts.
- No full white-label agency console in MVP; multisite/central management is a later upsell.

## Background & Context

The complete source log is in `competitive-audit.md`. The key conclusion is that demand for a WordPress-specific COI product is **not proven**. Closest WordPress plugins are new or very small, with few or no public reviews. A broad "expiry tracker" would also face free functionality including protected uploads, CSV import/export, renewal history, roles, and notification retries.

The product therefore responds to the following evidence map:

| Evidence | Grade | Requirement response |
|---|---|---|
| Verified myCOI review: vendor onboarding was difficult (2023-04-06) | A, single direct review | FR-4, FR-5, FR-11 |
| Verified myCOI review: too many vendor email requests overwhelmed/upset vendors (2023-03-20) | A, single direct review | FR-6, FR-11 |
| Secondary report of weak "why vendors are noncompliant" reporting at TrustLayer | B, competitor-mediated | FR-7 |
| Secondary reports of requirement confusion and unnecessary requests | B/D, needs validation | FR-2, FR-4, FR-7 |
| DocVault drag-drop file attachment defect, fixed in v1.3.8 | A, one adjacent product | FR-3, AC-4 |
| DocVault theme-dependent invisible download button, fixed in v1.3.9 | A, one adjacent product | NFR-4, AC-10 |
| Employee Verification form-integration request unsupported | A, one adjacent request | FR-8 first; native integrations deferred |
| Official cron, SMTP, and private-file limitations in existing trackers | C | FR-6, NFR-5 |
| No verified large audience actively seeking this exact WordPress product | Evidence gap | Section "Audience and Commercial Validation" |

The product must not advertise these features as "proven fixes for all competitors" or claim that complaints about one vendor apply to the whole category.

## Functional Requirements

### FR-1: Vendor directory and ownership

- Administrators and authorized credential managers can create, view, edit, archive, restore, and search vendors.
- Vendor fields: organization/company name, primary contact name, email, phone, optional internal owner, notes, assigned requirement profile, and active/archived state.
- Email is required for active vendors that receive requests and must be validated as a single address in MVP; multiple recipients are deferred.
- Archiving hides a vendor from default work queues without deleting credentials, files, messages, or history.
- Duplicate active vendor email addresses are warned about and prevented during manual creation and CSV import unless an explicit merge path is used.
- Each vendor has a stable portal URL whose access is signed, time-limited, revocable, and tied to that vendor only.

### FR-2: Credential types and requirement profiles

- Authorized users can define credential types such as general liability insurance, workers' compensation, auto insurance, umbrella/excess coverage, business licence, or permit.
- Credential-type settings include name, instructions, active state, and whether an expiry date is required.
- Requirement profiles contain an ordered set of active credential types, for example "Contractor" or "Event Vendor."
- A vendor assigned to a profile is expected to satisfy every type in that profile. Removing a type from a profile affects future evaluation but does not delete historical records.
- Coverage limit, carrier, policy/reference number, issue date, and expiry date are stored as informational metadata only.
- The system never treats a recorded limit or policy text as proof of coverage adequacy.

### FR-3: Credential versions and human review

- For each vendor/credential type, the system retains a sequence of document versions and metadata.
- Administrators can add a record with or without a file to represent migrated/offline evidence; vendor submissions always require a file.
- Reviewers can approve, reject with a required reason, or return a pending record for correction. Rejection messages can include plain-language remediation instructions.
- Every decision records reviewer, timestamp, previous/new state, and optional note.
- Uploading a replacement creates a new version and does not overwrite or delete the prior file or decision history.
- Expiry dates are interpreted in the WordPress site timezone.
- Deleting a credential version is not available in the normal UI; archived records remain retained until an authorized data-retention/uninstall action.

### FR-4: Account-free vendor portal

- A vendor can open its signed link without a WordPress account and see only its own organization, assigned requirements, current status, instructions, rejection reason, and permitted upload/download actions.
- An expired, revoked, invalid, or tampered link shows a generic access-denied/contact-administrator response and exposes no vendor data.
- The portal works on common mobile widths, uses visible labels and status text rather than color alone, and allows PDF/JPG/PNG uploads within the configured size limit.
- A successful upload immediately shows "submitted for review" and creates a pending version; it does not mark the credential approved.
- Vendors can download only files belonging to their own vendor record through an authorized streaming endpoint.
- Opening a portal and completing an upload are recorded as operational events without logging the raw access token.

### FR-5: Request workflow

- Managers can send a document request for all open requirements or selected requirements.
- The request email contains one current signed portal link and a concise checklist of requested items.
- Sending is recorded per vendor with recipient, subject/body or template version, actor, timestamp, delivery acceptance result, and included requirement keys.
- "Request update" is available for missing, rejected, expired, and expiring items. It does not reset review history or create a new credential version.
- Managers can pause and resume automatic reminders per vendor. Manual requests remain possible while paused, with an explicit confirmation if the normal interval has not elapsed.

### FR-6: Controlled reminders and delivery observability

- A daily WordPress scheduled job evaluates eligible vendors; all messages due for the same vendor and run are combined into one digest.
- Default schedule: 30, 14, and 7 days before a required expiry; follow-up for missing/rejected/expired items only after a prior request and at least 14 days since the last vendor message. Settings can be adjusted within safe bounds.
- Automatic communication is subject to a configurable minimum interval of 7 days between vendor messages and a rolling 30-day cap of 4 automatic messages per vendor.
- Each expiry offset and renewal/expiry occurrence is sent at most once. A failed `wp_mail()` call may be retried manually or by a bounded automatic retry; a throttled item is logged as deferred/skipped and is not marked sent.
- The message log distinguishes **accepted by WordPress mail**, **failed**, **skipped/throttled**, and **deferred**. "Accepted" must not be presented as delivered or opened.
- Administrators can send a test email and view cron health, last successful scan, due jobs, and configuration guidance for reliable system cron/SMTP.
- No message body may contain files from other vendors, internal-only notes, or another vendor's metadata.

### FR-7: Explainable exception queue and reports

- The admin dashboard and credential list can filter by vendor, profile, owner, requirement type, review state, expiry range, and exception reason.
- Reason codes are explicit: `missing`, `awaiting_review`, `rejected`, `expired`, `expiring_soon`, `expiry_date_missing`, and `valid`.
- Each row shows vendor, requirement, current version, expiry, reviewer/date where applicable, reason, and next action.
- Overall vendor state uses the precedence defined in "Deterministic status and communication rules."
- Managers can export the currently filtered rows to CSV with formula-injection protection and a timestamp in the filename.
- A vendor audit export includes current requirements and version/review history; private file ZIP export is a later paid feature, not required in MVP.

### FR-8: CSV migration and portability

- A documented CSV template supports vendor fields and optional credential metadata in the same row.
- Import uses upload → validation/preview → explicit confirmation. It reports row-level errors and does not partially import an invalid file without the user choosing to exclude invalid rows.
- Duplicate detection uses normalized active vendor email and, when supplied, vendor external reference. Existing vendors can be matched and updated only according to an explicit create/update choice.
- Imported credential versions are always `pending_review`, even if a spreadsheet says "valid" or "approved"; the administrator must review evidence before approval.
- Imports are batched to avoid unbounded memory use; the initial UI limit is 1,000 rows and 2 MB per file.
- Full current-record CSV export and vendor audit-history CSV export are available. The data dictionary explains statuses and dates.

### FR-9: Roles, privacy, retention, and uninstall

- On activation, the plugin creates a "Credential Manager" role with scoped capabilities for vendor/credential operations but not general WordPress settings. Administrators retain full access.
- Sensitive settings and destructive actions require a separate `manage_vendor_credentials` capability; nonce checks and server-side authorization apply to every action.
- Private files are not directly accessible by guessing a WordPress upload URL. Files are stored with randomized names and denied direct web access where server rules support it; downloads stream through authorization checks.
- The plugin integrates with WordPress personal-data export/erasure tools for vendor contact records, while preserving records that an administrator marks as legally/operationally retained.
- Deactivation leaves all data and files intact. Uninstall removes data only when the administrator has explicitly enabled the deletion option; default is preservation.
- No external tracking, telemetry, fonts, CDN scripts, or insurance-document transmission to third parties.

### FR-10: Pilot activity metrics

- The plugin displays local last-30-day counts for portal requests sent, portal opens, successful uploads, and upload rate where a request can be associated with the subsequent vendor event.
- It displays automatic messages sent, throttled/skipped messages, failed sends, and messages per vendor for the selected period.
- Metrics include denominators and a clear statement that WordPress mail acceptance is not delivery. No conversion or revenue claim is inferred from incomplete tracking.
- Data used for these metrics stays in WordPress and can be erased with vendor activity data.

### FR-11: Guided setup and differentiation clarity

- First-run setup provides a three-step checklist: add/import vendors, choose a requirement profile, send the first portal request.
- Empty states explain the next action in plain language and avoid insurance/legal guarantees.
- The vendor portal states exactly which items are outstanding and what changes are needed. Internal notes are never exposed.
- The admin help distinguishes "pending review," "approved by your team," and "coverage verified" terminology; the product uses "approved record" rather than certifying coverage.

## Non-Functional Requirements

- **NFR-1 Security**: All admin and portal inputs are sanitized/validated; output is escaped; capabilities and signed tokens are checked on every request; uploads use extension, MIME, size, and randomized-name checks; CSRF protection is present; no direct path traversal or arbitrary file deletion.
- **NFR-2 Compatibility**: Target WordPress 6.5+ and PHP 7.4+, using WordPress-supported APIs and avoiding PHP 8-only syntax. Work with the current supported WordPress release at implementation time and both block and classic admin environments where applicable. No page-builder dependency.
- **NFR-3 Performance**: Standard vendor/credential list queries use indexes and pagination; daily reminders are batched; CSV imports are bounded; no unbounded full-table scan on every admin page or frontend request.
- **NFR-4 Accessibility and responsive UI**: Admin and portal interfaces meet WCAG 2.2 AA basics: semantic labels, keyboard operation, visible focus, sufficient contrast, non-color status cues, meaningful errors, and responsive layouts.
- **NFR-5 Reliability**: Activation is idempotent and schema upgrades are versioned. Scheduled jobs are locked against overlap, recover after interruption, and record failures. File writes and database saves avoid reporting success when either fails.
- **NFR-6 Internationalization and maintainability**: All user-facing strings use a text domain; dates use WordPress timezone/format helpers; code is organized into focused classes/includes with a single source of truth for status and reminder eligibility; no minified source without editable source.
- **NFR-7 Privacy**: Tokens are never logged raw, internal notes are capability-protected, exported CSV is injection-safe, and no document content is sent to an external service.
- **NFR-8 Testability**: Status precedence, duplicate detection, CSV normalization, reminder eligibility/throttles, and token validation have repeatable automated tests or executable integration checks. Critical portal and upload flows have browser-level verification.

## Constraints

- **Technical**: The workspace is empty and has no local PHP/Composer/MySQL command. Node.js and Git are available; Docker exists but the daemon did not respond promptly during research. Implementation must use an available WordPress runtime, such as WordPress Playground, or document an environment blocker rather than claiming unrun tests passed.
- **Business**: The product cannot assume an existing audience or customer list. No competitor name may be used to imply endorsement or migration compatibility without verification. Pricing and vendor-tier packaging remain experiments.
- **Legal/regulatory**: Insurance and privacy obligations vary by jurisdiction. The software provides organization and human-review workflows, not legal advice, coverage verification, or guaranteed compliance.
- **Dependencies**: WordPress core APIs, cron, `wp_mail()`, the host filesystem, and available SMTP configuration. No paid third-party dependency is required for MVP operation.

## Assumptions

- The initial buyer is a small organization with roughly 10–200 active vendors, not an enterprise with custom insurance-review teams.
- Vendors can receive email and use a mobile browser; requiring a WordPress account would reduce participation.
- A requirement profile can initially be assigned directly to one vendor. Property/project-specific matrices are deferred until pilot demand proves necessary.
- One primary vendor email per organization is sufficient for MVP; agents and multiple contacts are later.
- Manual entry of policy metadata is acceptable until customers explicitly request OCR.
- Annual pricing is preferable for ongoing reminders and support, while paid setup/migration can be a separate service.

## Deterministic Status and Communication Rules

These definitions freeze ambiguous behavior before implementation:

1. **Current version**: For each vendor/credential type, only the newest version by `version_number` is current. Older versions remain immutable history.
2. **Requirement state precedence**, evaluated for every type in the assigned active profile:
   - `missing`: no credential record exists.
   - `rejected`: the current version was rejected.
   - `pending`: the current version is awaiting review.
   - `expiry_date_missing`: the current approved record requires an expiry date but has none.
   - `expired`: the current approved record has an expiry date before today.
   - `expiring_soon`: the current approved record expires today through the configured threshold, inclusive of today only when not already expired.
   - `valid`: the current approved record has a future expiry beyond the threshold, or no expiry is required and absent.
3. A pending or rejected record is **never** treated as approved merely because it contains future dates or a high coverage limit.
4. A vendor has action required if any requirement is `missing`, `rejected`, `expired`, or `expiry_date_missing`. It is pending review if none of those states exists but any requirement is `pending`. It is expiring if no hard action/pending state exists but any requirement is `expiring_soon`. Otherwise it is `valid`.
5. Archived vendors and inactive credential types are excluded from default queues and automatic communication. Historical exports still include them when explicitly requested.
6. **Automatic message eligibility** is evaluated per requirement, but delivery is grouped per vendor. The same vendor receives at most one automatic digest for a scheduled run.
7. A scheduled reminder requires a valid current portal URL and at least one included open requirement. It is suppressed if vendor reminders are paused, the rolling interval/cap blocks it, or the exact dedupe key was already accepted.
8. A failed send does not consume the dedupe key. An accepted send consumes it even if actual SMTP delivery later fails; the UI must retain that distinction.
9. Manual requests are separate from automatic expiry-offset dedupe but are logged and included in interval reporting. They require explicit confirmation when sent inside the minimum interval.
10. Portal access authorization is based solely on a valid signed token and vendor ID. A token never grants administrator access or access to another vendor, even if its other parameters are altered.

## Acceptance Criteria

### AC-1: Vendor and requirement administration

- **Type**: `rule`
- **Given**: An authorized credential manager and at least two credential types/profiles.
- **When**: The manager creates/edits/searches/archives a vendor, assigns a profile, and changes that profile's requirements.
- **Then**: Valid values persist, invalid email is rejected, duplicate active email is prevented, archived vendors leave default queues, and historical credential data remains.
- **Pass Condition**: Executable integration checks cover create/read/update/archive/search and duplicate/invalid input; unauthorized users receive a denied response.
- **Evidence**: Test output and admin screenshots or DOM assertions.

### AC-2: Versioned review lifecycle

- **Type**: `rule`
- **Given**: A vendor with a required credential and an uploaded current version.
- **When**: A reviewer rejects with a reason, the vendor uploads a replacement, and the reviewer approves it.
- **Then**: Both versions, metadata, actor/time decisions, and rejection reason remain retrievable; only the newest version drives current state; approval is explicitly recorded.
- **Pass Condition**: Integration assertions verify version numbers, immutable old file/decision history, current-state transitions, and required rejection reason.
- **Evidence**: Test output plus audit-history export or screen evidence.

### AC-3: Protected upload persistence and download authorization

- **Type**: `rule`
- **Given**: PDF, JPG, PNG, executable/disguised files, oversized files, and path-traversal filenames.
- **When**: Files are uploaded through admin and vendor paths and later downloaded by authorized/unauthorized parties.
- **Then**: Allowed files persist after the complete request; invalid files are rejected; stored names are randomized; direct guessed URLs cannot expose files; only the owning vendor or authorized manager can download them; responses use attachment/nosniff headers.
- **Pass Condition**: Security and upload tests pass for MIME/extension/size, post-save persistence, traversal, direct access, cross-vendor access, and unauthorized admin access.
- **Evidence**: Automated test output, HTTP status/header checks, and storage-location inspection.

### AC-4: Portal isolation and submission state

- **Type**: `rule`
- **Given**: Two vendors and valid, expired, revoked, invalid, and tampered portal links.
- **When**: Each link is opened and upload/download actions are attempted.
- **Then**: Only the valid unexpired unrevoked link shows its own vendor checklist; invalid links reveal no data; a vendor cannot access another vendor by changing IDs; successful upload remains pending and shows the correct confirmation.
- **Pass Condition**: Browser/integration tests verify every token state and cross-tenant object authorization, including POST actions, not only page rendering.
- **Evidence**: Test output and mobile/desktop portal screenshots.

### AC-5: Deterministic exception states and explanations

- **Type**: `rule`
- **Given**: Fixtures representing missing, rejected, pending, approved with missing expiry, expired, expiring today/soon, valid, and no-expiry-required records.
- **When**: Status evaluation and vendor overall-state aggregation run.
- **Then**: Every result exactly matches the precedence rules, and each exception row includes a reason and next action.
- **Pass Condition**: A table-driven test covers every state, timezone boundary, newest-version precedence, and overall vendor precedence with 100% of listed branches asserted.
- **Evidence**: Test result matrix.

### AC-6: Reminder consolidation, throttling, dedupe, and delivery status

- **Type**: `rule`
- **Given**: One vendor with multiple due requirements, a second paused vendor, a failing mail transport, and existing recent sends.
- **When**: The daily reminder job runs repeatedly, including after a successful/failed send and a throttle period.
- **Then**: Due items for the first vendor form one message; paused vendors receive nothing; duplicates are not sent; interval/cap rules are enforced; failed sends remain retryable and do not consume dedupe; accepted/failed/skipped/deferred states are distinguishable and logged.
- **Pass Condition**: Time-controlled tests verify grouping, once-per-offset/expiry occurrence, rolling interval/cap, lock/overlap behavior, failure retry, and no raw token in logs.
- **Evidence**: Test output and message-log assertions.

### AC-7: Exception filtering and safe CSV export

- **Type**: `rule`
- **Given**: Vendors/credentials across all states and values beginning with `=`, `+`, `-`, or `@`.
- **When**: A manager filters by reason/profile/expiry and exports current rows and audit history.
- **Then**: Exported rows match the filter, include reason/next action, use correct dates, and dangerous spreadsheet prefixes are neutralized; unauthorized export is denied.
- **Pass Condition**: Integration tests compare expected row IDs to exported CSV and verify formula-injection handling, escaping, and capability checks.
- **Evidence**: Test output and sample sanitized CSV.

### AC-8: CSV preview, validation, and migration

- **Type**: `rule`
- **Given**: A valid template, duplicate emails, invalid dates, unknown profiles, malformed rows, and more than one batch.
- **When**: A manager uploads, previews, corrects/excludes errors, confirms import, and exports the result.
- **Then**: No data is written before explicit confirmation; row-level errors are precise; duplicates follow the selected create/update mode; imported credentials remain pending; row counts and export data reconcile.
- **Pass Condition**: Integration tests cover all listed cases and a multi-batch import within the 1,000-row limit.
- **Evidence**: Test output, preview/confirmation screenshots, and row-count reconciliation.

### AC-9: Security, privacy, and data preservation

- **Type**: `rule`
- **Given**: Unauthenticated users, subscribers, credential managers, administrators, and a privacy export/erasure request.
- **When**: They exercise admin pages, AJAX/POST actions, settings, file downloads, export, deactivation, and uninstall.
- **Then**: Capabilities/nonces/output escaping are enforced; internal notes stay private; deactivation preserves data; uninstall deletes only after explicit opt-in; privacy tools behave as documented; no external requests or telemetry occur.
- **Pass Condition**: Authorization matrix and data-lifecycle tests pass; static scan reports no unsanitized direct output or dangerous SQL/file operation in tested paths.
- **Evidence**: Test output, static review notes, and uninstall/preservation check.

### AC-10: Accessible, responsive, theme-independent interfaces

- **Type**: `rubric`
- **Dimension**: Usability and accessibility of manager and vendor workflows.
- **Scale**: 1–5
- **Anchors**: 1 = unusable on mobile or keyboard, invisible controls, or status conveyed by color only; 3 = functional but with inconsistent labels, spacing, or minor contrast/focus issues; 5 = clear task hierarchy, keyboard-complete flows, visible focus, explicit status text, readable contrast, responsive layouts, and no dependence on theme link/button colors.
- **Pass Threshold**: ≥4
- **Evidence**: Automated accessibility scan plus manual keyboard and 360px/768px/1280px checks on a default WordPress theme; screenshots and findings resolved.

### AC-11: Setup clarity and evidence-led positioning

- **Type**: `rubric`
- **Dimension**: A new manager's ability to understand the product and complete first value without documentation or developer help.
- **Scale**: 1–5
- **Anchors**: 1 = generic document list with unclear compliance terminology and no next step; 3 = can create a vendor but needs help with profiles, portal requests, or review states; 5 = guided empty states lead from import/create to profile to first request, and all status/approval language avoids coverage guarantees.
- **Pass Threshold**: ≥4
- **Evidence**: Five-scripted-task pilot or usability session record; first-run screenshots and wording review against P1–P4.

### AC-12: Pilot activity and cron health measurement

- **Type**: `rule`
- **Given**: Seeded requests, portal opens, uploads, accepted/failed sends, and throttled events over a known period.
- **When**: A manager views the activity dashboard and cron-health panel.
- **Then**: Counts and denominators reconcile with the underlying event records for the selected period; mail acceptance wording is explicit; last scan and scheduler health are visible; no raw tokens or unnecessary personal data appear.
- **Pass Condition**: Integration tests calculate expected metrics from fixtures and compare displayed/exported values; cron-stale state is testable.
- **Evidence**: Test output and dashboard screenshot.

### AC-13: Release integrity and reproducible verification

- **Type**: `rule`
- **Given**: The plugin source at the approved release candidate and a clean WordPress test instance.
- **When**: The plugin is packaged and installed from the generated ZIP.
- **Then**: Required files are present, no development-only secrets or customer data are included, activation has no fatal error, version/schema match, and the primary create → request → upload → review → export flow passes from the installed package.
- **Pass Condition**: Clean-install smoke test passes and package checksum/file list is recorded.
- **Evidence**: Command output, ZIP listing/checksum, and E2E result.

## Audience and Commercial Validation Gates

These are business validation metrics, not claims that software itself proves product-market fit. Baselines are currently unmeasured.

| Metric | Target and deadline |
|---|---|
| Qualified interviews with people who manage vendor credentials or build that workflow for clients | 12 within 6 weeks; at least 8 currently use spreadsheets/inboxes/calendars; at least 6 report a recent P1–P4 incident |
| High-intent reach from WordPress COI/credential, migration, alternative, and comparison content | 100 qualified sessions within the first 4 weeks of launch content; 15 demo/pilot starts |
| Activation | At least 40% of first 20 qualified installations create a vendor and first request/credential within 7 days |
| Vendor upload participation | At least 50% of tracked pilot requests produce an upload within 14 days, with sample size shown |
| Communication restraint | No duplicate automated sends in tests; pilot median ≤2 automatic messages per credential cycle unless manually requested; zero spam complaints |
| Exception usefulness | At least 4 of 5 pilot managers identify why a vendor needs action and the next step unaided; task rating ≥4/5 |
| Migration demand | At least 3 migration requests among first 10 pilots and 2 completed sanitized trial imports |
| Recurring use | At least 50% of activated pilots with eligible renewals perform a review, renewal, or reminder run in the following month |
| Willingness to pay | At least 3 paid pilot commitments before expanding OCR/CRM/multi-property development |

Stop/revise conditions: fewer than 5 qualified interviews after targeted outreach; low activation after guided onboarding; low vendor participation; or fewer than 3 paid commitments after 10 qualified pilots. In those cases, revisit buyer, channel, and workflow before adding features.

## Open Questions

- [ ] Which first vertical segment provides the best pilot access: property managers, general contractors, or event venues? Default for implementation: neutral vendor types and wording, with contractor/event starter profiles selectable during setup.
- [ ] Will buyers pay for a per-vendor tier, a flat site licence, or managed multi-property licensing? Default for experimentation: annual site tiers by active vendor count, with migration as a separate service.
- [ ] Do pilot buyers require multiple vendor contacts or agent recipients? Default: one primary vendor email in MVP; add only after repeated requests.
- [ ] Is project/property-specific requirement assignment essential in the first paid deployment? Default: direct vendor profile only; use an optional internal grouping field if it does not add project hierarchy complexity.
