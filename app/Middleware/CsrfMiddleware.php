<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;

final class CsrfMiddleware
{
    public static function handle(Request $request): void
    {
        if (!$request->isPost()) {
            return;
        }
        if (!Csrf::verifyRequest($request)) {
            if ($request->isAjax()) {
                Response::json(['error' => 'Invalid or expired security token (CSRF). Please refresh and try again.'], 419);
            }
            http_response_code(419);
            Response::html(
                \App\Core\View::render('errors/419', ['pageTitle' => 'Session Expired'], 'layouts/public'),
                419
            );
        }
    }
}
