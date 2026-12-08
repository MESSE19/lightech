<h1 style="margin:0 0 16px;font-size:1.45rem;color:var(--primary-dark);">Examination Boards</h1>
<div class="grid-2" style="align-items:start;">
  <div class="card">
    <h2 style="margin:0 0 12px;font-size:1.05rem;">Add / Edit Board</h2>
    <form action="<?= e(url('/admin/boards/save')) ?>" method="post" id="boardForm">
      <?= csrf_field() ?>
      <input type="hidden" name="id" id="b-id">
      <div class="form-group">
        <label class="form-label">Full Name *</label>
        <input type="text" name="name" id="b-name" class="form-control" required>
      </div>
      <div class="grid-2">
        <div class="form-group">
          <label class="form-label">Short Name *</label>
          <input type="text" name="short_name" id="b-short" class="form-control" required>
        </div>
        <div class="form-group">
          <label class="form-label">Slug</label>
          <input type="text" name="slug" id="b-slug" class="form-control" placeholder="auto-generated">
        </div>
      </div>
      <div class="form-group">
        <label class="form-label">Description</label>
        <textarea name="description" id="b-desc" rows="3" class="form-control"></textarea>
      </div>
      <div class="grid-2">
        <div class="form-group">
          <label class="form-label">Sort Order</label>
          <input type="number" name="sort_order" id="b-order" class="form-control" value="1">
        </div>
        <div class="form-group" style="display:flex;align-items:flex-end;">
          <label style="display:flex;align-items:center;gap:8px;font-weight:600;">
            <input type="checkbox" name="is_active" id="b-active" value="1" checked> Active
          </label>
        </div>
      </div>
      <div style="display:flex;gap:8px;">
        <button type="submit" class="btn btn-primary">Save Board</button>
        <button type="button" class="btn btn-outline" onclick="document.getElementById('boardForm').reset();document.getElementById('b-id').value='';">Clear</button>
      </div>
    </form>
  </div>

  <div class="card" style="overflow-x:auto;">
    <table class="admin-table">
      <thead><tr><th>Board</th><th>Resources</th><th>Levels</th><th>Actions</th></tr></thead>
      <tbody>
        <?php foreach ($boards as $b): ?>
          <tr>
            <td><strong><?= e($b['short_name']) ?></strong><div style="font-size:0.78rem;color:var(--text-muted);"><?= e($b['name']) ?></div></td>
            <td><?= (int)$b['resource_count'] ?></td>
            <td><?= (int)$b['level_count'] ?></td>
            <td>
              <div style="display:flex;gap:6px;">
                <button type="button" class="btn btn-sm btn-outline" onclick='editBoard(<?= json_encode($b, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>Edit</button>
                <form action="<?= e(url('/admin/boards/' . $b['id'] . '/delete')) ?>" method="post" data-confirm="Delete this examination board?">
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
function editBoard(b) {
  document.getElementById('b-id').value = b.id;
  document.getElementById('b-name').value = b.name;
  document.getElementById('b-short').value = b.short_name;
  document.getElementById('b-slug').value = b.slug;
  document.getElementById('b-desc').value = b.description || '';
  document.getElementById('b-order').value = b.sort_order;
  document.getElementById('b-active').checked = Number(b.is_active) === 1;
}
</script>
