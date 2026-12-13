<?php
/**
 * A member's face: their photo when they have one, otherwise their initials
 * on a coloured circle.
 *
 * @var array $m      needs id, name and photo
 * @var string|null $size  '' or 'lg'
 * @var bool|null $own  true on the member's own pages (/me/photo)
 */
$size = $size ?? '';
$class = 'avatar' . ($size === 'lg' ? ' avatar-lg' : '');
$src = \Library\Library::photoUrl($m, !empty($own));
$px = $size === 'lg' ? 88 : 40;
?>
<?php if ($src !== null): ?><img class="<?= e($class) ?> avatar-img" src="<?= e($src) ?>" alt="" loading="lazy" decoding="async" width="<?= $px ?>" height="<?= $px ?>"><?php else: ?><span class="<?= e($class) ?> tone-<?= e(avatar_tone((string) $m['name'])) ?>" aria-hidden="true"><?= e(initials((string) $m['name'])) ?></span><?php endif; ?>
