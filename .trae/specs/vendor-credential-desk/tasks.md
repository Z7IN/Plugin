# Vendor Credential Desk - Implementation Plan

## Task 1: Establish plugin foundation and executable WordPress test runtime

- **Status**: `completed`
- **Priority**: high
- **Depends On**: None
- **Completion Evidence**:
  - Installable bootstrap, autoloader, activation/schema infrastructure, and Playwright/Playground runtime established.
  - Clean Blueprint install passed; smoke verifies 11 tables, DB version, manager role, and starter profiles.
- **Description**:
  - Create the installable plugin bootstrap, constants, autoloader, text domain, directory structure, and versioned activation/schema infrastructure.
  - Add development-only test tooling outside the distributable plugin payload. Prefer WordPress Playground/PHP-WASM because native PHP, Composer, and MySQL are absent; use another available local WordPress runtime only if needed.
  - Establish a clean test site, administrator/manager/subscriber fixtures, and a repeatable command for PHP test scripts and browser E2E.
  - Verify whether Docker is usable; do not wait indefinitely for an unresponsive daemon.
- **Acceptance Criteria Addressed**: AC-9, AC-13, NFR-2, NFR-3, NFR-6
- **Test Requirements**:
  - `rule` TR-1.1: The plugin ZIP/install directory has a valid main header and activates without fatal error on the selected WordPress 6.5+ compatible runtime; evidence is command output and site-health/active-plugins assertion.
  - `rule` TR-1.2: The test runner executes a trivial PHP assertion inside or against WordPress and reports nonzero on intentional failure; evidence is passing and failing command output.
  - `rule` TR-1.3: Activation creates versioned schema/options idempotently across two activations; evidence is schema-version and table/index assertions.
- **Notes**: No test result may be claimed if the runtime cannot start. If all execution options are blocked, record `blocked` with the exact missing dependency and continue only with static work that does not require claiming verification.

## Task 2: Implement schema, roles, capabilities, and settings

- **Status**: `completed`
- **Priority**: high
- **Depends On**: Task 1
- **Completion Evidence**:
  - Schema/role/settings smoke and authorization regressions pass on PHP 8.2 and PHP 7.4.
- **Description**:
  - Create normalized tables for vendors, profiles, profile requirements, credential types, credential versions, review events, portal tokens, message events, and activity events.
  - Add indexes for vendor email, profile, requirement/current version, expiry, token hash, dedupe key, and scheduled processing.
  - Implement the Credential Manager role and scoped capabilities; defaults for reminder windows, threshold, interval/cap, upload limits, sender identity, and data deletion.
  - Implement settings validation and preserve data on deactivation.
- **Acceptance Criteria Addressed**: AC-1, AC-6, AC-9, AC-12, NFR-1, NFR-3, NFR-5
- **Test Requirements**:
  - `rule` TR-2.1: Fresh install and simulated schema upgrade produce the expected tables, columns, indexes, and capability mappings; evidence is schema assertions.
  - `rule` TR-2.2: Administrators may update settings, credential managers may operate records but not change sensitive settings, and subscribers are denied; evidence is role/action matrix output.
  - `rule` TR-2.3: Invalid reminder, upload, and retention settings are rejected or normalized to documented safe bounds; evidence is table-driven settings tests.

## Task 3: Build the deterministic credential status and eligibility engine

- **Status**: `completed`
- **Priority**: high
- **Depends On**: Task 2
- **Completion Evidence**:
  - `status.php`: 48 checks, 0 failures covering every state, boundaries, precedence, and lifecycle.
- **Description**:
  - Implement a single source of truth for current-version selection, requirement-state precedence, overall vendor aggregation, timezone-safe expiry calculations, next actions, and default profile seeding.
  - Implement pure/testable reminder eligibility helpers for due offsets, missing/rejected follow-up, pause state, minimum interval, rolling cap, and dedupe keys.
- **Acceptance Criteria Addressed**: AC-5, AC-6, NFR-6
- **Test Requirements**:
  - `rule` TR-3.1: A table-driven matrix covers every state, today/tomorrow/threshold boundaries, no-expiry requirements, pending/rejected future-dated records, newest-version precedence, archived/inactive exclusions, and overall vendor precedence; all assertions pass.
  - `rule` TR-3.2: Time-controlled eligibility tests cover each default reminder offset, once-per-expiry occurrence, follow-up interval, pause, 7-day minimum interval, 4-per-30-day cap, and failed-send retry semantics; evidence is test output.

## Task 4: Implement vendor, profile, credential, and review administration

