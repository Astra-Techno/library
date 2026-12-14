<?php
/** @var string $next @var string $phone @var string $as @var string|null $error */
$as = ($as ?? 'staff') === 'member' ? 'member' : 'staff';
$isMember = $as === 'member';
?>
<div class="auth">
  <div class="auth-brand"><?= partial('partials/logo', ['size' => 44]) ?><span><?= e($settings->get('library_name')) ?></span></div>
  <nav class="seg seg-links" aria-label="Who is signing in">
    <a href="<?= e(url('/login', ['as' => 'member', 'next' => $isMember && $next !== '' ? $next : null])) ?>" class="<?= $isMember ? 'is-on' : '' ?>"<?= $isMember ? ' aria-current="page"' : '' ?>>I'm a member</a>
    <a href="<?= e(url('/login', ['next' => !$isMember && $next !== '' ? $next : null])) ?>" class="<?= !$isMember ? 'is-on' : '' ?>"<?= !$isMember ? ' aria-current="page"' : '' ?>>Library staff</a>
  </nav>
  <form class="form card" method="post" action="<?= e(url('/login')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= e($next) ?>">
    <input type="hidden" name="as" value="<?= e($as) ?>">
    <h1><?= $isMember ? 'Member sign in' : 'Staff sign in' ?></h1>
    <?php if (!empty($error)): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif; ?>
    <?php if ($isMember): ?>
    <div class="field"><label for="phone">Phone or library card number</label><input id="phone" name="phone" type="text" inputmode="tel" autocomplete="username" value="<?= e($phone) ?>" required<?= $phone === '' ? ' autofocus' : '' ?>></div>
    <?php else: ?>
    <div class="field"><label for="phone">Phone number</label><input id="phone" name="phone" type="tel" inputmode="tel" autocomplete="username" value="<?= e($phone) ?>" required<?= $phone === '' ? ' autofocus' : '' ?>></div>
    <?php endif; ?>
    <div class="field"><label for="pin">PIN</label><input id="pin" name="pin" type="password" inputmode="numeric" autocomplete="current-password" maxlength="6" required<?= $phone !== '' ? ' autofocus' : '' ?>></div>
    <button class="btn btn-primary btn-block btn-lg" type="submit">Sign in</button>
    <p class="hint center"><?= $isMember ? 'No PIN yet, or forgot it? Ask at the library desk to set one.' : 'Forgot your PIN? Ask the library admin to set a new one.' ?></p>
  </form>
  <?php if ($settings->get('allow_signup') === '1'): ?>
  <p class="center auth-alt">Want to borrow books? <a href="<?= e(url('/join')) ?>">Join the library</a></p>
  <?php endif; ?>
</div>
