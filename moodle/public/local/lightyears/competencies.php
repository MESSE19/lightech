<?php
// Competency standards: write, propose, review, approve and version them.
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/complib.php');
use local_lightyears\competency;

$courseid = optional_param('courseid', 0, PARAM_INT);
$id = optional_param('id', 0, PARAM_INT);
$edit = optional_param('edit', 0, PARAM_BOOL);
require_login($courseid ?: null);
$approver = competency::can('compapprove', 0);
$writer = competency::can('compdefine', $courseid);
if (!$approver && !$writer && !competency::can('assess', $courseid)) {
    require_capability('local/lightyears:compdefine', competency::context($courseid));
}
$base = ['courseid' => $courseid];
$url = ly_url('competencies', $base + ($id ? ['id' => $id] : []));
ly_page($url, 'Competency standards', competency::context($courseid));

/** Lines "type | component | name | indicator" and "title | instructions" keep long standards quick to type. */
$collect = static function(): array {
    $data = [];
    foreach (['code', 'subject', 'level', 'board', 'name', 'basis', 'sourceref', ...array_keys(competency::TEXTS)] as $f) {
        $data[$f] = optional_param($f, '', PARAM_TEXT);
    }
    $data['parentid'] = optional_param('parentid', 0, PARAM_INT);
    $data['departmentid'] = optional_param('departmentid', 0, PARAM_INT);
    $lines = static fn($n) => array_filter(array_map('trim', preg_split('/\R/u', optional_param($n, '', PARAM_TEXT))), 'strlen');
    $data['steps'] = $lines('steps');
    foreach ($lines('criteria') as $line) {
        $p = array_map('trim', explode('|', $line, 4));
        if (count($p) !== 4) {
            ly_error('Each criterion line needs: type | component | name | indicator.');
        }
        $data['criteria'][] = ['kind' => strtolower($p[0]), 'component' => strtolower($p[1]), 'label' => $p[2], 'indicator' => $p[3]];
    }
    foreach ($lines('tasks') as $line) {
        $p = array_map('trim', explode('|', $line, 2));
        $data['tasks'][] = ['title' => $p[0], 'instructions' => $p[1] ?? ''];
    }
    return $data;
};

ly_c_handle($url, function(string $action) use ($courseid, $id, $base, $collect) {
    switch ($action) {
        case 'create':
            return ly_url('competencies', $base + ['id' => competency::create($collect(), $courseid)]);
        case 'update':
            competency::update_draft($id, $collect());
            return ly_url('competencies', $base + ['id' => $id]);
        case 'propose':
            competency::propose($id);
            break;
        case 'reviewer':
            competency::assign_reviewer($id, required_param('userid', PARAM_INT));
            break;
        case 'review':
            competency::review($id, required_param('approve', PARAM_BOOL), required_param('comment', PARAM_TEXT));
            break;
        case 'version':
            return ly_url('competencies', $base + ['id' => competency::new_version($id, $courseid), 'edit' => 1]);
        case 'department':
            competency::add_department(required_param('schoolid', PARAM_INT), required_param('name', PARAM_TEXT));
            break;
        default:
            ly_error('Unknown action.');
    }
});

