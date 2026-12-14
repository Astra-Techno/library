<?php
/** @var array $m @var array $status @var array $current @var array $history @var array $holds @var int $pushPhones */
$here = url('/members/' . $m['id']);
$problem = $lib->cannotBorrow($m);
$inactive = ($m['status'] ?? 'active') === 'inactive';
?>
<div class="head">
  <a class="back" href="<?= e(url('/members')) ?>" data-back><?= icon('chevron-left', 22) ?><span>Members</span></a>
  <a class="head-link" href="<?= e(url('/members/' . $m['id'] . '/edit')) ?>">Edit</a>
</div>

<div class="profile">
  <?= partial('partials/avatar', ['m' => $m, 'size' => 'lg']) ?>
  <h1><?= e($m['name']) ?></h1>
  <p><span class="badge is-<?= e($status['key']) ?>"><?= e($status['label']) ?></span> <span class="muted"><?= (int) ($m['joined_online'] ?? 0) === 1 ? 'Joined online' : 'Member since' ?> <?= e((int) ($m['joined_online'] ?? 0) === 1 ? nice_date((string) $m['created_at']) : date('F Y', strtotime((string) $m['created_at']))) ?></span></p>
</div>

<div class="grid-2">
<div>
  <dl class="facts card">
    <div><dt>Card</dt><dd><?= e($m['card_no']) ?></dd></div>
    <div><dt>Phone</dt><dd><a href="tel:<?= e($m['phone']) ?>"><?= e($m['phone']) ?></a><a class="wa-inline" href="<?= e(whatsapp_url((string) $m['phone'])) ?>" target="_blank" rel="noopener" aria-label="Open a WhatsApp chat with <?= e($m['name']) ?>">WhatsApp</a></dd></div>
    <div><dt>App reminders</dt><dd><?= $pushPhones > 0 ? 'On, ' . e(plural($pushPhones, 'phone')) : 'Off' ?></dd></div>
    <div><dt>Valid till</dt><dd class="<?= (string) $m['valid_till'] < today() ? 'is-late' : '' ?>"><?= e(nice_date((string) $m['valid_till'])) ?></dd></div>
    <?php if (!empty($m['note'])): ?><div><dt>Note</dt><dd><?= e($m['note']) ?></dd></div><?php endif; ?>
  </dl>

  <div class="stats stats-3">
    <div><strong><?= (int) $m['open_loans'] ?></strong><span>Has now</span></div>
    <div><strong><?= $lib->canStillTake($m) ?></strong><span>Can still take</span></div>
    <div><strong><?= (int) $m['total_loans'] ?></strong><span>Read so far</span></div>
  </div>

  <?php if ($problem): ?><p class="alert"><?= e($problem) ?></p><?php endif; ?>
  <?php if (!empty($m['renew_requested_at']) && !$inactive): ?><p class="alert alert-info"><?= e(explode(' ', (string) $m['name'])[0]) ?> asked in the app to renew their card on <?= e(nice_date(substr((string) $m['renew_requested_at'], 0, 10))) ?>.</p><?php endif; ?>

  <div class="actions-stack">
    <?php if (!$problem): ?>
    <a class="btn btn-primary btn-block" href="<?= e(url('/lend', ['member' => $m['id'], 'back' => $here])) ?>"><?= icon('arrow-right', 20) ?>Lend a book</a>
    <?php endif; ?>
    <?php if ($inactive): ?>
    <form method="post" action="<?= e(url('/members/' . $m['id'] . '/activate')) ?>">
      <?= csrf_field() ?>
      <button class="btn btn-primary btn-block" type="submit"><?= icon('power', 20) ?>Reactivate this account</button>
    </form>
    <?php endif; ?>
    <form method="post" action="<?= e(url('/members/' . $m['id'] . '/renew')) ?>">
      <?= csrf_field() ?>
      <button class="btn btn-secondary btn-block" type="submit"><?= icon('calendar', 20) ?>Renew card for <?= e(($mo = max(1, $settings->int('card_valid_months'))) % 12 === 0 ? plural(intdiv($mo, 12), 'year') : plural($mo, 'month')) ?></button>
    </form>
    <?php if ((int) $m['blocked'] === 1): ?>
    <form method="post" action="<?= e(url('/members/' . $m['id'] . '/unblock')) ?>">
      <?= csrf_field() ?>
      <button class="btn btn-secondary btn-block" type="submit"><?= icon('check', 20) ?>Unblock this member</button>
    </form>
    <?php else: ?>
    <form method="post" action="<?= e(url('/members/' . $m['id'] . '/block')) ?>" data-confirm="Block <?= e($m['name']) ?>? They won't be able to borrow books until you unblock them.">
      <?= csrf_field() ?>
      <button class="btn btn-danger-ghost btn-block" type="submit"><?= icon('shield', 20) ?>Block this member</button>
    </form>
    <?php endif; ?>
    <?php if (!$inactive): ?>
    <form method="post" action="<?= e(url('/members/' . $m['id'] . '/deactivate')) ?>" data-confirm="Deactivate <?= e($m['name']) ?>'s account? They won't be able to borrow books. You can reactivate it any time.">
      <?= csrf_field() ?>
      <button class="btn btn-danger-ghost btn-block" type="submit"><?= icon('power', 20) ?>Deactivate account</button>
    </form>
    <?php endif; ?>
  </div>

  <section class="section">
    <h2 class="h3">Member sign-in</h2>
    <?php $locked = !empty($m['locked_until']) && strtotime((string) $m['locked_until']) > time(); ?>
    <p class="muted"><?php if (empty($m['pin_hash'])): ?>No PIN yet. Set one with the member so they can sign in on their phone with their phone or card number.<?php elseif ($locked): ?>Locked after too many wrong PINs. Setting a new PIN unlocks it.<?php else: ?>They have a PIN. If they forgot it, set a new one with them.<?php endif; ?></p>
    <form class="form card form-tight" method="post" action="<?= e(url('/members/' . $m['id'] . '/pin')) ?>">
      <?= csrf_field() ?>
      <div class="field-row">
        <div class="field"><label for="m-pin"><?= empty($m['pin_hash']) ? 'PIN' : 'New PIN' ?></label><input id="m-pin" name="pin" type="password" inputmode="numeric" autocomplete="new-password" minlength="4" maxlength="6" pattern="[0-9]{4,6}" required></div>
        <div class="field"><label for="m-pin2">Again</label><input id="m-pin2" name="pin_confirm" type="password" inputmode="numeric" autocomplete="new-password" minlength="4" maxlength="6" pattern="[0-9]{4,6}" required></div>
      </div>
      <p class="hint">Let the member type it, 4 to 6 numbers.</p>
      <button class="btn btn-secondary btn-block" type="submit"><?= icon('key', 20) ?><?= empty($m['pin_hash']) ? 'Set PIN' : 'Set new PIN' ?></button>
    </form>
  </section>