- **Status**: `completed`
- **Completion Evidence**: Admin workflow implemented; R1/R2 regressions and live nonempty vendor detail/list smoke passed.
- **Priority**: high
- **Depends On**: Task 3
- **Description**:
  - Build searchable/paginated vendor list and edit screens, archive/restore actions, profile assignment, and duplicate email prevention.
  - Build credential type and requirement-profile management with ordering and instructions.
  - Build vendor detail view with requirements, current status, metadata, upload/add-record forms, review actions, rejection reason, and immutable version/review history.
  - Add admin notices and accessible form validation; use nonces, capability checks, prepared queries, and escaped output.
- **Acceptance Criteria Addressed**: AC-1, AC-2, AC-5, AC-9, AC-11, NFR-1, NFR-3, NFR-6
- **Test Requirements**:
  - `rule` TR-4.1: Integration checks cover create/read/update/search/archive/restore, invalid email, duplicate email, profile assignment, and preservation after archive; all pass.
  - `rule` TR-4.2: Review tests verify required rejection reason, approve/reject/pending transitions, actor/timestamp, immutable prior versions, and current-state updates; all pass.
  - `rule` TR-4.3: Every tested write action rejects missing/invalid nonce, insufficient capability, and cross-vendor object IDs; evidence is authorization test output.
  - `rubric` TR-4.4: Admin information hierarchy and validation clarity; scale 1–5; anchors 1 = unusable forms or ambiguous state, 3 = functional but inconsistent, 5 = clear vendor/requirement hierarchy, inline errors, and obvious next action; threshold ≥4; evidence is browser screenshots and task walkthrough.

## Task 5: Implement private file storage, validation, streaming, and tokenized vendor access

- **Status**: `completed`
- **Completion Evidence**: 17 file/token checks pass; valid portal and invalid-token 403 verified live.
- **Priority**: high
- **Depends On**: Task 4
- **Description**:
  - Add randomized private storage outside direct public access where possible, extension/MIME/size validation, safe temporary handling, and atomic database/file finalization.
  - Implement signed, hashed, expiring, revocable vendor tokens with vendor binding and replay-safe revocation.
  - Build authorized file-download endpoint with owner/manager checks and security headers.
  - Build the account-free vendor checklist, request details, upload form, rejection explanation, and own-file download list.
  - Record portal open/upload activity without raw token logging.
- **Acceptance Criteria Addressed**: AC-3, AC-4, AC-9, AC-10, NFR-1, NFR-4, NFR-7
- **Test Requirements**:
  - `rule` TR-5.1: Upload tests cover allowed PDF/JPG/PNG, spoofed MIME/extension, executable content, oversized files, traversal names, and persistence after the complete request; all expected accepts/rejects pass.
  - `rule` TR-5.2: Download tests verify randomized storage, no direct public-file exposure in the test environment, path traversal resistance, attachment/nosniff headers, cross-vendor denial, and manager authorization.
  - `rule` TR-5.3: Token tests cover valid/expired/revoked/tampered/wrong-vendor tokens for page, upload, and download actions; invalid responses contain no vendor data and no raw token is logged.
  - `rubric` TR-5.4: Mobile vendor-portal clarity; scale 1–5; anchors 1 = cannot identify or correct outstanding items on a phone, 3 = upload works but instructions/status are unclear, 5 = one checklist shows requested items, exact correction reason, upload progress/success, and safe downloads; threshold ≥4; evidence is 360px/768px browser walkthrough.

## Task 6: Implement request sending and controlled reminder processing

- **Status**: `completed`
- **Completion Evidence**: Reminder 15/15, reliability 11/11, and R2/R3 19/19 pass; review R5 accepted final claim/timezone fixes.
- **Priority**: high
- **Depends On**: Task 5
- **Description**:
  - Build selected/all-open request action, email template with one current portal link, manual-send confirmation for short intervals, and per-vendor pause/resume.
  - Implement batched scheduled job with lock, health timestamps, consolidated digest, dedupe, interval/cap enforcement, failure retry, and detailed message/activity records.
  - Add message-log filters and status labels for accepted/failed/skipped/deferred, plus test email and cron/SMTP guidance.
- **Acceptance Criteria Addressed**: AC-6, AC-12, NFR-3, NFR-5, NFR-7
- **Test Requirements**:
  - `rule` TR-6.1: Mail-transport fixtures verify one digest per vendor/run, no cross-vendor data, correct checklist/link, manual request logging, pause behavior, and no duplicate offset/expiry sends over repeated runs.
  - `rule` TR-6.2: Time-controlled tests verify rolling interval/cap, skipped/deferred logging, failed-send retry without consuming dedupe, accepted-versus-delivered wording, and concurrent-job lock behavior.
  - `rule` TR-6.3: A stale/missing cron state and failed last scan are visible to managers; test-email action is capability-protected and records outcome; evidence is integration/browser assertions.

