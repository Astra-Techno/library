<?php
/** Issue, step 3: check the member, the books and the return date, then confirm. @var array $member @var array $books @var string $dueOn */
?>
<h1 class="d-h1"><?= e(tx('Check and confirm')) ?></h1>

<section class="d-card">
  <h2 class="d-label"><?= e(tx('Member')) ?></h2>
  <?= partial('desk/_member', ['m' => $member]) ?>
</section>

<section class="d-card">
  <h2 class="d-label"><?= e(tx('Books')) ?> (<?= count($books) ?>)</h2>
  <ul class="d-list">
    <?php foreach ($books as $b): ?><li class="d-list-row"><?= partial('desk/_book', ['b' => $b]) ?></li><?php endforeach; ?>
  </ul>
</section>

<section class="d-card d-card-teal">
  <h2 class="d-label"><?= e(tx('Return by')) ?></h2>
  <p class="d-big-date" data-due><?= e(\Library\Desk::date($dueOn)) ?></p>
</section>

<form class="d-go" method="post" action="<?= e(url('/desk/issue')) ?>" data-busy>
  <?= csrf_field() ?>
  <input type="hidden" name="member" value="<?= (int) $member['id'] ?>">
  <input type="hidden" name="books" value="<?= e(implode(',', array_map(static fn (array $b) => (int) $b['id'], $books))) ?>">
  <button type="submit" class="d-btn d-btn-teal d-btn-xl"><?= icon('check', 24) ?><span><?= e(tx('Confirm issue')) ?></span></button>
</form>
<a class="d-btn d-btn-outline" href="<?= e(url('/')) ?>"><?= icon('x', 24) ?><span><?= e(tx('Cancel')) ?></span></a>
