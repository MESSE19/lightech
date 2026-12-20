<?php
define('CLI_SCRIPT', true);
require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once(__DIR__ . '/../pathwaylib.php');
[$args, $extra] = cli_get_params(['courseid' => 0, 'help' => false], ['h' => 'help']);
if ($args['help'] || $extra) {
    cli_writeln('Build the group writing competency register. Optional: --courseid=ID links these skills to one teaching course.');
    exit($extra ? 1 : 0);
}
\core\session\manager::set_user(get_admin());
if (!\core_competency\api::is_enabled()) { cli_error('Enable Moodle competencies before setting up the register.'); }
$course = $args['courseid'] ? get_course((int)$args['courseid']) : null;
if ($course && $course->id == SITEID) { cli_error('Choose a teaching course.'); }
$key = 'LY-ENG-NARRATIVE-V1';
$ctx = context_system::instance();
$lock = \core\lock\lock_config::get_lock_factory('local_lightyears')->get_lock($key, 10);
if (!$lock) { cli_error('Another register update is running.'); }
try {
    $tx = $DB->start_delegated_transaction();
    try {
        $framework = \core_competency\competency_framework::get_record(['idnumber' => $key, 'contextid' => $ctx->id]);
        if (!$framework) {
            $scale = new grade_scale();
            $scale->name = 'LightYears independent writing v1';
            $scale->courseid = 0;
            $scale->userid = get_admin()->id;
            $scale->description = 'Internal pilot scale for reviewed evidence.';
            $scale->scale = 'Needs support,Effective with guidance,Demonstrated independently';
            $scaleid = $scale->insert();
            $framework = \core_competency\api::create_framework((object)['idnumber' => $key, 'contextid' => $ctx->id,
                'shortname' => 'Forms 2–4 English · Narrative composition', 'visible' => 1, 'scaleid' => $scaleid,
                'description' => 'School pilot register. Review fresh independent writing before recording proficiency.',
                'descriptionformat' => FORMAT_PLAIN, 'scaleconfiguration' => json_encode([
                    ['scaleid' => (int)$scaleid], ['id' => 1, 'scaledefault' => 1], ['id' => 3, 'proficient' => 1]])]);
        }
        $skills = ly_writing_skills();
        foreach ($skills as $slug => $skill) {
            $ids = ['competencyframeworkid' => $framework->get('id'), 'idnumber' => $key . '-' . strtoupper($slug)];
            $competency = \core_competency\competency::get_record($ids);
            if (!$competency) {
                $competency = \core_competency\api::create_competency((object)($ids + ['shortname' => $skill['title'],
                    'parentid' => 0, 'descriptionformat' => FORMAT_HTML,
                    'description' => html_writer::tag('p', s($skill['knowledge']))
                        . html_writer::tag('p', s($skill['disposition']))
                        . ($skill['prerequisite'] ? html_writer::tag('p',
                            s('Suggested prior skill · ' . $skills[$skill['prerequisite']]['title'])) : '')
                        . html_writer::alist(array_map('s', $skill['criteria']))
                        . html_writer::tag('p', 'Independent evidence: ' . s($skill['independent']))]));
            }
            if ($course && !$DB->record_exists('competency_coursecomp', ['courseid' => $course->id, 'competencyid' => $competency->get('id')])) {
                \core_competency\api::add_competency_to_course($course->id, $competency->get('id'));
            }
        }
        $tx->allow_commit();
        cli_writeln('Writing register ready: ' . $framework->get('id') . ($course ? ' · course ' . $course->id : ''));
    } catch (Throwable $e) { $tx->rollback($e); }
} finally { $lock->release(); }
