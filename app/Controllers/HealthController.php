<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Env;
use App\Core\MigrationService;
use App\Core\Request;
use App\Core\Response;
use Throwable;

final class HealthController
{
    /** Used by Docker and the release script. Says what is wrong without exposing details. */
    public function show(Request $request): void
    {
        $checks = ['database' => false, 'migrations' => false, 'storage' => is_writable(BASE_PATH . '/storage/resources')];
        try {
            $checks['database'] = Database::isSchemaReady();
            $checks['migrations'] = $checks['database'] && MigrationService::pending(Database::pdo()) === [];
        } catch (Throwable $e) {
            error_log('Health check: ' . $e->getMessage());
        }
        $ok = !in_array(false, $checks, true);
        header('Cache-Control: no-store');
        Response::json(['status' => $ok ? 'ok' : 'failing', 'version' => (string)Env::get('APP_VERSION', 'development'), 'checks' => $checks], $ok ? 200 : 503);
    }
}
