<?php
/** @var array $m @var array $status @var array $current @var array $history @var array $holds @var int $pushPhones */
$here = url('/members/' . $m['id']);
$problem = $lib->cannotBorrow($m);
$inactive = ($m['status'] ?? 'active') === 'inactive';
?>
<div class="head">
  <a class="back" href="<?= e(url('/members')) ?>" data-back><?= icon('chevron-left', 22) ?><span><?= e(tx('Members')) ?></span></a>
  <a class="head-link" href="<?= e(url('/members/' . $m['id'] . '/edit')) ?>">Edit</a>
</div>

<div class="hero2 profile">
  <?= partial('partials/avatar', ['m' => $m, 'size' => 'lg']) ?>
  <h1><?= e($m['name']) ?></h1>
  <p class="hero-sub">Card <?= e($m['card_no']) ?></p>
  <p><span class="st is-<?= e($status['key']) ?>"><?= e($status['label']) ?></span> <span class="muted"><?= (int) ($m['joined_online'] ?? 0) === 1 ? 'Joined online' : 'Member since' ?> <?= e((int) ($m['joined_online'] ?? 0) === 1 ? nice_date((string) $m['created_at']) : date('F Y', strtotime((string) $m['created_at']))) ?></span></p>
</div>

<div class="acts">
  <a class="act" href="tel:<?= e($m['phone']) ?>" aria-label="Call <?= e($m['name']) ?>"><?= icon('phone', 24) ?><span>Call</span></a>
  <a class="act is-wa" href="<?= e(whatsapp_url((string) $m['phone'])) ?>" target="_blank" rel="noopener" aria-label="Open a WhatsApp chat with <?= e($m['name']) ?>"><?= icon('message', 24) ?><span>WhatsApp</span></a>
  <?php if (!$problem): ?>
  <a class="act" href="<?= e(url('/desk/issue/books', ['member' => $m['id']])) ?>" aria-label="Lend <?= e($m['name']) ?> a book"><?= icon('book-out', 24) ?><span><?= e(tx('Lend')) ?></span></a>
  <?php endif; ?>
  <a class="act" href="<?= e(url('/members/' . $m['id'] . '/edit')) ?>" aria-label="Edit <?= e($m['name']) ?>"><?= icon('edit', 24) ?><span>Edit</span></a>
</div>

<?php if ($problem): ?><p class="alert"><?= e($problem) ?></p><?php endif; ?>
<?php if (!empty($m['renew_requested_at']) && !$inactive): ?><p class="alert alert-info"><?= e(explode(' ', (string) $m['name'])[0]) ?> asked in the app to renew their card on <?= e(nice_date(substr((string) $m['renew_requested_at'], 0, 10))) ?>.</p><?php endif; ?>

