# LightYears school portals

## Local build

The new pilot covers six Forms 2–4 English composition skills. A course teacher can publish a skill, choose a section and a class target, and attach a page or collection from the existing library. The diagnostic, practice and reassessment live inside the selected Moodle course. Each assignment creates a gradebook item. The teacher can adjust their contribution to the course total in gradebook setup.

| Planned address | Destination | Access |
| --- | --- | --- |
| teacher.lightyears.tech | Moodle teaching workspace | The signed-in user's course roles determine teaching actions |
| family.lightyears.tech | Existing Moodle family report | Existing child links, class membership and financial release rules apply |
| learn.lightyears.tech | Moodle writing pathways | Enrolled courses and their activity restrictions |
| academy.lightyears.tech | Staff development course | Staff enrolment and course visibility |
| director.lightyears.tech | Group term report | System-level reporting capability |
| library.lightyears.tech | Existing library and catalogue | The library manages its own access |

Teacher, family and learn are entry addresses. A temporary redirect takes the user to the matching page on the canonical Moodle host. This preserves Moodle sign-in and mobile course links without sharing a session cookie across subdomains. Resource links send the browser directly to the library. This build does not create library accounts or exchange identity tokens.

## Run a pilot with one class

1. Open **My workspace**, find a subject you can edit and choose **Writing pathways**. A learner uses **Start here → Learning** or opens the course directly.
2. Select a skill, the section for the activities and the target out of four. These teacher-selected thresholds are for the pilot. The four observable features appear on the assignment.
3. Use **Find a library resource** to choose a public resource or collection. Paste its link into the form, or leave the field blank for a search using the skill’s keywords. Select **Add these three activities**.
4. Ask the learner to submit the diagnostic. Read the response, award one point for each demonstrated feature and enter feedback. Keep a mark in review while moderating it, then set the Moodle marking workflow to **Released**.
5. Below the target, the learner can open the worked example and practice. Once a diagnostic score is released, including zero, the fresh independent task opens. Compare the two submissions using the same four features.
6. When the course already has a suitable Moodle competency and the teacher has permission, select it during setup. All three activities are linked. The teacher decides proficiency from the evidence. Activity completion alone grants no mastery award.

7. On new pathways, teachers with grading form permissions receive a four-feature Moodle marking guide for both pieces. Enter 1 for each feature demonstrated independently and 0 for each feature needing work. After release the learner sees both reviews and a suggested next exercise. Use **Review learner competencies** to record the evidence supporting your judgement.

## Share a writing review with a family

1. In **Writing pathways**, choose **Review learner competencies**. Read the learner's independent work before rating a skill. Include a note for colleagues about the evidence.
2. In **My workspace**, select **Enter term marks** for the class subject. Choose the term used in Fees, save the paper mark and open **Prepare review** beside the learner. It opens in a new tab.
3. Check the name, course, term and assessment dates. Tick only the writing skills assessed this term. The preview shows the skill, assessment date, rating and any exercise for home practice.
4. Choose **Share with term report**. The learner and their linked guardian can see the saved review under **Family** when the report is cleared. The marker's private note and the student's script stay in Moodle. A later rating leaves each previously shared term intact.
5. To correct a published review, use **Manage review**. Select the full set of skills to share and choose **Replace shared review**. **Withdraw this review** removes just that term's writing review from the report. It preserves the paper mark and Moodle competency record.

The review uses the three-level narrative framework created by this pilot. A teacher needs grade editing, competency viewing and competency grading permissions. The learner must be on the class register and actively enrolled in that subject. Separate groups restrict the teacher's register. School staff should confirm the year and term because existing term labels are free text.

## School office

Open the class registration page and select **Promote or transfer a student**. Select the learner and new class, then review both before choosing **Move student now**. A manager must have authority over both schools. For cohort sync, select **Suspend enrolment and remove roles** before using transfers. This preserves previous subject records. Review any separately managed subject enrolments first. Confirm the destination register and issue fresh guardian invitations. Earlier term results stay with the original class.

## Prepare deployment later

