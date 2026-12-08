<?php
declare(strict_types=1);

namespace App\Services;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

final class LocalStorageDriver implements StorageDriverInterface
{
    private string $rootDir;

    public function __construct(string $rootDir)
    {
        $this->rootDir = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $rootDir), DIRECTORY_SEPARATOR);
        if (!is_dir($this->rootDir)) {
            mkdir($this->rootDir, 0755, true);
        }
    }

    public function resolveSafePath(string $relativeStoragePath): string
    {
        $clean = str_replace(['..', "\0", '\\'], ['', '', '/'], ltrim($relativeStoragePath, '/\\'));
        $fullPath = $this->rootDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);
        $realRoot = realpath($this->rootDir) ?: $this->rootDir;
        $realTargetDir = realpath(dirname($fullPath));
        if ($realTargetDir !== false && !str_starts_with($realTargetDir, $realRoot)) {
            throw new RuntimeException('Directory traversal attempt blocked.');
        }
        return $fullPath;
    }

    public function putFromLocalFile(string $localTempPath, string $relativeStoragePath): bool
    {
        $dest = $this->resolveSafePath($relativeStoragePath);
        $dir = dirname($dest);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return false;
        }
        if (is_uploaded_file($localTempPath)) {
            return move_uploaded_file($localTempPath, $dest);
        }
        return copy($localTempPath, $dest);
    }

    public function exists(string $relativeStoragePath): bool
    {
        $path = $this->resolveSafePath($relativeStoragePath);
        return is_file($path) && is_readable($path);
    }

    public function size(string $relativeStoragePath): int
    {
        $path = $this->resolveSafePath($relativeStoragePath);
        return is_file($path) ? (int)filesize($path) : 0;
    }

    public function delete(string $relativeStoragePath): bool
    {
        $path = $this->resolveSafePath($relativeStoragePath);
        if (is_file($path)) {
            return unlink($path);
        }
        return false;
    }

    public function stream(string $relativeStoragePath, int $start = 0, ?int $end = null): void
    {
        $path = $this->resolveSafePath($relativeStoragePath);
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('Stored file not found.');
        }

        $fileSize = (int)filesize($path);
        $end = $end ?? max(0, $fileSize - 1);
        $length = max(0, $end - $start + 1);

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Unable to open stored file.');
        }

        try {
            if ($start > 0) {
                fseek($handle, $start);
            }
            $chunkSize = 65536; // 64 KB chunks for low memory footprint on shared hosting
            $remaining = $length;
            while ($remaining > 0 && !feof($handle)) {
                $readLen = (int)min($chunkSize, $remaining);
                $buffer = fread($handle, $readLen);
                if ($buffer === false || $buffer === '') {
                    break;
                }
                echo $buffer;
                $remaining -= strlen($buffer);
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                flush();
                if (connection_status() !== CONNECTION_NORMAL) {
                    break;
                }
            }
        } finally {
            fclose($handle);
        }
    }

    public function totalUsedBytes(): int
    {
        if (!is_dir($this->rootDir)) {
            return 0;
        }
        $total = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->rootDir, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile() && !str_starts_with($file->getFilename(), '.')) {
                $total += $file->getSize();
            }
        }
        return $total;
    }
}
