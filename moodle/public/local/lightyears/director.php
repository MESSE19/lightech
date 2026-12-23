<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/schoollib.php');
require_once(__DIR__ . '/uilib.php');
require_login();
$ctx = context_system::instance();
require_capability('local/lightyears:groupreport', $ctx);
$period = optional_param('period', '', PARAM_TEXT);
$download = optional_param('download', '', PARAM_ALPHA);
$url = new moodle_url('/local/lightyears/director.php');
$PAGE->set_context($ctx);
$PAGE->set_url($url);
$PAGE->set_pagelayout('report');
$PAGE->set_title('Director dashboard');
$PAGE->set_heading('Director dashboard');
header('Cache-Control: private, no-store');

$scope = array_map(static fn($slug) => 'lightyears-' . $slug, lightyears_school_ids());
[$insql, $params] = $DB->get_in_or_equal($scope);
$from = " FROM {local_lightyears_result} r
           JOIN {course} c ON c.id = r.courseid AND c.category = r.classid
           JOIN {course_categories} cl ON cl.id = r.classid
           JOIN {course_categories} f ON f.id = cl.parent
           JOIN {course_categories} s ON s.id = f.parent
          WHERE s.idnumber $insql";
$periods = $DB->get_fieldset_sql('SELECT DISTINCT r.period' . $from . ' ORDER BY r.period DESC', $params);
$schools = $DB->get_records_list('course_categories', 'idnumber', $scope, 'name', 'id,name');

if (!$periods) {
    echo $OUTPUT->header();
    echo ly_ui_banner('Director', 'Group results', 'Compare recorded term marks across schools.',
        [['Competency report', new moodle_url('/local/lightyears/competencyreport.php'), true]]);
    echo ly_ui_empty('No results yet', 'No class has recorded a term mark. Results appear here once teachers use Enter term marks.');
    echo $OUTPUT->footer();
    exit;
}
$period = in_array($period, $periods, true) ? $period : reset($periods);

// Aggregate valid marks by school, form and subject.
$byschool = [];
$byform = [];
$bysubject = [];
$learners = [];
$skipped = 0;
$add = static function(array &$buckets, $key, float $pct, int $studentid): void {
    $buckets[$key] ??= ['n' => 0, 'sum' => 0.0, 'pass' => 0, 'learners' => []];
    $buckets[$key]['n']++;
    $buckets[$key]['sum'] += $pct;
    $buckets[$key]['pass'] += $pct >= 50 ? 1 : 0;
    $buckets[$key]['learners'][$studentid] = true;
};
$rs =$DB->get_recordset_sql('SELECT r.id, s.id AS schoolid, f.idnumber AS formkey, c.fullname, r.studentid, r.score, r.maxscore'
    . $from . ' AND r.period = ?', [...$params, $period]);
try {
    foreach ($rs as $r) {
        if (!is_numeric($r->score) || !is_numeric($r->maxscore) || $r->maxscore <= 0 || $r->score < 0 || $r->score > $r->maxscore) {
            $skipped++;
            continue;
        }
        $pct = 100 * $r->score / $r->maxscore;
        $form = preg_match('/-form-([1-6])$/D', $r->formkey, $m) ? 'Form ' . $m[1] : 'Other';
        $subject = trim(core_text::strtolower(format_string($r->fullname, true, ['escape' => false])));
        $add($byschool, $r->schoolid, $pct, (int)$r->studentid);
        $add($byform, $form, $pct, (int)$r->studentid);
        $add($bysubject, $subject, $pct, (int)$r->studentid);
        $learners[$r->studentid] = true;
    }
} finally {
    $rs->close();
}
$mean = fn(array $b) => $b['n'] ? $b['sum'] / $b['n'] : null;
$bar = fn(?float $v) => $v === null ? '' : html_writer::span('', 'ly-bar', ['style' => 'width:' . max(2, (int)round($v * 1.2)) . 'px', 'aria-hidden' => 'true']);
$fmt = fn(?float $v) => $v === null ? 'No marks' : format_float($v, 1) . '%';
$group = ['n' => 0, 'sum' => 0.0, 'pass' => 0];
foreach ($byschool as $b) {
    $group['n'] += $b['n'];
    $group['sum'] += $b['sum'];
    $group['pass'] += $b['pass'];
}

$schoolrows = [];
foreach ($schools as $school) {
    $b = $byschool[$school->id] ?? ['n' => 0, 'sum' => 0, 'pass' => 0, 'learners' => []];
    $schoolrows[] = [format_string($school->name, true, ['escape' => false]), count($b['learners']), $b['n'], $mean($b), $b['n'] ? 100 * $b['pass'] / $b['n'] : null];
}
ksort($byform);
ksort($bysubject);

