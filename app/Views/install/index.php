<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#5B21B6">
  <title><?= e($pageTitle ?? 'Install LightYearTech Library') ?></title>
  <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body style="background:var(--tint);padding:32px 16px;">
  <div class="container" style="max-width:680px;">
    <div class="card" style="padding:28px;">
      <div style="display:flex;align-items:center;gap:12px;margin-bottom:18px;">
        <span class="brand-mark"><?= icon('graduation-cap', 22) ?></span>
        <div>
          <h1 style="margin:0;font-size:1.4rem;color:var(--primary-dark);">LightYearTech Library Setup</h1>
          <div style="font-size:0.85rem;color:var(--text-muted);">Knowledge Without Boundaries — Initial Installation Wizard</div>
        </div>
      </div>

      <?php if (!empty($error)): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>

      <h2 style="font-size:1rem;color:var(--primary-dark);margin:0 0 10px;">System Requirements Check</h2>
      <div style="border:1px solid var(--border);border-radius:10px;overflow:hidden;margin-bottom:22px;">
        <?php $allOk = true; foreach ($checks as $chk): if (!$chk['ok']) $allOk = false; ?>
          <div style="display:flex;justify-content:space-between;align-items:center;padding:10px 14px;border-bottom:1px solid var(--border);font-size:0.9rem;">
            <span><?= e($chk['label']) ?></span>
            <span class="badge <?= $chk['ok'] ? 'badge-success' : 'badge-danger' ?>"><?= $chk['ok'] ? 'READY' : 'FAILED' ?></span>
          </div>
        <?php endforeach; ?>
      </div>

      <h2 style="font-size:1rem;color:var(--primary-dark);margin:0 0 10px;">Create First Super Administrator</h2>
      <p style="margin:0 0 16px;font-size:0.88rem;color:var(--text-muted);">Submitting this form creates the database tables, seeds ZIMSEC &amp; Cambridge categories, and locks this installer permanently.</p>

      <form action="<?= e(url('/install')) ?>" method="post">
        <?= csrf_field() ?>
        <?php $dbConnected = false; foreach ($checks as $c) { if (str_starts_with($c['label'], 'Database Connection') && $c['ok']) $dbConnected = true; } ?>
        <?php if (!$dbConnected): ?>
          <h3 style="font-size:0.95rem;color:var(--primary-dark);margin:0 0 8px;">Database Connection Details</h3>
          <div class="grid-3">
            <div class="form-group">
              <label class="form-label" for="ins-driver">Driver</label>
              <select id="ins-driver" name="db_driver" class="form-control">
                <option value="mysql">MySQL / MariaDB (XAMPP / cPanel)</option>
                <option value="sqlite">SQLite (Local Zero-Config)</option>
              </select>
            </div>
            <div class="form-group">
              <label class="form-label" for="ins-host">DB Host</label>
              <input id="ins-host" type="text" name="db_host" class="form-control" value="127.0.0.1">
            </div>
            <div class="form-group">
              <label class="form-label" for="ins-port">Port</label>
              <input id="ins-port" type="number" name="db_port" class="form-control" value="3306">
            </div>
          </div>
          <div class="grid-3">
            <div class="form-group">
              <label class="form-label" for="ins-db">Database Name</label>
              <input id="ins-db" type="text" name="db_database" class="form-control" value="lightyeartech_library">
            </div>
            <div class="form-group">
              <label class="form-label" for="ins-dbu">DB Username</label>
              <input id="ins-dbu" type="text" name="db_username" class="form-control" value="root">
            </div>
            <div class="form-group">
              <label class="form-label" for="ins-dbp">DB Password</label>
              <input id="ins-dbp" type="password" name="db_password" class="form-control">
            </div>
          </div>
        <?php endif; ?>

        <div class="grid-2">
          <div class="form-group">
            <label class="form-label" for="ins-name">Full Name *</label>
            <input id="ins-name" type="text" name="full_name" class="form-control" required>
          </div>
          <div class="form-group">
            <label class="form-label" for="ins-user">Username *</label>
            <input id="ins-user" type="text" name="username" class="form-control" required>
          </div>
        </div>
        <div class="form-group">
          <label class="form-label" for="ins-email">Administrator Email *</label>
          <input id="ins-email" type="email" name="email" class="form-control" required>
        </div>
        <div class="grid-2">
          <div class="form-group">
            <label class="form-label" for="ins-pass">Password (min 8 chars) *</label>
            <input id="ins-pass" type="password" name="password" minlength="8" class="form-control" required>
          </div>
          <div class="form-group">
            <label class="form-label" for="ins-pass2">Confirm Password *</label>
            <input id="ins-pass2" type="password" name="password_confirm" minlength="8" class="form-control" required>
          </div>
        </div>
        <?php
          $coreOk = true;
          foreach ($checks as $chk) {
              if (!str_starts_with($chk['label'], 'Database Connection') && !$chk['ok']) {
                  $coreOk = false;
              }
          }
        ?>
        <button type="submit" class="btn btn-primary" <?= $coreOk ? '' : 'disabled' ?>>Install Database &amp; Create Admin</button>
      </form>
    </div>
  </div>
</body>
</html>
