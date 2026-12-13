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

    public static function fresh(): void
    {
        if (self::$db && is_file(self::$db)) {
            foreach (glob(self::$db . '*') as $f) {
                @unlink($f);
            }
        }
        self::$db = sys_get_temp_dir() . '/library-test-' . getmypid() . '.sqlite';
        foreach (glob(self::covers() . '/*') ?: [] as $f) {
            @unlink($f);
        }
        self::$session = [];
        self::$online = [];
        self::$asked = [];
        self::boot();
    }

    public static function boot(): App
    {
        $_SESSION = self::$session;
        self::$app = new App([
            'db' => ['driver' => 'sqlite', 'path' => self::$db], 'timezone' => 'Asia/Kolkata', 'sms' => ['driver' => 'test'], 'debug' => true,
            'covers_path' => self::covers(),
            'cover_download' => static function (string $url): ?string {
                self::$asked[] = $url;
                return self::$online[$url] ?? null;
            },
        ]);
        return self::$app;
    }

    public static function covers(): string
    {
        return sys_get_temp_dir() . '/library-test-covers-' . getmypid();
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

    $r = T::req('POST', '/join', ['name' => 'Lakshmi Narayanan', 'phone' => '98940 11111']);
    T::eq('/join?done=1', $r->headers['Location'] ?? '', 'joined');
    $m = T::db()->one("SELECT * FROM members WHERE name = 'Lakshmi Narayanan'");
    T::eq('active', $m['status'], 'approved automatically');
    T::eq(1, (int) $m['joined_online'], 'marked as joined online');
    T::eq('+919894011111', $m['phone'], 'phone in full');
    T::ok($m['valid_till'] > date('Y-m-d'), 'card valid');
    $r = T::req('GET', '/join?done=1');
    T::ok(str_contains($r->body, 'Welcome, Lakshmi Narayanan') && str_contains($r->body, (string) $m['card_no']), 'card number shown');
    T::eq(0, (int) T::db()->value('SELECT COUNT(*) FROM sms_outbox'), 'no SMS sent from the public page');
    T::eq(303, T::req('GET', '/members')->status, 'the public still cannot see members');

    $r = T::req('POST', '/join', ['name' => 'Someone Else', 'phone' => '+91 98940 11111']);
    T::ok(str_contains($r->body, 'already registered'), 'same phone twice is refused');
    $r = T::req('POST', '/join', ['name' => 'A', 'phone' => '9894022222']);
    T::ok(str_contains($r->body, 'full name'), 'name needed');
    $r = T::req('POST', '/join', ['name' => 'Short Phone', 'phone' => '12345']);
    T::ok(str_contains($r->body, '10 digits'), 'phone checked');
    $r = T::req('POST', '/join', ['name' => 'Bot', 'phone' => '9894033333', 'website' => 'http://spam.example']);
    T::eq(0, (int) T::db()->value("SELECT COUNT(*) FROM members WHERE name = 'Bot'"), 'hidden field catches bots');
    $r = T::req('POST', '/join', ['_token' => 'x', 'name' => 'No Token', 'phone' => '9894044444']);
    T::eq(0, (int) T::db()->value("SELECT COUNT(*) FROM members WHERE name = 'No Token'"), 'security token needed');

    // Limits: a few per hour from one address, a cap for everyone.
    T::db()->run('DELETE FROM signups');
    $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
    for ($i = 0; $i < 4; $i++) {
        $last = T::req('POST', '/join', ['name' => "Flood $i", 'phone' => '97000000' . $i . '0']);
    }
    T::eq(3, (int) T::db()->value("SELECT COUNT(*) FROM members WHERE name LIKE 'Flood%'"), 'three per hour from one address');
    T::ok(str_contains($last->body, 'Too many sign-ups'), 'then asked to wait');
    unset($_SERVER['REMOTE_ADDR']);

    // Staff see them, and the admin can close the page.
    sign_in('9876543210', '2468');
    T::ok(str_contains(T::req('GET', '/')->body, 'joined online this week'), 'home tells staff about new members');
    $r = T::req('GET', '/members?filter=online');
    T::ok(str_contains($r->body, 'Lakshmi Narayanan'), 'Joined online list');
    $r = T::req('GET', '/settings');
    T::ok(str_contains($r->body, 'id="join-link"') && str_contains($r->body, '/join'), 'settings shows the link to share');
    T::req('POST', '/settings/signup', ['allow_signup' => '0']);
    T::$session = [];
    T::ok(str_contains(T::req('GET', '/join')->body, 'Online sign-up is closed'), 'closed page');
    T::ok(!str_contains(T::req('GET', '/login')->body, 'href="/join"'), 'no link when closed');
    T::eq(403, T::req('POST', '/join', ['name' => 'Late Comer', 'phone' => '9894055555'])->status, 'closed for posts too');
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
    $pdo->exec("INSERT INTO members (card_no, name, phone, valid_till, created_at) VALUES ('0001', 'Old Member', '+919840000001', '2099-01-01', '2026-01-01 10:00:00')");
    $pdo->exec("INSERT INTO books (title, created_at) VALUES ('Old Book', '2026-01-01 10:00:00')");
    unset($pdo);
    T::boot();
    T::eq('2', (string) T::db()->value("SELECT value FROM settings WHERE name = 'schema_version'"), 'upgraded to version 2');
    $m = T::db()->one("SELECT * FROM members WHERE name = 'Old Member'");
    T::eq('active', $m['status'], 'existing members stay active');
    T::eq(0, (int) $m['joined_online'], 'and were added at the desk');
    T::eq(null, T::db()->value("SELECT cover FROM books WHERE title = 'Old Book'"), 'existing books have no picture yet');
    T::eq(0, (int) T::db()->value('SELECT COUNT(*) FROM signups'), 'sign-up log ready');
    T::boot();
    T::eq('2', (string) T::db()->value("SELECT value FROM settings WHERE name = 'schema_version'"), 'running again changes nothing');
};

$tests['every screen renders for phones and desktops'] = function () {
    setup_library();
    $lib = T::lib();
    $m = $lib->saveMember(['name' => 'Priya <script>', 'phone' => '9840000003']);
    $b = $lib->saveBook(['title' => 'Book & "Quotes"', 'author' => "O'Brien"]);
    $lib->lend($m, $b, date('Y-m-d', strtotime('+7 days')), null);
    $pages = ['/', '/books', '/books?filter=shelf', '/books?filter=lent', '/books?filter=late', '/books?filter=out', '/books/new', "/books/$b", "/books/$b/edit",
        '/members', '/members?filter=books', '/members?filter=late', '/members?filter=blocked', '/members?filter=expiring', '/members/new', "/members/$m", "/members/$m/edit", '/members?filter=online', '/members?filter=inactive', '/join',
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
foreach (array_merge(glob(T::$db . '*') ?: [], glob(T::covers() . '/*') ?: []) as $f) {
    @unlink($f);
}
@rmdir(T::covers());
printf("\n%d checks passed, %d failed.\n", T::$pass, count(T::$fails));
exit(T::$fails ? 1 : 0);
