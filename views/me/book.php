<?php
/** @var array $m @var array $book @var array|null $hold */
$st = \Library\Library::bookStatusFor($book, (int) $m['id']);
$canHold = !$hold && in_array($st['key'], ['lent', 'expiring'], true);
?>
<div class="head">
  <a class="back" href="<?= e(url('/me/books')) ?>" data-back><?= icon('chevron-left', 22) ?><span>Find a book</span></a>
</div>

<div class="book-hero">
  <?= partial('partials/cover', ['book' => $book, 'size' => 'lg']) ?>
  <div>
    <h1 class="book-title"><?= e($book['title']) ?></h1>
    <?php if ((string) $book['author'] !== ''): ?><p class="muted"><?= e($book['author']) ?></p><?php endif; ?>
    <span class="badge is-<?= e($st['key']) ?>"><?= e($st['label']) ?></span>
  </div>
</div>

<?php if ((string) $book['shelf'] !== ''): ?>
<dl class="facts card"><div><dt>Shelf</dt><dd><?= e($book['shelf']) ?></dd></div></dl>
<?php endif; ?>

<?php if ($st['key'] === 'shelf'): ?>
<p class="hint">It's on the shelf. Come to the library and borrow it at the desk.</p>
<?php elseif ($hold && $hold['status'] === 'ready'): ?>
<p class="alert alert-ok">It's ready for you at the desk until <?= e(nice_date((string) $hold['keep_till'])) ?>.</p>
<?php elseif ($hold): ?>
<p class="alert alert-ok">You have it on hold. <?= (int) $hold['place'] === 1 ? 'You are next in line.' : 'You are number ' . (int) $hold['place'] . ' in line.' ?> You'll get a message here when it's back.</p>
<?php endif; ?>

<div class="actions-stack">
  <?php if ($canHold): ?>
  <form method="post" action="<?= e(url('/me/books/' . $book['id'] . '/hold')) ?>">
    <?= csrf_field() ?>
    <button class="btn btn-primary btn-block" type="submit"><?= icon('bookmark', 20) ?>Hold this book for me</button>
    <p class="hint center">When it comes back, the library keeps it for you for <?= e(plural(max(1, $settings->int('hold_keep_days')), 'day')) ?>.</p>
  </form>
  <?php endif; ?>
  <?php if ($hold): ?>
  <form method="post" action="<?= e(url('/me/holds/' . $hold['id'] . '/cancel')) ?>" data-confirm="Cancel your hold on &quot;<?= e($book['title']) ?>&quot;?">
    <?= csrf_field() ?>
    <button class="btn btn-danger-ghost btn-block" type="submit"><?= icon('x', 20) ?>Cancel my hold</button>
  </form>
  <?php endif; ?>
</div>
