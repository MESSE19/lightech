<?php
$siteName = $siteSettings['site_name'] ?? 'LightYearTech Library';
$admin = $adminUser ?? \App\Services\AuthService::user();
$current = defined('CURRENT_ROUTE_PATH') ? (string)CURRENT_ROUTE_PATH : '/admin';
$navGroups = [
    'Library' => [
        ['url' => '/admin', 'icon' => 'layout-dashboard', 'label' => 'Overview'],
        ['url' => '/admin/resources', 'perm' => 'resources.edit|resources.review|resources.publish|resources.delete', 'icon' => 'folder', 'label' => 'Documents'],
        ['url' => '/admin/upload', 'perm' => 'resources.upload', 'icon' => 'upload-cloud', 'label' => 'Upload'],
        ['url' => '/admin/bulk-upload', 'perm' => 'resources.upload', 'icon' => 'file-plus', 'label' => 'Bulk upload'],
    ],
    'Catalogue' => [
        ['url' => '/admin/collections', 'perm' => 'categories.manage', 'icon' => 'folder', 'label' => 'Collections'],
        ['url' => '/admin/boards', 'perm' => 'categories.manage', 'icon' => 'graduation-cap', 'label' => 'Exam boards'],
        ['url' => '/admin/levels', 'perm' => 'categories.manage', 'icon' => 'layers', 'label' => 'Levels'],
        ['url' => '/admin/subjects', 'perm' => 'categories.manage', 'icon' => 'book-open', 'label' => 'Subjects'],
        ['url' => '/admin/resource-types', 'perm' => 'categories.manage', 'icon' => 'file-text', 'label' => 'Document types'],
    ],
    'Inbox' => [
        ['url' => '/admin/requests', 'perm' => 'requests.manage', 'icon' => 'message-square', 'label' => 'Requests'],
        ['url' => '/admin/reports', 'perm' => 'reports.manage', 'icon' => 'flag', 'label' => 'Reports'],
    ],
    'System' => [
        ['url' => '/admin/analytics', 'perm' => 'analytics.view', 'icon' => 'bar-chart-2', 'label' => 'Analytics'],
        ['url' => '/admin/administrators', 'perm' => 'administrators.manage', 'icon' => 'users', 'label' => 'Staff accounts'],
        ['url' => '/admin/api-keys', 'perm' => 'administrators.manage', 'icon' => 'key', 'label' => 'API keys'],
        ['url' => '/admin/settings', 'perm' => 'settings.manage', 'icon' => 'settings', 'label' => 'Site settings'],
        ['url' => '/admin/logs', 'perm' => 'administrators.manage', 'icon' => 'activity', 'label' => 'Activity log'],
    ],
];
foreach ($navGroups as $group => $items) {
    $navGroups[$group] = array_filter($items, static fn(array $i): bool => !isset($i['perm']) || \App\Services\AuthService::can($i['perm']));
}
$navGroups = array_filter($navGroups);
$isActive = static function (string $url) use ($current): bool {
    if ($url === '/admin') {
        return $current === '/admin';
    }
    return $current === $url || str_starts_with($current, $url . '/');
};
$initials = strtoupper(implode('', array_map(static fn($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/', trim((string)($admin['full_name'] ?? 'A'))) ?: ['A'], 0, 2))));
?>
<!DOCTYPE html>
<html lang="en" data-base="<?= e(rtrim(app_base_path(), '/')) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <meta name="theme-color" content="#12294A">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <title><?= e($pageTitle ?? 'Admin — ' . $siteName) ?></title>
  <link rel="icon" type="image/svg+xml" href="<?= e(asset('icons/icon.svg')) ?>">
  <link rel="stylesheet" href="<?= e(asset_v('css/app.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset_v('css/admin.css')) ?>">
</head>
<body class="admin-body">
  <div class="admin-shell">
    <aside class="admin-sidebar" id="adminNav" aria-label="Administration">
      <div class="admin-brand">
        <span class="brand-mark"><?= icon('book-open', 18) ?></span>
        <div>
          <div class="name"><?= e($siteName) ?></div>
          <div class="sub">Administration</div>
        </div>
      </div>

      <nav class="admin-nav">
        <?php foreach ($navGroups as $group => $items): ?>
          <div class="admin-nav-group"><?= e($group) ?></div>
          <?php foreach ($items as $item): ?>
            <a href="<?= e(url($item['url'])) ?>" class="<?= $isActive($item['url']) ? 'active' : '' ?>"<?= $isActive($item['url']) ? ' aria-current="page"' : '' ?>>
              <?= icon($item['icon'], 17) ?><span><?= e($item['label']) ?></span>
            </a>
          <?php endforeach; ?>
        <?php endforeach; ?>
      </nav>

      <div class="admin-user">
        <span class="avatar"><?= e($initials) ?></span>
        <div class="who">
          <div class="n"><?= e($admin['full_name'] ?? '') ?></div>
          <div class="r"><?= e($admin['role_display_name'] ?? 'Administrator') ?></div>
        </div>
        <form action="<?= e(url('/admin/logout')) ?>" method="post">
          <?= csrf_field() ?>
          <button type="submit" class="icon-btn" aria-label="Sign out" title="Sign out"><?= icon('log-out', 16) ?></button>
        </form>
      </div>
    </aside>

    <div class="admin-main">
      <header class="admin-topbar">
        <button type="button" class="icon-btn admin-menu-btn" aria-controls="adminNav" aria-expanded="false" data-admin-menu aria-label="Menu"><?= icon('menu', 18) ?></button>
        <div class="admin-topbar-title"><?= e(preg_replace('/\s+—.*$/u', '', (string)($pageTitle ?? 'Administration'))) ?></div>
        <a href="<?= e(url('/')) ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm"><?= icon('external-link', 15) ?> View site</a>
      </header>

      <div class="admin-content">
        <?php if (!empty($flashSuccess)): ?><div class="alert alert-success" role="status"><?= e($flashSuccess) ?></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class="alert alert-danger" role="alert"><?= e($flashError) ?></div><?php endif; ?>
        <?= $content ?? '' ?>
      </div>
    </div>
  </div>
  <script src="<?= e(asset_v('js/app.js')) ?>" defer></script>
  <script src="<?= e(asset_v('js/upload.js')) ?>" defer></script>
  <script>
    (function () {
      var b = document.querySelector('[data-admin-menu]'), nav = document.getElementById('adminNav');
      if (!b || !nav) return;
      b.addEventListener('click', function () {
        var open = nav.classList.toggle('open');
        b.setAttribute('aria-expanded', open ? 'true' : 'false');
      });
    })();
  </script>
</body>
</html>
