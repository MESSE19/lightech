<?php
// Shared page helpers for the competency screens. The rules are in classes/competency.php.
defined('MOODLE_INTERNAL') || die();
require_once(__DIR__ . '/registerlib.php');
require_once(__DIR__ . '/uilib.php');

use local_lightyears\competency;

/** Tones make the difference between poor performance and missing evidence visible; the text always says it too. */
function ly_c_state(string $state): string {
    return ly_ui_badge(competency::STATES[$state] ?? $state,
        ['competent' => 'ok', 'advanced' => 'ok', 'notyet' => 'warn', 'insufficient' => 'info'][$state] ?? 'muted');
}

function ly_c_standing(stdClass $v): string {
    return ly_ui_badge(competency::standing($v), $v->status === 'validated' ? 'ok' : 'warn');
}

function ly_c_text(string $name, string $label, string $value = '', bool $required = true, int $rows = 0, int $max = 10000): string {
    $attrs = ['name' => $name, 'class' => 'form-control', 'maxlength' => $max] + ($required ? ['required' => 'required'] : []);
    return html_writer::tag('label', s($label) . ($rows ? html_writer::tag('textarea', s($value), $attrs + ['rows' => $rows])
        : html_writer::empty_tag('input', $attrs + ['type' => 'text', 'value' => $value])), ['class' => 'd-block mb-3']);
}

function ly_c_select(string $name, string $label, array $options, $value = ''): string {
    return html_writer::tag('label', s($label) . ' ' . html_writer::select($options, $name, $value, false, ['class' => 'custom-select']), ['class' => 'd-block mb-3']);
}

function ly_c_details(string $title, string $body, bool $open = false): string {
    return html_writer::tag('details', html_writer::tag('summary', s($title)) . $body, ['class' => 'ly-panel'] + ($open ? ['open' => 'open'] : []));
}

function ly_c_date(int $time): string {
    return $time ? userdate($time, get_string('strftimedate', 'langconfig')) : '–';
}

function ly_c_name(int $id): string {
    $u = $id ? core_user::get_user($id) : null;
    return $u ? s(fullname($u)) : '–';
}

function ly_c_link(?string $url, string $label): string {
    return $url && str_starts_with($url, 'https://') ? html_writer::link($url, s($label), ['target' => '_blank', 'rel' => 'noopener noreferrer']) : s($label);
}

