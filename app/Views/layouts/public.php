<?php
$siteName = $siteSettings['site_name'] ?? 'LightYearTech Library';
$siteSlogan = $siteSettings['site_slogan'] ?? 'Knowledge Without Boundaries';
$banner = trim((string)($siteSettings['announcement_banner'] ?? ''));
$disclaimer = $siteSettings['disclaimer_text'] ?? 'LightYearTech Library is an independent educational resource platform and is not officially affiliated with ZIMSEC or Cambridge Assessment International Education.';
$metaDesc = $metaDescription ?? 'Free ZIMSEC and Cambridge past papers, marking schemes, syllabuses and textbooks.';
$canon = $canonicalUrl ?? url(defined('CURRENT_ROUTE_PATH') ? CURRENT_ROUTE_PATH : '/');
$current = defined('CURRENT_ROUTE_PATH') ? (string)CURRENT_ROUTE_PATH : '/';
$hideHeaderSearch = $current === '/' || is_active_path('/library') || !empty($hideHeaderSearch);
$navLink = static function (string $path, string $label) {
    $active = is_active_path($path);
    return '<a href="' . e(url($path)) . '"' . ($active ? ' class="active" aria-current="page"' : '') . '>' . e($label) . '</a>';
};
$logo = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3.5 6c2.2-.8 4.8-.7 6.5.5V19c-1.7-1.2-4.3-1.3-6.5-.5z" fill="#fff"/><path d="M20.5 6c-2.2-.8-4.8-.7-6.5.5V19c1.7-1.2 4.3-1.3 6.5-.5z" fill="#DCE5F2"/><path d="M15.5 6.2h2v4.6l-1-.8-1 .8z" fill="#B5781E"/></svg>';
?>
<!DOCTYPE html>
<html lang="en" data-base="<?= e(rtrim(app_base_path(), '/')) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="theme-color" content="#1C3D6E">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-title" content="<?= e($siteName) ?>">
  <meta name="description" content="<?= e($metaDesc) ?>">
  <link rel="canonical" href="<?= e($canon) ?>">
  <link rel="manifest" href="<?= e(url('/manifest.webmanifest')) ?>">
  <link rel="icon" type="image/svg+xml" href="<?= e(asset('icons/icon.svg')) ?>">
  <link rel="apple-touch-icon" href="<?= e(asset('icons/icon-192.png')) ?>">
  <link rel="preload" href="<?= e(asset('fonts/ibm-plex-sans-latin-400-normal.woff2')) ?>" as="font" type="font/woff2" crossorigin>
  <link rel="preload" href="<?= e(asset('fonts/source-serif-4-latin-600-normal.woff2')) ?>" as="font" type="font/woff2" crossorigin>
  <meta property="og:site_name" content="<?= e($siteName) ?>">
  <meta property="og:title" content="<?= e($pageTitle ?? $siteName) ?>">
  <meta property="og:description" content="<?= e($metaDesc) ?>">
  <meta property="og:type" content="<?= !empty($ogImage) ? 'article' : 'website' ?>">
  <meta property="og:url" content="<?= e($canon) ?>">
  <?php if (!empty($ogImage)): ?><meta property="og:image" content="<?= e($ogImage) ?>"><?php endif; ?>
  <title><?= e($pageTitle ?? $siteName) ?></title>
  <link rel="stylesheet" href="<?= e(asset_v('css/app.css')) ?>">
  <?= $extraHead ?? '' ?>
