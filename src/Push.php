<?php

declare(strict_types=1);

namespace Library;

/**
 * Web push: free alerts on members' phones, with no SMS or WhatsApp bill.
 *
 * The browser gives us an address at its push service (Google for Chrome and
 * Android, Apple for iPhone, Mozilla for Firefox, Microsoft for Edge) and two
 * keys. We encrypt each message for that phone (RFC 8291, aes128gcm) and sign
 * the request with the library's own key (VAPID, RFC 8292), so the push
 * service knows who sent it. Everything uses PHP's openssl, no packages.
 *
 * The library's key pair is made on first use and kept in the settings table.
 */
final class Push
{
    /** How long a push service keeps a message for a phone that is switched off. */
    public const TTL = 2 * 24 * 3600;

    /** Push services we send to. Keeps the server from posting to any address a browser hands in. */
    public const HOSTS = ['googleapis.com', 'push.services.mozilla.com', 'push.apple.com', 'notify.windows.com'];

    /** A subscription is dropped after this many failed sends in a row. */
    private const MAX_FAILURES = 5;

    /** @var array{private: string, public: string}|null */
    private ?array $keys = null;

    /** @var \Closure(string, array<string, string>, string): int */
    private \Closure $transport;

    /**
     * @param array<string, mixed> $config 'subject' (mailto: or https: address for push services), 'hosts'
     * @param callable(string $url, array<string, string> $headers, string $body): int|null $transport for tests
     */
    public function __construct(private Db $db, private Settings $settings, private array $config = [], ?callable $transport = null)
    {
        $this->transport = $transport !== null ? \Closure::fromCallable($transport) : \Closure::fromCallable([self::class, 'httpPost']);
    }

    /** True when this PHP can sign and encrypt push messages. */
    public static function available(): bool
    {
        return function_exists('openssl_pkey_derive') && in_array('aes-128-gcm', openssl_get_cipher_methods(), true);
    }

    /* ---------------------------------------------------------- Subscriptions */

    /**
     * Remember a phone that turned reminders on. The same phone signing in as
     * another member moves to that member.
     */
    public function subscribe(int $memberId, string $endpoint, string $p256dh, string $auth, string $device = ''): void
    {
        $endpoint = trim($endpoint);
        if (!$this->allowedEndpoint($endpoint)) {
            throw new RuleError('This browser\'s reminder service is not one we can send to.');
        }
        $key = self::b64d($p256dh);
        $secret = self::b64d($auth);
        if (strlen($key) !== 65 || $key[0] !== "\x04" || strlen($secret) !== 16) {
            throw new RuleError('The browser sent reminder keys we could not read. Please try again.');
        }
        $hash = hash('sha256', $endpoint);
        $row = [
            'member_id' => $memberId,
            'endpoint' => $endpoint,
            'p256dh' => self::b64u($key),
            'auth' => self::b64u($secret),
            'device' => mb_substr($device, 0, 120),
            'failures' => 0,
        ];
        $id = $this->db->value('SELECT id FROM push_subscriptions WHERE endpoint_hash = ?', [$hash]);
        if ($id) {
            $sets = implode(', ', array_map(static fn ($c) => "$c = ?", array_keys($row)));
            $this->db->run("UPDATE push_subscriptions SET $sets WHERE id = ?", [...array_values($row), $id]);
            return;
        }
        $this->db->insert('push_subscriptions', $row + ['endpoint_hash' => $hash, 'created_at' => now()]);
    }

    public function unsubscribe(int $memberId, string $endpoint): void
    {
        $this->db->run('DELETE FROM push_subscriptions WHERE member_id = ? AND endpoint_hash = ?', [$memberId, hash('sha256', trim($endpoint))]);
    }

