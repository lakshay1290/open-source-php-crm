# Security

This is an initial community implementation for small deployments. It has not undergone a third-party security audit.

- Use PHP's currently supported security-patched release, HTTPS, a unique strong administrator password and restricted database permissions.
- Keep all application files other than `public/` outside the document root.
- Do not store real data in a public repository or include it in bug reports.
- No public registration is provided. Sign-in uses a single administrator by default, session-based CSRF controls, password hashing, session timeouts, and basic login throttling.
- This edition does not provide multi-user roles, MFA, automatic backups, enterprise audit logs, encryption at rest or an external identity provider. Review these limitations before using it with real recruitment data.
- Back up the database privately with a consistent SQLite backup procedure. Maintain an incident response and access-revocation process.
- Report vulnerabilities privately to the repository maintainer through an agreed secure channel; do not disclose sensitive data.
