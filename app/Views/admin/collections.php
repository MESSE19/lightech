<?php
use App\Models\CollectionModel;
use App\Models\GovernanceModel;
$c = $editing ?? [];
?>
<div class="admin-page-head">
  <div>
    <h1>Collections</h1>
    <p>Group documents into curated collections. Every collection needs a named person responsible before it can be marked Available.</p>
  </div>
</div>

<div class="grid-2" style="align-items:start;">
  <div class="card" style="padding:0;overflow:hidden;">
    <div class="table-wrap">
      <table class="admin-table">
        <thead><tr><th>Collection</th><th>Responsible</th><th>Status</th><th style="text-align:right;">Docs</th><th><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
          <?php if ($collections): foreach ($collections as $col): ?>
            <tr>
              <td><strong><?= e($col['name']) ?></strong><div class="small muted"><?= e(GovernanceModel::AUDIENCES[$col['audience']] ?? '') ?></div></td>
              <td><?= e($col['curator_name'] ?? '') ?: '<span class="badge badge-warning">Not assigned</span>' ?><div class="small muted"><?= e($col['curator_role'] ?? '') ?></div></td>
              <td><span class="badge <?= $col['status'] === 'active' ? 'badge-success' : 'badge-outline' ?>"><?= e(CollectionModel::STATUSES[$col['status']] ?? $col['status']) ?></span></td>
              <td style="text-align:right;"><?= (int)$col['resource_count'] ?></td>
              <td>
                <div class="row-actions">
                  <a class="btn btn-sm btn-outline" href="<?= e(url('/admin/collections?edit=' . (int)$col['id'])) ?>">Edit</a>
                  <form action="<?= e(url('/admin/collections/' . (int)$col['id'] . '/delete')) ?>" method="post" data-confirm="Delete the collection “<?= e($col['name']) ?>”? Its documents stay in the library.">
                    <?= csrf_field() ?>
                    <button type="submit" class="icon-btn" style="width:32px;height:32px;color:var(--danger);" aria-label="Delete collection"><?= icon('trash-2', 15) ?></button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; else: ?>
            <tr><td colspan="5" class="muted" style="text-align:center;padding:32px;">No collections yet. Create the first one on the right.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <h2 style="margin:0 0 14px;"><?= $c ? 'Edit collection' : 'New collection' ?></h2>
    <form action="<?= e(url('/admin/collections')) ?>" method="post">
      <?= csrf_field() ?>
      <?php if ($c): ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><?php endif; ?>
      <div class="form-group">
        <label class="form-label" for="c-name">Name</label>
        <input id="c-name" type="text" name="name" class="form-control" required value="<?= e($c['name'] ?? '') ?>" placeholder="e.g. Composition and English Language">
      </div>
      <div class="form-group">
        <label class="form-label" for="c-summary">What it contains and who it is for</label>
        <textarea id="c-summary" name="summary" rows="3" class="form-control"><?= e($c['summary'] ?? '') ?></textarea>
      </div>
      <div class="grid-2">
        <div class="form-group">
          <label class="form-label" for="c-curator">Person responsible</label>
          <input id="c-curator" type="text" name="curator_name" class="form-control" value="<?= e($c['curator_name'] ?? '') ?>" placeholder="Full name">
        </div>
        <div class="form-group">
          <label class="form-label" for="c-role">Their role</label>
          <input id="c-role" type="text" name="curator_role" class="form-control" value="<?= e($c['curator_role'] ?? '') ?>" placeholder="e.g. Head of English">
        </div>
      </div>
      <div class="grid-2">
        <div class="form-group">
          <label class="form-label" for="c-email">Their email <span class="opt">(optional, shown publicly)</span></label>
          <input id="c-email" type="email" name="curator_email" class="form-control" value="<?= e($c['curator_email'] ?? '') ?>">
        </div>
        <div class="form-group">
          <label class="form-label" for="c-audience">Audience</label>
          <select id="c-audience" name="audience" class="form-control">
            <?php foreach (GovernanceModel::AUDIENCES as $k => $label): ?>
              <option value="<?= e($k) ?>" <?= ($c['audience'] ?? 'all') === $k ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="grid-2">
        <div class="form-group">
          <label class="form-label" for="c-status">Status</label>
          <select id="c-status" name="status" class="form-control">
            <?php foreach (CollectionModel::STATUSES as $k => $label): ?>
              <option value="<?= e($k) ?>" <?= ($c['status'] ?? 'in_preparation') === $k ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label" for="c-order">Order on the site</label>
          <input id="c-order" type="number" name="sort_order" class="form-control" value="<?= (int)($c['sort_order'] ?? 0) ?>">
        </div>
      </div>
      <div class="form-actions">
        <button type="submit" class="btn btn-primary">Save collection</button>
        <?php if ($c): ?><a href="<?= e(url('/admin/collections')) ?>" class="btn btn-ghost">Cancel</a><?php endif; ?>
      </div>
    </form>
    <p class="form-hint" style="margin-top:14px;">Add documents to a collection from the document’s edit page.</p>
  </div>
</div>
