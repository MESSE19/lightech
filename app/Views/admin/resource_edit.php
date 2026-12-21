<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;">
  <h1 style="margin:0;font-size:1.4rem;color:var(--primary-dark);">Edit document</h1>
  <div style="display:flex;gap:8px;">
    <?php if ($resource['status'] === 'published'): ?>
      <a href="<?= e(url('/resource/' . $resource['slug'])) ?>" target="_blank" class="btn btn-sm btn-outline">View Public Page</a>
    <?php endif; ?>
    <a href="<?= e(url('/admin/resources')) ?>" class="btn btn-sm btn-outline">&larr; Back to List</a>
  </div>
</div>

<div class="card">
  <form action="<?= e(url('/admin/resources/' . $resource['id'] . '/edit')) ?>" method="post" enctype="multipart/form-data" data-chunked-upload="<?= e(url('/admin/upload/chunk')) ?>" data-compress-above="<?= (int)\App\Services\SettingsService::get('pdf_compress_above_mb', '33') * 1048576 ?>">
    <?= csrf_field() ?>
    <div class="form-group">
      <label class="form-label" for="ed-title">Title *</label>
      <input id="ed-title" type="text" name="title" class="form-control" value="<?= e($resource['title']) ?>" required>
    </div>

    <div class="grid-2">
      <div class="form-group">
        <label class="form-label" for="ed-board">Examination Board *</label>
        <select id="ed-board" name="board_id" class="form-control" required>
          <?php foreach ($boards as $b): ?>
            <option value="<?= (int)$b['id'] ?>" <?= (int)$resource['board_id'] === (int)$b['id'] ? 'selected' : '' ?>><?= e($b['short_name']) ?> — <?= e($b['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label" for="ed-level">Educational Level *</label>
        <select id="ed-level" name="level_id" class="form-control" required>
          <?php foreach ($levels as $l): ?>
            <option value="<?= (int)$l['id'] ?>" <?= (int)$resource['level_id'] === (int)$l['id'] ? 'selected' : '' ?>><?= e($l['board_short_name']) ?> — <?= e($l['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="grid-2">
      <div class="form-group">
        <label class="form-label" for="ed-subject">Subject *</label>
        <select id="ed-subject" name="subject_id" class="form-control" required>
          <?php foreach ($subjects as $s): ?>
            <option value="<?= (int)$s['id'] ?>" <?= (int)$resource['subject_id'] === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label" for="ed-type">Resource Type *</label>
        <select id="ed-type" name="resource_type_id" class="form-control" required>
          <?php foreach ($resourceTypes as $t): ?>
            <option value="<?= (int)$t['id'] ?>" <?= (int)$resource['resource_type_id'] === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="grid-4">
      <div class="form-group">
        <label class="form-label">Syllabus Code</label>
        <input type="text" name="syllabus_code" class="form-control" value="<?= e($resource['syllabus_code']) ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Exam Year</label>
        <input type="number" name="exam_year" class="form-control" value="<?= e($resource['exam_year']) ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Exam Session</label>
        <input type="text" name="exam_session" class="form-control" value="<?= e($resource['exam_session']) ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Paper Number</label>
        <input type="text" name="paper_number" class="form-control" value="<?= e($resource['paper_number']) ?>">
      </div>
    </div>

    <div class="grid-3">
      <div class="form-group">
        <label class="form-label">Paper Variant</label>
        <input type="text" name="paper_variant" class="form-control" value="<?= e($resource['paper_variant']) ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Language</label>
        <input type="text" name="language" class="form-control" value="<?= e($resource['language']) ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Author / Publisher</label>
        <input type="text" name="author_publisher" class="form-control" value="<?= e($resource['author_publisher']) ?>">
      </div>
    </div>

    <div class="form-group">
      <label class="form-label">Description</label>
      <textarea name="description" rows="3" class="form-control"><?= e($resource['description']) ?></textarea>
    </div>

    <div class="grid-2">
      <div class="form-group">
        <label class="form-label">Keywords (comma-separated)</label>
        <input type="text" name="keywords" class="form-control" value="<?= e($keywords) ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Replace File (Current: <?= e($resource['original_filename'] ?? 'None') ?>)</label>
        <input type="file" name="replacement_file" class="form-control" data-chunk>
      </div>
    </div>

    <div class="grid-2">
      <div class="form-group">
        <label class="form-label">License Type</label>
        <input type="text" name="license_type" class="form-control" value="<?= e($resource['license_type']) ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Copyright Info</label>
        <input type="text" name="copyright_info" class="form-control" value="<?= e($resource['copyright_info']) ?>">
      </div>
    </div>

    <div class="grid-2">
      <div class="form-group">
        <label class="form-label">Link Companion Resource (e.g. Marking Scheme)</label>
        <select name="related_resource_id" class="form-control">
          <option value="">-- Select to link --</option>
          <?php foreach ($allResources as $ar): if ((int)$ar['id'] === (int)$resource['id']) continue; ?>
            <option value="<?= (int)$ar['id'] ?>"><?= e($ar['title']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Relationship Type</label>
        <select name="relation_type" class="form-control">
          <option value="marking_scheme">Marking Scheme</option>
          <option value="question_paper">Question Paper</option>
          <option value="examiner_report">Examiner Report</option>
          <option value="companion">Companion Material</option>
        </select>
      </div>
    </div>

    <?= \App\Core\View::renderPartial('admin/partials/governance', ['resource' => $resource, 'collections' => $collections, 'selectedCollections' => $selectedCollections]) ?>

    <div class="grid-2">
      <div class="form-group">
        <label class="form-label">Publication status</label>
        <select name="status" class="form-control">
          <option value="published" <?= $resource['status'] === 'published' ? 'selected' : '' ?>>Published</option>
          <option value="draft" <?= $resource['status'] === 'draft' ? 'selected' : '' ?>>Draft</option>
          <option value="unpublished" <?= $resource['status'] === 'unpublished' ? 'selected' : '' ?>>Unpublished</option>
        </select>
      </div>
      <div class="form-group" style="display:flex;align-items:flex-end;">
        <label style="display:flex;align-items:center;gap:8px;font-weight:600;">
          <input type="checkbox" name="rights_confirmed" value="1" <?= !empty($resource['rights_confirmed']) ? 'checked' : '' ?>>
          Distribution rights confirmed
        </label>
      </div>
    </div>

    <button type="submit" class="btn btn-primary">Save changes</button>
  </form>
</div>

<div class="card" style="margin-top:20px;">
  <h2 style="margin:0 0 12px;">Version history</h2>
  <?php if (!empty($versions)): ?>
    <div class="table-wrap">
      <table class="admin-table">
        <thead><tr><th>Version</th><th>Date</th><th>What changed</th><th>Recorded by</th></tr></thead>
        <tbody>
          <?php foreach ($versions as $ver): ?>
            <tr>
              <td><strong><?= e($ver['version_label']) ?></strong></td>
              <td class="nowrap"><?= e(\App\Helpers\Format::date($ver['created_at'])) ?></td>
              <td><?= e($ver['change_notes'] ?? '—') ?></td>
              <td><?= e($ver['recorded_by_name'] ?? '—') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php else: ?>
    <p class="muted" style="margin:0;">No versions recorded yet.</p>
  <?php endif; ?>
</div>