**Competency register.** Run `php local/lightyears/cli/writing_framework.php --courseid=ID` to create the group’s versioned six-skill narrative framework and link it to one course. Each skill includes observable criteria and a fresh independent task. Running it again preserves existing descriptors. A classroom mark opens practice; a teacher separately evaluates the evidence for proficiency. For catalogue cleanup, `php local/lightyears/cli/catalogue_review.php` lists repeated course names with their IDs and categories for review.

**Marking guides.** In the teaching workspace, choose **Composition marking guides** beside a course. Create a hidden assignment worth 50 points. Before any submission or grade exists, attach the narrative, descriptive or expository guide. Review the descriptors and publish the assignment when ready. Each criterion has space in Moodle for a mark and feedback.

**Moderation.** Each marker independently prepares a UTF-8 CSV with the header `script,marker,version,genre,criterion,score,evidence`. Use anonymous script codes, the version from the JSON instrument, the genre name, a one-based criterion number, an integer mark and a short anonymised evidence note. Quote fields containing commas. Use every criterion once for each script. Run `php compare-markers.php composition-v1.json marker-a.csv marker-b.csv` with the appropriate file paths. The JSON output lists disagreements for adjudication. Keep marker files and the adjudication record in restricted school storage.

**Adjudication.** Save the JSON comparison as a UTF-8 file. A third reviewer fills in only `moderated_score` and `reason` for each disagreement. Run `php compare-markers.php composition-v1.json marker-a.csv marker-b.csv review.json moderator03` to check the source fingerprints, score bounds and reasons and produce the final totals. Store the final JSON separately. Each criterion includes the sample count, mean absolute gap and unweighted Cohen’s kappa. A null kappa indicates insufficient pairs or zero denominator. The school controls independent collection and restricted storage of the files. This utility runs offline and leaves grade publication with the teacher.

**Director report.** A site administrator can open **Start here → Director**. To delegate access, grant `local/lightyears:groupreport` at system level to the authorised director. The report uses recorded paper marks and shows the number behind each mean.

**Teacher academy.** Run `php local/lightyears/cli/create_academy.php --categoryid=ID` using the intended staff category. It creates one hidden course with manual enrolment. Enrol coaches as editing teachers and participating staff as learners in this course. Check the access list before opening it. The baseline, evidence portfolio and independent verification each require coach feedback. Completing the course does not automatically confer certification.

This ZIP updates an existing local_lightyears installation. Merge its local/lightyears directory under the Moodle web root containing mod and local. Keep the portals directory outside the web root. Compare the local plugin version, database schema and capability declarations with the deployment before applying changes. Back up the database, code and file store first. Run the standard Moodle upgrade to register the reporting capability and add the nullable writingreview field to local_lightyears_result, then purge caches. Earlier paper marks start with a blank review.

Use the included Caddyfile only if Caddy serves the site. On another HTTPS edge, configure the same five fixed redirects. Point just the new teacher, family, learn, academy and director names to the Moodle edge using individual DNS records. Keep the existing library address and certificate. Issue certificates for the new names at that edge and confirm that each root request redirects to its exact Moodle destination. No wildcard DNS or wildcard session cookie is needed. Enable **Site administration → Plugins → Local plugins → LightYears portal addresses → Use public portal subdomains** after all five redirects work. The default uses Moodle-relative links for local and staging use.

## Verify with test accounts

Use a teacher and learner in a test course, a teacher from another school and a guardian linked to a test child. Verify that the other teacher cannot add activities to the first course and that the guardian sees only the linked child. With a target of three, test an unmarked submission, a released zero, a released two and a released three. Practice should appear only for zero and two. Reassessment should appear for all three released marks. Retrying creation must leave one set of activities. Check that clicking the optional resource reaches the selected library page. Test a custom library link and the blank-field search. The Moodle integration test in tests/pathway_test.php covers creation, duplicate protection, course permissions and the saved grade restrictions.

## Next evidence to collect

Compare independent human marks on anonymised scripts, record disagreements by criterion and agree adjustments before adopting the instrument for high-stakes marking. Record comparable pre- and post-intervention evidence before revising the appraisal percentage. Ask a teacher and guardian to verify the writing review on a phone. Agree the certification standard with the school before issuing awards.
