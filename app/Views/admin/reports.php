<h1 style="margin:0 0 16px;font-size:1.45rem;color:var(--primary-dark);">Reported Resources</h1>
<div class="card" style="overflow-x:auto;">
  <table class="admin-table">
    <thead>
      <tr>
        <th>Resource</th>
        <th>Reason &amp; Details</th>
        <th>Reporter</th>
        <th>Resolution</th>
      </tr>
    </thead>
    <tbody>
      <?php if ($reports): foreach ($reports as $rep): ?>
        <tr>
          <td>
            <a href="<?= e(url('/admin/resources/' . $rep['resource_id'] . '/edit')) ?>"><strong><?= e($rep['resource_title']) ?></strong></a>
            <div><span class="badge <?= $rep['resource_status'] === 'published' ? 'badge-success' : 'badge-warning' ?>"><?= e($rep['resource_status']) ?></span></div>
          </td>
          <td>
            <span class="badge badge-purple"><?= e($rep['reason']) ?></span>
            <div style="margin-top:4px;font-size:0.84rem;"><?= nl2br(e($rep['details'])) ?></div>
          </td>
          <td><?= e($rep['reporter_name'] ?: 'Anonymous') ?><div style="font-size:0.78rem;color:var(--text-muted);"><?= e($rep['reporter_email'] ?: '') ?></div></td>
          <td>
            <form action="<?= e(url('/admin/reports/' . $rep['id'] . '/resolve')) ?>" method="post" style="display:flex;flex-direction:column;gap:6px;min-width:220px;">
              <?= csrf_field() ?>
              <select name="status" class="form-control">
                <?php foreach (['open', 'investigating', 'resolved', 'dismissed'] as $st): ?>
                  <option value="<?= $st ?>" <?= $rep['status'] === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                <?php endforeach; ?>
              </select>
              <input type="text" name="resolution_notes" class="form-control" value="<?= e($rep['resolution_notes']) ?>" placeholder="Resolution notes...">
              <?php if (\App\Services\AuthService::can('resources.publish')): ?>
              <label style="font-size:0.78rem;display:flex;align-items:center;gap:6px;">
                <input type="checkbox" name="unpublish_resource_id" value="<?= (int)$rep['resource_id'] ?>"> Unpublish resource
              </label>
              <?php endif; ?>
              <button type="submit" class="btn btn-sm btn-primary">Update Report</button>
            </form>
          </td>
        </tr>
      <?php endforeach; else: ?>
        <tr><td colspan="4" style="text-align:center;color:var(--text-muted);padding:24px;">No reported resources.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>
