<?php
// Uses the plugin like real people do: signs in over HTTP and clicks through every competency screen and the marker.
// php tests/ci/moodle_smoke.php /path/to/moodle http://127.0.0.1:8080      Run only on a throwaway test site.
define('CLI_SCRIPT', true);
[, $moodle, $base] = $argv;
require($moodle . '/config.php');
if ($CFG->wwwroot !== $base || !preg_match('#^http://(127\.0\.0\.1|localhost)#', $base)) { exit("This is not a local test site.\n"); }
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->dirroot . '/mod/assign/locallib.php');
set_config('debug', 32767);
set_config('debugdisplay', 1);
\core\session\manager::set_user(get_admin());
$pass = $fail = 0;
$failed = [];
function ok(bool $c, string $m): void { global $pass, $fail, $failed; $c ? $pass++ : $fail++; if (!$c) { $failed[] = $m; } echo ($c ? '  [PASS] ' : '  [FAIL] ') . $m . "\n"; }

final class person {
    private CurlHandle $c;
    public function __construct(private string $base, string $user, string $password) {
        $this->c = curl_init();
        curl_setopt_array($this->c, [CURLOPT_COOKIEFILE => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 60]);
        preg_match('/name="logintoken" value="([^"]+)"/', $this->send('/login/index.php')[1], $m);
        [, $html] = $this->send('/login/index.php', ['username' => $user, 'password' => $password, 'logintoken' => $m[1] ?? '']);
        ok(str_contains($html, 'login/logout.php'), "$user signs in");
    }
    public function send(string $path, ?array $post = null): array {
        curl_setopt_array($this->c, [CURLOPT_URL => $this->base . $path, CURLOPT_HTTPGET => $post === null] + ($post === null ? [] : [CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => array_filter($post, 'is_object') ? $post : http_build_query($post, "", "&")]));
        $html = (string)curl_exec($this->c);
        return [curl_getinfo($this->c, CURLINFO_RESPONSE_CODE), $html];
    }
    /** Open a plugin page and check that it has no error or warning. */
    public function page(string $path, string $expect): string {
        [$code, $html] = $this->send('/local/lightyears/' . $path);
        $bad = preg_match('/(Coding error|Exception - |Debug info:|<b>(?:Warning|Notice|Deprecated|Fatal error)<\/b>|Stack trace:)[^<]{0,200}/', $html, $m);
        ok($code === 200 && !$bad && str_contains($html, $expect), "$path shows \"$expect\"" . ($bad ? " [$m[0]]" : " [$code]"));
        return $html;
    }
    public function refused(string $path): void {
        [$code, $html] = $this->send('/local/lightyears/' . $path);
        ok($code >= 400 && str_contains($html, 'permission'), "$path is refused [$code]");
    }
    public function act(string $path, string $action, array $data = [], string $expect = 'Saved.'): string {
        preg_match('/"sesskey":"([^"]+)"/', $this->send('/local/lightyears/' . $path)[1], $m);
        [$code, $html] = $this->send('/local/lightyears/' . $path, $data + ['sesskey' => $m[1] ?? '', 'action' => $action]);
        $text = trim(preg_replace('/\s+/', ' ', strip_tags((string)(preg_match('/<div[^>]*(?:alert|errorbox)[^>]*>(.*?)<\/div>/s', $html, $e) ? $e[1] : ''))));
        ok(str_contains($html, $expect), "$path: $action" . (str_contains($html, $expect) ? '' : " [$code] $text"));
        return $html;
    }
}

$password = 'Smoke-Pass-2026!';
$course = create_course((object)['fullname' => 'English Form 3', 'shortname' => 'ENG3', 'category' => core_course_category::get_default()->id]);
$ids = [];
foreach (['author' => 'editingteacher', 'moder' => 'editingteacher', 'learner' => 'student', 'other' => 'student', 'boss' => 'manager'] as $name => $role) {
    $ids[$name] = user_create_user((object)['username' => $name, 'password' => $password, 'firstname' => ucfirst($name), 'lastname' => 'Test', 'email' => "$name@example.test",
        'confirmed' => 1, 'mnethostid' => $CFG->mnet_localhost_id, 'policyagreed' => 1]);
    $roleid = $DB->get_field('role', 'id', ['shortname' => $role], MUST_EXIST);
    $role === 'manager' ? role_assign($roleid, $ids[$name], context_system::instance()->id)
        : enrol_try_internal_enrol($course->id, $ids[$name], $roleid);
}
assign_capability('local/lightyears:groupreport', CAP_ALLOW, $DB->get_field('role', 'id', ['shortname' => 'manager']), context_system::instance()->id, true);
$last = fn(string $t): int => (int)$DB->get_field_sql("SELECT MAX(id) FROM {local_lightyears_$t}");
[$author, $moder, $learner, $other, $boss] = array_map(fn($n) => new person($base, $n, $password), array_keys($ids));

