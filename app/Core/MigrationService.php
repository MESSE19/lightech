<?php
declare(strict_types=1);

namespace App\Core;

use Database\Seeder;
use PDO;
use RuntimeException;

final class MigrationService
{
    public static function migrate(PDO $pdo, string $driver): void
    {
        if ($driver === 'sqlite') {
            $schemaFile = BASE_PATH . '/database/sqlite_schema.sql';
        } else {
            $schemaFile = BASE_PATH . '/database/schema.sql';
        }

        if (!is_file($schemaFile)) {
            throw new RuntimeException('Database schema file not found: ' . $schemaFile);
        }

        $sql = file_get_contents($schemaFile);
        if ($sql === false) {
            throw new RuntimeException('Unable to read database schema file.');
        }

        self::executeSqlBatch($pdo, $sql);

        $stmt = $pdo->prepare('SELECT id FROM migrations WHERE migration = ?');
        $stmt->execute(['001_initial_schema']);
        if (!$stmt->fetchColumn()) {
            $ins = $pdo->prepare('INSERT INTO migrations (migration) VALUES (?)');
            $ins->execute(['001_initial_schema']);
        }
    }

    public static function migrateAndSeed(PDO $pdo, string $driver): void
    {
        self::migrate($pdo, $driver);
        require_once BASE_PATH . '/database/Seeder.php';
        Seeder::run($pdo);
        self::runPending($pdo, $driver);
    }

    /** Migrations that have not been applied. */
    public static function pending(PDO $pdo): array
    {
        $names = array_map(static fn(string $f): string => basename($f, '.php'), glob(BASE_PATH . '/database/migrations/*.php') ?: []);
        sort($names);
        return array_values(array_diff($names, $pdo->query('SELECT migration FROM migrations')->fetchAll(PDO::FETCH_COLUMN)));
    }

    public static function runPending(PDO $pdo, string $driver): array
    {
        $pdo->exec($driver === 'sqlite'
            ? 'CREATE TABLE IF NOT EXISTS migrations (id INTEGER PRIMARY KEY AUTOINCREMENT, migration TEXT NOT NULL UNIQUE, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)'
            : 'CREATE TABLE IF NOT EXISTS `migrations` (`id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `migration` VARCHAR(190) NOT NULL, `applied_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (`id`), UNIQUE KEY `uq_migration` (`migration`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

        $applied = array_flip($pdo->query('SELECT migration FROM migrations')->fetchAll(PDO::FETCH_COLUMN) ?: []);
        $files = glob(BASE_PATH . '/database/migrations/*.php') ?: [];
        sort($files);

        $ran = [];
        foreach ($files as $file) {
            $name = basename($file, '.php');
            if (isset($applied[$name])) {
                continue;
            }
            $migration = require $file;
            if (!is_callable($migration)) {
                throw new RuntimeException('Migration does not return a callable: ' . $name);
            }
            $migration($pdo, $driver);
            $pdo->prepare('INSERT INTO migrations (migration) VALUES (?)')->execute([$name]);
            $ran[] = $name;
        }
        return $ran;
    }

    public static function columnExists(PDO $pdo, string $driver, string $table, string $column): bool
    {
        if ($driver === 'sqlite') {
            foreach ($pdo->query('PRAGMA table_info(' . $table . ')')->fetchAll(PDO::FETCH_ASSOC) as $col) {
                if (strcasecmp((string)$col['name'], $column) === 0) {
                    return true;
                }
            }
            return false;
        }
        // MariaDB does not accept placeholders in SHOW statements.
        $stmt = $pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
        $stmt->execute([$table, $column]);
        return (bool)$stmt->fetchColumn();
    }

    private static function executeSqlBatch(PDO $pdo, string $sql): void
    {
        $lines = preg_split('/\R/', $sql) ?: [];
        $clean = [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '--')) {
                continue;
            }
            $clean[] = $line;
        }
        $buffer = implode("\n", $clean);
        $statements = array_filter(array_map('trim', explode(';', $buffer)));
        foreach ($statements as $statement) {
            if ($statement !== '') {
                $pdo->exec($statement);
            }
        }
    }
}
