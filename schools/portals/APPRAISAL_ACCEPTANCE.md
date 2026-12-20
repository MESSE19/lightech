# LightYears acceptance register

## Local verification on 14 December 2026

The pilot ran on an isolated Moodle 5.0.11+ installation with PHP 8.3 and MariaDB 11.4. All accounts, marks and writing samples used for verification were synthetic. The appraisal’s 32% tracker and 35% narrative remain the original baselines. School reviewers still need to agree the weights and confirm the outcomes.

- **31 classroom checks passed.** The course teacher created a pathway linked to a competency. Moodle denied cross-course setup and duplicate creation. The learner saw the correct activities and feature feedback for ungraded work and released scores of 0, 2 and 3. The independent online submission was saved. A review stayed private until release. A teacher recorded proficiency separately. Checks also covered hidden marks, three 50-mark guides, portal buttons, director permissions and three fee states.
- **Eight transfer checks passed.** The test moved a learner from Form 3 to Form 4 and then between two schools. It checked destination listing, guardian denial, a full class, changed membership, suspended subject access, revoked guardian access and retention of a paper mark.
- **Moderation.** Two synthetic CSVs contained 33 paired ratings. The comparison found the single deliberate difference. The tool rejected an incomplete decision and a changed source file. A completed review produced the expected totals, including zero. Agreement on synthetic records gives no estimate of real marker reliability.
- **12 family checks passed.** The teacher previewed and shared a different rating for each of two terms. The test checked unassessed skills, stale writes, saved history, home practice, private marking notes, learner access, unlinked accounts, arrears, withdrawal, guardian editing restrictions and revocation. Both the term register and review page rendered under a teacher account in the Moodle command-line environment. Browser and phone testing remains open.
- **Administration.** Running each setup command twice produced one academy and six course competency links. Catalogue review found repeated synthetic titles. The upgrade to plugin version 2026121402 preserved the earlier paper result with an empty writing review.
- **Recovery.** Moodle started from isolated restored databases and file stores before and after the family review upgrade. The first copy matched six file checksums. The second recovery confirmed a saved family review, an older paper mark, competency links, marking criteria, teacher permissions and content hashes for all four Moodle file records. Repeat on staging with current school data and test sign-in and uploads.

The three PHP checks in this folder require the isolated localhost fixture and the path to its Moodle config.php. Run the framework creator before the classroom and family checks. The transfer check changes the fixture's cohort removal setting. Keep these utilities outside the web root.

| Appraisal area | Local acceptance evidence | Release gate still required |
| --- | --- | --- |
| LMS infrastructure | Moodle 5.0 local integration checks, shared start page, role-aware buttons and English course links | Test the deployed version on staging, cron, browser sessions and Moodle App |
| School and user management | Four school categories, Form 1–6 conventions, invitations, immediate promotion and transfer with capacity controls | Test each school role against every other school, previous teacher access and independent enrolments |
| Curriculum and course organisation | English course authoring, skill pathway installer and library resource link validation | Approve the final subject taxonomy and assign every course an owner |
| Competency learning | Six skills, suggested prerequisites, knowledge, dispositions, four observable indicators per skill and a three-level register. Passing the diagnostic leaves proficiency for teacher review. | Approve the descriptors and scale, measure transfer to unseen work and agree progression rules |
| Assessment and marking | Versioned 50-mark narrative, descriptive and expository guides, criterion-level evidence instructions and moderation worksheet | Two markers must independently score anonymised scripts and record disagreements before high-stakes use |
| Digital library | Teacher can attach a public library resource or get a skill-specific library search | Test the live API/session policy and confirm rights for each uploaded resource |
| Analytics and family engagement | Family shows dated submissions and teacher-shared writing ratings across saved terms in the current class. Learners see released feature evidence across two attempts. Director shows aggregate results and mark counts by school and term. | Verify reports with school representatives. Decide which historic records families may access after a class change. Extend reviews beyond the writing pilot after approval. |
| Teacher development | Staff-only course setup creates a hidden, manually enrolled academy for baseline marking, micro-teaching evidence and independent verification. | Approve the coach standard, internal award wording, expiry and renewal. Pilot observations, verification and continuing professional development before issuing awards. |
| Security, integration and scale | Capability checks, course-scope checks, validated library host, session-safe subdomain redirects, no cross-school class lookup | Run a security review, privacy review, backup restoration and load test |
| Mobile and connectivity | Buttons have touch targets, clear labels and responsive layout | Test Moodle App uploads, low-bandwidth pages and interrupted submissions on representative phones |

## Marking standard

The three 50-mark guides use the Foundation Group criteria. An authorised teacher can attach one version to a hidden, unused 50-point assignment. The local comparison utility matches independent marker records by script, guide version, genre and criterion. It reports exact agreement, absolute gaps and each disagreement. A moderator records the judgement and reason. Teacher approval is the default for the separate AI grading plugin. No automated decision establishes that the school instrument is valid.

## Additional findings to close

| Appraisal finding | Acceptance evidence still needed |
| --- | --- |
| Common identifiers, curriculum taxonomy and duplicate titles | Review the two reported geography titles against owners, content, term and level. Approve a naming register and keep identifiers stable through edits. |
| Term management, promotion and transfer | Check scheduling, term closure, duplicate memberships and former teacher access with each school. The current workflow handles immediate individual moves. |
| Competency register, profiles and portfolios | Approve skill IDs, descriptors, prerequisite relationships, knowledge, skills and dispositions. Review real learner portfolios and decisions on independent work. |
| Personalised practice and progression | Six narrative skills have distinct practice materials. Demonstrate interventions and reassessment on real pilot scripts and record delayed independent transfer. |
| Moderation and instrument validation | Assign two independent markers; seal submissions before comparison; preserve adjudications and descriptor versions; repeat on fresh scripts. Descriptive agreement is an input to validation. |
| Exemplars, targeted intervention and research | Curate licensed, anonymised exemplars; record per-criterion feedback, follow-up intervention and independent outcomes over time. |
| Library review, versioning and rights | Follow a published resource from its competency to its library record and verify provenance, current approval, accessible preview and withdrawal behaviour. |
| Privacy and operational readiness | Rehearse export, retention and deletion on linked accounts, failed uploads, repeat submissions and concurrent edits. Restore a backup into a clean installation and verify files, marks and permissions. |
| Scale and adoption | Measure mobile traffic and response times with representative classes. Repeat the English pilot in another subject only after school review of the outcomes. |
| Appraisal scores and publication | The supplied PDF uses 35% in its narrative and 32% in its tracker with different family-report credit. Preserve that baseline discrepancy. Recalculate once evidence and weights have been agreed. |

## Pilot definition

Start with one Form 3 English class, one narrative prompt and one teacher pair. Record a diagnostic script, criterion scores, feedback, practice task, independent reassessment and moderated decision. Compare the same criterion on the two pieces. Add descriptive and expository genres only after the first pilot is stable.
