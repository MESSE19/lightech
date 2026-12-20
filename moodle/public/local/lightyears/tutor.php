<?php
// Student study helper. Off until the administrator switches it on.
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/ailib.php');
require_once(__DIR__ . '/uilib.php');

require_login();
$PAGE->set_context(context_user::instance($USER->id));
$PAGE->set_url(new moodle_url('/local/lightyears/tutor.php'));
$PAGE->set_title('Study helper');
$PAGE->set_heading('Study helper');

if (optional_param('reset', 0, PARAM_BOOL) && confirm_sesskey()) {
    unset($SESSION->lightyearstutor);
    redirect($PAGE->url);
}

echo $OUTPUT->header();
echo ly_ui_banner('Study helper', 'Ask about anything you are learning',
    'The helper explains ideas step by step and gives hints. It will not do your homework for you.',
    [['Back to My learning', new moodle_url('/local/lightyears/student.php'), false]]);

if (!ly_ai_allowed('tutor')) {
    echo ly_ui_empty('The study helper is not switched on', 'Your school has not turned on the study helper yet.');
    echo $OUTPUT->footer();
    exit;
}

[$used, $max] = ly_ai_usage();
echo html_writer::start_div('ly-panel');
echo html_writer::start_tag('ol', ['id' => 'ly-tutor-log', 'class' => 'ly-chat', 'aria-live' => 'polite', 'aria-label' => 'Conversation']);
foreach ($SESSION->lightyearstutor ?? [] as [$q, $a]) {
    echo html_writer::tag('li', s($q), ['class' => 'ly-chat-me']), html_writer::tag('li', s($a), ['class' => 'ly-chat-ai']);
}
echo html_writer::end_tag('ol');
echo html_writer::start_tag('form', ['id' => 'ly-tutor']);
echo html_writer::label('Your question', 'ly-tutor-q') .
    html_writer::tag('textarea', '', ['id' => 'ly-tutor-q', 'name' => 'question', 'rows' => 3, 'maxlength' => 1500,
        'required' => 'required', 'class' => 'form-control mb-2', 'placeholder' => 'For example: How do I find the gradient of a line?']);
echo html_writer::tag('button', 'Ask', ['type' => 'submit', 'class' => 'ly-btn ly-btn-primary']) . ' ' .
    html_writer::link(new moodle_url($PAGE->url, ['reset' => 1, 'sesskey' => sesskey()]), 'Start again', ['class' => 'ly-btn ly-btn-outline']);
echo html_writer::end_tag('form');
echo html_writer::tag('p', ($max ? "Questions today: $used of $max. " : '') .
    'AI can make mistakes: check with your teacher. Do not share passwords or personal details.', ['class' => 'ly-note mt-2 mb-0']);
echo html_writer::end_div();

$PAGE->requires->js_amd_inline(ly_ai_js());
$PAGE->requires->js_amd_inline(<<<JS
require([], function() {
  var f = document.getElementById('ly-tutor'), log = document.getElementById('ly-tutor-log'), q = document.getElementById('ly-tutor-q');
  f.addEventListener('submit', function(e) {
    e.preventDefault();
    var me = document.createElement('li'); me.className = 'ly-chat-me'; me.textContent = q.value; log.appendChild(me);
    var ai = document.createElement('li'); ai.className = 'ly-chat-ai'; log.appendChild(ai);
    var body = new FormData(f); body.append('mode', 'tutor'); q.value = '';
    window.lyAiAsk(body, ai, f.querySelector('button[type=submit]')).then(function() { q.focus(); });
  });
});
JS);
echo $OUTPUT->footer();
