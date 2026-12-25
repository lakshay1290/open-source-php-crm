# Changelog

## 0.2.0 — Community maintenance update

- Add literal search, status and follow-up schedule filters with consistent paginated results.
- Show due and upcoming follow-up counts; complete pending follow-ups from the dashboard.
- Export filtered list columns as a CSRF-protected CSV with formula-prefix guarding.
- Harden database path validation, text encoding checks, login failure accounting, password rehashing and maximum session lifetime.
- Add HTTP-level regression tests and a manually runnable CI workflow.
- Document upgrade and contribution procedures; existing community SQLite schema remains unchanged.

## 0.1.0 — Initial public community edition

- Candidate leads, employer contacts, hiring requirements and follow-up management.
- Administrator authentication, dashboard, SQLite storage and initial smoke test.
