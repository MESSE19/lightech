<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Middleware\RoleMiddleware;
use App\Models\CollectionModel;
use App\Services\ActivityLogger;
use App\Services\AuthService;
use App\Services\CacheService;

final class AdminCollectionController
{
    public function index(Request $request): void
    {
        RoleMiddleware::requirePermission($request, 'categories.manage');
        $editId = (int)$request->query('edit', 0);
        Response::html(View::render('admin/collections', [
            'pageTitle' => 'Collections — LightYearTech Library',
            'adminUser' => AuthService::user(),
            'collections' => CollectionModel::all(false),
            'editing' => $editId > 0 ? CollectionModel::findById($editId) : null,
            'flashSuccess' => Session::flash('success'),
            'flashError' => Session::flash('error'),
        ], 'layouts/admin'));
    }

    public function save(Request $request): void
    {
        RoleMiddleware::requirePermission($request, 'categories.manage');
        $id = (int)$request->post('id', 0) ?: null;
        $name = trim((string)$request->post('name', ''));
        $email = trim((string)$request->post('curator_email', ''));
        if ($name === '') {
            Session::flash('error', 'Give the collection a name.');
            Response::redirect(url('/admin/collections' . ($id ? '?edit=' . $id : '')));
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Session::flash('error', 'The email address for the person responsible is not valid.');
            Response::redirect(url('/admin/collections' . ($id ? '?edit=' . $id : '')));
        }
        $status = (string)$request->post('status', 'in_preparation');
        if ($status === 'active' && trim((string)$request->post('curator_name', '')) === '') {
            Session::flash('error', 'A collection needs a named person responsible before it can be marked Available.');
            Response::redirect(url('/admin/collections' . ($id ? '?edit=' . $id : '')));
        }

        $savedId = CollectionModel::save($id, [
            'name' => $name,
            'summary' => $request->post('summary', ''),
            'audience' => $request->post('audience', 'all'),
            'curator_name' => $request->post('curator_name', ''),
            'curator_role' => $request->post('curator_role', ''),
            'curator_email' => $email,
            'status' => $status,
            'sort_order' => $request->post('sort_order', 0),
        ]);
        CacheService::flush();
        ActivityLogger::log(AuthService::id(), $id ? 'collection_updated' : 'collection_created', 'collection', $savedId, ($id ? 'Updated' : 'Created') . " collection: {$name}", [], $request->ip(), $request->userAgent());
        Session::flash('success', 'Collection saved.');
        Response::redirect(url('/admin/collections'));
    }

    public function delete(Request $request, array $params): void
    {
        RoleMiddleware::requirePermission($request, 'categories.manage');
        $id = (int)($params['id'] ?? 0);
        $collection = CollectionModel::findById($id);
        if ($collection) {
            CollectionModel::delete($id);
            CacheService::flush();
            ActivityLogger::log(AuthService::id(), 'collection_deleted', 'collection', $id, "Deleted collection: {$collection['name']}", [], $request->ip(), $request->userAgent());
            Session::flash('success', 'Collection deleted. Its documents were not affected.');
        }
        Response::redirect(url('/admin/collections'));
    }
}
