# Vendor Credential Desk

WordPress-native vendor credential requests, versioned human review, renewal reminders, exception reporting, and portable audit records.

- **Plugin source:** [`vendor-credential-desk/`](vendor-credential-desk/)
- **Current release:** `0.1.1`
- **License:** GPL-2.0-or-later
- **Requirements:** WordPress 6.5+, PHP 7.4+
- **Runtime dependencies:** none beyond WordPress core

This repository contains the plugin, automated tests, build/release tooling, and deployment configuration. The commercial audience and paid-pilot hypotheses remain unvalidated; see the [competitive audit](.trae/specs/vendor-credential-desk/competitive-audit.md).

## Quick start

```powershell
npm ci
npm run lint
npm test
npm run build
npm run release:check
```

The release ZIP and SHA-256 checksum are written to `dist/`.

To run a local WordPress site at `http://127.0.0.1:9400` with the plugin and test vendors:

```powershell
npm run dev
```

The local site uses WordPress Playground and does not require MySQL, PHP, or a web server to be installed globally. Its database is ephemeral unless persistent Playground storage is separately configured; do not use it for real vendor documents.

## Test matrix

| Command | Coverage |
|---|---|
| `npm test` | All ten suites on PHP 8.2/current WordPress, with completion-marker verification |
| `npm run test:php74` | Authorization and key regression/privacy suites on PHP 7.4/WordPress 6.5 |
| `npm run test:e2e:server` | Starts an isolated logged-out Playground on port 9410 and runs 42 browser/HTTP checks, then stops it |
| `npm run lint` | Token/parse validation for all plugin PHP files |
| `npm run release:check` | Version metadata, ZIP paths, byte-for-byte source equality, and SHA-256 checksum file |

For an already-running test server at `http://127.0.0.1:9400`, use `npm run test:e2e`. Set `E2E_BASE_URL` or `CHROME_PATH` when using another URL or Chrome location. `E2E_PORT` changes the isolated runner port; `E2E_READY_ATTEMPTS` is reserved for startup-timeout testing. The E2E helper is activated only by the local blueprint and refuses to operate unless `VCD_TESTING` is true.

Tests use a test-only `pre_wp_mail` transport. They do not prove real SMTP delivery, MySQL behavior, production cron reliability, true concurrent-worker performance, or an exhaustive invalid-nonce/cross-vendor matrix for every write/download route. Those checks remain required on staging before production use.

## Repository layout

```text
.github/workflows/       CI validation and manual deployment
.trae/specs/             Approved requirements, audit evidence, tasks, review history
docs/deployment/        Host setup and release runbook
scripts/                Test runner, build, integrity, and SSH deployment scripts
tests/                  WordPress integration/regression suites (not shipped)
tools/                  Local WordPress blueprints and PHP lint runner
vendor-credential-desk/ Installable plugin source
```

## Deployment

See [Deployment and release runbook](docs/deployment/README.md).

Two options are supported:

1. **SSH + WP-CLI:** checksum-verified upload, backup, maintenance mode, activation/version check, health check, rollback on remote failure, and release retention.
2. **Artifact-only:** download the CI ZIP and install it through WordPress admin or your host's deployment system.

No hosting credentials or production URLs are stored in this repository. The deployment workflow defaults to `dry_run=true`.

## Data and privacy

- Credential files are stored under `wp-content/vcd-private` with randomized names and authorized download checks.
- Configure your web server to deny direct access to that directory; Apache/IIS rules are generated, but Nginx requires an explicit rule.
- Message audit bodies redact portal bearer URLs.
- Uninstall preserves tables and files unless deletion is explicitly enabled in plugin settings.
- The plugin organizes records and human review; it does not determine insurance coverage adequacy or legal/regulatory compliance.

## Version control

`main` is the intended protected integration branch. Do not commit `dist/` artifacts, `.env` files, SSH keys, customer documents, CSV files with real data, or generated portal links. Create a pull request for changes and require the GitHub Actions checks before merging.
