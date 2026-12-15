<?php
/**
 * @var array|null $member @var string|null $memberProblem @var array|null $book
 * @var string $mq @var string $bq @var array $memberHits @var array $bookHits
 * @var int $loanDays @var string $due @var string $dueDate @var string|null $error @var string $back
 */
$keep = static fn (array $extra = []) => url('/lend', $extra + ['member' => $member['id'] ?? null, 'book' => $book['id'] ?? null, 'back' => $back ?: null]);
$options = [7 => '1 week'];
if ($loanDays !== 7) {
    $options[$loanDays] = $loanDays % 7 === 0 ? plural(intdiv($loanDays, 7), 'week') : plural($loanDays, 'day');
}
$selected = $due !== '' ? $due : (string) $loanDays;
$bookStatus = $book ? \Library\Library::bookStatus($book) : null;
$heldForOther = static fn (array $b): bool => !empty($b['hold_id']) && (int) $b['hold_member_id'] !== (int) ($member['id'] ?? 0);
$ready = $member && !$memberProblem && $book && empty($book['loan_id']) && !$heldForOther($book);
?>
<?= partial('partials/head', ['h1' => 'Lend a book', 'eyebrow' => 'Three steps', 'backLink' => [$back ?: url('/'), 'Cancel']]) ?>

<?php if (!empty($error)): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif; ?>

