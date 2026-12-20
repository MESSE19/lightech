<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/schoollib.php');
require_login();
$id = required_param('id', PARAM_INT);
$school = core_course_category::get($id);
if (!in_array($school->idnumber, array_map(fn($s) => 'lightyears-' . $s, lightyears_school_ids()), true)) {
    throw new moodle_exception('invalidrecord', 'error');
}
$ctx = context_coursecat::instance($id);
$url = new moodle_url('/local/lightyears/school.php', ['id' => $id]);
$PAGE->set_url($url);
$PAGE->set_context($ctx);
$PAGE->set_pagelayout('standard');
$PAGE->set_title($school->get_formatted_name());
$PAGE->set_heading($school->get_formatted_name());
$PAGE->navbar->add('Schools', new moodle_url('/local/lightyears/'));
$PAGE->navbar->add($school->get_formatted_name());
$manage = has_capability('moodle/category:manage', $ctx) && has_capability('moodle/role:assign', $ctx);
$staffcohort = $DB->get_record('cohort', ['contextid' => $ctx->id, 'idnumber' => $school->idnumber . '-staff'], '*', MUST_EXIST);
$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '') {
    require_sesskey();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new moodle_exception('invalidrequest', 'error');
    }
    $target = core_course_category::get(required_param('target', PARAM_INT));
    $parts = explode('/', trim($target->path, '/'));
    $class = count($parts) === 3 && (int)$parts[0] === $id &&
        preg_match('/^' . preg_quote($school->idnumber, '/') . '-form-([1-6])-class-[a-z0-9]+$/D', $target->idnumber, $m);
    $form = count($parts) === 2 && (int)$target->parent === $id &&
        preg_match('/^' . preg_quote($school->idnumber, '/') . '-form-([1-6])$/D', $target->idnumber, $f);
    $optional = (int)$target->parent === $id &&
        in_array($target->idnumber, [$school->idnumber . '-voluntary', $school->idnumber . '-competitions'], true);
    $tc = context_coursecat::instance($target->id);
    if (!$manage && !(in_array($action, ['rename', 'mysubject'], true) && $class && has_capability('local/lightyears:nameclass', $tc))) {
        throw new moodle_exception('nopermissions', 'error', '', 'Manage this class');
    }
    $name = trim(optional_param('name', '', PARAM_TEXT));
    $prize = trim(optional_param('prize', '', PARAM_TEXT));
    $teacher = $action === 'mysubject' ? $USER : null;
    if (in_array($action, ['teacher', 'subject'], true)) {
        $username = trim(required_param('username', PARAM_USERNAME));
        $teacher = $DB->get_record('user', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id,
            'deleted' => 0, 'suspended' => 0]);
        if (!$teacher || !cohort_is_member($staffcohort->id, $teacher->id)) {
            throw new moodle_exception('staffonly', 'local_lightyears');
        }
    }
    $tx = $DB->start_delegated_transaction();
    if ($class && $action === 'teacher') {
        $role = $DB->get_record('role', ['shortname' => 'lightyearsclass'], '*', MUST_EXIST);
        role_assign($role->id, $teacher->id, $tc->id);
    } else if ($name !== '' && core_text::strlen($name) <= 100) {
        if ($class && $action === 'rename') {
            $label = 'Form ' . $m[1] . ' ' . $name;
            $target->update(['name' => $label]);
            $cohort = $DB->get_record('cohort', ['idnumber' => $target->idnumber, 'contextid' => $tc->id], '*', MUST_EXIST);
            $cohort->name = $label;
            cohort_update_cohort($cohort);
        } else if ($form && $action === 'stream') {
            lightyears_class($target, $target->idnumber . '-class-' . bin2hex(random_bytes(5)), 'Form ' . $f[1] . ' ' . $name);
        } else if ($class && in_array($action, ['subject', 'mysubject'], true)) {
            $cohort = $DB->get_record('cohort', ['idnumber' => $target->idnumber, 'contextid' => $tc->id], '*', MUST_EXIST);
            $createdcourse = lightyears_create_course($target, $name, '', $cohort, true, $teacher);
        } else if ($optional && $action === 'activity' && ($target->idnumber !== $school->idnumber . '-competitions' || $prize !== '')) {
            $cohort = $DB->get_record('cohort', ['idnumber' => $school->idnumber . '-students', 'contextid' => $ctx->id], '*', MUST_EXIST);
            $createdcourse = lightyears_create_course($target, $name, $prize, $cohort, false, null);
        } else {
            throw new moodle_exception('invalidentry', 'local_lightyears');
        }
    } else {
        throw new moodle_exception('invalidentry', 'local_lightyears');
    }
    $tx->allow_commit();
    if ($action === 'mysubject') {redirect(new moodle_url('/course/view.php', ['id' => $createdcourse->id]));}
    redirect($url);
}

