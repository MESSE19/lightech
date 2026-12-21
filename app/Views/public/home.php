<?php
$levelsByBoard = [];
foreach ($levels as $lvl) {
    $levelsByBoard[(int)$lvl['board_id']][] = $lvl;
}
$popularTypes = array_values(array_filter($resourceTypes, static fn(array $t): bool => (int)($t['resource_count'] ?? 0) > 0));
usort($popularTypes, static fn(array $a, array $b): int => (int)$b['resource_count'] <=> (int)$a['resource_count']);
if (!$popularTypes) {
    $popularTypes = $resourceTypes;
}
$popularTypes = array_slice($popularTypes, 0, 4);

$topSubjects = $subjects;
usort($topSubjects, static fn(array $a, array $b): int => [(int)$b['resource_count'], $a['name']] <=> [(int)$a['resource_count'], $b['name']]);
$topSubjects = array_slice($topSubjects, 0, 12);
$hasResources = (int)$stats['resources'] > 0;
$isEarly = (int)$stats['resources'] < 10;

$heroDocs = [];
foreach (array_merge($popularResources ?? [], $recentResources ?? []) as $r) {
    $heroDocs[(int)$r['id']] = $r;
}
$heroDocs = array_values($heroDocs);
$reviewRank = ['approved' => 3, 'validated' => 2, 'proposed' => 1];
usort($heroDocs, static fn(array $a, array $b): int =>
    [(int)(($b['thumbnail_path'] ?? '') !== ''), $reviewRank[$b['review_status'] ?? ''] ?? 0]
    <=> [(int)(($a['thumbnail_path'] ?? '') !== ''), $reviewRank[$a['review_status'] ?? ''] ?? 0]);
$heroDocs = array_slice($heroDocs, 0, 3);
$heroFront = $heroDocs[0] ?? null;
?>
<section class="hero">
  <div class="container hero-grid">
    <div class="hero-copy">
      <span class="hero-eyebrow"><span class="dot" aria-hidden="true"></span>ZIMSEC &amp; Cambridge &middot; Free to read and download</span>
      <h1>Every past paper you need, <em>checked</em> and in one place.</h1>
      <p class="hero-lede"><?= e($siteSettings['library_purpose'] ?? '') ?></p>

      <div class="search-box-wrap">
        <form action="<?= e(url('/library')) ?>" method="get" class="search-box search-box-lg hero-search" role="search" aria-label="Search the library">
          <?= icon('search', 20) ?>
          <label class="sr-only" for="home-q">Search the library</label>
          <input id="home-q" type="search" name="q" placeholder="Subject, code or year"
                 data-search-suggest
                 data-suggest-url="<?= e(url('/api/search-suggest')) ?>"
                 data-resource-base="<?= e(url('/resource/')) ?>">
          <button type="submit" class="btn btn-primary">Search</button>
        </form>
        <div class="search-suggestions" role="listbox"></div>
      </div>

      <?php if ($popularTypes): ?>
        <nav class="hero-chips" aria-label="Browse by type">
          <?php foreach ($popularTypes as $t): ?>
            <a href="<?= e(url('/library?type=' . urlencode($t['slug']))) ?>"><?= e($t['name']) ?><?php if ((int)($t['resource_count'] ?? 0) > 0): ?><span><?= (int)$t['resource_count'] ?></span><?php endif; ?></a>
          <?php endforeach; ?>
        </nav>
      <?php endif; ?>

      <?php if ($hasResources): ?>
        <dl class="hero-stats">
          <div><dt>Documents</dt><dd><?= number_format((int)$stats['resources']) ?></dd></div>
          <div><dt>Subjects</dt><dd><?= number_format((int)$stats['subjects']) ?></dd></div>
          <?php if ((int)$stats['downloads'] > 0): ?>
            <div><dt>Downloads</dt><dd><?= number_format((int)$stats['downloads']) ?></dd></div>
          <?php endif; ?>
        </dl>
      <?php endif; ?>
    </div>

    <?php if ($heroFront): ?>
      <div class="hero-shelf">
        <div class="hero-stack">
          <?php foreach (array_reverse($heroDocs, true) as $i => $doc):
            $thumb = (string)($doc['thumbnail_path'] ?? '');
            $ext = strtolower((string)($doc['file_extension'] ?? ''));
            $pdfSrc = ($thumb === '' && $ext === 'pdf' && !empty($doc['uuid'])) ? url('/preview/' . $doc['uuid']) : null;
          ?>
            <a class="hero-sheet sheet-<?= $i ?> cover" href="<?= e(url('/resource/' . $doc['slug'])) ?>"<?= $pdfSrc ? ' data-pdf="' . e($pdfSrc) . '"' : '' ?><?= $i > 0 ? ' tabindex="-1" aria-hidden="true"' : ' aria-label="Open ' . e($doc['title']) . '"' ?>>
              <?php if ($thumb !== ''): ?>
                <img src="<?= e(url('/thumbnail/' . $thumb)) ?>" alt="" width="360" height="480" decoding="async"<?= $i === 0 ? ' fetchpriority="high"' : ' loading="lazy"' ?>>
              <?php else: ?>
                <?= \App\Core\View::renderPartial('partials/doc_cover', ['resource' => $doc]) ?>
              <?php endif; ?>
            </a>
          <?php endforeach; ?>
        </div>
        <a class="hero-note" href="<?= e(url('/resource/' . $heroFront['slug'])) ?>">
          <span class="hero-note-kicker"><?= e(implode(' · ', array_filter([$heroFront['board_short_name'] ?? null, $heroFront['type_name'] ?? null]))) ?></span>
          <strong><?= e($heroFront['title']) ?></strong>
          <span class="hero-note-foot"><?= \App\Core\View::renderPartial('partials/review_badge', ['status' => $heroFront['review_status'] ?? 'unreviewed']) ?><span class="hero-note-cta">Read online <?= icon('arrow-right', 14) ?></span></span>
        </a>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php if ($isEarly): ?>
