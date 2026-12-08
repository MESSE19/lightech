<section class="page-head">
  <div class="container<?= !empty($narrow) ? ' container-narrow' : '' ?>">
    <?= \App\Core\View::renderPartial('partials/breadcrumbs', ['breadcrumbs' => $breadcrumbs ?? []]) ?>
    <h1><?= e($heading) ?></h1>
    <?php if (!empty($intro)): ?><p><?= e($intro) ?></p><?php endif; ?>
  </div>
</section>
