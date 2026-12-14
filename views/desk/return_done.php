<?php
/** Return finished: where the book goes now. @var array $loan @var array|null $book @var int $lateDays @var string|null $keptFor */
$shelf = trim((string) ($book['shelf'] ?? ''));
?>
<div class="d-result is-ok">
  <span class="d-result-ic"><?= icon('check', 64) ?></span>
  <h1 class="d-h1"><?= e(tx('Book returned')) ?></h1>
  <p class="d-lead"><?= e($loan['title']) ?></p>
</div>

<?php if ($lateDays > 0): ?>
<p class="d-alert is-late"><?= icon('clock', 30) ?><span><?= e($lateDays === 1 ? tx('1 day late') : tx('%d days late', $lateDays)) ?> · <?= e($loan['member_name']) ?></span></p>
<?php endif; ?>

<?php if ($keptFor !== null): ?>
<p class="d-alert is-hold" data-kept><?= icon('bookmark', 30) ?><span><?= e(tx('Keep this book at the desk for %s. They are waiting for it.', $keptFor)) ?></span></p>
<?php else: ?>
<p class="d-note"><?= icon('book', 30) ?><span><?= e($shelf !== '' ? tx('Put it back on shelf %s.', $shelf) : tx('Put it back on the shelf.')) ?></span></p>
<?php endif; ?>

<a class="d-btn d-btn-navy" href="<?= e(url('/desk/return')) ?>"><?= icon('book-in', 34) ?><span><?= e(tx('Return another')) ?></span></a>
<a class="d-btn d-btn-teal d-btn-xl" href="<?= e(url('/')) ?>"><?= icon('home', 34) ?><span><?= e(tx('Home')) ?></span></a>
