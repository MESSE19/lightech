<?php
defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/cohort/lib.php');

function lightyears_school_ids(): array {
    return ['foundation-college', 'eastview-high-school', 'premier-high-school', 'johnson-academy'];
}

function lightyears_category($parent, string $key, string $name) {
    global $DB;
    $id = $DB->get_field('course_categories', 'id', ['idnumber' => $key]);
    if ($id) {
        $category = core_course_category::get($id, MUST_EXIST, true);
        if ((int)$category->parent !== (int)$parent->id) {
            throw new moodle_exception('invalidrecord', 'error');
        }
        return $category;
    }
    return core_course_category::create(['parent' => $parent->id, 'name' => $name, 'idnumber' => $key]);
}

function lightyears_class($form, string $key, string $name) {
    global $DB;
    $class = lightyears_category($form, $key, $name);
    $context = context_coursecat::instance($class->id);
    if (!$DB->record_exists('cohort', ['idnumber' => $key, 'contextid' => $context->id])) {
        cohort_add_cohort((object)['contextid' => $context->id, 'idnumber' => $key, 'name' => $name,
            'description' => '', 'descriptionformat' => FORMAT_PLAIN, 'visible' => 0]);
    }
    return $class;
}

function lightyears_create_course($category, string $name, string $prize, $cohort, bool $subject, $teacher): stdClass {
    global $DB;
    $student = $DB->get_record('role', ['shortname' => 'student'], '*', MUST_EXIST);
    $method = $subject ? 'cohort' : 'self';
    if (!enrol_is_enabled($method) || !enrol_is_enabled('manual')) {
        throw new moodle_exception('enrolmentdisabled', 'local_lightyears', '', $method);
    }
    $course = create_course((object)['category' => $category->id, 'fullname' => $name,
        'shortname' => 'LY-' . $category->id . '-' . bin2hex(random_bytes(4)),
        'summary' => $prize === '' ? '' : 'Prize: ' . s($prize), 'summaryformat' => FORMAT_HTML]);
    $manual = null;
    foreach (enrol_get_instances($course->id, false) as $instance) {
        if ($instance->enrol === 'manual') {
            $manual = $instance;
        } else {
            enrol_get_plugin($instance->enrol)->delete_instance($instance);
        }
    }
    $plugin = enrol_get_plugin($method);
    $fields = $plugin->get_instance_defaults();
    $fields['roleid'] = $student->id;
    $fields['status'] = ENROL_INSTANCE_ENABLED;
    $fields[$subject ? 'customint1' : 'customint5'] = $cohort->id;
    if (!$subject) {
        $fields['customint6'] = 1;
        $fields['password'] = '';
    }
    $plugin->add_instance($course, $fields);
    if ($teacher) {
        $plugin = enrol_get_plugin('manual');
        if (!$manual) {
            $instanceid = $plugin->add_instance($course, ['status' => ENROL_INSTANCE_ENABLED]);
            $manual = $DB->get_record('enrol', ['id' => $instanceid], '*', MUST_EXIST);
        }
        $role = $DB->get_record('role', ['shortname' => 'editingteacher'], '*', MUST_EXIST);
        $plugin->update_status($manual, ENROL_INSTANCE_ENABLED);
        $plugin->enrol_user($manual, $teacher->id, $role->id);
    }
    return $course;
}
