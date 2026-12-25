# StepCRM Community

![PHP checks](https://github.com/lakshay1290/open-source-php-crm/actions/workflows/ci.yml/badge.svg)

A small, self-hosted recruitment CRM in PHP, adapted from the candidate lead, employer, hiring requirement and follow-up workflows of an existing private recruitment system. The community edition is a fresh, independent implementation with an empty database; it is not a copy of the production deployment.

## Features

- Administrator sign-in with password hashing, CSRF protection and session expiry
- Employer contact records and candidate lead tracking
- Hiring requirements linked to employers, including vacancy counts and status
- Follow-ups for employers or candidate leads: schedule, edit, complete or cancel
- Dashboard with due and next-seven-day follow-up counts, plus one-click completion
- Literal text search, status filters, schedule filters and paginated lists
- Filtered CSV export of displayed columns (up to 5,000 records), with spreadsheet formula-prefix protection
- Record editing, deletion confirmation and relational integrity
- Login hardening: concurrent-failure accounting, password rehashing, idle and maximum session lifetimes

## Requirements

- PHP 8.1 or newer with PDO and the PDO SQLite driver
- A terminal for the initial setup
- A web server pointed at the `public/` directory (not the repository root)
- A writable, non-public database directory for the PHP process

## Installation

Clone this repository or download and extract its ZIP. From the project directory:

```sh
php -v
php -m
php bin/install.php
php -S 127.0.0.1:8000 -t public
```

The installer prompts for a new administrator username and password (at least 12 bytes).
Choose a unique password. There is no default password or preloaded customer data.
Open http://127.0.0.1:8000 in a browser and sign in.

PHP's built-in web server is for local development only. On shared hosting, configure the document root to point to `public/` and enable HTTPS. The application code, database, installer and tests must be outside the public web root. Use a trusted hosting terminal to run the installer. See [hosting instructions](DEPLOYMENT.md).

### Configuration

By default the SQLite file is created at `storage/crm.sqlite`, outside the web document root. The optional environment variables are:

| Variable | Default | Meaning |
| --- | --- | --- |
| CRM_DB_PATH | storage/crm.sqlite (absolute path resolved internally) | Database location; use a non-public path writable by PHP |
| CRM_TIMEZONE | Asia/Kolkata | IANA time zone used for displayed/scheduled follow-up times |

Changing the time zone after saving records does not convert existing scheduled times. Choose it before entering records.

## Using the CRM

1. Add an employer and a candidate lead.
2. Open Hiring to create a role and specify the employer, vacancy count and location.
3. Schedule a follow-up against either the lead or the employer.
4. Use the dashboard to see pending work and mark completed follow-ups.
5. Use Search and Status to find records. The follow-up Schedule filter selects pending records that are due or scheduled within the next seven days. Text search is literal; case-insensitive matching uses SQLite's built-in ASCII case folding.
6. Export CSV downloads the filtered list columns, not a complete database backup. Treat the file as private recruitment data. A leading apostrophe is added to formula-like fields to reduce spreadsheet injection risk.

### Upgrading from the initial version

Back up your private database before deployment. This update does not change the database schema. Replace the application files outside the public document root and retain your existing private database. Sign in again after the update if necessary. Never commit a database or a generated CSV.

## Test

```sh
php tests/smoke.php
python3 tests/http_test.py
find . -name '*.php' -print0 | xargs -0 -n1 php -l
```

Both tests create temporary isolated databases with invented data; neither opens the live database. The HTTP test starts a loopback-only PHP server and exercises authentication, CSRF, forms, query filters, CSV, follow-up completion and logout. GitHub Actions runs lint and both tests. Python 3 is required only for the HTTP test.

## Project scope

This edition is intentionally small: one administrator, SQLite, no uploads or integrations, no production database migration. It does not include the original site's website, payroll, role-specific portals, email/WhatsApp delivery, resume uploads, backup integration, customer records or hosting configuration. Follow-up type labels are for tracking only; the application does not place calls or send messages.

See [SOURCE_NOTES.md](SOURCE_NOTES.md) for the workflow provenance and [SECURITY.md](SECURITY.md) for limitations and safe publishing. This is an early community version (0.2.0), not an audited production deployment. See [CHANGELOG.md](CHANGELOG.md) for changes.

## Contributing

Issues and pull requests are welcome. Explain the expected behavior and include steps to reproduce. Never put real recruitment information, credentials or databases in an issue or pull request. Read [CONTRIBUTING.md](CONTRIBUTING.md) and run all tests before proposing changes.

## License

MIT. See [LICENSE](LICENSE). The initial community implementation is independent of any proprietary production application or private customer material.
