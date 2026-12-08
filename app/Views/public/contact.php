<?= \App\Core\View::renderPartial('partials/page_head', [
    'breadcrumbs' => $breadcrumbs ?? [],
    'heading' => 'Contact',
    'intro' => 'Questions about the library, school partnerships or content? Get in touch.',
    'narrow' => true,
]) ?>

<div class="container container-narrow page-body">
  <ul class="info-list">
    <?php if (!empty($siteSettings['contact_email'])): ?>
      <li><?= icon('mail', 20) ?><div><div class="label">Email</div><a class="value" href="mailto:<?= e($siteSettings['contact_email']) ?>"><?= e($siteSettings['contact_email']) ?></a></div></li>
    <?php endif; ?>
    <?php if (!empty($siteSettings['contact_phone'])): ?>
      <li><?= icon('phone', 20) ?><div><div class="label">Phone and WhatsApp</div><a class="value" href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string)$siteSettings['contact_phone'])) ?>"><?= e($siteSettings['contact_phone']) ?></a></div></li>
    <?php endif; ?>
    <?php if (!empty($siteSettings['contact_address'])): ?>
      <li><?= icon('globe', 20) ?><div><div class="label">Location</div><div class="value"><?= e($siteSettings['contact_address']) ?></div></div></li>
    <?php endif; ?>
  </ul>

  <div class="prose" style="margin-top:28px;">
    <h2>Looking for a document?</h2>
    <p>The quickest way to get a missing paper or book added is the <a href="<?= e(url('/request-resource')) ?>">request form</a>. For copyright matters, please use the <a href="<?= e(url('/takedown-request')) ?>">takedown form</a> so your notice reaches the right person.</p>
  </div>
</div>
