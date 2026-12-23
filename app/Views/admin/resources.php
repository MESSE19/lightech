<?php
$trashed = !empty($filters['trashed']);
$statusTab = static function (string $value, string $label) use ($filters): string {
    $q = array_filter(['q' => $filters['q'], 'board' => $filters['board'], 'status' => $value]);
    $active = ($filters['status'] ?? '') === $value && empty($filters['trashed']);
    return '<a href="' . e(url('/admin/resources') . ($q ? '?' . http_build_query($q) : '')) . '" class="' . ($active ? 'active' : '') . '">' . e($label) . '</a>';
};
$pages = (int)$results['total_pages'];
$page = (int)$results['page'];
?>
<div class="admin-page-head">
  <div>
    <h1><?= $trashed ? 'Trash' : 'Documents' ?></h1>
    <p><?= number_format((int)$results['total']) ?> <?= (int)$results['total'] === 1 ? 'document' : 'documents' ?><?= $trashed ? ' in trash' : '' ?></p>
  </div>
  <div class="row">
    <?php if ($trashed): ?>
      <a href="<?= e(url('/admin/resources')) ?>" class="btn btn-outline btn-sm"><?= icon('chevron-left', 15) ?> Back to documents</a>
    <?php else: ?>
      <a href="<?= e(url('/admin/resources?trashed=1')) ?>" class="btn btn-ghost btn-sm"><?= icon('trash-2', 15) ?> Trash</a>
      <?php if (\App\Services\AuthService::can('resources.upload')): ?>
      <a href="<?= e(url('/admin/bulk-upload')) ?>" class="btn btn-outline btn-sm"><?= icon('file-plus', 15) ?> Bulk upload</a>
      <a href="<?= e(url('/admin/upload')) ?>" class="btn btn-primary btn-sm"><?= icon('plus', 15) ?> Upload</a>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<form action="<?= e(url('/admin/resources')) ?>" method="get" class="toolbar">
  <?php if ($trashed): ?><input type="hidden" name="trashed" value="1"><?php endif; ?>
  <?php if (!$trashed): ?>
    <div class="tabs" role="tablist">
      <?= $statusTab('', 'All') ?>
      <?= $statusTab('published', 'Published') ?>
      <?= $statusTab('draft', 'Drafts') ?>
      <?= $statusTab('unpublished', 'Unpublished') ?>
    </div>
    <?php if (!empty($filters['status'])): ?><input type="hidden" name="status" value="<?= e($filters['status']) ?>"><?php endif; ?>
  <?php endif; ?>
  <input type="search" name="q" value="<?= e($filters['q']) ?>" class="form-control" placeholder="Search title, code or subject" aria-label="Search documents">
  <select name="board" class="form-control" aria-label="Exam board">
    <option value="">All boards</option>
    <?php foreach ($boards as $b): ?>
      <option value="<?= e($b['slug']) ?>" <?= $filters['board'] === $b['slug'] ? 'selected' : '' ?>><?= e($b['short_name']) ?></option>
    <?php endforeach; ?>
  </select>
  <button type="submit" class="btn btn-secondary btn-sm">Apply</button>
</form>

