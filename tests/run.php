<?php

declare(strict_types=1);

/*
 * The app's tests. No PHPUnit needed:  php tests/run.php
 * Each test drives the real app (routes, controllers, rules, views) against a
 * fresh SQLite file, the same way a browser would.
 */

require dirname(__DIR__) . '/src/bootstrap.php';

use Library\App;
use Library\Request;
use Library\Response;

final class T
{
    public static int $pass = 0;
    public static array $fails = [];
    public static string $db = '';
    public static array $session = [];
    public static ?App $app = null;
    /** What the fake Open Library returns, by URL. */
    public static array $online = [];
    public static array $asked = [];
    /** Phone alerts the app posted, and what the fake push service answers, by URL. */
    public static array $pushed = [];
    public static array $pushStatus = [];
    /** The phone app's push service (AppifyWeb24 and similar): on or off, what it was handed, what it answers by token. */
    public static bool $appPush = false;
    public static array $appSent = [];
    public static array $appAnswer = [];
    /** 'app_push' config to boot with instead (the AppifyWeb24 sender), and what its notify API was sent. */
    public static ?array $appConfig = null;
    public static array $appifyCalls = [];
    public static int $appifyStatus = 200;

    public static function fresh(): void
    {
        if (self::$db && is_file(self::$db)) {
            foreach (glob(self::$db . '*') as $f) {
                @unlink($f);
            }
        }
        self::$db = sys_get_temp_dir() . '/library-test-' . getmypid() . '.sqlite';
        foreach (array_merge(glob(self::covers() . '/*') ?: [], glob(self::photos() . '/*') ?: [], glob(self::brandDir() . '/*') ?: []) as $f) {
            @unlink($f);
        }
        self::$session = [];
        self::$online = [];
        self::$asked = [];
        self::$pushed = [];
        self::$pushStatus = [];
        self::$appPush = false;
        self::$appSent = [];
        self::$appAnswer = [];
        self::$appConfig = null;
        self::$appifyCalls = [];
        self::$appifyStatus = 200;
        self::boot();
    }

    public static function boot(): App
    {
        $_SESSION = self::$session;
        self::$app = new App([
            'db' => ['driver' => 'sqlite', 'path' => self::$db], 'timezone' => 'Asia/Kolkata', 'sms' => ['driver' => 'test'], 'debug' => true,
            'covers_path' => self::covers(),
            'photos_path' => self::photos(),
            'brand_path' => self::brandDir(),
            'cover_download' => static function (string $url): ?string {
                self::$asked[] = $url;
                return self::$online[$url] ?? null;
            },
            'push_transport' => static function (string $url, array $headers, string $body): int {
                self::$pushed[] = ['url' => $url, 'headers' => $headers, 'body' => $body];
                return self::$pushStatus[$url] ?? 201;
            },
            'app_push' => self::$appConfig !== null ? self::$appConfig + ['http' => static function (string $url, array $headers, string $body): array {
                self::$appifyCalls[] = ['url' => $url, 'headers' => $headers, 'body' => json_decode($body, true)];
                return [self::$appifyStatus, '{"success":' . (self::$appifyStatus < 300 ? 'true' : 'false') . '}'];
            }] : (self::$appPush ? ['send' => static function (string $token, string $platform, array $message): string {
                self::$appSent[] = ['token' => $token, 'platform' => $platform] + $message;
                return self::$appAnswer[$token] ?? 'ok';
            }] : []),
        ]);
        return self::$app;
    }

    public static function covers(): string
    {
        return sys_get_temp_dir() . '/library-test-covers-' . getmypid();
    }

    public static function brandDir(): string
    {
        return sys_get_temp_dir() . '/library-test-brand-' . getmypid();
    }

    public static function photos(): string
    {
        return sys_get_temp_dir() . '/library-test-photos-' . getmypid();
    }

    /** A real picture, as a phone would upload it. */
    public static function photo(int $w = 1200, int $h = 1600, string $type = 'jpg'): array
    {
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, (int) imagecolorallocate($img, 200, 40, 60));
        $tmp = tempnam(sys_get_temp_dir(), 'cov');
        $type === 'png' ? imagepng($img, $tmp) : imagejpeg($img, $tmp, 90);
        return ['name' => 'IMG_0001.' . $type, 'type' => 'image/' . $type, 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => filesize($tmp)];
    }

    public static function upload(string $path, array $data, array $files): Response
    {
        return self::req('POST', $path, $data, [], $files);
    }

    /** One request in a fresh app instance, carrying the session like a browser cookie. */
    public static function req(string $method, string $path, array $data = [], array $headers = [], array $files = []): Response
    {
        $app = self::boot();
        $query = [];
        if (str_contains($path, '?')) {
            [$path, $qs] = explode('?', $path, 2);
            parse_str($qs, $query);
        }
        if ($method === 'POST' && !array_key_exists('_token', $data)) {
            $data['_token'] = \Library\Csrf::token();
        }
        $res = $app->handle(new Request($method, $path, $method === 'GET' ? $query + $data : $query, $method === 'POST' ? $data : [], $headers, $files));
        self::$session = $_SESSION;
        return $res;
    }

    public static function json(string $path, array $data = []): array
    {
        $res = self::req('POST', $path, $data, ['accept' => 'application/json']);
        return ['status' => $res->status] + (json_decode($res->body, true) ?: []);
    }

    public static function ok(bool $cond, string $what): void
    {
        if ($cond) {
            self::$pass++;
        } else {
            $t = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0];
            self::$fails[] = $what . ' (line ' . $t['line'] . ')';
        }
    }

    public static function eq(mixed $want, mixed $got, string $what): void
    {
        self::ok($want === $got, $what . ' — wanted ' . var_export($want, true) . ', got ' . var_export($got, true));
    }

    public static function app(): App
    {
        return self::boot();
    }

    public static function lib(): \Library\Library
    {
        return self::boot()->lib();
    }

    public static function db(): \Library\Db
    {
        return self::boot()->db();
    }
}

function setup_library(): void
{
    T::fresh();
    T::req('POST', '/setup', ['library_name' => 'Sivakasi Public Library', 'name' => 'Asha Admin', 'phone' => '9876543210', 'pin' => '2468', 'pin_confirm' => '2468']);
}

function sign_in(string $phone, string $pin): Response
{
    T::$session = [];
    return T::req('POST', '/login', ['phone' => $phone, 'pin' => $pin]);
}

function member_sign_in(string $login, string $pin): Response
{
    T::$session = [];
    return T::req('POST', '/login', ['as' => 'member', 'phone' => $login, 'pin' => $pin]);
}

/** A library with an admin, one member with a PIN (Meena, 1234) and one book. @return array{0: int, 1: int} */
function member_library(): array
{
    setup_library();
    $lib = T::lib();
    $m = $lib->saveMember(['name' => 'Meena Kumari', 'phone' => '9840011111', 'pin' => '1234']);
    $b = $lib->saveBook(['title' => 'Ponniyin Selvan', 'author' => 'Kalki']);
    return [$m, $b];
}

/* ---------------------------------------------------- Phone alerts (web push) */

/** A phone's push keys, as a browser makes them. @return array{private: string, public: string, auth: string} */
function fake_phone(): array
{
    [$pem, $pub] = \Library\Push::newKeyPair();
    return ['private' => $pem, 'public' => $pub, 'auth' => random_bytes(16)];
}

/** Turn reminders on for a fake phone, as the member's browser would. */
function subscribe_phone(array $phone, string $endpoint): array
{
    return T::json('/me/push', [
        'endpoint' => $endpoint,
        'p256dh' => \Library\Push::b64u($phone['public']),
        'auth' => \Library\Push::b64u($phone['auth']),
        'device' => 'Android phone',
    ]);
}

/** What the phone reads: decrypt an aes128gcm body with the phone's own key (RFC 8291). */
function phone_reads(array $phone, string $body): ?array
{
    $salt = substr($body, 0, 16);
    $idlen = ord($body[20]);
    $asPublic = substr($body, 21, $idlen);
    $data = substr($body, 21 + $idlen);
    $shared = openssl_pkey_derive(openssl_pkey_get_public(\Library\Push::publicPem($asPublic)), openssl_pkey_get_private($phone['private']), 32);
    $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\x00" . $phone['public'] . $asPublic, $phone['auth']);
    $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\x00", $salt);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\x00", $salt);
    $plain = openssl_decrypt(substr($data, 0, -16), 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, substr($data, -16));
    if ($plain === false || substr($plain, -1) !== "\x02") {
        return null;
    }
    return json_decode(substr($plain, 0, -1), true);
}

/** An EC private key in PEM from its raw parts, for the RFC example. */
function ec_private_pem(string $d, string $pub): string
{
    $der = hex2bin('30770201010420') . $d . hex2bin('a00a06082a8648ce3d030107a144034200') . $pub;
    return "-----BEGIN EC PRIVATE KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END EC PRIVATE KEY-----\n";
}

/** JWT r||s back to DER, so openssl can check the signature. */
function raw_sig_to_der(string $raw): string
{
    $int = static function (string $b): string {
        $b = ltrim($b, "\x00");
        if ($b === '' || ord($b[0]) & 0x80) {
            $b = "\x00" . $b;
        }
        return "\x02" . chr(strlen($b)) . $b;
    };
    $seq = $int(substr($raw, 0, 32)) . $int(substr($raw, 32));
    return "\x30" . chr(strlen($seq)) . $seq;
}

const FCM = 'https://fcm.googleapis.com/fcm/send/';

$tests = [];

$tests['first visit goes to setup, setup creates the admin and signs in'] = function () {
    T::fresh();
    $r = T::req('GET', '/');
    T::eq(303, $r->status, 'redirect');
    T::eq('/setup', $r->headers['Location'] ?? '', 'to setup');
    $r = T::req('GET', '/setup');
    T::ok(str_contains($r->body, 'name="library_name"'), 'setup form shows');
    $r = T::req('POST', '/setup', ['library_name' => 'Test', 'name' => 'A', 'phone' => '9876543210', 'pin' => '1234', 'pin_confirm' => '4321']);
    T::ok(str_contains($r->body, 'two PINs are different'), 'mismatched PIN rejected');
    $r = T::req('POST', '/setup', ['library_name' => 'Test Lib', 'name' => 'Asha', 'phone' => '9876543210', 'pin' => '1234', 'pin_confirm' => '1234']);
    T::eq(303, $r->status, 'setup done');
    $r = T::req('GET', '/');
    T::eq(200, $r->status, 'home opens');
    T::ok(str_contains($r->body, 'Test Lib'), 'library name shown');
    T::eq(303, T::req('GET', '/setup')->status, 'setup cannot run twice');
};

$tests['sign in, wrong PIN, lock after five tries, sign out'] = function () {
    setup_library();
    T::$session = [];
    T::eq(303, T::req('GET', '/books')->status, 'signed out user is sent to sign in');
    T::eq(422, sign_in('9876543210', '1111')->status, 'wrong PIN');
    T::eq(303, sign_in('+91 98765 43210', '2468')->status, 'right PIN with +91 works');
    T::eq(200, T::req('GET', '/books')->status, 'books open after sign in');
    T::eq(303, T::req('POST', '/logout')->status, 'sign out');
    T::eq(303, T::req('GET', '/books')->status, 'signed out again');
    for ($i = 0; $i < 5; $i++) {
        $r = sign_in('9876543210', '0000');
    }
    T::ok(str_contains($r->body, 'Too many wrong PINs'), 'locked after 5');
    T::ok(str_contains(sign_in('9876543210', '2468')->body, 'Too many wrong PINs'), 'even the right PIN waits while locked');
};

$tests['forms without the security token are refused'] = function () {
    setup_library();
    $r = T::req('POST', '/books', ['_token' => 'nope', 'title' => 'X']);
    T::eq(303, $r->status, 'redirected back');
    T::eq(0, (int) T::db()->value('SELECT COUNT(*) FROM books'), 'nothing saved');
    $j = T::json('/books', ['_token' => 'bad', 'title' => 'X']);
    T::eq(419, $j['status'], 'JSON says 419');
};

$tests['add, edit, find and remove books'] = function () {
    setup_library();
    $r = T::req('POST', '/books', ['title' => '', 'author' => 'Nobody']);
    T::eq(0, (int) T::db()->value('SELECT COUNT(*) FROM books'), 'title is required');
    T::req('POST', '/books', ['title' => 'Ponniyin Selvan', 'author' => 'Kalki', 'shelf' => 'T-2', 'barcode' => '9788183681234']);
    $r = T::req('POST', '/books', ['title' => 'Duplicate', 'barcode' => '9788183681234']);
    T::eq(1, (int) T::db()->value('SELECT COUNT(*) FROM books'), 'barcode must be unique');
    $r = T::req('POST', '/books', ['title' => 'Wings of Fire', 'author' => 'A. P. J. Abdul Kalam', 'then' => 'another']);
    T::eq('/books/new', $r->headers['Location'] ?? '', 'save and add another');
    $id = (int) T::db()->value("SELECT id FROM books WHERE title = 'Ponniyin Selvan'");
    T::req('POST', "/books/$id", ['title' => 'Ponniyin Selvan (Part 1)', 'author' => 'Kalki', 'barcode' => '9788183681234']);
    T::eq('Ponniyin Selvan (Part 1)', T::lib()->book($id)['title'], 'edit saved');
    $r = T::req('GET', '/books?q=selvan');
    T::ok(str_contains($r->body, 'Ponniyin Selvan (Part 1)') && !str_contains($r->body, 'Wings of Fire'), 'search filters');
    $r = T::req('GET', '/books?q=100%25');
    T::eq(200, $r->status, 'search with % is safe');
    $r = T::req('GET', '/search?q=9788183681234');
    T::eq("/books/$id", $r->headers['Location'] ?? '', 'exact barcode opens the book');
    T::eq(200, T::req('GET', "/books/$id")->status, 'details page');
    T::eq(200, T::req('GET', "/books/$id/edit")->status, 'edit page');
    T::eq(404, T::req('GET', '/books/99999')->status, 'missing book is 404');
    T::req('POST', "/books/$id/delete");
    T::eq(null, T::lib()->book($id), 'book removed');
};

$tests['add members, card numbers, phone check, renew and block'] = function () {
    setup_library();
    T::req('POST', '/members', ['name' => 'Karthik', 'phone' => '12345']);
    T::eq(0, (int) T::db()->value('SELECT COUNT(*) FROM members'), 'short phone rejected');
    $r = T::req('POST', '/members', ['name' => 'Karthik', 'phone' => '98400 12345', 'send_card' => '1']);
    $m = T::db()->one('SELECT * FROM members');
    T::eq('+919840012345', $m['phone'], '+91 added to a 10 digit number');
    T::eq('0001', $m['card_no'], 'first card number');
    T::ok(date('Y-m-d') < $m['valid_till'], 'card valid in future');
    T::eq(1, (int) T::db()->value("SELECT COUNT(*) FROM sms_outbox WHERE kind = 'card'"), 'card SMS queued');
    T::req('POST', '/members', ['name' => 'Meena', 'phone' => '9840012346', 'then' => 'lend']);
    T::eq('0002', T::db()->value("SELECT card_no FROM members WHERE name = 'Meena'"), 'next card number');
    $id = (int) $m['id'];
    T::db()->run('UPDATE members SET valid_till = ? WHERE id = ?', [date('Y-m-d', strtotime('-3 days')), $id]);
    T::eq('expired', T::lib()->memberStatus(T::lib()->member($id))['key'], 'expired card');
    T::req('POST', "/members/$id/renew");
    T::eq('active', T::lib()->memberStatus(T::lib()->member($id))['key'], 'renewed');
    T::req('POST', "/members/$id/block");
    T::eq('blocked', T::lib()->memberStatus(T::lib()->member($id))['key'], 'blocked');
    T::req('POST', "/members/$id/unblock");
    T::eq('active', T::lib()->memberStatus(T::lib()->member($id))['key'], 'unblocked');
    T::eq(200, T::req('GET', "/members/$id")->status, 'profile page');
    T::eq(200, T::req('GET', '/members?filter=expiring')->status, 'renew soon list');
    T::eq(200, T::req('GET', '/members/new')->status, 'add member page');
};

$tests['lending rules: limit, blocked, expired, already lent, dates'] = function () {
    setup_library();
    $lib = T::lib();
    $m = $lib->saveMember(['name' => 'Ravi', 'phone' => '9840000001']);
    $books = [];
    foreach (['A', 'B', 'C', 'D'] as $t) {
        $books[] = $lib->saveBook(['title' => "Book $t"]);
    }
    $j = T::json('/lend', ['member_id' => $m, 'book_id' => $books[0], 'due' => '7']);
    T::ok($j['ok'] ?? false, 'first lend works');
    T::ok(!empty($j['undo']), 'lend can be undone');
    T::eq(date('Y-m-d', strtotime('+7 days')), T::db()->value('SELECT due_on FROM loans WHERE id = ?', [$j['undo']]), 'due in a week');
    $j = T::json('/lend', ['member_id' => $m, 'book_id' => $books[0], 'due' => '7']);
    T::eq(422, $j['status'], 'same book cannot be lent twice');
    T::json('/lend', ['member_id' => $m, 'book_id' => $books[1], 'due' => '14']);
    T::json('/lend', ['member_id' => $m, 'book_id' => $books[2], 'due' => 'custom', 'due_date' => date('Y-m-d', strtotime('+3 days'))]);
    $j = T::json('/lend', ['member_id' => $m, 'book_id' => $books[3], 'due' => '7']);
    T::eq(422, $j['status'], 'limit of 3 books');
    T::ok(str_contains($j['message'] ?? '', '3'), 'limit message names the number');

    $m2 = $lib->saveMember(['name' => 'Divya', 'phone' => '9840000002']);
    $j = T::json('/lend', ['member_id' => $m2, 'book_id' => $books[3], 'due' => 'custom', 'due_date' => date('Y-m-d', strtotime('-1 day'))]);
    T::eq(422, $j['status'], 'past date refused');
    $j = T::json('/lend', ['member_id' => $m2, 'book_id' => $books[3], 'due' => 'custom', 'due_date' => date('Y-m-d', strtotime('+2 years'))]);
    T::eq(422, $j['status'], 'more than a year refused');
    T::boot()->lib()->setBlocked($m2, true);
    T::eq(422, T::json('/lend', ['member_id' => $m2, 'book_id' => $books[3], 'due' => '7'])['status'], 'blocked member refused');
    T::boot()->lib()->setBlocked($m2, false);
    T::db()->run('UPDATE members SET valid_till = ? WHERE id = ?', [date('Y-m-d', strtotime('-1 day')), $m2]);
    T::eq(422, T::json('/lend', ['member_id' => $m2, 'book_id' => $books[3], 'due' => '7'])['status'], 'expired card refused');

    // The lend page walks through the three steps.
    $r = T::req('GET', "/lend?member=$m2");
    T::ok(str_contains($r->body, 'Divya'), 'lend page shows the member');
    $r = T::req('GET', '/lend?bq=Book');
    T::ok(str_contains($r->body, 'Book D'), 'lend page finds books');
    T::eq(1, (int) T::db()->value("SELECT COUNT(*) FROM sms_outbox WHERE kind = 'lend' AND loan_id = (SELECT MIN(id) FROM loans)"), 'lend SMS queued');
};

