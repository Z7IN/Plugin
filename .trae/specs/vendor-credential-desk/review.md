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

- [x] CP-R7: Authorization evidence is falsifiable across allowed and denied direct callbacks, privileged actions with valid nonces, and real anonymous/subscriber/manager HTTP sessions on supported PHP targets.
  - **Type**: `rule`
  - **Covers**: AC-9, NFR-1, TR-11.1, TR-I-6.1
  - **Evidence**: I-9/I-10 direct and HTTP tests (50 authorization checks on each PHP target, 42 E2E assertions) passed. Review R8 judged the evidence sufficient. GitHub Actions run `49403361310` on `a97ad90` passed both PHP targets, Chromium E2E, release build/integrity, and artifact upload.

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

### Review R6

- **Result**: `fail`
- **Evidence**: Fresh-context read-only review of the new authorization gates, test fixtures, E2E script, and release builder found no concrete plugin authorization bypass, unsafe test-helper exposure, PHP 7.4 syntax incompatibility, or ZIP path/source-byte defect. Four verification-quality findings prevent the expanded authorization claim from passing:
  - R6-1 (`medium`): denied action tests omitted nonces, so a nonce failure could be mistaken for a capability denial.
  - R6-2 (`medium`): anonymous E2E accepted any redirect under Playground auto-login without verifying that it targeted `wp-login.php`.
  - R6-3 (`low`): allowed-renderer assertions recomputed the capability check and never invoked allowed callbacks, so overrestrictive gates could pass.
  - R6-4 (`low`): PHP 7.4/WP 6.5 did not run the new authorization suite.
- **Route**: Materialize I-9, strengthen the tests, add real HTTP role/CSRF coverage, rerun both PHP targets and browser E2E, then request fresh Review R7.

### Review R7

- **Result**: `fail`
- **Evidence**: Fresh-context read-only review found no concrete authorization bypass: all seven renderers have the correct gates, privileged actions verify capability before nonce processing, and downloads are separately gated. Four evidence/tooling gaps remain:
  - R7-1 (`medium`): administrator settings renderer was capability-checked but never successfully invoked; I-9's “every allowed renderer executes” evidence was overstated.
  - R7-2 (`low`): `--suites ','` produced an empty selection and a false successful run.
  - R7-3 (`low`): `VCD_VERSION` override could build an alternate-named archive while `release:check` checked only the source-version archive.
  - R7-4 (`low`): E2E readiness timeout exited before the normal Windows process-tree cleanup.
- **Positive observations**: Anonymous/session identity/role HTTP assertions, valid-nonce denials, portal CSRF state check, helper test-only exposure, pinned Chromium, and release source equality were judged sound. Current-tree CI evidence remains pending because changes were not yet pushed.
- **Route**: Materialize I-10 for all four findings, rerun authorization on both PHP targets, validate empty-suite rejection and version override behavior, then request fresh Review R8 and current-tree CI.

### Review R8

- **Result**: `fail`
- **Evidence**: Fresh review confirmed R7-1, R7-2, and R7-4 resolved and R7-3 mostly resolved. No concrete plugin authorization bypass or regression found. Two low-severity false-success paths remained:
  - R8-1: a server exiting with code 0 before readiness caused the wrapper to exit 0 without running browser checks.
  - R8-2: the checksum filename comparison interpolated the version into a regex without escaping dots, allowing lookalike filenames such as `0x1y1`.
- **CP-R7**: Reviewer judged the authorization evidence sufficient based on inspected code and recorded 50-check/42-assertion results; final checkbox closure remained pending current-tree CI.
- **Route**: Materialize I-11 for the two exactness fixes, focused negative controls, current-tree CI, then fresh Review R9.

### Review R9

- **Result**: `fail`
- **Evidence**: Exact checksum digest/basename comparison passed review. The code-0 pre-readiness case now fails correctly. One process-lifecycle gap remained: a signal-terminated child has `exitCode === null` and `signalCode !== null`, so the readiness loop and cleanup did not detect that exit promptly. A stale CP-R7 evidence phrase still referred to pending Review R8.
- **Route**: Materialize I-12 to track the actual child `exit` event (code and signal), use it in readiness/cleanup, update the stale evidence, rerun signal controls, then request fresh Review R10.

### Review R10

- **Result**: `pass` for the narrow process-lifecycle review.
- **Evidence**: Fresh read-only review confirmed the child `exit` event stores code and signal, readiness fails for code 0/null exits, cleanup uses the same state without a blind timeout, and no new concrete process-handling defect was found. Stale review wording and I-12 evidence were corrected.
- **CI closure**: GitHub Actions run `49403361310` on `a97ad90` completed successfully for PHP 8.2/current WP and PHP 7.4/WP 6.5, including Chromium E2E, ZIP build/integrity, and artifact upload. The follow-up manifest/lockfile alignment was verified locally with clean `npm ci`.
- **Deployment dry run**: Manual Deploy workflow `49405823859` on `9a51067` completed `package` successfully and skipped `deploy` because `dry_run=true`; no host was contacted. Repository metadata confirmed zero Actions secrets and zero environments.
- **Remaining acceptance evidence**: Production host/SMTP/MySQL checks remain external deployment gates.

### Final acceptance reconciliation

- PHP 8.2: status 48, authorization 50, CSV 13, files/tokens 17, reminders 15, reliability 11, R1 17, R2/R3 19, export/privacy 11 = **201 explicit assertions, 0 failures**, plus schema/smoke assertions.
- PHP 7.4/WordPress 6.5: authorization 50, R1 17, R2/R3 19, export/privacy 11 = **97 assertions, 0 failures**.
- Browser/HTTP E2E: **42 checks passed** on source and an extracted release build in earlier runs; the final source workflow also printed all 42 passes.
- Syntax: 25 plugin PHP files parsed with 0 failures; PHP 7.4/WordPress 6.5 compatibility checks passed.
- Release: 28 source-identical files, SHA256 `c97014ec9957915234ffba22655618c26d02baefb5800e744598abfa1200d19e`; version metadata and checksum filename/digest verified.
- Deployment mechanics: checksum rejection, successful replacement/ZIP cleanup, and activation-failure rollback passed local mock scenarios. Real SSH/WP-CLI/host execution remains unverified.
- Live smoke: nonempty vendor list/detail, Exceptions owner/review filters, Message Log, valid isolated portal, invalid-token 403, and 376px layout all verified.
- Commercial audience metrics remain unmeasured; no claim of paid pilots, product-market fit, or consistent revenue is made.
