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

/** Serve evidence files only to people who may see that assessment. */
function local_lightyears_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    global $DB;
    require_login();
    if ($context->contextlevel !== CONTEXT_SYSTEM || $filearea !== 'evidence' || count($args) !== 2) {
        return false;
    }
    $evidence = $DB->get_record('local_lightyears_evidence', ['id' => (int)$args[0]], 'id, occasionid');
    $occasion = $evidence ? $DB->get_record('local_lightyears_occasion', ['id' => $evidence->occasionid]) : null;
    if (!$occasion || !\local_lightyears\competency::can_view($occasion)) {
        return false;
    }
    $file = get_file_storage()->get_file($context->id, 'local_lightyears', 'evidence', (int)$args[0], '/', $args[1]);
    if (!$file || $file->is_directory()) {
        return false;
    }
    send_stored_file($file, 0, 0, true, ['cacheability' => 'private'] + $options); // Always a download, never shown inline.
}
