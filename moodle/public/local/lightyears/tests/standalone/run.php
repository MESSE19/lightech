<?php
// Fast tests for the plugin's rules: php moodle/public/local/lightyears/tests/standalone/run.php
require(__DIR__ . '/shim.php');
require(__DIR__ . '/../../classes/competency.php');
use local_lightyears\competency as c;

$pass = $fail = 0;
function ok(bool $cond, string $name): void { global $pass, $fail; $cond ? $pass++ : $fail++; if (!$cond) { echo "  [FAIL] $name\n"; } }
function refused(callable $f, string $expect, string $name): void {
    try { $f(); ok(false, "$name (was allowed)"); }
    catch (moodle_exception $e) { ok(stripos($e->getMessage(), $expect) !== false, "$name (said: {$e->getMessage()})"); }
}
function as_user(int $id): void { $GLOBALS['USER'] = (object)['id' => $id]; }
function T(string $t): string { return 'local_lightyears_' . $t; }

$DB = new sqlite_moodle(__DIR__ . '/../../db/install.xml');
const ADMIN = 1, AUTHOR = 2, APPROVER = 3, TEACHER = 4, MODERATOR = 5, CERTIFIER = 6, LEARNER = 10, OTHER = 11, STAFF = 12, DIRECTOR = 13, OUTSIDER = 14;
const COURSE = 7, COURSE2 = 8;
world::$caps = [AUTHOR => [COURSE => ['compdefine']], APPROVER => [0 => ['compapprove']], DIRECTOR => [0 => ['groupreport', 'assessstaff', 'compapprove']],
    TEACHER => [COURSE => ['assess', 'compdefine', 'moderate']], MODERATOR => [COURSE => ['moderate', 'assess']],
    CERTIFIER => [0 => ['certify']], STAFF => []];
world::$enrolled = [COURSE => [LEARNER => 'student', OTHER => 'student', TEACHER => 'teacher'], COURSE2 => [OUTSIDER => 'student']];

$std = array_fill_keys(array_keys(c::TEXTS), 'Stated') + ['code' => 'ENG-OPEN', 'name' => 'Write an effective opening',
    'steps' => ['Read the prompt', 'Draft the opening'],
    'criteria' => [['label' => 'Orients the reader', 'kind' => 'essential', 'component' => 'skill', 'indicator' => 'Place and viewpoint are clear'],
        ['label' => 'Controls sentences', 'kind' => 'quality', 'component' => 'skill', 'indicator' => 'Varied, accurate sentences'],
        ['label' => 'Next step', 'kind' => 'developmental', 'component' => 'disposition', 'indicator' => 'Acts on feedback']],
    'tasks' => [['title' => 'Unseen prompt', 'instructions' => 'Write 100 words.']]];

// --- Creating, approving and versioning standards
as_user(LEARNER);
refused(fn() => c::create($std, COURSE), 'compdefine', 'Learner cannot create a competency');
as_user(AUTHOR);
refused(fn() => c::create($std, 0), 'compdefine', 'Course permission does not reach the whole site');
refused(fn() => c::create(['kind' => 'x'] + ['criteria' => [['label' => 'A', 'indicator' => 'x'], ['label' => 'a', 'indicator' => 'y']]] + $std, COURSE), 'different name', 'Duplicate criteria refused');
$draft = c::create($std, COURSE);
$v = $DB->get_record(T('compver'), ['id' => $draft]);
ok($v->status === 'draft' && (int)$v->version === 1, 'New competency starts as draft version 1');
$mass = c::create(['code' => 'MASS', 'status' => 'validated', 'approvedby' => AUTHOR, 'version' => 9] + $std, COURSE);
$m = $DB->get_record(T('compver'), ['id' => $mass]);
ok($m->status === 'draft' && !(int)$m->approvedby && (int)$m->version === 1, 'Mass assignment of status, approver and version is ignored');
$bad = c::create(['code' => 'EMPTY', 'purpose' => ''] + $std, COURSE);
refused(fn() => c::propose($bad), 'Purpose is missing', 'Incomplete standard cannot be proposed');
$off = c::create(['code' => 'OFFICIAL', 'basis' => 'official'] + $std, COURSE);
refused(fn() => c::propose($off), 'examination board document', 'Official basis needs a source');
c::propose($draft);
ok(str_contains(c::standing($DB->get_record(T('compver'), ['id' => $draft])), 'not an official ZIMSEC or Cambridge'), 'Proposed standard says it is not official');
refused(fn() => c::update_draft($draft, $std), 'new version', 'A proposed standard cannot be edited');
refused(fn() => c::review($draft, true, 'Good'), 'compapprove', 'Author without permission cannot approve');
world::$caps[AUTHOR][0] = ['compapprove'];
refused(fn() => c::review($draft, true, 'Good'), 'someone else', 'Author cannot approve their own standard');
unset(world::$caps[AUTHOR][0]);
as_user(APPROVER);
refused(fn() => c::assign_reviewer($draft, AUTHOR), 'own standard', 'Author cannot be the reviewer');
c::assign_reviewer($draft, DIRECTOR);
refused(fn() => c::review($draft, true, 'Good'), 'Another reviewer', 'Only the assigned reviewer can review');

