<?php
/**
 * A member's own home: due and late books first, what they have now, their holds and new messages.
 * @var array $m @var array $current @var array $holds @var array $notices @var int $pastCount @var int $unread
 * @var array{late: list<array>, soon: list<array>} $alerts @var array{key: string, phones: int} $push
 */
$st = $lib->memberStatus($m);
$cardDays = days_between(today(), (string) $m['valid_till']);
?>
<div class="head head-home">
  <div class="head-row">
    <div class="head-text">
      <p class="eyebrow eyebrow-brand"><?php if ($brand->hasLogo()): ?><?= partial('partials/logo', ['size' => 24]) ?><?php endif; ?><?= e($settings->get('library_name')) ?></p>
      <h1><?= e(greeting()) ?>, <?= e(explode(' ', trim((string) $m['name']))[0]) ?></h1>
    </div>
    <?= partial('me/_bell', ['unread' => $unread]) ?>
  </div>
</div>

<?php if ($alerts['late'] || $alerts['soon']): ?>
<div class="notice-stack" data-due-notices>
  <?php if ($alerts['late']): $n = count($alerts['late']); $first = $alerts['late'][0]; ?>
  <div class="notice notice-late" role="status">
    <span class="notice-ic"><?= icon('clock', 20) ?></span>
    <span class="row-main">
      <span class="row-title row-wrap"><?= $n === 1 ? '"' . e($first['title']) . '" is late' : e(plural($n, 'book')) . ' are late' ?></span>
      <span class="row-sub row-wrap"><?= $n === 1 ? 'It was due back on ' . e(nice_date((string) $first['due_on'])) . '. Please bring it back to the library.' : 'Please bring them back to the library.' ?></span>
    </span>
  </div>
  <?php endif; ?>
  <?php if ($alerts['soon']): $n = count($alerts['soon']); $first = $alerts['soon'][0]; ?>
  <div class="notice notice-warn" role="status">
    <span class="notice-ic"><?= icon('calendar', 20) ?></span>
    <span class="row-main">
      <span class="row-title row-wrap"><?= $n === 1 ? '"' . e($first['title']) . '" is due back ' . e(due_words((string) $first['due_on'])) : e(plural($n, 'book')) . ' are due back soon' ?></span>
      <span class="row-sub row-wrap"><?php if ($n === 1): ?>Bring it back by then<?= (int) $settings->int('online_extensions') > 0 ? ', or add a week below if you can' : '' ?>.<?php else: ?><?= e(implode(', ', array_map(static fn ($l) => '"' . mb_strimwidth((string) $l['title'], 0, 40, '...') . '" ' . due_words((string) $l['due_on']), $alerts['soon']))) ?>.<?php endif; ?></span>
    </span>
  </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<?= partial('me/_push', ['push' => $push, 'mode' => 'prompt']) ?>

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
  <ul class="loan-cards">
    <?php foreach ($current as $l): $due = \Library\Library::dueCountdown((string) $l['due_on'], (string) $l['lent_at']); ?>
    <li class="loan-card is-<?= e($due['tone']) ?>">
      <a class="loan-card-main" href="<?= e(url('/me/books/' . $l['book_id'])) ?>">
        <?= partial('partials/cover', ['book' => ['id' => $l['book_id'], 'title' => $l['title'], 'cover' => $l['cover']], 'size' => 'lg']) ?>
        <span class="loan-card-text">
          <span class="loan-card-title"><?= e($l['title']) ?></span>
          <?php if (!empty($l['author'])): ?><span class="row-sub"><?= e($l['author']) ?></span><?php endif; ?>
          <span class="due-pill is-<?= e($due['tone']) ?>"><?= icon($due['tone'] === 'late' ? 'clock' : 'calendar', 16) ?><?= e($due['label']) ?></span>
          <span class="loan-card-date"><?= $due['days'] < 0 ? 'Was due ' . e(nice_date((string) $l['due_on'])) . '. Please bring it back.' : 'Bring it back by ' . e(nice_date((string) $l['due_on'])) ?></span>
        </span>
      </a>
      <progress class="due-bar is-<?= e($due['tone']) ?>" max="100" value="<?= (int) $due['progress'] ?>" aria-label="Loan time used: <?= (int) $due['progress'] ?>%"><?= (int) $due['progress'] ?>%</progress>
      <?php if ($l['why_not'] === null): ?>
      <form class="loan-card-action" method="post" action="<?= e(url('/me/loans/' . $l['id'] . '/extend')) ?>">
        <?= csrf_field() ?>
        <button class="btn btn-secondary btn-sm" type="submit"><?= icon('clock', 18) ?>Add 1 week</button>
      </form>
      <?php elseif ($due['days'] >= 0 && $due['days'] <= 7): ?>
      <p class="hint loan-card-action"><?= e($l['why_not']) ?></p>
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
