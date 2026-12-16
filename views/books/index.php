<?php
/** @var array $books @var array $filters @var string $filter @var string $q @var int $total @var int $page @var int $pages */
$isReturn = $filter === 'out';
echo partial('partials/head', [
    'h1' => $isReturn ? 'Take a book back' : tx('Books'),
    'backLink' => $isReturn ? [url('/'), 'Home'] : null,
    'actions' => '<a class="btn btn-primary only-wide" href="' . e(url('/books/new')) . '">' . icon('plus', 18) . 'Add a new book</a>'
        . '<a class="round-btn only-phone" href="' . e(url('/books/new')) . '" aria-label="' . e(tx('Add a book')) . '">' . icon('plus', 22) . '</a>',
]);
?>
<form class="searchbar" method="get" action="<?= e(url('/books')) ?>" role="search" data-live>
  <?php if ($filter !== 'all'): ?><input type="hidden" name="filter" value="<?= e($filter) ?>"><?php endif; ?>
  <label class="search">
    <?= icon('search', 20) ?>
    <span class="sr">Find a book</span>
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(tx('Title, author or barcode')) ?>" autocomplete="off" enterkeyhint="search"<?= $isReturn ? ' autofocus' : '' ?><?= suggest_attrs('books', ['book' => url('/books/{id}')], ['filter' => $filter, 'sheet' => true]) ?>>
    <button type="button" class="scan-btn" data-scan aria-label="Scan a barcode" hidden><?= icon('scan', 20) ?></button>
  </label>
</form>

<?php if (!$isReturn): ?>
<nav class="chips" aria-label="<?= e(tx('Show')) ?>">
  <?php foreach ($filters as $key => $label): ?>
  <a class="chip<?= $filter === $key ? ' is-on' : '' ?>" href="<?= e(url('/books', ['filter' => $key === 'all' ? null : $key, 'q' => $q])) ?>"<?= $filter === $key ? ' aria-current="true"' : '' ?>><?= e(tx($label)) ?></a>
  <?php endforeach; ?>
</nav>
<?php endif; ?>

<?php if ($books): ?>
<ul class="list" data-list data-swipe-hint aria-describedby="swipe-tip">
  <?php foreach ($books as $b): ?>
    <?= partial('partials/book_row', ['b' => $b]) ?>
  <?php endforeach; ?>
</ul>
<p class="sr" id="swipe-tip"><?= $isReturn ? 'Swipe a book left and tap Take back, or open it.' : 'Swipe a lent book left to take it back.' ?></p>
<?= partial('partials/pager', ['page' => $page, 'pages' => $pages, 'path' => '/books', 'params' => ['filter' => $filter === 'all' ? null : $filter, 'q' => $q]]) ?>
<?php elseif ($q !== ''): ?>
<div class="empty">
  <?= icon('search', 28) ?>
  <p>No book matches "<?= e($q) ?>".</p>
  <?php if (!$isReturn): ?><a class="btn btn-primary" href="<?= e(url('/books/new', preg_match('/^\d{6,}$/', $q) ? ['barcode' => $q] : [])) ?>">Add it as a new book</a><?php endif; ?>
</div>
<?php else: ?>
<div class="empty">
  <?= icon('book', 28) ?>
  <p><?= $filter === 'all' ? 'No books yet.' : ($isReturn ? 'No books are lent out right now.' : 'Nothing here right now.') ?></p>
  <?php if ($filter === 'all'): ?><a class="btn btn-primary" href="<?= e(url('/books/new')) ?>">Add your first book</a><?php endif; ?>
</div>
<?php endif; ?>
