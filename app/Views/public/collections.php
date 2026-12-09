<?php
use App\Models\CollectionModel;
use App\Models\GovernanceModel;
?>
<?= \App\Core\View::renderPartial('partials/page_head', [
    'breadcrumbs' => $breadcrumbs ?? [],
    'heading' => 'Collections',
    'intro' => 'Curated sets of documents. Each collection has a named person responsible for what it contains.',
]) ?>

<div class="container page-body">
  <?php if ($collections): ?>
    <h2 class="sr-only">All collections</h2>
    <div class="collection-grid">
      <?php foreach ($collections as $c): ?>
        <?= \App\Core\View::renderPartial('partials/collection_card', ['c' => $c]) ?>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="empty-state">
      <?= icon('layers', 32) ?>
      <h3>Collections are being prepared</h3>
      <p><?= e($siteSettings['empty_state_note'] ?? '') ?></p>
      <a href="<?= e(url('/how-we-review')) ?>" class="btn btn-outline btn-sm">How we review documents</a>
    </div>
  <?php endif; ?>
</div>
