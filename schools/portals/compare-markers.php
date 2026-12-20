<?php
// Local-only moderation utility. Each marker exports their own anonymous ratings before comparison.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if ($argc !== 4 && $argc !== 6) {
    fwrite(STDERR, "Usage: php compare-markers.php instrument.json marker-a.csv marker-b.csv [review.json moderator-code]\n");
    exit(2);
}
function ratings(string $path, array $rubric): array {
    $file = fopen($path, 'rb');
    if (!$file) {
        throw new RuntimeException('Cannot open a marker file.');
    }
    try {
        $header = fgetcsv($file, 0, ',', '"', '');
        if (is_array($header)) {
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$header[0]);
        }
        $expected = ['script', 'marker', 'version', 'genre', 'criterion', 'score', 'evidence'];
        if ($header !== $expected) {
            throw new RuntimeException('Use the documented seven-column CSV header.');
        }
        $scripts = [];
        $marker = null;
        while (($row = fgetcsv($file, 0, ',', '"', '')) !== false) {
            if ($row === [null]) { continue; }
            if (count($row) !== count($expected)) { throw new RuntimeException('Invalid number of columns.'); }
            [$script, $id, $version, $genre, $criterion, $score, $evidence] = array_map('trim', $row);
            if (!preg_match('/^[a-zA-Z0-9_-]{1,40}$/D', $script) || $id === '' || ($marker !== null && $id !== $marker)
                    || $version !== $rubric['version'] || !isset($rubric['genres'][$genre])
                    || !ctype_digit($criterion) || !ctype_digit($score) || $evidence === '') {
                throw new RuntimeException('Check the script code, marker, version, genre, criterion, score and evidence.');
            }
            $marker = $id;
            $index = (int)$criterion - 1;
            $item = $rubric['genres'][$genre][$index] ?? null;
            if (!$item || (int)$score > $item[1] || isset($scripts[$script]['ratings'][$index])
                    || ($scripts[$script]['genre'] ?? $genre) !== $genre) {
                throw new RuntimeException('Invalid score, mixed genre or duplicate criterion.');
            }
            $scripts[$script]['genre'] = $genre;
            $scripts[$script]['ratings'][$index] = ['score' => (int)$score, 'evidence' => $evidence];
        }
        foreach ($scripts as $script) {
            if (count($script['ratings']) !== count($rubric['genres'][$script['genre']])) {
                throw new RuntimeException('Every criterion needs a score and evidence.');
            }
        }
        if (!$scripts) { throw new RuntimeException('No scripts found.'); }
        ksort($scripts);
        return [$marker, $scripts];
    } finally {
        fclose($file);
    }
}
try {
    $rubric = json_decode(file_get_contents($argv[1]), true, 16, JSON_THROW_ON_ERROR);
    [$markerA, $a] = ratings($argv[2], $rubric);
    [$markerB, $b] = ratings($argv[3], $rubric);
    if (strcasecmp($markerA, $markerB) === 0 || array_keys($a) !== array_keys($b)) {
        throw new RuntimeException('Two distinct markers must score the same scripts.');
    }
    $hashes = array_map(static fn($file) => hash_file('sha256', $file), array_slice($argv, 1, 3));
    $report = ['version' => $rubric['version'], 'source_sha256' => $hashes,
        'markers' => [$markerA, $markerB], 'scripts' => count($a),
        'criteria_compared' => 0, 'exact_matches' => 0, 'by_criterion' => [], 'disagreements' => []];
    $marginals = [];
    $results = [];
    foreach ($a as $code => $script) {
        $genre = $script['genre'];
        if ($genre !== $b[$code]['genre']) { throw new RuntimeException('Script genres differ.'); }
        $results[$code] = ['genre' => $genre, 'scores' => []];
        ksort($script['ratings']);
        foreach ($script['ratings'] as $i => $first) {
            $second = $b[$code]['ratings'][$i];
            $name = $rubric['genres'][$genre][$i][0];
            $counts = $report['by_criterion'][$genre][$name] ?? ['pairs' => 0, 'exact' => 0, 'absolute_gap_sum' => 0];
            $gap = abs($first['score'] - $second['score']);
            $counts['pairs']++;
            $counts['absolute_gap_sum'] += $gap;
            foreach ([$first, $second] as $marker => $rating) {
                $frequency = $marginals[$genre][$name][$marker][$rating['score']] ?? 0;
                $marginals[$genre][$name][$marker][$rating['score']] = $frequency + 1;
            }
            $results[$code]['scores'][$name] = $first['score'];
            $report['criteria_compared']++;
            if ($gap === 0) {
                $report['exact_matches']++;
                $counts['exact']++;
            } else {
                $report['disagreements'][] = ['script' => (string)$code, 'genre' => $genre, 'criterion' => $name,
                    'maximum' => $rubric['genres'][$genre][$i][1], 'first' => $first, 'second' => $second,
                    'moderated_score' => null, 'reason' => ''];
            }
            $report['by_criterion'][$genre][$name] = $counts;
        }
    }
    // Unweighted Cohen's kappa for exact agreement within one genre and criterion.
    foreach ($report['by_criterion'] as $genre => $items) {
        foreach ($items as $name => $counts) {
            [$left, $right] = $marginals[$genre][$name];
            $expected = 0;
            foreach ($left as $score => $frequency) {
                $expected += $frequency * ($right[$score] ?? 0);
            }
            $n = $counts['pairs'];
            $denominator = $n * $n - $expected;
            $report['by_criterion'][$genre][$name] += [
                'mean_absolute_gap' => $counts['absolute_gap_sum'] / $n,
                'cohens_kappa' => $n > 1 && $denominator ? ($counts['exact'] * $n - $expected) / $denominator : null,
            ];
        }
    }
    if ($argc === 6) {
        $moderator = trim($argv[5]);
        if (!preg_match('/^[a-zA-Z0-9_-]{1,40}$/D', $moderator) ||
                !strcasecmp($markerA, $moderator) || !strcasecmp($markerB, $moderator)) {
            throw new RuntimeException('Use a separate moderator code.');
        }
        $review = json_decode(file_get_contents($argv[4]), true, 32, JSON_THROW_ON_ERROR);
        if (($review['source_sha256'] ?? []) !== $hashes ||
                count($review['disagreements'] ?? []) !== count($report['disagreements'])) {
            throw new RuntimeException('Review does not match the original instrument and marker files.');
        }
        foreach ($report['disagreements'] as $index => $original) {
            $decision = $review['disagreements'][$index];
            $score = $decision['moderated_score'] ?? null;
            $reason = $decision['reason'] ?? null;
            $decision['moderated_score'] = null;
            $decision['reason'] = '';
            if ($decision !== $original || !is_int($score) || $score < 0 || $score > $original['maximum']
                    || !is_string($reason) || trim($reason) === '') {
                throw new RuntimeException('Check each original rating, moderated mark and reason. Keep the original order.');
            }
            $report['disagreements'][$index]['moderated_score'] = $score;
            $report['disagreements'][$index]['reason'] = trim($reason);
            $results[$original['script']]['scores'][$original['criterion']] = $score;
        }
        foreach ($results as $code => $result) {
            $results[$code]['total'] = array_sum($result['scores']);
        }
        $report['moderator'] = $moderator;
        $report['reviewed_utc'] = gmdate('c');
        $report['adjudicated_results'] = $results;
    }
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}
