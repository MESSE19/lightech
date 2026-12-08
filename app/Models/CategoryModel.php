<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Helpers\Format;
use PDO;

final class CategoryModel
{
    public static function boards(bool $onlyActive = true): array
    {
        $pdo = Database::pdo();
        $where = $onlyActive ? 'WHERE b.is_active = 1' : '';
        $sql = "SELECT b.*,
                    (SELECT COUNT(*) FROM resources r WHERE r.board_id = b.id AND r.status = 'published' AND r.deleted_at IS NULL) AS resource_count,
                    (SELECT COUNT(*) FROM educational_levels l WHERE l.board_id = b.id AND l.is_active = 1) AS level_count
                FROM examination_boards b
                {$where}
                ORDER BY b.sort_order ASC, b.name ASC";
        return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function findBoardBySlug(string $slug): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM examination_boards WHERE slug = ? LIMIT 1');
        $stmt->execute([$slug]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function findBoardById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM examination_boards WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function saveBoard(?int $id, array $data): int
    {
        $pdo = Database::pdo();
        $slug = Format::slug($data['slug'] ?: $data['short_name'] ?: $data['name']);
        if ($id) {
            $stmt = $pdo->prepare('UPDATE examination_boards SET name = ?, short_name = ?, slug = ?, description = ?, sort_order = ?, is_active = ?, updated_at = ? WHERE id = ?');
            $stmt->execute([$data['name'], $data['short_name'], $slug, $data['description'], (int)$data['sort_order'], (int)$data['is_active'], date('Y-m-d H:i:s'), $id]);
            return $id;
        }
        $stmt = $pdo->prepare('INSERT INTO examination_boards (name, short_name, slug, description, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute([$data['name'], $data['short_name'], $slug, $data['description'], (int)$data['sort_order'], (int)$data['is_active']]);
        return (int)$pdo->lastInsertId();
    }

    public static function deleteBoard(int $id): void
    {
        $stmt = Database::pdo()->prepare('DELETE FROM examination_boards WHERE id = ?');
        $stmt->execute([$id]);
    }

    public static function levels(?int $boardId = null, bool $onlyActive = true): array
    {
        $pdo = Database::pdo();
        $conds = [];
        $params = [];
        if ($onlyActive) {
            $conds[] = 'l.is_active = 1';
        }
        if ($boardId !== null) {
            $conds[] = 'l.board_id = ?';
            $params[] = $boardId;
        }
        $where = $conds ? 'WHERE ' . implode(' AND ', $conds) : '';
        $sql = "SELECT l.*, b.short_name AS board_short_name, b.slug AS board_slug,
                    (SELECT COUNT(*) FROM resources r WHERE r.level_id = l.id AND r.status = 'published' AND r.deleted_at IS NULL) AS resource_count
                FROM educational_levels l
                JOIN examination_boards b ON b.id = l.board_id
                {$where}
                ORDER BY b.sort_order ASC, l.sort_order ASC, l.name ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function findLevelBySlug(int $boardId, string $slug): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM educational_levels WHERE board_id = ? AND slug = ? LIMIT 1');
        $stmt->execute([$boardId, $slug]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function saveLevel(?int $id, array $data): int
    {
        $pdo = Database::pdo();
        $slug = Format::slug($data['slug'] ?: $data['name']);
        if ($id) {
            $stmt = $pdo->prepare('UPDATE educational_levels SET board_id = ?, name = ?, slug = ?, category_group = ?, description = ?, sort_order = ?, is_active = ?, updated_at = ? WHERE id = ?');
            $stmt->execute([(int)$data['board_id'], $data['name'], $slug, $data['category_group'], $data['description'], (int)$data['sort_order'], (int)$data['is_active'], date('Y-m-d H:i:s'), $id]);
            return $id;
        }
        $stmt = $pdo->prepare('INSERT INTO educational_levels (board_id, name, slug, category_group, description, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([(int)$data['board_id'], $data['name'], $slug, $data['category_group'], $data['description'], (int)$data['sort_order'], (int)$data['is_active']]);
        return (int)$pdo->lastInsertId();
    }

    public static function deleteLevel(int $id): void
    {
        $stmt = Database::pdo()->prepare('DELETE FROM educational_levels WHERE id = ?');
        $stmt->execute([$id]);
    }

    public static function subjects(bool $onlyActive = true): array
    {
        $pdo = Database::pdo();
        $where = $onlyActive ? 'WHERE s.is_active = 1' : '';
        $sql = "SELECT s.*,
                    (SELECT COUNT(*) FROM resources r WHERE r.subject_id = s.id AND r.status = 'published' AND r.deleted_at IS NULL) AS resource_count
                FROM subjects s
                {$where}
                ORDER BY s.name ASC";
        return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function findSubjectBySlug(string $slug): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM subjects WHERE slug = ? LIMIT 1');
        $stmt->execute([$slug]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function findSubjectById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM subjects WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function subjectLevelIds(int $subjectId): array
    {
        $stmt = Database::pdo()->prepare('SELECT level_id FROM subject_levels WHERE subject_id = ?');
        $stmt->execute([$subjectId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    public static function saveSubject(?int $id, array $data, array $levelIds = []): int
    {
        $pdo = Database::pdo();
        $slug = Format::slug($data['slug'] ?: $data['name']);
        if ($id) {
            $stmt = $pdo->prepare('UPDATE subjects SET name = ?, slug = ?, code = ?, description = ?, icon = ?, is_active = ?, updated_at = ? WHERE id = ?');
            $stmt->execute([$data['name'], $slug, $data['code'], $data['description'], $data['icon'] ?: 'book-open', (int)$data['is_active'], date('Y-m-d H:i:s'), $id]);
        } else {
            $stmt = $pdo->prepare('INSERT INTO subjects (name, slug, code, description, icon, is_active) VALUES (?, ?, ?, ?, ?, ?)');
            $stmt->execute([$data['name'], $slug, $data['code'], $data['description'], $data['icon'] ?: 'book-open', (int)$data['is_active']]);
            $id = (int)$pdo->lastInsertId();
        }

        if (isset($data['_sync_levels']) && $data['_sync_levels'] === true) {
            $pdo->prepare('DELETE FROM subject_levels WHERE subject_id = ?')->execute([$id]);
            if ($levelIds) {
                $getBoard = $pdo->prepare('SELECT board_id FROM educational_levels WHERE id = ?');
                $ins = $pdo->prepare('INSERT INTO subject_levels (subject_id, level_id, board_id) VALUES (?, ?, ?)');
                foreach ($levelIds as $lid) {
                    $lid = (int)$lid;
                    $getBoard->execute([$lid]);
                    $bid = $getBoard->fetchColumn();
                    if ($bid) {
                        $ins->execute([$id, $lid, (int)$bid]);
                    }
                }
            }
        }
        return $id;
    }

    public static function deleteSubject(int $id): void
    {
        $stmt = Database::pdo()->prepare('DELETE FROM subjects WHERE id = ?');
        $stmt->execute([$id]);
    }

    public static function resourceTypes(bool $onlyActive = true): array
    {
        $pdo = Database::pdo();
        $where = $onlyActive ? 'WHERE rt.is_active = 1' : '';
        $sql = "SELECT rt.*,
                    (SELECT COUNT(*) FROM resources r WHERE r.resource_type_id = rt.id AND r.status = 'published' AND r.deleted_at IS NULL) AS resource_count
                FROM resource_types rt
                {$where}
                ORDER BY rt.sort_order ASC, rt.name ASC";
        return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function findTypeBySlug(string $slug): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM resource_types WHERE slug = ? LIMIT 1');
        $stmt->execute([$slug]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function saveResourceType(?int $id, array $data): int
    {
        $pdo = Database::pdo();
        $slug = Format::slug($data['slug'] ?: $data['name']);
        if ($id) {
            $stmt = $pdo->prepare('UPDATE resource_types SET name = ?, slug = ?, description = ?, icon = ?, sort_order = ?, is_active = ? WHERE id = ?');
            $stmt->execute([$data['name'], $slug, $data['description'], $data['icon'] ?: 'file-text', (int)$data['sort_order'], (int)$data['is_active'], $id]);
            return $id;
        }
        $stmt = $pdo->prepare('INSERT INTO resource_types (name, slug, description, icon, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute([$data['name'], $slug, $data['description'], $data['icon'] ?: 'file-text', (int)$data['sort_order'], (int)$data['is_active']]);
        return (int)$pdo->lastInsertId();
    }

    public static function deleteResourceType(int $id): void
    {
        $stmt = Database::pdo()->prepare('DELETE FROM resource_types WHERE id = ?');
        $stmt->execute([$id]);
    }
}
