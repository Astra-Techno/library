<?php
/**
 * The desk layout: a cash-machine style screen for library staff.
 * Big buttons, one job per screen, and Back and Home always at the bottom.
 *
 * @var string $content @var string $lang
 * @var bool|null $isHome  the home screen shows the language switch and no Back/Home bar
 * @var string|null $back  where Back goes
 * @var bool|null $noNav   a finished job: only Home at the bottom
 * @var array|null $step   [this step, of steps]
 */
$libraryName = $settings->get('library_name');
$isHome = !empty($isHome);
$noNav = !empty($noNav);
$lang = $lang ?? \Library\Desk::lang();
$look = $brand->version();
?><!doctype html>
<html lang="<?= $lang === 'ta' ? 'ta' : 'en' ?>" class="desk-html<?= $app->inApp() ? ' in-app' : '' ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= e($title ?? tx('Home')) ?> · <?= e($libraryName) ?></title>
<meta name="theme-color" content="#0B2A4A">
<meta name="csrf-token" content="<?= e(\Library\Csrf::token()) ?>">
<meta name="base-path" content="<?= e($app->basePath()) ?>">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="<?= e($libraryName) ?>">
<link rel="manifest" href="<?= e(url('/manifest.webmanifest', ['v' => $look])) ?>">
<?php if ($brand->hasIcons()): ?>
<link rel="icon" href="<?= e(url('/brand/icon-192.png', ['v' => $look])) ?>" type="image/png">
<link rel="apple-touch-icon" href="<?= e(url('/brand/icon-512.png', ['v' => $look])) ?>">
<?php else: ?>
<link rel="icon" href="<?= e(url('/icons/icon.svg')) ?>" type="image/svg+xml">
<link rel="apple-touch-icon" href="<?= e(url('/icons/apple-touch-icon.png')) ?>">
<?php endif; ?>
<link rel="stylesheet" href="<?= e(asset('/assets/desk.css')) ?>">
<script src="<?= e(asset('/assets/desk.js')) ?>"></script>
</head>
<body class="desk lang-<?= e($lang) ?><?= $isHome ? ' is-home' : '' ?>" data-who="<?= $me ? 's' . (int) $me['id'] : '' ?>">
<header class="d-top">
  <a class="d-brand" href="<?= e(url('/')) ?>"><?= partial('partials/logo', ['size' => 34]) ?><span><?= e($libraryName) ?></span></a>
  <?php if (!empty($step)): ?>
  <span class="d-step"><?= e(tx('Step %d of %d', $step[0], $step[1])) ?></span>
  <?php endif; ?>
  <?php if ($isHome): ?>
  <form class="d-lang" method="post" action="<?= e(url('/desk/lang')) ?>" aria-label="<?= e(tx('Language')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="back" value="<?= e(url('/')) ?>">
    <?php foreach (\Library\Desk::LANGS as $code => $name): ?>
    <button type="submit" name="lang" value="<?= e($code) ?>" lang="<?= e($code) ?>" class="<?= $lang === $code ? 'is-on' : '' ?>" aria-pressed="<?= $lang === $code ? 'true' : 'false' ?>"><?= e($name) ?></button>
    <?php endforeach; ?>
  </form>
  <?php endif; ?>
</header>

<main id="desk" class="d-main">
<?= $content ?>
</main>

<?php if (!$isHome): ?>
<nav class="d-nav<?= $noNav ? ' is-home-only' : '' ?>" aria-label="<?= e(tx('Back')) ?> / <?= e(tx('Home')) ?>">
  <?php if (!$noNav): ?>
  <a class="d-navbtn" href="<?= e($back ?? url('/')) ?>" data-back><?= icon('arrow-left', 30) ?><span><?= e(tx('Back')) ?></span></a>
  <?php endif; ?>
  <a class="d-navbtn" href="<?= e(url('/')) ?>"><?= icon('home', 30) ?><span><?= e(tx('Home')) ?></span></a>
</nav>
<?php endif; ?>

<div class="d-busy" role="status" aria-live="polite" hidden>
  <div class="d-spinner" aria-hidden="true"></div>
  <p><?= e(tx('Please wait…')) ?></p>
</div>

<div class="d-scanner" hidden>
  <video playsinline muted></video>
  <div class="d-scanner-frame" aria-hidden="true"></div>
  <p class="d-scanner-hint"><?= e(tx('Point the camera at the barcode')) ?></p>
  <button type="button" class="d-btn d-btn-light" data-scan-close><?= icon('x', 30) ?><span><?= e(tx('Close camera')) ?></span></button>
</div>
<p class="d-toast" role="alert" hidden></p>
<span hidden data-msg-camera="<?= e(tx('Could not open the camera. Please type the number.')) ?>" data-msg-voice="<?= e(tx('Voice search does not work on this phone. Please type.')) ?>" data-msg-empty="<?= e(tx('Please type something first.')) ?>"></span>
</body>
</html>
