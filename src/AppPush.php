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
 *   'app_push' => ['driver' => 'none'|'log'|'custom', 'send' => callable]
 *
 *  - none:   tokens are kept, nothing is sent (the default until the push service is plugged in)
 *  - log:    alerts are written to storage/logs/app-push.log, to try it out
 *  - custom: 'send' is called as send(string $token, string $platform, array $message): string,
 *            and answers 'ok', 'gone' (the app was removed: forget the token) or 'fail'
 */
final class AppPush
{
    public const PLATFORMS = ['android', 'ios', 'other'];

    /** A device is dropped after this many failed sends in a row. */
    private const MAX_FAILURES = 5;

    /** @var (\Closure(string, string, array<string, string>): string)|null */
    private ?\Closure $sender = null;

    /** @param array<string, mixed> $config the 'app_push' part of config.php */
    public function __construct(private Db $db, private array $config = [])
    {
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
        return in_array($d, ['none', 'log'], true) ? $d : 'none';
    }

    /** True when alerts in the app actually go somewhere. */
    public function enabled(): bool
    {
        return $this->driver() !== 'none';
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
        // log driver
        $dir = APP_ROOT . '/storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $line = sprintf("[%s] %s …%s %s: %s\n", now(), $platform, substr($token, -6), $message['title'] ?? '', $message['body'] ?? '');
        @file_put_contents($dir . '/app-push.log', $line, FILE_APPEND);
        return 'ok';
    }
}