## Task 7: Build exception dashboard, filtered queues, and audit history

- **Status**: `completed`
- **Completion Evidence**: Queue/filter regressions pass; live Exceptions page exposes reason/profile/type/owner/review/date filters and audit history renders.
- **Priority**: high
- **Depends On**: Task 4
- **Description**:
  - Implement dashboard counts and vendor/credential queues with reason codes, next action, current version, expiry, reviewer, owner, and direct links.
  - Add all specified filters and pagination, including profile/owner/reason/expiry/search.
  - Add vendor audit-history view with requirement, version, decision, message, and portal event timeline while hiding internal notes from vendor API/render paths.
- **Acceptance Criteria Addressed**: AC-5, AC-7, AC-11, NFR-3, NFR-6
- **Test Requirements**:
  - `rule` TR-7.1: For a seeded fixture set, every reason-code count and filtered row-ID list matches the status engine; pagination preserves filters and no unbounded query is used.
  - `rule` TR-7.2: Audit timeline shows all versions/review/message events in stable order, and vendor rendering excludes internal-only notes/events; evidence is integration and rendered-output assertions.
  - `rubric` TR-7.3: Exception explainability; scale 1–5; anchors 1 = only a generic noncompliant label, 3 = reason shown but next action requires searching, 5 = manager sees reason, evidence/version, owner, expiry, and next action in one row/detail flow; threshold ≥4; evidence is scripted task walkthrough.

## Task 8: Implement safe CSV import and current/audit exports

- **Status**: `completed`
- **Completion Evidence**: CSV 13/13 and export-privacy 11/11 pass, including preview, duplicates, formula protection, filters, and audit metadata.
- **Priority**: medium
- **Depends On**: Task 4
- **Description**:
  - Provide a documented CSV template, normalization for email/date/status metadata, preview and row-level errors, duplicate detection, and create/update choice.
  - Implement confirmed batched import with all-or-nothing validation for invalid rows or explicit exclusion of invalid rows; imported credentials remain pending.
  - Implement filtered current-record export and vendor audit-history export with CSV formula-injection protection.
- **Acceptance Criteria Addressed**: AC-7, AC-8, AC-9, NFR-1, NFR-3, NFR-7
- **Test Requirements**:
  - `rule` TR-8.1: Import tests prove zero writes before confirmation, valid creation, matched update mode, duplicate detection, invalid dates/profiles/emails, row-level messages, 1,000-row/2MB limits, and pending state for imported credentials.
  - `rule` TR-8.2: Export tests compare filtered row IDs and audit history to source fixtures, verify UTF-8/date formatting, formula-injection neutralization, filename timestamp, and denial for unauthorized users.
  - `rule` TR-8.3: Multi-batch import stays within bounded memory/time for the supported row limit and produces reconciled success/error counts; evidence is test output with peak-memory or query-count observations.

## Task 9: Implement pilot activity metrics and privacy/data lifecycle tools

- **Status**: `completed`
- **Completion Evidence**: Metrics, duplicate-email privacy processing, holds, activity/message export, and preservation defaults covered by R1/R2 and export-privacy suites.
- **Priority**: medium
- **Depends On**: Task 6, Task 7
- **Description**:
  - Add local 30-day request/open/upload/message aggregates with denominators and selected-period filtering.
  - Integrate WordPress personal-data export/erasure for vendor contact/activity records with the documented retention flag.
  - Implement explicit uninstall opt-in and preservation defaults; verify no external requests or telemetry.
  - Add retention-safe cleanup for expired portal tokens and old transient state without deleting credential history by default.
- **Acceptance Criteria Addressed**: AC-9, AC-12, NFR-5, NFR-7
- **Test Requirements**:
  - `rule` TR-9.1: Metric fixtures reconcile request, unique portal-open, successful-upload, accepted/failed/skipped message counts and denominators; dashboard states mail acceptance is not delivery.
  - `rule` TR-9.2: Privacy export contains expected vendor data and erasure/anonymization follows retention choice; raw tokens and internal secrets are absent.
  - `rule` TR-9.3: Deactivation/reactivation preserves all tables/files; simulated uninstall without opt-in preserves them and explicit opt-in removes only plugin-owned data; no external host is contacted during normal operation.

## Task 10: Complete guided setup, responsive styling, accessibility, and i18n

