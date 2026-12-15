<?php
/** @var array $stats @var array $late */
?>
<div class="head head-home">
  <div class="head-row">
    <div class="head-text">
      <p class="eyebrow"><span class="only-phone eyebrow-brand"><?php if ($brand->hasLogo()): ?><?= partial('partials/logo', ['size' => 24]) ?><?php endif; ?><?= e($settings->get('library_name')) ?></span><span class="only-wide"><?= e(long_date(today())) ?></span></p>
      <h1><span class="only-phone"><?= e(greeting()) ?></span><span class="only-wide">What would you like to do?</span></h1>
    </div>
    <a class="icon-btn" href="<?= e(url('/late')) ?>" aria-label="Late returns<?= $stats['late'] ? ': ' . (int) $stats['late'] : '' ?>">
      <?= icon('bell', 22) ?><?php if ($stats['late'] > 0): ?><span class="dot" aria-hidden="true"></span><?php endif; ?>
    </a>
  </div>
</div>


<?php
$lang = \Library\Desk::lang();
$actions = [
    ['/desk/issue', 'Issue book', 'book-out', 'Scan the card, then the books.'],
    ['/desk/return', 'Return book', 'book-in', 'Scan the book and confirm.'],
    ['/books', 'Find book', 'search', 'Every book, its shelf and who has it.'],
    ['/members', 'Members', 'users', 'Cards, borrowed books and new members.'],
];
?>
<nav class="actions" aria-label="<?= e(tx('What would you like to do?')) ?>" lang="<?= e($lang) ?>">
  <?php foreach ($actions as $i => [$href, $label, $ic, $note]): ?>
  <a class="action<?= $i === 0 ? ' is-primary' : '' ?>" href="<?= e(url($href)) ?>">
    <span class="action-ic"><?= icon($ic, 26) ?></span>
    <span class="action-name"><?= e(tx($label)) ?></span>
    <span class="action-other" lang="<?= $lang === 'ta' ? 'en' : 'ta' ?>"><?= e(\Library\Desk::other($label)) ?></span>
    <span class="action-note"><?= e(tx($note)) ?></span>
  </a>
  <?php endforeach; ?>
</nav>

<form class="searchbar" action="<?= e(url('/search')) ?>" method="get" role="search">
  <label class="search">
    <?= icon('search', 20) ?>
    <span class="sr">Search books or members</span>
    <input type="search" name="q" placeholder="Search books or members" autocomplete="off" enterkeyhint="search"<?= suggest_attrs('all', ['book' => url('/books/{id}'), 'member' => url('/members/{id}')], ['sheet' => true]) ?>>
    <button type="button" class="scan-btn" data-scan aria-label="Scan a barcode" hidden><?= icon('scan', 20) ?></button>
  </label>
  <button type="submit" class="btn btn-dark only-wide">Search</button>
</form>

<div class="home-tools">
  <form class="lang-switch" method="post" action="<?= e(url('/desk/lang')) ?>" aria-label="<?= e(tx('Language')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="back" value="<?= e(url('/')) ?>">
    <?php foreach (\Library\Desk::LANGS as $code => $name): ?>
    <button type="submit" name="lang" value="<?= e($code) ?>" lang="<?= e($code) ?>" class="<?= $lang === $code ? 'is-on' : '' ?>" aria-pressed="<?= $lang === $code ? 'true' : 'false' ?>"><?= e($name) ?></button>
    <?php endforeach; ?>
  </form>
  <a class="chip-link" href="<?= e(url('/books/new')) ?>"><?= icon('plus', 18) ?><span><?= e(tx('Add book')) ?></span></a>
  <a class="chip-link" href="<?= e(url('/desk/help')) ?>"><?= icon('help', 18) ?><span><?= e(tx('Help')) ?></span></a>
</div>

