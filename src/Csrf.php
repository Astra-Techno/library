<?php

declare(strict_types=1);

namespace Library;

/** One token per session, sent with every form and every fetch() that changes data. */
final class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION['_csrf'];
    }

    public static function check(Request $request): bool
    {
        $sent = (string) ($request->post['_token'] ?? $request->headers['x-csrf-token'] ?? '');
        return $sent !== '' && hash_equals(self::token(), $sent);
    }
}
