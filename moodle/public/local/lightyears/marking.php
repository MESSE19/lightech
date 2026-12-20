<?php
require_once(__DIR__.'/../../config.php');
require_login();
$research=optional_param('view','teacher',PARAM_ALPHA)==='research';
$system=context_system::instance();
$id=$DB->get_field('course','id',['idnumber'=>'LY-ENGLISH-WRITING']);
$teacher=$id && is_enrolled(context_course::instance($id),null,'mod/assign:grade',true);
if (!is_siteadmin() && ($research || (!$teacher && !has_capability('local/lightyears:englishresources',$system)))) {
    throw new required_capability_exception($system,$research?'moodle/site:config':'local/lightyears:englishresources','nopermissions','');
}
$title=$research?'Developmental marking research':'English teachers’ marking workshop';
$PAGE->set_context($system);
$PAGE->set_url('/local/lightyears/marking.php',['view'=>$research?'research':'teacher']);
$PAGE->set_pagelayout('standard');
$PAGE->set_title($title);
$PAGE->set_heading($title);
echo $OUTPUT->header();
if ($research) {
?>
<p>Foundation Group of Schools · Form 3 composition pilot · Working framework 3.2</p>
<h2>What the pilot tells us</h2>
<p>The research record reports 12 timed compositions, a range of 19–36 out of 50 and a mean of 28.33. These whole-composition totals cannot establish mastery of individual criteria. The marker reference examines three scripts. Two address prize-winning experiences; the third develops a family disclosure under a different prompt.</p>
<table class="generaltable"><caption>Three distinct teaching decisions</caption><thead><tr><th>Opening</th><th>Textual diagnosis</th><th>Follow-up task</th></tr></thead><tbody>
<tr><td>Community celebration</td><td>Weather precedes the gathering. The crowd, music and dance contest later give the narrator a personal stake. Starting the analysis at the party would erase the delay.</td><td>Try two entry points. On an unseen prompt, check whether a reader can infer the situation and personal stake together.</td></tr>
<tr><td>Career Day</td><td>The opening announces the assignment. Singing ambition and the borrowed outfit later explain why the day matters. A clothing inventory delays the connection.</td><td>Turn commentary about writing the essay into an action inside the scene. Repeat with a different occasion.</td></tr>
<tr><td>Family disclosure</td><td>The return from the borehole gives the family scene a physical anchor. The buckets matter because someone is carrying them. Later detours weaken the line toward disclosure.</td><td>Order four event cards and justify each transition. Check whether the first body paragraph develops the expectation established in the opening.</td></tr></tbody></table>
<h2>Design decision: fix the unit and scale</h2>
<p>Start with the candidate’s first sentence. Record where the opening gives way to sustained development, including any ineffective lead-in. Record later material that performs introductory work separately. This makes boundary disagreements visible.</p>
<p>The sources explore three different scoring decisions: a five-mark allocation in a 50-mark composition; a /10 marker trial with five criteria scored 0–2; and a /15 developmental profile that adds a distinction for exceptional control. Record the chosen purpose, scale and descriptor version before collecting ratings. Treat each as provisional. No official ZIMSEC standard or validated conversion between scales is established here.</p>
<h2>Run an independent moderation trial</h2>
<ol><li>Give two markers the same anonymised scripts, prompts and descriptors. Withhold earlier totals and case interpretations until both have submitted.</li><li>For each criterion, quote a phrase and explain its effect. A named date can leave the situation unclear; the pronoun “I” can refer merely to the writer discussing an assignment.</li><li>Count exact boundary matches separately from exact rating matches per criterion. Record numerator and denominator. Equal totals can conceal different diagnoses.</li><li>Classify each disagreement by boundary choice, interpretation of the criterion or quality threshold. Preserve both independent records and the reason for the moderated decision.</li><li>Test revised descriptors on fresh scripts, including strong reflective openings. Reassess each intervention using both a guided revision and an unaided response to a different prompt.</li></ol>
<h3>Printable moderation record</h3><p>Script code ______ Marker ______ Prompt ______ Scale/version ______ First and last sentence ______ Reason for boundary ______</p>
<table class="generaltable"><thead><tr><th>Criterion</th><th>Quotation and effect</th><th>Independent score</th><th>Moderated decision and reason</th></tr></thead><tbody>
<?php foreach (['Orientation','Character / perspective','Narrative interest','Detail selection','Progression / control'] as $c) {echo '<tr><td>'.$c.'</td><td>________________</td><td>______</td><td>________________</td></tr>';} ?>
</tbody></table><p>Teaching target __________ Guided revision evidence __________ Independent transfer evidence __________</p>
<?php } else { ?>
<p>A classroom workshop for reading, revising and reassessing narrative openings.</p>
<h2>Compare two openings</h2>
<blockquote><p>A. It was a sunny day. Our school was very busy. I am going to explain what happened when the visitors came.</p>
<p>B. By the time the visitors reached our table, the ink on our map had run into the river we had drawn. Nyasha turned the sheet towards me. “You know the route,” she said.</p></blockquote>
<p>Read both aloud. Ask a partner what the narrator must do next and which words led them there. Try a reflective alternative that creates a different expectation.</p>
<table class="generaltable"><caption>Read for five narrative functions</caption><thead><tr><th>Criterion</th><th>Worked reading of B</th><th>Conference question</th></tr></thead><tbody>
<tr><td>Orientation</td><td>A table, visitors and a damaged map establish an intelligible situation.</td><td>What can a reader picture by sentence two?</td></tr>
<tr><td>Perspective</td><td>“You know the route” places responsibility on the narrator.</td><td>Whose decision matters?</td></tr>
<tr><td>Interest</td><td>The visitors need directions just as the map becomes difficult to use.</td><td>What specific uncertainty carries forward?</td></tr>
<tr><td>Detail</td><td>The spreading ink both evokes a river and changes what the characters can do.</td><td>Which detail could disappear without changing the scene?</td></tr>
<tr><td>Progression</td><td>Arrival leads to discovery, then to a personal challenge.</td><td>What next sentence would follow naturally?</td></tr></tbody></table>
<h2>Mark one strength and one next step</h2>
<p>On the provisional classroom scale, record 0 for absent evidence, 1 for partial or unclear evidence, 2 for an independently effective choice and 3 for precise, integrated control. Quote the phrase behind each judgement.</p>
<p><strong>Worked judgement.</strong> Perspective in B earns a defensible 2/3. Nyasha’s line singles out the narrator. To test a 3, try a brief reaction that reveals why this narrator hesitates. Keep the revision only if it sharpens the predicament.</p>
<ul><li><strong>0–1 · Teach and retry.</strong> Arrange three cards: person, immediate problem, next action. Write two connected sentences. Can a partner identify the problem?</li><li><strong>2 · Refine.</strong> Rewrite one line in two ways. Explain which better reveals the character while preserving the original strength.</li><li><strong>3 · Transfer.</strong> Open a new story through humour or reflection. Ask another reader to identify the expectation it creates.</li></ul>
<h2>A 25-minute writing conference</h2>
<ol><li><strong>5 minutes.</strong> Compare A and B. Underline the words that shape your expectations.</li><li><strong>8 minutes.</strong> Write an opening about a promise that becomes difficult to keep. Exchange drafts and mark where the situation becomes clear.</li><li><strong>7 minutes.</strong> Choose one criterion. Give feedback: “When you wrote ___, I understood ___. Try ___ so the reader can ___.” Revise one sentence.</li><li><strong>5 minutes.</strong> Read the revision aloud and record what changed. Next lesson, write an unaided opening about a visitor who arrives earlier than expected. Compare the same criterion across both pieces.</li></ol>
<h3>Printable conference record</h3><p>Student code ______ Criterion ______ Evidence from first draft ____________________</p><p>Teaching move ____________________ Revised evidence ____________________ Fresh-task evidence ____________________</p>
<?php }
echo $OUTPUT->footer();
