<?php
declare(strict_types=1);

// Lists stored files that no document uses. Add --delete to remove them. Files under a day old are left alone,
// because an upload may still be in progress.
use App\Core\Bootstrap;
use App\Core\Database;

$basePath = dirname(__DIR__);
require_once $basePath . '/app/Core/Bootstrap.php';
Bootstrap::init($basePath, false);
$pdo = Database::pdo();
$known = [
    'resources' => array_flip($pdo->query('SELECT storage_path FROM resource_files')->fetchAll(PDO::FETCH_COLUMN)),
    'thumbnails' => array_flip($pdo->query('SELECT thumbnail_path FROM resources WHERE thumbnail_path IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN)),
];
$found = 0;
foreach ($known as $folder => $used) {
    $root = $basePath . '/storage/' . $folder;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
        if (str_starts_with(basename($path), '.') || isset($used[$path]) || $file->getMTime() > time() - 86400) {
            continue;
        }
        $found++;
        echo "$folder/$path\n";
        if (in_array('--delete', $argv, true)) {
            unlink($file->getPathname());
        }
    }
}
echo "$found unused files" . (in_array('--delete', $argv, true) ? " removed.\n" : " found. Run again with --delete to remove them.\n");
