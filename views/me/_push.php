<?php
/**
 * Turn reminders on for this phone. In a browser that is web push; inside the
 * phone app (AppifyWeb24 or similar) the app's own push. The page's script
 * fills in which buttons show: it depends on the phone, the browser and what
 * the member chose before. Without the script nothing here shows.
 * @var array{key: string, phones: int, inApp?: bool, appReady?: bool, appPhones?: int} $push @var string $mode card|prompt
 */
$inApp = !empty($push['inApp']);
if ($inApp ? empty($push['appReady']) : ($push['key'] ?? '') === '') {
    return;
}
$prompt = ($mode ?? 'card') === 'prompt';
?>
<section class="push card<?= $prompt ? ' push-prompt' : '' ?>" data-push data-key="<?= e($inApp ? '' : $push['key']) ?>" data-phones="<?= (int) ($inApp ? ($push['appPhones'] ?? 0) : $push['phones']) ?>" data-mode="<?= $prompt ? 'prompt' : 'card' ?>"<?= $inApp ? ' data-push-app' : '' ?> hidden>
  <div class="push-head">
    <span class="notice-ic"><?= icon('bell', 20) ?></span>
    <div class="row-main">
      <h2 class="h3">Reminders on this phone</h2>
      <p class="hint" data-push-state>Get a free alert before a book is due, and if it's late.</p>
    </div>
  </div>
  <?php if (!$inApp): ?>
  <p class="hint only-browser" data-push-ios hidden>On iPhone, reminders work in the installed app only. Tap the Share button, then <strong>Add to Home Screen</strong>. Open the library from the new icon and turn reminders on there.</p>
  <?php endif; ?>
  <div class="push-actions">
    <button class="btn btn-primary btn-sm" type="button" data-push-on hidden><?= icon('bell', 18) ?>Turn on reminders</button>
    <button class="btn btn-secondary btn-sm" type="button" data-push-test hidden>Send a test</button>
    <button class="btn btn-ghost btn-sm" type="button" data-push-off hidden>Turn off</button>
    <button class="btn btn-ghost btn-sm" type="button" data-push-later hidden>Not now</button>
  </div>
</section>
