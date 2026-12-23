<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Helpers\Format;
use PDO;

final class ResourceModel
{
    /** What visitors may see: published, and either reviewed by the school or an official document with its source. */
    public const PUBLIC_SQL = "r.status = 'published' AND r.deleted_at IS NULL
        AND (r.review_status IN ('validated', 'approved') OR COALESCE(r.content_basis, '') = 'official')";

    public static function publicStats(): array
    {
        $pdo = Database::pdo();
        $resources = (int)$pdo->query("SELECT COUNT(*) FROM resources r WHERE " . self::PUBLIC_SQL . "")->fetchColumn();
        $subjects = (int)$pdo->query('SELECT COUNT(*) FROM subjects WHERE is_active = 1')->fetchColumn();
        $boards = (int)$pdo->query('SELECT COUNT(*) FROM examination_boards WHERE is_active = 1')->fetchColumn();
        $downloads = (int)$pdo->query("SELECT COALESCE(SUM(download_count), 0) FROM resources WHERE deleted_at IS NULL")->fetchColumn();
        return [
            'resources' => $resources,
            'subjects' => $subjects,
            'boards' => $boards,
            'downloads' => $downloads,
        ];
    }

    public static function recent(int $limit = 6): array
    {
        return self::search(['sort' => 'recent', 'per_page' => $limit, 'page' => 1])['items'];
    }

    public static function mostDownloaded(int $limit = 6): array
    {
        return self::search(['sort' => 'downloads', 'per_page' => $limit, 'page' => 1])['items'];
    }

    public static function popularPastPapers(int $limit = 6): array
    {
        return self::search(['type' => 'past-papers', 'sort' => 'downloads', 'per_page' => $limit, 'page' => 1])['items'];
    }

    public static function search(array $filters, bool $publicOnly = true): array
    {
        $pdo = Database::pdo();
        $where = [];
        $params = [];

        if (!empty($filters['trashed'])) {
            $where[] = 'r.deleted_at IS NOT NULL';
        } else {
            $where[] = 'r.deleted_at IS NULL';
        }

        if ($publicOnly) {
            $where[] = self::PUBLIC_SQL;
        } elseif (!empty($filters['status']) && in_array($filters['status'], ['draft', 'published', 'unpublished'], true)) {
            $where[] = 'r.status = ?';
            $params[] = $filters['status'];
        }

        if (!empty($filters['board'])) {
            if (is_numeric($filters['board'])) {
                $where[] = 'r.board_id = ?';
                $params[] = (int)$filters['board'];
            } else {
                $where[] = 'b.slug = ?';
                $params[] = (string)$filters['board'];
            }
        }

        if (!empty($filters['level'])) {
            if (is_numeric($filters['level'])) {
                $where[] = 'r.level_id = ?';
                $params[] = (int)$filters['level'];
            } else {
                $where[] = 'l.slug = ?';
                $params[] = (string)$filters['level'];
            }
        }

        if (!empty($filters['subject'])) {
            if (is_numeric($filters['subject'])) {
                $where[] = 'r.subject_id = ?';
                $params[] = (int)$filters['subject'];
            } else {
                $where[] = 's.slug = ?';
                $params[] = (string)$filters['subject'];
            }
        }

        if (!empty($filters['type'])) {
            if (is_numeric($filters['type'])) {
                $where[] = 'r.resource_type_id = ?';
                $params[] = (int)$filters['type'];
            } else {
                $where[] = 'rt.slug = ?';
                $params[] = (string)$filters['type'];
            }
        }

        if (!empty($filters['year'])) {
            $where[] = 'r.exam_year = ?';
            $params[] = (int)$filters['year'];
        }

        if (!empty($filters['session'])) {
            $where[] = 'r.exam_session = ?';
            $params[] = (string)$filters['session'];
        }

        if (!empty($filters['paper'])) {
            $where[] = 'r.paper_number = ?';
            $params[] = (string)$filters['paper'];
        }

        if (!empty($filters['language'])) {
            $where[] = 'r.language = ?';
            $params[] = (string)$filters['language'];
        }

        if (!empty($filters['format'])) {
            $where[] = 'LOWER(rf.file_extension) = LOWER(?)';
            $params[] = (string)$filters['format'];
        }

        if (!empty($filters['audience']) && in_array($filters['audience'], ['learners', 'teachers'], true)) {
            $where[] = "(r.audience = ? OR r.audience = 'all')";
            $params[] = (string)$filters['audience'];
        }

        if (!empty($filters['review'])) {
            if ($filters['review'] === 'reviewed') {
                $where[] = "r.review_status IN ('validated', 'approved')";
            } elseif (in_array($filters['review'], ['unreviewed', 'proposed', 'validated', 'approved'], true)) {
                $where[] = 'r.review_status = ?';
                $params[] = (string)$filters['review'];
            }
        }

        if (!empty($filters['updated_since'])) {
            $where[] = 'r.updated_at >= ?';
            $params[] = (string)$filters['updated_since'];
        }

        if (!empty($filters['ids']) && is_array($filters['ids'])) {
            $ids = array_values(array_filter(array_map('intval', $filters['ids'])));
            $where[] = $ids ? 'r.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')' : '1 = 0';
            array_push($params, ...$ids);
        }

