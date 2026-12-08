<?php
declare(strict_types=1);

use App\Core\Csrf;
use App\Core\Session;
use App\Helpers\Format;
use App\Helpers\Icon;

function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app_base_path(): string
{
    return defined('APP_BASE_PATH') ? (string)APP_BASE_PATH : '';
}

function url(string $path = '/'): string
{
    $base = rtrim(app_base_path(), '/');
    if ($path === '' || $path === '/') {
        return $base === '' ? '/' : $base . '/';
    }
    return $base . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    $base = rtrim(app_base_path(), '/');
    return $base . '/assets/' . ltrim($path, '/');
}

/**
 * Asset URL with a version stamp taken from the file's modification time, so every deploy
 * gets fresh URLs and browsers or the service worker never serve stale CSS/JS.
 */
function asset_v(string $path): string
{
    $file = BASE_PATH . '/public/assets/' . ltrim($path, '/');
    $version = is_file($file) ? (string)filemtime($file) : '1';
    return asset($path) . '?v=' . $version;
}

function csrf_field(): string
{
    return Csrf::field();
}

function csrf_token(): string
{
    return Csrf::token();
}

function flash(string $key): mixed
{
    return Session::flash($key);
}

function icon(string $name, int $size = 18, string $class = ''): string
{
    return Icon::render($name, $size, $class);
}

function format_bytes(int|float $bytes): string
{
    return Format::bytes((int)$bytes);
}

function slugify(string $text): string
{
    return Format::slug($text);
}

function is_active_path(string $prefix): bool
{
    $current = defined('CURRENT_ROUTE_PATH') ? (string)CURRENT_ROUTE_PATH : '/';
    if ($prefix === '/') {
        return $current === '/';
    }
    return $current === $prefix || str_starts_with($current, rtrim($prefix, '/') . '/');
}
