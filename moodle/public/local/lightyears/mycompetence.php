<?php
// A person's own competencies: standards, evidence, feedback, training, reassessment and professional development.
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/complib.php');
use local_lightyears\competency;

require_login();
$id = optional_param('id', 0, PARAM_INT);
$o = $id ? $DB->get_record('local_lightyears_occasion', ['id' => $id, 'userid' => $USER->id], '*', MUST_EXIST) : null;
$url = ly_url('mycompetence', $id ? ['id' => $id] : []);
ly_page($url, 'My competencies', context_system::instance());
header('Cache-Control: private, no-store');

ly_c_handle($url, function(string $action) use ($id) {
    switch ($action) {
        case 'evidence':
            ly_c_add_evidence($id);
            break;
        case 'done':
            competency::complete_activity(required_param('activityid', PARAM_INT));
            break;
        case 'request':
            competency::request_reassessment(required_param('decisionid', PARAM_INT), required_param('reason', PARAM_TEXT));
            break;
        case 'cpd':
            competency::add_cpd(required_param('title', PARAM_TEXT), required_param('kind', PARAM_ALPHA), required_param('hours', PARAM_RAW_TRIMMED),
                required_param('reflection', PARAM_TEXT), (int)strtotime(required_param('date', PARAM_TEXT)));
            break;
        case 'self':
            $old = $GLOBALS['DB']->get_record('local_lightyears_occasion', ['id' => $id, 'userid' => $GLOBALS['USER']->id], '*', MUST_EXIST);
            return ly_url('assess', ['id' => competency::open((int)$old->versionid, (int)$old->userid, (int)$old->courseid, 'self')]);
        default:
            ly_error('Unknown action.');
    }
});

