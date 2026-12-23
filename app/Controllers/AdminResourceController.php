<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Middleware\RoleMiddleware;
use App\Models\CategoryModel;
use App\Models\CollectionModel;
use App\Models\GovernanceModel;
use App\Models\ResourceModel;
use App\Services\ActivityLogger;
use App\Services\AuthService;
use App\Services\CacheService;
use App\Services\ChunkedUploadService;
use App\Services\MetadataExtractor;
use App\Services\SettingsService;
use App\Services\StorageService;
use Throwable;

final class AdminResourceController
{
    public function index(Request $request): void
    {
        RoleMiddleware::requirePermission($request, 'resources.edit|resources.review|resources.publish|resources.delete');
        $filters = [
            'q' => trim((string)$request->query('q', '')),
            'board' => (string)$request->query('board', ''),
            'status' => (string)$request->query('status', ''),
            'trashed' => $request->query('trashed') === '1',
            'page' => max(1, (int)$request->query('page', 1)),
            'per_page' => 20,
            'sort' => 'recent',
        ];
        $results = ResourceModel::search($filters, false);

        Response::html(View::render('admin/resources', [
            'pageTitle' => 'Documents — LightYearTech Library',
            'adminUser' => AuthService::user(),
            'results' => $results,
            'filters' => $filters,
            'boards' => CategoryModel::boards(false),
            'flashSuccess' => Session::flash('success'),
            'flashError' => Session::flash('error'),
        ], 'layouts/admin'));
    }

    public function uploadForm(Request $request): void
    {
        RoleMiddleware::requirePermission($request, 'resources.upload');
        $mode = $request->path() === '/admin/bulk-upload' ? 'bulk' : 'single';
        Response::html(View::render('admin/upload', [
            'pageTitle' => ($mode === 'bulk' ? 'Bulk upload' : 'Upload') . ' — LightYearTech Library',
            'adminUser' => AuthService::user(),
            'mode' => $mode,
            'boards' => CategoryModel::boards(true),
            'levels' => CategoryModel::levels(null, true),
            'subjects' => CategoryModel::subjects(true),
            'resourceTypes' => CategoryModel::resourceTypes(true),
            'existingResources' => ResourceModel::search(['per_page' => 60, 'sort' => 'recent'], false)['items'],
            'collections' => CollectionModel::all(false),
            'resource' => [],
            'selectedCollections' => [],
            'maxUploadMb' => (int)SettingsService::get('max_upload_mb', '50'),
            'compressAboveMb' => (int)SettingsService::get('pdf_compress_above_mb', '33'),
            'allowedExtensions' => SettingsService::get('allowed_extensions', 'pdf,doc,docx,ppt,pptx,xls,xlsx,txt,png,jpg,jpeg,mp3,mp4'),
            'flashSuccess' => Session::flash('success'),
            'flashError' => Session::flash('error'),
        ], 'layouts/admin'));
    }

