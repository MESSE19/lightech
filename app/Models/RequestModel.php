<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class RequestModel
{
    public static function create(array $data, string $ip): int
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO resource_requests (
                requester_name, requester_email, board_id, level_id, subject_name,
                resource_type_id, exam_year, title_or_topic, details, status, ip_hash, created_at, updated_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $now = date('Y-m-d H:i:s');
        $stmt->execute([
            $data['requester_name'],
            !empty($data['requester_email']) ? $data['requester_email'] : null,
            !empty($data['board_id']) ? (int)$data['board_id'] : null,
            !empty($data['level_id']) ? (int)$data['level_id'] : null,
            $data['subject_name'],
            !empty($data['resource_type_id']) ? (int)$data['resource_type_id'] : null,
            !empty($data['exam_year']) ? (int)$data['exam_year'] : null,
            $data['title_or_topic'],
            !empty($data['details']) ? $data['details'] : null,
            'pending',
            hash('sha256', $ip),
            $now,
            $now,
        ]);
        return (int)$pdo->lastInsertId();
    }

    public static function all(?string $status = null): array
    {
        $pdo = Database::pdo();
        $where = $status ? 'WHERE rr.status = ?' : '';
        $sql = "SELECT rr.*, b.short_name AS board_short_name, l.name AS level_name, rt.name AS type_name,
                       res.title AS fulfilled_title, res.slug AS fulfilled_slug
                FROM resource_requests rr
                LEFT JOIN examination_boards b ON b.id = rr.board_id
                LEFT JOIN educational_levels l ON l.id = rr.level_id
                LEFT JOIN resource_types rt ON rt.id = rr.resource_type_id
                LEFT JOIN resources res ON res.id = rr.fulfilled_resource_id
                {$where}
                ORDER BY CASE rr.status WHEN 'pending' THEN 1 WHEN 'in_progress' THEN 2 ELSE 3 END, rr.created_at DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($status ? [$status] : []);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function updateStatus(int $id, string $status, ?string $notes, ?int $fulfilledResourceId, int $adminId): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE resource_requests SET status = ?, admin_notes = ?, fulfilled_resource_id = ?, handled_by = ?, updated_at = ? WHERE id = ?'
        );
        $stmt->execute([
            $status,
            $notes,
            $fulfilledResourceId ?: null,
            $adminId,
            date('Y-m-d H:i:s'),
            $id,
        ]);
    }
}
