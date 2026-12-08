<h1 style="margin:0 0 16px;font-size:1.45rem;color:var(--primary-dark);">Download Analytics</h1>

<div class="grid-4" style="margin-bottom:20px;">
  <div class="stat-card"><div class="stat-value"><?= number_format((int)$metrics['totalDownloads']) ?></div><div class="stat-label">All-Time Downloads</div></div>
  <div class="stat-card"><div class="stat-value"><?= number_format((int)$metrics['downloadsToday']) ?></div><div class="stat-label">Downloads Today</div></div>
  <div class="stat-card"><div class="stat-value"><?= number_format((int)$metrics['monthlyDownloads']) ?></div><div class="stat-label">This Month</div></div>
  <div class="stat-card"><div class="stat-value"><?= number_format((int)$metrics['published']) ?></div><div class="stat-label">Published Files</div></div>
</div>

<div class="card" style="margin-bottom:20px;">
  <h2 style="margin:0 0 12px;font-size:1.05rem;color:var(--primary-dark);">30-Day Daily Downloads</h2>
  <?php $max = max(1, ...array_map(fn($x) => (int)$x['count'], $trend)); ?>
  <div style="display:flex;align-items:flex-end;gap:4px;height:150px;overflow-x:auto;border-bottom:1px solid var(--border);padding-top:10px;">
    <?php foreach ($trend as $pt): $h = max(3, (int)round(($pt['count'] / $max) * 120)); ?>
      <div style="flex:1;min-width:12px;display:flex;flex-direction:column;align-items:center;" title="<?= e($pt['label'] . ': ' . $pt['count']) ?>">
        <div style="width:100%;height:<?= $h ?>px;background:var(--primary);border-radius:4px 4px 0 0;"></div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<div class="card" style="overflow-x:auto;">
  <h2 style="margin:0 0 12px;font-size:1.05rem;color:var(--primary-dark);">Recent Downloads Log</h2>
  <table class="admin-table">
    <thead><tr><th>Resource</th><th>Format</th><th>Size</th><th>Downloaded At</th></tr></thead>
    <tbody>
      <?php if ($recentDownloads): foreach ($recentDownloads as $d): ?>
        <tr>
          <td><a href="<?= e(url('/resource/' . $d['slug'])) ?>" target="_blank"><?= e($d['title']) ?></a></td>
          <td><?= strtoupper(e($d['file_extension'])) ?></td>
          <td><?= format_bytes((int)$d['bytes_sent']) ?></td>
          <td><?= \App\Helpers\Format::datetime($d['downloaded_at']) ?></td>
        </tr>
      <?php endforeach; else: ?>
        <tr><td colspan="4" style="text-align:center;color:var(--text-muted);padding:20px;">No downloads recorded yet.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>
