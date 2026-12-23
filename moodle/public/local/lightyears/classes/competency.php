<?php
// Part of the LightYears school portal.
namespace local_lightyears;

defined('MOODLE_INTERNAL') || die();

use context_course;
use context_system;
use moodle_exception;
use required_capability_exception;
use stdClass;

/**
 * Competency rules. Every permission check and every rule lives here, so no page can bypass them.
 * History is never overwritten: versions, judgements, evidence versions, attempts and decisions are only added.
 */
final class competency {
    /** The six certification states. */
    public const STATES = ['notassessed' => 'Not assessed', 'insufficient' => 'Insufficient evidence',
        'notyet' => 'Not yet competent', 'competent' => 'Competent', 'advanced' => 'Advanced', 'na' => 'Not applicable'];
    public const OUTCOMES = ['met' => 'Meets the standard', 'advanced' => 'Advanced', 'notmet' => 'Does not meet the standard',
        'insufficient' => 'Insufficient evidence', 'na' => 'Not applicable'];
    public const MODES = ['diagnostic' => 'Diagnostic assessment', 'formative' => 'Formative assessment',
        'summative' => 'Summative assessment', 'observation' => 'Practical observation', 'portfolio' => 'Portfolio assessment',
        'reviewer' => 'Reviewer assessment', 'self' => 'Self-assessment', 'peer' => 'Peer review'];
    /** Only these can lead to a certification decision. */
    public const CERTIFYING = ['summative', 'observation', 'portfolio', 'reviewer'];
    public const STATUSES = ['draft' => 'Draft', 'proposed' => 'Proposed', 'validated' => 'Validated', 'retired' => 'Retired'];
    public const BASES = ['internal' => 'Internal school standard', 'official' => 'Official examination requirement'];
    public const KINDS = ['essential' => 'Essential', 'quality' => 'Quality', 'developmental' => 'Developmental feedback only'];
    public const COMPONENTS = ['knowledge' => 'Knowledge', 'skill' => 'Practical skill', 'disposition' => 'Disposition', 'generic' => 'Generic skill'];
    public const EVIDENCE = ['document' => 'Uploaded document', 'work' => 'Learner work', 'marking' => 'Marking record',
        'observation' => 'Observation record', 'media' => 'Video or audio link', 'note' => 'Reviewer note',
        'moderation' => 'Moderation record', 'result' => 'Assessment result', 'portfolio' => 'Portfolio entry', 'external' => 'External verification'];
    /** Text every standard must state before it can be proposed. */
    public const TEXTS = ['purpose' => 'Purpose', 'context' => 'Context of performance', 'knowledge' => 'Knowledge requirements',
        'skills' => 'Practical skills', 'dispositions' => 'Required dispositions', 'generics' => 'Generic skills',
        'conditions' => 'Conditions of performance', 'evidencereq' => 'Required evidence', 'mastery' => 'Mastery criteria',
        'method' => 'Assessment method', 'minstandard' => 'Minimum acceptable standard', 'advstandard' => 'Advanced-performance standard'];

    private const T = 'local_lightyears_';

    // ---- Helpers ----------------------------------------------------------------------------------------------

    private static function fail(string $message): never {
        throw new moodle_exception('portalmessage', 'local_lightyears', '', $message);
    }

    private static function get(string $table, int $id): stdClass {
        global $DB;
        return $DB->get_record(self::T . $table, ['id' => $id], '*', MUST_EXIST);
    }

    private static function add(string $table, array $data): int {
        global $DB;
        return (int)$DB->insert_record(self::T . $table, (object)$data);
    }

    private static function text($value, int $max = 10000): string {
        $value = trim(clean_param((string)$value, PARAM_TEXT));
        return \core_text::substr($value, 0, $max);
    }

    private static function need($value, string $label, int $max = 10000): string {
        $value = self::text($value, $max);
        if ($value === '') {
            self::fail($label . ' is required.');
        }
        return $value;
    }

    private static function pick($value, array $options, string $label): string {
        if (!is_string($value) || !array_key_exists($value, $options)) {
            self::fail('Choose a valid ' . $label . '.');
        }
        return $value;
    }

    private static function link($url): ?string {
        $url = trim((string)$url);
        if ($url === '') {
            return null;
        }
        if (!preg_match('#^https://[^\s<>"\']+$#iD', $url) || clean_param($url, PARAM_URL) === '') {
            self::fail('Links must be complete and start with https://.');
        }
        return $url;
    }

    /** Run a change so that it is saved with its audit entry, or not at all. */
    private static function change(callable $work) {
        global $DB;
        $tx = $DB->start_delegated_transaction();
        try {
            $result = $work();
            $tx->allow_commit();
            return $result;
        } catch (\Throwable $e) {
            $tx->rollback($e);
            throw $e;
        }
    }

    public static function context(int $courseid): \context {
        return $courseid ? context_course::instance($courseid) : context_system::instance();
    }

    // ---- Audit ------------------------------------------------------------------------------------------------

    private static function hash(stdClass $r): string {
        return hash('sha256', implode('|', [$r->prevhash, $r->entity, (int)$r->entityid, $r->action, (int)$r->actorid,
            (string)$r->details, (int)$r->timecreated]));
    }

