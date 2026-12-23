<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

final class ActivityLogger
{
    public static function log(
        ?int $adminId,
        string $action,
        ?string $entityType,
        ?int $entityId,
        string $description,
        array $metadata = [],
        string $ip = '',
        string $userAgent = ''
    ): void {
        try {
            $pdo = Database::pdo();
            $stmt = $pdo->prepare(
                'INSERT INTO activity_logs (admin_id, action, entity_type, entity_id, description, metadata_json, ip_address, user_agent, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $adminId,
                $action,
                $entityType,
                $entityId,
                mb_substr($description, 0, 500),
                $metadata ? json_encode($metadata, JSON_UNESCAPED_UNICODE) : null,
                $ip ?: (new \App\Core\Request())->ip(),
                mb_substr($userAgent ?: ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
                date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            error_log('Activity log could not be written for ' . $action . ': ' . $e->getMessage());
            if (Database::pdo()->inTransaction()) {
                throw $e; // A change that must be logged is undone when the log fails.
            }
        }
    }
}
