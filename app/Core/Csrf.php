<?php
declare(strict_types=1);

namespace App\Core;

/**
 * CSRF token generation, validation, and form input helper.
 */
final class Csrf
{
    private const SESSION_KEY = '_csrf_token';

    public static function token(): string
    {
        $token = Session::get(self::SESSION_KEY);
        if (!is_string($token) || strlen($token) < 32) {
            $token = bin2hex(random_bytes(32));
            Session::set(self::SESSION_KEY, $token);
        }
        return $token;
    }

    public static function field(): string
    {
        $token = htmlspecialchars(self::token(), ENT_QUOTES, 'UTF-8');
        return '<input type="hidden" name="_csrf" value="' . $token . '">';
    }

    public static function verify(?string $submittedToken): bool
    {
        $expected = Session::get(self::SESSION_KEY);
        if (!is_string($expected) || !is_string($submittedToken) || $expected === '' || $submittedToken === '') {
            return false;
        }
        return hash_equals($expected, $submittedToken);
    }

    public static function verifyRequest(Request $request): bool
    {
        $token = $request->post('_csrf') ?? $request->header('X-CSRF-Token');
        return self::verify(is_string($token) ? $token : null);
    }

    public static function rotate(): void
    {
        Session::set(self::SESSION_KEY, bin2hex(random_bytes(32)));
    }
}
