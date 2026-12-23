<?php
// Director view of competency: results, training needs, moderation, professional development and the audit trail.
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/complib.php');
use local_lightyears\competency;

require_login();
$system = context_system::instance();
$view = optional_param('view', 'report', PARAM_ALPHA);
require_capability($view === 'audit' ? 'local/lightyears:audit' : 'local/lightyears:groupreport', $system);
$url = ly_url('competencyreport', ['view' => $view]);
ly_page($url, $view === 'audit' ? 'Audit trail' : 'Competency report', $system);
header('Cache-Control: private, no-store');

if ($view === 'audit') {
    $entity = optional_param('entity', '', PARAM_ALPHA);
    $entityid = optional_param('entityid', 0, PARAM_INT);
    $where = array_filter(['entity' => $entity, 'entityid' => $entityid]);
    $page = optional_param('page', 0, PARAM_INT);
    $broken = competency::audit_check();
    echo $OUTPUT->header();
    echo ly_ui_banner('Administrator', 'Audit trail', 'Every competency action, in order. Entries are linked, so a changed or removed entry shows up here.');
    echo $OUTPUT->notification($broken ? "Entry $broken was altered or an entry before it is missing. Investigate the database." : 'The trail is intact.',
        $broken ? 'error' : 'success');
    $rows = array_map(fn($a) => [(int)$a->id, s(userdate($a->timecreated)), ly_c_name((int)$a->actorid), s($a->entity . ' ' . $a->entityid), s($a->action), s((string)$a->details)],
        $DB->get_records('local_lightyears_audit', $where ?: null, 'id DESC', '*', $page * 100, 100));
    echo ly_ui_table('Entries', ['No.', 'Time', 'Person', 'Record', 'Action', 'Detail'], $rows, [0]);
    echo $OUTPUT->paging_bar($DB->count_records('local_lightyears_audit', $where), $page, 100, new moodle_url($url, $where));
    echo $OUTPUT->footer();
    exit;
}

$r = competency::report();
if (optional_param('download', '', PARAM_ALPHA) === 'csv') {
    require_once($CFG->libdir . '/csvlib.class.php');
    $csv = new csv_export_writer();
    $csv->set_filename('competency-report');
    $csv->add_data(['Competency', 'Name', 'Group', 'Person', 'Result', 'Date']);
    foreach ($r['results'] as $d) {
        $csv->add_data([$d->code, $d->name, $d->courseid ? 'Learner' : 'Staff', html_entity_decode(ly_c_name((int)$d->userid)), competency::STATES[$d->state], ly_c_date((int)$d->timecreated)]);
    }
    $csv->download_file();
    exit;
}
$people = $table = [];
$staff = [];
foreach ($r['results'] as $d) {
    $table[$d->code]['name'] = $d->name;
    $table[$d->code][$d->state] = ($table[$d->code][$d->state] ?? 0) + 1;
    $people[$d->userid] = true;
    if (!$d->courseid) {
        $staff[] = [ly_c_name((int)$d->userid), s($d->name), ly_c_state($d->state), s(ly_c_date((int)$d->timecreated))];
    }
}
$count = fn($s) => (int)($r['moderation'][$s]->total ?? 0);
echo $OUTPUT->header();
echo ly_ui_banner('Director', 'Competency report', 'Certification decisions, not marks or attendance.', [
    ['Download CSV', ly_url('competencyreport', ['download' => 'csv']), true], ['Standards', ly_url('competencies'), false], ['Assess staff', ly_url('assess'), false]]);
$pending = $DB->count_records('local_lightyears_compver', ['status' => 'proposed']);
echo ly_ui_stats([[count($people), 'People with a decision'], [array_sum(array_column($r['needs'], 'total')), 'Open deficiencies'],
    [$count('requested'), 'Waiting for moderation', $count('agreed') . ' agreed, ' . $count('disagreed') . ' not agreed'], [$pending, 'Standards to approve']], 'Competency summary');
if ($table) {
    $rows = [];
    foreach ($table as $code => $t) {
        $rows[] = [s($code) . html_writer::div(s($t['name']), 'ly-note'), ...array_map(fn($s) => (int)($t[$s] ?? 0), array_keys(competency::STATES))];
    }
    echo ly_ui_table('Current results by competency', ['Competency', ...array_values(competency::STATES)], $rows, range(1, 6));
} else {
    echo ly_ui_empty('No decisions yet', 'Results appear once assessments have been judged, moderated and certified.');
}
if ($staff) {
    echo ly_ui_table('Teacher certification', ['Teacher', 'Competency', 'Result', 'Date'], $staff);
}
if ($r['needs']) {
    echo ly_ui_table('Training needs across the group', ['Competency', 'Criterion', 'People', 'Open deficiencies'], array_map(fn($n) => [s($n->code), s($n->label), (int)$n->people, (int)$n->total], $r['needs']), [2, 3]);
}
if ($r['cpd']) {
    echo ly_ui_table('Professional development', ['Teacher', 'Activity', 'Date', 'Hours'], array_map(fn($c) => [ly_c_name((int)$c->userid), s($c->title), s(ly_c_date((int)$c->datedone)), s($c->hours)], $r['cpd']), [3]);
}
if (has_capability('local/lightyears:audit', $system)) {
    echo html_writer::tag('p', html_writer::link(ly_url('competencyreport', ['view' => 'audit']), 'Open the audit trail'));
}
echo $OUTPUT->footer();
