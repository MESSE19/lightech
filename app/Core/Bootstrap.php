<?php
declare(strict_types=1);

namespace App\Core;

use App\Services\SettingsService;
use Throwable;

/**
 * Application bootstrapper: autoloader, env, error handling, database, and view globals.
 */
final class Bootstrap
{
    private static bool $autoloaderRegistered = false;

    public static function registerAutoloader(string $basePath): void
    {
        if (self::$autoloaderRegistered) {
            return;
        }
        self::$autoloaderRegistered = true;

        spl_autoload_register(static function (string $class) use ($basePath): void {
            if (str_starts_with($class, 'App\\')) {
                $relative = substr($class, 4);
                $file = $basePath . '/app/' . str_replace('\\', '/', $relative) . '.php';
            } elseif (str_starts_with($class, 'Database\\')) {
                $relative = substr($class, 9);
                $file = $basePath . '/database/' . str_replace('\\', '/', $relative) . '.php';
            } else {
                return;
            }
            if (is_file($file)) {
                require_once $file;
            }
        });
    }

    public static function init(string $basePath, bool $startSession = true): array
    {
        if (!defined('BASE_PATH')) {
            define('BASE_PATH', $basePath);
        }

        self::registerAutoloader($basePath);
        require_once $basePath . '/app/Helpers/functions.php';

        Env::load($basePath . '/.env');
        $appConfig = require $basePath . '/config/app.php';
        $dbConfig = require $basePath . '/config/database.php';

        error_reporting(E_ALL);
        ini_set('display_errors', $appConfig['debug'] ? '1' : '0');
        ini_set('log_errors', '1');
        $logDir = $basePath . '/storage/logs';
        if (is_dir($logDir)) {
            ini_set('error_log', $logDir . '/php_errors.log');
        }

        if ($startSession) {
            Session::start($appConfig);
        }

        try {
            Database::connect($dbConfig);
        } catch (Throwable $e) {
            if ($appConfig['debug']) {
                throw $e;
            }
            error_log('DB connection error: ' . $e->getMessage());
        }

        View::share('appConfig', $appConfig);
        View::share('siteSettings', SettingsService::allSafe());

        return ['app' => $appConfig, 'db' => $dbConfig];
    }
}
