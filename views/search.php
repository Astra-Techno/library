<?php
/** @var string $q @var array $hits */
?>
<?= partial('partials/head', ['h1' => 'Search', 'backLink' => [url('/'), 'Home']]) ?>
<form class="searchbar" method="get" action="<?= e(url('/search')) ?>" role="search">
  <label class="search">
    <?= icon('search', 20) ?><span class="sr">Search books or members</span>
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search books or members" autocomplete="off" enterkeyhint="search" autofocus<?= suggest_attrs('all', ['book' => url('/books/{id}'), 'member' => url('/members/{id}')], ['sheet' => true]) ?>>
    <button type="button" class="scan-btn" data-scan aria-label="Scan a barcode" hidden><?= icon('scan', 20) ?></button>
  </label>
</form>

<?php if ($q !== '' && !$hits['books'] && !$hits['members']): ?>
<div class="empty"><?= icon('search', 28) ?><p>Nothing matches "<?= e($q) ?>".</p></div>
<?php endif; ?>

<?php if ($hits['members']): ?>
<section class="section">
  <div class="section-head"><h2>Members</h2><a href="<?= e(url('/members', ['q' => $q])) ?>">See all</a></div>
  <ul class="list"><?php foreach ($hits['members'] as $m): ?><?= partial('partials/member_row', ['m' => $m]) ?><?php endforeach; ?></ul>
</section>
<?php endif; ?>

<?php if ($hits['books']): ?>
<section class="section">
  <div class="section-head"><h2>Books</h2><a href="<?= e(url('/books', ['q' => $q])) ?>">See all</a></div>
  <ul class="list"><?php foreach ($hits['books'] as $b): ?><?= partial('partials/book_row', ['b' => $b]) ?><?php endforeach; ?></ul>
</section>
<?php endif; ?>
