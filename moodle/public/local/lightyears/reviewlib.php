<?php
// Dated, teacher-selected snapshots for family term reports.
defined('MOODLE_INTERNAL') || die();
require_once(__DIR__ . '/registerlib.php');
require_once(__DIR__ . '/pathwaylib.php');

/** Restrict both the paper register and the writing review to the same students. */
function ly_term_roster(stdClass $course): array {
    global $USER;
    $ctx = context_course::instance($course->id);
    require_capability('moodle/grade:edit', $ctx);
    [$class] = ly_class($course->category);
    $roster = array_intersect_key(ly_roster(ly_cohort($class->idnumber)),
        get_enrolled_users($ctx, 'mod/assign:submit', 0, 'u.id', null, 0, 0, true));
    if (groups_get_course_groupmode($course) == SEPARATEGROUPS && !has_capability('moodle/site:accessallgroups', $ctx)) {
        $visible = [];
        foreach (groups_get_all_groups($course->id, $USER->id) as $group) {
            $visible += groups_get_members($group->id, 'u.id');
        }
        $roster = array_intersect_key($roster, $visible);
    }
    return $roster;
}

/** Select only assessed skills from the approved course and the pilot's specific scale. */
function ly_review_state(stdClass $course, int $studentid, string $period): array {
    global $DB;
    $context = context_course::instance($course->id);
    require_capability('moodle/competency:usercompetencyview', $context);
    require_capability('moodle/competency:competencygrade', $context);
    $students = ly_term_roster($course);
    if (!isset($students[$studentid]) || $period === '') {
        ly_error('Choose a current learner and a saved term in your register.');
    }
    $result = $DB->get_record('local_lightyears_result', ['classid' => $course->category, 'courseid' => $course->id,
        'studentid' => $studentid, 'period' => $period], '*', MUST_EXIST);
    $options = [];
    if (\core_competency\api::is_enabled() && $course->visible && $course->showgrades) {
        $framework = 'LY-ENG-NARRATIVE-V1';
        $sql = 'SELECT c.id, c.idnumber, u.grade, u.timemodified, s.scale
                  FROM {competency_usercompcourse} u
                  JOIN {competency} c ON c.id = u.competencyid
                  JOIN {competency_framework} f ON f.id = c.competencyframeworkid
                  JOIN {competency_coursecomp} cc ON cc.competencyid = c.id AND cc.courseid = u.courseid
                  JOIN {scale} s ON s.id = f.scaleid
                 WHERE u.userid = ? AND u.courseid = ? AND f.idnumber = ? AND f.contextid = ?
                       AND f.visible = 1 AND u.grade IS NOT NULL
                       AND (c.scaleid IS NULL OR c.scaleid = 0 OR c.scaleid = f.scaleid) ORDER BY c.id';
        $skills = ly_writing_skills();
        foreach ($DB->get_records_sql($sql, [$studentid, $course->id, $framework, context_system::instance()->id]) as $row) {
            $key = strtolower(substr($row->idnumber, strlen($framework) + 1));
            $labels = array_map('trim', explode(',', $row->scale));
            if (!isset($skills[$key]) || $row->idnumber !== $framework . '-' . strtoupper($key)
                    || $labels !== ['Needs support', 'Effective with guidance', 'Demonstrated independently']
                    || !isset($labels[$row->grade - 1])) {
                continue;
            }
            $options[$key] = ['title' => $skills[$key]['title'], 'level' => $labels[$row->grade - 1],
                'assessed' => (int)$row->timemodified, 'practice' => $skills[$key]['practice']];
        }
    }
    $token = hash('sha256', json_encode([$result->id, $result->writingreview, $options], JSON_THROW_ON_ERROR));
    return [$result, $options, $token];
}

/** Re-read evidence under the paper register lock. Never use client-supplied ratings. */
function ly_save_review(stdClass $course, int $studentid, string $period, string $token, array $selected, bool $withdraw): void {
    global $DB, $USER;
    $lock = \core\lock\lock_config::get_lock_factory('local_lightyears')->get_lock('paper-' . $course->id, 5);
    if (!$lock) {
        ly_error('Another teacher is saving. Try again shortly.');
    }
    try {
        [$result, $options, $current] = ly_review_state($course, $studentid, $period);
        if (!hash_equals($current, $token)) {
            ly_error('The evidence or published review changed. Open the register again before saving.');
        }
        $snapshot = null;
        if (!$withdraw) {
            if (!$selected || array_diff($selected, array_keys($options))) {
                ly_error('Select at least one assessed skill for this term.');
            }
            $snapshot = json_encode(['published' => time(), 'author' => (int)$USER->id,
                'skills' => array_intersect_key($options, array_flip($selected))], JSON_THROW_ON_ERROR);
        }
        $DB->set_field('local_lightyears_result', 'writingreview', $snapshot, ['id' => $result->id]);
    } finally {
        $lock->release();
    }
}

/** Render only the published evidence, never individual marker notes or script text. */
function ly_review_html(?string $snapshot): string {
    $review = json_decode($snapshot ?? '', true);
    if (empty($review['skills']) || !is_array($review['skills'])) {
        return '';
    }
    $format = get_string('strftimedate', 'langconfig');
    $html = html_writer::tag('h5', s('Writing review · ' . userdate($review['published'], $format)));
    foreach ($review['skills'] as $skill) {
        $html .= html_writer::tag('p', html_writer::tag('strong', s($skill['title'])) . '<br>' .
            s($skill['level'] . ' · Assessed ' . userdate($skill['assessed'], $format)));
        if ($skill['level'] !== 'Demonstrated independently') {
            $html .= html_writer::tag('p', s('Try this at home. ' . $skill['practice']));
        }
    }
    return html_writer::div($html, 'border-start ps-3 mb-4');
}
