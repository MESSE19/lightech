<?php $siteName = $siteSettings['site_name'] ?? 'LightYearTech Library'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <meta name="theme-color" content="#12294A">
  <title><?= e($pageTitle ?? 'Sign in') ?></title>
  <link rel="icon" type="image/svg+xml" href="<?= e(asset('icons/icon.svg')) ?>">
  <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>?v=2">
  <link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>?v=2">
</head>
<body>
  <main class="auth-wrap">
    <div style="width:100%;max-width:400px;">
      <a href="<?= e(url('/')) ?>" class="brand" style="justify-content:center;margin-bottom:24px;">
        <span class="brand-mark"><?= icon('book-open', 18) ?></span>
        <span class="brand-name"><?= e($siteName) ?></span>
      </a>
      <div class="form-card">
        <h1 style="font-size:1.375rem;margin:0 0 4px;">Staff sign in</h1>
        <p class="muted small" style="margin:0 0 20px;">For library administrators and moderators.</p>

        <?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
        <?php if (!empty($success)): ?><div class="alert alert-success" role="status"><?= e($success) ?></div><?php endif; ?>

        <form action="<?= e(url('/admin/login')) ?>" method="post">
          <?= csrf_field() ?>
          <div class="form-group">
            <label class="form-label" for="adm-id">Username or email</label>
            <input id="adm-id" type="text" name="identifier" class="form-control" required autofocus autocomplete="username">
          </div>
          <div class="form-group">
            <label class="form-label" for="adm-pw">Password</label>
            <input id="adm-pw" type="password" name="password" class="form-control" required autocomplete="current-password">
          </div>
          <button type="submit" class="btn btn-primary btn-block">Sign in</button>
        </form>
      </div>
      <p class="small" style="text-align:center;margin-top:16px;"><a href="<?= e(url('/')) ?>">Back to the library</a></p>
    </div>
  </main>
</body>
</html>
