<?php

declare(strict_types=1);

namespace Library;

/**
 * Knows when the library is open inside a phone app that wraps the website
 * (AppifyWeb24 or a similar website-to-app shell) rather than in a browser.
 *
 * Inside the app the pages hide what only makes sense in a browser (the
 * "Add to Home screen" hints, web push), and reminders go through the app's
 * own push service instead (see AppPush).
 *
 * The app is recognised by any of:
 *  - a word in the app's user agent, set in config.php ('app_shell' => ['ua' => [...]]);
 *    "AppifyWeb24" by default
 *  - the app opening the site at an address with ?app=1 (its start URL), which
 *    sets a cookie so every later page knows too; ?app=0 clears it
 */
final class AppShell
{
    public const COOKIE = 'library_app';

    /** Words looked for in the user agent when config.php names none. */
    public const DEFAULT_UA = ['AppifyWeb24'];

    private function __construct(public readonly bool $inApp, public readonly ?string $setCookie)
    {
    }

    /** @param array<string, mixed> $config the 'app_shell' part of config.php */
    public static function detect(Request $request, array $config = []): self
    {
        $flag = $request->query['app'] ?? null;
        if ($flag === '1' || $flag === '0') {
            return new self($flag === '1', $flag);
        }
        if (self::cookie($request) === '1') {
            return new self(true, null);
        }
        $ua = (string) ($request->headers['user-agent'] ?? '');
        $words = array_key_exists('ua', $config) ? (array) $config['ua'] : self::DEFAULT_UA;
        foreach ($words as $word) {
            $word = trim((string) $word);
            if ($word !== '' && stripos($ua, $word) !== false) {
                return new self(true, null);
            }
        }
        return new self(false, null);
    }

    /** The Set-Cookie header value that remembers (or forgets) the app, or null when nothing changes. */
    public function cookieHeader(bool $https): ?string
    {
        if ($this->setCookie === null) {
            return null;
        }
        $keep = $this->setCookie === '1';
        return self::COOKIE . '=' . ($keep ? '1' : '') . '; Path=/; Max-Age=' . ($keep ? 60 * 60 * 24 * 365 * 2 : 0)
            . '; SameSite=Lax' . ($https ? '; Secure' : '');
    }

    private static function cookie(Request $request): string
    {
        foreach (explode(';', (string) ($request->headers['cookie'] ?? '')) as $pair) {
            [$name, $value] = array_pad(explode('=', trim($pair), 2), 2, '');
            if ($name === self::COOKIE) {
                return $value;
            }
        }
        return '';
    }
}
