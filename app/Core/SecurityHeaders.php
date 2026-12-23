<?php
declare(strict_types=1);

namespace App\Core;

final class SecurityHeaders
{
    public static function apply(bool $allowSameOriginFrame = false): void
    {
        if (Request::secure($_SERVER)) {
            header('Strict-Transport-Security: max-age=31536000');
        }
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        header('X-XSS-Protection: 0');
        header('X-Frame-Options: ' . ($allowSameOriginFrame ? 'SAMEORIGIN' : 'DENY'));

        $frameAncestors = $allowSameOriginFrame ? "'self'" : "'none'";
        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline'",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob:",
            "font-src 'self' data:",
            "media-src 'self' blob:",
            "object-src 'self'",
            "frame-src 'self'",
            "frame-ancestors {$frameAncestors}",
            "base-uri 'self'",
            "form-action 'self'",
        ]);
        header('Content-Security-Policy: ' . $csp);
    }
}
