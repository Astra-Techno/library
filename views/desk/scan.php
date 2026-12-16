<?php
/**
 * One "scan or type" step: a member card, a book, or a member search.
 *
 * @var string $heading @var string $hint @var string $placeholder @var string $action
 * @var array $hidden @var string $q @var string|null $error
 * @var array|null $member @var int|null $room @var array|null $picked
 * @var array|null $memberHits @var array|null $bookHits @var bool|null $more
 * @var callable $pickUrl @var callable|null $dropUrl @var string|null $next
 * @var string|null $suggest  'books' or 'members': suggestions under the box as staff type
 * @var array|null $suggestOpts  more for the suggestions (filter, free, for)
 */
$picked = $picked ?? [];
$memberHits = $memberHits ?? [];
$bookHits = $bookHits ?? [];
?>
<h1 class="d-h1"><?= e($heading) ?></h1>

<?php if (!empty($member)): ?>
<?= partial('desk/_member', ['m' => $member, 'extra' => tx('Can take %d more', max(0, (int) $room - count($picked)))]) ?>
<?php endif; ?>

<?php if ($picked): ?>
<section class="d-card">
  <h2 class="d-h2"><?= e(tx('Books to issue')) ?> (<?= count($picked) ?>)</h2>
  <ul class="d-list">
    <?php foreach ($picked as $b): ?>
    <li class="d-list-row">
      <?= partial('desk/_book', ['b' => $b]) ?>
      <a class="d-chip" href="<?= e($dropUrl((int) $b['id'])) ?>"><?= icon('x', 22) ?><span><?= e(tx('Remove')) ?></span></a>
    </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<p class="d-hint"><?= e($hint) ?></p>

<?php if (!empty($error)): ?>
<p class="d-alert" role="alert"><?= icon('alert', 24) ?><span><?= e($error) ?></span></p>
<?php endif; ?>

<form class="d-form" method="get" action="<?= e($action) ?>" data-busy>
  <?php foreach ($hidden as $k => $v): if ($v === null || $v === '') { continue; } ?>
  <input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>">
  <?php endforeach; ?>
  <label class="d-field">
    <span class="sr"><?= e($placeholder) ?></span>
    <input id="q" type="search" name="q" value="<?= e($error ? $q : '') ?>" placeholder="<?= e($placeholder) ?>" autocomplete="off" autocapitalize="off" spellcheck="false" enterkeyhint="go" autofocus required<?= !empty($suggest) ? suggest_attrs($suggest, [$suggest === 'members' ? 'member' : 'book' => $pickUrl(['id' => '{id}'])], ['desk' => true] + ($suggestOpts ?? [])) : '' ?>>
  </label>
  <div class="d-row">
    <button type="button" class="d-btn d-btn-outline" data-scan="#q" data-fail="<?= e(tx('Could not open the camera. Please type the number.')) ?>" hidden><?= icon('scan', 24) ?><span><?= e(tx('Scan with camera')) ?></span></button>
    <button type="submit" class="d-btn <?= $picked ? 'd-btn-outline' : 'd-btn-navy' ?>"><?= icon($picked ? 'plus' : 'arrow-right', 32) ?><span><?= e($picked ? tx('Add book') : tx('Next')) ?></span></button>
  </div>
</form>

<?php if ($memberHits || $bookHits): ?>
<section class="d-card">
  <h2 class="d-h2"><?= e(tx('Pick one')) ?></h2>
  <ul class="d-list">
    <?php foreach ($memberHits as $m): ?>
    <li><a class="d-pick" href="<?= e($pickUrl($m)) ?>"><?= partial('desk/_member', ['m' => $m]) ?><?= icon('chevron-right', 24) ?></a></li>
    <?php endforeach; ?>
    <?php foreach ($bookHits as $b): $st = \Library\Desk::bookState($b); ?>
    <li><a class="d-pick" href="<?= e($pickUrl($b)) ?>"><?= partial('desk/_book', ['b' => $b, 'line' => $st['label'] . ($st['line'] !== '' ? ' · ' . $st['line'] : ''), 'tone' => $st['key']]) ?><?= icon('chevron-right', 24) ?></a></li>
    <?php endforeach; ?>
  </ul>
  <?php if (!empty($more)): ?><p class="d-small"><?= e(tx('More were found. Type more of the name to see them.')) ?></p><?php endif; ?>
</section>
<?php endif; ?>

<?php if (!empty($next)): ?>
<a class="d-btn d-btn-teal d-btn-xl d-go" href="<?= e($next) ?>"><span><?= e(tx('Next')) ?></span><?= icon('arrow-right', 24) ?></a>
<?php endif; ?>
