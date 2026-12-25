# Workflow provenance and boundaries

This community edition was independently implemented from the functional structure of an existing private recruitment CRM supplied by its maintainer.

Workflow references from that project:

| Original workflow | Community implementation |
| --- | --- |
| Candidate lead tracking | `leads`: candidate name, contact, profile, status and notes |
| Employer profiles | `employers`: company name, industry, contact and location |
| Employer requirements | `requirements`: linked employer, job title, vacancy count, salary range and status |
| Business-development follow-up action | `follow_ups`: lead or employer, type, schedule, completion and cancellation |

Field names and the selected workflow concepts were adapted; the application code, security boundaries, front end and SQLite schema were newly written for a small independent edition. This is not the original private project's full source code. Production source files, databases, media, configuration, credentials, personal records and third-party assets are not included. No affiliation with or entitlement to a third-party program is implied.

Before public release, the maintainer should verify the right to publish the adapted workflows, confirm the license attribution and review the resulting repository. Only make truthful claims about adoption, project maturity and maintenance activity.