$tests['return, extend, undo, late, reminders'] = function () {
    setup_library();
    $lib = T::lib();
    $m = $lib->saveMember(['name' => 'Ravi', 'phone' => '9840000001']);
    $b1 = $lib->saveBook(['title' => 'Late Book']);
    $b2 = $lib->saveBook(['title' => 'Due Tomorrow']);
    $b3 = $lib->saveBook(['title' => 'Undo Me']);
    $l1 = T::lib()->lend($m, $b1, date('Y-m-d', strtotime('+7 days')), null);
    T::db()->run('UPDATE loans SET due_on = ?, lent_at = ? WHERE id = ?', [date('Y-m-d', strtotime('-4 days')), date('Y-m-d H:i:s', strtotime('-20 days')), $l1]);
    $l2 = T::lib()->lend($m, $b2, date('Y-m-d', strtotime('+1 day')), null);

    $s = T::lib()->stats();
    T::eq(1, (int) $s['late'], 'one late book');
    $r = T::req('GET', '/late');
    T::ok(str_contains($r->body, 'Late Book') && !str_contains($r->body, 'Due Tomorrow'), 'late page lists the late one');
    T::ok(str_contains(T::req('GET', '/books?filter=late')->body, 'Late Book'), 'late filter');
    T::ok(str_contains(T::req('GET', '/books?filter=out')->body, 'Due Tomorrow'), 'take back list');

    T::eq(2, T::lib()->queueReminders(), 'reminder + late notice queued');
    T::eq(0, T::lib()->queueReminders(), 'not queued twice');
    T::ok(T::json("/loans/$l1/remind")['ok'] ?? false, 'manual late SMS');

    $j = T::json("/loans/$l2/extend");
    T::ok($j['ok'] ?? false, 'extend');
    T::eq(date('Y-m-d', strtotime('+8 days')), T::db()->value('SELECT due_on FROM loans WHERE id = ?', [$l2]), 'one more week from the due date');
    $j = T::json("/loans/$l1/extend");
    T::eq(date('Y-m-d', strtotime('+7 days')), T::db()->value('SELECT due_on FROM loans WHERE id = ?', [$l1]), 'late book extends from today');

    $j = T::json("/loans/$l1/return");
    T::ok($j['ok'] ?? false, 'return');
    T::ok(T::db()->value('SELECT returned_at FROM loans WHERE id = ?', [$l1]) !== null, 'marked returned');
    T::eq(422, T::json("/loans/$l1/return")['status'], 'cannot return twice');
    T::eq('shelf', \Library\Library::bookStatus(T::lib()->book($b1))['key'], 'book back on the shelf');

    $j = T::json('/lend', ['member_id' => $m, 'book_id' => $b3, 'due' => '7']);
    $u = (int) $j['undo'];
    T::ok(T::json("/loans/$u/undo")['ok'] ?? false, 'undo right after lending');
    T::eq(null, T::lib()->loan($u), 'loan gone');
    T::eq(0, (int) T::db()->value("SELECT COUNT(*) FROM sms_outbox WHERE loan_id = ? AND status = 'queued'", [$u]), 'its SMS cancelled');
    $l3 = T::lib()->lend($m, $b3, date('Y-m-d', strtotime('+7 days')), null);
    T::db()->run('UPDATE loans SET lent_at = ? WHERE id = ?', [date('Y-m-d H:i:s', strtotime('-10 minutes')), $l3]);
    T::eq(422, T::json("/loans/$l3/undo")['status'], 'undo only right after lending');

    // Without JavaScript the same actions redirect back with a message.
    $r = T::req('POST', "/loans/$l3/return", ['back' => '/members/' . $m]);
    T::eq('/members/' . $m, $r->headers['Location'] ?? '', 'plain form goes back');
    T::ok(str_contains(T::req('GET', '/members/' . $m)->body, 'toast'), 'message shown after redirect');
};

$tests['three late returns block a member'] = function () {
    setup_library();
    $lib = T::lib();
    $m = $lib->saveMember(['name' => 'Late Larry', 'phone' => '9840000009']);
    for ($i = 0; $i < 3; $i++) {
        $b = $lib->saveBook(['title' => "L$i"]);
        $l = $lib->lend($m, $b, date('Y-m-d', strtotime('+7 days')), null);
        T::db()->run('UPDATE loans SET due_on = ? WHERE id = ?', [date('Y-m-d', strtotime('-2 days')), $l]);
    }
    $member = T::lib()->member($m);
    T::eq('blocked', T::lib()->memberStatus($member)['key'], 'blocked by rule');
    T::ok(T::lib()->cannotBorrow($member) !== null, 'cannot borrow');
};

$tests['staff roles and library rules'] = function () {
    setup_library();
    T::req('POST', '/settings/staff', ['name' => 'Lakshmi', 'phone' => '9000000001', 'role' => 'librarian', 'pin' => '1357']);
    $lid = (int) T::db()->value("SELECT id FROM staff WHERE name = 'Lakshmi'");
    T::ok($lid > 0, 'librarian added');
    T::req('POST', '/settings/rules', ['books_per_member' => '5', 'loan_days' => '21', 'reminder_days_before' => '2', 'block_after_late' => '4', 'card_valid_months' => '24', 'library_name' => 'New Name']);
    T::eq('5', T::boot()->settings()->get('books_per_member'), 'rule saved');
    T::eq('New Name', T::boot()->settings()->get('library_name'), 'name saved');
    T::req('POST', '/settings/rules', ['books_per_member' => '999', 'loan_days' => '21', 'reminder_days_before' => '2', 'block_after_late' => '4', 'card_valid_months' => '24', 'library_name' => 'New Name']);
    T::eq('5', T::boot()->settings()->get('books_per_member'), 'silly value refused');
    $aid = (int) T::db()->value("SELECT id FROM staff WHERE role = 'admin'");
    T::req('POST', "/settings/staff/$aid/toggle");
    T::eq(1, (int) T::db()->value('SELECT active FROM staff WHERE id = ?', [$aid]), 'admin cannot switch themselves off');
    T::req('POST', "/settings/staff/$aid", ['name' => 'Asha Admin', 'phone' => '9876543210', 'role' => 'librarian']);
    T::eq('admin', T::db()->value('SELECT role FROM staff WHERE id = ?', [$aid]), 'last admin stays admin');

    sign_in('9000000001', '1357');
    T::eq(200, T::req('GET', '/settings')->status, 'librarian sees settings');
    T::eq(403, T::req('POST', '/settings/rules', ['books_per_member' => '1'])->status, 'librarian cannot change rules');
    T::eq('5', T::boot()->settings()->get('books_per_member'), 'rules unchanged');
    T::eq(403, T::req('GET', '/settings/staff/new')->status, 'librarian cannot add staff');
    $b = T::lib()->saveBook(['title' => 'Keep me']);
    T::eq(403, T::req('POST', "/books/$b/delete")->status, 'librarian cannot remove books');
    T::ok(T::lib()->book($b) !== null, 'book still there');
    T::req('POST', '/settings/pin', ['current_pin' => '1357', 'new_pin' => '8642', 'new_pin_confirm' => '8642']);
    T::eq(303, sign_in('9000000001', '8642')->status, 'new PIN works');

    sign_in('9876543210', '2468');
    T::req('POST', "/settings/staff/$lid/toggle");
    T::eq(422, sign_in('9000000001', '8642')->status, 'switched-off staff cannot sign in');
};

$tests['book cover pictures: upload, shrink, show, replace, remove'] = function () {
    setup_library();
    $r = T::upload('/books', ['title' => 'Thirukkural', 'author' => 'Thiruvalluvar'], ['cover' => T::photo(3000, 4000)]);
    T::eq(303, $r->status, 'book with photo saved');
    $book = T::db()->one('SELECT * FROM books');
    T::ok((bool) preg_match('/^[a-f0-9]{16}\.jpg$/', (string) $book['cover']), 'cover file name stored');
    $file = T::covers() . '/' . $book['cover'];
    T::ok(is_file($file), 'picture kept in the covers folder');
    [$w, $h] = getimagesize($file);
    T::ok(max($w, $h) <= 640 && $w === 480, 'big photo shrunk to 640px');
    T::ok(filesize($file) < 200 * 1024, 'stored picture is small');
    $id = (int) $book['id'];

    $list = T::req('GET', '/books')->body;
    T::ok(str_contains($list, 'src="/books/' . $id . '/cover?v='), 'list shows the picture');
    T::ok(str_contains(T::req('GET', "/books/$id")->body, 'cover-lg cover-img'), 'details show the big picture');
    T::ok(str_contains(T::req('GET', "/lend?book=$id")->body, 'cover-img'), 'lend page shows the picture');
    $img = T::req('GET', "/books/$id/cover");
    T::eq(200, $img->status, 'picture served');
    T::eq('image/jpeg', $img->headers['Content-Type'] ?? '', 'as a JPEG');
    T::ok(str_contains($img->headers['Cache-Control'] ?? '', 'immutable'), 'cached by the browser');
    T::eq(file_get_contents($file), $img->body, 'the right bytes');

    // Replace it: the old file goes.
    T::upload("/books/$id", ['title' => 'Thirukkural', 'author' => 'Thiruvalluvar'], ['cover' => T::photo(400, 600, 'png')]);
    $new = (string) T::db()->value('SELECT cover FROM books WHERE id = ?', [$id]);
    T::ok($new !== $book['cover'] && is_file(T::covers() . '/' . $new), 'new picture saved');
    T::ok(!is_file($file), 'old picture removed');

    // Not a picture: refused, and nothing changes.
    $bad = tempnam(sys_get_temp_dir(), 'bad');
    file_put_contents($bad, "<?php echo 'hi';");
    $r = T::upload("/books/$id", ['title' => 'Thirukkural'], ['cover' => ['name' => 'x.jpg', 'type' => 'image/jpeg', 'tmp_name' => $bad, 'error' => 0, 'size' => 16]]);
    T::ok(str_contains($r->body, 'Please choose a photo'), 'a file that is not a picture is refused');
    T::eq($new, (string) T::db()->value('SELECT cover FROM books WHERE id = ?', [$id]), 'picture unchanged');
    $r = T::upload('/books', ['title' => 'Bad photo book'], ['cover' => ['name' => 'x.jpg', 'type' => 'image/jpeg', 'tmp_name' => $bad, 'error' => 0, 'size' => 16]]);
    T::eq(0, (int) T::db()->value("SELECT COUNT(*) FROM books WHERE title = 'Bad photo book'"), 'no half-saved book');
    $r = T::upload('/books', ['title' => 'Huge'], ['cover' => ['name' => 'x.jpg', 'type' => 'image/jpeg', 'tmp_name' => '', 'error' => UPLOAD_ERR_INI_SIZE, 'size' => 0]]);
    T::ok(str_contains($r->body, 'too big'), 'too-big upload explained');

    // A duplicate barcode fails after the photo was read: the photo is not left behind.
    T::req('POST', '/books', ['title' => 'Other', 'barcode' => '111']);
    $before = count(glob(T::covers() . '/*'));
    T::upload('/books', ['title' => 'Dup', 'barcode' => '111'], ['cover' => T::photo(300, 400)]);
    T::eq($before, count(glob(T::covers() . '/*')), 'no stray picture when the book is not saved');

    // Remove it.
    T::req('POST', "/books/$id", ['title' => 'Thirukkural', 'remove_cover' => '1']);
    T::eq(null, T::db()->value('SELECT cover FROM books WHERE id = ?', [$id]), 'picture removed from the book');
    T::ok(!is_file(T::covers() . '/' . $new), 'file removed');
    T::eq(404, T::req('GET', "/books/$id/cover")->status, 'no picture, 404');
    T::ok(str_contains(T::req('GET', '/books')->body, 'tone-'), 'letters shown again');

    // Removing a book removes its picture.
    T::upload("/books/$id", ['title' => 'Thirukkural'], ['cover' => T::photo(300, 400)]);
    $last = (string) T::db()->value('SELECT cover FROM books WHERE id = ?', [$id]);
    T::req('POST', "/books/$id/delete");
    T::ok(!is_file(T::covers() . '/' . $last), 'picture removed with the book');

    // Pictures need a signed-in staff member.
    $id2 = T::lib()->saveBook(['title' => 'Private']);
    T::upload("/books/$id2", ['title' => 'Private'], ['cover' => T::photo(300, 400)]);
    T::$session = [];
    T::eq(303, T::req('GET', "/books/$id2/cover")->status, 'signed out: sent to sign in');
};

$tests['cover found online by ISBN'] = function () {
    setup_library();
    ob_start();
    imagejpeg(imagecreatetruecolor(300, 450));
    $jpeg = (string) ob_get_clean();
    T::$online['https://covers.openlibrary.org/b/isbn/9780143031031-L.jpg?default=false'] = $jpeg;

    $r = T::req('POST', '/books', ['title' => 'Wings of Fire', 'isbn' => '978-0-14-303103-1', 'find_cover' => '1']);
    $book = T::db()->one("SELECT * FROM books WHERE title = 'Wings of Fire'");
    T::ok(!empty($book['cover']), 'cover fetched when saving');
    T::ok(str_contains((string) (T::$session['flash']['text'] ?? ''), 'Found its cover online'), 'told it was found');

    T::req('POST', '/books', ['title' => 'Unknown', 'barcode' => '9789999999999', 'find_cover' => '1']);
    T::eq(null, T::db()->value("SELECT cover FROM books WHERE title = 'Unknown'"), 'nothing found, no cover, still saved');
    T::ok(in_array('https://covers.openlibrary.org/b/isbn/9789999999999-L.jpg?default=false', T::$asked, true), 'an ISBN barcode is used too');

    T::$asked = [];
    T::req('POST', '/books', ['title' => 'No look-up', 'isbn' => '9780143031031']);
    T::eq([], T::$asked, 'no look-up unless asked');
    T::req('POST', '/books', ['title' => 'No ISBN', 'barcode' => 'LIB-0042', 'find_cover' => '1']);
    T::eq([], T::$asked, 'no look-up without an ISBN');

    $id = (int) T::db()->value("SELECT id FROM books WHERE title = 'No look-up'");
    T::ok(str_contains(T::req('GET', "/books/$id")->body, 'Find the cover online'), 'details page offers the look-up');
    $j = T::json("/books/$id/cover/find");
    T::ok($j['ok'] ?? false, 'found from the details page');
    $id = (int) T::db()->value("SELECT id FROM books WHERE title = 'Unknown'");
    $j = T::json("/books/$id/cover/find");
    T::eq(422, $j['status'], 'not found is explained');
    T::ok(str_contains($j['message'] ?? '', 'No cover was found online'), 'with a clear message');
    T::eq(null, \Library\Covers::isbn('12345'), 'short numbers are not ISBNs');
    T::eq('080442957X', \Library\Covers::isbn('0-8044-2957-x'), 'ISBN-10 with X');
};

$tests['people join online and get a card straight away'] = function () {
    setup_library();
    T::$session = [];
    $r = T::req('GET', '/join');
    T::eq(200, $r->status, 'sign-up page is public');
    T::ok(str_contains($r->body, 'Join the library') && str_contains($r->body, 'Sivakasi Public Library'), 'shows the library');
    T::ok(str_contains(T::req('GET', '/login')->body, 'href="/join"'), 'sign-in page links to it');

    $r = T::req('POST', '/join', ['name' => 'Lakshmi Narayanan', 'phone' => '98940 11111', 'pin' => '4321', 'pin_confirm' => '4321']);
    T::eq('/join?done=1', $r->headers['Location'] ?? '', 'joined');
    $m = T::db()->one("SELECT * FROM members WHERE name = 'Lakshmi Narayanan'");
    T::eq('active', $m['status'], 'approved automatically');
    T::eq(1, (int) $m['joined_online'], 'marked as joined online');
    T::eq('+919894011111', $m['phone'], 'phone in full');
    T::ok($m['valid_till'] > date('Y-m-d'), 'card valid');
    $r = T::req('GET', '/join?done=1');
    T::ok(str_contains($r->body, 'Welcome, Lakshmi Narayanan') && str_contains($r->body, (string) $m['card_no']), 'card number shown');
    T::ok(password_verify('4321', (string) $m['pin_hash']), 'the PIN they chose is kept, hashed');
    T::ok(str_contains($r->body, 'Open my library'), 'they are signed in to their member pages');
    T::eq(200, T::req('GET', '/me')->status, 'and can open them');
    $r = T::req('POST', '/join', ['name' => 'No Pin', 'phone' => '9894066666']);
    T::ok(str_contains($r->body, 'choose a PIN'), 'a PIN is needed');
    $r = T::req('POST', '/join', ['name' => 'Two Pins', 'phone' => '9894066667', 'pin' => '1111', 'pin_confirm' => '2222']);
    T::ok(str_contains($r->body, 'two PINs are different'), 'PIN typed twice the same');
    T::eq(0, (int) T::db()->value('SELECT COUNT(*) FROM sms_outbox'), 'no SMS sent from the public page');
    T::eq(303, T::req('GET', '/members')->status, 'the public still cannot see members');

    $r = T::req('POST', '/join', ['name' => 'Someone Else', 'phone' => '+91 98940 11111', 'pin' => '4321', 'pin_confirm' => '4321']);
    T::ok(str_contains($r->body, 'already registered'), 'same phone twice is refused');
    $r = T::req('POST', '/join', ['name' => 'A', 'phone' => '9894022222', 'pin' => '4321', 'pin_confirm' => '4321']);
    T::ok(str_contains($r->body, 'full name'), 'name needed');
    $r = T::req('POST', '/join', ['name' => 'Short Phone', 'phone' => '12345', 'pin' => '4321', 'pin_confirm' => '4321']);
    T::ok(str_contains($r->body, '10 digits'), 'phone checked');
    $r = T::req('POST', '/join', ['name' => 'Bot', 'phone' => '9894033333', 'website' => 'http://spam.example', 'pin' => '4321', 'pin_confirm' => '4321']);
    T::eq(0, (int) T::db()->value("SELECT COUNT(*) FROM members WHERE name = 'Bot'"), 'hidden field catches bots');
    $r = T::req('POST', '/join', ['_token' => 'x', 'name' => 'No Token', 'phone' => '9894044444']);
    T::eq(0, (int) T::db()->value("SELECT COUNT(*) FROM members WHERE name = 'No Token'"), 'security token needed');

    // Limits: a few per hour from one address, a cap for everyone.
    T::db()->run('DELETE FROM signups');
    $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
    for ($i = 0; $i < 4; $i++) {
        $last = T::req('POST', '/join', ['name' => "Flood $i", 'phone' => '97000000' . $i . '0', 'pin' => '4321', 'pin_confirm' => '4321']);
    }
    T::eq(3, (int) T::db()->value("SELECT COUNT(*) FROM members WHERE name LIKE 'Flood%'"), 'three per hour from one address');
    T::ok(str_contains($last->body, 'Too many sign-ups'), 'then asked to wait');
    unset($_SERVER['REMOTE_ADDR']);

    // Staff see them, and the admin can close the page.
    sign_in('9876543210', '2468');
    T::ok(str_contains(T::req('GET', '/dashboard')->body, 'Joined online this week'), 'home tells staff about new members');
    $r = T::req('GET', '/members?filter=online');
    T::ok(str_contains($r->body, 'Lakshmi Narayanan'), 'Joined online list');
    $r = T::req('GET', '/settings/signup');
    T::ok(str_contains($r->body, 'id="join-link"') && str_contains($r->body, '/join'), 'settings shows the link to share');
    T::req('POST', '/settings/signup', ['allow_signup' => '0']);
    T::$session = [];
    T::ok(str_contains(T::req('GET', '/join')->body, 'Online sign-up is closed'), 'closed page');
    T::ok(!str_contains(T::req('GET', '/login')->body, 'href="/join"'), 'no link when closed');
    T::eq(403, T::req('POST', '/join', ['name' => 'Late Comer', 'phone' => '9894055555', 'pin' => '4321', 'pin_confirm' => '4321'])->status, 'closed for posts too');
    T::eq(0, (int) T::db()->value("SELECT COUNT(*) FROM members WHERE name = 'Late Comer'"), 'nobody added');
};

$tests['staff deactivate and reactivate member accounts'] = function () {
    setup_library();
    $lib = T::lib();
    T::req('POST', '/settings/staff', ['name' => 'Lata', 'phone' => '9000000002', 'role' => 'librarian', 'pin' => '1357']);
    sign_in('9000000002', '1357');
    $m = $lib->saveMember(['name' => 'Ravi', 'phone' => '9840000010']);
    $b = $lib->saveBook(['title' => 'Kural']);
    $b2 = $lib->saveBook(['title' => 'Silappatikaram']);
    $lib->lend($m, $b, date('Y-m-d', strtotime('+7 days')), null);

    $r = T::req('POST', "/members/$m/deactivate");
    T::eq(303, $r->status, 'a librarian can deactivate');
    T::eq('inactive', T::lib()->member($m)['status'], 'account off');
    T::ok(str_contains((string) (T::$session['flash']['text'] ?? ''), 'still have 1 book'), 'reminds about books still out');
    T::eq('inactive', T::lib()->memberStatus(T::lib()->member($m))['key'], 'shows as deactivated');
    $j = T::json('/lend', ['member_id' => $m, 'book_id' => $b2, 'due' => '14']);
    T::eq(422, $j['status'], 'cannot borrow');
    T::ok(str_contains($j['message'] ?? '', 'deactivated'), 'reason given');
    $page = T::req('GET', "/members/$m")->body;
    T::ok(str_contains($page, 'Reactivate this account') && !str_contains($page, 'Deactivate account'), 'profile offers reactivation');
    T::ok(str_contains(T::req('GET', '/members?filter=inactive')->body, 'Ravi'), 'Deactivated list');
    T::ok(str_contains(T::req('GET', "/lend?member=$m")->body, 'deactivated'), 'lend page explains');
    $id = (int) T::db()->value("SELECT id FROM loans WHERE member_id = ?", [$m]);
    T::ok(T::json("/loans/$id/return")['ok'] ?? false, 'books can still come back');

    T::req('POST', "/members/$m/activate");
    T::eq('active', T::lib()->member($m)['status'], 'account on again');
    T::eq(200, T::json('/lend', ['member_id' => $m, 'book_id' => $b2, 'due' => '14'])['status'], 'can borrow again');
};

