<?php
// Student portal: subjects with progress, what is due next, writing practice and released term results.
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/portals.php');
require_once(__DIR__ . '/uilib.php');
require_once(__DIR__ . '/registerlib.php');
require_once(__DIR__ . '/termlib.php');
require_once(__DIR__ . '/pathwaylib.php');
require_once($CFG->libdir . '/completionlib.php');
require_login();
$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/lightyears/student.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title('Student portal');
$PAGE->set_heading('Student portal');
header('Cache-Control: private, no-store');

$now = time();
$subjects = [];
$due = [];
$writing = [];
$alldone = 0;
$alltotal = 0;
foreach (enrol_get_my_courses('fullname,shortname,category,visible,enablecompletion', 'fullname ASC') as $course) {
    $ctx = context_course::instance($course->id);
    if (!$course->visible || has_capability('moodle/course:manageactivities', $ctx)) {
        continue; // Teaching courses belong in the teacher workspace.
    }
    $modinfo = get_fast_modinfo($course);
    $completion = new completion_info($course);
    $done = 0;
    $total = 0;
    if ($completion->is_enabled()) {
        foreach ($modinfo->get_cms() as $cm) {
            if (!$cm->uservisible || !$cm->completion || $cm->deletioninprogress) {
                continue;
            }
            $total++;
            $state = $completion->get_data($cm, false, $USER->id)->completionstate;
            if ($state == COMPLETION_COMPLETE || $state == COMPLETION_COMPLETE_PASS) {
                $done++;
            }
        }
    }
    $alldone += $done;
    $alltotal += $total;
    $subjects[$course->id] = ['course' => $course, 'ctx' => $ctx, 'done' => $done, 'total' => $total,
        'enabled' => $completion->is_enabled()];

    // Assignments that are open, visible and not yet submitted.
    $assigns = $modinfo->get_instances_of('assign');
    if ($assigns) {
        $ids = array_map(fn($cm) => $cm->instance, array_filter($assigns, fn($cm) => $cm->uservisible && !$cm->deletioninprogress));
        if ($ids) {
            [$in, $params] = $DB->get_in_or_equal(array_values($ids));
            $rows = $DB->get_records_select('assign', "id $in AND duedate > ?", [...$params, $now - DAYSECS], '', 'id,name,duedate');
            $submitted = $DB->get_records_select_menu('assign_submission',
                "assignment $in AND userid = ? AND latest = 1 AND status = 'submitted'", [...$params, $USER->id], '', 'assignment,id');
            foreach ($assigns as $cm) {
                if (isset($rows[$cm->instance]) && !isset($submitted[$cm->instance]) && $cm->uservisible) {
                    $due[] = ['name' => $cm->get_formatted_name(), 'url' => $cm->url, 'due' => (int)$rows[$cm->instance]->duedate,
                        'course' => format_string($course->fullname, true, ['context' => $ctx])];
                }
            }
        }
        // Writing pathway: group LY-ENG-V1-{skill}-{stage} activities by skill.
        $skills = [];
        foreach ($assigns as $cm) {
            if ($cm->uservisible && !$cm->deletioninprogress
                    && preg_match('/^LY-ENG-V1-([a-z]+)-(diagnostic|practice|reassessment)$/D', (string)$cm->idnumber, $m)) {
                $skills[$m[1]][$m[2]] = $cm;
            }
        }
        $catalogue = ly_writing_skills();
        foreach ($skills as $slug => $modules) {
            if (isset($catalogue[$slug])) {
                $writing[] = ['title' => $catalogue[$slug]['title'], 'course' => $course, 'ctx' => $ctx,
                    'next' => ly_writing_next_step($modules, (int)$USER->id),
                    'url' => new moodle_url('/local/lightyears/pathway.php', ['courseid' => $course->id])];
            }
        }
    }
}
usort($due, fn($a, $b) => $a['due'] <=> $b['due']);

