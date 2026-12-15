<?php
/** @var array $m @var string $q @var string $filter @var array $books @var int $total @var int $page @var int $pages */
$base = ['q' => $q !== '' ? $q : null];
?>
<div class="head">
  <div class="head-row">
    <div class="head-text"><h1>Find a book</h1></div>
    <?= partial('me/_bell', ['unread' => $unread]) ?>
  </div>
</div>

<form class="searchbar" action="<?= e(url('/me/books')) ?>" method="get" role="search">
  <label class="search">
    <?= icon('search', 20) ?>
    <span class="sr">Search by title or author</span>
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Title or author" autocomplete="off" enterkeyhint="search"<?= suggest_attrs('books', ['book' => url('/me/books/{id}')], ['url' => url('/me/suggest'), 'filter' => $filter]) ?>>
  </label>
  <?php if ($filter !== 'all'): ?><input type="hidden" name="filter" value="<?= e($filter) ?>"><?php endif; ?>
  <button type="submit" class="btn btn-dark only-wide">Search</button>
</form>

<nav class="chips" aria-label="Show">
  <a class="chip<?= $filter === 'all' ? ' is-on' : '' ?>" href="<?= e(url('/me/books', $base)) ?>">All books</a>
  <a class="chip<?= $filter === 'free' ? ' is-on' : '' ?>" href="<?= e(url('/me/books', $base + ['filter' => 'free'])) ?>">On the shelf now</a>
</nav>

<?php if (!$books): ?>
<div class="empty"><?= icon('search', 32) ?><p><?= $q !== '' ? 'No books match "' . e($q) . '".' : 'No books here yet.' ?></p></div>
<?php else: ?>
<ul class="list">
  <?php foreach ($books as $b): $st = \Library\Library::bookStatusFor($b, (int) $m['id']); ?>
  <li>
    <a class="row" href="<?= e(url('/me/books/' . $b['id'])) ?>">
      <?= partial('partials/cover', ['book' => $b]) ?>
      <span class="row-main">
        <span class="row-title"><?= e($b['title']) ?></span>
        <span class="row-sub"><?= e((string) $b['author'] !== '' ? $b['author'] : 'Author not given') ?></span>
      </span>
      <span class="badge is-<?= e($st['key']) ?>"><?= e($st['key'] === 'shelf' ? 'On the shelf' : ($st['key'] === 'mine' ? 'With you' : ($st['key'] === 'held' ? 'Kept for you' : 'Lent out'))) ?></span>
      <span class="chev"><?= icon('chevron-right', 16) ?></span>
    </a>
  </li>
  <?php endforeach; ?>
</ul>
<?php if ($pages > 1): ?>
<div class="pager">
  <?php if ($page > 1): ?><a class="btn btn-ghost" href="<?= e(url('/me/books', $base + ['filter' => $filter === 'all' ? null : $filter, 'page' => $page - 1])) ?>"><?= icon('chevron-left', 18) ?>Back</a><?php else: ?><span></span><?php endif; ?>
  <span>Page <?= $page ?> of <?= $pages ?></span>
  <?php if ($page < $pages): ?><a class="btn btn-ghost" href="<?= e(url('/me/books', $base + ['filter' => $filter === 'all' ? null : $filter, 'page' => $page + 1])) ?>">Next<?= icon('chevron-right', 18) ?></a><?php else: ?><span></span><?php endif; ?>
</div>
<?php endif; ?>
<?php endif; ?>