        if (!empty($filters['collection'])) {
            $where[] = 'EXISTS (SELECT 1 FROM collection_resources cr JOIN collections c ON c.id = cr.collection_id WHERE cr.resource_id = r.id AND c.slug = ?)';
            $params[] = (string)$filters['collection'];
        }

        $q = trim((string)($filters['q'] ?? ''));
        $relevanceExpr = '0';
        $relevanceParams = [];

        if ($q !== '') {
            $tokens = preg_split('/\s+/', $q) ?: [];
            $tokens = array_values(array_filter($tokens, static fn(string $t): bool => mb_strlen($t) >= 1));
            $tokens = array_slice($tokens, 0, 8);

            foreach ($tokens as $token) {
                $like = '%' . $token . '%';
                $where[] = "(
                    r.title LIKE ?
                    OR COALESCE(r.description, '') LIKE ?
                    OR COALESCE(r.syllabus_code, '') LIKE ?
                    OR COALESCE(r.paper_number, '') LIKE ?
                    OR COALESCE(r.paper_variant, '') LIKE ?
                    OR CAST(COALESCE(r.exam_year, '') AS CHAR) LIKE ?
                    OR s.name LIKE ?
                    OR b.short_name LIKE ?
                    OR b.name LIKE ?
                    OR l.name LIKE ?
                    OR rt.name LIKE ?
                    OR COALESCE(r.competency, '') LIKE ?
                    OR COALESCE(r.responsible_party, '') LIKE ?
                    OR COALESCE(r.author_publisher, '') LIKE ?
                    OR EXISTS (SELECT 1 FROM resource_keywords rk WHERE rk.resource_id = r.id AND rk.keyword LIKE ?)
                )";
                for ($i = 0; $i < 15; $i++) {
                    $params[] = $like;
                }
            }

