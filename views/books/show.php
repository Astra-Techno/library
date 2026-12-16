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

  <div class="hero2">
    <?= partial('partials/cover', ['book' => $book, 'size' => 'lg']) ?>
    <h1 class="book-title"><?= e($book['title']) ?></h1>
    <p class="hero-sub"><?= e($book['author'] ?: 'Author not added') ?></p>
    <span class="st is-<?= e($st['key']) ?>"><?= e($st['key'] === 'lent' ? 'Lent out' : $st['label']) ?></span>
  </div>

  <?php $first = !empty($book['member_name']) ? explode(' ', (string) $book['member_name'])[0] : ''; ?>
  <div class="acts">
    <?php if (!empty($book['loan_id'])): ?>
      <form method="post" action="<?= e(url('/loans/' . $book['loan_id'] . '/extend')) ?>">
        <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($here) ?>">
        <button class="act" type="submit" aria-label="Give 1 more week"><?= icon('clock', 24) ?><span>1 more week</span></button>
      </form>
      <?php if (!empty($book['member_phone'])): ?>
      <a class="act" href="tel:<?= e($book['member_phone']) ?>" aria-label="Call <?= e($book['member_name']) ?>"><?= icon('phone', 24) ?><span>Call</span></a>
      <?php endif; ?>
      <?php if (!empty($book['member_phone']) && days_between(today(), (string) $book['due_on']) <= max(1, $settings->int('reminder_days_before'))): ?>
      <a class="act is-wa" href="<?= e(whatsapp_url((string) $book['member_phone'], $lib->whatsAppText($book, (string) $book['member_name']))) ?>" target="_blank" rel="noopener" aria-label="Remind <?= e($first) ?> on WhatsApp"><?= icon('message', 24) ?><span>WhatsApp</span></a>
      <?php endif; ?>
      <?php if ($st['key'] === 'late'): ?>
      <form method="post" action="<?= e(url('/loans/' . $book['loan_id'] . '/remind')) ?>">
        <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($here) ?>">
        <button class="act" type="submit" aria-label="Send a reminder SMS"><?= icon('bell', 24) ?><span>SMS</span></button>
      </form>
      <?php endif; ?>
    <?php endif; ?>
    <a class="act" href="<?= e(url('/books/' . $book['id'] . '/edit')) ?>" aria-label="Edit details<?= empty($book['cover']) ? ' or add a photo' : '' ?>"><?= icon('edit', 24) ?><span>Edit</span></a>
  </div>

  <dl class="group">
    <?php if (!empty($book['loan_id'])): ?>
    <div><dt>Borrowed by</dt><dd><a href="<?= e(url('/members/' . $book['member_id'])) ?>"><?= e($book['member_name']) ?></a></dd></div>
    <div><dt>Due back</dt><dd class="<?= $st['key'] === 'late' ? 'is-late' : '' ?>"><?= e(nice_date((string) $book['due_on'])) ?></dd></div>
    <?php endif; ?>
    <div><dt>Shelf</dt><dd><?= e($book['shelf'] ?: '—') ?></dd></div>
    <div><dt>Barcode</dt><dd><?= e($book['barcode'] ?: '—') ?></dd></div>
    <?php if (!empty($book['isbn'])): ?><div><dt>ISBN</dt><dd><?= e($book['isbn']) ?></dd></div><?php endif; ?>
    <?php if (!empty($book['note'])): ?><div><dt>Note</dt><dd><?= e($book['note']) ?></dd></div><?php endif; ?>
  </dl>

  <?php if (!empty($book['hold_id']) && empty($book['loan_id'])): ?>
  <p class="alert alert-info">Kept for <?= e($book['hold_member_name']) ?> until <?= e(nice_date((string) $book['hold_keep_till'])) ?>. They have it on hold and got a message that it's back.</p>
  <?php endif; ?>

  <?php if ($canFind): ?>
  <ul class="list list-nav">
    <li>
      <form method="post" action="<?= e(url('/books/' . $book['id'] . '/cover/find')) ?>">
        <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($here) ?>">
        <button class="row" type="submit"><span class="mi mi-blue"><?= icon('search', 19) ?></span><span class="mi-label">Find the cover online</span></button>
      </form>
    </li>
  </ul>
  <?php endif; ?>

  <div class="bar">
    <?php if (!empty($book['loan_id'])): ?>
      <form method="post" action="<?= e(url('/loans/' . $book['loan_id'] . '/return')) ?>">
        <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($here) ?>">
        <button class="btn btn-primary btn-block btn-lg" type="submit"><?= icon('book-in', 22) ?>Take back</button>
      </form>
    <?php elseif (!empty($book['hold_id'])): ?>
      <a class="btn btn-primary btn-block btn-lg" href="<?= e(url('/desk/issue/books', ['member' => $book['hold_member_id'], 'books' => $book['id']])) ?>"><?= icon('book-out', 22) ?>Lend it to <?= e(explode(' ', (string) $book['hold_member_name'])[0]) ?></a>
    <?php else: ?>
      <a class="btn btn-primary btn-block btn-lg" href="<?= e(url('/desk/issue', ['books' => $book['id']])) ?>"><?= icon('book-out', 22) ?>Lend this book</a>
    <?php endif; ?>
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
