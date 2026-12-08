-- ============================================================================
-- LightYearTech Library — Production MySQL / MariaDB Database Schema
-- Version: 1.0.0
-- Engine: InnoDB | Charset: utf8mb4
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS `migrations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `migration` VARCHAR(255) NOT NULL,
    `applied_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_migrations_name` (`migration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `admin_roles` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(50) NOT NULL,
    `display_name` VARCHAR(100) NOT NULL,
    `permissions_json` TEXT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_admin_roles_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `administrators` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `role_id` INT UNSIGNED NOT NULL,
    `full_name` VARCHAR(120) NOT NULL,
    `email` VARCHAR(160) NOT NULL,
    `username` VARCHAR(80) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `last_login_at` DATETIME NULL DEFAULT NULL,
    `last_login_ip` VARCHAR(45) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_administrators_email` (`email`),
    UNIQUE KEY `uq_administrators_username` (`username`),
    KEY `idx_administrators_role` (`role_id`),
    CONSTRAINT `fk_administrators_role` FOREIGN KEY (`role_id`) REFERENCES `admin_roles` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `examination_boards` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(120) NOT NULL,
    `short_name` VARCHAR(40) NOT NULL,
    `slug` VARCHAR(120) NOT NULL,
    `description` TEXT NULL,
    `sort_order` INT NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_boards_slug` (`slug`),
    KEY `idx_boards_active_sort` (`is_active`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `educational_levels` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `board_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(120) NOT NULL,
    `slug` VARCHAR(140) NOT NULL,
    `category_group` VARCHAR(80) NULL DEFAULT NULL,
    `description` TEXT NULL,
    `sort_order` INT NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_levels_board_slug` (`board_id`, `slug`),
    KEY `idx_levels_board_sort` (`board_id`, `is_active`, `sort_order`),
    CONSTRAINT `fk_levels_board` FOREIGN KEY (`board_id`) REFERENCES `examination_boards` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `subjects` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(120) NOT NULL,
    `slug` VARCHAR(120) NOT NULL,
    `code` VARCHAR(40) NULL DEFAULT NULL,
    `description` TEXT NULL,
    `icon` VARCHAR(50) NOT NULL DEFAULT 'book-open',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_subjects_slug` (`slug`),
    KEY `idx_subjects_active_name` (`is_active`, `name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `subject_levels` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `subject_id` INT UNSIGNED NOT NULL,
    `level_id` INT UNSIGNED NOT NULL,
    `board_id` INT UNSIGNED NOT NULL,
    `syllabus_code` VARCHAR(40) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_subject_level` (`subject_id`, `level_id`),
    KEY `idx_subject_levels_board` (`board_id`, `level_id`),
    CONSTRAINT `fk_sl_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_sl_level` FOREIGN KEY (`level_id`) REFERENCES `educational_levels` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_sl_board` FOREIGN KEY (`board_id`) REFERENCES `examination_boards` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `resource_types` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    `slug` VARCHAR(100) NOT NULL,
    `description` VARCHAR(255) NULL DEFAULT NULL,
    `icon` VARCHAR(50) NOT NULL DEFAULT 'file-text',
    `sort_order` INT NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_resource_types_slug` (`slug`),
    KEY `idx_resource_types_active_sort` (`is_active`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `resources` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `uuid` CHAR(36) NOT NULL,
    `title` VARCHAR(255) NOT NULL,
    `slug` VARCHAR(280) NOT NULL,
    `description` TEXT NULL,
    `board_id` INT UNSIGNED NOT NULL,
    `level_id` INT UNSIGNED NOT NULL,
    `subject_id` INT UNSIGNED NOT NULL,
    `resource_type_id` INT UNSIGNED NOT NULL,
    `syllabus_code` VARCHAR(40) NULL DEFAULT NULL,
    `exam_year` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `exam_session` VARCHAR(50) NULL DEFAULT NULL,
    `paper_number` VARCHAR(30) NULL DEFAULT NULL,
    `paper_variant` VARCHAR(30) NULL DEFAULT NULL,
    `language` VARCHAR(50) NOT NULL DEFAULT 'English',
    `author_publisher` VARCHAR(160) NULL DEFAULT NULL,
    `copyright_info` VARCHAR(255) NULL DEFAULT NULL,
    `license_type` VARCHAR(100) NOT NULL DEFAULT 'Authorized Educational Use',
    `rights_confirmed` TINYINT(1) NOT NULL DEFAULT 0,
    `thumbnail_path` VARCHAR(255) NULL DEFAULT NULL,
    `status` ENUM('draft', 'published', 'unpublished') NOT NULL DEFAULT 'draft',
    `published_at` DATETIME NULL DEFAULT NULL,
    `uploaded_by` INT UNSIGNED NULL DEFAULT NULL,
    `download_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `view_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `deleted_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_resources_uuid` (`uuid`),
    UNIQUE KEY `uq_resources_slug` (`slug`),
    KEY `idx_resources_status_deleted` (`status`, `deleted_at`),
    KEY `idx_resources_classification` (`board_id`, `level_id`, `subject_id`, `resource_type_id`),
    KEY `idx_resources_year_session` (`exam_year`, `exam_session`),
    KEY `idx_resources_downloads` (`download_count`),
    KEY `idx_resources_published_at` (`published_at`),
    KEY `idx_resources_syllabus` (`syllabus_code`),
    FULLTEXT KEY `ft_resources_search` (`title`, `description`, `syllabus_code`, `author_publisher`),
    CONSTRAINT `fk_resources_board` FOREIGN KEY (`board_id`) REFERENCES `examination_boards` (`id`) ON UPDATE CASCADE,
    CONSTRAINT `fk_resources_level` FOREIGN KEY (`level_id`) REFERENCES `educational_levels` (`id`) ON UPDATE CASCADE,
    CONSTRAINT `fk_resources_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON UPDATE CASCADE,
    CONSTRAINT `fk_resources_type` FOREIGN KEY (`resource_type_id`) REFERENCES `resource_types` (`id`) ON UPDATE CASCADE,
    CONSTRAINT `fk_resources_uploader` FOREIGN KEY (`uploaded_by`) REFERENCES `administrators` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `resource_files` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `resource_id` BIGINT UNSIGNED NOT NULL,
    `original_filename` VARCHAR(255) NOT NULL,
    `stored_filename` VARCHAR(255) NOT NULL,
    `storage_disk` VARCHAR(40) NOT NULL DEFAULT 'local',
    `storage_path` VARCHAR(500) NOT NULL,
    `mime_type` VARCHAR(120) NOT NULL,
    `file_extension` VARCHAR(20) NOT NULL,
    `file_size` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `checksum_sha256` CHAR(64) NOT NULL,
    `is_primary` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_rf_resource` (`resource_id`, `is_primary`),
    KEY `idx_rf_checksum` (`checksum_sha256`),
    KEY `idx_rf_extension` (`file_extension`),
    CONSTRAINT `fk_rf_resource` FOREIGN KEY (`resource_id`) REFERENCES `resources` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `related_resources` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `resource_id` BIGINT UNSIGNED NOT NULL,
    `related_resource_id` BIGINT UNSIGNED NOT NULL,
    `relation_type` VARCHAR(50) NOT NULL DEFAULT 'companion',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_related_pair` (`resource_id`, `related_resource_id`),
    KEY `idx_related_target` (`related_resource_id`),
    CONSTRAINT `fk_rel_source` FOREIGN KEY (`resource_id`) REFERENCES `resources` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_rel_target` FOREIGN KEY (`related_resource_id`) REFERENCES `resources` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `downloads` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `resource_id` BIGINT UNSIGNED NOT NULL,
    `file_id` BIGINT UNSIGNED NOT NULL,
    `ip_hash` CHAR(64) NOT NULL,
    `user_agent` VARCHAR(255) NULL DEFAULT NULL,
    `referer` VARCHAR(255) NULL DEFAULT NULL,
    `bytes_sent` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `is_complete` TINYINT(1) NOT NULL DEFAULT 1,
    `downloaded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_downloads_resource` (`resource_id`, `downloaded_at`),
    KEY `idx_downloads_date` (`downloaded_at`),
    CONSTRAINT `fk_downloads_resource` FOREIGN KEY (`resource_id`) REFERENCES `resources` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_downloads_file` FOREIGN KEY (`file_id`) REFERENCES `resource_files` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `resource_requests` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `requester_name` VARCHAR(120) NOT NULL,
    `requester_email` VARCHAR(160) NULL DEFAULT NULL,
    `board_id` INT UNSIGNED NULL DEFAULT NULL,
    `level_id` INT UNSIGNED NULL DEFAULT NULL,
    `subject_name` VARCHAR(120) NOT NULL,
    `resource_type_id` INT UNSIGNED NULL DEFAULT NULL,
    `exam_year` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `title_or_topic` VARCHAR(255) NOT NULL,
    `details` TEXT NULL,
    `status` ENUM('pending', 'in_progress', 'fulfilled', 'rejected') NOT NULL DEFAULT 'pending',
    `admin_notes` TEXT NULL,
    `fulfilled_resource_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `handled_by` INT UNSIGNED NULL DEFAULT NULL,
    `ip_hash` CHAR(64) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_requests_status_created` (`status`, `created_at`),
    CONSTRAINT `fk_req_board` FOREIGN KEY (`board_id`) REFERENCES `examination_boards` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_req_level` FOREIGN KEY (`level_id`) REFERENCES `educational_levels` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_req_type` FOREIGN KEY (`resource_type_id`) REFERENCES `resource_types` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_req_resource` FOREIGN KEY (`fulfilled_resource_id`) REFERENCES `resources` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_req_handler` FOREIGN KEY (`handled_by`) REFERENCES `administrators` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `resource_reports` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `resource_id` BIGINT UNSIGNED NOT NULL,
    `reporter_name` VARCHAR(120) NULL DEFAULT NULL,
    `reporter_email` VARCHAR(160) NULL DEFAULT NULL,
    `reason` VARCHAR(60) NOT NULL,
    `details` TEXT NOT NULL,
    `status` ENUM('open', 'investigating', 'resolved', 'dismissed') NOT NULL DEFAULT 'open',
    `resolution_notes` TEXT NULL,
    `resolved_by` INT UNSIGNED NULL DEFAULT NULL,
    `ip_hash` CHAR(64) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_reports_status_created` (`status`, `created_at`),
    KEY `idx_reports_resource` (`resource_id`),
    CONSTRAINT `fk_rep_resource` FOREIGN KEY (`resource_id`) REFERENCES `resources` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_rep_resolver` FOREIGN KEY (`resolved_by`) REFERENCES `administrators` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `resource_keywords` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `resource_id` BIGINT UNSIGNED NOT NULL,
    `keyword` VARCHAR(80) NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_rk_keyword` (`keyword`),
    KEY `idx_rk_resource` (`resource_id`),
    CONSTRAINT `fk_rk_resource` FOREIGN KEY (`resource_id`) REFERENCES `resources` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `website_settings` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `setting_key` VARCHAR(100) NOT NULL,
    `setting_value` TEXT NULL,
    `setting_group` VARCHAR(50) NOT NULL DEFAULT 'general',
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_settings_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `activity_logs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `admin_id` INT UNSIGNED NULL DEFAULT NULL,
    `action` VARCHAR(80) NOT NULL,
    `entity_type` VARCHAR(60) NULL DEFAULT NULL,
    `entity_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `description` VARCHAR(500) NOT NULL,
    `metadata_json` TEXT NULL,
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `user_agent` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_logs_admin` (`admin_id`, `created_at`),
    KEY `idx_logs_action` (`action`, `created_at`),
    CONSTRAINT `fk_logs_admin` FOREIGN KEY (`admin_id`) REFERENCES `administrators` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `login_attempts` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `identifier` VARCHAR(160) NOT NULL,
    `ip_address` VARCHAR(45) NOT NULL,
    `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `success` TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_login_attempts_lookup` (`ip_address`, `identifier`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
