<?php
declare(strict_types=1);

namespace App\Core;

final class Request
{
    private string $method;
    private string $path;
    private string $basePath;
    private array $query;
    private array $post;
    private array $files;
    private array $server;

    public function __construct(
        ?string $method = null,
        ?string $uri = null,
        ?array $query = null,
        ?array $post = null,
        ?array $files = null,
        ?array $server = null
    ) {
        $this->server = $server ?? $_SERVER;
        $this->method = strtoupper($method ?? ($this->server['REQUEST_METHOD'] ?? 'GET'));
        $this->query = $query ?? $_GET;
        $this->post = $post ?? $_POST;
        $this->files = $files ?? $_FILES;
        $this->basePath = self::detectBasePath($this->server);

        $rawUri = $uri ?? ($this->server['REQUEST_URI'] ?? '/');
        $parsedPath = parse_url($rawUri, PHP_URL_PATH);
        $path = is_string($parsedPath) ? $parsedPath : '/';

        if ($this->basePath !== '' && str_starts_with($path, $this->basePath)) {
            $path = substr($path, strlen($this->basePath));
        }

        if (str_starts_with($path, '/public/')) {
            $path = substr($path, 7);
        } elseif ($path === '/public') {
            $path = '/';
        }

        $path = '/' . trim($path, '/');
        $this->path = $path === '//' ? '/' : $path;
    }

    private static function detectBasePath(array $server): string
    {
        $scriptName = str_replace('\\', '/', (string)($server['SCRIPT_NAME'] ?? ''));
        if (!in_array(basename($scriptName), ['index.php', 'router.php'], true)) {
            return '';
        }
        $dir = dirname($scriptName);
        if ($dir === '/' || $dir === '.' || $dir === '\\') {
            return '';
        }
        if (str_ends_with($dir, '/public')) {
            $dir = substr($dir, 0, -7);
        }
        return rtrim($dir, '/');
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function basePath(): string
    {
        return $this->basePath;
    }

    public function query(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->query;
        }
        return $this->query[$key] ?? $default;
    }

    public function post(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->post;
        }
        return $this->post[$key] ?? $default;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->post[$key] ?? $this->query[$key] ?? $default;
    }

    public function file(string $key): ?array
    {
        return $this->files[$key] ?? null;
    }

    public function files(string $key): array
    {
        $file = $this->files[$key] ?? null;
        if (!$file || !isset($file['name'])) {
            return [];
        }
        if (!is_array($file['name'])) {
            return [$file];
        }

        $normalized = [];
        $count = count($file['name']);
        for ($i = 0; $i < $count; $i++) {
            if (($file['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $normalized[] = [
                'name' => $file['name'][$i],
                'type' => $file['type'][$i] ?? '',
                'tmp_name' => $file['tmp_name'][$i] ?? '',
                'error' => $file['error'][$i] ?? UPLOAD_ERR_OK,
                'size' => $file['size'][$i] ?? 0,
            ];
        }
        return $normalized;
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    public function isAjax(): bool
    {
        return strtolower((string)($this->server['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
            || str_contains((string)($this->server['HTTP_ACCEPT'] ?? ''), 'application/json');
    }

    public function ip(): string
    {
        $ip = (string)($this->server['REMOTE_ADDR'] ?? '127.0.0.1');
        if (!self::fromProxy($this->server)) {
            return $ip;
        }
        // Read from the right: the last address our own proxy did not add is the visitor.
        foreach (array_reverse(explode(',', (string)($this->server['HTTP_X_FORWARDED_FOR'] ?? ''))) as $hop) {
            $hop = trim($hop);
            if (filter_var($hop, FILTER_VALIDATE_IP) === false) {
                break;
            }
            $ip = $hop;
            if (!self::fromProxy(['REMOTE_ADDR' => $hop])) {
                break;
            }
        }
        return $ip;
    }

    public function userAgent(): string
    {
        return substr((string)($this->server['HTTP_USER_AGENT'] ?? ''), 0, 255);
    }

    public function referer(): string
    {
        return substr((string)($this->server['HTTP_REFERER'] ?? ''), 0, 255);
    }

    public function header(string $name, ?string $default = null): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        return $this->server[$key] ?? $default;
    }

    /** The site runs behind Traefik on a private Docker network. Forwarded headers from anywhere else are ignored. */
    private static function fromProxy(array $server): bool
    {
        return filter_var((string)($server['REMOTE_ADDR'] ?? ''), FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }

    public static function secure(array $server): bool
    {
        return (!empty($server['HTTPS']) && $server['HTTPS'] !== 'off')
            || ((int)($server['SERVER_PORT'] ?? 80) === 443)
            || (self::fromProxy($server) && strtolower((string)($server['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
    }

    public function isHttps(): bool
    {
        return self::secure($this->server);
    }

    public function fullUrl(): string
    {
        $scheme = $this->isHttps() ? 'https' : 'http';
        $host = (string)($this->server['HTTP_HOST'] ?? 'localhost');
        return $scheme . '://' . $host . ($this->server['REQUEST_URI'] ?? $this->path);
    }
}
