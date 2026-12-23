<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Middleware\RoleMiddleware;
use App\Models\CategoryModel;
use App\Services\ActivityLogger;
use App\Services\AuthService;
use App\Services\CacheService;
use Throwable;

final class AdminCategoryController
{
    public function boards(Request $request): void
    {
        RoleMiddleware::requirePermission($request, 'categories.manage');
        Response::html(View::render('admin/categories_boards', [
            'pageTitle' => 'Exam boards — LightYearTech Library',
            'adminUser' => AuthService::user(),
            'boards' => CategoryModel::boards(false),
            'flashSuccess' => Session::flash('success'),
            'flashError' => Session::flash('error'),
        ], 'layouts/admin'));
    }

    public function saveBoard(Request $request): void
    {
        RoleMiddleware::requirePermission($request, 'categories.manage');
        $id = $request->post('id') ? (int)$request->post('id') : null;
        $name = trim((string)$request->post('name', ''));
        $shortName = trim((string)$request->post('short_name', ''));
        if ($name === '' || $shortName === '') {
            Session::flash('error', 'Board name and short name are required.');
            Response::redirect(url('/admin/boards'));
        }
        CategoryModel::saveBoard($id, [
            'name' => $name,
            'short_name' => $shortName,
            'slug' => trim((string)$request->post('slug', '')),
            'description' => trim((string)$request->post('description', '')),
            'sort_order' => (int)$request->post('sort_order', 0),
            'is_active' => $request->post('is_active') ? 1 : 0,
        ]);
        CacheService::flush();
        ActivityLogger::log(AuthService::id(), 'board_saved', 'examination_board', $id, "Saved examination board: {$shortName}", [], $request->ip(), $request->userAgent());
        Session::flash('success', 'Examination board saved.');
        Response::redirect(url('/admin/boards'));
    }

    public function deleteBoard(Request $request, array $params): void
    {
        RoleMiddleware::requirePermission($request, 'categories.manage');
        $id = (int)($params['id'] ?? 0);
        try {
            CategoryModel::deleteBoard($id);
            CacheService::flush();
            ActivityLogger::log(AuthService::id(), 'board_deleted', 'examination_board', $id, "Deleted examination board #{$id}", [], $request->ip(), $request->userAgent());
            Session::flash('success', 'Examination board deleted.');
        } catch (Throwable) {
            Session::flash('error', 'Cannot delete board while resources are still assigned to it.');
        }
        Response::redirect(url('/admin/boards'));
    }

    public function levels(Request $request): void
    {
        RoleMiddleware::requirePermission($request, 'categories.manage');
        Response::html(View::render('admin/categories_levels', [
            'pageTitle' => 'Levels — LightYearTech Library',
            'adminUser' => AuthService::user(),
            'boards' => CategoryModel::boards(false),
            'levels' => CategoryModel::levels(null, false),
            'flashSuccess' => Session::flash('success'),
            'flashError' => Session::flash('error'),
        ], 'layouts/admin'));
    }

    public function saveLevel(Request $request): void
    {
        RoleMiddleware::requirePermission($request, 'categories.manage');
        $id = $request->post('id') ? (int)$request->post('id') : null;
        $name = trim((string)$request->post('name', ''));
        $boardId = (int)$request->post('board_id', 0);
        if ($name === '' || $boardId <= 0) {
            Session::flash('error', 'Board and level name are required.');
            Response::redirect(url('/admin/levels'));
        }
        CategoryModel::saveLevel($id, [
            'board_id' => $boardId,
            'name' => $name,
            'slug' => trim((string)$request->post('slug', '')),
            'category_group' => trim((string)$request->post('category_group', '')),
            'description' => trim((string)$request->post('description', '')),
            'sort_order' => (int)$request->post('sort_order', 0),
            'is_active' => $request->post('is_active') ? 1 : 0,
        ]);
        CacheService::flush();
        ActivityLogger::log(AuthService::id(), 'level_saved', 'educational_level', $id, "Saved educational level: {$name}", [], $request->ip(), $request->userAgent());
        Session::flash('success', 'Educational level saved.');
        Response::redirect(url('/admin/levels'));
    }

    public function deleteLevel(Request $request, array $params): void
    {
        RoleMiddleware::requirePermission($request, 'categories.manage');
        $id = (int)($params['id'] ?? 0);
        try {
            CategoryModel::deleteLevel($id);
            CacheService::flush();
            Session::flash('success', 'Educational level deleted.');
        } catch (Throwable) {
            Session::flash('error', 'Cannot delete level while resources exist under it.');
        }
        Response::redirect(url('/admin/levels'));
    }

