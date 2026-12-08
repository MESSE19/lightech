<h1 style="margin:0 0 16px;font-size:1.45rem;color:var(--primary-dark);">Resource Types</h1>
<div class="grid-2" style="align-items:start;">
  <div class="card">
    <h2 style="margin:0 0 12px;font-size:1.05rem;">Add / Edit Resource Type</h2>
    <form action="<?= e(url('/admin/resource-types/save')) ?>" method="post" id="typeForm">
      <?= csrf_field() ?>
      <input type="hidden" name="id" id="t-id">
      <div class="form-group">
        <label class="form-label">Type Name *</label>
        <input type="text" name="name" id="t-name" class="form-control" required>
      </div>
      <div class="grid-2">
        <div class="form-group">
          <label class="form-label">Slug</label>
          <input type="text" name="slug" id="t-slug" class="form-control">
        </div>
        <div class="form-group">
          <label class="form-label">Icon</label>
          <input type="text" name="icon" id="t-icon" class="form-control" value="file-text">
        </div>
      </div>
      <div class="form-group">
        <label class="form-label">Description</label>
        <input type="text" name="description" id="t-desc" class="form-control">
      </div>
      <div class="grid-2">
        <div class="form-group">
          <label class="form-label">Sort Order</label>
          <input type="number" name="sort_order" id="t-order" class="form-control" value="1">
        </div>
        <div class="form-group" style="display:flex;align-items:flex-end;">
          <label style="display:flex;align-items:center;gap:8px;font-weight:600;">
            <input type="checkbox" name="is_active" id="t-active" value="1" checked> Active
          </label>
        </div>
      </div>
      <div style="display:flex;gap:8px;">
        <button type="submit" class="btn btn-primary">Save Resource Type</button>
        <button type="button" class="btn btn-outline" onclick="document.getElementById('typeForm').reset();document.getElementById('t-id').value='';">Clear</button>
      </div>
    </form>
  </div>

  <div class="card" style="overflow-x:auto;">
    <table class="admin-table">
      <thead><tr><th>Name</th><th>Resources</th><th>Actions</th></tr></thead>
      <tbody>
        <?php foreach ($types as $t): ?>
          <tr>
            <td><strong><?= e($t['name']) ?></strong><div style="font-size:0.78rem;color:var(--text-muted);"><?= e($t['description']) ?></div></td>
            <td><?= (int)$t['resource_count'] ?></td>
            <td>
              <div style="display:flex;gap:6px;">
                <button type="button" class="btn btn-sm btn-outline" onclick='editType(<?= json_encode($t, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>Edit</button>
                <form action="<?= e(url('/admin/resource-types/' . $t['id'] . '/delete')) ?>" method="post" data-confirm="Delete this resource type?">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<script>
function editType(t) {
  document.getElementById('t-id').value = t.id;
  document.getElementById('t-name').value = t.name;
  document.getElementById('t-slug').value = t.slug;
  document.getElementById('t-icon').value = t.icon || 'file-text';
  document.getElementById('t-desc').value = t.description || '';
  document.getElementById('t-order').value = t.sort_order;
  document.getElementById('t-active').checked = Number(t.is_active) === 1;
}
</script>
