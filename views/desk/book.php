<?php
/** One book, big: cover, title, author, shelf and AVAILABLE / ISSUED. @var array $book @var array $state */
$shelf = trim((string) $book['shelf']);
?>
<div class="d-bookpage">
  <?= partial('partials/cover', ['book' => $book, 'size' => 'lg']) ?>
  <h1 class="d-h1"><?= e($book['title']) ?></h1>
  <?php if (!empty($book['author'])): ?><p class="d-lead"><?= e(tx('By %s', (string) $book['author'])) ?></p><?php endif; ?>
</div>

<section class="d-card d-facts">
  <div><span class="d-label"><?= e(tx('Shelf')) ?></span><span class="d-fact"><?= e($shelf !== '' ? $shelf : tx('No shelf set')) ?></span></div>
  <div><span class="d-status d-status-xl is-<?= e($state['key']) ?>" data-state="<?= e($state['key']) ?>"><?= e($state['label']) ?></span><?php if ($state['line'] !== ''): ?><span class="d-book-sub"><?= e($state['line']) ?></span><?php endif; ?></div>
</section>

<?php if ($state['key'] === 'issued'): ?>
<a class="d-btn d-btn-navy d-btn-xl" href="<?= e(url('/desk/return/confirm', ['book' => $book['id']])) ?>"><?= icon('book-in', 34) ?><span><?= e(tx('Return this book')) ?></span></a>
<?php else: ?>
<a class="d-btn d-btn-teal d-btn-xl" href="<?= e(url('/desk/issue', ['books' => $book['id']])) ?>"><?= icon('book-out', 34) ?><span><?= e(tx('Issue this book')) ?></span></a>
<?php endif; ?>
