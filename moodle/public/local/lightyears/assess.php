<?php
// Assess people against competency standards: diagnose, collect and judge evidence, train, moderate, certify, reassess.
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/complib.php');
use local_lightyears\competency;

$id = optional_param('id', 0, PARAM_INT);
$o = $id ? $DB->get_record('local_lightyears_occasion', ['id' => $id], '*', MUST_EXIST) : null;
$courseid = $o ? (int)$o->courseid : optional_param('courseid', 0, PARAM_INT);
require_login($courseid ?: null);
$ctx = competency::context($courseid);
$url = ly_url('assess', $o ? ['id' => $id] : ['courseid' => $courseid]);
ly_page($url, 'Competency assessment', $ctx);
header('Cache-Control: private, no-store');
$assessor = competency::can('assess', $courseid);
$staffview = $assessor || competency::can('moderate', $courseid) || competency::can('certify', $courseid);
if ($o ? !competency::can_view($o) : !$staffview) {
    throw new required_capability_exception($ctx, 'local/lightyears:assess', 'nopermissions', '');
}
if ($o && (int)$o->userid === (int)$USER->id && $o->mode !== 'self') {
    redirect(ly_url('mycompetence', ['id' => $id]));
}

ly_c_handle($url, function(string $action) use ($id, $courseid) {
    global $DB;
    switch ($action) {
        case 'open':
            return ly_url('assess', ['id' => competency::open(required_param('versionid', PARAM_INT), required_param('userid', PARAM_INT), $courseid,
                required_param('mode', PARAM_ALPHA), optional_param('taskid', 0, PARAM_INT))]);
        case 'evidence':
            ly_c_add_evidence($id);
            break;
        case 'verify':
            $e = $DB->get_record('local_lightyears_evidence', ['id' => required_param('evidenceid', PARAM_INT), 'occasionid' => $id], 'id', MUST_EXIST);
            competency::verify_evidence((int)$e->id, required_param('accept', PARAM_BOOL), optional_param('comment', '', PARAM_TEXT));
            break;
        case 'judge':
            competency::judge($id, required_param('criterionid', PARAM_INT), required_param('outcome', PARAM_ALPHA),
                optional_param('comment', '', PARAM_TEXT), optional_param('reason', '', PARAM_TEXT));
            break;
        case 'deficiency':
            competency::add_deficiency($id, required_param('criterionid', PARAM_INT), required_param('name', PARAM_TEXT), required_param('description', PARAM_TEXT));
            break;
        case 'resolve':
            competency::resolve_deficiency(required_param('deficid', PARAM_INT));
            break;
        case 'pathway':
            $activities = [];
            foreach (preg_split('/\R/u', required_param('activities', PARAM_TEXT)) as $line) {
                $p = array_map('trim', explode('|', $line, 3));
                $activities[] = ['kind' => strtolower($p[0]), 'title' => $p[1] ?? '', 'url' => $p[2] ?? '', 'deficid' => optional_param('deficid', 0, PARAM_INT)];
            }
            competency::create_pathway($id, required_param('title', PARAM_TEXT), (int)strtotime(optional_param('due', '', PARAM_TEXT)), $activities);
            break;
        case 'note':
            competency::add_note($id, required_param('kind', PARAM_ALPHA), required_param('body', PARAM_TEXT), optional_param('visible', 0, PARAM_BOOL));
            break;
        case 'recommend':
            competency::recommend($id, optional_param('moderate', 0, PARAM_BOOL));
            break;
        case 'moderate':
            competency::moderate($id, required_param('agree', PARAM_BOOL), required_param('comment', PARAM_TEXT));
            break;
        case 'decide':
            competency::decide($id, required_param('state', PARAM_ALPHA), optional_param('reason', '', PARAM_TEXT), required_param('feedback', PARAM_TEXT));
            break;
        case 'schedule':
            competency::schedule_reassessment(required_param('decisionid', PARAM_INT), (int)strtotime(required_param('date', PARAM_TEXT)));
            break;
        case 'reassess':
            return ly_url('assess', ['id' => competency::reassess(required_param('decisionid', PARAM_INT), required_param('mode', PARAM_ALPHA))]);
        default:
            ly_error('Unknown action.');
    }
});

