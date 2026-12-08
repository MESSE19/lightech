<?php
declare(strict_types=1);

namespace App\Core;

use Database\Seeder;
use PDO;
use RuntimeException;

/**
 * Handles database schema installation, migrations, and seeding.
 */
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
