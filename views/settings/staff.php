<?php
/** @var array $person @var string|null $error */
$editing = !empty($person['id']);
?>
<?= partial('partials/head', ['h1' => $editing ? 'Edit staff' : 'Add a librarian', 'backLink' => [url('/settings/staff'), tx('Staff')]]) ?>

<form class="form card" method="post" action="<?= e($editing ? url('/settings/staff/' . $person['id']) : url('/settings/staff')) ?>" novalidate>
  <?= csrf_field() ?>
  <?php if (!empty($error)): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif; ?>
  <div class="field"><label for="name">Name</label><input id="name" name="name" value="<?= e($person['name'] ?? '') ?>" maxlength="120" required autocomplete="off"></div>
  <div class="field">
    <label for="phone">Phone number</label>
    <input id="phone" name="phone" type="tel" value="<?= e($person['phone'] ?? '') ?>" maxlength="16" inputmode="tel" required autocomplete="off">
    <p class="hint">They sign in with this number.</p>
  </div>
  <fieldset class="seg seg-2">
    <legend>Role</legend>
    <label><input type="radio" name="role" value="librarian" <?= ($person['role'] ?? 'librarian') !== 'admin' ? 'checked' : '' ?>><span>Librarian</span></label>
    <label><input type="radio" name="role" value="admin" <?= ($person['role'] ?? '') === 'admin' ? 'checked' : '' ?>><span>Admin</span></label>
  </fieldset>
  <div class="field"><label for="note">Note <span class="muted">(optional)</span></label><input id="note" name="note" value="<?= e($person['note'] ?? '') ?>" maxlength="80" placeholder="e.g. morning desk"></div>
  <div class="field">
    <label for="pin"><?= $editing ? 'New PIN (leave empty to keep the old one)' : 'PIN' ?></label>
    <input id="pin" name="pin" type="password" inputmode="numeric" autocomplete="new-password" minlength="4" maxlength="6" pattern="\d{4,6}"<?= $editing ? '' : ' required' ?>>
    <p class="hint">4 to 6 digits. Tell it to them in person.</p>
  </div>
  <button class="btn btn-primary btn-block" type="submit"><?= $editing ? 'Save' : 'Add librarian' ?></button>
</form>

<?php if ($editing && (int) $person['id'] !== (int) $me['id']): ?>
<form class="danger-zone" method="post" action="<?= e(url('/settings/staff/' . $person['id'] . '/toggle')) ?>">
  <?= csrf_field() ?>
  <button class="btn btn-danger-ghost" type="submit"><?= (int) ($person['active'] ?? 1) ? 'Stop this person signing in' : 'Let this person sign in again' ?></button>
</form>
<?php endif; ?>
