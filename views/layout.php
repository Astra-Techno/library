<?php
/** @var string $content */
$bare = !empty($bare);
$nav = $nav ?? '';
$libraryName = $settings->get('library_name');
$flash = $app->takeFlash();
$forMember = ($area ?? 'staff') === 'member';
$inApp = $app->inApp();
/** @var \Library\Brand $brand */
$look = $brand->version();
$themeColor = \Library\Brand::palette($brand->color())['light']['--primary'];
// Who the page is for, so a phone that changes hands drops the lists it kept for offline use.
$who = $meMember ? 'm' . (int) $meMember['id'] : ($me ? 's' . (int) $me['id'] : '');
// Staff: Home, Books, Lend (the big round button in the middle), Members, More.
// The labels follow the language picked on Home (English or Tamil).
$tabs = $forMember ? [
    'me' => ['/me', 'My books', 'book'],
    'me-books' => ['/me/books', 'Find', 'search'],
    'me-card' => ['/me/card', 'Card', 'card'],
    'me-profile' => ['/me/profile', 'Me', 'user'],
] : [
    'home' => ['/', tx('Home'), 'home'],
    'books' => ['/books', tx('Books'), 'book'],
    'lend' => ['/desk/issue', tx('Lend'), 'book-out'],
    'members' => ['/members', tx('Members'), 'users'],
    'settings' => ['/settings', tx('More'), 'more'],
];
$tabLang = !$forMember && \Library\Desk::lang() === 'ta' ? 'ta' : null;
$topnav = $forMember ? [
    'me' => ['/me', 'My books'],
    'me-books' => ['/me/books', 'Find a book'],
    'me-card' => ['/me/card', 'My card'],
    'me-profile' => ['/me/profile', 'Profile'],
] : [
    'home' => ['/', 'Home'],
    'books' => ['/books', 'Books'],
    'members' => ['/members', 'Members'],
    'lend' => ['/desk/issue', 'Lend a book'],
    'return' => ['/desk/return', 'Take back'],
    'settings' => ['/settings', 'More'],
];
?><!doctype html>
<html lang="en"<?= $inApp ? ' class="in-app"' : '' ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= e($title ?? 'Library') ?> · <?= e($libraryName) ?></title>
<meta name="color-scheme" content="light dark">
<meta name="theme-color" content="<?= e($themeColor) ?>" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#14191C" media="(prefers-color-scheme: dark)">
<meta name="csrf-token" content="<?= e(\Library\Csrf::token()) ?>">
<meta name="base-path" content="<?= e($app->basePath()) ?>">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="<?= e($libraryName) ?>">
<link rel="manifest" href="<?= e(url('/manifest.webmanifest', ['v' => $look])) ?>">
<?php if ($brand->hasIcons()): ?>
<link rel="icon" href="<?= e(url('/brand/icon-192.png', ['v' => $look])) ?>" type="image/png">
<link rel="apple-touch-icon" href="<?= e(url('/brand/icon-512.png', ['v' => $look])) ?>">
<?php else: ?>
<link rel="icon" href="<?= e(url('/icons/icon.svg')) ?>" type="image/svg+xml">
<link rel="apple-touch-icon" href="<?= e(url('/icons/apple-touch-icon.png')) ?>">
<?php endif; ?>
<link rel="stylesheet" href="<?= e(asset('/assets/app.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('/assets/desk.css')) ?>">
<?php if ($brand->isCustom()): ?>
<link rel="stylesheet" href="<?= e(url('/brand.css', ['v' => $look])) ?>">
<?php endif; ?>
<script src="<?= e(asset('/assets/app.js')) ?>" defer></script>
</head>
<body class="<?= $bare ? 'is-bare' : '' ?>" data-who="<?= e($who) ?>"<?= $meMember ? ' data-name="' . e((string) $meMember['name']) . '"' : '' ?><?= $forMember && $meMember ? ' data-member="' . (int) $meMember['id'] . '"' : '' ?>>
<div id="shell" data-nav="<?= e($nav) ?>">
<?php if (!$bare): ?>
<header class="topbar">
  <div class="topbar-in">
    <a class="brand" href="<?= e(url($forMember ? '/me' : '/')) ?>"><?= partial('partials/logo', ['size' => 32]) ?><span><?= e($libraryName) ?></span></a>
    <nav class="topnav" aria-label="Main">
      <?php foreach ($topnav as $key => [$href, $label]): ?>
      <a href="<?= e(url($href)) ?>" class="<?= $nav === $key ? 'is-on' : '' ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>
    <?php if ($forMember && $meMember): ?>
    <a class="icon-btn bell" href="<?= e(url('/me/messages')) ?>" aria-label="Messages<?= !empty($unread) ? ', ' . (int) $unread . ' new' : '' ?>"><?= icon('bell', 22) ?><?php if (!empty($unread)): ?><span class="dot" aria-hidden="true"></span><?php endif; ?></a>
    <?php elseif ($me): ?><span class="whoami">Signed in as <?= e($me['name']) ?></span><?php endif; ?>
  </div>
</header>
<?php endif; ?>

<?php if (!$bare): ?>
<div class="navbar" data-navbar aria-hidden="true"><span class="navbar-title"></span></div>
<?php endif; ?>

<main id="page" class="<?= $bare ? 'page-bare' : 'page' ?>">
<?= $content ?>
</main>

<?php if (!$bare): ?>
<nav class="tabbar" aria-label="Main"<?= $tabLang ? ' lang="ta"' : '' ?>>
  <?php foreach ($tabs as $key => [$href, $label, $ic]): $main = $key === 'lend'; ?>
  <a href="<?= e(url($href)) ?>" class="<?= trim(($main ? 'tab-main ' : '') . ($nav === $key ? 'is-on' : '')) ?>"<?= $nav === $key ? ' aria-current="page"' : '' ?>><?= $main ? '<span class="tab-ic">' . icon($ic, 26) . '</span>' : icon($ic, 26) ?><span><?= e($label) ?></span></a>
  <?php endforeach; ?>
</nav>
<?php endif; ?>

<?php if ($flash): ?>
<div class="toast is-<?= e($flash['type']) ?>" role="status" data-toast>
  <span><?= e($flash['text']) ?></span>
  <?php if (!empty($flash['undo'])): ?>
  <form method="post" action="<?= e(url('/loans/' . (int) $flash['undo'] . '/undo')) ?>" data-undo>
    <?= csrf_field() ?>
    <button type="submit" class="toast-btn">Undo</button>
  </form>
  <?php endif; ?>
  <button type="button" class="toast-x" aria-label="Close" data-toast-close><?= icon('x', 18) ?></button>
</div>
<?php endif; ?>
</div>

<dialog id="sheet" class="sheet" aria-label="Details"><div class="sheet-grip" aria-hidden="true"></div><div class="sheet-body"></div></dialog>
<div id="scanner" class="scanner" hidden>
  <video playsinline muted></video>
  <div class="scanner-frame" aria-hidden="true"></div>
  <p class="scanner-hint">Point the camera at the barcode</p>
  <button type="button" class="btn btn-light" data-scan-close>Cancel</button>
</div>
</body>
</html>
