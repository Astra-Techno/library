<?php
/** @var array $member @var string $cardNo @var string|null $error */
$editing = !empty($member['id']);
$phone = (string) ($member['phone'] ?? '');
if (str_starts_with($phone, '+91') && strlen($phone) === 13) {
    $phone = substr($phone, 3);
}
$months = max(1, $settings->int('card_valid_months'));
?>
<?= partial('partials/head', [
    'h1' => $editing ? 'Edit member' : 'New member',
    'backLink' => $editing ? [url('/members/' . $member['id']), 'Member'] : [url('/members'), 'Members'],
]) ?>

<form class="form card" method="post" action="<?= e($editing ? url('/members/' . $member['id']) : url('/members')) ?>" enctype="multipart/form-data" novalidate>
  <?= csrf_field() ?>
  <?php if (!empty($error)): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif; ?>
  <?php if (!$editing): ?><p class="muted">Only a name and phone number are needed. The app makes the library card for you.</p><?php endif; ?>

  <div class="field">
    <label for="name">Full name</label>
    <input id="name" name="name" value="<?= e($member['name'] ?? '') ?>" required maxlength="120" autocomplete="off" autocapitalize="words"<?= $editing ? '' : ' autofocus' ?>>
  </div>
  <div class="field">
    <label for="phone">Phone number</label>
    <div class="prefixed">
      <span class="prefix" aria-hidden="true">+91</span>
      <input id="phone" name="phone" type="tel" value="<?= e($phone) ?>" required maxlength="16" inputmode="tel" autocomplete="off" aria-describedby="phone-hint">
    </div>
    <p class="hint" id="phone-hint">The desk can send due-date reminders to this number on WhatsApp. For another country, start with + and the code.</p>
  </div>

  <div class="field">
    <span class="label" id="photo-label">Picture</span>
    <div class="photo-pick">
      <span class="photo-preview" data-photo-preview><?= partial('partials/avatar', ['m' => ['id' => $member['id'] ?? 0, 'name' => ($member['name'] ?? '') ?: '?', 'photo' => $member['photo'] ?? null], 'size' => 'lg']) ?></span>
      <div class="photo-side">
        <label class="btn btn-secondary file-btn">
          <input class="sr" type="file" name="photo" accept="image/jpeg,image/png,image/webp,image/*" data-photo="avatar" aria-labelledby="photo-label photo-btn">
          <?= icon('camera', 20) ?><span id="photo-btn"><?= empty($member['photo']) ? 'Take or choose a photo' : 'Change the photo' ?></span>
        </label>
        <p class="hint">Optional. A face photo helps the desk know the member. Members can also set it themselves.</p>
        <?php if (!empty($member['photo'])): ?>
        <label class="check"><input type="checkbox" name="remove_photo" value="1"><span>Remove the picture</span></label>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="card-preview">
    <div>
      <span class="eyebrow">Library card</span>
      <strong><?= e($cardNo) ?></strong>
    </div>
    <span class="muted"><?= $editing ? 'Valid till ' . e(nice_date((string) $member['valid_till'])) : 'Valid for ' . e($months % 12 === 0 ? plural(intdiv($months, 12), 'year') : plural($months, 'month')) ?></span>
  </div>

  <?php if ($editing): ?>
  <div class="field">
    <label for="valid_till">Card valid till</label>
    <input id="valid_till" name="valid_till" type="date" value="<?= e($member['valid_till'] ?? '') ?>">
  </div>
  <?php else: ?>
  <label class="check">
    <input type="checkbox" name="send_card" value="1" checked>
    <span>Send the card number by SMS</span>
  </label>
  <div class="field">
    <label for="pin">Sign-in PIN for the member (optional)</label>
    <input id="pin" name="pin" type="password" inputmode="numeric" autocomplete="new-password" minlength="4" maxlength="6" pattern="[0-9]{4,6}" aria-describedby="pin-hint">
    <p class="hint" id="pin-hint">4 to 6 numbers the member chooses. With it they sign in on their phone to see their books, card and holds. You can set it later on their page.</p>
  </div>
  <?php endif; ?>

  <details class="more"<?= !empty($member['note']) ? ' open' : '' ?>>
    <summary>Add a note</summary>
    <div class="field">
      <label for="note">Note</label>
      <textarea id="note" name="note" rows="2" maxlength="500"><?= e($member['note'] ?? '') ?></textarea>
    </div>
  </details>

  <div class="form-actions">
    <button class="btn btn-primary btn-block" type="submit"><?= $editing ? 'Save' : 'Add member' ?></button>
    <?php if (!$editing): ?>
    <button class="btn btn-secondary btn-block" type="submit" name="then" value="lend">Add and lend a book</button>
    <?php endif; ?>
  </div>
</form>

<?php if ($editing && $me && $me['role'] === 'admin'): ?>
<form class="danger-zone" method="post" action="<?= e(url('/members/' . $member['id'] . '/delete')) ?>" data-confirm="Remove this member? Their lending history goes too.">
  <?= csrf_field() ?>
  <button class="btn btn-danger-ghost" type="submit"><?= icon('trash', 18) ?>Remove this member</button>
</form>
<?php endif; ?>
