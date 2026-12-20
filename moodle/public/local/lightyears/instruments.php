<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/instrumentlib.php');
$course = get_course(required_param('courseid', PARAM_INT));
require_login($course);
$ctx = context_course::instance($course->id);
require_capability('mod/assign:grade', $ctx);
$url = new moodle_url('/local/lightyears/instruments.php', ['courseid' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_context($ctx);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title('Composition marking guides');
$PAGE->set_heading(format_string($course->fullname));
$notice = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();
    $cm = get_coursemodule_from_id('assign', required_param('cmid', PARAM_INT), $course->id, false, MUST_EXIST);
    try {
        ly_attach_composition_guide($cm->id, required_param('genre', PARAM_ALPHA));
        redirect(new moodle_url('/mod/assign/view.php', ['id' => $cm->id]), 'Marking guide attached. Review it before showing the assignment.');
    } catch (DomainException $e) {
        $notice = $e->getMessage();
    }
}
$r = ly_composition_instrument();
echo $OUTPUT->header(), $OUTPUT->heading('Form 3 composition marking guides', 2);
echo html_writer::tag('p', 'Each genre has its own 50-mark guide. Record the evidence for each score and give the learner one action to try.');
if ($notice) {
    echo $OUTPUT->notification(s($notice));
}
$choices = [];
$eligible = $DB->get_fieldset_sql('SELECT a.id FROM {assign} a WHERE a.course = ? AND a.grade = 50
    AND NOT EXISTS (SELECT 1 FROM {assign_submission} sub WHERE sub.assignment = a.id)
    AND NOT EXISTS (SELECT 1 FROM {assign_grades} g WHERE g.assignment = a.id)', [$course->id]);
foreach (get_fast_modinfo($course)->get_instances_of('assign') as $cm) {
    if (!$cm->visible && $cm->uservisible && !$cm->deletioninprogress && in_array($cm->instance, $eligible)
            && has_all_capabilities(['moodle/course:manageactivities',
            'moodle/grade:managegradingforms'], $cm->context)) {
        $choices[$cm->id] = $cm->get_formatted_name();
    }
}
if ($choices) {
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::label('Hidden 50-point assignment', 'ly-guide-cm'),
        html_writer::select($choices, 'cmid', '', ['' => 'Choose assignment'], ['id' => 'ly-guide-cm', 'required' => true]),
        html_writer::label('Genre', 'ly-guide-genre'),
        html_writer::select(array_combine(array_keys($r['genres']), array_map('ucfirst', array_keys($r['genres']))),
            'genre', '', ['' => 'Choose genre'], ['id' => 'ly-guide-genre', 'required' => true]),
        html_writer::tag('button', 'Attach marking guide', ['class' => 'btn btn-primary', 'type' => 'submit']), html_writer::end_tag('form');
} else {
    echo html_writer::tag('p', 'To attach a guide, an editing teacher can create a hidden assignment worth 50 points and return here.');
}
foreach ($r['genres'] as $genre => $rows) {
    $table = new html_table();
    $table->head = ['Criterion', 'Marks', 'Evidence to look for'];
    foreach ($rows as [$name, $max, $description]) {
        $table->data[] = [s($name), $max, s($description)];
    }
    echo $OUTPUT->heading(ucfirst($genre), 3), html_writer::table($table);
}
echo html_writer::tag('p', s($r['version']) . ' · Internal developmental assessment.'), $OUTPUT->footer();