- **Status**: `completed`
- **Completion Evidence**: Setup/empty states, scoped responsive CSS, non-color status labels, and translation wrappers present; browser review scored bounded usability pass 4/5. Full WCAG audit remains external.
- **Priority**: medium
- **Depends On**: Task 5, Task 7
- **Description**:
  - Add first-run checklist, starter vendor-type profiles, empty states, contextual help, test-email link, and plain-language approval/coverage terminology.
  - Apply scoped admin/portal CSS with explicit colors, focus-visible states, responsive layouts, reduced-motion support where relevant, and non-color status cues.
  - Run keyboard, screen-reader-oriented label, automated accessibility, and contrast checks; add translation wrappers and a text-domain load path.
- **Acceptance Criteria Addressed**: AC-10, AC-11, NFR-2, NFR-4, NFR-6
- **Test Requirements**:
  - `rule` TR-10.1: Automated accessibility scans of vendor list, vendor detail, settings, and portal report no critical/serious violations; all form fields have labels and interactive controls are keyboard reachable.
  - `rule` TR-10.2: At 360px, 768px, and 1280px on a default WordPress theme, no horizontal page overflow or hidden primary action occurs; buttons remain identifiable when theme link colors differ; evidence is screenshots/browser assertions.
  - `rubric` TR-10.3: First-run time-to-value and wording; scale 1–5 using AC-11 anchors; threshold ≥4; evidence is five-task walkthrough and review against P1–P4.

## Task 11: Execute full security and compatibility verification

- **Status**: `completed`
- **Completion Evidence**: Independent R1–R5 reviews resolved all actionable findings; PHP 7.4/WP 6.5 and 8.2/current WP tests pass. R6–R8 added direct/HTTP role and representative CSRF coverage. MySQL, real SMTP, true concurrency/load, and an exhaustive every-write-route invalid-nonce/cross-vendor matrix remain external deployment checks.
- **Priority**: high
- **Depends On**: Task 8, Task 9, Task 10
- **Description**:
  - Run the complete authorization matrix, escaping/SQL/file-upload review, CSRF checks, token review, and PHP 7.4 syntax compatibility check.
  - Test current supported WordPress plus the declared minimum where runtime permits; verify HPOS is irrelevant unless WooCommerce is present and do not claim WooCommerce integration.
  - Resolve all high-severity findings and document any environment-tested limitations.
- **Acceptance Criteria Addressed**: AC-3, AC-4, AC-9, NFR-1, NFR-2, NFR-5
- **Test Requirements**:
  - `rule` TR-11.1: Every admin/AJAX/POST/download route is mapped to a capability or token check and CSRF strategy; automated unauthorized tests pass for anonymous, subscriber, manager, and administrator roles.
  - `rule` TR-11.2: Static PHP syntax checks pass for all plugin files and no PHP 8-only constructs are found; tested WordPress/PHP combinations and any unavailable combination are explicitly recorded.
  - `rule` TR-11.3: No high/critical actionable security finding remains; medium/low advisories are documented with rationale or remediation; evidence is review log and regression tests.

## Task 12: Build release package and run clean-install end-to-end acceptance

- **Status**: `completed`
- **Completion Evidence**: Final ZIP has 28 source-identical entries and SHA256 `02F7414F78403A40F5A042A13143F96E6EDC3336A68FCEB27284082107F951D2`; clean Blueprint install passed. Live nonempty admin/portal smoke completed.
- **Priority**: high
- **Depends On**: Task 11
- **Description**:
  - Add concise administrator/vendor usage guidance inside the plugin and a distribution file list excluding tests, node modules, local credentials, and research artifacts.
  - Generate the installable ZIP, checksum, and version metadata; install it into a clean WordPress instance.
  - Run the complete flow: setup → CSV or manual vendor → profile → request → mobile upload → rejection → replacement → approval → exception filter → CSV export → reminder log → deactivation preservation.
  - Record audience-instrumentation events only as local product metrics; do not add remote tracking.
- **Acceptance Criteria Addressed**: AC-1 through AC-13, especially AC-13
- **Test Requirements**:
  - `rule` TR-12.1: Clean ZIP installation activates without fatal errors, schema version matches, no forbidden development files/secrets are present, and checksum/file list is recorded.
  - `rule` TR-12.2: The complete installed-package E2E flow passes on desktop and mobile viewports, including rejection/replacement and filtered CSV export; evidence is browser trace, screenshots, and exported fixture.
  - `rule` TR-12.3: Every AC has linked self-verification evidence in this file; any untested environment or unresolved limitation is explicitly listed rather than silently marked passed.
  - `rubric` TR-12.4: Product coherence against the evidence map; scale 1–5; anchors 1 = generic document tracker with no P1/P2 response, 3 = portal and reminders work but differentiation is not obvious, 5 = one vendor checklist, controlled digests, explainable exceptions, versioned review, and migration/export form a coherent superior workflow; threshold ≥4; evidence is independent reviewer walkthrough and `competitive-audit.md` traceability.

