# Vendor Credential Desk - Independent Review

- [x] CP-R1: Vendor, profile, review, and nonempty admin screens execute without fatals and preserve lifecycle state.
  - **Type**: `rule`
  - **Covers**: AC-1, AC-2, AC-11
  - **Evidence**: R1/R2/R3 regression suites and live nonempty browser smoke passed.

- [x] CP-R2: Upload, token, download, and cross-vendor authorization checks pass for page, POST, and file retrieval.
  - **Type**: `rule`
  - **Covers**: AC-3, AC-4
  - **Evidence**: 17 file/token checks; valid portal rendered only its own checklist; invalid token returned 403 with no vendor data. Full HTTP role/CSRF matrix remains external validation.

- [x] CP-R3: Status, reminders, retries, concurrency controls, audit message fields, and activity metrics reconcile.
  - **Type**: `rule`
  - **Covers**: AC-5, AC-6, AC-12
  - **Evidence**: 48 status, 15 reminder, 11 reliability, and 19 R2/R3 checks pass; retry item rows, deferred status, stale-claim timezone recovery, and audit redaction covered.

- [x] CP-R4: CSV preview/import, filtered current export, complete audit export, and timezone-correct dates match source records.
  - **Type**: `rule`
  - **Covers**: AC-7, AC-8
  - **Evidence**: 13 CSV and 11 export/privacy checks pass; filtered/audit metadata and negative-UTC display verified.

- [x] CP-R5: Capability checks, immutable current-version review, duplicate handling, privacy erasure, retention, and uninstall cleanup behave as specified.
  - **Type**: `rule`
  - **Covers**: AC-9
  - **Evidence**: R1/R2/R3 regressions pass; manager hold gate verified by code review and capability test. Actual MySQL uninstall remains unverified.

- [x] CP-U1: Manager and vendor workflows are clear, accessible, responsive, and provide explicit next actions.
  - **Type**: `rubric`
  - **Covers**: AC-10, AC-11
  - **Scale**: 1-5
  - **Anchors**: 1 = unusable core task; 3 = functional but inconsistent; 5 = clear hierarchy, keyboard-complete, responsive, explicit reason/action.
  - **Pass Threshold**: >= 4
  - **Evidence**: Score 4. Live browser smoke confirmed vendor rows/detail/message log and 376px single-column layout with no page overflow. Owner/review controls verified directly on Exceptions. Full keyboard/accessibility audit not performed, so this is a bounded usability pass.

- [x] CP-R6: Clean package installs and the primary packaged-workflow smoke passes on supported runtime targets.
  - **Type**: `rule`
  - **Covers**: AC-13
  - **Evidence**: Final 28-entry ZIP matches source with zero mismatches, SHA256 `02F7414F78403A40F5A042A13143F96E6EDC3336A68FCEB27284082107F951D2`; clean Blueprint install passed. PHP 7.4/WP 6.5 and PHP 8.2/current WP test suites passed.

## Review History

### Review R1

- **Result**: `fail`
- **Evidence**: Fresh-context read-only review of all 25 plugin PHP files, spec, tasks, and tests. PHP 7.4/WordPress 6.5 parsing passed and 104 checks passed, but authenticated HTTP reproduction confirmed:
  1. Message Log fatal when a message exists (`$repository` undefined).
  2. Vendor detail fatal when a version exists (`$repository` undefined).
  3. Ordinary vendor save resets reminders; CSV updates erase owner/notes/pause.
  4. Missing-only failed requests cannot retry; mixed retries claim omitted items.
  5. Admin download nonce field mismatch.
  6. Historical versions can be overwritten through review.
  7. Archived oldest duplicate can bypass active-email protection; external reference matching absent.
  8. Clearing all profile requirements does not persist.
  9. Expiry dates display one day early in negative-UTC timezones.
  10. Current CSV export omits expiry/owner/review filters.
  11. Audit export ignores vendor scope, caps at 200 vendors, and omits version/current-requirement details.
  12. Privacy erasure leaves identifiers, activity, tokens, and messages.
  13. Manual resend lacks server-side short-interval confirmation.
  14. Cron/vendor claims are not atomic under overlap.
  15. Message audit lacks recipient/template metadata and deferred state.
  16. Archive/restore has no normal UI.
  17. Message-log vendor filter is ignored.
  18. Forged type IDs can create records outside the assigned profile.
  19. `manage_vendor_credentials` is not enforced.
  20. Uninstall leaves CSV import transients.
