<?php
require __DIR__ . '/LightYearLibraryClient.php';

$library = new LightYearLibraryClient('https://library.lightyears.tech', getenv('LIBRARY_API_KEY') ?: '');

$page = $library->resources(['subject' => 'mathematics', 'type' => 'past-papers', 'review' => 'reviewed', 'per_page' => 20]);
foreach ($page['data'] as $doc) {
    printf("%s | %s | %s\n", $doc['title'], $doc['review']['label'], $library->signedLink($doc['id'], 86400, true));
}

$sync = $library->changes('2026-12-01T00:00:00Z');
printf("%d changed, %d withdrawn, next sync from %s\n", count($sync['data']['updated']), count($sync['data']['removed']), $sync['meta']['next_since']);
