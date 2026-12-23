<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;

/** Limits how often one visitor can use the public forms. A classroom often shares one address, so the limit is per hour. */
final class FormGuard
{
    public const PER_HOUR = 10;

    public static function check(Request $request, string $form): void
    {
        $pdo = Database::pdo();
        $hash = hash_hmac('sha256', $request->ip(), 'library-forms');
        $count = $pdo->prepare('SELECT COUNT(*) FROM form_submissions WHERE ip_hash = ? AND created_at >= ?');
        $count->execute([$hash, date('Y-m-d H:i:s', time() - 3600)]);
        if ((int)$count->fetchColumn() >= self::PER_HOUR) {
            header('Retry-After: 3600');
            Response::html(View::render('errors/429', ['pageTitle' => 'Too many messages — LightYearTech Library']), 429);
        }
        $pdo->prepare('INSERT INTO form_submissions (form, ip_hash, created_at) VALUES (?, ?, ?)')->execute([$form, $hash, date('Y-m-d H:i:s')]);
        $pdo->prepare('DELETE FROM form_submissions WHERE created_at < ?')->execute([date('Y-m-d H:i:s', time() - 7 * 86400)]);
    }
}
