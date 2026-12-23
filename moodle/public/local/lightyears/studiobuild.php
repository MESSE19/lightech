<?php
// Part of the LightYears school portal.
// Builds native Moodle content (sections, pages, quizzes, assignments) from a published Course Studio course,
// and updates it when the course is republished. Runs from cron and from teacher actions.
defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/studiolib.php');

/** What has been built where: [courseid => [studioid => true]]. */
function ly_studio_builds(): array {
    return json_decode(get_config('local_lightyears', 'studiobuilds') ?: '{}', true) ?: [];
}

function ly_studio_map_name(int $courseid, string $studioid): string {
    return 'studiomap_' . $courseid . '_' . substr(sha1($studioid), 0, 16);
}

/**
 * Build or update one studio course inside one Moodle course.
 *
 * @return array [created, updated] counts
 */
function ly_studio_build(stdClass $course, string $studioid, bool $force = false, ?array $plan = null): array {
    global $CFG, $DB;
    require_once($CFG->dirroot . '/course/lib.php');
    require_once($CFG->dirroot . '/course/modlib.php');
    require_once($CFG->libdir . '/resourcelib.php');

    $plan = $plan ?? ly_studio_get('/export/' . rawurlencode($studioid));
    $mapname = ly_studio_map_name($course->id, $studioid);
    $map = json_decode(get_config('local_lightyears', $mapname) ?: '{}', true) ?: [];
    $map += ['version' => 0, 'sections' => [], 'items' => []];
    if (!$force && (int)$map['version'] === (int)($plan['version'] ?? 0)) {
        return [0, 0];
    }
    $created = $updated = 0;
    $player = ly_studio_launch_url($course->id, $studioid)->out(false);
    $playerlink = '<p><a class="btn btn-primary" href="' . s($player) . '">Open the interactive lesson</a></p>';

    foreach ($plan['sections'] ?? [] as $section) {
        $sid = (string)$section['id'];
        $sectionrecord = isset($map['sections'][$sid])
            ? $DB->get_record('course_sections', ['course' => $course->id, 'id' => $map['sections'][$sid]]) : null;
        if (!$sectionrecord) {
            $sectionrecord = course_create_section($course);
            $map['sections'][$sid] = (int)$sectionrecord->id;
        }
        course_update_section($course, $sectionrecord, ['name' => core_text::substr(clean_param($section['title'], PARAM_TEXT), 0, 255),
            'summary' => $section['summary'] ?? '', 'summaryformat' => FORMAT_HTML]);
        $sectionnum = (int)$sectionrecord->section;

        foreach ($section['items'] ?? [] as $item) {
            $iid = (string)$item['id'];
            $name = core_text::substr(clean_param($item['title'], PARAM_TEXT), 0, 250) ?: 'Lesson';
            $html = (string)($item['html'] ?? '') . (!empty($item['needsPlayer']) ? $playerlink : '');
            if (array_key_exists($iid, $map['items'])) {
                $cmid = (int)$map['items'][$iid];
                $cm = $cmid ? get_coursemodule_from_id('', $cmid, $course->id) : false;
                if (!$cm) {
                    $map['items'][$iid] = 0; // A teacher removed it on purpose: do not bring it back.
                    continue;
                }
                // Refresh content in place. Quizzes keep their questions once created (attempts may exist).
                if ($cm->modname === 'page') {
                    $DB->update_record('page', ['id' => $cm->instance, 'name' => $name, 'content' => $html,
                        'contentformat' => FORMAT_HTML, 'timemodified' => time()]);
                } else if ($cm->modname === 'assign') {
                    $DB->update_record('assign', ['id' => $cm->instance, 'name' => $name, 'intro' => $html, 'timemodified' => time()]);
                } else {
                    $DB->set_field($cm->modname, 'name', $name, ['id' => $cm->instance]);
                }
                $updated++;
                continue;
            }
            $cmid = match ($item['type']) {
                'page' => ly_studio_make_page($course, $sectionnum, $name, $html, $item),
                'assign' => ly_studio_make_assign($course, $sectionnum, $name, $html, $item),
                'quiz' => ly_studio_make_quiz($course, $sectionnum, $name, $item),
                default => 0,
            };
            if ($cmid) {
                $map['items'][$iid] = $cmid;
                $created++;
            }
        }
    }
    $map['version'] = (int)($plan['version'] ?? 0);
    set_config($mapname, json_encode($map), 'local_lightyears');
    $builds = ly_studio_builds();
    $builds[$course->id][$studioid] = true;
    set_config('studiobuilds', json_encode($builds), 'local_lightyears');
    rebuild_course_cache($course->id, true);
    return [$created, $updated];
}

