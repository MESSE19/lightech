<?php
// Part of the LightYears school portal.
// Handwritten work marker. The AI reads and suggests; the teacher corrects, approves and saves the grade.
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/registerlib.php');
require_once(__DIR__ . '/uilib.php');
require_once(__DIR__ . '/ailib.php');
require_once(__DIR__ . '/markerlib.php');
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once($CFG->dirroot . '/grade/grading/lib.php');

$course = get_course(required_param('courseid', PARAM_INT));
require_login($course);
$modules = [];
foreach (get_fast_modinfo($course)->get_instances_of('assign') as $cm) {
    if ($cm->uservisible && !$cm->deletioninprogress && has_capability('mod/assign:grade', $cm->context)) {
        $modules[$cm->id] = $cm;
    }
}
if (!$modules) {
    require_capability('mod/assign:grade', context_course::instance($course->id));
}
$cmid = optional_param('cmid', 0, PARAM_INT);
$uid = optional_param('student', 0, PARAM_INT);
$cm = $cmid ? ($modules[$cmid] ?? ly_error('Choose an assignment you can mark.')) : null;
$url = ly_url('marker', array_filter(['courseid' => $course->id, 'cmid' => $cmid, 'student' => $uid]));
ly_page($url, 'Mark handwritten work', context_course::instance($course->id));
$PAGE->set_course($course);
header('Cache-Control: private, no-store');

$people = $files = [];
$record = null;
if ($cm) {
    $assign = new assign($cm->context, $cm, $course);
    $instance = $assign->get_instance();
    $groups = [0];
    if (groups_get_activity_groupmode($cm) == SEPARATEGROUPS && !has_capability('moodle/site:accessallgroups', $cm->context)) {
        $groups = array_keys(groups_get_activity_allowed_groups($cm));
    }
    foreach ($groups as $group) {
        foreach ($assign->list_participants($group, false) as $u) {
            if ($assign->can_view_submission($u->id)) {
                $people[$u->id] = $instance->blindmarking ? 'Participant ' . $assign->get_uniqueid_for_user($u->id) : fullname($u);
            }
        }
    }
    if ($uid) {
        if (!isset($people[$uid])) {
            ly_error('This submission is unavailable.');
        }
        $submission = $instance->teamsubmission ? null : $assign->get_user_submission($uid, false);
        if ($submission) {
            foreach (get_file_storage()->get_area_files($cm->context->id, 'assignsubmission_file', 'submission_files', $submission->id, 'filename', false) as $f) {
                if (in_array($f->get_mimetype(), ['application/pdf', 'image/jpeg', 'image/png'], true) && $f->get_filesize() <= 10485760) {
                    $files[$f->get_id()] = $f;
                }
            }
        }
        $latest = $DB->get_records('local_lightyears_scriptmark', ['cmid' => $cmid, 'studentid' => $uid], 'id DESC', '*', 0, 1);
        $record = $latest ? reset($latest) : null;
    }
}

