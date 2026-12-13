<?php
/**
 * A member's own home: what they have now, their holds and new messages.
 * @var array $m @var array $current @var array $holds @var array $notices @var int $pastCount @var int $unread
 */
$st = $lib->memberStatus($m);
$cardDays = days_between(today(), (string) $m['valid_till']);
?>
<div class="head head-home">
  <div class="head-row">
    <div class="head-text">
      <p class="eyebrow"><?= e($settings->get('library_name')) ?></p>
      <h1><?= e(greeting()) ?>, <?= e(explode(' ', trim((string) $m['name']))[0]) ?></h1>
    </div>
    <?= partial('me/_bell', ['unread' => $unread]) ?>
  </div>
</div>

<?php foreach ($notices as $n): ?>
<a class="notice notice-tight" href="<?= e(url('/me/messages')) ?>">
  <span class="notice-ic"><?= icon('bell', 20) ?></span>
  <span class="row-main"><span class="row-title row-wrap"><?= e($n['body']) ?></span></span>
</a>
<?php endforeach; ?>

<?php if ($st['key'] === 'expired' || $st['key'] === 'expiring'): ?>
<a class="notice notice-tight notice-warn" href="<?= e(url('/me/card')) ?>">
  <span class="notice-ic"><?= icon('card', 20) ?></span>
  <span class="row-main">
    <span class="row-title"><?= $cardDays < 0 ? 'Your card ran out on ' . e(nice_date((string) $m['valid_till'])) : 'Your card runs out on ' . e(nice_date((string) $m['valid_till'])) ?></span>
    <span class="row-sub"><?= $m['renew_requested_at'] ? 'You asked the library to renew it.' : 'Ask the library to renew it.' ?></span>
  </span>
  <span class="chev"><?= icon('chevron-right', 16) ?></span>
</a>
<?php endif; ?>

<section class="section">
  <div class="section-head"><h2>Books with you</h2></div>
  <?php if (!$current): ?>
  <div class="empty">
    <?= icon('book', 32) ?>
    <p>You have no library books right now.</p>
    <a class="btn btn-secondary" href="<?= e(url('/me/books')) ?>"><?= icon('search', 20) ?>Find a book</a>
  </div>
  <?php else: ?>
  <ul class="list">
    <?php foreach ($current as $l): $late = days_between((string) $l['due_on'], today()); $left = -$late; ?>
    <li class="loan">
      <a class="row" href="<?= e(url('/me/books/' . $l['book_id'])) ?>">
        <?= partial('partials/cover', ['book' => ['id' => $l['book_id'], 'title' => $l['title'], 'cover' => $l['cover']]]) ?>
        <span class="row-main">
          <span class="row-title"><?= e($l['title']) ?></span>
          <span class="row-sub<?= $late > 0 ? ' is-late' : '' ?>"><?php if ($late > 0): ?><?= e(plural($late, 'day')) ?> late · was due <?= e(nice_date((string) $l['due_on'], false)) ?><?php elseif ($left === 0): ?>Due back today<?php else: ?>Due back <?= e(nice_date((string) $l['due_on'])) ?> · <?= e(plural($left, 'day')) ?> left<?php endif; ?></span>
        </span>
        <span class="chev"><?= icon('chevron-right', 16) ?></span>
      </a>
      <?php if ($l['why_not'] === null): ?>
      <form class="loan-action" method="post" action="<?= e(url('/me/loans/' . $l['id'] . '/extend')) ?>">
        <?= csrf_field() ?>
        <button class="btn btn-secondary btn-sm" type="submit"><?= icon('clock', 18) ?>Add 1 week</button>
      </form>
      <?php elseif ($late <= 0 && $left <= 7): ?>
      <p class="hint loan-action"><?= e($l['why_not']) ?></p>
      <?php endif; ?>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>

<?php if ($holds): ?>
<section class="section">
  <div class="section-head"><h2>On hold</h2></div>
  <ul class="list">
    <?php foreach ($holds as $h): ?>
    <li class="loan">
      <a class="row" href="<?= e(url('/me/books/' . $h['book_id'])) ?>">
        <?= partial('partials/cover', ['book' => ['id' => $h['book_id'], 'title' => $h['title'], 'cover' => $h['cover']]]) ?>
        <span class="row-main">
          <span class="row-title"><?= e($h['title']) ?></span>
          <span class="row-sub"><?= $h['status'] === 'ready' ? 'Ready at the desk · kept till ' . e(nice_date((string) $h['keep_till'], false)) : ((int) $h['place'] === 1 ? 'You are next in line' : 'Number ' . (int) $h['place'] . ' in line') ?></span>
        </span>
        <?php if ($h['status'] === 'ready'): ?><span class="badge is-held">Ready</span><?php endif; ?>
        <span class="chev"><?= icon('chevron-right', 16) ?></span>
      </a>
    </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<?php if ($pastCount > 0): ?>
<a class="row row-card" href="<?= e(url('/me/history')) ?>">
  <span class="row-main"><span class="row-title">Books I have read</span><span class="row-sub"><?= e(plural($pastCount, 'book')) ?> so far</span></span>
  <span class="chev"><?= icon('chevron-right', 16) ?></span>
</a>
<?php endif; ?>
