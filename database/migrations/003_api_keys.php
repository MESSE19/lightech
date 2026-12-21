<?php
declare(strict_types=1);

return static function (PDO $pdo, string $driver): void {
    if ($driver === 'sqlite') {
        $pdo->exec('CREATE TABLE IF NOT EXISTS api_keys (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            key_prefix TEXT NOT NULL UNIQUE,
            key_hash TEXT NOT NULL,
            allow_download INTEGER NOT NULL DEFAULT 1,
            allowed_origins TEXT NULL,
            rate_limit_per_minute INTEGER NOT NULL DEFAULT 600,
            rate_window_start INTEGER NOT NULL DEFAULT 0,
            rate_window_count INTEGER NOT NULL DEFAULT 0,
            request_count INTEGER NOT NULL DEFAULT 0,
            last_used_at DATETIME NULL,
            last_used_ip TEXT NULL,
            created_by INTEGER NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            revoked_at DATETIME NULL
        )');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_resources_updated ON resources(updated_at)');
        return;
    }

    $pdo->exec('CREATE TABLE IF NOT EXISTS `api_keys` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `name` VARCHAR(120) NOT NULL,
        `key_prefix` VARCHAR(16) NOT NULL,
        `key_hash` CHAR(64) NOT NULL,
        `allow_download` TINYINT(1) NOT NULL DEFAULT 1,
        `allowed_origins` TEXT NULL,
        `rate_limit_per_minute` INT NOT NULL DEFAULT 600,
        `rate_window_start` INT NOT NULL DEFAULT 0,
        `rate_window_count` INT NOT NULL DEFAULT 0,
        `request_count` BIGINT UNSIGNED NOT NULL DEFAULT 0,
        `last_used_at` DATETIME NULL,
        `last_used_ip` VARCHAR(64) NULL,
        `created_by` INT UNSIGNED NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `revoked_at` DATETIME NULL,
        PRIMARY KEY (`id`), UNIQUE KEY `uq_api_keys_prefix` (`key_prefix`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
};
