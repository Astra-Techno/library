<?php

/*
 * Config used by the Docker image (Railway and other container hosts).
 * Copied to config.php inside the image; settings come from environment variables.
 *   LIBRARY_DB_PATH  where the SQLite file lives, e.g. /data/library.sqlite on a volume
 *   LIBRARY_DEBUG    set to 1 to show PHP errors in the browser
 *   LIBRARY_PUSH_SUBJECT  optional: a mailto: or https: address the phone alert services can reach you at
 *   LIBRARY_DAILY_HOUR    optional: hour of the day (0 to 23) for the daily reminders, 9 by default
 *   LIBRARY_APP_UA        optional: words in the phone app's user agent, comma separated (AppifyWeb24 by default)
 *   LIBRARY_APP_PUSH      optional: none (default) or log, for reminders through the phone app's push service
 *   APPIFY_APP_TOKEN      the AppifyWeb24 app token (X-App-Token): app reminders go through AppifyWeb24 when set
 *   APPIFY_USER_FIELD     the AppifyWeb24 notify API's field that sends to one user (nothing is sent without it)
 */

return [
    'db' => [
        'driver' => 'sqlite',
        'path' => getenv('LIBRARY_DB_PATH') ?: __DIR__ . '/storage/library.sqlite',
    ],
    'debug' => getenv('LIBRARY_DEBUG') === '1',
    'push' => ['subject' => getenv('LIBRARY_PUSH_SUBJECT') ?: ''],
    'daily_hour' => (int) (getenv('LIBRARY_DAILY_HOUR') ?: 9),
    'app_shell' => ['ua' => array_values(array_filter(array_map('trim', explode(',', getenv('LIBRARY_APP_UA') ?: 'AppifyWeb24'))))],
    'app_push' => getenv('APPIFY_APP_TOKEN')
        ? ['driver' => 'appifyweb24', 'token' => getenv('APPIFY_APP_TOKEN'), 'user_field' => getenv('APPIFY_USER_FIELD') ?: '']
        : ['driver' => getenv('LIBRARY_APP_PUSH') ?: 'none'],
];