    public function subjects(Request $request): void
    {
        RoleMiddleware::requirePermission($request, 'categories.manage');
        $subjects = CategoryModel::subjects(false);
        foreach ($subjects as &$s) {
            $s['level_ids'] = CategoryModel::subjectLevelIds((int)$s['id']);
        }
        unset($s);

        Response::html(View::render('admin/categories_subjects', [
            'pageTitle' => 'Subjects — LightYearTech Library',
            'adminUser' => AuthService::user(),
            'subjects' => $subjects,
            'levels' => CategoryModel::levels(null, false),
            'flashSuccess' => Session::flash('success'),
            'flashError' => Session::flash('error'),
        ], 'layouts/admin'));
    }

    public function saveSubject(Request $request): void
    {
        RoleMiddleware::requirePermission($request, 'categories.manage');
        $id = $request->post('id') ? (int)$request->post('id') : null;
        $name = trim((string)$request->post('name', ''));
        if ($name === '') {
            Session::flash('error', 'Subject name is required.');
            Response::redirect(url('/admin/subjects'));
        }
        $levelIds = (array)$request->post('level_ids', []);
        CategoryModel::saveSubject($id, [
            'name' => $name,
            'slug' => trim((string)$request->post('slug', '')),
            'code' => trim((string)$request->post('code', '')),
            'description' => trim((string)$request->post('description', '')),
            'icon' => trim((string)$request->post('icon', 'book-open')),
            'is_active' => $request->post('is_active') ? 1 : 0,
            '_sync_levels' => true,
        ], $levelIds);
        CacheService::flush();
        ActivityLogger::log(AuthService::id(), 'subject_saved', 'subject', $id, "Saved subject: {$name}", [], $request->ip(), $request->userAgent());
        Session::flash('success', 'Subject saved.');
        Response::redirect(url('/admin/subjects'));
    }

    public function deleteSubject(Request $request, array $params): void
    {
        RoleMiddleware::requirePermission($request, 'categories.manage');
        $id = (int)($params['id'] ?? 0);
        try {
            CategoryModel::deleteSubject($id);
            CacheService::flush();
            Session::flash('success', 'Subject deleted.');
        } catch (Throwable) {
            Session::flash('error', 'Cannot delete subject while resources are assigned to it.');
        }
        Response::redirect(url('/admin/subjects'));
    }

    public function resourceTypes(Request $request): void
    {
        RoleMiddleware::requirePermission($request, 'categories.manage');
        Response::html(View::render('admin/categories_types', [
            'pageTitle' => 'Document types — LightYearTech Library',
            'adminUser' => AuthService::user(),
            'types' => CategoryModel::resourceTypes(false),
            'flashSuccess' => Session::flash('success'),
            'flashError' => Session::flash('error'),
        ], 'layouts/admin'));
    }

    public function saveResourceType(Request $request): void
    {
        RoleMiddleware::requirePermission($request, 'categories.manage');
        $id = $request->post('id') ? (int)$request->post('id') : null;
        $name = trim((string)$request->post('name', ''));
        if ($name === '') {
            Session::flash('error', 'Resource type name is required.');
            Response::redirect(url('/admin/resource-types'));
        }
        CategoryModel::saveResourceType($id, [
            'name' => $name,
            'slug' => trim((string)$request->post('slug', '')),
            'description' => trim((string)$request->post('description', '')),
            'icon' => trim((string)$request->post('icon', 'file-text')),
            'sort_order' => (int)$request->post('sort_order', 0),
            'is_active' => $request->post('is_active') ? 1 : 0,
        ]);
        CacheService::flush();
        ActivityLogger::log(AuthService::id(), 'resource_type_saved', 'resource_type', $id, "Saved resource type: {$name}", [], $request->ip(), $request->userAgent());
        Session::flash('success', 'Resource type saved.');
        Response::redirect(url('/admin/resource-types'));
    }

    public function deleteResourceType(Request $request, array $params): void
    {
        RoleMiddleware::requirePermission($request, 'categories.manage');
        $id = (int)($params['id'] ?? 0);
        try {
            CategoryModel::deleteResourceType($id);
            CacheService::flush();
            Session::flash('success', 'Resource type deleted.');
        } catch (Throwable) {
            Session::flash('error', 'Cannot delete resource type while resources use it.');
        }
        Response::redirect(url('/admin/resource-types'));
    }
}