</head>
<body class="has-bottom-nav">
  <a class="skip-link" href="#main">Skip to content</a>

  <?php if ($banner !== ''): ?>
    <div class="announcement-bar" role="status"><?= e($banner) ?></div>
  <?php endif; ?>

  <header class="site-header">
    <div class="container header-inner">
      <a href="<?= e(url('/')) ?>" class="brand" aria-label="<?= e($siteName) ?> home">
        <span class="brand-mark"><?= $logo ?></span>
        <span class="brand-name"><?= e($siteName) ?></span>
      </a>

      <nav class="desktop-nav" aria-label="Main">
        <?= $navLink('/library', 'Library') ?>
        <?= $navLink('/zimsec', 'ZIMSEC') ?>
        <?= $navLink('/cambridge', 'Cambridge') ?>
        <?= $navLink('/past-papers', 'Past papers') ?>
        <?= $navLink('/collections', 'Collections') ?>
        <?= $navLink('/subjects', 'Subjects') ?>
      </nav>

      <div class="header-actions">
        <?php if (!$hideHeaderSearch): ?>
          <form class="header-search" action="<?= e(url('/library')) ?>" method="get" role="search" aria-label="Site search">
            <?= icon('search', 16) ?>
            <label class="sr-only" for="header-q">Search the library</label>
            <input id="header-q" type="search" name="q" placeholder="Search papers, subjects, codes">
          </form>
        <?php endif; ?>
        <a href="<?= e(url('/library')) ?>" class="icon-btn menu-btn" aria-label="Search the library"><?= icon('search', 18) ?></a>
        <button type="button" class="icon-btn menu-btn" data-open-drawer aria-label="Open menu" aria-controls="drawer"><?= icon('menu', 18) ?></button>
      </div>
    </div>
  </header>

  <div id="drawerBackdrop" class="drawer-backdrop"></div>
  <aside id="drawer" class="drawer" aria-label="Menu" aria-hidden="true">
    <div class="drawer-head">
      <a href="<?= e(url('/')) ?>" class="brand">
        <span class="brand-mark"><?= $logo ?></span>
        <span class="brand-name"><?= e($siteName) ?></span>
      </a>
      <button type="button" class="icon-btn" data-close-drawer aria-label="Close menu"><?= icon('x', 18) ?></button>
    </div>
    <nav class="drawer-nav">
      <div class="group-label">Browse</div>
      <a href="<?= e(url('/')) ?>" class="<?= is_active_path('/') ? 'active' : '' ?>"><?= icon('home', 18) ?> Home</a>
      <a href="<?= e(url('/library')) ?>" class="<?= is_active_path('/library') ? 'active' : '' ?>"><?= icon('search', 18) ?> Search the library</a>
      <a href="<?= e(url('/zimsec')) ?>" class="<?= is_active_path('/zimsec') ? 'active' : '' ?>"><?= icon('graduation-cap', 18) ?> ZIMSEC</a>
      <a href="<?= e(url('/cambridge')) ?>" class="<?= is_active_path('/cambridge') ? 'active' : '' ?>"><?= icon('globe', 18) ?> Cambridge</a>
      <a href="<?= e(url('/past-papers')) ?>" class="<?= is_active_path('/past-papers') ? 'active' : '' ?>"><?= icon('file-text', 18) ?> Past papers</a>
      <a href="<?= e(url('/textbooks')) ?>" class="<?= is_active_path('/textbooks') ? 'active' : '' ?>"><?= icon('book-open', 18) ?> Textbooks</a>
      <a href="<?= e(url('/subjects')) ?>" class="<?= is_active_path('/subjects') ? 'active' : '' ?>"><?= icon('layers', 18) ?> Subjects</a>
      <a href="<?= e(url('/collections')) ?>" class="<?= is_active_path('/collections') ? 'active' : '' ?>"><?= icon('folder', 18) ?> Collections</a>
      <div class="group-label">Help</div>
      <a href="<?= e(url('/how-we-review')) ?>" class="<?= is_active_path('/how-we-review') ? 'active' : '' ?>"><?= icon('check', 18) ?> How we review</a>
      <a href="<?= e(url('/request-resource')) ?>" class="<?= is_active_path('/request-resource') ? 'active' : '' ?>"><?= icon('message-square', 18) ?> Request a resource</a>
      <a href="<?= e(url('/about')) ?>" class="<?= is_active_path('/about') ? 'active' : '' ?>"><?= icon('info', 18) ?> About</a>
      <a href="<?= e(url('/contact')) ?>" class="<?= is_active_path('/contact') ? 'active' : '' ?>"><?= icon('mail', 18) ?> Contact</a>
    </nav>
    <div class="drawer-foot install-hint" data-install>
      <button type="button" class="btn btn-secondary btn-block" data-install-btn><?= icon('smartphone', 16) ?> Install the app</button>
    </div>
  </aside>

  <main id="main">
    <?= $content ?? '' ?>
  </main>

  <footer class="site-footer">
    <div class="container">
      <div class="footer-grid">
        <div class="footer-brand">
          <a href="<?= e(url('/')) ?>" class="brand">
            <span class="brand-mark"><?= $logo ?></span>
            <span class="brand-name"><?= e($siteName) ?></span>
          </a>
          <p>Free past papers, marking schemes, syllabuses and teaching resources for ZIMSEC and Cambridge learners and teachers.</p>
          <?php if (!empty($siteSettings['contact_email'])): ?>
            <p><a href="mailto:<?= e($siteSettings['contact_email']) ?>"><?= icon('mail', 15) ?> <?= e($siteSettings['contact_email']) ?></a></p>
          <?php endif; ?>
        </div>
        <div>
          <h2 class="footer-h">Browse</h2>
          <ul>
            <li><a href="<?= e(url('/zimsec')) ?>">ZIMSEC</a></li>
            <li><a href="<?= e(url('/cambridge')) ?>">Cambridge</a></li>
            <li><a href="<?= e(url('/past-papers')) ?>">Past papers</a></li>
            <li><a href="<?= e(url('/textbooks')) ?>">Textbooks</a></li>
            <li><a href="<?= e(url('/collections')) ?>">Collections</a></li>
            <li><a href="<?= e(url('/subjects')) ?>">All subjects</a></li>
          </ul>
        </div>
        <div>
          <h2 class="footer-h">Help</h2>
          <ul>
            <li><a href="<?= e(url('/how-we-review')) ?>">How we review documents</a></li>
            <li><a href="<?= e(url('/request-resource')) ?>">Request a resource</a></li>
            <li><a href="<?= e(url('/about')) ?>">About</a></li>
            <li><a href="<?= e(url('/contact')) ?>">Contact</a></li>
          </ul>
        </div>
        <div>
          <h2 class="footer-h">Policies</h2>
          <ul>
            <li><a href="<?= e(url('/privacy-policy')) ?>">Privacy</a></li>
            <li><a href="<?= e(url('/terms')) ?>">Terms of use</a></li>
            <li><a href="<?= e(url('/copyright-policy')) ?>">Copyright</a></li>
            <li><a href="<?= e(url('/takedown-request')) ?>">Takedown request</a></li>
          </ul>
        </div>
      </div>
      <div class="footer-bottom">
        <p>&copy; <?= date('Y') ?> <?= e($siteName) ?>. <?= e($disclaimer) ?></p>
        <a href="<?= e(url('/admin/login')) ?>">Staff sign in</a>
      </div>
    </div>
  </footer>

  <nav class="bottom-nav" aria-label="App">
    <a href="<?= e(url('/')) ?>" class="<?= is_active_path('/') ? 'active' : '' ?>"><?= icon('home', 20) ?><span>Home</span></a>
    <a href="<?= e(url('/library')) ?>" class="<?= is_active_path('/library') ? 'active' : '' ?>"><?= icon('search', 20) ?><span>Search</span></a>
    <a href="<?= e(url('/past-papers')) ?>" class="<?= is_active_path('/past-papers') ? 'active' : '' ?>"><?= icon('file-text', 20) ?><span>Papers</span></a>
    <a href="<?= e(url('/subjects')) ?>" class="<?= is_active_path('/subjects') ? 'active' : '' ?>"><?= icon('layers', 20) ?><span>Subjects</span></a>
    <button type="button" data-open-drawer aria-label="More"><?= icon('menu', 20) ?><span>More</span></button>
  </nav>

  <script src="<?= e(asset_v('js/app.js')) ?>" defer></script>
</body>
</html>