$tests['an older database is upgraded in place'] = function () {
    T::fresh();
    $pdo = new PDO('sqlite:' . T::$db);
    $pdo->exec('DROP TABLE IF EXISTS signups');
    foreach (['books', 'members'] as $t) {
        $cols = array_column($pdo->query("PRAGMA table_info($t)")->fetchAll(PDO::FETCH_ASSOC), 'name');
        T::ok(in_array($t === 'books' ? 'cover' : 'status', $cols, true), "$t has the new column");
    }
    // Rebuild a version 1 database by hand, with a member and a book in it.
    unset($pdo);
    foreach (glob(T::$db . '*') as $f) {
        @unlink($f);
    }
    $pdo = new PDO('sqlite:' . T::$db);
    $pdo->exec("CREATE TABLE settings (name VARCHAR(64) PRIMARY KEY, value TEXT)");
    $pdo->exec("INSERT INTO settings VALUES ('schema_version', '1'), ('set_up', '1')");
    $pdo->exec("CREATE TABLE members (id INTEGER PRIMARY KEY AUTOINCREMENT, card_no VARCHAR(20) NOT NULL UNIQUE, name TEXT NOT NULL, phone VARCHAR(20) NOT NULL, valid_till TEXT NOT NULL, blocked INTEGER NOT NULL DEFAULT 0, note TEXT, created_at TEXT NOT NULL)");
    $pdo->exec("CREATE TABLE books (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL, author TEXT NOT NULL DEFAULT '', shelf VARCHAR(64) NOT NULL DEFAULT '', barcode VARCHAR(64) NULL UNIQUE, isbn VARCHAR(20) NULL, note TEXT, created_at TEXT NOT NULL)");
    $pdo->exec("CREATE TABLE loans (id INTEGER PRIMARY KEY AUTOINCREMENT, book_id INTEGER NOT NULL, member_id INTEGER NOT NULL, lent_at TEXT NOT NULL, due_on TEXT NOT NULL, returned_at TEXT NULL, extended INTEGER NOT NULL DEFAULT 0, lent_by INTEGER NULL, returned_by INTEGER NULL)");
    $pdo->exec("INSERT INTO members (card_no, name, phone, valid_till, created_at) VALUES ('0001', 'Old Member', '+919840000001', '2099-01-01', '2026-01-01 10:00:00')");
    $pdo->exec("INSERT INTO books (title, created_at) VALUES ('Old Book', '2026-01-01 10:00:00')");
    $pdo->exec("INSERT INTO loans (book_id, member_id, lent_at, due_on) VALUES (1, 1, '2026-01-01 10:00:00', '2099-01-08')");
    unset($pdo);
    T::boot();
    T::eq((string) \Library\Schema::VERSION, (string) T::db()->value("SELECT value FROM settings WHERE name = 'schema_version'"), 'upgraded to the latest version');
    T::eq(0, (int) T::db()->value('SELECT COUNT(*) FROM push_subscriptions') + (int) T::db()->value('SELECT COUNT(*) FROM push_log'), 'phone reminder tables ready');
    T::eq(null, T::db()->value("SELECT pin_hash FROM members WHERE name = 'Old Member'"), 'existing members have no member PIN yet');
    T::eq(0, (int) T::db()->value('SELECT online_extended FROM loans'), 'existing loans were not extended online');
    T::eq(0, (int) T::db()->value('SELECT COUNT(*) FROM holds') + (int) T::db()->value('SELECT COUNT(*) FROM notices'), 'holds and messages ready');
    $m = T::db()->one("SELECT * FROM members WHERE name = 'Old Member'");
    T::eq('active', $m['status'], 'existing members stay active');
    T::eq(0, (int) $m['joined_online'], 'and were added at the desk');
    T::eq(null, T::db()->value("SELECT cover FROM books WHERE title = 'Old Book'"), 'existing books have no picture yet');
    T::eq(0, (int) T::db()->value('SELECT COUNT(*) FROM signups'), 'sign-up log ready');
    T::boot();
    T::eq((string) \Library\Schema::VERSION, (string) T::db()->value("SELECT value FROM settings WHERE name = 'schema_version'"), 'running again changes nothing');
};

$tests['members sign in with phone or card number and their PIN'] = function () {
    [$m] = member_library();
    $card = (string) T::db()->value('SELECT card_no FROM members WHERE id = ?', [$m]);
    T::$session = [];
    $r = T::req('GET', '/me');
    T::eq('/login?as=member', $r->headers['Location'] ?? '', 'member pages ask members to sign in');
    T::eq('/login?as=member&next=%2Fme%2Fcard', T::req('GET', '/me/card')->headers['Location'] ?? '', 'and come back to the page they wanted');
    T::ok(str_contains(T::req('GET', '/login?as=member')->body, 'Phone or library card number'), 'member sign-in form');

    $r = member_sign_in('98400 11111', '1234');
    T::eq('/me', $r->headers['Location'] ?? '', 'signed in with phone');
    T::ok(!isset(T::$session['staff_id']), 'not as staff');
    $page = T::req('GET', '/me')->body;
    T::ok(str_contains($page, 'Meena') && str_contains($page, 'Books with you'), 'my books page');
    T::eq('/me', T::req('GET', '/login')->headers['Location'] ?? '', 'sign-in page sends a signed-in member home');

    // Members cannot use staff pages or actions.
    T::eq('/me', T::req('GET', '/members')->headers['Location'] ?? '', 'staff pages send members home');
    T::eq('/me', T::req('GET', '/')->headers['Location'] ?? '', 'staff home too');
    $j = T::json('/members', ['name' => 'Sneaky', 'phone' => '9840099999']);
    T::eq(403, $j['status'], 'staff actions refused');
    T::eq(0, (int) T::db()->value("SELECT COUNT(*) FROM members WHERE name = 'Sneaky'"), 'nothing changed');

    $r = member_sign_in($card, '1234');
    T::eq('/me', $r->headers['Location'] ?? '', 'signed in with card number');
    $r = member_sign_in((string) (int) $card, '1234');
    T::eq('/me', $r->headers['Location'] ?? '', 'card number without the leading zeros works too');
    $r = member_sign_in('9840011111', '1234');
    T::req('POST', '/logout');
    T::ok(!isset(T::$session['member_id']), 'signed out');

    // Wrong PIN, then locked.
    for ($i = 0; $i < 4; $i++) {
        $r = member_sign_in('9840011111', '9999');
        T::ok(str_contains($r->body, 'do not match'), "wrong PIN $i");
    }
    $r = member_sign_in('9840011111', '9999');
    T::ok(str_contains($r->body, 'Too many wrong PINs'), 'locked after five tries');
    $r = member_sign_in('9840011111', '1234');
    T::ok(str_contains($r->body, 'Too many wrong PINs'), 'even the right PIN waits');

    // Staff reset the PIN at the desk, which unlocks the account.
    sign_in('9876543210', '2468');
    $r = T::req('POST', "/members/$m/pin", ['pin' => '5678', 'pin_confirm' => '5678']);
    T::eq(303, $r->status, 'staff set a new PIN');
    T::ok(str_contains((string) (T::$session['flash']['text'] ?? ''), 'New PIN set'), 'and are told');
    $r = member_sign_in('9840011111', '5678');
    T::eq('/me', $r->headers['Location'] ?? '', 'the new PIN works and the lock is gone');
    $r = member_sign_in('9840011111', '1234');
    T::ok(str_contains($r->body, 'do not match'), 'the old PIN does not');
    sign_in('9876543210', '2468');
    $j = T::json("/members/$m/pin", ['pin' => '12', 'pin_confirm' => '12']);
    T::eq(422, $j['status'], 'PIN too short');
    $j = T::json("/members/$m/pin", ['pin' => '1234', 'pin_confirm' => '4321']);
    T::ok(str_contains($j['message'] ?? '', 'different'), 'PIN typed twice');

    // A member from before member sign-in has no PIN yet.
    $old = T::lib()->saveMember(['name' => 'Old Timer', 'phone' => '9840022222']);
    $r = member_sign_in('9840022222', '1111');
    T::ok(str_contains($r->body, 'sign-in PIN yet'), 'no PIN: told to ask at the desk');
    T::ok(str_contains(T::req('GET', '/login?as=member')->body, 'Ask at the library desk to set one'), 'the sign-in page says where to get a PIN');
    sign_in('9876543210', '2468');
    T::ok(str_contains(T::req('GET', "/members/$old")->body, 'No PIN yet'), 'member page says there is no PIN');
    T::req('POST', "/members/$old/pin", ['pin' => '2222', 'pin_confirm' => '2222']);
    T::eq('/me', member_sign_in('9840022222', '2222')->headers['Location'] ?? '', 'after staff set one, they sign in');

    // Two members share a phone (a family): the card number decides.
    $kid = T::lib()->saveMember(['name' => 'Meena Junior', 'phone' => '9840011111', 'pin' => '4444']);
    $r = member_sign_in('9840011111', '4444');
    T::eq('/me', $r->headers['Location'] ?? '', 'shared phone: the PIN picks the member');
    T::eq($kid, (int) T::$session['member_id'], 'the right one');

    // Staff signing in clears the member, and the other way round.
    sign_in('9876543210', '2468');
    T::ok(!isset(T::$session['member_id']) && isset(T::$session['staff_id']), 'one person signed in at a time');

    // A deactivated member can't sign in.
    T::lib()->setActive($old, false);
    $r = member_sign_in('9840022222', '2222');
    T::ok(str_contains($r->body, 'do not match'), 'deactivated member refused');

    // Staff sign-in still works with forms that send no "as".
    T::eq('/', sign_in('9876543210', '2468')->headers['Location'] ?? '', 'staff sign in as before');
};

$tests['staff add a member with a PIN and a photo'] = function () {
    setup_library();
    $r = T::upload('/members', ['name' => 'Kavya', 'phone' => '9840033333', 'pin' => '2580'], ['photo' => T::photo(900, 1200)]);
    T::eq(303, $r->status, 'member added');
    $m = T::db()->one("SELECT * FROM members WHERE name = 'Kavya'");
    T::ok(password_verify('2580', (string) $m['pin_hash']), 'PIN kept, hashed');
    T::ok(is_file(T::photos() . '/' . $m['photo']), 'photo stored in the photos folder');
    $page = T::req('GET', '/members/' . $m['id'])->body;
    T::ok(str_contains($page, 'src="/members/' . $m['id'] . '/photo?v='), 'profile shows the photo');
    T::ok(str_contains(T::req('GET', '/members')->body, 'avatar-img'), 'list shows it too');
    $img = T::req('GET', '/members/' . $m['id'] . '/photo');
    T::eq(200, $img->status, 'photo served to staff');
    T::eq('image/jpeg', $img->headers['Content-Type'] ?? '', 'as a picture');
    $r = T::req('POST', '/members', ['name' => 'Bad Pin', 'phone' => '9840033334', 'pin' => '12']);
    T::ok(str_contains($r->body, '4 to 6 digits'), 'bad PIN refused');
    T::ok(!str_contains($r->body, 'value="12"'), 'the PIN is not shown back');

    // Remove it on the edit page.
    T::req('POST', '/members/' . $m['id'], ['name' => 'Kavya', 'phone' => '9840033333', 'remove_photo' => '1']);
    T::eq(null, T::db()->value('SELECT photo FROM members WHERE id = ?', [$m['id']]), 'photo removed');
    T::ok(!is_file(T::photos() . '/' . $m['photo']), 'file gone');
    T::eq(404, T::req('GET', '/members/' . $m['id'] . '/photo')->status, 'nothing to serve');
    T::$session = [];
    T::eq(303, T::req('GET', '/members/' . $m['id'] . '/photo')->status, 'photos are not public');
};

$tests['members set their own profile picture and PIN'] = function () {
    [$m] = member_library();
    member_sign_in('9840011111', '1234');
    T::ok(str_contains(T::req('GET', '/me/profile')->body, 'Take or choose a picture'), 'profile page');
    $r = T::upload('/me/photo', [], ['photo' => T::photo(1000, 1000, 'png')]);
    T::eq('/me/profile', $r->headers['Location'] ?? '', 'saved');
    $photo = (string) T::db()->value('SELECT photo FROM members WHERE id = ?', [$m]);
    T::ok($photo !== '' && is_file(T::photos() . '/' . $photo), 'stored');
    T::ok(str_contains(T::req('GET', '/me/card')->body, 'src="/me/photo?v='), 'shows on the card');
    T::eq(200, T::req('GET', '/me/photo')->status, 'member sees their own photo');
    T::eq('/me', T::req('GET', '/members/' . $m . '/photo')->headers['Location'] ?? '', 'but not through staff addresses');

    $bad = tempnam(sys_get_temp_dir(), 'bad');
    file_put_contents($bad, 'not a picture');
    $j = T::req('POST', '/me/photo', ['_token' => \Library\Csrf::token()], ['accept' => 'application/json'], ['photo' => ['name' => 'x.jpg', 'type' => 'image/jpeg', 'tmp_name' => $bad, 'error' => 0, 'size' => 13]]);
    T::ok(str_contains($j->body, 'Please choose a photo'), 'not a picture: refused in plain words');
    T::eq($photo, (string) T::db()->value('SELECT photo FROM members WHERE id = ?', [$m]), 'old photo kept');

    T::req('POST', '/me/photo', ['remove' => '1']);
    T::eq(null, T::db()->value('SELECT photo FROM members WHERE id = ?', [$m]), 'removed');

    $j = T::json('/me/pin', ['current_pin' => '0000', 'new_pin' => '7777', 'new_pin_confirm' => '7777']);
    T::eq(422, $j['status'], 'needs the current PIN');
    $j = T::json('/me/pin', ['current_pin' => '1234', 'new_pin' => '7777', 'new_pin_confirm' => '7777']);
    T::ok($j['ok'] ?? false, 'PIN changed');
    T::eq('/me', member_sign_in('9840011111', '7777')->headers['Location'] ?? '', 'new PIN works');
};

$tests['digital library card with a barcode'] = function () {
    [$m] = member_library();
    $card = (string) T::db()->value('SELECT card_no FROM members WHERE id = ?', [$m]);
    member_sign_in('9840011111', '1234');
    $page = T::req('GET', '/me/card')->body;
    T::ok(str_contains($page, '<svg class="barcode"') && str_contains($page, 'aria-label="Library card number ' . $card . '"'), 'barcode drawn');
    T::ok(str_contains($page, $card) && str_contains($page, 'Meena Kumari'), 'name and number');

    // Code 128: start C for an even number of digits, checksum, stop.
    $bits = \Library\Barcode::modules('0001');
    T::eq('11010011100', substr($bits, 0, 11), 'starts with code C');
    T::eq('1100011101011', substr($bits, -13), 'ends with the stop pattern');
    T::eq(11 * 4 + 13, strlen($bits), 'start, two pairs, checksum, stop');
    T::eq('11010010000', substr(\Library\Barcode::modules('A1'), 0, 11), 'letters use code B');

    // Scanning the card at the desk finds the member.
    sign_in('9876543210', '2468');
    T::eq("/members/$m", T::req('GET', '/search?q=' . $card)->headers['Location'] ?? '', 'search by card opens the member');
    T::eq("/lend?member=$m", T::req('GET', '/lend?mq=' . $card)->headers['Location'] ?? '', 'lend screen picks the member');
};

$tests['members find books and see what is on the shelf'] = function () {
    [$m, $b] = member_library();
    $lib = T::lib();
    $other = $lib->saveMember(['name' => 'Arjun Secret', 'phone' => '9840044444']);
    $b2 = $lib->saveBook(['title' => 'Sivagamiyin Sabatham', 'author' => 'Kalki']);
    $lib->lend($other, $b2, date('Y-m-d', strtotime('+7 days')), null);
    member_sign_in('9840011111', '1234');
    $page = T::req('GET', '/me/books?q=Kalki')->body;
    T::ok(str_contains($page, 'Ponniyin Selvan') && str_contains($page, 'Sivagamiyin Sabatham'), 'search by author');
    T::ok(str_contains($page, 'On the shelf') && str_contains($page, 'Lent out'), 'shows which are in');
    T::ok(!str_contains($page, 'Arjun'), 'never who has a book');
    $page = T::req('GET', '/me/books?filter=free')->body;
    T::ok(str_contains($page, 'Ponniyin Selvan') && !str_contains($page, 'Sivagamiyin Sabatham'), 'only what is on the shelf');
    $page = T::req('GET', "/me/books/$b2")->body;
    T::ok(str_contains($page, 'Hold this book for me') && !str_contains($page, 'Arjun'), 'book page offers a hold, no names');
    T::ok(str_contains(T::req('GET', "/me/books/$b")->body, 'borrow it at the desk'), 'a book on the shelf: come and borrow it');
    T::eq(404, T::req('GET', "/books/$b2/cover")->status, 'members reach book covers (this one has none), not a sign-in page');
    T::eq(404, T::req('GET', '/me/books/99999')->status, 'unknown book');
};

$tests['members see their loans and add a week online'] = function () {
    [$m, $b] = member_library();
    $lib = T::lib();
    $b2 = $lib->saveBook(['title' => 'Late One']);
    $loan = $lib->lend($m, $b, date('Y-m-d', strtotime('+3 days')), null);
    member_sign_in('9840011111', '1234');
    $page = T::req('GET', '/me')->body;
    T::ok(str_contains($page, 'Ponniyin Selvan') && str_contains($page, 'Due in 3 days'), 'current loan with a countdown');
    T::ok(str_contains($page, 'Add 1 week'), 'can add a week');

    $j = T::json("/me/loans/$loan/extend");
    T::ok($j['ok'] ?? false, 'added a week');
    T::eq(date('Y-m-d', strtotime('+10 days')), (string) T::db()->value('SELECT due_on FROM loans WHERE id = ?', [$loan]), 'due 7 days later');
    $j = T::json("/me/loans/$loan/extend");
    T::ok(str_contains($j['message'] ?? '', 'already added a week'), 'only once by default');

    // The admin allows two.
    T::eq('1', T::app()->settings()->get('online_extensions'), 'default is one week online');
    T::app()->settings()->set('online_extensions', '2');
    member_sign_in('9840011111', '1234');
    T::ok(T::json("/me/loans/$loan/extend")['ok'] ?? false, 'second week when the rules allow');

    // Not someone else's loan.
    $other = $lib->saveMember(['name' => 'Other', 'phone' => '9840055555']);
    $theirs = $lib->lend($other, $b2, date('Y-m-d', strtotime('+3 days')), null);
    T::ok(str_contains(T::json("/me/loans/$theirs/extend")['message'] ?? '', 'not on your card'), 'only your own books');

    // Not when someone is waiting.
    $lib->placeHold($other, $b);
    T::app()->settings()->set('online_extensions', '3');
    member_sign_in('9840011111', '1234');
    T::ok(str_contains(T::json("/me/loans/$loan/extend")['message'] ?? '', 'Someone is waiting'), 'held books can\'t be extended');
    T::ok(!str_contains(T::req('GET', '/me')->body, 'Add 1 week'), 'no button then');

    // Not a late book, not with the rule off.
    T::db()->run("UPDATE holds SET status = 'cancelled'");
    T::db()->run('UPDATE loans SET due_on = ? WHERE id = ?', [date('Y-m-d', strtotime('-2 days')), $loan]);
    T::ok(str_contains(T::json("/me/loans/$loan/extend")['message'] ?? '', 'late'), 'late books go to the desk');
    T::db()->run('UPDATE loans SET due_on = ? WHERE id = ?', [date('Y-m-d', strtotime('+2 days')), $loan]);
    T::app()->settings()->set('online_extensions', '0');
    T::ok(str_contains(T::json("/me/loans/$loan/extend")['message'] ?? '', 'at the desk only'), 'the rule can switch it off');

    // History.
    T::app()->settings()->set('online_extensions', '1');
    $lib->returnLoan($loan, null);
    $page = T::req('GET', '/me/history')->body;
    T::ok(str_contains($page, 'Ponniyin Selvan') && str_contains($page, 'Returned'), 'past loans');
    T::ok(str_contains(T::req('GET', '/me')->body, 'Books I have read'), 'linked from home');
};

$tests['members ask for a card renewal'] = function () {
    [$m] = member_library();
    member_sign_in('9840011111', '1234');
    T::ok(str_contains(T::req('GET', '/me/card')->body, 'You can ask for a renewal here from'), 'too early to ask');
    T::ok(str_contains(T::json('/me/card/renew')['message'] ?? '', 'You can ask to renew it from'), 'refused when the card has long to go');
    T::db()->run('UPDATE members SET valid_till = ? WHERE id = ?', [date('Y-m-d', strtotime('+10 days')), $m]);
    T::ok(str_contains(T::req('GET', '/me')->body, 'Your card runs out on'), 'home warns the card is running out');
    $page = T::req('GET', '/me/card')->body;
    T::ok(str_contains($page, 'Ask the library to renew my card'), 'button shows');
    T::ok(T::json('/me/card/renew')['ok'] ?? false, 'asked');
    T::ok(str_contains(T::req('GET', '/me/card')->body, 'You asked the library to renew'), 'shown as asked');
    T::ok(str_contains(T::json('/me/card/renew')['message'] ?? '', 'already'), 'once is enough');

    sign_in('9876543210', '2468');
    $home = T::req('GET', '/dashboard')->body;
    T::ok(str_contains($home, 'Asked to renew') && str_contains($home, 'href="/members?filter=renew"'), 'staff home shows the request');
    T::ok(str_contains(T::req('GET', '/members?filter=renew')->body, 'Meena Kumari'), 'Asked to renew list');
    T::ok(str_contains(T::req('GET', "/members/$m")->body, 'asked in the app to renew'), 'member page says so');
    T::req('POST', "/members/$m/renew");
    T::eq(null, T::db()->value('SELECT renew_requested_at FROM members WHERE id = ?', [$m]), 'request cleared by renewing');
    T::ok(!str_contains(T::req('GET', '/dashboard')->body, 'asked to renew'), 'gone from home');

    member_sign_in('9840011111', '1234');
    $page = T::req('GET', '/me')->body;
    T::ok(str_contains($page, 'renewed'), 'member gets a message');
    T::eq(0, T::lib()->unreadNotices($m), 'read once seen on home');
    T::ok(str_contains(T::req('GET', '/me/messages')->body, 'renewed'), 'kept in messages');
};

