# Course Studio implementation

## Integration status

The selected Cloud workspace contained no LMS checkout, Git history, LMS configuration, or database connection. The existing application's roles, routes, tenancy, design system and schema could not be inspected. Course Studio was built in [course-studio](./course-studio) as a self-contained implementation with its own SQLite databases and identity layer. No host LMS data, migrations or deployment were touched.

## Architecture and migration strategy

The frontend uses React, Vite, TipTap, Lucide and locally served Inter. Express handles the API. Node 24 provides SQLite, and Zod validates the data shared by the service and editor. There are no paid software dependencies. A configured AI provider can incur API charges.

Each course owns a validated draft and ordered curriculum tree. Stable IDs identify curriculum items and blocks. Blocks have a type, schema version, visibility, lock, layout and publication status. Array order determines placement. Rich text stores a limited document schema and old text blocks still render. The same block renderers power the editor, private learner preview and published player.

Migrations run in order, transactionally, with foreign keys and WAL enabled. Courses, draft revisions, immutable published versions, ownership, enrollment, progress, notes, attempts, source documents, media, AI jobs, question banks and certificates have durable storage. Private assessment keys live in authored snapshots. Learner routes return only authorised content and sanitized attempt views.

Draft saves use a competing-revision check. The editor debounces saves and retains an unsaved copy in the author's browser. A conflict requires the author to choose a recovery copy. Publishing stores a new version of the draft. Editing the draft cannot change the active publication. A scheduled publication is cleared if the draft changes after approval. Learner progress references stable lesson IDs and marking uses the assessment snapshot from the start of the attempt.

The isolated database is scoped by owner or administrator, and learner access is scoped by enrollment. For host integration, inventory the LMS identities, tenants, course keys, enrolments, gradebook, storage and player routes. Reconcile compatible entities with the existing schema. Backfill stable identifiers additively, verify current enrollment and progress, and feature-flag the studio for selected authors. Keep the current readers available during rollout. Rehearse migration and application rollback on a copy of the host data before applying anything to the LMS.

## Implementation checklist

| Phase | Implemented in the isolated application | Outstanding |
| --- | --- | --- |
| 1. Foundation | Six ordered migrations, administrator/instructor/learner roles, account creation, course ownership, nested curriculum, five creation methods, and audit events | LMS checkout inspection, host identity mapping, tenancy and migration rehearsal |
| 2. Content editor | Collapsible authoring panels, searchable hierarchy, drag-and-drop moves, block insertion and editing, TipTap inline text, keyboard shortcuts, undo and redo, autosave recovery, and reusable templates | Additional catalogue blocks, collaborative editing and more layout and styling controls |
| 3. Course player | Published and preview modes, release dates, prerequisites, enrolment, navigation, resume, activity and completion, private notes, bookmarks, larger text, low-data mode and completion certificates | Host enrolment and grade sync, payments, learning streaks, accessibility audit, and offline downloads |
| 4. Assessment Studio | Private question banks with CSV exchange, objective and written questions, timed and scheduled assessments, attempt limits, randomized order, penalties, partial marks, automatic and manual marking, teacher feedback, and a course gradebook | File submissions, practical upload flow, peer assessments, AI-assisted marking, and question-level analytics |
| 5. AI Course Studio | PDF/DOCX/TXT/Markdown/CSV source ingestion, course-scoped chunk retrieval, cancellable module-by-module jobs, usage counters, schema-validated blocks and quizzes, and author review before insertion | Live provider validation, job worker for multiple instances, OCR, image/presentation extraction, automatic syllabus suggestions, and provider billing controls |
| 6. Curriculum engine | Configurable board and version metadata, referenced official and provisional competencies, lesson/block/question mappings, administrative approval, and reviewed coverage counts | Shared institution-wide curriculum catalogue, syllabus import tooling, and official ZIMSEC syllabus verification |
| 7. Interactivity and exchange | 22 registered blocks, working binary conversion, logic gates, topology, ordering, matching, output tracing, filtering, graph plotting, flashcards and quizzes. JSON backup/restore with referenced media, PDF/DOCX/Markdown/TXT lesson import and question-bank CSV | Additional catalogue blocks, executable learner sandboxes, HTML/PDF/Word export, and H5P, SCORM and QTI interoperability |
| 8. Verification | Production client build, persistent SQLite API tests, desktop workflow and responsive Chromium checks | Production security, accessibility and load audits, external storage/CDN, host monitoring, distributed rate limits, and deployment with the LMS |

