<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class ApiKeyModel
{
    public const PREFIX = 'lyt';

    public static function all(): array
    {
        return Database::pdo()->query('SELECT * FROM api_keys ORDER BY revoked_at IS NOT NULL, created_at DESC')->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function create(string $name, bool $allowDownload, string $allowedOrigins, int $ratePerMinute, ?int $createdBy): array
    {
        $prefix = bin2hex(random_bytes(4));
        $secret = self::PREFIX . '_' . $prefix . '_' . bin2hex(random_bytes(24));
        $stmt = Database::pdo()->prepare(
            'INSERT INTO api_keys (name, key_prefix, key_hash, allow_download, allowed_origins, rate_limit_per_minute, created_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            mb_substr(trim($name), 0, 120),
            $prefix,
            hash('sha256', $secret),
            $allowDownload ? 1 : 0,
            self::normaliseOrigins($allowedOrigins),
            max(10, min(6000, $ratePerMinute)),
            $createdBy,
            date('Y-m-d H:i:s'),
        ]);
        return ['id' => (int)Database::pdo()->lastInsertId(), 'secret' => $secret];
    }

    public static function revoke(int $id): void
    {
        Database::pdo()->prepare('UPDATE api_keys SET revoked_at = ? WHERE id = ? AND revoked_at IS NULL')->execute([date('Y-m-d H:i:s'), $id]);
    }

    public static function findActiveBySecret(string $secret): ?array
    {
        if (!preg_match('/^' . self::PREFIX . '_([a-f0-9]{8})_[a-f0-9]{48}$/', $secret, $m)) {
            return null;
        }
        $stmt = Database::pdo()->prepare('SELECT * FROM api_keys WHERE key_prefix = ? AND revoked_at IS NULL LIMIT 1');
        $stmt->execute([$m[1]]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || !hash_equals((string)$row['key_hash'], hash('sha256', $secret))) {
            return null;
        }
        return $row;
    }

    public static function consume(array $key, string $ip): int
    {
        $now = time();
        $window = $now - ($now % 60);
        $limit = max(1, (int)$key['rate_limit_per_minute']);
        $count = (int)$key['rate_window_start'] === $window ? (int)$key['rate_window_count'] + 1 : 1;
        if ($count > $limit) {
            return 60 - ($now % 60);
        }
        Database::pdo()->prepare(
            'UPDATE api_keys SET rate_window_start = ?, rate_window_count = ?, request_count = request_count + 1, last_used_at = ?, last_used_ip = ? WHERE id = ?'
        )->execute([$window, $count, date('Y-m-d H:i:s', $now), mb_substr($ip, 0, 64), (int)$key['id']]);
        return 0;
    }

    public static function originAllowed(array $key, string $origin): bool
    {
        $list = array_filter(array_map('trim', explode("\n", (string)($key['allowed_origins'] ?? ''))));
        return $origin !== '' && in_array(rtrim($origin, '/'), $list, true);
    }

    private static function normaliseOrigins(string $raw): string
    {
        $out = [];
        foreach (preg_split('/[\s,]+/', $raw) ?: [] as $origin) {
            $origin = rtrim(trim($origin), '/');
            if (preg_match('#^https?://[a-z0-9.-]+(:\d+)?$#i', $origin)) {
                $out[] = strtolower($origin);
            }
        }
        return implode("\n", array_unique($out));
    }
}
