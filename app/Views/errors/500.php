<div class="container status-page">
  <div class="code">500</div>
  <h1>Something went wrong</h1>
  <p>The server ran into a problem. Please try again in a moment.</p>
  <?php if (!empty($debugMessage)): ?>
    <div class="alert alert-danger" style="text-align:left;max-width:640px;margin:0 auto 24px;"><?= e($debugMessage) ?></div>
  <?php endif; ?>
  <div class="row"><a href="<?= e(url('/')) ?>" class="btn btn-primary">Go to home page</a></div>
</div>
