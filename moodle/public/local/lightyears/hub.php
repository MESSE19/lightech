<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/portals.php');
require_once(__DIR__ . '/uilib.php');
require_login();
$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/lightyears/hub.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title('Teacher workspace');
$PAGE->set_heading('Teacher workspace');
header('Cache-Control: private, no-store');

$teaching = [];
$learning = [];
foreach (enrol_get_my_courses('fullname,shortname,category,visible', 'fullname ASC', 0, [], true) as $course) {
    $context = context_course::instance($course->id);
    if (!$course->visible && !has_capability('moodle/course:viewhiddencourses', $context)) {
        continue;
    }
    $canmanage = has_capability('moodle/course:manageactivities', $context);
    $cangrade = has_capability('mod/assign:grade', $context);
    if ($canmanage || $cangrade || has_capability('moodle/grade:edit', $context)) {
        $teaching[$course->id] = ['course' => $course, 'context' => $context, 'canmanage' => $canmanage, 'cangrade' => $cangrade];
    } else if (is_enrolled($context, null, '', true)) {
        $learning[$course->id] = $course;
    }
}

// Work waiting for marking: latest submitted attempt with no grade, or a grade older than the submission.
$tomark = [];
$duesoon = [];
$learners = [];
$gradable = array_keys(array_filter($teaching, fn($t) => $t['cangrade']));
if ($gradable) {
    [$insql, $params] = $DB->get_in_or_equal($gradable);
    $tomark = $DB->get_records_sql_menu("SELECT a.course, COUNT(s.id)
          FROM {assign_submission} s
          JOIN {assign} a ON a.id = s.assignment
          JOIN {course_modules} cm ON cm.instance = a.id AND cm.course = a.course AND cm.deletioninprogress = 0
          JOIN {modules} m ON m.id = cm.module AND m.name = 'assign'
     LEFT JOIN {assign_grades} g ON g.assignment = s.assignment AND g.userid = s.userid AND g.attemptnumber = s.attemptnumber
         WHERE a.course $insql AND s.latest = 1 AND s.status = 'submitted' AND s.userid > 0
           AND (g.id IS NULL OR g.grade IS NULL OR g.grade < 0 OR g.timemodified < s.timemodified)
      GROUP BY a.course", $params);
    $now = time();
    $duesoon = $DB->get_records_sql_menu("SELECT a.course, COUNT(a.id)
          FROM {assign} a
          JOIN {course_modules} cm ON cm.instance = a.id AND cm.course = a.course AND cm.deletioninprogress = 0 AND cm.visible = 1
          JOIN {modules} m ON m.id = cm.module AND m.name = 'assign'
         WHERE a.course $insql AND a.duedate BETWEEN ? AND ?
      GROUP BY a.course", [...$params, $now, $now + WEEKSECS]);
}
foreach ($teaching as $id => $t) {
    $learners[$id] = count_enrolled_users($t['context'], 'mod/assign:submit', 0, true);
}

$PAGE->requires->js_amd_inline(<<<'JS'
require([], function() {
    var input = document.getElementById('ly-course-filter');
    if (!input) { return; }
    var cards = document.querySelectorAll('[data-ly-course]');
    var status = document.getElementById('ly-filter-status');
    input.addEventListener('input', function() {
        var q = input.value.trim().toLowerCase(), shown = 0;
        cards.forEach(function(card) {
            var hit = !q || card.getAttribute('data-ly-course').indexOf(q) !== -1;
            card.hidden = !hit;
            if (hit) { shown++; }
        });
        status.textContent = shown + (shown === 1 ? ' course shown' : ' courses shown');
    });
});
JS);

echo $OUTPUT->header();
require_once(__DIR__ . '/studiolib.php');
try {
    ly_studio_sync(true); // Newly published studio courses appear in their Moodle course.
} catch (Throwable $e) {
    debugging('Course Studio sync: ' . $e->getMessage(), DEBUG_DEVELOPER);
}
$actions = [['My development', new moodle_url('/local/lightyears/mycompetence.php'), false], ['Find a library resource', ly_portal_url('library'), true], ['Browse schools', new moodle_url('/local/lightyears/'), false]];
if (ly_studio_ready() && $teaching) {
    array_unshift($actions, ['Course Studio', new moodle_url('/local/lightyears/studio.php'), true]);
    $actions[2][2] = false;
}
echo ly_ui_banner('Teacher workspace', 'Your classes', 'Post work, mark submissions and record term marks from one place.', $actions);

if ($teaching) {
    echo ly_ui_stats([
        [count($teaching), 'Courses I teach'],
        [array_sum($learners), 'Learners', 'Across all your courses'],
        [array_sum($tomark), 'Waiting for marking', array_sum($tomark) ? 'Submitted, not yet graded' : 'All caught up'],
        [array_sum($duesoon), 'Due in the next 7 days', 'Assignments with a due date'],
    ], 'Teaching summary');

    echo ly_ui_section('Courses I teach', 'Start with the courses that have work waiting for marking.');
    if (count($teaching) > 4) {
        echo html_writer::div(
            html_writer::label('Find a course', 'ly-course-filter') .
            html_writer::empty_tag('input', ['type' => 'search', 'id' => 'ly-course-filter', 'class' => 'form-control',
                'autocomplete' => 'off', 'aria-describedby' => 'ly-filter-status']) .
            html_writer::div('', 'ly-note', ['id' => 'ly-filter-status', 'role' => 'status', 'aria-live' => 'polite']),
            'ly-filter');
    }
    // Courses with marking waiting come first.
    uasort($teaching, fn($a, $b) => (($tomark[$b['course']->id] ?? 0) <=> ($tomark[$a['course']->id] ?? 0))
        ?: strcasecmp($a['course']->fullname, $b['course']->fullname));
    echo html_writer::start_div('ly-work-grid');
    foreach ($teaching as $id => $t) {
        $c = $t['course'];
        $ctx = $t['context'];
        $name = format_string($c->fullname, true, ['context' => $ctx]);
        $plain = format_string($c->fullname, true, ['context' => $ctx, 'escape' => false]);
        $waiting = (int)($tomark[$id] ?? 0);
        $badges = $waiting ? ly_ui_badge($waiting . ' to mark', 'warn') : ly_ui_badge('Up to date', 'ok');
        if (!$c->visible) {
            $badges .= ' ' . ly_ui_badge('Hidden from learners', 'muted');
        }
        $primary = [html_writer::link(new moodle_url('/course/view.php', ['id' => $id]), 'Open course', ['class' => 'ly-btn ly-btn-primary ly-btn-sm'])];
        if ($t['cangrade']) {
            $primary[] = html_writer::link(new moodle_url('/mod/assign/index.php', ['id' => $id]), 'Mark work',
                ['class' => 'ly-btn ly-btn-outline ly-btn-sm', 'aria-label' => 'Mark work in ' . $plain]);
        }
        if ($t['canmanage'] && has_capability('mod/assign:addinstance', $ctx)) {
            $primary[] = html_writer::link(new moodle_url('/course/modedit.php', ['add' => 'assign', 'type' => '', 'course' => $id,
                'section' => 0, 'return' => 0, 'sr' => 0]), 'Post work',
                ['class' => 'ly-btn ly-btn-outline ly-btn-sm', 'aria-label' => 'Post work in ' . $plain]);
        }
        $more = [
            'Competency assessment' => new moodle_url('/local/lightyears/assess.php', ['courseid' => $id]),
            'Competency standards' => new moodle_url('/local/lightyears/competencies.php', ['courseid' => $id]),
            'Students' => new moodle_url('/user/index.php', ['id' => $id]),
            'Gradebook' => new moodle_url('/grade/report/grader/index.php', ['id' => $id]),
            'Writing pathways' => new moodle_url('/local/lightyears/pathway.php', ['courseid' => $id]),
        ];
        if ($t['canmanage']) {
            $more = ['AI teaching assistant' => new moodle_url('/local/lightyears/aiassist.php', ['courseid' => $id])] + $more;
        }
        if (ly_studio_ready() && $t['canmanage'] && has_capability('mod/url:addinstance', $ctx)) {
            $more = ['Build lessons in Course Studio' => new moodle_url('/local/lightyears/studio.php', ['courseid' => $id])] + $more;
            $more = ['Add Course Studio lessons' => new moodle_url('/local/lightyears/studiolink.php', ['courseid' => $id])] + $more;
        }
        if (has_capability('mod/quiz:addinstance', $ctx)) {
            $more['Zimsoft assessments'] = new moodle_url('/local/lightyears/aiteacher.php', ['courseid' => $id]);
        }
        if ($t['cangrade']) {
            $more['Composition marking guides'] = new moodle_url('/local/lightyears/instruments.php', ['courseid' => $id]);
            $more['Mark handwritten work with AI'] = new moodle_url('/local/lightyears/marker.php', ['courseid' => $id]);
            $more['Read papers and mark'] = new moodle_url('/local/lightyears/paperocr.php', ['courseid' => $id]);
        }
        if (has_capability('moodle/grade:edit', $ctx) && preg_match('/-form-[1-6]-class-[a-z0-9]+$/D',
                $DB->get_field('course_categories', 'idnumber', ['id' => $c->category]) ?: '')) {
            $more['Enter term marks'] = new moodle_url('/local/lightyears/term.php', ['courseid' => $id]);
        }
        $morelist = '';
        foreach ($more as $label => $target) {
            $morelist .= html_writer::tag('li', html_writer::link($target, s($label)));
        }
        echo html_writer::tag('article',
            html_writer::div(html_writer::span('TEACHING', 'ly-badge') . html_writer::span($badges), 'ly-card-top') .
            html_writer::tag('h4', html_writer::link(new moodle_url('/course/view.php', ['id' => $id]), $name)) .
            html_writer::div(
                html_writer::span(s($learners[$id] . ' learners')) .
                (!empty($duesoon[$id]) ? html_writer::span(s($duesoon[$id] . ' due this week')) : '') .
                html_writer::span(s($c->shortname)), 'ly-card-meta') .
            html_writer::div(implode('', $primary), 'ly-card-actions') .
            html_writer::tag('details', html_writer::tag('summary', 'More tools') . html_writer::tag('ul', $morelist), ['class' => 'ly-more']),
            ['class' => 'ly-work-card', 'data-ly-course' => core_text::strtolower($plain . ' ' . $c->shortname),
             'aria-label' => $plain]);
    }
    echo html_writer::end_div();

    echo html_writer::tag('section',
        html_writer::div(html_writer::span('QUICK GUIDE', 'ly-step') . html_writer::tag('h3', 'Post work in three steps')) .
        html_writer::tag('ol',
            html_writer::tag('li', 'Choose <strong>Post work</strong> on the course card.') .
            html_writer::tag('li', 'Give the task a clear title, instructions and a due date.') .
            html_writer::tag('li', 'Add a worksheet, image or PDF under <strong>Additional files</strong>, then save.')) .
        html_writer::tag('p', 'In the Moodle app: open the course, tap Add activity, then Assignment.', ['class' => 'ly-note mb-0']),
        ['class' => 'ly-guide mt-4', 'aria-label' => 'Quick guide']);
} else {
    echo ly_ui_empty('No teaching courses yet',
        'No subject course is assigned to this account. Ask your school manager to add you as a subject teacher.',
        new moodle_url('/local/lightyears/'), 'Browse schools');
}

if ($learning) {
    echo ly_ui_section('My own learning', 'Courses you are enrolled in as a participant, such as staff development.');
    echo html_writer::start_div('ly-work-grid');
    foreach ($learning as $c) {
        $name = format_string($c->fullname, true, ['context' => context_course::instance($c->id)]);
        echo html_writer::tag('article', html_writer::span('LEARNING', 'ly-badge ly-badge-soft') .
            html_writer::tag('h4', $name) .
            html_writer::div(html_writer::link(new moodle_url('/course/view.php', ['id' => $c->id]), 'Continue',
                ['class' => 'ly-btn ly-btn-outline ly-btn-sm', 'aria-label' => 'Continue ' . $name]), 'ly-card-actions'),
            ['class' => 'ly-work-card']);
    }
    echo html_writer::end_div();
}
echo $OUTPUT->footer();
