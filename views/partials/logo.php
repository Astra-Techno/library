<?php
/**
 * The library's logo when it has one, otherwise the book icon in the library's colour.
 * @var int|null $size  height in pixels
 */
$size = (int) ($size ?? 28);
?>
<?php if ($brand->hasLogo()): ?><img class="logo" src="<?= e(url('/brand/logo', ['v' => $brand->version()])) ?>" alt="" height="<?= $size ?>" decoding="async"><?php else: ?><?= icon('book', $size) ?><?php endif; ?>
