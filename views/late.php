<?php
/** @var array $late */
?>
<?= partial('partials/head', ['h1' => 'Late returns', 'eyebrow' => plural(count($late), 'book') . ' past the due date', 'backLink' => [url('/'), 'Home']]) ?>

<?php if (!$late): ?>
<div class="empty"><?= icon('check', 28) ?><p>No late books. Every book is on time.</p></div>
<?php else: ?>
<ul class="list">
  <?php foreach ($late as $l): $days = days_between((string) $l['due_on'], today()); ?>
  <li class="swipe can-swipe">
    <a class="row" href="<?= e(url('/books/' . $l['book_id'])) ?>" data-sheet>
      <span class="avatar tone-<?= e(avatar_tone((string) $l['member_name'])) ?>" aria-hidden="true"><?= e(initials((string) $l['member_name'])) ?></span>
      <span class="row-main">
        <span class="row-title"><?= e($l['title']) ?></span>
        <span class="row-sub"><?= e($l['member_name']) ?> · was due <?= e(nice_date((string) $l['due_on'], false)) ?></span>
      </span>
      <span class="late-days" data-status><?= e(plural($days, 'day')) ?></span>
      <span class="chev"><?= icon('chevron-right', 16) ?></span>
    </a>
    <form class="swipe-action" method="post" action="<?= e(url('/loans/' . $l['id'] . '/return')) ?>" data-return>
      <?= csrf_field() ?>
      <button type="submit" aria-label="Mark &quot;<?= e($l['title']) ?>&quot; as returned"><?= icon('check', 22) ?><span>Returned</span></button>
    </form>
  </li>
  <?php endforeach; ?>
</ul>
<?php endif; ?>