<section class="section-tight">
  <div class="container">
    <div class="intro-panel">
      <div>
        <span class="eyebrow"><?= $hasResources ? 'A growing library' : 'Opening soon' ?></span>
        <h2>What this library will hold</h2>
        <p><?= e($siteSettings['empty_state_note'] ?? '') ?></p>
      </div>
      <ul class="intro-points">
        <li><?= icon('file-text', 18) ?><span><strong>What:</strong> past papers with marking schemes, syllabuses, teaching guides and revision notes.</span></li>
        <li><?= icon('users', 18) ?><span><strong>Who for:</strong> ZIMSEC and Cambridge learners preparing for exams, and the teachers preparing them.</span></li>
        <li><?= icon('check', 18) ?><span><strong>How it is checked:</strong> every document shows its author, curriculum alignment, review status and version. <a href="<?= e(url('/how-we-review')) ?>">How we review</a></span></li>
        <li><?= icon('message-square', 18) ?><span><strong>Need something now?</strong> <a href="<?= e(url('/request-resource')) ?>">Request a document</a> and we will prioritise it.</span></li>
      </ul>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if (!empty($collections)): ?>
<section class="section">
  <div class="container">
    <div class="section-header">
      <div>
        <h2 class="section-title">Collections</h2>
        <p class="section-subtitle">Curated sets, each with a named person responsible for keeping them accurate.</p>
      </div>
      <a href="<?= e(url('/collections')) ?>" class="link-arrow">All collections <?= icon('chevron-right', 15) ?></a>
    </div>
    <div class="collection-grid">
      <?php foreach (array_slice($collections, 0, 3) as $c): ?>
        <?= \App\Core\View::renderPartial('partials/collection_card', ['c' => $c]) ?>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="section<?= !empty($collections) ? ' section-surface' : '' ?>">
  <div class="container">
    <div class="section-header">
      <div>
        <h2 class="section-title">Start with your exam board</h2>
        <p class="section-subtitle">Pick a board, then the level you are studying or teaching.</p>
      </div>
    </div>

    <div class="board-panels">
      <?php foreach ($boards as $board): ?>
        <?php $boardLevels = $levelsByBoard[(int)$board['id']] ?? []; ?>
        <div class="board-panel">
          <div class="board-panel-head">
            <div>
              <span class="eyebrow"><?= e($board['short_name']) ?></span>
              <h3><?= e($board['name']) ?></h3>
            </div>
            <span class="board-count"><?= number_format((int)$board['resource_count']) ?> <?= (int)$board['resource_count'] === 1 ? 'document' : 'documents' ?></span>
          </div>
          <?php if (!empty($board['description'])): ?><p><?= e($board['description']) ?></p><?php endif; ?>
          <?php if ($boardLevels): ?>
            <ul class="level-list">
              <?php foreach ($boardLevels as $lvl): ?>
                <li><a href="<?= e(url('/board/' . $board['slug'] . '/' . $lvl['slug'])) ?>"><span><?= e($lvl['name']) ?></span><span class="count"><?= (int)$lvl['resource_count'] ?></span></a></li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
          <a href="<?= e(url('/board/' . $board['slug'])) ?>" class="btn btn-outline btn-sm">All <?= e($board['short_name']) ?> documents <?= icon('chevron-right', 15) ?></a>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<?php if ($recentResources): ?>
