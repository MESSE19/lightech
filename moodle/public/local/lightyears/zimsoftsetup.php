<?php
require_once(__DIR__.'/../../config.php');
require_login();
if (!is_siteadmin()) {throw new required_capability_exception(context_system::instance(),'moodle/site:config','nopermissions','');}
$url=new moodle_url('/local/lightyears/zimsoftsetup.php');
$PAGE->set_context(context_system::instance());
$PAGE->set_url($url);
$PAGE->set_pagelayout('admin');
$PAGE->set_title('Zimsoft connection');
$PAGE->set_heading('Zimsoft connection');
if ($_SERVER['REQUEST_METHOD']==='POST') {
    require_sesskey();
    $key=trim(required_param('key',PARAM_RAW));
    if (!preg_match('/^sk-or-[a-zA-Z0-9_-]{20,}$/D',$key)) {
        throw new moodle_exception('portalmessage','local_lightyears','','Enter a valid OpenRouter API key.');
    }
    set_config('zimsoftkey',$key,'local_lightyears');
    redirect($url,'OpenRouter key saved.');
}
echo $OUTPUT->header();
echo '<p>Connection key: '.(get_config('local_lightyears','zimsoftkey')?'saved':'required').'</p>';
echo '<form method="post"><input type="hidden" name="sesskey" value="'.s(sesskey()).'"><label for="key">OpenRouter API key</label><input id="key" class="form-control mb-3" name="key" type="password" autocomplete="new-password" required><button class="btn btn-primary">Save key</button></form>';
echo $OUTPUT->footer();
