<?php
declare(strict_types=1);

/**
 * Router script for PHP's built-in development server (`php -S localhost:8000 -t public public/router.php`)
 * Ensures clean URLs including /sitemap.xml and /robots.txt behave identically to Apache mod_rewrite.
 */
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$publicFile = __DIR__ . $uriPath;

if ($uriPath !== '/' && is_file($publicFile)) {
    return false;
}

require __DIR__ . '/index.php';