/** Run a posted action and return to the page with the result as a message. */
function ly_c_handle(moodle_url $url, callable $work): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }
    ly_post();
    try {
        $target = $work(required_param('action', PARAM_ALPHA));
    } catch (required_capability_exception $e) {
        throw $e;
    } catch (moodle_exception $e) {
        redirect($url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
    redirect($target instanceof moodle_url ? $target : $url, 'Saved.', null, \core\output\notification::NOTIFY_SUCCESS);
}

/** Validate an uploaded evidence file. Returns null when none was chosen. */
function ly_c_upload(): ?array {
    $file = $_FILES['evidencefile'] ?? null;
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || $file['size'] > 20 * 1024 * 1024) {
        ly_error('Choose a file of up to 20 MB and try again.');
    }
    $allowed = ['pdf' => ['application/pdf'], 'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'mp3' => ['audio/mpeg'], 'mp4' => ['video/mp4']];
    $name = clean_filename($file['name']);
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!isset($allowed[$ext]) || !in_array((new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']), $allowed[$ext], true)) {
        ly_error('Upload a PDF, Word, JPG, PNG, MP3 or MP4 file.');
    }
    return [$file['tmp_name'], $name];
}

function ly_c_add_evidence(int $occasionid): void {
    global $DB, $USER;
    $upload = ly_c_upload();
    $tx = $DB->start_delegated_transaction();
    $id = competency::add_evidence($occasionid, required_param('criterionid', PARAM_INT), ['etype' => required_param('etype', PARAM_ALPHA),
        'title' => required_param('title', PARAM_TEXT), 'source' => required_param('source', PARAM_TEXT), 'url' => optional_param('url', '', PARAM_RAW_TRIMMED),
        'content' => optional_param('content', '', PARAM_TEXT), 'hasfile' => (bool)$upload], optional_param('replacesid', 0, PARAM_INT));
    if ($upload) {
        get_file_storage()->create_file_from_pathname(['contextid' => context_system::instance()->id, 'component' => 'local_lightyears',
            'filearea' => 'evidence', 'itemid' => $id, 'filepath' => '/', 'filename' => $upload[1], 'userid' => $USER->id], $upload[0]);
    }
    $tx->allow_commit();
}

function ly_c_evidence_form(moodle_url $url, array $criteria, bool $assessor, array $mine = []): string {
    $types = competency::EVIDENCE;
    if (!$assessor) {
        $types = array_diff_key($types, array_flip(['observation', 'note', 'moderation', 'marking', 'external']));
    }
    $form = ly_form($url, 'evidence', 'Add evidence', ly_c_select('criterionid', 'Criterion', array_map(fn($c) => $c->label, $criteria)) .
        ly_c_select('etype', 'Type', $types) . ly_c_text('title', 'Title', '', true, 0, 200) .
        ly_c_text('source', 'Where it comes from', '', true, 0, 200) .
        '<label class="d-block mb-3">File, up to 20 MB (PDF, Word, JPG, PNG, MP3 or MP4)<input class="form-control" type="file" name="evidencefile"></label>' .
        ly_c_text('url', 'Link to video, audio or a document (https)', '', false, 0, 1000) . ly_c_text('content', 'Written evidence or description', '', false, 4) .
        ($mine ? ly_c_select('replacesid', 'Replaces an earlier version (same criterion)', [0 => 'No, this is new evidence'] + $mine) : ''));
    return str_replace('<form ', '<form enctype="multipart/form-data" ', $form);
}

/** Evidence table. Verification controls appear only for an assessor while the assessment is open. */
function ly_c_evidence_table(stdClass $o, array $criteria, ?moodle_url $verifyurl): string {
    global $DB;
    $rows = [];
    $fs = get_file_storage();
    foreach ($DB->get_records('local_lightyears_evidence', ['occasionid' => $o->id], 'id') as $e) {
        $files = '';
        foreach ($fs->get_area_files(context_system::instance()->id, 'local_lightyears', 'evidence', $e->id, 'filename', false) as $f) {
            $files .= html_writer::div(html_writer::link(moodle_url::make_pluginfile_url($f->get_contextid(), 'local_lightyears', 'evidence', $e->id, '/',
                $f->get_filename(), true), s($f->get_filename())));
        }
        $state = $e->superseded ? ly_ui_badge('Replaced by a newer version', 'muted')
            : ly_ui_badge(['pending' => 'Waiting for review', 'verified' => 'Verified', 'rejected' => 'Not accepted'][$e->verification],
                ['pending' => 'info', 'verified' => 'ok', 'rejected' => 'warn'][$e->verification]);
        $controls = '';
        if ($verifyurl && !$e->superseded && $o->status === 'open') {
            $controls = ly_form($verifyurl, 'verify', 'Save', '<input type="hidden" name="evidenceid" value="' . (int)$e->id . '">' .
                ly_c_select('accept', 'Decision', [1 => 'Accept as genuine and relevant', 0 => 'Do not accept']) . ly_c_text('comment', 'Comment', '', false, 0, 1000));
        }
        $rows[] = [ly_c_link($e->url, $e->title) . $files . ($e->content ? html_writer::div(nl2br(s($e->content)), 'ly-note') : ''),
            s($criteria[$e->criterionid]->label ?? ''), s(competency::EVIDENCE[$e->etype]) . html_writer::div(s($e->source), 'ly-note'),
            ly_c_name((int)$e->creatorid) . html_writer::div(s('Version ' . $e->version . ', ' . ly_c_date((int)$e->timecreated)), 'ly-note'),
            $state . ($e->reviewerid ? html_writer::div(ly_c_name((int)$e->reviewerid) . ': ' . s($e->comment ?: 'No comment'), 'ly-note') : '') . $controls];
    }
    return $rows ? ly_ui_table('Evidence', ['Evidence', 'Criterion', 'Type and source', 'Added by', 'Review'], $rows)
        : ly_ui_empty('No evidence yet', 'Add work, a file, a link or a written record for a criterion.');
}
