<?php
declare(strict_types=1);

use App\Controllers\AdminAuthController;
use App\Controllers\AdminCategoryController;
use App\Controllers\AdminCollectionController;
use App\Controllers\CollectionController;
use App\Controllers\AdminDashboardController;
use App\Controllers\AdminOperationsController;
use App\Controllers\AdminResourceController;
use App\Controllers\HomeController;
use App\Controllers\InstallController;
use App\Controllers\LibraryController;
use App\Controllers\PageController;
use App\Controllers\ResourceController;
use App\Core\Router;

return static function (Router $router): void {
    // Installer (auto-locks once first Super Admin exists)
    $router->get('/install', [InstallController::class, 'show']);
    $router->post('/install', [InstallController::class, 'run'], ['csrf']);

    // Public Website & PWA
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

    // Resource Details, Preview, Download, Thumbnail, Report
    $router->get('/resource/{slug}', [ResourceController::class, 'show']);
    $router->post('/resource/{slug}/report', [ResourceController::class, 'report'], ['csrf']);
    $router->get('/preview/{uuid}', [ResourceController::class, 'preview']);
    $router->get('/download/{uuid}', [ResourceController::class, 'download']);
    $router->get('/thumbnail/{filename}', [ResourceController::class, 'thumbnail']);

    // Public Requests, Legal, Info, Offline, SEO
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

    // Public APIs (read-only)
    $router->get('/api/search-suggest', [LibraryController::class, 'searchSuggest']);
    $router->get('/api/levels', [LibraryController::class, 'apiLevels']);

    // Admin Authentication
    $router->get('/admin/login', [AdminAuthController::class, 'showLogin']);
    $router->post('/admin/login', [AdminAuthController::class, 'login'], ['csrf']);
    $router->post('/admin/logout', [AdminAuthController::class, 'logout'], ['csrf', 'auth']);

    // Admin Dashboard & Analytics
    $router->get('/admin', [AdminDashboardController::class, 'index'], ['auth']);
    $router->get('/admin/analytics', [AdminDashboardController::class, 'analytics'], ['auth']);
    $router->get('/admin/logs', [AdminDashboardController::class, 'logs'], ['auth', 'perm:administrators.manage']);

    // Admin Resource Management & Upload
    $router->get('/admin/resources', [AdminResourceController::class, 'index'], ['auth']);
    $router->get('/admin/upload', [AdminResourceController::class, 'uploadForm'], ['auth']);
    $router->get('/admin/bulk-upload', [AdminResourceController::class, 'uploadForm'], ['auth']);
    $router->post('/admin/upload', [AdminResourceController::class, 'store'], ['csrf', 'auth']);
    $router->get('/admin/api/parse-filename', [AdminResourceController::class, 'parseFilenameApi'], ['auth']);
    $router->get('/admin/resources/{id}/edit', [AdminResourceController::class, 'editForm'], ['auth']);
    $router->post('/admin/resources/{id}/edit', [AdminResourceController::class, 'update'], ['csrf', 'auth']);
    $router->post('/admin/resources/{id}/status', [AdminResourceController::class, 'toggleStatus'], ['csrf', 'auth']);
    $router->post('/admin/resources/{id}/delete', [AdminResourceController::class, 'delete'], ['csrf', 'auth']);
    $router->post('/admin/resources/{id}/restore', [AdminResourceController::class, 'restore'], ['csrf', 'auth']);
    $router->post('/admin/resources/{id}/purge', [AdminResourceController::class, 'purge'], ['csrf', 'auth', 'perm:resources.manage']);
    $router->get('/admin/resources/{id}/file', [AdminResourceController::class, 'sourceFile'], ['auth']);
    $router->post('/admin/resources/{id}/cover', [AdminResourceController::class, 'saveCover'], ['csrf', 'auth']);
    $router->post('/admin/resources/{id}/unlink/{relatedId}', [AdminResourceController::class, 'unlinkRelated'], ['csrf', 'auth']);

    // Admin Category Management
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

    // Admin Operations: Requests, Reports, Administrators, Settings
    $router->get('/admin/requests', [AdminOperationsController::class, 'requests'], ['auth', 'perm:requests.manage']);
    $router->post('/admin/requests/{id}/update', [AdminOperationsController::class, 'updateRequest'], ['csrf', 'auth', 'perm:requests.manage']);

    $router->get('/admin/reports', [AdminOperationsController::class, 'reports'], ['auth', 'perm:reports.manage']);
    $router->post('/admin/reports/{id}/resolve', [AdminOperationsController::class, 'resolveReport'], ['csrf', 'auth', 'perm:reports.manage']);

    $router->get('/admin/administrators', [AdminOperationsController::class, 'administrators'], ['auth', 'perm:administrators.manage']);
    $router->post('/admin/administrators/save', [AdminOperationsController::class, 'saveAdministrator'], ['csrf', 'auth', 'perm:administrators.manage']);

    $router->get('/admin/settings', [AdminOperationsController::class, 'settings'], ['auth', 'perm:settings.manage']);
    $router->post('/admin/settings', [AdminOperationsController::class, 'saveSettings'], ['csrf', 'auth', 'perm:settings.manage']);
};
