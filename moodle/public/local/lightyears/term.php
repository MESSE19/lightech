<?php
require_once(__DIR__.'/../../config.php');
require_once(__DIR__.'/reviewlib.php');
$course = get_course(required_param('courseid', PARAM_INT));
require_login($course);
$ctx = context_course::instance($course->id);
require_capability('moodle/grade:edit', $ctx);
[$class] = ly_class($course->category);
$period = trim(optional_param('period', '', PARAM_TEXT));
if (core_text::strlen($period) > 80) {ly_error('Use up to 80 characters for the term.');}
$url = ly_url('term', ['courseid'=>$course->id, 'period'=>$period]);
ly_page($url, 'Paper marks · '.$course->fullname, $ctx);
$roster = ly_term_roster($course);
$canreview = has_all_capabilities(['moodle/competency:usercompetencyview', 'moodle/competency:competencygrade'], $ctx);
$key = ['courseid'=>$course->id,'classid'=>$class->id,'period'=>$period];
$fingerprint = static fn($score,$max) => hash('sha256', $score.'|'.$max);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ly_post();
    if ($period === '') {ly_error('Choose the term first.');}
    $scores = required_param_array('score', PARAM_RAW_TRIMMED);
    $maxima = required_param_array('maximum', PARAM_RAW_TRIMMED);
    $original = required_param_array('original', PARAM_ALPHANUM);
    if (count($scores) !== count($roster) || count($maxima) !== count($scores) || count($original) !== count($scores)) {
        ly_error('The register changed or the form was incomplete. Reload before saving.');
    }
    $lock = \core\lock\lock_config::get_lock_factory('local_lightyears')->get_lock('paper-'.$course->id,5);
    if (!$lock) {ly_error('Another teacher is saving. Retry shortly.');}
    try {
        $tx = $DB->start_delegated_transaction();
        foreach ($roster as $uid=>$person) {
            $score = $scores[$uid] ?? null;
            $max = $maxima[$uid] ?? null;
            if ($score === null || $max === null || !isset($original[$uid])) {ly_error('Reload the register and retry.');}
            if (hash_equals($original[$uid], $fingerprint($score,$max))) {continue;}
            $row = $DB->get_record('local_lightyears_result', $key+['studentid'=>$uid]);
            if (!hash_equals($original[$uid], $fingerprint($row->score ?? '', $row->maxscore ?? '100'))) {
                ly_error('A mark changed since this page was opened. Reload to see it.');
            }
            if ($score === '' && !$row) {continue;}
            foreach ([$score,$max] as $value) {
                if (!preg_match('/^\d{1,5}(\.\d{1,2})?$/D',$value)) {ly_error('Use a numeric mark and maximum for '.fullname($person).'.');}
            }
            if ((float)$max <= 0 || (float)$score > (float)$max) {ly_error('Check the mark and maximum for '.fullname($person).'.');}
            $data = (object)($key+['studentid'=>$uid,'score'=>$score,'maxscore'=>$max,'markerid'=>$USER->id,'modified'=>time()]);
            if ($row) {$data->id=$row->id; $DB->update_record('local_lightyears_result',$data);}
            else {$DB->insert_record('local_lightyears_result',$data);}
        }
        $tx->allow_commit();
    } finally {$lock->release();}
    redirect($url,'Marks saved. Fee clearance is checked whenever the report is opened.');
}
header('Cache-Control: private, no-store');
echo $OUTPUT->header();
?>
<form method="get"><input type="hidden" name="courseid" value="<?= $course->id ?>">
<label>Year and term as recorded in Fees <input required name="period" maxlength="80" list="terms" placeholder="2026 Term 3" value="<?= s($period) ?>"></label>
<datalist id="terms"><?php foreach ($DB->get_fieldset_select('local_lightyears_fee','DISTINCT period','classid=?',[$class->id]) as $p) {echo '<option value="'.s($p).'">';} ?></datalist>
<button class="btn btn-outline-primary">Open mark register</button></form>
<?php if ($period && $roster) {
    $rows = $DB->get_records_menu('local_lightyears_result', $key, '', 'studentid,id');
    $saved = $rows ? $DB->get_records_list('local_lightyears_result','id',array_values($rows)) : [];
?>
<form method="post" action="<?= $url->out() ?>"><input type="hidden" name="sesskey" value="<?= sesskey() ?>">
<h3><?= s($period) ?></h3><p>Copy the final mark from each paper. Leave an unmarked paper blank. Saving makes marks available to cleared students.</p>
<div class="table-responsive"><table class="table"><thead><tr><th>Student</th><th>Mark</th><th>Out of</th>
<?php if ($canreview) {echo '<th>Writing review</th>';} ?></tr></thead><tbody>
<?php foreach ($roster as $uid=>$person) { $r=$saved[$rows[$uid] ?? 0] ?? null; ?>
<tr><th scope="row"><?= s(fullname($person)) ?> <small><?= s($person->username) ?></small></th>
<td><input aria-label="Mark for <?= s(fullname($person)) ?>" type="number" min="0" max="99999.99" step=".01" name="score[<?= $uid ?>]" value="<?= s($r->score ?? '') ?>"></td>
<td><input aria-label="Maximum for <?= s(fullname($person)) ?>" type="number" min=".01" max="99999.99" step=".01" required name="maximum[<?= $uid ?>]" value="<?= s($r->maxscore ?? '100') ?>">
<input type="hidden" name="original[<?= $uid ?>]" value="<?= $fingerprint($r->score ?? '',$r->maxscore ?? '100') ?>"></td>
<?php if ($canreview) {
    echo '<td>';
    if ($r) {
        echo html_writer::link(ly_url('review', ['courseid' => $course->id, 'studentid' => $uid, 'period' => $period]),
            $r->writingreview ? 'Manage review' : 'Prepare review',
            ['class' => 'btn btn-outline-primary', 'target' => '_blank', 'rel' => 'noopener']);
    } else {
        echo 'Save a mark first';
    }
    echo '</td>';
} ?></tr>
<?php } ?></tbody></table></div><button class="btn btn-primary">Save paper marks</button></form>
<?php } else if (!$roster) {echo '<p>No enrolled students from this class are visible to your account.</p>';}
echo $OUTPUT->footer();

