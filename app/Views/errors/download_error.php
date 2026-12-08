<div class="container status-page">
  <div class="code"><?= icon('alert-triangle', 44) ?></div>
  <h1><?= e($pageTitle ?? 'File unavailable') ?></h1>
  <p><?= e($message ?? 'This file can’t be opened right now.') ?></p>
  <div class="row">
    <a href="<?= e(url('/library')) ?>" class="btn btn-primary">Search the library</a>
    <a href="<?= e(url('/request-resource')) ?>" class="btn btn-outline">Request a resource</a>
  </div>
</div>
