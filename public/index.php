<?php

declare(strict_types=1);

/* Every request comes through this file (see .htaccess). */

// With PHP's built-in server (php -S), let it serve real files like CSS and JS.
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if ($file !== __DIR__ . '/' && is_file($file)) {
        return false;
    }
}

require dirname(__DIR__) . '/src/bootstrap.php';

use Library\App;
use Library\Request;

$config = library_config();

if (!empty($config['debug'])) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
}

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

session_name('library_session');
session_set_cookie_params([
    'lifetime' => 60 * 60 * 24 * 30, // stay signed in on the desk for 30 days
    'path' => '/',
    'secure' => $https,
    'httponly' => true,
    'samesite' => 'Lax',
]);
ini_set('session.gc_maxlifetime', (string) (60 * 60 * 24 * 30));
ini_set('session.use_strict_mode', '1');
// Cover and profile pictures only need to know who is signed in. Reading the session
// without holding it lets a list of pictures load side by side instead of one at a time.
$readOnly = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
    && preg_match('#/(books/\d+/cover|members/\d+/photo|me/photo)$#', (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH));
session_start($readOnly ? ['read_and_close' => true] : []);

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; script-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
header('Permissions-Policy: camera=(self), microphone=(), geolocation=()');

// The app may live in a sub-folder, e.g. https://example.com/library/
// Set 'base_path' in config.php if the automatic guess is wrong.
$base = isset($config['base_path'])
    ? rtrim((string) $config['base_path'], '/')
    : rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'))), '/');

$app = new App($config, $base);
$app->handle(Request::fromGlobals($base))->send();
