<?php
/** Issue finished: say so, offer a printed receipt, and Undo for two minutes. @var array $loans @var array|null $member @var array $books @var bool $canUndo */
$due = (string) $loans[0]['due_on'];
?>
<div class="d-result is-ok">
  <span class="d-result-ic"><?= icon('check', 64) ?></span>
  <h1 class="d-h1"><?= e($title) ?></h1>
  <p class="d-lead"><?= e(tx('Return by')) ?>: <strong><?= e(\Library\Desk::date($due)) ?></strong></p>
</div>

<section class="d-card">
  <?php if ($member): ?><?= partial('desk/_member', ['m' => $member]) ?><?php endif; ?>
  <ul class="d-list">
    <?php foreach ($books as $b): ?><li class="d-list-row"><?= partial('desk/_book', ['b' => $b]) ?></li><?php endforeach; ?>
  </ul>
</section>

<button type="button" class="d-btn d-btn-navy" data-print hidden><?= icon('printer', 34) ?><span><?= e(tx('Print receipt')) ?></span></button>
<a class="d-btn d-btn-teal d-btn-xl" href="<?= e(url('/')) ?>"><?= icon('home', 34) ?><span><?= e(tx('Home')) ?></span></a>

<?php if ($canUndo): ?>
<form method="post" action="<?= e(url('/desk/issue/undo')) ?>" data-busy>
  <?= csrf_field() ?>
  <input type="hidden" name="loans" value="<?= e(implode(',', array_map(static fn (array $l) => (int) $l['id'], $loans))) ?>">
  <button type="submit" class="d-btn d-btn-outline"><?= icon('undo', 30) ?><span><?= e(tx('Wrong book? Undo')) ?></span></button>
</form>
<?php endif; ?>

<section class="d-receipt" aria-hidden="true">
  <p class="r-lib"><?= e($settings->get('library_name')) ?></p>
  <p class="r-title"><?= e(tx('Receipt')) ?> · <?= e(date('d-m-Y H:i')) ?></p>
  <?php if ($member): ?><p><?= e(tx('Member')) ?>: <?= e($member['name']) ?> (<?= e($member['card_no']) ?>)</p><?php endif; ?>
  <ol>
    <?php foreach ($books as $b): ?><li><?= e($b['title']) ?><?php if (!empty($b['barcode'])): ?> [<?= e($b['barcode']) ?>]<?php endif; ?></li><?php endforeach; ?>
  </ol>
  <p class="r-due"><?= e(tx('Return by')) ?>: <?= e(\Library\Desk::date($due)) ?></p>
  <p><?= e(tx('Thank you. Please return on time.')) ?></p>
</section>
