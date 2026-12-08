<?php
declare(strict_types=1);

namespace App\Core;

/**
 * HTTP Response helper for HTML, JSON, XML, and redirects.
 */
final class Response
{
    public static function html(string $body, int $status = 200, array $headers = []): never
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=UTF-8');
        foreach ($headers as $k => $v) {
            header("{$k}: {$v}");
        }
        echo $body;
        exit;
    }

    public static function json(mixed $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function xml(string $xml, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/xml; charset=UTF-8');
        echo $xml;
        exit;
    }

    public static function text(string $text, int $status = 200, string $contentType = 'text/plain; charset=UTF-8'): never
    {
        http_response_code($status);
        header('Content-Type: ' . $contentType);
        echo $text;
        exit;
    }

    public static function redirect(string $url, int $status = 302): never
    {
        http_response_code($status);
        header('Location: ' . $url);
        exit;
    }
}
