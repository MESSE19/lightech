<?php
declare(strict_types=1);

// Splits the single "manage documents" permission, adds the public form limit and the deployment record,
// and corrects a misspelt title.
return static function (PDO $pdo, string $driver): void {
    $id = $driver === 'sqlite' ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY';
    $end = $driver === 'sqlite' ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $pdo->exec("CREATE TABLE IF NOT EXISTS form_submissions (id $id, form VARCHAR(40) NOT NULL, ip_hash CHAR(64) NOT NULL, created_at DATETIME NOT NULL)$end");
    $pdo->exec("CREATE TABLE IF NOT EXISTS deployments (id $id, version VARCHAR(80) NOT NULL, migrations TEXT NULL, created_at DATETIME NOT NULL)$end");
    $exists = $driver === 'sqlite'
        ? $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'index' AND name = 'idx_forms_ip'")->fetchColumn()
        : $pdo->query("SHOW INDEX FROM form_submissions WHERE Key_name = 'idx_forms_ip'")->fetch();
    if (!$exists) {
        $pdo->exec('CREATE INDEX idx_forms_ip ON form_submissions (ip_hash, created_at)');
    }

    $full = ['resources.upload', 'resources.edit', 'resources.review', 'resources.approve', 'resources.publish', 'resources.delete', 'resources.restore'];
    $save = $pdo->prepare('UPDATE admin_roles SET permissions_json = ? WHERE id = ?');
    foreach ($pdo->query('SELECT id, permissions_json FROM admin_roles')->fetchAll(PDO::FETCH_ASSOC) as $role) {
        $perms = json_decode((string)$role['permissions_json'], true) ?: [];
        if (in_array('resources.manage', $perms, true)) {
            $save->execute([json_encode(array_values(array_unique([...array_diff($perms, ['resources.manage']), ...$full]))), $role['id']]);
        }
    }

    $title = $pdo->prepare('UPDATE resources SET title = ? WHERE id = ?');
    foreach ($pdo->query("SELECT id, title FROM resources WHERE LOWER(title) LIKE '%geograpphy%'")->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $title->execute([str_replace(['GEOGRAPPHY', 'Geograpphy', 'geograpphy'], ['GEOGRAPHY', 'Geography', 'geography'], $row['title']), $row['id']]);
    }
};
