<?php
/** The desk home: four big buttons, like a cash machine. */
$tiles = [
    ['/desk/issue', 'Issue book', 'book-out', 'teal'],
    ['/desk/return', 'Return book', 'book-in', 'navy'],
    ['/desk/find', 'Find book', 'search', 'navy'],
    ['/desk/members', 'Members', 'users', 'teal'],
];
?>
<h1 class="d-hello"><?= e(tx('Welcome to the library')) ?></h1>
<p class="d-lead"><?= e(tx('What would you like to do?')) ?></p>

<div class="d-grid">
  <?php foreach ($tiles as [$href, $label, $ic, $tone]): ?>
  <a class="d-tile d-tile-<?= e($tone) ?>" href="<?= e(url($href)) ?>">
    <?= icon($ic, 52) ?>
    <span class="d-tile-label"><?= e(tx($label)) ?></span>
    <span class="d-tile-other" lang="<?= $lang === 'ta' ? 'en' : 'ta' ?>"><?= e(\Library\Desk::other($label)) ?></span>
  </a>
  <?php endforeach; ?>
</div>

<a class="d-btn d-btn-outline d-help" href="<?= e(url('/desk/help')) ?>"><?= icon('help', 30) ?><span><?= e(tx('Help')) ?></span></a>
<?php if ($me): ?><p class="d-small"><?= e(tx('Signed in as %s', (string) $me['name'])) ?></p><?php endif; ?>
