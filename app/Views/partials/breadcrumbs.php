<?php if (!empty($breadcrumbs)): ?>
<nav class="breadcrumbs" aria-label="Breadcrumb">
  <?php foreach ($breadcrumbs as $i => $crumb): ?>
    <?php if ($i > 0): ?><span class="sep" aria-hidden="true">/</span><?php endif; ?>
    <?php if (!empty($crumb['url'])): ?>
      <a href="<?= e($crumb['url']) ?>"><?= e($crumb['label']) ?></a>
    <?php else: ?>
      <span aria-current="page"><?= e($crumb['label']) ?></span>
    <?php endif; ?>
  <?php endforeach; ?>
</nav>
<?php endif; ?>
