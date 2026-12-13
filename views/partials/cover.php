<?php
/**
 * A book's cover: its picture when it has one, otherwise a coloured tile with
 * the first letters of the title.
 *
 * @var array $book  needs id, title and cover
 * @var string|null $size  '' or 'lg'
 */
$size = $size ?? '';
$class = 'cover' . ($size === 'lg' ? ' cover-lg' : '');
$src = \Library\Library::coverUrl($book);
?>
<?php if ($src !== null): ?><img class="<?= e($class) ?> cover-img" src="<?= e($src) ?>" alt="" loading="lazy" decoding="async" width="<?= $size === 'lg' ? 72 : 36 ?>" height="<?= $size === 'lg' ? 96 : 48 ?>"><?php else: ?><span class="<?= e($class) ?> tone-<?= e(avatar_tone((string) $book['title'])) ?>" aria-hidden="true"><?= e(mb_convert_case(mb_substr(preg_replace('/[^\p{L}\p{N}]/u', '', (string) $book['title']) ?: '?', 0, 2), MB_CASE_TITLE)) ?></span><?php endif; ?>
