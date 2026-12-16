<?php
/** @var array $b  a row from Library::books() */
$st = \Library\Library::bookStatus($b);
$sub = trim(implode(' · ', array_filter([(string) $b['author'], (string) $b['shelf']])));
if (!empty($b['loan_id']) && !empty($b['member_name'])) {
    $sub = 'With ' . $b['member_name'];
}
$out = !empty($b['loan_id']);
// Lend goes to the one step-by-step lend flow, with this book already picked.
$lendTo = $st['key'] === 'held'
    ? url('/desk/issue/books', ['member' => $b['hold_member_id'], 'books' => $b['id']])
    : url('/desk/issue', ['books' => $b['id']]);
?>
<li class="swipe<?= $out ? ' can-swipe' : '' ?>" data-book="<?= (int) $b['id'] ?>">
  <a class="row" href="<?= e(url('/books/' . $b['id'])) ?>" data-sheet>
    <?= partial('partials/cover', ['book' => $b]) ?>
    <span class="row-main">
      <span class="row-title"><?= e($b['title']) ?></span>
      <span class="row-sub"><?= e($sub ?: 'No author or shelf yet') ?></span>
      <span class="st is-<?= e($st['key']) ?>" data-status><?= e($st['label']) ?></span>
    </span>
    <span class="chev"><?= icon('chevron-right', 16) ?></span>
  </a>
  <?php if ($out): ?>
  <form class="swipe-action" method="post" action="<?= e(url('/loans/' . $b['loan_id'] . '/return')) ?>" data-return>
    <?= csrf_field() ?>
    <button type="submit" aria-label="Take back &quot;<?= e($b['title']) ?>&quot;"><?= icon('book-in', 22) ?><span>Take back</span></button>
  </form>
  <?php else: ?>
  <a class="row-action" href="<?= e($lendTo) ?>">Lend</a>
  <?php endif; ?>
</li>
