# Security policy

## Supported versions

Security fixes are provided for the latest `0.1.x` release during the pilot phase.

## Reporting a vulnerability

Do not open a public issue with exploit details, customer data, portal tokens, or credentials. Report privately to the maintainer through the repository's GitHub Security Advisories:

**Security → Report a vulnerability**

Include:

- Affected version and WordPress/PHP versions
- Reproduction steps using fictitious data only
- Potential impact
- Suggested remediation, if known

Acknowledgement target: two business days. Validate the issue on a disposable staging site; do not access real vendor documents.

## Deployment responsibilities

- Enforce HTTPS and protect `wp-content/vcd-private` at the web-server level.
- Use least-privilege SSH deploy users and WP-CLI on the host.
- Store deployment keys only in GitHub environment secrets or a local untracked `.env`.
- Restrict production deployment to required reviewers.
- Keep WordPress, PHP, and SMTP tooling updated.
- Back up both the database and private credential files before upgrades.
