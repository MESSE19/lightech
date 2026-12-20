<?php
// AI requests from LightYears pages. POST only, signed-in, sesskey. Returns JSON {text} or {error}.
define('AJAX_SCRIPT', true);
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/ailib.php');

require_login(null, false);
require_sesskey();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');

$teachertasks = [
    'lesson' => ['Lesson plan', 'Write a lesson plan with objectives, a starter, main activities, differentiation and a plenary.'],
    'quiz' => ['Quiz questions', 'Write 8 varied quiz questions with the correct answer and a one-line explanation for each.'],
    'rubric' => ['Marking rubric', 'Write a marking rubric with 4 levels for each criterion, described in pupil-friendly language.'],
    'feedback' => ['Feedback on work', 'Give kind, specific feedback: two strengths, one or two next steps, and a question that makes the learner think.'],
    'report' => ['Report comment', 'Write a 3–4 sentence end-of-term report comment that is honest, warm and gives one clear target.'],
    'parent' => ['Message to parents', 'Write a short, polite message to parents or guardians.'],
];

try {
    $handle = optional_param('handle', '', PARAM_ALPHANUM);
    $mode = optional_param('mode', '', PARAM_ALPHA);

    if ($handle !== '') {
        // Page panels: the facts were computed and stored server-side when the page was drawn.
        $item = $SESSION->lightyearsai[$handle] ?? null;
        if (!$item || !ly_ai_allowed($item[0])) {
            throw new moodle_exception('portalmessage', 'local_lightyears', '', 'This page has expired. Reload it and try again.');
        }
        [, $system, $facts] = $item;
        $text = ly_ai_ask($system, "Facts from LightYears:\n" . $facts, 700);

    } else if ($mode === 'teacher') {
        $courseid = required_param('courseid', PARAM_INT);
        $context = context_course::instance($courseid);
        require_capability('moodle/course:manageactivities', $context);
        $task = required_param('task', PARAM_ALPHA);
        if (!isset($teachertasks[$task])) {
            throw new moodle_exception('invalidrequest', 'error');
        }
        $details = core_text::substr(trim(required_param('details', PARAM_TEXT)), 0, 6000);
        if ($details === '') {
            throw new moodle_exception('portalmessage', 'local_lightyears', '', 'Describe what you need first.');
        }
        $course = get_course($courseid);
        $text = ly_ai_ask('You are a teaching assistant for a teacher. ' . $teachertasks[$task][1] .
            ' Follow the ZIMSEC curriculum where relevant. The teacher reviews everything before use.',
            'Subject or course: ' . format_string($course->fullname, true, ['escape' => false]) . "\nTeacher's request:\n" . $details, 1400);

    } else if ($mode === 'tutor') {
        if (!ly_ai_allowed('tutor')) {
            throw new moodle_exception('portalmessage', 'local_lightyears', '', 'The study helper is not switched on.');
        }
        $question = core_text::substr(trim(required_param('question', PARAM_TEXT)), 0, 1500);
        if ($question === '') {
            throw new moodle_exception('portalmessage', 'local_lightyears', '', 'Type a question first.');
        }
        $history = array_slice($SESSION->lightyearstutor ?? [], -6);
        $transcript = '';
        foreach ($history as [$q, $a]) {
            $transcript .= "Learner: $q\nTutor: $a\n";
        }
        $text = ly_ai_ask('You are a patient study tutor for a secondary-school learner. Explain ideas step by step with simple examples, ' .
            'and check understanding with a short question. If the learner asks you to do homework, an assignment or a test for them, ' .
            'do not give the final answer: guide them with hints and steps instead. Keep answers under 200 words. ' .
            'Refuse anything unsafe or not suitable for school, and suggest talking to a teacher or trusted adult about personal problems.',
            $transcript . "Learner: $question", 700);
        $SESSION->lightyearstutor = array_slice(array_merge($history, [[$question, $text]]), -6);

    } else {
        throw new moodle_exception('invalidrequest', 'error');
    }
    echo json_encode(['text' => $text]);
} catch (moodle_exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
} catch (Throwable $e) {
    debugging($e->getMessage(), DEBUG_DEVELOPER);
    echo json_encode(['error' => 'Something went wrong. Try again shortly.']);
}
