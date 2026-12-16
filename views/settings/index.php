<?php
/**
 * More: a short menu like a phone's Settings app. Each row opens its own
 * page ($section), so no screen has a long stack of forms.
 *
 * @var string|null $section
 * @var array $staff
 */
$isAdmin = $me && $me['role'] === 'admin';
$titles = \Library\Controllers\SettingsController::SECTIONS;
?>
<?php if ($section === null): ?>
<?= partial('partials/head', ['h1' => tx('More')]) ?>

<a class="more-who" href="<?= e(url('/settings/pin')) ?>">
  <span class="avatar tone-<?= e(avatar_tone((string) $me['name'])) ?>" aria-hidden="true"><?= e(initials((string) $me['name'])) ?></span>
  <span class="row-main">
    <span class="row-title"><?= e($me['name']) ?></span>
    <span class="row-sub"><?= e(ucfirst((string) $me['role'])) ?> at <?= e($settings->get('library_name')) ?></span>
  </span>
  <span class="chev"><?= icon('chevron-right', 16) ?></span>
</a>

<?php
$rows = [];
if ($isAdmin) {
    $rows[] = ['look', 'palette', 'mi-teal'];
}
$rows[] = ['rules', 'list', 'mi-blue'];
if ($isAdmin) {
    $rows[] = ['staff', 'users', 'mi-renew'];
}
$rows[] = ['signup', 'link', 'mi-new'];
$rows[] = ['signin', 'key', 'mi-grey'];
$rows[] = ['pin', 'shield', 'mi-grey'];
?>
<ul class="list list-nav">
  <?php foreach ($rows as [$key, $ic, $tone]): ?>
  <li>
    <a class="row" href="<?= e(url('/settings/' . $key)) ?>">
      <span class="mi <?= e($tone) ?>"><?= icon($ic, 19) ?></span>
      <span class="mi-label"><?= e(tx($titles[$key])) ?></span>
      <span class="chev"><?= icon('chevron-right', 16) ?></span>
    </a>
  </li>
  <?php endforeach; ?>
</ul>

<ul class="list list-nav">
  <li>
    <form method="post" action="<?= e(url('/desk/lang')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="back" value="<?= e(url('/settings')) ?>">
      <button class="row" type="submit" name="lang" value="<?= \Library\Desk::lang() === 'ta' ? 'en' : 'ta' ?>"><span class="mi mi-teal"><?= icon('globe', 19) ?></span><span class="mi-label"><?= e(tx('Language')) ?></span><span class="count"><?= \Library\Desk::lang() === 'ta' ? 'தமிழ்' : 'English' ?></span></button>
    </form>
  </li>
  <li>
    <a class="row" href="<?= e(url('/how-it-works')) ?>"><span class="mi mi-blue"><?= icon('book', 19) ?></span><span class="mi-label"><?= e(tx('How the library app works')) ?></span><span class="chev"><?= icon('chevron-right', 16) ?></span></a>
  </li>
  <li>
    <a class="row" href="<?= e(url('/desk/help')) ?>"><span class="mi mi-grey"><?= icon('help', 19) ?></span><span class="mi-label"><?= e(tx('Help')) ?></span><span class="chev"><?= icon('chevron-right', 16) ?></span></a>
  </li>
</ul>

<ul class="list list-danger">
  <li>
    <form method="post" action="<?= e(url('/logout')) ?>">
      <?= csrf_field() ?>
      <button class="row" type="submit">Sign out<?= $me ? ' (' . e($me['name']) . ')' : '' ?></button>
    </form>
  </li>
</ul>

<?php else: ?>
<?= partial('partials/head', ['h1' => tx($titles[$section]), 'backLink' => [url('/settings'), tx('More')]]) ?>

<div class="settings-page">
<?php if ($section === 'staff'): ?>
  <section class="section">
    <h2 class="h3">Who can do what</h2>
    <div class="card roles">
      <div><strong>Admin</strong><span class="muted">Everything, plus staff, rules and removing books or members</span></div>
      <div><strong>Librarian</strong><span class="muted">Lend, take back, add books and members</span></div>
    </div>
  </section>

  <section class="section">
    <ul class="list">
      <?php foreach ($staff as $s): ?>
      <li>
        <a class="row<?= (int) $s['active'] ? '' : ' is-off' ?>" href="<?= e(url('/settings/staff/' . $s['id'] . '/edit')) ?>">
          <span class="avatar tone-<?= e(avatar_tone((string) $s['name'])) ?>" aria-hidden="true"><?= e(initials((string) $s['name'])) ?></span>
          <span class="row-main">
            <span class="row-title"><?= e($s['name']) ?><?= (int) $s['id'] === (int) $me['id'] ? ' (you)' : '' ?></span>
            <span class="row-sub"><?= e(ucfirst((string) $s['role'])) ?><?= $s['note'] ? ' · ' . e($s['note']) : '' ?><?= (int) $s['active'] ? '' : ' · can\'t sign in' ?></span>
          </span>
          <span class="chev"><?= icon('chevron-right', 16) ?></span>
        </a>
      </li>
      <?php endforeach; ?>
    </ul>
    <a class="btn btn-secondary btn-block" href="<?= e(url('/settings/staff/new')) ?>"><?= icon('plus', 18) ?>Add a librarian</a>
  </section>