    public function store(Request $request): void
    {
        RoleMiddleware::requirePermission($request, 'resources.upload');
        $isBulk = $request->post('upload_mode') === 'bulk';
        $chunked = (array)$request->post('chunked', []);
        $files = array_merge(
            ChunkedUploadService::collect($chunked['resource_files'] ?? [], (int)AuthService::id()),
            $request->files('resource_files')
        );
        if (!$files) {
            $single = $request->file('resource_file');
            if ($single && ($single['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $files = [$single];
            }
        }

        if (!$files) {
            $this->uploadFail($request, 'Please select at least one educational file to upload.', $isBulk);
        }

        $boardId = (int)$request->post('board_id', 0);
        $levelId = (int)$request->post('level_id', 0);
        $subjectId = (int)$request->post('subject_id', 0);
        $typeId = (int)$request->post('resource_type_id', 0);

        if ($boardId <= 0 || $levelId <= 0 || $subjectId <= 0 || $typeId <= 0) {
            $this->uploadFail($request, 'Board, educational level, subject, and resource type are required.', $isBulk);
        }

        $status = (string)$request->post('status', 'draft');
        if (!in_array($status, ['draft', 'published', 'unpublished'], true)) {
            $status = 'draft';
        }
        $rightsConfirmed = $request->post('rights_confirmed') === '1';
        if ($status === 'published' && !$rightsConfirmed) {
            $this->uploadFail($request, 'You must confirm distribution rights before publishing materials.', $isBulk);
        }
        $governance = GovernanceModel::fromInput(static fn(string $k, mixed $d = null): mixed => $request->post($k, $d));
        try {
            $governance = GovernanceModel::review($governance, null, true);
        } catch (Throwable $e) {
            $this->uploadFail($request, $e->getMessage(), $isBulk);
        }
        $heldBack = false;
        if ($status === 'published' && (!AuthService::can('resources.publish') || !GovernanceModel::canPublish($governance['review_status'], $governance['content_basis']))) {
            $status = 'draft';
            $heldBack = true;
        }
        $collectionIds = (array)$request->post('collections', []);

        $maxMb = (int)SettingsService::get('max_upload_mb', '50');
        $allowedExt = array_filter(array_map('trim', explode(',', strtolower(SettingsService::get('allowed_extensions', 'pdf,doc,docx,ppt,pptx,xls,xlsx,txt,png,jpg,jpeg,mp3,mp4')))));
        $storage = new StorageService();

        $thumbnailFilename = null;
        $thumbFile = $request->file('thumbnail');
        if ($thumbFile && ($thumbFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            try {
                $thumbnailFilename = $storage->storeThumbnailUpload($thumbFile);
            } catch (Throwable $e) {
                $this->uploadFail($request, 'Thumbnail error: ' . $e->getMessage(), $isBulk);
            }
        }

        $types = CategoryModel::resourceTypes(false);
        $typeSlugMap = [];
        foreach ($types as $t) {
            $typeSlugMap[$t['slug']] = (int)$t['id'];
        }

        $createdCount = 0;
        $errors = [];
        $compressionNotes = [];
        $linkedId = (int)$request->post('related_resource_id', 0);
        $relationType = (string)$request->post('relation_type', 'companion');
        $allowDuplicate = $request->post('allow_duplicate') === '1';

        $perFileTitles = $request->post('item_titles', []);
        $perFileYears = $request->post('item_years', []);
        $perFilePapers = $request->post('item_papers', []);
        $perFileSyllabi = $request->post('item_syllabi', []);

        foreach ($files as $idx => $file) {
            $stored = null;
            try {
                $tmpPath = (string)($file['tmp_name'] ?? '');
                if ($tmpPath !== '' && is_file($tmpPath) && !$allowDuplicate) {
                    $sha = hash_file('sha256', $tmpPath);
                    if ($sha && ($dup = ResourceModel::findByChecksum($sha))) {
                        $errors[] = "{$file['name']}: Duplicate file already exists ({$dup['title']}).";
                        continue;
                    }
                }

                $stored = $storage->storeResourceUpload($file, $maxMb, $allowedExt);
                if (!empty($stored['compressed_from'])) {
                    $compressionNotes[] = sprintf('%s was compressed from %.1f MB to %.1f MB.', $stored['original_filename'], $stored['compressed_from'] / 1048576, $stored['file_size'] / 1048576);
                }
                $detected = MetadataExtractor::parseFilename($stored['original_filename']);

                $title = count($files) === 1
                    ? trim((string)$request->post('title', ''))
                    : trim((string)($perFileTitles[$idx] ?? ''));
                if ($title === '') {
                    $title = $detected['title'];
                }

                $resolvedTypeId = $typeId;
                if ($isBulk && !empty($detected['type_slug']) && isset($typeSlugMap[$detected['type_slug']])) {
                    $resolvedTypeId = $typeSlugMap[$detected['type_slug']];
                }

                $keywordsRaw = (string)$request->post('keywords', '');
                $keywords = array_filter(array_map('trim', explode(',', $keywordsRaw)));

                Database::transaction(function () use ($request, $title, $boardId, $levelId, $subjectId, $resolvedTypeId, $perFileSyllabi, $perFileYears, $perFilePapers, $idx, $detected, $rightsConfirmed, $thumbnailFilename, $status, $stored, $keywords, $governance, $collectionIds, $linkedId, $relationType): void {
                $resourceId = ResourceModel::createWithFile([
                    'title' => $title,
                    'description' => trim((string)$request->post('description', '')),
                    'board_id' => $boardId,
                    'level_id' => $levelId,
                    'subject_id' => $subjectId,
                    'resource_type_id' => $resolvedTypeId,
                    'syllabus_code' => trim((string)($perFileSyllabi[$idx] ?? $request->post('syllabus_code', '') ?: ($detected['syllabus_code'] ?? ''))),
                    'exam_year' => ($perFileYears[$idx] ?? $request->post('exam_year', '')) ?: $detected['exam_year'],
                    'exam_session' => trim((string)($request->post('exam_session', '') ?: ($detected['exam_session'] ?? ''))),
                    'paper_number' => trim((string)($perFilePapers[$idx] ?? $request->post('paper_number', '') ?: ($detected['paper_number'] ?? ''))),
                    'paper_variant' => trim((string)($request->post('paper_variant', '') ?: ($detected['paper_variant'] ?? ''))),
                    'language' => trim((string)$request->post('language', 'English')) ?: 'English',
                    'author_publisher' => trim((string)$request->post('author_publisher', '')),
                    'copyright_info' => trim((string)$request->post('copyright_info', '')),
                    'license_type' => trim((string)$request->post('license_type', 'Authorized Educational Use')) ?: 'Authorized Educational Use',
                    'rights_confirmed' => $rightsConfirmed ? 1 : 0,
                    'thumbnail_path' => $thumbnailFilename,
                    'status' => $status,
                    'uploaded_by' => AuthService::id(),
                ], $stored, $keywords);

                GovernanceModel::save($resourceId, $governance);
                GovernanceModel::recordVersion($resourceId, $governance['version_label'], trim((string)$request->post('change_notes', '')) ?: 'First version uploaded.', GovernanceModel::primaryFileId($resourceId), AuthService::id());
                CollectionModel::syncResource($resourceId, $collectionIds);

                if ($linkedId > 0) {
                    ResourceModel::linkRelated($resourceId, $linkedId, $relationType);
                }

                ActivityLogger::log(AuthService::id(), 'resource_uploaded', 'resource', $resourceId, "Uploaded resource: {$title}", ['filename' => $stored['original_filename'], 'sha256' => $stored['checksum_sha256']], $request->ip(), $request->userAgent());
                });
                $createdCount++;
            } catch (Throwable $e) {
                if ($stored !== null) {
                    $storage->resourcesDriver()->delete($stored['storage_path']); // Nothing in the database points to it.
                }
                $errors[] = ($file['name'] ?? 'File') . ': ' . $e->getMessage();
            } finally {
                ChunkedUploadService::release($file);
            }
        }

        if ($createdCount === 0 && $thumbnailFilename !== null) {
            $storage->thumbnailsDriver()->delete($thumbnailFilename);
        }
        CacheService::flush();

        if ($createdCount > 0 && !$errors) {
            $done = $createdCount === 1 ? 'Document uploaded.' : "{$createdCount} documents uploaded.";
            if ($heldBack) {
                $done .= ' Saved as a draft. A reviewer must validate it before it is published.';
            }
            if ($compressionNotes) {
                $done .= ' ' . implode(' ', $compressionNotes);
            }
            Session::flash('success', $done);
            if ($request->isAjax()) {
                Response::json(['ok' => true, 'created' => $createdCount, 'redirect' => url('/admin/resources')]);
            }
            Response::redirect(url('/admin/resources'));
        }

        $msg = ($createdCount > 0 ? "{$createdCount} uploaded. " : '') . implode(' ', $errors);
        if ($request->isAjax()) {
            Response::json(['ok' => $createdCount > 0, 'created' => $createdCount, 'error' => $msg], $createdCount > 0 ? 207 : 422);
        }
        $this->uploadFail($request, $msg ?: 'Upload failed.', $isBulk);
    }

    public function uploadChunk(Request $request): void
    {
        RoleMiddleware::requirePermission($request, 'resources.upload|resources.edit');
        try {
            $result = ChunkedUploadService::receive(
                (string)$request->post('upload_id', ''),
                (int)$request->post('index', -1),
                (int)$request->post('total', 0),
                (int)$request->post('size', 0),
                (string)$request->post('name', ''),
                $request->file('chunk'),
                (int)AuthService::id()
            );
        } catch (Throwable $e) {
            Response::json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
        Response::json(['ok' => true] + $result);
    }

    public function parseFilenameApi(Request $request): void
    {
        RoleMiddleware::requirePermission($request, 'resources.upload');
        $filename = trim((string)$request->query('filename', ''));
        $parsed = MetadataExtractor::parseFilename($filename);
        Response::json(['parsed' => $parsed]);
    }

    public function editForm(Request $request, array $params): void
    {
        RoleMiddleware::requirePermission($request, 'resources.edit');
        $id = (int)($params['id'] ?? 0);
        $resource = ResourceModel::findById($id);
        if (!$resource) {
            Response::html(View::render('errors/404', ['pageTitle' => 'Resource Not Found'], 'layouts/admin'), 404);
        }

        Response::html(View::render('admin/resource_edit', [
            'pageTitle' => 'Edit document — LightYearTech Library',
            'adminUser' => AuthService::user(),
            'resource' => $resource,
            'keywords' => implode(', ', ResourceModel::keywordsFor($id)),
            'linkedResources' => ResourceModel::linkedResources($id),
            'versions' => GovernanceModel::versions($id),
            'collections' => CollectionModel::all(false),
            'selectedCollections' => CollectionModel::idsForResource($id),
            'allResources' => ResourceModel::search(['per_page' => 80, 'sort' => 'title'], false)['items'],
            'boards' => CategoryModel::boards(false),
            'levels' => CategoryModel::levels(null, false),
            'subjects' => CategoryModel::subjects(false),
            'resourceTypes' => CategoryModel::resourceTypes(false),
            'flashSuccess' => Session::flash('success'),
            'flashError' => Session::flash('error'),
        ], 'layouts/admin'));
    }

    public function update(Request $request, array $params): void
    {
        RoleMiddleware::requirePermission($request, 'resources.edit');
        $id = (int)($params['id'] ?? 0);
        $resource = ResourceModel::findById($id);
        if (!$resource) {
            Response::redirect(url('/admin/resources'));
        }

        $status = (string)$request->post('status', 'draft');
        $rightsConfirmed = $request->post('rights_confirmed') === '1';
        if ($status === 'published' && !$rightsConfirmed) {
            Session::flash('error', 'Distribution rights must be confirmed before publishing.');
            $this->backToEdit($request, $id);
        }

        if (!in_array($status, ['draft', 'published', 'unpublished'], true)) {
            $status = (string)$resource['status'];
        }
        $chunked = (array)$request->post('chunked', []);
        $replacing = !empty($chunked['replacement_file']) || (($request->file('replacement_file')['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK);
        $governance = GovernanceModel::fromInput(static fn(string $k, mixed $d = null): mixed => $request->post($k, $d), $resource);
        try {
            $governance = GovernanceModel::review($governance, $resource, $replacing);
        } catch (Throwable $e) {
            $this->releaseChunks($request);
            Session::flash('error', $e->getMessage());
            $this->backToEdit($request, $id);
        }
        if (!AuthService::can('resources.publish')) {
            // An editor cannot change what is public, and a replaced file waits for someone who can publish it.
            $status = $replacing && $resource['status'] === 'published' ? 'unpublished' : (string)$resource['status'];
        }
        if ($status === 'published' && !GovernanceModel::canPublish($governance['review_status'], $governance['content_basis'])) {
            $this->releaseChunks($request);
            Session::flash('error', 'A reviewer must validate this document before it can be published.');
            $this->backToEdit($request, $id);
        }

        $storage = new StorageService();
        $newFileMeta = null;
        $compressionNote = '';
        $replacementFile = ChunkedUploadService::collect($chunked['replacement_file'] ?? [], (int)AuthService::id())[0]
            ?? $request->file('replacement_file');
        if ($replacementFile && ($replacementFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            try {
                $maxMb = (int)SettingsService::get('max_upload_mb', '50');
                $allowedExt = array_filter(array_map('trim', explode(',', strtolower(SettingsService::get('allowed_extensions', 'pdf,doc,docx,ppt,pptx,xls,xlsx,txt,png,jpg,jpeg,mp3,mp4')))));
                $newFileMeta = $storage->storeResourceUpload($replacementFile, $maxMb, $allowedExt);
                if (!empty($newFileMeta['compressed_from'])) {
                    $compressionNote = sprintf('The new file was compressed from %.1f MB to %.1f MB.', $newFileMeta['compressed_from'] / 1048576, $newFileMeta['file_size'] / 1048576);
                }
            } catch (Throwable $e) {
                Session::flash('error', 'Replacement file error: ' . $e->getMessage());
                $this->backToEdit($request, $id);
            } finally {
                ChunkedUploadService::release($replacementFile);
            }
        }

        $thumbnailPath = $resource['thumbnail_path'];
        $staleAutoCover = $newFileMeta !== null && ResourceModel::hasAutoCover($thumbnailPath);
        $thumbFile = $request->file('thumbnail');
        if ($thumbFile && ($thumbFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            try {
                $thumbnailPath = $storage->storeThumbnailUpload($thumbFile);
            } catch (Throwable $e) {
                if ($newFileMeta !== null) {
                    $storage->resourcesDriver()->delete($newFileMeta['storage_path']);
                }
                Session::flash('error', 'Thumbnail error: ' . $e->getMessage());
                $this->backToEdit($request, $id);
            }
        }

        $keywords = array_filter(array_map('trim', explode(',', (string)$request->post('keywords', ''))));

        try {
        Database::transaction(function () use ($id, $request, $resource, $rightsConfirmed, $thumbnailPath, $status, $keywords, $newFileMeta, $governance, $staleAutoCover): void {
        ResourceModel::update($id, [
            'title' => trim((string)$request->post('title', $resource['title'])),
            'description' => trim((string)$request->post('description', '')),
            'board_id' => (int)$request->post('board_id', $resource['board_id']),
            'level_id' => (int)$request->post('level_id', $resource['level_id']),
            'subject_id' => (int)$request->post('subject_id', $resource['subject_id']),
            'resource_type_id' => (int)$request->post('resource_type_id', $resource['resource_type_id']),
            'syllabus_code' => trim((string)$request->post('syllabus_code', '')),
            'exam_year' => $request->post('exam_year'),
            'exam_session' => trim((string)$request->post('exam_session', '')),
            'paper_number' => trim((string)$request->post('paper_number', '')),
            'paper_variant' => trim((string)$request->post('paper_variant', '')),
            'language' => trim((string)$request->post('language', 'English')) ?: 'English',
            'author_publisher' => trim((string)$request->post('author_publisher', '')),
            'copyright_info' => trim((string)$request->post('copyright_info', '')),
            'license_type' => trim((string)$request->post('license_type', 'Authorized Educational Use')),
            'rights_confirmed' => $rightsConfirmed ? 1 : 0,
            'thumbnail_path' => $thumbnailPath,
            'status' => $status,
        ], $keywords, $newFileMeta);

        $previousVersion = (string)($resource['version_label'] ?? '1.0');
        if ($newFileMeta !== null && $governance['version_label'] === $previousVersion) {
            $governance['version_label'] = GovernanceModel::nextVersion($previousVersion);
        }
        GovernanceModel::save($id, $governance);
        if ($newFileMeta !== null || $governance['version_label'] !== $previousVersion) {
            $notes = trim((string)$request->post('change_notes', ''));
            GovernanceModel::recordVersion($id, $governance['version_label'], $notes !== '' ? $notes : ($newFileMeta !== null ? 'File replaced.' : null), $newFileMeta !== null ? GovernanceModel::primaryFileId($id) : null, AuthService::id());
        }
        CollectionModel::syncResource($id, (array)$request->post('collections', []));

        if ($staleAutoCover && $thumbnailPath === $resource['thumbnail_path']) {
            ResourceModel::setThumbnail($id, null);
        }

        $linkedId = (int)$request->post('related_resource_id', 0);
        if ($linkedId > 0) {
            ResourceModel::linkRelated($id, $linkedId, (string)$request->post('relation_type', 'companion'));
        }

        ActivityLogger::log(AuthService::id(), 'resource_updated', 'resource', $id, 'Updated document: ' . trim((string)$request->post('title', '')), [
            'review' => [$resource['review_status'], $governance['review_status']], 'status' => [$resource['status'], $status],
            'basis' => [$resource['content_basis'], $governance['content_basis']], 'file_replaced' => $newFileMeta['checksum_sha256'] ?? false,
        ], $request->ip(), $request->userAgent());
        });
        } catch (Throwable $e) {
            error_log('Document update failed: ' . $e->getMessage());
            if ($newFileMeta !== null) {
                $storage->resourcesDriver()->delete($newFileMeta['storage_path']);
            }
            if ($thumbnailPath && $thumbnailPath !== $resource['thumbnail_path']) {
                $storage->thumbnailsDriver()->delete((string)$thumbnailPath);
            }
            Session::flash('error', 'The document could not be saved. Nothing was changed.');
            $this->backToEdit($request, $id);
        }
        $oldCover = (string)$resource['thumbnail_path'];
        if ($oldCover !== '' && !ResourceModel::thumbnailInUse($oldCover)) {
            $storage->thumbnailsDriver()->delete($oldCover);
        }
        CacheService::flush();
        Session::flash('success', trim('Document saved. ' . $compressionNote));
        $this->backToEdit($request, $id);
    }

    public function toggleStatus(Request $request, array $params): void
    {
        RoleMiddleware::requirePermission($request, 'resources.publish');
        $id = (int)($params['id'] ?? 0);
        $resource = ResourceModel::findById($id);
        if (!$resource) {
            Response::redirect(url('/admin/resources'));
        }
        $target = (string)$request->post('status', $resource['status'] === 'published' ? 'unpublished' : 'published');
        if (!in_array($target, ['draft', 'published', 'unpublished'], true) || !empty($resource['deleted_at'])) {
            Session::flash('error', 'That status cannot be set.');
            Response::redirect(url('/admin/resources'));
        }
        if ($target === 'published' && empty($resource['rights_confirmed'])) {
            Session::flash('error', 'Confirm the distribution rights on the document before publishing it.');
            Response::redirect(url('/admin/resources'));
        }
        if ($target === 'published' && !GovernanceModel::canPublish($resource['review_status'] ?? 'unreviewed', $resource['content_basis'] ?? null)) {
            Session::flash('error', '"' . $resource['title'] . '" must be validated by a reviewer before it can be published.');
            Response::redirect(url('/admin/resources'));
        }
        ResourceModel::setStatus($id, $target);
        CacheService::flush();
        ActivityLogger::log(AuthService::id(), 'resource_status_changed', 'resource', $id, "Changed status of {$resource['title']} to {$target}", [], $request->ip(), $request->userAgent());
        Session::flash('success', "Resource status updated to {$target}.");
        Response::redirect(url('/admin/resources'));
    }

    public function delete(Request $request, array $params): void
    {
        RoleMiddleware::requirePermission($request, 'resources.delete');
        $id = (int)($params['id'] ?? 0);
        $resource = ResourceModel::findById($id);
        if ($resource) {
            ResourceModel::softDelete($id);
            CacheService::flush();
            ActivityLogger::log(AuthService::id(), 'resource_deleted', 'resource', $id, "Moved resource to trash: {$resource['title']}", [], $request->ip(), $request->userAgent());
            Session::flash('success', 'Resource moved to trash.');
        }
        Response::redirect(url('/admin/resources'));
    }

    public function restore(Request $request, array $params): void
    {
        RoleMiddleware::requirePermission($request, 'resources.restore');
        $id = (int)($params['id'] ?? 0);
        $resource = ResourceModel::findById($id);
        if ($resource) {
            ResourceModel::restore($id);
            CacheService::flush();
            ActivityLogger::log(AuthService::id(), 'resource_restored', 'resource', $id, "Restored resource from trash: {$resource['title']}", [], $request->ip(), $request->userAgent());
            Session::flash('success', 'Resource restored.');
        }
        Response::redirect(url('/admin/resources?trashed=1'));
    }

    public function unlinkRelated(Request $request, array $params): void
    {
        RoleMiddleware::requirePermission($request, 'resources.edit');
        $id = (int)($params['id'] ?? 0);
        $relatedId = (int)($params['relatedId'] ?? 0);
        ResourceModel::unlinkRelated($id, $relatedId);
        CacheService::flush();
        Session::flash('success', 'Companion link removed.');
        Response::redirect(url('/admin/resources/' . $id . '/edit'));
    }

    public function purge(Request $request, array $params): void
    {
        RoleMiddleware::requirePermission($request, 'resources.purge');
        $id = (int)($params['id'] ?? 0);
        $resource = ResourceModel::findById($id);
        if ($resource) {
            $versions = array_map(static fn(array $v): array => [$v['version_label'], $v['change_notes'], $v['created_at']], GovernanceModel::versions($id));
            try {
                $paths = Database::transaction(function () use ($id, $resource, $versions, $request): array {
                    $paths = ResourceModel::purge($id);
                    ActivityLogger::log(AuthService::id(), 'resource_purged', 'resource', $id, "Permanently deleted resource: {$resource['title']}",
                        ['uuid' => $resource['uuid'], 'sha256' => $resource['checksum_sha256'], 'versions' => $versions], $request->ip(), $request->userAgent());
                    return $paths;
                });
            } catch (Throwable $e) {
                Session::flash('error', $e->getMessage());
                Response::redirect(url('/admin/resources?trashed=1'));
            }
            $storage = new StorageService();
            foreach ($paths['files'] as $rel) {
                $storage->resourcesDriver()->delete($rel);
            }
            if (!empty($paths['thumbnail']) && !ResourceModel::thumbnailInUse($paths['thumbnail'])) {
                $storage->thumbnailsDriver()->delete($paths['thumbnail']);
            }
            CacheService::flush();
            Session::flash('success', 'Resource permanently deleted.');
        }
        Response::redirect(url('/admin/resources?trashed=1'));
    }

    public function sourceFile(Request $request, array $params): void
    {
        RoleMiddleware::requirePermission($request, 'resources.edit|resources.review');
        $resource = ResourceModel::findById((int)($params['id'] ?? 0));
        if (!$resource || empty($resource['storage_path'])) {
            Response::text('Not found', 404);
        }
        $storage = new StorageService();
        $driver = $storage->resourcesDriver();
        $path = (string)$resource['storage_path'];
        if (!$driver->exists($path)) {
            Response::text('File missing from storage', 404);
        }
        $ext = strtolower((string)$resource['file_extension']);
        $mime = (string)$resource['mime_type'] ?: $storage->canonicalMime($ext);
        ResourceController::streamFile($request, $driver, $path, $mime, 'inline', 'source.' . preg_replace('/[^a-z0-9]/', '', $ext), 'private, no-store');
    }

    public function saveCover(Request $request, array $params): void
    {
        RoleMiddleware::requirePermission($request, 'resources.edit');
        $id = (int)($params['id'] ?? 0);
        $resource = ResourceModel::findById($id);
        if (!$resource) {
            Response::json(['ok' => false, 'error' => 'Resource not found.'], 404);
        }

        $current = $resource['thumbnail_path'] ?? null;
        $replace = $request->post('replace') === '1';
        if (!empty($current) && !ResourceModel::hasAutoCover($current) && !$replace) {
            Response::json(['ok' => true, 'skipped' => true, 'thumbnail' => $current]);
        }

        $file = $request->file('cover');
        if (!$file) {
            Response::json(['ok' => false, 'error' => 'No cover image received.'], 422);
        }

        $storage = new StorageService();
        try {
            $filename = $storage->storeThumbnailUpload($file, 2, ResourceModel::AUTO_COVER_PREFIX);
        } catch (Throwable $e) {
            Response::json(['ok' => false, 'error' => $e->getMessage()], 422);
        }

        ResourceModel::setThumbnail($id, $filename);
        if (!empty($current) && !ResourceModel::thumbnailInUse((string)$current)) {
            $storage->thumbnailsDriver()->delete((string)$current);
        }
        CacheService::flush();

        Response::json(['ok' => true, 'thumbnail' => $filename, 'url' => url('/thumbnail/' . $filename)]);
    }

    private function backToEdit(Request $request, int $id): never
    {
        $target = url('/admin/resources/' . $id . '/edit');
        if ($request->isAjax()) {
            Response::json(['ok' => true, 'redirect' => $target]);
        }
        Response::redirect($target);
    }

    private function releaseChunks(Request $request): void
    {
        foreach ((array)$request->post('chunked', []) as $tokens) {
            foreach (ChunkedUploadService::collect($tokens, (int)AuthService::id()) as $file) {
                ChunkedUploadService::release($file);
            }
        }
    }

    private function uploadFail(Request $request, string $message, bool $isBulk): never
    {
        $this->releaseChunks($request);
        if ($request->isAjax()) {
            Response::json(['ok' => false, 'error' => $message], 422);
        }
        Session::flash('error', $message);
        Response::redirect(url($isBulk ? '/admin/bulk-upload' : '/admin/upload'));
    }
}