<section class="section<?= empty($collections) ? ' section-surface' : '' ?>">
  <div class="container">
    <div class="section-header">
      <div>
        <h2 class="section-title">Recently added</h2>
        <p class="section-subtitle">The latest documents published to the library.</p>
      </div>
      <?php if ($recentResources): ?>
        <a href="<?= e(url('/library?sort=recent')) ?>" class="link-arrow">View all <?= icon('chevron-right', 15) ?></a>
      <?php endif; ?>
    </div>

    <?php if ($recentResources): ?>
      <div class="resource-grid cols-6">
        <?php foreach ($recentResources as $resource): ?>
          <?= \App\Core\View::renderPartial('partials/resource_card', ['resource' => $resource]) ?>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<section class="section">
  <div class="container">
    <div class="grid-2" style="gap:40px;">
      <div>
        <div class="section-header">
          <h2 class="section-title">Most downloaded</h2>
          <?php if ($popularResources): ?><a href="<?= e(url('/library?sort=downloads')) ?>" class="link-arrow">View all <?= icon('chevron-right', 15) ?></a><?php endif; ?>
        </div>
        <?php if ($popularResources): ?>
          <ol class="rank-list">
            <?php foreach ($popularResources as $r): ?>
              <li>
                <div class="grow">
                  <a href="<?= e(url('/resource/' . $r['slug'])) ?>"><?= e($r['title']) ?></a>
                  <div class="meta"><?= e($r['board_short_name']) ?> · <?= e($r['subject_name']) ?> · <?= e($r['type_name']) ?></div>
                </div>
                <span class="dl"><?= number_format((int)$r['download_count']) ?></span>
              </li>
            <?php endforeach; ?>
          </ol>
        <?php else: ?>
          <p class="muted">Rankings appear once documents start being downloaded.</p>
        <?php endif; ?>
      </div>

      <div>
        <div class="section-header">
          <h2 class="section-title">Subjects</h2>
          <a href="<?= e(url('/subjects')) ?>" class="link-arrow">All subjects <?= icon('chevron-right', 15) ?></a>
        </div>
        <ul class="subject-index compact">
          <?php foreach ($topSubjects as $subj): ?>
            <li><a href="<?= e(url('/subject/' . $subj['slug'])) ?>"<?= (int)$subj['resource_count'] === 0 ? ' class="is-empty"' : '' ?>><span><?= e($subj['name']) ?></span><span class="count"><?= number_format((int)$subj['resource_count']) ?></span></a></li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
  </div>
</section>

<section class="section-tight" style="padding-bottom:56px;">
  <div class="container">
    <div class="callout">
      <div>
        <h2>Can’t find a paper or textbook?</h2>
        <p>Send a request with the subject, year and paper number. We publish requested material when we can source an authorised copy.</p>
      </div>
      <a href="<?= e(url('/request-resource')) ?>" class="btn btn-primary">Request a resource</a>
    </div>
  </div>
</section>
