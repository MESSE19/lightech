<?php
$currentPath = defined('CURRENT_ROUTE_PATH') ? (string)CURRENT_ROUTE_PATH : '/library';
$query = $_GET;
unset($query['page']);

$lookup = static function (array $rows, string $value, string $labelKey = 'name'): string {
    foreach ($rows as $row) {
        if ((string)$row['slug'] === $value || (string)$row['id'] === $value) {
            return (string)$row[$labelKey];
        }
    }
    return $value;
};

// Chips for filters the visitor chose (not the ones fixed by the page, e.g. /zimsec).
$chipDefs = [
    'q' => static fn(string $v): string => '“' . $v . '”',
    'board' => static fn(string $v): string => $lookup($boards, $v, 'short_name'),
    'level' => static fn(string $v): string => $lookup($levels, $v),
    'subject' => static fn(string $v): string => $lookup($subjects, $v),
    'type' => static fn(string $v): string => $lookup($resourceTypes, $v),
    'year' => static fn(string $v): string => $v,
    'session' => static fn(string $v): string => $v,
    'paper' => static fn(string $v): string => 'Paper ' . preg_replace('/^paper\s*/i', '', $v),
    'language' => static fn(string $v): string => $v,
    'format' => static fn(string $v): string => strtoupper($v),
    'audience' => static fn(string $v): string => 'For ' . strtolower(\App\Models\GovernanceModel::AUDIENCES[$v] ?? $v),
    'review' => static fn(string $v): string => $v === 'reviewed' ? 'Validated or approved' : \App\Models\GovernanceModel::reviewLabel($v),
    'collection' => static fn(string $v): string => $lookup($collections, $v),
];
$chips = [];
foreach ($chipDefs as $key => $label) {
    $val = isset($_GET[$key]) ? trim((string)$_GET[$key]) : '';
    if ($val === '') {
        continue;
    }
    $without = $query;
    unset($without[$key]);
    $chips[] = ['label' => $label($val), 'url' => url($currentPath) . ($without ? '?' . http_build_query($without) : '')];
}
$activeCount = count(array_filter(['level', 'subject', 'type', 'year', 'session', 'paper', 'language', 'format', 'board', 'audience', 'review', 'collection'], static fn($k) => !empty($_GET[$k])));
$moreOpen = !empty($filters['session']) || !empty($filters['paper']) || !empty($filters['language']) || !empty($filters['format']);
$boardSelected = $filters['board'] !== '';

$total = (int)$results['total'];
$page = (int)$results['page'];
$pages = (int)$results['total_pages'];
$from = $total ? (($page - 1) * (int)$results['per_page']) + 1 : 0;
$to = $from ? $from + count($results['items']) - 1 : 0;

