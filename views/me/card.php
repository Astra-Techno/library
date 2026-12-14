<?php
/** @var array $m */
$st = $lib->memberStatus($m);
$days = days_between(today(), (string) $m['valid_till']);
$canAsk = $days <= \Library\Library::RENEW_FROM_DAYS && empty($m['renew_requested_at']) && ($m['status'] ?? 'active') === 'active';
?>
<div class="head">
  <div class="head-row">
    <div class="head-text"><h1>My library card</h1></div>
    <?= partial('me/_bell', ['unread' => $unread]) ?>
  </div>
</div>

<section class="libcard" aria-label="Library card">
  <div class="libcard-top">
    <span class="libcard-lib"><?= partial('partials/logo', ['size' => 24]) ?><?= e($settings->get('library_name')) ?></span>
    <?= partial('partials/avatar', ['m' => $m, 'own' => true]) ?>
  </div>
  <div class="libcard-name"><?= e($m['name']) ?></div>
  <div class="libcard-row">
    <div><span>Card number</span><strong><?= e($m['card_no']) ?></strong></div>
    <div><span>Valid till</span><strong><?= e(nice_date((string) $m['valid_till'], false)) ?></strong></div>
  </div>
  <div class="libcard-code"><?= \Library\Barcode::svg((string) $m['card_no'], 'Library card number ' . $m['card_no']) ?></div>
</section>
<p class="hint center">Show this at the desk when you borrow. Turn up your screen brightness if the scanner can't read it.</p>

<section class="section">
  <h2 class="h3">Card status</h2>
  <dl class="facts card">
    <div><dt>Status</dt><dd><span class="badge is-<?= e($st['key']) ?>"><?= e($st['label']) ?></span></dd></div>
    <div><dt><?= $days < 0 ? 'Ran out on' : 'Runs out on' ?></dt><dd class="<?= $days < 0 ? 'is-late' : '' ?>"><?= e(nice_date((string) $m['valid_till'])) ?><?= $days >= 0 ? ' · ' . e($days === 0 ? 'today' : 'in ' . plural($days, 'day')) : '' ?></dd></div>
  </dl>
  <?php if (!empty($m['renew_requested_at'])): ?>
  <p class="alert alert-ok">You asked the library to renew your card on <?= e(nice_date(substr((string) $m['renew_requested_at'], 0, 10))) ?>. You'll get a message here when it's done.</p>
  <?php elseif ($canAsk): ?>
  <form method="post" action="<?= e(url('/me/card/renew')) ?>">
    <?= csrf_field() ?>
    <button class="btn btn-primary btn-block" type="submit"><?= icon('calendar', 20) ?>Ask the library to renew my card</button>
  </form>
  <?php else: ?>
  <p class="hint">You can ask for a renewal here from <?= e(nice_date(date('Y-m-d', strtotime((string) $m['valid_till'] . ' -' . \Library\Library::RENEW_FROM_DAYS . ' days')))) ?>.</p>
  <?php endif; ?>
</section>