$form = static function(string $action, ?stdClass $v, array $parts) use ($url, $DB): string {
    $get = static fn($f) => $v ? (string)$v->$f : '';
    $join = static fn(array $rows, callable $f) => implode("\n", array_map($f, $rows));
    $html = '';
    if (!$v) {
        $parents = [0 => 'None, this is a full competency'] + $DB->get_records_menu('local_lightyears_comp', ['parentid' => 0], 'code', 'id, code');
        $depts = [0 => 'Not set'] + $DB->get_records_menu('local_lightyears_dept', ['active' => 1], 'name', 'id, name');
        $html .= ly_c_text('code', 'Code, for example ENG-F3-OPENING', '', true, 0, 60) . ly_c_text('subject', 'Subject', '', false, 0, 120) .
            ly_c_text('level', 'Form or level', '', false, 0, 80) . ly_c_select('board', 'Curriculum', ['' => 'Not tied to a board', 'ZIMSEC' => 'ZIMSEC', 'Cambridge' => 'Cambridge']) .
            ly_c_select('departmentid', 'Department', $depts) . ly_c_select('parentid', 'Part of (makes this a micro-competency)', $parents);
    }
    $html .= ly_c_text('name', 'Competency name', $get('name'), true, 0, 200) . ly_c_select('basis', 'Basis', competency::BASES, $get('basis') ?: 'internal') .
        ly_c_text('sourceref', 'Source document (needed for an official requirement)', $get('sourceref'), false, 0, 2000);
    foreach (competency::TEXTS as $f => $label) {
        $html .= ly_c_text($f, $label, $get($f), false, 2);
    }
    return ly_form($url, $action, 'Save draft', $html .
        ly_c_text('steps', 'Observable action steps, one on each line', $join($parts['steps'] ?? [], fn($s) => $s->description), false, 5) .
        ly_c_text('criteria', 'Criteria, one on each line: essential, quality or developmental | knowledge, skill, disposition or generic | name | performance indicator',
            $join($parts['criteria'] ?? [], fn($c) => "$c->kind | $c->component | $c->label | $c->indicator"), false, 6, 20000) .
        ly_c_text('tasks', 'Assessment tasks, one on each line: title | instructions', $join($parts['tasks'] ?? [], fn($t) => $t->title . ' | ' . preg_replace('/\s+/u', ' ', $t->instructions)), false, 4, 20000));
};