echo "\nStandards\n";
$c = "courseid=$course->id";
$author->page('hub.php', 'Competency assessment');
$author->page("competencies.php?$c", 'No standards yet');
$fields = array_fill_keys(array_keys(\local_lightyears\competency::TEXTS), 'Stated clearly');
$html = $author->act("competencies.php?$c", 'create', $fields + ['code' => 'ENG-1', 'name' => 'Write an opening', 'basis' => 'internal', 'steps' => "Read\nDraft",
    'criteria' => 'essential | skill | Clear place | The reader knows where we are', 'tasks' => 'Prompt | Write 100 words'], 'ENG-1');
$v = $last('compver');
$author->page("competencies.php?$c&id=$v&edit=1", 'Save draft');
$author->act("competencies.php?$c&id=$v", 'propose');
$boss->page("competencies.php?id=$v", 'Review this standard');
$boss->act("competencies.php?id=$v", 'review', ['approve' => 1, 'comment' => 'Checked']);
$learner->refused("competencies.php?$c");

echo "\nAssessment\n";
$author->page("assess.php?$c", 'Start an assessment');
$author->act("assess.php?$c", 'open', ['userid' => $ids['learner'], 'versionid' => $v, 'mode' => 'summative'], 'Judge a criterion');
$o = $last('occasion');
$crit = $last('compcrit');
$learner->page('mycompetence.php', 'Write an opening');
$file = tempnam(sys_get_temp_dir(), 'ev');
file_put_contents($file, "%PDF-1.4\n1 0 obj<<>>endobj\n%%EOF\n");
$work = ['criterionid' => $crit, 'etype' => 'work', 'title' => 'My opening', 'source' => 'Classwork'];
$learner->act("mycompetence.php?id=$o", 'evidence', $work + ['evidencefile' => new CURLFile($file, 'application/pdf', 'opening.pdf')]);
$e = $last('evidence');
file_put_contents($file, '<?php echo 1;');
$learner->act("mycompetence.php?id=$o", 'evidence', $work + ['evidencefile' => new CURLFile($file, 'application/pdf', 'bad.pdf')], 'Upload a PDF');
$url = '/pluginfile.php/' . context_system::instance()->id . "/local_lightyears/evidence/$e/opening.pdf";
ok(str_starts_with($learner->send($url)[1], '%PDF') && str_starts_with($author->send($url)[1], '%PDF'), 'Learner and assessor can open the file');
ok(!str_starts_with($other->send($url)[1], '%PDF'), 'Another learner cannot open the file');
ok(!str_contains($other->send("/local/lightyears/assess.php?id=$o")[1], 'My opening') && !str_contains($other->send("/local/lightyears/mycompetence.php?id=$o")[1], 'My opening'), 'Another learner cannot open the assessment');
$a = "assess.php?id=$o";
$author->act($a, 'verify', ['evidenceid' => $e, 'accept' => 1, 'comment' => 'Seen in class']);
$author->act($a, 'judge', ['criterionid' => $crit, 'outcome' => 'notmet', 'comment' => 'The place is not named']);
$author->act($a, 'deficiency', ['criterionid' => $crit, 'name' => 'Commas', 'description' => 'Missing after openers']);
$author->act($a, 'pathway', ['title' => 'Commas', 'activities' => 'practice | Ten openers | https://library.lightyears.tech/library', 'due' => date('Y-m-d', time() + WEEKSECS)]);
$author->act($a, 'note', ['kind' => 'feedback', 'body' => 'Good progress', 'visible' => 1]);
$learner->act('mycompetence.php', 'done', ['activityid' => $last('pathact')]);
$author->act($a, 'resolve', ['deficid' => $last('defic')], 'before closing this deficiency');
$author->act($a, 'judge', ['criterionid' => $crit, 'outcome' => 'met', 'comment' => 'Clear now', 'reason' => 'Judged again after practice']);
$author->act($a, 'resolve', ['deficid' => $last('defic')]);
$author->act($a, 'recommend');
$author->act($a, 'moderate', ['agree' => 1, 'comment' => 'Fine'], 'other than the assessor');
$moder->act($a, 'moderate', ['agree' => 1, 'comment' => 'I agree']);
$boss->page($a, 'Certification decision');
$boss->act($a, 'decide', ['state' => 'competent', 'feedback' => 'Well done']);
$learner->page("mycompetence.php?id=$o", 'Well done');
$learner->act("mycompetence.php?id=$o", 'request', ['decisionid' => $last('decision'), 'reason' => 'I want Advanced']);
$author->act($a, 'schedule', ['decisionid' => $last('decision'), 'date' => date('Y-m-d', time() + WEEKSECS)]);
$author->act($a, 'reassess', ['decisionid' => $last('decision'), 'mode' => 'summative'], 'Judge a criterion');
ok((int)$DB->get_field('local_lightyears_occasion', 'previousid', ['id' => $last('occasion')]) === $o && $DB->get_field('local_lightyears_decision', 'state', ['occasionid' => $o]) === 'competent', 'The new attempt is linked and the first decision is unchanged');