function lightyears_control($url, $category, $action, $caption, $fields) {
    $html = html_writer::start_tag('details', ['class' => 'mb-2']) . html_writer::tag('summary', $caption);
    $html .= html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'my-2']);
    foreach (['id' => $url->get_param('id'), 'sesskey' => sesskey(), 'target' => $category->id, 'action' => $action] as $key => $value) {
        $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $key, 'value' => $value]);
    }
    foreach ($fields as $key => $label) {
        $fieldid = $action . '-' . $category->id . '-' . $key;
        $html .= html_writer::label($label, $fieldid) . html_writer::empty_tag('input', ['type' => 'text',
            'required' => 'required', 'class' => 'form-control mb-2', 'id' => $fieldid, 'name' => $key, 'maxlength' => 100]);
    }
    return $html . html_writer::tag('button', $caption, ['class' => 'btn btn-primary', 'type' => 'submit']) . '</form></details>';
}
echo $OUTPUT->header();
if ($manage) {
    echo html_writer::link(new moodle_url('/cohort/index.php', ['contextid' => $ctx->id]), 'Manage school staff and student cohorts', ['class' => 'btn btn-outline-primary mb-3']);
    if (is_siteadmin()) {
        echo html_writer::link(new moodle_url('/admin/roles/assign.php', ['contextid' => $ctx->id]), 'Assign school manager', ['class' => 'btn btn-outline-primary mb-3 ms-2']);
    }
}
foreach ($school->get_children() as $section) {
    echo html_writer::start_tag('section', ['class' => 'card card-body mb-3']);
    echo $OUTPUT->heading($section->get_formatted_name(), 2, 'h4');
    if (preg_match('/-form-[1-6]$/D', $section->idnumber)) {
        foreach ($section->get_children() as $stream) {
            $streamctx = context_coursecat::instance($stream->id);
            echo html_writer::tag('h3', html_writer::link(new moodle_url('/course/index.php', ['categoryid' => $stream->id]), $stream->get_formatted_name()), ['class' => 'h5']);
            if (has_capability('local/lightyears:nameclass', $streamctx)) {
                echo html_writer::link(new moodle_url('/local/lightyears/admissions.php',['id'=>$stream->id]),'Registration and invitations',['class'=>'btn btn-outline-primary mb-2']);
                echo lightyears_control($url, $stream, 'mysubject', 'Create a course I teach', ['name' => 'Course or subject name']);
                echo lightyears_control($url, $stream, 'rename', 'Name this class', ['name' => 'Class name, e.g. Apple or A']);
            }
            if ($manage) {
                echo lightyears_control($url, $stream, 'teacher', 'Assign class teacher', ['username' => 'School staff username']);
                echo lightyears_control($url, $stream, 'subject', 'Add subject', ['name' => 'Subject name', 'username' => 'Subject teacher username']);
                echo html_writer::link(new moodle_url('/cohort/index.php', ['contextid' => $streamctx->id]), 'Manage class roster', ['class' => 'd-block mb-3']);
            }
        }
        if ($manage) {
            echo lightyears_control($url, $section, 'stream', 'Add another class', ['name' => 'Class name']);
        }
    } else {
        echo html_writer::link(new moodle_url('/course/index.php', ['categoryid' => $section->id]), 'Browse ' . $section->get_formatted_name(), ['class' => 'mb-2']);
        if ($manage && in_array($section->idnumber, [$school->idnumber . '-competitions', $school->idnumber . '-voluntary'], true)) {
            $competition = $section->idnumber === $school->idnumber . '-competitions';
            echo lightyears_control($url, $section, 'activity', $competition ? 'Create competition' : 'Create voluntary course',
                $competition ? ['name' => 'Competition title', 'prize' => 'Prize offered'] : ['name' => 'Course title']);
        }
    }
    echo html_writer::end_tag('section');
}
echo $OUTPUT->footer();


