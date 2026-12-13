<?php
/** @var int $page @var int $pages @var string $path @var array $params */
if ($pages <= 1) {
    return;
}
?>
<nav class="pager" aria-label="Pages">
  <?php if ($page > 1): ?>
  <a class="btn btn-secondary" href="<?= e(url($path, $params + ['page' => $page - 1])) ?>"><?= icon('chevron-left', 18) ?>Back</a>
  <?php endif; ?>
  <span>Page <?= $page ?> of <?= $pages ?></span>
  <?php if ($page < $pages): ?>
  <a class="btn btn-secondary" href="<?= e(url($path, $params + ['page' => $page + 1])) ?>">More<?= icon('chevron-right', 18) ?></a>
  <?php endif; ?>
</nav>