echo $OUTPUT->header();
if ($id) {
    $v = $DB->get_record('local_lightyears_compver', ['id' => $id], '*', MUST_EXIST);
    $c = $DB->get_record('local_lightyears_comp', ['id' => $v->compid], '*', MUST_EXIST);
    $parts = competency::parts($id);
    echo ly_ui_banner($c->code . ' · Version ' . $v->version, $v->name, $v->purpose, [['All standards', ly_url('competencies', $base), false]]);
    echo html_writer::tag('p', ly_c_standing($v) . ' ' . s(implode(' · ', array_filter([$c->subject, $c->level, $c->board ? 'For the ' . $c->board . ' curriculum' : '']))));
    if ($edit && competency::can_edit($v)) {
        echo $form('update', $v, $parts);
    } else {
        $rows = [];
        foreach (competency::TEXTS as $f => $label) {
            $rows[] = [s($label), $v->$f === '' ? ly_ui_badge('Missing', 'warn') : nl2br(s($v->$f))];
        }
        $rows[] = ['Basis', s(competency::BASES[$v->basis] . ($v->sourceref ? ': ' . $v->sourceref : ''))];
        $rows[] = ['Written by', ly_c_name((int)$v->createdby)];
        $rows[] = ['Responsible reviewer', ly_c_name((int)$v->reviewerid)];
        $rows[] = ['Approved', $v->timeapproved ? ly_c_date((int)$v->timeapproved) . ' by ' . ly_c_name((int)$v->approvedby) : 'Not approved'];
        if ($v->reviewcomment) {
            $rows[] = ['Review comment', s($v->reviewcomment)];
        }
        echo ly_ui_table('The standard', ['Part', 'Detail'], $rows);
        echo ly_ui_section('Observable action steps') . html_writer::alist(array_map(fn($s) => s($s->description), $parts['steps']), null, 'ol');
        echo ly_ui_table('Criteria', ['Criterion', 'Type', 'Component', 'Performance indicator'], array_map(fn($k) => [s($k->label),
            s(competency::KINDS[$k->kind]), s(competency::COMPONENTS[$k->component]), s($k->indicator)], $parts['criteria']));
        echo ly_ui_table('Assessment tasks', ['Task', 'Instructions'], array_map(fn($t) => [s($t->title), nl2br(s($t->instructions))], $parts['tasks']));
        if (competency::can_edit($v)) {
            echo html_writer::link(ly_url('competencies', $base + ['id' => $id, 'edit' => 1]), 'Edit draft', ['class' => 'ly-btn ly-btn-outline']);
            echo ly_form($url, 'propose', 'Propose for approval', '');
        }
        if ($v->status === 'proposed' && $approver) {
            $people = [];
            foreach (get_users_by_capability(context_system::instance(), 'local/lightyears:compapprove', 'u.*', 'u.lastname') + get_admins() as $u) {
                if ((int)$u->id !== (int)$v->createdby) {
                    $people[$u->id] = fullname($u);
                }
            }
            if ($people) {
                echo ly_c_details('Assign the responsible reviewer', ly_form($url, 'reviewer', 'Assign', ly_c_select('userid', 'Reviewer', $people, $v->reviewerid)));
            }
            if ((int)$v->createdby === (int)$USER->id) {
                echo html_writer::tag('p', 'You wrote this standard, so someone else must approve it.', ['class' => 'ly-note']);
            } else if (!$v->reviewerid || (int)$v->reviewerid === (int)$USER->id) {
                echo ly_c_details('Review this standard', ly_form($url, 'review', 'Save review',
                    ly_c_select('approve', 'Decision', [1 => 'Validate for use', 0 => 'Return to the author']) . ly_c_text('comment', 'Comment', '', true, 3)), true);
            }
        }
        if ($writer && in_array($v->status, ['validated', 'retired'], true)) {
            echo ly_form($url, 'version', 'Prepare a new version', '');
        }
    }
    $history = $DB->get_records('local_lightyears_compver', ['compid' => $c->id], 'version DESC');
    echo ly_ui_table('Version history', ['Version', 'Status', 'Written by', 'Approved'], array_map(fn($h) => [
        html_writer::link(ly_url('competencies', $base + ['id' => $h->id]), 'Version ' . (int)$h->version), s(competency::STATUSES[$h->status]),
        ly_c_name((int)$h->createdby), ly_c_date((int)$h->timeapproved)], $history));
} else {
    echo ly_ui_banner('Competency', 'Competency standards', 'What learners and staff must be able to do, how well, and what counts as evidence.');
    $list = $DB->get_records_sql('SELECT v.*, c.code, c.subject, c.level, c.board, p.code AS parentcode FROM {local_lightyears_compver} v
        JOIN {local_lightyears_comp} c ON c.id = v.compid LEFT JOIN {local_lightyears_comp} p ON p.id = c.parentid
        WHERE v.id IN (SELECT MAX(id) FROM {local_lightyears_compver} GROUP BY compid) OR v.status = ? ORDER BY c.code, v.version DESC', ['validated']);
    foreach (['validated' => 'Validated standards', 'proposed' => 'Proposed, waiting for approval', 'draft' => 'Drafts', 'retired' => 'Retired'] as $status => $title) {
        $rows = array_map(fn($v) => [html_writer::link(ly_url('competencies', $base + ['id' => $v->id]), s($v->code)), s($v->name) . ($v->parentcode ? html_writer::div(s('Part of ' . $v->parentcode), 'ly-note') : ''),
            s(implode(' · ', array_filter([$v->subject, $v->level, $v->board]))), (int)$v->version, ly_c_standing($v)], array_filter($list, fn($v) => $v->status === $status));
        if ($rows) {
            echo ly_ui_table($title, ['Code', 'Competency', 'Subject and level', 'Version', 'Standing'], $rows);
        }
    }
    if (!$list) {
        echo ly_ui_empty('No standards yet', 'Write the first competency below. It stays a draft until you propose it and someone else approves it.');
    }
    if ($writer) {
        echo ly_c_details('Write a new competency', $form('create', null, []), !$list);
    }
    if ($approver) {
        $schools = $DB->get_records_select_menu('course_categories', $DB->sql_like('idnumber', '?') . ' AND parent = 0', ['lightyears-%'], 'name', 'id, name')
            ?: $DB->get_records_list('course_categories', 'idnumber', array_map(fn($s) => 'lightyears-' . $s, lightyears_school_ids()), 'name', 'id, name');
        $schools = array_map(fn($s) => is_object($s) ? $s->name : $s, $schools);
        if ($schools) {
            echo ly_c_details('Add a department', ly_form($url, 'department', 'Add', ly_c_select('schoolid', 'School', $schools) . ly_c_text('name', 'Department', '', true, 0, 120)));
        }
    }
}
echo $OUTPUT->footer();
