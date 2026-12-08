<?php
declare(strict_types=1);

use App\Core\Bootstrap;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\SecurityHeaders;
use App\Core\View;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\RoleMiddleware;

$basePath = dirname(__DIR__);
require_once $basePath . '/app/Core/Bootstrap.php';

$config = Bootstrap::init($basePath, true);
$request = new Request();

if (!defined('APP_BASE_PATH')) {
    define('APP_BASE_PATH', $request->basePath());
}
if (!defined('CURRENT_ROUTE_PATH')) {
    define('CURRENT_ROUTE_PATH', $request->path());
}

$isPreviewRoute = str_starts_with($request->path(), '/preview/');
SecurityHeaders::apply($isPreviewRoute);

$router = new Router();
$registerRoutes = require $basePath . '/routes/web.php';
$registerRoutes($router);

$match = $router->match($request->method(), $request->path());

if ($match === null) {
    http_response_code(404);
    Response::html(View::render('errors/404', [
        'pageTitle' => 'Page Not Found — LightYearTech Library',
    ]), 404);
}

try {
    foreach ($match['middleware'] as $mw) {
        if ($mw === 'csrf') {
            CsrfMiddleware::handle($request);
        } elseif ($mw === 'auth') {
            AuthMiddleware::handle($request);
        } elseif (str_starts_with($mw, 'perm:')) {
            RoleMiddleware::requirePermission($request, substr($mw, 5));
        }
    }

    $handler = $match['handler'];
    $params = $match['params'];

    if (is_array($handler)) {
        [$class, $method] = $handler;
        $controller = new $class();
        $controller->$method($request, $params);
    } else {
        $handler($request, $params);
    }
} catch (\Throwable $e) {
    error_log('Unhandled application error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    $debug = (bool)($config['app']['debug'] ?? false);
    if ($request->isAjax()) {
        Response::json(['error' => $debug ? $e->getMessage() : 'An unexpected server error occurred.'], 500);
    }
    Response::html(View::render('errors/500', [
        'pageTitle' => 'Server Error — LightYearTech Library',
        'debugMessage' => $debug ? ($e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')') : null,
    ]), 500);
}
