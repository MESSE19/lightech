# Completion report

Written 23 December 2026 for branch `add-lms-platform`. **Live: the Moodle plugin at commit eab2dc2 (23 December 2026). Not live yet: the library changes and the link that sends every published Studio course to Moodle.** "Complete" means built and covered by an automated test.
"Partial" says what is missing.

## Platform and competency

| Requirement | Status | Detail |
|---|---|---|
| Gap analysis, architecture and data plan | Complete | `docs/ARCHITECTURE_AND_PLAN.md` |
| One central system | Partial | Learning, assessment and results are in Moodle; Studio sends courses to Moodle; the library supplies documents. The library keeps its own staff accounts, and a few interactive activities still open in Studio because Moodle cannot display them. |
| Studio content goes into Moodle | Partial | A published course now always reaches Moodle: into the course it was started from, or into a new hidden course that the teacher checks and shows. Before this change, courses not started from a Moodle course stayed in Studio, and none had reached the live Moodle. Built and tested, not yet live. Drafts are not sent. |
| Data model and migrations | Complete | 19 new tables. Upgrade from the live version is tested in CI. |
| Standards: write, propose, validate, version, reviewer, approval date | Complete | The author cannot approve their own standard. |
| Micro-competencies, departments, schools | Partial | Stored and selectable. No screen to rename or retire a department. |
| Exact result states and their rules | Complete | Poor work and missing evidence are kept apart. "Not applicable" needs a reason. |
| Evidence with files, versions, verification and history | Complete | |
| Deficiencies, one scoring place each, training pathways | Complete | |
| Diagnostic, formative, summative, practical, portfolio, reassessment | Complete | |
| Self-assessment | Complete | Never leads to certification. |
| Peer assessment | Partial | The rules exist. There is no screen for one learner to assess another. |
| Moderation, certification, reassessment | Complete | Moderator and certifier must differ from the assessor. Earlier attempts are never changed. |
| Feedback and CPD | Complete | |
| Audit trail | Complete | Entries are chained, so a changed entry is detected. Someone with full database access could rebuild the chain. |

## Portals

| Portal | Status | Missing |
|---|---|---|
| Learner | Complete | |
| Teacher | Complete | |
| Director | Partial | Reviewers are assigned for standards, not for a single assessment. No report by school or department. |
| Family | Partial | Shows certified results and feedback. **Attendance is not implemented** because no attendance is recorded in the system. |
| Administrator | Partial | Uses Moodle's own pages for users, roles and permissions. |

## AI handwritten work marker

| Requirement | Status | Detail |
|---|---|---|
| Read work, suggest marks with evidence, teacher approves, save grade | Partial | The screens, checks and gradebook step are tested. **It has not been tried with real handwriting or a real AI service.** Its accuracy is unknown. |
| Privacy | Partial | Off by default. The learner's name is not sent, but a name written on the page is visible in the photo. |
| Group work, and assignments with a rubric | Partial | Group work is not supported. With a rubric, the teacher copies the marks into Moodle's grader. |

## Library

| Requirement | Status |
|---|---|
| Separate permissions on routes and in controllers; moderators blocked from administrator actions | Complete |
| Unreviewed material out of public pages, search, sitemap and API | Complete |
| Labels, and school marking guides that cannot look official | Complete |
| Reviewer is the signed-in person | Complete |
| Limits on request, report and takedown forms | Complete |
| Clean-up after failed saves, safe replacement, retention, private storage | Complete |
| Version history and logs kept | Complete |
| Spelling and metadata corrections | Partial: one misspelt title is fixed by the migration. The other live titles and details need a person who knows the documents. |

## Security

| Requirement | Status |
|---|---|
| Secure cookies, proxy-aware HTTPS, HSTS, CSRF, login limits, password hashing | Complete |
| Privilege escalation, IDOR, XSS, SQL injection, mass assignment | Complete for the paths tested. This is not an outside security test. |
| Upload checks | Complete. No virus scanning. |

## Releases

| Requirement | Status |
|---|---|
| Tests before publishing, fixed image tags, failing migrations stop the start, health checks | Complete |
| Release, rollback, backup check | Partial: the plugin release and backup check ran on the live server on 23 December 2026. The library release and the rollbacks have not been run there. |
| Monitoring | Partial: `deploy/monitor.sh` is written but not installed. It writes to a log; it does not send messages. |
| Domains documented; every subdomain tested | Complete. `www.lightyears.tech` does not work and needs a DNS record. |

## Automated tests

| Suite | Result |
|---|---|
| Library | 138 passed |
| Library governance and security | 60 passed |
| Plugin rules | 99 passed |
| Course Studio | Passed in CI |
| Plugin in real Moodle: screens, PHPUnit, upgrade | Passed in CI |
| Image on MariaDB, broken migration, subdomain routes | Passed in CI |

## Things to know before releasing
1. Documents that are published but not reviewed will disappear from the public library until someone reviews them: 5 of 16 on 23 December 2026.
2. Roles that could see the group report also receive the rights to approve standards, moderate, certify, assess staff and read the audit trail.
3. The server's library `docker-compose.yml` must be replaced, because `latest` is no longer published.
