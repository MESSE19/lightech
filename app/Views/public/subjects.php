<?php
$levelsByBoard = [];
foreach ($levels as $l) {
    $levelsByBoard[(int)$l['board_id']][] = $l;
}
?>
<?= \App\Core\View::renderPartial('partials/page_head', [
    'breadcrumbs' => $breadcrumbs ?? [],
    'heading' => 'Subjects and levels',
    'intro' => 'Every subject and level in the library, with the number of documents available for each.',
]) ?>

<div class="container page-body">
  <section class="board-block">
    <h2>Subjects</h2>
    <p>Covers both ZIMSEC and Cambridge material for the subject.</p>
    <ul class="subject-index">
      <?php foreach ($subjects as $s): ?>
        <li><a href="<?= e(url('/subject/' . $s['slug'])) ?>"<?= (int)$s['resource_count'] === 0 ? ' class="is-empty"' : '' ?>><span><?= e($s['name']) ?></span><span class="count"><?= number_format((int)$s['resource_count']) ?></span></a></li>
      <?php endforeach; ?>
    </ul>
  </section>

  <?php foreach ($boards as $b): ?>
    <section class="board-block">
      <span class="eyebrow"><?= e($b['short_name']) ?></span>
      <h2><?= e($b['name']) ?></h2>
      <?php if (!empty($b['description'])): ?><p><?= e($b['description']) ?></p><?php endif; ?>
      <ul class="level-grid">
        <?php foreach ($levelsByBoard[(int)$b['id']] ?? [] as $l): ?>
          <li><a href="<?= e(url('/board/' . $b['slug'] . '/' . $l['slug'])) ?>"><span><?= e($l['name']) ?></span><span class="count"><?= (int)$l['resource_count'] ?></span></a></li>
        <?php endforeach; ?>
      </ul>
    </section>
  <?php endforeach; ?>
</div>
