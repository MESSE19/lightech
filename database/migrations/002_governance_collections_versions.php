<?php
declare(strict_types=1);

/**
 * Editorial governance: provenance fields on resources, review workflow, version history
 * and curated collections with a named person responsible.
 */

use App\Core\MigrationService;

return static function (PDO $pdo, string $driver): void {
    $sqlite = $driver === 'sqlite';
    $text = $sqlite ? 'TEXT' : 'VARCHAR(255)';
    $long = 'TEXT';

    $columns = [
        'audience' => $sqlite ? "TEXT NOT NULL DEFAULT 'all'" : "VARCHAR(20) NOT NULL DEFAULT 'all'",
        'competency' => "$text NULL",
        'curriculum_alignment' => "$text NULL",
        'responsible_party' => "$text NULL",
        'version_label' => $sqlite ? "TEXT NOT NULL DEFAULT '1.0'" : "VARCHAR(20) NOT NULL DEFAULT '1.0'",
        'review_status' => $sqlite ? "TEXT NOT NULL DEFAULT 'unreviewed'" : "VARCHAR(20) NOT NULL DEFAULT 'unreviewed'",
        'reviewed_by' => "$text NULL",
        'last_reviewed_at' => $sqlite ? 'DATE NULL' : 'DATE NULL DEFAULT NULL',
        'content_basis' => $sqlite ? 'TEXT NULL' : 'VARCHAR(30) NULL',
        'evidence_notes' => "$long NULL",
        'source_references' => "$long NULL",
    ];
    foreach ($columns as $name => $definition) {
        if (!MigrationService::columnExists($pdo, $driver, 'resources', $name)) {
            $pdo->exec('ALTER TABLE resources ADD COLUMN ' . $name . ' ' . $definition);
        }
    }

    if ($sqlite) {
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_resources_review ON resources(review_status)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_resources_audience ON resources(audience)');
        $pdo->exec("CREATE TABLE IF NOT EXISTS collections (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            slug TEXT NOT NULL UNIQUE,
            summary TEXT NULL,
            audience TEXT NOT NULL DEFAULT 'all',
            curator_name TEXT NULL,
            curator_role TEXT NULL,
            curator_email TEXT NULL,
            status TEXT NOT NULL DEFAULT 'in_preparation',
            sort_order INTEGER NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        )");
        $pdo->exec('CREATE TABLE IF NOT EXISTS collection_resources (
            collection_id INTEGER NOT NULL,
            resource_id INTEGER NOT NULL,
            sort_order INTEGER NOT NULL DEFAULT 0,
            PRIMARY KEY (collection_id, resource_id),
            FOREIGN KEY (collection_id) REFERENCES collections(id) ON DELETE CASCADE,
            FOREIGN KEY (resource_id) REFERENCES resources(id) ON DELETE CASCADE
        )');
        $pdo->exec('CREATE TABLE IF NOT EXISTS resource_versions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            resource_id INTEGER NOT NULL,
            version_label TEXT NOT NULL,
            change_notes TEXT NULL,
            file_id INTEGER NULL,
            recorded_by INTEGER NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (resource_id) REFERENCES resources(id) ON DELETE CASCADE
        )');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_versions_resource ON resource_versions(resource_id)');
    } else {
        $pdo->exec('CREATE INDEX idx_resources_review ON resources (review_status)');
        $pdo->exec('CREATE INDEX idx_resources_audience ON resources (audience)');
        $pdo->exec("CREATE TABLE IF NOT EXISTS `collections` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `name` VARCHAR(160) NOT NULL,
            `slug` VARCHAR(180) NOT NULL,
            `summary` TEXT NULL,
            `audience` VARCHAR(20) NOT NULL DEFAULT 'all',
            `curator_name` VARCHAR(160) NULL,
            `curator_role` VARCHAR(160) NULL,
            `curator_email` VARCHAR(190) NULL,
            `status` VARCHAR(20) NOT NULL DEFAULT 'in_preparation',
            `sort_order` INT NOT NULL DEFAULT 0,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`), UNIQUE KEY `uq_collections_slug` (`slug`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec('CREATE TABLE IF NOT EXISTS `collection_resources` (
            `collection_id` INT UNSIGNED NOT NULL,
            `resource_id` BIGINT UNSIGNED NOT NULL,
            `sort_order` INT NOT NULL DEFAULT 0,
            PRIMARY KEY (`collection_id`, `resource_id`),
            CONSTRAINT `fk_cr_collection` FOREIGN KEY (`collection_id`) REFERENCES `collections` (`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_cr_resource` FOREIGN KEY (`resource_id`) REFERENCES `resources` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $pdo->exec('CREATE TABLE IF NOT EXISTS `resource_versions` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `resource_id` BIGINT UNSIGNED NOT NULL,
            `version_label` VARCHAR(20) NOT NULL,
            `change_notes` TEXT NULL,
            `file_id` BIGINT UNSIGNED NULL,
            `recorded_by` INT UNSIGNED NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`), KEY `idx_versions_resource` (`resource_id`),
            CONSTRAINT `fk_versions_resource` FOREIGN KEY (`resource_id`) REFERENCES `resources` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    // Every existing document gets its first version entry, so history starts from today.
    $pdo->exec("INSERT INTO resource_versions (resource_id, version_label, change_notes, created_at)
        SELECT r.id, '1.0', 'First version recorded in the library.', COALESCE(r.published_at, r.created_at)
        FROM resources r WHERE NOT EXISTS (SELECT 1 FROM resource_versions v WHERE v.resource_id = r.id)");

    // Editable public wording (Admin → Site settings).
    $defaults = [
        ['library_purpose', 'A free library of past papers, marking schemes, syllabuses and teaching resources for ZIMSEC and Cambridge learners and teachers, with every document labelled by who made it and how far it has been reviewed.', 'content'],
        ['empty_state_note', 'The first collections are being reviewed before they are published. Documents appear here once their author, curriculum alignment and review status have been checked.', 'content'],
    ];
    $check = $pdo->prepare('SELECT COUNT(*) FROM website_settings WHERE setting_key = ?');
    $insert = $pdo->prepare('INSERT INTO website_settings (setting_key, setting_value, setting_group) VALUES (?, ?, ?)');
    foreach ($defaults as [$key, $value, $group]) {
        $check->execute([$key]);
        if ((int)$check->fetchColumn() === 0) {
            $insert->execute([$key, $value, $group]);
        }
    }
};
