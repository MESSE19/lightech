<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Format;
use finfo;
use RuntimeException;

final class StorageService
{
    private const ALLOWED_MIMES = [
        'pdf' => ['application/pdf'],
        'doc' => ['application/msword', 'application/octet-stream'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'ppt' => ['application/vnd.ms-powerpoint', 'application/octet-stream'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
        'xls' => ['application/vnd.ms-excel', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'txt' => ['text/plain', 'text/csv', 'application/octet-stream'],
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'mp3' => ['audio/mpeg', 'audio/mp3', 'application/octet-stream'],
        'mp4' => ['video/mp4', 'application/octet-stream'],
    ];

    private const DANGEROUS_EXTENSIONS = [
        'php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8', 'phar',
        'exe', 'bat', 'cmd', 'sh', 'bash', 'ps1', 'js', 'mjs', 'vbs',
        'cgi', 'pl', 'py', 'rb', 'asp', 'aspx', 'jsp', 'html', 'htm', 'svg',
    ];

    private StorageDriverInterface $resourcesDriver;
    private StorageDriverInterface $thumbnailsDriver;

    public function __construct(?StorageDriverInterface $resourcesDriver = null, ?StorageDriverInterface $thumbnailsDriver = null)
    {
        $this->resourcesDriver = $resourcesDriver ?? new LocalStorageDriver(BASE_PATH . '/storage/resources');
        $this->thumbnailsDriver = $thumbnailsDriver ?? new LocalStorageDriver(BASE_PATH . '/storage/thumbnails');
    }

    public function resourcesDriver(): StorageDriverInterface
    {
        return $this->resourcesDriver;
    }

    public function thumbnailsDriver(): StorageDriverInterface
    {
        return $this->thumbnailsDriver;
    }

    public function storeResourceUpload(array $file, int $maxMb = 50, ?array $allowedExtensions = null): array
    {
        $errorCode = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errorCode !== UPLOAD_ERR_OK) {
            throw new RuntimeException($this->uploadErrorMessage($errorCode));
        }

        $tmpPath = (string)($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_file($tmpPath)) {
            throw new RuntimeException('Uploaded temporary file is missing.');
        }

        $originalName = basename((string)($file['name'] ?? 'document'));
        $originalName = preg_replace('/[^\w.\-\s()]/u', '_', $originalName) ?: 'document';

        $parts = explode('.', strtolower($originalName));
        if (count($parts) > 1) {
            foreach (array_slice($parts, 1) as $part) {
                if (in_array($part, self::DANGEROUS_EXTENSIONS, true)) {
                    throw new RuntimeException('Dangerous or executable file type is strictly prohibited.');
                }
            }
        }

        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $allowed = $allowedExtensions ?? array_keys(self::ALLOWED_MIMES);
        if ($ext === '' || !in_array($ext, $allowed, true) || !isset(self::ALLOWED_MIMES[$ext])) {
            throw new RuntimeException("File extension '.{$ext}' is not permitted.");
        }

        $size = (int)filesize($tmpPath);
        $maxBytes = max(1, $maxMb) * 1024 * 1024;
        if ($size <= 0) {
            throw new RuntimeException('Uploaded file cannot be empty.');
        }
        $compressible = $ext === 'pdf';
        $ingestLimit = $compressible ? max($maxBytes, ChunkedUploadService::MAX_TOTAL_BYTES) : $maxBytes;
        if ($size > $ingestLimit) {
            throw new RuntimeException('File exceeds maximum allowed upload size of ' . (int)($ingestLimit / 1048576) . ' MB.');
        }

        $mime = $this->detectMimeType($tmpPath, $ext);
        $expectedMimes = self::ALLOWED_MIMES[$ext];
        if (!in_array($mime, $expectedMimes, true)) {
            throw new RuntimeException("File content MIME type ({$mime}) does not match extension .{$ext}.");
        }

        $checksum = hash_file('sha256', $tmpPath) ?: '';
        $sourcePath = $tmpPath;
        $compressed = null;
        if ($compressible) {
            $compressed = (new PdfCompressor())->compressIfLarge($tmpPath);
            if ($compressed !== null) {
                $sourcePath = $compressed['path'];
                $size = $compressed['after'];
            }
        }

        try {
            if ($size > $maxBytes) {
                $note = $compressed !== null ? ' even after compression' : '';
                throw new RuntimeException(sprintf('File is %.1f MB%s. The limit is %d MB.', $size / 1048576, $note, $maxMb));
            }

            $storedFilename = Format::uuidV4() . '.' . $ext;
            $relativePath = date('Y/m') . '/' . $storedFilename;

            if (!$this->resourcesDriver->putFromLocalFile($sourcePath, $relativePath)) {
                throw new RuntimeException('Failed to store uploaded file safely.');
            }
        } finally {
            if ($compressed !== null) {
                @unlink($compressed['path']);
            }
        }

        return [
            'original_filename' => $originalName,
            'stored_filename' => $storedFilename,
            'storage_disk' => 'local',
            'storage_path' => $relativePath,
            'mime_type' => $mime === 'application/octet-stream' ? $this->canonicalMime($ext) : $mime,
            'file_extension' => $ext,
            'file_size' => $size,
            'checksum_sha256' => $checksum,
            'compressed_from' => $compressed['before'] ?? null,
        ];
    }

    public function storeThumbnailUpload(array $file, int $maxMb = 5, string $prefix = ''): string
    {
        $errorCode = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errorCode !== UPLOAD_ERR_OK) {
            throw new RuntimeException($this->uploadErrorMessage($errorCode));
        }

        $tmpPath = (string)($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_file($tmpPath)) {
            throw new RuntimeException('Thumbnail temporary file missing.');
        }

        $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
        if (!in_array($ext, ['png', 'jpg', 'jpeg'], true)) {
            throw new RuntimeException('Thumbnail must be a PNG or JPG image.');
        }

        $size = (int)filesize($tmpPath);
        if ($size <= 0 || $size > $maxMb * 1024 * 1024) {
            throw new RuntimeException("Thumbnail must be smaller than {$maxMb} MB.");
        }

        $mime = $this->detectMimeType($tmpPath, $ext);
        if (!in_array($mime, ['image/png', 'image/jpeg'], true)) {
            throw new RuntimeException('Invalid image content detected for thumbnail.');
        }

        $filename = $prefix . Format::uuidV4() . '.' . $ext;
        if (!$this->thumbnailsDriver->putFromLocalFile($tmpPath, $filename)) {
            throw new RuntimeException('Unable to save thumbnail.');
        }
        return $filename;
    }

    public function detectMimeType(string $path, string $ext): string
    {
        if (class_exists(finfo::class)) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $detected = $finfo->file($path);
            if (is_string($detected) && $detected !== '') {
                return strtolower($detected);
            }
        }
        return $this->canonicalMime($ext);
    }

    public function canonicalMime(string $ext): string
    {
        return match (strtolower($ext)) {
            'pdf' => 'application/pdf',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'ppt' => 'application/vnd.ms-powerpoint',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'txt' => 'text/plain',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'mp3' => 'audio/mpeg',
            'mp4' => 'video/mp4',
            default => 'application/octet-stream',
        };
    }

    private function uploadErrorMessage(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The uploaded file exceeds the server upload size limit.',
            UPLOAD_ERR_PARTIAL => 'The file was only partially uploaded. Please try again.',
            UPLOAD_ERR_NO_FILE => 'No file was uploaded.',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary upload folder on server.',
            UPLOAD_ERR_CANT_WRITE => 'Server failed to write uploaded file to disk.',
            UPLOAD_ERR_EXTENSION => 'A PHP extension stopped the file upload.',
            default => 'Unknown upload error.',
        };
    }
}
