<?php
/** Return, step 2: who has the book and is it late. @var array $book @var array|null $member @var array $late */
?>
<h1 class="d-h1"><?= e(tx('Check and confirm')) ?></h1>

<section class="d-card">
  <?= partial('desk/_book', ['b' => $book]) ?>
</section>

<section class="d-card">
  <h2 class="d-label"><?= e(tx('Borrowed by')) ?></h2>
  <?php if ($member): ?><?= partial('desk/_member', ['m' => $member]) ?><?php else: ?><p class="d-who-name"><?= e($book['member_name']) ?></p><?php endif; ?>
</section>

<section class="d-card d-card-<?= $late['key'] === 'late' ? 'red' : ($late['key'] === 'today' ? 'amber' : 'green') ?>">
  <h2 class="d-label"><?= e(tx('Due back')) ?></h2>
  <p class="d-big-date"><?= e(\Library\Desk::date((string) $book['due_on'])) ?></p>
  <p class="d-pill is-<?= e($late['key']) ?>" data-lateness="<?= e($late['key']) ?>"><?= icon($late['key'] === 'late' ? 'alert' : 'check', 28) ?><span><?= e($late['label']) ?></span></p>
</section>

<form class="d-go" method="post" action="<?= e(url('/desk/return')) ?>" data-busy>
  <?= csrf_field() ?>
  <input type="hidden" name="loan" value="<?= (int) $book['loan_id'] ?>">
  <button type="submit" class="d-btn d-btn-teal d-btn-xl"><?= icon('check', 24) ?><span><?= e(tx('Confirm return')) ?></span></button>
</form>
<a class="d-btn d-btn-outline" href="<?= e(url('/')) ?>"><?= icon('x', 24) ?><span><?= e(tx('Cancel')) ?></span></a>