## Issue I-1: Fix nonempty admin rendering and vendor update integrity

- **Status**: `completed`
- **Priority**: high
- **Depends On**: Task 12
- **Discovered By**: Review R1, findings 1–3 and 16–18
- **Completion Evidence**:
  - `regression-r1.php`: 17 checks, 0 failures on PHP 8.2/current WP and PHP 7.4/WP 6.5.
  - Nonempty vendor/message/detail templates render; pause/owner/notes/hold/reference preserved; archive UI and profile-type validation added.
- **Description**:
  - Define repository for message-log and vendor-detail templates in every state.
  - Preserve pause, owner, notes, retention, and portal state on ordinary and CSV updates.
  - Add archive/restore UI and validate record type belongs to the assigned profile.
- **Acceptance Criteria Addressed**: AC-1, AC-2, AC-9
- **Test Requirements**:
  - `rule` TR-I-1.1: Render every admin screen with zero and multiple vendors, messages, and versions; no fatal or undefined required variable.
  - `rule` TR-I-1.2: Ordinary edit and CSV update preserve omitted pause/owner/notes/retention fields; archive/restore UI works.
  - `rule` TR-I-1.3: Admin add-record rejects a type outside the vendor profile.

## Issue I-2: Repair downloads, current-only review, and duplicate matching

- **Status**: `completed`
- **Completion Evidence**:
  - `regression-r1.php` verifies historical review rejection/immutability and active duplicate/external-reference behavior.
  - Admin download nonce names now match; file/token suite passes 17 checks.
- **Priority**: high
- **Depends On**: Task 12
- **Discovered By**: Review R1, findings 5–7
- **Description**:
  - Match admin download nonce generation/verification.
  - Require reviewed version to be current and preserve prior decision history without overwrite.
  - Make active duplicate detection independent of oldest archived row and implement deterministic external-reference matching.
- **Acceptance Criteria Addressed**: AC-1, AC-2, AC-3, AC-9
- **Test Requirements**:
  - `rule` TR-I-2.1: Valid admin download streams file; invalid nonce and unauthorized role are denied.
  - `rule` TR-I-2.2: Historical version review is rejected; current review appends events and old decision fields remain unchanged.
  - `rule` TR-I-2.3: Archived oldest duplicate cannot bypass active email detection; external reference update matching works.

## Issue I-3: Repair request retry, confirmation, locking, and message audit

- **Status**: `completed`
- **Completion Evidence**:
  - Reminder suite 15/15, reliability 11/11, R1 17/17, R2 12/12.
  - Missing-item retry, server-side interval confirmation, atomic claims, recipient/template audit, and deferred status covered. True concurrent worker load remains an operational test gap.
- **Priority**: high
- **Depends On**: Task 12
- **Discovered By**: Review R1, findings 4, 13–15 and 17
- **Description**:
  - Rebuild retry requirements from profile and original type IDs; record only included items.
  - Require server-side confirmation for manual resend within interval and honor vendor filter.
  - Use atomic per-run/per-vendor claims before mail handoff and release claims on failure.
  - Store recipient, template version/rendered body, and distinct skipped/deferred outcomes.
- **Acceptance Criteria Addressed**: AC-6, AC-12
- **Test Requirements**:
  - `rule` TR-I-3.1: Missing-only failed request retries successfully; mixed retry records only included types.
  - `rule` TR-I-3.2: Unconfirmed short-interval manual resend is rejected; confirmed send succeeds; vendor message filter works.
  - `rule` TR-I-3.3: Two concurrent claims for the same key cannot both pass; failed claims release and accepted claims suppress duplicates.
  - `rule` TR-I-3.4: Message rows include recipient and audit content; skipped/deferred states are distinguishable in tests.

## Issue I-4: Correct profile clearing, timezone display, and filter semantics

- **Status**: `completed`
- **Completion Evidence**:
  - R1 regression verifies empty profile clearing and negative-UTC date display.
  - Queue/export filters share expiry/owner/review parameters; export-privacy suite 11/11.
- **Priority**: medium
- **Depends On**: Task 12
- **Discovered By**: Review R1, findings 8–10
- **Description**:
  - Process an explicitly submitted empty profile requirement array.
  - Format calendar dates in the site timezone and align metric bounds.
  - Share filter parsing between queue/display/export, including expiry, owner, and review state.
