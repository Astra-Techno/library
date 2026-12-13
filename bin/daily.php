<?php

declare(strict_types=1);

/*
 * Run once a day from cron (for example at 9 AM):
 *   0 9 * * * php /path/to/library/bin/daily.php
 * Queues "due tomorrow" reminders and late notices, then sends what is queued.
 * It also ends holds on books kept too long (the app does this on its own too).
 */

if (PHP_SAPI !== 'cli') {
    exit("Run this from the command line.\n");
}

require dirname(__DIR__) . '/src/bootstrap.php';

$app = new Library\App(library_config());
$app->lib()->tidyHolds();
$queued = $app->lib()->queueReminders();
$sent = $app->sms()->flush(500);
printf("Queued %d reminder(s), handled %d message(s) with the \"%s\" SMS driver.\n", $queued, $sent, $app->sms()->driver());
