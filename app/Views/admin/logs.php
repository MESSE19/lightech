<h1 style="margin:0 0 16px;font-size:1.45rem;color:var(--primary-dark);">Activity &amp; Security Audit Logs</h1>
<div class="card" style="overflow-x:auto;">
  <table class="admin-table">
    <thead><tr><th>Time</th><th>Administrator</th><th>Action</th><th>Description</th><th>IP Address</th></tr></thead>
    <tbody>
      <?php if ($logs): foreach ($logs as $log): ?>
        <tr>
          <td><?= \App\Helpers\Format::datetime($log['created_at']) ?></td>
          <td><?= e($log['username'] ?: 'System / Guest') ?></td>
          <td><span class="badge badge-purple"><?= e($log['action']) ?></span></td>
          <td><?= e($log['description']) ?></td>
          <td><?= e($log['ip_address'] ?: '—') ?></td>
        </tr>
      <?php endforeach; else: ?>
        <tr><td colspan="5" style="text-align:center;color:var(--text-muted);padding:24px;">No audit logs yet.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>
