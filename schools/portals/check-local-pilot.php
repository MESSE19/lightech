<?php
// Synthetic integration checks. Require the exact disposable local test configuration.
if (PHP_SAPI !== 'cli' || $argc !== 2 || !is_file($argv[1])) { exit(2); }
define('CLI_SCRIPT', true);
require $argv[1];
if ($CFG->wwwroot !== 'http://localhost:34095' || $CFG->dbname !== 'lycheck' || $CFG->dbhost !== '127.0.0.1') {
    throw new RuntimeException('Run only on the disposable localhost fixture.');
}
set_exception_handler(static function (Throwable $e) {
    fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . PHP_EOL . $e->getTraceAsString() . PHP_EOL);
    exit(1);
});
require_once $CFG->libdir . '/testing/generator/lib.php';
require_once $CFG->dirroot . '/local/lightyears/pathwaylib.php';
require_once $CFG->dirroot . '/local/lightyears/instrumentlib.php';
require_once $CFG->dirroot . '/local/lightyears/portals.php';
require_once $CFG->dirroot . '/local/lightyears/termlib.php';
require_once $CFG->dirroot . '/mod/assign/locallib.php';
function checked($ok, $name) {
    if (!$ok) { throw new RuntimeException($name); }
    echo "PASS $name\n";
}
\core\session\manager::set_user(get_admin());
$CFG->noemailever = true;
$gen = new testing_data_generator();
$c = $gen->create_course(['shortname' => 'pilot' . uniqid()]);
$other = $gen->create_course(['shortname' => 'other' . uniqid()]);
$teacher = $gen->create_user(['username' => 'teacher' . uniqid()]);
$student = $gen->create_user(['username' => 'learner' . uniqid()]);
if (!$DB->record_exists('enrol', ['courseid' => $c->id, 'enrol' => 'manual'])) {
    enrol_get_plugin('manual')->add_instance($c, ['status' => ENROL_INSTANCE_ENABLED]);
}
checked($gen->enrol_user($teacher->id, $c->id, 'editingteacher'), 'teacher enrolment');
checked($gen->enrol_user($student->id, $c->id, 'student'), 'student enrolment');
set_config('enableavailability', 1);
$competencyid = (int)$DB->get_field('competency', 'id', ['idnumber' => 'LY-ENG-NARRATIVE-V1-OPENING']);
if ($competencyid) {
    \core_competency\api::add_competency_to_course($c->id, $competencyid);
}
\core\session\manager::set_user($teacher);
ly_install_pathway($c, 'opening', 3, 0, '', $competencyid);
try {
    ly_install_pathway($c, 'opening', 3, 0, '');
    throw new RuntimeException('A duplicate pathway was accepted.');
} catch (DomainException $e) { checked(str_contains($e->getMessage(), 'already'), 'duplicate pathway blocked'); }
try {
    ly_install_pathway($other, 'opening', 3, 0, '');
    throw new RuntimeException('A teacher entered another course.');
} catch (required_capability_exception $e) { checked(true, 'other course denied'); }
$modules = [];
foreach (['diagnostic','practice','reassessment'] as $stage) {
    $modules[$stage] = $DB->get_record('course_modules', ['course' => $c->id, 'idnumber' => "LY-ENG-V1-opening-$stage"], '*', MUST_EXIST);
    if ($competencyid) {
        checked($DB->record_exists('competency_modulecomp', ['cmid' => $modules[$stage]->id,
            'competencyid' => $competencyid]), 'competency linked to ' . $stage);
    }
}
$assign = new assign(context_module::instance($modules['diagnostic']->id), get_coursemodule_from_id('assign', $modules['diagnostic']->id), $c);
$sub = $assign->get_user_submission($student->id, true);
$sub->status = 'submitted';
$DB->update_record('assign_submission', $sub);
checked(str_contains(ly_writing_next_step(['diagnostic' => $modules['diagnostic']], $student->id), 'submitted'), 'awaiting feedback');
$controller = get_grading_manager(context_module::instance($modules['diagnostic']->id),
    'mod_assign', 'submissions')->get_controller('guide');
$criteria = $controller->get_definition()->guide_criteria;
checked(count($criteria) === 4, 'four independent writing criteria');
foreach ([null, 0, 2, 3] as $score) {
    if ($score !== null) {
        $ratings = [];
        foreach (array_keys($criteria) as $criterionid) {
            $ratings[$criterionid] = ['score' => count($ratings) < $score ? '1' : '0', 'remark' => 'Sample evidence'];
        }
        $assign->save_grade($student->id, (object)['grade' => (string)$score, 'attemptnumber' => 0,
            'advancedgrading' => ['criteria' => $ratings],
            'workflowstate' => 'released', 'sendstudentnotifications' => 0]);
    }
    get_fast_modinfo($c->id, 0, true);
    $info = get_fast_modinfo($c->id, $student->id);
    checked((bool)$info->get_cm($modules['practice']->id)->uservisible === ($score !== null && $score < 3)
        && (bool)$info->get_cm($modules['reassessment']->id)->uservisible === ($score !== null),
        'learner activity access for ' . ($score === null ? 'ungraded' : $score));
    \core\session\manager::set_user($student);
    $diagnostic = $info->get_cm($modules['diagnostic']->id);
    $skill = ly_writing_skills()['opening'];
    $review = ly_writing_evidence($diagnostic, $skill);
    checked($score === null ? !$review : isset($review['scores']) && array_sum($review['scores']) == $score,
        'learner evidence for ' . ($score === null ? 'ungraded' : $score));
    \core\session\manager::set_user($teacher);
}
$item = grade_item::fetch(['courseid' => $c->id, 'itemmodule' => 'assign', 'itemtype' => 'mod',
    'iteminstance' => $modules['diagnostic']->instance, 'itemnumber' => 0]);
