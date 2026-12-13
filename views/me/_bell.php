<?php /** @var int $unread */ ?>
<a class="icon-btn only-phone" href="<?= e(url('/me/messages')) ?>" aria-label="Messages<?= $unread ? ', ' . (int) $unread . ' new' : '' ?>"><?= icon('bell', 22) ?><?php if ($unread): ?><span class="dot" aria-hidden="true"></span><?php endif; ?></a>