// --- A proposed standard can be tried, never used to certify
as_user(TEACHER);
refused(fn() => c::open($draft, LEARNER, COURSE, 'summative'), 'only proposed', 'Proposed standard cannot certify');
ok(c::open($draft, OTHER, COURSE, 'diagnostic') > 0, 'Proposed standard can be tried diagnostically');
as_user(DIRECTOR);
c::review($draft, true, 'Checked against practice');
$v = $DB->get_record(T('compver'), ['id' => $draft]);
ok($v->status === 'validated' && (int)$v->approvedby === DIRECTOR && (int)$v->timeapproved > 0, 'Approval records reviewer and date');

// --- Diagnostic assessment and access
as_user(OTHER);
refused(fn() => c::open($draft, LEARNER, COURSE, 'diagnostic'), 'cannot assess', 'Learner cannot assess another learner');
refused(fn() => c::open($draft, OTHER, COURSE, 'summative'), 'cannot assess', 'Nobody assesses themself');
as_user(TEACHER);
refused(fn() => c::open($draft, OUTSIDER, COURSE2, 'diagnostic'), 'cannot assess', 'Teacher cannot reach another course');
refused(fn() => c::open($draft, OUTSIDER, COURSE, 'diagnostic'), 'not an active learner', 'Person outside the course refused');
world::$separate = [COURSE]; world::$groups[COURSE] = [TEACHER => [1], LEARNER => [2]];
refused(fn() => c::open($draft, LEARNER, COURSE, 'diagnostic'), 'cannot assess', 'Separate groups are respected');
world::$separate = [];
[$ess, $qual, $dev] = array_map(fn($x) => (int)$x->id, array_values(c::parts($draft)['criteria']));
$diag = c::open($draft, LEARNER, COURSE, 'diagnostic');
ok(c::outcome($diag) === 'notassessed', 'No judgement yet means Not assessed');
refused(fn() => c::judge($diag, $ess, 'met'), 'Verify at least one', 'Cannot judge without verified evidence');
$otherstd = (int)array_key_first(c::parts($mass)['criteria']);
refused(fn() => c::judge($diag, $otherstd, 'insufficient'), 'different standard', 'Criterion from another standard refused');
refused(fn() => c::judge($diag, $dev, 'na'), 'reason', 'Not applicable needs a reason');
c::judge($diag, $ess, 'insufficient');
ok(c::outcome($diag) === 'insufficient', 'Missing evidence gives Insufficient evidence');
refused(fn() => c::recommend($diag), 'cannot lead to certification', 'Diagnostic work cannot certify');

// --- Deficiencies and pathway
refused(fn() => c::add_deficiency($diag, $qual, 'Weak setting', 'x'), 'Judge this criterion', 'Deficiency needs a judgement');
$def = c::add_deficiency($diag, $ess, 'Weak  Setting', 'The reader cannot tell where we are.');
c::judge($diag, $qual, 'insufficient');
refused(fn() => c::add_deficiency($diag, $qual, 'weak setting', 'Again'), 'one place only', 'Same deficiency cannot be scored twice');
refused(fn() => c::create_pathway($diag, 'Plan', 0, [['title' => 'x', 'url' => 'javascript:alert(1)']]), 'https://', 'Unsafe link refused');
$path = c::create_pathway($diag, 'Openings', time() + DAYSECS, [['title' => 'Study two openings', 'kind' => 'learning', 'url' => 'https://library.lightyears.tech/library', 'deficid' => $def]]);
$act = (int)$DB->get_record(T('pathact'), ['pathwayid' => $path])->id;
as_user(OTHER);
refused(fn() => c::complete_activity($act), 'cannot assess', 'Another learner cannot complete the activity');
as_user(LEARNER);
c::complete_activity($act);
ok($DB->get_record(T('pathway'), ['id' => $path])->status === 'complete', 'Finished activities complete the pathway');
ok(c::summary(LEARNER)[$v->compid]->state === 'notassessed', 'Finishing training does not create competence');

