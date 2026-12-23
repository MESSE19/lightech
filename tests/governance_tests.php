<?php
declare(strict_types=1);

// Roles, review, uploads, deletion, public forms, proxy handling and migration failure, over real HTTP.
// Uses its own database and port, so it can run at the same time as run_tests.php.
use App\Core\Bootstrap;
use App\Core\Database;
use App\Core\Env;
use App\Core\MigrationService;
use App\Core\Request;
use App\Models\AdminModel;
use App\Models\ResourceModel;

$root = dirname(__DIR__);
require_once $root . '/app/Core/Bootstrap.php';
Bootstrap::registerAutoloader($root);
$db = $root . '/storage/test_governance.sqlite';
@unlink($db);
Env::set('DB_CONNECTION', 'sqlite');
Env::set('DB_SQLITE_PATH', $db);
Bootstrap::init($root, false);
$pdo = Database::pdo();
MigrationService::migrateAndSeed($pdo, 'sqlite');

$passed = $failed = 0;
function ok(bool $c, string $m): void { global $passed, $failed; $c ? $passed++ : $failed++; echo ($c ? '  [PASS] ' : '  [FAIL] ') . $m . "\n"; }

$port = 18924;
$null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
$env = ['DB_CONNECTION' => 'sqlite', 'DB_SQLITE_PATH' => $db, 'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_VERSION' => 'test-1'] + getenv();
$proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', "$root/public", "$root/public/router.php"], [['pipe', 'r'], ['file', $null, 'w'], ['file', $null, 'w']], $pipes, $root, $env);
for ($i = 0; $i < 100 && !($s = @fsockopen('127.0.0.1', $port, $n, $e, 0.1)); $i++) { usleep(100000); }
if ($s) { fclose($s); }

/** One visitor with their own cookies. */
final class Visitor
{
    private CurlHandle $c;
    public string $head = '';
    private string $token = '';
    public function __construct(private int $port, private array $headers = []) { $this->c = curl_init(); curl_setopt($this->c, CURLOPT_COOKIEFILE, ''); }
    public function get(string $path): array { return $this->send($path, null); }
    public function post(string $path, array $data, string $from = '/admin/login'): array
    {
        if ($this->token !== '') { // The token lasts for the session, so one page load is enough.
            $r = $this->send($path, $data + ['_csrf' => $this->token]);
            if ($r['status'] !== 419) {
                return $r;
            }
        }
        $html = $this->get($from)['body'];
        preg_match('/name="(?:_csrf|csrf-token)" (?:value|content)="([^"]+)"/', $html, $m);
        $this->token = $m[1] ?? '';
        return $this->send($path, $data + ['_csrf' => $this->token]);
    }
    public function send(string $path, ?array $data): array
    {
        $files = $data && array_filter($data, 'is_object');
        curl_setopt_array($this->c, [CURLOPT_URL => "http://127.0.0.1:{$this->port}$path", CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => $this->headers, CURLOPT_HTTPGET => $data === null] + ($data === null ? [] : [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $files ? $data : http_build_query($data)]));
        $r = (string)curl_exec($this->c);
        $size = curl_getinfo($this->c, CURLINFO_HEADER_SIZE);
        $this->head = substr($r, 0, $size);
        return ['status' => curl_getinfo($this->c, CURLINFO_RESPONSE_CODE), 'body' => substr($r, $size), 'head' => $this->head];
    }
}

