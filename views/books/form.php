<?php
/** @var array $book @var string|null $error */
$editing = !empty($book['id']);
$action = $editing ? url('/books/' . $book['id']) : url('/books');
?>
<?= partial('partials/head', [
    'h1' => $editing ? 'Edit book' : 'Add a book',
    'backLink' => $editing ? [url('/books/' . $book['id']), 'Book'] : [url('/books'), 'Books'],
]) ?>

<form class="form card" method="post" action="<?= e($action) ?>" enctype="multipart/form-data" novalidate>
  <?= csrf_field() ?>
  <?php if (!empty($error)): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif; ?>
  <?php if (!$editing): ?><p class="muted">Only the title is needed. You can add the rest later.</p><?php endif; ?>

  <div class="field">
    <label for="title">Title</label>
    <input id="title" name="title" value="<?= e($book['title'] ?? '') ?>" required maxlength="250" autocomplete="off"<?= $editing ? '' : ' autofocus' ?>>
  </div>
  <div class="field">
    <label for="author">Author</label>
    <input id="author" name="author" value="<?= e($book['author'] ?? '') ?>" maxlength="250" autocomplete="off">
  </div>
  <div class="field">
    <span class="label" id="cover-label">Picture</span>
    <div class="photo-pick">
      <span class="photo-preview" data-photo-preview>
        <?= partial('partials/cover', ['book' => ['id' => $book['id'] ?? 0, 'title' => ($book['title'] ?? '') ?: '?', 'cover' => $book['cover'] ?? null], 'size' => 'lg']) ?>
      </span>
      <div class="photo-side">
        <label class="btn btn-secondary file-btn">
          <input class="sr" type="file" name="cover" accept="image/jpeg,image/png,image/webp,image/*" data-photo aria-labelledby="cover-label cover-btn">
          <?= icon('camera', 20) ?><span id="cover-btn"><?= empty($book['cover']) ? 'Take or choose a photo' : 'Change the photo' ?></span>
        </label>
        <p class="hint">A photo of the front cover makes the book easy to spot in lists.</p>
        <?php if (!empty($book['cover'])): ?>
        <label class="check"><input type="checkbox" name="remove_cover" value="1"><span>Remove the picture</span></label>
        <?php else: ?>
        <label class="check"><input type="checkbox" name="find_cover" value="1" checked><span>No photo? Look up the cover online from the ISBN or barcode</span></label>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <div class="field-row">
    <div class="field">
      <label for="shelf">Shelf</label>
      <input id="shelf" name="shelf" value="<?= e($book['shelf'] ?? '') ?>" maxlength="60" placeholder="e.g. A3" autocomplete="off">
    </div>
    <div class="field">
      <label for="barcode">Barcode</label>
      <div class="input-btn">
        <input id="barcode" name="barcode" value="<?= e($book['barcode'] ?? '') ?>" maxlength="60" inputmode="numeric" autocomplete="off">
        <button type="button" class="scan-btn" data-scan="#barcode" aria-label="Scan the barcode" hidden><?= icon('scan', 20) ?></button>
      </div>
    </div>
  </div>
  <details class="more"<?= !empty($book['isbn']) || !empty($book['note']) ? ' open' : '' ?>>
    <summary>More details</summary>
    <div class="field">
      <label for="isbn">ISBN</label>
      <input id="isbn" name="isbn" value="<?= e($book['isbn'] ?? '') ?>" maxlength="20" inputmode="numeric" autocomplete="off">
    </div>
    <div class="field">
      <label for="note">Note</label>
      <textarea id="note" name="note" rows="2" maxlength="500"><?= e($book['note'] ?? '') ?></textarea>
    </div>
  </details>

  <div class="form-actions">
    <button class="btn btn-primary btn-block" type="submit"><?= $editing ? 'Save' : 'Save book' ?></button>
    <?php if (!$editing): ?>
    <button class="btn btn-secondary btn-block" type="submit" name="then" value="another">Save and add another</button>
    <?php endif; ?>
  </div>
</form>

<?php if ($editing && $me && $me['role'] === 'admin'): ?>
<form class="danger-zone" method="post" action="<?= e(url('/books/' . $book['id'] . '/delete')) ?>" data-confirm="Remove this book from the library? Its lending history goes too.">
  <?= csrf_field() ?>
  <button class="btn btn-danger-ghost" type="submit"><?= icon('trash', 18) ?>Remove this book</button>
</form>
<?php endif; ?>
