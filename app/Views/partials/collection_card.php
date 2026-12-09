<?php
use App\Models\CollectionModel;
use App\Models\GovernanceModel;
$count = (int)($c['resource_count'] ?? 0);
$ready = $c['status'] === 'active' && $count > 0;
?>
<article class="collection-card">
  <div class="spread" style="align-items:flex-start;">
    <span class="eyebrow"><?= e(GovernanceModel::AUDIENCES[$c['audience']] ?? 'Learners and teachers') ?></span>
    <span class="badge <?= $ready ? 'badge-success' : 'badge-outline' ?>"><?= $ready ? $count . ' ' . ($count === 1 ? 'document' : 'documents') : 'In preparation' ?></span>
  </div>
  <h3><a href="<?= e(url('/collection/' . $c['slug'])) ?>"><?= e($c['name']) ?></a></h3>
  <?php if (!empty($c['summary'])): ?><p><?= e($c['summary']) ?></p><?php endif; ?>
  <div class="curator">
    <?php if (!empty($c['curator_name'])): ?>
      <?= icon('users', 15) ?> <span>Responsible: <strong><?= e($c['curator_name']) ?></strong><?= !empty($c['curator_role']) ? ', ' . e($c['curator_role']) : '' ?></span>
    <?php else: ?>
      <?= icon('users', 15) ?> <span>Person responsible to be announced</span>
    <?php endif; ?>
  </div>
</article>
