# StepCRM Community

A small, self-hosted recruitment CRM in PHP, adapted from the candidate lead, employer, hiring requirement and follow-up workflows of an existing private recruitment system. The community edition is a fresh, independent implementation with an empty database; it is not a copy of the production deployment.

## Features

- Administrator sign-in with password hashing, CSRF protection and session expiry
- Employer contact records and candidate lead tracking
- Hiring requirements linked to employers, including vacancy counts and status
- Follow-ups for employers or candidate leads: schedule, edit, complete or cancel
- Dashboard with record counts and pending follow-ups
- Record editing, deletion confirmation, relational integrity and paginated lists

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

## Test

```sh
php tests/smoke.php
find . -name '*.php' -print0 | xargs -0 -n1 php -l
```

The smoke test creates a temporary isolated database and exercises major record workflows with invented data; it never opens the live database. The repository includes a GitHub Actions workflow to run lint and tests.

## Project scope

This edition is intentionally small: one administrator, SQLite, no uploads or integrations, no production database migration. It does not include the original site's website, payroll, role-specific portals, email/WhatsApp delivery, resume uploads, backup integration, customer records or hosting configuration. Follow-up type labels are for tracking only; the application does not place calls or send messages.

See [SOURCE_NOTES.md](SOURCE_NOTES.md) for the workflow provenance and [SECURITY.md](SECURITY.md) for limitations and safe publishing. This is a new initial release, not an audited production deployment.

## Contributing

Issues and pull requests are welcome. Explain the expected behavior and include steps to reproduce. Never put real recruitment information, credentials or databases in an issue or pull request. Run the smoke test and PHP lint before proposing changes.

## License

MIT. See [LICENSE](LICENSE). The initial community implementation is independent of any proprietary production application or private customer material.
