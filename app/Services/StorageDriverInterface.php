<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Storage driver contract enabling future integration of external object storage (S3, R2, GCS)
 * without changing controllers or database models.
 */
interface StorageDriverInterface
{
    public function putFromLocalFile(string $localTempPath, string $relativeStoragePath): bool;

    public function exists(string $relativeStoragePath): bool;

    public function size(string $relativeStoragePath): int;

    public function delete(string $relativeStoragePath): bool;

    /**
     * Stream file contents to output, optionally within byte bounds [$start, $end].
     */
    public function stream(string $relativeStoragePath, int $start = 0, ?int $end = null): void;

    public function totalUsedBytes(): int;
}
