<?php
// Run from the Moodle host. Creates one hidden manual-enrolment course for staff.
define('CLI_SCRIPT', true);
require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/modlib.php');
[$args, $extra] = cli_get_params(['categoryid' => 0, 'help' => false], ['h' => 'help']);
if ($args['help'] || $extra || !$args['categoryid']) {
    cli_writeln('Usage: php local/lightyears/cli/create_academy.php --categoryid=ID');
    exit($args['help'] ? 0 : 1);
}
\core\session\manager::set_user(get_admin());
$category = core_course_category::get((int)$args['categoryid'], MUST_EXIST);
$cohortkey = 'LY-STAFF-MARKING-V1';
$lock = \core\lock\lock_config::get_lock_factory('local_lightyears')->get_lock($cohortkey, 10);
if (!$lock) { cli_error('Another academy setup is running.'); }
try {
    if ($id = $DB->get_field('course', 'id', ['idnumber' => $cohortkey])) {
        cli_writeln("Academy already exists: course $id");
        return;
    }
    if (!enrol_is_enabled('manual')) { throw new RuntimeException('Enable manual enrolment before creating the academy.'); }
    $tx = $DB->start_delegated_transaction();
    try {
        $course = create_course((object)['category' => $category->id, 'fullname' => 'Teacher academy · Developmental marking',
            'shortname' => $cohortkey, 'idnumber' => $cohortkey, 'format' => 'topics', 'visible' => 0,
            'summary' => 'Internal professional development. A coach reviews evidence from planning, teaching and marking.',
            'summaryformat' => FORMAT_HTML]);
        $manual = false;
        foreach (enrol_get_instances($course->id, false) as $instance) {
            if ($instance->enrol === 'manual') { $manual = true; }
            else { enrol_get_plugin($instance->enrol)->delete_instance($instance); }
        }
        if (!$manual) { enrol_get_plugin('manual')->add_instance($course, ['status' => ENROL_INSTANCE_ENABLED]); }
        $tasks = [
            'Baseline marking' => ['Independently mark a coach-supplied anonymised writing sample with the school guide. Give one quotation and reason for each judgement.',
                ['Select the correct genre.', 'Apply the criterion weights.', 'Support judgements with text.', 'Identify one teaching priority.']],
            'Micro-teaching and evidence' => ['Choose the area identified by your coach. Submit a short lesson plan, a worked example, an anonymised learner response and your reflection after teaching it.',
                ['Name a precise learning target.', 'Model the skill.', 'Collect independent evidence.', 'Choose a next step from that evidence.']],
            'Independent verification' => ['Use the same guide on a fresh anonymised sample without viewing another score. Your coach compares both readings, records differences, and gives a dated decision with a reassessment plan.',
                ['Use the agreed guide version.', 'Score each criterion independently.', 'Explain material differences after comparison.', 'Record a decision and review date.']],
        ];
        course_create_sections_if_missing($course, [1, 2, 3]);
        $section = 0;
        foreach ($tasks as $name => [$prompt, $criteria]) {
            $section++;
            $record = $DB->get_record('course_sections', ['course' => $course->id, 'section' => $section], '*', MUST_EXIST);
            course_update_section($course, $record, (object)['name' => $name]);
            [, , , , $data] = prepare_new_moduleinfo_data($course, 'assign', $section);
            $data->name = $name;
            $data->introeditor['text'] = html_writer::tag('p', s($prompt)) . html_writer::alist(array_map('s', $criteria));
            foreach (['submissiondrafts','requiresubmissionstatement','sendnotifications','sendlatenotifications','duedate',
                    'cutoffdate','gradingduedate','allowsubmissionsfromdate','teamsubmission','requireallteammemberssubmit',
                    'blindmarking','markingallocation'] as $field) { $data->$field = 0; }
            $data->grade = 4;
            $data->markingworkflow = 1;
            $data->maxattempts = 1;
            $data->assignsubmission_onlinetext_enabled = 1;
            $data->assignsubmission_file_enabled = 1;
            $data->assignsubmission_file_maxfiles = 3;
            $data->assignfeedback_comments_enabled = 1;
            $data->assignfeedback_aigrader_enabled = 0;
            add_moduleinfo($data, $course);
        }
        $tx->allow_commit();
        cli_writeln("Created hidden teacher academy: course $course->id. Assign coaches and staff before opening it.");
    } catch (Throwable $e) {
        $tx->rollback($e);
    }
} finally {
    $lock->release();
}
