<?php

declare(strict_types=1);

namespace Library;

/**
 * The library's business rules: books, members, loans and staff.
 * Controllers stay thin and call these methods.
 */
final class Library
{
    public function __construct(
        private Db $db,
        private Settings $settings,
        private Sms $sms,
        private Covers $covers,
        private Covers $photos,
        private ?Push $push = null,
        private ?AppPush $appPush = null,
    ) {
    }

    /* ---------------------------------------------------------------- Books */

    /** Books with their open loan, and the hold that keeps a returned book aside for someone. */
    private const BOOK_SELECT = 'SELECT b.*, l.id AS loan_id, l.due_on, l.lent_at, l.member_id, m.name AS member_name, m.card_no AS member_card, m.phone AS member_phone,
        h.id AS hold_id, h.member_id AS hold_member_id, h.keep_till AS hold_keep_till, hm.name AS hold_member_name,
        (SELECT COUNT(*) FROM holds w WHERE w.book_id = b.id AND w.status = \'waiting\') AS holds_waiting
        FROM books b
        LEFT JOIN loans l ON l.book_id = b.id AND l.returned_at IS NULL
        LEFT JOIN members m ON m.id = l.member_id
        LEFT JOIN holds h ON h.book_id = b.id AND h.status = \'ready\'
        LEFT JOIN members hm ON hm.id = h.member_id';

    /**
     * @param string $filter all|shelf|lent|late|out|held|free (free = on the shelf and not kept for anyone)
     * @return list<array<string, mixed>>
     */
    public function books(string $filter = 'all', string $q = '', int $limit = 50, int $offset = 0): array
    {
        [$where, $params] = $this->bookWhere($filter, $q);
        $order = in_array($filter, ['late', 'out'], true) ? 'l.due_on ASC, b.title ASC' : 'b.title ASC, b.id ASC';
        return $this->db->all(
            self::BOOK_SELECT . " WHERE $where ORDER BY $order LIMIT " . max(1, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );
    }

    public function countBooks(string $filter = 'all', string $q = ''): int
    {
        [$where, $params] = $this->bookWhere($filter, $q);
        return (int) $this->db->value(
            "SELECT COUNT(*) FROM books b LEFT JOIN loans l ON l.book_id = b.id AND l.returned_at IS NULL
             LEFT JOIN holds h ON h.book_id = b.id AND h.status = 'ready' WHERE $where",
            $params
        );
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function bookWhere(string $filter, string $q): array
    {
        $where = ['1=1'];
        $params = [];
        if ($filter === 'shelf') {
            $where[] = 'l.id IS NULL';
        } elseif ($filter === 'lent') {
            $where[] = 'l.id IS NOT NULL AND l.due_on >= :today';
            $params['today'] = today();
        } elseif ($filter === 'late') {
            $where[] = 'l.id IS NOT NULL AND l.due_on < :today';
            $params['today'] = today();
        } elseif ($filter === 'out') {
            $where[] = 'l.id IS NOT NULL';
        } elseif ($filter === 'held') {
            $where[] = 'h.id IS NOT NULL AND l.id IS NULL';
        } elseif ($filter === 'free') {
            $where[] = 'h.id IS NULL AND l.id IS NULL';
        }
        if ($q !== '') {
            $where[] = "(b.title LIKE :q ESCAPE '!' OR b.author LIKE :q2 ESCAPE '!' OR b.shelf LIKE :q3 ESCAPE '!' OR b.barcode = :exact OR b.isbn = :exact2)";
            $params['q'] = $params['q2'] = $params['q3'] = Db::like($q);
            $params['exact'] = $params['exact2'] = $q;
        }
        return [implode(' AND ', $where), $params];
    }

    /** @return array<string, mixed>|null */
    public function book(int $id): ?array
    {
        return $this->db->one(self::BOOK_SELECT . ' WHERE b.id = ?', [$id]);
    }

    /** @return array<string, mixed>|null */
    public function bookByBarcode(string $code): ?array
    {
        return $code === '' ? null : $this->db->one(self::BOOK_SELECT . ' WHERE b.barcode = ? OR b.isbn = ?', [$code, $code]);
    }

    /** @return array{key: string, label: string} */
    public static function bookStatus(array $book): array
    {
        if (empty($book['loan_id']) && !empty($book['hold_id'])) {
            return ['key' => 'held', 'label' => 'Keep for ' . $book['hold_member_name']];
        }
        if (empty($book['loan_id'])) {
            return ['key' => 'shelf', 'label' => 'On the shelf'];
        }
        $late = days_between((string) $book['due_on'], today());
        if ($late > 0) {
            return ['key' => 'late', 'label' => plural($late, 'day') . ' late'];
        }
        return ['key' => 'lent', 'label' => 'Lent · back ' . nice_date((string) $book['due_on'], false)];
    }

    /** @param array<string, string> $data */
    public function saveBook(array $data, ?int $id = null): int
    {
        $row = [
            'title' => trim($data['title'] ?? ''),
            'author' => trim($data['author'] ?? ''),
            'shelf' => trim($data['shelf'] ?? ''),
            'barcode' => trim($data['barcode'] ?? '') ?: null,
            'isbn' => trim($data['isbn'] ?? '') ?: null,
            'note' => trim($data['note'] ?? '') ?: null,
        ];
        if ($row['title'] === '') {
            throw new RuleError('Please type the book title.');
        }
        if (mb_strlen($row['title']) > 250 || mb_strlen($row['author']) > 250) {
            throw new RuleError('The title or author is too long.');
        }
        if ($row['barcode'] !== null) {
            $other = $this->db->value('SELECT id FROM books WHERE barcode = ?', [$row['barcode']]);
            if ($other && (int) $other !== $id) {
                throw new RuleError('Another book already has barcode ' . $row['barcode'] . '.');
            }
        }
        if ($id) {
            $this->db->update('books', $id, $row);
            return $id;
        }
        $row['created_at'] = now();
        return $this->db->insert('books', $row);
    }

    public function deleteBook(int $id): void
    {
        $book = $this->book($id);
        if (!$book) {
            throw new RuleError('That book is not in the library.');
        }
        if (!empty($book['loan_id'])) {
            throw new RuleError('This book is lent out. Mark it returned before removing it.');
        }
        $this->db->run('DELETE FROM loans WHERE book_id = ?', [$id]);
        $this->db->run('DELETE FROM books WHERE id = ?', [$id]);
        $this->covers->delete($book['cover'] ?? null);
    }

    /** Give a book a new cover picture (a stored file name), or none. The old file is removed. */
    public function setCover(int $id, ?string $name): void
    {
        $old = $this->db->value('SELECT cover FROM books WHERE id = ?', [$id]);
        $this->db->run('UPDATE books SET cover = ? WHERE id = ?', [$name, $id]);
        if ($old && $old !== $name) {
            $this->covers->delete((string) $old);
        }
    }

    /** Try to fetch a missing cover from Open Library by the book's ISBN (or an ISBN barcode). */
    public function findCoverOnline(int $id): bool
    {
        $book = $this->book($id);
        if (!$book) {
            return false;
        }
        $isbn = Covers::isbn($book['isbn'] ?? null) ?? Covers::isbn($book['barcode'] ?? null);
        if ($isbn === null) {
            return false;
        }
        $name = $this->covers->fromIsbn($isbn);
        if ($name === null) {
            return false;
        }
        $this->setCover($id, $name);
        return true;
    }

    /** The address of a book's cover picture, or null when it has none. */
    public static function coverUrl(array $book): ?string
    {
        $cover = (string) ($book['cover'] ?? '');
        return $cover === '' ? null : url('/books/' . (int) $book['id'] . '/cover', ['v' => substr($cover, 0, 8)]);
    }

    /**
     * The address of a member's profile photo, or null when they have none.
     * Staff see it at /members/{id}/photo; the member sees their own at /me/photo.
     */
    public static function photoUrl(array $member, bool $own = false): ?string
    {
        $photo = (string) ($member['photo'] ?? '');
        if ($photo === '') {
            return null;
        }
        return url($own ? '/me/photo' : '/members/' . (int) $member['id'] . '/photo', ['v' => substr($photo, 0, 8)]);
    }

    /** Give a member a new profile photo (a stored file name), or none. The old file is removed. */
    public function setPhoto(int $memberId, ?string $name): void
    {
        $old = $this->db->value('SELECT photo FROM members WHERE id = ?', [$memberId]);
        $this->db->run('UPDATE members SET photo = ? WHERE id = ?', [$name, $memberId]);
        if ($old && $old !== $name) {
            $this->photos->delete((string) $old);
        }
    }

    /** @return list<array<string, mixed>> */
    public function bookHistory(int $bookId, int $limit = 20): array
    {
        return $this->db->all(
            'SELECT l.*, m.name AS member_name, m.card_no FROM loans l JOIN members m ON m.id = l.member_id
             WHERE l.book_id = ? ORDER BY l.lent_at DESC, l.id DESC LIMIT ' . max(1, $limit),
            [$bookId]
        );
    }

    /* -------------------------------------------------------------- Members */

    private function memberSelect(): string
    {
        return 'SELECT m.*,
            (SELECT COUNT(*) FROM loans l WHERE l.member_id = m.id AND l.returned_at IS NULL) AS open_loans,
            (SELECT COUNT(*) FROM loans l WHERE l.member_id = m.id AND l.returned_at IS NULL AND l.due_on < :today) AS late_loans,
            (SELECT COUNT(*) FROM loans l WHERE l.member_id = m.id) AS total_loans
            FROM members m';
    }

    /**
     * @param string $filter all|books|late|blocked|expiring
     * @return list<array<string, mixed>>
     */
    public function members(string $filter = 'all', string $q = '', int $limit = 50, int $offset = 0): array
    {
        [$where, $params] = $this->memberWhere($filter, $q);
        $sql = 'SELECT * FROM (' . $this->memberSelect() . ") x WHERE $where ORDER BY "
            . ($filter === 'late' ? 'late_loans DESC, name ASC' : 'name ASC, id ASC')
            . ' LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset);
        return $this->db->all($sql, $params);
    }

    public function countMembers(string $filter = 'all', string $q = ''): int
    {
        [$where, $params] = $this->memberWhere($filter, $q);
        return (int) $this->db->value('SELECT COUNT(*) FROM (' . $this->memberSelect() . ") x WHERE $where", $params);
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function memberWhere(string $filter, string $q): array
    {
        $where = ['1=1'];
        $params = ['today' => today()];
        if ($filter === 'books') {
            $where[] = 'open_loans > 0';
        } elseif ($filter === 'late') {
            $where[] = 'late_loans > 0';
        } elseif ($filter === 'blocked') {
            $where[] = '(blocked = 1 OR late_loans >= :blockafter)';
            $params['blockafter'] = max(1, $this->settings->int('block_after_late'));
        } elseif ($filter === 'inactive') {
            $where[] = "status = 'inactive'";
        } elseif ($filter === 'online') {
            $where[] = 'joined_online = 1';
        } elseif ($filter === 'renew') {
            $where[] = "renew_requested_at IS NOT NULL AND status = 'active'";
        } elseif ($filter === 'expiring') {
            $where[] = "valid_till <= :soon AND status = 'active'";
            $params['soon'] = date('Y-m-d', strtotime('+30 days'));
        }
        if ($q !== '') {
            $digits = preg_replace('/\D+/', '', $q) ?? '';
            $where[] = "(name LIKE :q ESCAPE '!' OR card_no = :card OR card_no LIKE :cardlike ESCAPE '!'"
                . ($digits !== '' && strlen($digits) >= 4 ? " OR phone LIKE :phone ESCAPE '!'" : '') . ')';
            $params['q'] = Db::like($q);
            $params['card'] = $q;
            $params['cardlike'] = Db::like($q);
            if ($digits !== '' && strlen($digits) >= 4) {
                $params['phone'] = Db::like($digits);
            }
        }
        return [implode(' AND ', $where), $params];
    }

    /** @return array<string, mixed>|null */
    public function member(int $id): ?array
    {
        return $this->db->one('SELECT * FROM (' . $this->memberSelect() . ') x WHERE id = :id', ['today' => today(), 'id' => $id]);
    }

    /** The active member with exactly this library card number (as typed or scanned), or null. */
    public function memberByCard(string $card): ?array
    {
        $card = trim($card);
        if ($card === '' || !preg_match('/^\d{1,9}$/', $card)) {
            return null;
        }
        $id = $this->db->value("SELECT id FROM members WHERE card_no = ? AND status = 'active'", [$card]);
        return $id ? $this->member((int) $id) : null;
    }

    /** @return array{key: string, label: string} */
    public function memberStatus(array $m): array
    {
        $blockAfter = max(1, $this->settings->int('block_after_late'));
        if (($m['status'] ?? 'active') === 'inactive') {
            return ['key' => 'inactive', 'label' => 'Deactivated'];
        }
        if ((int) $m['blocked'] === 1 || (int) $m['late_loans'] >= $blockAfter) {
            return ['key' => 'blocked', 'label' => 'Blocked'];
        }
        if ((string) $m['valid_till'] < today()) {
            return ['key' => 'expired', 'label' => 'Card expired'];
        }
        if ((int) $m['late_loans'] > 0) {
            return ['key' => 'late', 'label' => 'Late'];
        }
        if ((string) $m['valid_till'] <= date('Y-m-d', strtotime('+30 days'))) {
            return ['key' => 'expiring', 'label' => 'Expiring'];
        }
        return ['key' => 'active', 'label' => 'Active'];
    }

    public function memberSummary(array $m): string
    {
        $open = (int) $m['open_loans'];
        $late = (int) $m['late_loans'];
        if ($late > 0) {
            return plural($late, 'book') . ' late';
        }
        if ($open > 0) {
            return plural($open, 'book');
        }
        if ((string) $m['valid_till'] <= date('Y-m-d', strtotime('+30 days'))) {
            return 'renew by ' . nice_date((string) $m['valid_till'], false);
        }
        return 'no books';
    }

    public function nextCardNo(): string
    {
        $cast = $this->db->driver() === 'mysql' ? 'CAST(card_no AS UNSIGNED)' : 'CAST(card_no AS INTEGER)';
        $max = (int) $this->db->value("SELECT MAX($cast) FROM members");
        return str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    /** A member's phone number in full international form, e.g. +919840012345. */
    private static function memberPhone(string $input): string
    {
        $phone = clean_phone($input);
        if (strlen(ltrim($phone, '+')) < 10 || strlen(ltrim($phone, '+')) > 15) {
            throw new RuleError('Please type a phone number with at least 10 digits.');
        }
        if (!str_starts_with($phone, '+') && strlen($phone) === 10) {
            return '+91' . $phone;
        }
        return str_starts_with($phone, '+') ? $phone : '+' . $phone;
    }

    /** @param array<string, string> $data */
    public function saveMember(array $data, ?int $id = null): int
    {
        $name = trim($data['name'] ?? '');
        if ($name === '') {
            throw new RuleError('Please type the member\'s full name.');
        }
        $phone = self::memberPhone($data['phone'] ?? '');
        $row = ['name' => mb_substr($name, 0, 120), 'phone' => $phone, 'note' => trim($data['note'] ?? '') ?: null];

        if ($id) {
            if (!empty($data['valid_till']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['valid_till'])) {
                $row['valid_till'] = $data['valid_till'];
            }
            $this->db->update('members', $id, $row);
            return $id;
        }

        $pin = (string) ($data['pin'] ?? '');
        if ($pin !== '' && !Auth::validPin($pin)) {
            throw new RuleError('The sign-in PIN must be 4 to 6 digits. Or leave it empty and set it later.');
        }
        if ($pin !== '') {
            $row['pin_hash'] = password_hash($pin, PASSWORD_DEFAULT);
        }

        return $this->db->transaction(function () use ($row, $data) {
            $row['card_no'] = $this->nextCardNo();
            $row['valid_till'] = date('Y-m-d', strtotime('+' . max(1, $this->settings->int('card_valid_months')) . ' months'));
            $row['blocked'] = 0;
            $row['created_at'] = now();
            $id = $this->db->insert('members', $row);
            if (!empty($data['send_card'])) {
                $this->sms->queue(
                    $row['phone'],
                    sprintf(
                        '%s: Welcome %s! Your library card number is %s, valid till %s.',
                        $this->settings->get('library_name'),
                        $row['name'],
                        $row['card_no'],
                        nice_date($row['valid_till'], false)
                    ),
                    'card'
                );
            }
            return $id;
        });
    }

    public function renewMember(int $id): string
    {
        $m = $this->member($id) ?? throw new RuleError('That member is not in the library.');
        $from = max((string) $m['valid_till'], today());
        $till = date('Y-m-d', strtotime($from . ' +' . max(1, $this->settings->int('card_valid_months')) . ' months'));
        $this->db->run('UPDATE members SET valid_till = ?, renew_requested_at = NULL WHERE id = ?', [$till, $id]);
        $this->notify($id, 'Your library card is renewed. It is valid till ' . nice_date($till) . '.');
        return $till;
    }

    public function setBlocked(int $id, bool $blocked): void
    {
        $this->db->run('UPDATE members SET blocked = ? WHERE id = ?', [$blocked ? 1 : 0, $id]);
    }

    /** Switch a member's account off (they can't borrow) or back on. Their history stays. */
    public function setActive(int $id, bool $active): void
    {
        $this->db->transaction(function () use ($id, $active) {
            $this->db->run('UPDATE members SET status = ? WHERE id = ?', [$active ? 'active' : 'inactive', $id]);
            if (!$active) {
                // Their place in any queue goes to the next person.
                foreach ($this->db->all("SELECT id FROM holds WHERE member_id = ? AND status IN ('waiting', 'ready')", [$id]) as $h) {
                    $this->closeHold((int) $h['id'], 'cancelled');
                }
            }
        });
    }

    /** Staff set a member's sign-in PIN at the desk: for members without one, or who forgot it. */
    public function setMemberPin(int $id, string $pin): void
    {
        if (!Auth::validPin($pin)) {
            throw new RuleError('The PIN must be 4 to 6 digits.');
        }
        $this->db->run('UPDATE members SET pin_hash = ?, failed_logins = 0, locked_until = NULL WHERE id = ?', [password_hash($pin, PASSWORD_DEFAULT), $id]);
    }

    /** A member changes their own PIN on their phone. */
    public function changeMemberPin(int $id, string $current, string $new, string $again): void
    {
        $hash = (string) $this->db->value('SELECT pin_hash FROM members WHERE id = ?', [$id]);
        if ($hash === '' || !password_verify($current, $hash)) {
            throw new RuleError('Your current PIN is not right.');
        }
        if (!Auth::validPin($new)) {
            throw new RuleError('The new PIN must be 4 to 6 digits.');
        }
        if ($new !== $again) {
            throw new RuleError('The two new PINs are different.');
        }
        $this->setMemberPin($id, $new);
    }

    /** How close a card is to running out before a member may ask to renew it online. */
    public const RENEW_FROM_DAYS = 30;

    /** A member asks the library to renew their card. Staff see the request and renew it at the desk. */
    public function requestRenewal(int $id): void
    {
        $m = $this->member($id) ?? throw new RuleError('That member is not in the library.');
        if (!empty($m['renew_requested_at'])) {
            throw new RuleError('You already asked on ' . nice_date((string) $m['renew_requested_at']) . '. The library will renew your card soon.');
        }
        $from = date('Y-m-d', strtotime((string) $m['valid_till'] . ' -' . self::RENEW_FROM_DAYS . ' days'));
        if ($from > today()) {
            throw new RuleError('Your card is valid till ' . nice_date((string) $m['valid_till']) . '. You can ask to renew it from ' . nice_date($from) . '.');
        }
        $this->db->run('UPDATE members SET renew_requested_at = ? WHERE id = ?', [now(), $id]);
    }

    /* ------------------------------------------------------ Online sign-up */

    public const SIGNUPS_PER_HOUR_EACH = 3;
    public const SIGNUPS_PER_HOUR_ALL = 30;

    public function signupOpen(): bool
    {
        return $this->settings->get('allow_signup') === '1';
    }

    /**
     * Someone joins the library from the public sign-up page. They become a
     * member straight away (staff can deactivate the account later) and get
     * their card number on screen. No SMS is sent, so the page can't be used
     * to send messages to other people's phones.
     *
     * @param array<string, string> $data name and phone
     * @param string $client who is signing up (a hash of their address), for the limits
     */
    public function signUp(array $data, string $client): int
    {
        if (!$this->signupOpen()) {
            throw new RuleError('Online sign-up is closed. Please ask at the library desk.');
        }
        $name = trim(preg_replace('/[\p{C}]+/u', ' ', $data['name'] ?? '') ?? '');
        $name = preg_replace('/\s+/u', ' ', $name) ?? $name;
        if (mb_strlen($name) < 2) {
            throw new RuleError('Please type your full name.');
        }
        if (mb_strlen($name) > 120) {
            throw new RuleError('Please type a shorter name.');
        }
        $phone = self::memberPhone($data['phone'] ?? '');
        $pin = (string) ($data['pin'] ?? '');
        if (!Auth::validPin($pin)) {
            throw new RuleError('Please choose a PIN of 4 to 6 digits. You sign in with it on your phone.');
        }
        if ($pin !== (string) ($data['pin_confirm'] ?? '')) {
            throw new RuleError('The two PINs are different. Please type the same PIN twice.');
        }

        // Every try counts toward the limits, including ones with a number that is already registered.
        $hourAgo = date('Y-m-d H:i:s', time() - 3600);
        $this->db->run('DELETE FROM signups WHERE created_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
        if ((int) $this->db->value('SELECT COUNT(*) FROM signups WHERE client = ? AND created_at >= ?', [$client, $hourAgo]) >= self::SIGNUPS_PER_HOUR_EACH) {
            throw new RuleError('Too many sign-ups from this phone. Please try again in an hour, or ask at the library desk.');
        }
        if ((int) $this->db->value('SELECT COUNT(*) FROM signups WHERE created_at >= ?', [$hourAgo]) >= self::SIGNUPS_PER_HOUR_ALL) {
            throw new RuleError('A lot of people are signing up right now. Please try again in an hour.');
        }
        $this->db->insert('signups', ['client' => $client, 'created_at' => now()]);

        return $this->db->transaction(function () use ($name, $phone, $pin) {
            if ($this->db->value('SELECT id FROM members WHERE phone = ?', [$phone])) {
                throw new RuleError('This phone number is already registered with the library. Please ask at the library desk for your card number.');
            }
            return $this->db->insert('members', [
                'card_no' => $this->nextCardNo(),
                'name' => $name,
                'phone' => $phone,
                'valid_till' => date('Y-m-d', strtotime('+' . max(1, $this->settings->int('card_valid_months')) . ' months')),
                'blocked' => 0,
                'status' => 'active',
                'joined_online' => 1,
                'pin_hash' => password_hash($pin, PASSWORD_DEFAULT),
                'note' => null,
                'created_at' => now(),
            ]);
        });
    }

    public function deleteMember(int $id): void
    {
        $m = $this->member($id) ?? throw new RuleError('That member is not in the library.');
        if ((int) $m['open_loans'] > 0) {
            throw new RuleError('This member still has books. Take them back first.');
        }
        $this->setActive($id, false); // hands their holds to the next person in each queue
        $this->db->run('DELETE FROM holds WHERE member_id = ?', [$id]);
        $this->db->run('DELETE FROM notices WHERE member_id = ?', [$id]);
        $this->db->run('DELETE FROM loans WHERE member_id = ?', [$id]);
        $this->db->run('DELETE FROM members WHERE id = ?', [$id]);
        $this->photos->delete($m['photo'] ?? null);
    }

    /** @return list<array<string, mixed>> */
    public function memberLoans(int $memberId, bool $open, int $limit = 30): array
    {
        return $this->db->all(
            'SELECT l.*, b.title, b.author, b.cover FROM loans l JOIN books b ON b.id = l.book_id
             WHERE l.member_id = ? AND l.returned_at IS ' . ($open ? 'NULL ORDER BY l.due_on ASC' : 'NOT NULL ORDER BY l.returned_at DESC')
             . ' LIMIT ' . max(1, $limit),
            [$memberId]
        );
    }

    /**
     * Can this member take one more book right now?
     * @return string|null The reason they can't, or null when they can.
     */
    public function cannotBorrow(array $m): ?string
    {
        return $this->borrowProblem($m)['text'] ?? null;
    }

    /**
     * Why this member can't take one more book, as a key the desk screens can put
     * into Tamil (inactive, blocked, late, expired, full), the English words,
     * and the number or date in it. Null when they can borrow.
     *
     * @return array{key: string, text: string, n: int, date: string}|null
     */
    public function borrowProblem(array $m): ?array
    {
        $blockAfter = max(1, $this->settings->int('block_after_late'));
        if (($m['status'] ?? 'active') === 'inactive') {
            return ['key' => 'inactive', 'text' => 'This member\'s account is deactivated. Reactivate it on their profile first.', 'n' => 0, 'date' => ''];
        }
        if ((int) $m['blocked'] === 1) {
            return ['key' => 'blocked', 'text' => 'This member is blocked. Unblock them on their profile first.', 'n' => 0, 'date' => ''];
        }
        if ((int) $m['late_loans'] >= $blockAfter) {
            $n = (int) $m['late_loans'];
            return ['key' => 'late', 'text' => 'This member has ' . plural($n, 'late book') . '. Ask them to return a book first.', 'n' => $n, 'date' => ''];
        }
        if ((string) $m['valid_till'] < today()) {
            $d = (string) $m['valid_till'];
            return ['key' => 'expired', 'text' => 'This member\'s card ran out on ' . nice_date($d) . '. Renew the card first.', 'n' => 0, 'date' => $d];
        }
        $limit = max(1, $this->settings->int('books_per_member'));
        if ((int) $m['open_loans'] >= $limit) {
            $n = (int) $m['open_loans'];
            return ['key' => 'full', 'text' => 'This member already has ' . plural($n, 'book') . ', the most allowed. Ask them to return a book first.', 'n' => $n, 'date' => ''];
        }
        return null;
    }

    public function canStillTake(array $m): int
    {
        return max(0, $this->settings->int('books_per_member') - (int) $m['open_loans']);
    }

    /* ---------------------------------------------------------------- Loans */

    public function lend(int $memberId, int $bookId, string $dueOn, ?int $staffId): int
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueOn) || strtotime($dueOn) === false) {
            throw new RuleError('Please pick a return date.');
        }
        if ($dueOn < today()) {
            throw new RuleError('The return date can\'t be in the past.');
        }
        if ($dueOn > date('Y-m-d', strtotime('+1 year'))) {
            throw new RuleError('Please pick a return date within a year.');
        }

        return $this->db->transaction(function () use ($memberId, $bookId, $dueOn, $staffId) {
            $member = $this->member($memberId) ?? throw new RuleError('Please pick a member.');
            $book = $this->book($bookId) ?? throw new RuleError('Please pick a book.');
            if (!empty($book['loan_id'])) {
                throw new RuleError('"' . $book['title'] . '" is already lent to ' . $book['member_name'] . '.');
            }
            if ($reason = $this->cannotBorrow($member)) {
                throw new RuleError($reason);
            }
            if (!empty($book['hold_id']) && (int) $book['hold_member_id'] !== $memberId) {
                throw new RuleError('"' . $book['title'] . '" is kept for ' . $book['hold_member_name'] . ', who has it on hold until '
                    . nice_date((string) $book['hold_keep_till']) . '. Lend it to them, or cancel the hold on the book\'s page.');
            }
            // The member's own hold on this book is done: they have it now.
            $this->db->run(
                "UPDATE holds SET status = 'collected', closed_at = ? WHERE book_id = ? AND member_id = ? AND status IN ('waiting', 'ready')",
                [now(), $bookId, $memberId]
            );
            $loanId = $this->db->insert('loans', [
                'book_id' => $bookId,
                'member_id' => $memberId,
                'lent_at' => now(),
                'due_on' => $dueOn,
                'extended' => 0,
                'lent_by' => $staffId,
            ]);
            if ($this->settings->get('sms_on_lend') === '1') {
                $this->sms->queue(
                    (string) $member['phone'],
                    sprintf(
                        '%s: You borrowed "%s". Please return it by %s.',
                        $this->settings->get('library_name'),
                        mb_strimwidth((string) $book['title'], 0, 60, '...'),
                        nice_date($dueOn)
                    ),
                    'lend',
                    $loanId
                );
            }
            return $loanId;
        });
    }

    /** @return array<string, mixed>|null */
    public function loan(int $id): ?array
    {
        return $this->db->one(
            'SELECT l.*, b.title, b.author, m.name AS member_name, m.phone AS member_phone
             FROM loans l JOIN books b ON b.id = l.book_id JOIN members m ON m.id = l.member_id WHERE l.id = ?',
            [$id]
        );
    }

    /** @return array<string, mixed> the loan, plus 'kept_for': the member it is now kept for, if anyone has it on hold */
    public function returnLoan(int $loanId, ?int $staffId): array
    {
        $loan = $this->loan($loanId) ?? throw new RuleError('That loan was not found.');
        if ($loan['returned_at']) {
            throw new RuleError('"' . $loan['title'] . '" is already back on the shelf.');
        }
        $this->db->transaction(function () use ($loan, $loanId, $staffId) {
            $this->db->run('UPDATE loans SET returned_at = ?, returned_by = ? WHERE id = ? AND returned_at IS NULL', [now(), $staffId, $loanId]);
            $this->promoteHold((int) $loan['book_id']);
        });
        $this->sms->cancelForLoan($loanId);
        $book = $this->book((int) $loan['book_id']);
        $loan['kept_for'] = $book && !empty($book['hold_id']) ? (string) $book['hold_member_name'] : null;
        return $loan;
    }

    public function extendLoan(int $loanId, int $days = 7): string
    {
        $loan = $this->loan($loanId) ?? throw new RuleError('That loan was not found.');
        if ($loan['returned_at']) {
            throw new RuleError('This book is already back.');
        }
        $from = max((string) $loan['due_on'], today());
        $due = date('Y-m-d', strtotime($from . ' +' . $days . ' days'));
        $this->db->run('UPDATE loans SET due_on = ?, extended = extended + 1 WHERE id = ?', [$due, $loanId]);
        return $due;
    }

    /** Undo a lend made a moment ago (the "Undo" button after lending). */
    public function undoLend(int $loanId): void
    {
        $loan = $this->loan($loanId) ?? throw new RuleError('That loan was not found.');
        if ($loan['returned_at'] || strtotime((string) $loan['lent_at']) < time() - 120) {
            throw new RuleError('It is too late to undo. Mark the book as returned instead.');
        }
        $this->sms->cancelForLoan($loanId);
        $this->db->transaction(function () use ($loan, $loanId) {
            $this->db->run('DELETE FROM loans WHERE id = ?', [$loanId]);
            // If lending it finished their hold, they are back at the front of the queue.
            $this->db->run(
                "UPDATE holds SET status = 'ready', closed_at = NULL WHERE book_id = ? AND member_id = ? AND status = 'collected' AND closed_at >= ?",
                [$loan['book_id'], $loan['member_id'], date('Y-m-d H:i:s', time() - 300)]
            );
            $this->promoteHold((int) $loan['book_id']);
        });
    }

    /** @return list<array<string, mixed>> */
    public function lateLoans(int $limit = 50): array
    {
        return $this->db->all(
            'SELECT l.*, b.title, b.author, b.cover, m.name AS member_name, m.phone AS member_phone
             FROM loans l JOIN books b ON b.id = l.book_id JOIN members m ON m.id = l.member_id
             WHERE l.returned_at IS NULL AND l.due_on < ? ORDER BY l.due_on ASC LIMIT ' . max(1, $limit),
            [today()]
        );
    }

    /** Books due back today and not returned yet, for the staff home screen. */
    public function dueTodayLoans(int $limit = 50): array
    {
        return $this->db->all(
            'SELECT l.*, b.title, b.author, b.cover, m.name AS member_name, m.phone AS member_phone
             FROM loans l JOIN books b ON b.id = l.book_id JOIN members m ON m.id = l.member_id
             WHERE l.returned_at IS NULL AND l.due_on = ? ORDER BY m.name, b.title LIMIT ' . max(1, $limit),
            [today()]
        );
    }

    /**
     * How a loan stands against its due date, for the member's book cards:
     * the words ("Due in 3 days", "Due today", "2 days late"), a tone for the
     * colour (ok, soon, today, late) and how much of the loan time has gone (0 to 100).
     *
     * @return array{tone: string, label: string, days: int, progress: int}
     */
    public static function dueCountdown(string $dueOn, string $lentAt, ?string $today = null): array
    {
        $today ??= today();
        $left = days_between($today, $dueOn);
        $lent = substr($lentAt, 0, 10);
        $total = max(1, days_between($lent, $dueOn));
        $gone = max(0, min($total, days_between($lent, $today)));
        $progress = $left < 0 ? 100 : (int) round(100 * $gone / $total);
        [$tone, $label] = match (true) {
            $left < 0 => ['late', plural(-$left, 'day') . ' late'],
            $left === 0 => ['today', 'Due today'],
            $left === 1 => ['soon', 'Due tomorrow'],
            $left <= 3 => ['soon', 'Due in ' . $left . ' days'],
            default => ['ok', 'Due in ' . plural($left, 'day')],
        };
        return ['tone' => $tone, 'label' => $label, 'days' => $left, 'progress' => max(0, min(100, $progress))];
    }

    /** @return array{shelf: int, lent: int, late: int, due_today: int, members: int, books: int, joined_this_week: int, renew_requests: int, kept: int} */
    public function stats(): array
    {
        $books = (int) $this->db->value('SELECT COUNT(*) FROM books');
        $open = (int) $this->db->value('SELECT COUNT(*) FROM loans WHERE returned_at IS NULL');
        $late = (int) $this->db->value('SELECT COUNT(*) FROM loans WHERE returned_at IS NULL AND due_on < ?', [today()]);
        return [
            'books' => $books,
            'shelf' => $books - $open,
            'lent' => $open - $late,
            'late' => $late,
            'due_today' => (int) $this->db->value('SELECT COUNT(*) FROM loans WHERE returned_at IS NULL AND due_on = ?', [today()]),
            'members' => (int) $this->db->value("SELECT COUNT(*) FROM members WHERE status = 'active'"),
            'renew_requests' => (int) $this->db->value("SELECT COUNT(*) FROM members WHERE renew_requested_at IS NOT NULL AND status = 'active'"),
            'kept' => (int) $this->db->value("SELECT COUNT(*) FROM holds h WHERE h.status = 'ready' AND NOT EXISTS (SELECT 1 FROM loans l WHERE l.book_id = h.book_id AND l.returned_at IS NULL)"),
            'joined_this_week' => (int) $this->db->value('SELECT COUNT(*) FROM members WHERE joined_online = 1 AND created_at >= ?', [date('Y-m-d 00:00:00', strtotime('-6 days'))]),
        ];
    }

    /**
     * Queue due-date reminders and late notices. Run once a day from cron
     * (bin/daily.php). Each loan gets at most one of each.
     */
    public function queueReminders(): int
    {
        $name = $this->settings->get('library_name');
        $count = 0;
        $before = max(0, $this->settings->int('reminder_days_before'));
        $dueDay = date('Y-m-d', strtotime('+' . $before . ' days'));

        $soon = $this->db->all(
            "SELECT l.id, l.due_on, b.title, m.phone FROM loans l JOIN books b ON b.id = l.book_id JOIN members m ON m.id = l.member_id
             WHERE l.returned_at IS NULL AND l.due_on = ?
             AND NOT EXISTS (SELECT 1 FROM sms_outbox s WHERE s.loan_id = l.id AND s.kind = 'reminder' AND s.status <> 'cancelled')",
            [$dueDay]
        );
        foreach ($soon as $l) {
            $when = $before === 0 ? 'today' : ($before === 1 ? 'tomorrow' : nice_date((string) $l['due_on']));
            $this->sms->queue((string) $l['phone'], sprintf('%s: Reminder, "%s" is due back %s.', $name, mb_strimwidth((string) $l['title'], 0, 60, '...'), $when), 'reminder', (int) $l['id']);
            $count++;
        }

        $late = $this->db->all(
            "SELECT l.id, l.due_on, b.title, m.phone FROM loans l JOIN books b ON b.id = l.book_id JOIN members m ON m.id = l.member_id
             WHERE l.returned_at IS NULL AND l.due_on < ?
             AND NOT EXISTS (SELECT 1 FROM sms_outbox s WHERE s.loan_id = l.id AND s.kind = 'late' AND s.status <> 'cancelled')",
            [today()]
        );
        foreach ($late as $l) {
            $this->sms->queue((string) $l['phone'], sprintf('%s: "%s" was due on %s. Please bring it back soon.', $name, mb_strimwidth((string) $l['title'], 0, 60, '...'), nice_date((string) $l['due_on'])), 'late', (int) $l['id']);
            $count++;
        }
        return $count;
    }

    public function sendLateReminder(int $loanId): void
    {
        $loan = $this->loan($loanId) ?? throw new RuleError('That loan was not found.');
        if ($loan['returned_at']) {
            throw new RuleError('This book is already back.');
        }
        $this->sms->queue(
            (string) $loan['member_phone'],
            sprintf('%s: "%s" was due on %s. Please bring it back soon.', $this->settings->get('library_name'), mb_strimwidth((string) $loan['title'], 0, 60, '...'), nice_date((string) $loan['due_on'])),
            'nudge',
            $loanId
        );
    }

    /* ------------------------------------------------------ Free reminders */

    /**
     * Due and late books for the member's home screen.
     * "Soon" is due today or within the reminder days set in the rules (at least tomorrow).
     *
     * @return array{late: list<array<string, mixed>>, soon: list<array<string, mixed>>}
     */
    public function memberAlerts(int $memberId): array
    {
        $until = date('Y-m-d', strtotime('+' . max(1, $this->settings->int('reminder_days_before')) . ' days'));
        $open = $this->db->all(
            'SELECT l.id, l.book_id, l.due_on, b.title FROM loans l JOIN books b ON b.id = l.book_id
             WHERE l.member_id = ? AND l.returned_at IS NULL AND l.due_on <= ? ORDER BY l.due_on, l.id',
            [$memberId, $until]
        );
        $today = today();
        return [
            'late' => array_values(array_filter($open, static fn ($l) => $l['due_on'] < $today)),
            'soon' => array_values(array_filter($open, static fn ($l) => $l['due_on'] >= $today)),
        ];
    }

    /**
     * Push "due soon" and "late" alerts to members' phones. Run once a day
     * (bin/daily.php). Each loan gets one due alert per due date, and a late
     * alert when it becomes late and then once a week while it stays late.
     * A member with several books gets one message, not one per book.
     *
     * @return int members reached on at least one phone
     */
    public function pushReminders(): int
    {
        $web = $this->push !== null && Push::available();
        $inApp = $this->appPush !== null && $this->appPush->enabled();
        if (!$web && !$inApp) {
            return 0;
        }
        $before = max(0, $this->settings->int('reminder_days_before'));
        $dueDay = date('Y-m-d', strtotime('+' . $before . ' days'));
        $weekAgo = date('Y-m-d', strtotime('-6 days'));
        $today = today();
        // Phones that take alerts: the browser's web push, the phone app's own push, or both.
        $ways = [];
        if ($web) {
            $ways[] = 'EXISTS (SELECT 1 FROM push_subscriptions p WHERE p.member_id = l.member_id)';
        }
        if ($inApp) {
            $ways[] = 'EXISTS (SELECT 1 FROM app_devices d WHERE d.member_id = l.member_id)';
        }
        $phones = '(' . implode(' OR ', $ways) . ')';
        $active = "JOIN members m ON m.id = l.member_id AND m.status = 'active'";

        $due = $this->db->all(
            "SELECT l.id, l.member_id, l.due_on, b.title FROM loans l JOIN books b ON b.id = l.book_id $active
             WHERE l.returned_at IS NULL AND l.due_on = ? AND $phones
             AND NOT EXISTS (SELECT 1 FROM push_log g WHERE g.loan_id = l.id AND g.kind = 'due' AND g.due_on = l.due_on)
             ORDER BY l.member_id, l.id",
            [$dueDay]
        );
        $late = $this->db->all(
            "SELECT l.id, l.member_id, l.due_on, b.title FROM loans l JOIN books b ON b.id = l.book_id $active
             WHERE l.returned_at IS NULL AND l.due_on < ? AND $phones
             AND NOT EXISTS (SELECT 1 FROM push_log g WHERE g.loan_id = l.id AND g.kind = 'late' AND g.due_on = l.due_on AND g.sent_on > ?)
             ORDER BY l.member_id, l.due_on, l.id",
            [$today, $weekAgo]
        );

        $reached = [];
        foreach (['due' => $due, 'late' => $late] as $kind => $loans) {
            $byMember = [];
            foreach ($loans as $l) {
                $byMember[(int) $l['member_id']][] = $l;
            }
            foreach ($byMember as $memberId => $list) {
                $sent = $this->alertMember($memberId, $this->pushMessage($kind, $list));
                if ($sent > 0) {
                    $reached[$memberId] = true;
                }
                // Logged even when no phone took it: a phone that is gone must not be retried all day.
                foreach ($list as $l) {
                    $this->db->insert('push_log', ['loan_id' => $l['id'], 'kind' => $kind, 'due_on' => $l['due_on'], 'sent_on' => $today]);
                }
            }
        }
        return count($reached);
    }

    /**
     * One alert to all of a member's phones: browsers by web push, the phone app by its own push.
     * @param array{title: string, body: string, url?: string, tag?: string} $message
     * @return int phones that took it
     */
    public function alertMember(int $memberId, array $message): int
    {
        $sent = 0;
        if ($this->push !== null && Push::available()) {
            $sent += $this->push->toMember($memberId, $message);
        }
        if ($this->appPush !== null) {
            $sent += $this->appPush->toMember($memberId, $message);
        }
        return $sent;
    }

    /** Phones that get this member's alerts, in a browser or in the phone app. */
    public function alertPhones(int $memberId): int
    {
        return ($this->push?->count($memberId) ?? 0) + ($this->appPush?->count($memberId) ?? 0);
    }

    /**
     * The words of a push alert for one member's books.
     * @param list<array<string, mixed>> $loans
     * @return array{title: string, body: string, url: string, tag: string}
     */
    public function pushMessage(string $kind, array $loans): array
    {
        $titles = array_map(static fn ($l) => '"' . mb_strimwidth((string) $l['title'], 0, 50, '...') . '"', $loans);
        $n = count($loans);
        $list = $n === 1 ? $titles[0] : ($n === 2 ? $titles[0] . ' and ' . $titles[1] : $titles[0] . ', ' . $titles[1] . ' and ' . plural($n - 2, 'more book'));
        if ($kind === 'late') {
            $title = $n === 1 ? 'A library book is late' : plural($n, 'library book') . ' are late';
            $body = $n === 1
                ? sprintf('%s was due on %s. Please bring it back soon.', $list, nice_date((string) $loans[0]['due_on']))
                : sprintf('%s are past their due date. Please bring them back soon.', $list);
        } else {
            $when = due_words((string) $loans[0]['due_on']);
            $title = $n === 1 ? 'Book due back ' . $when : plural($n, 'book') . ' due back ' . $when;
            $body = sprintf('%s %s due back %s.', $list, $n === 1 ? 'is' : 'are', $when);
            if ((int) $this->settings->int('online_extensions') > 0) {
                $body .= ' Need more time? Add a week in the app.';
            }
        }
        $base = $this->settings->get('push_base');
        return [
            'title' => $this->settings->get('library_name') . ': ' . $title,
            'body' => $body,
            'url' => $base . '/me',
            'tag' => 'library-' . $kind,
        ];
    }

    /**
     * A reminder the desk sends from its own WhatsApp, written as from the library.
     * @param array<string, mixed> $loan with title and due_on
     */
    public function whatsAppText(array $loan, string $memberName): string
    {
        $first = explode(' ', trim($memberName))[0];
        $title = '"' . mb_strimwidth((string) $loan['title'], 0, 80, '...') . '"';
        $due = (string) $loan['due_on'];
        $lib = $this->settings->get('library_name');
        if ($due < today()) {
            return sprintf("Hello %s, this is %s. The book %s was due back on %s. Please bring it back when you can. Thank you!", $first, $lib, $title, nice_date($due));
        }
        return sprintf("Hello %s, this is %s. A reminder that the book %s is due back %s. Thank you!", $first, $lib, $title, due_words($due, true));
    }

    /* ------------------------------------------------- The member's own app */

    /** Days added when a member extends a loan on their phone. */
    public const ONLINE_EXTEND_DAYS = 7;

    /**
     * Can the member add one more week to this loan from their phone?
     * The desk can always give more time; online, the library's rules apply:
     * not for a late book, not when someone is waiting for it, and only as
     * many times per loan as the "online extensions" rule allows.
     *
     * @param array<string, mixed> $loan a row from memberLoans() or loan()
     * @param array<string, mixed> $m    a row from member()
     * @return string|null why not, or null when they can
     */
    public function cannotExtendOnline(array $loan, array $m): ?string
    {
        $most = max(0, $this->settings->int('online_extensions'));
        if (!empty($loan['returned_at'])) {
            return 'This book is already back.';
        }
        if ($most === 0) {
            return 'The library gives more time at the desk only.';
        }
        if ((int) $m['blocked'] === 1 || (int) $m['late_loans'] >= max(1, $this->settings->int('block_after_late'))) {
            return 'Your account can\'t extend books right now. Please visit the library desk.';
        }
        if ((string) $m['valid_till'] < today()) {
            return 'Your card ran out on ' . nice_date((string) $m['valid_till']) . '. Ask to renew it first.';
        }
        if ((string) $loan['due_on'] < today()) {
            return 'This book is late, so it can\'t be extended online. Please bring it back, or ask at the desk.';
        }
        if ((int) $loan['online_extended'] >= $most) {
            return $most === 1 ? 'You already added a week to this book.' : 'You already added the most weeks allowed for this book.';
        }
        if ((int) $this->db->value("SELECT COUNT(*) FROM holds WHERE book_id = ? AND member_id <> ? AND status IN ('waiting', 'ready')", [$loan['book_id'], $m['id']]) > 0) {
            return 'Someone is waiting for this book, so it can\'t be extended.';
        }
        return null;
    }

    /** The member adds one week to their own loan. @return string the new due date */
    public function extendOnline(int $loanId, int $memberId): string
    {
        return $this->db->transaction(function () use ($loanId, $memberId) {
            $loan = $this->loan($loanId);
            if (!$loan || (int) $loan['member_id'] !== $memberId) {
                throw new RuleError('That book is not on your card.');
            }
            $m = $this->member($memberId) ?? throw new RuleError('That member is not in the library.');
            if ($reason = $this->cannotExtendOnline($loan, $m)) {
                throw new RuleError($reason);
            }
            $due = date('Y-m-d', strtotime(max((string) $loan['due_on'], today()) . ' +' . self::ONLINE_EXTEND_DAYS . ' days'));
            $this->db->run('UPDATE loans SET due_on = ?, extended = extended + 1, online_extended = online_extended + 1 WHERE id = ?', [$due, $loanId]);
            return $due;
        });
    }

    /**
     * What a member sees about a book. Never who has it: only whether it is
     * on the shelf, lent out (and until when), kept for someone, or theirs.
     *
     * @return array{key: string, label: string}
     */
    public static function bookStatusFor(array $book, int $memberId): array
    {
        if (!empty($book['loan_id']) && (int) $book['member_id'] === $memberId) {
            return ['key' => 'mine', 'label' => 'With you · back by ' . nice_date((string) $book['due_on'], false)];
        }
        if (!empty($book['loan_id'])) {
            $back = (string) $book['due_on'] >= today() ? ' · due back ' . nice_date((string) $book['due_on'], false) : '';
            return ['key' => 'lent', 'label' => 'Lent out' . $back];
        }
        if (!empty($book['hold_id']) && (int) $book['hold_member_id'] === $memberId) {
            return ['key' => 'held', 'label' => 'Kept for you till ' . nice_date((string) $book['hold_keep_till'], false)];
        }
        if (!empty($book['hold_id'])) {
            return ['key' => 'expiring', 'label' => 'On hold for someone'];
        }
        return ['key' => 'shelf', 'label' => 'On the shelf'];
    }

    /* ---------------------------------------------------------------- Holds */

    /**
     * A member reserves a book that is lent out (or kept for someone else).
     * When it comes back, the first person in the queue gets a message and the
     * book is kept for them at the desk for a few days.
     *
     * @return int their place in the queue (1 = next)
     */
    public function placeHold(int $memberId, int $bookId): int
    {
        return $this->db->transaction(function () use ($memberId, $bookId) {
            $this->tidyHolds();
            $m = $this->member($memberId) ?? throw new RuleError('That member is not in the library.');
            $book = $this->book($bookId) ?? throw new RuleError('That book is not in the library.');
            if (($m['status'] ?? 'active') === 'inactive' || (int) $m['blocked'] === 1) {
                throw new RuleError('Your account can\'t hold books right now. Please visit the library desk.');
            }
            if ((string) $m['valid_till'] < today()) {
                throw new RuleError('Your card ran out on ' . nice_date((string) $m['valid_till']) . '. Ask to renew it first.');
            }
            if (!empty($book['loan_id']) && (int) $book['member_id'] === $memberId) {
                throw new RuleError('You have this book already.');
            }
            if (empty($book['loan_id']) && empty($book['hold_id'])) {
                throw new RuleError('This book is on the shelf. Come to the library to borrow it.');
            }
            if ($this->db->value("SELECT id FROM holds WHERE book_id = ? AND member_id = ? AND status IN ('waiting', 'ready')", [$bookId, $memberId])) {
                throw new RuleError('You already have this book on hold.');
            }
            $most = max(1, $this->settings->int('holds_per_member'));
            if ((int) $this->db->value("SELECT COUNT(*) FROM holds WHERE member_id = ? AND status IN ('waiting', 'ready')", [$memberId]) >= $most) {
                throw new RuleError('You can hold up to ' . plural($most, 'book') . ' at a time. Cancel one to hold this.');
            }
            $id = $this->db->insert('holds', ['book_id' => $bookId, 'member_id' => $memberId, 'status' => 'waiting', 'created_at' => now()]);
            return $this->queuePlace($id);
        });
    }

    /** Where a waiting hold is in its book's queue (1 = next). */
    public function queuePlace(int $holdId): int
    {
        $h = $this->db->one('SELECT book_id, id FROM holds WHERE id = ?', [$holdId]);
        if (!$h) {
            return 0;
        }
        return 1 + (int) $this->db->value("SELECT COUNT(*) FROM holds WHERE book_id = ? AND status = 'waiting' AND id < ?", [$h['book_id'], $h['id']]);
    }

    /**
     * Cancel a hold: by its member (pass their id) or by staff (pass null).
     * A book that was kept for them goes to the next person in the queue.
     */
    public function cancelHold(int $holdId, ?int $memberId): array
    {
        $hold = $this->db->one(
            "SELECT h.*, b.title, m.name AS member_name FROM holds h JOIN books b ON b.id = h.book_id JOIN members m ON m.id = h.member_id
             WHERE h.id = ? AND h.status IN ('waiting', 'ready')",
            [$holdId]
        );
        if (!$hold || ($memberId !== null && (int) $hold['member_id'] !== $memberId)) {
            throw new RuleError('That hold was not found. It may have ended already.');
        }
        $this->db->transaction(function () use ($hold, $memberId) {
            $this->closeHold((int) $hold['id'], 'cancelled');
            if ($memberId === null) {
                $this->notify((int) $hold['member_id'], 'The library cancelled your hold on "' . $hold['title'] . '".');
            }
        });
        return $hold;
    }

    /** End a hold and, if the book was kept for that person, keep it for the next one. */
    private function closeHold(int $holdId, string $status): void
    {
        $hold = $this->db->one('SELECT * FROM holds WHERE id = ?', [$holdId]);
        if (!$hold) {
            return;
        }
        $this->db->run('UPDATE holds SET status = ?, closed_at = ? WHERE id = ?', [$status, now(), $holdId]);
        if ($hold['status'] === 'ready') {
            $this->promoteHold((int) $hold['book_id']);
        }
    }

    /**
     * When a book is on the shelf and people are waiting for it, keep it for
     * the first of them and tell them in the app.
     */
    private function promoteHold(int $bookId): void
    {
        $busy = $this->db->value(
            "SELECT 1 FROM books b WHERE b.id = ? AND (
                EXISTS (SELECT 1 FROM loans l WHERE l.book_id = b.id AND l.returned_at IS NULL)
                OR EXISTS (SELECT 1 FROM holds h WHERE h.book_id = b.id AND h.status = 'ready'))",
            [$bookId]
        );
        if ($busy) {
            return;
        }
        $next = $this->db->one(
            "SELECT h.id, h.member_id, b.title FROM holds h JOIN books b ON b.id = h.book_id JOIN members m ON m.id = h.member_id
             WHERE h.book_id = ? AND h.status = 'waiting' AND m.status = 'active' ORDER BY h.id ASC LIMIT 1",
            [$bookId]
        );
        if (!$next) {
            return;
        }
        $days = max(1, $this->settings->int('hold_keep_days'));
        $till = date('Y-m-d', strtotime('+' . $days . ' days'));
        $this->db->run("UPDATE holds SET status = 'ready', ready_at = ?, keep_till = ? WHERE id = ?", [now(), $till, $next['id']]);
        $this->notify(
            (int) $next['member_id'],
            '"' . $next['title'] . '" is back. The library is keeping it for you until ' . nice_date($till) . '. Collect it at the desk.'
        );
    }

    /**
     * Books kept too long go to the next person. Railway and most shared hosts
     * have no cron for the app, so this runs on the pages that show holds.
     */
    public function tidyHolds(): void
    {
        $gone = $this->db->all(
            "SELECT h.id, h.member_id, b.title FROM holds h JOIN books b ON b.id = h.book_id WHERE h.status = 'ready' AND h.keep_till < ?",
            [today()]
        );
        foreach ($gone as $h) {
            $this->db->transaction(function () use ($h) {
                $this->closeHold((int) $h['id'], 'expired');
                $this->notify((int) $h['member_id'], 'Your hold on "' . $h['title'] . '" ended because it was not collected in time.');
            });
        }
    }

    /** People waiting for a book, first in line first. @return list<array<string, mixed>> */
    public function bookHolds(int $bookId): array
    {
        return $this->db->all(
            "SELECT h.*, m.name AS member_name, m.card_no, m.photo FROM holds h JOIN members m ON m.id = h.member_id
             WHERE h.book_id = ? AND h.status IN ('waiting', 'ready') ORDER BY CASE h.status WHEN 'ready' THEN 0 ELSE 1 END, h.id ASC",
            [$bookId]
        );
    }

    /** A member's holds, with each one's place in its queue. @return list<array<string, mixed>> */
    public function memberHolds(int $memberId): array
    {
        $rows = $this->db->all(
            "SELECT h.*, b.title, b.author, b.cover FROM holds h JOIN books b ON b.id = h.book_id
             WHERE h.member_id = ? AND h.status IN ('waiting', 'ready') ORDER BY CASE h.status WHEN 'ready' THEN 0 ELSE 1 END, h.id ASC",
            [$memberId]
        );
        foreach ($rows as &$r) {
            $r['place'] = $r['status'] === 'waiting' ? $this->queuePlace((int) $r['id']) : 0;
        }
        return $rows;
    }

    /* -------------------------------------------------------------- Notices */

    /** A message for the member, shown in their app (there is no SMS for these). */
    public function notify(int $memberId, string $body): void
    {
        $this->db->insert('notices', ['member_id' => $memberId, 'body' => mb_substr($body, 0, 500), 'created_at' => now()]);
    }

    /** @return list<array<string, mixed>> */
    public function notices(int $memberId, int $limit = 30): array
    {
        return $this->db->all('SELECT * FROM notices WHERE member_id = ? ORDER BY id DESC LIMIT ' . max(1, $limit), [$memberId]);
    }

    public function unreadNotices(int $memberId): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM notices WHERE member_id = ? AND read_at IS NULL', [$memberId]);
    }

    public function markNoticesRead(int $memberId): void
    {
        $this->db->run('UPDATE notices SET read_at = ? WHERE member_id = ? AND read_at IS NULL', [now(), $memberId]);
    }

    /* ---------------------------------------------------------------- Staff */

    /** @return list<array<string, mixed>> */
    public function staff(): array
    {
        return $this->db->all("SELECT id, name, phone, role, note, active FROM staff ORDER BY CASE role WHEN 'admin' THEN 0 ELSE 1 END, name");
    }

    /** @param array<string, string> $data */
    public function saveStaff(array $data, ?int $id = null): int
    {
        $name = trim($data['name'] ?? '');
        $phone = clean_phone($data['phone'] ?? '');
        $role = in_array($data['role'] ?? '', ['admin', 'librarian'], true) ? $data['role'] : 'librarian';
        $pin = (string) ($data['pin'] ?? '');
        if ($name === '') {
            throw new RuleError('Please type the staff member\'s name.');
        }
        if (strlen(ltrim($phone, '+')) < 10) {
            throw new RuleError('Please type a phone number with at least 10 digits.');
        }
        if (!str_starts_with($phone, '+') && strlen($phone) === 10) {
            $phone = '+91' . $phone;
        }
        $dupe = $this->db->one('SELECT id FROM staff WHERE phone = ?', [$phone]);
        if ($dupe && (int) $dupe['id'] !== $id) {
            throw new RuleError('Another staff member already signs in with that phone number.');
        }
        $row = ['name' => mb_substr($name, 0, 120), 'phone' => $phone, 'role' => $role, 'note' => trim($data['note'] ?? '') ?: null];

        if ($id) {
            if ($role !== 'admin' && $this->isLastAdmin($id)) {
                throw new RuleError('The library needs at least one admin.');
            }
            if ($pin !== '') {
                if (!Auth::validPin($pin)) {
                    throw new RuleError('The PIN must be 4 to 6 digits.');
                }
                $row['pin_hash'] = password_hash($pin, PASSWORD_DEFAULT);
            }
            $this->db->update('staff', $id, $row);
            return $id;
        }
        if (!Auth::validPin($pin)) {
            throw new RuleError('The PIN must be 4 to 6 digits.');
        }
        $row['pin_hash'] = password_hash($pin, PASSWORD_DEFAULT);
        $row['active'] = 1;
        $row['failed_logins'] = 0;
        $row['created_at'] = now();
        return $this->db->insert('staff', $row);
    }

    public function setStaffActive(int $id, bool $active): void
    {
        if (!$active && $this->isLastAdmin($id)) {
            throw new RuleError('The library needs at least one admin.');
        }
        $this->db->run('UPDATE staff SET active = ? WHERE id = ?', [$active ? 1 : 0, $id]);
    }

    private function isLastAdmin(int $id): bool
    {
        $row = $this->db->one('SELECT role, active FROM staff WHERE id = ?', [$id]);
        if (!$row || $row['role'] !== 'admin' || !(int) $row['active']) {
            return false;
        }
        return (int) $this->db->value("SELECT COUNT(*) FROM staff WHERE role = 'admin' AND active = 1") <= 1;
    }

    /* --------------------------------------------------------------- Search */

    /**
     * Books for the suggestions under a search box, best match first: an exact
     * barcode or ISBN, then titles that start with the words typed, then titles
     * with a word that starts with them, then the rest (author, shelf, middle of a word).
     *
     * @return list<array<string, mixed>>
     */
    public function suggestBooks(string $q, string $filter = 'all', int $limit = 6): array
    {
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        [$where, $params] = $this->bookWhere($filter, $q);
        $params += ['s_exact' => $q, 's_exact2' => $q, 's_pre' => Db::prefix($q), 's_word' => '% ' . Db::prefix($q), 's_apre' => Db::prefix($q)];
        $order = "CASE WHEN b.barcode = :s_exact OR b.isbn = :s_exact2 THEN 0 WHEN b.title LIKE :s_pre ESCAPE '!' THEN 1"
            . " WHEN b.title LIKE :s_word ESCAPE '!' THEN 2 WHEN b.author LIKE :s_apre ESCAPE '!' THEN 3 ELSE 4 END, b.title ASC, b.id ASC";
        return $this->db->all(self::BOOK_SELECT . " WHERE $where ORDER BY $order LIMIT " . max(1, $limit), $params);
    }

    /**
     * Members for the suggestions under a search box, best match first: their
     * exact card number, then names that start with the words typed, then names
     * with a word that starts with them, then the rest (phone, part of a card number).
     *
     * @return list<array<string, mixed>>
     */
    public function suggestMembers(string $q, string $filter = 'all', int $limit = 6): array
    {
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        [$where, $params] = $this->memberWhere($filter, $q);
        $params += ['s_card' => $q, 's_pre' => Db::prefix($q), 's_word' => '% ' . Db::prefix($q)];
        $sql = 'SELECT * FROM (' . $this->memberSelect() . ") x WHERE $where ORDER BY"
            . " CASE WHEN card_no = :s_card THEN 0 WHEN name LIKE :s_pre ESCAPE '!' THEN 1 WHEN name LIKE :s_word ESCAPE '!' THEN 2 ELSE 3 END,"
            . " CASE WHEN status = 'inactive' THEN 1 ELSE 0 END, name ASC, id ASC LIMIT " . max(1, $limit);
        return $this->db->all($sql, $params);
    }

    /** @return array{books: list<array<string, mixed>>, members: list<array<string, mixed>>} */
    public function search(string $q, int $limit = 8): array
    {
        if ($q === '') {
            return ['books' => [], 'members' => []];
        }
        return ['books' => $this->books('all', $q, $limit), 'members' => $this->members('all', $q, $limit)];
    }
}
