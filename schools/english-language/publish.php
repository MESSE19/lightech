<?php
define('CLI_SCRIPT', true);
require '/var/www/html/config.php';
require_once($CFG->dirroot.'/course/lib.php');
require_once($CFG->dirroot.'/course/modlib.php');
require_once($CFG->libdir.'/gradelib.php');
\core\session\manager::set_user(get_admin());
$units=json_decode(file_get_contents(__DIR__.'/units.json'),false,512,JSON_THROW_ON_ERROR);
$lock=\core\lock\lock_config::get_lock_factory('local_lightyears')->get_lock('english-language-course',10);
if (!$lock) {throw new RuntimeException('Another import is running');}
try {
$tx=$DB->start_delegated_transaction();
$key='LY-ENGLISH-WRITING';
if ($c=$DB->get_record('course',['idnumber'=>$key])) {echo "Existing course $c->id\n"; exit;}
$cat=$DB->get_record('course_categories',['parent'=>0,'name'=>'English Language']);
if (!$cat) {$cat=core_course_category::create(['name'=>'English Language','idnumber'=>'lightyears-shared-english','parent'=>0]);}
$course=create_course((object)['fullname'=>'English Language: Storytelling, Grammar and Spelling','shortname'=>$key,'idnumber'=>$key,
'category'=>$cat->id,'format'=>'topics','visible'=>1,'startdate'=>time(),'enablecompletion'=>1,'showgrades'=>1,
'summary'=>'<p>Write a scene readers can picture, shape it into a coherent story, and edit it with confidence. Open to learners from every school, with no form or level prerequisite.</p>',
'summaryformat'=>FORMAT_HTML]);
$manual=false;
foreach (enrol_get_instances($course->id,false) as $instance) {
 if ($instance->enrol==='manual') {$manual=true;continue;}
 enrol_get_plugin($instance->enrol)->delete_instance($instance);
}
if (!$manual) {enrol_get_plugin('manual')->add_instance($course,['status'=>0]);}
if (!enrol_is_enabled('self')) {throw new RuntimeException('Self enrolment disabled');}
$self=enrol_get_plugin('self');
$f=$self->get_instance_defaults();
foreach (['status'=>0,'roleid'=>$DB->get_field('role','id',['shortname'=>'student'],MUST_EXIST),'password'=>'','customint1'=>0,'customint3'=>0,'customint5'=>0,'customint6'=>1,'enrolperiod'=>0,'enrolstartdate'=>0,'enrolenddate'=>0,'customint2'=>0] as $k=>$v) {$f[$k]=$v;}
$self->add_instance($course,$f);
$assess=[
3=>['Scene revision',15,'Start with “The bell rang. I went outside. Something was wrong.” Write your own 90–140 word scene. Include the original opening and your revision, then explain two decisions.','Precise verbs and sensory detail|5;Action or dialogue that reveals emotion|5;Two explanations grounded in the revised wording|5'],
4=>['A place that changes a decision',20,'Write a 150–220 word scene in a place you know. Give the character a goal, an obstacle created by that place, and a choice with a believable consequence.','Specific setting|5;Believable motive|5;Setting influences a decision|5;Cause and consequence across paragraphs|5'],
8=>['Editor’s notebook',25,'Edit this draft: “Yesterday our team arrive early. Each player were ready. Tariro met Chipo after she lost the key. We stoped outside the hall. The coach had already leave.” Make Tariro the owner of the key. Give five changes with reasons. Add two original sentences linking the delay to what happened next.','Five accurate corrections, two points each|10;Five explanations of spelling, reference, agreement or tense, two points each|10;Two logically linked continuation sentences|5'],
9=>['Final narrative and revision note',40,'Write an original narrative about a small choice that changes someone’s day. Aim for 200–350 words. Submit a five-stage plan, your finished story, and two before-and-after edits with reasons. Choose a first- or third-person narrator and sustain that viewpoint.','Coherent sequence and earned resolution|10;Believable setting and character choices|8;Precise language and purposeful dialogue or imagery|8;Grammar, spelling and punctuation|8;Plan and two explained revisions|6']];
course_create_sections_if_missing($course,range(1,9));
function english_activity($course,$section,$type,$name,$html,$grade=0) {
 global $CFG;
 [, , , , $d]=prepare_new_moduleinfo_data($course,$type,$section);
 $d->name=$name;$d->introeditor['text']=$type==='assign'?$html:'';
 $d->introeditor['format']=FORMAT_HTML;
 if ($type==='page') {
  $d->content=$html;$d->contentformat=FORMAT_HTML;$d->display=0;$d->printintro=0;$d->printlastmodified=0;
  $d->completion=COMPLETION_TRACKING_MANUAL;
 } else {
  foreach (['submissiondrafts','requiresubmissionstatement','sendnotifications','sendlatenotifications','duedate','cutoffdate','gradingduedate','allowsubmissionsfromdate','teamsubmission','requireallteammemberssubmit','blindmarking','markingworkflow','markingallocation'] as $k) {$d->$k=0;}
  $d->grade=$grade;$d->assignsubmission_onlinetext_enabled=1;$d->assignsubmission_file_enabled=0;
  $d->assignfeedback_comments_enabled=1;$d->completion=COMPLETION_TRACKING_AUTOMATIC;$d->completionsubmit=1;
 }
 return add_moduleinfo($d,$course);
}
english_activity($course,0,'page','Start here: learning route and marks','<p>Work at your own pace. Read the models, attempt the practice in a notebook, then compare with the worked responses. If a passage feels difficult, retell it aloud before writing. For an extra challenge, rewrite it from another viewpoint.</p><p>Submit four pieces through the assignment links. Your marker will read your writing and return points and comments. Practice worksheets are ungraded. The four assignments contribute 15, 20, 25 and 40 marks, for a total of 100. Open Grades to see your results. There are no deadlines or form prerequisites.</p>');
foreach ($units as $i=>$unit) {
 $n=$i+1;
 $sec=$DB->get_record('course_sections',['course'=>$course->id,'section'=>$n],'*',MUST_EXIST);
 course_update_section($course,$sec,(object)['name'=>$unit->name,'summary'=>'<p>'.s($unit->objective).'</p>','summaryformat'=>FORMAT_HTML]);
 foreach ($unit->pages as $page) {english_activity($course,$n,'page',$page->name,$page->html);}
 if (isset($assess[$n])) {
  [$title,$points,$task,$criteria]=$assess[$n];
  $html='<p>'.s($task).'</p><h3>How your work is marked</h3><ul>';
  foreach (explode(';',$criteria) as $line) {[$criterion,$p]=explode('|',$line);$html.='<li>'.s($criterion).' — '.(int)$p.' marks</li>';}
  $html.='</ul><p>Full marks recognise consistent, specific evidence throughout the submission. Partial marks recognise evidence that is incomplete or uneven. A missing criterion earns zero.</p>';
  english_activity($course,$n,'assign',$title.' ('.$points.' marks)',$html,$points);
 }
}
$gc=grade_category::fetch_course_category($course->id);
$gc->aggregation=GRADE_AGGREGATE_SUM;$gc->aggregateonlygraded=0;$gc->update();
grade_regrade_final_grades($course->id);
rebuild_course_cache($course->id,true);
$tx->allow_commit();
echo "Published course $course->id\n";
} finally {$lock->release();}