echo $OUTPUT->header();
if ($o) {
    $v = $DB->get_record('local_lightyears_compver', ['id' => $o->versionid], '*', MUST_EXIST);
    $parts = competency::parts((int)$v->id);
    $decision = $DB->get_record('local_lightyears_decision', ['occasionid' => $id], '*', IGNORE_MULTIPLE);
    echo ly_ui_banner(competency::MODES[$o->mode] . ' · Attempt ' . $o->attempt, $v->name, $v->purpose, [['My competencies', ly_url('mycompetence'), false]]);
    echo html_writer::tag('p', ly_c_standing($v) . ' ' . ly_c_state($decision ? $decision->state : 'notassessed'));
    echo ly_c_details('What you need to show', html_writer::tag('p', s($v->minstandard)) . html_writer::alist(array_map(fn($s) => s($s->description), $parts['steps']), null, 'ol') .
        html_writer::tag('p', 'Evidence: ' . s($v->evidencereq)), true);
    // Judgements are shown once a decision is made. Until then the assessor may still change them.
    $judged = $decision ? competency::judgements($id) : [];
    echo ly_ui_table('What is assessed', ['Criterion', 'Result'], array_map(fn($c) => [s($c->label) . html_writer::div(s($c->indicator), 'ly-note'),
        isset($judged[(int)$c->id]) ? s(competency::OUTCOMES[$judged[(int)$c->id]->outcome]) . html_writer::div(s($judged[(int)$c->id]->comment), 'ly-note') : 'Not released yet'], $parts['criteria']));
    if ($decision) {
        echo ly_ui_section('Feedback') . html_writer::tag('p', nl2br(s($decision->feedback)));
    }
    foreach ($DB->get_records('local_lightyears_compnote', ['occasionid' => $id, 'visible' => 1], 'id') as $n) {
        echo html_writer::tag('p', nl2br(s($n->body)) . html_writer::div(ly_c_name((int)$n->userid) . ', ' . s(ly_c_date((int)$n->timecreated)), 'ly-note'));
    }
    echo ly_ui_section('My evidence', 'Evidence shows what you can do. Your assessor checks it against the standard.') . ly_c_evidence_table($o, $parts['criteria'], null);
    if ($o->status === 'open') {
        $mine = $DB->get_records_menu('local_lightyears_evidence', ['occasionid' => $id, 'creatorid' => $USER->id, 'superseded' => 0], 'id', 'id, title');
        echo ly_c_details('Add evidence', ly_c_evidence_form($url, $parts['criteria'], false, $mine), true);
        if ($o->mode !== 'self') {
            echo ly_form($url, 'self', 'Assess myself', '');
        }
    }
    if ($decision && !in_array($decision->state, ['advanced', 'na'], true)) {
        $asked = $DB->get_records('local_lightyears_reassess', ['decisionid' => $decision->id], 'id DESC', '*', 0, 1);
        if ($asked) {
            $r = reset($asked);
            echo html_writer::tag('p', s('Reassessment ' . $r->status . ($r->scheduled ? ' for ' . ly_c_date((int)$r->scheduled) : '')));
        } else {
            echo ly_c_details('Ask for reassessment', ly_form($url, 'request', 'Ask', '<input type="hidden" name="decisionid" value="' . (int)$decision->id . '">' .
                ly_c_text('reason', 'What have you done to improve?', '', true, 3)));
        }
    }
} else {
    echo ly_ui_banner('Competency', 'My competencies', 'What you can show you can do, and what to work on next.');
    $rows = array_map(fn($c) => [html_writer::link(ly_url('mycompetence', ['id' => $c->latest->id]), s($c->name)) . html_writer::div(s($c->standing), 'ly-note'),
        ly_c_state($c->state), (int)$c->attempts, $c->feedback === '' ? '–' : s($c->feedback)], competency::summary((int)$USER->id));
    echo $rows ? ly_ui_table('My competencies', ['Competency', 'Result', 'Assessments', 'Latest feedback'], $rows)
        : ly_ui_empty('Nothing assigned yet', 'When a teacher starts an assessment with you, it appears here.');
    $todo = $DB->get_records_sql('SELECT a.*, p.title AS pathway, p.duedate FROM {local_lightyears_pathact} a JOIN {local_lightyears_pathway} p ON p.id = a.pathwayid
        WHERE p.userid = ? ORDER BY a.status DESC, p.duedate, a.sortorder', [$USER->id]);
    if ($todo) {
        echo ly_ui_table('My training', ['Activity', 'Pathway', 'Due', 'Status'], array_map(fn($a) => [ly_c_link($a->url, $a->title), s($a->pathway), s(ly_c_date((int)$a->duedate)),
            $a->status === 'done' ? ly_ui_badge('Done', 'ok') : ly_form($url, 'done', 'Mark as done', '<input type="hidden" name="activityid" value="' . (int)$a->id . '">')], $todo));
    }
    $roles = ly_user_roles();
    $cpd = $DB->get_records('local_lightyears_cpd', ['userid' => $USER->id], 'datedone DESC');
    if ($roles['teacher'] || $cpd) {
        if ($cpd) {
            echo ly_ui_table('My professional development', ['Activity', 'Date', 'Hours', 'What changed'], array_map(fn($c) => [s($c->title), s(ly_c_date((int)$c->datedone)), s($c->hours), s($c->reflection)], $cpd));
        }
        echo ly_c_details('Record professional development', ly_form($url, 'cpd', 'Save', ly_c_text('title', 'Title', '', true, 0, 200) .
            ly_c_select('kind', 'Kind', ['course' => 'Course', 'workshop' => 'Workshop', 'coaching' => 'Coaching', 'reading' => 'Reading', 'observation' => 'Observing a colleague']) .
            '<label class="d-block mb-3">Date <input class="form-control" type="date" name="date" required></label>' .
            '<label class="d-block mb-3">Hours <input class="form-control" type="number" name="hours" min="0.5" max="500" step="0.5" required></label>' .
            ly_c_text('reflection', 'What changed in your practice', '', true, 3)));
    }
}
echo $OUTPUT->footer();
