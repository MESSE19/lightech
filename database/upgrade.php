<?php
declare(strict_types=1);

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