<div class="steps">
  <!-- 1. Member -->
  <section class="step<?= $member ? ' is-done' : ' is-current' ?>" aria-labelledby="s1">
    <h2 class="step-title" id="s1"><span class="step-no">1</span>Who is borrowing?</h2>
    <?php if ($member): ?>
      <div class="picked">
        <?= partial('partials/avatar', ['m' => $member]) ?>
        <span class="row-main">
          <span class="row-title"><?= e($member['name']) ?></span>
          <span class="row-sub">Card <?= e($member['card_no']) ?> · <?= $memberProblem ? e($lib->memberSummary($member)) : 'can borrow ' . $lib->canStillTake($member) . ' more' ?></span>
        </span>
        <a class="link" href="<?= e(url('/lend', ['book' => $book['id'] ?? null, 'back' => $back ?: null])) ?>">Change</a>
      </div>
      <?php if ($memberProblem): ?><p class="alert"><?= e($memberProblem) ?> <a href="<?= e(url('/members/' . $member['id'])) ?>">Open profile</a></p><?php endif; ?>
    <?php else: ?>
      <form class="searchbar" method="get" action="<?= e(url('/lend')) ?>" role="search">
        <?php if ($book): ?><input type="hidden" name="book" value="<?= (int) $book['id'] ?>"><?php endif; ?>
        <?php if ($back): ?><input type="hidden" name="back" value="<?= e($back) ?>"><?php endif; ?>
        <label class="search">
          <?= icon('search', 20) ?><span class="sr">Member name, phone or card number</span>
          <input type="search" name="mq" value="<?= e($mq) ?>" placeholder="Member name, phone or card number" autocomplete="off" enterkeyhint="search"<?= $mq === '' ? ' autofocus' : '' ?><?= suggest_attrs('members', ['member' => $keep(['member' => '{id}', 'mq' => null])]) ?>>
          <button type="button" class="scan-btn" data-scan aria-label="Scan the member's card" hidden><?= icon('scan', 20) ?></button>
        </label>
        <button class="btn btn-dark" type="submit">Find</button>
      </form>
      <?php if ($mq !== ''): ?>
        <?php if ($memberHits): ?>
        <ul class="list">
          <?php foreach ($memberHits as $m): ?>
            <?= partial('partials/member_row', ['m' => $m, 'href' => $keep(['member' => $m['id'], 'mq' => null])]) ?>
          <?php endforeach; ?>
        </ul>
        <?php else: ?>
        <p class="muted">No member matches "<?= e($mq) ?>". <a href="<?= e(url('/members/new', ['name' => preg_match('/\d/', $mq) ? null : $mq])) ?>">Add a new member</a></p>
        <?php endif; ?>
      <?php endif; ?>
    <?php endif; ?>
  </section>

  <!-- 2. Book -->
  <section class="step<?= $book ? ' is-done' : ($member ? ' is-current' : '') ?>" aria-labelledby="s2">
    <h2 class="step-title" id="s2"><span class="step-no">2</span>Which book?</h2>
    <?php if ($book): ?>
      <div class="picked">
        <?= partial('partials/cover', ['book' => $book]) ?>
        <span class="row-main">
          <span class="row-title"><?= e($book['title']) ?></span>
          <span class="row-sub"><?= e(trim(($book['author'] ?: 'Unknown author') . ' · ' . $bookStatus['label'])) ?></span>
        </span>
        <a class="link" href="<?= e(url('/lend', ['member' => $member['id'] ?? null, 'back' => $back ?: null])) ?>">Change</a>
      </div>
      <?php if (!empty($book['loan_id'])): ?><p class="alert">This book is with <?= e($book['member_name']) ?> until <?= e(nice_date((string) $book['due_on'])) ?>. Pick another copy, or mark it returned first.</p>
      <?php elseif ($heldForOther($book)): ?><p class="alert">This book is kept for <?= e($book['hold_member_name']) ?>, who has it on hold until <?= e(nice_date((string) $book['hold_keep_till'])) ?>. <a href="<?= e(url('/lend', ['member' => $book['hold_member_id'], 'book' => $book['id'], 'back' => $back ?: null])) ?>">Lend it to them</a>, or cancel the hold on the book's page.</p><?php endif; ?>
    <?php else: ?>
      <form class="searchbar" method="get" action="<?= e(url('/lend')) ?>" role="search">
        <?php if ($member): ?><input type="hidden" name="member" value="<?= (int) $member['id'] ?>"><?php endif; ?>
        <?php if ($back): ?><input type="hidden" name="back" value="<?= e($back) ?>"><?php endif; ?>
        <label class="search">
          <?= icon('search', 20) ?><span class="sr">Book title, author, or barcode</span>
          <input type="search" name="bq" value="<?= e($bq) ?>" placeholder="Title, author, or scan the barcode" autocomplete="off" enterkeyhint="search"<?= $member && $bq === '' ? ' autofocus' : '' ?><?= suggest_attrs('books', ['book' => $keep(['book' => '{id}', 'bq' => null])], ['free' => true, 'for' => $member['id'] ?? null]) ?>>
          <button type="button" class="scan-btn" data-scan aria-label="Scan the barcode" hidden><?= icon('scan', 20) ?></button>
        </label>
        <button class="btn btn-dark" type="submit">Find</button>
      </form>
      <?php if ($bq !== ''): ?>
        <?php if ($bookHits): ?>
        <ul class="list">
          <?php foreach ($bookHits as $b): $s = \Library\Library::bookStatus($b); $free = empty($b['loan_id']) && !$heldForOther($b); ?>
          <li>
            <?php if ($free): ?><a class="row" href="<?= e($keep(['book' => $b['id'], 'bq' => null])) ?>"><?php else: ?><div class="row is-disabled"><?php endif; ?>
              <span class="row-main">
                <span class="row-title"><?= e($b['title']) ?></span>
                <span class="row-sub"><?= e($b['author'] ?: 'Unknown author') ?><?= $free ? '' : (!empty($b['loan_id']) ? ' · with ' . e($b['member_name']) : ' · on hold') ?></span>
              </span>
              <span class="badge is-<?= e($s['key']) ?>"><?= e($s['label']) ?></span>
            <?php if ($free): ?></a><?php else: ?></div><?php endif; ?>
          </li>
          <?php endforeach; ?>
        </ul>
        <?php else: ?>
        <p class="muted">No book matches "<?= e($bq) ?>". <a href="<?= e(url('/books/new', preg_match('/^\d{6,}$/', $bq) ? ['barcode' => $bq] : [])) ?>">Add it as a new book</a></p>
        <?php endif; ?>
      <?php endif; ?>
    <?php endif; ?>
  </section>

  <!-- 3. Return date -->
  <section class="step<?= $ready ? ' is-current' : '' ?>" aria-labelledby="s3">
    <h2 class="step-title" id="s3"><span class="step-no">3</span>When should it come back?</h2>
    <form method="post" action="<?= e(url('/lend')) ?>" class="lend-form" data-lend>
      <?= csrf_field() ?>
      <input type="hidden" name="member_id" value="<?= (int) ($member['id'] ?? 0) ?>">
      <input type="hidden" name="book_id" value="<?= (int) ($book['id'] ?? 0) ?>">
      <input type="hidden" name="back" value="<?= e($back ?: url('/')) ?>">
      <fieldset class="seg" <?= $ready ? '' : 'disabled' ?>>
        <legend class="sr">Return by</legend>
        <?php foreach ($options as $days => $label): ?>
        <label><input type="radio" name="due" value="<?= (int) $days ?>" data-date="<?= e(date('Y-m-d', strtotime('+' . $days . ' days'))) ?>" <?= $selected === (string) $days ? 'checked' : '' ?>><span><?= e($label) ?></span></label>
        <?php endforeach; ?>
        <label><input type="radio" name="due" value="custom" <?= $selected === 'custom' ? 'checked' : '' ?>><span>Pick a date</span></label>
      </fieldset>
      <div class="field custom-date">
        <label for="due_date">Return date</label>
        <input id="due_date" type="date" name="due_date" min="<?= e(today()) ?>" value="<?= e($dueDate ?: date('Y-m-d', strtotime('+' . $loanDays . ' days'))) ?>" <?= $ready ? '' : 'disabled' ?>>
      </div>
      <p class="due-line" data-due-line>Due back <strong><?= e(long_date(date('Y-m-d', strtotime('+' . ($selected !== 'custom' ? (int) $selected : $loanDays) . ' days')))) ?></strong></p>
      <button class="btn btn-primary btn-block btn-lg" type="submit" <?= $ready ? '' : 'disabled' ?>>Lend this book</button>
      <?php if ($settings->get('sms_on_lend') === '1'): ?><p class="hint center">The member gets an SMS with the due date. You can undo for 10 seconds.</p><?php endif; ?>
    </form>
  </section>
</div>
