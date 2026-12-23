<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/registerlib.php');
require_once(__DIR__ . '/termlib.php');
require_once(__DIR__ . '/pathwaylib.php');
require_once(__DIR__ . '/portals.php');
require_once(__DIR__ . '/uilib.php');
require_once($CFG->libdir . '/completionlib.php');
require_login();
ly_page(ly_url('family'), 'Family portal', context_system::instance());
header('Cache-Control: private, no-store');

// Linked children (parent invitations) plus the signed-in learner's own classes.
$links = [];
foreach ($DB->get_records('local_lightyears_invite', ['kind' => 'parent', 'userid' => $USER->id, 'revoked' => 0]) as $link) {
    $links[$link->classid . ':' . $link->childid] = [(int)$link->classid, (int)$link->childid];
}
$sql = 'SELECT cat.id FROM {course_categories} cat JOIN {cohort} ch ON ch.idnumber = cat.idnumber
    JOIN {cohort_members} m ON m.cohortid = ch.id WHERE m.userid = ? AND cat.idnumber LIKE ?';
foreach ($DB->get_fieldset_sql($sql, [$USER->id, 'lightyears-%-class-%']) as $id) {
    $links[$id . ':' . $USER->id] = [(int)$id, (int)$USER->id];
}

// Keep only current, active class members the viewer may see.
$children = [];
foreach ($links as $key => [$classid, $childid]) {
    try {
        [$class, $school] = ly_class($classid);
    } catch (moodle_exception $e) {
        continue;
    }
    if (!cohort_is_member(ly_cohort($class->idnumber), $childid)) {
        continue;
    }
    $user = $DB->get_record('user', ['id' => $childid, 'deleted' => 0, 'suspended' => 0]);
    if ($user) {
        $children[$key] = ['class' => $class, 'school' => $school, 'user' => $user];
    }
}
$selected = optional_param('child', '', PARAM_RAW_TRIMMED);
if (!isset($children[$selected])) {
    $selected = array_key_first($children) ?? '';
}

echo $OUTPUT->header();
echo ly_ui_banner('Family portal', 'Progress, results and fees',
    'Follow your child’s subjects, released term reports and fee balances.',
    [['Messages', new moodle_url('/message/index.php'), true]]);

if (!$children) {
    echo ly_ui_empty('No learner linked yet',
        'No student reports are linked to this account. Ask the school office for a parent invitation, then open it while signed in.',
        new moodle_url('/local/lightyears/register.php'), 'Use an invitation');
    echo $OUTPUT->footer();
    exit;
}

if (count($children) > 1) {
    echo '<nav aria-label="Choose a learner"><ul class="ly-tabs">';
    foreach ($children as $key => $c) {
        $attrs = $key === $selected ? ['aria-current' => 'page'] : [];
        echo html_writer::tag('li', html_writer::link(new moodle_url('/local/lightyears/family.php', ['child' => $key]),
            s(fullname($c['user']) . ' · ' . $c['class']->name), $attrs));
    }
    echo '</ul></nav>';
}

['class' => $class, 'school' => $school, 'user' => $child] = $children[$selected];
$cid = (int)$class->id;
$childid = (int)$child->id;

// Subjects and progress.
$subjects = [];
foreach (enrol_get_users_courses($childid, true, 'category,visible,enablecompletion') as $course) {
    if ($course->category != $cid || !$course->visible) {
        continue;
    }
    $course = get_course($course->id);
    $completion = new completion_info($course);
    $modinfo = get_fast_modinfo($course, $childid);
    $total = 0;
    $done = 0;
    if ($completion->is_enabled()) {
        foreach ($modinfo->get_cms() as $cm) {
            if (!$cm->uservisible || !$cm->completion || $cm->deletioninprogress) {
                continue;
            }
            $total++;
            $state = $completion->get_data($cm, false, $childid)->completionstate;
            if ($state == COMPLETION_COMPLETE || $state == COMPLETION_COMPLETE_PASS) {
                $done++;
            }
        }
    }
    $writing = [];
    foreach ($modinfo->get_instances_of('assign') as $activity) {
        if ($activity->uservisible && !$activity->deletioninprogress && str_starts_with((string)$activity->idnumber, 'LY-ENG-V1-')) {
            $writing[$activity->idnumber] = $activity->instance;
        }
    }
    $papers = [];
    if ($writing) {
        [$in, $params] = $DB->get_in_or_equal(array_values($writing));
        $papers = $DB->get_records_select_menu('assign_submission',
            "assignment $in AND userid = ? AND latest = 1 AND status = ?", [...$params, $childid, 'submitted'], '', 'assignment, timemodified');
    }
    $skills = [];
    foreach (ly_writing_skills() as $slug => $skill) {
        $stages = [];
        foreach (['diagnostic' => 'First piece', 'reassessment' => 'Independent piece'] as $stage => $label) {
            $assignmentid = $writing['LY-ENG-V1-' . $slug . '-' . $stage] ?? null;
            if ($assignmentid) {
                $stages[] = isset($papers[$assignmentid])
                    ? ly_ui_badge($label . ' submitted ' . userdate($papers[$assignmentid], get_string('strftimedate', 'langconfig')), 'ok')
                    : ly_ui_badge($label . ' not yet submitted', 'muted');
            }
        }
        if ($stages) {
            $skills[] = html_writer::tag('li', html_writer::tag('strong', s($skill['title'])) . ' ' . implode(' ', $stages));
        }
    }
    $subjects[] = ['course' => $course, 'done' => $done, 'total' => $total, 'enabled' => $completion->is_enabled(), 'skills' => $skills];
}

// Fees: the class fee structure and this learner's balance.
$fees = $DB->get_records_select('local_lightyears_fee', 'classid = ? AND (studentid = 0 OR studentid = ?)', [$cid, $childid],
    'period DESC, studentid DESC, currency');
