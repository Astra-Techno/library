<?php
/** @var array $book @var array $history @var array $holds */
$st = \Library\Library::bookStatus($book);
$canFind = empty($book['cover']) && (\Library\Covers::isbn($book['isbn'] ?? null) ?? \Library\Covers::isbn($book['barcode'] ?? null)) !== null;
$here = url('/books/' . $book['id']);
?>
<div class="sheet-page" data-sheet-content>
  <div class="head only-page">
    <a class="back" href="<?= e(url('/books')) ?>" data-back><?= icon('chevron-left', 22) ?><span>Books</span></a>
  </div>

  <div class="book-hero">
    <?= partial('partials/cover', ['book' => $book, 'size' => 'lg']) ?>
    <div>
      <h1 class="book-title"><?= e($book['title']) ?></h1>
      <p class="muted"><?= e($book['author'] ?: 'Author not added') ?></p>
      <span class="badge is-<?= e($st['key']) ?>"><?= e($st['key'] === 'lent' ? 'Lent out' : $st['label']) ?></span>
    </div>
  </div>

  <dl class="facts">
    <?php if (!empty($book['loan_id'])): ?>
    <div><dt>Borrowed by</dt><dd><a href="<?= e(url('/members/' . $book['member_id'])) ?>"><?= e($book['member_name']) ?></a></dd></div>
    <div><dt>Due back</dt><dd class="<?= $st['key'] === 'late' ? 'is-late' : '' ?>"><?= e(nice_date((string) $book['due_on'])) ?></dd></div>
    <?php endif; ?>
    <div><dt>Shelf</dt><dd><?= e($book['shelf'] ?: '—') ?></dd></div>
    <div><dt>Barcode</dt><dd><?= e($book['barcode'] ?: '—') ?></dd></div>
    <?php if (!empty($book['isbn'])): ?><div><dt>ISBN</dt><dd><?= e($book['isbn']) ?></dd></div><?php endif; ?>
    <?php if (!empty($book['note'])): ?><div><dt>Note</dt><dd><?= e($book['note']) ?></dd></div><?php endif; ?>
  </dl>

  <div class="actions-stack">
    <?php if (!empty($book['loan_id'])): ?>
      <form method="post" action="<?= e(url('/loans/' . $book['loan_id'] . '/return')) ?>">
        <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($here) ?>">
        <button class="btn btn-primary btn-block" type="submit"><?= icon('check', 20) ?>Mark as returned</button>
      </form>
      <form method="post" action="<?= e(url('/loans/' . $book['loan_id'] . '/extend')) ?>">
        <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($here) ?>">
        <button class="btn btn-secondary btn-block" type="submit"><?= icon('clock', 20) ?>Give 1 more week</button>
      </form>
      <?php if ($st['key'] === 'late'): ?>
      <form method="post" action="<?= e(url('/loans/' . $book['loan_id'] . '/remind')) ?>">
        <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($here) ?>">
        <button class="btn btn-secondary btn-block" type="submit"><?= icon('message', 20) ?>Send a reminder SMS</button>
      </form>
      <?php endif; ?>
      <?php if (!empty($book['member_phone']) && days_between(today(), (string) $book['due_on']) <= max(1, $settings->int('reminder_days_before'))): ?>
      <a class="btn btn-wa btn-block" href="<?= e(whatsapp_url((string) $book['member_phone'], $lib->whatsAppText($book, (string) $book['member_name']))) ?>" target="_blank" rel="noopener"><?= icon('message', 20) ?>Remind <?= e(explode(' ', (string) $book['member_name'])[0]) ?> on WhatsApp</a>
      <?php endif; ?>
    <?php elseif (!empty($book['hold_id'])): ?>
      <p class="alert alert-info">Kept for <?= e($book['hold_member_name']) ?> until <?= e(nice_date((string) $book['hold_keep_till'])) ?>. They have it on hold and got a message that it's back.</p>
      <a class="btn btn-primary btn-block" href="<?= e(url('/lend', ['book' => $book['id'], 'member' => $book['hold_member_id']])) ?>"><?= icon('arrow-right', 20) ?>Lend it to <?= e(explode(' ', (string) $book['hold_member_name'])[0]) ?></a>
    <?php else: ?>
      <a class="btn btn-primary btn-block" href="<?= e(url('/lend', ['book' => $book['id']])) ?>"><?= icon('arrow-right', 20) ?>Lend this book</a>
    <?php endif; ?>
    <?php if ($canFind): ?>
    <form method="post" action="<?= e(url('/books/' . $book['id'] . '/cover/find')) ?>">
      <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($here) ?>">
      <button class="btn btn-ghost btn-block" type="submit"><?= icon('search', 20) ?>Find the cover online</button>
    </form>
    <?php endif; ?>
    <a class="btn btn-ghost btn-block" href="<?= e(url('/books/' . $book['id'] . '/edit')) ?>"><?= icon('edit', 20) ?>Edit details<?= empty($book['cover']) ? ' or add a photo' : '' ?></a>
  </div>

  <?php if (!empty($holds)): ?>
  <section class="section">
    <h2 class="h3">Holds</h2>
    <ul class="list list-compact">
      <?php foreach ($holds as $i => $h): ?>
      <li class="row row-static">
        <?= partial('partials/avatar', ['m' => ['id' => $h['member_id'], 'name' => $h['member_name'], 'photo' => $h['photo']]]) ?>
        <span class="row-main">
          <span class="row-title"><a href="<?= e(url('/members/' . $h['member_id'])) ?>"><?= e($h['member_name']) ?></a></span>
          <span class="row-sub"><?= $h['status'] === 'ready' ? 'Kept for them till ' . e(nice_date((string) $h['keep_till'], false)) : 'Waiting since ' . e(nice_date(substr((string) $h['created_at'], 0, 10), false)) ?></span>
        </span>
        <form method="post" action="<?= e(url('/holds/' . $h['id'] . '/cancel')) ?>" data-confirm="Cancel <?= e($h['member_name']) ?>'s hold? They get a message in the app.">
          <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($here) ?>">
          <button class="btn btn-ghost btn-sm" type="submit">Cancel</button>
        </form>
      </li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>

  <?php if ($history): ?>
  <section class="section">
    <h2 class="h3">Who borrowed it before</h2>
    <ul class="list list-compact">
      <?php foreach ($history as $h): ?>
      <li class="row row-static">
        <span class="row-main">
          <span class="row-title"><?= e($h['member_name']) ?></span>
          <span class="row-sub">Lent <?= e(nice_date((string) $h['lent_at'], false)) ?><?= $h['returned_at'] ? ' · returned ' . e(nice_date((string) $h['returned_at'], false)) : ' · due ' . e(nice_date((string) $h['due_on'], false)) ?></span>
        </span>
        <?php if (!$h['returned_at']): ?><span class="badge is-lent">Has it</span>
        <?php elseif (substr((string) $h['returned_at'], 0, 10) > (string) $h['due_on']): ?><span class="badge is-late"><?= e(plural(days_between((string) $h['due_on'], substr((string) $h['returned_at'], 0, 10)), 'day')) ?> late</span><?php endif; ?>
      </li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>
</div>