function ly_studio_module_data(stdClass $course, string $modname, int $sectionnum, string $name, array $item): stdClass {
    [, , , , $data] = prepare_new_moduleinfo_data($course, $modname, $sectionnum);
    $data->name = $name;
    $data->visible = empty($item['visible']) ? 0 : 1;
    $data->visibleoncoursepage = 1;
    $data->cmidnumber = core_text::substr('lys_' . $item['id'], 0, 100);
    $data->completion = COMPLETION_TRACKING_MANUAL;
    return $data;
}

function ly_studio_make_page(stdClass $course, int $sectionnum, string $name, string $html, array $item): int {
    $data = ly_studio_module_data($course, 'page', $sectionnum, $name, $item);
    $data->introeditor = ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0];
    $data->content = $html; // Moodle reads the editor field only when its own form was submitted.
    $data->contentformat = FORMAT_HTML;
    $data->display = RESOURCELIB_DISPLAY_OPEN;
    $data->printintro = 0;
    $data->printlastmodified = 1;
    $data->printheading = 1;
    $data->revision = 1;
    return (int)add_moduleinfo($data, $course)->coursemodule;
}

function ly_studio_make_assign(stdClass $course, int $sectionnum, string $name, string $html, array $item): int {
    $data = ly_studio_module_data($course, 'assign', $sectionnum, $name, $item);
    $data->introeditor = ['text' => $html, 'format' => FORMAT_HTML, 'itemid' => 0];
    $data->showdescription = 0;
    $data->alwaysshowdescription = 1;
    $data->submissiondrafts = 0;
    $data->requiresubmissionstatement = 0;
    $data->sendnotifications = 0;
    $data->sendlatenotifications = 0;
    $data->sendstudentnotifications = 1;
    $data->allowsubmissionsfromdate = 0;
    $data->duedate = 0;
    $data->cutoffdate = 0;
    $data->gradingduedate = 0;
    $data->grade = max(1, min(1000, (int)($item['grade'] ?? 100)));
    $data->teamsubmission = 0;
    $data->requireallteammemberssubmit = 0;
    $data->teamsubmissiongroupingid = 0;
    $data->blindmarking = 0;
    $data->markingworkflow = 0;
    $data->markingallocation = 0;
    $data->attemptreopenmethod = 'untilpass';
    $data->maxattempts = 1;
    $data->preventsubmissionnotingroup = 0;
    $data->assignsubmission_onlinetext_enabled = 1;
    $data->assignsubmission_onlinetext_wordlimit = 0;
    $data->assignsubmission_onlinetext_wordlimit_enabled = 0;
    $data->assignsubmission_file_enabled = 1;
    $data->assignsubmission_file_maxfiles = 5;
    $data->assignsubmission_file_maxsizebytes = 0;
    $data->assignsubmission_file_filetypes = '';
    $data->assignfeedback_comments_enabled = 1;
    $data->completionsubmit = 0;
    return (int)add_moduleinfo($data, $course)->coursemodule;
}

