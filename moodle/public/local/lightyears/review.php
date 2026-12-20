<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/reviewlib.php');

$course = get_course(required_param('courseid', PARAM_INT));
require_login($course);
$studentid = required_param('studentid', PARAM_INT);
$period = trim(required_param('period', PARAM_TEXT));
$params = ['courseid' => $course->id, 'period' => $period];
$back = ly_url('term', $params);
$url = ly_url('review', $params + ['studentid' => $studentid]);
ly_page($url, 'Family writing review', context_course::instance($course->id));
header('Cache-Control: private, no-store');
[$result, $options, $token] = ly_review_state($course, $studentid, $period);
$selected = optional_param_array('skills', [], PARAM_ALPHA);
$notice = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ly_post();
    $action = required_param('action', PARAM_ALPHA);
    if (!in_array($action, ['publish', 'withdraw'], true)) {
        throw new invalid_parameter_exception('Unknown review action.');
    }
    if ($action === 'publish' && !$selected) {
        $notice = 'Choose at least one skill to share.';
    } else {
        ly_save_review($course, $studentid, $period, required_param('token', PARAM_ALPHANUM),
            $selected, $action === 'withdraw');
        redirect($back, $action === 'withdraw' ? 'Writing review withdrawn.' :
            'Review saved. The family can read it once the term report is cleared.',
            null, \core\output\notification::NOTIFY_SUCCESS);
    }
}
$student = core_user::get_user($studentid, '*', MUST_EXIST);
echo $OUTPUT->header(), $OUTPUT->heading(s(fullname($student) . ' · ' . $period), 2);
echo html_writer::tag('p', s($course->fullname));
$hidden = html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'token', 'value' => $token]);
if ($result->writingreview) {
    echo $OUTPUT->heading('Currently shared with the term report', 3), ly_review_html($result->writingreview);
    echo ly_form($url, 'withdraw', 'Withdraw this review', $hidden);
}
if ($options) {
    echo $OUTPUT->heading('Choose assessed skills', 3);
    echo html_writer::tag('p', 'Check each assessment date and select only the skills assessed this term. '
        . 'Saving replaces this term’s writing review. Earlier terms keep their own reviews.');
    if ($notice) {
        echo $OUTPUT->notification($notice);
    }
    $controls = $hidden;
    foreach ($options as $key => $skill) {
        $box = html_writer::checkbox('skills[]', $key, in_array($key, $selected, true),
            s($skill['title'] . ' · ' . $skill['level'] . ' · ' . userdate($skill['assessed'], get_string('strftimedate', 'langconfig'))),
            ['id' => 'skill-' . $key]);
        if ($skill['level'] !== 'Demonstrated independently') {
            $box .= html_writer::tag('p', s('Try this at home. ' . $skill['practice']));
        }
        $controls .= html_writer::div($box, 'mb-3');
    }
    echo ly_form($url, 'publish', $result->writingreview ? 'Replace shared review' : 'Share with term report', $controls);
} else {
    echo html_writer::tag('p', 'No writing ratings are available to share. Check that course grades are visible and that you have assessed a linked writing competency.');
}
echo html_writer::link($back, 'Back to term marks', ['class' => 'btn btn-secondary']), $OUTPUT->footer();
