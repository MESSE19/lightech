<?php
declare(strict_types=1);

/**
 * Applies pending incremental migrations. Runs on every container start (docker/entrypoint.sh).
 * Does nothing if the site has not been installed yet. Never stops the web server from starting.
 */

use App\Core\Bootstrap;
use App\Core\Database;
use App\Core\MigrationService;

$basePath = dirname(__DIR__);
require_once $basePath . '/app/Core/Bootstrap.php';

try {
    Bootstrap::init($basePath, false);
    if (!Database::isSchemaReady()) {
        fwrite(STDOUT, "[upgrade] Database not installed yet; skipping migrations.\n");
        exit(0);
    }
    $ran = MigrationService::runPending(Database::pdo(), Database::driver());
    fwrite(STDOUT, '[upgrade] ' . ($ran ? 'Applied: ' . implode(', ', $ran) : 'Database is up to date.') . "\n");
} catch (Throwable $e) {
    fwrite(STDERR, '[upgrade] Migration failed: ' . $e->getMessage() . "\n");
    exit(0);
}
