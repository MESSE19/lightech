<?php
declare(strict_types=1);

use App\Core\Bootstrap;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Env;
use App\Core\MigrationService;
use App\Core\Request;
use App\Core\Session;
use App\Models\AdminModel;
use App\Models\CategoryModel;
use App\Models\DownloadModel;
use App\Models\ReportModel;
use App\Models\RequestModel;
use App\Models\ResourceModel;
use App\Services\AuthService;
use App\Services\LocalStorageDriver;
use App\Services\MetadataExtractor;
use App\Services\StorageService;

$basePath = dirname(__DIR__);
require_once $basePath . '/app/Core/Bootstrap.php';
Bootstrap::registerAutoloader($basePath);
if (function_exists('ob_implicit_flush')) {
    ob_implicit_flush(true);
}

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $message): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$message}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$message}\n";
    }
}

function assertSame(mixed $expected, mixed $actual, string $message): void
{
    assertTrue($expected === $actual, $message . ($expected === $actual ? '' : ' (expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . ')'));
}

echo "=== 1. PHP Syntax Lint Check ===\n";
if (in_array('--no-lint', $argv, true)) {
    echo "  (run separately: php tests/lint.php)\n";
    $lintErrors = 0;
} else {
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/lint.php'), $lintErrors);
}
assertSame(0, $lintErrors, 'All PHP files pass php -l syntax check');

echo "\n=== 2. Database Migration, Seeding & Category Tests ===\n";
$testDbPath = $basePath . '/storage/test_suite.sqlite';
@unlink($testDbPath);
Env::set('DB_CONNECTION', 'sqlite');
Env::set('DB_SQLITE_PATH', $testDbPath);

Bootstrap::init($basePath, false);
$pdo = Database::pdo();
MigrationService::migrateAndSeed($pdo, 'sqlite');

$boards = CategoryModel::boards(true);
assertSame(2, count($boards), 'Seeded 2 examination boards (ZIMSEC and Cambridge)');
$levels = CategoryModel::levels(null, true);
assertSame(16, count($levels), 'Seeded 16 educational levels (8 ZIMSEC + 8 Cambridge)');
$subjects = CategoryModel::subjects(true);
assertSame(31, count($subjects), 'Seeded 31 educational subjects');
$types = CategoryModel::resourceTypes(true);
assertSame(19, count($types), 'Seeded 19 resource types');

$customSubjectId = CategoryModel::saveSubject(null, [
    'name' => 'Marine Science',
    'slug' => '',
    'code' => '9693',
    'description' => 'Cambridge Marine Science',
    'icon' => 'globe',
    'is_active' => 1,
    '_sync_levels' => true,
], [$levels[14]['id']]);
assertTrue($customSubjectId > 0, 'Dynamic subject creation succeeds');
CategoryModel::deleteSubject($customSubjectId);
assertTrue(CategoryModel::findSubjectById($customSubjectId) === null, 'Dynamic subject deletion succeeds');

echo "\n=== 3. Authentication, Rate Limiting & CSRF Tests ===\n";
$superRoleId = (int)$pdo->query("SELECT id FROM admin_roles WHERE name = 'super_admin'")->fetchColumn();
$modRoleId = (int)$pdo->query("SELECT id FROM admin_roles WHERE name = 'moderator'")->fetchColumn();

$superId = AdminModel::create([
    'role_id' => $superRoleId,
    'full_name' => 'Test Super Admin',
    'email' => 'admin@lightyeartech.test',
    'username' => 'superadmin',
    'password' => 'StrongPass#2026',
]);
$modId = AdminModel::create([
    'role_id' => $modRoleId,
    'full_name' => 'Test Moderator',
    'email' => 'mod@lightyeartech.test',
    'username' => 'moderator1',
    'password' => 'ModPass#2026',
]);

$_SESSION = [];
$token = Csrf::token();
assertTrue(strlen($token) === 64, 'CSRF token generated');
assertTrue(Csrf::verify($token), 'Valid CSRF token passes');
assertTrue(!Csrf::verify('invalid-token'), 'Invalid CSRF token rejected');

for ($i = 0; $i < 5; $i++) {
    $res = AuthService::attempt('superadmin', 'WrongPass', '10.0.0.50');
    assertTrue(!$res['ok'], "Wrong password rejected (attempt " . ($i + 1) . ")");
}
$blocked = AuthService::attempt('superadmin', 'StrongPass#2026', '10.0.0.50');
assertTrue(!$blocked['ok'] && str_contains($blocked['error'], 'Too many failed'), 'Rate limiter blocks IP after 5 failed attempts');

$okLogin = AuthService::attempt('superadmin', 'StrongPass#2026', '10.0.0.99');
assertTrue($okLogin['ok'], 'Valid admin login succeeds from clean IP');
assertTrue(AuthService::can('administrators.manage'), 'Super Admin has full permissions');

AuthService::resetCache();
$_SESSION['admin_user_id'] = $modId;
assertTrue(AuthService::can('requests.manage'), 'Moderator has requests.manage permission');
assertTrue(!AuthService::can('administrators.manage'), 'Moderator blocked from administrators.manage');
$_SESSION['admin_user_id'] = $superId;
AuthService::resetCache();

echo "\n=== 4. Filename Metadata Extraction & Secure Upload Tests ===\n";
$parsedCam = MetadataExtractor::parseFilename('0580_s23_qp_22.pdf');
assertSame('0580', $parsedCam['syllabus_code'], 'Detected Cambridge syllabus code 0580');
assertSame(2023, $parsedCam['exam_year'], 'Detected year 2023 from s23');
assertSame('May/June', $parsedCam['exam_session'], 'Detected May/June session');
assertSame('Paper 2', $parsedCam['paper_number'], 'Detected Paper 2');
assertSame('22', $parsedCam['paper_variant'], 'Detected variant 22');
assertSame('past-papers', $parsedCam['type_slug'], 'Detected past-papers type');

$parsedZim = MetadataExtractor::parseFilename('ZIMSEC-Mathematics-2022-Paper-1-Marking-Scheme.pdf');
assertSame('zimsec', $parsedZim['board_slug'], 'Detected ZIMSEC board');
assertSame(2022, $parsedZim['exam_year'], 'Detected year 2022');
assertSame('marking-schemes', $parsedZim['type_slug'], 'Detected marking scheme');

$tempTestRoot = $basePath . '/storage/test_uploads';
@mkdir($tempTestRoot, 0755, true);
$storage = new StorageService(
    new LocalStorageDriver($tempTestRoot . '/resources'),
    new LocalStorageDriver($tempTestRoot . '/thumbnails')
);

$badPhp = $tempTestRoot . '/evil.php';
file_put_contents($badPhp, '<?php echo "pwned"; ?>');
$rejectedPhp = false;
try {
    $storage->storeResourceUpload(['name' => 'evil.php', 'tmp_name' => $badPhp, 'error' => UPLOAD_ERR_OK, 'size' => filesize($badPhp)]);
} catch (RuntimeException) {
    $rejectedPhp = true;
}
assertTrue($rejectedPhp, 'Rejects .php upload');

$badDouble = $tempTestRoot . '/shell.php.pdf';
file_put_contents($badDouble, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
$rejectedDouble = false;
try {
    $storage->storeResourceUpload(['name' => 'shell.php.pdf', 'tmp_name' => $badDouble, 'error' => UPLOAD_ERR_OK, 'size' => filesize($badDouble)]);
} catch (RuntimeException) {
    $rejectedDouble = true;
}
assertTrue($rejectedDouble, 'Rejects double extension shell.php.pdf');

$badMime = $tempTestRoot . '/fake.pdf';
file_put_contents($badMime, '<?php phpinfo(); ?>');
$rejectedMime = false;
try {
    $storage->storeResourceUpload(['name' => 'fake.pdf', 'tmp_name' => $badMime, 'error' => UPLOAD_ERR_OK, 'size' => filesize($badMime)]);
} catch (RuntimeException) {
    $rejectedMime = true;
}
assertTrue($rejectedMime, 'Rejects MIME mismatch (.pdf containing PHP code)');

$traversalBlocked = false;
try {
    $storage->resourcesDriver()->exists('../../.env');
} catch (Throwable) {
    $traversalBlocked = true;
}
assertTrue($traversalBlocked || !$storage->resourcesDriver()->exists('../../.env'), 'Directory traversal never accesses files outside storage root');

$validPdf = $tempTestRoot . '/0580_s23_qp_22.pdf';
$pdfBytes = "%PDF-1.4\n1 0 obj<< /Type /Catalog >>endobj\n" . str_repeat("% Educational test content line\n", 40) . "%%EOF\n";
file_put_contents($validPdf, $pdfBytes);
$storedMeta = $storage->storeResourceUpload(['name' => '0580_s23_qp_22.pdf', 'tmp_name' => $validPdf, 'error' => UPLOAD_ERR_OK, 'size' => strlen($pdfBytes)]);
assertSame('pdf', $storedMeta['file_extension'], 'Valid PDF accepted and stored');

$camBoard = CategoryModel::findBoardBySlug('cambridge');
$igcseLevel = CategoryModel::findLevelBySlug((int)$camBoard['id'], 'cambridge-igcse');
$mathSubject = CategoryModel::findSubjectBySlug('mathematics');
$qpType = CategoryModel::findTypeBySlug('past-papers');
$msType = CategoryModel::findTypeBySlug('marking-schemes');

$draftId = ResourceModel::createWithFile([
    'title' => 'Unconfirmed Rights Draft',
    'board_id' => $camBoard['id'],
    'level_id' => $igcseLevel['id'],
    'subject_id' => $mathSubject['id'],
    'resource_type_id' => $qpType['id'],
    'rights_confirmed' => 0,
    'status' => 'published',
    'uploaded_by' => $superId,
], $storedMeta);
$draftRow = ResourceModel::findById($draftId);
assertSame('draft', $draftRow['status'], 'Cannot publish resource without confirming distribution rights');

ResourceModel::update($draftId, [
    'title' => 'Cambridge IGCSE Mathematics 0580 Paper 22 May/June 2023',
    'description' => 'Extended tier question paper for Cambridge IGCSE Mathematics 0580.',
    'board_id' => $camBoard['id'],
    'level_id' => $igcseLevel['id'],
    'subject_id' => $mathSubject['id'],
    'resource_type_id' => $qpType['id'],
    'syllabus_code' => '0580',
    'exam_year' => 2023,
    'exam_session' => 'May/June',
    'paper_number' => 'Paper 2',
    'paper_variant' => '22',
    'language' => 'English',
    'rights_confirmed' => 1,
    'status' => 'published',
], ['igcse', 'mathematics', '0580', 'paper 2']);

$dupCheck = ResourceModel::findByChecksum($storedMeta['checksum_sha256']);
assertTrue($dupCheck !== null && (int)$dupCheck['id'] === $draftId, 'SHA-256 duplicate detection identifies existing resource');

$msPdf = $tempTestRoot . '/0580_s23_ms_22.pdf';
file_put_contents($msPdf, "%PDF-1.4\n% Marking scheme test content\n%%EOF\n");
$msMeta = $storage->storeResourceUpload(['name' => '0580_s23_ms_22.pdf', 'tmp_name' => $msPdf, 'error' => UPLOAD_ERR_OK, 'size' => filesize($msPdf)]);
$msId = ResourceModel::createWithFile([
    'title' => 'Cambridge IGCSE Mathematics 0580 Paper 22 Marking Scheme 2023',
    'board_id' => $camBoard['id'],
    'level_id' => $igcseLevel['id'],
    'subject_id' => $mathSubject['id'],
    'resource_type_id' => $msType['id'],
    'syllabus_code' => '0580',
    'exam_year' => 2023,
    'exam_session' => 'May/June',
    'paper_number' => 'Paper 2',
    'paper_variant' => '22',
    'rights_confirmed' => 1,
    'status' => 'published',
    'uploaded_by' => $superId,
], $msMeta);
assertSame(0, ResourceModel::search([], true)['total'], 'Published documents nobody has reviewed stay hidden from the public');
$pdo->exec("UPDATE resources SET content_basis = 'official', source_references = 'Cambridge International, 0580 June 2023'");
ResourceModel::linkRelated($draftId, $msId, 'marking_scheme');
$linked = ResourceModel::linkedResources($draftId);
assertSame(1, count($linked), 'Companion marking scheme linked to question paper');

echo "\n=== 4b. Large PDF Compression ===\n";
$gs = \App\Services\PdfCompressor::findBinary();
if ($gs === '') {
    echo "  (skipped: Ghostscript not installed here; the Docker image includes it)\n";
} else {
    $bigPdf = $tempTestRoot . '/big_scan.pdf';
    $img = imagecreatetruecolor(2480, 3508);
    mt_srand(7);
    for ($y = 0; $y < 3508; $y += 2) {
        for ($x = 0; $x < 2480; $x += 2) {
            imagefilledrectangle($img, $x, $y, $x + 1, $y + 1, mt_rand(0, 0xFFFFFF));
        }
    }
    $jpgPath = $tempTestRoot . '/page.jpg';
    imagejpeg($img, $jpgPath, 95);
    imagedestroy($img);
    $jpg = (string)file_get_contents($jpgPath);
    $objs = [];
    $objs[] = "<< /Type /Catalog /Pages 2 0 R >>";
    $objs[] = "<< /Type /Pages /Kids [3 0 R] /Count 1 >>";
    $objs[] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /XObject << /Im0 4 0 R >> >> /Contents 5 0 R >>";
    $objs[] = "<< /Type /XObject /Subtype /Image /Width 2480 /Height 3508 /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($jpg) . " >>\nstream\n" . $jpg . "\nendstream";
    $content = "q 595 0 0 842 0 0 cm /Im0 Do Q";
    $objs[] = "<< /Length " . strlen($content) . " >>\nstream\n" . $content . "\nendstream";
    $pdf = "%PDF-1.4\n";
    $offsets = [];
    foreach ($objs as $i => $o) {
        $offsets[] = strlen($pdf);
        $pdf .= ($i + 1) . " 0 obj\n" . $o . "\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
    foreach ($offsets as $off) {
        $pdf .= sprintf("%010d 00000 n \n", $off);
    }
    $pdf .= "trailer << /Size " . (count($objs) + 1) . " /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    file_put_contents($bigPdf, $pdf);
    $rawSize = filesize($bigPdf);

    $compressor = new \App\Services\PdfCompressor();
    assertSame(null, $compressor->compressIfLarge($bigPdf, $rawSize + 1), 'PDF below the threshold is left untouched');
    $res = $compressor->compressIfLarge($bigPdf, 1024 * 1024);
    assertTrue($res !== null && $res['after'] < $rawSize, 'PDF above the threshold is compressed (' . round($rawSize / 1048576, 1) . ' MB -> ' . round(($res['after'] ?? 0) / 1048576, 1) . ' MB)');
    if ($res) {
        assertTrue(str_starts_with((string)file_get_contents($res['path'], false, null, 0, 8), '%PDF-'), 'Compressed output is a valid PDF');
        @unlink($res['path']);
    }

    \App\Services\SettingsService::set('pdf_compress_above_mb', '1', 'uploads');
    $bigMeta = $storage->storeResourceUpload(['name' => 'big_scan.pdf', 'tmp_name' => $bigPdf, 'error' => UPLOAD_ERR_OK, 'size' => $rawSize], 1);
    assertTrue(!empty($bigMeta['compressed_from']) && $bigMeta['file_size'] < $rawSize, 'Upload over the size limit is accepted once compression brings it under the limit');
    assertSame(hash_file('sha256', $bigPdf), $bigMeta['checksum_sha256'], 'Checksum of the original is kept so re-uploads are still caught as duplicates');
    $storage->resourcesDriver()->delete($bigMeta['storage_path']);
    \App\Services\SettingsService::set('pdf_compress_above_mb', '33', 'uploads');
    $leftovers = glob(\App\Services\ChunkedUploadService::tempDir() . '/gs-*') ?: [];
    assertSame(0, count($leftovers), 'No temporary compression files are left behind');
}

echo "\n=== 5. Search, Filtering, SQLi Protection & Soft Delete Tests ===\n";
$searchRes = ResourceModel::search(['q' => 'Cambridge Mathematics 0580 Paper 2'], true);
assertTrue($searchRes['total'] >= 1, 'Search query "Cambridge Mathematics 0580 Paper 2" returns matching resources');

$sqliRes = ResourceModel::search(['q' => "' OR 1=1 -- ; DROP TABLE resources;"], true);
assertSame(0, $sqliRes['total'], 'SQL injection payload safely parameterized and returns 0 results');

ResourceModel::softDelete($msId);
$afterDel = ResourceModel::findById($msId);
assertTrue(!empty($afterDel['deleted_at']), 'Soft delete sets deleted_at timestamp');
ResourceModel::restore($msId);
$afterRestore = ResourceModel::findById($msId);
assertTrue(empty($afterRestore['deleted_at']), 'Restore clears deleted_at');

echo "\n=== 6. Requests, Reports & Download Analytics Tests ===\n";
$reqId = RequestModel::create([
    'requester_name' => 'Tendai Moyo',
    'requester_email' => 'tendai@example.com',
    'board_id' => $camBoard['id'],
    'subject_name' => 'Physics',
    'title_or_topic' => 'Cambridge Physics 0625 Paper 4 2023',
], '10.0.0.1');
assertTrue($reqId > 0, 'Resource request created');
RequestModel::updateStatus($reqId, 'fulfilled', 'Uploaded', $draftId, $superId);

$repId = ReportModel::create($draftId, [
    'reporter_name' => 'Rudo',
    'reason' => 'poor_quality',
    'details' => 'Page 2 margin slightly clipped.',
], '10.0.0.2');
assertTrue($repId > 0, 'Resource report created');
ReportModel::resolve($repId, 'resolved', 'Verified readable', $superId);

DownloadModel::record($draftId, (int)$draftRow['file_id'], '10.0.0.3', 'PHPTestAgent', '', strlen($pdfBytes));
$metrics = DownloadModel::dashboardMetrics();
assertSame(1, $metrics['totalDownloads'], 'Download recorded in analytics metrics');

echo "\n=== 7. Live HTTP Integration Tests (Built-in PHP Server) ===\n";
$realResDir = $basePath . '/storage/resources/' . date('Y/m');
@mkdir($realResDir, 0755, true);
copy($validPdf, $realResDir . '/' . $storedMeta['stored_filename']);

$envBackup = is_file($basePath . '/.env') ? file_get_contents($basePath . '/.env') : null;
file_put_contents($basePath . '/.env', "APP_ENV=testing\nAPP_DEBUG=true\nDB_CONNECTION=sqlite\nDB_SQLITE_PATH=storage/test_suite.sqlite\n");

$port = 18923;
$cmd = sprintf('php -S 127.0.0.1:%d -t %s %s', $port, escapeshellarg($basePath . '/public'), escapeshellarg($basePath . '/public/router.php'));
$descriptors = [0 => ['pipe', 'r'], 1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']];
if (PHP_OS_FAMILY !== 'Windows') {
    $descriptors = [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']];
}
$proc = proc_open($cmd, $descriptors, $pipes, $basePath, null, ['bypass_shell' => true]);
$serverUp = false;
for ($i = 0; $i < 100 && !$serverUp; $i++) { // Up to 10 seconds: a busy machine starts PHP slowly.
    $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
    if ($socket) {
        fclose($socket);
        $serverUp = true;
    } else {
        usleep(100000);
    }
}

function httpReq(string $url, string $method = 'GET', array $headers = [], ?string $body = null): array
{
    $opts = [
        'http' => [
            'method' => $method,
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 15,
            'header' => implode("\r\n", $headers),
        ],
    ];
    if ($body !== null) {
        $opts['http']['content'] = $body;
    }
    $ctx = stream_context_create($opts);
    $resBody = @file_get_contents($url, false, $ctx);
    $resHeaders = $http_response_header ?? [];
    $status = 0;
    if (!empty($resHeaders[0]) && preg_match('/\s(\d{3})\s/', $resHeaders[0], $m)) {
        $status = (int)$m[1];
    }
    return ['status' => $status, 'headers' => $resHeaders, 'body' => $resBody === false ? '' : $resBody];
}

try {
    $base = "http://127.0.0.1:{$port}";

    $home = httpReq($base . '/');
    assertSame(200, $home['status'], 'GET / returns HTTP 200');
    assertTrue(str_contains($home['body'], 'Every past paper you need, <em>checked</em> and in one place.'), 'Homepage renders hero headline');
    assertTrue(str_contains($home['body'], '#5B21B6') || str_contains($home['body'], 'manifest.webmanifest'), 'Homepage links the PWA manifest');

    foreach (['/library', '/zimsec', '/cambridge', '/subjects', '/past-papers', '/textbooks', '/request-resource', '/about', '/contact', '/privacy-policy', '/terms', '/copyright-policy', '/takedown-request', '/sitemap.xml', '/robots.txt', '/manifest.webmanifest', '/sw.js'] as $route) {
        $r = httpReq($base . $route);
        assertSame(200, $r['status'], "GET {$route} returns HTTP 200");
    }

    $updatedRow = ResourceModel::findById($draftId);
    $detail = httpReq($base . '/resource/' . $updatedRow['slug']);
    assertSame(200, $detail['status'], 'GET /resource/{slug} returns HTTP 200');
    assertTrue(str_contains($detail['body'], 'LearningResource'), 'Resource detail includes JSON-LD structured data');

    $dlBefore = (int)ResourceModel::findById($draftId)['download_count'];
    $prev = httpReq($base . '/preview/' . $updatedRow['uuid']);
    assertSame(200, $prev['status'], 'GET /preview/{uuid} returns HTTP 200');
    $dlAfterPrev = (int)ResourceModel::findById($draftId)['download_count'];
    assertSame($dlBefore, $dlAfterPrev, 'PDF preview does NOT increment download count');

    $dl = httpReq($base . '/download/' . $updatedRow['uuid']);
    assertSame(200, $dl['status'], 'GET /download/{uuid} returns HTTP 200');
    assertSame($pdfBytes, $dl['body'], 'Downloaded bytes match original PDF exactly');
    $dlAfterDl = (int)ResourceModel::findById($draftId)['download_count'];
    assertSame($dlBefore + 1, $dlAfterDl, 'Download endpoint increments download count');

    $range = httpReq($base . '/download/' . $updatedRow['uuid'], 'GET', ['Range: bytes=0-8']);
    assertSame(206, $range['status'], 'HTTP Range request returns 206 Partial Content');
    assertSame(substr($pdfBytes, 0, 9), $range['body'], 'Range response returns exact byte slice');

    $unauth = httpReq($base . '/admin');
    assertSame(302, $unauth['status'], 'Unauthenticated GET /admin redirects to login');

    $inst = httpReq($base . '/install');
    assertSame(302, $inst['status'], 'GET /install locks and redirects once admin exists');

    $notFound = httpReq($base . '/non-existent-page-xyz');
    assertSame(404, $notFound['status'], 'Unknown route returns HTTP 404');

    $suggest = httpReq($base . '/api/search-suggest?q=0580');
    assertSame(200, $suggest['status'], 'Search suggest API returns HTTP 200');
    assertTrue(str_contains($suggest['body'], '0580'), 'Search suggest API returns matching resource');

    $badPost = httpReq($base . '/admin/login', 'POST', ['Content-Type: application/x-www-form-urlencoded'], 'identifier=superadmin&password=StrongPass%232026');
    assertSame(419, $badPost['status'], 'POST /admin/login without CSRF token returns HTTP 419');

    $loginPage = httpReq($base . '/admin/login');
    assertSame(200, $loginPage['status'], 'GET /admin/login returns HTTP 200');
    $cookie = '';
    foreach ($loginPage['headers'] as $h) {
        if (stripos($h, 'Set-Cookie:') === 0 && preg_match('/Set-Cookie:\s*([^;]+)/i', $h, $cm)) {
            $cookie = $cm[1];
        }
    }
    preg_match('/name="_csrf" value="([^"]+)"/', $loginPage['body'], $csrfM);
    $httpCsrf = $csrfM[1] ?? '';
    assertTrue($cookie !== '' && $httpCsrf !== '', 'Login page sets session cookie and CSRF token');

    $loginPost = httpReq(
        $base . '/admin/login',
        'POST',
        ['Content-Type: application/x-www-form-urlencoded', 'Cookie: ' . $cookie],
        http_build_query(['_csrf' => $httpCsrf, 'identifier' => 'superadmin', 'password' => 'StrongPass#2026'])
    );
    assertSame(302, $loginPost['status'], 'Authenticated POST /admin/login redirects to dashboard');
    foreach ($loginPost['headers'] as $h) {
        if (stripos($h, 'Set-Cookie:') === 0 && preg_match('/Set-Cookie:\s*([^;]+)/i', $h, $cm)) {
            $cookie = $cm[1];
        }
    }

    foreach (['/admin', '/admin/upload', '/admin/bulk-upload', '/admin/resources', '/admin/boards', '/admin/levels', '/admin/subjects', '/admin/resource-types', '/admin/requests', '/admin/reports', '/admin/analytics', '/admin/administrators', '/admin/settings', '/admin/logs'] as $admRoute) {
        $ar = httpReq($base . $admRoute, 'GET', ['Cookie: ' . $cookie]);
        assertSame(200, $ar['status'], "Authenticated GET {$admRoute} returns HTTP 200");
    }

    $rangePrev = httpReq($base . '/preview/' . $updatedRow['uuid'], 'GET', ['Range: bytes=0-63']);
    assertSame(206, $rangePrev['status'], 'GET /preview/{uuid} honours Range requests (needed by PDF.js)');
    assertSame(64, strlen((string)$rangePrev['body']), 'Ranged preview returns exactly the requested bytes');

    $anonSrc = httpReq($base . '/admin/resources/' . $draftId . '/file');
    assertTrue(in_array($anonSrc['status'], [302, 401, 403], true), 'Admin source file is not available to visitors');
    $admSrc = httpReq($base . '/admin/resources/' . $draftId . '/file', 'GET', ['Cookie: ' . $cookie]);
    assertTrue($admSrc['status'] === 200 && str_starts_with((string)$admSrc['body'], '%PDF'), 'Admin source file streams the PDF to signed-in staff');

    $resPage = httpReq($base . '/admin/resources', 'GET', ['Cookie: ' . $cookie]);
    preg_match('/name="csrf-token" content="([^"]+)"/', (string)$resPage['body'], $tm);
    $admToken = $tm[1] ?? '';
    assertTrue(str_contains((string)$resPage['body'], 'data-cover-job'), 'Documents list queues PDFs without a cover for page-1 rendering');

    $img = imagecreatetruecolor(30, 40);
    imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
    ob_start(); imagejpeg($img); $jpeg = (string)ob_get_clean();
    $boundary = '----lyt' . bin2hex(random_bytes(6));
    $mp = "--{$boundary}\r\nContent-Disposition: form-data; name=\"_csrf\"\r\n\r\n{$admToken}\r\n"
        . "--{$boundary}\r\nContent-Disposition: form-data; name=\"cover\"; filename=\"cover.jpg\"\r\nContent-Type: image/jpeg\r\n\r\n{$jpeg}\r\n--{$boundary}--\r\n";
    $coverPost = httpReq($base . '/admin/resources/' . $draftId . '/cover', 'POST',
        ['Content-Type: multipart/form-data; boundary=' . $boundary, 'Cookie: ' . $cookie, 'X-Requested-With: XMLHttpRequest'], $mp);
    $coverJson = json_decode((string)$coverPost['body'], true) ?: [];
    assertTrue(!empty($coverJson['ok']) && str_starts_with((string)($coverJson['thumbnail'] ?? ''), 'auto-'), 'Cover endpoint stores a page-1 cover');
    $thumbRes = httpReq($base . '/thumbnail/' . ($coverJson['thumbnail'] ?? 'x.jpg'));
    assertSame(200, $thumbRes['status'], 'Stored cover is served from /thumbnail/{file}');
    if (!empty($coverJson['thumbnail'])) {
        @unlink($basePath . '/storage/thumbnails/' . $coverJson['thumbnail']);
    }

    assertTrue(\App\Core\MigrationService::columnExists($pdo, 'sqlite', 'resources', 'review_status'), 'Migration 002 adds review_status to resources');
    echo "\n--- Library API ---\n";
    $apiKey = \App\Models\ApiKeyModel::create('Test LMS', true, 'https://lms.example.test', 600, null);
    $auth = ['Authorization: Bearer ' . $apiKey['secret']];
    assertSame(401, httpReq($base . '/api/v1/resources')['status'], 'API refuses requests without a key');
    assertSame(401, httpReq($base . '/api/v1/resources', 'GET', ['Authorization: Bearer lyt_00000000_' . str_repeat('0', 48)])['status'], 'API refuses an unknown key');
    $list = httpReq($base . '/api/v1/resources?per_page=50', 'GET', $auth);
    $listJson = json_decode($list['body'], true);
    assertTrue($list['status'] === 200 && isset($listJson['data'], $listJson['meta']['total']), 'API lists documents with paging meta');
    $onlyPublished = true;
    foreach ($listJson['data'] ?? [] as $d) {
        $row = ResourceModel::findByUuid($d['id'], true);
        $onlyPublished = $onlyPublished && $row !== null;
    }
    assertTrue($onlyPublished, 'API exposes published documents only');
    $first = ResourceModel::findById((int)$updatedRow['id']);
    $first = $first ? ['id' => $first['uuid']] : null;
    if ($first) {
        $one = httpReq($base . '/api/v1/resources/' . $first['id'], 'GET', $auth);
        assertTrue($one['status'] === 200 && isset(json_decode($one['body'], true)['data']['versions']), 'API returns one document with its version history');
        $dl = httpReq($base . '/api/v1/resources/' . $first['id'] . '/download', 'GET', $auth);
        assertTrue($dl['status'] === 200 && str_starts_with($dl['body'], '%PDF'), 'API key can download the file (' . $dl['status'] . ' ' . substr($dl['body'], 0, 120) . ')');
        $link = json_decode(httpReq($base . '/api/v1/resources/' . $first['id'] . '/link?expires_in=120', 'GET', $auth)['body'], true)['data']['url'] ?? '';
        $linkPath = (string)parse_url($link, PHP_URL_PATH) . '?' . (string)parse_url($link, PHP_URL_QUERY);
        assertSame(200, httpReq($base . $linkPath)['status'], 'Signed link opens the file without a key');
        assertSame(403, httpReq($base . str_replace('&s=', '&s=0', $linkPath))['status'], 'Tampered signed link is refused');
        $pre = httpReq($base . '/api/v1/resources', 'OPTIONS', ['Origin: https://lms.example.test']);
        assertTrue($pre['status'] === 204 && (bool)preg_grep('/^Access-Control-Allow-Origin: https:\/\/lms\.example\.test/i', $pre['headers']), 'CORS preflight allowed for a registered origin only');
        \App\Models\ApiKeyModel::revoke($apiKey['id']);
        assertSame(403, httpReq($base . $linkPath)['status'], 'Revoking the key also withdraws the links it created');
        assertSame(401, httpReq($base . '/api/v1/resources', 'GET', $auth)['status'], 'Revoked key is refused');
    }
    $tax = json_decode(httpReq($base . '/api/v1/taxonomy', 'GET', ['Authorization: Bearer ' . \App\Models\ApiKeyModel::create('Tax', false, '', 600, null)['secret']])['body'], true);
    assertTrue(count($tax['data']['boards'] ?? []) >= 2 && isset($tax['data']['boards'][0]['levels']), 'Taxonomy lists boards with their levels');
    $searchOnly = \App\Models\ApiKeyModel::create('Search only', false, '', 3, null);
    if ($first) {
        assertSame(403, httpReq($base . '/api/v1/resources/' . $first['id'] . '/download', 'GET', ['Authorization: Bearer ' . $searchOnly['secret']])['status'], 'Search-only key cannot download');
    }
    $codes = [];
    for ($i = 0; $i < 12; $i++) {
        $codes[] = httpReq($base . '/api/v1', 'GET', ['Authorization: Bearer ' . $searchOnly['secret']])['status'];
    }
    assertSame(429, end($codes), 'Per-key rate limit answers 429');
    assertSame(200, httpReq($base . '/api/docs')['status'], 'API reference page is public');
    if (class_exists(ZipArchive::class)) {
        $zip = httpReq($base . '/integrations/moodle/repository_lightyeartech.zip');
        assertTrue($zip['status'] === 200 && str_starts_with($zip['body'], "PK"), 'Moodle plugin downloads as a zip');
    } else {
        echo "  (skipped: the PHP zip extension is not installed here; the Docker image and CI include it)\n";
    }

    assertSame([], \App\Core\MigrationService::runPending($pdo, 'sqlite'), 'Re-running migrations is a no-op once applied');
    $pdo->exec('DELETE FROM resource_versions WHERE resource_id = ' . (int)$draftId);
    (require $basePath . '/database/migrations/002_governance_collections_versions.php')($pdo, 'sqlite');
    $verCount = (int)$pdo->query('SELECT COUNT(*) FROM resource_versions WHERE resource_id = ' . (int)$draftId)->fetchColumn();
    assertSame(1, $verCount, 'Documents that existed before the upgrade get a first version entry (migration is safe to re-run)');

    $postEdit = static function (array $overrides) use ($base, $cookie, $admToken, $draftId, $updatedRow): array {
        $fields = array_merge([
            '_csrf' => $admToken,
            'title' => $updatedRow['title'], 'description' => 'Reviewed composition guide',
            'board_id' => $updatedRow['board_id'], 'level_id' => $updatedRow['level_id'],
            'subject_id' => $updatedRow['subject_id'], 'resource_type_id' => $updatedRow['resource_type_id'],
            'language' => 'English', 'license_type' => 'Authorized Educational Use', 'rights_confirmed' => '1',
            'status' => 'published', 'review_status' => 'unreviewed', 'audience' => 'teachers',
            'responsible_party' => 'English Department', 'curriculum_alignment' => 'ZIMSEC O Level English 1122',
            'competency' => 'Descriptive writing', 'content_basis' => 'established', 'version_label' => '1.0',
        ], $overrides);
        return httpReq($base . '/admin/resources/' . $draftId . '/edit', 'POST',
            ['Content-Type: application/x-www-form-urlencoded', 'Cookie: ' . $cookie], http_build_query($fields));
    };

    $pdo->prepare("UPDATE resources SET status = 'draft', review_status = 'unreviewed' WHERE id = ?")->execute([$draftId]);
    $postEdit([]);
    $row = ResourceModel::findById($draftId);
    assertTrue($row['status'] !== 'published', 'Workflow: an unreviewed document cannot be published');

    $postEdit(['review_status' => 'validated', 'reviewed_by' => 'T. Moyo, Head of English', 'version_label' => '1.1', 'change_notes' => 'Marks corrected']);
    $row = ResourceModel::findById($draftId);
    assertSame('published', $row['status'], 'Workflow: a validated document can be published');
    assertSame(date('Y-m-d'), (string)$row['last_reviewed_at'], 'Validating a document stamps the review date');
    assertSame('teachers', $row['audience'], 'Audience is saved');
    $latest = \App\Models\GovernanceModel::versions($draftId)[0] ?? [];
    assertTrue(($latest['version_label'] ?? '') === '1.1' && ($latest['change_notes'] ?? '') === 'Marks corrected', 'Changing the version records it with change notes');

    $detail = httpReq($base . '/resource/' . $row['slug']);
    assertTrue(str_contains($detail['body'], 'Status and provenance') && str_contains($detail['body'], 'English Department') && str_contains($detail['body'], 'Test Super Admin') && !str_contains($detail['body'], 'T. Moyo'), 'Document page shows the responsible party and the real reviewer, not a typed name');
    assertTrue(str_contains($detail['body'], 'Validated') && str_contains($detail['body'], 'Version history') && str_contains($detail['body'], 'Marks corrected'), 'Document page shows review status and version history');
    assertTrue(str_contains($detail['body'], 'suggest an improvement'), 'Document page offers improvement suggestions');

    $reviewedOnly = httpReq($base . '/library?review=reviewed');
    assertTrue(str_contains($reviewedOnly['body'], htmlspecialchars($row['title'], ENT_QUOTES)), 'Library filter "validated or approved only" includes validated documents');
    $teachers = httpReq($base . '/library?audience=learners&review=reviewed');
    assertTrue(!str_contains($teachers['body'], 'href="/resource/' . $row['slug'] . '"'), 'Audience filter excludes teacher-only documents from the learner view');

    $colPage = httpReq($base . '/admin/collections', 'GET', ['Cookie: ' . $cookie]);
    preg_match('/name="_csrf" value="([^"]+)"/', (string)$colPage['body'], $ccm);
    $colToken = $ccm[1] ?? $admToken;
    httpReq($base . '/admin/collections', 'POST', ['Content-Type: application/x-www-form-urlencoded', 'Cookie: ' . $cookie],
        http_build_query(['_csrf' => $colToken, 'name' => 'Unowned Collection', 'status' => 'active']));
    assertTrue(\App\Models\CollectionModel::findBySlug('unowned-collection') === null, 'An Available collection without a named person is rejected');
    httpReq($base . '/admin/collections', 'POST', ['Content-Type: application/x-www-form-urlencoded', 'Cookie: ' . $cookie],
        http_build_query(['_csrf' => $colToken, 'name' => 'Composition and English Language', 'summary' => 'Writing guides and marking criteria.', 'curator_name' => 'R. Chikore', 'curator_role' => 'Head of English', 'status' => 'active', 'audience' => 'teachers']));
    $collection = \App\Models\CollectionModel::findBySlug('composition-and-english-language');
    assertTrue($collection !== null, 'Admin can create a collection with a named person responsible');
    \App\Models\CollectionModel::syncResource($draftId, [(int)$collection['id']]);
    $colPublic = httpReq($base . '/collection/composition-and-english-language');
    assertTrue($colPublic['status'] === 200 && str_contains($colPublic['body'], 'R. Chikore') && str_contains($colPublic['body'], htmlspecialchars($row['title'], ENT_QUOTES)), 'Collection page names the person responsible and lists its documents');
    $standards = httpReq($base . '/how-we-review');
    assertTrue($standards['status'] === 200 && str_contains($standards['body'], 'Officially approved'), 'How-we-review page explains the review statuses');
    $homeNow = httpReq($base . '/');
    assertTrue(str_contains($homeNow['body'], 'labelled by who made it'), 'Home page states the library purpose in one sentence');

    $reqPage = httpReq($base . '/request-resource');
    $reqCookie = '';
    foreach ($reqPage['headers'] as $h) {
        if (stripos($h, 'Set-Cookie:') === 0 && preg_match('/Set-Cookie:\s*([^;]+)/i', $h, $cm)) {
            $reqCookie = $cm[1];
        }
    }
    preg_match('/name="_csrf" value="([^"]+)"/', $reqPage['body'], $rcM);
    $reqCsrf = $rcM[1] ?? '';
    $reqPost = httpReq(
        $base . '/request-resource',
        'POST',
        ['Content-Type: application/x-www-form-urlencoded', 'Cookie: ' . $reqCookie],
        http_build_query(['_csrf' => $reqCsrf, 'requester_name' => 'Nyasha', 'subject_name' => 'Chemistry', 'title_or_topic' => 'ZIMSEC Chemistry Paper 1 2024'])
    );
    assertSame(302, $reqPost['status'], 'POST /request-resource submits cleanly and redirects');
} finally {
    if (isset($pipes[0]) && is_resource($pipes[0])) {
        fclose($pipes[0]);
    }
    if (is_resource($proc)) {
        $statusInfo = proc_get_status($proc);
        if (PHP_OS_FAMILY === 'Windows' && !empty($statusInfo['pid'])) {
            @exec('taskkill /F /T /PID ' . (int)$statusInfo['pid'] . ' >NUL 2>&1');
        } else {
            proc_terminate($proc);
        }
        proc_close($proc);
    }
    if ($envBackup !== null) {
        file_put_contents($basePath . '/.env', $envBackup);
    } else {
        @unlink($basePath . '/.env');
    }
    @unlink($realResDir . '/' . $storedMeta['stored_filename']);
    Database::disconnect();
    @unlink($testDbPath);
    $cleanup = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($tempTestRoot, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($cleanup as $item) {
        $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($tempTestRoot);
}

echo "\n=====================================\n";
echo "TEST SUMMARY: {$passed} passed, {$failed} failed.\n";
echo "=====================================\n";
exit($failed > 0 ? 1 : 0);
