<?php
defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/schoollib.php');
require_once(__DIR__ . '/portals.php');
$campuses = [];
foreach (lightyears_school_ids() as $slug) {
    $record = $DB->get_record('course_categories', ['idnumber' => 'lightyears-' . $slug], 'id,name,visible');
    if ($record && $record->visible) {
        $campuses[] = [
            'name' => $record->name,
            'crest' => $OUTPUT->image_url($slug, 'local_lightyears')->out(false),
            'url' => (new moodle_url('/local/lightyears/school.php', ['id' => $record->id]))->out(false),
        ];
    }
}
echo $OUTPUT->render_from_template('local_lightyears/welcome', [
    'schools' => $campuses,
    'welcomeurl' => (new moodle_url(isloggedin() && !isguestuser() ? '/my/' : '/login/index.php'))->out(false),
    'welcomelabel' => isloggedin() && !isguestuser() ? 'My dashboard' : 'Sign in',
    'registerurl' => (new moodle_url('/local/lightyears/register.php'))->out(false),
    'schoolurl' => (new moodle_url('/local/lightyears/'))->out(false),
    'portalbuttons' => ly_portal_buttons(),
]);
