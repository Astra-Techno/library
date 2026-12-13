<?php

declare(strict_types=1);

/*
 * Loads the app: class autoloader, helpers and configuration.
 * No Composer and no framework, so this file is the whole "boot" step.
 */

define('APP_ROOT', dirname(__DIR__));

spl_autoload_register(static function (string $class): void {
    $prefix = 'Library\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = APP_ROOT . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require APP_ROOT . '/src/helpers.php';
require APP_ROOT . '/src/Http.php'; // Request, Response, HttpError

/**
 * Reads config.php when present, otherwise the defaults in config.example.php,
 * so the app runs out of the box with SQLite.
 *
 * @return array<string, mixed>
 */
function library_config(): array
{
    $defaults = require APP_ROOT . '/config.example.php';
    $local = APP_ROOT . '/config.php';
    if (is_file($local)) {
        $custom = require $local;
        return array_replace_recursive($defaults, is_array($custom) ? $custom : []);
    }
    return $defaults;
}
