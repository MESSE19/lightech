<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/transferlib.php');
require_login();
[$class, $school] = ly_class(required_param('id', PARAM_INT));
$ctx = context_coursecat::instance($class->id);
require_capability('local/lightyears:nameclass', $ctx);
if (!ly_manager($school)) {
    ly_error('School manager access required.');
}
$url = ly_url('transfer', ['id' => $class->id]);
$back = ly_url('admissions', ['id' => $class->id]);
ly_page($url, 'Promotion or transfer', $ctx);
header('Cache-Control: private, no-store');
$destinations = ly_transfer_destinations($class->id);
$students = [];
foreach (ly_roster(ly_cohort($class->idnumber)) as $student) {
    $students[$student->id] = fullname($student) . ' (' . $student->username . ')';
}
$action = optional_param('action', '', PARAM_ALPHA);
if ($action) {
    ly_post();
    $destination = required_param('destination', PARAM_INT);
    $studentid = required_param('student', PARAM_INT);
    if (!isset($destinations[$destination], $students[$studentid])) {
        ly_error('Choose a current student and a destination class you manage.');
    }
    if ($action === 'confirm') {
        ly_move_student($class->id, $destination, $studentid);
        redirect($back, 'Student moved. Verify the new register and issue new parent invitations.', null,
            \core\output\notification::NOTIFY_SUCCESS);
    }
}
echo $OUTPUT->header(), $OUTPUT->heading(s($school->name . ' · ' . $class->name), 2);
if (!$students || !$destinations) {
    echo html_writer::tag('p', 'You need a current student and another class you manage to make a move.');
} else if ($action === 'review') {
    echo html_writer::tag('p', s('Move ' . $students[$studentid] . ' to ' . $destinations[$destination] . '?'));
    echo html_writer::tag('p', 'The change takes effect now. Previous results stay in the original class. '
        . 'The school office must verify guardians and send new parent invitations.');
    echo ly_form($url, 'confirm', 'Move student now',
        '<input type="hidden" name="student" value="' . $studentid . '">' .
        '<input type="hidden" name="destination" value="' . $destination . '">');
} else {
    echo ly_form($url, 'review', 'Review class change',
        html_writer::label('Current student', 'menustudent') .
        html_writer::select($students, 'student', '', 'Choose student', ['required' => true]) .
        html_writer::label('New class', 'menudestination') .
        html_writer::select($destinations, 'destination', '', 'Choose class', ['required' => true]));
}
echo html_writer::link($back, 'Back to registration', ['class' => 'btn btn-secondary']), $OUTPUT->footer();
