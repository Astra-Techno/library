<?php
/** @var array $b  a row from Library::books() */
$st = \Library\Library::bookStatus($b);
$letters = mb_convert_case(mb_substr(preg_replace('/[^\p{L}\p{N}]/u', '', (string) $b['title']) ?: '?', 0, 2), MB_CASE_TITLE);
$sub = trim(implode(' · ', array_filter([(string) $b['author'], (string) $b['shelf']])));
if ($st['key'] !== 'shelf' && !empty($b['member_name'])) {
    $sub = 'With ' . $b['member_name'];
}
$out = $st['key'] !== 'shelf';
?>
<li class="swipe<?= $out ? ' can-swipe' : '' ?>" data-book="<?= (int) $b['id'] ?>">
  <a class="row" href="<?= e(url('/books/' . $b['id'])) ?>" data-sheet>
    <span class="cover tone-<?= e(avatar_tone((string) $b['title'])) ?>" aria-hidden="true"><?= e($letters) ?></span>
    <span class="row-main">
      <span class="row-title"><?= e($b['title']) ?></span>
      <span class="row-sub"><?= e($sub ?: 'No author or shelf yet') ?></span>
    </span>
    <span class="badge is-<?= e($st['key']) ?>" data-status><?= e($st['label']) ?></span>
    <span class="chev"><?= icon('chevron-right', 16) ?></span>
  </a>
  <?php if ($out): ?>
  <form class="swipe-action" method="post" action="<?= e(url('/loans/' . $b['loan_id'] . '/return')) ?>" data-return>
    <?= csrf_field() ?>
    <button type="submit" aria-label="Mark &quot;<?= e($b['title']) ?>&quot; as returned"><?= icon('check', 22) ?><span>Returned</span></button>
  </form>
  <?php else: ?>
  <a class="row-action" href="<?= e(url('/lend', ['book' => $b['id']])) ?>">Lend</a>
  <?php endif; ?>
</li>
