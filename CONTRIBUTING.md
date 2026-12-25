# Contributing to StepCRM Community

This small PHP application is intended for independent, self-hosted recruitment workflows. Contributions should improve real functionality, usability, accessibility or maintainability.

## Report an issue

Include your PHP version, a short description, steps to reproduce, expected behavior and actual behavior. Use invented data instead of actual candidate names, email addresses, phone numbers, credentials, logs or databases. Report potential vulnerabilities privately; see SECURITY.md.

## Propose a change

1. Fork or create a development branch.
2. Set up a temporary test database with the documented installer.
3. Implement one coherent change and update relevant documentation.
4. Run the PHP lint, smoke tests and HTTP integration tests from README.md.
5. Open a pull request explaining the change, the tests performed and any upgrade impact.

## Project structure

- `public/`: HTTP entry point and stylesheet
- `src/`: database access, session/authentication, record validation and filtered lists
- `database/schema.sql`: empty initial SQLite schema
- `bin/`: installation script (CLI only)
- `tests/`: isolated workflow and HTTP regression tests

Do not add private production integrations, proprietary content, real recruitment data or secrets to the public repository. Avoid unrelated refactors and changes that require exposing the application outside its configured public web root.
