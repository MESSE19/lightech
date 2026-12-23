<?php
use App\Models\GovernanceModel;
use App\Helpers\Format;
$ext = strtolower((string)($resource['file_extension'] ?? ''));
$review = $resource['review_status'] ?? 'unreviewed';
$hasFile = !empty($resource['uuid']) && !empty($resource['file_id']);
$isPdf = $ext === 'pdf';
$isImage = in_array($ext, ['png', 'jpg', 'jpeg'], true);
$sizeLabel = format_bytes((int)($resource['file_size'] ?? 0));
$shareUrl = $canonicalUrl ?? url('/resource/' . $resource['slug']);
$previewUrl = $hasFile ? url('/preview/' . $resource['uuid']) : null;

$paper = trim((string)($resource['paper_number'] ?? ''));
if ($paper !== '' && !empty($resource['paper_variant'])) {
    $paper .= ' (variant ' . $resource['paper_variant'] . ')';
}
$facts = array_filter([
    'Board' => $resource['board_name'] ?? null,
    'Level' => $resource['level_name'] ?? null,
    'Subject' => $resource['subject_name'] ?? null,
    'Type' => $resource['type_name'] ?? null,
    'Syllabus code' => $resource['syllabus_code'] ?? null,
    'Year' => $resource['exam_year'] ?? null,
    'Session' => $resource['exam_session'] ?? null,
    'Paper' => $paper,
    'Audience' => GovernanceModel::AUDIENCES[$resource['audience'] ?? 'all'] ?? null,
    'Skill or competency' => $resource['competency'] ?? null,
    'Language' => $resource['language'] ?? null,
    'Original publisher' => $resource['author_publisher'] ?? null,
    'Licence' => trim((string)($resource['license_type'] ?? '') . (!empty($resource['copyright_info']) ? ' — ' . $resource['copyright_info'] : '')),
], static fn($v) => $v !== null && $v !== '');

$jsonLd = [
    '@context' => 'https://schema.org',
    '@type' => 'LearningResource',
    'name' => $resource['title'],
    'description' => $resource['description'] ?: ($resource['board_short_name'] . ' ' . $resource['subject_name'] . ' ' . $resource['type_name']),
    'educationalLevel' => $resource['level_name'],
    'learningResourceType' => $resource['type_name'],
    'inLanguage' => $resource['language'] ?: 'en',
    'datePublished' => $resource['published_at'] ?: $resource['created_at'],
    'isAccessibleForFree' => true,
    'provider' => ['@type' => 'Organization', 'name' => $siteSettings['site_name'] ?? 'LightYearTech Library'],
];
?>
<script type="application/ld+json"><?= json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>

