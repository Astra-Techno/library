<?php
/**
 * Public sign-up page.
 * @var bool $open @var array $old @var array|null $joined @var string|null $error
 */
$months = max(1, $settings->int('card_valid_months'));
$phone = (string) ($old['phone'] ?? '');
?>
<div class="auth">
  <div class="auth-brand"><?= partial('partials/logo', ['size' => 44]) ?><span><?= e($settings->get('library_name')) ?></span></div>

  <?php if ($joined): ?>
  <section class="card join-done" aria-live="polite">
    <span class="join-ok"><?= icon('check', 28) ?></span>
    <h1>Welcome, <?= e($joined['name']) ?>!</h1>
    <p>You are a member of <?= e($settings->get('library_name')) ?>.</p>
    <div class="card-preview">
      <div>
        <span class="eyebrow">Your library card number</span>
        <strong><?= e($joined['card_no']) ?></strong>
      </div>
      <span class="muted">Valid till <?= e(nice_date((string) $joined['valid_till'])) ?></span>
    </div>
    <p class="muted">Show your card at the desk when you borrow a book. Next time, sign in with your phone number or card number and the PIN you chose. Turn on reminders in the app to get a free alert on your phone before a book is due.</p>
    <?php if ($meMember && (int) $meMember['id'] === (int) $joined['id']): ?>
    <a class="btn btn-primary btn-block btn-lg" href="<?= e(url('/me')) ?>">Open my library</a>
    <?php else: ?>
    <a class="btn btn-secondary btn-block" href="<?= e(url('/login', ['as' => 'member'])) ?>">Member sign in</a>
    <?php endif; ?>
  </section>

  <?php elseif (!$open): ?>
  <section class="card">
    <h1>Join the library</h1>
    <p>Online sign-up is closed right now. Please visit the library desk to become a member.</p>
  </section>

  <?php else: ?>
  <form class="form card" method="post" action="<?= e(url('/join')) ?>" novalidate>
    <?= csrf_field() ?>
    <h1>Join the library</h1>
    <p class="muted">A few things and you're in. You get your library card number on the next screen.</p>
    <?php if (!empty($error)): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif; ?>
    <div class="field">
      <label for="name">Your full name</label>
      <input id="name" name="name" value="<?= e($old['name'] ?? '') ?>" required minlength="2" maxlength="120" autocomplete="name" autocapitalize="words" autofocus>
    </div>
    <div class="field">
      <label for="phone">Phone number</label>
      <div class="prefixed">
        <span class="prefix" aria-hidden="true">+91</span>
        <input id="phone" name="phone" type="tel" value="<?= e($phone) ?>" required maxlength="16" inputmode="tel" autocomplete="tel-national" aria-describedby="phone-hint">
      </div>
      <p class="hint" id="phone-hint">The library may send due-date reminders to this number on WhatsApp. For another country, start with + and the code.</p>
    </div>
    <div class="field-row">
      <div class="field">
        <label for="pin">Choose a PIN</label>
        <input id="pin" name="pin" type="password" inputmode="numeric" autocomplete="new-password" required minlength="4" maxlength="6" pattern="[0-9]{4,6}" aria-describedby="pin-hint">
      </div>
      <div class="field">
        <label for="pin_confirm">PIN again</label>
        <input id="pin_confirm" name="pin_confirm" type="password" inputmode="numeric" autocomplete="new-password" required minlength="4" maxlength="6" pattern="[0-9]{4,6}">
      </div>
    </div>
    <p class="hint" id="pin-hint">4 to 6 numbers. You use it to sign in and see your books, card and holds on your phone.</p>
    <div class="hp" aria-hidden="true">
      <label for="website">Leave this empty</label>
      <input id="website" name="website" tabindex="-1" autocomplete="off">
    </div>
    <p class="hint">Your card is valid for <?= e($months % 12 === 0 ? plural(intdiv($months, 12), 'year') : plural($months, 'month')) ?>.</p>
    <button class="btn btn-primary btn-block btn-lg" type="submit">Join the library</button>
  </form>
  <?php endif; ?>
</div>
