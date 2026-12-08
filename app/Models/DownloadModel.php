<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class DownloadModel
{
    public static function record(int $resourceId, int $fileId, string $ip, string $userAgent, string $referer, int $bytesSent): void
    {
        $pdo = Database::pdo();
        $ipHash = hash('sha256', $ip . '|' . ($_SERVER['HTTP_HOST'] ?? 'lyt'));

        $stmt = $pdo->prepare(
            'INSERT INTO downloads (resource_id, file_id, ip_hash, user_agent, referer, bytes_sent, is_complete, downloaded_at)
             VALUES (?, ?, ?, ?, ?, ?, 1, ?)'
        );
        $stmt->execute([
            $resourceId,
            $fileId,
            $ipHash,
            mb_substr($userAgent, 0, 255),
            mb_substr($referer, 0, 255),
            $bytesSent,
            date('Y-m-d H:i:s'),
        ]);

        $upd = $pdo->prepare('UPDATE resources SET download_count = download_count + 1 WHERE id = ?');
        $upd->execute([$resourceId]);
    }

    public static function dashboardMetrics(): array
    {
        $pdo = Database::pdo();
        $todayStart = date('Y-m-d 00:00:00');
        $monthStart = date('Y-m-01 00:00:00');

        $published = (int)$pdo->query("SELECT COUNT(*) FROM resources WHERE status = 'published' AND deleted_at IS NULL")->fetchColumn();
        $unpublished = (int)$pdo->query("SELECT COUNT(*) FROM resources WHERE status != 'published' AND deleted_at IS NULL")->fetchColumn();
        $trashed = (int)$pdo->query('SELECT COUNT(*) FROM resources WHERE deleted_at IS NOT NULL')->fetchColumn();
        $totalDownloads = (int)$pdo->query('SELECT COALESCE(SUM(download_count), 0) FROM resources WHERE deleted_at IS NULL')->fetchColumn();

        $stmtToday = $pdo->prepare('SELECT COUNT(*) FROM downloads WHERE downloaded_at >= ?');
        $stmtToday->execute([$todayStart]);
        $downloadsToday = (int)$stmtToday->fetchColumn();

        $stmtMonth = $pdo->prepare('SELECT COUNT(*) FROM downloads WHERE downloaded_at >= ?');
        $stmtMonth->execute([$monthStart]);
        $monthlyDownloads = (int)$stmtMonth->fetchColumn();

        $pendingRequests = (int)$pdo->query("SELECT COUNT(*) FROM resource_requests WHERE status IN ('pending', 'in_progress')")->fetchColumn();
        $openReports = (int)$pdo->query("SELECT COUNT(*) FROM resource_reports WHERE status IN ('open', 'investigating')")->fetchColumn();

        return compact(
            'published',
            'unpublished',
            'trashed',
            'totalDownloads',
            'downloadsToday',
            'monthlyDownloads',
            'pendingRequests',
            'openReports'
        );
    }

    public static function dailyTrend(int $days = 14): array
    {
        $pdo = Database::pdo();
        $since = date('Y-m-d 00:00:00', strtotime("-{$days} days"));
        $stmt = $pdo->prepare(
            "SELECT DATE(downloaded_at) AS day_date, COUNT(*) AS cnt
             FROM downloads
             WHERE downloaded_at >= ?
             GROUP BY DATE(downloaded_at)
             ORDER BY day_date ASC"
        );
        $stmt->execute([$since]);
        $rows = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

        $series = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-{$i} days"));
            $series[] = [
                'date' => $d,
                'label' => date('d M', strtotime($d)),
                'count' => (int)($rows[$d] ?? 0),
            ];
        }
        return $series;
    }

    public static function topSubjects(int $limit = 8): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT s.name, COALESCE(SUM(r.download_count), 0) AS total_downloads, COUNT(r.id) AS resource_count
             FROM subjects s
             LEFT JOIN resources r ON r.subject_id = s.id AND r.deleted_at IS NULL
             GROUP BY s.id, s.name
             HAVING resource_count > 0 OR total_downloads > 0
             ORDER BY total_downloads DESC, resource_count DESC
             LIMIT ?"
        );
        Database::execute($stmt, [$limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function boardStats(): array
    {
        return Database::pdo()->query(
            "SELECT b.short_name, b.name,
                    COUNT(r.id) AS resource_count,
                    COALESCE(SUM(r.download_count), 0) AS total_downloads
             FROM examination_boards b
             LEFT JOIN resources r ON r.board_id = b.id AND r.deleted_at IS NULL
             GROUP BY b.id, b.short_name, b.name
             ORDER BY b.sort_order ASC"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function recentDownloads(int $limit = 20): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT d.downloaded_at, d.bytes_sent, r.title, r.slug, rf.file_extension
             FROM downloads d
             JOIN resources r ON r.id = d.resource_id
             JOIN resource_files rf ON rf.id = d.file_id
             ORDER BY d.downloaded_at DESC
             LIMIT ?"
        );
        Database::execute($stmt, [$limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
