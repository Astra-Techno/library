<?php
/** @var array $m */
$src = \Library\Library::photoUrl($m, true);
?>
<div class="head">
  <div class="head-row">
    <div class="head-text"><h1>My profile</h1></div>
    <?= partial('me/_bell', ['unread' => $unread]) ?>
  </div>
</div>

<div class="profile">
  <?= partial('partials/avatar', ['m' => $m, 'size' => 'lg', 'own' => true]) ?>
  <h1><?= e($m['name']) ?></h1>
  <p class="muted">Card <?= e($m['card_no']) ?> · <?= e($m['phone']) ?></p>
</div>

<div class="grid-2">
<div>
  <form class="form card" method="post" action="<?= e(url('/me/photo')) ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <h2 class="h3" id="photo-label">Profile picture</h2>
    <div class="photo-pick">
      <span class="photo-preview" data-photo-preview><?= partial('partials/avatar', ['m' => $m, 'size' => 'lg', 'own' => true]) ?></span>
      <div class="photo-side">
        <label class="btn btn-secondary file-btn">
          <input class="sr" type="file" name="photo" accept="image/jpeg,image/png,image/webp,image/*" required data-photo="avatar" aria-labelledby="photo-label photo-btn">
          <?= icon('camera', 20) ?><span id="photo-btn"><?= $src ? 'Change my picture' : 'Take or choose a picture' ?></span>
        </label>
        <p class="hint">A clear photo of your face helps the desk know it's you.</p>
      </div>
    </div>
    <button class="btn btn-primary btn-block" type="submit">Save picture</button>
  </form>
  <?php if ($src): ?>
  <form method="post" action="<?= e(url('/me/photo')) ?>" data-confirm="Remove your picture?">
    <?= csrf_field() ?><input type="hidden" name="remove" value="1">
    <button class="btn btn-danger-ghost btn-block" type="submit"><?= icon('trash', 20) ?>Remove my picture</button>
  </form>
  <?php endif; ?>

  <p class="hint">To change your name or phone number, ask at the library desk.</p>
</div>
<div>
  <form class="form card" method="post" action="<?= e(url('/me/pin')) ?>">
    <?= csrf_field() ?>
    <h2 class="h3">Change my PIN</h2>
    <div class="field"><label for="current_pin">Current PIN</label><input id="current_pin" name="current_pin" type="password" inputmode="numeric" autocomplete="current-password" maxlength="6" required></div>
    <div class="field"><label for="new_pin">New PIN (4 to 6 numbers)</label><input id="new_pin" name="new_pin" type="password" inputmode="numeric" autocomplete="new-password" minlength="4" maxlength="6" pattern="[0-9]{4,6}" required></div>
    <div class="field"><label for="new_pin_confirm">New PIN again</label><input id="new_pin_confirm" name="new_pin_confirm" type="password" inputmode="numeric" autocomplete="new-password" minlength="4" maxlength="6" pattern="[0-9]{4,6}" required></div>
    <button class="btn btn-secondary btn-block" type="submit"><?= icon('key', 20) ?>Change PIN</button>
  </form>

  <?= partial('me/_push', ['push' => $push, 'mode' => 'card']) ?>

  <form method="post" action="<?= e(url('/logout')) ?>">
    <?= csrf_field() ?>
    <button class="btn btn-ghost btn-block" type="submit"><?= icon('logout', 20) ?>Sign out</button>
  </form>
</div>
</div>