// --- Evidence
as_user(TEACHER);
$sum = c::open($draft, LEARNER, COURSE, 'summative');
as_user(OTHER);
$ev = ['etype' => 'work', 'title' => 'Opening', 'source' => 'Classwork', 'content' => 'Water crept out from under the door.'];
refused(fn() => c::add_evidence($sum, $ess, $ev), 'cannot assess', 'Another learner cannot add evidence (IDOR)');
ok(!c::can_view($DB->get_record(T('occasion'), ['id' => $sum])), 'Another learner cannot view the assessment (IDOR)');
as_user(LEARNER);
refused(fn() => c::add_evidence($sum, $ess, ['etype' => 'observation'] + $ev), 'Only an assessor', 'Learner cannot add an observation record');
refused(fn() => c::add_evidence($sum, $ess, ['content' => ''] + $ev), 'Add a file', 'Empty evidence refused');
$e1 = c::add_evidence($sum, $ess, ['content' => '<script>x</script>First'] + $ev);
ok(!str_contains($DB->get_record(T('evidence'), ['id' => $e1])->content, '<script'), 'Markup is stripped from evidence');
$e2 = c::add_evidence($sum, $ess, $ev, $e1);
ok((int)$DB->get_record(T('evidence'), ['id' => $e2])->version === 2 && (int)$DB->get_record(T('evidence'), ['id' => $e1])->superseded === 1, 'New evidence version keeps the old one');
refused(fn() => c::verify_evidence($e2, true, ''), 'cannot assess', 'Learner cannot verify evidence');
refused(fn() => c::judge($sum, $ess, 'met'), 'cannot assess', 'Learner cannot judge themself');
ok(c::outcome($sum) === 'notassessed', 'Uploading evidence alone gives no result');
as_user(TEACHER);
refused(fn() => c::judge($sum, $ess, 'met'), 'Verify at least one', 'Unverified evidence is not enough');
refused(fn() => c::verify_evidence($e2, false, ''), 'reason', 'Rejecting evidence needs a reason');
c::verify_evidence($e2, true, 'Written in class');
refused(fn() => c::judge($sum, $ess, 'notmet'), 'comment', 'Not meeting the standard needs a comment');
c::judge($sum, $ess, 'notmet', 'No place is given.');
ok(c::outcome($sum) === 'notyet', 'Poor performance gives Not yet competent, not Insufficient evidence');

// --- Certification of a poor result, then reassessment
refused(fn() => c::decide($sum, 'notyet', '', 'x'), 'certify', 'Teacher cannot certify');
as_user(CERTIFIER);
refused(fn() => c::decide($sum, 'notyet', '', 'x'), 'must recommend', 'No decision before a recommendation');
as_user(TEACHER);
c::recommend($sum);
refused(fn() => c::judge($sum, $ess, 'met'), 'closed', 'Judgements are fixed after the recommendation');
as_user(CERTIFIER);
refused(fn() => c::decide($sum, 'competent', 'Kind', 'x'), 'evidence supports', 'Cannot certify beyond the evidence');
refused(fn() => c::decide($sum, 'insufficient', 'x', 'x'), 'evidence supports', 'Poor performance cannot be relabelled as missing evidence');
$d1 = c::decide($sum, 'notyet', '', 'Name the place in the first sentence.');
as_user(OTHER);
refused(fn() => c::request_reassessment($d1, 'x'), 'your own', 'Cannot request reassessment for someone else');
as_user(LEARNER);
c::request_reassessment($d1, 'Practised three openings.');
refused(fn() => c::request_reassessment($d1, 'Again'), 'already asked', 'One open request at a time');
as_user(TEACHER);
refused(fn() => c::schedule_reassessment($d1, time() - 5 * DAYSECS), 'today', 'Past dates refused');
c::schedule_reassessment($d1, time() + DAYSECS);
$before = $DB->get_records(T('judgement'), ['occasionid' => $sum]);
$re = c::reassess($d1, 'summative');
refused(fn() => c::reassess($d1, 'summative'), 'already started', 'A reassessment starts once');
ok((int)$DB->get_record(T('occasion'), ['id' => $re])->attempt === 2 && $before == $DB->get_records(T('judgement'), ['occasionid' => $sum]), 'Reassessment is attempt 2 and leaves attempt 1 unchanged');
refused(fn() => c::resolve_deficiency($def), 'Reassess', 'Deficiency stays open until the criterion is met');
$e3 = c::add_evidence($re, $ess, ['etype' => 'observation'] + $ev);
c::verify_evidence($e3, true, '');
c::judge($re, $ess, 'advanced');
ok(c::outcome($re) === 'competent', 'Advanced needs the quality criteria too');
$e4 = c::add_evidence($re, $qual, $ev); c::verify_evidence($e4, true, ''); c::judge($re, $qual, 'advanced');
ok(c::outcome($re) === 'advanced', 'All applicable criteria advanced gives Advanced');
c::resolve_deficiency($def);
ok($DB->get_record(T('defic'), ['id' => $def])->status === 'resolved', 'Deficiency closes after reassessment');

