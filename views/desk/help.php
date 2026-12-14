<?php /** Help: the four jobs in plain words, text size, language, office tools and sign out. */ ?>
<h1 class="d-h1"><?= e(tx('How to use')) ?></h1>
<ol class="d-steps">
  <li><?= icon('book-out', 34) ?><span><?= e(tx('Issue a book: scan the member card, then scan each book, then press Confirm.')) ?></span></li>
  <li><?= icon('book-in', 34) ?><span><?= e(tx('Return a book: scan the book, check the name, then press Confirm.')) ?></span></li>
  <li><?= icon('scan', 34) ?><span><?= e(tx('No camera? Type the number in the big white box.')) ?></span></li>
  <li><?= icon('home', 34) ?><span><?= e(tx('Lost? Press Home at the bottom. Nothing is saved until you press Confirm.')) ?></span></li>
</ol>

<section class="d-card">
  <h2 class="d-h2"><?= e(tx('Text size')) ?></h2>
  <div class="d-row">
    <button type="button" class="d-btn d-btn-outline" data-text-size="normal" aria-pressed="false"><span>A</span><span><?= e(tx('Normal')) ?></span></button>
    <button type="button" class="d-btn d-btn-outline d-big-a" data-text-size="big" aria-pressed="false"><span>A+</span><span><?= e(tx('Bigger')) ?></span></button>
  </div>
</section>

<section class="d-card">
  <h2 class="d-h2"><?= e(tx('Language')) ?></h2>
  <form class="d-row" method="post" action="<?= e(url('/desk/lang')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="back" value="<?= e(url('/desk/help')) ?>">
    <?php foreach (\Library\Desk::LANGS as $code => $name): ?>
    <button type="submit" name="lang" value="<?= e($code) ?>" lang="<?= e($code) ?>" class="d-btn <?= $lang === $code ? 'd-btn-navy' : 'd-btn-outline' ?>" aria-pressed="<?= $lang === $code ? 'true' : 'false' ?>"><span><?= e($name) ?></span></button>
    <?php endforeach; ?>
  </form>
</section>

<a class="d-btn d-btn-outline" href="<?= e(url('/dashboard')) ?>"><?= icon('settings', 30) ?><span><?= e(tx('Office tools')) ?><small><?= e(tx('Book list, settings and late books')) ?></small></span></a>
<form method="post" action="<?= e(url('/logout')) ?>">
  <?= csrf_field() ?>
  <button type="submit" class="d-btn d-btn-outline"><?= icon('logout', 30) ?><span><?= e(tx('Sign out')) ?></span></button>
</form>
