<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Lightweight file-based cache in storage/cache/ to speed up public pages on shared hosting.
 */
final class CacheService
{
    private static function dir(): string
    {
        $dir = BASE_PATH . '/storage/cache';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        return $dir;
    }

    public static function remember(string $key, int $ttlSeconds, callable $callback): mixed
    {
        $file = self::dir() . '/' . hash('sha256', $key) . '.cache';
        if (is_file($file)) {
            $raw = file_get_contents($file);
            if ($raw !== false) {
                $payload = @json_decode($raw, true);
                if (is_array($payload) && ($payload['expires'] ?? 0) >= time()) {
                    return $payload['data'] ?? null;
                }
            }
        }

        $data = $callback();
        @file_put_contents($file, json_encode([
            'expires' => time() + $ttlSeconds,
            'data' => $data,
        ], JSON_UNESCAPED_UNICODE));

        return $data;
    }

    public static function flush(): void
    {
        $files = glob(self::dir() . '/*.cache') ?: [];
        foreach ($files as $file) {
            @unlink($file);
        }
    }
}