<?php elseif ($section === 'signup'): ?>
  <section class="section">
    <div class="card">
      <?php if ($settings->get('allow_signup') === '1'): ?>
      <p>People can join the library from this page and get their card number straight away. Share the link, for example on WhatsApp or on a poster at the desk.</p>
      <div class="copy-row">
        <input id="join-link" class="copy-input" value="<?= e($joinUrl) ?>" readonly aria-label="Sign-up page link">
        <button type="button" class="btn btn-secondary" data-copy="#join-link"><?= icon('copy', 18) ?>Copy</button>
      </div>
      <p class="muted">Anyone who joins online shows under Members, Joined online. Any staff member can deactivate an account from the member's page.</p>
      <?php else: ?>
      <p>Online sign-up is off. New members are added at the desk.</p>
      <?php endif; ?>
      <?php if ($isAdmin): ?>
      <form method="post" action="<?= e(url('/settings/signup')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="allow_signup" value="<?= $settings->get('allow_signup') === '1' ? '0' : '1' ?>">
        <button class="btn btn-ghost btn-block" type="submit"><?= $settings->get('allow_signup') === '1' ? 'Turn off online sign-up' : 'Turn on online sign-up' ?></button>
      </form>
      <?php endif; ?>
    </div>
  </section>

<?php elseif ($section === 'signin'): ?>
  <section class="section">
    <div class="card">
      <p>Each staff member signs in with their own phone number and a 4 to 6 digit PIN. Five wrong PINs lock that account for 10 minutes.</p>
      <p>Members sign in on their phone with their phone or card number and their own PIN. They see their books, their card with its barcode, and can hold books, add a week to a loan and ask for a renewal. People who join online choose a PIN then. For anyone else, set a PIN on their member page with them.</p>
      <div class="copy-row">
        <input id="member-link" class="copy-input" value="<?= e($memberUrl ?? '') ?>" readonly aria-label="Member sign-in link">
        <button type="button" class="btn btn-secondary" data-copy="#member-link"><?= icon('copy', 18) ?>Copy</button>
      </div>
    </div>
  </section>

<?php elseif ($section === 'pin'): ?>
  <section class="section">
    <form class="form card" method="post" action="<?= e(url('/settings/pin')) ?>">
      <?= csrf_field() ?>
      <div class="field"><label for="current_pin">Current PIN</label><input id="current_pin" name="current_pin" type="password" inputmode="numeric" autocomplete="current-password" maxlength="6" required></div>
      <div class="field-row">
        <div class="field"><label for="new_pin">New PIN</label><input id="new_pin" name="new_pin" type="password" inputmode="numeric" autocomplete="new-password" minlength="4" maxlength="6" pattern="\d{4,6}" required></div>
        <div class="field"><label for="new_pin_confirm">New PIN again</label><input id="new_pin_confirm" name="new_pin_confirm" type="password" inputmode="numeric" autocomplete="new-password" minlength="4" maxlength="6" pattern="\d{4,6}" required></div>
      </div>
      <button class="btn btn-secondary btn-block" type="submit">Change PIN</button>
    </form>
  </section>
<?php elseif ($section === 'look'): ?>
  <?php $color = $brand->color(); ?>
  <section class="section">
    <form class="form card look" method="post" action="<?= e(url('/settings/look')) ?>" enctype="multipart/form-data" data-look>
      <?= csrf_field() ?>
      <div class="field">
        <span class="label" id="look-colour">Colour</span>
        <div class="swatches" role="group" aria-labelledby="look-colour">
          <?php foreach (\Library\Brand::PRESETS as $hex => $name): ?>
          <button type="button" class="swatch swatch-<?= e(strtolower(ltrim($hex, '#'))) ?><?= $hex === $color ? ' is-on' : '' ?>" data-set-color="<?= e($hex) ?>" aria-label="<?= e($name) ?>" aria-pressed="<?= $hex === $color ? 'true' : 'false' ?>"></button>
          <?php endforeach; ?>
        </div>
        <label class="color-field" for="brand_color"><input id="brand_color" name="brand_color" type="color" value="<?= e(strtolower($color)) ?>"><span>Or pick any colour</span></label>
        <p class="hint">Used for buttons, links, the phone's status bar, the library card and the app's opening screen. Very light colours are made a little darker so text stays easy to read.</p>
      </div>
      <div class="field photo-pick logo-pick">
        <span class="label">Logo</span>
        <div class="logo-row">
          <span class="logo-box" data-logo-preview><?= partial('partials/logo', ['size' => 56]) ?></span>
          <label class="btn btn-secondary file-btn"><input class="sr" type="file" name="logo" accept="image/png,image/jpeg,image/webp" data-logo aria-label="Choose the library's logo"><?= icon('image', 18) ?><span><?= $brand->hasLogo() ? 'Change logo' : 'Choose a logo' ?></span></label>
        </div>
        <p class="hint">A square PNG with a see-through background looks best. It shows at the top of the app, on the sign-in page and on the library card, and becomes the app's home screen icon.</p>
        <?php if ($brand->hasLogo()): ?>
        <label class="check"><input type="checkbox" name="remove_logo" value="1"><span>Remove the logo and use the standard book icon</span></label>
        <?php endif; ?>
      </div>
      <button class="btn btn-primary btn-block" type="submit">Save look</button>
    </form>
  </section>

