<?php
/** @var array $members @var array $filters @var string $filter @var string $q @var int $page @var int $pages */
echo partial('partials/head', [
    'h1' => tx('Members'),
    'actions' => '<a class="btn btn-primary only-wide" href="' . e(url('/members/new')) . '">' . icon('plus', 18) . 'Add a member</a>'
        . '<a class="round-btn only-phone" href="' . e(url('/members/new')) . '" aria-label="' . e(tx('Add a member')) . '">' . icon('plus', 22) . '</a>',
]);
?>
<form class="searchbar" method="get" action="<?= e(url('/members')) ?>" role="search" data-live>
  <?php if ($filter !== 'all'): ?><input type="hidden" name="filter" value="<?= e($filter) ?>"><?php endif; ?>
  <label class="search">
    <?= icon('search', 20) ?>
    <span class="sr">Find a member</span>
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(tx('Name, phone or card number')) ?>" autocomplete="off" enterkeyhint="search"<?= suggest_attrs('members', ['member' => url('/members/{id}')], ['filter' => $filter]) ?>>
  </label>
</form>

<nav class="chips" aria-label="<?= e(tx('Show')) ?>">
  <?php foreach ($filters as $key => $label): ?>
  <a class="chip<?= $filter === $key ? ' is-on' : '' ?>" href="<?= e(url('/members', ['filter' => $key === 'all' ? null : $key, 'q' => $q])) ?>"<?= $filter === $key ? ' aria-current="true"' : '' ?>><?= e(tx($label)) ?></a>
  <?php endforeach; ?>
</nav>

<?php if ($members): ?>
<ul class="list">
  <?php foreach ($members as $m): ?>
    <?= partial('partials/member_row', ['m' => $m]) ?>
  <?php endforeach; ?>
</ul>
<?= partial('partials/pager', ['page' => $page, 'pages' => $pages, 'path' => '/members', 'params' => ['filter' => $filter === 'all' ? null : $filter, 'q' => $q]]) ?>
<?php else: ?>
<div class="empty">
  <?= icon('user', 28) ?>
  <p><?= $q !== '' ? 'No member matches "' . e($q) . '".' : ($filter === 'all' ? 'No members yet.' : 'Nobody here right now.') ?></p>
  <?php if ($filter === 'all'): ?><a class="btn btn-primary" href="<?= e(url('/members/new', ['name' => preg_match('/\d/', $q) ? null : $q])) ?>">Add a member</a><?php endif; ?>
</div>
<?php endif; ?>