$statuses = ['open' => 'Open', 'moderation' => 'Waiting for moderation', 'recommended' => 'Waiting for a decision', 'decided' => 'Decided'];
echo $OUTPUT->header();
if (!$o) {
    echo ly_ui_banner($courseid ? $COURSE->fullname : 'Staff', 'Competency assessment', $courseid ? 'Judge what learners can do, from evidence, against an agreed standard.'
        : 'Assess teachers against staff standards.', [['Competency standards', ly_url('competencies', ['courseid' => $courseid]), false]]);
    $all = $DB->get_records_sql('SELECT o.*, v.name FROM {local_lightyears_occasion} o JOIN {local_lightyears_compver} v ON v.id = o.versionid
        WHERE o.courseid = ? ORDER BY o.id DESC', [$courseid], 0, 300);
    $all = array_filter($all, fn($x) => competency::can_view($x));
    $group = static fn(array $s) => array_map(fn($x) => [html_writer::link(ly_url('assess', ['id' => $x->id]), ly_c_name((int)$x->userid)), s($x->name),
        s(competency::MODES[$x->mode] . ', attempt ' . $x->attempt), s($statuses[$x->status]), s(ly_c_date((int)$x->timecreated))],
        array_filter($all, fn($x) => in_array($x->status, $s, true)));
    foreach (['Waiting for moderation or a decision' => ['moderation', 'recommended'], 'Open assessments' => ['open'], 'Decided' => ['decided']] as $title => $set) {
        if ($rows = $group($set)) {
            echo ly_ui_table($title, ['Person', 'Competency', 'Assessment', 'Stage', 'Started'], $rows);
        }
    }
    if (!$all) {
        echo ly_ui_empty('No assessments yet', 'Start with a diagnostic assessment to find out what each person can already do.');
    }
    if ($assessor) {
        $versions = [];
        foreach ($DB->get_records_select('local_lightyears_compver', "status IN ('validated', 'proposed')", [], 'name') as $v) {
            $versions[$v->id] = $v->name . ($v->status === 'proposed' ? ' (proposed: diagnostic or formative only)' : '');
        }
        $people = [];
        $users = $courseid ? get_enrolled_users($ctx, 'mod/assign:submit', 0, 'u.*', 'u.lastname', 0, 0, true)
            : $DB->get_records_sql("SELECT DISTINCT u.* FROM {user} u JOIN {role_assignments} ra ON ra.userid = u.id JOIN {role} r ON r.id = ra.roleid
                WHERE r.archetype IN ('teacher', 'editingteacher', 'manager') AND u.deleted = 0 AND u.suspended = 0 ORDER BY u.lastname, u.firstname");
        foreach ($users as $u) {
            if (competency::can_assess((object)['userid' => $u->id, 'courseid' => $courseid])) {
                $people[$u->id] = fullname($u);
            }
        }
        if ($versions && $people) {
            echo ly_c_details('Start an assessment', ly_form($url, 'open', 'Start', ly_c_select('userid', 'Person', $people) . ly_c_select('versionid', 'Competency', $versions) .
                ly_c_select('mode', 'Type', array_diff_key(competency::MODES, ['self' => 1, 'peer' => 1]))), !$all);
        } else {
            echo html_writer::tag('p', $versions ? 'There is nobody here for you to assess.' : 'Propose or approve a competency standard first.', ['class' => 'ly-note']);
        }
    }
    echo $OUTPUT->footer();
    exit;
}

$v = $DB->get_record('local_lightyears_compver', ['id' => $o->versionid], '*', MUST_EXIST);
$parts = competency::parts((int)$v->id);
$criteria = $parts['criteria'];
$canassess = competency::can_assess($o) || (in_array($o->mode, ['self', 'peer'], true) && (int)$o->assessorid === (int)$USER->id);
$judging = $canassess && $o->status === 'open';
$judged = competency::judgements($id);
$result = competency::outcome($id);
$decision = $DB->get_record('local_lightyears_decision', ['occasionid' => $id], '*', IGNORE_MULTIPLE);
echo ly_ui_banner(competency::MODES[$o->mode] . ' · Attempt ' . $o->attempt, fullname(core_user::get_user($o->userid)), $v->name,
    [['All assessments', ly_url('assess', ['courseid' => $courseid]), false]]);
echo html_writer::tag('p', ly_c_standing($v) . ' ' . ly_ui_badge($statuses[$o->status], 'info') . ' ' .
    ($decision ? 'Decision: ' . ly_c_state($decision->state) : 'Evidence so far shows: ' . ly_c_state($result)));
if ($o->previousid) {
    echo html_writer::tag('p', html_writer::link(ly_url('assess', ['id' => $o->previousid]), 'View the previous attempt, kept unchanged'));
}
echo ly_c_details('The standard', html_writer::tag('p', 'Minimum: ' . s($v->minstandard)) . html_writer::tag('p', 'Advanced: ' . s($v->advstandard)) .
    html_writer::tag('p', 'Conditions: ' . s($v->conditions)) . html_writer::tag('p', 'Required evidence: ' . s($v->evidencereq)) .
    html_writer::alist(array_map(fn($s) => s($s->description), $parts['steps']), null, 'ol'));

$rows = [];
foreach ($criteria as $c) {
    $j = $judged[(int)$c->id] ?? null;
    $rows[] = [s($c->label) . html_writer::div(s($c->indicator), 'ly-note'), s(competency::KINDS[$c->kind] . ', ' . competency::COMPONENTS[$c->component]),
        $j ? s(competency::OUTCOMES[$j->outcome]) . html_writer::div(s(trim($j->comment . ' ' . $j->reason)) . ' ' . ly_c_name((int)$j->judgeid), 'ly-note') : 'Not judged'];
}
echo ly_ui_table('Criteria', ['Criterion', 'Type', 'Latest judgement'], $rows);
$labels = array_map(fn($c) => $c->label, $criteria);
if ($judging) {
    echo ly_c_details('Judge a criterion', ly_form($url, 'judge', 'Save judgement', ly_c_select('criterionid', 'Criterion', $labels) .
        ly_c_select('outcome', 'Judgement', competency::OUTCOMES) . ly_c_text('comment', 'Comment (needed when the standard is not met)', '', false, 3) .
        ly_c_text('reason', 'Reason (needed for Not applicable)', '', false, 2)));
}
echo ly_ui_section('Evidence', 'Uploading evidence does not decide the result. It must be verified and judged against the standard.');
echo ly_c_evidence_table($o, $criteria, competency::can_assess($o) ? $url : null);
if ($judging) {
    $mine = $DB->get_records_menu('local_lightyears_evidence', ['occasionid' => $id, 'creatorid' => $USER->id, 'superseded' => 0], 'id', 'id, title');
    echo ly_c_details('Add evidence', ly_c_evidence_form($url, $criteria, true, $mine));
}

$defs = $DB->get_records('local_lightyears_defic', ['occasionid' => $id], 'id');
if ($defs) {
    echo ly_ui_table('Deficiencies', ['Deficiency', 'Scored under', 'Status'], array_map(fn($d) => [s(core_text::strtotitle($d->defkey)) . html_writer::div(s($d->description), 'ly-note'),
        s($labels[$d->criterionid] ?? ''), $d->status === 'open' ? ly_ui_badge('Open', 'warn') . (competency::can_assess($o) ? ly_form($url, 'resolve', 'Close after reassessment',
            '<input type="hidden" name="deficid" value="' . (int)$d->id . '">') : '') : ly_ui_badge('Resolved', 'ok')], $defs));
}
foreach ($DB->get_records('local_lightyears_pathway', ['occasionid' => $id], 'id') as $p) {
    echo ly_ui_table('Training: ' . $p->title . ($p->duedate ? ', due ' . ly_c_date((int)$p->duedate) : ''), ['Activity', 'Kind', 'Status'],
        array_map(fn($a) => [ly_c_link($a->url, $a->title), s(ucfirst($a->kind)), $a->status === 'done' ? ly_ui_badge('Done', 'ok') : ly_ui_badge('To do', 'muted')],
            $DB->get_records('local_lightyears_pathact', ['pathwayid' => $p->id], 'sortorder')));
}
if (competency::can_assess($o)) {
    echo ly_c_details('Record a deficiency', ly_form($url, 'deficiency', 'Save', ly_c_select('criterionid', 'Score it under', $labels) .
        ly_c_text('name', 'Short name', '', true, 0, 120) . ly_c_text('description', 'What is missing or weak', '', true, 3)));
    echo ly_c_details('Assign a training pathway', ly_form($url, 'pathway', 'Assign', ly_c_text('title', 'Title', '', true, 0, 200) .
        ly_c_select('deficid', 'For', [0 => 'The whole competency'] + array_map(fn($d) => $d->defkey, $defs)) .
        '<label class="d-block mb-3">Due <input class="form-control" type="date" name="due"></label>' .
        ly_c_text('activities', 'Activities, one on each line: learning, practice or cpd | title | https link (optional)', '', true, 4)));
    echo ly_c_details('Add a note or feedback', ly_form($url, 'note', 'Save', ly_c_select('kind', 'Kind', ['feedback' => 'Feedback', 'observation' => 'Classroom observation', 'comment' => 'Reviewer comment']) .
        ly_c_text('body', 'Note', '', true, 4) . '<label class="d-block mb-3"><input type="checkbox" name="visible" value="1"> Show this to the person assessed</label>'));
}
$notes = $DB->get_records('local_lightyears_compnote', ['occasionid' => $id], 'id');
if ($notes) {
    echo ly_ui_table('Notes', ['Note', 'Kind', 'Written by', 'Seen by the person'], array_map(fn($n) => [nl2br(s($n->body)), s(ucfirst($n->kind)),
        ly_c_name((int)$n->userid) . html_writer::div(s(ly_c_date((int)$n->timecreated)), 'ly-note'), $n->visible ? 'Yes' : 'No'], $notes));
}
if ($o->status === 'open' && competency::can_assess($o) && in_array($o->mode, competency::CERTIFYING, true)) {
    echo ly_c_details('Recommend a result', html_writer::tag('p', 'The judgements show: ' . ly_c_state($result) . '. Evidence and judgements are fixed once you recommend.') .
        ly_form($url, 'recommend', 'Recommend this result', '<label class="d-block mb-3"><input type="checkbox" name="moderate" value="1"> Ask for moderation (always done for Competent and Advanced)</label>'), true);
}
foreach ($DB->get_records('local_lightyears_moderation', ['occasionid' => $id], 'id') as $m) {
    echo html_writer::tag('p', 'Moderation: ' . s(['requested' => 'waiting', 'agreed' => 'agreed', 'disagreed' => 'not agreed'][$m->status]) .
        ($m->timedecided ? ' by ' . ly_c_name((int)$m->moderatorid) . ' on ' . s(ly_c_date((int)$m->timedecided)) . '. ' . s($m->comment) : ''));
}
if ($o->status === 'moderation' && competency::can('moderate', $courseid)) {
    echo ly_c_details('Moderate', ly_form($url, 'moderate', 'Save moderation', ly_c_select('agree', 'After checking the evidence', [1 => 'I agree', 0 => 'I do not agree, reopen it']) .
        ly_c_text('comment', 'Comment', '', true, 3)), true);
}
if ($o->status === 'recommended' && competency::can('certify', $courseid)) {
    echo ly_c_details('Certification decision', ly_form($url, 'decide', 'Record decision',
        ly_c_select('state', 'Decision', array_intersect_key(competency::STATES, array_flip(competency::allowed_states($id))), $result) .
        ly_c_text('reason', 'Reason (needed for Not applicable, or a more cautious result)', '', false, 2) . ly_c_text('feedback', 'Feedback for the person', '', true, 4)), true);
}
if ($decision) {
    echo ly_ui_table('Decision', ['Result', 'Reason', 'Feedback', 'Decided'], [[ly_c_state($decision->state), s($decision->reason ?: '–'), nl2br(s($decision->feedback)),
        ly_c_name((int)$decision->deciderid) . ', ' . s(ly_c_date((int)$decision->timecreated))]]);
    if (competency::can_assess($o) && !$DB->record_exists('local_lightyears_occasion', ['previousid' => $id])) {
        $hidden = '<input type="hidden" name="decisionid" value="' . (int)$decision->id . '">';
        foreach ($DB->get_records('local_lightyears_reassess', ['decisionid' => $decision->id], 'id') as $r) {
            echo html_writer::tag('p', s('Reassessment ' . $r->status . ($r->scheduled ? ' for ' . ly_c_date((int)$r->scheduled) : '') . ': ' . $r->reason));
        }
        echo ly_c_details('Schedule a reassessment', ly_form($url, 'schedule', 'Schedule', $hidden . '<label class="d-block mb-3">Date <input class="form-control" type="date" name="date" required></label>'));
        echo ly_c_details('Start the reassessment', ly_form($url, 'reassess', 'Start a new attempt', $hidden .
            ly_c_select('mode', 'Type', array_intersect_key(competency::MODES, array_flip(competency::CERTIFYING)))));
    }
}
if (has_capability('local/lightyears:audit', context_system::instance())) {
    echo html_writer::tag('p', html_writer::link(ly_url('competencyreport', ['view' => 'audit', 'entity' => 'occasion', 'entityid' => $id]), 'Audit history'));
}
echo $OUTPUT->footer();
