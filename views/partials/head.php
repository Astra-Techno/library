<?php
/**
 * Page heading. On phones it is the big title under the status bar,
 * with an optional back link; on desktop it sits above the content.
 *
 * @var string $h1
 * @var string|null $eyebrow
 * @var array{0: string, 1: string}|null $backLink  [url, label]
 * @var string|null $actions  extra HTML on the right
 */
?>
<div class="head">
  <?php if (!empty($backLink)): ?>
  <a class="back" href="<?= e($backLink[0]) ?>" data-back><?= icon('chevron-left', 22) ?><span><?= e($backLink[1]) ?></span></a>
  <?php endif; ?>
  <div class="head-row">
    <div class="head-text">
      <?php if (!empty($eyebrow)): ?><p class="eyebrow"><?= e($eyebrow) ?></p><?php endif; ?>
      <h1><?= e($h1) ?></h1>
    </div>
    <?php if (!empty($actions)): ?><div class="head-actions"><?= $actions ?></div><?php endif; ?>
  </div>
</div>
