<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class AdminModel
{
    public static function countAll(): int
    {
        return (int)Database::pdo()->query('SELECT COUNT(*) FROM administrators')->fetchColumn();
    }

    public static function all(): array
    {
        return Database::pdo()->query(
            'SELECT a.id, a.full_name, a.email, a.username, a.is_active, a.last_login_at, a.last_login_ip, a.created_at,
                    r.id AS role_id, r.name AS role_name, r.display_name AS role_display_name
             FROM administrators a
             JOIN admin_roles r ON r.id = a.role_id
             ORDER BY a.id ASC'
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function roles(): array
    {
        return Database::pdo()->query('SELECT * FROM admin_roles ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function create(array $data): int
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO administrators (role_id, full_name, email, username, password_hash, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $now = date('Y-m-d H:i:s');
        $stmt->execute([
            (int)$data['role_id'],
            trim($data['full_name']),
            strtolower(trim($data['email'])),
            trim($data['username']),
            password_hash($data['password'], PASSWORD_DEFAULT),
            isset($data['is_active']) ? (int)$data['is_active'] : 1,
            $now,
            $now,
        ]);
        return (int)$pdo->lastInsertId();
    }

    public static function update(int $id, array $data): void
    {
        $pdo = Database::pdo();
        if (!empty($data['password'])) {
            $stmt = $pdo->prepare('UPDATE administrators SET role_id = ?, full_name = ?, email = ?, is_active = ?, password_hash = ?, updated_at = ? WHERE id = ?');
            $stmt->execute([
                (int)$data['role_id'],
                trim($data['full_name']),
                strtolower(trim($data['email'])),
                (int)$data['is_active'],
                password_hash($data['password'], PASSWORD_DEFAULT),
                date('Y-m-d H:i:s'),
                $id,
            ]);
        } else {
            $stmt = $pdo->prepare('UPDATE administrators SET role_id = ?, full_name = ?, email = ?, is_active = ?, updated_at = ? WHERE id = ?');
            $stmt->execute([
                (int)$data['role_id'],
                trim($data['full_name']),
                strtolower(trim($data['email'])),
                (int)$data['is_active'],
                date('Y-m-d H:i:s'),
                $id,
            ]);
        }
    }

    public static function activityLogs(int $limit = 100): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT l.*, a.username, a.full_name
             FROM activity_logs l
             LEFT JOIN administrators a ON a.id = l.admin_id
             ORDER BY l.created_at DESC, l.id DESC
             LIMIT ?'
        );
        Database::execute($stmt, [$limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
