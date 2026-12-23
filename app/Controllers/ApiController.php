<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Env;
use App\Core\Request;
use App\Models\ApiKeyModel;
use App\Models\CategoryModel;
use App\Models\CollectionModel;
use App\Models\DownloadModel;
use App\Models\GovernanceModel;
use App\Models\ResourceModel;
use App\Services\CacheService;
use App\Services\StorageService;
use PDO;
use Throwable;

final class ApiController
{
    public const VERSION = '1.0';
    private const LINK_MAX_TTL = 7 * 86400;
    private const PREVIEWABLE = ['pdf', 'png', 'jpg', 'jpeg', 'txt'];

    public function index(Request $request): void
    {
        $key = $this->authenticate($request);
        $this->json([
            'name' => 'LightYearTech Library API',
            'version' => self::VERSION,
            'key' => ['name' => $key['name'], 'can_download' => (bool)$key['allow_download']],
            'endpoints' => [
                'resources' => $this->abs($request, '/api/v1/resources'),
                'changes' => $this->abs($request, '/api/v1/changes'),
                'taxonomy' => $this->abs($request, '/api/v1/taxonomy'),
                'collections' => $this->abs($request, '/api/v1/collections'),
                'documentation' => $this->abs($request, '/api/docs'),
            ],
        ]);
    }

    public function resources(Request $request): void
    {
        $key = $this->authenticate($request);
        $filters = [
            'q' => mb_substr(trim((string)$request->query('q', '')), 0, 200),
            'board' => (string)$request->query('board', ''),
            'level' => (string)$request->query('level', ''),
            'subject' => (string)$request->query('subject', ''),
            'type' => (string)$request->query('type', ''),
            'year' => (string)$request->query('year', ''),
            'session' => (string)$request->query('session', ''),
            'language' => (string)$request->query('language', ''),
            'format' => (string)$request->query('format', ''),
            'audience' => (string)$request->query('audience', ''),
            'review' => (string)$request->query('review', ''),
            'collection' => (string)$request->query('collection', ''),
            'page' => (int)$request->query('page', 1),
            'per_page' => (int)$request->query('per_page', 25),
            'sort' => (string)$request->query('sort', ''),
        ];
        $since = (string)$request->query('updated_since', '');
        if ($since !== '') {
            $ts = strtotime($since);
            if ($ts === false) {
                $this->error(422, 'invalid_parameter', 'updated_since must be a date, e.g. 2026-01-31T00:00:00Z.');
            }
            $filters['updated_since'] = date('Y-m-d H:i:s', $ts);
        }
        if (!in_array($filters['sort'], ['', 'relevance', 'recent', 'updated', 'downloads', 'title', 'year'], true)) {
            $this->error(422, 'invalid_parameter', 'sort must be one of relevance, recent, updated, downloads, title, year.');
        }
        $filters = array_filter($filters, static fn($v) => $v !== '' && $v !== 0);

        $result = ResourceModel::search($filters, true);
        $this->json([
            'data' => array_map(fn(array $r): array => $this->present($request, $key, $r), $result['items']),
            'meta' => [
                'total' => $result['total'],
                'page' => $result['page'],
                'per_page' => $result['per_page'],
                'total_pages' => $result['total_pages'],
            ],
            'links' => $this->pageLinks($request, $result['page'], $result['total_pages']),
        ], 200, 'private, max-age=60');
    }

