<?php
/** @var string $q @var array $hits */
?>
<h1 class="sr"><?= e(tx('Search')) ?></h1>
<div class="search-top">
<form class="searchbar" method="get" action="<?= e(url('/search')) ?>" role="search" data-recent-form>
  <label class="search">
    <?= icon('search', 20) ?><span class="sr"><?= e(tx('Search books or members')) ?></span>
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(tx('Search books or members')) ?>" autocomplete="off" enterkeyhint="search" autofocus<?= suggest_attrs('all', ['book' => url('/books/{id}'), 'member' => url('/members/{id}')], ['sheet' => true]) ?>>
    <button type="button" class="scan-btn" data-scan aria-label="Scan a barcode" hidden><?= icon('scan', 20) ?></button>
  </label>
</form>
<a class="cancel" href="<?= e(url('/')) ?>" data-back><?= e(tx('Cancel')) ?></a>
</div>

<?php if ($q === ''): ?>
<section class="section recent" data-recent hidden>
  <div class="section-head"><h2><?= e(tx('Recent searches')) ?></h2><button type="button" class="recent-clear" data-recent-clear><?= e(tx('Clear')) ?></button></div>
  <ul class="list list-nav" data-recent-list></ul>
</section>
<?php endif; ?>

<?php if ($q !== '' && !$hits['books'] && !$hits['members']): ?>
<div class="empty"><?= icon('search', 28) ?><p>Nothing matches "<?= e($q) ?>".</p></div>
<?php endif; ?>

<?php if ($hits['members']): ?>
<section class="section">
  <div class="section-head"><h2><?= e(tx('Members')) ?></h2><a href="<?= e(url('/members', ['q' => $q])) ?>"><?= e(tx('See all')) ?></a></div>
  <ul class="list"><?php foreach ($hits['members'] as $m): ?><?= partial('partials/member_row', ['m' => $m]) ?><?php endforeach; ?></ul>
</section>
<?php endif; ?>

<?php if ($hits['books']): ?>
<section class="section">
  <div class="section-head"><h2><?= e(tx('Books')) ?></h2><a href="<?= e(url('/books', ['q' => $q])) ?>"><?= e(tx('See all')) ?></a></div>
  <ul class="list"><?php foreach ($hits['books'] as $b): ?><?= partial('partials/book_row', ['b' => $b]) ?><?php endforeach; ?></ul>
</section>
<?php endif; ?>