echo "\nReports\n";
$boss->page('competencyreport.php', 'Current results by competency');
ok(str_contains($boss->send('/local/lightyears/competencyreport.php?download=csv')[1], 'ENG-1'), 'CSV report downloads');
$boss->page('competencyreport.php?view=audit', 'The trail is intact');
$learner->refused('competencyreport.php');
$boss->page('director.php', 'Competency report');
$author->act('mycompetence.php', 'cpd', ['title' => 'Marking workshop', 'kind' => 'workshop', 'hours' => '2', 'reflection' => 'Shorter feedback', 'date' => date('Y-m-d')]);
$learner->page('student.php', 'My competencies');

echo "\nHandwritten work marker\n";
$mod = create_module((object)['modulename' => 'assign', 'course' => $course->id, 'section' => 1, 'visible' => 1, 'name' => 'Rivers test', 'introeditor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0],
    'alwaysshowdescription' => 1, 'submissiondrafts' => 0, 'requiresubmissionstatement' => 0, 'sendnotifications' => 0, 'sendlatenotifications' => 0, 'sendstudentnotifications' => 0, 'duedate' => 0,
    'cutoffdate' => 0, 'gradingduedate' => 0, 'allowsubmissionsfromdate' => 0, 'grade' => 20, 'teamsubmission' => 0, 'requireallteammemberssubmit' => 0, 'teamsubmissiongroupingid' => 0, 'blindmarking' => 0,
    'markingworkflow' => 0, 'markingallocation' => 0, 'attemptreopenmethod' => 'untilpass', 'maxattempts' => 1, 'preventsubmissionnotingroup' => 0, 'assignsubmission_file_enabled' => 1,
    'assignsubmission_file_maxfiles' => 1, 'assignsubmission_file_maxsizebytes' => 0, 'assignsubmission_file_filetypes' => '', 'assignfeedback_comments_enabled' => 1]);
$cm = get_coursemodule_from_id('assign', $mod->coursemodule, 0, false, MUST_EXIST);
$assign = new assign(context_module::instance($cm->id), $cm, $course);
$sub = $assign->get_user_submission($ids['learner'], true);
$DB->set_field('assign_submission', 'status', 'submitted', ['id' => $sub->id]);
$DB->insert_record('assignsubmission_file', (object)['assignment' => $mod->instance, 'submission' => $sub->id, 'numfiles' => 1]);
get_file_storage()->create_file_from_string(['contextid' => $assign->get_context()->id, 'component' => 'assignsubmission_file', 'filearea' => 'submission_files', 'itemid' => $sub->id,
    'filepath' => '/', 'filename' => 'work.png', 'userid' => $ids['learner']], base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
$k = "marker.php?$c&cmid=$cm->id&student={$ids['learner']}";
$author->page($k, 'The handwritten work marker is off');
$DB->insert_record('local_lightyears_scriptmark', (object)['courseid' => $course->id, 'cmid' => $cm->id, 'studentid' => $ids['learner'], 'filehash' => str_repeat('a', 64), 'filename' => 'work.png',
    'scheme' => '[["1",4,"Names the river"]]', 'transcript' => 'The Save', 'suggestion' => '[{"question":"1","max":4,"mark":3,"evidence":"The Save","why":"Right","next":"Add detail","confidence":"high"}]',
    'status' => 'suggested', 'markerid' => $ids['author'], 'timecreated' => time(), 'timemodified' => time()]);
$author->page($k, 'Suggested marks, not saved yet');
$approve = ['recordid' => $last('scriptmark'), 'mark[0]' => '2', 'comment[0]' => 'Add detail', 'overall' => 'Keep going'];
$author->act($k, 'approve', $approve, 'compared the marks with the original');
$author->act($k, 'approve', $approve + ['checked' => 1], 'saved to the gradebook');
ok((float)$assign->get_user_grade($ids['learner'], false)->grade === 10.0, 'The teacher\'s mark, not the AI\'s, is in the gradebook (2 of 4 = 10 of 20)');
ok(!str_contains($learner->send("/local/lightyears/$k")[1], 'The Save'), 'A learner cannot open the marker');

echo "\nMOODLE SMOKE: $pass passed, $fail failed.\n";
if ($failed) {
    // Shown on the run's summary page.
    echo '::error title=Moodle screens::' . str_replace(['%', "\r", "\n"], ['%25', '', '%0A'], implode("\n", $failed)) . "\n";
}
exit($fail ? 1 : 0);