    /** How many phones get this member's reminders. */
    public function count(int $memberId): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM push_subscriptions WHERE member_id = ?', [$memberId]);
    }

    public function allowedEndpoint(string $endpoint): bool
    {
        if (strlen($endpoint) > 1000 || !str_starts_with($endpoint, 'https://')) {
            return false;
        }
        $host = strtolower((string) parse_url($endpoint, PHP_URL_HOST));
        if ($host === '' || parse_url($endpoint, PHP_URL_PORT) !== null || parse_url($endpoint, PHP_URL_USER) !== null) {
            return false;
        }
        foreach ((array) ($this->config['hosts'] ?? self::HOSTS) as $allowed) {
            $allowed = strtolower((string) $allowed);
            if ($host === $allowed || str_ends_with($host, '.' . $allowed)) {
                return true;
            }
        }
        return false;
    }

    /* ---------------------------------------------------------------- Sending */

    /**
     * Send one message to every phone of a member.
     * @param array{title: string, body: string, url?: string, tag?: string} $message
     * @return int phones the push service accepted it for
     */
    public function toMember(int $memberId, array $message): int
    {
        $sent = 0;
        $payload = (string) json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        foreach ($this->db->all('SELECT * FROM push_subscriptions WHERE member_id = ? ORDER BY id', [$memberId]) as $sub) {
            $status = $this->send($sub, $payload);
            if ($status >= 200 && $status < 300) {
                $sent++;
                $this->db->run('UPDATE push_subscriptions SET failures = 0, last_ok_at = ? WHERE id = ?', [now(), $sub['id']]);
            } elseif ($status === 404 || $status === 410 || (int) $sub['failures'] + 1 >= self::MAX_FAILURES) {
                // The phone turned reminders off, the app was removed, or it keeps failing.
                $this->db->run('DELETE FROM push_subscriptions WHERE id = ?', [$sub['id']]);
            } else {
                $this->db->run('UPDATE push_subscriptions SET failures = failures + 1 WHERE id = ?', [$sub['id']]);
            }
        }
        return $sent;
    }

    /**
     * Encrypt and post one message. Returns the push service's HTTP status (0 when unreachable).
     * @param array<string, mixed> $sub a push_subscriptions row
     */
    public function send(array $sub, string $payload): int
    {
        $endpoint = (string) $sub['endpoint'];
        if (!$this->allowedEndpoint($endpoint)) {
            return 410;
        }
        try {
            $body = self::encrypt($payload, self::b64d((string) $sub['p256dh']), self::b64d((string) $sub['auth']));
            $headers = [
                'Authorization' => $this->vapidHeader($endpoint),
                'Content-Type' => 'application/octet-stream',
                'Content-Encoding' => 'aes128gcm',
                'TTL' => (string) self::TTL,
                'Urgency' => 'normal',
            ];
        } catch (\Throwable $e) {
            error_log('[library] push: ' . $e->getMessage());
            return 0;
        }
        return ($this->transport)($endpoint, $headers, $body);
    }

    /* ------------------------------------------------------------------ VAPID */

    /** The public half of the library's key, as the browser needs it (base64url, 65 bytes). */
    public function publicKey(): string
    {
        return self::b64u($this->keys()['public']);
    }

    /** "vapid t=<signed token>, k=<public key>" for one push service. */
    public function vapidHeader(string $endpoint, ?int $now = null): string
    {
        $p = parse_url($endpoint);
        $aud = $p['scheme'] . '://' . $p['host'];
        $claims = ['aud' => $aud, 'exp' => ($now ?? time()) + 12 * 3600, 'sub' => $this->subject()];
        $data = self::b64u('{"typ":"JWT","alg":"ES256"}') . '.' . self::b64u((string) json_encode($claims, JSON_UNESCAPED_SLASHES));
        $key = openssl_pkey_get_private($this->keys()['private']);
        if ($key === false || !openssl_sign($data, $der, $key, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Could not sign the push request.');
        }
        return 'vapid t=' . $data . '.' . self::b64u(self::derToRaw($der)) . ', k=' . $this->publicKey();
    }

    /**
     * Who runs this server, for the push services: a mailto: or https: address.
     * From config ('subject'), else the address the app was opened at.
     */
    public function subject(): string
    {
        $s = trim((string) ($this->config['subject'] ?? ''));
        if ($s !== '' && (str_starts_with($s, 'mailto:') || str_starts_with($s, 'https://'))) {
            return $s;
        }
        $site = $this->settings->get('site_url');
        if (str_starts_with($site, 'https://')) {
            return $site;
        }
        return 'mailto:library@example.com';
    }

    /** @return array{private: string, public: string} PEM private key and the raw 65-byte public key */
    private function keys(): array
    {
        if ($this->keys !== null) {
            return $this->keys;
        }
        $pem = $this->settings->get('vapid_private');
        $pub = self::b64d($this->settings->get('vapid_public'));
        if ($pem === '' || strlen($pub) !== 65) {
            [$pem, $pub] = self::newKeyPair();
            $this->settings->set('vapid_private', $pem);
            $this->settings->set('vapid_public', self::b64u($pub));
        }
        return $this->keys = ['private' => $pem, 'public' => $pub];
    }

    /** @return array{0: string, 1: string} a fresh P-256 key: PEM private key, raw public key */
    public static function newKeyPair(): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        if ($key === false || !openssl_pkey_export($key, $pem)) {
            throw new \RuntimeException('Could not make a key pair: ' . (string) openssl_error_string());
        }
        return [$pem, self::rawPublic($key)];
    }

    /* ------------------------------------------------------------- Encryption */

    /**
     * Encrypt a message for one browser (RFC 8291 with RFC 8188 aes128gcm, one record).
     *
     * @param string      $uaPublic   the browser's key (p256dh), 65 raw bytes
     * @param string      $authSecret the browser's auth secret, 16 raw bytes
     * @param string|null $serverPem  our one-off key; a fresh one each time unless a test passes one
     * @param string|null $salt       16 random bytes unless a test passes them
     */
    public static function encrypt(string $payload, string $uaPublic, string $authSecret, ?string $serverPem = null, ?string $salt = null): string
    {
        if (strlen($payload) > 3000) {
            throw new \LengthException('Push message too long.');
        }
        $server = $serverPem !== null ? openssl_pkey_get_private($serverPem) : openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        if ($server === false) {
            throw new \RuntimeException('Could not make the message key.');
        }
        $asPublic = self::rawPublic($server);
        $peer = openssl_pkey_get_public(self::publicPem($uaPublic));
        $shared = $peer === false ? false : openssl_pkey_derive($peer, $server, 32);
        if ($shared === false) {
            throw new \RuntimeException('Could not agree a key with the browser.');
        }
        $salt ??= random_bytes(16);

        $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\x00" . $uaPublic . $asPublic, $authSecret);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\x00", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\x00", $salt);

        $tag = '';
        $cipher = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($cipher === false) {
            throw new \RuntimeException('Could not encrypt the message.');
        }
        // Header: salt, record size, key id length, key id (our one-off public key).
        return $salt . pack('N', 4096) . chr(65) . $asPublic . $cipher . $tag;
    }

    /** The raw uncompressed public point (0x04 || x || y) of an EC key. */
    private static function rawPublic(\OpenSSLAsymmetricKey $key): string
    {
        $d = openssl_pkey_get_details($key);
        if (!$d || empty($d['ec']['x']) || empty($d['ec']['y'])) {
            throw new \RuntimeException('Not an EC key.');
        }
        return "\x04" . str_pad($d['ec']['x'], 32, "\x00", STR_PAD_LEFT) . str_pad($d['ec']['y'], 32, "\x00", STR_PAD_LEFT);
    }

    /** A raw P-256 public point as a PEM public key, so openssl can use it. */
    public static function publicPem(string $raw): string
    {
        if (strlen($raw) !== 65 || $raw[0] !== "\x04") {
            throw new \InvalidArgumentException('Bad public key.');
        }
        $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $raw;
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    /** openssl's DER ECDSA signature to the 64-byte r||s form JWT uses. */
    public static function derToRaw(string $der): string
    {
        $pos = 2; // SEQUENCE, length (always short for P-256)
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            if (($der[$pos] ?? '') !== "\x02") {
                throw new \RuntimeException('Bad signature.');
            }
            $len = ord($der[$pos + 1]);
            $int = ltrim(substr($der, $pos + 2, $len), "\x00");
            $out .= str_pad($int, 32, "\x00", STR_PAD_LEFT);
            $pos += 2 + $len;
        }
        return $out;
    }

    public static function b64u(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function b64d(string $text): string
    {
        $d = base64_decode(strtr(trim($text), '-_', '+/'), true);
        return $d === false ? '' : $d;
    }

    /* -------------------------------------------------------------- Transport */

    /** @param array<string, string> $headers */
    private static function httpPost(string $url, array $headers, string $body): int
    {
        $lines = '';
        foreach ($headers + ['Content-Length' => (string) strlen($body)] as $k => $v) {
            $lines .= "$k: $v\r\n";
        }
        $ctx = stream_context_create([
            'http' => ['method' => 'POST', 'header' => $lines, 'content' => $body, 'timeout' => 10, 'ignore_errors' => true, 'follow_location' => 0],
        ]);
        $res = @file_get_contents($url, false, $ctx);
        $head = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : ($http_response_header ?? []);
        $status = 0;
        foreach ($head as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string) $line, $m)) {
                $status = (int) $m[1];
            }
        }
        if ($status >= 400) {
            error_log(sprintf('[library] push to %s: HTTP %d %s', parse_url($url, PHP_URL_HOST), $status, substr((string) $res, 0, 200)));
        }
        return $status;
    }
}
