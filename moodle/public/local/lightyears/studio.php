<?php
// Opens LightYears Course Studio with the signed-in Moodle account.
//   studio.php                          → teachers: the studio course list; learners: their Moodle page
//   studio.php?courseid=X&launch=ID     → the studio course ID linked to Moodle course X
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/studiolib.php');
require_once(__DIR__ . '/uilib.php');

$courseid = optional_param('courseid', 0, PARAM_INT);
$launch = optional_param('launch', '', PARAM_ALPHANUMEXT);

if ($courseid) {
    $course = get_course($courseid);
    require_login($course);
    $context = context_course::instance($course->id);
} else {
    require_login();
    $context = context_system::instance();
}
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/lightyears/studio.php', array_filter(['courseid' => $courseid, 'launch' => $launch])));
$PAGE->set_pagelayout($courseid ? 'incourse' : 'standard');
$PAGE->set_title('Course Studio');
$PAGE->set_heading($courseid ? format_string($course->fullname) : 'Course Studio');

if (!ly_studio_ready()) {
    echo $OUTPUT->header();
    echo ly_ui_empty('Course Studio is not connected',
        is_siteadmin() ? 'Set the Course Studio address and shared secret under Site administration → Plugins → Local plugins → LightYears portal addresses.'
            : 'Ask the site administrator to connect Course Studio.',
        is_siteadmin() ? new moodle_url('/admin/settings.php', ['section' => 'lightyearsportalsettings']) : null,
        is_siteadmin() ? 'Open settings' : '');
    echo $OUTPUT->footer();
    exit;
}

if ($launch !== '') {
    // require_login($course) has already checked enrolment and course visibility.
    // Studio roles are site-wide, so the role comes from ly_studio_role(), not from this one course.
    // The studio enrols learners and sends staff to the editor.
    if (!$courseid) {
        throw new moodle_exception('invalidrequest', 'error');
    }
    redirect(ly_studio_signin_url('/', $launch));
}

// No course: teachers go to their studio workspace; learners to their studio course list.
$role = ly_studio_role();
if ($role === 'learner') {
    // The Studio is for writing courses. Learners learn, submit and see results in Moodle.
    redirect(new moodle_url('/local/lightyears/student.php'));
}
// Opened from a Moodle course by someone who can edit it: new studio courses go back into that course.
$target = $courseid && has_capability('moodle/course:manageactivities', $context) ? $courseid : 0;
if (!$target && $role === 'instructor') {
    $editable = array_filter(enrol_get_my_courses('id'), fn($c) => has_capability('moodle/course:manageactivities', context_course::instance($c->id)));
    if (count($editable) === 1) {
        $target = (int)reset($editable)->id;
    }
}
redirect(ly_studio_signin_url('/studio', null, $role, $target));

