<?php
// Adds a published Course Studio course to a Moodle course as a URL activity that launches through studio.php.
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/studiolib.php');
require_once(__DIR__ . '/uilib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->libdir . '/resourcelib.php');

$courseid = required_param('courseid', PARAM_INT);
$course = get_course($courseid);
require_login($course);
$context = context_course::instance($course->id);
require_capability('moodle/course:manageactivities', $context);
require_capability('mod/url:addinstance', $context);

$url = new moodle_url('/local/lightyears/studiolink.php', ['courseid' => $course->id]);
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title('Add a Course Studio course');
$PAGE->set_heading(format_string($course->fullname));

if (!ly_studio_ready()) {
    redirect(new moodle_url('/local/lightyears/studio.php', ['courseid' => $course->id]));
}

$studiocourses = [];
$error = '';
try {
    foreach (ly_studio_get('/courses?moodleuid=' . (int)$USER->id) as $item) {
        if (isset($item['id'], $item['title']) && preg_match('/^[A-Za-z0-9_-]{1,80}$/', (string)$item['id'])) {
            $studiocourses[(string)$item['id']] = $item;
        }
    }
} catch (moodle_exception $e) {
    $error = $e->getMessage();
}

// Activities already pointing at the studio in this course.
$linked = [];
foreach (get_fast_modinfo($course)->get_instances_of('url') as $cm) {
    if ($cm->deletioninprogress) {
        continue;
    }
    $external = $DB->get_field('url', 'externalurl', ['id' => $cm->instance]);
    if ($external && preg_match('#/local/lightyears/studio\.php\?.*launch=([A-Za-z0-9_-]+)#', $external, $m)) {
        $linked[$m[1]] = $cm;
    }
}

// Studio courses already built here as native content count as added.
require_once(__DIR__ . '/studiobuild.php');
foreach (array_keys(ly_studio_builds()[$course->id] ?? []) as $builtid) {
    $linked[(string)$builtid] = $linked[(string)$builtid] ?? (object)['url' => new moodle_url('/course/view.php', ['id' => $course->id])];
}
$sections = [];
foreach (get_fast_modinfo($course)->get_section_info_all() as $section) {
    $sections[$section->section] = get_section_name($course, $section);
}

if (optional_param('add', '', PARAM_ALPHANUMEXT) !== '') {
    require_sesskey();
    $studioid = required_param('add', PARAM_ALPHANUMEXT);
    $sectionnum = required_param('section', PARAM_INT);
    if (!isset($studiocourses[$studioid]) || !isset($sections[$sectionnum])) {
        throw new moodle_exception('portalmessage', 'local_lightyears', '', 'Choose one of your published studio courses and a section.');
    }
    if (isset($linked[$studioid])) {
        redirect($url, 'That studio course is already in this course.', null, \core\output\notification::NOTIFY_INFO);
    }
    $item = $studiocourses[$studioid];
    require_once(__DIR__ . '/studiobuild.php');
    [$made] = ly_studio_build($course, $studioid, true);
    redirect($url, 'Added “' . $item['title'] . '” as ' . $made . ' Moodle sections, pages, quizzes and assignments. It updates when you republish.', null,
        \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo ly_ui_banner('Course Studio', 'Add interactive lessons',
    'Publish a course in Course Studio, then add it here. Learners open it from this course with their usual sign-in.',
    [['Open Course Studio', new moodle_url('/local/lightyears/studio.php'), true],
     ['Back to course', new moodle_url('/course/view.php', ['id' => $course->id]), false]]);

if ($error !== '') {
    echo html_writer::div(s($error), 'alert alert-warning', ['role' => 'alert']);
} else if (!$studiocourses) {
    echo ly_ui_empty('No published studio courses yet',
        'Open Course Studio, build your lessons and publish the course. It will then appear here.',
        new moodle_url('/local/lightyears/studio.php'), 'Open Course Studio');
} else {
    echo ly_ui_section('Your published studio courses', 'Choose the section where the activity should appear.');
    echo html_writer::start_div('ly-work-grid');
    foreach ($studiocourses as $id => $item) {
        $title = s($item['title']);
        $meta = html_writer::span(s((int)($item['lessons'] ?? 0) . ' lessons')) . html_writer::span(s('Version ' . (int)($item['version'] ?? 1)));
        if (isset($linked[$id])) {
            $action = ly_ui_badge('Already in this course', 'ok') . ' ' .
                html_writer::link($linked[$id]->url, 'View activity', ['class' => 'ly-btn ly-btn-outline ly-btn-sm']);
        } else {
            $selectid = 'ly-section-' . $id;
            $action = html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'ly-filter mb-0']) .
                html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]) .
                html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'add', 'value' => $id]) .
                html_writer::label('Section' . html_writer::select($sections, 'section', 0, false,
                    ['id' => $selectid, 'class' => 'custom-select']), $selectid) .
                html_writer::tag('button', 'Add to course', ['type' => 'submit', 'class' => 'ly-btn ly-btn-primary ly-btn-sm',
                    'aria-label' => 'Add ' . $item['title'] . ' to this course']) .
                html_writer::end_tag('form');
        }
        echo html_writer::tag('article',
            html_writer::span('COURSE STUDIO', 'ly-badge') .
            html_writer::tag('h4', $title) .
            (!empty($item['summary']) ? html_writer::tag('p', s($item['summary']), ['class' => 'ly-note']) : '') .
            html_writer::div($meta, 'ly-card-meta') .
            html_writer::div($action, 'ly-card-actions'),
            ['class' => 'ly-work-card']);
    }
    echo html_writer::end_div();
}
echo $OUTPUT->footer();
