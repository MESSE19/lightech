<?php
$ext = strtolower((string)($resource['file_extension'] ?? ''));
$detailUrl = url('/resource/' . $resource['slug']);
$kicker = array_filter([$resource['type_name'] ?? null, !empty($resource['exam_year']) ? (string)$resource['exam_year'] : null]);
$sub = array_filter([$resource['subject_name'] ?? null, $resource['level_name'] ?? null]);
$thumb = (string)($resource['thumbnail_path'] ?? '');
$pdfSrc = ($thumb === '' && $ext === 'pdf' && !empty($resource['uuid'])) ? url('/preview/' . $resource['uuid']) : null;
?>
<article class="resource-card">
  <div class="cover"<?= $pdfSrc ? ' data-pdf="' . e($pdfSrc) . '"' : '' ?>>
    <?php if ($thumb !== ''): ?>
      <img src="<?= e(url('/thumbnail/' . $thumb)) ?>" alt="" loading="lazy" decoding="async" width="360" height="480">
    <?php else: ?>
      <?= \App\Core\View::renderPartial('partials/doc_cover', ['resource' => $resource]) ?>
    <?php endif; ?>
    <?php if ($ext !== ''): ?><span class="cover-format"><?= e(strtoupper($ext)) ?></span><?php endif; ?>
  </div>
  <div class="body">
    <div class="kicker"><strong><?= e($resource['board_short_name'] ?? '') ?></strong><?= $kicker ? ' · ' . e(implode(' · ', $kicker)) : '' ?></div>
    <h3 class="title"><a href="<?= e($detailUrl) ?>"><?= e($resource['title']) ?></a></h3>
    <div class="sub"><?= e(implode(' · ', $sub)) ?><?= !empty($resource['syllabus_code']) ? ' · ' . e($resource['syllabus_code']) : '' ?></div>
    <div class="card-review"><?= \App\Core\View::renderPartial('partials/review_badge', ['status' => $resource['review_status'] ?? 'unreviewed']) ?> <span class="small muted"><?= e(\App\Models\GovernanceModel::origin($resource)) ?></span></div>
  </div>
</article>
