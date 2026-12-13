<?php
/** @var int $status @var string $message */
?>
<div class="empty empty-page">
  <?= icon($status === 404 ? 'search' : 'x', 32) ?>
  <h1><?= $status === 404 ? 'We couldn\'t find that page' : ($status === 403 ? 'Not allowed' : 'Something went wrong') ?></h1>
  <p><?= e($message) ?></p>
  <a class="btn btn-primary" href="<?= e(url('/')) ?>">Go home</a>
</div>
