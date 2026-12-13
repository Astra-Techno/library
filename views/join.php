<?php
/**
 * Public sign-up page.
 * @var bool $open @var array $old @var array|null $joined @var string|null $error
 */
$months = max(1, $settings->int('card_valid_months'));
$phone = (string) ($old['phone'] ?? '');
?>
<div class="auth">
  <div class="auth-brand"><?= icon('book', 40) ?><span><?= e($settings->get('library_name')) ?></span></div>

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
    <p class="muted">Take a screenshot or note the number. Give it at the desk when you borrow a book. Reminders for due books come by SMS to <?= e($joined['phone']) ?>.</p>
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
    <p class="muted">Two things and you're in. You get your library card number on the next screen.</p>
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
      <p class="hint" id="phone-hint">The library sends due-date reminders to this number by SMS. For another country, start with + and the code.</p>
    </div>
    <div class="hp" aria-hidden="true">
      <label for="website">Leave this empty</label>
      <input id="website" name="website" tabindex="-1" autocomplete="off">
    </div>
    <p class="hint">Your card is valid for <?= e($months % 12 === 0 ? plural(intdiv($months, 12), 'year') : plural($months, 'month')) ?>.</p>
    <button class="btn btn-primary btn-block btn-lg" type="submit">Join the library</button>
  </form>
  <?php endif; ?>
</div>
