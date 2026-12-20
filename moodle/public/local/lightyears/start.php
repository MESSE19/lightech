<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/portals.php');
require_once(__DIR__ . '/uilib.php');
require_login();
$system = context_system::instance();
$PAGE->set_context($system);
$PAGE->set_url(new moodle_url('/local/lightyears/start.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title('Start here');
$PAGE->set_heading('Start here');

$roles = ly_user_roles();
$mine = array_keys(array_filter($roles));

// A person with exactly one portal can go straight there, but only when they ask for it (?go=1),
// so the start page never becomes a redirect loop for people who bookmarked it.
if (count($mine) === 1 && optional_param('go', 0, PARAM_BOOL)) {
    redirect(ly_portal_url($mine[0]));
}

$hour = (int)userdate(time(), '%H');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$lead = $mine ? 'Choose where to begin. Your portals are listed first.'
    : 'Your account is not linked to a class, child or teaching course yet. Use registration or contact your school office.';

$actions = [['My courses', new moodle_url('/my/courses.php'), true]];
if (!$mine) {
    $actions[] = ['Registration', new moodle_url('/local/lightyears/register.php'), false];
}

echo $OUTPUT->header();
echo html_writer::start_div('ly-start-shell');
echo ly_ui_banner('LightYears school portal', $greeting . ', ' . $USER->firstname, $lead, $actions);

if ($mine) {
    echo ly_ui_section('Your portals', 'Each portal shows only what your account is allowed to see.');
    echo $OUTPUT->render_from_template('local_lightyears/portalbuttons', ['portalbuttons' => ly_portal_buttons($roles)]);
} else {
    echo ly_ui_empty('Nothing linked yet', 'Ask your teacher for a class invitation, or ask the school office for a parent invitation.',
        new moodle_url('/local/lightyears/register.php'), 'Open registration');
}

echo ly_ui_section('More places', '');
$more = [
    ['School directory', 'Find your school, classes and school services.', new moodle_url('/local/lightyears/')],
    ['Calendar', 'Due dates and school events in one list.', new moodle_url('/calendar/view.php', ['view' => 'upcoming'])],
    ['Messages', 'Read messages from teachers and the school.', new moodle_url('/message/index.php')],
];
echo '<ul class="ly-portal-list">';
foreach ($more as [$label, $text, $link]) {
    echo html_writer::tag('li', html_writer::link($link,
        html_writer::span(s($label), 'ly-portal-name') . html_writer::span(s($text), 'ly-portal-desc') .
        html_writer::span('Open →', 'ly-portal-go', ['aria-hidden' => 'true']),
        ['class' => 'ly-portal-card ly-role-library']));
}
echo '</ul>';

echo html_writer::tag('section',
    html_writer::div(html_writer::tag('strong', 'Need help?') .
        html_writer::span('Teachers use Teacher. Learners use Student. Parents and guardians use Family.')) .
    html_writer::link(new moodle_url('/local/lightyears/zimsoft.php'), 'Ask Zimsoft'),
    ['class' => 'ly-help-strip', 'aria-label' => 'Help']);
echo html_writer::end_div();
echo $OUTPUT->footer();
