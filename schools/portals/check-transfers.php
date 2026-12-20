<?php
// Exercise real Moodle cohort events on the disposable synthetic site only.
if (PHP_SAPI !== 'cli' || $argc !== 2 || !is_file($argv[1])) {
    exit(2);
}
define('CLI_SCRIPT', true);
require $argv[1];
if ($CFG->wwwroot !== 'http://localhost:34095' || $CFG->dbname !== 'lycheck' || $CFG->dbhost !== '127.0.0.1') {
    throw new RuntimeException('Run only on the disposable localhost fixture.');
}
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/local/lightyears/transferlib.php');
function verify_move($ok, $label) {
    if (!$ok) {
        throw new RuntimeException($label);
    }
    echo "PASS $label\n";
}
$CFG->noemailever = true;
\core\session\manager::set_user(get_admin());
$gen = new testing_data_generator();
$student = $gen->create_user(['username' => 'moving' . uniqid()]);
$guardian = $gen->create_user(['username' => 'guardian' . uniqid()]);
$root = core_course_category::get(1);
$classes = [];
foreach (['foundation-college', 'eastview-high-school'] as $index => $slug) {
    $key = 'lightyears-' . $slug;
    $school = lightyears_category($root, $key, $slug);
    $groupkey = $key . '-students';
    if (!$DB->record_exists('cohort', ['idnumber' => $groupkey])) {
        cohort_add_cohort((object)['contextid' => context_coursecat::instance($school->id)->id,
            'idnumber' => $groupkey, 'name' => $groupkey, 'description' => '', 'descriptionformat' => FORMAT_PLAIN]);
    }
    $groups[] = ly_cohort($groupkey);
    foreach ($index ? [4] : [3, 4] as $level) {
        $form = lightyears_category($school, $key . '-form-' . $level, 'Form ' . $level);
        $classes[] = lightyears_class($form, $form->idnumber . '-class-' . uniqid(), 'Class ' . uniqid());
    }
}
[$a, $b, $c] = $classes;
$cohort = ly_cohort($a->idnumber);
cohort_add_member($cohort, $student->id);
cohort_add_member($groups[0], $student->id);
$DB->insert_record('local_lightyears_invite', (object)['classid' => $a->id, 'kind' => 'parent',
    'email' => $guardian->email, 'digest' => hash('sha256', random_bytes(32)), 'expires' => time() + DAYSECS,
    'childid' => $student->id, 'userid' => $guardian->id, 'issuer' => get_admin()->id, 'revoked' => 0]);
$course = $gen->create_course(['shortname' => uniqid('old'), 'category' => $a->id]);
$enrol = enrol_get_plugin('cohort');
$role = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
$instanceid = $enrol->add_instance($course, ['customint1' => $cohort, 'roleid' => $role, 'status' => ENROL_INSTANCE_ENABLED]);
$instance = $DB->get_record('enrol', ['id' => $instanceid], '*', MUST_EXIST);
$enrol->enrol_user($instance, $student->id, $role);
$DB->insert_record('local_lightyears_result', (object)['courseid' => $course->id, 'classid' => $a->id,
    'studentid' => $student->id, 'period' => 'QA', 'score' => '41', 'maxscore' => '50',
    'markerid' => get_admin()->id, 'modified' => time()]);
set_config('unenrolaction', ENROL_EXT_REMOVED_SUSPENDNOROLES, 'enrol_cohort');
verify_move(isset(ly_transfer_destinations($a->id)[$b->id]), 'destination listed');
\core\session\manager::set_user($guardian);
try {
    ly_move_student($a->id, $b->id, $student->id);
    throw new RuntimeException('Guardian allowed to move pupil');
} catch (required_capability_exception $e) {
    verify_move(true, 'guardian cannot move pupil');
}
\core\session\manager::set_user(get_admin());
cohort_add_member(ly_cohort($b->idnumber), $guardian->id);
set_config('capacity_' . $b->id, 1, 'local_lightyears');
try {
    ly_move_student($a->id, $b->id, $student->id);
    throw new RuntimeException('Full class accepted');
} catch (moodle_exception $e) {
    verify_move(str_contains($e->getMessage(), 'limit') && cohort_is_member($cohort, $student->id), 'full class refused');
}
set_config('capacity_' . $b->id, 2, 'local_lightyears');
ly_move_student($a->id, $b->id, $student->id);
verify_move(!cohort_is_member($cohort, $student->id) && cohort_is_member(ly_cohort($b->idnumber), $student->id),
    'promotion moves class membership');
verify_move($DB->record_exists('user_enrolments', ['userid' => $student->id, 'enrolid' => $instanceid,
    'status' => ENROL_USER_SUSPENDED]), 'old subject suspended');
verify_move($DB->record_exists('local_lightyears_invite', ['childid' => $student->id, 'revoked' => 1]), 'guardian link revoked');
ly_move_student($b->id, $c->id, $student->id);
verify_move(!cohort_is_member($groups[0], $student->id) && cohort_is_member($groups[1], $student->id)
    && cohort_is_member(ly_cohort($c->idnumber), $student->id), 'school transfer');
verify_move($DB->record_exists('local_lightyears_result', ['studentid' => $student->id, 'classid' => $a->id,
    'score' => '41']), 'original paper result preserved');
