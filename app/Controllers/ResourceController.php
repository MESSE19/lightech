<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\DownloadModel;
use App\Models\ReportModel;
use App\Models\ResourceModel;
use App\Services\CacheService;
use App\Services\StorageService;
use Throwable;

final class ResourceController
{
    public function show(Request $request, array $params): void
    {
        $slug = (string)($params['slug'] ?? '');
        $resource = ResourceModel::findBySlug($slug, true);
        if (!$resource) {
            Response::html(View::render('errors/404', ['pageTitle' => 'Resource Not Found']), 404);
        }

        ResourceModel::incrementViews((int)$resource['id']);
        $keywords = ResourceModel::keywordsFor((int)$resource['id']);
        $linked = ResourceModel::linkedResources((int)$resource['id']);
        $similar = ResourceModel::similarResources($resource, 4);

        Response::html(View::render('public/resource_detail', [
            'pageTitle' => $resource['title'] . ' — LightYearTech Library',
            'metaDescription' => mb_substr(strip_tags((string)($resource['description'] ?: ($resource['board_short_name'] . ' ' . $resource['subject_name'] . ' ' . $resource['type_name']))), 0, 160),
            'canonicalUrl' => url('/resource/' . $resource['slug']),
            'resource' => $resource,
            'keywords' => $keywords,
            'linkedResources' => $linked,
            'similarResources' => $similar,
            'versions' => \App\Models\GovernanceModel::versions((int)$resource['id']),
            'resourceCollections' => \App\Models\CollectionModel::forResource((int)$resource['id']),
            'flashSuccess' => Session::flash('success'),
            'flashError' => Session::flash('error'),
            'breadcrumbs' => [
                ['label' => 'Home', 'url' => url('/')],
                ['label' => $resource['board_short_name'], 'url' => url('/board/' . $resource['board_slug'])],
                ['label' => $resource['subject_name'], 'url' => url('/subject/' . $resource['subject_slug'])],
                ['label' => $resource['title'], 'url' => null],
            ],
        ]));
    }

    public function report(Request $request, array $params): void
    {
        $slug = (string)($params['slug'] ?? '');
        $resource = ResourceModel::findBySlug($slug, true);
        if (!$resource) {
            Response::html(View::render('errors/404', ['pageTitle' => 'Resource Not Found']), 404);
        }

        $reason = trim((string)$request->post('reason', ''));
        $details = trim((string)$request->post('details', ''));
        $allowedReasons = ['broken_link', 'wrong_subject', 'corrupt_file', 'copyright_issue', 'poor_quality', 'content_error', 'improvement', 'other'];

        if (!in_array($reason, $allowedReasons, true) || mb_strlen($details) < 5) {
            Session::flash('error', 'Choose what’s wrong and add a short description.');
            Response::redirect(url('/resource/' . $slug));
        }

        ReportModel::create((int)$resource['id'], [
            'reporter_name' => trim((string)$request->post('reporter_name', '')),
            'reporter_email' => trim((string)$request->post('reporter_email', '')),
            'reason' => $reason,
            'details' => $details,
        ], $request->ip());

        Session::flash('success', 'Thanks. Your report has been sent to the library team.');
        Response::redirect(url('/resource/' . $slug));
    }

    /**
     * Inline PDF / image preview endpoint — NEVER increments download count.
     */
    public function preview(Request $request, array $params): void
    {
        $uuid = (string)($params['uuid'] ?? '');
        $resource = ResourceModel::findByUuid($uuid, true);
        if (!$resource || empty($resource['storage_path'])) {
            Response::html(View::render('errors/download_error', [
                'pageTitle' => 'Preview Unavailable',
                'message' => 'This resource is unavailable or unpublished.',
            ]), 404);
        }

        $storage = new StorageService();
        $driver = $storage->resourcesDriver();
        $relativePath = (string)$resource['storage_path'];

        if (!$driver->exists($relativePath)) {
            Response::html(View::render('errors/download_error', [
                'pageTitle' => 'File Missing',
                'message' => 'The requested document file could not be located in storage.',
            ]), 404);
        }

        $ext = strtolower((string)$resource['file_extension']);
        if (!in_array($ext, ['pdf', 'png', 'jpg', 'jpeg', 'txt'], true)) {
            Response::html(View::render('errors/download_error', [
                'pageTitle' => 'Preview Not Supported',
                'message' => 'Inline preview is not supported for .' . $ext . ' files. Please use the Download button.',
            ]), 415);
        }

        $mime = (string)$resource['mime_type'] ?: $storage->canonicalMime($ext);
        $safeName = $this->safeHeaderFilename((string)$resource['original_filename']);

        header('X-Frame-Options: SAMEORIGIN');
        self::streamFile($request, $driver, $relativePath, $mime, 'inline', $safeName, 'private, max-age=300');
    }