$tmp = sys_get_temp_dir() . '/lib_gov_' . getmypid();
mkdir($tmp);
$stored = [];
try {
    $people = [];
    $roles = $pdo->query('SELECT name, id FROM admin_roles')->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach (['super_admin', 'content_admin', 'moderator'] as $role) {
        AdminModel::create(['role_id' => $roles[$role], 'full_name' => "Person $role", 'email' => "$role@example.test", 'username' => $role, 'password' => 'Test-pass-2026']);
        $people[$role] = new Visitor($port);
        $r = $people[$role]->post('/admin/login', ['identifier' => $role, 'password' => 'Test-pass-2026']);
        ok($r['status'] === 302 && $people[$role]->get('/admin')['status'] === 200, "$role can sign in");
    }
    [$super, $content, $mod] = array_values($people);
    $anon = new Visitor($port);
    $pick = fn(string $t) => (int)$pdo->query("SELECT id FROM $t ORDER BY id LIMIT 1")->fetchColumn();
    $base = ['board_id' => $pick('examination_boards'), 'level_id' => $pick('educational_levels'), 'subject_id' => $pick('subjects'), 'resource_type_id' => $pick('resource_types'),
        'rights_confirmed' => '1', 'language' => 'English'];
    $n = 0;
    $pdf = function (string $name) use ($tmp, &$n): CURLFile { $p = "$tmp/" . ++$n . '.pdf'; file_put_contents($p, "%PDF-1.4\n% $name $n\n%%EOF\n"); return new CURLFile($p, 'application/pdf', $name); };
    $row = function (string $title) use ($pdo): array { $q = $pdo->prepare('SELECT * FROM resources WHERE title = ?'); $q->execute([$title]); return $q->fetch(PDO::FETCH_ASSOC) ?: []; };
    $files = fn(): int => iterator_count(new RegexIterator(new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/storage/resources", FilesystemIterator::SKIP_DOTS)), '/\.pdf$/'));

    echo "\n== Roles ==\n";
    $mod->post('/admin/upload', $base + ['title' => 'Moderator Guide', 'status' => 'published', 'review_status' => 'proposed', 'resource_file' => $pdf('guide.pdf')], '/admin/upload');
    $guide = $row('Moderator Guide');
    ok(($guide['status'] ?? '') === 'draft', 'A moderator can upload but not publish');
    $id = (int)$guide['id'];
    $before = $files();
    $mod->post('/admin/upload', $base + ['title' => 'Self approved', 'status' => 'published', 'review_status' => 'approved', 'resource_file' => $pdf('self.pdf')], '/admin/upload');
    ok(!$row('Self approved') && $files() === $before, 'A moderator cannot mark an upload as approved');
    foreach (['status', 'delete', 'restore', 'purge'] as $a) {
        ok($mod->post("/admin/resources/$id/$a", ['status' => 'published'], '/admin/resources')['status'] === 403, "A moderator is refused: $a");
    }
    foreach (['/admin/analytics', '/admin/logs', '/admin/administrators', '/admin/settings', '/admin/api-keys', '/admin/boards'] as $p) {
        ok($mod->get($p)['status'] === 403, "A moderator is refused: $p");
    }
    ok($content->post("/admin/resources/$id/purge", [], '/admin/resources')['status'] === 403, 'A content administrator cannot delete forever');
    ok(!str_contains($mod->get('/admin')['body'], 'Staff accounts') && str_contains($super->get('/admin')['body'], 'Staff accounts'), 'The menu shows only what the role may open');
    ok($mod->post('/admin/administrators/save', ['id' => 3, 'role_id' => $roles['super_admin'], 'full_name' => 'x', 'email' => 'moderator@example.test', 'is_active' => 1], '/admin')['status'] === 403
        && (int)$pdo->query("SELECT role_id FROM administrators WHERE username = 'moderator'")->fetchColumn() === (int)$roles['moderator'], 'A moderator cannot make themself an administrator');
    ok($anon->get('/admin/resources')['status'] === 302 && $anon->get("/admin/resources/$id/file")['status'] === 302, 'Visitors are sent to sign in');
    ok($super->send("/admin/resources/$id/delete", [])['status'] === 419, 'A request without the security token is refused');
    $pdo->prepare('INSERT INTO admin_roles (name, display_name, permissions_json) VALUES (?, ?, ?)')->execute(['hr', 'Accounts', '["administrators.manage"]']);
    AdminModel::create(['role_id' => (int)$pdo->lastInsertId(), 'full_name' => 'HR', 'email' => 'hr@example.test', 'username' => 'hr', 'password' => 'Test-pass-2026']);
    $hr = new Visitor($port);
    $hr->post('/admin/login', ['identifier' => 'hr', 'password' => 'Test-pass-2026']);
    $hr->post('/admin/administrators/save', ['id' => 3, 'role_id' => $roles['super_admin'], 'full_name' => 'x', 'email' => 'moderator@example.test', 'is_active' => 1], '/admin/administrators');
    ok((int)$pdo->query('SELECT role_id FROM administrators WHERE id = 3')->fetchColumn() === (int)$roles['moderator'], 'An account manager cannot give more access than they have');

    echo "\n== Review and public view ==\n";
    $edit = function (Visitor $v, array $over = []) use ($pdo, $id): array {
        $r = $pdo->query("SELECT * FROM resources WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
        return $v->post("/admin/resources/$id/edit", $over + array_intersect_key($r, array_flip(['title', 'description', 'board_id', 'level_id', 'subject_id', 'resource_type_id', 'language', 'rights_confirmed',
            'status', 'review_status', 'content_basis', 'source_references', 'version_label'])), "/admin/resources/$id/edit");
    };
    $now = fn(): array => $pdo->query("SELECT * FROM resources WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
    $content->post("/admin/resources/$id/status", ['status' => 'published'], '/admin/resources');
    ok($now()['status'] === 'draft', 'A proposed document cannot be published');
    $edit($mod, ['review_status' => 'validated', 'reviewed_by' => 'Head of English']);
    ok($now()['review_status'] === 'proposed' && !$now()['reviewed_by'], 'A moderator cannot validate or type a reviewer name');
    $edit($mod, ['content_basis' => 'official', 'source_references' => 'ZIMSEC']);
    ok($now()['content_basis'] !== 'official', 'A moderator cannot present a document as official');
    $edit($content, ['content_basis' => 'official', 'source_references' => '']);
    ok($now()['content_basis'] !== 'official', 'An official document needs its source');
    $edit($content, ['review_status' => 'validated', 'content_basis' => 'innovation', 'status' => 'published', 'reviewed_by' => 'Somebody Else']);
    ok($now()['status'] === 'published' && $now()['reviewed_by'] === 'Person content_admin, Content Administrator', 'A reviewer validates and publishes under their own name');
    $page = $anon->get('/resource/' . $now()['slug']);
    ok($page['status'] === 200 && str_contains($page['body'], 'It was not issued or approved by') && str_contains($page['body'], 'Proposed internal school material'), 'School material says it is not from the exam board');
    ok(str_contains($anon->get('/library?q=Moderator')['body'], 'Moderator Guide'), 'A validated document is found in search');

    $versions = fn(): int => (int)$pdo->query("SELECT COUNT(*) FROM resource_versions WHERE resource_id = $id")->fetchColumn();
    $v = $versions();
    $edit($mod, ['replacement_file' => $pdf('new.pdf'), 'change_notes' => 'New file']);
    ok($now()['review_status'] === 'proposed' && $now()['status'] === 'unpublished', 'Replacing the file sends it back to review and out of public view');
    ok($versions() === $v + 1 && (int)$pdo->query("SELECT COUNT(*) FROM resource_files WHERE resource_id = $id")->fetchColumn() === 2, 'The earlier file and version are kept');
    $pdo->exec("UPDATE resources SET status = 'published' WHERE id = $id");
    $r = $now();
    foreach (['/resource/' . $r['slug'], '/download/' . $r['uuid'], '/preview/' . $r['uuid']] as $p) {
        ok($anon->get($p)['status'] === 404, 'Unreviewed document is not public: ' . strtok(ltrim($p, '/'), '/'));
    }
    ok(!str_contains($anon->get('/library?q=Moderator')['body'], 'Moderator Guide') && !str_contains($anon->get('/sitemap.xml')['body'], $r['slug'])
        && !str_contains($anon->get('/api/search-suggest?q=Moderator')['body'], 'Moderator Guide'), 'Unreviewed document is not in search, suggestions or the sitemap');
    $key = \App\Models\ApiKeyModel::create('Moodle', true, '', 600, null)['secret'];
    $api = new Visitor($port, ["Authorization: Bearer $key"]);
    ok($api->get('/api/v1/resources/' . $r['uuid'])['status'] === 404 && str_contains($api->get('/api/v1/changes?since=2020-01-01')['body'], $r['uuid']), 'The API hides it and tells Moodle it was removed');

    echo "\n== Uploads and deletion ==\n";
    $before = $files();
    $pdo->exec("CREATE TRIGGER stop_insert BEFORE INSERT ON resource_versions BEGIN SELECT RAISE(ABORT, 'test failure'); END");
    $super->post('/admin/upload', $base + ['title' => 'Broken save', 'resource_file' => $pdf('broken.pdf')], '/admin/upload');
    ok(!$row('Broken save') && $files() === $before, 'A failed upload leaves no record and no file');
    $title = $now()['title'];
    $edit($super, ['title' => 'Half saved', 'replacement_file' => $pdf('half.pdf')]);
    ok($now()['title'] === $title && $files() === $before, 'A failed edit changes nothing and leaves no file');
    $pdo->exec('DROP TRIGGER stop_insert');
    file_put_contents("$tmp/bad.pdf", '<?php echo 1;');
    foreach (['bad.pdf', 'shell.php', 'shell.php.pdf'] as $name) {
        $super->post('/admin/upload', $base + ['title' => "Bad $name", 'resource_file' => new CURLFile("$tmp/bad.pdf", 'application/pdf', $name)], '/admin/upload');
        ok(!$row("Bad $name") && $files() === $before, "Refused upload: $name");
    }
    $anon->post("/resource/$r[slug]/report", [], '/request-resource');
    $purge = fn() => $super->post("/admin/resources/$id/purge", [], '/admin/resources?trashed=1');
    $purge();
    ok((bool)$now(), 'A document must be in the trash before it can be deleted forever');
    $content->post("/admin/resources/$id/delete", [], '/admin/resources');
    $purge();
    ok(!empty($now()['deleted_at']), 'The retention period is enforced');
    $content->post("/admin/resources/$id/restore", [], '/admin/resources');
    ok(empty($now()['deleted_at']), 'A trashed document can be restored');
    $pdo->exec("UPDATE resources SET deleted_at = '2020-01-01 00:00:00' WHERE id = $id");
    $purge();
    $log = (string)$pdo->query("SELECT metadata_json FROM activity_logs WHERE action = 'resource_purged'")->fetchColumn();
    ok(!$pdo->query("SELECT 1 FROM resources WHERE id = $id")->fetchColumn() && str_contains($log, $r['uuid']) && str_contains($log, 'New file'), 'After the period it is deleted, and the log keeps its version history');

    echo "\n== Injection and mass assignment ==\n";
    ok($anon->get('/library?q=' . urlencode("' OR 1=1 --"))['status'] === 200 && $anon->get('/library?board=' . urlencode("x' UNION SELECT 1"))['status'] === 200, 'SQL in the search box is harmless');
    ok(!str_contains($anon->get('/library?q=' . urlencode('<script>alert(1)</script>'))['body'], '<script>alert(1)'), 'Script in the search box is escaped');
    $super->post('/admin/upload', $base + ['title' => 'Mass', 'download_count' => 999, 'uploaded_by' => 3, 'deleted_at' => '2020-01-01', 'resource_file' => $pdf('mass.pdf')], '/admin/upload');
    $m = $row('Mass');
    ok((int)$m['download_count'] === 0 && (int)$m['uploaded_by'] === 1 && $m['deleted_at'] === null, 'Extra form fields are ignored');

    echo "\n== Public forms, proxy and headers ==\n";
    $codes = [];
    for ($i = 0; $i < 11; $i++) {
        $codes[] = $anon->post('/request-resource', ['requester_name' => 'A', 'subject_name' => 'B', 'title_or_topic' => "C$i"], '/request-resource')['status'];
    }
    ok($codes[9] === 302 && $codes[10] === 429, 'The 11th message in an hour is refused');
    ok($anon->post('/takedown-request', ['reporter_name' => 'A', 'reporter_email' => 'a@example.test', 'details' => 'This is my own work.'], '/takedown-request')['status'] === 429, 'The limit covers all public forms');
    $other = new Visitor($port, ['X-Forwarded-For: 203.0.113.9', 'X-Forwarded-Proto: https']);
    ok($other->post('/request-resource', ['requester_name' => 'A', 'subject_name' => 'B', 'title_or_topic' => 'C'], '/request-resource')['status'] !== 429, 'Visitors behind the proxy are counted separately');
    $other->get('/library');
    ok(str_contains($other->head, 'Strict-Transport-Security'), 'HTTPS visitors get HSTS');
    $fresh = new Visitor($port, ['X-Forwarded-Proto: https']);
    $fresh->get('/');
    ok((bool)preg_match('/^Set-Cookie:.*secure.*HttpOnly/mi', $fresh->head), 'The session cookie is Secure and HttpOnly behind the proxy');
    $ip = fn(string $remote, string $fwd) => (new Request('GET', '/', [], [], [], ['REMOTE_ADDR' => $remote, 'HTTP_X_FORWARDED_FOR' => $fwd, 'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/']))->ip();
    ok($ip('8.8.8.8', '1.2.3.4') === '8.8.8.8' && $ip('172.18.0.2', '6.6.6.6, 203.0.113.9') === '203.0.113.9', 'A visitor cannot fake their address');
    ok(!Request::secure(['REMOTE_ADDR' => '8.8.8.8', 'HTTP_X_FORWARDED_PROTO' => 'https']), 'Only our proxy can say a request is HTTPS');

    echo "\n== Health and migrations ==\n";
    $h = $anon->get('/health');
    ok($h['status'] === 200 && str_contains($h['body'], 'test-1'), 'Health check reports the running version');
    $pdo->exec("DELETE FROM migrations WHERE migration LIKE '004%'");
    ok($anon->get('/health')['status'] === 503, 'Health check fails when a migration is missing');
    $run = function (array $over) use ($root, $env): array {
        $p = proc_open([PHP_BINARY, "$root/database/upgrade.php"], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $io, $root, $over + ['UPGRADE_WAIT_SECONDS' => '0'] + $env);
        $out = stream_get_contents($io[1]) . stream_get_contents($io[2]);
        return [proc_close($p), $out];
    };
    ok($run([])[0] === 0 && $anon->get('/health')['status'] === 200, 'Upgrade applies the missing migration');
    ok($pdo->query('SELECT version FROM deployments ORDER BY id DESC')->fetchColumn() === 'test-1', 'The deployed version is recorded');
    $bad = new PDO("sqlite:$tmp/bad.sqlite");
    $bad->exec('CREATE TABLE administrators (id INTEGER)');
    unset($bad);
    [$code, $out] = $run(['DB_SQLITE_PATH' => "$tmp/bad.sqlite"]);
    ok($code === 1 && str_contains($out, 'Failed'), 'A failed migration stops the start');
    ok($run(['DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '1'])[0] === 1, 'An unreachable database stops the start');
} catch (Throwable $e) {
    ok(false, 'Suite stopped: ' . $e->getMessage() . ' at line ' . $e->getLine());
} finally {
    $stored = $pdo->query('SELECT storage_path FROM resource_files')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($stored as $path) { @unlink("$root/storage/resources/$path"); }
    proc_terminate($proc);
    proc_close($proc);
    $pdo = null;
    Database::disconnect();
    foreach ([...glob("$tmp/*"), $db] as $f) { @unlink($f); }
    @rmdir($tmp);
}
echo "\nTEST SUMMARY: $passed passed, $failed failed.\n";
exit($failed ? 1 : 0);
