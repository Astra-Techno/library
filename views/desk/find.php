<?php
/** Find a book: type or speak, then big result cards with shelf and AVAILABLE / ISSUED. @var string $q @var array $books @var string|null $nextPage @var string|null $error */
?>
<h1 class="d-h1"><?= e(tx('Find book')) ?></h1>

<form class="d-form" method="get" action="<?= e(url('/desk/find')) ?>" role="search" data-busy>
  <label class="d-field">
    <span class="sr"><?= e(tx('Book title or author')) ?></span>
    <input id="q" type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(tx('Book title or author')) ?>" autocomplete="off" enterkeyhint="search"<?= $q === '' ? ' autofocus' : '' ?> required<?= suggest_attrs('books', ['book' => url('/desk/find/{id}')], ['desk' => true]) ?>>
  </label>
  <div class="d-row">
    <button type="button" class="d-btn d-btn-teal" data-voice="#q" data-listening="<?= e(tx('Listening… say the book name')) ?>" data-fail="<?= e(tx('Voice search does not work on this phone. Please type.')) ?>" hidden><?= icon('mic', 24) ?><span><?= e(tx('Speak')) ?></span></button>
    <button type="submit" class="d-btn d-btn-navy"><?= icon('search', 24) ?><span><?= e(tx('Search')) ?></span></button>
  </div>
</form>

<?php if ($error): ?>
<p class="d-alert" role="alert"><?= icon('alert', 24) ?><span><?= e($error) ?></span></p>
<?php endif; ?>

<?php if ($books): ?>
<ul class="d-results">
  <?php foreach ($books as $b): $st = \Library\Desk::bookState($b); $shelf = trim((string) $b['shelf']); ?>
  <li>
    <a class="d-result-card" href="<?= e(url('/desk/find/' . $b['id'])) ?>">
      <?= partial('partials/cover', ['book' => $b, 'size' => 'lg']) ?>
      <span class="d-book-main">
        <span class="d-book-title"><?= e($b['title']) ?></span>
        <?php if (!empty($b['author'])): ?><span class="d-book-sub"><?= e(tx('By %s', (string) $b['author'])) ?></span><?php endif; ?>
        <span class="d-book-sub d-shelf"><?= icon('book', 22) ?><?= e($shelf !== '' ? tx('Shelf %s', $shelf) : tx('No shelf set')) ?></span>
        <span class="d-status is-<?= e($st['key']) ?>"><?= e($st['label']) ?></span>
      </span>
    </a>
  </li>
  <?php endforeach; ?>
</ul>
<?php if ($nextPage): ?><a class="d-btn d-btn-outline" href="<?= e($nextPage) ?>"><span><?= e(tx('Show more')) ?></span><?= icon('chevron-right', 24) ?></a><?php endif; ?>
<?php endif; ?>
