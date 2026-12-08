<h1 style="margin:0 0 16px;font-size:1.45rem;color:var(--primary-dark);">Authorized Administrators</h1>
<div class="grid-2" style="align-items:start;">
  <div class="card">
    <h2 style="margin:0 0 12px;font-size:1.05rem;">Add / Edit Administrator</h2>
    <form action="<?= e(url('/admin/administrators/save')) ?>" method="post" id="adminForm">
      <?= csrf_field() ?>
      <input type="hidden" name="id" id="a-id">
      <div class="form-group">
        <label class="form-label">Full Name *</label>
        <input type="text" name="full_name" id="a-name" class="form-control" required>
      </div>
      <div class="grid-2">
        <div class="form-group">
          <label class="form-label">Username *</label>
          <input type="text" name="username" id="a-user" class="form-control" required>
        </div>
        <div class="form-group">
          <label class="form-label">Email *</label>
          <input type="email" name="email" id="a-email" class="form-control" required>
        </div>
      </div>
      <div class="grid-2">
        <div class="form-group">
          <label class="form-label">Role *</label>
          <select name="role_id" id="a-role" class="form-control" required>
            <?php foreach ($roles as $r): ?>
              <option value="<?= (int)$r['id'] ?>"><?= e($r['display_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Password (leave blank when editing)</label>
          <input type="password" name="password" id="a-pass" class="form-control" minlength="8">
        </div>
      </div>
      <div class="form-group">
        <label style="display:flex;align-items:center;gap:8px;font-weight:600;">
          <input type="checkbox" name="is_active" id="a-active" value="1" checked> Account Active
        </label>
      </div>
      <div style="display:flex;gap:8px;">
        <button type="submit" class="btn btn-primary">Save Administrator</button>
        <button type="button" class="btn btn-outline" onclick="clearAdminForm()">Clear</button>
      </div>
    </form>
  </div>

  <div class="card" style="overflow-x:auto;">
    <table class="admin-table">
      <thead><tr><th>Name &amp; User</th><th>Role</th><th>Status</th><th>Last Login</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($admins as $a): ?>
          <tr>
            <td><strong><?= e($a['full_name']) ?></strong><div style="font-size:0.78rem;color:var(--text-muted);"><?= e($a['username']) ?> &middot; <?= e($a['email']) ?></div></td>
            <td><span class="badge badge-purple"><?= e($a['role_display_name']) ?></span></td>
            <td><span class="badge <?= $a['is_active'] ? 'badge-success' : 'badge-danger' ?>"><?= $a['is_active'] ? 'Active' : 'Inactive' ?></span></td>
            <td><?= \App\Helpers\Format::datetime($a['last_login_at']) ?></td>
            <td><button type="button" class="btn btn-sm btn-outline" onclick='editAdmin(<?= json_encode($a, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>Edit</button></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<script>
function editAdmin(a) {
  document.getElementById('a-id').value = a.id;
  document.getElementById('a-name').value = a.full_name;
  document.getElementById('a-user').value = a.username;
  document.getElementById('a-user').readOnly = true;
  document.getElementById('a-email').value = a.email;
  document.getElementById('a-role').value = a.role_id;
  document.getElementById('a-active').checked = Number(a.is_active) === 1;
}
function clearAdminForm() {
  document.getElementById('adminForm').reset();
  document.getElementById('a-id').value = '';
  document.getElementById('a-user').readOnly = false;
}
</script>