$tests['holds: wait in line, kept at the desk, then lent'] = function () {
    [$a, $b] = member_library();
    $lib = T::lib();
    $bob = $lib->saveMember(['name' => 'Bala', 'phone' => '9840066666', 'pin' => '1111']);
    $cat = $lib->saveMember(['name' => 'Chitra', 'phone' => '9840077777', 'pin' => '2222']);
    $dev = $lib->saveMember(['name' => 'Dev', 'phone' => '9840088888']);

    member_sign_in('9840011111', '1234');
    T::ok(str_contains(T::json("/me/books/$b/hold")['message'] ?? '', 'on the shelf'), 'no hold on a book on the shelf');
    $loan = $lib->lend($dev, $b, date('Y-m-d', strtotime('+7 days')), null);

    T::ok(str_contains(T::json("/me/books/$b/hold")['message'] ?? '', 'next in line'), 'Meena holds it, first');
    T::ok(str_contains(T::json("/me/books/$b/hold")['message'] ?? '', 'already'), 'not twice');
    member_sign_in('9840066666', '1111');
    T::ok(str_contains(T::json("/me/books/$b/hold")['message'] ?? '', 'number 2'), 'Bala second');
    T::ok(str_contains(T::req('GET', '/me')->body, 'Number 2 in line'), 'Bala sees his place');
    member_sign_in('9840077777', '2222');
    T::json("/me/books/$b/hold");

    // Limit per member.
    T::app()->settings()->set('holds_per_member', '1');
    $b3 = $lib->saveBook(['title' => 'Another']);
    $lib->lend($dev, $b3, date('Y-m-d', strtotime('+7 days')), null);
    member_sign_in('9840077777', '2222');
    T::ok(str_contains(T::json("/me/books/$b3/hold")['message'] ?? '', 'up to 1 book'), 'holds per member');

    // Staff see the queue.
    sign_in('9876543210', '2468');
    $page = T::req('GET', "/books/$b")->body;
    T::ok(str_contains($page, 'Meena Kumari') && str_contains($page, 'Bala') && str_contains($page, 'Chitra'), 'staff see who is waiting');

    // Back: kept for Meena, she gets a message, nobody else can borrow it.
    $j = T::json("/loans/$loan/return");
    T::ok(str_contains($j['message'] ?? '', 'Keep it at the desk for Meena Kumari'), 'desk told who it is for');
    T::eq('held', \Library\Library::bookStatus($lib->book($b))['key'], 'shows as kept');
    $home = T::req('GET', '/dashboard')->body;
    T::ok(str_contains($home, 'Keep at the desk') && str_contains($home, 'href="/books?filter=held"'), 'staff home counts it');
    T::ok(str_contains(T::req('GET', '/books?filter=held')->body, 'Ponniyin Selvan'), 'Kept for holds list');
    $j = T::json('/lend', ['member_id' => $bob, 'book_id' => $b, 'due' => '14']);
    T::eq(422, $j['status'], 'someone else cannot borrow it');
    T::ok(str_contains($j['message'] ?? '', 'kept for Meena Kumari'), 'with the reason');
    T::ok(str_contains(T::req('GET', "/books/$b")->body, 'Lend it to Meena'), 'book page offers to lend it to her');

    member_sign_in('9840011111', '1234');
    $page = T::req('GET', '/me')->body;
    T::ok(str_contains($page, 'is back') && str_contains($page, 'Ready at the desk'), 'Meena gets a message and sees it ready');
    T::ok(str_contains(T::req('GET', "/me/books/$b")->body, 'ready for you at the desk'), 'on the book too');
    member_sign_in('9840066666', '1111');
    T::ok(str_contains(T::req('GET', "/me/books/$b")->body, 'On hold for someone'), 'others see it is held, not by whom');
    T::ok(!str_contains(T::req('GET', "/me/books/$b")->body, 'Meena'), 'no names');

    // Meena collects it: lent to her, hold done.
    sign_in('9876543210', '2468');
    $j = T::json('/lend', ['member_id' => $a, 'book_id' => $b, 'due' => '14']);
    T::ok($j['ok'] ?? false, 'lent to Meena');
    T::eq('collected', (string) T::db()->value('SELECT status FROM holds WHERE member_id = ? AND book_id = ?', [$a, $b]), 'hold collected');

    // Undo puts the hold back.
    $loan2 = (int) T::db()->value('SELECT id FROM loans WHERE member_id = ? AND returned_at IS NULL', [$a]);
    T::req('POST', "/loans/$loan2/undo");
    T::eq('ready', (string) T::db()->value('SELECT status FROM holds WHERE member_id = ? AND book_id = ?', [$a, $b]), 'undo keeps it for her again');
    $loan2 = T::lib()->lend($a, $b, date('Y-m-d', strtotime('+7 days')), null);

    // Returned again: Bala is next. He doesn't come in time; Chitra gets it.
    T::lib()->returnLoan($loan2, null);
    T::eq($bob, (int) T::lib()->book($b)['hold_member_id'], 'next in line');
    T::db()->run("UPDATE holds SET keep_till = ? WHERE status = 'ready'", [date('Y-m-d', strtotime('-1 day'))]);
    sign_in('9876543210', '2468');
    T::req('GET', '/');
    T::eq($cat, (int) T::lib()->book($b)['hold_member_id'], 'kept too long: goes to the next person');
    T::ok(str_contains((string) T::db()->value('SELECT body FROM notices WHERE member_id = ? ORDER BY id DESC', [$bob]), 'not collected in time'), 'Bala is told');

    // Chitra cancels: the book goes back on the shelf.
    member_sign_in('9840077777', '2222');
    $hold = (int) T::db()->value("SELECT id FROM holds WHERE member_id = ? AND status = 'ready'", [$cat]);
    T::eq(422, T::json('/me/holds/999/cancel')['status'], 'unknown hold');
    member_sign_in('9840066666', '1111');
    T::eq(422, T::json("/me/holds/$hold/cancel")['status'], 'not someone else\'s hold');
    member_sign_in('9840077777', '2222');
    T::ok(T::json("/me/holds/$hold/cancel")['ok'] ?? false, 'Chitra cancels');
    T::eq('shelf', \Library\Library::bookStatus(T::lib()->book($b))['key'], 'back on the shelf');

    // Staff cancel a hold: the member is told.
    $l3 = T::lib()->lend($dev, $b, date('Y-m-d', strtotime('+7 days')), null);
    T::lib()->placeHold($bob, $b);
    $h = (int) T::db()->value("SELECT id FROM holds WHERE member_id = ? AND status = 'waiting'", [$bob]);
    sign_in('9876543210', '2468');
    T::ok(T::json("/holds/$h/cancel")['ok'] ?? false, 'staff cancel');
    T::ok(str_contains((string) T::db()->value('SELECT body FROM notices WHERE member_id = ? ORDER BY id DESC', [$bob]), 'cancelled your hold'), 'member told');

    // Expired or blocked members can't hold.
    T::db()->run('UPDATE members SET valid_till = ? WHERE id = ?', [date('Y-m-d', strtotime('-1 day')), $bob]);
    member_sign_in('9840066666', '1111');
    T::ok(str_contains(T::json("/me/books/$b/hold")['message'] ?? '', 'ran out'), 'expired card');

    // Deactivating a member ends their holds.
    T::lib()->placeHold($a, $b);
    T::lib()->setActive($a, false);
    T::eq(0, (int) T::db()->value("SELECT COUNT(*) FROM holds WHERE member_id = ? AND status IN ('waiting', 'ready')", [$a]), 'deactivated: holds end');
};

$tests['member pages render for phones and desktops'] = function () {
    [$m, $b] = member_library();
    $lib = T::lib();
    $other = $lib->saveMember(['name' => 'Other <b>', 'phone' => '9840099990']);
    $b2 = $lib->saveBook(['title' => 'Book & "Quotes"', 'author' => "O'Brien"]);
    $lib->lend($m, $b, date('Y-m-d', strtotime('+2 days')), null);
    $lib->lend($other, $b2, date('Y-m-d', strtotime('+7 days')), null);
    $lib->placeHold($m, $b2);
    $lib->notify($m, 'Hello <script>');
    member_sign_in('9840011111', '1234');
    $pages = ['/me', '/me/history', '/me/books', '/me/books?q=book', '/me/books?filter=free', '/me/books?page=2', "/me/books/$b", "/me/books/$b2", '/me/card', '/me/messages', '/me/profile'];
    foreach ($pages as $p) {
        $r = T::req('GET', $p);
        T::eq(200, $r->status, "GET $p");
        T::ok(!str_contains($r->body, '<script>') || str_contains($r->body, '<script src='), "$p escapes text");
        T::ok(!preg_match('/<script>(?!<)/', $r->body), "$p has no inline scripts");
        T::ok(!preg_match('/\sstyle="/', $r->body), "$p has no inline styles");
        T::ok(!str_contains($r->body, 'Warning:') && !str_contains($r->body, 'Notice:'), "$p has no PHP warnings");
        T::ok(str_contains($r->body, 'href="/me/card"') && !str_contains($r->body, 'href="/settings"'), "$p has member tabs, not staff tabs");
        T::ok(!str_contains($r->body, 'Other &lt;b&gt;'), "$p never names other members");
    }
};

$tests['sample data adds a full set once, without touching what is there'] = function () {
    T::fresh();
    T::eq('Sample data: not added. Open the app in a browser and finish the setup screen first.', \Library\SampleData::add(T::app(), APP_ROOT . '/sample'), 'needs setup first');
    setup_library();
    $lib = T::lib();
    $mine = $lib->saveBook(['title' => 'My own book', 'barcode' => '12345']);
    $me = $lib->saveMember(['name' => 'Real Member', 'phone' => '9840011111']);
    $msg = \Library\SampleData::add(T::app(), APP_ROOT . '/sample');
    T::ok(str_starts_with($msg, 'Sample data: added 12 books and 5 members'), 'reports what it added: ' . $msg);
    T::eq('Sample data: already added, nothing to do.', \Library\SampleData::add(T::app(), APP_ROOT . '/sample'), 'second run adds nothing');
    $db = T::db();
    T::eq(13, (int) $db->value('SELECT COUNT(*) FROM books'), '12 sample books next to the one already there');
    T::eq(12, (int) $db->value("SELECT COUNT(*) FROM books WHERE cover IS NOT NULL AND barcode LIKE 'SAMPLE%'"), 'every sample book has a cover');
    foreach ($db->all('SELECT cover FROM books WHERE cover IS NOT NULL') as $c) {
        T::ok(T::app()->covers()->path($c['cover']) !== null, 'cover file stored');
    }
    T::eq('My own book', $lib->book($mine)['title'], 'existing book untouched');
    T::eq('Real Member', $lib->member($me)['name'], 'existing member untouched');
    T::eq(5, (int) $db->value("SELECT COUNT(*) FROM members WHERE name LIKE '% Sample'"), 'five sample members');
    T::eq(4, (int) $db->value("SELECT COUNT(*) FROM members WHERE name LIKE '% Sample' AND photo IS NOT NULL"), 'four with photos');
    T::eq(5, (int) $db->value('SELECT COUNT(*) FROM loans WHERE returned_at IS NULL'), 'five books out');
    T::eq(1, (int) $db->value('SELECT COUNT(*) FROM loans WHERE returned_at IS NULL AND due_on < ?', [date('Y-m-d')]), 'one late');
    T::eq(5, (int) $db->value('SELECT COUNT(*) FROM loans WHERE returned_at IS NOT NULL'), 'five returned');
    T::eq(1, (int) $db->value("SELECT COUNT(*) FROM holds WHERE status = 'waiting'"), 'one waiting hold');
    T::eq(1, (int) $db->value("SELECT COUNT(*) FROM holds WHERE status = 'ready'"), 'one book kept for its holder');
    T::eq(1, (int) $db->value('SELECT COUNT(*) FROM members WHERE renew_requested_at IS NOT NULL'), 'one renewal request');
    T::eq(0, (int) $db->value("SELECT COUNT(*) FROM sms_outbox WHERE status = 'queued'"), 'no texts go out');
    $stats = $lib->stats();
    T::eq(1, (int) $stats['renew_requests'], 'dashboard counts the renewal request');

    foreach (['9000000001' => '1111', '9000000002' => '2222', '9000000003' => '3333', '9000000004' => '4444'] as $phone => $pin) {
        $r = member_sign_in((string) $phone, $pin);
        T::eq('/me', $r->headers['Location'] ?? '', "sample member $phone signs in");
        foreach (['/me', '/me/history', '/me/books', '/me/card', '/me/messages', '/me/profile'] as $p) {
            T::eq(200, T::req('GET', $p)->status, "$phone: GET $p");
        }
    }
    member_sign_in('9000000003', '3333');
    T::ok(str_contains(T::req('GET', '/me')->body, 'Sivagamiyin Sabatham'), 'Chitra sees the book kept for her');
    $r = member_sign_in('9000000005', '1234');
    T::ok(str_contains($r->body . T::req('GET', '/login?as=member')->body, 'have a sign-in PIN yet'), 'Ezhil has no PIN yet');

    sign_in('9876543210', '2468');
    foreach (['/', '/books', '/books?filter=held', '/members', '/members?filter=renew', '/lend', '/settings'] as $p) {
        $r = T::req('GET', $p);
        T::eq(200, $r->status, "staff GET $p");
        T::ok(!str_contains($r->body, 'Warning:') && !str_contains($r->body, 'Notice:'), "$p has no PHP warnings");
    }
};

$tests['every screen renders for phones and desktops'] = function () {
    setup_library();
    $lib = T::lib();
    $m = $lib->saveMember(['name' => 'Priya <script>', 'phone' => '9840000003']);
    $b = $lib->saveBook(['title' => 'Book & "Quotes"', 'author' => "O'Brien"]);
    $lib->lend($m, $b, date('Y-m-d', strtotime('+7 days')), null);
    $pages = ['/', '/books', '/books?filter=shelf', '/books?filter=lent', '/books?filter=late', '/books?filter=out', '/books/new', "/books/$b", "/books/$b/edit",
        '/members', '/members?filter=books', '/members?filter=late', '/members?filter=blocked', '/members?filter=expiring', '/members/new', "/members/$m", "/members/$m/edit", '/members?filter=online', '/members?filter=inactive', '/members?filter=renew', '/books?filter=held', '/join',
        '/lend', "/lend?member=$m", "/lend?book=$b", '/search?q=book', '/late', '/how-it-works', '/settings', '/settings/staff/new', '/nope'];
    foreach ($pages as $p) {
        $r = T::req('GET', $p);
        T::eq($p === '/nope' ? 404 : 200, $r->status, "GET $p");
        T::ok(!str_contains($r->body, '<script>') || str_contains($r->body, '<script src='), "$p escapes names");
        T::ok(!preg_match('/\sstyle="/', $r->body), "$p has no inline styles (blocked by the security policy)");
        T::ok(!preg_match('/<script>(?!<)/', $r->body), "$p has no inline scripts");
        T::ok(!str_contains($r->body, 'Warning:') && !str_contains($r->body, 'Deprecated:') && !str_contains($r->body, 'Notice:'), "$p has no PHP warnings");
        T::ok(str_contains($r->body, 'name="viewport"'), "$p is mobile ready");
    }
    $r = T::req('GET', "/books/$b", [], ['x-requested-with' => 'library-app']);
    T::ok(str_contains($r->body, 'data-sheet-content'), 'book details can open as a sheet');
    T::ok(str_contains(T::req('GET', '/books?filter=lent')->body, 'data-return'), 'lent books can be swiped back');
    T::eq(405, T::req('DELETE', '/books')->status, 'wrong method');
};

$tests['phone alerts: encryption and signature follow the web push standards'] = function () {
    $b = static fn (string $s) => \Library\Push::b64d($s);
    // The worked example in RFC 8291, section 5.
    $body = \Library\Push::encrypt(
        'When I grow up, I want to be a watermelon',
        $b('BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4'),
        $b('BTBZMqHH6r4Tts7J_aSIgg'),
        ec_private_pem($b('yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw'), $b('BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8')),
        $b('DGv6ra1nlYgDCS1FRnbzlw'),
    );
    T::eq('DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN', \Library\Push::b64u($body), 'same bytes as the RFC 8291 example');

    $phone = fake_phone();
    $body = \Library\Push::encrypt('{"title":"Hi"}', $phone['public'], $phone['auth']);
    T::eq(['title' => 'Hi'], phone_reads($phone, $body), 'a phone can read what we encrypt');
    T::ok($body !== \Library\Push::encrypt('{"title":"Hi"}', $phone['public'], $phone['auth']), 'a new key and salt for every message');

    setup_library();
    $push = T::app()->push();
    $key = $push->publicKey();
    T::eq(65, strlen(\Library\Push::b64d($key)), 'the library has a public key for browsers');
    T::eq($key, T::app()->push()->publicKey(), 'and keeps the same one');
    $h = $push->vapidHeader(FCM . 'abc', 1_000_000);
    T::ok((bool) preg_match('/^vapid t=([\w-]+)\.([\w-]+)\.([\w-]+), k=([\w-]+)$/', $h, $m), 'VAPID header shape');
    T::eq($key, $m[4], 'it names our public key');
    $claims = json_decode(\Library\Push::b64d($m[2]), true);
    T::eq('https://fcm.googleapis.com', $claims['aud'], 'signed for that push service only');
    T::eq(1_000_000 + 12 * 3600, $claims['exp'], 'good for 12 hours');
    T::ok(str_starts_with($claims['sub'], 'mailto:') || str_starts_with($claims['sub'], 'https://'), 'says who to contact');
    $ok = openssl_verify($m[1] . '.' . $m[2], raw_sig_to_der(\Library\Push::b64d($m[3])), \Library\Push::publicPem(\Library\Push::b64d($key)), OPENSSL_ALGO_SHA256);
    T::eq(1, $ok, 'the ES256 signature checks out with our public key');
};

$tests['members turn phone reminders on, test them and turn them off'] = function () {
    [$m] = member_library();
    $phone = fake_phone();

    // Staff can't add a phone to a member.
    T::eq(401, T::json('/me/push', ['endpoint' => FCM . 'x'])['status'], 'staff cannot use the member page');

    member_sign_in('9840011111', '1234');
    $page = T::req('GET', '/me/profile')->body;
    T::ok(str_contains($page, 'data-push') && str_contains($page, 'data-key="' . T::app()->push()->publicKey() . '"'), 'profile offers reminders with the library key');
    T::ok(str_contains($page, 'Add to Home Screen'), 'iPhone hint is there');
    T::ok(str_contains(T::req('GET', '/me')->body, 'data-mode="prompt"'), 'home page can ask too');

    foreach (['http://fcm.googleapis.com/x', 'https://evil.example/push', 'https://localhost/x', 'https://fcm.googleapis.com.evil.example/x', 'https://fcm.googleapis.com:8443/x'] as $bad) {
        T::eq(422, subscribe_phone($phone, $bad)['status'], "refuses $bad");
    }
    T::eq(422, T::json('/me/push', ['endpoint' => FCM . 'a', 'p256dh' => 'short', 'auth' => 'x'])['status'], 'refuses bad keys');
    T::eq(0, T::app()->push()->count($m), 'nothing saved');

    $r = T::req('POST', '/me/push', [
        'endpoint' => FCM . 'phone-1', 'p256dh' => \Library\Push::b64u($phone['public']), 'auth' => \Library\Push::b64u($phone['auth']),
    ], ['accept' => 'application/json', 'host' => 'library.example.org', 'x-forwarded-proto' => 'https']);
    T::eq(200, $r->status, 'reminders on');
    T::eq(1, T::app()->push()->count($m), 'one phone');
    T::eq('https://library.example.org', T::app()->settings()->get('site_url'), 'remembers the app address for the push services');
    T::ok(subscribe_phone($phone, FCM . 'phone-1')['ok'] ?? false, 'turning on again is fine');
    T::eq(1, T::app()->push()->count($m), 'still one phone');
    T::eq('https://library.example.org', T::app()->push()->subject(), 'push services can reach the library at its own address');

    $j = T::json('/me/push/test');
    T::ok($j['ok'] ?? false, 'test sent');
    $sent = T::$pushed[0];
    T::eq(FCM . 'phone-1', $sent['url'], 'to the phone address');
    T::eq('aes128gcm', $sent['headers']['Content-Encoding'], 'encrypted as phones expect');
    T::ok(str_starts_with($sent['headers']['Authorization'], 'vapid t='), 'signed');
    T::ok((int) $sent['headers']['TTL'] > 0, 'kept for a phone that is switched off');
    $msg = phone_reads($phone, $sent['body']);
    T::eq('Sivakasi Public Library', $msg['title'] ?? null, 'the phone reads the library name');
    T::ok(str_contains($msg['body'] ?? '', 'Reminders work'), 'and the test words');

    // The phone removed the app: the push service says gone, so we forget it.
    T::$pushStatus[FCM . 'phone-1'] = 410;
    T::eq(422, T::json('/me/push/test')['status'], 'test says it did not reach the phone');
    T::eq(0, T::app()->push()->count($m), 'phone forgotten');

    subscribe_phone($phone, FCM . 'phone-2');
    T::$pushStatus[FCM . 'phone-2'] = 500;
    for ($i = 0; $i < 4; $i++) {
        T::json('/me/push/test');
    }
    T::eq(1, T::app()->push()->count($m), 'a few failures are forgiven');
    T::json('/me/push/test');
    T::eq(0, T::app()->push()->count($m), 'five in a row and it is dropped');

    subscribe_phone($phone, FCM . 'phone-3');
    sign_in('9876543210', '2468');
    T::ok(str_contains(T::req('GET', "/members/$m")->body, 'On, 1 phone'), 'staff see reminders are on');
    member_sign_in('9840011111', '1234');
    T::ok(T::json('/me/push/off', ['endpoint' => FCM . 'phone-3'])['ok'] ?? false, 'turned off');
    T::eq(0, T::app()->push()->count($m), 'no phones');
};

