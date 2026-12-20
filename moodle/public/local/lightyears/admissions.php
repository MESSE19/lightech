<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/registerlib.php');
require_login();
[$class, $school] = ly_class(required_param('id', PARAM_INT));
$ctx = context_coursecat::instance($class->id);
require_capability('local/lightyears:nameclass', $ctx);
$manage = ly_manager($school);
$url = ly_url('admissions', ['id' => $class->id]);
ly_page($url, $class->name . ' · Registration', $ctx);
$action = optional_param('action', '', PARAM_ALPHA);
$link = null;
if ($action) {
    ly_post();
    if ($action === 'export' || ($manage && $action === 'staffexport')) {
        ly_export($class, $school, $action === 'staffexport');
    }
    if ($action === 'revoke') {
        $r = $DB->get_record('local_lightyears_invite', ['id' => required_param('invite', PARAM_INT), 'classid' => $class->id], '*', MUST_EXIST);
        if (!$manage && $r->kind !== 'student') {ly_error('School manager access required.');}
        $DB->set_field('local_lightyears_invite', 'revoked', 1, ['id' => $r->id]);
        redirect($url);
    }
    if ($action === 'capacity') {
        $limit = required_param('limit', PARAM_INT);
        if ($limit < 1) {ly_error('Enter a positive class size.');}
        set_config('capacity_'.$class->id, $limit, 'local_lightyears');
        redirect($url);
    }
    if ($action !== 'student' && !($manage && in_array($action, ['teacher','staff','parent'], true))) {
        ly_error('School manager access required.');
    }
    $email = core_text::strtolower(trim(required_param('email', PARAM_RAW_TRIMMED)));
    if (!validate_email($email) || strlen($email) > 100) {ly_error('Enter a valid email address.');}
    $key = null;
    if ($action === 'student') {
        $number = strtoupper(trim(required_param('number', PARAM_RAW_TRIMMED)));
        if (!preg_match('/^[A-Z0-9][A-Z0-9\/-]{0,39}$/D', $number)) {ly_error('Use the school admission number: letters, digits, slashes or hyphens.');}
        $key = hash('sha256', $school->id . ':' . $number);
        if ($DB->record_exists_select('local_lightyears_invite','admissionkey=? AND userid>0 AND email<>?',[$key,$email])) {
            ly_error('This admission number already has an account. Use its existing email.');
        }
    }
    $child = $action === 'parent' ? required_param('child', PARAM_INT) : 0;
    if ($action === 'parent' && !cohort_is_member(ly_cohort($class->idnumber), $child)) {ly_error('Select a student from this class.');}
    $token = bin2hex(random_bytes(32));
    $DB->insert_record('local_lightyears_invite', (object)['classid'=>$class->id,'kind'=>$action,'email'=>$email,
        'admissionkey'=>$key,'digest'=>hash('sha256',$token),'expires'=>time()+7*DAYSECS,'childid'=>$child,'userid'=>0,'issuer'=>$USER->id,'revoked'=>0]);
    $link = ly_url('register', ['code'=>$token]);
}
echo $OUTPUT->header();
echo html_writer::link(ly_url('school',['id'=>$school->id]), '← ' . s($school->name));
if ($link) {
    echo '<div class="alert alert-success mt-3"><strong>Invitation ready</strong><p>Share this single-use link privately with the intended recipient. It expires in seven days.</p><input aria-label="Invitation link" class="form-control" readonly value="' . $link->out() . '"></div>';
}
echo '<div class="row mt-4"><section class="col-lg-6"><h2>Invite a student</h2>';
echo ly_form($url,'student','Create student invitation',ly_field('number','School admission number','text',40).ly_field('email','Student email','email'));
$capacity = get_config('local_lightyears','capacity_'.$class->id);
echo '<h2>Student account limit</h2><p>Current class size limit: '.($capacity ? (int)$capacity : 'unset').'. Existing students keep access.</p>';
echo ly_form($url,'capacity','Save class limit',ly_field('limit','Maximum registered students','number'));
echo '<h2>Class register</h2>';
echo ly_form($url,'export','Download student CSV','');
if ($manage) {
    echo ly_form($url,'staffexport','Download school staff CSV','');
}
echo '</section><section class="col-lg-6">';
$rename = new moodle_url('/local/lightyears/school.php',['id'=>$school->id]);
echo '<h2>Class name</h2>' . ly_form($rename,'rename','Save class name',
    '<input type="hidden" name="target" value="' . (int)$class->id . '">' . ly_field('name','Name after the form number, e.g. Guava'));
if ($manage) {
    echo '<h2>Invite a class teacher</h2>' . ly_form($url,'teacher','Create teacher invitation',ly_field('email','Staff email','email'));
    echo ly_form($url,'staff','Create staff invitation',ly_field('email','Other school staff email','email'));
    $options = [];
    foreach (ly_roster(ly_cohort($class->idnumber)) as $student) {$options[$student->id] = fullname($student);}
    if ($options) {
        echo html_writer::link(ly_url('transfer', ['id' => $class->id]), 'Promote or transfer a student',
            ['class' => 'btn btn-outline-primary mb-3']);
        echo '<h2>Link a parent</h2><p>Confirm the guardian relationship with school records before sharing the link.</p>' .
        ly_form($url,'parent','Create parent invitation',html_writer::label('Student','menuchild') . html_writer::select($options,'child','','Choose student') . ly_field('email','Parent email','email'));
    }
    echo html_writer::link(ly_url('fees',['id'=>$class->id]), 'Manage fee structure and balances');
}
echo '</section></div><h2>Invitations</h2>';
$rows=$DB->get_records('local_lightyears_invite',['classid'=>$class->id,'revoked'=>0],'id DESC');
foreach ($rows as $r) {
    if (!$manage && $r->kind !== 'student') {continue;}
    if ($r->userid && $r->kind !== 'parent') {continue;}
    if (!$r->userid && $r->expires < time()) {continue;}
    echo '<p>' . s(ucfirst($r->kind).' · '.$r->email.($r->userid?' · Linked':' · Pending')) . '</p>' .
        ly_form($url,'revoke',$r->userid?'Remove parent access':'Cancel invitation','<input type="hidden" name="invite" value="'.(int)$r->id.'">');
}
echo $OUTPUT->footer();

