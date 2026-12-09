<?php
use App\Models\GovernanceModel;
$st = $status ?? 'unreviewed';
?>
<span class="review-badge review-<?= e($st) ?>"<?= !empty($withTitle) ? ' title="' . e(GovernanceModel::REVIEW_HELP[$st] ?? '') . '"' : '' ?>><?php if (in_array($st, ['validated', 'approved'], true)): ?><?= icon('check', 12) ?><?php endif; ?><?= e(GovernanceModel::reviewLabel($st)) ?></span>
