<?php
/** @var array $old @var string|null $error */
?>
<div class="auth">
  <div class="auth-brand"><?= icon('book', 40) ?><span>Library</span></div>
  <form class="form card" method="post" action="<?= e(url('/setup')) ?>">
    <?= csrf_field() ?>
    <h1>Set up your library</h1>
    <p class="muted">This takes a minute. You will be the admin.</p>
    <?php if (!empty($error)): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif; ?>
    <div class="field"><label for="library_name">Library name</label><input id="library_name" name="library_name" value="<?= e($old['library_name'] ?? '') ?>" maxlength="80" required autofocus></div>
    <div class="field"><label for="name">Your name</label><input id="name" name="name" value="<?= e($old['name'] ?? '') ?>" maxlength="120" required autocomplete="name"></div>
    <div class="field"><label for="phone">Your phone number</label><input id="phone" name="phone" type="tel" inputmode="tel" value="<?= e($old['phone'] ?? '') ?>" required autocomplete="tel"><p class="hint">You sign in with this number.</p></div>
    <div class="field-row">
      <div class="field"><label for="pin">Choose a PIN</label><input id="pin" name="pin" type="password" inputmode="numeric" minlength="4" maxlength="6" pattern="\d{4,6}" autocomplete="new-password" required></div>
      <div class="field"><label for="pin_confirm">PIN again</label><input id="pin_confirm" name="pin_confirm" type="password" inputmode="numeric" minlength="4" maxlength="6" pattern="\d{4,6}" autocomplete="new-password" required></div>
    </div>
    <p class="hint">4 to 6 digits.</p>
    <button class="btn btn-primary btn-block btn-lg" type="submit">Create the library</button>
  </form>
</div>