$tests['daily phone alerts for books due soon and late books'] = function () {
    [$m, $b] = member_library();
    $lib = T::lib();
    $b2 = $lib->saveBook(['title' => 'Sivagamiyin Sabatham']);
    $b3 = $lib->saveBook(['title' => 'Parthiban Kanavu']);
    $b4 = $lib->saveBook(['title' => 'Someone Else']);
    $other = $lib->saveMember(['name' => 'No Phone', 'phone' => '9840022222']);
    $tomorrow = date('Y-m-d', strtotime('+1 day'));
    $lib->lend($m, $b, $tomorrow, null);
    $lib->lend($m, $b2, $tomorrow, null);
    $late = $lib->lend($m, $b3, date('Y-m-d', strtotime('+7 days')), null);
    T::db()->run('UPDATE loans SET due_on = ? WHERE id = ?', [date('Y-m-d', strtotime('-3 days')), $late]);
    $lib->lend($other, $b4, $tomorrow, null);

    T::eq(0, T::lib()->pushReminders(), 'no phones, nothing sent');
    T::eq(0, count(T::$pushed), 'not even tried');

    $phone = fake_phone();
    member_sign_in('9840011111', '1234');
    subscribe_phone($phone, FCM . 'meena');
    T::app()->settings()->set('push_base', '/library');

    T::eq(1, T::lib()->pushReminders(), 'one member reached');
    T::eq(2, count(T::$pushed), 'one due alert and one late alert');
    $due = phone_reads($phone, T::$pushed[0]['body']);
    $lateMsg = phone_reads($phone, T::$pushed[1]['body']);
    T::eq('Sivakasi Public Library: 2 books due back tomorrow', $due['title'] ?? null, 'books due tomorrow in one message');
    T::ok(str_contains($due['body'], '"Ponniyin Selvan" and "Sivagamiyin Sabatham" are due back tomorrow'), 'names both books');
    T::ok(str_contains($due['body'], 'Add a week in the app'), 'mentions adding a week online');
    T::eq('/library/me', $due['url'] ?? null, 'tapping it opens the member app');
    T::eq('Sivakasi Public Library: A library book is late', $lateMsg['title'] ?? null, 'late alert');
    T::ok(str_contains($lateMsg['body'], '"Parthiban Kanavu" was due on') && str_contains($lateMsg['body'], 'Please bring it back soon'), 'late alert names the book');

    T::$pushed = [];
    T::eq(0, T::lib()->pushReminders(), 'nothing twice on the same day');
    T::eq(0, count(T::$pushed), 'no repeats');

    // A week later the late book is reminded again.
    T::db()->run("UPDATE push_log SET sent_on = ? WHERE kind = 'late'", [date('Y-m-d', strtotime('-7 days'))]);
    T::lib()->pushReminders();
    T::eq(1, count(T::$pushed), 'late book reminded again after a week');

    // A new due date after a week was added gets its own reminder.
    T::$pushed = [];
    $l1 = (int) T::db()->value('SELECT id FROM loans WHERE book_id = ?', [$b]);
    T::db()->run('UPDATE loans SET due_on = ? WHERE id = ?', [date('Y-m-d', strtotime('+8 days')), $l1]);
    T::lib()->pushReminders();
    T::eq(0, count(T::$pushed), 'not until the new date is near');
    T::db()->run("UPDATE push_log SET due_on = '2000-01-01' WHERE loan_id = ?", [$l1]);
    T::db()->run('UPDATE loans SET due_on = ? WHERE id = ?', [$tomorrow, $l1]);
    T::lib()->pushReminders();
    T::eq(1, count(T::$pushed), 'reminded for the new due date');
    T::eq('Sivakasi Public Library: Book due back tomorrow', phone_reads($phone, T::$pushed[0]['body'])['title'] ?? null, 'one book this time');

    // Returned books and switched-off accounts get nothing.
    T::$pushed = [];
    T::db()->run('DELETE FROM push_log');
    T::db()->run("UPDATE members SET status = 'inactive' WHERE id = ?", [$m]);
    T::lib()->pushReminders();
    T::eq(0, count(T::$pushed), 'deactivated account gets no alerts');
    T::db()->run("UPDATE members SET status = 'active' WHERE id = ?", [$m]);
    T::db()->run('UPDATE loans SET returned_at = ? WHERE member_id = ?', [now(), $m]);
    T::lib()->pushReminders();
    T::eq(0, count(T::$pushed), 'returned books get no alerts');
};

$tests['members see due and late books first on their home screen'] = function () {
    [$m, $b] = member_library();
    $lib = T::lib();
    $b2 = $lib->saveBook(['title' => 'Late One']);
    $b3 = $lib->saveBook(['title' => 'Far Away']);
    member_sign_in('9840011111', '1234');
    T::ok(!str_contains(T::req('GET', '/me')->body, 'data-due-notices'), 'no notice with no books');

    $lib->lend($m, $b3, date('Y-m-d', strtotime('+10 days')), null);
    T::ok(!str_contains(T::req('GET', '/me')->body, 'data-due-notices'), 'no notice for a book due later');

    $lib->lend($m, $b, date('Y-m-d', strtotime('+1 day')), null);
    $page = T::req('GET', '/me')->body;
    T::ok(str_contains($page, '"Ponniyin Selvan" is due back tomorrow'), 'due tomorrow notice');
    T::ok(str_contains($page, 'add a week below'), 'points to adding a week');

    $l = $lib->lend($m, $b2, date('Y-m-d', strtotime('+7 days')), null);
    T::db()->run('UPDATE loans SET due_on = ? WHERE id = ?', [date('Y-m-d', strtotime('-2 days')), $l]);
    $page = T::req('GET', '/me')->body;
    T::ok(str_contains($page, '"Late One" is late') && str_contains($page, 'Please bring it back to the library'), 'late notice');
    T::ok(strpos($page, 'notice-late') < strpos($page, 'notice-warn'), 'late first');
    T::ok(!str_contains($page, '"Far Away"'), 'the far book is not in the notices');

    $a = T::lib()->memberAlerts($m);
    T::eq(1, count($a['late']), 'one late');
    T::eq(1, count($a['soon']), 'one soon');
};

$tests['the desk sends free reminders from its own WhatsApp'] = function () {
    [$m, $b] = member_library();
    $lib = T::lib();
    $b2 = $lib->saveBook(['title' => 'Due Soon & Co']);
    $b3 = $lib->saveBook(['title' => 'Far Away']);
    $l = $lib->lend($m, $b, date('Y-m-d', strtotime('+7 days')), null);
    T::db()->run('UPDATE loans SET due_on = ? WHERE id = ?', [date('Y-m-d', strtotime('-3 days')), $l]);
    $lib->lend($m, $b2, date('Y-m-d', strtotime('+1 day')), null);
    $lib->lend($m, $b3, date('Y-m-d', strtotime('+12 days')), null);

    T::eq('https://wa.me/919840011111', whatsapp_url('+919840011111'), 'full number');
    T::eq('https://wa.me/919840011111', whatsapp_url('98400 11111'), 'a 10 digit number gets +91');
    T::eq('https://wa.me/447700900123?text=Hi%20there', whatsapp_url('+44 7700 900123', 'Hi there'), 'other countries and the text');

    $text = T::lib()->whatsAppText(T::lib()->loan($l), 'Meena Kumari');
    T::ok(str_starts_with($text, 'Hello Meena, this is Sivakasi Public Library.'), 'greets by first name, from the library');
    T::ok(str_contains($text, '"Ponniyin Selvan" was due back on'), 'late wording');
    $soon = T::lib()->whatsAppText(['title' => 'X', 'due_on' => date('Y-m-d', strtotime('+1 day'))], 'Meena');
    T::ok(str_contains($soon, 'is due back tomorrow ('), 'due soon wording');

    $late = T::req('GET', '/late')->body;
    T::ok(str_contains($late, 'https://wa.me/919840011111?text=Hello%20Meena'), 'late list has a WhatsApp reminder');
    T::ok(str_contains($late, 'target="_blank" rel="noopener"'), 'opens WhatsApp, not inside the app');
    T::ok(str_contains($late, 'data-return'), 'swipe to return still there');

    $page = T::req('GET', "/members/$m")->body;
    T::eq(2, substr_count($page, 'Remind on WhatsApp'), 'member page: the late book and the one due tomorrow, not the far one');
    T::ok(str_contains($page, 'Due%20Soon%20%26%20Co'), 'title is safely encoded in the link');
    T::ok(str_contains($page, 'class="act is-wa" href="https://wa.me/919840011111"'), 'open a chat from the phone number');
    T::ok(str_contains($page, 'App reminders</dt><dd>Off'), 'reminders off for this member');

    T::ok(str_contains(T::req('GET', "/books/$b")->body, 'Remind Meena on WhatsApp'), 'late book details have it too');
    T::ok(!str_contains(T::req('GET', "/books/$b3")->body, 'on WhatsApp'), 'not for a book due much later');
};

/* ---------------------------------------------------- Inside the phone app (AppifyWeb24) */

const APPIFY_UA = 'Mozilla/5.0 (Linux; Android 14; Pixel 7 Build/UQ1A; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/126.0 Mobile Safari/537.36 AppifyWeb24/2.1';

$tests['the app knows when it is open inside the phone app'] = function () {
    setup_library();
    sign_in('9876543210', '2468');

    $web = T::req('GET', '/dashboard');
    T::ok(str_contains($web->body, '<html lang="en">'), 'a browser gets the plain page');
    T::ok(str_contains($web->body, 'Add to Home screen'), 'and the install hint while the library is empty');
    T::ok(!isset($web->headers['Set-Cookie']), 'no cookie for browsers');

    $app = T::req('GET', '/dashboard', [], ['user-agent' => APPIFY_UA]);
    T::ok(str_contains($app->body, '<html lang="en" class="in-app">'), 'the AppifyWeb24 app is recognised by its user agent');
    T::ok(!str_contains($app->body, 'Add to Home screen'), 'no "Add to Home screen" hint inside the app');

    $start = T::req('GET', '/dashboard?app=1');
    T::ok(str_contains($start->body, 'class="in-app"'), 'the app start address ?app=1 counts too');
    T::ok(str_starts_with($start->headers['Set-Cookie'] ?? '', 'library_app=1; Path=/;'), 'and is remembered with a cookie');
    T::ok(str_contains(T::req('GET', '/books', [], ['cookie' => 'library_session=x; library_app=1'])->body, 'class="in-app"'), 'later pages know from the cookie');
    $off = T::req('GET', '/dashboard?app=0', [], ['cookie' => 'library_app=1']);
    T::ok(!str_contains($off->body, 'class="in-app"'), '?app=0 goes back to the browser look');
    T::ok(str_contains($off->headers['Set-Cookie'] ?? '', 'Max-Age=0'), 'and forgets the cookie');
    T::ok(!str_contains(T::req('GET', '/dashboard', [], ['user-agent' => 'Mozilla/5.0 (Linux; Android 14; wv) Chrome/126 Mobile'])->body, 'class="in-app"'), 'other in-app browsers are not taken for it');

    // Another wrapper's name can be set in config.php.
    $other = new \Library\Request('GET', '/', [], [], ['user-agent' => 'Mozilla/5.0 MyShellApp/1.0']);
    T::ok(\Library\AppShell::detect($other, ['ua' => ['MyShellApp']])->inApp, 'a word set in config.php is recognised');
    T::ok(!\Library\AppShell::detect($other)->inApp, 'not by default');
};

$tests['every page follows the phone\'s dark mode and works offline'] = function () {
    setup_library();
    sign_in('9876543210', '2468');
    $page = T::req('GET', '/books')->body;
    T::ok(str_contains($page, '<meta name="color-scheme" content="light dark">'), 'pages say they have a dark look');
    T::ok(str_contains($page, 'media="(prefers-color-scheme: dark)"'), 'the status bar colour follows dark mode');
    T::ok(str_contains($page, 'data-who="s1"'), 'the page says who is signed in, so a shared phone drops the last person\'s saved lists');
    $css = (string) file_get_contents(APP_ROOT . '/public/assets/app.css');
    T::ok(str_contains($css, '@media (prefers-color-scheme: dark)'), 'styles have a dark set');
    T::ok(!preg_match('/background: var\(--primary\); color: #fff/', $css), 'text on teal buttons follows the dark set');
    // Phones: the page never slides sideways or zooms itself in.
    T::ok(str_contains($page, 'name="viewport" content="width=device-width, initial-scale=1'), 'pages fit the phone\'s width');
    T::ok(str_contains($css, 'html, body { max-width: 100%; overflow-x: clip; overscroll-behavior-x: none; }'), 'nothing can drag the page sideways on a phone');
    T::ok(str_contains($css, 'html.in-app, html.is-installed { overscroll-behavior-y: none; }'), 'inside the phone app a pull does not bounce and leave a gap');
    $allCss = $css . (string) file_get_contents(APP_ROOT . '/public/assets/desk.css');
    T::ok(!str_contains($allCss, '100vw'), 'no box is sized to the screen width, which can be wider than the page');
    preg_match_all('/([^{}]*(?:input|textarea|select)[^{}]*)\{([^{}]*)\}/', $allCss, $rules, PREG_SET_ORDER);
    $tiny = array_filter($rules, static fn (array $r): bool => !str_contains($r[1], 'placeholder') && !str_contains($r[1], 'check')
        && preg_match('/font-size:\s*(\d+)px/', $r[2], $m) && (int) $m[1] < 16);
    T::ok($tiny === [], 'typing boxes use 16px text or more, so an iPhone does not zoom in on them' . ($tiny ? ': ' . trim(reset($tiny)[1]) : ''));
    $sw = (string) file_get_contents(APP_ROOT . '/public/sw.js');
    T::ok(str_contains($sw, "const PAGES = 'library-pages'") && str_contains($sw, '/^books$/') && str_contains($sw, '/^members$/'), 'the book and member lists are kept for offline use');
    T::ok(str_contains($sw, "/\/(login|logout)$/"), 'kept pages are dropped on sign in and sign out');
    T::ok(str_contains((string) file_get_contents(APP_ROOT . '/public/assets/app.js'), 'window.LibraryApp'), 'the phone app can hand over its push token');
};

$tests['inside the phone app, reminders go through the app\'s own push'] = function () {
    [$m, $b] = member_library();
    $lib = T::lib();
    $lib->lend($m, $b, date('Y-m-d', strtotime('+1 day')), null);
    $token = 'fcm:APA91bHPRgkF3JUikC4ENAHEeMrd41Zxv3hVZjC9KtT8OvPVGJ-hQMRKRrZuJAEcl7B338qju59zJMjw2DELjzEvxwYv7hH5Ynpc1ODQ0aT4U4OFEeco8ohsN5PjL1iC2dNtk2BAokeMCg2ZXKqpc8FXKmhX94kIxQ';

    // Until the app's push service is plugged in, the app shows no reminder card.
    member_sign_in('9840011111', '1234');
    $page = T::req('GET', '/me/profile', [], ['user-agent' => APPIFY_UA])->body;
    T::ok(!str_contains($page, 'data-push'), 'no reminder card in the app before its push service is set up');
    T::ok(str_contains($page, 'data-member="' . $m . '"'), 'the page says which member is signed in');
    T::ok(str_contains(T::req('GET', '/me/profile')->body, 'data-key="'), 'browsers still get web push');

    // The app hands over its token; the library keeps it even before sending works.
    T::ok(T::json('/me/app-push', ['token' => $token, 'platform' => 'android'])['ok'] ?? false, 'token taken');
    T::eq(1, T::app()->appPush()->count($m), 'one phone with the app');
    T::eq(0, $lib->pushReminders(), 'nothing sent while the push service is not set up');
    T::eq(422, T::json('/me/app-push', ['token' => 'has spaces <script>'])['status'], 'refuses a token that is not one');
    T::eq(422, T::json('/me/app-push', ['token' => 'short'])['status'], 'and one too short');

    T::$appPush = true;
    $page = T::req('GET', '/me/profile', [], ['user-agent' => APPIFY_UA])->body;
    T::ok(str_contains($page, 'data-push-app') && str_contains($page, 'data-phones="1"'), 'the app gets its own reminder card');
    T::ok(!str_contains($page, 'Add to Home Screen'), 'without the iPhone install steps');
    T::ok(str_contains(T::req('GET', '/me', [], ['user-agent' => APPIFY_UA])->body, 'data-mode="prompt"'), 'home page can ask in the app too');

    $j = T::json('/me/push/test');
    T::ok($j['ok'] ?? false, 'test reminder reaches the app');
    T::eq($token, T::$appSent[0]['token'] ?? null, 'sent to the app token');
    T::eq('android', T::$appSent[0]['platform'] ?? null, 'for an Android phone');
    T::eq(0, count(T::$pushed), 'no web push tried for it');

    T::$appSent = [];
    T::app()->settings()->set('push_base', '/library');
    T::eq(1, T::lib()->pushReminders(), 'daily reminder reaches the member in the app');
    T::eq('Sivakasi Public Library: Book due back tomorrow', T::$appSent[0]['title'] ?? null, 'same words as web push');
    T::eq('/library/me', T::$appSent[0]['url'] ?? null, 'opens the member app');
    T::eq(0, T::lib()->pushReminders(), 'nothing twice');

    sign_in('9876543210', '2468');
    T::ok(str_contains(T::req('GET', "/members/$m")->body, 'App reminders</dt><dd>On, 1 phone'), 'the desk sees reminders are on');

    // The same phone signing in as someone else moves to them.
    $other = T::lib()->saveMember(['name' => 'Ravi', 'phone' => '9840033333', 'pin' => '5555']);
    member_sign_in('9840033333', '5555');
    T::json('/me/app-push', ['token' => $token, 'platform' => 'android']);
    T::eq(0, T::app()->appPush()->count($m), 'no longer Meena\'s');
    T::eq(1, T::app()->appPush()->count($other), 'now Ravi\'s');

    // The app was removed from the phone: the push service says so, and we forget it.
    T::$appAnswer[$token] = 'gone';
    T::eq(422, T::json('/me/push/test')['status'], 'test says it did not arrive');
    T::eq(0, T::app()->appPush()->count($other), 'token forgotten');

    // Turning it off in the app.
    T::$appAnswer = [];
    T::json('/me/app-push', ['token' => $token, 'platform' => 'ios']);
    T::ok(T::json('/me/app-push/off', ['token' => $token])['ok'] ?? false, 'turned off');
    T::eq(0, T::app()->appPush()->count($other), 'no phones left');
    T::eq(401, (member_sign_in('9840033333', '0000') && true) ? T::json('/me/app-push', ['token' => $token])['status'] : 0, 'must be signed in as a member');
};

