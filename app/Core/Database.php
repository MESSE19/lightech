<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;

final class Database
{
    private static ?PDO $pdo = null;
    private static string $driver = 'mysql';

    public static function connect(array $config): PDO
    {
        $driver = strtolower((string)($config['driver'] ?? 'mysql'));
        self::$driver = $driver;

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        if ($driver === 'sqlite') {
            $path = (string)($config['sqlite_path'] ?? 'storage/database.sqlite');
            if ($path !== ':memory:' && !str_starts_with($path, '/') && !preg_match('/^[A-Za-z]:[\\\\\/]/', $path)) {
                $path = BASE_PATH . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
            }
            if ($path !== ':memory:') {
                $dir = dirname($path);
                if (!is_dir($dir)) {
                    mkdir($dir, 0755, true);
                }
            }
            $pdo = new PDO('sqlite:' . $path, null, null, $options);
            $pdo->exec('PRAGMA foreign_keys = ON;');
            $pdo->exec('PRAGMA busy_timeout = 5000;');
            self::$pdo = $pdo;
            return $pdo;
        }

        $host = (string)($config['host'] ?? '127.0.0.1');
        $port = (int)($config['port'] ?? 3306);
        $db = (string)($config['database'] ?? 'lightyeartech_library');
        $charset = (string)($config['charset'] ?? 'utf8mb4');
        $user = (string)($config['username'] ?? 'root');
        $pass = (string)($config['password'] ?? '');

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $db, $charset);
        $pdo = new PDO($dsn, $user, $pass, $options);
        $pdo->exec("SET NAMES {$charset} COLLATE utf8mb4_unicode_ci");
        self::$pdo = $pdo;
        return $pdo;
    }

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            throw new RuntimeException('Database connection has not been initialized.');
        }
        return self::$pdo;
    }

    public static function setPdo(PDO $pdo, string $driver): void
    {
        self::$pdo = $pdo;
        self::$driver = strtolower($driver);
    }

    /** Run work as one unit. Inside another transaction it joins that one. */
    public static function transaction(callable $work): mixed
    {
        $pdo = self::pdo();
        if ($pdo->inTransaction()) {
            return $work();
        }
        $pdo->beginTransaction();
        try {
            $result = $work();
            $pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function driver(): string
    {
        return self::$driver;
    }

    public static function isSqlite(): bool
    {
        return self::$driver === 'sqlite';
    }

    public static function isMysql(): bool
    {
        return self::$driver === 'mysql';
    }

    public static function disconnect(): void
    {
        self::$pdo = null;
    }

    public static function execute(\PDOStatement $stmt, array $params = []): \PDOStatement
    {
        foreach (array_values($params) as $idx => $value) {
            $pos = $idx + 1;
            if (is_int($value)) {
                $stmt->bindValue($pos, $value, PDO::PARAM_INT);
            } elseif (is_bool($value)) {
                $stmt->bindValue($pos, $value ? 1 : 0, PDO::PARAM_INT);
            } elseif ($value === null) {
                $stmt->bindValue($pos, null, PDO::PARAM_NULL);
            } else {
                $stmt->bindValue($pos, (string)$value, PDO::PARAM_STR);
            }
        }
        $stmt->execute();
        return $stmt;
    }

    public static function isSchemaReady(): bool
    {
        if (self::$pdo === null) {
            return false;
        }
        try {
            $pdo = self::pdo();
            if (self::isSqlite()) {
                $stmt = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='administrators'");
                return (bool)$stmt->fetchColumn();
            }
            $stmt = $pdo->query("SHOW TABLES LIKE 'administrators'");
            return (bool)$stmt->fetchColumn();
        } catch (PDOException) {
            return false;
        }
    }
}
