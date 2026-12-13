<?php

declare(strict_types=1);

/*
 * Adds sample books, members, loans and holds so every screen has something to show:
 *   php bin/seed.php
 * Run it after the first-time setup screen. It only adds: nothing already in the
 * library is changed or removed. It runs once; a second run does nothing.
 *
 * Sample members (made-up phone numbers 90000 00001 to 90000 00005):
 *   Asha Sample    9000000001  PIN 1111  two books out, one book on hold
 *   Bala Sample    9000000002  PIN 2222  one book late, one due tomorrow
 *   Chitra Sample  9000000003  PIN 3333  card runs out soon and asked to renew; a held book kept for her
 *   Deepak Sample  9000000004  PIN 4444  past loans and two books out
 *   Ezhil Sample   9000000005  no PIN    to try setting a PIN at the desk
 *
 * On Railway, set the variable SEED_SAMPLE_DATA=1 and deploy; deploy/start.sh runs this on start.
 */

if (PHP_SAPI !== 'cli') {
    exit("Run this from the command line.\n");
}

require dirname(__DIR__) . '/src/bootstrap.php';

echo Library\SampleData::add(new Library\App(library_config()), dirname(__DIR__) . '/sample') . "\n";