- **Acceptance Criteria Addressed**: AC-5, AC-7, AC-12
- **Test Requirements**:
  - `rule` TR-I-4.1: Clearing all profile boxes removes all requirements after reload.
  - `rule` TR-I-4.2: Negative-UTC timezone displays the stored calendar date unchanged.
  - `rule` TR-I-4.3: Exported version/vendor IDs exactly match filtered rows for expiry, owner, reason, and review state.

## Issue I-5: Complete audit export, privacy lifecycle, capabilities, and transient cleanup

- **Status**: `completed`
- **Completion Evidence**:
  - Export-privacy 11/11 and R2 12/12 verify audit record types/metadata, filtered rows, duplicate-email erasure, holds, and activity export.
  - Settings require separate sensitive capability; uninstall includes all 11 tables and import/lock transients. Actual MySQL uninstall execution remains unverified.
- **Priority**: high
- **Depends On**: Task 12
- **Discovered By**: Review R1, findings 11–12, 19–20
- **Description**:
  - Provide vendor-scoped and complete batched audit export with current requirements, version metadata, and review events.
  - Erase/anonymize identifiers, tokens, activity, and messages on privacy request unless held; expose per-record hold control.
  - Enforce destructive/sensitive capability and delete import transients/locks on explicit uninstall.
- **Acceptance Criteria Addressed**: AC-7, AC-9
- **Test Requirements**:
  - `rule` TR-I-5.1: Vendor-scoped audit export contains only that vendor and all current/version/review fields; >200 vendors export in batches without silent truncation.
  - `rule` TR-I-5.2: Privacy erasure removes/anonymizes all specified data and retains only explicitly held records; export includes relevant activity/message metadata.
  - `rule` TR-I-5.3: Unauthorized destructive action is denied; explicit uninstall removes import transients and lock data.

## Issue I-7: Close Review R2 privacy, retry, audit, and filter gaps

- **Status**: `completed`
- **Completion Evidence**:
  - `regression-r2.php`: 12 checks, 0 failures on PHP 8.2/current WP and PHP 7.4/WP 6.5.
  - Raw portal URLs redacted from audit bodies; mixed retry restricted to sent types; deferred status persisted; all duplicate-email privacy matches processed; hold clearing and filters/timezone/confirmation fixed.
- **Priority**: high
- **Depends On**: I-1, I-2, I-3, I-4, I-5
- **Discovered By**: Review R2
- **Description**:
  - Record only actually resent retry items; never persist raw portal URLs in message audit bodies.
  - Implement explicit deferred outcomes and tests; process all matching vendor records in privacy export/erasure and include activity/message metadata.
  - Allow hold clearing from the full vendor form; expose owner/review filters; unify site-local time math; add confirmation to all-open requests.
- **Acceptance Criteria Addressed**: AC-6, AC-7, AC-9, AC-12
- **Test Requirements**:
  - `rule` TR-I-7.1: Mixed retry inserts/attaches only sent type IDs; stored message body contains no `vcd_portal` token/URL.
  - `rule` TR-I-7.2: A blocked future retry is recorded as `deferred`; interval/cap suppression remains `skipped`.
  - `rule` TR-I-7.3: Privacy export/erasure processes all duplicate-email matches across pages and includes sanitized activity/message metadata.
  - `rule` TR-I-7.4: Hold checkbox can clear; owner/review UI filters work; timezone boundary tests pass; all-open form supports confirmation.

## Issue I-8: Close Review R3/R4 integrity findings

- **Status**: `completed`
- **Priority**: high
- **Depends On**: I-7
- **Discovered By**: Review R3/R4
- **Description**:
  - Normalize retry IDs, gate hold changes by sensitive capability, recover stale claims in site-local time, and rebuild a source-identical ZIP.
- **Completion Evidence**:
  - R2/R3 suite now 19 checks, 0 failures on PHP 8.2 and PHP 7.4, including actual retry item rows, omitted-type exclusion, non-UTC fresh/stale claims, and manager capability.
  - Review R5 passed; final ZIP SHA256 `02F7414F78403A40F5A042A13143F96E6EDC3336A68FCEB27284082107F951D2`, 28 entries, 0 mismatches.

## Issue I-12: Track signal-only E2E server exits

- **Status**: `completed`
- **Completion Evidence**:
  - The child `exit` listener records `{code, signal}`; readiness and cleanup both use that state rather than `exitCode` alone.
  - Controls for code-0 and terminated child processes exited wrapper status 1 with “no browser checks ran” in approximately 5.1–5.3 seconds, below the 9-second bound for an unnecessary 10-second cleanup timeout. Windows represented the tested terminations as code 1/signal none; POSIX signal-only exits are handled by the same event state and log the signal.
  - CP-R7 evidence now references R8's sufficiency assessment rather than pending R8. `node --check` and `git diff --check` pass.
