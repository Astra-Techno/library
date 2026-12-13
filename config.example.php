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

    'timezone' => 'Asia/Kolkata',

    // SMS for due dates, reminders and library cards.
    // "log" only writes messages to storage/logs/sms.log and the outbox table.
    // Plug a real gateway into src/Sms.php when you are ready.
    'sms' => [
        'driver' => 'log',
    ],

    // Show PHP errors in the browser. Keep false on a live site.
    'debug' => false,
];
