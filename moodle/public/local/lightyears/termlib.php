<?php
defined('MOODLE_INTERNAL') || die();
require_once(__DIR__ . '/reviewlib.php');

/** Only individual balances establish clearance. Check each currency separately. */
function ly_term_cleared(int $classid, int $studentid, string $period): bool {
    global $DB;
    if ($studentid <= 0) {
        return false;
    }
    $cleared = [];
    foreach ($DB->get_records('local_lightyears_fee', ['studentid'=>$studentid]) as $row) {
        if (!is_numeric($row->amount) || (float)$row->amount > 0) {
            return false;
        }
        if ($row->classid == $classid && $row->period === $period) {
            $cleared[$row->currency] = true;
        }
    }
    $required = $DB->get_fieldset_select('local_lightyears_fee', 'currency',
        'classid = ? AND period = ? AND studentid = 0', [$classid, $period]);
    return $cleared && !array_diff($required, array_keys($cleared));
}

/**
 * Term results the current user may see for one learner in one class.
 *
 * @return array|null null when the viewer may not see this learner; otherwise period => ['cleared' => bool, 'rows' => []]
 */
function ly_term_data(int $classid, int $studentid): ?array {
    global $DB, $USER;
    if ($studentid !== (int)$USER->id && !$DB->record_exists('local_lightyears_invite',
            ['kind' => 'parent', 'classid' => $classid, 'userid' => $USER->id, 'childid' => $studentid, 'revoked' => 0])) {
        return null;
    }
    [$class] = ly_class($classid);
    if (!cohort_is_member(ly_cohort($class->idnumber), $studentid)) {
        return null;
    }
    $data = [];
    $periods = $DB->get_fieldset_select('local_lightyears_result', 'DISTINCT period',
        'classid = ? AND studentid = ? ORDER BY period DESC', [$classid, $studentid]);
    foreach ($periods as $period) {
        $cleared = ly_term_cleared($classid, $studentid, $period);
        $rows = [];
        if ($cleared) {
            $rows = $DB->get_records_sql('SELECT r.id,c.fullname,c.visible,c.showgrades,r.score,r.maxscore,r.writingreview
                FROM {local_lightyears_result} r JOIN {course} c ON c.id=r.courseid AND c.category=r.classid
                WHERE r.classid=? AND r.studentid=? AND r.period=? ORDER BY c.fullname',
                [$classid, $studentid, $period]);
        }
        $data[$period] = ['cleared' => $cleared, 'rows' => $rows];
    }
    return $data;
}

/** Render released term results as accessible tables. */
function ly_term_report(int $classid, int $studentid): void {
    global $USER;
    require_once(__DIR__ . '/uilib.php');
    $data = ly_term_data($classid, $studentid);
    if ($data === null) {
        return;
    }
    $self = $studentid === (int)$USER->id;
    echo html_writer::tag('h4', 'Term results', ['class' => 'ly-subhead']);
    if (!$data) {
        echo html_writer::tag('p', 'No paper marks have been recorded yet.', ['class' => 'ly-note']);
        return;
    }
    foreach ($data as $period => $term) {
        if (!$term['cleared']) {
            echo html_writer::div(html_writer::tag('strong', s($period) . ': ') .
                s(($self ? 'Your' : 'This') . ' report is on hold until fees for this term are cleared. ' .
                'Contact the school office if you think this is wrong.'), 'alert alert-warning', ['role' => 'note']);
            continue;
        }
        $rows = [];
        $reviews = '';
        $total = 0.0;
        $counted = 0;
        foreach ($term['rows'] as $row) {
            $pct = (is_numeric($row->score) && is_numeric($row->maxscore) && $row->maxscore > 0)
                ? 100 * $row->score / $row->maxscore : null;
            if ($pct !== null) {
                $total += $pct;
                $counted++;
            }
            $rows[] = [s(format_string($row->fullname, true, ['escape' => false])), s($row->score . ' / ' . $row->maxscore),
                $pct === null ? '–' : html_writer::span('', 'ly-bar',
                    ['style' => 'width:' . max(2, (int)round($pct * 0.6)) . 'px', 'aria-hidden' => 'true']) .
                    s(format_float($pct, 0) . '%')];
            if ($row->visible && $row->showgrades) {
                $reviews .= ly_review_html($row->writingreview);
            }
        }
        $caption = $period . ($counted ? ' · average ' . format_float($total / $counted, 1) . '%' : '');
        echo ly_ui_table($caption, ['Subject', 'Mark', 'Percentage'], $rows, [1, 2]);
        echo $reviews;
    }
}
