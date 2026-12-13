<?php

/*
 * Config used by the Docker image (Railway and other container hosts).
 * Copied to config.php inside the image; settings come from environment variables.
 *   LIBRARY_DB_PATH  where the SQLite file lives, e.g. /data/library.sqlite on a volume
 *   LIBRARY_DEBUG    set to 1 to show PHP errors in the browser
 */

return [
    'db' => [
        'driver' => 'sqlite',
        'path' => getenv('LIBRARY_DB_PATH') ?: __DIR__ . '/storage/library.sqlite',
    ],
    'debug' => getenv('LIBRARY_DEBUG') === '1',
];
