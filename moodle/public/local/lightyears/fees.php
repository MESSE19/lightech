<?php
require_once(__DIR__.'/../../config.php');
require_once(__DIR__.'/registerlib.php');
require_login();
[$class,$school]=ly_class(required_param('id',PARAM_INT));
if (!ly_manager($school)) {ly_error('School manager access required.');}
$url=ly_url('fees',['id'=>$class->id]);
ly_page($url,$class->name.' · School fees',context_coursecat::instance($class->id));
$roster=ly_roster(ly_cohort($class->idnumber));
if (optional_param('action','',PARAM_ALPHA)==='save') {
    ly_post();
    $student=required_param('student',PARAM_INT);
    if ($student!==0 && !isset($roster[$student])) {ly_error('Select a current class member.');}
    $period=trim(required_param('period',PARAM_TEXT));
    $currency=strtoupper(trim(required_param('currency',PARAM_RAW_TRIMMED)));
    $amount=required_param('amount',PARAM_RAW_TRIMMED);
    $details=trim(required_param('details',PARAM_TEXT));
    if (!$period || core_text::strlen($period)>80 || !preg_match('/^[A-Z]{3}$/D',$currency) ||
        !preg_match('/^-?[0-9]{1,12}(\.[0-9]{1,2})?$/D',$amount) || (!$student && str_starts_with($amount,'-'))) {ly_error('Check the term, currency and amount.');}
    $key=['classid'=>$class->id,'studentid'=>$student,'period'=>$period,'currency'=>$currency];
    $lock=\core\lock\lock_config::get_lock_factory('local_lightyears')->get_lock('fees-'.sha1(json_encode($key)),5);
    if (!$lock) {ly_error('Please retry saving the fee.');}
    try {
        $row=(object)($key+['amount'=>$amount,'details'=>$details,'modified'=>time()]);
        $id=$DB->get_field('local_lightyears_fee','id',$key);
        if ($id) {$row->id=$id;$DB->update_record('local_lightyears_fee',$row);} else {$DB->insert_record('local_lightyears_fee',$row);}
    } finally {$lock->release();}
    redirect($url);
}
echo $OUTPUT->header();
$options=[0=>'Whole class · fee structure'];
foreach ($roster as $s) {$options[$s->id]=fullname($s);}
echo '<div class="card card-body" style="max-width:42rem"><p>Choose the whole class to publish the term fee and its breakdown. Choose a student to enter their current outstanding balance. A negative balance records a credit.</p>';
echo ly_form($url,'save','Save fee record',html_writer::label('Applies to','menustudent').html_writer::select($options,'student',0,false).
    ly_field('period','Academic year and term, e.g. 2027 Term 1','text',80).ly_field('currency','Currency code, e.g. USD','text',3).
    ly_field('amount','Amount').ly_field('details','Breakdown or balance note','text',500));
echo '</div><h2 class="mt-4">Recorded fees and balances</h2>';
foreach ($DB->get_records('local_lightyears_fee',['classid'=>$class->id],'period DESC, studentid') as $r) {
    $who=$r->studentid?(isset($roster[$r->studentid])?fullname($roster[$r->studentid]):'Former class member'):'Class fee';
    echo '<p>'.s($who.' · '.$r->period.' · '.$r->currency.' '.$r->amount.' · '.$r->details).'</p>';
}
echo $OUTPUT->footer();