$error = '';
if ($cm && $uid && $_SERVER['REQUEST_METHOD'] === 'POST') {
    ly_post();
    $action = required_param('action', PARAM_ALPHA);
    try {
        if ($action === 'read') {
            if (!ly_ai_allowed('marker')) {
                ly_error('The site administrator has not switched on the handwritten work marker.');
            }
            $file = $files[required_param('fileid', PARAM_INT)] ?? null;
            if (!$file) {
                ly_error('Choose one of the files the learner handed in.');
            }
            $schemetext = required_param('scheme', PARAM_RAW);
            $scheme = ly_marker_scheme(clean_param($schemetext, PARAM_TEXT));
            [$system, $prompt] = ly_marker_prompt($scheme, $cm->name);
            \core\session\manager::write_close(); // The AI may take a minute; do not block the teacher's other tabs.
            core_php_time_limit::raise(150);
            $answer = ly_ai_ask($system, $prompt, 8000, true, [[$file->get_mimetype(), $file->get_content()]]);
            $result = ly_marker_parse($answer, $scheme);
            $DB->insert_record('local_lightyears_scriptmark', (object)['courseid' => $course->id, 'cmid' => $cmid, 'studentid' => $uid,
                'filehash' => hash('sha256', $file->get_contenthash()), 'filename' => core_text::substr($file->get_filename(), 0, 200),
                'scheme' => json_encode($scheme), 'transcript' => $result['transcript'], 'suggestion' => json_encode($result['questions']),
                'status' => 'suggested', 'markerid' => $USER->id, 'timecreated' => time(), 'timemodified' => time()]);
            redirect($url);
        } else if ($action === 'approve') {
            if (!$record || $record->status !== 'suggested' || (int)$record->id !== required_param('recordid', PARAM_INT)) {
                ly_error('These marks were changed or already approved. Open the page again.');
            }
            if (!optional_param('checked', 0, PARAM_BOOL)) {
                ly_error('Confirm that you compared the marks with the original work.');
            }
            $final = ly_marker_final(json_decode($record->scheme, true), optional_param_array('mark', [], PARAM_RAW_TRIMMED),
                optional_param_array('comment', [], PARAM_TEXT));
            $overall = trim(optional_param('overall', '', PARAM_TEXT));
            $advanced = get_grading_manager($cm->context, 'mod_assign', 'submissions')->get_active_method();
            $tx = $DB->start_delegated_transaction();
            $DB->update_record('local_lightyears_scriptmark', (object)['id' => $record->id, 'final' => json_encode($final + ['overall' => $overall]),
                'status' => 'approved', 'total' => (string)$final['total'], 'markerid' => $USER->id, 'timemodified' => time()]);
            if (!$advanced && $instance->grade > 0) {
                $feedback = '';
                foreach ($final['questions'] as $q) {
                    $feedback .= html_writer::tag('li', s($q['question'] . ': ' . $q['mark'] . ' / ' . $q['max'] . ($q['comment'] !== '' ? '. ' . $q['comment'] : '')));
                }
                $assign->save_grade($uid, (object)['grade' => format_float($instance->grade * $final['total'] / $final['possible'], 2),
                    'attemptnumber' => -1, 'addattempt' => 0, 'workflowstate' => '', 'applytoall' => 0, 'sendstudentnotifications' => 0,
                    'assignfeedbackcomments_editor' => ['text' => html_writer::tag('p', s($overall)) . html_writer::tag('ul', $feedback), 'format' => FORMAT_HTML]]);
            }
            $tx->allow_commit();
            if ($advanced || $instance->grade <= 0) {
                redirect(new moodle_url('/mod/assign/view.php', ['id' => $cmid, 'action' => 'grader', 'userid' => $uid]),
                    'Marks saved. This assignment uses its own marking guide or scale, so enter the grade there.');
            }
            redirect(ly_url('marker', ['courseid' => $course->id, 'cmid' => $cmid]), 'Marks approved and saved to the gradebook.');
        }
    } catch (InvalidArgumentException | UnexpectedValueException | moodle_exception $e) {
        $error = $e->getMessage();
    }
}

echo $OUTPUT->header();
echo ly_ui_banner('Teacher workspace', 'Mark handwritten work', 'The AI reads the handwriting and suggests marks from your marking scheme. You check, change and approve every mark.',
    [['Back to Teacher workspace', ly_url('hub'), false]]);
if ($error) {
    echo $OUTPUT->notification(s($error));
}
if (!ly_ai_allowed('marker')) {
    echo ly_ui_empty('The handwritten work marker is off', is_siteadmin()
        ? 'Switch it on under AI connection. Photos of learners’ work are sent to the AI service you connected.' : 'Ask the site administrator to switch it on.',
        is_siteadmin() ? ly_url('gemini') : null, 'Open AI connection');
}
if (!$modules) {
    echo ly_ui_empty('No assignments to mark', 'Add an assignment that accepts files. Learners upload a photo or scan of their work.');
    echo $OUTPUT->footer();
    exit;
}
echo html_writer::start_tag('form', ['method' => 'get', 'class' => 'ly-filter']),
    html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'courseid', 'value' => $course->id]),
    html_writer::label('Assignment', 'ly-m-cm'), html_writer::select(array_map(fn($m) => $m->name, $modules), 'cmid', $cmid, ['' => 'Choose'], ['id' => 'ly-m-cm']);
if ($cm) {
    echo html_writer::label('Learner', 'ly-m-u'), html_writer::select($people, 'student', $uid, ['' => 'Choose'], ['id' => 'ly-m-u']);
}
echo html_writer::tag('button', 'Open', ['class' => 'ly-btn ly-btn-primary']), html_writer::end_tag('form');

