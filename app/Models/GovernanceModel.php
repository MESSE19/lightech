<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Services\AuthService;
use RuntimeException;

final class GovernanceModel
{
    public const REVIEW_STATUSES = [
        'unreviewed' => 'Not yet reviewed',
        'proposed' => 'Under review',
        'validated' => 'Validated',
        'approved' => 'Officially approved by the school',
    ];

    public const REVIEW_HELP = [
        'unreviewed' => 'Nobody has checked this document yet. Use it with care.',
        'proposed' => 'Submitted for review. A subject specialist is checking it against the curriculum. The public cannot see it yet.',
        'validated' => 'Checked by a subject specialist for accuracy and curriculum alignment.',
        'approved' => 'Validated and formally approved for use by the responsible department. This is a school decision, not an approval by an exam board.',
    ];

    public const AUDIENCES = [
        'all' => 'Learners and teachers',
        'learners' => 'Learners',
        'teachers' => 'Teachers',
    ];

    public const CONTENT_BASIS = [
        'official' => 'Official requirement',
        'established' => 'Established methodology',
        'innovation' => 'Proposed internal school material',
    ];

    public const CONTENT_BASIS_HELP = [
        'official' => 'Issued by, or reproduces requirements of, the examination board or ministry.',
        'established' => 'Based on widely used, proven teaching and assessment practice.',
        'innovation' => 'A new approach proposed by teachers. Not an official requirement.',
    ];

    public const PUBLISHABLE_REVIEW = ['validated', 'approved'];

    /** Who issued the document, in words nobody can mistake for an exam board's approval. */
    public static function origin(array $r): string
    {
        if (($r['content_basis'] ?? '') === 'official') {
            return 'Official document';
        }
        return ($r['content_basis'] ?? '') === 'innovation' ? 'Proposed internal school material' : 'School or publisher material';
    }

    public static function reviewLabel(?string $status): string
    {
        return self::REVIEW_STATUSES[$status ?? 'unreviewed'] ?? self::REVIEW_STATUSES['unreviewed'];
    }

    public static function canPublish(?string $reviewStatus, ?string $basis = null): bool
    {
        return $basis === 'official' || in_array($reviewStatus ?? 'unreviewed', self::PUBLISHABLE_REVIEW, true);
    }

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

    /**
     * Apply the review rules to submitted values. The reviewer is always the signed-in person, never typed text.
     * Changing the content of a reviewed document sends it back to review unless a reviewer makes the change.
     */
    public static function review(array $g, ?array $old, bool $fileChanged): array
    {
        $user = AuthService::user() ?? [];
        $was = (string)($old['review_status'] ?? 'unreviewed');
        $want = $g['review_status'];
        $need = ['validated' => 'resources.review', 'approved' => 'resources.approve'][$want] ?? null;
        if ($g['content_basis'] === 'official') {
            if (empty($g['source_references'])) {
                throw new RuntimeException('Name the official source before marking a document as an official requirement.');
            }
            if (($old['content_basis'] ?? '') !== 'official' && !AuthService::can('resources.review')) {
                throw new RuntimeException('Only a reviewer can mark a document as an official requirement.');
            }
        }
        $changed = $fileChanged || ($old && (($old['content_basis'] ?? null) ?: null) !== $g['content_basis']);
        if ($want === $was && !$changed) {
            $g['reviewed_by'] = $old['reviewed_by'] ?? null;
            $g['last_reviewed_at'] = $old['last_reviewed_at'] ?? null;
            return $g;
        }
        if ($need !== null && !AuthService::can($need)) {
            if ($want !== $was) {
                throw new RuntimeException('Your account cannot set the review status to "' . self::REVIEW_STATUSES[$want] . '".');
            }
            $want = 'proposed';
            $need = null;
        }
        if ($need !== null && !AuthService::can('*') && (!$old || (int)($old['uploaded_by'] ?? 0) === (int)($user['id'] ?? 0))) {
            throw new RuntimeException('Someone other than the person who uploaded a document must review it.');
        }
        $g['review_status'] = $want;
        $g['reviewed_by'] = $need !== null ? $user['full_name'] . ', ' . $user['role_display_name'] : null;
        $g['last_reviewed_at'] = $need !== null ? date('Y-m-d') : null;
        return $g;
    }

    public static function save(int $resourceId, array $g): void
    {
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

    public static function nextVersion(string $current): string
    {
        if (preg_match('/^(\d+)\.(\d+)$/', trim($current), $m)) {
            return $m[1] . '.' . ((int)$m[2] + 1);
        }
        return trim($current) . '.1';
    }
}
