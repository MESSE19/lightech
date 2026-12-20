<?php
defined('MOODLE_INTERNAL') || die();

function ly_composition_instrument(): array {
    return json_decode(file_get_contents(__DIR__ . '/instruments/composition-v1.json'), true, 16, JSON_THROW_ON_ERROR);
}

/** Install a named, versioned guide only while a hidden assignment is empty. */
function ly_attach_composition_guide(int $cmid, string $genre): void {
    global $CFG, $DB;
    require_once($CFG->dirroot . '/grade/grading/lib.php');
    $cm = get_coursemodule_from_id('assign', $cmid, 0, false, MUST_EXIST);
    $ctx = context_module::instance($cm->id);
    require_capability('moodle/course:manageactivities', $ctx);
    require_capability('moodle/grade:managegradingforms', $ctx);
    $rubric = ly_composition_instrument();
    if (!isset($rubric['genres'][$genre])) {
        throw new invalid_parameter_exception('Unknown composition genre');
    }
    $lock = \core\lock\lock_config::get_lock_factory('local_lightyears')->get_lock('guide-' . $cmid, 5);
    if (!$lock) {
        throw new DomainException('Another marker is setting up this assignment.');
    }
    try {
        $assign = $DB->get_record('assign', ['id' => $cm->instance], '*', MUST_EXIST);
        $manager = get_grading_manager($ctx, 'mod_assign', 'submissions');
        if ($cm->visible || (float)$assign->grade !== 50.0 || $manager->get_active_method()
                || $DB->record_exists('assign_submission', ['assignment' => $assign->id])
                || $DB->record_exists('assign_grades', ['assignment' => $assign->id])) {
            throw new DomainException('Choose a hidden assignment worth 50 points with no marking method, submissions or grades.');
        }
        $controller = $manager->get_controller('guide');
        if ($controller->is_form_defined()) {
            throw new DomainException('This assignment already contains a marking guide.');
        }
        $tx = $DB->start_delegated_transaction();
        try {
            ly_define_marking_guide($manager, ucfirst($genre) . ' composition · ' . $rubric['version'],
                $rubric['genres'][$genre]);
            $tx->allow_commit();
        } catch (Throwable $e) {
            $tx->rollback($e);
        }
    } finally {
        $lock->release();
    }
}

/** Define a guide on a new assignment inside its caller's transaction. */
function ly_define_marking_guide(grading_manager $manager, string $title, array $rows): void {
    $criteria = [];
    foreach ($rows as $index => [$name, $max, $description]) {
        $criteria['NEWID' . $index] = ['sortorder' => $index + 1, 'shortname' => $name,
            'description' => $description, 'maxscore' => $max,
            'descriptionmarkers' => $description . ' Cite the evidence and give a specific next step.'];
    }
    $manager->set_active_method('guide');
    $manager->get_controller('guide')->update_definition((object)[
        'name' => $title,
        'description_editor' => ['text' => 'Read the whole script and score each criterion independently.',
            'format' => FORMAT_HTML, 'itemid' => file_get_unused_draft_itemid()],
        'guide' => ['criteria' => $criteria, 'comments' => [],
            'options' => ['alwaysshowdefinition' => 1, 'showmarkspercriterionstudents' => 1]],
        'saveguide' => 'Save', 'status' => gradingform_controller::DEFINITION_STATUS_READY,
    ]);
}
