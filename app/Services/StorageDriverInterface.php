<?php
declare(strict_types=1);

namespace App\Services;

interface StorageDriverInterface
{
    public function putFromLocalFile(string $localTempPath, string $relativeStoragePath): bool;

    public function exists(string $relativeStoragePath): bool;

    public function size(string $relativeStoragePath): int;

    public function delete(string $relativeStoragePath): bool;

    public function stream(string $relativeStoragePath, int $start = 0, ?int $end = null): void;

    public function totalUsedBytes(): int;
}
