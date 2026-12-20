<?php
// Class changes use the existing school and class cohorts, preserving the original user ID.
defined('MOODLE_INTERNAL') || die();
require_once(__DIR__ . '/registerlib.php');

/** Offer only classes under the manager's authority. */
function ly_transfer_destinations(int $source): array {
    global $DB;
    $destinations = [];
    foreach (lightyears_school_ids() as $slug) {
        $school = $DB->get_record('course_categories', ['idnumber' => 'lightyears-' . $slug]);
        if (!$school || !ly_manager($school)) {
            continue;
        }
        $classes = $DB->get_records_sql('SELECT c.id, c.name, c.idnumber, f.name AS formname
              FROM {course_categories} c JOIN {course_categories} f ON f.id = c.parent
              JOIN {cohort} h ON h.idnumber = c.idnumber
             WHERE f.parent = ? AND c.id <> ? ORDER BY f.name, c.name', [$school->id, $source]);
        foreach ($classes as $class) {
            if (preg_match('/^' . preg_quote($school->idnumber, '/') . '-form-[1-6]-class-[a-z0-9]+$/D', $class->idnumber)) {
                $destinations[$class->id] = $school->name . ' · ' . $class->formname . ' · ' . $class->name;
            }
        }
    }
    return $destinations;
}

/** Effective immediately. Moodle records the operator and date in cohort membership events. */
function ly_move_student(int $source, int $destination, int $studentid): void {
    global $DB;
    [$old, $from] = ly_class($source);
    [$new, $to] = ly_class($destination);
    require_capability('local/lightyears:nameclass', context_coursecat::instance($source));
    if ($source === $destination || !ly_manager($from) || !ly_manager($to)) {
        ly_error('Choose another class. You must manage both schools to transfer a student.');
    }
    if (!enrol_is_enabled('cohort') || (int)get_config('enrol_cohort', 'unenrolaction') !== ENROL_EXT_REMOVED_SUSPENDNOROLES) {
        ly_error('Ask the site administrator to enable cohort sync and select “Suspend enrolment and remove roles” to preserve previous work.');
    }
    $student = $DB->get_record('user', ['id' => $studentid, 'deleted' => 0, 'suspended' => 0], 'id,email', MUST_EXIST);
    $schools = array_unique([$from->id, $to->id]);
    sort($schools, SORT_NUMERIC);
    $locks = [];
    try {
        // The same lock order is used during registration. Sort schools to avoid opposite-direction deadlocks.
        $keys = ['register-' . hash('sha256', core_text::strtolower($student->email))];
        foreach ($schools as $schoolid) {
            $keys[] = 'student-admissions-' . $schoolid;
        }
        foreach ($keys as $key) {
            $lock = \core\lock\lock_config::get_lock_factory('local_lightyears')->get_lock($key, 8);
            if (!$lock) {
                ly_error('Another registration is in progress. Try again shortly.');
            }
            $locks[] = $lock;
        }
        $tx = $DB->start_delegated_transaction();
        try {
            $oldgroup = ly_cohort($old->idnumber);
            $newgroup = ly_cohort($new->idnumber);
            if (!cohort_is_member($oldgroup, $studentid) || cohort_is_member($newgroup, $studentid)) {
                ly_error('The class register has changed. Refresh it and check both classes.');
            }
            $limit = (int)$DB->get_field('config_plugins', 'value',
                ['plugin' => 'local_lightyears', 'name' => 'capacity_' . $destination]);
            if ($limit && $DB->count_records('cohort_members', ['cohortid' => $newgroup]) >= $limit) {
                ly_error('The destination class has reached its registration limit.');
            }
            $other = $DB->record_exists_sql('SELECT 1 FROM {user_enrolments} ue
                    JOIN {enrol} e ON e.id = ue.enrolid JOIN {course} c ON c.id = e.courseid
                   WHERE ue.userid = ? AND c.category = ? AND ue.status = ? AND e.status = ?
                     AND (e.enrol <> ? OR e.customint1 <> ? OR e.customint1 IS NULL)',
                [$studentid, $source, ENROL_USER_ACTIVE, ENROL_INSTANCE_ENABLED, 'cohort', $oldgroup]);
            if ($other) {
                ly_error('Review separate subject enrolments in the old class before moving this student.');
            }
            if ($from->id != $to->id) {
                $remaining = $DB->record_exists_sql('SELECT 1 FROM {cohort_members} m
                    JOIN {cohort} h ON h.id = m.cohortid WHERE m.userid = ? AND h.id <> ? AND h.idnumber LIKE ?',
                    [$studentid, $oldgroup, $from->idnumber . '-form-%-class-%']);
                if ($remaining) {
                    ly_error('Review other class memberships at the original school before transferring.');
                }
                cohort_remove_member(ly_cohort($from->idnumber . '-students'), $studentid);
                cohort_add_member(ly_cohort($to->idnumber . '-students'), $studentid);
            }
            cohort_remove_member($oldgroup, $studentid);
            cohort_add_member($newgroup, $studentid);
            // Never reactivate an old parent link, even if the child later returns.
            $DB->set_field_select('local_lightyears_invite', 'revoked', 1,
                'classid IN (?, ?) AND kind = ? AND childid = ?', [$source, $destination, 'parent', $studentid]);
            $DB->set_field('local_lightyears_invite', 'revoked', 1,
                ['classid' => $source, 'kind' => 'student', 'userid' => 0, 'email' => $student->email]);
            $tx->allow_commit();
        } catch (Throwable $e) {
            $tx->rollback($e);
        }
    } finally {
        foreach (array_reverse($locks) as $lock) {
            $lock->release();
        }
    }
}