    public function resource(Request $request, array $params): void
    {
        $key = $this->authenticate($request);
        $resource = $this->findPublished((string)($params['uuid'] ?? ''));
        $data = $this->present($request, $key, $resource);
        $data['keywords'] = ResourceModel::keywordsFor((int)$resource['id']);
        $data['collections'] = array_map(static fn(array $c): array => [
            'slug' => $c['slug'],
            'name' => $c['name'],
        ], CollectionModel::forResource((int)$resource['id']));
        $data['versions'] = array_map(static fn(array $v): array => [
            'version' => $v['version_label'],
            'notes' => $v['change_notes'],
            'recorded_at' => self::iso($v['created_at'] ?? null),
        ], GovernanceModel::versions((int)$resource['id']));
        $data['companions'] = array_map(fn(array $l): array => [
            'id' => $l['uuid'] ?? null,
            'title' => $l['title'],
            'relation' => $l['relation_type'] ?? 'companion',
            'url' => isset($l['uuid']) ? $this->abs($request, '/api/v1/resources/' . $l['uuid']) : null,
        ], ResourceModel::linkedResources((int)$resource['id']));
        $this->json(['data' => $data], 200, 'private, max-age=60');
    }

    public function download(Request $request, array $params): void
    {
        $key = $this->authenticate($request);
        if (!(int)$key['allow_download']) {
            $this->error(403, 'download_not_allowed', 'This API key can list documents but not download them.');
        }
        $resource = $this->findPublished((string)($params['uuid'] ?? ''));
        $inline = $request->query('disposition') === 'inline';
        $this->stream($request, $resource, $inline, 'api:' . $key['name']);
    }

    public function link(Request $request, array $params): void
    {
        $key = $this->authenticate($request);
        if (!(int)$key['allow_download']) {
            $this->error(403, 'download_not_allowed', 'This API key can list documents but not download them.');
        }
        $resource = $this->findPublished((string)($params['uuid'] ?? ''));
        $ttl = (int)$request->query('expires_in', 3600);
        $ttl = max(60, min(self::LINK_MAX_TTL, $ttl));
        $disposition = $request->query('disposition') === 'inline' ? 'i' : 'a';
        $expires = time() + $ttl;
        $sig = self::sign((string)$resource['uuid'], $expires, $disposition, (int)$key['id']);
        $url = $this->abs($request, '/api/v1/files/' . $resource['uuid']) . '?' . http_build_query([
            'e' => $expires, 'd' => $disposition, 'k' => (int)$key['id'], 's' => $sig,
        ]);
        $this->json(['data' => [
            'url' => $url,
            'expires_at' => gmdate('Y-m-d\TH:i:s\Z', $expires),
            'disposition' => $disposition === 'i' ? 'inline' : 'attachment',
        ]]);
    }

    public function signedFile(Request $request, array $params): void
    {
        $uuid = (string)($params['uuid'] ?? '');
        $expires = (int)$request->query('e', 0);
        $disposition = (string)$request->query('d', 'a');
        $keyId = (int)$request->query('k', 0);
        $sig = (string)$request->query('s', '');
        if ($expires < time() || !in_array($disposition, ['a', 'i'], true) || !hash_equals(self::sign($uuid, $expires, $disposition, $keyId), $sig)) {
            $this->error(403, 'link_expired', 'This link has expired or is not valid. Ask the course page for a fresh link.');
        }
        $stmt = Database::pdo()->prepare('SELECT name FROM api_keys WHERE id = ? AND revoked_at IS NULL AND allow_download = 1');
        $stmt->execute([$keyId]);
        $keyName = $stmt->fetchColumn();
        if ($keyName === false) {
            $this->error(403, 'link_revoked', 'The access that created this link has been withdrawn.');
        }
        $resource = $this->findPublished($uuid);
        $this->stream($request, $resource, $disposition === 'i', 'lms-link:' . $keyName);
    }

