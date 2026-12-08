<?php
declare(strict_types=1);

use App\Core\Env;

return [
    'name' => Env::get('APP_NAME', 'LightYearTech Library'),
    'slogan' => Env::get('APP_SLOGAN', 'Knowledge Without Boundaries'),
    'env' => Env::get('APP_ENV', 'production'),
    'debug' => Env::bool('APP_DEBUG', false),
    'url' => rtrim((string)Env::get('APP_URL', 'http://localhost'), '/'),
    'key' => Env::get('APP_KEY', ''),
    'storage_disk' => Env::get('STORAGE_DISK', 'local'),
    'max_upload_mb' => (int)Env::get('MAX_UPLOAD_MB', '50'),
    'allowed_extensions' => array_filter(array_map('trim', explode(',', strtolower((string)Env::get(
        'ALLOWED_EXTENSIONS',
        'pdf,doc,docx,ppt,pptx,xls,xlsx,txt,png,jpg,jpeg,mp3,mp4'
    ))))),
    'session_name' => Env::get('SESSION_NAME', 'LYT_LIB_SESS'),
    'session_lifetime' => (int)Env::get('SESSION_LIFETIME', '7200'),
    'login_max_attempts' => (int)Env::get('LOGIN_MAX_ATTEMPTS', '5'),
    'login_lockout_minutes' => (int)Env::get('LOGIN_LOCKOUT_MINUTES', '15'),
];
