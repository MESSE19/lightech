<?php
declare(strict_types=1);

/**
 * CLI Database Migration & Seeder Runner
 * Usage: php database/migrate.php
 */

use App\Core\Bootstrap;
use App\Core\Database;
use App\Core\MigrationService;

$basePath = dirname(__DIR__);
require_once $basePath . '/app/Core/Bootstrap.php';

Bootstrap::init($basePath, false);
MigrationService::migrateAndSeed(Database::pdo(), Database::driver());

echo "Migrations and category seeders applied successfully using driver: " . Database::driver() . PHP_EOL;