$item->set_hidden(1);
\core\session\manager::set_user($student);
checked(!ly_writing_evidence($diagnostic, $skill), 'hidden grades suppress criterion evidence');
\core\session\manager::set_user($teacher);
$item->set_hidden(0);
if ($competencyid) {
    checked(!$DB->record_exists('competency_usercompcourse', ['courseid' => $c->id, 'userid' => $student->id,
        'competencyid' => $competencyid, 'proficiency' => 1]), 'diagnostic pass does not grant mastery');
}
$independent = $modules['reassessment'];
$ctx = context_module::instance($independent->id);
$second = new assign($ctx, get_coursemodule_from_id('assign', $independent->id), $c);
\core\session\manager::set_user($student);
$errors = [];
$second->save_submission((object)['onlinetext_editor' => ['text' => '<p>At the bus stop I held the strange envelope to the light. Who had written my name on it?</p>',
    'format' => FORMAT_HTML, 'itemid' => file_get_unused_draft_itemid()]], $errors);
checked(!$errors && $second->get_user_submission($student->id, false)->status === 'submitted',
    'independent online writing saved');
\core\session\manager::set_user($teacher);
$secondguide = get_grading_manager($ctx, 'mod_assign', 'submissions')->get_controller('guide');
$ratings = [];
foreach (array_keys($secondguide->get_definition()->guide_criteria) as $criterionid) {
    $ratings[$criterionid] = ['score' => '1', 'remark' => 'Sample independent evidence'];
}
foreach (['inreview', 'released'] as $workflow) {
    $second->save_grade($student->id, (object)['attemptnumber' => 0, 'advancedgrading' => ['criteria' => $ratings],
        'workflowstate' => $workflow, 'sendstudentnotifications' => 0]);
    \core\session\manager::set_user($student);
    $review = ly_writing_evidence(get_fast_modinfo($c->id, $student->id)->get_cm($independent->id), $skill);
    checked($workflow === 'inreview' ? !$review : isset($review['scores']) && array_sum($review['scores']) == 4,
        'independent evidence ' . $workflow);
    \core\session\manager::set_user($teacher);
}
if ($competencyid) {
    \core_competency\api::grade_competency_in_course($c, $student->id, $competencyid, 3,
        'Reviewed the independent opening and compared it with the first piece.');
    checked($DB->record_exists('competency_usercompcourse', ['courseid' => $c->id, 'userid' => $student->id,
        'competencyid' => $competencyid, 'proficiency' => 1]), 'teacher records proficiency from reviewed evidence');
}
\core\session\manager::set_user(get_admin());
foreach (ly_composition_instrument()['genres'] as $genre => $criteria) {
    $assignment = $gen->create_module('assign', ['course' => $c->id, 'grade' => 50, 'visible' => 0]);
    $cm = get_coursemodule_from_instance('assign', $assignment->id);
    ly_attach_composition_guide($cm->id, $genre);
    $mgr = get_grading_manager(context_module::instance($cm->id), 'mod_assign', 'submissions');
    $guide = $mgr->get_controller('guide')->get_definition();
    checked(count($guide->guide_criteria) === count($criteria) && array_sum(array_column($guide->guide_criteria, 'maxscore')) == 50,
        $genre . ' native marking guide');
}
$buttons = $OUTPUT->render_from_template('local_lightyears/portalbuttons', ['portalbuttons' => ly_portal_buttons()]);
checked(substr_count($buttons, '<a class="ly-portal-card ') === 4
    && str_contains($buttons, '>Family</span>')
    && !str_contains($buttons, 'ly-role-director') && !str_contains($buttons, 'ly-role-academy'),
    'four public portal cards without restricted staff portals');
foreach (['teacher', 'learn', 'family', 'library'] as $role) {
    checked(str_contains($buttons, 'ly-role-' . $role . '" href="' . ly_portal_url($role)->out() . '"'),
        'portal destination for ' . $role);
}
checked(!has_capability('local/lightyears:groupreport', context_system::instance(), $teacher), 'teacher denied group report');
checked(!ly_term_cleared($c->category, $student->id, 'QA1'), 'missing financial clearance');
$balance = (object)['classid' => $c->category, 'studentid' => $student->id, 'period' => 'QA1', 'currency' => 'USD',
    'amount' => '5', 'details' => 'Synthetic', 'modified' => time()];
$id = $DB->insert_record('local_lightyears_fee', $balance);
checked(!ly_term_cleared($c->category, $student->id, 'QA1'), 'outstanding balance holds report');
$DB->set_field('local_lightyears_fee', 'amount', '0', ['id' => $id]);
checked(ly_term_cleared($c->category, $student->id, 'QA1'), 'cleared balance unlocks report');
