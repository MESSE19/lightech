<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Middleware\RoleMiddleware;
use App\Models\ApiKeyModel;
use App\Services\ActivityLogger;
use App\Services\AuthService;

final class AdminApiKeyController
{
    public function index(Request $request): void
    {
        RoleMiddleware::requirePermission($request, 'administrators.manage');
        $scheme = $request->isHttps() ? 'https' : 'http';
        $host = (string)($request->header('Host') ?? 'localhost');
        Response::html(View::render('admin/api_keys', [
            'pageTitle' => 'API keys — LightYearTech Library',
            'adminUser' => AuthService::user(),
            'keys' => ApiKeyModel::all(),
            'newKey' => Session::flash('new_api_key'),
            'siteUrl' => $scheme . '://' . $host . rtrim(url('/'), '/'),
            'flashSuccess' => Session::flash('success'),
            'flashError' => Session::flash('error'),
        ], 'layouts/admin'));
    }

    public function create(Request $request): void
    {
        RoleMiddleware::requirePermission($request, 'administrators.manage');
        $name = trim((string)$request->post('name', ''));
        if ($name === '') {
            Session::flash('error', 'Name the key after the platform that will use it, e.g. "School Moodle".');
            Response::redirect(url('/admin/api-keys'));
        }
        $created = ApiKeyModel::create(
            $name,
            $request->post('allow_download') === '1',
            (string)$request->post('allowed_origins', ''),
            (int)$request->post('rate_limit_per_minute', 600),
            AuthService::id()
        );
        ActivityLogger::log(AuthService::id(), 'api_key_created', 'api_key', $created['id'], "Created API key: {$name}", [], $request->ip(), $request->userAgent());
        Session::flash('new_api_key', $created['secret']);
        Response::redirect(url('/admin/api-keys'));
    }

    public function revoke(Request $request, array $params): void
    {
        RoleMiddleware::requirePermission($request, 'administrators.manage');
        $id = (int)($params['id'] ?? 0);
        ApiKeyModel::revoke($id);
        ActivityLogger::log(AuthService::id(), 'api_key_revoked', 'api_key', $id, 'Revoked API key', [], $request->ip(), $request->userAgent());
        Session::flash('success', 'Key revoked. Platforms using it can no longer reach the library, and links it created stop working.');
        Response::redirect(url('/admin/api-keys'));
    }
}
