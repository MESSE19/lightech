<h1 style="margin:0 0 16px;font-size:1.45rem;color:var(--primary-dark);">Subjects &amp; Level Associations</h1>
<div class="grid-2" style="align-items:start;">
  <div class="card">
    <h2 style="margin:0 0 12px;font-size:1.05rem;">Add / Edit Subject</h2>
    <form action="<?= e(url('/admin/subjects/save')) ?>" method="post" id="subjectForm">
      <?= csrf_field() ?>
      <input type="hidden" name="id" id="s-id">
      <div class="form-group">
        <label class="form-label">Subject Name *</label>
        <input type="text" name="name" id="s-name" class="form-control" required>
      </div>
      <div class="grid-3">
        <div class="form-group">
          <label class="form-label">Code</label>
          <input type="text" name="code" id="s-code" class="form-control" placeholder="e.g. MATH">
        </div>
        <div class="form-group">
          <label class="form-label">Slug</label>
          <input type="text" name="slug" id="s-slug" class="form-control">
        </div>
        <div class="form-group">
          <label class="form-label">Icon</label>
          <input type="text" name="icon" id="s-icon" class="form-control" value="book-open">
        </div>
      </div>
      <div class="form-group">
        <label class="form-label">Description</label>
        <textarea name="description" id="s-desc" rows="2" class="form-control"></textarea>
      </div>
      <div class="form-group">
        <label class="form-label">Associated Boards &amp; Levels</label>
        <div style="max-height:190px;overflow-y:auto;border:1px solid var(--border);border-radius:8px;padding:8px;">
          <?php foreach ($levels as $l): ?>
            <label style="display:flex;align-items:center;gap:8px;font-size:0.84rem;padding:3px 0;">
              <input type="checkbox" name="level_ids[]" value="<?= (int)$l['id'] ?>" class="s-level-cb">
              <span><strong><?= e($l['board_short_name']) ?></strong> — <?= e($l['name']) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="form-group">
        <label style="display:flex;align-items:center;gap:8px;font-weight:600;">
          <input type="checkbox" name="is_active" id="s-active" value="1" checked> Active
        </label>
      </div>
      <div style="display:flex;gap:8px;">
        <button type="submit" class="btn btn-primary">Save Subject</button>
        <button type="button" class="btn btn-outline" onclick="clearSubjectForm()">Clear</button>
      </div>
    </form>
  </div>

  <div class="card" style="overflow-x:auto;">
    <table class="admin-table">
      <thead><tr><th>Subject</th><th>Code</th><th>Resources</th><th>Actions</th></tr></thead>
      <tbody>
        <?php foreach ($subjects as $s): ?>
          <tr>
            <td><strong><?= e($s['name']) ?></strong></td>
            <td><?= e($s['code'] ?: '—') ?></td>
            <td><?= (int)$s['resource_count'] ?></td>
            <td>
              <div style="display:flex;gap:6px;">
                <button type="button" class="btn btn-sm btn-outline" onclick='editSubject(<?= json_encode($s, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>Edit</button>
                <form action="<?= e(url('/admin/subjects/' . $s['id'] . '/delete')) ?>" method="post" data-confirm="Delete this subject?">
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
function editSubject(s) {
  document.getElementById('s-id').value = s.id;
  document.getElementById('s-name').value = s.name;
  document.getElementById('s-code').value = s.code || '';
  document.getElementById('s-slug').value = s.slug;
  document.getElementById('s-icon').value = s.icon || 'book-open';
  document.getElementById('s-desc').value = s.description || '';
  document.getElementById('s-active').checked = Number(s.is_active) === 1;
  var ids = s.level_ids || [];
  document.querySelectorAll('.s-level-cb').forEach(function (cb) {
    cb.checked = ids.indexOf(Number(cb.value)) !== -1;
  });
}
function clearSubjectForm() {
  document.getElementById('subjectForm').reset();
  document.getElementById('s-id').value = '';
  document.querySelectorAll('.s-level-cb').forEach(function (cb) { cb.checked = false; });
}
</script>
