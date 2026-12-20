<?php
defined('MOODLE_INTERNAL') || die();

function lightyears_quiz_items($items): array {
    if (!is_array($items) || !$items || count($items) > 3) {
        throw new UnexpectedValueException('Expected one to three questions.');
    }
    foreach ($items as $item) {
        if (!is_array($item) || !is_string($item['question'] ?? null) || !trim($item['question'])
                || !is_array($item['options'] ?? null) || !array_is_list($item['options'])
                || count($item['options']) !== 4 || !is_int($item['correct'] ?? null)
                || $item['correct'] < 0 || $item['correct'] > 3) {
            throw new UnexpectedValueException('Incomplete question.');
        }
        foreach ($item['options'] as $option) {
            if (!is_string($option) || trim($option) === '') {
                throw new UnexpectedValueException('Empty answer.');
            }
        }
        if (count(array_unique(array_map('trim', $item['options']))) !== 4) {
            throw new UnexpectedValueException('Repeated answer.');
        }
    }
    return $items;
}

function lightyears_assessment_allowance(): bool {
    global $DB, $USER;
    $lock = \core\lock\lock_config::get_lock_factory('local_lightyears')->get_lock('zimsoft-quota', 5);
    if (!$lock) {
        return false;
    }
    try {
        $day = gmdate('Ymd');
        $count = static function ($value) use ($day) {
            [$date, $used] = array_pad(explode('/', (string)$value, 2), 2, 0);
            return $date === $day ? (int)$used : 0;
        };
        $global = $count($DB->get_field('config_plugins', 'value', ['plugin'=>'local_lightyears', 'name'=>'zimsoftusage']));
        $user = $count($DB->get_field('user_preferences', 'value', ['userid'=>$USER->id, 'name'=>'zimsoftusage']));
        if ($user >= 3 || $global >= 30) {
            return false;
        }
        $tx = $DB->start_delegated_transaction();
        set_config('zimsoftusage', $day.'/'.($global + 1), 'local_lightyears');
        set_user_preference('zimsoftusage', $day.'/'.($user + 1));
        $tx->allow_commit();
        return true;
    } finally {
        $lock->release();
    }
}

function lightyears_publish_quiz($course, string $title, array $items): int {
    global $CFG, $DB;
    require_once($CFG->dirroot.'/course/modlib.php');
    require_once($CFG->dirroot.'/mod/quiz/locallib.php');
    require_once($CFG->libdir.'/questionlib.php');
    $tx = $DB->start_delegated_transaction();
    try {
        [, , , , $data] = prepare_new_moduleinfo_data($course, 'quiz', 0);
        $data->name = $title;
        $data->grade = count($items);
        $data->attempts = 1;
        $data->preferredbehaviour = 'deferredfeedback';
        $data->grademethod = QUIZ_GRADEHIGHEST;
        $data->quizpassword = '';
        $data->timeopen = $data->timeclose = $data->timelimit = 0;
        $data->overduehandling = 'autosubmit';
        $data->shuffleanswers = 1;
        $data->questionsperpage = 1;
        $data->marksopen = $data->marksimmediately = $data->marksclosed = 1;
        $data->attemptduring = $data->attemptimmediately = $data->attemptopen = 1;
        $module = create_module($data);
        $ctx = context_module::instance($module->coursemodule);
        require_capability('mod/quiz:manage', $ctx);
        require_capability('moodle/question:add', $ctx);
        $category = question_get_default_category($ctx->id, true);
        $settings = \mod_quiz\quiz_settings::create($module->instance);
        $quiz = $settings->get_quiz();
        $plain = static fn($text) => ['text'=>$text, 'format'=>FORMAT_PLAIN];
        foreach ($items as $item) {
            $form = (object)[
                'category'=>(string)$category->id, 'name'=>core_text::substr($item['question'], 0, 180),
                'questiontext'=>$plain($item['question']), 'generalfeedback'=>$plain(''), 'defaultmark'=>1,
                'single'=>1, 'shuffleanswers'=>1, 'answernumbering'=>'abc', 'showstandardinstruction'=>1,
                'answer'=>array_map($plain, $item['options']), 'fraction'=>array_fill(0, 4, 0),
                'feedback'=>array_fill(0, 4, $plain('')), 'correctfeedback'=>$plain(''),
                'incorrectfeedback'=>$plain(''), 'partiallycorrectfeedback'=>$plain(''),
            ];
            $form->fraction[$item['correct']] = 1;
            $q = question_bank::get_qtype('multichoice')->save_question((object)['qtype'=>'multichoice'], $form);
            quiz_require_question_use($q->id);
            quiz_add_quiz_question($q->id, $quiz);
        }
        $settings->get_grade_calculator()->recompute_quiz_sumgrades();
        $tx->allow_commit();
        return (int)$module->coursemodule;
    } catch (Throwable $e) {
        $tx->rollback($e);
        throw $e;
    }
}

