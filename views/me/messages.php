<?php
/** @var array $notices */
?>
<div class="head">
  <a class="back" href="<?= e(url('/me')) ?>"><?= icon('chevron-left', 22) ?><span>My books</span></a>
  <h1>Messages</h1>
</div>
<?php if (!$notices): ?>
<div class="empty"><?= icon('bell', 32) ?><p>No messages yet. When a book you hold comes back, or your card is renewed, you'll see it here.</p></div>
<?php else: ?>
<ul class="list">
  <?php foreach ($notices as $n): ?>
  <li class="row row-static<?= $n['read_at'] === null ? ' is-new' : '' ?>">
    <span class="row-main">
      <span class="row-title row-wrap"><?= e($n['body']) ?></span>
      <span class="row-sub"><?= e(nice_date(substr((string) $n['created_at'], 0, 10))) ?></span>
    </span>
    <?php if ($n['read_at'] === null): ?><span class="badge is-held">New</span><?php endif; ?>
  </li>
  <?php endforeach; ?>
</ul>
<?php endif; ?>