$tests['AppifyWeb24 sends a member\'s reminders to that member only'] = function () {
    T::$appConfig = ['driver' => 'appifyweb24', 'token' => 'test-app-token'];
    T::boot();
    [$m, $b] = member_library();
    T::app()->settings()->set('site_url', 'https://library.example.com/library');
    T::app()->settings()->set('push_base', '/library');
    $lib = T::lib();
    $lib->lend($m, $b, date('Y-m-d', strtotime('+1 day')), null);

    member_sign_in('9840011111', '1234');
    T::ok(str_contains(T::req('GET', '/me')->body, 'data-name="Meena Kumari"'), 'the page has the member\'s name for the app');
    T::ok(T::json('/me/app-push', ['token' => 'member-' . $m, 'platform' => 'android'])['ok'] ?? false, 'the app\'s member id is kept');

    // Without the field that sends to one user, nothing goes out: the plain notify call reaches everyone.
    T::ok(!T::app()->appPush()->enabled(), 'not on without a one-user field');
    T::eq(0, T::lib()->pushReminders(), 'no reminder sent');
    T::eq(0, count(T::$appifyCalls), 'notify API not called');
    T::ok(!str_contains(T::req('GET', '/me/profile', [], ['user-agent' => APPIFY_UA])->body, 'data-push-app'), 'and the app shows no reminder card');

    T::$appConfig = ['driver' => 'appifyweb24', 'token' => '', 'user_field' => 'user_id'];
    T::boot();
    T::ok(!T::app()->appPush()->enabled(), 'not on without the app token either');

    T::$appConfig = ['driver' => 'appifyweb24', 'token' => 'test-app-token', 'user_field' => 'user_id'];
    T::boot();
    T::ok(T::app()->appPush()->enabled(), 'on with the token and the one-user field');
    T::app()->settings()->set('site_url', 'https://library.example.com/library');
    T::app()->settings()->set('push_base', '/library');
    T::eq(1, T::lib()->pushReminders(), 'due reminder sent');
    $call = T::$appifyCalls[0] ?? [];
    T::eq(\Library\AppPush::APPIFY_ENDPOINT, $call['url'] ?? null, 'to the notify API');
    T::ok(in_array('X-App-Token: test-app-token', $call['headers'] ?? [], true), 'with the app token header');
    T::eq('Sivakasi Public Library: Book due back tomorrow', $call['body']['title'] ?? null, 'title');
    T::ok(($call['body']['body'] ?? '') !== '', 'body');
    T::eq('https://library.example.com/library/me', $call['body']['url'] ?? null, 'full link to the member\'s books');
    T::eq('member-' . $m, $call['body']['user_id'] ?? null, 'only to this member');

    // The service turns the app token down: not the phone's fault, keep it.
    T::$appifyStatus = 401;
    for ($i = 0; $i < 6; $i++) {
        T::app()->appPush()->toMember($m, ['title' => 'x', 'body' => 'y']);
    }
    T::eq(1, T::app()->appPush()->count($m), 'a wrong app token does not drop members');
    T::$appifyStatus = 404;
    for ($i = 0; $i < 5; $i++) {
        T::app()->appPush()->toMember($m, ['title' => 'x', 'body' => 'y']);
    }
    T::eq(0, T::app()->appPush()->count($m), 'a member the app no longer knows is dropped after 5 tries');

    $js = (string) file_get_contents(APP_ROOT . '/public/assets/app.js');
    T::ok(str_contains($js, 'updateUserIdentity(id') && str_contains($js, 'clearUserIdentity()'), 'pages tell the app who signed in and out');
};

/* ---------------------------------------------------- Design refresh: covers, due dates, fonts, the library's look */

/** A see-through PNG logo of the given size, as a phone would pick it. */
function logo_png(int $w = 600, int $h = 300): array
{
    $img = imagecreatetruecolor($w, $h);
    imagesavealpha($img, true);
    imagealphablending($img, false);
    imagefill($img, 0, 0, (int) imagecolorallocatealpha($img, 0, 0, 0, 127));
    imagefilledrectangle($img, (int) ($w / 4), (int) ($h / 4), (int) ($w * 3 / 4), (int) ($h * 3 / 4), (int) imagecolorallocate($img, 157, 23, 77));
    $tmp = tempnam(sys_get_temp_dir(), 'logo');
    imagepng($img, $tmp);
    return ['name' => 'logo.png', 'type' => 'image/png', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => filesize($tmp)];
}

/** A square PNG icon, as the phone makes it from the logo. */
function icon_png(int $size): array
{
    $img = imagecreatetruecolor($size, $size);
    imagefill($img, 0, 0, (int) imagecolorallocate($img, 255, 255, 255));
    $tmp = tempnam(sys_get_temp_dir(), 'icon');
    imagepng($img, $tmp);
    return ['name' => "icon-$size.png", 'type' => 'image/png', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => filesize($tmp)];
}

$tests['late lists and member pages show book covers'] = function () {
    setup_library();
    $lib = T::lib();
    $m = $lib->saveMember(['name' => 'Ravi Shankar', 'phone' => '9840022222']);
    T::upload('/books', ['title' => 'Sivagamiyin Sabatham'], ['cover' => T::photo(600, 800)]);
    $b = (int) T::db()->value('SELECT id FROM books');
    $loan = $lib->lend($m, $b, date('Y-m-d', strtotime('+7 days')), null);
    T::db()->run('UPDATE loans SET due_on = ? WHERE id = ?', [date('Y-m-d', strtotime('-3 days')), $loan]);
    $cover = 'src="/books/' . $b . '/cover?v=';
    T::ok(str_contains(T::req('GET', '/dashboard')->body, $cover), 'the late list on Home shows the cover');
    $late = T::req('GET', '/late')->body;
    T::ok(str_contains($late, $cover) && str_contains($late, 'Ravi Shankar'), 'the late page shows the cover and who has it');
    T::ok(str_contains(T::req('GET', "/members/$m")->body, $cover), 'the member\'s page shows covers of their books');
};

$tests['staff home shows the books due back today'] = function () {
    setup_library();
    $lib = T::lib();
    $m = $lib->saveMember(['name' => 'Kavya Raman', 'phone' => '9840033333']);
    $b = $lib->saveBook(['title' => 'Kurinji Malar']);
    $b2 = $lib->saveBook(['title' => 'Not today']);
    $page = T::req('GET', '/dashboard')->body;
    T::ok(str_contains($page, 'Due back today') && str_contains($page, 'No books are due back today.'), 'an empty day says so');
    $lib->lend($m, $b, today(), null);
    $lib->lend($m, $b2, date('Y-m-d', strtotime('+5 days')), null);
    T::eq(1, $lib->stats()['due_today'], 'one book due today');
    $due = $lib->dueTodayLoans();
    T::eq(1, count($due), 'only today\'s book is listed');
    T::eq('Kurinji Malar', $due[0]['title'], 'today\'s book');
    $page = T::req('GET', '/dashboard')->body;
    T::ok(str_contains($page, 'data-due-today') && str_contains($page, 'Kurinji Malar'), 'Home shows today\'s book in the Due today strip');
    T::ok(!str_contains($page, '>Not today<'), 'books due later are not in the strip');
    T::ok(str_contains($page, 'class="day-grid"'), 'Due today sits beside Late returns');
    T::ok(str_contains($page, 'https://wa.me/919840033333?text='), 'a WhatsApp reminder is one tap away');
    T::ok(str_contains($page, 'class="count-pill">1<'), 'the count shows');
};

$tests['members see each book as a card with a countdown'] = function () {
    $t = '2026-12-14';
    $c = \Library\Library::dueCountdown('2026-12-21', '2026-12-07 10:00:00', $t);
    T::eq(['ok', 'Due in 7 days', 7, 50], [$c['tone'], $c['label'], $c['days'], $c['progress']], 'a week left, half the loan used');
    $c = \Library\Library::dueCountdown('2026-12-17', '2026-12-03 10:00:00', $t);
    T::eq(['soon', 'Due in 3 days'], [$c['tone'], $c['label']], 'three days left is soon');
    T::eq('Due tomorrow', \Library\Library::dueCountdown('2026-12-15', '2026-12-01', $t)['label'], 'tomorrow');
    $c = \Library\Library::dueCountdown('2026-12-14', '2026-11-30', $t);
    T::eq(['today', 'Due today', 100], [$c['tone'], $c['label'], $c['progress']], 'today');
    $c = \Library\Library::dueCountdown('2026-12-12', '2026-11-28', $t);
    T::eq(['late', '2 days late', -2, 100], [$c['tone'], $c['label'], $c['days'], $c['progress']], 'late');
    T::eq(0, \Library\Library::dueCountdown('2026-12-28', '2026-12-14 09:00:00', $t)['progress'], 'lent today: nothing used yet');

    [$m, $b] = member_library();
    $lib = T::lib();
    $b2 = $lib->saveBook(['title' => 'Kadal Pura', 'author' => 'Sandilyan']);
    $lib->lend($m, $b, date('Y-m-d', strtotime('+2 days')), null);
    $loan = $lib->lend($m, $b2, date('Y-m-d', strtotime('+7 days')), null);
    T::db()->run('UPDATE loans SET due_on = ? WHERE id = ?', [date('Y-m-d', strtotime('-1 day')), $loan]);
    member_sign_in('9840011111', '1234');
    $page = T::req('GET', '/me')->body;
    T::ok(str_contains($page, 'class="loan-cards"'), 'books show as cards');
    T::ok(str_contains($page, 'loan-card is-soon') && str_contains($page, 'Due in 2 days'), 'a book due soon is amber with a countdown');
    T::ok(str_contains($page, 'loan-card is-late') && str_contains($page, '1 day late'), 'a late book is marked late');
    T::ok(str_contains($page, '<progress class="due-bar'), 'each card shows how much of the loan time has gone');
    T::ok(str_contains($page, 'Sandilyan'), 'the card shows the author');
};

$tests['fonts come with the app, with Tamil ready'] = function () {
    setup_library();
    $page = T::req('GET', '/dashboard')->body;
    T::ok(!str_contains($page, 'fonts.googleapis.com') && !str_contains($page, 'fonts.gstatic.com'), 'no Google Fonts call');
    T::ok(!str_contains($page, 'as="font"'), 'nothing to preload: English uses the phone\'s own font');
    $css = (string) file_get_contents(APP_ROOT . '/public/assets/app.css');
    T::ok(!str_contains($css, 'url(fonts/inter-latin.woff2)'), 'Inter is no longer downloaded');
    foreach (['space-grotesk-latin', 'noto-sans-tamil'] as $f) {
        $file = APP_ROOT . "/public/assets/fonts/$f.woff2";
        T::ok(is_file($file) && str_starts_with((string) file_get_contents($file, false, null, 0, 4), 'wOF2'), "$f.woff2 is in the app");
        T::ok(str_contains($css, "url(fonts/$f.woff2)"), "$f is used by the styles");
    }
    T::ok(str_contains($css, 'unicode-range: U+0964-0965, U+0B82-0BFA'), 'the Tamil font loads only for Tamil letters');
    T::ok(str_contains($css, '--font: -apple-system, BlinkMacSystemFont, system-ui') && str_contains($css, '"Noto Sans Tamil"'), 'the phone\'s own font, and Tamil text uses Noto Sans Tamil');
    $index = (string) file_get_contents(APP_ROOT . '/public/index.php');
    T::ok(!str_contains($index, 'googleapis') && !str_contains($index, 'gstatic') && str_contains($index, "font-src 'self'"), 'the security policy allows only the app\'s own fonts');
    $sw = (string) file_get_contents(APP_ROOT . '/public/sw.js');
    T::ok(str_contains($sw, "'assets/fonts/noto-sans-tamil.woff2'") && !str_contains($sw, 'inter-latin'), 'the fonts are kept for offline use');
    foreach (['Inter', 'SpaceGrotesk', 'NotoSansTamil'] as $f) {
        T::ok(str_contains((string) @file_get_contents(APP_ROOT . "/public/assets/fonts/OFL-$f.txt"), 'SIL Open Font License'), "$f licence is included");
    }
};

$tests['the library picks its own colour'] = function () {
    T::eq('#AABBCC', \Library\Brand::normalize('#abc'), 'short colours');
    T::eq('#1D4F91', \Library\Brand::normalize('1d4f91'), 'without #');
    T::eq(null, \Library\Brand::normalize('red; }'), 'nothing else');
    foreach (['#0F6E64', '#FFEB3B', '#9D174D', '#000000', '#FFFFFF', '#3CC2B0'] as $hex) {
        $p = \Library\Brand::palette($hex);
        T::ok(\Library\Brand::contrast($p['light']['--primary'], '#FFFFFF') >= 4.5, "$hex: buttons and links are readable in light mode");
        T::ok(\Library\Brand::contrast($p['light']['--primary-ink'], $p['light']['--primary-soft']) >= 4.5, "$hex: text on the soft colour is readable");
        T::ok(\Library\Brand::contrast($p['dark']['--primary'], '#1A1F23') >= 6, "$hex: readable in dark mode");
        T::ok(\Library\Brand::contrast($p['dark']['--on-primary'], $p['dark']['--primary']) >= 4.5, "$hex: text on dark-mode buttons is readable");
    }
    T::eq('#0F6E64', \Library\Brand::palette('#0F6E64')['light']['--primary'], 'the standard teal stays as it is');

    setup_library();
    $page = T::req('GET', '/dashboard')->body;
    T::ok(!str_contains($page, 'brand.css'), 'the standard look needs no extra stylesheet');
    T::ok(str_contains($page, '<meta name="theme-color" content="#0F6E64" media="(prefers-color-scheme: light)">'), 'standard status bar colour');
    T::ok(str_contains(T::req('GET', '/settings/look')->body, 'data-set-color="#9D174D"'), 'the admin sees ready-made colours');

    T::req('POST', '/settings/look', ['brand_color' => '#9d174d']);
    T::eq('#9D174D', T::boot()->settings()->get('brand_color'), 'colour saved');
    $page = T::req('GET', '/dashboard')->body;
    T::ok((bool) preg_match('#<link rel="stylesheet" href="/brand\.css\?v=([a-f0-9]{8})">#', $page, $v), 'pages load the library\'s colour');
    T::ok(str_contains($page, '<meta name="theme-color" content="#9D174D" media="(prefers-color-scheme: light)">'), 'the status bar takes the colour');
    $css = T::req('GET', '/brand.css?v=' . ($v[1] ?? ''));
    T::ok(str_contains($css->headers['Content-Type'] ?? '', 'text/css'), 'served as a stylesheet');
    T::ok(str_contains($css->body, '--primary: #9D174D;') && str_contains($css->body, '@media (prefers-color-scheme: dark)'), 'light and dark colours');
    T::ok(str_contains($css->headers['Cache-Control'] ?? '', 'immutable'), 'kept for good at its versioned address');
    T::ok(str_contains(T::req('GET', '/brand.css')->headers['Cache-Control'] ?? '', 'no-cache'), 'checked each time without a version');

    T::req('POST', '/settings/look', ['brand_color' => 'not a colour']);
    T::eq('#9D174D', T::boot()->settings()->get('brand_color'), 'a wrong colour is refused');

    T::req('POST', '/settings/staff', ['name' => 'Lakshmi', 'phone' => '9000000001', 'role' => 'librarian', 'pin' => '1357']);
    sign_in('9000000001', '1357');
    T::ok(!str_contains(T::req('GET', '/settings')->body, 'data-look') && T::req('GET', '/settings/look')->status === 403, 'librarians don\'t see the look settings');
    T::eq(403, T::req('POST', '/settings/look', ['brand_color' => '#000000'])->status, 'librarians can\'t change the look');
    T::eq('#9D174D', T::boot()->settings()->get('brand_color'), 'look unchanged');

    T::$session = [];
    $login = T::req('GET', '/login');
    T::ok(str_contains($login->body, 'brand.css'), 'the sign-in page has the library\'s colour too');
    T::eq(200, T::req('GET', '/brand.css')->status, 'the colour is public, for the sign-in page');
};

$tests['the library uploads its logo and it becomes the app icon'] = function () {
    setup_library();
    T::eq(200, T::req('GET', '/manifest.webmanifest')->status, 'the manifest is served by the app');
    $man = json_decode(T::req('GET', '/manifest.webmanifest')->body, true);
    T::eq('Sivakasi Public Library', $man['name'] ?? null, 'the app is named after the library');
    T::eq('icons/icon-192.png', $man['icons'][1]['src'] ?? null, 'standard icons without a logo');

    // The phone sends the shrunk logo with the three icons it made.
    $r = T::upload('/settings/look', ['brand_color' => '#1D4F91'], ['logo' => logo_png(), 'icon_192' => icon_png(192), 'icon_512' => icon_png(512), 'icon_maskable' => icon_png(512)]);
    T::eq(303, $r->status, 'look saved');
    $brand = T::boot()->brand();
    T::ok($brand->hasLogo() && $brand->hasIcons(), 'logo and icons kept');
    [$w, $h, $type] = getimagesize((string) $brand->logoPath());
    T::eq([512, 256, IMAGETYPE_PNG], [$w, $h, $type], 'a big logo is shrunk to 512 and stays a see-through PNG');
    $v = $brand->version();

    $page = T::req('GET', '/')->body;
    T::ok(str_contains($page, '<img class="logo" src="/brand/logo?v=' . $v . '"'), 'the header shows the logo');
    T::ok(str_contains($page, 'rel="apple-touch-icon" href="/brand/icon-512.png?v=' . $v . '"'), 'iPhone home screen icon is the logo');
    T::ok(str_contains($page, 'rel="manifest" href="/manifest.webmanifest?v=' . $v . '"'), 'the manifest address changes with the look');
    T::ok(str_contains(T::req('GET', '/settings/look')->body, 'Remove the logo'), 'the logo can be removed again');

    $man = json_decode(T::req('GET', '/manifest.webmanifest')->body, true);
    T::eq('brand/icon-192.png?v=' . $v, $man['icons'][0]['src'] ?? null, 'the app icon is the library\'s');
    T::eq('maskable', $man['icons'][2]['purpose'] ?? null, 'with a maskable icon for Android');
    T::eq('#1D4F91', $man['theme_color'] ?? null, 'the manifest takes the colour');
    T::eq('#1D4F91', $man['background_color'] ?? null, 'the opening (splash) screen takes the colour');

    // Anyone can load the look, even signed out: the sign-in page and the phone's home screen need it.
    T::$session = [];
    T::ok(str_contains(T::req('GET', '/login')->body, 'src="/brand/logo?v='), 'the sign-in page shows the logo');
    foreach (['/brand/logo', '/brand/icon-192.png', '/brand/icon-512.png', '/brand/icon-maskable.png'] as $p) {
        $res = T::req('GET', "$p?v=$v");
        T::eq(200, $res->status, "$p is public");
        T::eq('image/png', $res->headers['Content-Type'] ?? null, "$p is a PNG");
    }
    [$iw, $ih] = getimagesizefromstring(T::req('GET', '/brand/icon-512.png')->body);
    T::eq([512, 512], [$iw, $ih], 'the icon is square');

    // Icons that are missing or the wrong size are made on the server (when it has GD).
    sign_in('9876543210', '2468');
    $old = $brand->logoPath();
    T::upload('/settings/look', ['brand_color' => '#1D4F91'], ['logo' => logo_png(200, 200), 'icon_512' => icon_png(300)]);
    $brand = T::boot()->brand();
    T::ok($brand->hasIcons(), 'icons made on the server');
    [$iw] = getimagesize((string) $brand->iconPath('512'));
    T::eq(512, $iw, 'a wrong-sized icon is remade');
    T::ok(!is_file((string) $old), 'the old logo file is removed');

    $r = T::upload('/settings/look', ['brand_color' => '#1D4F91'], ['logo' => ['name' => 'x.png', 'type' => 'image/png', 'tmp_name' => (function () { $t = tempnam(sys_get_temp_dir(), 'bad'); file_put_contents($t, 'not a picture'); return $t; })(), 'error' => UPLOAD_ERR_OK, 'size' => 13]]);
    T::ok(T::boot()->brand()->hasLogo(), 'a file that is not a picture is refused and the logo stays');

    T::req('POST', '/settings/look', ['brand_color' => '#1D4F91', 'remove_logo' => '1']);
    $brand = T::boot()->brand();
    T::ok(!$brand->hasLogo() && !$brand->hasIcons(), 'logo removed');
    T::eq(404, T::req('GET', '/brand/logo')->status, 'no logo to serve');
    $man = json_decode(T::req('GET', '/manifest.webmanifest')->body, true);
    T::eq('icons/icon-192.png', $man['icons'][1]['src'] ?? null, 'the standard icons are back');
};

$tests['the look loads before setup and works offline'] = function () {
    T::fresh();
    T::eq(200, T::req('GET', '/manifest.webmanifest')->status, 'the manifest loads before setup');
    T::eq(303, T::req('GET', '/books')->status, 'other pages still go to setup');
    $sw = (string) file_get_contents(APP_ROOT . '/public/sw.js');
    T::ok(str_contains($sw, "const VERSION = 'library-v11'"), 'phones pick up the new cache');
    T::ok(str_contains($sw, '/\/brand(\.css$|\/)/'), 'the library\'s look is kept for offline use');
    $js = (string) file_get_contents(APP_ROOT . '/public/assets/app.js');
    T::ok(str_contains($js, 'function syncLook(doc)'), 'a saved look shows without a reload');
    T::ok(str_contains($js, "data.set('icon_' + key"), 'the phone sends the icons it made from the logo');
};


// ---------------------------------------------------------------- the desk (cash-machine style screens)

