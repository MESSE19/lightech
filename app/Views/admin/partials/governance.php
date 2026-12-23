<?php
use App\Models\GovernanceModel;
use App\Models\CollectionModel;

$r = $resource ?? [];
$isEdit = !empty($r['id']);
$selected = $selectedCollections ?? [];
$v = static fn(string $k, string $d = ''): string => (string)($r[$k] ?? $d);
?>
<fieldset class="gov-fieldset">
  <legend>Provenance and review</legend>
  <p class="form-hint" style="margin:-4px 0 14px;">Shown to every visitor on the document page. The public sees a document only once it is <strong>Validated</strong>, <strong>Officially approved by the school</strong>, or marked as an official requirement with its source.</p>

  <div class="grid-3">
    <div class="form-group">
      <label class="form-label" for="g-review">Review status</label>
      <select id="g-review" name="review_status" class="form-control">
        <?php foreach (GovernanceModel::REVIEW_STATUSES as $key => $label):
          $need = ['validated' => 'resources.review', 'approved' => 'resources.approve'][$key] ?? null;
          if ($need && $v('review_status') !== $key && !\App\Services\AuthService::can($need)) continue; ?>
          <option value="<?= e($key) ?>" <?= $v('review_status', 'unreviewed') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <span class="form-label">Reviewed by</span>
      <p><?= e($v('reviewed_by') ?: 'Nobody yet') ?></p>
      <div class="form-hint">Filled with the name of the person who validates or approves it.</div>
    </div>
    <div class="form-group">
      <span class="form-label">Last reviewed</span>
      <p><?= e($v('last_reviewed_at') ?: 'Not reviewed') ?></p>
    </div>
  </div>

  <div class="grid-3">
    <div class="form-group">
      <label class="form-label" for="g-responsible">Author or responsible department</label>
      <input id="g-responsible" type="text" name="responsible_party" class="form-control" value="<?= e($v('responsible_party')) ?>" placeholder="e.g. English Department">
    </div>
    <div class="form-group">
      <label class="form-label" for="g-audience">Audience</label>
      <select id="g-audience" name="audience" class="form-control">
        <?php foreach (GovernanceModel::AUDIENCES as $key => $label): ?>
          <option value="<?= e($key) ?>" <?= $v('audience', 'all') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label class="form-label" for="g-basis">Basis</label>
      <select id="g-basis" name="content_basis" class="form-control">
        <option value="">Not stated</option>
        <?php foreach (GovernanceModel::CONTENT_BASIS as $key => $label): ?>
          <option value="<?= e($key) ?>" <?= $v('content_basis') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>

  <div class="grid-2">
    <div class="form-group">
      <label class="form-label" for="g-alignment">Curriculum alignment</label>
      <input id="g-alignment" type="text" name="curriculum_alignment" class="form-control" value="<?= e($v('curriculum_alignment')) ?>" placeholder="e.g. ZIMSEC O Level English Language 1122, Paper 1 (composition)">
    </div>
    <div class="form-group">
      <label class="form-label" for="g-competency">Skill or competency</label>
      <input id="g-competency" type="text" name="competency" class="form-control" value="<?= e($v('competency')) ?>" placeholder="e.g. Descriptive writing">
    </div>
  </div>

  <div class="grid-2">
    <div class="form-group">
      <label class="form-label" for="g-evidence">Evidence and piloting <span class="opt">(optional)</span></label>
      <textarea id="g-evidence" name="evidence_notes" rows="2" class="form-control" placeholder="e.g. Piloted with two Form 3 classes in Term 2, 2026."><?= e($v('evidence_notes')) ?></textarea>
    </div>
    <div class="form-group">
      <label class="form-label" for="g-sources">Sources and references <span class="opt">(needed for an official requirement)</span></label>
      <textarea id="g-sources" name="source_references" rows="2" class="form-control" placeholder="One per line"><?= e($v('source_references')) ?></textarea>
    </div>
  </div>

  <div class="grid-2">
    <div class="form-group">
      <label class="form-label" for="g-version">Version</label>
      <input id="g-version" type="text" name="version_label" class="form-control" value="<?= e($v('version_label', '1.0')) ?>" maxlength="20">
      <?php if ($isEdit): ?><div class="form-hint">Replacing the file raises the version automatically if you leave this unchanged.</div><?php endif; ?>
    </div>
    <div class="form-group">
      <label class="form-label" for="g-changes">What changed <span class="opt">(recorded in the version history)</span></label>
      <input id="g-changes" type="text" name="change_notes" class="form-control" placeholder="<?= $isEdit ? 'e.g. Corrected question 4 marks; added answer key' : 'e.g. First version' ?>">
    </div>
  </div>

  <?php if (!empty($collections)): ?>
    <div class="form-group">
      <span class="form-label">Collections</span>
      <div class="check-row">
        <?php foreach ($collections as $c): ?>
          <label class="check-pill"><input type="checkbox" name="collections[]" value="<?= (int)$c['id'] ?>" <?= in_array((int)$c['id'], $selected, true) ? 'checked' : '' ?>> <?= e($c['name']) ?></label>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>
</fieldset>
