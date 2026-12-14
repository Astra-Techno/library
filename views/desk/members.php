<?php /** Members: two big choices. */ ?>
<h1 class="d-h1"><?= e(tx('Members')) ?></h1>
<div class="d-stack">
  <a class="d-tile d-tile-navy d-tile-wide" href="<?= e(url('/desk/members/search')) ?>">
    <?= icon('search', 48) ?><span class="d-tile-label"><?= e(tx('Search member')) ?></span>
  </a>
  <a class="d-tile d-tile-teal d-tile-wide" href="<?= e(url('/desk/members/new')) ?>">
    <?= icon('user-plus', 48) ?><span class="d-tile-label"><?= e(tx('Add new member')) ?></span>
  </a>
</div>
