<?php /** A member's profile, simple: card, can they borrow, and the books they have. @var array $member @var string|null $problem @var array $loans */ ?>
<div class="d-profile">
  <?= partial('partials/avatar', ['m' => $member, 'size' => 'lg']) ?>
  <h1 class="d-h1"><?= e($member['name']) ?></h1>
</div>

<section class="d-card d-facts">
  <div><span class="d-label"><?= e(tx('Card number')) ?></span><span class="d-fact"><?= e($member['card_no']) ?></span></div>
  <div><span class="d-label"><?= e(tx('Phone number')) ?></span><span class="d-fact"><?= e($member['phone']) ?></span></div>
  <div><span class="d-label"><?= e(tx('Card valid till')) ?></span><span class="d-fact"><?= e(\Library\Desk::date((string) $member['valid_till'])) ?></span></div>
</section>

<?php if ($problem): ?>
<p class="d-alert" data-borrow="no"><?= icon('alert', 30) ?><span><strong><?= e(tx('Cannot borrow')) ?>.</strong> <?= e($problem) ?></span></p>
<?php else: ?>
<p class="d-note is-ok" data-borrow="yes"><?= icon('check', 30) ?><span><?= e(tx('Can borrow')) ?> · <?= e(tx('Can take %d more', $lib->canStillTake($member))) ?></span></p>
<?php endif; ?>

<section class="d-card">
  <h2 class="d-h2"><?= e(tx('Borrowed books')) ?> (<?= count($loans) ?>)</h2>
  <?php if (!$loans): ?>
  <p class="d-small"><?= e(tx('No books borrowed.')) ?></p>
  <?php else: ?>
  <ul class="d-list">
    <?php foreach ($loans as $l): $late = \Library\Desk::lateness((string) $l['due_on']); ?>
    <li class="d-list-row">
      <?= partial('desk/_book', ['b' => ['id' => $l['book_id'], 'title' => $l['title'], 'author' => $l['author'] ?? '', 'cover' => $l['cover'] ?? ''], 'line' => \Library\Desk::date((string) $l['due_on']) . ' · ' . $late['label'], 'tone' => $late['key']]) ?>
      <a class="d-chip" href="<?= e(url('/desk/return/confirm', ['book' => $l['book_id']])) ?>"><?= icon('book-in', 22) ?><span><?= e(tx('Return')) ?></span></a>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>

<?php if (!$problem): ?>
<a class="d-btn d-btn-teal d-btn-xl" href="<?= e(url('/desk/issue/books', ['member' => $member['id']])) ?>"><?= icon('book-out', 34) ?><span><?= e(tx('Issue a book')) ?></span></a>
<?php endif; ?>
