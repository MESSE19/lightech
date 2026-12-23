<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class ChunkedUploadService
{
    public const CHUNK_BYTES = 8 * 1024 * 1024;
    public const MAX_TOTAL_BYTES = 300 * 1024 * 1024;
    private const STALE_SECONDS = 86400;

    public static function tempDir(): string
    {
        $dir = BASE_PATH . '/storage/tmp/uploads';
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Upload staging folder is not writable.');
        }
        return $dir;
    }

    public static function receive(string $id, int $index, int $total, int $size, string $name, ?array $chunk, int $ownerId): array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $id)) {
            throw new RuntimeException('Invalid upload id.');
        }
        if ($total < 1 || $total > 64 || $index < 0 || $index >= $total) {
            throw new RuntimeException('Invalid chunk position.');
        }
        if ($size < 1 || $size > self::MAX_TOTAL_BYTES) {
            throw new RuntimeException('Files can be at most ' . (int)(self::MAX_TOTAL_BYTES / 1048576) . ' MB.');
        }
        if (!$chunk || (int)($chunk['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$chunk['tmp_name'])) {
            throw new RuntimeException('Chunk did not arrive. Please retry.');
        }
        $chunkSize = (int)filesize((string)$chunk['tmp_name']);
        if ($chunkSize < 1 || $chunkSize > self::CHUNK_BYTES + 1024) {
            throw new RuntimeException('Chunk size is not valid.');
        }

        self::purgeStale();
        $dir = self::tempDir();
        $metaPath = "{$dir}/{$id}.json";
        $partPath = "{$dir}/{$id}.part";

        $meta = is_file($metaPath) ? json_decode((string)file_get_contents($metaPath), true) : null;
        if (!is_array($meta)) {
            if ($index !== 0) {
                throw new RuntimeException('Upload session expired. Please start again.');
            }
            $meta = [
                'owner' => $ownerId,
                'name' => self::cleanName($name),
                'size' => $size,
                'total' => $total,
                'received' => 0,
                'complete' => false,
            ];
            @unlink($partPath);
        }
        if ((int)$meta['owner'] !== $ownerId || (int)$meta['size'] !== $size || (int)$meta['total'] !== $total) {
            throw new RuntimeException('Upload session does not match.');
        }

        if ($index < (int)$meta['received']) {
            return ['received' => (int)$meta['received'], 'complete' => (bool)$meta['complete'], 'token' => $id];
        }
        if ($index !== (int)$meta['received']) {
            throw new RuntimeException('Chunks arrived out of order. Please retry.');
        }

        $in = fopen((string)$chunk['tmp_name'], 'rb');
        $out = fopen($partPath, 'ab');
        if (!$in || !$out) {
            throw new RuntimeException('Could not write the upload.');
        }
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);
        clearstatcache(true, $partPath);

        $meta['received'] = $index + 1;
        if ($meta['received'] === $total) {
            if ((int)filesize($partPath) !== $size) {
                @unlink($partPath);
                @unlink($metaPath);
                throw new RuntimeException('The file arrived incomplete. Please upload it again.');
            }
            $meta['complete'] = true;
        }
        file_put_contents($metaPath, json_encode($meta), LOCK_EX);

        return ['received' => (int)$meta['received'], 'complete' => (bool)$meta['complete'], 'token' => $id];
    }

    public static function collect(mixed $tokens, int $ownerId): array
    {
        $files = [];
        foreach ((array)$tokens as $id) {
            $id = (string)$id;
            if (!preg_match('/^[a-f0-9]{32}$/', $id)) {
                continue;
            }
            $dir = self::tempDir();
            $meta = json_decode((string)@file_get_contents("{$dir}/{$id}.json"), true);
            if (!is_array($meta) || empty($meta['complete']) || (int)$meta['owner'] !== $ownerId || !is_file("{$dir}/{$id}.part")) {
                continue;
            }
            $files[] = [
                'name' => (string)$meta['name'],
                'tmp_name' => "{$dir}/{$id}.part",
                'error' => UPLOAD_ERR_OK,
                'size' => (int)$meta['size'],
                'chunked' => true,
            ];
        }
        return $files;
    }

    public static function release(array $file): void
    {
        if (empty($file['chunked'])) {
            return;
        }
        $part = (string)$file['tmp_name'];
        if (str_starts_with($part, self::tempDir() . '/')) {
            @unlink($part);
            @unlink(substr($part, 0, -5) . '.json');
        }
    }

    private static function purgeStale(): void
    {
        $now = time();
        foreach (glob(self::tempDir() . '/*') ?: [] as $path) {
            if (is_file($path) && $now - (int)filemtime($path) > self::STALE_SECONDS) {
                @unlink($path);
            }
        }
    }

    private static function cleanName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        return mb_substr(trim($name), 0, 200) ?: 'upload';
    }
}
