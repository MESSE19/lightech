<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Services\AuthService;

final class AuthMiddleware
{
    public static function handle(Request $request): void
    {
        if (!AuthService::check()) {
            if ($request->isAjax()) {
                Response::json(['error' => 'Unauthorized. Please log in.'], 401);
            }
            Response::redirect(url('/admin/login'));
        }
    }
}
