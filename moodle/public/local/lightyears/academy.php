<?php
// Teacher academy: staff development portfolio. Participants see their stages; coaches see who needs feedback.
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/uilib.php');
require_login();
$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/lightyears/academy.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title('Teacher academy');
$PAGE->set_heading('Teacher academy');
header('Cache-Control: private, no-store');

$programme = [
    'Baseline marking' => 'Mark an anonymised writing sample with the school guide, giving evidence for each judgement.',
    'Micro-teaching and evidence' => 'Teach the area your coach identified and submit a plan, worked example, learner response and reflection.',
    'Independent verification' => 'Mark a fresh sample independently. Your coach compares readings and records a dated decision.',
];

$course = $DB->get_record('course', ['idnumber' => 'LY-STAFF-MARKING-V1']);
$context = $course ? context_course::instance($course->id) : null;
$enrolled = $course && (is_siteadmin() || (is_enrolled($context, null, '', true)
    && ($course->visible || has_capability('moodle/course:viewhiddencourses', $context))));

echo $OUTPUT->header();
$actions = $enrolled ? [['Open academy course', new moodle_url('/course/view.php', ['id' => $course->id]), true]] : [];
echo ly_ui_banner('Teacher academy', 'Developmental marking',
    'A coached programme in three stages. Each stage needs evidence and coach feedback before you move on.', $actions);

if (!$enrolled) {
    echo ly_ui_section('How the programme works', '');
    echo '<ol class="ly-steps">';
    foreach ($programme as $stage => $text) {
        echo html_writer::tag('li', html_writer::tag('h4', s($stage)) . html_writer::tag('p', s($text)));
    }
    echo '</ol>';
    $text = $course ? 'You are not in the current teacher development group. Ask your school coordinator to enrol you.'
        : 'The academy course has not been set up on this site yet.';
    if (!$course && is_siteadmin()) {
        $text .= ' Run php local/lightyears/cli/create_academy.php --categoryid=ID on the server.';
    }
    echo ly_ui_empty('Join the next group', $text, new moodle_url('/local/lightyears/start.php'), 'Back to start');
    echo $OUTPUT->footer();
    exit;
}

// Stage activities in course order.
$stages = [];
foreach (get_fast_modinfo($course)->get_instances_of('assign') as $cm) {
    if (!$cm->deletioninprogress && ($cm->uservisible || has_capability('moodle/course:viewhiddenactivities', $context))) {
        $stages[$cm->sectionnum * 1000 + count($stages)] = $cm;
    }
}
ksort($stages);
$stages = array_values($stages);
$ids = array_map(fn($cm) => (int)$cm->instance, $stages);

$iscoach = has_capability('mod/assign:grade', $context);
if ($iscoach && $ids) {
    [$in, $params] = $DB->get_in_or_equal($ids);
    $participants = get_enrolled_users($context, 'mod/assign:submit', 0, 'u.id,u.firstname,u.lastname,u.firstnamephonetic,u.lastnamephonetic,u.middlename,u.alternatename',
        'u.lastname, u.firstname', 0, 0, true);
    $subs = $DB->get_records_select('assign_submission', "assignment $in AND latest = 1 AND status = 'submitted' AND userid > 0",
        $params, '', 'id,assignment,userid');
    $released = $DB->get_records_select('assign_user_flags', "assignment $in AND workflowstate = 'released'",
        $params, '', 'id,assignment,userid');
    $state = [];
    foreach ($subs as $s) {
        $state[$s->userid][$s->assignment] = 'submitted';
    }
    foreach ($released as $f) {
        $state[$f->userid][$f->assignment] = 'released';
    }
    $waiting = 0;
    $finished = 0;
    $rows = [];
    foreach ($participants as $p) {
        $cells = [s(fullname($p))];
        $all = true;
        foreach ($stages as $cm) {
            $st = $state[$p->id][$cm->instance] ?? '';
            if ($st === 'submitted') {
                $waiting++;
            }
            $all = $all && $st === 'released';
            $cells[] = $st === 'released' ? ly_ui_badge('Feedback released', 'ok')
                : ($st === 'submitted' ? html_writer::link(new moodle_url('/mod/assign/view.php', ['id' => $cm->id, 'action' => 'grader',
                    'userid' => $p->id]), ly_ui_badge('Needs feedback', 'warn')) : ly_ui_badge('Not started', 'muted'));
        }
        $finished += $all ? 1 : 0;
        $rows[] = $cells;
    }
    echo ly_ui_stats([
        [count($participants), 'Participants'],
        [$waiting, 'Waiting for your feedback'],
        [$finished, 'Completed all stages', 'Completion does not award certification'],
    ], 'Coach summary');
    echo ly_ui_section('Coach view', 'Select “Needs feedback” to open that teacher’s submission in the marking screen.');
    if ($rows) {
        echo ly_ui_table('Participant progress', array_merge(['Teacher'], array_map(fn($cm) => $cm->get_formatted_name(), $stages)), $rows);
    } else {
        echo ly_ui_empty('No participants yet', 'Enrol participating staff as students in the academy course.',
            new moodle_url('/user/index.php', ['id' => $course->id]), 'Manage participants');
    }
}

// Participant view: own stages.
if (!$iscoach || has_capability('mod/assign:submit', $context)) {
    $mine = [];
    $myreleased = [];
    if ($ids) {
        [$in, $params] = $DB->get_in_or_equal($ids);
        $mine = $DB->get_records_select_menu('assign_submission', "assignment $in AND userid = ? AND latest = 1 AND status = 'submitted'",
            [...$params, $USER->id], '', 'assignment,timemodified');
        $myreleased = $DB->get_records_select_menu('assign_user_flags', "assignment $in AND userid = ? AND workflowstate = 'released'",
            [...$params, $USER->id], '', 'assignment,id');
    }
    if (has_capability('mod/assign:submit', $context)) {
        echo ly_ui_section('My portfolio', 'Work through the stages in order. Your coach releases feedback on each one.');
        echo '<ol class="ly-steps">';
        $current = true;
        foreach ($stages as $cm) {
            $name = $cm->get_formatted_name();
            $released = isset($myreleased[$cm->instance]);
            $submitted = isset($mine[$cm->instance]);
            $status = $released ? ly_ui_badge('Feedback released', 'ok')
                : ($submitted ? ly_ui_badge('Submitted ' . userdate($mine[$cm->instance], get_string('strftimedate', 'langconfig')) . ' – waiting for coach', 'info')
                : ($current ? ly_ui_badge('Your next stage', 'warn') : ly_ui_badge('Not started', 'muted')));
            $plainname = format_string($cm->name, true, ['escape' => false]);
            echo html_writer::tag('li',
                html_writer::tag('h4', $name) .
                html_writer::tag('p', s($programme[$plainname] ?? '')) . $status . ' ' .
                ($cm->uservisible ? html_writer::link($cm->url, $released ? 'Read feedback' : ($submitted ? 'View submission' : 'Open stage'),
                    ['class' => 'ly-btn ly-btn-outline ly-btn-sm ms-2', 'aria-label' => ($released ? 'Read feedback for ' : 'Open ') . $plainname]) : ''),
                ['class' => $released ? 'ly-done' : '']);
            if (!$released && !$submitted) {
                $current = false;
            }
        }
        echo '</ol>';
    }
}
echo $OUTPUT->footer();
