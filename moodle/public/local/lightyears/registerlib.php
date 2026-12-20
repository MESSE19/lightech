<?php
defined('MOODLE_INTERNAL') || die();
require_once(__DIR__ . '/schoollib.php');

function ly_url($page, $params = []) {
    return new moodle_url('/local/lightyears/' . $page . '.php', $params);
}
function ly_page($url, $title, $ctx) {
    global $PAGE;
    $PAGE->set_url($url);
    $PAGE->set_context($ctx);
    $PAGE->set_pagelayout('standard');
    $PAGE->set_title($title);
    $PAGE->set_heading($title);
}
function ly_error($message) {
    throw new moodle_exception('portalmessage', 'local_lightyears', '', $message);
}
function ly_class($id) {
    global $DB;
    $class = $DB->get_record('course_categories', ['id' => $id], '*', MUST_EXIST);
    $form = $DB->get_record('course_categories', ['id' => $class->parent], '*', MUST_EXIST);
    $school = $DB->get_record('course_categories', ['id' => $form->parent], '*', MUST_EXIST);
    if (!in_array($school->idnumber, array_map(fn($s) => 'lightyears-' . $s, lightyears_school_ids()), true)
            || !preg_match('/^' . preg_quote($form->idnumber, '/') . '-class-[a-z0-9]+$/D', $class->idnumber)
            || !preg_match('/^' . preg_quote($school->idnumber, '/') . '-form-[1-6]$/D', $form->idnumber)) {
        ly_error('Choose a school class.');
    }
    return [$class, $school];
}
function ly_cohort($idnumber) {
    global $DB;
    return $DB->get_field('cohort', 'id', ['idnumber' => $idnumber], MUST_EXIST);
}
function ly_manager($school) {
    $ctx = context_coursecat::instance($school->id);
    return has_capability('moodle/category:manage', $ctx) && has_capability('moodle/role:assign', $ctx);
}
function ly_form($url, $action, $button, $controls) {
    return '<form method="post" action="' . $url->out() . '" class="mb-4">' .
        '<input type="hidden" name="sesskey" value="' . s(sesskey()) . '">' .
        '<input type="hidden" name="action" value="' . s($action) . '">' . $controls .
        '<button class="btn btn-primary" type="submit">' . s($button) . '</button></form>';
}
function ly_field($name, $label, $type = 'text', $max = 100) {
    return '<label class="d-block mb-3">' . s($label) . '<input class="form-control" required type="' . s($type) .
        '" maxlength="' . (int)$max . '" name="' . s($name) . '"' . ($type === 'password' ? ' autocomplete="new-password"' : '') . '></label>';
}
function ly_roster($cohortid) {
    global $DB;
    return $DB->get_records_sql('SELECT u.id,u.username,u.firstname,u.lastname,u.email FROM {user} u
        JOIN {cohort_members} m ON u.id=m.userid WHERE m.cohortid=? AND u.deleted=0 ORDER BY u.lastname,u.firstname,u.id', [$cohortid]);
}
function ly_export($class, $school, $staff) {
    global $CFG;
    require_once($CFG->libdir . '/csvlib.class.php');
    $group = $staff ? $school->idnumber . '-staff' : $class->idnumber;
    $csv = new csv_export_writer();
    $csv->set_filename($group);
    $csv->add_data(['username', 'firstname', 'lastname', 'email', 'cohort1']);
    foreach (ly_roster(ly_cohort($group)) as $u) {
        $csv->add_data([$u->username, $u->firstname, $u->lastname, $u->email, $group]);
    }
    $csv->download_file();
    exit;
}
function ly_post() {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        ly_error('Submit the form to continue.');
    }
    require_sesskey();
}
