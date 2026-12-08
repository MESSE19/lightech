<div class="doc-cover" aria-hidden="true">
  <span class="dc-board"><?= e($resource['board_short_name'] ?? '') ?><?= !empty($resource['type_name']) ? ' · ' . e($resource['type_name']) : '' ?></span>
  <span class="dc-title"><?= e($resource['title'] ?? '') ?></span>
  <span class="dc-lines"><i></i><i></i><i></i></span>
</div>
