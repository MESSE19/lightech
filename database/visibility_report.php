<?php
declare(strict_types=1);

// Lists published documents that the public cannot see until someone reviews them.
use App\Core\Bootstrap;
use App\Core\Database;
use App\Models\ResourceModel;

$basePath = dirname(__DIR__);
require_once $basePath . '/app/Core/Bootstrap.php';
Bootstrap::init($basePath, false);
$rows = Database::pdo()->query("SELECT r.id, r.title, r.review_status FROM resources r WHERE r.status = 'published' AND r.deleted_at IS NULL
    AND NOT (" . ResourceModel::PUBLIC_SQL . ') ORDER BY r.title')->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as $r) {
    echo "#{$r['id']} {$r['title']} ({$r['review_status']})\n";
}
echo count($rows) . " published documents are waiting for review and hidden from the public.\n";
