<?php
// Synthetic data only. The writing framework must already exist on the local test site.
if (PHP_SAPI !== 'cli' || $argc !== 2 || !is_file($argv[1])) {
    exit(2);
}
define('CLI_SCRIPT', true);
require $argv[1];
if ($CFG->wwwroot !== 'http://localhost:34095' || $CFG->dbname !== 'lycheck' || $CFG->dbhost !== '127.0.0.1') {
    throw new RuntimeException('Run only on the disposable localhost fixture.');
}
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/local/lightyears/termlib.php');
set_exception_handler(static function (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL . $e->getTraceAsString() . PHP_EOL);
    exit(1);
});
function review_check(bool $ok, string $label): void {
    if (!$ok) {
        throw new RuntimeException($label);
    }
    echo "PASS $label\n";
}
function family_view($viewer, $class, $pupil): string {
    \core\session\manager::set_user($viewer);
    ob_start();
    ly_term_report($class->id, $pupil->id);
    return ob_get_clean();
}
$CFG->noemailever = true;
\core\session\manager::set_user(get_admin());
$gen = new testing_data_generator();
$teacher = $gen->create_user(['username' => uniqid('reviewteacher')]);
$pupil = $gen->create_user(['username' => uniqid('reviewpupil')]);
$parent = $gen->create_user(['username' => uniqid('reviewparent')]);
$school = lightyears_category(core_course_category::get(1), 'lightyears-foundation-college', 'Foundation College');
$form = lightyears_category($school, $school->idnumber . '-form-3', 'Form 3');
$class = lightyears_class($form, $form->idnumber . '-class-' . uniqid(), uniqid('Review class '));
cohort_add_member(ly_cohort($class->idnumber), $pupil->id);
$course = $gen->create_course(['shortname' => uniqid('writing'), 'category' => $class->id]);
if (!$DB->record_exists('enrol', ['courseid' => $course->id, 'enrol' => 'manual'])) {
    enrol_get_plugin('manual')->add_instance($course, ['status' => ENROL_INSTANCE_ENABLED]);
}
$gen->enrol_user($teacher->id, $course->id, 'editingteacher');
$gen->enrol_user($pupil->id, $course->id, 'student');
$skill = $DB->get_field('competency', 'id', ['idnumber' => 'LY-ENG-NARRATIVE-V1-OPENING'], MUST_EXIST);
\core_competency\api::add_competency_to_course($course->id, $skill);
$link = $DB->insert_record('local_lightyears_invite', (object)['classid' => $class->id, 'kind' => 'parent',
    'email' => $parent->email, 'digest' => hash('sha256', random_bytes(32)), 'expires' => time() + DAYSECS,
    'childid' => $pupil->id, 'userid' => $parent->id, 'issuer' => get_admin()->id, 'revoked' => 0]);
foreach (['Term 1', 'Term 2'] as $period) {
    $key = ['classid' => $class->id, 'studentid' => $pupil->id, 'period' => $period, 'modified' => time()];
    $DB->insert_record('local_lightyears_result', (object)($key + ['courseid' => $course->id,
        'score' => '43', 'maxscore' => '50', 'markerid' => $teacher->id]));
    $fee = $DB->insert_record('local_lightyears_fee', (object)($key + ['currency' => 'USD', 'amount' => '0', 'details' => 'QA']));
}
\core\session\manager::set_user($teacher);
[, $options] = ly_review_state($course, $pupil->id, 'Term 1');
review_check(!$options, 'unassessed skill omitted');
foreach ([1 => 'Term 1', 3 => 'Term 2'] as $level => $period) {
    \core_competency\api::grade_competency_in_course($course, $pupil->id, $skill, $level, 'Confidential marker note');
    [, $options, $token] = ly_review_state($course, $pupil->id, $period);
    review_check(isset($options['opening']), 'teacher can preview ' . $period);
    ly_save_review($course, $pupil->id, $period, $token, ['opening'], false);
}
try {
    ly_save_review($course, $pupil->id, 'Term 2', $token, [], true);
    throw new RuntimeException('Stale write accepted');
} catch (moodle_exception $e) {
    review_check(str_contains($e->getMessage(), 'changed'), 'stale review refused');
}
$html = family_view($parent, $class, $pupil);
review_check(str_contains($html, 'Needs support') && str_contains($html, 'Demonstrated independently'),
    'two term judgements preserved');
review_check(substr_count($html, 'Try this at home') === 1 && !str_contains($html, 'Confidential marker note'),
    'targeted practice without marker notes');
review_check(family_view($pupil, $class, $pupil) === $html, 'learner sees own report');
review_check(family_view($teacher, $class, $pupil) === '', 'unlinked account denied');
$DB->set_field('local_lightyears_fee', 'amount', '1', ['id' => $fee]);
$held = family_view($parent, $class, $pupil);
review_check(!str_contains($held, '43 / 50') && !str_contains($held, 'Writing review') && str_contains($held, 'on hold'),
    'arrears hide both terms and reviews');
$DB->set_field('local_lightyears_fee', 'amount', '0', ['id' => $fee]);
\core\session\manager::set_user($teacher);
[, , $token] = ly_review_state($course, $pupil->id, 'Term 2');
ly_save_review($course, $pupil->id, 'Term 2', $token, [], true);
$html = family_view($parent, $class, $pupil);
review_check(!str_contains($html, 'Demonstrated independently') && str_contains($html, 'Needs support')
    && substr_count($html, '43 / 50') === 2, 'withdrawal preserves other term and paper marks');
try {
    ly_review_state($course, $pupil->id, 'Term 1');
    throw new RuntimeException('Guardian allowed to edit review');
} catch (required_capability_exception $e) {
    review_check(true, 'guardian cannot edit reviews');
}
$DB->set_field('local_lightyears_invite', 'revoked', 1, ['id' => $link]);
review_check(family_view($parent, $class, $pupil) === '', 'revoked guardian denied');
