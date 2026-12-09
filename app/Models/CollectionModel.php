<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Helpers\Format;

/**
 * Curated collections. Each collection has a named person responsible for its content.
 */
final class CollectionModel
{
    public const STATUSES = [
        'in_preparation' => 'In preparation',
        'active' => 'Available',
    ];

    /** @return array<int, array<string, mixed>> */
    public static function all(bool $publicOnly = true): array
    {
        $published = "r.status = 'published' AND r.deleted_at IS NULL";
        $sql = "SELECT c.*,
                    (SELECT COUNT(*) FROM collection_resources cr JOIN resources r ON r.id = cr.resource_id
                     WHERE cr.collection_id = c.id AND $published) AS resource_count
                FROM collections c ORDER BY c.sort_order ASC, c.name ASC";
        return Database::pdo()->query($sql)->fetchAll() ?: [];
    }

    public static function findBySlug(string $slug): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM collections WHERE slug = ?');
        $stmt->execute([$slug]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM collections WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function save(?int $id, array $data): int
    {
        $pdo = Database::pdo();
        $now = date('Y-m-d H:i:s');
        $status = isset(self::STATUSES[$data['status'] ?? '']) ? $data['status'] : 'in_preparation';
        $audience = isset(GovernanceModel::AUDIENCES[$data['audience'] ?? '']) ? $data['audience'] : 'all';
        $values = [
            trim((string)$data['name']),
            trim((string)($data['summary'] ?? '')) ?: null,
            $audience,
            trim((string)($data['curator_name'] ?? '')) ?: null,
            trim((string)($data['curator_role'] ?? '')) ?: null,
            trim((string)($data['curator_email'] ?? '')) ?: null,
            $status,
            (int)($data['sort_order'] ?? 0),
        ];

        if ($id) {
            $stmt = $pdo->prepare('UPDATE collections SET name = ?, summary = ?, audience = ?, curator_name = ?, curator_role = ?, curator_email = ?, status = ?, sort_order = ?, updated_at = ? WHERE id = ?');
            $stmt->execute([...$values, $now, $id]);
            return $id;
        }

        $slug = self::uniqueSlug($values[0]);
        $stmt = $pdo->prepare('INSERT INTO collections (name, summary, audience, curator_name, curator_role, curator_email, status, sort_order, slug, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([...$values, $slug, $now, $now]);
        return (int)$pdo->lastInsertId();
    }

    public static function delete(int $id): void
    {
        $pdo = Database::pdo();
        $pdo->prepare('DELETE FROM collection_resources WHERE collection_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM collections WHERE id = ?')->execute([$id]);
    }

    /** @return int[] collection ids the resource belongs to */
    public static function idsForResource(int $resourceId): array
    {
        $stmt = Database::pdo()->prepare('SELECT collection_id FROM collection_resources WHERE resource_id = ?');
        $stmt->execute([$resourceId]);
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN) ?: []);
    }

    /** @return array<int, array<string, mixed>> */
    public static function forResource(int $resourceId): array
    {
        $stmt = Database::pdo()->prepare('SELECT c.* FROM collections c JOIN collection_resources cr ON cr.collection_id = c.id WHERE cr.resource_id = ? ORDER BY c.name');
        $stmt->execute([$resourceId]);
        return $stmt->fetchAll() ?: [];
    }

    /** @param int[] $collectionIds */
    public static function syncResource(int $resourceId, array $collectionIds): void
    {
        $pdo = Database::pdo();
        $pdo->prepare('DELETE FROM collection_resources WHERE resource_id = ?')->execute([$resourceId]);
        $ins = $pdo->prepare('INSERT INTO collection_resources (collection_id, resource_id, sort_order) VALUES (?, ?, 0)');
        foreach (array_unique(array_filter(array_map('intval', $collectionIds))) as $cid) {
            if (self::findById($cid)) {
                $ins->execute([$cid, $resourceId]);
            }
        }
    }

    private static function uniqueSlug(string $name): string
    {
        $base = Format::slug($name) ?: 'collection';
        $slug = $base;
        $stmt = Database::pdo()->prepare('SELECT COUNT(*) FROM collections WHERE slug = ?');
        for ($i = 2; ; $i++) {
            $stmt->execute([$slug]);
            if ((int)$stmt->fetchColumn() === 0) {
                return $slug;
            }
            $slug = $base . '-' . $i;
        }
    }
}
