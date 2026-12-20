<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/registerlib.php');
require_once($CFG->dirroot . '/user/lib.php');
$code = optional_param('code', '', PARAM_ALPHANUM);
$url = ly_url('register', $code ? ['code'=>$code] : []);
ly_page($url,'School registration', context_system::instance());
header('Referrer-Policy: no-referrer');
header('Cache-Control: private, no-store');
if (optional_param('action','',PARAM_ALPHA)==='find') {
    ly_post();
    $entry=trim(required_param('invitation',PARAM_RAW_TRIMMED));
    if (str_starts_with($entry,$CFG->wwwroot.'/local/lightyears/register.php?')) {
        parse_str((string)parse_url($entry,PHP_URL_QUERY),$query);
        $entry=$query['code']??'';
    }
    if (!is_string($entry) || !preg_match('/^[a-f0-9]{64}$/D',$entry)) {ly_error('Paste the complete invitation link or code from your teacher.');}
    redirect(ly_url('register',['code'=>$entry]));
}
$invite = $code && strlen($code) === 64 ? $DB->get_record('local_lightyears_invite',['digest'=>hash('sha256',$code)]) : false;
$valid = $invite && !$invite->revoked && !$invite->userid && $invite->expires >= time();
if ($valid) {
    [$class,$school]=ly_class($invite->classid);
    $existing=$DB->record_exists('user',['email'=>$invite->email,'deleted'=>0]);
    $signed=isloggedin() && !isguestuser();
    $matches=$signed && !strcasecmp($USER->email,$invite->email);
    if (optional_param('action','',PARAM_ALPHA)==='join') {
        ly_post();
        $lock=\core\lock\lock_config::get_lock_factory('local_lightyears')->get_lock('register-'.hash('sha256',$invite->email),5);
        if (!$lock) {ly_error('Please retry registration.');}
        $schoollock=null;
        try {
            if ($invite->kind==='student') {
                $schoollock=\core\lock\lock_config::get_lock_factory('local_lightyears')->get_lock('student-admissions-'.$school->id,10);
                if (!$schoollock) {ly_error('Registration is busy. Please try again.');}
            }
            $tx=$DB->start_delegated_transaction();
            $invite=$DB->get_record('local_lightyears_invite',['id'=>$invite->id,'revoked'=>0,'userid'=>0],'*',MUST_EXIST);
            if ($invite->expires<time()) {ly_error('This invitation has expired.');}
            if ($invite->kind==='parent' && !cohort_is_member(ly_cohort($class->idnumber),$invite->childid)) {ly_error('The student has changed classes. Request an updated invitation.');}
            if ($invite->kind==='student') {
                $cohort=ly_cohort($class->idnumber);
                $capacity=(int)$DB->get_field('config_plugins','value',['plugin'=>'local_lightyears','name'=>'capacity_'.$class->id]);
                if ($capacity && !($matches && cohort_is_member($cohort,$USER->id)) &&
                    $DB->count_records('cohort_members',['cohortid'=>$cohort]) >= $capacity) {ly_error('This class has reached its registration limit. Contact your class teacher.');}
                if (!empty($invite->admissionkey)) {
                    $prior=$DB->get_fieldset_select('local_lightyears_invite','userid','admissionkey=? AND userid>0',[$invite->admissionkey]);
                    foreach ($prior as $owner) {
                        if (!$matches || $owner!=$USER->id) {ly_error('This student already has an account. Sign in with the existing account or contact the school office.');}
                    }
                }
            }
            if ($signed) {
                if (!$matches) {ly_error('Sign in using the invited email address.');}
                $uid=$USER->id;
            } else {
                if ($DB->record_exists('user',['email'=>$invite->email,'deleted'=>0])) {ly_error('Sign in to your existing account first.');}
                $first=trim(required_param('firstname',PARAM_NOTAGS));
                $last=trim(required_param('lastname',PARAM_NOTAGS));
                $password=required_param('password',PARAM_RAW);
                if (!$first || !$last || core_text::strlen($first)>100 || core_text::strlen($last)>100) {ly_error('Enter your first and last names.');}
                if (!check_password_policy($password,$reason)) {ly_error(strip_tags($reason));}
                $username=clean_param($invite->email,PARAM_USERNAME);
                if (!$username || $DB->record_exists('user',['mnethostid'=>$CFG->mnet_localhost_id,'username'=>$username])) {ly_error('Please ask your school to check your existing account.');}
                $uid=user_create_user((object)['firstname'=>$first,'lastname'=>$last,'email'=>$invite->email,'username'=>$username,'password'=>$password,
                    'auth'=>'manual','confirmed'=>1,'mnethostid'=>$CFG->mnet_localhost_id]);
            }
            if (in_array($invite->kind, ['teacher','staff'], true)) {
                cohort_add_member(ly_cohort($school->idnumber.'-staff'),$uid);
                if ($invite->kind==='teacher') {role_assign($DB->get_field('role','id',['shortname'=>'lightyearsclass'],MUST_EXIST),$uid,context_coursecat::instance($class->id)->id);}
            } else if ($invite->kind==='student') {
                cohort_add_member(ly_cohort($school->idnumber.'-students'),$uid);
                cohort_add_member(ly_cohort($class->idnumber),$uid);
            }
            if ($invite->kind !== 'parent') {
                require_once($CFG->libdir . '/csvlib.class.php');
                $account=$DB->get_record('user',['id'=>$uid],'*',MUST_EXIST);
                $csv=new csv_export_writer();
                $csv->add_data(['username','firstname','lastname','email','cohort1']);
                $group=$invite->kind==='student'?$class->idnumber:$school->idnumber.'-staff';
                $csv->add_data([$account->username,$account->firstname,$account->lastname,$account->email,$group]);
                get_file_storage()->create_file_from_string(['contextid'=>context_user::instance($uid)->id,'component'=>'local_lightyears',
                    'filearea'=>'registration','itemid'=>$invite->id,'filepath'=>'/','filename'=>'registration.csv'], $csv->print_csv_data(true));
            }
            $DB->set_field('local_lightyears_invite','userid',$uid,['id'=>$invite->id]);
            $tx->allow_commit();
        } finally {if ($schoollock) {$schoollock->release();} $lock->release();}
        $dest=$invite->kind==='parent'?ly_url('family'):($invite->kind==='teacher'?ly_url('admissions',['id'=>$class->id]):new moodle_url('/my/'));
        redirect($dest,'Registration complete. Sign in with your account to continue.');
    }
}
echo $OUTPUT->header();
echo '<div class="mx-auto card card-body shadow-sm p-4" style="max-width:38rem">';
if (!$valid) {
    echo '<h2>Join your school</h2><p>'.($code?'This invitation has expired, has been used, or was cancelled. ':'').'Students receive a private link from their class teacher. Staff and parents receive theirs from the school office.</p>';
    echo ly_form(ly_url('register'),'find','Continue registration',ly_field('invitation','Paste your invitation link or code','text',500));
    echo html_writer::link(new moodle_url('/login/index.php'),'Sign in to Moodle',['class'=>'btn btn-primary']);
} else {
    echo '<p>'.s($school->name).' · '.s($class->name).'</p><h2>'.s(ucfirst($invite->kind)).' registration</h2>';
    if (!$signed && !$existing) {
        echo '<p>Your login email is <strong>'.s($invite->email).'</strong>.</p>'.
            ly_form($url,'join','Create account',ly_field('firstname','First name').ly_field('lastname','Last name').ly_field('password','Choose a password','password',128));
    } else if ($matches) {
        echo ly_form($url,'join','Accept invitation','<p>'.s($invite->email).'</p>');
    } else {
        if (!$signed) {$SESSION->wantsurl=$url->out(false);}
        echo '<p>Use your existing account with the invited email address. After signing in, open your invitation again if needed.</p>';
        echo html_writer::link($signed?new moodle_url('/login/logout.php',['sesskey'=>sesskey()]):new moodle_url('/login/index.php'),$signed?'Sign out to switch account':'Sign in');
    }
}
echo '</div>'.$OUTPUT->footer();

