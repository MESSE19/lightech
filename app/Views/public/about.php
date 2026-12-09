<?php $siteName = $siteSettings['site_name'] ?? 'LightYearTech Library'; ?>
<?= \App\Core\View::renderPartial('partials/page_head', [
    'breadcrumbs' => $breadcrumbs ?? [],
    'heading' => 'About ' . $siteName,
    'intro' => 'A free, independent library of exam and study material for ZIMSEC and Cambridge learners.',
    'narrow' => true,
]) ?>

<div class="container container-narrow page-body">
  <div class="prose">
    <p><?= e($siteName) ?> collects past papers, marking schemes, syllabuses, textbooks and revision notes in one place so that students, teachers and schools can find the right document quickly.</p>
    <p>The site is built for the way most learners in Zimbabwe get online: on a phone, often on limited data. Pages are light, every document can be previewed before it is downloaded, and interrupted downloads can resume. You don’t need an account.</p>

    <?php if ((int)$stats['resources'] > 0): ?>
      <div class="stat-inline">
        <div><strong><?= number_format((int)$stats['resources']) ?></strong><span>documents</span></div>
        <div><strong><?= number_format((int)$stats['subjects']) ?></strong><span>subjects</span></div>
        <div><strong><?= number_format((int)$stats['downloads']) ?></strong><span>downloads</span></div>
      </div>
    <?php endif; ?>

    <h2>What we publish</h2>
    <p>We only publish material that is original, openly licensed, in the public domain, or that we have permission to share. If you own the rights to a document and want it removed, use the <a href="<?= e(url('/takedown-request')) ?>">takedown form</a>.</p>

    <h2>How documents are checked</h2>
    <p>Every document shows its author or responsible department, curriculum alignment, review status, version and date of last review. Read <a href="<?= e(url('/how-we-review')) ?>">how we review documents</a>.</p>

    <h2>Missing something?</h2>
    <p>If you can’t find a paper or book, <a href="<?= e(url('/request-resource')) ?>">send us a request</a>. Requests help us decide what to add next.</p>

    <p class="note"><?= e($siteSettings['disclaimer_text'] ?? '') ?></p>
  </div>
</div>