<div class="stats">
  <a href="<?= e(url('/books', ['filter' => 'shelf'])) ?>"><strong><?= (int) $stats['shelf'] ?></strong><span>On shelf</span></a>
  <a href="<?= e(url('/books', ['filter' => 'lent'])) ?>"><strong><?= (int) $stats['lent'] ?></strong><span>Lent out</span></a>
  <a href="<?= e(url('/books', ['filter' => 'late'])) ?>"><strong class="<?= $stats['late'] ? 'is-late' : '' ?>"><?= (int) $stats['late'] ?></strong><span>Late</span></a>
  <a href="<?= e(url('/members')) ?>" class="only-wide"><strong><?= (int) $stats['members'] ?></strong><span>Members</span></a>
</div>

<?php if ($stats['kept'] > 0): ?>
<a class="notice" href="<?= e(url('/books', ['filter' => 'held'])) ?>">
  <span class="notice-ic"><?= icon('bookmark', 22) ?></span>
  <span class="row-main">
    <span class="row-title"><?= e(plural($stats['kept'], 'book')) ?> to keep at the desk</span>
    <span class="row-sub">Members put these on hold. Lend each one to the member it's kept for.</span>
  </span>
  <span class="chev"><?= icon('chevron-right', 16) ?></span>
</a>
<?php endif; ?>

<?php if ($stats['renew_requests'] > 0): ?>
<a class="notice" href="<?= e(url('/members', ['filter' => 'renew'])) ?>">
  <span class="notice-ic"><?= icon('calendar', 22) ?></span>
  <span class="row-main">
    <span class="row-title"><?= e(plural($stats['renew_requests'], 'member')) ?> asked to renew their card</span>
    <span class="row-sub">Open each one and press Renew card. They get a message in the app.</span>
  </span>
  <span class="chev"><?= icon('chevron-right', 16) ?></span>
</a>
<?php endif; ?>

<?php if ($stats['joined_this_week'] > 0): ?>
<a class="notice" href="<?= e(url('/members', ['filter' => 'online'])) ?>">
  <span class="notice-ic"><?= icon('user-plus', 22) ?></span>
  <span class="row-main">
    <span class="row-title"><?= e(plural($stats['joined_this_week'], 'person', 'people')) ?> joined online this week</span>
    <span class="row-sub">Have a look. You can deactivate any account that shouldn't be there.</span>
  </span>
  <span class="chev"><?= icon('chevron-right', 16) ?></span>
</a>
<?php endif; ?>

<div class="day-grid">
<section class="section">
  <div class="section-head">
    <h2>Late returns</h2>
    <?php if ($late): ?><a href="<?= e(url('/late')) ?>">See all</a><?php endif; ?>
  </div>
  <?php if (!$late): ?>
    <div class="empty"><?= icon('check', 28) ?><p>No late books. Every book is on time.</p></div>
  <?php else: ?>
  <ul class="list">
    <?php foreach ($late as $l): $days = days_between((string) $l['due_on'], today()); ?>
    <li>
      <a class="row" href="<?= e(url('/books/' . $l['book_id'])) ?>" data-sheet>
        <?= partial('partials/cover', ['book' => ['id' => $l['book_id'], 'title' => $l['title'], 'cover' => $l['cover']]]) ?>
        <span class="row-main">
          <span class="row-title"><?= e($l['title']) ?></span>
          <span class="row-sub"><?= e($l['member_name']) ?></span>
        </span>
        <span class="late-days"><?= e(plural($days, 'day')) ?></span>
        <span class="chev"><?= icon('chevron-right', 16) ?></span>
      </a>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>

<section class="section" aria-labelledby="due-today">
  <div class="section-head">
    <h2 id="due-today">Due today</h2>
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
    <li><a href="<?= e(url('/lend')) ?>">Lend a book</a> in three taps.</li>
  </ol>
  <?php if (!$app->inApp()): ?><p class="muted only-browser">On a phone, use your browser's "Add to Home screen" to open this like an app.</p><?php endif; ?>
</section>
<?php endif; ?>