<div class="container">
  <div style="padding-top:20px;">
    <?= \App\Core\View::renderPartial('partials/breadcrumbs', ['breadcrumbs' => $breadcrumbs ?? []]) ?>
  </div>

  <div class="detail-layout">
    <div class="stack" style="gap:20px;min-width:0;">
      <?php if (!empty($flashSuccess)): ?><div class="alert alert-success" role="status"><?= e($flashSuccess) ?></div><?php endif; ?>
      <?php if (!empty($flashError)): ?><div class="alert alert-danger" role="alert"><?= e($flashError) ?></div><?php endif; ?>

      <header class="detail-head">
        <span class="eyebrow"><?= e($resource['board_short_name']) ?> · <?= e($resource['type_name']) ?></span>
        <h1><?= e($resource['title']) ?></h1>
        <div class="tags" style="margin-bottom:8px;">
          <?= \App\Core\View::renderPartial('partials/review_badge', ['status' => $review, 'withTitle' => true]) ?>
          <span class="badge badge-outline">Version <?= e($resource['version_label'] ?? '1.0') ?></span>
          <?php if (!empty($resource['last_reviewed_at'])): ?><span class="badge badge-outline">Reviewed <?= e(Format::date($resource['last_reviewed_at'])) ?></span><?php endif; ?>
        </div>
        <p class="lede"><?= e($resource['subject_name']) ?> · <?= e($resource['level_name']) ?><?= !empty($resource['exam_year']) ? ' · ' . e($resource['exam_year']) : '' ?></p>
        <?php if (($resource['content_basis'] ?? '') !== 'official'): ?>
          <p class="alert alert-warning" role="note"><strong><?= e(GovernanceModel::origin($resource)) ?>.</strong> Prepared for <?= e($resource['board_short_name']) ?> learners. It was not issued or approved by <?= e($resource['board_short_name']) ?>.</p>
        <?php endif; ?>
        <?php if (!empty($resource['description'])): ?>
          <p style="margin:12px 0 0;"><?= nl2br(e($resource['description'])) ?></p>
        <?php endif; ?>
      </header>

      <?php if ($hasFile): ?>
        <div class="dl-inline">
          <a href="<?= e(url('/download/' . $resource['uuid'])) ?>" class="btn btn-primary btn-lg"><?= icon('download', 18) ?> Download <?= e(strtoupper($ext)) ?></a>
          <p class="file-line"><?= e($sizeLabel) ?> · Free · <?= number_format((int)$resource['download_count']) ?> downloads</p>
          <div class="share-row">
            <button type="button" class="btn btn-outline btn-sm" data-share-btn data-share-url="<?= e($shareUrl) ?>" data-share-title="<?= e($resource['title']) ?>"><?= icon('share-2', 15) ?> <span>Share</span></button>
            <a href="https://wa.me/?text=<?= urlencode($resource['title'] . ' ' . $shareUrl) ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm"><?= icon('message-square', 15) ?> WhatsApp</a>
          </div>
        </div>
      <?php endif; ?>

      <?php if ($hasFile && $isPdf): ?>
        <div class="viewer" data-pdf-viewer data-src="<?= e($previewUrl) ?>">
          <div class="viewer-bar">
            <div class="group">
              <button type="button" class="icon-btn" data-zoom="out" aria-label="Zoom out"><?= icon('minus', 16) ?></button>
              <span class="page-info" data-zoom-label>100%</span>
              <button type="button" class="icon-btn" data-zoom="in" aria-label="Zoom in"><?= icon('plus', 16) ?></button>
            </div>
            <span class="page-info" data-page-info aria-live="polite"></span>
            <div class="group">
              <button type="button" class="icon-btn" data-fullscreen aria-label="Full screen"><?= icon('maximize', 16) ?></button>
              <a class="icon-btn" href="<?= e($previewUrl) ?>" target="_blank" rel="noopener" aria-label="Open in a new tab"><?= icon('external-link', 16) ?></a>
            </div>
          </div>
          <div class="viewer-status">Loading preview…</div>
          <button type="button" class="btn btn-outline btn-sm" data-load-preview hidden>Load preview (uses mobile data)</button>
          <div class="viewer-pages" tabindex="0" role="region" aria-label="Document pages"></div>
          <noscript><div class="viewer-status">Turn on JavaScript to preview this document, or <a href="<?= e($previewUrl) ?>">open the PDF</a>.</div></noscript>
        </div>
      <?php elseif ($hasFile && $isImage): ?>
        <div class="viewer">
          <div class="viewer-image"><img src="<?= e($previewUrl) ?>" alt="<?= e($resource['title']) ?>" loading="lazy"></div>
        </div>
      <?php else: ?>
        <div class="viewer">
          <div class="viewer-none">
            <div class="cover">
              <?php if (!empty($resource['thumbnail_path'])): ?>
                <img src="<?= e(url('/thumbnail/' . $resource['thumbnail_path'])) ?>" alt="" style="width:100%;height:100%;object-fit:cover;object-position:top;">
              <?php else: ?>
                <?= \App\Core\View::renderPartial('partials/doc_cover', ['resource' => $resource]) ?>
              <?php endif; ?>
            </div>
            <strong>Preview isn’t available for <?= e(strtoupper($ext ?: 'this')) ?> files</strong>
            <span class="muted small">Download the file to open it on your device.</span>
          </div>
        </div>
      <?php endif; ?>

      <?php if ($keywords): ?>
        <div class="keyword-row" aria-label="Related searches">
          <?php foreach ($keywords as $kw): ?>
            <a href="<?= e(url('/library?q=' . urlencode($kw))) ?>"><?= e($kw) ?></a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php if (!empty($versions)): ?>
        <section class="action-card" aria-labelledby="vh-title">
          <h2 class="panel-title" id="vh-title">Version history</h2>
          <ol class="version-list">
            <?php foreach ($versions as $ver): ?>
              <li>
                <span class="v-label">v<?= e($ver['version_label']) ?></span>
                <span class="v-date"><?= e(Format::date($ver['created_at'])) ?></span>
                <span class="v-notes"><?= e($ver['change_notes'] ?? '') ?></span>
              </li>
            <?php endforeach; ?>
          </ol>
        </section>
      <?php endif; ?>

      <details class="report-box" id="report"<?= !empty($flashError) ? ' open' : '' ?>>
        <summary><?= icon('flag', 15) ?> Report a problem or suggest an improvement</summary>
        <div class="report-body">
          <form action="<?= e(url('/resource/' . $resource['slug'] . '/report')) ?>" method="post">
            <?= csrf_field() ?>
            <div class="form-group">
              <label class="form-label" for="rep-reason">What’s wrong?</label>
              <select id="rep-reason" name="reason" class="form-control" required>
                <option value="content_error">Mistake in the content</option>
                <option value="improvement">Suggest an improvement</option>
                <option value="broken_link">File missing or won’t download</option>
                <option value="corrupt_file">File is corrupt or won’t open</option>
                <option value="wrong_subject">Wrong subject, level or year</option>
                <option value="poor_quality">Poor scan quality</option>
                <option value="copyright_issue">Copyright concern</option>
                <option value="other">Something else</option>
              </select>
            </div>
            <div class="form-group">
              <label class="form-label" for="rep-details">Details</label>
              <textarea id="rep-details" name="details" rows="3" class="form-control" required minlength="5" placeholder="For example: pages 4 and 5 are missing."></textarea>
            </div>
            <div class="form-row">
              <div class="form-group">
                <label class="form-label" for="rep-name">Name <span class="opt">(optional)</span></label>
                <input id="rep-name" type="text" name="reporter_name" class="form-control" autocomplete="name">
              </div>
              <div class="form-group">
                <label class="form-label" for="rep-email">Email <span class="opt">(optional)</span></label>
                <input id="rep-email" type="email" name="reporter_email" class="form-control" autocomplete="email">
              </div>
            </div>
            <button type="submit" class="btn btn-outline">Send report</button>
          </form>
        </div>
      </details>
    </div>

    <aside class="detail-aside">
      <div class="action-card primary-action">
        <?php if ($hasFile): ?>
          <a href="<?= e(url('/download/' . $resource['uuid'])) ?>" class="btn btn-primary btn-lg"><?= icon('download', 18) ?> Download <?= e(strtoupper($ext)) ?></a>
          <p class="file-line"><?= e($sizeLabel) ?> · Free · <?= number_format((int)$resource['download_count']) ?> downloads</p>
        <?php else: ?>
          <p class="file-line">The file for this document is not available right now.</p>
        <?php endif; ?>
        <div class="share-row">
          <button type="button" class="btn btn-outline btn-sm" data-share-btn data-share-url="<?= e($shareUrl) ?>" data-share-title="<?= e($resource['title']) ?>"><?= icon('share-2', 15) ?> <span>Share</span></button>
          <a href="https://wa.me/?text=<?= urlencode($resource['title'] . ' ' . $shareUrl) ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm"><?= icon('message-square', 15) ?> WhatsApp</a>
        </div>
      </div>

      <?php if ($linkedResources): ?>
        <div class="action-card">
          <h2 class="panel-title">Goes with</h2>
          <ul class="companion-list">
            <?php foreach ($linkedResources as $lr): ?>
              <li>
                <div style="min-width:0;">
                  <div class="type"><?= e($lr['type_name']) ?></div>
                  <a class="name" href="<?= e(url('/resource/' . $lr['slug'])) ?>"><?= e($lr['title']) ?></a>
                </div>
                <?php if (!empty($lr['uuid'])): ?>
                  <a href="<?= e(url('/download/' . $lr['uuid'])) ?>" class="icon-btn" aria-label="Download <?= e($lr['title']) ?>"><?= icon('download', 16) ?></a>
                <?php endif; ?>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <section class="action-card" aria-labelledby="prov-title">
        <h2 class="panel-title" id="prov-title">Status and provenance</h2>
        <div class="prov-status">
          <?= \App\Core\View::renderPartial('partials/review_badge', ['status' => $review]) ?>
          <p><?= e(GovernanceModel::REVIEW_HELP[$review] ?? '') ?> <a href="<?= e(url('/how-we-review')) ?>">How we review</a></p>
        </div>
        <dl class="facts">
          <dt>Responsible</dt><dd><?= e($resource['responsible_party'] ?: 'Not stated') ?></dd>
          <?php if (!empty($resource['reviewed_by'])): ?><dt>Reviewed by</dt><dd><?= e($resource['reviewed_by']) ?></dd><?php endif; ?>
          <dt>Last reviewed</dt><dd><?= !empty($resource['last_reviewed_at']) ? e(Format::date($resource['last_reviewed_at'])) : 'Not yet reviewed' ?></dd>
          <dt>Version</dt><dd><?= e($resource['version_label'] ?? '1.0') ?></dd>
          <dt>Published</dt><dd><?= e(Format::date($resource['published_at'] ?: $resource['created_at'])) ?></dd>
          <?php if (!empty($resource['content_basis'])): ?><dt>Based on</dt><dd><?= e(GovernanceModel::CONTENT_BASIS[$resource['content_basis']] ?? '') ?></dd><?php endif; ?>
          <?php if (!empty($resource['curriculum_alignment'])): ?><dt>Aligned to</dt><dd><?= e($resource['curriculum_alignment']) ?></dd><?php endif; ?>
        </dl>
        <?php if (!empty($resource['content_basis'])): ?><p class="prov-note"><?= e(GovernanceModel::CONTENT_BASIS_HELP[$resource['content_basis']] ?? '') ?></p><?php endif; ?>
        <?php if (!empty($resource['evidence_notes'])): ?><h3 class="prov-h">Evidence and piloting</h3><p class="prov-note"><?= nl2br(e($resource['evidence_notes'])) ?></p><?php endif; ?>
        <?php if (!empty($resource['source_references'])): ?><h3 class="prov-h">Sources</h3><ul class="prov-sources"><?php foreach (preg_split('/\R/', (string)$resource['source_references']) as $src): if (trim($src) === '') continue; ?><li><?= e(trim($src)) ?></li><?php endforeach; ?></ul><?php endif; ?>
        <?php if (!empty($resourceCollections)): ?>
          <h3 class="prov-h">In collections</h3>
          <ul class="prov-sources">
            <?php foreach ($resourceCollections as $col): ?>
              <li><a href="<?= e(url('/collection/' . $col['slug'])) ?>"><?= e($col['name']) ?></a><?= !empty($col['curator_name']) ? ' — ' . e($col['curator_name']) : '' ?></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </section>

      <div class="action-card">
        <h2 class="panel-title">Details</h2>
        <dl class="facts">
          <?php foreach ($facts as $label => $val): ?>
            <dt><?= e($label) ?></dt><dd><?= e($val) ?></dd>
          <?php endforeach; ?>
        </dl>
      </div>
    </aside>
  </div>
</div>

<?php if ($similarResources): ?>
  <section class="section section-surface">
    <div class="container">
      <div class="section-header">
        <h2 class="section-title">Related documents</h2>
        <a href="<?= e(url('/subject/' . $resource['subject_slug'])) ?>" class="link-arrow">More <?= e($resource['subject_name']) ?> <?= icon('chevron-right', 15) ?></a>
      </div>
      <div class="resource-grid">
        <?php foreach ($similarResources as $sr): ?>
          <?= \App\Core\View::renderPartial('partials/resource_card', ['resource' => $sr]) ?>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
<?php endif; ?>
