<?php
declare(strict_types=1);

use App\Controllers\AdminApiKeyController;
use App\Controllers\AdminAuthController;
use App\Controllers\ApiController;
use App\Controllers\AdminCategoryController;
use App\Controllers\AdminCollectionController;
use App\Controllers\CollectionController;
use App\Controllers\AdminDashboardController;
use App\Controllers\AdminOperationsController;
use App\Controllers\AdminResourceController;
use App\Controllers\HealthController;
use App\Controllers\HomeController;
use App\Controllers\InstallController;
use App\Controllers\LibraryController;
use App\Controllers\PageController;
use App\Controllers\ResourceController;
use App\Core\Router;

return static function (Router $router): void {
    $router->get('/health', [HealthController::class, 'show']);
    $router->get('/install', [InstallController::class, 'show']);
    $router->post('/install', [InstallController::class, 'run'], ['csrf']);

    $router->get('/', [HomeController::class, 'index']);
    $router->get('/library', [LibraryController::class, 'browse']);
    $router->get('/zimsec', [LibraryController::class, 'zimsec']);
    $router->get('/cambridge', [LibraryController::class, 'cambridge']);
    $router->get('/past-papers', [LibraryController::class, 'pastPapers']);
    $router->get('/textbooks', [LibraryController::class, 'textbooks']);
    $router->get('/subjects', [LibraryController::class, 'subjectsDirectory']);
    $router->get('/collections', [CollectionController::class, 'index']);
    $router->get('/collection/{slug}', [CollectionController::class, 'show']);
    $router->get('/how-we-review', [PageController::class, 'standards']);
    $router->get('/board/{slug}', [LibraryController::class, 'boardLanding']);
    $router->get('/board/{boardSlug}/{levelSlug}', [LibraryController::class, 'levelLanding']);
    $router->get('/subject/{slug}', [LibraryController::class, 'subjectLanding']);

    $router->get('/resource/{slug}', [ResourceController::class, 'show']);
    $router->post('/resource/{slug}/report', [ResourceController::class, 'report'], ['csrf']);
    $router->get('/preview/{uuid}', [ResourceController::class, 'preview']);
    $router->get('/download/{uuid}', [ResourceController::class, 'download']);
    $router->get('/thumbnail/{filename}', [ResourceController::class, 'thumbnail']);

    $router->get('/request-resource', [PageController::class, 'requestForm']);
    $router->post('/request-resource', [PageController::class, 'submitRequest'], ['csrf']);
    $router->get('/about', [PageController::class, 'about']);
    $router->get('/contact', [PageController::class, 'contact']);
    $router->get('/privacy-policy', [PageController::class, 'privacy']);
    $router->get('/terms', [PageController::class, 'terms']);
    $router->get('/copyright-policy', [PageController::class, 'copyright']);
    $router->get('/takedown-request', [PageController::class, 'takedownForm']);
    $router->post('/takedown-request', [PageController::class, 'submitTakedown'], ['csrf']);
    $router->get('/offline', [PageController::class, 'offline']);
    $router->get('/robots.txt', [PageController::class, 'robotsTxt']);
    $router->get('/sitemap.xml', [PageController::class, 'sitemapXml']);

    $router->get('/api/docs', [ApiController::class, 'docs']);
    $router->get('/integrations/moodle/repository_lightyeartech.zip', [ApiController::class, 'moodlePlugin']);
    $router->get('/integrations/php/LightYearLibraryClient.php', [ApiController::class, 'phpClient']);
    $router->get('/api/v1', [ApiController::class, 'index']);
    $router->get('/api/v1/resources', [ApiController::class, 'resources']);
    $router->get('/api/v1/resources/{uuid}', [ApiController::class, 'resource']);
    $router->get('/api/v1/resources/{uuid}/download', [ApiController::class, 'download']);
    $router->get('/api/v1/resources/{uuid}/link', [ApiController::class, 'link']);
    $router->get('/api/v1/files/{uuid}', [ApiController::class, 'signedFile']);
    $router->get('/api/v1/changes', [ApiController::class, 'changes']);
    $router->get('/api/v1/taxonomy', [ApiController::class, 'taxonomy']);
    $router->get('/api/v1/collections', [ApiController::class, 'collections']);
    $router->get('/api/v1/collections/{slug}', [ApiController::class, 'collection']);
    foreach (['/api/v1', '/api/v1/resources', '/api/v1/resources/{uuid}', '/api/v1/resources/{uuid}/download', '/api/v1/resources/{uuid}/link', '/api/v1/changes', '/api/v1/taxonomy', '/api/v1/collections', '/api/v1/collections/{slug}'] as $apiPath) {
        $router->add('OPTIONS', $apiPath, [ApiController::class, 'preflight']);
    }
    $router->get('/api/search-suggest', [LibraryController::class, 'searchSuggest']);
    $router->get('/api/levels', [LibraryController::class, 'apiLevels']);

    $router->get('/admin/login', [AdminAuthController::class, 'showLogin']);
    $router->post('/admin/login', [AdminAuthController::class, 'login'], ['csrf']);
    $router->post('/admin/logout', [AdminAuthController::class, 'logout'], ['csrf', 'auth']);

    $router->get('/admin', [AdminDashboardController::class, 'index'], ['auth']);
    $router->get('/admin/analytics', [AdminDashboardController::class, 'analytics'], ['auth', 'perm:analytics.view']);
    $router->get('/admin/logs', [AdminDashboardController::class, 'logs'], ['auth', 'perm:administrators.manage']);

    $router->get('/admin/resources', [AdminResourceController::class, 'index'], ['auth', 'perm:resources.edit|resources.review|resources.publish|resources.delete']);
    $router->get('/admin/upload', [AdminResourceController::class, 'uploadForm'], ['auth', 'perm:resources.upload']);
    $router->get('/admin/bulk-upload', [AdminResourceController::class, 'uploadForm'], ['auth', 'perm:resources.upload']);
    $router->post('/admin/upload', [AdminResourceController::class, 'store'], ['csrf', 'auth', 'perm:resources.upload']);
    $router->post('/admin/upload/chunk', [AdminResourceController::class, 'uploadChunk'], ['csrf', 'auth', 'perm:resources.upload|resources.edit']);
    $router->get('/admin/api/parse-filename', [AdminResourceController::class, 'parseFilenameApi'], ['auth', 'perm:resources.upload']);
    $router->get('/admin/resources/{id}/edit', [AdminResourceController::class, 'editForm'], ['auth', 'perm:resources.edit']);
    $router->post('/admin/resources/{id}/edit', [AdminResourceController::class, 'update'], ['csrf', 'auth', 'perm:resources.edit']);
    $router->post('/admin/resources/{id}/status', [AdminResourceController::class, 'toggleStatus'], ['csrf', 'auth', 'perm:resources.publish']);
    $router->post('/admin/resources/{id}/delete', [AdminResourceController::class, 'delete'], ['csrf', 'auth', 'perm:resources.delete']);
    $router->post('/admin/resources/{id}/restore', [AdminResourceController::class, 'restore'], ['csrf', 'auth', 'perm:resources.restore']);
    $router->post('/admin/resources/{id}/purge', [AdminResourceController::class, 'purge'], ['csrf', 'auth', 'perm:resources.purge']);
    $router->get('/admin/resources/{id}/file', [AdminResourceController::class, 'sourceFile'], ['auth', 'perm:resources.edit|resources.review']);
    $router->post('/admin/resources/{id}/cover', [AdminResourceController::class, 'saveCover'], ['csrf', 'auth', 'perm:resources.edit']);
    $router->post('/admin/resources/{id}/unlink/{relatedId}', [AdminResourceController::class, 'unlinkRelated'], ['csrf', 'auth', 'perm:resources.edit']);

    $router->get('/admin/api-keys', [AdminApiKeyController::class, 'index'], ['auth', 'perm:administrators.manage']);
    $router->post('/admin/api-keys', [AdminApiKeyController::class, 'create'], ['csrf', 'auth', 'perm:administrators.manage']);
    $router->post('/admin/api-keys/{id}/revoke', [AdminApiKeyController::class, 'revoke'], ['csrf', 'auth', 'perm:administrators.manage']);
    $router->get('/admin/collections', [AdminCollectionController::class, 'index'], ['auth', 'perm:categories.manage']);
    $router->post('/admin/collections', [AdminCollectionController::class, 'save'], ['csrf', 'auth', 'perm:categories.manage']);
    $router->post('/admin/collections/{id}/delete', [AdminCollectionController::class, 'delete'], ['csrf', 'auth', 'perm:categories.manage']);
    $router->get('/admin/boards', [AdminCategoryController::class, 'boards'], ['auth', 'perm:categories.manage']);
    $router->post('/admin/boards/save', [AdminCategoryController::class, 'saveBoard'], ['csrf', 'auth', 'perm:categories.manage']);
    $router->post('/admin/boards/{id}/delete', [AdminCategoryController::class, 'deleteBoard'], ['csrf', 'auth', 'perm:categories.manage']);

    $router->get('/admin/levels', [AdminCategoryController::class, 'levels'], ['auth', 'perm:categories.manage']);
    $router->post('/admin/levels/save', [AdminCategoryController::class, 'saveLevel'], ['csrf', 'auth', 'perm:categories.manage']);
    $router->post('/admin/levels/{id}/delete', [AdminCategoryController::class, 'deleteLevel'], ['csrf', 'auth', 'perm:categories.manage']);

    $router->get('/admin/subjects', [AdminCategoryController::class, 'subjects'], ['auth', 'perm:categories.manage']);
    $router->post('/admin/subjects/save', [AdminCategoryController::class, 'saveSubject'], ['csrf', 'auth', 'perm:categories.manage']);
    $router->post('/admin/subjects/{id}/delete', [AdminCategoryController::class, 'deleteSubject'], ['csrf', 'auth', 'perm:categories.manage']);

    $router->get('/admin/resource-types', [AdminCategoryController::class, 'resourceTypes'], ['auth', 'perm:categories.manage']);
    $router->post('/admin/resource-types/save', [AdminCategoryController::class, 'saveResourceType'], ['csrf', 'auth', 'perm:categories.manage']);
    $router->post('/admin/resource-types/{id}/delete', [AdminCategoryController::class, 'deleteResourceType'], ['csrf', 'auth', 'perm:categories.manage']);

    $router->get('/admin/requests', [AdminOperationsController::class, 'requests'], ['auth', 'perm:requests.manage']);
    $router->post('/admin/requests/{id}/update', [AdminOperationsController::class, 'updateRequest'], ['csrf', 'auth', 'perm:requests.manage']);

    $router->get('/admin/reports', [AdminOperationsController::class, 'reports'], ['auth', 'perm:reports.manage']);
    $router->post('/admin/reports/{id}/resolve', [AdminOperationsController::class, 'resolveReport'], ['csrf', 'auth', 'perm:reports.manage']);

    $router->get('/admin/administrators', [AdminOperationsController::class, 'administrators'], ['auth', 'perm:administrators.manage']);
    $router->post('/admin/administrators/save', [AdminOperationsController::class, 'saveAdministrator'], ['csrf', 'auth', 'perm:administrators.manage']);

    $router->get('/admin/settings', [AdminOperationsController::class, 'settings'], ['auth', 'perm:settings.manage']);
    $router->post('/admin/settings', [AdminOperationsController::class, 'saveSettings'], ['csrf', 'auth', 'perm:settings.manage']);
};
