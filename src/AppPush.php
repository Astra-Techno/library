<?php

declare(strict_types=1);

namespace Library;

/**
 * Reminders inside the phone app (AppifyWeb24 or a similar wrapper).
 *
 * Web push usually does not work inside an app wrapper, so the app hands the
 * page its own push token instead (see public/assets/app.js, LibraryApp.setPushToken).
 * The member's page sends that token here; the daily reminders then go to it
 * through the app's push service, next to web push for browser users.
 *
 * How a token becomes an alert depends on the app's push service. That part
 * is one function, set in config.php:
 *
 *   'app_push' => ['driver' => 'none'|'log'|'appifyweb24'|'custom', ...]
 *
 *  - none:   tokens are kept, nothing is sent (the default until the push service is plugged in)
 *  - log:    alerts are written to storage/logs/app-push.log, to try it out
 *  - appifyweb24: sent with AppifyWeb24's notify API (Firebase behind it). Inside an AppifyWeb24
 *            app the page tells the app who is signed in (window.SaaS.updateUserIdentity) and
 *            hands the same id here as its "token". Needs:
 *              'token'      the app token from AppifyWeb24 (X-App-Token), from an environment variable
 *              'user_field' the name of the notify API's field that sends to one user only.
 *            Without 'user_field' nothing is sent: the notify call without it reaches every
 *            phone with the app, and a member's due reminder must reach only that member.
 *  - custom: 'send' is called as send(string $token, string $platform, array $message): string,
 *            and answers 'ok', 'gone' (the app was removed: forget the token) or 'fail'
 */
final class AppPush
{
    public const PLATFORMS = ['android', 'ios', 'other'];

    public const APPIFY_ENDPOINT = 'https://appifyweb24.com/backend/index.php/v1/push/notify';

    /** A device is dropped after this many failed sends in a row. */
    private const MAX_FAILURES = 5;

    /** @var (\Closure(string, string, array<string, string>): string)|null */
    private ?\Closure $sender = null;

    /** @var (\Closure(string, array<int, string>, string): array{0: int, 1: string})|null */
    private ?\Closure $http = null;

    /**
     * @param array<string, mixed> $config the 'app_push' part of config.php
     * @param (\Closure(): string)|null $site the library's own https address, for links in alerts
     */
    public function __construct(private Db $db, private array $config = [], private ?\Closure $site = null)
    {
        $http = $config['http'] ?? null;
        if (is_callable($http)) {
            $this->http = \Closure::fromCallable($http);
        }
        $send = $config['send'] ?? null;
        if (is_callable($send)) {
            $this->sender = \Closure::fromCallable($send);
        }
    }

    public function driver(): string
    {
        if ($this->sender !== null) {
            return 'custom';
        }
        $d = (string) ($this->config['driver'] ?? 'none');
        return in_array($d, ['none', 'log', 'appifyweb24'], true) ? $d : 'none';
    }

    /** True when alerts in the app actually go somewhere. */
    public function enabled(): bool
    {
        return match ($this->driver()) {
            'none' => false,
            'appifyweb24' => $this->appifyToken() !== '' && $this->appifyUserField() !== '',
            default => true,
        };
    }

    private function appifyToken(): string
    {
        return trim((string) ($this->config['token'] ?? ''));
    }

