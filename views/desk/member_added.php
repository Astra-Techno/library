<?php /** A new member: show the card number big. @var array $member */ ?>
<div class="d-result is-ok">
  <span class="d-result-ic"><?= icon('check', 64) ?></span>
  <h1 class="d-h1"><?= e(tx('Member added')) ?></h1>
  <p class="d-lead"><?= e($member['name']) ?></p>
</div>
<section class="d-card d-card-teal">
  <h2 class="d-label"><?= e(tx('Card number')) ?></h2>
  <p class="d-cardno" data-card><?= e($member['card_no']) ?></p>
  <p class="d-small"><?= e(tx('Give this card number to the member.')) ?></p>
</section>
<a class="d-btn d-btn-navy" href="<?= e(url('/desk/issue/books', ['member' => $member['id']])) ?>"><?= icon('book-out', 24) ?><span><?= e(tx('Issue a book')) ?></span></a>
<a class="d-btn d-btn-teal d-btn-xl" href="<?= e(url('/')) ?>"><?= icon('home', 24) ?><span><?= e(tx('Home')) ?></span></a>
