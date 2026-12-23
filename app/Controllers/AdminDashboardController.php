<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Middleware\RoleMiddleware;
use App\Models\AdminModel;
use App\Models\DownloadModel;
use App\Models\ResourceModel;
use App\Services\AuthService;
use App\Services\StorageService;

final class AdminDashboardController
{
    public function index(Request $request): void
    {
        $metrics = DownloadModel::dashboardMetrics();
        $storage = new StorageService();
        $storageBytes = $storage->resourcesDriver()->totalUsedBytes() + $storage->thumbnailsDriver()->totalUsedBytes();

        $trend = DownloadModel::dailyTrend(14);
        $topSubjects = DownloadModel::topSubjects(6);
        $boardStats = DownloadModel::boardStats();
        $recentUploads = ResourceModel::search(['per_page' => 6, 'sort' => 'recent'], false)['items'];
        $popularResources = ResourceModel::search(['per_page' => 6, 'sort' => 'downloads'], false)['items'];

        Response::html(View::render('admin/dashboard', [
            'pageTitle' => 'Overview — LightYearTech Library',
            'adminUser' => AuthService::user(),
            'metrics' => $metrics,
            'storageBytes' => $storageBytes,
            'trend' => $trend,
            'topSubjects' => $topSubjects,
            'boardStats' => $boardStats,
            'recentUploads' => $recentUploads,
            'popularResources' => $popularResources,
        ], 'layouts/admin'));
    }

    public function analytics(Request $request): void
    {
        RoleMiddleware::requirePermission($request, 'analytics.view');
        $metrics = DownloadModel::dashboardMetrics();
        $trend30 = DownloadModel::dailyTrend(30);
        $topSubjects = DownloadModel::topSubjects(12);
        $boardStats = DownloadModel::boardStats();
        $recentDownloads = DownloadModel::recentDownloads(25);
        $popularResources = ResourceModel::search(['per_page' => 10, 'sort' => 'downloads'], false)['items'];

        Response::html(View::render('admin/analytics', [
            'pageTitle' => 'Analytics — LightYearTech Library',
            'adminUser' => AuthService::user(),
            'metrics' => $metrics,
            'trend' => $trend30,
            'topSubjects' => $topSubjects,
            'boardStats' => $boardStats,
            'recentDownloads' => $recentDownloads,
            'popularResources' => $popularResources,
        ], 'layouts/admin'));
    }

    public function logs(Request $request): void
    {
        RoleMiddleware::requirePermission($request, 'administrators.manage');
        $logs = AdminModel::activityLogs(150);
        Response::html(View::render('admin/logs', [
            'pageTitle' => 'Activity log — LightYearTech Library',
            'adminUser' => AuthService::user(),
            'logs' => $logs,
        ], 'layouts/admin'));
    }
}
