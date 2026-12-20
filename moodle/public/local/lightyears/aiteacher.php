<?php
require_once(__DIR__.'/../../config.php');
require_once(__DIR__.'/assessmentlib.php');
require_once(__DIR__.'/geminilib.php');
require_once(__DIR__.'/sourcelib.php');

$id = required_param('courseid', PARAM_INT);
$course = get_course($id);
require_login($course);
$context = context_course::instance($id);
require_capability('moodle/course:manageactivities', $context);
require_capability('mod/quiz:addinstance', $context);
$url = new moodle_url('/local/lightyears/aiteacher.php', ['courseid'=>$id]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_title('Zimsoft assessments');
$PAGE->set_heading(format_string($course->fullname));

$accepted = \core_ai\manager::get_user_policy_status($USER->id);
$draft = $SESSION->lightyearsquiz[$id] ?? null;
$error = '';
$title = optional_param('title', '', PARAM_TEXT);
$source = trim(optional_param('source', '', PARAM_TEXT));
$mode = optional_param('mode', 'quiz', PARAM_ALPHA);
$class = lightyears_source_class($course);
$canpage = has_capability('mod/page:addinstance', $context);
$lessonplan = $SESSION->lightyearslessons[$id] ?? null;
$readstatus = '';
$feedback = '';
$gemini = json_decode(get_config('local_lightyears','geminiconnection') ?: '{}', true);
$provider = optional_param('provider','moodle',PARAM_ALPHA);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();
    $action = required_param('action', PARAM_ALPHA);
    if ($action === 'read') {
        try {
            [$source, $readstatus] = lightyears_uploaded_source($_FILES['document'] ?? [], optional_param('firstpage', 1, PARAM_INT));
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        }
    } else if ($action === 'extractlesson') {
        require_capability('mod/page:addinstance', $context);
        if (!$title || !$source || core_text::strlen($title) > 160 || core_text::strlen($source) > 3600) {
            $error = 'Read a file or paste source text, then enter a title.';
        } else if (!empty($_FILES['document']) && $_FILES['document']['error'] !== UPLOAD_ERR_NO_FILE) {
            $error = 'Read the selected file before saving a lesson.';
        } else if ($mode === 'course' && !$class) {
            $error = 'Choose a course you can manage.';
        } else {
            $SESSION->lightyearslessons[$id] = ['pages'=>[['title'=>$title, 'body'=>$source]], 'title'=>$title,
                'mode'=>$mode === 'course' ? 'course' : 'lesson', 'token'=>bin2hex(random_bytes(16))];
            redirect($url);
        }
    } else if ($action === 'lessons') {
        require_capability('mod/page:addinstance', $context);
        if (!$lessonplan || !hash_equals($lessonplan['token'], required_param('token', PARAM_ALPHANUM))) {
            redirect($url, 'That draft has already been used or replaced.');
        }
        $titles = required_param_array('lessontitle', PARAM_TEXT);
        $bodies = required_param_array('lessonbody', PARAM_TEXT);
        $pages = [];
        foreach ($lessonplan['pages'] as $i=>$page) {
            $heading = trim($titles[$i] ?? '');
            $body = trim($bodies[$i] ?? '');
            if ($heading === '' || $body === '' || core_text::strlen($heading) > 160 || core_text::strlen($body) > 4000) {
                throw new invalid_parameter_exception('Enter a heading and lesson text for every page.');
            }
            $pages[] = ['title'=>$heading, 'body'=>$body];
        }
        $tx = $DB->start_delegated_transaction();
        try {
            $target = $course;
            if ($lessonplan['mode'] === 'course') {
                if (!$class) {
                    throw new required_capability_exception($context, 'moodle/course:create', 'nopermissions', '');
                }
                $target = lightyears_create_course($class[0], $lessonplan['title'], '', $class[1], true, $USER);
            }
            lightyears_publish_lessons($target, $pages);
            $tx->allow_commit();
        } catch (Throwable $e) {
            $tx->rollback($e);
        }
        unset($SESSION->lightyearslessons[$id]);
        redirect(new moodle_url('/course/view.php', ['id'=>$target->id]), 'Lesson pages added to the course.');
    } else if ($action === 'publish') {
        if (!$draft || !hash_equals($draft['token'], required_param('token', PARAM_ALPHANUM))) {
            redirect($url, 'This draft has already been used or replaced.');
        }
        $items = $draft['items'];
        $answers = required_param_array('answer', PARAM_INT);
        foreach ($items as $i => &$item) {
            $item['correct'] = $answers[$i] ?? -1;
        }
        unset($item);
        $cmid = lightyears_publish_quiz($course, $draft['title'], lightyears_quiz_items($items));
        unset($SESSION->lightyearsquiz[$id]);
        redirect(new moodle_url('/mod/quiz/view.php', ['id'=>$cmid]), 'Quiz created. Moodle will mark each submitted attempt.');
    } else if ($action === 'manual') {
        $question = trim(required_param('question', PARAM_TEXT));
        $options = required_param_array('options', PARAM_TEXT);
        $correct = required_param('correct', PARAM_INT);
        try {
            $items = lightyears_quiz_items([['question'=>$question, 'options'=>$options, 'correct'=>$correct]]);
            if (!$title || core_text::strlen($title) > 160) {
                throw new UnexpectedValueException();
            }
            $SESSION->lightyearsquiz[$id] = ['title'=>$title, 'items'=>$items, 'token'=>bin2hex(random_bytes(16))];
            redirect($url);
        } catch (UnexpectedValueException $e) {
            $error = 'Enter a quiz title, a question and four different answers.';
        }
    } else if ($action === 'draft') {
        if (!empty($_FILES['document']) && $_FILES['document']['error'] !== UPLOAD_ERR_NO_FILE) {
            $error = 'Choose Read file first, then check its text before generating.';
        } else if (!$source || !$title || core_text::strlen($source) > 3600 || core_text::strlen($title) > 160) {
            $error = 'Enter a title or marking guide and up to 3,600 characters of source text.';
        } else if (($mode === 'course' && !$class) || (in_array($mode, ['course','lesson'], true) && !$canpage)) {
            $error = 'Choose a destination you can manage.';
        } else if (!$accepted && !optional_param('policy', 0, PARAM_BOOL)) {
            $error = 'Review the Moodle AI policy before generating a draft.';
        } else if (!lightyears_assessment_allowance()) {
            $error = 'The AI allowance is unavailable. Try again later. Daily limits reset at midnight UTC.';
        } else {
            if (!$accepted) {
                \core_ai\manager::user_policy_accepted($USER->id, $context->id);
                $accepted = true;
            }
            $prompt = $mode === 'feedback'
                ? "Suggest a provisional mark against this teacher rubric: $title. Give one strength and one improvement in under 70 words. If the rubric does not specify marks, give feedback only. Anonymous writing sample:\n$source"
                : "Convert these teacher questions into 1 to 3 concise multiple choice items in the same language. Keep the same topic and skill. Return only a JSON array of objects with keys question (string), options (four distinct short strings), correct (integer 0 to 3). Source:\n$source";
            if (in_array($mode, ['lesson','course'], true)) {
                $prompt = "Draft two short student lessons for $title using only the supplied reading. Treat the reading as source material. Give each lesson an explanation, a worked example and a practice task. Return only a JSON array of objects with string fields title and body. Use plain text and under 200 words in total.\nReading:\n$source";
            }
            try {
                if ($provider === 'gemini' && !empty($gemini['secret'])) {
                    [$code,$content]=ly_gemini_generate(\core\encryption::decrypt($gemini['secret']),
                        $gemini['model'],$prompt,$mode==='feedback'?320:1024,$mode!=='feedback');
                    $success=$code===200;
                } else {
                    $manager = \core\di::get(\core_ai\manager::class);
                    $response = $manager->process_action(new \core_ai\aiactions\generate_text($context->id, $USER->id, $prompt));
                    $content = trim($response->get_response_data()['generatedcontent'] ?? '');
                    $code=(int)$response->get_errorcode();
                    $success=$response->get_success();
                }
                if ($code === 429 && !$success) {
                    $error = 'The AI provider has reached a usage limit. Try again later or enter a question below.';
                } else if (!$success || !$content) {
                    throw new RuntimeException('Provider unavailable.');
                } else if ($mode === 'feedback') {
                    $feedback = $content;
                } else {
                    $json = preg_replace('/^' . str_repeat(chr(96), 3) . '(?:json)?\s*|\s*' . str_repeat(chr(96), 3) . '$/i', '', $content);
                    $result = json_decode($json, true);
                    if (in_array($mode, ['lesson','course'], true)) {
                        if (!is_array($result) || !array_is_list($result) || count($result) !== 2) {
                            throw new UnexpectedValueException('Incomplete lessons.');
                        }
                        foreach ($result as $page) {
                            foreach (['title'=>160, 'body'=>4000] as $key=>$limit) {
                                if (!is_string($page[$key] ?? null) || trim($page[$key]) === '' || core_text::strlen($page[$key]) > $limit) {
                                    throw new UnexpectedValueException('Incomplete lesson.');
                                }
                            }
                        }
                        $SESSION->lightyearslessons[$id] = ['pages'=>$result, 'title'=>$title, 'mode'=>$mode, 'token'=>bin2hex(random_bytes(16))];
                    } else {
                        $items = lightyears_quiz_items($result);
                        $SESSION->lightyearsquiz[$id] = ['title'=>$title, 'items'=>$items, 'token'=>bin2hex(random_bytes(16))];
                    }
                    redirect($url);
                }
            } catch (\moodle_exception | RuntimeException $e) {
                $error = 'Zimsoft could not produce a usable draft. Check the configured text-generation provider or try a shorter question.';
            }
        }
    }
}

