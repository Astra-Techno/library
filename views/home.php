<?php
/** @var array $stats @var array $late @var array $dueToday */
$lang = \Library\Desk::lang();
$other = $lang === 'ta' ? 'en' : 'ta';
$langAttr = $lang === 'ta' ? ' lang="ta"' : '';
// Today: what needs the desk now. Late and due today always show; the rest only when there is something.
$today = array_filter([
    [url('/late'), 'Late returns', 'alert', 'late', (int) $stats['late'], true],
    ['#due-today', 'Due back today', 'calendar', 'today', (int) $stats['due_today'], true],
    [url('/books', ['filter' => 'held']), 'Keep at the desk', 'bookmark', 'held', (int) $stats['kept'], false],
    [url('/members', ['filter' => 'renew']), 'Asked to renew', 'card', 'renew', (int) $stats['renew_requests'], false],
    [url('/members', ['filter' => 'online']), 'Joined online this week', 'user-plus', 'new', (int) $stats['joined_this_week'], false],
], static fn (array $t) => $t[5] || $t[4] > 0);
$langForm = '<form method="post" action="' . e(url('/desk/lang')) . '">' . csrf_field()
    . '<input type="hidden" name="back" value="' . e(url('/')) . '">'
    . '<button class="round-btn" type="submit" name="lang" value="' . $other . '" lang="' . $other . '" aria-label="' . e(\Library\Desk::LANGS[$other]) . '">' . ($other === 'ta' ? 'அ' : 'A') . '</button></form>';
$bell = '<a class="round-btn" href="' . e(url('/late')) . '" aria-label="Late returns' . ($stats['late'] ? ': ' . (int) $stats['late'] : '') . '">'
    . icon('bell', 22) . ($stats['late'] > 0 ? '<span class="dot" aria-hidden="true"></span>' : '') . '</a>';
?>
<div class="head home-head"<?= $langAttr ?>>
  <div class="head-row">
    <div class="head-text">
      <p class="eyebrow"><span class="only-phone eyebrow-brand"><?php if ($brand->hasLogo()): ?><?= partial('partials/logo', ['size' => 24]) ?><?php endif; ?><?= e($settings->get('library_name')) ?></span><span class="only-wide"><?= e(long_date(today())) ?></span></p>
      <h1><?= e(tx(greeting())) ?></h1>
    </div>
    <div class="head-actions"><?= $langForm ?><?= $bell ?></div>
  </div>
</div>

<form class="searchbar" action="<?= e(url('/search')) ?>" method="get" role="search">
  <label class="search">
    <?= icon('search', 20) ?>
    <span class="sr"><?= e(tx('Search books or members')) ?></span>
    <input type="search" name="q" placeholder="<?= e(tx('Search books or members')) ?>" autocomplete="off" enterkeyhint="search"<?= suggest_attrs('all', ['book' => url('/books/{id}'), 'member' => url('/members/{id}')], ['sheet' => true]) ?>>
    <button type="button" class="scan-btn" data-scan aria-label="Scan a barcode" hidden><?= icon('scan', 20) ?></button>
  </label>
  <button type="submit" class="btn btn-dark only-wide">Search</button>
</form>

<nav class="big2" aria-label="<?= e(tx('What would you like to do?')) ?>"<?= $langAttr ?>>
  <a class="big-btn is-primary" href="<?= e(url('/desk/issue')) ?>">
    <span class="big-ic"><?= icon('book-out', 26) ?></span>
    <span class="big-name"><?= e(tx('Lend a book')) ?><span class="big-other" lang="<?= $other ?>"><?= e(\Library\Desk::other('Lend a book')) ?></span></span>
  </a>
  <a class="big-btn" href="<?= e(url('/desk/return')) ?>">
    <span class="big-ic"><?= icon('book-in', 26) ?></span>
    <span class="big-name"><?= e(tx('Take back')) ?><span class="big-other" lang="<?= $other ?>"><?= e(\Library\Desk::other('Take back')) ?></span></span>
  </a>
</nav>

<section class="section" aria-labelledby="today"<?= $langAttr ?>>
  <div class="section-head"><h2 id="today"><?= e(tx('Today')) ?></h2></div>
  <ul class="list list-nav">
    <?php foreach ($today as [$href, $label, $ic, $tone, $n]): ?>
    <li>
      <a class="row<?= $n === 0 ? ' is-zero' : '' ?>" href="<?= e($href) ?>">
        <span class="mi mi-<?= e($tone) ?>"><?= icon($ic, 19) ?></span>
        <span class="mi-label"><?= e(tx($label)) ?></span>
        <span class="count<?= $tone === 'late' && $n > 0 ? ' is-late' : '' ?>"><?= $n ?></span>
        <span class="chev"><?= icon('chevron-right', 16) ?></span>
      </a>
    </li>
    <?php endforeach; ?>
  </ul>
