<?php $siteName = $siteSettings['site_name'] ?? 'LightYearTech Library'; ?>
<?= \App\Core\View::renderPartial('partials/page_head', ['breadcrumbs' => $breadcrumbs ?? [], 'heading' => $heading, 'narrow' => true]) ?>

<div class="container container-narrow page-body">
  <div class="prose">
    <?php if ($docType === 'privacy'): ?>
      <p>You can browse, preview and download documents on <?= e($siteName) ?> without an account and without giving us any personal details.</p>
      <h2>What we record</h2>
      <ul>
        <li><strong>Downloads.</strong> We count downloads per document and store a one-way hash of the visitor’s IP address. We use this to measure usage and to stop abuse. The hash cannot be turned back into an IP address.</li>
        <li><strong>Forms you send.</strong> If you send a request, a report or a takedown notice, we keep what you enter so we can act on it. Name and email are optional on requests and reports.</li>
        <li><strong>Staff sessions.</strong> Library staff who sign in receive a session cookie used only for access to the administration area.</li>
      </ul>
      <h2>What we don’t do</h2>
      <p>We don’t sell data, we don’t show advertising and we don’t use third-party tracking scripts.</p>
    <?php elseif ($docType === 'terms'): ?>
      <p>By using <?= e($siteName) ?> you agree to these terms.</p>
      <ul>
        <li>Documents are provided free for personal study, classroom teaching and non-commercial exam preparation.</li>
        <li>Don’t resell documents or republish them as your own.</li>
        <li>Automated bulk downloading that slows the service for other learners is not allowed.</li>
        <li>Documents are provided as they are. We work to keep them accurate, but check against official sources before relying on them.</li>
      </ul>
      <p class="note"><?= e($siteSettings['disclaimer_text'] ?? '') ?></p>
    <?php else: ?>
      <p><?= e($siteName) ?> respects copyright. Staff may publish only material that is original, openly licensed, in the public domain, or shared with the rights holder’s permission. Every upload requires staff to confirm they have the right to distribute it.</p>
      <h2>Requesting removal</h2>
      <p>If you own the copyright in a document on this site, or act for the owner, send a <a href="<?= e(url('/takedown-request')) ?>">takedown request</a>. We review notices promptly and remove material where the claim is valid.</p>
      <p class="note"><?= e($siteSettings['disclaimer_text'] ?? '') ?></p>
    <?php endif; ?>
  </div>
</div>