$owing = [];
foreach ($fees as $r) {
    if ($r->studentid && is_numeric($r->amount) && (float)$r->amount > 0) {
        $owing[$r->currency] = ($owing[$r->currency] ?? 0) + (float)$r->amount;
    }
}
$owingtext = $owing ? implode(' + ', array_map(fn($cur, $amt) => ly_ui_money($cur, (string)$amt), array_keys($owing), $owing)) : 'Nothing owed';

echo html_writer::tag('h3', s(fullname($child)), ['class' => 'ly-section-title mt-0']);
echo html_writer::tag('p', s($school->name . ' · ' . $class->name), ['class' => 'ly-section-desc']);
$totaldone = array_sum(array_column($subjects, 'done'));
$totalall = array_sum(array_column($subjects, 'total'));
echo ly_ui_stats([
    [count($subjects), 'Subjects'],
    [$totalall ? round(100 * $totaldone / $totalall) . '%' : '–', 'Activities completed', $totalall ? "$totaldone of $totalall" : 'Tracking not switched on'],
    [$owingtext, 'Outstanding balance', $owing ? 'Contact the bursar to pay' : 'Up to date'],
], 'Summary for ' . fullname($child));

echo html_writer::start_div('ly-columns');
echo html_writer::start_div();
echo ly_ui_section('Subject progress', 'Activities the teacher tracks for completion.');
if ($subjects) {
    foreach ($subjects as $s) {
        $plain = format_string($s['course']->fullname, true, ['escape' => false]);
        echo html_writer::div(
            ($s['enabled'] ? ly_ui_progress($s['done'], $s['total'], $plain)
                : html_writer::div(s($plain), 'ly-progress-label') .
                  html_writer::tag('p', 'Activity tracking is not switched on for this subject.', ['class' => 'ly-note'])) .
            ($s['skills'] ? html_writer::tag('h4', 'Writing skills', ['class' => 'h6 mt-2']) .
                html_writer::tag('ul', implode('', $s['skills']), ['class' => 'list-unstyled d-grid gap-1']) : ''),
            'ly-panel');
    }
} else {
    echo ly_ui_empty('No active subjects yet', 'Subjects appear once the school enrols this learner in class courses.');
}
require_once(__DIR__ . '/complib.php');
$competencies = \local_lightyears\competency::summary($childid); // This child was checked above.
if ($competencies) {
    echo ly_ui_table('What ' . $child->firstname . ' can do', ['Competency', 'Result', 'Teacher feedback'], array_map(fn($c) => [
        s($c->name) . html_writer::div(s($c->standing), 'ly-note'), ly_c_state($c->state), $c->feedback === '' ? '–' : s($c->feedback)], $competencies));
}
require_once(__DIR__ . '/ailib.php');
$facts = 'Learner first name: ' . $child->firstname . "\nSubjects (activities completed of tracked):\n";
foreach ($subjects as $s) {
    $facts .= '- ' . format_string($s['course']->fullname, true, ['escape' => false]) . ': ' .
        ($s['enabled'] ? $s['done'] . ' of ' . $s['total'] : 'not tracked') . "\n";
}
$term = ly_term_data($cid, $childid) ?: [];
$latest = $term ? reset($term) : ['rows' => []];
if ($term) {
    $facts .= 'Term results for ' . key($term) . ($latest['cleared'] ? '' : ' (not released)') . ":\n";
}
foreach ($latest['rows'] as $r) {
    if ($r->visible && $r->showgrades && is_numeric($r->score) && (float)$r->maxscore > 0) {
        $facts .= '- ' . format_string($r->fullname, true, ['escape' => false]) . ': ' . (0 + $r->score) . ' / ' . (0 + $r->maxscore) . "\n";
    }
}
echo ly_ai_panel('family', 'Progress in plain words', 'You write for a parent or guardian. Summarise the learner\'s progress kindly ' .
    'and honestly in under 150 words: what is going well, what needs attention, and two simple ways to help at home.', $facts, 'Explain my child\'s progress');
echo html_writer::start_div('ly-panel');
ly_term_report($cid, $childid);
echo html_writer::end_div();
echo html_writer::end_div();

echo html_writer::start_tag('aside', ['aria-label' => 'Fees and balances']);
echo ly_ui_section('Fees and balances', 'Posted by the school office. A negative balance is a credit.');
if ($fees) {
    $rows = [];
    foreach ($fees as $r) {
        if ($r->studentid) {
            $amount = is_numeric($r->amount) ? (float)$r->amount : 0;
            $status = $amount > 0 ? ly_ui_badge('Owing', 'warn') : ($amount < 0 ? ly_ui_badge('Credit', 'info') : ly_ui_badge('Cleared', 'ok'));
            $what = 'Balance';
        } else {
            $status = ly_ui_badge('Fee', 'muted');
            $what = 'Class fee';
        }
        $rows[] = [s($r->period), s($what) . ($r->details !== '' ? html_writer::div(s($r->details), 'ly-note') : ''),
            s(ly_ui_money($r->currency, $r->amount)), $status];
    }
    echo ly_ui_table('Fee records for ' . $class->name, ['Term', 'Item', 'Amount', 'Status'], $rows, [2]);
    echo html_writer::tag('p', 'Last updated ' . userdate(max(array_column($fees, 'modified')), get_string('strftimedate', 'langconfig')) . '.',
        ['class' => 'ly-note']);
} else {
    echo html_writer::tag('p', 'The school has not posted fees or a balance yet.', ['class' => 'ly-note']);
}
echo html_writer::end_tag('aside');
echo html_writer::end_div();
echo $OUTPUT->footer();
