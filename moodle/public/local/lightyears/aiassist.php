<?php
// Teacher AI assistant: drafts lesson plans, quizzes, rubrics, feedback, report comments and parent messages.
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/ailib.php');
require_once(__DIR__ . '/uilib.php');

$courseid = required_param('courseid', PARAM_INT);
$course = get_course($courseid);
require_login($course);
$context = context_course::instance($course->id);
require_capability('moodle/course:manageactivities', $context);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/lightyears/aiassist.php', ['courseid' => $course->id]));
$PAGE->set_pagelayout('incourse');
$PAGE->set_title('AI teaching assistant');
$PAGE->set_heading(format_string($course->fullname));

echo $OUTPUT->header();
echo ly_ui_banner('AI teaching assistant', 'Draft faster, check everything',
    'Describe what you need. The assistant writes a first draft you can edit, copy and use. Do not include learners\' full names or private details.',
    [['Back to Teacher workspace', new moodle_url('/local/lightyears/hub.php'), false]]);

if (!ly_ai_ready()) {
    echo ly_ui_empty('AI is not connected yet',
        is_siteadmin() ? 'Add an AI key on the AI connection page.' : 'Ask the site administrator to connect AI.',
        is_siteadmin() ? new moodle_url('/local/lightyears/gemini.php') : null, is_siteadmin() ? 'Connect AI' : '');
    echo $OUTPUT->footer();
    exit;
}

[$used, $max] = ly_ai_usage();
$tasks = ['lesson' => 'Lesson plan', 'quiz' => 'Quiz questions', 'rubric' => 'Marking rubric',
    'feedback' => 'Feedback on a piece of work', 'report' => 'Report comment', 'parent' => 'Message to parents'];
$PAGE->requires->js_amd_inline(ly_ai_js());
$PAGE->requires->js_amd_inline(<<<JS
require([], function() {
  var f = document.getElementById('ly-ai-teacher');
  var out = document.getElementById('ly-ai-teacher-out');
  f.addEventListener('submit', function(e) {
    e.preventDefault();
    var body = new FormData(f);
    body.append('mode', 'teacher');
    window.lyAiAsk(body, out, f.querySelector('button[type=submit]')).then(function() {
      document.getElementById('ly-ai-copy').hidden = !out.textContent;
    });
  });
  document.getElementById('ly-ai-copy').addEventListener('click', function() {
    navigator.clipboard.writeText(out.textContent).then(function() { this.textContent = 'Copied'; }.bind(this));
  });
});
JS);

echo html_writer::start_div('ly-columns');
echo html_writer::start_tag('form', ['id' => 'ly-ai-teacher', 'class' => 'ly-panel']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'courseid', 'value' => $course->id]);
echo html_writer::label('What do you need?', 'ly-ai-task') .
    html_writer::select($tasks, 'task', 'lesson', false, ['id' => 'ly-ai-task', 'class' => 'custom-select mb-3']);
echo html_writer::label('Details', 'ly-ai-details') .
    html_writer::tag('textarea', '', ['id' => 'ly-ai-details', 'name' => 'details', 'rows' => 8, 'required' => 'required',
        'maxlength' => 6000, 'class' => 'form-control mb-2',
        'placeholder' => 'For example: Form 2, 40 minutes, simultaneous equations by elimination, mixed ability class.']);
echo html_writer::tag('p', 'For feedback, paste the learner\'s work and the task. Leave out names.', ['class' => 'ly-note']);
echo html_writer::tag('button', 'Write draft', ['type' => 'submit', 'class' => 'ly-btn ly-btn-primary']);
echo html_writer::tag('p', $max ? "Requests today: $used of $max." : 'No daily limit for administrators.', ['class' => 'ly-note mt-2 mb-0']);
echo html_writer::end_tag('form');

echo html_writer::div(
    html_writer::tag('h3', 'Draft', ['class' => 'h6']) .
    html_writer::div('Your draft appears here.', 'ly-ai-out', ['id' => 'ly-ai-teacher-out', 'aria-live' => 'polite']) .
    html_writer::tag('button', 'Copy draft', ['type' => 'button', 'id' => 'ly-ai-copy', 'hidden' => 'hidden',
        'class' => 'ly-btn ly-btn-outline ly-btn-sm mt-2']) .
    html_writer::tag('p', 'AI can make mistakes. Check facts, marks and tone before you use a draft.', ['class' => 'ly-note mt-2 mb-0']),
    'ly-panel');
echo html_writer::end_div();
echo $OUTPUT->footer();
