<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Editorial governance for resources: provenance fields, the review workflow and version history.
 */
final class GovernanceModel
{
    /** Review workflow, in order. A document must be at least "proposed" before it can be published. */
    public const REVIEW_STATUSES = [
        'unreviewed' => 'Not yet reviewed',
        'proposed' => 'Under review',
        'validated' => 'Validated',
        'approved' => 'Officially approved',
    ];

    public const REVIEW_HELP = [
        'unreviewed' => 'Nobody has checked this document yet. Use it with care.',
        'proposed' => 'Submitted for review. A subject specialist is checking it against the curriculum.',
        'validated' => 'Checked by a subject specialist for accuracy and curriculum alignment.',
        'approved' => 'Validated and formally approved for use by the responsible department.',
    ];

    public const AUDIENCES = [
        'all' => 'Learners and teachers',
        'learners' => 'Learners',
        'teachers' => 'Teachers',
    ];

    /** Distinguishes official requirements from established methods and new proposals. */
    public const CONTENT_BASIS = [
        'official' => 'Official requirement',
        'established' => 'Established methodology',
        'innovation' => 'Proposed school innovation',
    ];

    public const CONTENT_BASIS_HELP = [
        'official' => 'Issued by, or reproduces requirements of, the examination board or ministry.',
        'established' => 'Based on widely used, proven teaching and assessment practice.',
        'innovation' => 'A new approach proposed by teachers. Not an official requirement.',
    ];

    public const PUBLISHABLE_REVIEW = ['proposed', 'validated', 'approved'];

    public static function reviewLabel(?string $status): string
    {
        return self::REVIEW_STATUSES[$status ?? 'unreviewed'] ?? self::REVIEW_STATUSES['unreviewed'];
    }

    public static function canPublish(?string $reviewStatus): bool
    {
        return in_array($reviewStatus ?? 'unreviewed', self::PUBLISHABLE_REVIEW, true);
    }

    /**
     * Normalises governance input from an admin form.
     *
     * @return array<string, string|null>
     */
    public static function fromInput(callable $post, ?array $existing = null): array
    {
        $clean = static fn($v, int $max = 255): ?string => ($v = trim((string)$v)) === '' ? null : mb_substr($v, 0, $max);
        $review = (string)$post('review_status', $existing['review_status'] ?? 'unreviewed');
        if (!isset(self::REVIEW_STATUSES[$review])) {
            $review = 'unreviewed';
        }
        $audience = (string)$post('audience', $existing['audience'] ?? 'all');
        if (!isset(self::AUDIENCES[$audience])) {
            $audience = 'all';
        }
        $basis = (string)$post('content_basis', $existing['content_basis'] ?? '');
        if (!isset(self::CONTENT_BASIS[$basis])) {
            $basis = null;
        }
        $reviewedAt = trim((string)$post('last_reviewed_at', ''));
        if ($reviewedAt !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $reviewedAt)) {
            $reviewedAt = '';
        }
        $version = $clean($post('version_label', $existing['version_label'] ?? '1.0'), 20) ?? '1.0';

        return [
            'audience' => $audience,
            'competency' => $clean($post('competency', '')),
            'curriculum_alignment' => $clean($post('curriculum_alignment', '')),
            'responsible_party' => $clean($post('responsible_party', '')),
            'version_label' => $version,
            'review_status' => $review,
            'reviewed_by' => $clean($post('reviewed_by', '')),
            'last_reviewed_at' => $reviewedAt !== '' ? $reviewedAt : null,
            'content_basis' => $basis,
            'evidence_notes' => $clean($post('evidence_notes', ''), 4000),
            'source_references' => $clean($post('source_references', ''), 4000),
        ];
    }

    public static function save(int $resourceId, array $g): void
    {
        // Moving a document to validated/approved without a date stamps today's date.
        if (in_array($g['review_status'], ['validated', 'approved'], true) && empty($g['last_reviewed_at'])) {
            $g['last_reviewed_at'] = date('Y-m-d');
        }
        $stmt = Database::pdo()->prepare(
            'UPDATE resources SET audience = ?, competency = ?, curriculum_alignment = ?, responsible_party = ?,
                version_label = ?, review_status = ?, reviewed_by = ?, last_reviewed_at = ?, content_basis = ?,
                evidence_notes = ?, source_references = ?, updated_at = ?
             WHERE id = ?'
        );
        $stmt->execute([
            $g['audience'], $g['competency'], $g['curriculum_alignment'], $g['responsible_party'],
            $g['version_label'], $g['review_status'], $g['reviewed_by'], $g['last_reviewed_at'], $g['content_basis'],
            $g['evidence_notes'], $g['source_references'], date('Y-m-d H:i:s'), $resourceId,
        ]);
    }

    public static function recordVersion(int $resourceId, string $label, ?string $notes, ?int $fileId, ?int $adminId): void
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO resource_versions (resource_id, version_label, change_notes, file_id, recorded_by, created_at) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$resourceId, $label, $notes !== null && trim($notes) !== '' ? trim($notes) : null, $fileId, $adminId, date('Y-m-d H:i:s')]);
    }

    /** @return array<int, array<string, mixed>> newest first */
    public static function versions(int $resourceId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT v.*, a.full_name AS recorded_by_name FROM resource_versions v
             LEFT JOIN administrators a ON a.id = v.recorded_by
             WHERE v.resource_id = ? ORDER BY v.created_at DESC, v.id DESC'
        );
        $stmt->execute([$resourceId]);
        return $stmt->fetchAll() ?: [];
    }

    public static function primaryFileId(int $resourceId): ?int
    {
        $stmt = Database::pdo()->prepare('SELECT id FROM resource_files WHERE resource_id = ? AND is_primary = 1 ORDER BY id DESC LIMIT 1');
        $stmt->execute([$resourceId]);
        $id = $stmt->fetchColumn();
        return $id ? (int)$id : null;
    }

    /** Suggests the next version number: 1.0 → 1.1, 2.3 → 2.4, anything else gets " (rev)". */
    public static function nextVersion(string $current): string
    {
        if (preg_match('/^(\d+)\.(\d+)$/', trim($current), $m)) {
            return $m[1] . '.' . ((int)$m[2] + 1);
        }
        return trim($current) . '.1';
    }
}
