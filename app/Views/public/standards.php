<?php use App\Models\GovernanceModel; ?>
<?= \App\Core\View::renderPartial('partials/page_head', [
    'breadcrumbs' => $breadcrumbs ?? [],
    'heading' => 'How we review documents',
    'intro' => 'What each label on a document means, who checks it, and how changes are recorded.',
    'narrow' => true,
]) ?>

<div class="container container-narrow page-body">
  <div class="prose">
    <p>Every document in the library shows who made it, what it is aligned to, how far it has been reviewed and when it last changed. Teachers can then decide how much to rely on it.</p>

    <h2>Review status</h2>
    <ul class="status-list">
      <?php foreach (GovernanceModel::REVIEW_STATUSES as $key => $label): ?>
        <li><span class="review-badge review-<?= e($key) ?>"><?= e($label) ?></span> <span><?= e(GovernanceModel::REVIEW_HELP[$key]) ?></span></li>
      <?php endforeach; ?>
    </ul>
    <p>The public can see a document only after a reviewer has validated it, or when it is an official document with its source named. School marking guides are always labelled as school material.</p>

    <h2>What the document is based on</h2>
    <ul class="status-list">
      <?php foreach (GovernanceModel::CONTENT_BASIS as $key => $label): ?>
        <li><strong><?= e($label) ?>.</strong> <span><?= e(GovernanceModel::CONTENT_BASIS_HELP[$key]) ?></span></li>
      <?php endforeach; ?>
    </ul>

    <h2>What every document records</h2>
    <ul>
      <li>Author or responsible department, and the person who reviewed it</li>
      <li>Exam board, level, subject and audience (learners, teachers or both)</li>
      <li>Curriculum alignment and the skill or competency it develops</li>
      <li>Version number, date of last review and a history of what changed</li>
      <li>Sources, evidence or piloting, and the licence it is shared under</li>
    </ul>

    <h2>Collections</h2>
    <p>Documents are grouped into <a href="<?= e(url('/collections')) ?>">collections</a>. Each collection names the person responsible for its content and keeping it up to date.</p>

    <h2>Found a problem or have an improvement?</h2>
    <p>Every document page has a <strong>Report a problem or suggest an improvement</strong> form. Reports go to the library team and the person responsible for the collection. You can also <a href="<?= e(url('/contact')) ?>">contact us</a> directly.</p>

    <p class="note"><?= e($siteSettings['disclaimer_text'] ?? '') ?></p>
  </div>
</div>