<div class="card" style="padding:0;overflow:hidden;">
  <div class="table-wrap">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Document</th>
          <th>Board / level</th>
          <th>Subject / type</th>
          <th>Status</th>
          <th style="text-align:right;">Downloads</th>
          <th><span class="sr-only">Actions</span></th>
        </tr>
      </thead>
      <tbody>
        <?php if ($results['items']): foreach ($results['items'] as $r):
          $ext = strtolower((string)($r['file_extension'] ?? ''));
          $needsCover = !$trashed && empty($r['thumbnail_path']) && $ext === 'pdf' && !empty($r['file_id']);
          $statusClass = ['published' => 'badge-success', 'draft' => 'badge-outline', 'unpublished' => 'badge-warning'][$r['status']] ?? 'badge-outline';
        ?>
          <tr>
            <td>
              <div class="doc-cell">
                <?php if (!empty($r['thumbnail_path'])): ?>
                  <span class="doc-thumb"><img src="<?= e(url('/thumbnail/' . $r['thumbnail_path'])) ?>" alt="" loading="lazy"></span>
                <?php elseif ($needsCover): ?>
                  <span class="doc-thumb pending" data-cover-job
                        data-src="<?= e(url('/admin/resources/' . $r['id'] . '/file')) ?>"
                        data-post="<?= e(url('/admin/resources/' . $r['id'] . '/cover')) ?>"><span class="ext">PDF</span></span>
                <?php else: ?>
                  <span class="doc-thumb"><span class="ext"><?= e(strtoupper($ext ?: '—')) ?></span></span>
                <?php endif; ?>
                <div style="min-width:0;">
                  <a class="t" href="<?= e(url('/admin/resources/' . $r['id'] . '/edit')) ?>"><?= e($r['title']) ?></a>
                  <div class="m"><?= e(implode(' · ', array_filter([$r['syllabus_code'] ?? '', $r['exam_year'] ?? '', $r['paper_number'] ?? '', strtoupper($ext), format_bytes((int)($r['file_size'] ?? 0))]))) ?></div>
                </div>
              </div>
            </td>
            <td><?= e($r['board_short_name']) ?><div class="small muted"><?= e($r['level_name']) ?></div></td>
            <td><?= e($r['subject_name']) ?><div class="small muted"><?= e($r['type_name']) ?></div></td>
            <td><span class="badge <?= $statusClass ?>"><?= e($r['status']) ?></span><div class="small muted"><?= e(\App\Models\GovernanceModel::reviewLabel($r['review_status'] ?? null)) ?><?= $r['status'] === 'published' && !\App\Models\GovernanceModel::canPublish($r['review_status'] ?? null, $r['content_basis'] ?? null) ? '. Hidden from the public until reviewed' : '' ?></div></td>
            <td style="text-align:right;font-variant-numeric:tabular-nums;"><?= number_format((int)$r['download_count']) ?></td>
            <td>
              <div class="row-actions">
                <?php if (!$trashed): ?>
                  <?php if ($r['status'] === 'published'): ?>
                    <a href="<?= e(url('/resource/' . $r['slug'])) ?>" target="_blank" rel="noopener" class="icon-btn" style="width:32px;height:32px;" aria-label="View on site" title="View on site"><?= icon('eye', 15) ?></a>
                  <?php endif; ?>
                  <a href="<?= e(url('/admin/resources/' . $r['id'] . '/edit')) ?>" class="btn btn-sm btn-outline">Edit</a>
                  <?php if (\App\Services\AuthService::can('resources.publish')): ?>
                  <form action="<?= e(url('/admin/resources/' . $r['id'] . '/status')) ?>" method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="status" value="<?= $r['status'] === 'published' ? 'unpublished' : 'published' ?>">
                    <button type="submit" class="btn btn-sm btn-secondary"><?= $r['status'] === 'published' ? 'Unpublish' : 'Publish' ?></button>
                  </form>
                  <?php endif; if (\App\Services\AuthService::can('resources.delete')): ?>
                  <form action="<?= e(url('/admin/resources/' . $r['id'] . '/delete')) ?>" method="post" data-confirm="Move “<?= e($r['title']) ?>” to the trash?">
                    <?= csrf_field() ?>
                    <button type="submit" class="icon-btn" style="width:32px;height:32px;color:var(--danger);" aria-label="Move to trash" title="Move to trash"><?= icon('trash-2', 15) ?></button>
                  </form>
                  <?php endif; ?>
                <?php else: ?>
                  <?php if (\App\Services\AuthService::can('resources.restore')): ?>
                  <form action="<?= e(url('/admin/resources/' . $r['id'] . '/restore')) ?>" method="post">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-sm btn-secondary">Restore</button>
                  </form>
                  <?php endif; if (\App\Services\AuthService::can('resources.purge')): ?>
                  <form action="<?= e(url('/admin/resources/' . $r['id'] . '/purge')) ?>" method="post" data-confirm="Permanently delete “<?= e($r['title']) ?>” and its file? This cannot be undone.">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-sm btn-danger">Delete forever</button>
                  </form>
                  <?php endif; ?>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; else: ?>
          <tr><td colspan="6" style="text-align:center;padding:40px;" class="muted"><?= $trashed ? 'The trash is empty.' : 'No documents match these filters.' ?></td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($pages > 1): ?>
  <nav class="pagination" aria-label="Pages">
    <?php for ($p = 1; $p <= $pages; $p++):
      $q = array_filter(['q' => $filters['q'], 'board' => $filters['board'], 'status' => $filters['status'], 'trashed' => $trashed ? '1' : '', 'page' => $p > 1 ? $p : '']); ?>
      <a class="page-link<?= $p === $page ? ' active' : '' ?>" href="<?= e(url('/admin/resources') . ($q ? '?' . http_build_query($q) : '')) ?>"><?= $p ?></a>
    <?php endfor; ?>
  </nav>
<?php endif; ?>

<div id="coverStatus" class="cover-status" role="status" aria-live="polite" hidden></div>
