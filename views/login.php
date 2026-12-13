<?php
/** @var string $next @var string $phone @var string|null $error */
?>
<div class="auth">
  <div class="auth-brand"><?= icon('book', 40) ?><span><?= e($settings->get('library_name')) ?></span></div>
  <form class="form card" method="post" action="<?= e(url('/login')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= e($next) ?>">
    <h1>Sign in</h1>
    <?php if (!empty($error)): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif; ?>
    <div class="field"><label for="phone">Phone number</label><input id="phone" name="phone" type="tel" inputmode="tel" autocomplete="username" value="<?= e($phone) ?>" required<?= $phone === '' ? ' autofocus' : '' ?>></div>
    <div class="field"><label for="pin">PIN</label><input id="pin" name="pin" type="password" inputmode="numeric" autocomplete="current-password" maxlength="6" required<?= $phone !== '' ? ' autofocus' : '' ?>></div>
    <button class="btn btn-primary btn-block btn-lg" type="submit">Sign in</button>
    <p class="hint center">Forgot your PIN? Ask the library admin to set a new one.</p>
  </form>
  <?php if ($settings->get('allow_signup') === '1'): ?>
  <p class="center auth-alt">Want to borrow books? <a href="<?= e(url('/join')) ?>">Join the library</a></p>
  <?php endif; ?>
</div>