    private function appifyUserField(): string
    {
        $f = trim((string) ($this->config['user_field'] ?? ''));
        return preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,40}$/', $f) ? $f : '';
    }

    /* ---------------------------------------------------------------- Devices */

    /** Remember the app on a member's phone. The same phone signing in as another member moves to that member. */
    public function register(int $memberId, string $token, string $platform = 'other'): void
    {
        $token = trim($token);
        if (!self::validToken($token)) {
            throw new RuleError('The app sent a reminder token we could not read. Please close the app and open it again.');
        }
        $platform = in_array($platform, self::PLATFORMS, true) ? $platform : 'other';
        $hash = hash('sha256', $token);
        $id = $this->db->value('SELECT id FROM app_devices WHERE token_hash = ?', [$hash]);
        if ($id) {
            $this->db->run('UPDATE app_devices SET member_id = ?, platform = ?, failures = 0 WHERE id = ?', [$memberId, $platform, $id]);
            return;
        }
        $this->db->insert('app_devices', [
            'member_id' => $memberId, 'token' => $token, 'token_hash' => $hash, 'platform' => $platform,
            'failures' => 0, 'created_at' => now(),
        ]);
    }

    public function unregister(int $memberId, string $token): void
    {
        $this->db->run('DELETE FROM app_devices WHERE member_id = ? AND token_hash = ?', [$memberId, hash('sha256', trim($token))]);
    }

    /** How many phones with the app get this member's reminders. */
    public function count(int $memberId): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM app_devices WHERE member_id = ?', [$memberId]);
    }

    /** Push tokens from FCM, APNs, OneSignal and the like: plain characters, no spaces. */
    public static function validToken(string $token): bool
    {
        return strlen($token) >= 8 && strlen($token) <= 4096 && preg_match('/^[A-Za-z0-9:_\-.\/+=]+$/', $token) === 1;
    }

    /* ---------------------------------------------------------------- Sending */

    /**
     * Send one message to every phone where the member has the app.
     * @param array{title: string, body: string, url?: string, tag?: string} $message
     * @return int phones it was handed to
     */
    public function toMember(int $memberId, array $message): int
    {
        if (!$this->enabled()) {
            return 0;
        }
        $message = array_map('strval', $message);
        $sent = 0;
        foreach ($this->db->all('SELECT * FROM app_devices WHERE member_id = ? ORDER BY id', [$memberId]) as $d) {
            try {
                $result = $this->send((string) $d['token'], (string) $d['platform'], $message);
            } catch (\Throwable $e) {
                error_log('[library] app push: ' . $e->getMessage());
                $result = 'fail';
            }
            if ($result === 'error') {
                // The push service itself refused (wrong app token, service down): not this phone's fault.
                continue;
            }
            if ($result === 'ok') {
                $sent++;
                $this->db->run('UPDATE app_devices SET failures = 0, last_ok_at = ? WHERE id = ?', [now(), $d['id']]);
            } elseif ($result === 'gone' || (int) $d['failures'] + 1 >= self::MAX_FAILURES) {
                $this->db->run('DELETE FROM app_devices WHERE id = ?', [$d['id']]);
            } else {
                $this->db->run('UPDATE app_devices SET failures = failures + 1 WHERE id = ?', [$d['id']]);
            }
        }
        return $sent;
    }

    /** @param array<string, string> $message */
    private function send(string $token, string $platform, array $message): string
    {
        if ($this->sender !== null) {
            $r = ($this->sender)($token, $platform, $message);
            return in_array($r, ['ok', 'gone'], true) ? $r : 'fail';
        }
        if ($this->driver() === 'appifyweb24') {
            return $this->sendAppify($token, $message);
        }
        // log driver
        $dir = APP_ROOT . '/storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $line = sprintf("[%s] %s …%s %s: %s\n", now(), $platform, substr($token, -6), $message['title'] ?? '', $message['body'] ?? '');
        @file_put_contents($dir . '/app-push.log', $line, FILE_APPEND);
        return 'ok';
    }

    /**
     * AppifyWeb24's notify API: title and body required, url opens on tap.
     * $identity is the id the page gave window.SaaS.updateUserIdentity for this member.
     * @param array<string, string> $message
     */
    private function sendAppify(string $identity, array $message): string
    {
        $url = $message['url'] ?? '';
        if ($url !== '' && str_starts_with($url, '/')) {
            $site = $this->site !== null ? (string) ($this->site)() : '';
            $origin = preg_match('#^(https://[^/]+)#i', $site, $m) ? $m[1] : '';
            $url = $origin !== '' ? $origin . $url : '';
        }
        $payload = ['title' => $message['title'] ?? '', 'body' => $message['body'] ?? ''];
        if ($url !== '') {
            $payload['url'] = $url;
        }
        $payload[$this->appifyUserField()] = $identity;
        $body = (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $headers = ['Content-Type: application/json', 'X-App-Token: ' . $this->appifyToken()];
        $endpoint = (string) ($this->config['endpoint'] ?? self::APPIFY_ENDPOINT);

        [$status, $answer] = $this->http !== null ? ($this->http)($endpoint, $headers, $body) : self::post($endpoint, $headers, $body);
        if ($status >= 200 && $status < 300) {
            return 'ok';
        }
        error_log(sprintf('[library] AppifyWeb24 push answered %d: %s', $status, substr(preg_replace('/\s+/', ' ', $answer) ?? '', 0, 200)));
        return in_array($status, [404, 410], true) ? 'fail' : 'error';
    }

    /**
     * @param array<int, string> $headers
     * @return array{0: int, 1: string}
     */
    private static function post(string $url, array $headers, string $body): array
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 8,
            ]);
            $answer = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            return [$answer === false ? 0 : $status, is_string($answer) ? $answer : ''];
        }
        $ctx = stream_context_create(['http' => [
            'method' => 'POST', 'header' => implode("\r\n", $headers), 'content' => $body,
            'timeout' => 15, 'ignore_errors' => true,
        ]]);
        $answer = @file_get_contents($url, false, $ctx);
        $status = 0;
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
                $status = (int) $m[1];
            }
        }
        return [$status, is_string($answer) ? $answer : ''];
    }
}