// Classes the learner belongs to, for term results.
$classes = $DB->get_fieldset_sql('SELECT cat.id FROM {course_categories} cat JOIN {cohort} ch ON ch.idnumber = cat.idnumber
    JOIN {cohort_members} m ON m.cohortid = ch.id WHERE m.userid = ? AND cat.idnumber LIKE ?', [$USER->id, 'lightyears-%-class-%']);

echo $OUTPUT->header();
echo ly_ui_banner('Student portal', 'Hello, ' . $USER->firstname,
    'Your subjects, what is due next and your released results.',
    [['My competencies', new moodle_url('/local/lightyears/mycompetence.php'), true], ['Open the library', ly_portal_url('library'), false], ['Calendar', new moodle_url('/calendar/view.php', ['view' => 'upcoming']), false]]);

$overdue = count(array_filter($due, fn($d) => $d['due'] < $now));
echo ly_ui_stats([
    [count($subjects), 'Subjects'],
    [count($due), 'Tasks to hand in', $overdue ? $overdue . ' past the due date' : 'Nothing overdue'],
    [$alltotal ? round(100 * $alldone / $alltotal) . '%' : '–', 'Activities completed', $alltotal ? "$alldone of $alltotal" : 'Tracking not switched on'],
    [count($writing), 'Writing skills in progress'],
], 'Learning summary');

echo html_writer::start_div('ly-columns');
echo html_writer::start_div();
echo ly_ui_section('Next up', 'Work that is open and not yet handed in, soonest first.');
if ($due) {
    echo '<ul class="ly-steps">';
    foreach (array_slice($due, 0, 8) as $d) {
        $late = $d['due'] < $now;
        echo html_writer::tag('li',
            html_writer::tag('h4', html_writer::link($d['url'], $d['name'])) .
            html_writer::tag('p', $d['course'] . ' · ' . s(($late ? 'Was due ' : 'Due ') .
                userdate($d['due'], get_string('strftimedatetimeshort', 'langconfig')))) .
            ($late ? ly_ui_badge('Late – hand in as soon as you can', 'warn') : ly_ui_badge('Open', 'info')));
    }
    echo '</ul>';
} else {
    echo ly_ui_empty('You are all caught up', 'There is no open work waiting for you right now.');
}

echo ly_ui_section('My subjects', 'Progress counts activities your teacher tracks for completion.');
if ($subjects) {
    echo html_writer::start_div('ly-work-grid');
    foreach ($subjects as $id => $s) {
        $name = format_string($s['course']->fullname, true, ['context' => $s['ctx']]);
        $plain = format_string($s['course']->fullname, true, ['context' => $s['ctx'], 'escape' => false]);
        echo html_writer::tag('article',
            html_writer::tag('h4', html_writer::link(new moodle_url('/course/view.php', ['id' => $id]), $name)) .
            ($s['enabled'] ? ly_ui_progress($s['done'], $s['total'], 'Progress in ' . $plain)
                : html_writer::tag('p', 'Progress tracking is not switched on for this subject.', ['class' => 'ly-note'])) .
            html_writer::div(
                html_writer::link(new moodle_url('/course/view.php', ['id' => $id]), 'Continue',
                    ['class' => 'ly-btn ly-btn-primary ly-btn-sm', 'aria-label' => 'Continue ' . $plain]) .
                html_writer::link(new moodle_url('/grade/report/user/index.php', ['id' => $id]), 'My grades',
                    ['class' => 'ly-btn ly-btn-outline ly-btn-sm', 'aria-label' => 'My grades in ' . $plain]),
                'ly-card-actions'),
            ['class' => 'ly-work-card']);
    }
    echo html_writer::end_div();
} else {
    echo ly_ui_empty('No subjects yet', 'When your teacher adds you to a class, your subjects appear here.',
        new moodle_url('/local/lightyears/register.php'), 'Join with an invitation');
}
echo html_writer::end_div();

echo html_writer::start_tag('aside', ['aria-label' => 'Writing practice and results']);
echo ly_ui_section('Writing practice', '');
if ($writing) {
    foreach ($writing as $w) {
        echo html_writer::div(html_writer::tag('h4', s($w['title'])) .
            html_writer::tag('p', format_string($w['course']->fullname, true, ['context' => $w['ctx']]), ['class' => 'ly-note']) .
            html_writer::tag('p', s($w['next'])) .
            html_writer::link($w['url'], 'Open writing pathway', ['class' => 'ly-btn ly-btn-outline ly-btn-sm']), 'ly-panel');
    }
} else {
    echo html_writer::tag('p', 'Your teacher has not shared a writing pathway yet.', ['class' => 'ly-note']);
}
require_once(__DIR__ . '/ailib.php');
if (ly_ai_allowed('tutor')) {
    echo html_writer::div(html_writer::tag('h4', 'Stuck on something?') .
        html_writer::tag('p', 'Ask the study helper. It explains step by step and gives hints.', ['class' => 'ly-note']) .
        html_writer::link(new moodle_url('/local/lightyears/tutor.php'), 'Open the study helper', ['class' => 'ly-btn ly-btn-primary ly-btn-sm']), 'ly-panel');
}
if ($classes) {
    echo ly_ui_section('My term results', 'Results appear once your teacher records them and fees for the term are cleared.');
    foreach ($classes as $classid) {
        try {
            [$class, $school] = ly_class((int)$classid);
        } catch (moodle_exception $e) {
            continue;
        }
        echo html_writer::start_div('ly-panel');
        echo html_writer::tag('p', s($school->name . ' · ' . $class->name), ['class' => 'ly-note mb-1']);
        ly_term_report((int)$classid, (int)$USER->id);
        echo html_writer::end_div();
    }
}
echo html_writer::end_tag('aside');
echo html_writer::end_div();
echo $OUTPUT->footer();