<?php elseif ($section === 'rules'): ?>
  <?php if ($isAdmin): ?>
  <section class="section">
    <form class="form card rules" method="post" action="<?= e(url('/settings/rules')) ?>">
      <?= csrf_field() ?>
      <div class="field"><label for="library_name">Library name</label><input id="library_name" name="library_name" value="<?= e($settings->get('library_name')) ?>" maxlength="80" required></div>
      <div class="rule"><label for="books_per_member">Books per member</label><input id="books_per_member" name="books_per_member" type="number" min="1" max="50" inputmode="numeric" value="<?= e($settings->get('books_per_member')) ?>"></div>
      <div class="rule"><label for="loan_days">Loan length <span class="muted">(days)</span></label><input id="loan_days" name="loan_days" type="number" min="1" max="365" inputmode="numeric" value="<?= e($settings->get('loan_days')) ?>"></div>
      <div class="rule"><label for="reminder_days_before">Reminder <span class="muted">(days before)</span></label><input id="reminder_days_before" name="reminder_days_before" type="number" min="0" max="30" inputmode="numeric" value="<?= e($settings->get('reminder_days_before')) ?>"></div>
      <div class="rule"><label for="block_after_late">Block after late books</label><input id="block_after_late" name="block_after_late" type="number" min="1" max="50" inputmode="numeric" value="<?= e($settings->get('block_after_late')) ?>"></div>
      <div class="rule"><label for="card_valid_months">Card valid for <span class="muted">(months)</span></label><input id="card_valid_months" name="card_valid_months" type="number" min="1" max="120" inputmode="numeric" value="<?= e($settings->get('card_valid_months')) ?>"></div>
      <h3 class="label">Member app</h3>
      <div class="rule"><label for="online_extensions">Weeks a member can add online <span class="muted">(per book, 0 = desk only)</span></label><input id="online_extensions" name="online_extensions" type="number" min="0" max="5" inputmode="numeric" value="<?= e($settings->get('online_extensions')) ?>"></div>
      <div class="rule"><label for="holds_per_member">Holds per member</label><input id="holds_per_member" name="holds_per_member" type="number" min="1" max="20" inputmode="numeric" value="<?= e($settings->get('holds_per_member')) ?>"></div>
      <div class="rule"><label for="hold_keep_days">Keep a held book <span class="muted">(days)</span></label><input id="hold_keep_days" name="hold_keep_days" type="number" min="1" max="14" inputmode="numeric" value="<?= e($settings->get('hold_keep_days')) ?>"></div>
      <label class="check"><input type="checkbox" name="sms_on_lend" value="1" <?= $settings->get('sms_on_lend') === '1' ? 'checked' : '' ?>><span>Send an SMS with the due date when a book is lent</span></label>
      <button class="btn btn-primary btn-block" type="submit">Save rules</button>
    </form>
  </section>
  <?php else: ?>
  <section class="section">
    <dl class="facts card">
      <div><dt>Books per member</dt><dd><?= e($settings->get('books_per_member')) ?></dd></div>
      <div><dt>Loan length</dt><dd><?= e(plural($settings->int('loan_days'), 'day')) ?></dd></div>
      <div><dt>Block after late books</dt><dd><?= e($settings->get('block_after_late')) ?></dd></div>
      <div><dt>Weeks a member can add online</dt><dd><?= e($settings->get('online_extensions')) ?></dd></div>
      <div><dt>Holds per member</dt><dd><?= e($settings->get('holds_per_member')) ?></dd></div>
      <div><dt>Keep a held book</dt><dd><?= e(plural($settings->int('hold_keep_days'), 'day')) ?></dd></div>
    </dl>
    <p class="muted">Only an admin can change these.</p>
  </section>
  <?php endif; ?>
<?php endif; ?>
</div>
<?php endif; ?>
