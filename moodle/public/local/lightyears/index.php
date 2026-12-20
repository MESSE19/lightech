<?php
require_once(__DIR__ . '/../../config.php');
require_login();
require_once(__DIR__ . '/portals.php');
$PAGE->set_context(context_system::instance());
$PAGE->set_url('/local/lightyears/');
$PAGE->set_pagelayout('standard');
$title = get_string('pluginname', 'local_lightyears');
$PAGE->set_title($title);
$PAGE->set_heading($title);
$schools = [];
foreach (['foundation-college', 'eastview-high-school', 'premier-high-school', 'johnson-academy'] as $slug) {
    $id = $DB->get_field('course_categories', 'id', ['idnumber' => 'lightyears-' . $slug]);
    if ($id && ($category = core_course_category::get($id, IGNORE_MISSING))) {
        $schools[] = [
            'name' => $category->get_formatted_name(),
            'url' => (new moodle_url('/local/lightyears/school.php', ['id' => $id]))->out(false),
            'crest' => $OUTPUT->image_url($slug, 'local_lightyears')->out(false),
        ];
    }
}
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_lightyears/directory', ['schools' => $schools]);
echo $OUTPUT->render_from_template('local_lightyears/portalbuttons', ['portalbuttons' => ly_portal_buttons()]);
$englishid=$DB->get_field('course','id',['idnumber'=>'LY-ENGLISH-WRITING']);
if (is_siteadmin() || has_capability('local/lightyears:englishresources',context_system::instance()) ||
    ($englishid && is_enrolled(context_course::instance($englishid),null,'mod/assign:grade',true))) {
    echo html_writer::link(new moodle_url('/local/lightyears/marking.php'),'English teacher workshop',['class'=>'btn btn-outline-primary mt-3']);
}
if (is_siteadmin()) {
    echo html_writer::link(new moodle_url('/local/lightyears/marking.php',['view'=>'research']),'Developmental marking research',['class'=>'btn btn-outline-primary mt-3']);
}
echo $OUTPUT->footer();





