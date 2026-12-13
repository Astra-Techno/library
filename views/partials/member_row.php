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
    </span>
    <?php if ($st['key'] !== 'active'): ?><span class="badge is-<?= e($st['key']) ?>"><?= e($st['label']) ?></span><?php elseif (!empty($m['renew_requested_at'])): ?><span class="badge is-expiring">Asked to renew</span><?php endif; ?>
    <span class="chev"><?= icon('chevron-right', 16) ?></span>
  </a>
</li>
