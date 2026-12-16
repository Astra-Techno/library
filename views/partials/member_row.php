<?php
/** @var array $m  a row from Library::members() @var string|null $href */
$st = $lib->memberStatus($m);
$href = $href ?? url('/members/' . $m['id']);
?>
<li>
  <a class="row" href="<?= e($href) ?>">
    <?= partial('partials/avatar', ['m' => $m]) ?>
    <span class="row-main">
      <span class="row-title"><?= e($m['name']) ?></span>
      <span class="row-sub">Card <?= e($m['card_no']) ?> · <?= e($lib->memberSummary($m)) ?></span>
      <?php if ($st['key'] !== 'active'): ?><span class="st is-<?= e($st['key']) ?>"><?= e($st['label']) ?></span><?php elseif (!empty($m['renew_requested_at'])): ?><span class="st is-renew">Asked to renew</span><?php endif; ?>
    </span>
    <span class="chev"><?= icon('chevron-right', 16) ?></span>
  </a>
</li>
