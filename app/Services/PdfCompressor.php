<?php
declare(strict_types=1);

namespace App\Services;

final class PdfCompressor
{
    private const PASSES = [
        ['label' => 'standard', 'preset' => '/ebook', 'dpi' => 150],
        ['label' => 'strong', 'preset' => '/ebook', 'dpi' => 110],
        ['label' => 'maximum', 'preset' => '/screen', 'dpi' => 90],
    ];

    private string $binary;

    public function __construct(?string $binary = null)
    {
        $this->binary = $binary ?? self::findBinary();
    }

    public static function findBinary(): string
    {
        foreach (['/usr/bin/gs', '/usr/local/bin/gs', '/opt/homebrew/bin/gs'] as $candidate) {
            if (is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }
        return '';
    }

    public function available(): bool
    {
        return $this->binary !== '' && function_exists('proc_open');
    }

    public static function thresholdBytes(): int
    {
        $mb = (int)SettingsService::get('pdf_compress_above_mb', '33');
        return max(1, $mb) * 1024 * 1024;
    }

    public function compressIfLarge(string $sourcePath, ?int $thresholdBytes = null): ?array
    {
        $threshold = $thresholdBytes ?? self::thresholdBytes();
        $before = (int)@filesize($sourcePath);
        if ($before <= $threshold || !$this->available() || !$this->looksLikePdf($sourcePath)) {
            return null;
        }

        @set_time_limit(900);
        ignore_user_abort(true);

        $best = null;
        foreach (self::PASSES as $pass) {
            $out = $this->tempPath();
            if (!$this->run($sourcePath, $out, $pass['preset'], $pass['dpi'])) {
                @unlink($out);
                continue;
            }
            $size = (int)@filesize($out);
            if ($size <= 1024 || !$this->looksLikePdf($out) || $size >= ($best['after'] ?? $before)) {
                @unlink($out);
                continue;
            }
            if ($best !== null) {
                @unlink($best['path']);
            }
            $best = ['path' => $out, 'before' => $before, 'after' => $size, 'pass' => $pass['label']];
            if ($size <= $threshold) {
                break;
            }
        }

        if ($best !== null && $best['after'] > $before * 0.95) {
            @unlink($best['path']);
            return null;
        }
        return $best;
    }

    private function run(string $in, string $out, string $preset, int $dpi): bool
    {
        $cmd = [
            $this->binary,
            '-q', '-dNOPAUSE', '-dBATCH', '-dSAFER',
            '-sDEVICE=pdfwrite',
            '-dCompatibilityLevel=1.6',
            '-dPDFSETTINGS=' . $preset,
            '-dDetectDuplicateImages=true',
            '-dCompressFonts=true',
            '-dSubsetFonts=true',
            '-dDownsampleColorImages=true',
            '-dDownsampleGrayImages=true',
            '-dDownsampleMonoImages=true',
            '-dColorImageDownsampleType=/Bicubic',
            '-dGrayImageDownsampleType=/Bicubic',
            '-dColorImageResolution=' . $dpi,
            '-dGrayImageResolution=' . $dpi,
            '-dMonoImageResolution=' . max(200, $dpi * 2),
            '-dColorImageDownsampleThreshold=1.1',
            '-dGrayImageDownsampleThreshold=1.1',
            '-dFastWebView=true',
            '-sOutputFile=' . $out,
            $in,
        ];
        if (is_file('/usr/bin/timeout')) {
            array_unshift($cmd, '/usr/bin/timeout', '420');
        }

        $proc = @proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($proc)) {
            return false;
        }
        fclose($pipes[0]);
        stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        if ($code !== 0) {
            error_log('[pdf-compress] gs exited ' . $code . ': ' . substr((string)$err, 0, 300));
            return false;
        }
        return is_file($out);
    }

    private function looksLikePdf(string $path): bool
    {
        $fh = @fopen($path, 'rb');
        if (!$fh) {
            return false;
        }
        $head = (string)fread($fh, 1024);
        fclose($fh);
        return str_contains($head, '%PDF-');
    }

    private function tempPath(): string
    {
        $dir = ChunkedUploadService::tempDir();
        return $dir . '/gs-' . bin2hex(random_bytes(8)) . '.pdf';
    }
}