    public function changes(Request $request): void
    {
        $key = $this->authenticate($request);
        $sinceRaw = (string)$request->query('since', '');
        $ts = $sinceRaw !== '' ? strtotime($sinceRaw) : false;
        if ($ts === false) {
            $this->error(422, 'invalid_parameter', 'since is required, e.g. ?since=2026-01-31T00:00:00Z.');
        }
        $since = date('Y-m-d H:i:s', $ts);
        $now = time();
        $limit = 500;

        $pdo = Database::pdo();
        $stmt = $pdo->prepare("SELECT id FROM resources r WHERE " . ResourceModel::PUBLIC_SQL . " AND updated_at >= ? ORDER BY updated_at ASC, id ASC LIMIT " . ($limit + 1));
        $stmt->execute([$since]);
        $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        $truncated = count($ids) > $limit;
        $ids = array_slice($ids, 0, $limit);

        $updated = [];
        if ($ids) {
            $found = ResourceModel::search(['ids' => $ids, 'per_page' => $limit, 'sort' => 'updated'], true);
            $updated = array_map(fn(array $r): array => $this->present($request, $key, $r), $found['items']);
        }

        $stmt = $pdo->prepare("SELECT uuid, updated_at FROM resources r WHERE published_at IS NOT NULL AND NOT (" . ResourceModel::PUBLIC_SQL . ") AND updated_at >= ? ORDER BY updated_at ASC LIMIT 1000");
        $stmt->execute([$since]);
        $removed = array_map(static fn(array $r): array => ['id' => $r['uuid'], 'removed_at' => self::iso($r['updated_at'])], $stmt->fetchAll(PDO::FETCH_ASSOC));

        $next = $truncated && $updated ? (string)end($updated)['updated_at'] : gmdate('Y-m-d\TH:i:s\Z', $now);
        $this->json([
            'data' => ['updated' => $updated, 'removed' => $removed],
            'meta' => ['since' => gmdate('Y-m-d\TH:i:s\Z', $ts), 'next_since' => $next, 'has_more' => $truncated],
        ]);
    }

    public function taxonomy(Request $request): void
    {
        $this->authenticate($request);
        $levelsByBoard = [];
        foreach (CategoryModel::levels(null, true) as $l) {
            $levelsByBoard[(int)$l['board_id']][] = ['slug' => $l['slug'], 'name' => $l['name'], 'resource_count' => (int)($l['resource_count'] ?? 0)];
        }
        $this->json(['data' => [
            'boards' => array_map(static fn(array $b): array => [
                'slug' => $b['slug'],
                'name' => $b['name'],
                'short_name' => $b['short_name'],
                'resource_count' => (int)($b['resource_count'] ?? 0),
                'levels' => $levelsByBoard[(int)$b['id']] ?? [],
            ], CategoryModel::boards(true)),
            'subjects' => array_map(static fn(array $s): array => [
                'slug' => $s['slug'],
                'name' => $s['name'],
                'resource_count' => (int)($s['resource_count'] ?? 0),
            ], CategoryModel::subjects(true)),
            'types' => array_map(static fn(array $t): array => [
                'slug' => $t['slug'],
                'name' => $t['name'],
                'resource_count' => (int)($t['resource_count'] ?? 0),
            ], CategoryModel::resourceTypes(true)),
            'review_statuses' => GovernanceModel::REVIEW_STATUSES,
            'audiences' => GovernanceModel::AUDIENCES,
        ]], 200, 'private, max-age=300');
    }

    public function collections(Request $request): void
    {
        $this->authenticate($request);
        $this->json(['data' => array_map(fn(array $c): array => $this->presentCollection($request, $c), array_values(array_filter(CollectionModel::all(true), static fn(array $c): bool => ($c['status'] ?? '') === 'active')))], 200, 'private, max-age=120');
    }

    public function collection(Request $request, array $params): void
    {
        $key = $this->authenticate($request);
        $collection = CollectionModel::findBySlug((string)($params['slug'] ?? ''));
        if (!$collection || ($collection['status'] ?? '') !== 'active') {
            $this->error(404, 'not_found', 'No published collection with that slug.');
        }
        $data = $this->presentCollection($request, $collection);
        $items = ResourceModel::search(['collection' => $collection['slug'], 'per_page' => 100, 'sort' => 'title'], true);
        $data['resources'] = array_map(fn(array $r): array => $this->present($request, $key, $r), $items['items']);
        $this->json(['data' => $data], 200, 'private, max-age=60');
    }

