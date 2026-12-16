<?php /** Add a member: just a name and a phone number. @var string|null $error @var array $old */ ?>
<h1 class="d-h1"><?= e(tx('Add new member')) ?></h1>

<?php if ($error): ?>
<p class="d-alert" role="alert"><?= icon('alert', 24) ?><span><?= e($error) ?></span></p>
<?php endif; ?>

<form class="d-form" method="post" action="<?= e(url('/desk/members')) ?>" data-busy>
  <?= csrf_field() ?>
  <label class="d-field d-field-labelled">
    <span class="d-label"><?= e(tx('Full name')) ?></span>
    <input type="text" name="name" value="<?= e($old['name'] ?? '') ?>" autocomplete="off" autocapitalize="words" required maxlength="120"<?= empty($old) ? ' autofocus' : '' ?>>
  </label>
  <label class="d-field d-field-labelled">
    <span class="d-label"><?= e(tx('Phone number')) ?></span>
    <input type="tel" name="phone" value="<?= e($old['phone'] ?? '') ?>" inputmode="tel" autocomplete="off" required maxlength="20">
  </label>
  <button type="submit" class="d-btn d-btn-teal d-btn-xl d-go"><?= icon('check', 24) ?><span><?= e(tx('Save member')) ?></span></button>
</form>
