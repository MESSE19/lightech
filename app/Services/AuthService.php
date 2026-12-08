<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Session;
use PDO;

/**
 * Handles administrator authentication, rate limiting, RBAC permissions, and session security.
 */
final class AuthService
{
    private const SESSION_USER_KEY = 'admin_user_id';
    private static ?array $cachedUser = null;

    public static function resetCache(): void
    {
        self::$cachedUser = null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function user(): ?array
    {
        $id = Session::get(self::SESSION_USER_KEY);
        if (!$id) {
            return null;
        }
        if (self::$cachedUser !== null && (int)self::$cachedUser['id'] === (int)$id) {
            return self::$cachedUser;
        }

        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'SELECT a.*, r.name AS role_name, r.display_name AS role_display_name, r.permissions_json
             FROM administrators a
             JOIN admin_roles r ON r.id = a.role_id
             WHERE a.id = ? AND a.is_active = 1
             LIMIT 1'
        );
        $stmt->execute([(int)$id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user) {
            Session::remove(self::SESSION_USER_KEY);
            return null;
        }

        $user['permissions'] = json_decode((string)$user['permissions_json'], true) ?: [];
        self::$cachedUser = $user;
        return $user;
    }

    public static function id(): ?int
    {
        $user = self::user();
        return $user ? (int)$user['id'] : null;
    }

    public static function can(string $permission): bool
    {
        $user = self::user();
        if (!$user) {
            return false;
        }
        $perms = $user['permissions'] ?? [];
        return in_array('*', $perms, true) || in_array($permission, $perms, true);
    }

    public static function isRateLimited(string $identifier, string $ip, int $maxAttempts = 5, int $windowMinutes = 15): bool
    {
        $pdo = Database::pdo();
        $since = date('Y-m-d H:i:s', time() - ($windowMinutes * 60));
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE ip_address = ?
               AND identifier = ?
               AND success = 0
               AND attempted_at >= ?'
        );
        $stmt->execute([$ip, strtolower(trim($identifier)), $since]);
        if ((int)$stmt->fetchColumn() >= $maxAttempts) {
            return true;
        }
        $ipStmt = $pdo->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE ip_address = ?
               AND success = 0
               AND attempted_at >= ?'
        );
        $ipStmt->execute([$ip, $since]);
        return (int)$ipStmt->fetchColumn() >= ($maxAttempts * 3);
    }

    /**
     * Attempt administrator login with password_verify and session regeneration.
     *
     * @return array{ok: bool, error?: string, user?: array}
     */
    public static function attempt(string $identifier, string $password, string $ip, string $userAgent = ''): array
    {
        $identifier = trim($identifier);
        $maxAttempts = (int)(\App\Core\Env::get('LOGIN_MAX_ATTEMPTS', '5'));
        $lockoutMins = (int)(\App\Core\Env::get('LOGIN_LOCKOUT_MINUTES', '15'));

        if (self::isRateLimited($identifier, $ip, $maxAttempts, $lockoutMins)) {
            ActivityLogger::log(null, 'login_blocked', 'administrator', null, "Rate-limited login attempt for {$identifier}", ['ip' => $ip], $ip, $userAgent);
            return ['ok' => false, 'error' => "Too many failed login attempts. Please wait {$lockoutMins} minutes before trying again."];
        }

        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'SELECT a.*, r.name AS role_name, r.display_name AS role_display_name, r.permissions_json
             FROM administrators a
             JOIN admin_roles r ON r.id = a.role_id
             WHERE (LOWER(a.email) = LOWER(?) OR LOWER(a.username) = LOWER(?))
             LIMIT 1'
        );
        $stmt->execute([$identifier, $identifier]);
        $admin = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$admin || !(bool)$admin['is_active'] || !password_verify($password, (string)$admin['password_hash'])) {
            self::recordAttempt($identifier, $ip, false);
            ActivityLogger::log(null, 'login_failed', 'administrator', $admin ? (int)$admin['id'] : null, "Failed login attempt for {$identifier}", ['ip' => $ip], $ip, $userAgent);
            return ['ok' => false, 'error' => 'Invalid credentials or inactive account.'];
        }

        // Rehash password if algorithm parameters upgraded
        if (password_needs_rehash((string)$admin['password_hash'], PASSWORD_DEFAULT)) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $upd = $pdo->prepare('UPDATE administrators SET password_hash = ? WHERE id = ?');
            $upd->execute([$newHash, (int)$admin['id']]);
        }

        self::recordAttempt($identifier, $ip, true);
        Session::regenerate();
        Session::set(self::SESSION_USER_KEY, (int)$admin['id']);
        self::$cachedUser = null;

        $updLogin = $pdo->prepare('UPDATE administrators SET last_login_at = ?, last_login_ip = ? WHERE id = ?');
        $updLogin->execute([date('Y-m-d H:i:s'), $ip, (int)$admin['id']]);

        ActivityLogger::log((int)$admin['id'], 'login_success', 'administrator', (int)$admin['id'], "Administrator {$admin['username']} signed in.", [], $ip, $userAgent);

        return ['ok' => true, 'user' => self::user()];
    }

    public static function logout(string $ip = '', string $userAgent = ''): void
    {
        $id = self::id();
        if ($id !== null) {
            ActivityLogger::log($id, 'logout', 'administrator', $id, 'Administrator signed out.', [], $ip, $userAgent);
        }
        self::$cachedUser = null;
        Session::destroy();
    }

    private static function recordAttempt(string $identifier, string $ip, bool $success): void
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('INSERT INTO login_attempts (identifier, ip_address, attempted_at, success) VALUES (?, ?, ?, ?)');
        $stmt->execute([strtolower($identifier), $ip, date('Y-m-d H:i:s'), $success ? 1 : 0]);
    }
}
