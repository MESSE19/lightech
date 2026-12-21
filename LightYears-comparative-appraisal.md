# LightYears systems appraisal

15 December 2026 · Decision for a school group

**Pilot Moodle for teaching. Pilot Lite separately for administration. Defer a group-wide launch.** Moodle has a stronger way to show what a learner did after feedback. Lite has a stronger way to show how a school arrived at a timetable or a learner's fee balance. The choice depends on the problem the school needs to solve first.

## How the ratings work

The primary decision here is which product to pilot as a school LMS. Teaching and assessment therefore carry 40% together. Scores are judgments on the available implementation and evidence. A 5 means a usable starting point with material gaps, an 8 means a strong workflow suitable for controlled evaluation, and a 10 would require convincing evidence in representative schools. The totals are rounded weighted averages. They do not measure percentage completion.

| Criterion | Weight | Moodle and portals | Lite | Basis |
|---|---:|---:|---:|---|
| Teaching and learning | 25% | 9 | 5 | Guided practice and fresh work versus published exercises and feedback |
| Assessment and evidence | 15% | 8 | 5 | Marking guides, moderation and term snapshots versus mutable submissions and separate assessor verification |
| School administration | 20% | 5 | 9 | Admissions and transfers versus detailed timetabling, attendance, fees and staff workflows |
| Family and leadership reporting | 10% | 8 | 4 | Guardian reviews and school aggregates versus learner progress and submitted management reports |
| Campus access and device management | 10% | 6 | 8 | Moodle handles class access changes during transfers. Lite also records device policies, approvals and simulated remote actions |
| Maintainability and repeatable testing | 10% | 6 | 7 | Plugin and external pilot scripts versus modular Django tests with uneven coverage |
| Deployment evidence | 10% | 5 | 5 | Earlier Moodle recovery exercise, different target version. Lite tested locally with SQLite |
| **Weighted score** | **100%** | **7.0** | **6.2** | **For an LMS-led decision** |

## What should change the decision

### Moodle and school portals

The strongest feature is the sequence a teacher can review. A learner receives a diagnostic score, sees targeted practice where indicated and writes a new piece. The teacher makes a separate proficiency judgment. A term review can preserve what was shared with the family even as later evidence changes. This deserves more weight than a count of available plugins.

The custom workflow is narrow. The family review selects a named English narrative framework. A maths department cannot assume its own evidence will appear there merely by creating a Moodle course. Test a second subject before committing to a group-wide model. Two teachers should independently mark the same anonymised work and examine disagreements by criterion. Synthetic agreement checks demonstrate the comparison tool only.

The fee screen updates a balance by learner, class, period and currency. It can tell a parent what is owed, but by itself cannot explain which receipts, reversals or credits produced that figure. Avoid maintaining a second editable balance if a bursar already uses another system.

Evidence includes [pathway logic](../moodle/public/local/lightyears/pathwaylib.php), [review selection](../moodle/public/local/lightyears/reviewlib.php), [fees](../moodle/public/local/lightyears/fees.php) and the [pilot register](../schools/portals/APPRAISAL_ACCEPTANCE.md).

### Lite

The timetable is the most mature operational feature. Exact slot designation gives planners control and makes conflicts explainable. It also leaves staff responsible for choosing periods beforehand. Measure hours spent preparing slots and resolving conflicts before claiming automatic scheduling saves time.

Fee calculations separate currencies and account for reversed payments and approved credits. The summary floors outstanding amounts at zero. Verify how bursars see excess credit and reconcile it to the next term. A financial hold can block exercise access. Agree what remains available during disputes and apply one policy across both portals.

Three design decisions need attention before official records are entrusted to Lite.

1. **Preserve marked work.** The submission view reuses the existing record and the form edits its text. An earlier mark and competency evidence can remain attached to revised writing. Freeze marked versions and create linked attempts. Test that an assessor can retrieve exactly what was graded.
2. **Target exercises to classes.** The learner list and submission lookup use school and publication status. Add enrolment or class targeting so that two forms studying the same subject receive the right work.
3. **Retain published schedules.** Confirmed deletion logs metadata and removes the timetable and related records. Archive published versions and verify that the office can reconstruct an earlier term.

Evidence includes [submission and marking](../lite/adaptive/views.py#L56), [submission form](../lite/adaptive/forms.py), [finance](../lite/finance/services.py), [timetable deletion](../lite/timetable/views.py#L182) and [device integration limits](../lite/ENGINEERING_ARCHITECTURE.md).

## Verification and limits

- Lite passed the Django system check. An isolated SQLite run with Python 3.12 and a faster test-only password hasher passed 129 of 130 tests. The [syllabus import test](../lite/content_library/tests.py#L152) raised FileNotFoundError because disenova.zip was absent. Supply a small self-contained test fixture. The project guidance specifies Python 3.11 and the Windows launcher requests 3.13. Standardise the supported setup.
- 67 timetable tests and 38 device tests account for 105 of 130 tests. Only three finance tests were found, all focused on access decisions. Expand coverage of payments, credit, assessment history and reports.
- PHP 8.3 syntax checks passed for all 48 PHP files under the custom plugin, school portals and English folder. The [Moodle source](../moodle/public/version.php) is 5.3.1+. The earlier register describes 31 classroom, eight transfer and 12 family checks on 5.0.11+. The configured isolated installation was unavailable in this checkout. Those 51 checks remain historical evidence.
- This review used the unpacked source and supporting documentation. It does not certify archived builds, browser usability, accessibility, live provider behaviour, production security or performance.

## Pilot decision

Start with one class and one term. Use Moodle for teaching, marks and guardian feedback. Run Lite in parallel against sample administrative records. Reconcile the same roster, a transfer, a fee reversal and one timetable revision. Compare actual teacher and bursar time with the existing process.

Before expanding, repeat the Moodle checks on the intended version, verify a restored backup, test interrupted submissions on school phones and confirm that changed enrolments and guardian links take effect. For Lite, close the recordkeeping gaps and repeat tests on the intended database. Require school staff to sign off on representative records and unresolved exceptions.

Only fund integration if both pilots show value. Assign one owner to each record type, use stable school and learner identifiers, and reconcile imports before automating them. Keep marks in Moodle and use a single approved finance ledger. If the only urgent problem is scheduling and fees, start with Lite and defer the cost of operating two systems.
