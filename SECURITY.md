# Security

This is an initial community implementation for small deployments. It has not undergone a third-party security audit.

- Use PHP's currently supported security-patched release, HTTPS, a unique strong administrator password and restricted database permissions.
- Keep all application files other than `public/` outside the document root.
- Do not store real data in a public repository or include it in bug reports.
- No public registration is provided. Sign-in uses a single administrator, CSRF checks, password hashing and rehashing, a one-hour idle timeout, an eight-hour absolute session lifetime and atomic per-account failure accounting.
- The database path is checked against the application's public directory, but hosting configuration and symlinks still require independent verification.
- Filtered CSV export requires a signed-in session and a CSRF-protected POST. It is limited to 5,000 displayed records, and formula-like cell prefixes are escaped. Treat exports as private data, and use caution when importing into spreadsheets; they are not encrypted or a full backup.
- This edition does not provide multi-user roles, MFA, automatic backups, enterprise audit logs, encryption at rest or an external identity provider. Review these limitations before using it with real recruitment data.
- Back up the database privately with a consistent SQLite backup procedure. Maintain an incident response and access-revocation process.
- Report vulnerabilities privately to the repository maintainer through an agreed secure channel; do not disclose sensitive data.