</section>

<div class="stats only-wide">
  <a href="<?= e(url('/books', ['filter' => 'shelf'])) ?>"><strong><?= (int) $stats['shelf'] ?></strong><span>On shelf</span></a>
  <a href="<?= e(url('/books', ['filter' => 'lent'])) ?>"><strong><?= (int) $stats['lent'] ?></strong><span>Lent out</span></a>
  <a href="<?= e(url('/books', ['filter' => 'late'])) ?>"><strong class="<?= $stats['late'] ? 'is-late' : '' ?>"><?= (int) $stats['late'] ?></strong><span>Late</span></a>
  <a href="<?= e(url('/members')) ?>"><strong><?= (int) $stats['members'] ?></strong><span>Members</span></a>
</div>

<div class="day-grid">
<section class="section">
  <div class="section-head">
    <h2><?= e(tx('Late returns')) ?></h2>
    <?php if ($late): ?><a href="<?= e(url('/late')) ?>"><?= e(tx('See all')) ?></a><?php endif; ?>
  </div>
  <?php if (!$late): ?>
    <div class="empty"><?= icon('check', 28) ?><p><?= e(tx('No late books. Every book is on time.')) ?></p></div>
  <?php else: ?>
  <ul class="list">
    <?php foreach (array_slice($late, 0, 5) as $l): $days = days_between((string) $l['due_on'], today()); ?>
    <li>
      <a class="row" href="<?= e(url('/books/' . $l['book_id'])) ?>" data-sheet>
        <?= partial('partials/cover', ['book' => ['id' => $l['book_id'], 'title' => $l['title'], 'cover' => $l['cover']]]) ?>
        <span class="row-main">
          <span class="row-title"><?= e($l['title']) ?></span>
          <span class="row-sub"><?= e($l['member_name']) ?></span>
          <span class="st is-late"><?= e(plural($days, 'day')) ?> late</span>
        </span>
        <span class="chev"><?= icon('chevron-right', 16) ?></span>
      </a>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>

<section class="section" id="due-today" aria-labelledby="due-today-h">
  <div class="section-head">
    <h2 id="due-today-h"><?= e(tx('Due back today')) ?></h2>
    <?php if ($stats['due_today'] > 0): ?><span class="count-pill"><?= (int) $stats['due_today'] ?></span><?php endif; ?>
  </div>
  <?php if (!$dueToday): ?>
    <div class="empty"><?= icon('calendar', 28) ?><p>No books are due back today.</p></div>
  <?php else: ?>
  <ul class="strip" data-due-today>
    <?php foreach ($dueToday as $l): ?>
    <li class="strip-item">
      <a class="strip-card" href="<?= e(url('/books/' . $l['book_id'])) ?>" data-sheet>
        <?= partial('partials/cover', ['book' => ['id' => $l['book_id'], 'title' => $l['title'], 'cover' => $l['cover']], 'size' => 'lg']) ?>
        <span class="strip-text">
          <span class="row-title"><?= e($l['title']) ?></span>
          <span class="row-sub"><?= e($l['member_name']) ?></span>
        </span>
      </a>
      <a class="strip-wa" href="<?= e(whatsapp_url((string) $l['member_phone'], $lib->whatsAppText($l, (string) $l['member_name']))) ?>" target="_blank" rel="noopener" aria-label="Remind <?= e($l['member_name']) ?> on WhatsApp about &quot;<?= e($l['title']) ?>&quot;"><?= icon('message', 18) ?><span>Remind</span></a>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>
</div>

<?php if ($stats['books'] === 0): ?>
<section class="card welcome">
  <h2>Getting started</h2>
  <ol>
    <li><a href="<?= e(url('/books/new')) ?>">Add your books</a>. Only the title is needed.</li>
    <li><a href="<?= e(url('/members/new')) ?>">Add a member</a>. The app makes their library card.</li>
    <li><a href="<?= e(url('/desk/issue')) ?>">Lend a book</a>: scan the card, then the book.</li>
  </ol>
  <?php if (!$app->inApp()): ?><p class="muted only-browser">On a phone, use your browser's "Add to Home screen" to open this like an app.</p><?php endif; ?>
</section>
<?php endif; ?>