<div class="grid-2">
<div>
  <div class="stats stats-3">
    <div><strong><?= (int) $m['open_loans'] ?></strong><span>Has now</span></div>
    <div><strong><?= $lib->canStillTake($m) ?></strong><span>Can still take</span></div>
    <div><strong><?= (int) $m['total_loans'] ?></strong><span>Read so far</span></div>
  </div>

  <dl class="group">
    <div><dt>Card</dt><dd><?= e($m['card_no']) ?></dd></div>
    <div><dt>Phone</dt><dd><a href="tel:<?= e($m['phone']) ?>"><?= e($m['phone']) ?></a></dd></div>
    <div><dt>App reminders</dt><dd><?= $pushPhones > 0 ? 'On, ' . e(plural($pushPhones, 'phone')) : 'Off' ?></dd></div>
    <div><dt>Valid till</dt><dd class="<?= (string) $m['valid_till'] < today() ? 'is-late' : '' ?>"><?= e(nice_date((string) $m['valid_till'])) ?></dd></div>
    <?php if (!empty($m['note'])): ?><div><dt>Note</dt><dd><?= e($m['note']) ?></dd></div><?php endif; ?>
  </dl>

  <ul class="list list-nav">
    <?php if ($inactive): ?>
    <li>
      <form method="post" action="<?= e(url('/members/' . $m['id'] . '/activate')) ?>">
        <?= csrf_field() ?>
        <button class="row" type="submit"><span class="mi mi-new"><?= icon('power', 19) ?></span><span class="mi-label">Reactivate this account</span></button>
      </form>
    </li>
    <?php endif; ?>
    <li>
      <form method="post" action="<?= e(url('/members/' . $m['id'] . '/renew')) ?>">
        <?= csrf_field() ?>
        <button class="row" type="submit"><span class="mi mi-renew"><?= icon('calendar', 19) ?></span><span class="mi-label">Renew card for <?= e(($mo = max(1, $settings->int('card_valid_months'))) % 12 === 0 ? plural(intdiv($mo, 12), 'year') : plural($mo, 'month')) ?></span></button>
      </form>
    </li>
    <?php if ((int) $m['blocked'] === 1): ?>
    <li>
      <form method="post" action="<?= e(url('/members/' . $m['id'] . '/unblock')) ?>">
        <?= csrf_field() ?>
        <button class="row" type="submit"><span class="mi mi-new"><?= icon('check', 19) ?></span><span class="mi-label">Unblock this member</span></button>
      </form>
    </li>
    <?php endif; ?>
  </ul>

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
    <ul class="list" data-swipe-hint>
      <?php foreach ($current as $l): $late = days_between((string) $l['due_on'], today()); $remind = $late > 0 || -$late <= max(1, $settings->int('reminder_days_before')); ?>
      <li class="tool-item">
      <div class="swipe can-swipe">
        <a class="row" href="<?= e(url('/books/' . $l['book_id'])) ?>" data-sheet>
          <?= partial('partials/cover', ['book' => ['id' => $l['book_id'], 'title' => $l['title'], 'cover' => $l['cover']]]) ?>
          <span class="row-main">
            <span class="row-title"><?= e($l['title']) ?></span>
            <span class="row-sub">Due back <?= e(nice_date((string) $l['due_on'])) ?></span>
            <span class="st is-<?= $late > 0 ? 'late' : 'lent' ?>" data-status><?= $late > 0 ? e(plural($late, 'day')) . ' late' : 'Has it' ?></span>
          </span>
          <span class="chev"><?= icon('chevron-right', 16) ?></span>
        </a>
        <form class="swipe-action" method="post" action="<?= e(url('/loans/' . $l['id'] . '/return')) ?>" data-return>
          <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($here) ?>">
          <button type="submit" aria-label="Take back &quot;<?= e($l['title']) ?>&quot;"><?= icon('book-in', 22) ?><span>Take back</span></button>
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

  <ul class="list list-danger">
    <?php if ((int) $m['blocked'] !== 1): ?>
    <li>
      <form method="post" action="<?= e(url('/members/' . $m['id'] . '/block')) ?>" data-confirm="Block <?= e($m['name']) ?>? They won't be able to borrow books until you unblock them.">
        <?= csrf_field() ?>
        <button class="row" type="submit">Block this member</button>
      </form>
    </li>
    <?php endif; ?>
    <?php if (!$inactive): ?>
    <li>
      <form method="post" action="<?= e(url('/members/' . $m['id'] . '/deactivate')) ?>" data-confirm="Deactivate <?= e($m['name']) ?>'s account? They won't be able to borrow books. You can reactivate it any time.">
        <?= csrf_field() ?>
        <button class="row" type="submit">Deactivate account</button>
      </form>
    </li>
    <?php endif; ?>
  </ul>
</div>
</div>

<?php if (!$problem): ?>
<div class="bar">
  <a class="btn btn-primary btn-block btn-lg" href="<?= e(url('/desk/issue/books', ['member' => $m['id']])) ?>"><?= icon('book-out', 22) ?><?= e(tx('Lend a book')) ?></a>
</div>
<?php endif; ?>
