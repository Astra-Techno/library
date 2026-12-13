<?php

declare(strict_types=1);

// Sends messages waiting in the outbox (lend receipts, new member cards).
// Run every few minutes from cron:
//   */5 * * * * php /path/to/library/bin/send-sms.php

if (PHP_SAPI !== 'cli') {
    exit("Run this from the command line.\n");
}

require dirname(__DIR__) . '/src/bootstrap.php';

$app = new Library\App(library_config());
printf("Handled %d message(s).\n", $app->sms()->flush(200));
