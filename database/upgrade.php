<?php
declare(strict_types=1);

// Runs when the container starts. Any failure stops the start, so a half-upgraded site never serves visitors.
use App\Core\Bootstrap;
use App\Core\Database;
use App\Core\Env;
use App\Core\MigrationService;

$basePath = dirname(__DIR__);
require_once $basePath . '/app/Core/Bootstrap.php';

try {
    Bootstrap::init($basePath, false);
    $wait = (int)Env::get('UPGRADE_WAIT_SECONDS', '30');
    for ($start = time();; sleep(1)) { // The database container may still be starting.
        try {
            Database::connect(require $basePath . '/config/database.php');
            break;
        } catch (Throwable $e) {
            if (time() - $start >= $wait) {
                throw $e;
            }
        }
    }
    if (!Database::isSchemaReady()) {
        fwrite(STDOUT, "[upgrade] Database is reachable but not installed yet. Open /install to set it up.\n");
        exit(0);
    }
    $pdo = Database::pdo();
    $ran = MigrationService::runPending($pdo, Database::driver());
    $version = (string)Env::get('APP_VERSION', 'development');
    $last = $pdo->query('SELECT version FROM deployments ORDER BY id DESC LIMIT 1')->fetchColumn();
    if ($last !== $version || $ran) {
        $pdo->prepare('INSERT INTO deployments (version, migrations, created_at) VALUES (?, ?, ?)')->execute([$version, implode(', ', $ran), date('Y-m-d H:i:s')]);
    }
    fwrite(STDOUT, '[upgrade] ' . ($ran ? 'Applied: ' . implode(', ', $ran) : 'Database is up to date.') . " Version: $version\n");
} catch (Throwable $e) {
    fwrite(STDERR, '[upgrade] Failed: ' . $e->getMessage() . "\n");
    exit(1);
}