/** Quiz with native questions: multiple choice (one or many answers), true/false, short answer and essay. */
function ly_studio_make_quiz(stdClass $course, int $sectionnum, string $name, array $item): int {
    global $CFG, $DB;
    require_once($CFG->dirroot . '/mod/quiz/locallib.php');
    require_once($CFG->libdir . '/questionlib.php');
    $questions = array_values(array_filter($item['questions'] ?? [], 'is_array'));
    if (!$questions) {
        return 0;
    }
    $tx = $DB->start_delegated_transaction();
    try {
        $data = ly_studio_module_data($course, 'quiz', $sectionnum, $name, $item);
        $data->introeditor = ['text' => (string)($item['intro'] ?? ''), 'format' => FORMAT_HTML, 'itemid' => 0];
        $data->grade = 10;
        $data->attempts = max(0, min(30, (int)($item['attempts'] ?? 1)));
        $data->grademethod = QUIZ_GRADEHIGHEST;
        $data->preferredbehaviour = 'deferredfeedback';
        $data->quizpassword = '';
        $data->timeopen = !empty($item['opensAt']) ? (int)strtotime($item['opensAt']) : 0;
        $data->timeclose = !empty($item['closesAt']) ? (int)strtotime($item['closesAt']) : 0;
        $data->timelimit = max(0, (int)($item['duration'] ?? 0)) * 60;
        $data->overduehandling = 'autosubmit';
        $data->shuffleanswers = empty($item['shuffleAnswers']) ? 0 : 1;
        $data->questionsperpage = 1;
        $data->marksopen = $data->marksimmediately = $data->marksclosed = 1;
        $data->attemptduring = $data->attemptimmediately = $data->attemptopen = 1;
        $module = create_module($data);
        $ctx = context_module::instance($module->coursemodule);
        $category = question_get_default_category($ctx->id, true);
        $quiz = \mod_quiz\quiz_settings::create($module->instance)->get_quiz();
        $plain = static fn($text) => ['text' => s((string)$text), 'format' => FORMAT_HTML];
        foreach ($questions as $q) {
            $base = ['category' => (string)$category->id, 'name' => core_text::substr(clean_param($q['prompt'] ?? 'Question', PARAM_TEXT), 0, 180),
                'questiontext' => $plain($q['prompt'] ?? ''), 'generalfeedback' => $plain($q['feedback'] ?? ''),
                'defaultmark' => max(0.1, (float)($q['marks'] ?? 1))];
            $options = array_values(array_map('strval', $q['options'] ?? []));
            $answers = array_values(array_map('strval', $q['answers'] ?? []));
            switch ($q['type'] ?? '') {
                case 'single':
                case 'true_false':
                case 'multiple':
                    if (count($options) < 2) {
                        continue 2;
                    }
                    $single = ($q['type'] ?? '') !== 'multiple';
                    $right = max(1, count(array_intersect($options, $answers)));
                    $wrong = max(1, count($options) - $right);
                    $form = (object)($base + ['single' => $single ? 1 : 0, 'shuffleanswers' => 1, 'answernumbering' => 'abc',
                        'showstandardinstruction' => 1, 'answer' => array_map($plain, $options),
                        'fraction' => array_map(fn($o) => in_array($o, $answers, true) ? 1 / $right : ($single ? 0 : -1 / $wrong), $options),
                        'feedback' => array_fill(0, count($options), $plain('')), 'correctfeedback' => $plain(''),
                        'incorrectfeedback' => $plain(''), 'partiallycorrectfeedback' => $plain('')]);
                    $qtype = 'multichoice';
                    break;
                case 'short':
                    if (!$answers) {
                        continue 2;
                    }
                    $form = (object)($base + ['usecase' => 0, 'answer' => $answers,
                        'fraction' => array_fill(0, count($answers), 1), 'feedback' => array_fill(0, count($answers), $plain(''))]);
                    $qtype = 'shortanswer';
                    break;
                case 'essay':
                    $form = (object)($base + ['responseformat' => 'editor', 'responserequired' => 1, 'responsefieldlines' => 12,
                        'minwordlimit' => 0, 'maxwordlimit' => 0, 'attachments' => 0, 'attachmentsrequired' => 0, 'maxbytes' => 0,
                        'filetypeslist' => '', 'graderinfo' => $plain($q['feedback'] ?? ''), 'responsetemplate' => $plain('')]);
                    $qtype = 'essay';
                    break;
                default:
                    continue 2;
            }
            $saved = question_bank::get_qtype($qtype)->save_question((object)['qtype' => $qtype], $form);
            quiz_require_question_use($saved->id);
            quiz_add_quiz_question($saved->id, $quiz, 0, $form->defaultmark);
        }
        \mod_quiz\quiz_settings::create($module->instance)->get_grade_calculator()->recompute_quiz_sumgrades();
        $tx->allow_commit();
        return (int)$module->coursemodule;
    } catch (Throwable $e) {
        $tx->rollback($e);
        throw $e;
    }
}
