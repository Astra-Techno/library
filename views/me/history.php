<?php
/** @var array $history */
?>
<div class="head">
  <a class="back" href="<?= e(url('/me')) ?>"><?= icon('chevron-left', 22) ?><span>My books</span></a>
  <h1>Books I have read</h1>
</div>
<?php if (!$history): ?>
<div class="empty"><?= icon('book', 32) ?><p>Books you bring back will show here.</p></div>
<?php else: ?>
<ul class="list">
  <?php foreach ($history as $h): $back = substr((string) $h['returned_at'], 0, 10); ?>
  <li>
    <a class="row" href="<?= e(url('/me/books/' . $h['book_id'])) ?>">
      <?= partial('partials/cover', ['book' => ['id' => $h['book_id'], 'title' => $h['title'], 'cover' => $h['cover']]]) ?>
      <span class="row-main">
        <span class="row-title"><?= e($h['title']) ?></span>
        <span class="row-sub"><?= e(trim((string) $h['author']) !== '' ? $h['author'] . ' · ' : '') ?>Returned <?= e(nice_date($back, false)) ?></span>
      </span>
      <span class="chev"><?= icon('chevron-right', 16) ?></span>
    </a>
  </li>
  <?php endforeach; ?>
</ul>
<?php endif; ?>