if ($cm && $uid) {
    if ($instance->teamsubmission) {
        echo ly_ui_empty('Group work', 'This marker handles individual work only. Use Moodle’s grader for group submissions.');
    } else if (!$files) {
        echo ly_ui_empty('Nothing to read yet', 'This learner has not handed in a PDF, JPG or PNG of up to 10 MB.');
    } else {
        $links = [];
        foreach ($files as $id => $f) {
            $links[] = html_writer::link(moodle_url::make_pluginfile_url($f->get_contextid(), $f->get_component(), $f->get_filearea(), $f->get_itemid(),
                $f->get_filepath(), $f->get_filename()), s($f->get_filename()), ['target' => '_blank', 'rel' => 'noopener']);
        }
        echo html_writer::tag('p', 'Original work (opens in a new tab): ' . implode(', ', $links));
        if ($record) {
            $scheme = json_decode($record->scheme, true);
            $done = $record->status === 'approved' ? json_decode($record->final, true) : null;
            echo ly_ui_section($done ? 'Approved marks' : 'Suggested marks, not saved yet',
                $done ? 'Approved ' . userdate($record->timemodified) . '. Read the work again to mark it again.' : 'Rows marked “Check” need the closest look.');
            $rows = [];
            foreach (json_decode($record->suggestion, true) as $i => $q) {
                $value = $done ? $done['questions'][$i]['mark'] : $q['mark'];
                $rows[] = [s($q['question']), $q['confidence'] === 'high' ? ly_ui_badge('Read clearly', 'ok') : ly_ui_badge('Check', 'warn'),
                    ($q['evidence'] !== '' ? '“' . s($q['evidence']) . '”' : 'No answer found') . html_writer::div(s($q['why']), 'ly-note'),
                    ($done ? s($value) : html_writer::empty_tag('input', ['type' => 'number', 'step' => '0.5', 'min' => 0, 'max' => $q['max'], 'required' => 'required',
                        'name' => "mark[$i]", 'value' => $value, 'form' => 'ly-m-approve', 'class' => 'form-control', 'aria-label' => 'Mark for question ' . $q['question']])) . ' / ' . s($q['max']),
                    $done ? s($done['questions'][$i]['comment']) : html_writer::empty_tag('input', ['type' => 'text', 'maxlength' => 1000, 'name' => "comment[$i]",
                        'value' => $q['next'], 'form' => 'ly-m-approve', 'class' => 'form-control', 'aria-label' => 'Comment for question ' . $q['question']])];
            }
            echo ly_ui_table('Marks by question', ['Question', 'Reading', 'Evidence found', 'Mark', 'Comment for the learner'], $rows);
            echo html_writer::tag('details', html_writer::tag('summary', 'What the AI read') . html_writer::tag('div', nl2br(s($record->transcript)), ['class' => 'ly-ai-out']));
            if ($done) {
                echo html_writer::tag('p', 'Total: ' . s($done['total'] . ' / ' . $done['possible']));
            } else {
                echo str_replace('<form ', '<form id="ly-m-approve" ', ly_form($url, 'approve', 'Approve and save grade',
                    '<input type="hidden" name="recordid" value="' . (int)$record->id . '">' .
                    '<label class="d-block mb-3">Overall comment<textarea class="form-control" name="overall" maxlength="4000" rows="3"></textarea></label>' .
                    '<label class="d-block mb-3"><input type="checkbox" name="checked" value="1" required> I compared these marks with the original work.</label>'));
            }
        }
        if (ly_ai_allowed('marker')) {
            $names = array_map(fn($f) => $f->get_filename(), $files);
            $previous = $record ?: $DB->get_record_sql('SELECT * FROM {local_lightyears_scriptmark} WHERE cmid = ? ORDER BY id DESC', [$cmid], IGNORE_MULTIPLE);
            $saved = $previous ? implode("\n", array_map(fn($r) => implode(' | ', $r), json_decode($previous->scheme, true))) : '';
            echo ly_ui_section($record ? 'Read the work again' : 'Read the work', 'One question on each line: question | marks | what earns the marks. The learner’s name is not sent.');
            echo ly_form($url, 'read', 'Read and suggest marks', '<label class="d-block mb-3">File ' . html_writer::select($names, 'fileid', '', false) . '</label>' .
                '<label class="d-block mb-3">Marking scheme<textarea class="form-control" name="scheme" rows="8" required maxlength="8000" placeholder="1a | 2 | names the river">' . s($saved) . '</textarea></label>');
        }
    }
}
echo $OUTPUT->footer();