$pageUrl = static function (int $p) use ($query, $currentPath): string {
    $q = $query;
    if ($p > 1) {
        $q['page'] = $p;
    }
    return url($currentPath) . ($q ? '?' . http_build_query($q) : '');
};
$window = [];
if ($pages > 1) {
    $window = array_unique(array_filter([1, $page - 1, $page, $page + 1, $pages], static fn($p) => $p >= 1 && $p <= $pages));
    sort($window);
}
?>
<?= \App\Core\View::renderPartial('partials/page_head', ['breadcrumbs' => $breadcrumbs ?? [], 'heading' => $heading, 'intro' => $subheading]) ?>
<?php if (!empty($collectionMeta)): ?>
  <div class="collection-meta">
    <div class="container">
      <?= icon('users', 16) ?>
      <?php if (!empty($collectionMeta['curator_name'])): ?>
        <span>Responsible for this collection: <strong><?= e($collectionMeta['curator_name']) ?></strong><?= !empty($collectionMeta['curator_role']) ? ', ' . e($collectionMeta['curator_role']) : '' ?><?php if (!empty($collectionMeta['curator_email'])): ?> · <a href="mailto:<?= e($collectionMeta['curator_email']) ?>"><?= e($collectionMeta['curator_email']) ?></a><?php endif; ?></span>
      <?php else: ?>
        <span>The person responsible for this collection will be announced.</span>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<div class="container">
  <div class="library-layout">
    <aside id="filterPanel" class="filter-panel" aria-label="Filters">
      <div class="filter-panel-head">
        <h2>Filter</h2>
        <button type="button" class="btn btn-ghost btn-sm mobile-only" data-close-filters><?= icon('x', 16) ?> Close</button>
      </div>

      <form action="<?= e(url('/library')) ?>" method="get" data-autosubmit>
        <div class="form-group">
          <label class="form-label" for="f-q">Keywords</label>
          <input id="f-q" type="search" name="q" class="form-control" value="<?= e($filters['q']) ?>" placeholder="Title, code or topic">
        </div>

        <div class="form-group">
          <label class="form-label" for="f-board">Exam board</label>
          <select id="f-board" name="board" class="form-control" data-board-target="f-level" data-slug-values data-levels-api="<?= e(url('/api/levels')) ?>">
            <option value="">All boards</option>
            <?php foreach ($boards as $b): ?>
              <option value="<?= e($b['slug']) ?>" data-id="<?= (int)$b['id'] ?>" <?= ($filters['board'] === $b['slug'] || (string)$filters['board'] === (string)$b['id']) ? 'selected' : '' ?>><?= e($b['short_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="f-level">Level</label>
          <select id="f-level" name="level" class="form-control">
            <option value="">All levels</option>
            <?php foreach ($levels as $l): ?>
              <option value="<?= e($l['slug']) ?>" <?= ($filters['level'] === $l['slug'] || (string)$filters['level'] === (string)$l['id']) ? 'selected' : '' ?>><?= $boardSelected ? '' : e($l['board_short_name']) . ' · ' ?><?= e($l['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="f-subject">Subject</label>
          <select id="f-subject" name="subject" class="form-control">
            <option value="">All subjects</option>
            <?php foreach ($subjects as $s): ?>
              <option value="<?= e($s['slug']) ?>" <?= ($filters['subject'] === $s['slug'] || (string)$filters['subject'] === (string)$s['id']) ? 'selected' : '' ?>><?= e($s['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="f-type">Document type</label>
          <select id="f-type" name="type" class="form-control">
            <option value="">All types</option>
            <?php foreach ($resourceTypes as $t): ?>
              <option value="<?= e($t['slug']) ?>" <?= ($filters['type'] === $t['slug'] || (string)$filters['type'] === (string)$t['id']) ? 'selected' : '' ?>><?= e($t['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="f-year">Year</label>
          <select id="f-year" name="year" class="form-control">
            <option value="">Any year</option>
            <?php foreach ($facets['years'] as $yr): ?>
              <option value="<?= e($yr) ?>" <?= (string)$filters['year'] === (string)$yr ? 'selected' : '' ?>><?= e($yr) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="f-audience">For</label>
          <select id="f-audience" name="audience" class="form-control">
            <option value="">Learners and teachers</option>
            <option value="learners" <?= $filters['audience'] === 'learners' ? 'selected' : '' ?>>Learners</option>
            <option value="teachers" <?= $filters['audience'] === 'teachers' ? 'selected' : '' ?>>Teachers</option>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="f-review">Review status</label>
          <select id="f-review" name="review" class="form-control">
            <option value="">Any status</option>
            <option value="reviewed" <?= $filters['review'] === 'reviewed' ? 'selected' : '' ?>>Validated or approved only</option>
            <?php foreach (\App\Models\GovernanceModel::REVIEW_STATUSES as $rk => $rl): ?>
              <option value="<?= e($rk) ?>" <?= $filters['review'] === $rk ? 'selected' : '' ?>><?= e($rl) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <?php if (!empty($collections) && empty($collectionMeta)): ?>
          <div class="form-group">
            <label class="form-label" for="f-collection">Collection</label>
            <select id="f-collection" name="collection" class="form-control">
              <option value="">All collections</option>
              <?php foreach ($collections as $col): ?>
                <option value="<?= e($col['slug']) ?>" <?= $filters['collection'] === $col['slug'] ? 'selected' : '' ?>><?= e($col['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php elseif (!empty($collectionMeta)): ?>
          <input type="hidden" name="collection" value="<?= e($collectionMeta['slug']) ?>">
        <?php endif; ?>

        <details<?= $moreOpen ? ' open' : '' ?>>
          <summary>More filters</summary>
          <div class="form-group">
            <label class="form-label" for="f-session">Exam session</label>
            <select id="f-session" name="session" class="form-control">
              <option value="">Any session</option>
              <?php foreach ($facets['sessions'] as $sess): ?>
                <option value="<?= e($sess) ?>" <?= $filters['session'] === $sess ? 'selected' : '' ?>><?= e($sess) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label" for="f-paper">Paper</label>
            <select id="f-paper" name="paper" class="form-control">
              <option value="">Any paper</option>
              <?php foreach ($facets['papers'] as $p): ?>
                <option value="<?= e($p) ?>" <?= $filters['paper'] === $p ? 'selected' : '' ?>><?= e($p) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label" for="f-language">Language</label>
            <select id="f-language" name="language" class="form-control">
              <option value="">Any language</option>
              <?php foreach ($facets['languages'] as $lang): ?>
                <option value="<?= e($lang) ?>" <?= $filters['language'] === $lang ? 'selected' : '' ?>><?= e($lang) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label" for="f-format">File format</label>
            <select id="f-format" name="format" class="form-control">
              <option value="">Any format</option>
              <?php foreach ($facets['formats'] as $fmt): ?>
                <option value="<?= e($fmt) ?>" <?= strtolower($filters['format']) === strtolower((string)$fmt) ? 'selected' : '' ?>><?= e(strtoupper((string)$fmt)) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </details>

        <?php if (!empty($filters['sort']) && $filters['sort'] !== 'recent'): ?><input type="hidden" name="sort" value="<?= e($filters['sort']) ?>"><?php endif; ?>

        <div class="filter-actions">
          <button type="submit" class="btn btn-primary">Show results</button>
          <a href="<?= e(url('/library')) ?>" class="btn btn-outline">Reset</a>
        </div>
      </form>
    </aside>

    <section aria-label="Results">
      <div class="search-box-wrap" style="max-width:none;margin-bottom:16px;">
        <form action="<?= e(url($currentPath)) ?>" method="get" class="search-box" role="search" aria-label="Library search">
          <?= icon('search', 18) ?>
          <label class="sr-only" for="lib-q">Search</label>
          <input id="lib-q" type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Search by title, subject, syllabus code, year or paper"
                 data-search-suggest data-suggest-url="<?= e(url('/api/search-suggest')) ?>" data-resource-base="<?= e(url('/resource/')) ?>">
          <?php foreach ($query as $k => $v): if ($k === 'q' || is_array($v) || $v === '') continue; ?>
            <input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>">
          <?php endforeach; ?>
          <button type="submit" class="btn btn-primary btn-sm">Search</button>
        </form>
        <div class="search-suggestions" role="listbox"></div>
      </div>

      <div class="results-bar">
        <div class="results-count">
          <?php if ($total): ?>
            Showing <strong><?= number_format($from) ?>–<?= number_format($to) ?></strong> of <strong><?= number_format($total) ?></strong>
          <?php else: ?>
            No documents found
          <?php endif; ?>
        </div>
        <div class="results-tools">
          <button type="button" class="btn btn-outline btn-sm mobile-only" data-open-filters>
            <?= icon('filter', 15) ?> Filters<?= $activeCount ? ' (' . $activeCount . ')' : '' ?>
          </button>
          <form action="<?= e(url($currentPath)) ?>" method="get" data-autosubmit data-autosubmit-always>
            <?php foreach ($query as $k => $v): if ($k === 'sort' || is_array($v) || $v === '') continue; ?>
              <input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>">
            <?php endforeach; ?>
            <label class="sr-only" for="sort">Sort by</label>
            <select id="sort" name="sort">
              <?php if ($filters['q'] !== ''): ?><option value="relevance" <?= $filters['sort'] === 'relevance' ? 'selected' : '' ?>>Best match</option><?php endif; ?>
              <option value="recent" <?= $filters['sort'] === 'recent' ? 'selected' : '' ?>>Newest</option>
              <option value="downloads" <?= $filters['sort'] === 'downloads' ? 'selected' : '' ?>>Most downloaded</option>
              <option value="year" <?= $filters['sort'] === 'year' ? 'selected' : '' ?>>Exam year</option>
              <option value="title" <?= $filters['sort'] === 'title' ? 'selected' : '' ?>>Title A–Z</option>
            </select>
            <noscript><button type="submit" class="btn btn-outline btn-sm">Sort</button></noscript>
          </form>
          <div class="view-toggle" role="group" aria-label="Layout">
            <button type="button" data-view-mode="grid" aria-pressed="true" aria-label="Grid view"><?= icon('grid', 16) ?></button>
            <button type="button" data-view-mode="list" aria-pressed="false" aria-label="List view"><?= icon('list', 16) ?></button>
          </div>
        </div>
      </div>

      <?php if ($chips): ?>
        <div class="active-filters">
          <?php foreach ($chips as $chip): ?>
            <a class="filter-chip" href="<?= e($chip['url']) ?>" aria-label="Remove filter <?= e($chip['label']) ?>"><?= e($chip['label']) ?> <?= icon('x', 14) ?></a>
          <?php endforeach; ?>
          <a class="filter-chip-clear" href="<?= e(url($currentPath)) ?>">Clear all</a>
        </div>
      <?php endif; ?>

      <?php if ($results['items']): ?>
        <h2 class="sr-only">Results</h2>
        <div id="resourcesContainer" class="resource-grid">
          <?php foreach ($results['items'] as $resource): ?>
            <?= \App\Core\View::renderPartial('partials/resource_card', ['resource' => $resource]) ?>
          <?php endforeach; ?>
        </div>

        <?php if ($pages > 1): ?>
          <nav class="pagination" aria-label="Pages">
            <a class="page-link<?= $page <= 1 ? ' disabled' : '' ?>" href="<?= e($pageUrl(max(1, $page - 1))) ?>" aria-label="Previous page"><?= icon('chevron-left', 16) ?></a>
            <?php $prev = 0; foreach ($window as $p): ?>
              <?php if ($prev && $p - $prev > 1): ?><span class="page-gap">…</span><?php endif; ?>
              <a class="page-link<?= $p === $page ? ' active' : '' ?>" href="<?= e($pageUrl($p)) ?>"<?= $p === $page ? ' aria-current="page"' : '' ?>><?= $p ?></a>
            <?php $prev = $p; endforeach; ?>
            <a class="page-link<?= $page >= $pages ? ' disabled' : '' ?>" href="<?= e($pageUrl(min($pages, $page + 1))) ?>" aria-label="Next page"><?= icon('chevron-right', 16) ?></a>
          </nav>
        <?php endif; ?>
      <?php else: ?>
        <div class="empty-state">
          <?= icon('search', 32) ?>
          <?php if (!empty($collectionMeta) && !$chips): ?>
            <h3>This collection is being prepared</h3>
            <p><?= e($siteSettings['empty_state_note'] ?? '') ?></p>
          <?php elseif ((int)($libraryTotal ?? 1) === 0 && !$chips): ?>
            <h3>The first documents are on their way</h3>
            <p><?= e($siteSettings['empty_state_note'] ?? '') ?></p>
          <?php else: ?>
            <h3>Nothing matches yet</h3>
            <p>Try fewer keywords or remove a filter. If the document isn’t in the library, request it and we’ll look for an authorised copy.</p>
          <?php endif; ?>
          <div class="row" style="justify-content:center;">
            <?php if ($chips): ?><a href="<?= e(url($currentPath)) ?>" class="btn btn-outline btn-sm">Clear filters</a><?php endif; ?>
            <a href="<?= e(url('/request-resource')) ?>" class="btn btn-primary btn-sm">Request this document</a>
          </div>
        </div>
      <?php endif; ?>
    </section>
  </div>
</div>