// --- Moderation
c::recommend($re);
refused(fn() => c::moderate($re, true, 'ok'), 'Someone other than', 'Assessor cannot moderate their own assessment');
as_user(CERTIFIER);
refused(fn() => c::decide($re, 'advanced', '', 'x'), 'must recommend', 'No certificate while moderation is open');
as_user(LEARNER);
refused(fn() => c::moderate($re, true, 'ok'), 'moderate', 'Learner cannot moderate');
as_user(MODERATOR);
refused(fn() => c::moderate($re, true, ''), 'comment', 'Moderation needs a comment');
c::moderate($re, false, 'Check the sentence control again.');
ok($DB->get_record(T('occasion'), ['id' => $re])->status === 'open', 'Disagreement reopens the assessment');
as_user(TEACHER); c::judge($re, $qual, 'met'); c::recommend($re);
as_user(MODERATOR); c::moderate($re, true, 'Agreed after second look.');
as_user(CERTIFIER);
refused(fn() => c::decide($re, 'notyet', '', 'x'), 'reason', 'A more cautious decision needs a reason');
$d2 = c::decide($re, 'competent', '', 'Clear opening. Now vary sentence length.');
ok((int)$DB->get_record(T('decision'), ['id' => $d2])->previousid === $d1 && $DB->get_record(T('decision'), ['id' => $d1])->state === 'notyet', 'New decision links to the old one, which is unchanged');
ok($DB->count_records(T('judgement'), ['occasionid' => $re, 'criterionid' => $qual]) === 2, 'Changed judgements stay in the history');
ok(c::summary(LEARNER)[$v->compid]->state === 'competent', 'Summary shows the current state');

// --- Not applicable, self and peer review
as_user(TEACHER);
$na = c::open($draft, OTHER, COURSE, 'summative'); c::judge($na, $ess, 'na', '', 'Medical exemption');
ok(c::outcome($na) === 'na', 'All essential criteria excused gives Not applicable');
c::recommend($na); as_user(CERTIFIER);
refused(fn() => c::decide($na, 'na', '', 'x'), 'reason', 'Not applicable decision needs a reason');
ok(c::decide($na, 'na', 'Medical exemption', 'You are excused this term.') > 0, 'Not applicable can be recorded');
as_user(LEARNER);
$self = c::open($draft, LEARNER, COURSE, 'self'); c::judge($self, $ess, 'met');
refused(fn() => c::recommend($self), 'cannot assess', 'Self-assessment cannot certify');
ok(c::open($draft, OTHER, COURSE, 'peer') > 0, 'Peer review can be opened');
as_user(OUTSIDER);
refused(fn() => c::open($draft, OTHER, COURSE, 'peer'), 'same course', 'Peer must be in the course');

// --- Staff competence
as_user(TEACHER);
refused(fn() => c::open($draft, STAFF, 0, 'observation'), 'cannot assess', 'Teacher cannot assess staff');
as_user(DIRECTOR);
ok(c::open($draft, STAFF, 0, 'observation') > 0, 'Director can assess a teacher');
as_user(STAFF);
ok(c::add_cpd('Marking workshop', 'workshop', '3', 'I now quote evidence.', time()) > 0, 'Professional development recorded');
refused(fn() => c::add_cpd('x', 'workshop', '-1', 'x', time()), 'hours', 'Invalid hours refused');
refused(fn() => c::report(), 'groupreport', 'Report needs permission');

// --- New version
as_user(AUTHOR);
$v2 = c::new_version($draft, COURSE);
refused(fn() => c::new_version($draft, COURSE), 'already being prepared', 'One draft at a time');
c::propose($v2); as_user(DIRECTOR); c::review($v2, true, 'Improved');
ok($DB->get_record(T('compver'), ['id' => $draft])->status === 'retired' && (int)$DB->get_record(T('compver'), ['id' => $v2])->version === 2, 'Approving version 2 retires version 1');
ok((int)$DB->get_record(T('decision'), ['id' => $d2])->versionid === $draft, 'Old decisions still point at the version they used');
as_user(TEACHER);
refused(fn() => c::open($draft, LEARNER, COURSE, 'summative'), 'not in use', 'Retired version cannot be used');

// --- Report and audit
as_user(DIRECTOR);
$report = c::report();
ok(count($report['results']) === 2, 'Report counts each person once per competency');
ok(c::audit_check() === 0, 'Audit trail is intact');
$n = $DB->count_records(T('audit'));
try { c::propose(999999); } catch (moodle_exception $e) {}
ok($DB->count_records(T('audit')) === $n, 'A refused action leaves no change');
$DB->set_field(T('audit'), 'actorid', 99, ['id' => 5]);
ok(c::audit_check() === 5, 'Tampering with the audit trail is detected');

if (is_file(__DIR__ . '/marker.php')) { require(__DIR__ . '/marker.php'); }
echo "Plugin rules: $pass passed, $fail failed.\n";
exit($fail ? 1 : 0);