            $exactLike = '%' . $q . '%';
            $relevanceExpr = '(CASE WHEN r.title LIKE ? THEN 50 ELSE 0 END + CASE WHEN COALESCE(r.syllabus_code, "") LIKE ? THEN 30 ELSE 0 END + CASE WHEN s.name LIKE ? THEN 20 ELSE 0 END)';
            $relevanceParams = [$exactLike, $exactLike, $exactLike];
        }

        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $baseFrom = "
            FROM resources r
            JOIN examination_boards b ON b.id = r.board_id
            JOIN educational_levels l ON l.id = r.level_id
            JOIN subjects s ON s.id = r.subject_id
            JOIN resource_types rt ON rt.id = r.resource_type_id
            LEFT JOIN resource_files rf ON rf.resource_id = r.id AND rf.is_primary = 1
            {$whereSql}
        ";

        $countStmt = $pdo->prepare("SELECT COUNT(*) {$baseFrom}");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $perPage = max(1, min(100, (int)($filters['per_page'] ?? 12)));
        $page = max(1, (int)($filters['page'] ?? 1));
        $totalPages = max(1, (int)ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $sort = (string)($filters['sort'] ?? ($q !== '' ? 'relevance' : 'recent'));
        $orderBy = match ($sort) {
            'downloads' => 'r.download_count DESC, r.created_at DESC',
            'title' => 'r.title ASC',
            'updated' => 'r.updated_at DESC, r.id DESC',
            'year' => 'COALESCE(r.exam_year, 0) DESC, r.created_at DESC',
            'relevance' => $q !== '' ? 'relevance_score DESC, r.download_count DESC, r.created_at DESC' : 'r.created_at DESC',
            default => 'COALESCE(r.published_at, r.created_at) DESC, r.id DESC',
        };

        $selectSql = "
            SELECT r.*,
                   b.name AS board_name, b.short_name AS board_short_name, b.slug AS board_slug,
                   l.name AS level_name, l.slug AS level_slug,
                   s.name AS subject_name, s.slug AS subject_slug, s.icon AS subject_icon,
                   rt.name AS type_name, rt.slug AS type_slug,
                   rf.id AS file_id, rf.original_filename, rf.file_extension, rf.file_size, rf.mime_type,
                   {$relevanceExpr} AS relevance_score
            {$baseFrom}
            ORDER BY {$orderBy}
            LIMIT ? OFFSET ?
        ";

        $execParams = array_merge($relevanceParams, $params, [$perPage, $offset]);
        $stmt = $pdo->prepare($selectSql);
        Database::execute($stmt, $execParams);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    public static function suggest(string $query, int $limit = 8): array
    {
        $query = trim($query);
        if (mb_strlen($query) < 2) {
            return [];
        }
        $pdo = Database::pdo();
        $like = '%' . $query . '%';
        $stmt = $pdo->prepare(
            "SELECT r.title, r.slug, r.syllabus_code, r.exam_year, b.short_name AS board_short_name, s.name AS subject_name, rt.name AS type_name
             FROM resources r
             JOIN examination_boards b ON b.id = r.board_id
             JOIN subjects s ON s.id = r.subject_id
             JOIN resource_types rt ON rt.id = r.resource_type_id
             WHERE " . self::PUBLIC_SQL . "
               AND (r.title LIKE ? OR COALESCE(r.syllabus_code, '') LIKE ? OR s.name LIKE ?)
             ORDER BY r.download_count DESC, r.created_at DESC
             LIMIT ?"
        );
        Database::execute($stmt, [$like, $like, $like, $limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function findBySlug(string $slug, bool $publicOnly = true): ?array
    {
        $pdo = Database::pdo();
        $extra = $publicOnly ? 'AND ' . self::PUBLIC_SQL : '';
        $stmt = $pdo->prepare(
            "SELECT r.*,
                    b.name AS board_name, b.short_name AS board_short_name, b.slug AS board_slug,
                    l.name AS level_name, l.slug AS level_slug,
                    s.name AS subject_name, s.slug AS subject_slug,
                    rt.name AS type_name, rt.slug AS type_slug,
                    rf.id AS file_id, rf.original_filename, rf.stored_filename, rf.storage_disk, rf.storage_path,
                    rf.mime_type, rf.file_extension, rf.file_size, rf.checksum_sha256
             FROM resources r
             JOIN examination_boards b ON b.id = r.board_id
             JOIN educational_levels l ON l.id = r.level_id
             JOIN subjects s ON s.id = r.subject_id
             JOIN resource_types rt ON rt.id = r.resource_type_id
             LEFT JOIN resource_files rf ON rf.resource_id = r.id AND rf.is_primary = 1
             WHERE r.slug = ? {$extra}
             LIMIT 1"
        );
        $stmt->execute([$slug]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function findByUuid(string $uuid, bool $publicOnly = true): ?array
    {
        $pdo = Database::pdo();
        $extra = $publicOnly ? 'AND ' . self::PUBLIC_SQL : '';
        $stmt = $pdo->prepare(
            "SELECT r.*,
                    b.short_name AS board_short_name, s.name AS subject_name,
                    rf.id AS file_id, rf.original_filename, rf.stored_filename, rf.storage_disk, rf.storage_path,
                    rf.mime_type, rf.file_extension, rf.file_size
             FROM resources r
             JOIN examination_boards b ON b.id = r.board_id
             JOIN subjects s ON s.id = r.subject_id
             LEFT JOIN resource_files rf ON rf.resource_id = r.id AND rf.is_primary = 1
             WHERE r.uuid = ? {$extra}
             LIMIT 1"
        );
        $stmt->execute([$uuid]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function findById(int $id): ?array
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            "SELECT r.*,
                    rf.id AS file_id, rf.original_filename, rf.stored_filename, rf.storage_disk, rf.storage_path,
                    rf.mime_type, rf.file_extension, rf.file_size, rf.checksum_sha256
             FROM resources r
             LEFT JOIN resource_files rf ON rf.resource_id = r.id AND rf.is_primary = 1
             WHERE r.id = ?
             LIMIT 1"
        );
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function findByChecksum(string $sha256): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT r.id, r.title, r.slug, r.deleted_at
             FROM resource_files rf
             JOIN resources r ON r.id = rf.resource_id
             WHERE rf.checksum_sha256 = ? AND r.deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute([$sha256]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function createWithFile(array $data, array $fileMeta, array $keywords = []): int
    {
        $pdo = Database::pdo();
        $uuid = Format::uuidV4();
        $slug = self::uniqueSlug($data['title']);
        $status = $data['status'] ?? 'draft';
        if ($status === 'published' && empty($data['rights_confirmed'])) {
            $status = 'draft';
        }
        $publishedAt = $status === 'published' ? date('Y-m-d H:i:s') : null;

        return Database::transaction(static function () use ($pdo, $data, $fileMeta, $keywords, $uuid, $slug, $status, $publishedAt): int {
            $stmt = $pdo->prepare(
                'INSERT INTO resources (
                    uuid, title, slug, description, board_id, level_id, subject_id, resource_type_id,
                    syllabus_code, exam_year, exam_session, paper_number, paper_variant, language,
                    author_publisher, copyright_info, license_type, rights_confirmed, thumbnail_path,
                    status, published_at, uploaded_by, created_at, updated_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $now = date('Y-m-d H:i:s');
            $stmt->execute([
                $uuid,
                $data['title'],
                $slug,
                $data['description'] ?? null,
                (int)$data['board_id'],
                (int)$data['level_id'],
                (int)$data['subject_id'],
                (int)$data['resource_type_id'],
                !empty($data['syllabus_code']) ? $data['syllabus_code'] : null,
                !empty($data['exam_year']) ? (int)$data['exam_year'] : null,
                !empty($data['exam_session']) ? $data['exam_session'] : null,
                !empty($data['paper_number']) ? $data['paper_number'] : null,
                !empty($data['paper_variant']) ? $data['paper_variant'] : null,
                !empty($data['language']) ? $data['language'] : 'English',
                !empty($data['author_publisher']) ? $data['author_publisher'] : null,
                !empty($data['copyright_info']) ? $data['copyright_info'] : null,
                !empty($data['license_type']) ? $data['license_type'] : 'Authorized Educational Use',
                !empty($data['rights_confirmed']) ? 1 : 0,
                $data['thumbnail_path'] ?? null,
                $status,
                $publishedAt,
                $data['uploaded_by'] ?? null,
                $now,
                $now,
            ]);
            $resourceId = (int)$pdo->lastInsertId();

            $fileStmt = $pdo->prepare(
                'INSERT INTO resource_files (
                    resource_id, original_filename, stored_filename, storage_disk, storage_path,
                    mime_type, file_extension, file_size, checksum_sha256, is_primary, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)'
            );
            $fileStmt->execute([
                $resourceId,
                $fileMeta['original_filename'],
                $fileMeta['stored_filename'],
                $fileMeta['storage_disk'],
                $fileMeta['storage_path'],
                $fileMeta['mime_type'],
                $fileMeta['file_extension'],
                (int)$fileMeta['file_size'],
                $fileMeta['checksum_sha256'],
                $now,
            ]);

            self::syncKeywords($resourceId, $keywords);
            return $resourceId;
        });
    }

    public static function update(int $id, array $data, array $keywords = [], ?array $newFileMeta = null): void
    {
        $pdo = Database::pdo();
        $existing = self::findById($id);
        if (!$existing) {
            return;
        }

        $status = $data['status'] ?? $existing['status'];
        $rightsConfirmed = !empty($data['rights_confirmed']) ? 1 : 0;
        if ($status === 'published' && !$rightsConfirmed) {
            $status = 'unpublished';
        }
        $publishedAt = $existing['published_at'];
        if ($status === 'published' && empty($publishedAt)) {
            $publishedAt = date('Y-m-d H:i:s');
        }

        $stmt = $pdo->prepare(
            'UPDATE resources SET
                title = ?, description = ?, board_id = ?, level_id = ?, subject_id = ?, resource_type_id = ?,
                syllabus_code = ?, exam_year = ?, exam_session = ?, paper_number = ?, paper_variant = ?,
                language = ?, author_publisher = ?, copyright_info = ?, license_type = ?, rights_confirmed = ?,
                thumbnail_path = ?, status = ?, published_at = ?, updated_at = ?
             WHERE id = ?'
        );
        $stmt->execute([
            $data['title'],
            $data['description'] ?? null,
            (int)$data['board_id'],
            (int)$data['level_id'],
            (int)$data['subject_id'],
            (int)$data['resource_type_id'],
            !empty($data['syllabus_code']) ? $data['syllabus_code'] : null,
            !empty($data['exam_year']) ? (int)$data['exam_year'] : null,
            !empty($data['exam_session']) ? $data['exam_session'] : null,
            !empty($data['paper_number']) ? $data['paper_number'] : null,
            !empty($data['paper_variant']) ? $data['paper_variant'] : null,
            !empty($data['language']) ? $data['language'] : 'English',
            !empty($data['author_publisher']) ? $data['author_publisher'] : null,
            !empty($data['copyright_info']) ? $data['copyright_info'] : null,
            !empty($data['license_type']) ? $data['license_type'] : 'Authorized Educational Use',
            $rightsConfirmed,
            $data['thumbnail_path'] ?? $existing['thumbnail_path'],
            $status,
            $publishedAt,
            date('Y-m-d H:i:s'),
            $id,
        ]);

        if ($newFileMeta !== null) {
            $pdo->prepare('UPDATE resource_files SET is_primary = 0 WHERE resource_id = ?')->execute([$id]);
            $fileStmt = $pdo->prepare(
                'INSERT INTO resource_files (
                    resource_id, original_filename, stored_filename, storage_disk, storage_path,
                    mime_type, file_extension, file_size, checksum_sha256, is_primary, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)'
            );
            $fileStmt->execute([
                $id,
                $newFileMeta['original_filename'],
                $newFileMeta['stored_filename'],
                $newFileMeta['storage_disk'],
                $newFileMeta['storage_path'],
                $newFileMeta['mime_type'],
                $newFileMeta['file_extension'],
                (int)$newFileMeta['file_size'],
                $newFileMeta['checksum_sha256'],
                date('Y-m-d H:i:s'),
            ]);
        }

        self::syncKeywords($id, $keywords);
    }

    public static function syncKeywords(int $resourceId, array $keywords): void
    {
        $pdo = Database::pdo();
        $pdo->prepare('DELETE FROM resource_keywords WHERE resource_id = ?')->execute([$resourceId]);
        $ins = $pdo->prepare('INSERT INTO resource_keywords (resource_id, keyword) VALUES (?, ?)');
        $seen = [];
        foreach ($keywords as $kw) {
            $kw = trim((string)$kw);
            $lower = mb_strtolower($kw);
            if ($kw !== '' && !isset($seen[$lower])) {
                $seen[$lower] = true;
                $ins->execute([$resourceId, mb_substr($kw, 0, 80)]);
            }
        }
    }

    public static function keywordsFor(int $resourceId): array
    {
        $stmt = Database::pdo()->prepare('SELECT keyword FROM resource_keywords WHERE resource_id = ? ORDER BY id ASC');
        $stmt->execute([$resourceId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public static function linkRelated(int $resourceId, int $relatedId, string $relationType = 'companion'): void
    {
        if ($resourceId === $relatedId || $resourceId <= 0 || $relatedId <= 0) {
            return;
        }
        $pdo = Database::pdo();
        $check = $pdo->prepare('SELECT id FROM related_resources WHERE resource_id = ? AND related_resource_id = ?');
        $check->execute([$resourceId, $relatedId]);
        if (!$check->fetchColumn()) {
            $ins = $pdo->prepare('INSERT INTO related_resources (resource_id, related_resource_id, relation_type) VALUES (?, ?, ?)');
            $ins->execute([$resourceId, $relatedId, $relationType]);
        }

        $reverseType = match ($relationType) {
            'marking_scheme' => 'question_paper',
            'question_paper' => 'marking_scheme',
            default => $relationType,
        };
        $check->execute([$relatedId, $resourceId]);
        if (!$check->fetchColumn()) {
            $ins = $pdo->prepare('INSERT INTO related_resources (resource_id, related_resource_id, relation_type) VALUES (?, ?, ?)');
            $ins->execute([$relatedId, $resourceId, $reverseType]);
        }
    }

    public static function linkedResources(int $resourceId): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT rr.relation_type, r.id, r.title, r.slug, r.uuid, r.exam_year, r.paper_number,
                    rt.name AS type_name, rf.file_extension, rf.file_size
             FROM related_resources rr
             JOIN resources r ON r.id = rr.related_resource_id
             JOIN resource_types rt ON rt.id = r.resource_type_id
             LEFT JOIN resource_files rf ON rf.resource_id = r.id AND rf.is_primary = 1
             WHERE rr.resource_id = ? AND " . self::PUBLIC_SQL . "
             ORDER BY r.title ASC"
        );
        $stmt->execute([$resourceId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function similarResources(array $resource, int $limit = 4): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT r.*, b.short_name AS board_short_name, l.name AS level_name, s.name AS subject_name,
                    rt.name AS type_name, rf.file_extension, rf.file_size
             FROM resources r
             JOIN examination_boards b ON b.id = r.board_id
             JOIN educational_levels l ON l.id = r.level_id
             JOIN subjects s ON s.id = r.subject_id
             JOIN resource_types rt ON rt.id = r.resource_type_id
             LEFT JOIN resource_files rf ON rf.resource_id = r.id AND rf.is_primary = 1
             WHERE " . self::PUBLIC_SQL . "
               AND r.id != ? AND r.subject_id = ?
             ORDER BY (r.board_id = ?) DESC, r.download_count DESC
             LIMIT ?"
        );
        Database::execute($stmt, [(int)$resource['id'], (int)$resource['subject_id'], (int)$resource['board_id'], $limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function setStatus(int $id, string $status): void
    {
        $pdo = Database::pdo();
        if ($status === 'published') {
            $stmt = $pdo->prepare("UPDATE resources SET status = 'published', published_at = COALESCE(published_at, ?), updated_at = ? WHERE id = ? AND rights_confirmed = 1");
            $now = date('Y-m-d H:i:s');
            $stmt->execute([$now, $now, $id]);
        } else {
            $stmt = $pdo->prepare('UPDATE resources SET status = ?, updated_at = ? WHERE id = ?');
            $stmt->execute([$status, date('Y-m-d H:i:s'), $id]);
        }
    }

    public static function softDelete(int $id): void
    {
        $stmt = Database::pdo()->prepare('UPDATE resources SET deleted_at = ?, updated_at = ? WHERE id = ?');
        $now = date('Y-m-d H:i:s');
        $stmt->execute([$now, $now, $id]);
    }

    public static function restore(int $id): void
    {
        $stmt = Database::pdo()->prepare('UPDATE resources SET deleted_at = NULL, updated_at = ? WHERE id = ?');
        $stmt->execute([date('Y-m-d H:i:s'), $id]);
    }

    public static function unlinkRelated(int $resourceId, int $relatedId): void
    {
        $stmt = Database::pdo()->prepare(
            'DELETE FROM related_resources
             WHERE (resource_id = ? AND related_resource_id = ?)
                OR (resource_id = ? AND related_resource_id = ?)'
        );
        $stmt->execute([$resourceId, $relatedId, $relatedId, $resourceId]);
    }

    public static function purge(int $id): array
    {
        $pdo = Database::pdo();
        $row = self::findById($id);
        $days = max(0, (int)\App\Services\SettingsService::get('trash_retention_days', '30'));
        if (!$row || empty($row['deleted_at'])) {
            throw new \RuntimeException('Move the document to the trash first.');
        }
        if (strtotime((string)$row['deleted_at']) > time() - $days * 86400) {
            throw new \RuntimeException("Documents stay in the trash for {$days} days before they can be deleted forever.");
        }
        $open = $pdo->prepare("SELECT COUNT(*) FROM resource_reports WHERE resource_id = ? AND status IN ('open', 'investigating')");
        $open->execute([$id]);
        if ((int)$open->fetchColumn() > 0) {
            throw new \RuntimeException('Close the open reports about this document first.');
        }
        $resStmt = $pdo->prepare('SELECT thumbnail_path FROM resources WHERE id = ?');
        $resStmt->execute([$id]);
        $thumb = $resStmt->fetchColumn() ?: null;

        $fileStmt = $pdo->prepare('SELECT storage_path FROM resource_files WHERE resource_id = ?');
        $fileStmt->execute([$id]);
        $files = $fileStmt->fetchAll(PDO::FETCH_COLUMN);

        $pdo->prepare('DELETE FROM resources WHERE id = ?')->execute([$id]);

        return [
            'files' => is_array($files) ? $files : [],
            'thumbnail' => is_string($thumb) && $thumb !== '' ? $thumb : null,
        ];
    }

    public const AUTO_COVER_PREFIX = 'auto-';

    public static function setThumbnail(int $id, ?string $path): void
    {
        $stmt = Database::pdo()->prepare('UPDATE resources SET thumbnail_path = ?, updated_at = ? WHERE id = ?');
        $stmt->execute([$path, date('Y-m-d H:i:s'), $id]);
    }

    /** Bulk uploads can share one cover, so check before deleting it. */
    public static function thumbnailInUse(string $path): bool
    {
        $stmt = Database::pdo()->prepare('SELECT COUNT(*) FROM resources WHERE thumbnail_path = ?');
        $stmt->execute([$path]);
        return (int)$stmt->fetchColumn() > 0;
    }

    public static function hasAutoCover(?string $thumbnailPath): bool
    {
        return is_string($thumbnailPath) && str_starts_with($thumbnailPath, self::AUTO_COVER_PREFIX);
    }

    public static function incrementViews(int $id): void
    {
        $stmt = Database::pdo()->prepare('UPDATE resources SET view_count = view_count + 1 WHERE id = ?');
        $stmt->execute([$id]);
    }

    public static function distinctFilterValues(): array
    {
        $pdo = Database::pdo();
        $years = $pdo->query("SELECT DISTINCT exam_year FROM resources r WHERE " . self::PUBLIC_SQL . " AND exam_year IS NOT NULL ORDER BY exam_year DESC")->fetchAll(PDO::FETCH_COLUMN);
        $sessions = $pdo->query("SELECT DISTINCT exam_session FROM resources r WHERE " . self::PUBLIC_SQL . " AND exam_session IS NOT NULL AND exam_session != '' ORDER BY exam_session ASC")->fetchAll(PDO::FETCH_COLUMN);
        $papers = $pdo->query("SELECT DISTINCT paper_number FROM resources r WHERE " . self::PUBLIC_SQL . " AND paper_number IS NOT NULL AND paper_number != '' ORDER BY paper_number ASC")->fetchAll(PDO::FETCH_COLUMN);
        $languages = $pdo->query("SELECT DISTINCT language FROM resources r WHERE " . self::PUBLIC_SQL . " AND language IS NOT NULL ORDER BY language ASC")->fetchAll(PDO::FETCH_COLUMN);
        $formats = $pdo->query("SELECT DISTINCT LOWER(rf.file_extension) FROM resource_files rf JOIN resources r ON r.id = rf.resource_id WHERE " . self::PUBLIC_SQL . " AND rf.is_primary = 1 ORDER BY 1 ASC")->fetchAll(PDO::FETCH_COLUMN);

        return compact('years', 'sessions', 'papers', 'languages', 'formats');
    }

    public static function allForSitemap(): array
    {
        return Database::pdo()->query(
            "SELECT slug, updated_at FROM resources r WHERE " . self::PUBLIC_SQL . " ORDER BY updated_at DESC LIMIT 5000"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function uniqueSlug(string $title): string
    {
        $base = Format::slug($title);
        $slug = $base;
        $i = 2;
        $stmt = Database::pdo()->prepare('SELECT id FROM resources WHERE slug = ?');
        while (true) {
            $stmt->execute([$slug]);
            if (!$stmt->fetchColumn()) {
                return $slug;
            }
            $slug = $base . '-' . $i++;
        }
    }
}
