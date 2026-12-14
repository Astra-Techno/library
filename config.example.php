<?php

/*
 * Copy this file to config.php and change what you need.
 * Without a config.php the app uses these defaults (SQLite in storage/).
 */

return [
    // Database. SQLite needs no setup. For MySQL, use the commented block instead.
    'db' => [
        'driver' => 'sqlite',
        'path' => __DIR__ . '/storage/library.sqlite',
    ],
    // 'db' => [
    //     'driver' => 'mysql',
    //     'host' => 'localhost',
    //     'port' => 3306,
    //     'name' => 'library',
    //     'user' => 'library',
    //     'pass' => 'change-me',
    // ],

    // Book cover pictures. Without this they go in a "covers" folder next to the
    // SQLite file (or storage/covers with MySQL). Keep it outside public/.
    // 'covers_path' => __DIR__ . '/storage/covers',

    // Member profile photos. Without this they go in a "photos" folder next to
    // the covers folder. Keep it outside public/.
    // 'photos_path' => __DIR__ . '/storage/photos',

    // The library's logo and the app icons made from it (Settings, Library look).
    // Without this they go in a "brand" folder next to the covers folder.
    // 'brand_path' => __DIR__ . '/storage/brand',

    'timezone' => 'Asia/Kolkata',

    // SMS for due dates, reminders and library cards.
    // "log" only writes messages to storage/logs/sms.log and the outbox table.
    // Plug a real gateway into src/Sms.php when you are ready.
    'sms' => [
        'driver' => 'log',
    ],

    // Free reminders on members' phones (web push). Nothing to sign up for.
    // 'subject' is how the push services (Google, Apple, Mozilla) can reach you
    // if something goes wrong: a mailto: or https: address. Without it the
    // app's own https address is used.
    'push' => [
        // 'subject' => 'mailto:you@example.com',
    ],

    // Inside a phone app made with AppifyWeb24 (or another app wrapper).
    // The site knows it is in the app when the app's user agent holds one of
    // these words, or when the app opens it at /?app=1.
    'app_shell' => [
        // 'ua' => ['AppifyWeb24'],
    ],

    // Reminders through the phone app's own push service, for members who use
    // the app. The app hands its token to window.LibraryApp.setPushToken().
    //   'driver' => 'none'  keep tokens, send nothing (until a sender is set)
    //   'driver' => 'log'   write to storage/logs/app-push.log, for testing
    //   'driver' => 'appifyweb24', 'token' => getenv('APPIFY_APP_TOKEN'), 'user_field' => '...'
    //       AppifyWeb24's notify API. Keep the token out of this file's copy in git.
    //       'user_field' is the API's field that sends to one user; without it
    //       nothing is sent, as the notify call would reach every phone with the app.
    //   'send' => function (string $token, string $platform, array $message): string
    //       send it with your push service; $message has title, body, url, tag;
    //       answer 'ok', 'gone' (app removed, token is dropped) or 'fail'.
    'app_push' => [
        'driver' => 'none',
    ],

    // Hour of the day (0 to 23) that bin/daily.php --if-due sends reminders.
    'daily_hour' => 9,

    // Show PHP errors in the browser. Keep false on a live site.
    'debug' => false,
];
