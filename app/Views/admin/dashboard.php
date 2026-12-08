<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:20px;">
  <div>
    <h1 style="margin:0;font-size:1.5rem;color:var(--primary-dark);">Overview</h1>
    <p style="margin:2px 0 0;color:var(--text-muted);font-size:0.9rem;">Library size, downloads and items waiting for you.</p>
  </div>
  <div style="display:flex;gap:8px;flex-wrap:wrap;">
    <a href="<?= e(url('/admin/upload')) ?>" class="btn btn-primary btn-sm"><?= icon('upload-cloud', 16) ?> Upload</a>
    <a href="<?= e(url('/admin/bulk-upload')) ?>" class="btn btn-secondary btn-sm"><?= icon('file-plus', 16) ?> Bulk upload</a>
  </div>
</div>

<div class="grid-4" style="margin-bottom:20px;">
  <div class="stat-card">
    <div class="stat-value"><?= number_format((int)$metrics['published']) ?></div>
    <div class="stat-label">Published</div>
  </div>
  <div class="stat-card">
    <div class="stat-value"><?= number_format((int)$metrics['unpublished']) ?></div>
    <div class="stat-label">Drafts and unpublished</div>
  </div>
  <div class="stat-card">
    <div class="stat-value"><?= number_format((int)$metrics['totalDownloads']) ?></div>
    <div class="stat-label">All-time downloads</div>
  </div>
  <div class="stat-card">
    <div class="stat-value"><?= number_format((int)$metrics['downloadsToday']) ?></div>
    <div class="stat-label">Downloads today</div>
  </div>
  <div class="stat-card">
    <div class="stat-value"><?= number_format((int)$metrics['monthlyDownloads']) ?></div>
    <div class="stat-label">Downloads this month</div>
  </div>
  <div class="stat-card">
    <div class="stat-value"><?= format_bytes((int)$storageBytes) ?></div>
    <div class="stat-label">Storage used</div>
  </div>
  <div class="stat-card">
    <div class="stat-value"><?= number_format((int)$metrics['pendingRequests']) ?></div>
    <div class="stat-label">Open requests</div>
  </div>
  <div class="stat-card">
    <div class="stat-value"><?= number_format((int)$metrics['openReports']) ?></div>
    <div class="stat-label">Open reports</div>
  </div>
</div>

<!-- 14-Day Download Trend Chart -->
<div class="card" style="margin-bottom:20px;">
  <h2 style="margin:0 0 12px;font-size:1.05rem;color:var(--primary-dark);">Downloads, last 14 days</h2>
  <?php
    $maxCnt = 1;
    foreach ($trend as $pt) {
        if ($pt['count'] > $maxCnt) $maxCnt = $pt['count'];
    }
  ?>
  <div style="display:flex;align-items:flex-end;gap:8px;height:160px;padding-top:14px;border-bottom:1px solid var(--border);">
    <?php foreach ($trend as $pt):
      $pct = (int)round(($pt['count'] / $maxCnt) * 100);
      $h = max(4, (int)round($pct * 1.2));
    ?>
      <div style="flex:1;display:flex;flex-direction:column;align-items:center;gap:4px;" title="<?= e($pt['label'] . ': ' . $pt['count'] . ' downloads') ?>">
        <span style="font-size:0.7rem;color:var(--text-muted);font-weight:700;"><?= (int)$pt['count'] ?></span>
        <div style="width:100%;max-width:34px;height:<?= $h ?>px;background:var(--primary-light);border-radius:3px 3px 0 0;"></div>
        <span style="font-size:0.65rem;color:var(--text-muted);white-space:nowrap;"><?= e($pt['label']) ?></span>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<div class="grid-2" style="margin-bottom:20px;">
  <div class="card">
    <h2 style="margin:0 0 12px;font-size:1.05rem;color:var(--primary-dark);">By exam board</h2>
    <table class="admin-table">
      <thead><tr><th>Board</th><th>Resources</th><th>Downloads</th></tr></thead>
      <tbody>
        <?php foreach ($boardStats as $bs): ?>
          <tr>
            <td><strong><?= e($bs['short_name']) ?></strong> &middot; <?= e($bs['name']) ?></td>
            <td><?= number_format((int)$bs['resource_count']) ?></td>
            <td><?= number_format((int)$bs['total_downloads']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div class="card">
    <h2 style="margin:0 0 12px;font-size:1.05rem;color:var(--primary-dark);">Top subjects</h2>
    <?php if ($topSubjects): ?>
      <table class="admin-table">
        <thead><tr><th>Subject</th><th>Resources</th><th>Downloads</th></tr></thead>
        <tbody>
          <?php foreach ($topSubjects as $ts): ?>
            <tr>
              <td><strong><?= e($ts['name']) ?></strong></td>
              <td><?= number_format((int)$ts['resource_count']) ?></td>
              <td><?= number_format((int)$ts['total_downloads']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php else: ?>
      <p style="margin:0;color:var(--text-muted);">No subject resource statistics recorded yet.</p>
    <?php endif; ?>
  </div>
</div>

<div class="grid-2">
  <div class="card">
    <h2 style="margin:0 0 12px;font-size:1.05rem;color:var(--primary-dark);">Recent uploads</h2>
    <?php if ($recentUploads): ?>
      <table class="admin-table">
        <thead><tr><th>Title</th><th>Status</th><th>Date</th></tr></thead>
        <tbody>
          <?php foreach ($recentUploads as $ru): ?>
            <tr>
              <td><a href="<?= e(url('/admin/resources/' . $ru['id'] . '/edit')) ?>"><?= e($ru['title']) ?></a></td>
              <td><span class="badge <?= $ru['status'] === 'published' ? 'badge-success' : 'badge-warning' ?>"><?= e($ru['status']) ?></span></td>
              <td><?= \App\Helpers\Format::date($ru['created_at']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php else: ?>
      <p style="margin:0;color:var(--text-muted);">No uploads yet.</p>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2 style="margin:0 0 12px;font-size:1.05rem;color:var(--primary-dark);">Most downloaded</h2>
    <?php if ($popularResources): ?>
      <table class="admin-table">
        <thead><tr><th>Title</th><th>Board</th><th>Downloads</th></tr></thead>
        <tbody>
          <?php foreach ($popularResources as $pr): ?>
            <tr>
              <td><a href="<?= e(url('/admin/resources/' . $pr['id'] . '/edit')) ?>"><?= e($pr['title']) ?></a></td>
              <td><?= e($pr['board_short_name']) ?></td>
              <td><?= number_format((int)$pr['download_count']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php else: ?>
      <p style="margin:0;color:var(--text-muted);">No popular resources yet.</p>
    <?php endif; ?>
  </div>
</div>
