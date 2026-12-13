<?php
/** @var string $content */
$bare = !empty($bare);
$nav = $nav ?? '';
$libraryName = $settings->get('library_name');
$flash = $app->takeFlash();
$tabs = [
    'home' => ['/', 'Home', 'home'],
    'books' => ['/books', 'Books', 'book'],
    'members' => ['/members', 'Members', 'user'],
    'settings' => ['/settings', 'Settings', 'settings'],
];
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= e($title ?? 'Library') ?> · <?= e($libraryName) ?></title>
<meta name="theme-color" content="#0F6E64">
<meta name="csrf-token" content="<?= e(\Library\Csrf::token()) ?>">
<meta name="base-path" content="<?= e($app->basePath()) ?>">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="<?= e($libraryName) ?>">
<link rel="manifest" href="<?= e(url('/manifest.webmanifest')) ?>">
<link rel="icon" href="<?= e(url('/icons/icon.svg')) ?>" type="image/svg+xml">
<link rel="apple-touch-icon" href="<?= e(url('/icons/apple-touch-icon.png')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&amp;family=Space+Grotesk:wght@600;700&amp;display=swap">
<link rel="stylesheet" href="<?= e(asset('/assets/app.css')) ?>">
<script src="<?= e(asset('/assets/app.js')) ?>" defer></script>
</head>
<body class="<?= $bare ? 'is-bare' : '' ?>">
<div id="shell" data-nav="<?= e($nav) ?>">
<?php if (!$bare): ?>
<header class="topbar">
  <div class="topbar-in">
    <a class="brand" href="<?= e(url('/')) ?>"><?= icon('book', 28) ?><span><?= e($libraryName) ?></span></a>
    <nav class="topnav" aria-label="Main">
      <a href="<?= e(url('/')) ?>" class="<?= $nav === 'home' ? 'is-on' : '' ?>">Home</a>
      <a href="<?= e(url('/books')) ?>" class="<?= $nav === 'books' ? 'is-on' : '' ?>">Books</a>
      <a href="<?= e(url('/members')) ?>" class="<?= $nav === 'members' ? 'is-on' : '' ?>">Members</a>
      <a href="<?= e(url('/lend')) ?>" class="<?= $nav === 'lend' ? 'is-on' : '' ?>">Lend &amp; return</a>
      <a href="<?= e(url('/settings')) ?>" class="<?= $nav === 'settings' ? 'is-on' : '' ?>">Settings</a>
    </nav>
    <?php if ($me): ?><span class="whoami">Signed in as <?= e($me['name']) ?></span><?php endif; ?>
  </div>
</header>
<?php endif; ?>

<main id="page" class="<?= $bare ? 'page-bare' : 'page' ?>">
<?= $content ?>
</main>

<?php if (!$bare && !empty($fab)): ?>
<a class="fab" href="<?= e(url('/lend')) ?>"><?= icon('plus', 22) ?>Lend</a>
<?php endif; ?>

<?php if (!$bare): ?>
<nav class="tabbar" aria-label="Main">
  <?php foreach ($tabs as $key => [$href, $label, $ic]): ?>
  <a href="<?= e(url($href)) ?>" class="<?= $nav === $key ? 'is-on' : '' ?>"<?= $nav === $key ? ' aria-current="page"' : '' ?>><?= icon($ic, 26) ?><span><?= e($label) ?></span></a>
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
