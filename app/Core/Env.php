<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Lightweight zero-dependency .env parser and environment accessor.
 */
final class Env
{
    /** @var array<string, string> */
    private static array $loaded = [];
    private static bool $initialized = false;

    public static function load(string $envPath): void
    {
        self::$initialized = true;
        if (!is_file($envPath) || !is_readable($envPath)) {
            return;
        }

        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }
            $key = trim(substr($trimmed, 0, $pos));
            $value = trim(substr($trimmed, $pos + 1));

            if (
                (str_starts_with($value, '"') && str_ends_with($value, '"')) ||
                (str_starts_with($value, "'") && str_ends_with($value, "'"))
            ) {
                $value = substr($value, 1, -1);
            }

            self::$loaded[$key] = $value;
            if (!isset($_ENV[$key]) && getenv($key) === false) {
                $_ENV[$key] = $value;
            }
        }
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        if (isset($_ENV[$key])) {
            return (string)$_ENV[$key];
        }
        $envVal = getenv($key);
        if ($envVal !== false) {
            return (string)$envVal;
        }
        if (array_key_exists($key, self::$loaded)) {
            return self::$loaded[$key];
        }
        return $default;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $val = self::get($key);
        if ($val === null) {
            return $default;
        }
        return in_array(strtolower($val), ['1', 'true', 'yes', 'on'], true);
    }

    public static function set(string $key, string $value): void
    {
        self::$loaded[$key] = $value;
        $_ENV[$key] = $value;
    }

    public static function reset(): void
    {
        self::$loaded = [];
        self::$initialized = false;
    }
}
