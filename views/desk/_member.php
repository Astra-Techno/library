<?php
/** A member in one line: face, name, card number. @var array $m @var string|null $extra */
?>
<div class="d-who">
  <?= partial('partials/avatar', ['m' => $m]) ?>
  <span class="d-who-main">
    <span class="d-who-name"><?= e($m['name']) ?></span>
    <span class="d-who-sub"><?= e(tx('Card number')) ?> <?= e($m['card_no']) ?><?php if (!empty($extra)): ?> · <?= e($extra) ?><?php endif; ?></span>
  </span>
</div>
