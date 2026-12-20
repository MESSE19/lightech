<?php
require_once(__DIR__.'/../../config.php');
require_once(__DIR__.'/registerlib.php');
require_once(__DIR__.'/sourcelib.php');
require_once($CFG->dirroot.'/mod/assign/locallib.php');
$course = get_course(required_param('courseid', PARAM_INT));
require_login($course);
$modinfo = get_fast_modinfo($course);
$modules = [];
foreach ($modinfo->get_instances_of('assign') as $cm) {
    if ($cm->uservisible && has_capability('mod/assign:grade', $cm->context)) {
        $modules[$cm->id] = $cm;
    }
}
$url = ly_url('paperocr', ['courseid'=>$course->id]);
ly_page($url, 'Read papers and mark · '.$course->fullname, context_course::instance($course->id));
header('Cache-Control: private, no-store');
$cmid = optional_param('cmid',0,PARAM_INT);
$uid = optional_param('student',0,PARAM_INT);
$cm = $cmid ? ($modules[$cmid] ?? null) : null;
if ($cmid && !$cm) {ly_error('Choose an assignment you can mark.');}
$options = $files = [];
$text = $status = '';
if ($cm) {
    $assign = new assign($cm->context,$cm,$course);
    $instance = $assign->get_instance();
    $groupids = [0];
    if (groups_get_activity_groupmode($cm) == SEPARATEGROUPS && !has_capability('moodle/site:accessallgroups',$cm->context)) {
        $groupids = array_keys(groups_get_activity_allowed_groups($cm));
    }
    foreach ($groupids as $group) {
        foreach ($assign->list_participants($group,false) as $u) {
            if (!$assign->can_view_submission($u->id)) {continue;}
            $options[$u->id] = $instance->blindmarking ? 'Participant '.$assign->get_uniqueid_for_user($u->id) : fullname($u);
        }
    }
    $fs = get_file_storage();
    if ($uid) {
        if (!isset($options[$uid])) {ly_error('This submission is unavailable.');}
        $sub = $instance->teamsubmission ? $assign->get_group_submission($uid,0,false) : $assign->get_user_submission($uid,false);
        if ($sub && (!$instance->teamsubmission || $assign->can_view_group_submission($sub->groupid))) {
            $files = $fs->get_area_files($cm->context->id,'assignsubmission_file','submission_files',$sub->id,'filename',false);
        }
    } else {
        $files = $fs->get_area_files($cm->context->id,'mod_assign','introattachment',0,'filename',false);
    }
    $eligible = [];
    foreach ($files as $f) {
        if (in_array($f->get_mimetype(),['application/pdf','image/jpeg','image/png'],true) && $f->get_filesize()<=5242880) {
            $eligible[$f->get_id()]=$f;
        }
    }
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        ly_post();
        $file = $eligible[required_param('fileid',PARAM_INT)] ?? null;
        if (!$file) {ly_error('Choose one of the files shown for this assignment.');}
        $dir=make_temp_directory('local_lightyears/'.bin2hex(random_bytes(16)));
        try {
            $file->copy_content_to($dir.'/source');
            [$text,$status]=lightyears_extract_source($dir.'/source',required_param('firstpage',PARAM_INT),$dir);
        } catch (RuntimeException $e) {$status=$e->getMessage();}
        finally {remove_dir($dir);}
    }
}
echo $OUTPUT->header();
if (!$modules) {echo '<p>No assignments available to mark. Add a file-submission assignment to this subject first.</p>';}
else {
    echo '<form method="get"><input type="hidden" name="courseid" value="'.$course->id.'"><label for="menucmid">Subject assignment</label> ';
    echo html_writer::select(array_map(fn($m)=>$m->name,$modules),'cmid',$cmid,false);
    echo ' <button class="btn btn-outline-primary">Open assignment</button></form>';
}
if ($cm) {
    echo '<form method="get" class="my-3"><input type="hidden" name="courseid" value="'.$course->id.'"><input type="hidden" name="cmid" value="'.$cmid.'">';
    echo '<label for="menustudent">Paper to read</label> '.html_writer::select([0=>'Teacher question paper']+$options,'student',$uid,false);
    echo ' <button class="btn btn-outline-primary">Show attached files</button></form>';
    $params=['courseid'=>$course->id,'cmid'=>$cmid,'student'=>$uid];
    if ($eligible) {
        $names=[]; foreach ($eligible as $fid=>$f) {$names[$fid]=$f->get_filename();}
        echo ly_form(ly_url('paperocr',$params),'read','Read selected pages',
            '<label for="menufileid">File</label> '.html_writer::select($names,'fileid',optional_param('fileid',0,PARAM_INT),false).
            '<label class="mx-2">First PDF page <input type="number" min="1" required name="firstpage" value="'.optional_param('firstpage',1,PARAM_INT).'"></label>');
    } else {echo '<p>No PDF, JPG or PNG up to 5 MB attached here.</p>';}
    if ($status) {echo '<p>'.s($status).'</p>';}
    if ($text) {echo '<h3>Recognised text</h3><p>Check the original for handwriting, numbers and diagrams before marking.</p><pre style="white-space:pre-wrap">'.s($text).'</pre>';}
    if ($uid) {echo html_writer::link(new moodle_url('/mod/assign/view.php',['id'=>$cmid,'action'=>'grader','userid'=>$uid]),'Open original submission and enter grade',['class'=>'btn btn-primary']);}
}
echo $OUTPUT->footer();