</div>

<div>
  <section class="section">
    <h2 class="h3">Books with this member</h2>
    <?php if (!$current): ?>
      <p class="muted">No books right now.</p>
    <?php else: ?>
    <ul class="list">
      <?php foreach ($current as $l): $late = days_between((string) $l['due_on'], today()); $remind = $late > 0 || -$late <= max(1, $settings->int('reminder_days_before')); ?>
      <li class="tool-item">
      <div class="swipe can-swipe">
        <a class="row" href="<?= e(url('/books/' . $l['book_id'])) ?>" data-sheet>
          <?= partial('partials/cover', ['book' => ['id' => $l['book_id'], 'title' => $l['title'], 'cover' => $l['cover']]]) ?>
          <span class="row-main">
            <span class="row-title"><?= e($l['title']) ?></span>
            <span class="row-sub">Due back <?= e(nice_date((string) $l['due_on'])) ?></span>
          </span>
          <?php if ($late > 0): ?><span class="badge is-late" data-status><?= e(plural($late, 'day')) ?> late</span><?php endif; ?>
          <span class="chev"><?= icon('chevron-right', 16) ?></span>
        </a>
        <form class="swipe-action" method="post" action="<?= e(url('/loans/' . $l['id'] . '/return')) ?>" data-return>
          <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($here) ?>">
          <button type="submit" aria-label="Mark &quot;<?= e($l['title']) ?>&quot; as returned"><?= icon('check', 22) ?><span>Returned</span></button>
        </form>
      </div>
      <?php if ($remind): ?>
      <div class="row-tools row-tools-flat">
        <a class="btn btn-wa btn-sm" href="<?= e(whatsapp_url((string) $m['phone'], $lib->whatsAppText($l, (string) $m['name']))) ?>" target="_blank" rel="noopener" aria-label="Remind <?= e($m['name']) ?> on WhatsApp about &quot;<?= e($l['title']) ?>&quot;"><?= icon('message', 18) ?>Remind on WhatsApp</a>
      </div>
      <?php endif; ?>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </section>

  <?php if ($holds): ?>
  <section class="section">
    <h2 class="h3">On hold</h2>
    <ul class="list list-compact">
      <?php foreach ($holds as $h): ?>
      <li>
        <a class="row" href="<?= e(url('/books/' . $h['book_id'])) ?>" data-sheet>
          <span class="row-main">
            <span class="row-title"><?= e($h['title']) ?></span>
            <span class="row-sub"><?= $h['status'] === 'ready' ? 'Kept at the desk till ' . e(nice_date((string) $h['keep_till'], false)) : 'Waiting · number ' . (int) $h['place'] . ' in line' ?></span>
          </span>
          <?php if ($h['status'] === 'ready'): ?><span class="badge is-held">Ready</span><?php endif; ?>
          <span class="chev"><?= icon('chevron-right', 16) ?></span>
        </a>
      </li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>

  <?php if ($history): ?>
  <section class="section">
    <h2 class="h3">History</h2>
    <ul class="list list-compact">
      <?php foreach ($history as $h): $back = substr((string) $h['returned_at'], 0, 10); $lateBy = days_between((string) $h['due_on'], $back); ?>
      <li class="row row-static">
        <span class="row-main">
          <span class="row-title"><?= e($h['title']) ?></span>
          <span class="row-sub"><?= $lateBy > 0 ? 'Returned ' . e(plural($lateBy, 'day')) . ' late' : 'Returned on time' ?> · <?= e(nice_date($back, false)) ?></span>
        </span>
      </li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>
</div>
</div>
