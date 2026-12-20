<?php
require_once(__DIR__.'/../../config.php');
require_once($CFG->libdir.'/filelib.php');
require_login();
if (isguestuser()) {throw new moodle_exception('noguest');}
$url=new moodle_url('/local/lightyears/zimsoft.php');
$PAGE->set_url($url);
$PAGE->set_context(context_system::instance());
$PAGE->set_title('Zimsoft');
$PAGE->set_heading('Zimsoft');
$key=get_config('local_lightyears','zimsoftkey');
$answer='';
$message='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    require_sesskey();
    $question=trim(required_param('question',PARAM_TEXT));
    if (!$key) {$message='Your school administrator still needs to connect OpenRouter.';}
    else if ($question==='' || strlen($question)>240) {$message='Enter a short question of up to 240 bytes.';}
    else {
        $lock=\core\lock\lock_config::get_lock_factory('local_lightyears')->get_lock('zimsoft-quota',5);
        if (!$lock) {$message='Please try again shortly.';}
        else {
            try {
                $day=gmdate('Ymd');
                $global=$DB->get_field('config_plugins','value',['plugin'=>'local_lightyears','name'=>'zimsoftusage']);
                $own=$DB->get_field('user_preferences','value',['userid'=>$USER->id,'name'=>'zimsoftusage']);
                $count=static function($value) use ($day) {
                    $parts=explode('/',(string)$value);
                    return $parts[0]===$day?(int)($parts[1]??0):0;
                };
                $g=$count($global);$u=$count($own);
                if ($u>=3 || $g>=30) {$message='The daily question allowance has been reached. It resets at midnight UTC.';}
                else {
                    $tx=$DB->start_delegated_transaction();
                    set_config('zimsoftusage',$day.'/'.($g+1),'local_lightyears');
                    set_user_preference('zimsoftusage',$day.'/'.($u+1));
                    $tx->allow_commit();
                }
            } finally {$lock->release();}
        }
        if ($message==='') {
            $client=new curl();
            $client->setHeader(['Authorization: Bearer '.$key,'Content-Type: application/json']);
            $body=['model'=>'openrouter/free','max_tokens'=>96,'messages'=>[
                ['role'=>'system','content'=>'You are Zimsoft, a school English tutor. Use only this lesson: vivid verbs show action; sensory details establish setting; cause and effect connect events; subjects and verbs agree. Give one short explanation or hint and one example. For other topics say this lesson does not cover them.'],
                ['role'=>'user','content'=>$question]],'provider'=>['data_collection'=>'deny']];
            $raw=$client->post('https://openrouter.ai/api/v1/chat/completions',json_encode($body),
                ['CURLOPT_TIMEOUT'=>25,'CURLOPT_FOLLOWLOCATION'=>false]);
            $data=json_decode($raw,true);
            $answer=trim((string)($data['choices'][0]['message']['content']??''));
            if ($answer==='') {$message='The AI service could not answer. Ask your administrator to check the key or free-model availability.';}
        }
    }
}
echo $OUTPUT->header();
echo '<h2>English study help</h2><p>Ask about action verbs, sensory detail, cause and effect, or subject–verb agreement. Your question is sent to OpenRouter. Leave out personal details.</p>';
if ($message!=='') {echo $OUTPUT->notification($message);}
if ($answer!=='') {echo '<section class="card card-body mb-3"><h3>AI-generated answer</h3><p>'.nl2br(s($answer)).'</p></section>';}
if ($key) {
    echo '<form method="post"><input type="hidden" name="sesskey" value="'.s(sesskey()).'"><label for="question">Your question</label><textarea id="question" name="question" maxlength="240" required class="form-control mb-3"></textarea><button class="btn btn-primary">Ask Zimsoft</button></form><p>3 questions per person per day.</p>';
} else {
    echo '<p>Zimsoft is waiting for the school’s OpenRouter connection.</p>';
}
if (is_siteadmin()) {echo html_writer::link(new moodle_url('/local/lightyears/zimsoftsetup.php'),'Manage Zimsoft connection');}
echo $OUTPUT->footer();