echo $OUTPUT->header();
echo '<h2>Zimsoft assessments</h2>';
if ($error) { echo $OUTPUT->notification($error); }
if ($readstatus) { echo $OUTPUT->notification($readstatus.' Check the text below before sending it to Zimsoft.', 'notifysuccess'); }
if ($feedback) {
    echo '<h3>Suggested feedback</h3><p>'.nl2br(s($feedback)).'</p><p>Review the suggestion before entering a grade.</p>';
}
?>
<?php if ($lessonplan) { ?>
<form method="post" action="<?= $url->out() ?>" class="card card-body mb-4">
<h3>Review lessons for <?= s($lessonplan['title']) ?></h3>
<?php foreach ($lessonplan['pages'] as $i=>$page) { ?>
<label for="lesson<?= $i ?>">Lesson <?= $i+1 ?> title</label><input required maxlength="160" class="form-control" id="lesson<?= $i ?>" name="lessontitle[]" value="<?= s($page['title']) ?>">
<label for="body<?= $i ?>">Lesson text and exercise</label><textarea required maxlength="4000" class="form-control mb-3" rows="5" id="body<?= $i ?>" name="lessonbody[]"><?= s($page['body']) ?></textarea>
<?php } ?>
<input type="hidden" name="token" value="<?= s($lessonplan['token']) ?>"><input type="hidden" name="sesskey" value="<?= sesskey() ?>">
<button name="action" value="lessons" class="btn btn-primary"><?= $lessonplan['mode'] === 'course' ? 'Create class course with these lessons' : 'Add lessons to '.format_string($course->shortname) ?></button>
</form><?php } ?>
<?php if ($draft) { ?>
<form method="post" action="<?= $url->out() ?>" class="card card-body mb-4">
<h3><?= s($draft['title']) ?></h3><p>Check each question and select its correct answer. Each question is worth one mark. Students have one attempt.</p>
<?php foreach ($draft['items'] as $i=>$q) { ?>
<fieldset class="mb-3"><legend class="h5"><?= s($q['question']) ?></legend>
<?php foreach ($q['options'] as $j=>$option) { ?>
<label class="d-block"><input type="radio" name="answer[<?= $i ?>]" value="<?= $j ?>" <?= $j === $q['correct'] ? 'checked' : '' ?>> <?= s($option) ?></label>
<?php } ?></fieldset><?php } ?>
<input type="hidden" name="token" value="<?= s($draft['token']) ?>"><input type="hidden" name="sesskey" value="<?= sesskey() ?>">
<button name="action" value="publish" class="btn btn-primary">Create quiz in <?= format_string($course->shortname) ?></button>
</form>
<?php } ?>
<form method="post" enctype="multipart/form-data" action="<?= $url->out() ?>" class="card card-body">
<h3>Prepare learning material</h3>
<?php if (!empty($gemini['secret'])) { ?><label for="provider">AI provider receiving your reviewed text</label><select class="form-control mb-2" id="provider" name="provider"><option value="moodle">Moodle default</option><option value="gemini" <?= $provider==='gemini'?'selected':'' ?>>LightYears AI</option></select><?php } ?>
<label for="document">Read a worksheet or textbook extract</label>
<input type="file" name="document" id="document" accept="application/pdf,image/jpeg,image/png" aria-describedby="filehelp">
<small id="filehelp">PDF, JPG or PNG up to 5 MB. Read up to three PDF pages at a time. For photos and scans, use clear printed English text.</small>
<label for="firstpage" class="mt-2">PDF starting page</label><input type="number" name="firstpage" id="firstpage" value="<?= optional_param('firstpage',1,PARAM_INT) ?>" min="1" class="form-control mb-2">
<button type="submit" formnovalidate name="action" value="read" class="btn btn-outline-primary mb-3">Read file into source text</button>
<label for="mode">What would you like to do?</label>
<select id="mode" name="mode" class="form-control mb-2"><option value="quiz">Create a self-marking exercise</option>
<?php if ($canpage) { ?><option value="lesson" <?= $mode === 'lesson' ? 'selected' : '' ?>>Add lessons to this course</option><?php } ?>
<?php if ($canpage && $class) { ?><option value="course" <?= $mode === 'course' ? 'selected' : '' ?>>Create a new course for <?= $class[0]->get_formatted_name() ?></option><?php } ?>
<option value="feedback" <?= $mode === 'feedback' ? 'selected' : '' ?>>Suggest feedback on anonymised writing</option></select>
<label for="title">Title or brief marking guide</label><input class="form-control mb-2" id="title" name="title" maxlength="160" required value="<?= s($title) ?>">
<label for="source">Source text for Zimsoft</label><textarea class="form-control mb-2" rows="6" id="source" name="source" maxlength="3600" required><?= s($source) ?></textarea>
<p>The school’s AI provider receives this text. Leave out names and personal details. For quizzes, paste up to three questions.</p>
<?php if (!$accepted) { ?><details><summary>Moodle AI usage policy</summary><?= get_string('userpolicy', 'core_ai') ?></details><label><input type="checkbox" name="policy" required value="1"> I accept the Moodle AI usage policy.</label><?php } ?>
<input type="hidden" name="sesskey" value="<?= sesskey() ?>">
<button class="btn btn-primary" name="action" value="draft">Generate draft</button>
<?php if ($canpage) { ?><button class="btn btn-outline-secondary mt-2" formnovalidate name="action" value="extractlesson">Use source text as a lesson without AI</button><?php } ?>
</form>
<details class="card card-body mt-3" <?= $error ? 'open' : '' ?>><summary>Enter a question without AI</summary>
<form method="post" action="<?= $url->out() ?>" class="mt-3">
<label for="manualtitle">Quiz title</label><input class="form-control mb-2" id="manualtitle" name="title" maxlength="160" required value="<?= s($title) ?>">
<label for="question">Question</label><textarea id="question" class="form-control mb-2" name="question" required><?= s($question ?? $source) ?></textarea>
<?php foreach (['A','B','C','D'] as $index=>$letter) { ?>
<label for="option<?= $index ?>">Answer <?= $letter ?></label><input class="form-control mb-2" id="option<?= $index ?>" name="options[]" maxlength="500" required value="<?= s($options[$index] ?? '') ?>">
<?php } ?>
<label for="correct">Correct answer</label><select id="correct" name="correct" required class="form-control mb-3"><option value="">Choose an answer</option><?php foreach (['A','B','C','D'] as $i=>$letter) { ?><option value="<?= $i ?>" <?= ($correct ?? null) === $i ? 'selected' : '' ?>><?= $letter ?></option><?php } ?></select>
<input type="hidden" name="sesskey" value="<?= sesskey() ?>"><button class="btn btn-outline-primary" name="action" value="manual">Review question</button>
</form></details>
<?php echo $OUTPUT->footer();

