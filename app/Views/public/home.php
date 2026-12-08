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
?>
<section class="hero">
  <div class="container">
    <span class="eyebrow">ZIMSEC &amp; Cambridge</span>
    <h1>Past papers, marking schemes and textbooks in one library.</h1>
    <p class="hero-lede">Search by subject, syllabus code, year or paper number. Preview any document before you download it. No account needed.</p>

    <div class="search-box-wrap">
      <form action="<?= e(url('/library')) ?>" method="get" class="search-box search-box-lg" role="search">
        <?= icon('search', 20) ?>
        <label class="sr-only" for="home-q">Search the library</label>
        <input id="home-q" type="search" name="q" placeholder="Try “0580 paper 2 2023” or “O Level Biology”"
               data-search-suggest
               data-suggest-url="<?= e(url('/api/search-suggest')) ?>"
               data-resource-base="<?= e(url('/resource/')) ?>">
        <button type="submit" class="btn btn-primary">Search</button>
      </form>
      <div class="search-suggestions" role="listbox"></div>
    </div>

    <?php if ($popularTypes): ?>
      <div class="quick-links">
        <span>Browse:</span>
        <?php foreach ($popularTypes as $t): ?>
          <a href="<?= e(url('/library?type=' . urlencode($t['slug']))) ?>"><?= e($t['name']) ?></a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($hasResources): ?>
      <div class="hero-meta">
        <span><strong><?= number_format((int)$stats['resources']) ?></strong> documents</span>
        <span><strong><?= number_format((int)$stats['subjects']) ?></strong> subjects</span>
        <?php if ((int)$stats['downloads'] > 0): ?>
          <span><strong><?= number_format((int)$stats['downloads']) ?></strong> downloads</span>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<section class="section">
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

<section class="section section-surface">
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
    <?php else: ?>
      <div class="empty-state">
        <?= icon('book-open', 32) ?>
        <h3>The shelves are being stocked</h3>
        <p>Documents will appear here as soon as they are published. Tell us what you need and we will prioritise it.</p>
        <a href="<?= e(url('/request-resource')) ?>" class="btn btn-primary btn-sm">Request a resource</a>
      </div>
    <?php endif; ?>
  </div>
</section>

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
