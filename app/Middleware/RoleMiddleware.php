<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\AuthService;

final class RoleMiddleware
{
    public static function requirePermission(Request $request, string $permission): void
    {
        AuthMiddleware::handle($request);
        if (!AuthService::can($permission)) {
            if ($request->isAjax()) {
                Response::json(['error' => 'Forbidden: insufficient role permissions.'], 403);
            }
            Response::html(
                View::render('errors/403', ['pageTitle' => 'Access Denied'], 'layouts/admin'),
                403
            );
        }
    }
}