    public function preflight(Request $request): void
    {
        $origin = (string)$request->header('Origin', '');
        if ($origin !== '' && $this->originKnown($origin)) {
            header('Access-Control-Allow-Origin: ' . $origin);
            header('Vary: Origin');
            header('Access-Control-Allow-Methods: GET, OPTIONS');
            header('Access-Control-Allow-Headers: Authorization, X-Api-Key, Accept');
            header('Access-Control-Max-Age: 600');
        }
        http_response_code(204);
        exit;
    }

    public function moodlePlugin(Request $request): void
    {
        if (!class_exists(\ZipArchive::class)) {
            $this->error(503, 'zip_unavailable', 'The plugin package cannot be built on this server.');
        }
        $dir = BASE_PATH . '/integrations/moodle/lightyeartech';
        $zipPath = BASE_PATH . '/storage/cache/repository_lightyeartech.zip';
        $latest = 0;
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $f) {
            $latest = max($latest, $f->getMTime());
        }
        if (!is_file($zipPath) || filemtime($zipPath) < $latest) {
            $zip = new \ZipArchive();
            $tmp = $zipPath . '.' . bin2hex(random_bytes(4));
            $zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
            foreach ($files as $f) {
                $zip->addFile($f->getPathname(), 'lightyeartech/' . substr($f->getPathname(), strlen($dir) + 1));
            }
            $zip->close();
            rename($tmp, $zipPath);
        }
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="repository_lightyeartech.zip"');
        header('Content-Length: ' . filesize($zipPath));
        header('Cache-Control: no-cache');
        readfile($zipPath);
        exit;
    }

    public function phpClient(Request $request): void
    {
        $path = BASE_PATH . '/integrations/php/LightYearLibraryClient.php';
        header('Content-Type: text/plain; charset=UTF-8');
        header('Content-Disposition: attachment; filename="LightYearLibraryClient.php"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }

    public function docs(Request $request): void
    {
        $spec = $this->openApi($request);
        if ($request->query('format') === 'json' || str_contains((string)$request->header('Accept', ''), 'application/json')) {
            $this->json($spec, 200, 'public, max-age=300');
        }
        \App\Core\Response::html(\App\Core\View::render('public/api_docs', [
            'pageTitle' => 'Library API — LightYearTech Library',
            'metaDescription' => 'Connect Moodle or your own learning platform to the LightYearTech Library.',
            'canonicalUrl' => url('/api/docs'),
            'spec' => $spec,
            'baseUrl' => $this->abs($request, '/api/v1'),
        ]));
    }

    private function present(Request $request, array $key, array $r): array
    {
        $ext = strtolower((string)($r['file_extension'] ?? ''));
        $uuid = (string)$r['uuid'];
        $canDownload = (bool)$key['allow_download'];
        return [
            'id' => $uuid,
            'slug' => $r['slug'],
            'title' => $r['title'],
            'description' => $r['description'] ?: null,
            'board' => ['slug' => $r['board_slug'] ?? null, 'name' => $r['board_name'] ?? null, 'short_name' => $r['board_short_name'] ?? null],
            'level' => ['slug' => $r['level_slug'] ?? null, 'name' => $r['level_name'] ?? null],
            'subject' => ['slug' => $r['subject_slug'] ?? null, 'name' => $r['subject_name'] ?? null],
            'type' => ['slug' => $r['type_slug'] ?? null, 'name' => $r['type_name'] ?? null],
            'syllabus_code' => $r['syllabus_code'] ?: null,
            'exam_year' => $r['exam_year'] ? (int)$r['exam_year'] : null,
            'exam_session' => $r['exam_session'] ?: null,
            'paper_number' => $r['paper_number'] ?: null,
            'paper_variant' => $r['paper_variant'] ?: null,
            'language' => $r['language'] ?: null,
            'audience' => $r['audience'] ?? 'all',
            'author' => ($r['responsible_party'] ?? '') ?: (($r['author_publisher'] ?? '') ?: null),
            'curriculum_alignment' => ($r['curriculum_alignment'] ?? '') ?: null,
            'competency' => ($r['competency'] ?? '') ?: null,
            'version' => $r['version_label'] ?? '1.0',
            'review' => [
                'status' => $r['review_status'] ?? 'unreviewed',
                'label' => GovernanceModel::REVIEW_STATUSES[$r['review_status'] ?? 'unreviewed'] ?? 'Not yet reviewed',
                'reviewed_by' => ($r['reviewed_by'] ?? '') ?: null,
                'last_reviewed_at' => ($r['last_reviewed_at'] ?? '') ?: null,
            ],
            'origin' => GovernanceModel::origin($r),
            'license' => $r['license_type'] ?: null,
            'file' => $ext === '' ? null : [
                'name' => $r['original_filename'] ?? null,
                'extension' => $ext,
                'mime_type' => $r['mime_type'] ?? null,
                'size' => isset($r['file_size']) ? (int)$r['file_size'] : null,
            ],
            'downloads' => (int)($r['download_count'] ?? 0),
            'published_at' => self::iso($r['published_at'] ?? null),
            'updated_at' => self::iso($r['updated_at'] ?? null),
            'links' => [
                'self' => $this->abs($request, '/api/v1/resources/' . $uuid),
                'page' => $this->abs($request, '/resource/' . $r['slug']),
                'thumbnail' => !empty($r['thumbnail_path']) ? $this->abs($request, '/thumbnail/' . $r['thumbnail_path']) : null,
                'preview' => in_array($ext, self::PREVIEWABLE, true) ? $this->abs($request, '/preview/' . $uuid) : null,
                'download' => $canDownload ? $this->abs($request, '/api/v1/resources/' . $uuid . '/download') : null,
                'signed_link' => $canDownload ? $this->abs($request, '/api/v1/resources/' . $uuid . '/link') : null,
            ],
        ];
    }

    private function presentCollection(Request $request, array $c): array
    {
        return [
            'slug' => $c['slug'],
            'name' => $c['name'],
            'summary' => $c['summary'] ?: null,
            'audience' => $c['audience'] ?? 'all',
            'curator' => ['name' => $c['curator_name'] ?: null, 'role' => $c['curator_role'] ?: null],
            'resource_count' => (int)($c['resource_count'] ?? 0),
            'links' => [
                'self' => $this->abs($request, '/api/v1/collections/' . $c['slug']),
                'page' => $this->abs($request, '/collection/' . $c['slug']),
            ],
        ];
    }

    private function stream(Request $request, array $resource, bool $inline, string $source): never
    {
        $storage = new StorageService();
        $driver = $storage->resourcesDriver();
        $path = (string)($resource['storage_path'] ?? '');
        if ($path === '' || !$driver->exists($path)) {
            $this->error(404, 'file_missing', 'The file for this document is missing. The library team has been told through the logs.');
        }
        $ext = strtolower((string)$resource['file_extension']);
        if ($inline && !in_array($ext, self::PREVIEWABLE, true)) {
            $inline = false;
        }
        $mime = (string)$resource['mime_type'] ?: $storage->canonicalMime($ext);
        $name = preg_replace('/[^A-Za-z0-9._ -]+/', '', (string)($resource['title'] ?? 'document'));
        $name = trim(mb_substr((string)$name, 0, 120)) ?: 'document';
        $this->corsHeaders($request, null);
        ResourceController::streamFile($request, $driver, $path, $mime, $inline ? 'inline' : 'attachment', $name . '.' . $ext, 'private, no-transform',
            static function (int $size) use ($resource, $request, $source): void {
                DownloadModel::record((int)$resource['id'], (int)$resource['file_id'], $request->ip(), $request->userAgent(), mb_substr($source, 0, 250), $size);
                CacheService::flush();
            }
        );
    }

    private function findPublished(string $uuid): array
    {
        if (!preg_match('/^[a-f0-9-]{36}$/i', $uuid)) {
            $this->error(404, 'not_found', 'No published document with that id.');
        }
        $basic = ResourceModel::findByUuid($uuid, true);
        $full = $basic ? ResourceModel::findBySlug((string)$basic['slug'], true) : null;
        if (!$full) {
            $this->error(404, 'not_found', 'No published document with that id.');
        }
        return $full;
    }

    private function authenticate(Request $request): array
    {
        $auth = (string)($request->header('Authorization') ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
        $secret = '';
        if (preg_match('/^Bearer\s+(\S+)$/i', trim($auth), $m)) {
            $secret = $m[1];
        } elseif ($request->header('X-Api-Key')) {
            $secret = trim((string)$request->header('X-Api-Key'));
        }
        if ($secret === '') {
            $this->error(401, 'missing_key', 'Send your API key as "Authorization: Bearer <key>".');
        }
        try {
            $key = ApiKeyModel::findActiveBySecret($secret);
        } catch (Throwable) {
            $this->error(503, 'not_ready', 'The API is not set up yet on this server.');
        }
        if (!$key) {
            $this->error(401, 'invalid_key', 'This API key is not valid or has been revoked.');
        }
        $wait = ApiKeyModel::consume($key, $request->ip());
        if ($wait > 0) {
            header('Retry-After: ' . $wait);
            $this->error(429, 'rate_limited', 'Too many requests for this key. Try again in ' . $wait . ' seconds.');
        }
        $this->corsHeaders($request, $key);
        return $key;
    }

    private function corsHeaders(Request $request, ?array $key): void
    {
        $origin = (string)$request->header('Origin', '');
        if ($origin === '') {
            return;
        }
        if (($key && ApiKeyModel::originAllowed($key, $origin)) || (!$key && $this->originKnown($origin))) {
            header('Access-Control-Allow-Origin: ' . $origin);
            header('Vary: Origin');
        }
    }

    private function originKnown(string $origin): bool
    {
        try {
            foreach (Database::pdo()->query('SELECT allowed_origins FROM api_keys WHERE revoked_at IS NULL')->fetchAll(PDO::FETCH_COLUMN) as $list) {
                if (ApiKeyModel::originAllowed(['allowed_origins' => $list], $origin)) {
                    return true;
                }
            }
        } catch (Throwable) {
        }
        return false;
    }

    private function pageLinks(Request $request, int $page, int $totalPages): array
    {
        $query = $request->query();
        $make = function (int $p) use ($request, $query): string {
            $query['page'] = $p;
            return $this->abs($request, '/api/v1/resources') . '?' . http_build_query($query);
        };
        return [
            'self' => $make($page),
            'next' => $page < $totalPages ? $make($page + 1) : null,
            'prev' => $page > 1 ? $make($page - 1) : null,
        ];
    }

    private function abs(Request $request, string $path): string
    {
        $scheme = $request->isHttps() ? 'https' : 'http';
        $host = (string)($request->header('Host') ?? 'localhost');
        if (!preg_match('/^[A-Za-z0-9.:-]+$/', $host)) {
            $host = (string)parse_url((string)Env::get('APP_URL', 'http://localhost'), PHP_URL_HOST);
        }
        return $scheme . '://' . $host . url($path);
    }

    private static function sign(string $uuid, int $expires, string $disposition, int $keyId): string
    {
        $secret = (string)Env::get('APP_KEY', '');
        return hash_hmac('sha256', "{$uuid}|{$expires}|{$disposition}|{$keyId}", $secret . '|api-links');
    }

    private static function iso(?string $value): ?string
    {
        if (!$value) {
            return null;
        }
        $ts = strtotime($value);
        return $ts === false ? null : gmdate('Y-m-d\TH:i:s\Z', $ts);
    }

    private function json(array $data, int $status = 200, string $cache = 'no-store'): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: ' . $cache);
        header('X-Content-Type-Options: nosniff');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private function error(int $status, string $code, string $message): never
    {
        $this->json(['error' => ['code' => $code, 'message' => $message]], $status);
    }

    private function openApi(Request $request): array
    {
        $resourceParams = [];
        foreach ([
            'q' => 'Free text: title, subject, code, year, paper, keywords.',
            'board' => 'Exam board slug, e.g. zimsec or cambridge.',
            'level' => 'Level slug, e.g. o-level or cambridge-igcse.',
            'subject' => 'Subject slug, e.g. mathematics.',
            'type' => 'Document type slug, e.g. past-papers.',
            'year' => 'Exam year.',
            'session' => 'Exam session, e.g. May/June.',
            'format' => 'File extension, e.g. pdf.',
            'audience' => 'learners or teachers (documents for both are included).',
            'review' => 'reviewed (validated or approved), unreviewed, proposed, validated or approved.',
            'collection' => 'Collection slug.',
            'updated_since' => 'Only documents changed at or after this time (ISO 8601).',
            'sort' => 'relevance, recent, updated, downloads, title or year.',
            'page' => 'Page number, from 1.',
            'per_page' => 'Results per page, 1 to 100. Default 25.',
        ] as $name => $desc) {
            $resourceParams[] = ['name' => $name, 'in' => 'query', 'required' => false, 'description' => $desc, 'schema' => ['type' => in_array($name, ['year', 'page', 'per_page'], true) ? 'integer' : 'string']];
        }
        $uuid = ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'uuid']];
        $ok = static fn(string $d): array => ['200' => ['description' => $d], '401' => ['description' => 'Missing or invalid key'], '429' => ['description' => 'Rate limit reached; see Retry-After']];

        return [
            'openapi' => '3.0.3',
            'info' => [
                'title' => 'LightYearTech Library API',
                'version' => self::VERSION,
                'description' => 'Read-only access to published library documents for learning platforms such as Moodle. Every request needs an API key created by a library administrator under Admin → API keys.',
            ],
            'servers' => [['url' => $this->abs($request, '/api/v1')]],
            'components' => ['securitySchemes' => ['bearer' => ['type' => 'http', 'scheme' => 'bearer']]],
            'security' => [['bearer' => []]],
            'paths' => [
                '/' => ['get' => ['summary' => 'Check the key and list the endpoints', 'responses' => $ok('Service details')]],
                '/resources' => ['get' => ['summary' => 'Search and list published documents', 'parameters' => $resourceParams, 'responses' => $ok('A page of documents with meta and links')]],
                '/resources/{id}' => ['get' => ['summary' => 'One document with keywords, collections, versions and companions', 'parameters' => [$uuid], 'responses' => $ok('The document') + ['404' => ['description' => 'Not published or not found']]]],
                '/resources/{id}/download' => ['get' => ['summary' => 'Stream the file (supports Range). Add ?disposition=inline to open in the browser', 'parameters' => [$uuid], 'responses' => $ok('The file') + ['403' => ['description' => 'Key cannot download']]]],
                '/resources/{id}/link' => ['get' => ['summary' => 'A signed link learners can open without a key', 'parameters' => [$uuid, ['name' => 'expires_in', 'in' => 'query', 'schema' => ['type' => 'integer'], 'description' => 'Seconds, 60 to 604800. Default 3600.'], ['name' => 'disposition', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['attachment', 'inline']]]], 'responses' => $ok('url and expires_at')]],
                '/changes' => ['get' => ['summary' => 'Documents published or changed, and documents withdrawn, since a time. Use it to keep a course catalogue in sync', 'parameters' => [['name' => 'since', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'date-time']]], 'responses' => $ok('updated, removed and next_since')]],
                '/taxonomy' => ['get' => ['summary' => 'Boards with levels, subjects, document types, review statuses and audiences', 'responses' => $ok('Lists for building filters')]],
                '/collections' => ['get' => ['summary' => 'Published collections and their curators', 'responses' => $ok('Collections')]],
                '/collections/{slug}' => ['get' => ['summary' => 'One collection with its documents', 'parameters' => [['name' => 'slug', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']]], 'responses' => $ok('The collection')]],
            ],
        ];
    }
}
