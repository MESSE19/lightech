<h1 style="margin:0 0 16px;font-size:1.45rem;color:var(--primary-dark);">Educational Levels</h1>
<div class="grid-2" style="align-items:start;">
  <div class="card">
    <h2 style="margin:0 0 12px;font-size:1.05rem;">Add / Edit Level</h2>
    <form action="<?= e(url('/admin/levels/save')) ?>" method="post" id="levelForm">
      <?= csrf_field() ?>
      <input type="hidden" name="id" id="l-id">
      <div class="form-group">
        <label class="form-label">Examination Board *</label>
        <select name="board_id" id="l-board" class="form-control" required>
          <?php foreach ($boards as $b): ?>
            <option value="<?= (int)$b['id'] ?>"><?= e($b['short_name']) ?> — <?= e($b['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Level Name *</label>
        <input type="text" name="name" id="l-name" class="form-control" required>
      </div>
      <div class="grid-2">
        <div class="form-group">
          <label class="form-label">Slug</label>
          <input type="text" name="slug" id="l-slug" class="form-control">
        </div>
        <div class="form-group">
          <label class="form-label">Group (e.g. Primary, O Level)</label>
          <input type="text" name="category_group" id="l-group" class="form-control">
        </div>
      </div>
      <div class="form-group">
        <label class="form-label">Description</label>
        <textarea name="description" id="l-desc" rows="2" class="form-control"></textarea>
      </div>
      <div class="grid-2">
        <div class="form-group">
          <label class="form-label">Sort Order</label>
          <input type="number" name="sort_order" id="l-order" class="form-control" value="1">
        </div>
        <div class="form-group" style="display:flex;align-items:flex-end;">
          <label style="display:flex;align-items:center;gap:8px;font-weight:600;">
            <input type="checkbox" name="is_active" id="l-active" value="1" checked> Active
          </label>
        </div>
      </div>
      <div style="display:flex;gap:8px;">
        <button type="submit" class="btn btn-primary">Save Level</button>
        <button type="button" class="btn btn-outline" onclick="document.getElementById('levelForm').reset();document.getElementById('l-id').value='';">Clear</button>
      </div>
    </form>
  </div>

  <div class="card" style="overflow-x:auto;">
    <table class="admin-table">
      <thead><tr><th>Board</th><th>Level</th><th>Resources</th><th>Actions</th></tr></thead>
      <tbody>
        <?php foreach ($levels as $l): ?>
          <tr>
            <td><span class="badge badge-purple"><?= e($l['board_short_name']) ?></span></td>
            <td><strong><?= e($l['name']) ?></strong><div style="font-size:0.78rem;color:var(--text-muted);"><?= e($l['category_group']) ?></div></td>
            <td><?= (int)$l['resource_count'] ?></td>
            <td>
              <div style="display:flex;gap:6px;">
                <button type="button" class="btn btn-sm btn-outline" onclick='editLevel(<?= json_encode($l, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>Edit</button>
                <form action="<?= e(url('/admin/levels/' . $l['id'] . '/delete')) ?>" method="post" data-confirm="Delete this educational level?">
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
function editLevel(l) {
  document.getElementById('l-id').value = l.id;
  document.getElementById('l-board').value = l.board_id;
  document.getElementById('l-name').value = l.name;
  document.getElementById('l-slug').value = l.slug;
  document.getElementById('l-group').value = l.category_group || '';
  document.getElementById('l-desc').value = l.description || '';
  document.getElementById('l-order').value = l.sort_order;
  document.getElementById('l-active').checked = Number(l.is_active) === 1;
}
</script>