/** A library with two members and three books, signed in as staff. @return array{asha: int, bala: int, b1: int, b2: int, b3: int} */
function desk_library(): array
{
    setup_library();
    sign_in('9876543210', '2468');
    $lib = T::boot()->lib();
    $ids = [
        'asha' => $lib->saveMember(['name' => 'Asha Kumar', 'phone' => '9000000101']),
        'bala' => $lib->saveMember(['name' => 'Bala Murugan', 'phone' => '9000000102']),
        'b1' => $lib->saveBook(['title' => 'Ponniyin Selvan', 'author' => 'Kalki', 'shelf' => 'T-2', 'barcode' => '1001']),
        'b2' => $lib->saveBook(['title' => 'Sivagamiyin Sabatham', 'author' => 'Kalki', 'shelf' => 'T-3', 'barcode' => '1002']),
        'b3' => $lib->saveBook(['title' => 'Thirukkural', 'author' => 'Thiruvalluvar', 'shelf' => '', 'barcode' => '1003']),
    ];
    return $ids;
}

function card_of(int $memberId): string
{
    return (string) T::boot()->lib()->member($memberId)['card_no'];
}

$tests['the home screen has the two big jobs on top of everything else'] = function () {
    desk_library();
    $r = T::req('GET', '/');
    T::eq(200, $r->status, 'staff home opens');
    T::ok(str_contains($r->body, 'assets/desk.css') && str_contains($r->body, 'class="big2"'), 'the two jobs sit at the top');
    foreach (['/desk/issue', '/desk/return', '/books', '/members', '/settings', '/late'] as $href) {
        T::ok(str_contains($r->body, 'href="' . $href . '"'), "home links to $href");
    }
    T::eq(2, substr_count($r->body, '<a class="big-btn'), 'two big buttons, no more');
    T::ok(str_contains($r->body, 'புத்தகம் வழங்கு'), 'each button also says it in Tamil, small');
    T::ok(str_contains($r->body, 'name="lang" value="ta"'), 'language switch');
    T::ok(str_contains($r->body, 'class="tabbar"') && str_contains($r->body, 'Late returns') && str_contains($r->body, 'Due back today'), 'the tabs, the Today list and late returns are all there');
    T::ok(str_contains($r->body, 'class="tab-main"') && str_contains($r->body, 'href="/desk/issue" class="tab-main'), 'Lend is the raised tab in the middle');
    T::ok(!str_contains($r->body, 'class="fab'), 'no floating button over the big ones');
    T::eq(200, T::req('GET', '/dashboard')->status, '/dashboard still works');
    T::ok(str_contains(T::req('GET', '/dashboard')->body, 'class="big2"'), '/dashboard is the same home screen');
    $help = T::req('GET', '/desk/help')->body;
    T::ok(!str_contains($help, 'Office tools') && str_contains($help, 'Books, Members and More'), 'Help points to the tabs, nothing is hidden away');
};

$tests['the desk speaks Tamil for the person who picks it'] = function () {
    desk_library();
    T::req('POST', '/desk/lang', ['lang' => 'ta', 'back' => '/']);
    $home = T::req('GET', '/')->body;
    T::ok(str_contains($home, 'lang="ta"') && str_contains($home, 'புத்தகம் வழங்கு'), 'home buttons in Tamil');
    T::ok(str_contains($home, 'Lend a book') && str_contains($home, 'name="lang" value="en"'), 'with the English words small under each button, and a way back to English');
    $issue = T::req('GET', '/desk/issue')->body;
    T::ok(str_contains($issue, 'பின்செல்') && str_contains($issue, '<div class="desk-flow lang-ta" lang="ta"'), 'Back button and steps in Tamil');
    T::eq('ta', T::boot()->settings()->get('desk_lang_1'), 'kept for this member of staff');

    // Another member of staff still sees English.
    T::req('POST', '/settings/staff', ['name' => 'Bala Staff', 'phone' => '9876543211', 'pin' => '1357', 'role' => 'librarian']);
    T::req('POST', '/logout');
    sign_in('9876543211', '1357');
    T::ok(str_contains(T::req('GET', '/desk/issue')->body, 'lang="en"'), 'another person keeps English');
};

$tests['desk issue: scan card, scan books, confirm, receipt'] = function () {
    $id = desk_library();
    $card = card_of($id['asha']);

    $r = T::req('GET', '/desk/issue');
    T::ok(str_contains($r->body, 'Scan member card') && str_contains($r->body, 'Step 1 of 3'), 'step 1 asks for the card');
    T::ok(str_contains($r->body, 'data-scan="#q"') && str_contains($r->body, 'name="q"'), 'camera button and a big type-in box');
    T::ok(str_contains($r->body, 'class="back" href="/" data-back') && str_contains($r->body, 'class="tabbar"'), 'Back at the top, Home in the tabs');

    $r = T::req('GET', '/desk/issue?q=' . $card);
    T::eq('/desk/issue/books?member=' . $id['asha'], $r->headers['Location'] ?? '', 'a card number goes straight to step 2');

    $r = T::req('GET', '/desk/issue?q=nobody');
    T::eq(422, $r->status, 'unknown card');
    T::ok(str_contains($r->body, 'No member found for &quot;nobody&quot;.') && str_contains($r->body, 'role="alert"'), 'says so, in big words');

    $r = T::req('GET', '/desk/issue?q=Kumar');
    T::eq('/desk/issue/books?member=' . $id['asha'], $r->headers['Location'] ?? '', 'one name match picks the member');

    $r = T::req('GET', '/desk/issue/books?member=' . $id['asha']);
    T::ok(str_contains($r->body, 'Scan book') && str_contains($r->body, 'Asha Kumar') && str_contains($r->body, 'Step 2 of 3'), 'step 2 shows the member and asks for a book');
    T::ok(!str_contains($r->body, '/desk/issue/confirm'), 'no Next until a book is scanned');

    $r = T::req('GET', '/desk/issue/books?member=' . $id['asha'] . '&q=1001');
    T::eq('/desk/issue/books?member=' . $id['asha'] . '&books=' . $id['b1'], $r->headers['Location'] ?? '', 'a scanned barcode adds the book');
    $r = T::req('GET', '/desk/issue/books?member=' . $id['asha'] . '&books=' . $id['b1'] . '&q=1001');
    T::ok($r->status === 422 && str_contains($r->body, 'already in the list'), 'the same book twice is refused');
    $r = T::req('GET', '/desk/issue/books?member=' . $id['asha'] . '&books=' . $id['b1'] . '&q=Kalki');
    T::ok(str_contains($r->body, 'Pick one') && str_contains($r->body, '/desk/issue/add?member='), 'a word that fits two books offers a choice');
    $r = T::req('GET', '/desk/issue/add?member=' . $id['asha'] . '&books=' . $id['b1'] . '&book=' . $id['b2']);
    $two = $id['b1'] . '%2C' . $id['b2'];
    T::eq('/desk/issue/books?member=' . $id['asha'] . '&books=' . $two, $r->headers['Location'] ?? '', 'picking from the list adds it');

    $r = T::req('GET', '/desk/issue/books?member=' . $id['asha'] . '&books=' . $two);
    T::ok(str_contains($r->body, 'Books to issue') && str_contains($r->body, '(2)') && str_contains($r->body, '/desk/issue/confirm'), 'both books listed, with Next');
    $r = T::req('GET', '/desk/issue/books?member=' . $id['asha'] . '&books=' . $two . '&drop=' . $id['b2']);
    T::eq('/desk/issue/books?member=' . $id['asha'] . '&books=' . $id['b1'], $r->headers['Location'] ?? '', 'Remove takes one off');

    $r = T::req('GET', '/desk/issue/confirm?member=' . $id['asha'] . '&books=' . $two);
    T::ok(str_contains($r->body, 'Check and confirm') && str_contains($r->body, 'Confirm issue') && str_contains($r->body, 'Return by'), 'step 3 shows everything before saving');
    T::ok(str_contains($r->body, \Library\Desk::date(date('Y-m-d', strtotime('+14 days')))), 'with the return date in words');
    T::eq(0, (int) T::db()->value('SELECT COUNT(*) FROM loans'), 'nothing saved yet');

    $r = T::req('POST', '/desk/issue', ['member' => $id['asha'], 'books' => $id['b1'] . ',' . $id['b2']]);
    T::eq(2, (int) T::db()->value('SELECT COUNT(*) FROM loans WHERE returned_at IS NULL'), 'both books lent');
    T::ok(str_starts_with($r->headers['Location'] ?? '', '/desk/issue/done?loans='), 'then the success screen');
    $done = T::req('GET', $r->headers['Location']);
    T::ok(str_contains($done->body, '2 books issued') && str_contains($done->body, 'data-print') && str_contains($done->body, 'class="d-receipt"'), 'success with Print receipt');
    T::ok(str_contains($done->body, 'Wrong book? Undo'), 'and Undo for a moment');
    T::ok(str_contains($done->body, 'Ponniyin Selvan') && str_contains($done->body, 'Sivagamiyin Sabatham'), 'the receipt lists the books');

    // Undo puts them back.
    $loans = substr($r->headers['Location'], strlen('/desk/issue/done?loans='));
    $u = T::req('POST', '/desk/issue/undo', ['loans' => urldecode($loans)]);
    T::ok(str_contains($u->body, 'Issue undone'), 'Undo says so');
    T::eq(0, (int) T::db()->value('SELECT COUNT(*) FROM loans'), 'and the loans are gone');
};

$tests['desk issue stops with a clear reason'] = function () {
    $id = desk_library();
    $lib = T::boot()->lib();
    T::boot()->settings()->set('books_per_member', '1');

    $r = T::req('GET', '/desk/issue/books?member=' . $id['asha'] . '&books=' . $id['b1'] . '&q=1002');
    T::ok($r->status === 422 && str_contains($r->body, 'can take only 1 more'), 'no more than the member may take');

    $lib->lend($id['bala'], $id['b3'], date('Y-m-d', strtotime('+7 days')), 1);
    $r = T::req('GET', '/desk/issue/books?member=' . $id['asha'] . '&q=1003');
    T::ok($r->status === 422 && str_contains($r->body, 'already issued to Bala Murugan'), 'a book that is out');

    $r = T::req('GET', '/desk/issue/books?member=' . $id['bala']);
    T::eq(422, $r->status, 'a member at their limit');
    T::ok(str_contains($r->body, 'Cannot issue') && str_contains($r->body, 'the most allowed') && str_contains($r->body, 'Try again'), 'error screen with the reason and Try again');

    T::db()->run('UPDATE members SET valid_till = ? WHERE id = ?', ['2020-01-05', $id['asha']]);
    T::req('POST', '/desk/lang', ['lang' => 'ta']);
    $r = T::req('GET', '/desk/issue/books?member=' . $id['asha']);
    T::ok(str_contains($r->body, 'காலாவதியானது') && str_contains($r->body, 'வழங்க முடியாது'), 'the reason in Tamil too');

    // Something changed between the confirm screen and the press: nothing is half saved.
    T::req('POST', '/desk/lang', ['lang' => 'en']);
    T::db()->run('UPDATE members SET valid_till = ? WHERE id = ?', [date('Y-m-d', strtotime('+1 year')), $id['asha']]);
    T::boot()->settings()->set('books_per_member', '3');
    $r = T::req('POST', '/desk/issue', ['member' => $id['asha'], 'books' => $id['b1'] . ',' . $id['b3']]);
    T::eq(422, $r->status, 'one of the books went out meanwhile');
    T::eq(0, (int) T::db()->value('SELECT COUNT(*) FROM loans WHERE member_id = ?', [$id['asha']]), 'so neither book is lent');

    T::eq(404, T::req('GET', '/desk/issue/books?member=999')->status, 'unknown member');
    T::ok(str_contains(T::req('GET', '/desk/issue/books?member=999')->body, 'class="d-result is-error"'), 'on the desk error screen');
};

$tests['desk return: scan, see who has it and if it is late, confirm'] = function () {
    $id = desk_library();
    $lib = T::boot()->lib();
    $loan = $lib->lend($id['asha'], $id['b1'], date('Y-m-d', strtotime('+3 days')), 1);
    T::db()->run('UPDATE loans SET due_on = ? WHERE id = ?', [date('Y-m-d', strtotime('-3 days')), $loan]);

    $r = T::req('GET', '/desk/return');
    T::ok(str_contains($r->body, 'Scan book') && str_contains($r->body, 'Step 1 of 2'), 'asks for the book');
    $r = T::req('GET', '/desk/return?q=1001');
    T::eq('/desk/return/confirm?book=' . $id['b1'], $r->headers['Location'] ?? '', 'the barcode finds the loan');
    $r = T::req('GET', '/desk/return?q=Ponniyin');
    T::eq('/desk/return/confirm?book=' . $id['b1'], $r->headers['Location'] ?? '', 'so does the title');

    $r = T::req('GET', '/desk/return?q=1002');
    T::ok($r->status === 422 && str_contains($r->body, 'not issued'), 'a book on the shelf cannot be returned');

    $r = T::req('GET', '/desk/return/confirm?book=' . $id['b1']);
    T::ok(str_contains($r->body, 'Asha Kumar') && str_contains($r->body, '3 days late') && str_contains($r->body, 'data-lateness="late"'), 'borrower and lateness');
    T::ok(str_contains($r->body, 'Confirm return'), 'confirm button');
    T::eq(null, T::db()->value('SELECT returned_at FROM loans WHERE id = ?', [$loan]), 'not saved yet');

    $r = T::req('POST', '/desk/return', ['loan' => $loan]);
    T::eq('/desk/return/done?loan=' . $loan, $r->headers['Location'] ?? '', 'saved, then success');
    T::ok(T::db()->value('SELECT returned_at FROM loans WHERE id = ?', [$loan]) !== null, 'the book is back');
    $done = T::req('GET', '/desk/return/done?loan=' . $loan)->body;
    T::ok(str_contains($done, 'Book returned') && str_contains($done, 'Put it back on shelf T-2.') && str_contains($done, '3 days late'), 'where it goes and that it was late');

    $again = T::req('POST', '/desk/return', ['loan' => $loan]);
    T::ok($again->status === 422 && str_contains($again->body, 'already back'), 'returning twice is refused');

    // A book someone is waiting for stays at the desk.
    $loan2 = $lib->lend($id['asha'], $id['b2'], date('Y-m-d', strtotime('+7 days')), 1);
    $lib->placeHold($id['bala'], $id['b2']);
    T::req('POST', '/desk/return', ['loan' => $loan2]);
    $done = T::req('GET', '/desk/return/done?loan=' . $loan2)->body;
    T::ok(str_contains($done, 'Keep this book at the desk for Bala Murugan') && str_contains($done, 'data-kept'), 'keep it for the person waiting');

    $loan3 = $lib->lend($id['bala'], $id['b3'], date('Y-m-d', strtotime('+7 days')), 1);
    T::ok(str_contains(T::req('GET', '/desk/return/confirm?book=' . $id['b3'])->body, 'data-lateness="ok"'), 'on time shows as on time');
};

$tests['desk find: search, shelf and AVAILABLE or ISSUED'] = function () {
    $id = desk_library();
    T::boot()->lib()->lend($id['asha'], $id['b1'], date('Y-m-d', strtotime('+7 days')), 1);
    $r = T::req('GET', '/desk/find');
    T::ok(str_contains($r->body, 'data-voice="#q"') && str_contains($r->body, 'Book title or author'), 'big search with a voice button');
    $r = T::req('GET', '/desk/find?q=Kalki');
    T::ok(str_contains($r->body, 'Ponniyin Selvan') && str_contains($r->body, 'Sivagamiyin Sabatham'), 'finds both books');
    T::ok(str_contains($r->body, 'ISSUED') && str_contains($r->body, 'AVAILABLE') && str_contains($r->body, 'Shelf T-3'), 'status and shelf');
    T::eq('/desk/find/' . $id['b3'], T::req('GET', '/desk/find?q=1003')->headers['Location'] ?? '', 'a barcode opens the book');
    $r = T::req('GET', '/desk/find/' . $id['b1']);
    T::ok(str_contains($r->body, 'data-state="issued"') && str_contains($r->body, 'Return this book'), 'an issued book offers Return');
    $r = T::req('GET', '/desk/find/' . $id['b3']);
    T::ok(str_contains($r->body, 'data-state="free"') && str_contains($r->body, 'No shelf set') && str_contains($r->body, '/desk/issue?books=' . $id['b3']), 'a free book offers Issue');
    $r = T::req('GET', '/desk/find?q=zzzz');
    T::ok(str_contains($r->body, 'No book found'), 'nothing found says so');

    foreach (range(1, 6) as $n) {
        T::boot()->lib()->saveBook(['title' => "Kalki Stories $n", 'author' => 'Kalki']);
    }
    $r = T::req('GET', '/desk/find?q=Kalki');
    T::eq(4, substr_count($r->body, 'class="d-result-card"'), 'four results at a time');
    T::ok(str_contains($r->body, 'page=2'), 'and Show more');

    // Issue from the book: the book waits until the member is picked.
    $r = T::req('GET', '/desk/issue?books=' . $id['b3'] . '&q=' . card_of($id['bala']));
    T::eq('/desk/issue/books?member=' . $id['bala'] . '&books=' . $id['b3'], $r->headers['Location'] ?? '', 'the book comes along');
};

$tests['desk members: search, add and a simple profile'] = function () {
    $id = desk_library();
    T::boot()->lib()->lend($id['asha'], $id['b1'], date('Y-m-d', strtotime('+7 days')), 1);
    $r = T::req('GET', '/desk/members');
    T::ok(str_contains($r->body, 'Search member') && str_contains($r->body, 'Add new member'), 'two big choices');
    T::eq('/desk/members/' . $id['asha'], T::req('GET', '/desk/members/search?q=' . card_of($id['asha']))->headers['Location'] ?? '', 'card number opens the profile');
    $r = T::req('GET', '/desk/members/search?q=900000010');
    T::ok(str_contains($r->body, 'Asha Kumar') && str_contains($r->body, 'Bala Murugan'), 'phone digits list both');

    $p = T::req('GET', '/desk/members/' . $id['asha'])->body;
    T::ok(str_contains($p, 'Borrowed books') && str_contains($p, 'Ponniyin Selvan') && str_contains($p, 'data-borrow="yes"'), 'profile with borrowed books');
    T::ok(str_contains($p, '/desk/return/confirm?book=' . $id['b1']), 'each book can be returned from here');

    $bad = T::req('POST', '/desk/members', ['name' => '', 'phone' => '']);
    T::ok($bad->status === 422 && str_contains($bad->body, 'full name'), 'name is needed');
    $r = T::req('POST', '/desk/members', ['name' => 'Chitra Devi', 'phone' => '9000000103']);
    $newId = (int) T::db()->value("SELECT id FROM members WHERE name = 'Chitra Devi'");
    T::eq('/desk/members/' . $newId . '/added', $r->headers['Location'] ?? '', 'saved');
    $added = T::req('GET', '/desk/members/' . $newId . '/added')->body;
    T::ok(str_contains($added, 'Member added') && str_contains($added, 'data-card') && str_contains($added, card_of($newId)), 'the new card number, big');
    T::ok(str_contains($added, '/desk/issue/books?member=' . $newId), 'and Issue a book next');
};

$tests['native look: More menu, phone-style pages and moving screens'] = function () {
    $ids = desk_library();
    $more = T::req('GET', '/settings')->body;
    foreach (['/settings/look', '/settings/rules', '/settings/staff', '/settings/signup', '/settings/signin', '/settings/pin', '/how-it-works', '/desk/help'] as $href) {
        T::ok(str_contains($more, 'href="' . $href . '"'), "More links to $href");
    }
    T::ok(!str_contains($more, 'Save rules') && str_contains($more, 'Sign out'), 'More is a short menu, not a stack of forms');
    foreach (['look' => 'Save look', 'rules' => 'Save rules', 'staff' => 'Add a librarian', 'signup' => 'join-link', 'signin' => 'member-link', 'pin' => 'Change PIN'] as $key => $want) {
        $r = T::req('GET', '/settings/' . $key);
        T::eq(200, $r->status, "/settings/$key opens");
        T::ok(str_contains($r->body, $want) && str_contains($r->body, 'href="/settings" data-back'), "/settings/$key has its form and a way back to More");
    }
    T::eq(404, T::req('GET', '/settings/nope')->status, 'an unknown settings page is not found');
    $saved = T::req('POST', '/settings/rules', ['books_per_member' => '4', 'loan_days' => '14', 'reminder_days_before' => '2', 'block_after_late' => '3', 'card_valid_months' => '12', 'library_name' => 'Kept']);
    T::eq('/settings/rules', $saved->headers['Location'] ?? '', 'saving rules comes back to the rules page');

    $book = T::req('GET', '/books/' . $ids['b1'])->body;
    T::ok(str_contains($book, 'class="hero2"') && str_contains($book, 'class="acts"') && str_contains($book, 'class="bar"'), 'a book page looks like a phone contact card, with the main job at the bottom');
    $member = T::req('GET', '/members/' . $ids['asha'])->body;
    T::ok(str_contains($member, 'class="hero2 profile"') && str_contains($member, 'list-danger'), 'a member page has its quick actions on top and Block at the bottom in red');

    $issue = T::req('GET', '/desk/issue')->body;
    T::ok(str_contains($issue, '<progress class="d-prog" value="1" max="3"'), 'desk steps show a progress bar');
    $search = T::req('GET', '/search')->body;
    T::ok(str_contains($search, 'class="cancel"') && str_contains($search, 'data-recent'), 'search has Cancel and recent searches');

    $layout = T::req('GET', '/books')->body;
    T::ok(str_contains($layout, 'data-navbar') && str_contains($layout, 'data-swipe-hint'), 'small title bar and the one-time swipe hint are ready');
    $css = (string) file_get_contents(APP_ROOT . '/public/assets/app.css');
    T::ok(str_contains($css, '.page-ghost') && str_contains($css, '@keyframes inFromRight') && str_contains($css, 'prefers-reduced-motion'), 'screens slide like a phone app, and stay still for Reduce Motion');
    $js = (string) file_get_contents(APP_ROOT . '/public/assets/app.js');
    T::ok(str_contains($js, 'function ghostOf') && str_contains($js, "'up'") && str_contains($js, "'down'"), 'forms rise from the bottom and drop away');
};

