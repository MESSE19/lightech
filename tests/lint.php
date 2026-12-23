<?php
declare(strict_types=1);

/**
 * Syntax-checks every PHP file this repository owns, several at a time.
 * Moodle core, node_modules and local-only folders are not ours and are skipped.
 * Usage: php tests/lint.php
 */
$base = dirname(__DIR__);
$roots = ['app', 'config', 'database', 'integrations', 'public', 'routes', 'tests', 'moodle/public/local/lightyears'];
$files = [];
foreach ($roots as $root) {
    if (!is_dir("$base/$root")) {
        continue;
    }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$base/$root", FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            $files[] = $file->getPathname();
        }
    }
}
if (!$files) {
    fwrite(STDERR, "No PHP files found to check.\n");
    exit(1);
}
$total = count($files);
// PHP 8.3+ checks many files in one process; one failing batch is reported in full.
$files = array_chunk($files, 25);
$running = [];
$errors = 0;
while ($files || $running) {
    while ($files && count($running) < 4) {
        $batch = array_pop($files);
        $path = count($batch) . ' files';
        $out = tmpfile();
        $proc = proc_open([PHP_BINARY, '-n', '-l', ...$batch], [1 => $out, 2 => $out], $pipes);
        if (!is_resource($proc)) {
            fwrite(STDERR, "Could not start PHP\n");
            exit(1);
        }
        $running[] = [$proc, $path, $out];
    }
    foreach ($running as $key => [$proc, $path, $out]) {
        $status = proc_get_status($proc);
        if ($status['running']) {
            continue;
        }
        if ($status['exitcode'] !== 0) {
            $errors++;
            rewind($out);
            echo implode('', array_filter(file(stream_get_meta_data($out)['uri']) ?: [], static fn($l) => !str_starts_with($l, 'No syntax errors') && trim($l) !== ''));
        }
        proc_close($proc);
        fclose($out);
        unset($running[$key]);
    }
    usleep(5000);
}
echo "Syntax check: $total files, $errors batches with errors.\n";
exit($errors ? 1 : 0);