if ($download === 'csv') {
    require_once($CFG->libdir . '/csvlib.class.php');
    $csv = new csv_export_writer();
    $csv->set_filename('lightyears-group-report-' . clean_filename($period));
    $csv->add_data(['Period', 'School', 'Learners', 'Marks recorded', 'Mean %', 'At or above 50 %']);
    foreach ($schoolrows as [$name, $l, $n, $m, $p]) {
        $csv->add_data([$period, $name, $l, $n, $m === null ? '' : round($m, 1), $p === null ? '' : round($p, 1)]);
    }
    $csv->download_file();
    exit;
}

echo $OUTPUT->header();
echo ly_ui_banner('Director', 'Group results · ' . $period,
    'Recorded subject marks across all schools. Each figure shows how many marks it is based on.',
    [['Competency report', new moodle_url('/local/lightyears/competencyreport.php'), false], ['Download CSV', new moodle_url($url, ['period' => $period, 'download' => 'csv']), true]]);

echo html_writer::start_tag('form', ['method' => 'get', 'action' => $url->out(false), 'class' => 'ly-filter']),
    html_writer::label('Reporting period' . html_writer::select(array_combine($periods, $periods), 'period', $period, false,
        ['id' => 'ly-period', 'class' => 'custom-select']), 'ly-period'),
    html_writer::tag('button', 'Show report', ['class' => 'ly-btn ly-btn-primary', 'type' => 'submit']),
    html_writer::end_tag('form');

$reporting = count(array_filter($schoolrows, fn($r) => $r[2] > 0));
echo ly_ui_stats([
    [$reporting . ' of ' . count($schools), 'Schools reporting', $reporting < count($schools) ? 'Some schools have no marks yet' : 'All schools reporting'],
    [count($learners), 'Learners with marks'],
    [$group['n'], 'Subject marks recorded', $skipped ? $skipped . ' invalid marks left out' : 'All marks valid'],
    [$fmt($group['n'] ? $group['sum'] / $group['n'] : null), 'Group mean', $group['n'] ? format_float(100 * $group['pass'] / $group['n'], 0) . '% at or above 50%' : ''],
], 'Group summary');

$rows = [];
foreach ($schoolrows as [$name, $l, $n, $m, $p]) {
    $rows[] = [s($name), $l, $n, $bar($m) . s($fmt($m)), s($p === null ? '–' : format_float($p, 0) . '%')];
}
echo ly_ui_table('Results by school', ['School', 'Learners', 'Marks', 'Mean', 'At or above 50%'], $rows, [1, 2, 3, 4]);

echo html_writer::start_div('ly-columns');
$rows = [];
foreach ($byform as $form => $b) {
    $rows[] = [s($form), count($b['learners']), $b['n'], $bar($mean($b)) . s($fmt($mean($b)))];
}
echo html_writer::div(ly_ui_table('Results by form', ['Form', 'Learners', 'Marks', 'Mean'], $rows, [1, 2, 3]));
$rows = [];
foreach ($bysubject as $subject => $b) {
    $rows[] = [s(core_text::strtotitle($subject)), $b['n'], s($fmt($mean($b)))];
}
echo html_writer::div(ly_ui_table('Results by subject', ['Subject', 'Marks', 'Mean'], $rows, [1, 2]));
echo html_writer::end_div();

require_once(__DIR__ . '/ailib.php');
$facts = "Period: $period\nGroup: " . $group['n'] . ' marks, mean ' . $fmt($group['n'] ? $group['sum'] / $group['n'] : null) . "\nBy school (learners, marks, mean, % at or above 50):\n";
foreach ($schoolrows as [$name, $l, $n, $m, $p]) {
    $facts .= "- $name: $l, $n, " . $fmt($m) . ', ' . ($p === null ? '-' : format_float($p, 0) . '%') . "\n";
}
$facts .= "By form (learners, marks, mean):\n";
foreach ($byform as $form => $b) {
    $facts .= "- $form: " . count($b['learners']) . ', ' . $b['n'] . ', ' . $fmt($mean($b)) . "\n";
}
$facts .= "By subject (marks, mean):\n";
foreach ($bysubject as $subject => $b) {
    $facts .= "- $subject: " . $b['n'] . ', ' . $fmt($mean($b)) . "\n";
}
echo ly_ai_panel('director', 'AI insights', 'You advise a school group director. From the results given, name the 3 most important ' .
    'findings (strongest and weakest areas, gaps between schools or forms), say where too few marks make a figure unreliable, ' .
    'and suggest 3 practical actions. Under 250 words.', $facts, 'Summarise these results');
echo html_writer::tag('p', 'How to read this: each recorded subject mark counts once and is converted to a percentage. ' .
    'Subject mix and missing marks affect the mean, so compare schools with similar numbers of marks. ' .
    'Subjects are grouped by course name.', ['class' => 'ly-note']);
echo $OUTPUT->footer();