## Seeded demonstration

Demo mode opens **ZIMSEC O-Level Computer Science** with eight modules and eleven lessons. The starting lesson is **Introduction to Binary Numbers**. The demo includes a binary converter, logic gate simulator, network topology diagrams, a flowchart ordering exercise, a pseudocode output exercise, a database filtering task, flashcards, an automatically marked quiz and a project rubric.

The demo curriculum is provisional. It contains no claimed official syllabus competencies, subject codes or assessment weightings. Use the account menu to switch between the demo administrator and learner. The learner is already enrolled in the seed course. You can enrol the same learner in new published courses at `learner@example.test`. Demo mode uses the separate `data/demo.sqlite` file.

## Setup

Prerequisites are Node.js 24+, npm, Poppler's `pdftotext` for PDF text extraction, and `unzip` for DOCX text extraction. The API integration tests also use `zip` for a generated fixture.

```sh
cd course-studio
npm ci
npm run build
npm run demo
```

The demo serves port `3000` and opens on the seeded course. `PORT` changes the port. The standalone author routes are `/studio` and `/studio/<id>`. The learner routes are `/learn` and `/learn/<id>`.

Use `npm start` to start the standalone app with demo access disabled. On the first start, supply `STUDIO_ADMIN_EMAIL`, `STUDIO_ADMIN_PASSWORD` of at least 12 characters, and optionally `STUDIO_ADMIN_NAME` through the process secret configuration. The initial administrator is created only if the address does not exist. Use HTTPS and set `STUDIO_SECURE_COOKIES=1` on HTTPS deployments. `STUDIO_DATABASE` selects an alternate persisted SQLite file. The default for `npm start` is `data/studio.sqlite`. Use the account menu to add instructors and learners.

## AI setup and limits

Set `STUDIO_AI_API_KEY` on the server to configure generation. `STUDIO_AI_MODEL` selects the model. The default is `gpt-4.1-mini`. `STUDIO_AI_ENDPOINT` can select a compatible HTTPS chat completions endpoint. The worker processes modules incrementally with a per-request timeout. It stores token counts and enforces three concurrent jobs per process and twenty jobs per author per day. Failed and interrupted jobs can be requested again. Restarted processes mark interrupted jobs failed rather than replaying potentially billable generation calls.

A teacher must select the relevant sources for a generation job. Retrieval ranks scoped text chunks lexically. Generated lessons must cite available chunks when source files are selected. PDF page locators come from text extraction. Word locators identify extracted text sections. The application previews generated blocks before author insertion. Provider responses were tested with an injected test provider. Live generation needs an externally configured key and was not run in the Cloud workspace.

## Backup and portability

Course JSON includes the working draft, supported interactive configuration, assessment keys, mappings, and up to 15 MB of referenced uploaded media per backup. Restore it through **New course → Import a file**. Treat backups as instructor-only material. Learner data, source chunks, historical versions, and audit records are in the SQLite database and require a consistent SQLite backup. Preserving external media requires continued access to the source URLs. Imported PDF and DOCX content retains extracted text and source locators. Layouts, embedded media and scanned pages require separate authoring or OCR.

The programming block exercises pseudocode tracing and does not execute learner submissions. Course pricing is metadata until integrated with a host payment and entitlement service. Assessment attempts and progress use the isolated gradebook and enrolments until mapped to the LMS.

## Verification

The final client build succeeded. All 18 API integration tests and both Chromium browser tests passed. The owner-preview origin responded with HTTP 200 for the seeded authoring route.

```sh
npm run build
npm test
STUDIO_CHROMIUM=/usr/bin/chromium npm run test:browser
```

The suites start temporary loopback servers and use disposable persistent SQLite databases. Use `STUDIO_CHROMIUM` for an installed Chromium or omit it to use Playwright's installed browser. The desktop suite creates a course with a module and lesson, edits and reorders blocks, reloads and recovers a draft, builds an assessment, previews, approves and publishes, enrols a learner, completes a lesson, submits a quiz, and verifies the resulting grade in the gradebook. The mobile test checks viewport fit and both collapsible side panels. API coverage includes migration replay, concurrency conflicts, ownership, enrollment, publication scheduling and stability, progress, assessment security and grading, certificates, backup and restoration, document and upload validation, CSV question banks, syllabus mapping, structured AI validation and failed-job recovery.