    private static function log(string $entity, int $id, string $action, array $details = []): void {
        global $DB, $USER;
        $lock = \core\lock\lock_config::get_lock_factory('local_lightyears')->get_lock('competency-audit', 10);
        if (!$lock) {
            self::fail('Another change is being saved. Try again.');
        }
        try {
            $last = $DB->get_records(self::T . 'audit', null, 'id DESC', 'id, hash', 0, 1);
            $row = (object)['entity' => $entity, 'entityid' => $id, 'action' => $action, 'actorid' => (int)$USER->id,
                'details' => $details ? json_encode($details, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null,
                'prevhash' => $last ? reset($last)->hash : '', 'timecreated' => time()];
            $row->hash = self::hash($row);
            if ($row->prevhash === '') {
                $row->prevhash = '0';
                $row->hash = self::hash($row);
            }
            $DB->insert_record(self::T . 'audit', $row);
        } finally {
            $lock->release();
        }
    }

    /** Returns the id of the first altered or missing-link entry, or 0 when the trail is intact. */
    public static function audit_check(): int {
        global $DB;
        $prev = '0';
        $rs = $DB->get_recordset(self::T . 'audit', null, 'id ASC');
        try {
            foreach ($rs as $row) {
                if ($row->prevhash !== $prev || !hash_equals(self::hash($row), $row->hash)) {
                    return (int)$row->id;
                }
                $prev = $row->hash;
            }
        } finally {
            $rs->close();
        }
        return 0;
    }

    // ---- Permissions ------------------------------------------------------------------------------------------

    public static function can(string $what, int $courseid): bool {
        if ($what === 'assess' && !$courseid) {
            $what = 'assessstaff';
        }
        return has_capability('local/lightyears:' . $what, self::context($courseid));
    }

    private static function must(string $what, int $courseid): void {
        if (!self::can($what, $courseid)) {
            if ($what === 'assess' && !$courseid) {
                $what = 'assessstaff';
            }
            throw new required_capability_exception(self::context($courseid), 'local/lightyears:' . $what, 'nopermissions', '');
        }
    }

    /** In a separate-groups course a teacher only reaches learners in their own groups. */
    private static function same_group(int $courseid, int $userid): bool {
        global $USER;
        if (!$courseid || groups_get_course_groupmode(get_course($courseid)) != SEPARATEGROUPS
                || has_capability('moodle/site:accessallgroups', self::context($courseid))) {
            return true;
        }
        $mine = array_keys(groups_get_all_groups($courseid, $USER->id));
        return (bool)array_intersect($mine, array_keys(groups_get_all_groups($courseid, $userid)));
    }

    /** Can the signed-in person act as assessor for this occasion? Never for their own assessment. */
    public static function can_assess(stdClass $o): bool {
        global $USER;
        if ((int)$o->userid === (int)$USER->id) {
            return false;
        }
        return self::can('assess', (int)$o->courseid) && self::same_group((int)$o->courseid, (int)$o->userid);
    }

    public static function can_view(stdClass $o): bool {
        global $USER;
        if (in_array((int)$USER->id, [(int)$o->userid, (int)$o->assessorid], true) || self::can_assess($o)) {
            return true;
        }
        foreach (['moderate', 'certify'] as $what) {
            if (self::can($what, (int)$o->courseid) && self::same_group((int)$o->courseid, (int)$o->userid)) {
                return true;
            }
        }
        return has_capability('local/lightyears:groupreport', context_system::instance());
    }

    /** Judging is done by the assessor role, or by the person or peer who opened a self or peer review. */
    private static function must_judge(stdClass $o): void {
        global $USER;
        if (in_array($o->mode, ['self', 'peer'], true) ? (int)$o->assessorid === (int)$USER->id : self::can_assess($o)) {
            return;
        }
        self::fail('You cannot assess this person.');
    }

    private static function must_assess(stdClass $o): void {
        if (!self::can_assess($o)) {
            self::fail('You cannot assess this person.');
        }
    }

    private static function must_be_open(stdClass $o): void {
        if ($o->status !== 'open') {
            self::fail('This assessment is closed. Start a reassessment to record new work.');
        }
    }

    // ---- Standards --------------------------------------------------------------------------------------------

    /** Create a competency with a first draft version. Returns the version id. */
    public static function create(array $data, int $courseid = 0): int {
        global $DB, $USER;
        self::must('compdefine', $courseid);
        $code = strtoupper(self::need($data['code'] ?? '', 'A code', 60));
        if (!preg_match('/^[A-Z0-9][A-Z0-9._-]*$/D', $code)) {
            self::fail('Use only letters, numbers, dots and dashes in the code.');
        }
        if ($DB->record_exists(self::T . 'comp', ['code' => $code])) {
            self::fail('A competency with this code already exists. Make a new version of it instead.');
        }
        $parent = (int)($data['parentid'] ?? 0);
        if ($parent && self::get('comp', $parent)->parentid) {
            self::fail('A micro-competency cannot have micro-competencies of its own.');
        }
        $dept = (int)($data['departmentid'] ?? 0);
        if ($dept) {
            self::get('dept', $dept);
        }
        $clean = self::clean_version($data);
        return self::change(function() use ($data, $code, $parent, $dept, $clean, $USER) {
            $compid = self::add('comp', ['code' => $code, 'parentid' => $parent, 'departmentid' => $dept,
                'subject' => self::text($data['subject'] ?? '', 120), 'level' => self::text($data['level'] ?? '', 80),
                'board' => self::text($data['board'] ?? '', 40), 'createdby' => $USER->id, 'timecreated' => time()]);
            $id = self::insert_version($compid, 1, $clean);
            self::log('competency', $compid, 'created', ['code' => $code, 'versionid' => $id]);
            return $id;
        });
    }

    private static function clean_version(array $data): array {
        $row = ['name' => self::need($data['name'] ?? '', 'A competency name', 200),
            'basis' => self::pick($data['basis'] ?? 'internal', self::BASES, 'basis'),
            'sourceref' => self::text($data['sourceref'] ?? '', 2000)];
        foreach (array_keys(self::TEXTS) as $field) {
            $row[$field] = self::text($data[$field] ?? '');
        }
        $steps = [];
        foreach ((array)($data['steps'] ?? []) as $step) {
            if (($step = self::text($step, 1000)) !== '') {
                $steps[] = $step;
            }
        }
        $criteria = [];
        foreach ((array)($data['criteria'] ?? []) as $c) {
            $label = self::text($c['label'] ?? '', 200);
            if ($label === '') {
                continue;
            }
            $criteria[] = ['label' => $label, 'component' => self::pick($c['component'] ?? 'skill', self::COMPONENTS, 'component'),
                'kind' => self::pick($c['kind'] ?? 'essential', self::KINDS, 'criterion type'),
                'indicator' => self::need($c['indicator'] ?? '', 'A performance indicator for "' . $label . '"', 2000)];
        }
        $labels = array_map(static fn($c) => \core_text::strtolower($c['label']), $criteria);
        if (count($labels) !== count(array_unique($labels))) {
            self::fail('Each criterion needs a different name, so that a weakness is scored in one place only.');
        }
        $tasks = [];
        foreach ((array)($data['tasks'] ?? []) as $t) {
            $title = self::text($t['title'] ?? '', 200);
            if ($title !== '') {
                $tasks[] = ['title' => $title, 'instructions' => self::need($t['instructions'] ?? '', 'Instructions for "' . $title . '"')];
            }
        }
        return [$row, $steps, $criteria, $tasks];
    }

    private static function insert_version(int $compid, int $number, array $clean): int {
        global $USER;
        $id = self::add('compver', $clean[0] + ['compid' => $compid, 'version' => $number, 'status' => 'draft',
            'createdby' => $USER->id, 'reviewerid' => 0, 'approvedby' => 0, 'timeapproved' => 0,
            'timecreated' => time(), 'timemodified' => time()]);
        self::insert_parts($id, $clean);
        return $id;
    }

    private static function insert_parts(int $id, array $clean): void {
        global $USER;
        foreach ($clean[1] as $i => $step) {
            self::add('compstep', ['versionid' => $id, 'sortorder' => $i + 1, 'description' => $step]);
        }
        foreach ($clean[2] as $i => $c) {
            self::add('compcrit', $c + ['versionid' => $id, 'sortorder' => $i + 1]);
        }
        foreach ($clean[3] as $t) {
            self::add('comptask', $t + ['versionid' => $id, 'createdby' => $USER->id, 'timecreated' => time()]);
        }
    }

    /** Drafts may be edited by their author or an approver. Any later status is fixed; make a new version instead. */
    public static function can_edit(stdClass $v): bool {
        global $USER;
        return $v->status === 'draft' && ((int)$v->createdby === (int)$USER->id || self::can('compapprove', 0));
    }

    public static function update_draft(int $versionid, array $data): void {
        global $DB;
        $v = self::get('compver', $versionid);
        if (!self::can_edit($v)) {
            self::fail('Only the author can edit a draft. A proposed or approved standard needs a new version.');
        }
        $clean = self::clean_version($data);
        self::change(function() use ($DB, $versionid, $clean) {
            $DB->update_record(self::T . 'compver', (object)($clean[0] + ['id' => $versionid, 'timemodified' => time()]));
            foreach (['compstep', 'compcrit', 'comptask'] as $part) {
                $DB->delete_records(self::T . $part, ['versionid' => $versionid]); // Drafts have no assessments yet.
            }
            self::insert_parts($versionid, $clean);
            self::log('version', $versionid, 'draft edited');
        });
    }

    public static function propose(int $versionid): void {
        global $DB;
        $v = self::get('compver', $versionid);
        if (!self::can_edit($v)) {
            self::fail('Only the author can propose this draft.');
        }
        foreach (self::TEXTS as $field => $label) {
            if (trim((string)$v->$field) === '') {
                self::fail($label . ' is missing. Complete it before proposing the standard.');
            }
        }
        if (!$DB->record_exists(self::T . 'compstep', ['versionid' => $versionid])) {
            self::fail('Add at least one observable action step.');
        }
        if (!$DB->record_exists(self::T . 'compcrit', ['versionid' => $versionid, 'kind' => 'essential'])) {
            self::fail('Add at least one essential criterion.');
        }
        if (!$DB->record_exists(self::T . 'comptask', ['versionid' => $versionid])) {
            self::fail('Add at least one assessment task.');
        }
        if ($v->basis === 'official' && trim((string)$v->sourceref) === '') {
            self::fail('Name the examination board document this official requirement comes from.');
        }
        self::change(function() use ($DB, $versionid) {
            $DB->set_field(self::T . 'compver', 'status', 'proposed', ['id' => $versionid]);
            self::log('version', $versionid, 'proposed');
        });
    }

    public static function assign_reviewer(int $versionid, int $userid): void {
        global $DB;
        self::must('compapprove', 0);
        $v = self::get('compver', $versionid);
        if ($v->status !== 'proposed') {
            self::fail('Only a proposed standard can be given a reviewer.');
        }
        if ((int)$v->createdby === $userid) {
            self::fail('The author cannot review their own standard.');
        }
        if (!has_capability('local/lightyears:compapprove', context_system::instance(), $userid)) {
            self::fail('This person does not have permission to approve standards.');
        }
        self::change(function() use ($DB, $versionid, $userid) {
            $DB->set_field(self::T . 'compver', 'reviewerid', $userid, ['id' => $versionid]);
            self::log('version', $versionid, 'reviewer assigned', ['reviewer' => $userid]);
        });
    }

    /** Validate a proposed standard, or return it to its author with a comment. */
    public static function review(int $versionid, bool $approve, string $comment): void {
        global $DB, $USER;
        self::must('compapprove', 0);
        $v = self::get('compver', $versionid);
        if ($v->status !== 'proposed') {
            self::fail('Only a proposed standard can be reviewed.');
        }
        if ((int)$v->createdby === (int)$USER->id) {
            self::fail('You wrote this standard, so someone else must approve it.');
        }
        if ($v->reviewerid && (int)$v->reviewerid !== (int)$USER->id) {
            self::fail('Another reviewer is responsible for this standard.');
        }
        $comment = self::need($comment, 'A review comment');
        self::change(function() use ($DB, $USER, $v, $approve, $comment) {
            if ($approve) {
                foreach ($DB->get_records(self::T . 'compver', ['compid' => $v->compid, 'status' => 'validated']) as $old) {
                    $DB->set_field(self::T . 'compver', 'status', 'retired', ['id' => $old->id]);
                    self::log('version', (int)$old->id, 'retired', ['replacedby' => (int)$v->id]);
                }
            }
            $DB->update_record(self::T . 'compver', (object)['id' => $v->id, 'status' => $approve ? 'validated' : 'draft',
                'reviewerid' => $USER->id, 'approvedby' => $approve ? $USER->id : 0, 'timeapproved' => $approve ? time() : 0,
                'reviewcomment' => $comment, 'timemodified' => time()]);
            self::log('version', (int)$v->id, $approve ? 'validated' : 'returned', ['comment' => $comment]);
        });
    }

    /** Copy a version into a new draft. The old version stays as it is. */
    public static function new_version(int $versionid, int $courseid = 0): int {
        global $DB;
        self::must('compdefine', $courseid);
        $v = self::get('compver', $versionid);
        if ($DB->record_exists_select(self::T . 'compver', "compid = ? AND status IN ('draft', 'proposed')", [$v->compid])) {
            self::fail('A newer version is already being prepared.');
        }
        $parts = self::parts($versionid);
        $data = (array)$v + ['steps' => array_column($parts['steps'], 'description'),
            'criteria' => array_map(static fn($c) => (array)$c, $parts['criteria']),
            'tasks' => array_map(static fn($t) => (array)$t, $parts['tasks'])];
        $clean = self::clean_version($data);
        $next = 1 + (int)$DB->get_field_sql('SELECT MAX(version) FROM {' . self::T . 'compver} WHERE compid = ?', [$v->compid]);
        return self::change(function() use ($v, $next, $clean) {
            $id = self::insert_version((int)$v->compid, $next, $clean);
            self::log('version', $id, 'new version', ['from' => (int)$v->id, 'version' => $next]);
            return $id;
        });
    }

    public static function parts(int $versionid): array {
        global $DB;
        return ['steps' => $DB->get_records(self::T . 'compstep', ['versionid' => $versionid], 'sortorder, id'),
            'criteria' => $DB->get_records(self::T . 'compcrit', ['versionid' => $versionid], 'sortorder, id'),
            'tasks' => $DB->get_records(self::T . 'comptask', ['versionid' => $versionid], 'id')];
    }

    /** One plain label so a proposed or internal standard can never pass as an examination board requirement. */
    public static function standing(stdClass $v): string {
        if ($v->status !== 'validated') {
            return self::STATUSES[$v->status] . ' internal draft, not an official ZIMSEC or Cambridge requirement';
        }
        return $v->basis === 'official' ? 'Validated, based on an official examination requirement'
            : 'Validated school standard, not an official ZIMSEC or Cambridge requirement';
    }

    // ---- Assessment -------------------------------------------------------------------------------------------

    /** Open an assessment occasion. A reassessment points at the earlier occasion and leaves it untouched. */
    public static function open(int $versionid, int $userid, int $courseid, string $mode, int $taskid = 0, int $previousid = 0): int {
        global $DB, $USER;
        self::pick($mode, self::MODES, 'type of assessment');
        $v = self::get('compver', $versionid);
        $practice = !in_array($mode, self::CERTIFYING, true);
        if ($v->status !== 'validated' && !($practice && $v->status === 'proposed')) {
            self::fail($v->status === 'proposed'
                ? 'This standard is only proposed. It can be tried in diagnostic or formative work, but not used to certify.'
                : 'This version of the standard is not in use.');
        }
        if ($courseid) {
            $ctx = context_course::instance($courseid);
            if (!is_enrolled($ctx, $userid, 'mod/assign:submit', true)) {
                self::fail('This person is not an active learner in the course.');
            }
        }
        if ($mode === 'self') {
            if ($userid !== (int)$USER->id) {
                self::fail('A self-assessment can only be opened by the person themself.');
            }
        } else if ($mode === 'peer') {
            if ($userid === (int)$USER->id || !$courseid || !is_enrolled(self::context($courseid), $USER->id, '', true)
                    || !self::same_group($courseid, $userid)) {
                self::fail('A peer review needs two different people in the same course.');
            }
        } else if (!self::can_assess((object)['userid' => $userid, 'courseid' => $courseid])) {
            self::fail('You cannot assess this person.');
        }
        if ($taskid && (int)self::get('comptask', $taskid)->versionid !== $versionid) {
            self::fail('This task belongs to a different standard.');
        }
        $attempt = 1;
        if ($previousid) {
            $old = self::get('occasion', $previousid);
            if ((int)$old->userid !== $userid || (int)$old->compid !== (int)$v->compid || (int)$old->courseid !== $courseid) {
                self::fail('The earlier assessment belongs to a different person, course or competency.');
            }
            if ($old->status !== 'decided') {
                self::fail('Finish the earlier assessment before reassessing.');
            }
            $attempt = (int)$old->attempt + 1;
        }
        return self::change(function() use ($v, $versionid, $userid, $courseid, $mode, $taskid, $previousid, $attempt, $USER) {
            $id = self::add('occasion', ['versionid' => $versionid, 'compid' => $v->compid, 'userid' => $userid, 'courseid' => $courseid,
                'assessorid' => $USER->id, 'taskid' => $taskid, 'mode' => $mode, 'attempt' => $attempt, 'previousid' => $previousid,
                'status' => 'open', 'timecreated' => time(), 'timemodified' => time()]);
            self::log('occasion', $id, $previousid ? 'reassessment opened' : 'opened', ['mode' => $mode, 'person' => $userid, 'attempt' => $attempt]);
            return $id;
        });
    }

    private static function criterion(stdClass $o, int $criterionid): stdClass {
        $c = self::get('compcrit', $criterionid);
        if ((int)$c->versionid !== (int)$o->versionid) {
            self::fail('This criterion belongs to a different standard.');
        }
        return $c;
    }

    /** Add evidence, or a new version of earlier evidence. The earlier version is kept. */
    public static function add_evidence(int $occasionid, int $criterionid, array $data, int $replacesid = 0): int {
        global $DB, $USER;
        $o = self::get('occasion', $occasionid);
        $own = (int)$o->userid === (int)$USER->id;
        if (!$own) {
            self::must_judge($o);
        }
        self::must_be_open($o);
        self::criterion($o, $criterionid);
        $row = ['etype' => self::pick($data['etype'] ?? '', self::EVIDENCE, 'evidence type'),
            'title' => self::need($data['title'] ?? '', 'A title', 200), 'source' => self::need($data['source'] ?? '', 'The source', 200),
            'url' => self::link($data['url'] ?? ''), 'content' => self::text($data['content'] ?? '', 20000)];
        if ($own && in_array($row['etype'], ['observation', 'note', 'moderation', 'marking', 'external'], true)) {
            self::fail('Only an assessor can add this type of evidence.');
        }
        if ($row['url'] === null && $row['content'] === '' && empty($data['hasfile'])) {
            self::fail('Add a file, a link or a written description.');
        }
        $version = 1;
        if ($replacesid) {
            $old = self::get('evidence', $replacesid);
            if ((int)$old->occasionid !== $occasionid || (int)$old->criterionid !== $criterionid || $old->superseded) {
                self::fail('This evidence cannot be replaced here.');
            }
            if ((int)$old->creatorid !== (int)$USER->id) {
                self::fail('Only the person who added this evidence can replace it.');
            }
            $version = (int)$old->version + 1;
        }
        return self::change(function() use ($DB, $USER, $o, $occasionid, $criterionid, $row, $version, $replacesid) {
            $id = self::add('evidence', $row + ['occasionid' => $occasionid, 'criterionid' => $criterionid, 'compid' => $o->compid,
                'creatorid' => $USER->id, 'reviewerid' => 0, 'verification' => 'pending', 'version' => $version,
                'replacesid' => $replacesid, 'superseded' => 0, 'timecreated' => time(), 'timereviewed' => 0]);
            if ($replacesid) {
                $DB->set_field(self::T . 'evidence', 'superseded', 1, ['id' => $replacesid]);
            }
            self::log('evidence', $id, 'added', ['occasion' => $occasionid, 'criterion' => $criterionid, 'version' => $version]);
            return $id;
        });
    }

    public static function verify_evidence(int $evidenceid, bool $accept, string $comment): void {
        global $DB, $USER;
        $e = self::get('evidence', $evidenceid);
        $o = self::get('occasion', (int)$e->occasionid);
        self::must_assess($o);
        self::must_be_open($o);
        if ($e->superseded) {
            self::fail('A newer version of this evidence exists.');
        }
        $comment = $accept ? self::text($comment) : self::need($comment, 'A reason for not accepting the evidence');
        self::change(function() use ($DB, $USER, $evidenceid, $accept, $comment) {
            $DB->update_record(self::T . 'evidence', (object)['id' => $evidenceid, 'verification' => $accept ? 'verified' : 'rejected',
                'reviewerid' => $USER->id, 'comment' => $comment, 'timereviewed' => time()]);
            self::log('evidence', $evidenceid, $accept ? 'verified' : 'rejected', ['comment' => $comment]);
        });
    }

    /** Record a judgement. Earlier judgements stay in the history; the latest one counts. */
    public static function judge(int $occasionid, int $criterionid, string $outcome, string $comment = '', string $reason = ''): int {
        global $DB, $USER;
        $o = self::get('occasion', $occasionid);
        self::must_judge($o);
        self::must_be_open($o);
        self::criterion($o, $criterionid);
        self::pick($outcome, self::OUTCOMES, 'judgement');
        $comment = $outcome === 'notmet' ? self::need($comment, 'A comment explaining what fell short') : self::text($comment);
        $reason = $outcome === 'na' ? self::need($reason, 'A reason for "Not applicable"') : self::text($reason);
        if (in_array($outcome, ['met', 'advanced', 'notmet'], true) && !in_array($o->mode, ['self', 'peer'], true)
                && !$DB->record_exists(self::T . 'evidence', ['occasionid' => $occasionid, 'criterionid' => $criterionid,
                    'verification' => 'verified', 'superseded' => 0])) {
            self::fail('Verify at least one piece of evidence for this criterion first, or record "Insufficient evidence".');
        }
        return self::change(function() use ($USER, $occasionid, $criterionid, $outcome, $comment, $reason) {
            $id = self::add('judgement', ['occasionid' => $occasionid, 'criterionid' => $criterionid, 'outcome' => $outcome,
                'comment' => $comment, 'reason' => $reason, 'judgeid' => $USER->id, 'timecreated' => time()]);
            self::log('judgement', $id, $outcome, ['occasion' => $occasionid, 'criterion' => $criterionid]);
            return $id;
        });
    }

    /** Latest judgement for each criterion: criterion id => record. */
    public static function judgements(int $occasionid): array {
        global $DB;
        $latest = [];
        foreach ($DB->get_records(self::T . 'judgement', ['occasionid' => $occasionid], 'id ASC') as $j) {
            $latest[(int)$j->criterionid] = $j;
        }
        return $latest;
    }

    /**
     * Work out the result from the judgements. Marks, attendance and uploads play no part.
     * Poor performance (notyet) and missing evidence (insufficient) are kept apart.
     */
    public static function outcome(int $occasionid): string {
        $o = self::get('occasion', $occasionid);
        $judged = self::judgements($occasionid);
        if (!$judged) {
            return 'notassessed';
        }
        $essential = $quality = [];
        foreach (self::parts((int)$o->versionid)['criteria'] as $c) {
            $result = isset($judged[(int)$c->id]) ? $judged[(int)$c->id]->outcome : 'insufficient';
            if ($c->kind === 'developmental' || $result === 'na') {
                continue; // Feedback only, or excused with a recorded reason.
            }
            ${$c->kind}[] = $result;
        }
        if (!$essential) {
            return 'na';
        }
        if (in_array('notmet', $essential, true)) {
            return 'notyet';
        }
        if (in_array('insufficient', $essential, true)) {
            return 'insufficient';
        }
        return array_unique(array_merge($essential, $quality)) === ['advanced'] ? 'advanced' : 'competent';
    }

    // ---- Deficiencies and training ----------------------------------------------------------------------------

    /** Record a weakness once. The same weakness under a second criterion is refused, so it is never penalised twice. */
    public static function add_deficiency(int $occasionid, int $criterionid, string $name, string $description): int {
        global $DB, $USER;
        $o = self::get('occasion', $occasionid);
        self::must_assess($o);
        $c = self::criterion($o, $criterionid);
        if (self::text($name) === '') {
            self::fail('Give the deficiency a short name.');
        }
        $key = \core_text::strtolower(preg_replace('/\s+/u', ' ', self::text($name, 120)));
        $description = self::need($description, 'A description of the deficiency');
        $j = self::judgements($occasionid)[$criterionid] ?? null;
        if (!$j || !in_array($j->outcome, ['notmet', 'insufficient'], true)) {
            self::fail('Judge this criterion as "Does not meet the standard" or "Insufficient evidence" first.');
        }
        $existing = $DB->get_record(self::T . 'defic', ['occasionid' => $occasionid, 'defkey' => $key]);
        if ($existing) {
            self::fail('This deficiency is already scored under "' . self::get('compcrit', (int)$existing->criterionid)->label .
                '". It can be counted in one place only.');
        }
        return self::change(function() use ($USER, $o, $c, $key, $description) {
            $id = self::add('defic', ['occasionid' => $o->id, 'criterionid' => $c->id, 'userid' => $o->userid, 'defkey' => $key,
                'description' => $description, 'status' => 'open', 'createdby' => $USER->id, 'timecreated' => time(),
                'resolvedby' => 0, 'timeresolved' => 0, 'resolvedoccasionid' => 0]);
            self::log('deficiency', $id, 'recorded', ['occasion' => (int)$o->id, 'criterion' => (int)$c->id]);
            return $id;
        });
    }

    /** A deficiency closes only when a later judgement shows the criterion is met. */
    public static function resolve_deficiency(int $deficid): void {
        global $DB, $USER;
        $d = self::get('defic', $deficid);
        $o = self::get('occasion', (int)$d->occasionid);
        self::must_assess($o);
        if ($d->status !== 'open') {
            self::fail('This deficiency is already resolved.');
        }
        $label = self::get('compcrit', (int)$d->criterionid)->label;
        $found = 0;
        foreach ($DB->get_records_select(self::T . 'occasion', 'userid = ? AND compid = ? AND id >= ?', [$o->userid, $o->compid, $o->id], 'id') as $later) {
            if (in_array($later->mode, ['self', 'peer'], true)) {
                continue;
            }
            foreach (self::judgements((int)$later->id) as $criterionid => $j) {
                if ($j->timecreated >= $d->timecreated && in_array($j->outcome, ['met', 'advanced'], true)
                        && self::get('compcrit', $criterionid)->label === $label) {
                    $found = (int)$later->id;
                }
            }
        }
        if (!$found) {
            self::fail('Reassess "' . $label . '" and judge it as met before closing this deficiency.');
        }
        self::change(function() use ($DB, $USER, $deficid, $found) {
            $DB->update_record(self::T . 'defic', (object)['id' => $deficid, 'status' => 'resolved', 'resolvedby' => $USER->id,
                'timeresolved' => time(), 'resolvedoccasionid' => $found]);
            self::log('deficiency', $deficid, 'resolved', ['occasion' => $found]);
        });
    }

    /** Create a training pathway. Each activity is [title, kind, url, deficid]. */
    public static function create_pathway(int $occasionid, string $title, int $due, array $activities): int {
        global $USER;
        $o = self::get('occasion', $occasionid);
        self::must_assess($o);
        $title = self::need($title, 'A title for the pathway', 200);
        $rows = [];
        foreach ($activities as $a) {
            if (self::text($a['title'] ?? '') === '') {
                continue;
            }
            $deficid = (int)($a['deficid'] ?? 0);
            if ($deficid && (int)self::get('defic', $deficid)->userid !== (int)$o->userid) {
                self::fail('This deficiency belongs to someone else.');
            }
            $rows[] = ['title' => self::text($a['title'], 200), 'url' => self::link($a['url'] ?? ''), 'deficid' => $deficid,
                'kind' => self::pick($a['kind'] ?? 'learning', ['learning' => 1, 'practice' => 1, 'cpd' => 1], 'activity type')];
        }
        if (!$rows) {
            self::fail('Add at least one learning or practice activity.');
        }
        return self::change(function() use ($USER, $o, $title, $due, $rows) {
            $id = self::add('pathway', ['occasionid' => $o->id, 'userid' => $o->userid, 'title' => $title, 'status' => 'active',
                'duedate' => max(0, $due), 'createdby' => $USER->id, 'timecreated' => time()]);
            foreach ($rows as $i => $row) {
                self::add('pathact', $row + ['pathwayid' => $id, 'sortorder' => $i + 1, 'status' => 'todo', 'timedone' => 0, 'doneby' => 0]);
            }
            self::log('pathway', $id, 'assigned', ['person' => (int)$o->userid, 'activities' => count($rows)]);
            return $id;
        });
    }

    /** Completing training is recorded, but it never counts as competence. */
    public static function complete_activity(int $activityid): void {
        global $DB, $USER;
        $a = self::get('pathact', $activityid);
        $p = self::get('pathway', (int)$a->pathwayid);
        if ((int)$p->userid !== (int)$USER->id) {
            self::must_assess(self::get('occasion', (int)$p->occasionid));
        }
        if ($a->status === 'done') {
            return;
        }
        self::change(function() use ($DB, $USER, $a, $p) {
            $DB->update_record(self::T . 'pathact', (object)['id' => $a->id, 'status' => 'done', 'timedone' => time(), 'doneby' => $USER->id]);
            if (!$DB->record_exists(self::T . 'pathact', ['pathwayid' => $p->id, 'status' => 'todo'])) {
                $DB->set_field(self::T . 'pathway', 'status', 'complete', ['id' => $p->id]);
            }
            self::log('pathway', (int)$p->id, 'activity completed', ['activity' => (int)$a->id]);
        });
    }

    public static function add_note(int $occasionid, string $kind, string $body, bool $visible): int {
        global $USER;
        $o = self::get('occasion', $occasionid);
        self::must_assess($o);
        self::pick($kind, ['feedback' => 1, 'observation' => 1, 'comment' => 1], 'note type');
        $body = self::need($body, 'The note');
        return self::change(function() use ($USER, $occasionid, $kind, $body, $visible) {
            $id = self::add('compnote', ['occasionid' => $occasionid, 'userid' => $USER->id, 'kind' => $kind, 'body' => $body,
                'visible' => $visible ? 1 : 0, 'timecreated' => time()]);
            self::log('note', $id, $kind, ['occasion' => $occasionid]);
            return $id;
        });
    }

    // ---- Recommendation, moderation and certification ---------------------------------------------------------

    /** The assessor closes the evidence and recommends a result. Competent and Advanced go to moderation. */
    public static function recommend(int $occasionid, bool $moderate = false): string {
        global $DB, $USER;
        $o = self::get('occasion', $occasionid);
        self::must_assess($o);
        self::must_be_open($o);
        if (!in_array($o->mode, self::CERTIFYING, true)) {
            self::fail(self::MODES[$o->mode] . ' supports learning. It cannot lead to certification.');
        }
        if (self::get('compver', (int)$o->versionid)->status === 'proposed') {
            self::fail('A proposed standard cannot be used to certify.');
        }
        $result = self::outcome($occasionid);
        $moderate = $moderate || in_array($result, ['competent', 'advanced'], true);
        self::change(function() use ($DB, $USER, $occasionid, $result, $moderate) {
            $DB->update_record(self::T . 'occasion', (object)['id' => $occasionid, 'status' => $moderate ? 'moderation' : 'recommended',
                'assessorid' => $USER->id, 'timemodified' => time()]);
            if ($moderate) {
                self::add('moderation', ['occasionid' => $occasionid, 'moderatorid' => 0, 'requestedby' => $USER->id,
                    'status' => 'requested', 'timecreated' => time(), 'timedecided' => 0]);
            }
            self::log('occasion', $occasionid, 'recommended', ['result' => $result, 'moderation' => $moderate]);
        });
        return $result;
    }

    /** Everyone who judged this occasion, plus the assessor. They cannot moderate or certify it. */
    private static function assessors(stdClass $o): array {
        global $DB;
        $ids = [(int)$o->assessorid];
        foreach ($DB->get_records(self::T . 'judgement', ['occasionid' => $o->id], '', 'id, judgeid') as $j) {
            $ids[] = (int)$j->judgeid;
        }
        return array_unique($ids);
    }

    private static function must_be_independent(stdClass $o, string $action): void {
        global $USER;
        if ((int)$o->userid === (int)$USER->id || in_array((int)$USER->id, self::assessors($o), true)) {
            self::fail('Someone other than the assessor and the person assessed must ' . $action . '.');
        }
        if (!self::same_group((int)$o->courseid, (int)$o->userid)) {
            self::fail('This person is not in your groups.');
        }
    }

    public static function moderate(int $occasionid, bool $agree, string $comment): void {
        global $DB, $USER;
        $o = self::get('occasion', $occasionid);
        self::must('moderate', (int)$o->courseid);
        self::must_be_independent($o, 'moderate');
        if ($o->status !== 'moderation') {
            self::fail('This assessment is not waiting for moderation.');
        }
        $comment = self::need($comment, 'A moderation comment');
        $m = $DB->get_records(self::T . 'moderation', ['occasionid' => $occasionid, 'status' => 'requested'], 'id DESC', '*', 0, 1);
        if (!$m) {
            self::fail('No moderation was requested.');
        }
        $m = reset($m);
        self::change(function() use ($DB, $USER, $occasionid, $agree, $comment, $m) {
            $DB->update_record(self::T . 'moderation', (object)['id' => $m->id, 'moderatorid' => $USER->id,
                'status' => $agree ? 'agreed' : 'disagreed', 'comment' => $comment, 'timedecided' => time()]);
            // A disagreement reopens the assessment, so the assessor can look at the evidence again.
            $DB->update_record(self::T . 'occasion', (object)['id' => $occasionid, 'status' => $agree ? 'recommended' : 'open', 'timemodified' => time()]);
            self::log('moderation', (int)$m->id, $agree ? 'agreed' : 'disagreed', ['occasion' => $occasionid, 'comment' => $comment]);
        });
    }

    /** States a certifier may record: the worked-out result, or a more cautious one with a reason. */
    public static function allowed_states(int $occasionid): array {
        $result = self::outcome($occasionid);
        return ['advanced' => ['advanced', 'competent', 'notyet', 'insufficient'],
            'competent' => ['competent', 'notyet', 'insufficient']][$result] ?? [$result];
    }

    public static function decide(int $occasionid, string $state, string $reason, string $feedback): int {
        global $DB, $USER;
        $o = self::get('occasion', $occasionid);
        self::must('certify', (int)$o->courseid);
        self::must_be_independent($o, 'make the decision');
        self::pick($state, self::STATES, 'certification state');
        if ($o->status !== 'recommended') {
            self::fail('The assessor must recommend a result, and any moderation must agree, before a decision.');
        }
        $result = self::outcome($occasionid);
        if (!in_array($state, self::allowed_states($occasionid), true)) {
            self::fail('The evidence supports "' . self::STATES[$result] . '". You cannot record "' . self::STATES[$state] . '".');
        }
        if ($state !== $result || in_array($state, ['na', 'notassessed'], true)) {
            $reason = self::need($reason, 'A reason for this decision');
        }
        if (in_array($state, ['competent', 'advanced'], true)) {
            $m = $DB->get_records(self::T . 'moderation', ['occasionid' => $occasionid], 'id DESC', '*', 0, 1);
            if (!$m || reset($m)->status !== 'agreed') {
                self::fail('This result needs an agreed moderation first.');
            }
        }
        $feedback = self::need($feedback, 'Feedback for the person assessed');
        $last = self::latest_decision((int)$o->userid, (int)$o->compid);
        return self::change(function() use ($DB, $USER, $o, $state, $result, $reason, $feedback, $last) {
            $id = self::add('decision', ['occasionid' => $o->id, 'compid' => $o->compid, 'versionid' => $o->versionid, 'userid' => $o->userid,
                'state' => $state, 'computed' => $result, 'reason' => self::text($reason), 'feedback' => $feedback,
                'deciderid' => $USER->id, 'previousid' => $last ? $last->id : 0, 'timecreated' => time()]);
            $DB->update_record(self::T . 'occasion', (object)['id' => $o->id, 'status' => 'decided', 'timemodified' => time()]);
            self::log('decision', $id, $state, ['occasion' => (int)$o->id, 'computed' => $result, 'person' => (int)$o->userid]);
            return $id;
        });
    }

    public static function latest_decision(int $userid, int $compid): ?stdClass {
        global $DB;
        $rows = $DB->get_records(self::T . 'decision', ['userid' => $userid, 'compid' => $compid], 'id DESC', '*', 0, 1);
        return $rows ? reset($rows) : null;
    }

    // ---- Reassessment and professional development -----------------------------------------------------------

    public static function request_reassessment(int $decisionid, string $reason): int {
        global $DB, $USER;
        $d = self::get('decision', $decisionid);
        if ((int)$d->userid !== (int)$USER->id) {
            self::fail('You can only request reassessment of your own result.');
        }
        if ((int)self::latest_decision((int)$d->userid, (int)$d->compid)->id !== $decisionid) {
            self::fail('A newer decision exists.');
        }
        if ($DB->record_exists_select(self::T . 'reassess', "decisionid = ? AND status IN ('requested', 'scheduled')", [$decisionid])) {
            self::fail('You have already asked for this reassessment.');
        }
        $reason = self::need($reason, 'What you have done to improve since the decision');
        return self::change(function() use ($USER, $decisionid, $reason) {
            $id = self::add('reassess', ['decisionid' => $decisionid, 'userid' => $USER->id, 'reason' => $reason, 'status' => 'requested',
                'scheduled' => 0, 'handledby' => 0, 'occasionid' => 0, 'timecreated' => time()]);
            self::log('reassessment', $id, 'requested', ['decision' => $decisionid]);
            return $id;
        });
    }

    /** Schedule a reassessment, from a request or on the assessor's own initiative. */
    public static function schedule_reassessment(int $decisionid, int $when): int {
        global $DB, $USER;
        $d = self::get('decision', $decisionid);
        self::must_assess(self::get('occasion', (int)$d->occasionid));
        if ($when < time() - DAYSECS) {
            self::fail('Choose a date from today onwards.');
        }
        $open = $DB->get_records_select(self::T . 'reassess', "decisionid = ? AND status IN ('requested', 'scheduled')", [$decisionid], 'id DESC', '*', 0, 1);
        return self::change(function() use ($DB, $USER, $d, $decisionid, $when, $open) {
            if ($open) {
                $id = (int)reset($open)->id;
                $DB->update_record(self::T . 'reassess', (object)['id' => $id, 'status' => 'scheduled', 'scheduled' => $when, 'handledby' => $USER->id]);
            } else {
                $id = self::add('reassess', ['decisionid' => $decisionid, 'userid' => $d->userid, 'reason' => 'Scheduled by the assessor',
                    'status' => 'scheduled', 'scheduled' => $when, 'handledby' => $USER->id, 'occasionid' => 0, 'timecreated' => time()]);
            }
            self::log('reassessment', $id, 'scheduled', ['date' => $when]);
            return $id;
        });
    }

    /** Start the new attempt on the current validated version. The old attempt and decision stay as they are. */
    public static function reassess(int $decisionid, string $mode): int {
        global $DB;
        $d = self::get('decision', $decisionid);
        $o = self::get('occasion', (int)$d->occasionid);
        self::must_assess($o);
        if ($DB->record_exists(self::T . 'occasion', ['previousid' => $o->id])) {
            self::fail('A reassessment of this attempt has already started.');
        }
        $v = $DB->get_record(self::T . 'compver', ['compid' => $o->compid, 'status' => 'validated']);
        if (!$v) {
            self::fail('This competency has no validated standard at the moment.');
        }
        return self::change(function() use ($DB, $o, $v, $decisionid, $mode) {
            $id = self::open((int)$v->id, (int)$o->userid, (int)$o->courseid, $mode, 0, (int)$o->id);
            foreach ($DB->get_records_select(self::T . 'reassess', "decisionid = ? AND status IN ('requested', 'scheduled')", [$decisionid]) as $r) {
                $DB->update_record(self::T . 'reassess', (object)['id' => $r->id, 'status' => 'started', 'occasionid' => $id]);
            }
            return $id;
        });
    }

    public static function add_cpd(string $title, string $kind, string $hours, string $reflection, int $date, int $compid = 0): int {
        global $USER;
        $title = self::need($title, 'A title', 200);
        self::pick($kind, ['course' => 1, 'workshop' => 1, 'coaching' => 1, 'reading' => 1, 'observation' => 1], 'activity type');
        if (!is_numeric($hours) || $hours <= 0 || $hours > 500) {
            self::fail('Enter the hours as a number between 0 and 500.');
        }
        if ($date <= 0 || $date > time() + DAYSECS) {
            self::fail('Enter the date the activity took place.');
        }
        if ($compid) {
            self::get('comp', $compid);
        }
        $reflection = self::need($reflection, 'What changed in your practice');
        return self::change(function() use ($USER, $title, $kind, $hours, $reflection, $date, $compid) {
            $id = self::add('cpd', ['userid' => $USER->id, 'compid' => $compid, 'title' => $title, 'kind' => $kind,
                'hours' => (string)round((float)$hours, 1), 'reflection' => $reflection, 'datedone' => $date, 'timecreated' => time()]);
            self::log('cpd', $id, 'recorded');
            return $id;
        });
    }

    public static function add_department(int $schoolid, string $name): int {
        global $DB;
        self::must('compapprove', 0);
        $name = self::need($name, 'A department name', 120);
        if ($DB->record_exists(self::T . 'dept', ['schoolid' => $schoolid, 'name' => $name])) {
            self::fail('This department already exists.');
        }
        return self::change(function() use ($schoolid, $name) {
            $id = self::add('dept', ['schoolid' => $schoolid, 'name' => $name, 'active' => 1, 'timecreated' => time()]);
            self::log('department', $id, 'created', ['name' => $name]);
            return $id;
        });
    }

    // ---- Reading ----------------------------------------------------------------------------------------------

    /**
     * A person's current standing for each competency they were assessed on. The caller must already have checked
     * that the viewer may see this person. Contains no assessor notes, so it is safe for learners and families.
     */
    public static function summary(int $userid): array {
        global $DB;
        $out = [];
        $sql = 'SELECT o.id, o.compid, o.mode, o.attempt, o.status, o.timecreated, v.name, v.status AS standard, v.basis
                  FROM {' . self::T . 'occasion} o JOIN {' . self::T . 'compver} v ON v.id = o.versionid
                 WHERE o.userid = ? ORDER BY o.id ASC';
        foreach ($DB->get_records_sql($sql, [$userid]) as $o) {
            $row = $out[$o->compid] ?? (object)['compid' => (int)$o->compid, 'attempts' => 0];
            $row->name = $o->name;
            $row->standing = self::standing((object)['status' => $o->standard, 'basis' => $o->basis]);
            $row->attempts++;
            $row->latest = $o;
            $out[$o->compid] = $row;
        }
        foreach ($out as $row) {
            $d = self::latest_decision($userid, $row->compid);
            $row->state = $d ? $d->state : 'notassessed';
            $row->feedback = $d ? (string)$d->feedback : '';
            $row->decisionid = $d ? (int)$d->id : 0;
            $row->decided = $d ? (int)$d->timecreated : 0;
        }
        return $out;
    }

    /** Figures for directors: current results, open deficiencies by criterion, moderation and training. */
    public static function report(): array {
        global $DB;
        require_capability('local/lightyears:groupreport', context_system::instance());
        $latest = 'SELECT MAX(id) FROM {' . self::T . 'decision} GROUP BY userid, compid';
        return [
            'results' => $DB->get_records_sql('SELECT d.id, d.state, d.timecreated, d.userid, o.courseid, v.name, c.code
                  FROM {' . self::T . 'decision} d JOIN {' . self::T . 'occasion} o ON o.id = d.occasionid
                  JOIN {' . self::T . 'compver} v ON v.id = d.versionid JOIN {' . self::T . 'comp} c ON c.id = d.compid
                 WHERE d.id IN (' . $latest . ') ORDER BY c.code, d.id'),
            'needs' => $DB->get_records_sql('SELECT MIN(x.id) AS id, c.code, k.label, COUNT(x.id) AS total, COUNT(DISTINCT x.userid) AS people
                  FROM {' . self::T . 'defic} x JOIN {' . self::T . 'compcrit} k ON k.id = x.criterionid
                  JOIN {' . self::T . 'compver} v ON v.id = k.versionid JOIN {' . self::T . 'comp} c ON c.id = v.compid
                 WHERE x.status = ? GROUP BY c.code, k.label ORDER BY people DESC', ['open']),
            'moderation' => $DB->get_records_sql('SELECT status, COUNT(id) AS total FROM {' . self::T . 'moderation} GROUP BY status'),
            'cpd' => $DB->get_records(self::T . 'cpd', null, 'datedone DESC', '*', 0, 200),
        ];
    }
}
