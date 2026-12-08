<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\MigrationService;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\AdminModel;
use App\Services\ActivityLogger;
use Throwable;

final class InstallController
{
    public function show(Request $request): void
    {
        if ($this->isAlreadyInstalled()) {
            Response::redirect(url('/admin/login'));
        }

        $checks = $this->environmentChecks();
        Response::html(View::render('install/index', [
            'pageTitle' => 'Install LightYearTech Library',
            'checks' => $checks,
            'error' => Session::flash('error'),
        ], null));
    }

    public function run(Request $request): void
    {
        if ($this->isAlreadyInstalled()) {
            Response::html('Application is already installed.', 403);
        }

        $fullName = trim((string)$request->post('full_name', ''));
        $username = trim((string)$request->post('username', ''));
        $email = trim((string)$request->post('email', ''));
        $password = (string)$request->post('password', '');
        $confirm = (string)$request->post('password_confirm', '');

        if ($fullName === '' || $username === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Session::flash('error', 'Please provide a valid full name, username, and email address.');
            Response::redirect(url('/install'));
        }
        if (strlen($password) < 8 || $password !== $confirm) {
            Session::flash('error', 'Password must be at least 8 characters and match confirmation.');
            Response::redirect(url('/install'));
        }

        try {
            if (!Database::isSchemaReady()) {
                $dbDriver = strtolower((string)$request->post('db_driver', ''));
                if ($dbDriver !== '') {
                    $dbCfg = [
                        'driver' => $dbDriver,
                        'host' => trim((string)$request->post('db_host', '127.0.0.1')),
                        'port' => (int)$request->post('db_port', 3306),
                        'database' => trim((string)$request->post('db_database', 'lightyeartech_library')),
                        'username' => trim((string)$request->post('db_username', 'root')),
                        'password' => (string)$request->post('db_password', ''),
                        'charset' => 'utf8mb4',
                        'sqlite_path' => 'storage/database.sqlite',
                    ];
                    Database::connect($dbCfg);
                    if (!is_file(BASE_PATH . '/.env')) {
                        $this->writeEnvFile($dbCfg, $request);
                    }
                }
            }

            $pdo = Database::pdo();
            MigrationService::migrateAndSeed($pdo, Database::driver());

            if (AdminModel::countAll() > 0) {
                Response::redirect(url('/admin/login'));
            }

            $roleId = (int)$pdo->query("SELECT id FROM admin_roles WHERE name = 'super_admin' LIMIT 1")->fetchColumn();
            $adminId = AdminModel::create([
                'role_id' => $roleId,
                'full_name' => $fullName,
                'email' => $email,
                'username' => $username,
                'password' => $password,
                'is_active' => 1,
            ]);

            ActivityLogger::log($adminId, 'system_installed', 'administrator', $adminId, 'Initial installation completed and Super Administrator created.', [], $request->ip(), $request->userAgent());
            Session::flash('success', 'LightYearTech Library installed successfully! Please sign in with your new administrator account.');
            Response::redirect(url('/admin/login'));
        } catch (Throwable $e) {
            Session::flash('error', 'Installation failed: ' . $e->getMessage());
            Response::redirect(url('/install'));
        }
    }

    private function isAlreadyInstalled(): bool
    {
        try {
            if (!Database::isSchemaReady()) {
                return false;
            }
            return AdminModel::countAll() > 0;
        } catch (Throwable) {
            return false;
        }
    }

    private function environmentChecks(): array
    {
        $storageWritable = is_writable(BASE_PATH . '/storage')
            && is_writable(BASE_PATH . '/storage/resources')
            && is_writable(BASE_PATH . '/storage/logs');

        return [
            ['label' => 'PHP Version >= 8.2 (Current: ' . PHP_VERSION . ')', 'ok' => version_compare(PHP_VERSION, '8.2.0', '>=')],
            ['label' => 'PDO Extension', 'ok' => extension_loaded('pdo')],
            ['label' => 'Fileinfo Extension (MIME validation)', 'ok' => extension_loaded('fileinfo')],
            ['label' => 'Mbstring Extension', 'ok' => extension_loaded('mbstring')],
            ['label' => 'Storage Directories Writable', 'ok' => $storageWritable],
            ['label' => 'Database Connection (' . strtoupper(Database::driver()) . ')', 'ok' => $this->canConnectDb()],
        ];
    }

    private function canConnectDb(): bool
    {
        try {
            Database::pdo();
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function writeEnvFile(array $dbCfg, Request $request): void
    {
        $scheme = $request->isHttps() ? 'https' : 'http';
        $host = preg_replace('/[^a-zA-Z0-9.\-:]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost';
        $appUrl = $scheme . '://' . $host . rtrim(app_base_path(), '/');
        $key = bin2hex(random_bytes(32));
        $escape = static fn(string $v): string => '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $v) . '"';

        $lines = [
            'APP_NAME="LightYearTech Library"',
            'APP_SLOGAN="Knowledge Without Boundaries"',
            'APP_ENV=production',
            'APP_DEBUG=false',
            'APP_URL=' . $escape($appUrl),
            'APP_KEY=' . $key,
            '',
            'DB_CONNECTION=' . $dbCfg['driver'],
            'DB_HOST=' . $escape((string)$dbCfg['host']),
            'DB_PORT=' . (int)$dbCfg['port'],
            'DB_DATABASE=' . $escape((string)$dbCfg['database']),
            'DB_USERNAME=' . $escape((string)$dbCfg['username']),
            'DB_PASSWORD=' . $escape((string)$dbCfg['password']),
            'DB_CHARSET=utf8mb4',
            'DB_SQLITE_PATH=' . $escape((string)$dbCfg['sqlite_path']),
            '',
            'STORAGE_DISK=local',
            'MAX_UPLOAD_MB=50',
            'ALLOWED_EXTENSIONS=pdf,doc,docx,ppt,pptx,xls,xlsx,txt,png,jpg,jpeg,mp3,mp4',
            'SESSION_NAME=LYT_LIB_SESS',
            'SESSION_LIFETIME=7200',
            'LOGIN_MAX_ATTEMPTS=5',
            'LOGIN_LOCKOUT_MINUTES=15',
        ];
        @file_put_contents(BASE_PATH . '/.env', implode("\n", $lines) . "\n");
    }
}
