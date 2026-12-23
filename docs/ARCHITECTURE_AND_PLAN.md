# Gap analysis, architecture and plan

Written before the competency work started. The outcome of each requirement is in `COMPLETION_REPORT.md`.

## What exists

| Area | Finding |
|---|---|
| LMS | Moodle 5.0.7 in production. Our code is the plugin `moodle/public/local/lightyears`. Moodle owns accounts, passwords, roles, courses, assignments and quizzes. |
| Plugin tables | Three: invitations, fees, term results. No competency tables. |
| Schools and classes | Moodle course categories: school → form → class, each class with a cohort. |
| Portals | Teacher, student, family, director and academy pages, all reading real Moodle data. |
| Competency | Only a three-level writing scale stored in Moodle's own competency tables. No evidence, moderation, versioning or certification. |
| Marking | `paperocr.php` reads printed text with Tesseract. It does not read handwriting and does not mark. |
| Course Studio | Node + React authoring tool, signed in from Moodle. Builds native Moodle pages, quizzes and assignments. |
| Library | Separate PHP MVC app with its own staff accounts, 21 tables, migrations and an API for Moodle. |
| Tests | Library: one PHP suite. Studio: Node tests. Plugin: one PHPUnit file that nothing runs. |
| Deployment | Library: GitHub builds an image on every push to main without testing it. Plugin and studio: copied to the server by hand. |

## Defects found

1. **Library permissions.** Upload, edit, publish, delete and restore only needed a login, so a moderator could publish or delete anything.
2. **Library approval.** Anyone able to edit could mark their own document "Officially approved".
3. **Library public search** showed "Under review" material beside approved material, and an internal document could claim to be an official requirement.
4. **Purging a trashed document** deleted files with no retention period.
5. **Orphan files** stayed on disk when the database save failed after an upload.
6. **Anonymous forms** (request, report, takedown) had no limits.
7. **Session cookie** was not marked secure behind the HTTPS proxy, there was no HSTS, and every visitor looked like the same IP address, so login throttling was shared.
8. **Migration failures were swallowed twice** (`exit(0)` and `|| true`), so a broken release would start.
9. **The published image used `latest`**, with no tests, no health check and no way to roll back.

## Architecture decision: Moodle is the centre

- **Moodle** is the only place where people sign in, learn, submit, are assessed and are certified. All competency data lives in the plugin.
- **Course Studio** is an authoring tool only. It writes pages, quizzes and assignments into a Moodle course.
- **The library** is the reference shelf. Moodle links to it and searches it through its API.
- Moodle core is not modified, so security updates still apply. "Tailor-made" work goes in the plugin.

Entities Moodle already owns are reused rather than copied: users, learners, teachers, directors (roles), schools, forms and classes (categories and cohorts), subjects (courses), guardians (parent invitations).

## Competency tables (prefix `local_lightyears_`)

| Table | Holds |
|---|---|
| `dept` | Departments in a school |
| `comp` | A competency's identity; `parentid` makes a micro-competency |
| `compver` | Every version: purpose, context, knowledge, skills, dispositions, generics, conditions, evidence, mastery, method, minimum and advanced standard, status, reviewer, approval |
| `compstep` | Observable action steps |
| `compcrit` | Criteria with component, kind (essential, quality, developmental) and performance indicator |
| `comptask` | Assessment tasks |
| `occasion` | One assessment attempt of one person; reassessment is a new row pointing at the old one |
| `evidence` | Evidence, tied to occasion and criterion; new versions point at the old one |
| `judgement` | Append-only judgements of a criterion |
| `defic` | Deficiencies, one scoring location each |
| `pathway`, `pathact` | Training pathway and its activities |
| `moderation` | Independent second judgement |
| `decision` | Append-only certification decisions |
| `reassess` | Reassessment requests and schedule |
| `compnote` | Observation notes, reviewer comments and feedback |
| `cpd` | Professional development |
| `scriptmark` | AI reading and suggested marks for handwritten work, with the teacher's final marks |
| `audit` | Append-only, hash-chained audit trail |

A portfolio is a person's evidence across occasions. It is a view, not a copy.

## Rules the service enforces (not the pages)

- Only a **validated** version can be used for certification. A proposed version can be tried out in diagnostic and formative work only.
- The proposer cannot approve their own standard.
- A judgement needs **verified evidence** for that criterion. Without it the only possible judgement is "insufficient evidence".
- The decision is worked out from the judgements. A certifier may be more cautious, with a reason, but never more generous.
- Competent and Advanced need an agreed moderation by someone who is neither the assessor nor the person assessed.
- Nobody assesses, moderates or certifies themselves.
- Nothing is overwritten: judgements, decisions, evidence versions and attempts are only added.

## Order of work

1. Data model and service, with tests.
2. Role pages.
3. Handwritten work marker.
4. Library security and governance.
5. Release pipeline and domain convention.
6. Completion report.
