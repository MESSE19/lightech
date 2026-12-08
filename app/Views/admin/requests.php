<h1 style="margin:0 0 16px;font-size:1.45rem;color:var(--primary-dark);">Resource Requests</h1>
<div class="card" style="overflow-x:auto;">
  <table class="admin-table">
    <thead>
      <tr>
        <th>Request</th>
        <th>Requester</th>
        <th>Classification</th>
        <th>Status &amp; Action</th>
      </tr>
    </thead>
    <tbody>
      <?php if ($requests): foreach ($requests as $rq): ?>
        <tr>
          <td>
            <strong><?= e($rq['title_or_topic']) ?></strong>
            <?php if (!empty($rq['details'])): ?><div style="font-size:0.8rem;color:var(--text-muted);"><?= e($rq['details']) ?></div><?php endif; ?>
            <div style="font-size:0.75rem;color:var(--text-muted);"><?= \App\Helpers\Format::datetime($rq['created_at']) ?></div>
          </td>
          <td><?= e($rq['requester_name']) ?><div style="font-size:0.78rem;color:var(--text-muted);"><?= e($rq['requester_email'] ?: 'No email') ?></div></td>
          <td><?= e($rq['subject_name']) ?><div style="font-size:0.78rem;color:var(--text-muted);"><?= e(($rq['board_short_name'] ?? 'Any') . ' · ' . ($rq['exam_year'] ?? '')) ?></div></td>
          <td>
            <form action="<?= e(url('/admin/requests/' . $rq['id'] . '/update')) ?>" method="post" style="display:flex;flex-direction:column;gap:6px;min-width:220px;">
              <?= csrf_field() ?>
              <select name="status" class="form-control">
                <?php foreach (['pending', 'in_progress', 'fulfilled', 'rejected'] as $st): ?>
                  <option value="<?= $st ?>" <?= $rq['status'] === $st ? 'selected' : '' ?>><?= ucfirst(str_replace('_', ' ', $st)) ?></option>
                <?php endforeach; ?>
              </select>
              <select name="fulfilled_resource_id" class="form-control">
                <option value="">Link fulfilled resource...</option>
                <?php foreach ($resources as $res): ?>
                  <option value="<?= (int)$res['id'] ?>" <?= (int)$rq['fulfilled_resource_id'] === (int)$res['id'] ? 'selected' : '' ?>><?= e($res['title']) ?></option>
                <?php endforeach; ?>
              </select>
              <input type="text" name="admin_notes" class="form-control" value="<?= e($rq['admin_notes']) ?>" placeholder="Admin notes...">
              <button type="submit" class="btn btn-sm btn-primary">Save</button>
            </form>
          </td>
        </tr>
      <?php endforeach; else: ?>
        <tr><td colspan="4" style="text-align:center;color:var(--text-muted);padding:24px;">No resource requests yet.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>