- **Positive security observations**: No exploitable SQL injection, token-only cross-vendor access, arbitrary file deletion, or path traversal was established in inspected paths. This does not replace the missing HTTP authorization matrix and MySQL testing.
- **Required route**: Materialize all findings as remediation issues I-1 through I-10, implement, rerun regressions, then request a fresh independent Review R2.

### Review R2

- **Result**: `fail`
- **Evidence**: Fresh-context review verified 17 of 20 R1 findings fixed. PHP 7.4/WordPress 6.5 passed 132 assertions across seven suites. Remaining actionable findings:
  - R2-4: retry success records all original item keys rather than only requirements actually resent.
  - R2-12: privacy export/erasure handles only one duplicate-email row and export omits message/activity metadata.
  - R2-15: `deferred` status is never produced.
  - R2-N1: raw portal bearer URL is persisted in `messages.body`.
  - R2-N2: retention hold cannot be unchecked because omitted POST field preserves it.
  - R2-N3: privacy export lacks activity/message metadata.
  - R2-N4: owner/review filters absent from visible exception UI and request parser.
  - R2-N5: dashboard and manual-resend intervals mix GMT/site-local time.
  - R2-N6: all-open request form lacks short-interval confirmation.
- **Positive observations**: No new SQL injection, path traversal, arbitrary file deletion, or token-only cross-vendor bypass established.
- **Required route**: Materialize I-7 for all R2 findings, add focused regressions, complete outstanding HTTP/package verification, then request fresh Review R3.

### Review R3

- **Result**: `fail`
- **Evidence**: Found retry numeric-string strict comparison, manager retention-hold bypass, orphaned claims after interruption, and stale release ZIP. No token-only bypass, SQL injection, path traversal, or arbitrary file deletion established.
- **Route**: I-8 remediation.

### Review R4

- **Result**: `fail`
- **Evidence**: Three R3 fixes verified; stale-claim cutoff used GMT against site-local timestamps. ZIP/source integrity and other fixes passed.
- **Route**: Correct clock basis and add non-UTC fresh/stale claim regression.

### Review R5

- **Result**: `pass`
- **Evidence**: Fresh independent reviewer confirmed `wp_date(..., wp_timezone())` fix, 19/19 regression checks on PHP 8.2 and PHP 7.4, and final ZIP/source equality across 28 entries. No new obvious release-blocking regression.
- **Residual external validation**: Production MySQL/MariaDB behavior, real SMTP delivery, true concurrent-worker/load testing, full authenticated HTTP role/CSRF matrix, and comprehensive keyboard/accessibility audit were not executed. These are deployment/validation gaps, not claimed code failures.

### Final acceptance reconciliation

- Backend/regression totals: status 48, CSV 13, files/tokens 17, reminders 15, reliability 11, R1 17, R2/R3 19, export/privacy 11 = **151 explicit assertions, 0 failures**, plus schema/smoke assertions.
- Syntax: 25 plugin PHP files parsed with 0 failures; PHP 7.4/WordPress 6.5 compatibility checks passed.
- Live smoke: nonempty vendor list/detail, Exceptions owner/review filters, Message Log, valid isolated portal, invalid-token 403, and 376px layout all verified.
- Commercial audience metrics remain unmeasured; no claim of paid pilots, product-market fit, or consistent revenue is made.
