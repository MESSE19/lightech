-- ============================================================================
-- LightYearTech Library — SQLite Schema (Automated Testing & Local Dev Mode)
-- Mirrors database/schema.sql 1:1
-- ============================================================================

PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS migrations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    migration TEXT NOT NULL UNIQUE,
    applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS admin_roles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    display_name TEXT NOT NULL,
    permissions_json TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS administrators (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    role_id INTEGER NOT NULL,
    full_name TEXT NOT NULL,
    email TEXT NOT NULL UNIQUE,
    username TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    last_login_at DATETIME NULL,
    last_login_ip TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (role_id) REFERENCES admin_roles(id) ON UPDATE CASCADE
);

CREATE TABLE IF NOT EXISTS examination_boards (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    short_name TEXT NOT NULL,
    slug TEXT NOT NULL UNIQUE,
    description TEXT NULL,
    sort_order INTEGER NOT NULL DEFAULT 0,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS educational_levels (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    board_id INTEGER NOT NULL,
    name TEXT NOT NULL,
    slug TEXT NOT NULL,
    category_group TEXT NULL,
    description TEXT NULL,
    sort_order INTEGER NOT NULL DEFAULT 0,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(board_id, slug),
    FOREIGN KEY (board_id) REFERENCES examination_boards(id) ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE TABLE IF NOT EXISTS subjects (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    slug TEXT NOT NULL UNIQUE,
    code TEXT NULL,
    description TEXT NULL,
    icon TEXT NOT NULL DEFAULT 'book-open',
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS subject_levels (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    subject_id INTEGER NOT NULL,
    level_id INTEGER NOT NULL,
    board_id INTEGER NOT NULL,
    syllabus_code TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(subject_id, level_id),
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (level_id) REFERENCES educational_levels(id) ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (board_id) REFERENCES examination_boards(id) ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE TABLE IF NOT EXISTS resource_types (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    slug TEXT NOT NULL UNIQUE,
    description TEXT NULL,
    icon TEXT NOT NULL DEFAULT 'file-text',
    sort_order INTEGER NOT NULL DEFAULT 0,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS resources (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    uuid TEXT NOT NULL UNIQUE,
    title TEXT NOT NULL,
    slug TEXT NOT NULL UNIQUE,
    description TEXT NULL,
    board_id INTEGER NOT NULL,
    level_id INTEGER NOT NULL,
    subject_id INTEGER NOT NULL,
    resource_type_id INTEGER NOT NULL,
    syllabus_code TEXT NULL,
    exam_year INTEGER NULL,
    exam_session TEXT NULL,
    paper_number TEXT NULL,
    paper_variant TEXT NULL,
    language TEXT NOT NULL DEFAULT 'English',
    author_publisher TEXT NULL,
    copyright_info TEXT NULL,
    license_type TEXT NOT NULL DEFAULT 'Authorized Educational Use',
    rights_confirmed INTEGER NOT NULL DEFAULT 0,
    thumbnail_path TEXT NULL,
    status TEXT NOT NULL DEFAULT 'draft',
    published_at DATETIME NULL,
    uploaded_by INTEGER NULL,
    download_count INTEGER NOT NULL DEFAULT 0,
    view_count INTEGER NOT NULL DEFAULT 0,
    deleted_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (board_id) REFERENCES examination_boards(id) ON UPDATE CASCADE,
    FOREIGN KEY (level_id) REFERENCES educational_levels(id) ON UPDATE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON UPDATE CASCADE,
    FOREIGN KEY (resource_type_id) REFERENCES resource_types(id) ON UPDATE CASCADE,
    FOREIGN KEY (uploaded_by) REFERENCES administrators(id) ON DELETE SET NULL ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_resources_status_deleted ON resources(status, deleted_at);
CREATE INDEX IF NOT EXISTS idx_resources_classification ON resources(board_id, level_id, subject_id, resource_type_id);
CREATE INDEX IF NOT EXISTS idx_resources_year_session ON resources(exam_year, exam_session);
CREATE INDEX IF NOT EXISTS idx_resources_downloads ON resources(download_count);
CREATE INDEX IF NOT EXISTS idx_resources_syllabus ON resources(syllabus_code);

CREATE TABLE IF NOT EXISTS resource_files (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    resource_id INTEGER NOT NULL,
    original_filename TEXT NOT NULL,
    stored_filename TEXT NOT NULL,
    storage_disk TEXT NOT NULL DEFAULT 'local',
    storage_path TEXT NOT NULL,
    mime_type TEXT NOT NULL,
    file_extension TEXT NOT NULL,
    file_size INTEGER NOT NULL DEFAULT 0,
    checksum_sha256 TEXT NOT NULL,
    is_primary INTEGER NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (resource_id) REFERENCES resources(id) ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_rf_resource ON resource_files(resource_id, is_primary);
CREATE INDEX IF NOT EXISTS idx_rf_checksum ON resource_files(checksum_sha256);

CREATE TABLE IF NOT EXISTS related_resources (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    resource_id INTEGER NOT NULL,
    related_resource_id INTEGER NOT NULL,
    relation_type TEXT NOT NULL DEFAULT 'companion',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(resource_id, related_resource_id),
    FOREIGN KEY (resource_id) REFERENCES resources(id) ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (related_resource_id) REFERENCES resources(id) ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE TABLE IF NOT EXISTS downloads (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    resource_id INTEGER NOT NULL,
    file_id INTEGER NOT NULL,
    ip_hash TEXT NOT NULL,
    user_agent TEXT NULL,
    referer TEXT NULL,
    bytes_sent INTEGER NOT NULL DEFAULT 0,
    is_complete INTEGER NOT NULL DEFAULT 1,
    downloaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (resource_id) REFERENCES resources(id) ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (file_id) REFERENCES resource_files(id) ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_downloads_resource ON downloads(resource_id, downloaded_at);
CREATE INDEX IF NOT EXISTS idx_downloads_date ON downloads(downloaded_at);

CREATE TABLE IF NOT EXISTS resource_requests (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    requester_name TEXT NOT NULL,
    requester_email TEXT NULL,
    board_id INTEGER NULL,
    level_id INTEGER NULL,
    subject_name TEXT NOT NULL,
    resource_type_id INTEGER NULL,
    exam_year INTEGER NULL,
    title_or_topic TEXT NOT NULL,
    details TEXT NULL,
    status TEXT NOT NULL DEFAULT 'pending',
    admin_notes TEXT NULL,
    fulfilled_resource_id INTEGER NULL,
    handled_by INTEGER NULL,
    ip_hash TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (board_id) REFERENCES examination_boards(id) ON DELETE SET NULL ON UPDATE CASCADE,
    FOREIGN KEY (level_id) REFERENCES educational_levels(id) ON DELETE SET NULL ON UPDATE CASCADE,
    FOREIGN KEY (resource_type_id) REFERENCES resource_types(id) ON DELETE SET NULL ON UPDATE CASCADE,
    FOREIGN KEY (fulfilled_resource_id) REFERENCES resources(id) ON DELETE SET NULL ON UPDATE CASCADE,
    FOREIGN KEY (handled_by) REFERENCES administrators(id) ON DELETE SET NULL ON UPDATE CASCADE
);

CREATE TABLE IF NOT EXISTS resource_reports (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    resource_id INTEGER NOT NULL,
    reporter_name TEXT NULL,
    reporter_email TEXT NULL,
    reason TEXT NOT NULL,
    details TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'open',
    resolution_notes TEXT NULL,
    resolved_by INTEGER NULL,
    ip_hash TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (resource_id) REFERENCES resources(id) ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (resolved_by) REFERENCES administrators(id) ON DELETE SET NULL ON UPDATE CASCADE
);

CREATE TABLE IF NOT EXISTS resource_keywords (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    resource_id INTEGER NOT NULL,
    keyword TEXT NOT NULL,
    FOREIGN KEY (resource_id) REFERENCES resources(id) ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_rk_keyword ON resource_keywords(keyword);
CREATE INDEX IF NOT EXISTS idx_rk_resource ON resource_keywords(resource_id);

CREATE TABLE IF NOT EXISTS website_settings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    setting_key TEXT NOT NULL UNIQUE,
    setting_value TEXT NULL,
    setting_group TEXT NOT NULL DEFAULT 'general',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS activity_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    admin_id INTEGER NULL,
    action TEXT NOT NULL,
    entity_type TEXT NULL,
    entity_id INTEGER NULL,
    description TEXT NOT NULL,
    metadata_json TEXT NULL,
    ip_address TEXT NULL,
    user_agent TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES administrators(id) ON DELETE SET NULL ON UPDATE CASCADE
);

CREATE TABLE IF NOT EXISTS login_attempts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    identifier TEXT NOT NULL,
    ip_address TEXT NOT NULL,
    attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    success INTEGER NOT NULL DEFAULT 0
);

CREATE INDEX IF NOT EXISTS idx_login_attempts_lookup ON login_attempts(ip_address, identifier, attempted_at);