- **Priority**: high
- **Depends On**: I-11
- **Discovered By**: Review R9
- **Description**:
  - Record the child process `exit` event's code and signal instead of relying only on `exitCode`.
  - Use the recorded state in readiness failure and cleanup; correct stale review evidence.
- **Acceptance Criteria Addressed**: NFR-3
- **Test Requirements**:
  - `rule` TR-I-12.1: Code-0 and signal-only pre-readiness exits both produce nonzero wrapper failure and no E2E success output.
  - `rule` TR-I-12.2: Cleanup recognizes an already-exited child without waiting for its timeout.

## Issue I-11: Close Review R8 exact-match false-success paths

- **Status**: `completed`
- **Completion Evidence**:
  - A temporary fake server printed a clean exit before readiness; the real wrapper logic reported “no browser checks ran” and exited 1 instead of 0.
  - A checksum file with the correct SHA-256 but basename `vendor-credential-desk-0x1y1.zip` was rejected by exact string comparison. Restoring the legitimate basename passed `release:check`: 28 files, SHA256 `c97014ec9957915234ffba22655618c26d02baefb5800e744598abfa1200d19e`.
  - JavaScript syntax and `git diff --check` pass. These changes affect test/release tooling only; no plugin PHP or browser workflow changed after the green 50-check/42-assertion runs.
- **Priority**: high
- **Depends On**: I-10
- **Discovered By**: Review R8
- **Description**:
  - Treat every server exit before E2E readiness as failure, including exit code 0, and run shared cleanup.
  - Compare the checksum hash and expected ZIP basename as exact strings rather than an unescaped regular expression.
- **Acceptance Criteria Addressed**: NFR-3, TR-12.1
- **Test Requirements**:
  - `rule` TR-I-11.1: A server that exits 0 before readiness produces nonzero wrapper status and no E2E success output.
  - `rule` TR-I-11.2: A lookalike checksum basename with wildcard-substituted version characters is rejected; the legitimate checksum passes.

## Issue I-10: Close Review R7 test and release false-success paths

- **Status**: `completed`
- **Completion Evidence**:
  - Authorization now performs seven additional successful administrator renderer invocations: 50 checks, 0 failures on PHP 8.2/current WP and PHP 7.4/WP 6.5, including settings. All ten PHP 8.2 suites and PHP 7.4 authorization/R1/R2/export-privacy pass.
  - `--suites ','` exits 2 with “No test suites selected” and no success message; unknown suites also exit 2.
  - `VCD_VERSION` override was removed from `build.mjs`; PowerShell `-Version` override was removed. A control run with `VCD_VERSION=9.9.9` built only 0.1.1 and created no 9.9.9 archive. `release:check` now verifies the `.sha256` filename/digest; a deliberately wrong checksum was rejected and the correct file restored.
  - Readiness timeout uses the shared cleanup routine. A one-attempt test exited 1 and left no listener on port 9411. Normal E2E completion also stopped the 9410 listener. Cold-start allowance increased to 72 attempts with 30-second fixture request timeouts after a slow local start.
  - Final E2E printed `E2E PASS: 42 checks`; the local wrapper subsequently reported a TRAE NVIDIA-file sandbox restriction. No browser assertion failed. Final source ZIP remains 28 source-identical files, SHA256 `c97014ec9957915234ffba22655618c26d02baefb5800e744598abfa1200d19e`.
- **Priority**: high
- **Depends On**: I-9
- **Discovered By**: Review R7
- **Description**:
  - Execute all seven admin renderers successfully as administrator, including settings.
  - Reject an empty suite selection before running or reporting success.
  - Remove/constrain release version overrides and ensure the checker validates the emitted artifact.
  - Share normal Windows process-tree cleanup on E2E readiness timeout.
- **Acceptance Criteria Addressed**: NFR-1, NFR-3, TR-11.1, TR-12.1
- **Test Requirements**:
  - `rule` TR-I-10.1: Administrator invocation of every renderer completes without denial, including `render_settings`; authorization passes on PHP 8.2 and 7.4.
  - `rule` TR-I-10.2: `--suites ','` and an omitted/blank selection exit nonzero before any success message.
  - `rule` TR-I-10.3: Mismatched release override is rejected or cannot redirect validation; final ZIP/checksum/source equality passes.
  - `rule` TR-I-10.4: Readiness timeout invokes the same tree cleanup as normal completion and does not leave the E2E listener active.

## Issue I-9: Make authorization evidence falsifiable and repeatable

