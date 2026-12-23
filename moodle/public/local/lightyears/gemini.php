<?php
// AI connection for the whole portal (kept at this address for existing links).
require_once(__DIR__.'/../../config.php');
require_once(__DIR__.'/registerlib.php');
require_once(__DIR__.'/ailib.php');
require_login();
require_capability('moodle/site:config', context_system::instance());
$url=ly_url('gemini');
ly_page($url,'AI connection',context_system::instance());
header('Cache-Control: private, no-store');
$providers=ly_ai_providers();
$current=ly_ai_connection();
$message='';
if ($_SERVER['REQUEST_METHOD']==='POST' && optional_param('action','',PARAM_ALPHA)==='features') {
    ly_post();
    set_config('aitutor', optional_param('aitutor',0,PARAM_BOOL),'local_lightyears');
    set_config('aifamily', optional_param('aifamily',0,PARAM_BOOL),'local_lightyears');
    set_config('aimarker', optional_param('aimarker',0,PARAM_BOOL),'local_lightyears');
    set_config('aidailylimit', max(1,min(500,optional_param('aidailylimit',30,PARAM_INT))),'local_lightyears');
    redirect($url,'AI features saved.');
} else if ($_SERVER['REQUEST_METHOD']==='POST') {
    ly_post();
    $provider=required_param('provider',PARAM_ALPHA);
    $key=trim(required_param('key',PARAM_RAW));
    $model=trim(required_param('model',PARAM_TEXT));
    $endpoint=trim(optional_param('endpoint','',PARAM_URL));
    $conn=['provider'=>$provider,'model'=>$model,'endpoint'=>$endpoint];
    if ($key==='' && !empty($current['secret']) && $current['provider']===$provider) {
        $key=\core\encryption::decrypt($current['secret']); // Keep the saved key when only the model changes.
    }
    if (!isset($providers[$provider]) || !preg_match('/^[A-Za-z0-9._-]{16,300}$/D',$key)) {
        $message='Check the provider and the API key.';
    } else {
        try {
            [$status,$sample,$detail]=ly_ai_send($conn,$key,'','Reply with OK.',64);
        } catch (moodle_exception $e) {
            [$status,$sample,$detail]=[0,'',''];
            $message=$e->getMessage();
        }
        if ($status===200 && $sample!=='') {
            set_config('geminiconnection', json_encode($conn+['secret'=>\core\encryption::encrypt($key)]),'local_lightyears');
            redirect($url,'AI connection verified and saved.');
        }
        $message=$message ?: 'The service did not accept this key and model (HTTP '.$status.'). '.($detail!==''?'The service said: '.$detail:'Check the model ID, free-tier quota and key.');
    }
}
echo $OUTPUT->header();
if ($message) {echo $OUTPUT->notification($message);}
echo '<p>'.(!empty($current['secret'])
    ? 'Connected: <strong>'.s($providers[$current['provider']][0] ?? $current['provider']).'</strong>, model '.s($current['model']).'.'
    : 'Connect an AI service to switch on the teacher assistant, director insights, family summaries and study helper.').'</p>';
$options='';
foreach ($providers as $id=>[$label,$default]) {
    $options.='<option value="'.$id.'" data-model="'.s($default).'"'.($current['provider']===$id?' selected':'').'>'.s($label).'</option>';
}
echo ly_form($url,'save','Test and save',
    '<label class="d-block">Provider<select class="form-control" name="provider" id="ly-ai-provider">'.$options.'</select></label>'.
    '<label class="d-block mb-3">API key'.(!empty($current['secret'])?' (leave empty to keep the saved key)':'').'<input class="form-control" type="password" autocomplete="new-password" maxlength="300" name="key"'.(empty($current['secret'])?' required':'').'></label>'.
    '<label class="d-block">Model ID<input class="form-control" name="model" id="ly-ai-model" required value="'.s($current['model'] ?? $providers['gemini'][1]).'"></label>'.
    '<label class="d-block">Service address (only for "Other")<input class="form-control" name="endpoint" type="url" placeholder="https://…/v1" value="'.s($current['endpoint'] ?? '').'"></label>'.
    '<p class="ly-note">Free keys: Google AI Studio (aistudio.google.com) or Groq (console.groq.com). On free tiers the provider may use requests to improve its models, so use a paid key before switching on learner features. The key is stored encrypted.</p>');
$PAGE->requires->js_amd_inline("require([],function(){var p=document.getElementById('ly-ai-provider'),m=document.getElementById('ly-ai-model');p.addEventListener('change',function(){var d=p.selectedOptions[0].dataset.model;if(d){m.value=d;}});});");
$check=fn($n,$l)=>'<label class="d-block"><input type="checkbox" name="'.$n.'" value="1"'.(get_config('local_lightyears',$n)?' checked':'').'> '.$l.'</label>';
echo '<h3 class="h5 mt-4">Who can use AI</h3><p>Teachers and directors can use AI once it is connected.</p>';
echo ly_form($url,'features','Save features',
    $check('aitutor','Study helper for learners').$check('aifamily','Progress summaries for families').
    $check('aimarker','Handwritten work marker for teachers. This sends photos of learners’ work to the AI service, so use a paid key that does not train on your data').
    '<label class="d-block">Requests per person per day<input class="form-control" type="number" min="1" max="500" name="aidailylimit" value="'.(int)(get_config('local_lightyears','aidailylimit') ?: 30).'"></label>');
echo $OUTPUT->footer();
