<?php
/**
 * A screen with one message: an error ("Cannot issue") or a plain result.
 * @var string $tone ok|error @var string $text @var array|null $member @var array|null $book
 * @var list<array{0: string, 1: string, 2: string}> $actions  [href, label, icon]
 */
$tone = $tone ?? 'error';
?>
<div class="d-result is-<?= e($tone) ?>">
  <span class="d-result-ic"><?= icon($tone === 'ok' ? 'check' : 'alert', 64) ?></span>
  <h1 class="d-h1"><?= e($title) ?></h1>
  <p class="d-lead" role="<?= $tone === 'error' ? 'alert' : 'status' ?>"><?= e($text) ?></p>
</div>
<?php if (!empty($member)): ?><section class="d-card"><?= partial('desk/_member', ['m' => $member]) ?></section><?php endif; ?>
<?php if (!empty($book)): ?><section class="d-card"><?= partial('desk/_book', ['b' => $book]) ?></section><?php endif; ?>
<?php foreach ($actions ?? [] as $i => [$href, $label, $ic]): ?>
<a class="d-btn <?= $i === 0 ? 'd-btn-teal d-btn-xl' : 'd-btn-navy' ?>" href="<?= e($href) ?>"><?= icon($ic, 34) ?><span><?= e($label) ?></span></a>
<?php endforeach; ?>