- **Status**: `completed`
- **Completion Evidence**:
  - `authorization.php`: 43 checks in the original I-9 run, expanded to 50 in I-10; 0 failures on PHP 8.2/current WP and PHP 7.4/WP 6.5. Manager allowed/denied renderers, administrator renderers after I-10, denied callbacks, and valid-nonce privileged actions are exercised; invalid CSRF reaches nonce verification after the capability gate.
  - Browser/HTTP E2E: 42 checks passed against source and an extracted release build. Verified real anonymous-to-login redirect, all seven screens for subscriber and manager roles, valid-nonce privilege denials, invalid admin/portal nonces with no pending upload, and the complete request/upload/reject/replace/approve/export/download workflow.
  - `run-tests.mjs` requires a successful nonzero assertion/completion marker for every suite; unknown suites fail. PHP 8.2 all ten suites and PHP 7.4 authorization/R1/R2/export-privacy pass.
  - Release metadata header, `VCD_VERSION`, and `package.json` now agree at 0.1.1; `release:check` enforces this. The I-9 ZIP SHA256 was `f86912e631edffe6b4d7a142e74edae55dba4c134cc6f50c3646c40d572511b7`; rebuilding after tooling-only I-10 changes produced the current hash recorded there.
  - Local-only wrapper caveat: packaged E2E printed all 42 passes; one run then received a TRAE sandbox GPU/driver write restriction. The final source-server run exited 0 with all 42 passes. GitHub Actions will provide the independent clean-runner exit result.
- **Priority**: high
- **Depends On**: I-6
- **Discovered By**: Review R6
- **Description**:
  - Supply valid nonces in denied privileged-action tests and require the final suite summary so an early successful redirect cannot hide skipped checks.
  - Assert anonymous admin requests redirect to WordPress login rather than accepting the Playground auto-login bootstrap redirect.
  - Invoke every allowed renderer under output buffering in addition to testing denied direct callbacks.
  - Run authorization on PHP 7.4/WP 6.5 and add real anonymous/subscriber/manager HTTP route and CSRF checks.
- **Acceptance Criteria Addressed**: AC-9, NFR-1, TR-11.1, TR-I-6.1
- **Test Requirements**:
  - `rule` TR-I-9.1: Each denied action carries a valid nonce for the acting user and fails on capability before processing; the suite reaches and prints its final summary.
  - `rule` TR-I-9.2: Real HTTP sessions observe 403 for all subscriber admin screens, manager settings, and unauthorized actions; allowed manager screens return 200; anonymous admin requests redirect to `wp-login.php`.
  - `rule` TR-I-9.3: Allowed renderer invocations complete without a 403 exception, and denied invocations throw the mapped 403; authorization passes on PHP 8.2/current WP and PHP 7.4/WP 6.5.
  - `rule` TR-I-9.4: Missing/invalid CSRF nonces are rejected for representative admin and portal writes without changing records.

## Issue I-6: Add realistic HTTP regression and runtime/release verification

- **Status**: `completed`
- **Completion Evidence**:
  - PHP 8.2/current WP and PHP 7.4/WP 6.5 suites pass; clean ZIP Blueprint install passes.
  - Live nonempty admin/vendor/portal smoke and mobile layout verified.
  - Residual external checks explicitly recorded: MySQL, real SMTP, true concurrency/load, exhaustive every-route CSRF/cross-vendor coverage, comprehensive accessibility audit. Representative HTTP role/CSRF coverage was added under I-9/I-10.
- **Priority**: high
- **Depends On**: I-1, I-2, I-3, I-4, I-5
- **Discovered By**: Review R1, verification gaps
- **Description**:
  - Build authenticated HTTP tests for anonymous/subscriber/manager/admin routes, nonces, CSRF, portal POST, and downloads with realistic nonempty fixtures.
  - Repeat on PHP 7.4/WP 6.5 and PHP 8.2/current WordPress; seek MySQL verification or explicitly record the limitation.
  - Perform mobile/accessibility browser checks and clean-package E2E.
- **Acceptance Criteria Addressed**: AC-3, AC-4, AC-9, AC-10, AC-11, AC-13
- **Test Requirements**:
  - `rule` TR-I-6.1: Every admin route and write action returns expected allow/deny result for each role; invalid nonce and cross-vendor object IDs are rejected.
  - `rule` TR-I-6.2: Nonempty browser E2E passes create → request → upload → reject → replace → approve → export on desktop and 390px mobile.
  - `rule` TR-I-6.3: Clean ZIP installs and passes smoke/E2E; package has no test hooks, debug files, or personal fixtures.
