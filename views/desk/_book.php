<?php
/** A book in one line: cover, title, author, and a line under it. @var array $b @var string|null $line @var string|null $tone */
?>
<span class="d-book">
  <?= partial('partials/cover', ['book' => $b, 'size' => 'lg']) ?>
  <span class="d-book-main">
    <span class="d-book-title"><?= e($b['title']) ?></span>
    <?php if (!empty($b['author'])): ?><span class="d-book-sub"><?= e(tx('By %s', (string) $b['author'])) ?></span><?php endif; ?>
    <?php if (!empty($line)): ?><span class="d-book-line<?= !empty($tone) ? ' is-' . e($tone) : '' ?>"><?= e($line) ?></span><?php endif; ?>
  </span>
</span>