$tests['every desk screen renders, with big buttons and no tiny controls'] = function () {
    $id = desk_library();
    $lib = T::boot()->lib();
    $loan = $lib->lend($id['asha'], $id['b1'], date('Y-m-d', strtotime('+7 days')), 1);
    $pages = ['/', '/desk/help', '/desk/issue', '/desk/issue/books?member=' . $id['bala'], '/desk/issue/confirm?member=' . $id['bala'] . '&books=' . $id['b2'],
        '/desk/issue/done?loans=' . $loan, '/desk/return', '/desk/return/confirm?book=' . $id['b1'], '/desk/find', '/desk/find?q=a', '/desk/find/' . $id['b1'],
        '/desk/members', '/desk/members/search', '/desk/members/new', '/desk/members/' . $id['asha'], '/desk/members/' . $id['asha'] . '/added'];
    foreach (['en', 'ta'] as $lang) {
        T::req('POST', '/desk/lang', ['lang' => $lang]);
        foreach ($pages as $p) {
            $r = T::req('GET', $p);
            T::ok($r->status === 200 && str_contains($r->body, '</html>') && !str_contains($r->body, 'Warning') && !str_contains($r->body, 'Notice'), "$p renders ($lang)");
            T::ok($p === '/' || (str_contains($r->body, 'class="desk-flow') && (str_contains($r->body, 'data-back') || preg_match('~/(done|added)~', $p)) && str_contains($r->body, 'class="tabbar"')), "$p has Back (finished steps need none) and the tabs ($lang)");
            T::ok(!str_contains($r->body, 'style="'), "$p has no inline styles (the page security rules allow none) ($lang)");
        }
    }
    $css = (string) file_get_contents(APP_ROOT . '/public/assets/desk.css');
    T::ok(str_contains($css, 'min-height: 3.5rem'), 'buttons are still 56px tall, easy to press');
    T::ok(str_contains($css, '.d-btn {') && str_contains($css, 'font-size: 1.0625rem') && !str_contains($css, 'font-size: 1.75rem'), 'calmer type: 17px words, nothing shouting');
    T::ok(str_contains($css, 'var(--primary)') && !str_contains($css, '@font-face'), 'the desk uses the library colour and the app fonts');
    T::ok(str_contains($css, '@media print') && str_contains($css, '.d-receipt { display: block'), 'only the receipt prints');
    $js = (string) file_get_contents(APP_ROOT . '/public/assets/app.js');
    T::ok(str_contains($js, 'BarcodeDetector') && str_contains($js, 'SpeechRecognition') && str_contains($js, "'ta-IN'"), 'camera scanning and voice search in Tamil or English');
    T::ok(!file_exists(APP_ROOT . '/public/assets/desk.js'), 'one script for the whole app');
    $sw = (string) file_get_contents(APP_ROOT . '/public/sw.js');
    T::ok(str_contains($sw, "'assets/desk.css'") && !str_contains($sw, 'desk.js'), 'the desk works offline-first like the rest');
    $index = (string) file_get_contents(APP_ROOT . '/public/index.php');
    T::ok(str_contains($index, 'microphone=(self)'), 'the page may use the microphone for voice search');

    // Members never reach the desk.
    T::req('POST', '/logout');
    T::eq(303, T::req('GET', '/desk/issue')->status, 'signed out goes to sign in');
};

// ---------------------------------------------------------------- suggestions under the search boxes

/** What the suggestions endpoint answers, as our script asks for it. @return array<string, mixed> */
function suggest(string $path): array
{
    $res = T::req('GET', $path, [], ['accept' => 'application/json', 'x-requested-with' => 'library-app']);
    return ['status' => $res->status, 'type' => $res->headers['Content-Type'] ?? '', 'cache' => $res->headers['Cache-Control'] ?? ''] + (json_decode($res->body, true) ?: []);
}

$tests['suggestions: books as staff type, best match first'] = function () {
    $id = desk_library();
    $lib = T::boot()->lib();
    $tamil = $lib->saveBook(['title' => 'பொன்னியின் செல்வன்', 'author' => 'கல்கி', 'barcode' => '2001']);
    $lib->saveBook(['title' => 'A Selvan Story', 'author' => 'Someone']);

    $r = suggest('/suggest?type=books&q=selvan');
    T::eq(200, $r['status'], 'the endpoint answers');
    T::ok(str_contains($r['type'], 'application/json'), 'as JSON');
    T::ok(str_contains($r['cache'], 'no-store'), 'never kept by the browser (the list changes as books go out)');
    T::eq(true, $r['ok'], 'ok');
    T::eq(['A Selvan Story', 'Ponniyin Selvan'], array_column($r['items'], 'title'), 'a title starting with the word comes before one with it in the middle');
    $first = $r['items'][1];
    foreach (['kind', 'id', 'title', 'sub', 'badge', 'img', 'letters', 'tone', 'free'] as $k) {
        T::ok(array_key_exists($k, $first), "each suggestion has $k");
    }
    T::eq('book', $first['kind'], 'a book');
    T::eq($id['b1'], $first['id'], 'with its number, for the link');
    T::eq('Kalki · T-2', $first['sub'], 'author and shelf under the title');
    T::eq('shelf', $first['badge']['key'], 'and whether it is on the shelf');

    T::eq([$id['b2']], array_column(suggest('/suggest?type=books&q=1002')['items'], 'id'), 'a typed barcode finds its book');
    T::eq('Thirukkural', suggest('/suggest?type=books&q=thiru')['items'][0]['title'] ?? null, 'the first letters of a title are enough');
    T::eq([$id['b1'], $id['b2']], array_column(suggest('/suggest?type=books&q=kalk')['items'], 'id'), 'an author finds their books');
    T::eq([$tamil], array_column(suggest('/suggest?type=books&q=' . rawurlencode('பொன்'))['items'], 'id'), 'Tamil titles are found as they are typed');
    T::eq([$tamil], array_column(suggest('/suggest?type=books&q=' . rawurlencode('கல்'))['items'], 'id'), 'and Tamil author names');
    T::eq([], suggest('/suggest?type=books&q=')['items'], 'nothing typed, nothing suggested');
    T::eq([], suggest('/suggest?type=books&q=' . rawurlencode('%'))['items'], 'a % sign is a letter, not "match everything"');
    T::eq([], suggest('/suggest?type=books&q=' . rawurlencode('_'))['items'], 'so is _');
    T::eq([], suggest('/suggest?type=books&q=zzzz')['items'], 'no match, an empty list');

    for ($i = 1; $i <= 8; $i++) {
        $lib->saveBook(['title' => "Kadal $i", 'author' => 'Test']);
    }
    $r = suggest('/suggest?type=books&q=kadal');
    T::eq(6, count($r['items']), 'at most six, so the list fits above a phone keyboard');
    T::eq(true, $r['more'], 'and it says when there are more');
    T::eq(false, suggest('/suggest?type=books&q=thiru')['more'], 'and when there are not');

    // Out on loan: who has it, and only lent books when returning.
    $lib->lend($id['asha'], $id['b1'], date('Y-m-d', strtotime('+7 days')), 1);
    $r = suggest('/suggest?type=books&q=selvan');
    $out = array_values(array_filter($r['items'], static fn ($b) => $b['id'] === $id['b1']))[0];
    T::eq('With Asha Kumar', $out['sub'], 'a lent book says who has it');
    T::eq(false, $out['free'], 'and that it cannot be lent now');
    T::eq([$id['b1']], array_column(suggest('/suggest?type=books&filter=out&q=selvan')['items'], 'id'), 'the return screens only suggest books that are out');
    T::eq(2, count(suggest('/suggest?type=books&filter=nonsense&q=selvan')['items']), 'an unknown filter is ignored');
};

$tests['suggestions: members by name, card or phone'] = function () {
    $id = desk_library();
    $lib = T::boot()->lib();
    $lib->saveMember(['name' => 'Murugan Selvi', 'phone' => '9000000103']);
    $tamil = $lib->saveMember(['name' => 'முருகன் பாலு', 'phone' => '9000000104']);

    $r = suggest('/suggest?type=members&q=mur');
    T::eq(['Murugan Selvi', 'Bala Murugan'], array_column($r['items'], 'title'), 'a name starting with the letters comes first, then a second name');
    T::eq('member', $r['items'][0]['kind'], 'members');
    T::ok(str_starts_with($r['items'][1]['sub'], 'Card ' . card_of($id['bala'])), 'with the card number under the name');
    T::eq($id['asha'], suggest('/suggest?type=members&q=' . card_of($id['asha']))['items'][0]['id'] ?? null, 'a card number puts its member first');
    T::eq([$id['bala']], array_column(suggest('/suggest?type=members&q=00102')['items'], 'id'), 'the last digits of a phone number find the member');
    T::eq([$tamil], array_column(suggest('/suggest?type=members&q=' . rawurlencode('முரு'))['items'], 'id'), 'Tamil names are found as they are typed');
    T::ok(!str_contains(json_encode(suggest('/suggest?type=members&q=mur')), 'pin'), 'no PINs or secrets in the answer');

    $lib->setBlocked($id['bala'], true);
    $bala = array_values(array_filter(suggest('/suggest?type=members&q=bala')['items'], static fn ($m) => $m['id'] === $id['bala']))[0];
    T::eq('blocked', $bala['badge']['key'] ?? null, 'a blocked member shows it before they are picked');
    T::eq([$id['bala']], array_column(suggest('/suggest?type=members&filter=blocked&q=a')['items'], 'id'), 'the Members tab filter carries over');

    // Books and members together, for the home search.
    $r = suggest('/suggest?type=all&q=murugan');
    T::eq(['member', 'member'], array_column($r['items'], 'kind'), 'all: members when only members match');
    $r = suggest('/suggest?q=a');
    T::ok(in_array('book', array_column($r['items'], 'kind'), true) && in_array('member', array_column($r['items'], 'kind'), true), 'all: books and members together');
    T::ok(count(array_filter($r['items'], static fn ($i) => $i['kind'] === 'book')) <= 3, 'three of each, so one does not crowd out the other');
};

$tests['suggestions: the desk gets its own words and knows what can be issued'] = function () {
    $id = desk_library();
    $lib = T::boot()->lib();
    $lib->lend($id['asha'], $id['b1'], date('Y-m-d', strtotime('+7 days')), 1);
    $r = suggest('/suggest?type=books&desk=1&q=kalki');
    $b1 = array_values(array_filter($r['items'], static fn ($b) => $b['id'] === $id['b1']))[0];
    T::eq('ISSUED', $b1['badge']['label'], 'the desk badge: AVAILABLE or ISSUED');
    T::eq('By Kalki · Shelf T-2', $b1['sub'], 'author and shelf in the desk words');
    T::req('POST', '/desk/lang', ['lang' => 'ta']);
    $r = suggest('/suggest?type=books&desk=1&q=kalki');
    $b2 = array_values(array_filter($r['items'], static fn ($b) => $b['id'] === $id['b2']))[0];
    T::eq(\Library\Desk::t('AVAILABLE'), $b2['badge']['label'], 'in Tamil for staff who picked Tamil');
    T::ok($b2['badge']['label'] !== 'AVAILABLE', 'not left in English');
    T::ok(str_contains($b2['sub'], 'ஆசிரியர்'), 'the author line in Tamil too');
    $m = suggest('/suggest?type=members&desk=1&q=asha')['items'][0];
    T::eq('அட்டை எண் ' . card_of($id['asha']), $m['sub'], 'members show the card number in the desk words');
    T::req('POST', '/desk/lang', ['lang' => 'en']);

    // A book kept for one member is free for them, not for anyone else.
    $hold = $lib->placeHold($id['bala'], $id['b1']);
    $lib->returnLoan((int) $lib->book($id['b1'])['loan_id'], 1);
    $for = static fn (int $member) => array_values(array_filter(suggest('/suggest?type=books&desk=1&q=ponniyin&for=' . $member)['items'], static fn ($b) => $b['id'] === $id['b1']))[0]['free'];
    T::eq(true, $for($id['bala']), 'a held book can be issued to the member it is kept for');
    T::eq(false, $for($id['asha']), 'but not to someone else');
};

$tests['suggestions: only for people who may see them'] = function () {
    [$meena, $book] = member_library();
    T::$session = [];
    $r = suggest('/suggest?type=members&q=meena');
    T::eq(401, $r['status'], 'signed out: no names');
    T::ok(empty($r['items']), 'and nothing listed');

    member_sign_in('9840011111', '1234');
    $r = suggest('/suggest?type=members&q=meena');
    T::eq(403, $r['status'], 'a member cannot search other members');
    T::ok(!isset($r['items']), 'and gets no list');

    $r = suggest('/me/suggest?q=ponn');
    T::eq(200, $r['status'], 'a member gets suggestions in Find a book');
    T::eq([$book], array_column($r['items'], 'id'), 'for books');
    T::eq('On the shelf', $r['items'][0]['badge']['label'], 'with whether it is on the shelf');

    // Someone else borrows it: the member sees that it is out, never who has it.
    sign_in('9876543210', '2468');
    $other = T::boot()->lib()->saveMember(['name' => 'Ravi Shankar', 'phone' => '9840022222']);
    T::boot()->lib()->lend($other, $book, date('Y-m-d', strtotime('+7 days')), 1);
    member_sign_in('9840011111', '1234');
    $res = T::req('GET', '/me/suggest?q=ponn', [], ['accept' => 'application/json']);
    T::ok(str_contains($res->body, 'Lent out') && !str_contains($res->body, 'Ravi') && !str_contains($res->body, '9840022222'), 'a member sees that a book is lent out, not who has it');
    T::eq([], json_decode(T::req('GET', '/me/suggest?q=ponn&filter=free', [], ['accept' => 'application/json'])->body, true)['items'], '"On the shelf now" carries over');
    T::$session = [];
    T::eq(401, suggest('/me/suggest?q=ponn')['status'], 'signed out: no member suggestions either');
};

$tests['suggestions: every book and member search box has them'] = function () {
    $id = desk_library();
    $has = static function (string $page, string $type, array $picks, string $what) {
        $body = T::req('GET', $page)->body;
        T::ok(str_contains($body, 'data-suggest="' . $type . '"'), "$what: suggests $type");
        foreach ($picks as $kind => $href) {
            T::ok(str_contains($body, 'data-pick-' . $kind . '="' . e($href) . '"'), "$what: a picked $kind goes to $href");
        }
        T::ok(str_contains($body, 'role="search"') || str_contains($body, 'class="d-form"') || str_contains($body, 'class="searchbar"'), "$what: inside its search form, which still works without them");
        return $body;
    };
    $has('/', 'all', ['book' => '/books/{id}', 'member' => '/members/{id}'], 'home search');
    $has('/search?q=zz', 'all', ['book' => '/books/{id}', 'member' => '/members/{id}'], 'search page');
    $books = $has('/books', 'books', ['book' => '/books/{id}'], 'Books tab');
    T::ok(str_contains($books, 'data-suggest-sheet="1"'), 'Books tab: a picked book opens in the sheet, like a row');
    T::ok(str_contains($has('/books?filter=out', 'books', [], 'Take a book back'), 'data-suggest-filter="out"'), 'Take a book back: only books that are out');
    $has('/members', 'members', ['member' => '/members/{id}'], 'Members tab');
    T::ok(str_contains(T::req('GET', '/members?filter=late')->body, 'data-suggest-filter="late"'), 'Members tab: the filter carries over');
    $has('/lend', 'members', ['member' => '/lend?member=%7Bid%7D'], 'Lend: who is borrowing');
    $lend = $has('/lend?member=' . $id['asha'], 'books', ['book' => '/lend?book=%7Bid%7D&member=' . $id['asha']], 'Lend: which book');
    T::ok(str_contains($lend, 'data-suggest-free="1"') && str_contains($lend, 'data-suggest-for="' . $id['asha'] . '"'), 'Lend: books that are out are shown but cannot be picked');
    $has('/desk/find', 'books', ['book' => '/desk/find/{id}'], 'desk Find book');
    $has('/desk/issue', 'members', ['member' => '/desk/issue/books?member=%7Bid%7D'], 'desk Issue, step 1');
    $issue = $has('/desk/issue/books?member=' . $id['bala'], 'books', ['book' => '/desk/issue/add?member=' . $id['bala'] . '&book=%7Bid%7D'], 'desk Issue, step 2');
    T::ok(str_contains($issue, 'data-suggest-free="1"') && str_contains($issue, 'data-suggest-desk="1"'), 'desk Issue: issued books cannot be picked, desk sizes');
    T::ok(str_contains($has('/desk/return', 'books', ['book' => '/desk/return/confirm?book=%7Bid%7D'], 'desk Return'), 'data-suggest-filter="out"'), 'desk Return: only books that are out');
    $has('/desk/members/search', 'members', ['member' => '/desk/members/{id}'], 'desk Search member');

    T::req('POST', '/desk/lang', ['lang' => 'ta']);
    $ta = T::req('GET', '/desk/find')->body;
    T::ok(str_contains($ta, 'data-suggest-more="எல்லா முடிவுகளையும் காண்க"') && str_contains($ta, 'data-suggest-none="இன்னும்'), 'desk: the list speaks Tamil too');
    T::req('POST', '/desk/lang', ['lang' => 'en']);

    T::req('POST', '/logout');
    T::boot()->lib()->setMemberPin($id['asha'], '1234');
    member_sign_in(card_of($id['asha']), '1234');
    $me = T::req('GET', '/me/books')->body;
    T::ok(str_contains($me, 'data-suggest="books"') && str_contains($me, 'data-suggest-url="/me/suggest"') && str_contains($me, 'data-pick-book="/me/books/{id}"'), 'a member\'s Find a book has them, from their own list');

    $js = (string) file_get_contents(APP_ROOT . '/public/assets/app.js');
    T::ok(str_contains($js, 'function setupSuggest') && str_contains($js, "'aria-autocomplete', 'list'"), 'the script draws the list and tells screen readers about it');
    T::ok(!preg_match('/\.innerHTML\s*=/', substr($js, (int) strpos($js, 'function setupSuggest'), 9000)), 'suggestions are drawn as text, never as HTML (a title cannot inject anything)');
    T::ok(str_contains($js, "box.addEventListener('pointerdown', (e) => e.preventDefault())"), 'a finger on a suggestion keeps the cursor in the box (so the page does not reload under the tap)');
    $live = substr($js, (int) strpos($js, 'never reloads the page by itself'), 900);
    T::ok($live !== '' && !str_contains($live, "addEventListener('change'"), 'leaving a box with suggestions does not reload the list');
    T::ok(str_contains($live, 'if (input.value) return;'), 'the list reloads by itself only when the box is emptied');
    $css = (string) file_get_contents(APP_ROOT . '/public/assets/app.css') . file_get_contents(APP_ROOT . '/public/assets/desk.css');
    T::ok(str_contains($css, '.suggest-row') && str_contains($css, 'min-height: 56px') && str_contains($css, '.suggest.is-desk .suggest-row { min-height: 4rem'), 'rows are big enough to tap, bigger on the desk');
};

// ---------------------------------------------------------------- run

set_error_handler(static function (int $no, string $msg, string $file, int $line): bool {
    throw new ErrorException($msg, 0, $no, $file, $line);
});

$only = $argv[1] ?? '';
foreach ($tests as $name => $fn) {
    if ($only !== '' && !str_contains($name, $only)) {
        continue;
    }
    $before = count(T::$fails);
    try {
        $fn();
    } catch (Throwable $e) {
        T::$fails[] = 'crashed: ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine();
    }
    $new = array_slice(T::$fails, $before);
    echo ($new ? "✗ " : "✓ ") . $name . "\n";
    foreach ($new as $f) {
        echo "    - $f\n";
    }
}
foreach (array_merge(glob(T::$db . '*') ?: [], glob(T::covers() . '/*') ?: [], glob(T::brandDir() . '/*') ?: []) as $f) {
    @unlink($f);
}
@rmdir(T::covers());
@rmdir(T::brandDir());
printf("\n%d checks passed, %d failed.\n", T::$pass, count(T::$fails));
exit(T::$fails ? 1 : 0);
