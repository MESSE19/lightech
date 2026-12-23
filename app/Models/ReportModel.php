<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class ReportModel
{
    public static function create(int $resourceId, array $data, string $ip): int
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO resource_reports (
                resource_id, reporter_name, reporter_email, reason, details, status, ip_hash, created_at, updated_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $now = date('Y-m-d H:i:s');
        $stmt->execute([
            $resourceId,
            !empty($data['reporter_name']) ? $data['reporter_name'] : null,
            !empty($data['reporter_email']) ? $data['reporter_email'] : null,
            $data['reason'],
            $data['details'],
            'open',
            hash('sha256', $ip),
            $now,
            $now,
        ]);
        return (int)$pdo->lastInsertId();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM resource_reports WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function all(?string $status = null): array
    {
        $pdo = Database::pdo();
        $where = $status ? 'WHERE rep.status = ?' : '';
        $sql = "SELECT rep.*, r.title AS resource_title, r.slug AS resource_slug, r.status AS resource_status
                FROM resource_reports rep
                JOIN resources r ON r.id = rep.resource_id
                {$where}
                ORDER BY CASE rep.status WHEN 'open' THEN 1 WHEN 'investigating' THEN 2 ELSE 3 END, rep.created_at DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($status ? [$status] : []);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function resolve(int $id, string $status, ?string $notes, int $adminId): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE resource_reports SET status = ?, resolution_notes = ?, resolved_by = ?, updated_at = ? WHERE id = ?'
        );
        $stmt->execute([$status, $notes, $adminId, date('Y-m-d H:i:s'), $id]);
    }
}
