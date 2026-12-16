<?php
/**
 * The frame round every desk step: a Back link and "Step 1 of 3" above one job.
 * It sits inside the main layout, so the top menu and the bottom tabs stay on every screen.
 *
 * @var string $content @var string $lang
 * @var string|null $back  where Back goes
 * @var bool|null $noNav   a finished job: no Back
 * @var array|null $step   [this step, of steps]
 */
$lang = $lang ?? \Library\Desk::lang();
$noNav = !empty($noNav);
?>
<div class="desk-flow lang-<?= e($lang) ?>" lang="<?= $lang === 'ta' ? 'ta' : 'en' ?>">
  <?php if (!$noNav || !empty($step)): ?>
  <div class="d-head">
    <?php if (!$noNav): ?>
    <a class="back" href="<?= e($back ?? url('/')) ?>" data-back><?= icon('chevron-left', 22) ?><?= e(tx('Back')) ?></a>
    <?php endif; ?>
    <?php if (!empty($step)): ?>
    <span class="d-step"><?= e(tx('Step %d of %d', $step[0], $step[1])) ?></span>
    <?php endif; ?>
  </div>
  <?php if (!empty($step)): ?>
  <progress class="d-prog" value="<?= (int) $step[0] ?>" max="<?= (int) $step[1] ?>" aria-hidden="true"></progress>
  <?php endif; ?>
  <?php endif; ?>
  <?= $content ?>
</div>