    /**
     * Stream a stored file with HTTP Range (206) support. Used by preview, admin source and download.
     * PDF.js relies on Range requests to fetch only the pages it renders, which matters on slow mobile data.
     *
     * @param callable|null $onFullRequest Invoked once when the response starts at byte 0 (used for download counting).
     */
    public static function streamFile(
        Request $request,
        \App\Services\StorageDriverInterface $driver,
        string $relativePath,
        string $mime,
        string $disposition,
        string $filename,
        string $cacheControl,
        ?callable $onFullRequest = null
    ): never {
        $fileSize = $driver->size($relativePath);
        $start = 0;
        $end = max(0, $fileSize - 1);
        $statusCode = 200;

        $rangeHeader = $request->header('Range');
        if (is_string($rangeHeader) && preg_match('/^bytes=(\d*)-(\d*)$/i', trim($rangeHeader), $m)) {
            $reqStart = $m[1] !== '' ? (int)$m[1] : null;
            $reqEnd = $m[2] !== '' ? (int)$m[2] : null;

            if ($reqStart === null && $reqEnd !== null) {
                $start = max(0, $fileSize - $reqEnd);
            } elseif ($reqStart !== null) {
                $start = $reqStart;
                $end = $reqEnd !== null ? min($reqEnd, $fileSize - 1) : $end;
            }

            if ($start > $end || $start >= $fileSize) {
                http_response_code(416);
                header('Content-Range: bytes */' . $fileSize);
                exit;
            }
            $statusCode = 206;
        }

        if ($start === 0 && $onFullRequest !== null) {
            $onFullRequest($fileSize);
        }

        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        @set_time_limit(0);

        http_response_code($statusCode);
        header('Content-Type: ' . $mime);
        header('Content-Disposition: ' . $disposition . '; filename="' . $filename . '"');
        header('Accept-Ranges: bytes');
        header('Content-Length: ' . max(0, $end - $start + 1));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: ' . $cacheControl);
        if ($statusCode === 206) {
            header("Content-Range: bytes {$start}-{$end}/{$fileSize}");
        }

        $driver->stream($relativePath, $start, $end);
        exit;
    }

    /**
     * Controlled file download endpoint with HTTP Range support and streaming.
     */
    public function download(Request $request, array $params): void
    {
        $uuid = (string)($params['uuid'] ?? '');
        $resource = ResourceModel::findByUuid($uuid, true);
        if (!$resource || empty($resource['storage_path'])) {
            Response::html(View::render('errors/download_error', [
                'pageTitle' => 'Resource Unavailable',
                'message' => 'The requested resource does not exist or is not currently published.',
            ]), 404);
        }

        $storage = new StorageService();
        $driver = $storage->resourcesDriver();
        $relativePath = (string)$resource['storage_path'];

        try {
            if (!$driver->exists($relativePath)) {
                Response::html(View::render('errors/download_error', [
                    'pageTitle' => 'File Not Found',
                    'message' => 'We apologize — the file for this resource is currently missing. Please report this resource so an administrator can restore it.',
                ]), 404);
            }
        } catch (Throwable) {
            Response::html(View::render('errors/download_error', [
                'pageTitle' => 'Invalid File Path',
                'message' => 'The requested file could not be accessed securely.',
            ]), 403);
        }

        $ext = strtolower((string)$resource['file_extension']);
        $mime = (string)$resource['mime_type'] ?: $storage->canonicalMime($ext);
        $downloadName = $this->readableDownloadFilename($resource);

        // Only the request that starts at byte 0 is counted, so resumed chunks don't double-count.
        self::streamFile($request, $driver, $relativePath, $mime, 'attachment', $downloadName, 'private, no-transform',
            static function (int $fileSize) use ($resource, $request): void {
                DownloadModel::record(
                    (int)$resource['id'],
                    (int)$resource['file_id'],
                    $request->ip(),
                    $request->userAgent(),
                    $request->referer(),
                    $fileSize
                );
                CacheService::flush();
            }
        );
    }

    public function thumbnail(Request $request, array $params): void
    {
        $filename = basename((string)($params['filename'] ?? ''));
        if ($filename === '' || !preg_match('/^[a-zA-Z0-9._-]+$/', $filename)) {
            http_response_code(404);
            exit;
        }
        $storage = new StorageService();
        $driver = $storage->thumbnailsDriver();
        if (!$driver->exists($filename)) {
            http_response_code(404);
            exit;
        }
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        header('Content-Type: ' . $storage->canonicalMime($ext));
        header('Content-Length: ' . $driver->size($filename));
        header('Cache-Control: public, max-age=604800');
        $driver->stream($filename);
        exit;
    }

    private function safeHeaderFilename(string $name): string
    {
        return preg_replace('/[^a-zA-Z0-9._\-\s()]/', '_', $name) ?: 'document';
    }

    private function readableDownloadFilename(array $resource): string
    {
        $ext = strtolower((string)$resource['file_extension']);
        $base = trim((string)$resource['title']);
        $base = preg_replace('/[^a-zA-Z0-9._\-\s()]/', '', $base) ?: 'lightyeartech-resource';
        $base = preg_replace('/\s+/', '-', $base);
        return $base . '.' . $ext;
    }
}
