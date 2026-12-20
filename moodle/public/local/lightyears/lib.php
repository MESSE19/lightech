<?php
defined('MOODLE_INTERNAL') || die();
function local_lightyears_extend_navigation(global_navigation $navigation): void {
    if (isloggedin() && !isguestuser()) {
        require_once(__DIR__ . '/portals.php');
        require_once(__DIR__ . '/uilib.php');
        static $roles = null;
        $roles ??= ly_user_roles();
        $navigation->add('Start here', new moodle_url('/local/lightyears/start.php'));
        if ($roles['teacher']) {
            $navigation->add('Teacher workspace', new moodle_url('/local/lightyears/hub.php'));
        }
        if ($roles['learn']) {
            $navigation->add('Student portal', new moodle_url('/local/lightyears/student.php'));
        }
        if ($roles['family']) {
            $navigation->add('Family', new moodle_url('/local/lightyears/family.php'));
        }
        if ($roles['academy']) {
            $navigation->add('Teacher academy', new moodle_url('/local/lightyears/academy.php'));
        }
        if ($roles['director']) {
            $navigation->add('Director', new moodle_url('/local/lightyears/director.php'));
        }
        $navigation->add('Digital library', ly_portal_url('library'));
        $navigation->add(get_string('schools', 'local_lightyears'), new moodle_url('/local/lightyears/'));
    }
}
