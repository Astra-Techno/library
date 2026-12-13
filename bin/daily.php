<?php

declare(strict_types=1);

/*
 * Run once a day from cron (for example at 9 AM):
 *   0 9 * * * php /path/to/library/bin/daily.php
 * Sends "due tomorrow" and late alerts to members' phones (free web push),
 * queues the same reminders as SMS, then sends what is queued.
 * It also ends holds on books kept too long (the app does this on its own too).
 *
 * With --if-due it does nothing unless it is past the daily hour (9 AM, or
 * LIBRARY_DAILY_HOUR) and it has not run yet today. The Docker image calls it
 * like that every few minutes, so no cron service is needed on Railway.
 * Running it twice on one day is safe: nothing is sent twice.
 */

if (PHP_SAPI !== 'cli') {
    exit("Run this from the command line.\n");
}

require dirname(__DIR__) . '/src/bootstrap.php';

$config = library_config();
$app = new Library\App($config);
$settings = $app->settings();

if (in_array('--if-due', $argv, true)) {
    $hour = (int) ($config['daily_hour'] ?? 9);
    if (!$settings->isSetUp() || (int) date('G') < $hour || $settings->get('daily_ran_on') === today()) {
        exit(0);
    }
}
if (!$settings->isSetUp()) {
    exit("The library is not set up yet. Open it in a browser and finish the setup screen first.\n");
}
$app->lib()->tidyHolds();
$pushed = $app->lib()->pushReminders();
$queued = $app->lib()->queueReminders();
$sent = $app->sms()->flush(500);
$settings->set('daily_ran_on', today());
printf(
    "[%s] Phone alerts reached %d member(s). Queued %d SMS reminder(s), handled %d message(s) with the \"%s\" SMS driver.\n",
    now(), $pushed, $queued, $sent, $app->sms()->driver()
);
