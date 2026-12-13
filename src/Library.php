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
    ) {
    }

    /* ---------------------------------------------------------------- Books */

    private const BOOK_SELECT = 'SELECT b.*, l.id AS loan_id, l.due_on, l.lent_at, l.member_id, m.name AS member_name, m.card_no AS member_card
        FROM books b
        LEFT JOIN loans l ON l.book_id = b.id AND l.returned_at IS NULL
        LEFT JOIN members m ON m.id = l.member_id';

    /**
     * @param string $filter all|shelf|lent|late|out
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
            "SELECT COUNT(*) FROM books b LEFT JOIN loans l ON l.book_id = b.id AND l.returned_at IS NULL WHERE $where",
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
        $this->db->run('UPDATE members SET valid_till = ? WHERE id = ?', [$till, $id]);
        return $till;
    }

    public function setBlocked(int $id, bool $blocked): void
    {
        $this->db->run('UPDATE members SET blocked = ? WHERE id = ?', [$blocked ? 1 : 0, $id]);
    }

    /** Switch a member's account off (they can't borrow) or back on. Their history stays. */
    public function setActive(int $id, bool $active): void
    {
        $this->db->run('UPDATE members SET status = ? WHERE id = ?', [$active ? 'active' : 'inactive', $id]);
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

        return $this->db->transaction(function () use ($name, $phone) {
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
        $this->db->run('DELETE FROM loans WHERE member_id = ?', [$id]);
        $this->db->run('DELETE FROM members WHERE id = ?', [$id]);
    }

    /** @return list<array<string, mixed>> */
    public function memberLoans(int $memberId, bool $open, int $limit = 30): array
    {
        return $this->db->all(
            'SELECT l.*, b.title, b.author FROM loans l JOIN books b ON b.id = l.book_id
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
        $blockAfter = max(1, $this->settings->int('block_after_late'));
        if (($m['status'] ?? 'active') === 'inactive') {
            return 'This member\'s account is deactivated. Reactivate it on their profile first.';
        }
        if ((int) $m['blocked'] === 1) {
            return 'This member is blocked. Unblock them on their profile first.';
        }
        if ((int) $m['late_loans'] >= $blockAfter) {
            return 'This member has ' . plural((int) $m['late_loans'], 'late book') . '. Ask them to return a book first.';
        }
        if ((string) $m['valid_till'] < today()) {
            return 'This member\'s card ran out on ' . nice_date((string) $m['valid_till']) . '. Renew the card first.';
        }
        $limit = max(1, $this->settings->int('books_per_member'));
        if ((int) $m['open_loans'] >= $limit) {
            return 'This member already has ' . plural((int) $m['open_loans'], 'book') . ', the most allowed. Ask them to return a book first.';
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

    public function returnLoan(int $loanId, ?int $staffId): array
    {
        $loan = $this->loan($loanId) ?? throw new RuleError('That loan was not found.');
        if ($loan['returned_at']) {
            throw new RuleError('"' . $loan['title'] . '" is already back on the shelf.');
        }
        $this->db->run('UPDATE loans SET returned_at = ?, returned_by = ? WHERE id = ? AND returned_at IS NULL', [now(), $staffId, $loanId]);
        $this->sms->cancelForLoan($loanId);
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
        $this->db->run('DELETE FROM loans WHERE id = ?', [$loanId]);
    }

    /** @return list<array<string, mixed>> */
    public function lateLoans(int $limit = 50): array
    {
        return $this->db->all(
            'SELECT l.*, b.title, b.author, m.name AS member_name, m.phone AS member_phone
             FROM loans l JOIN books b ON b.id = l.book_id JOIN members m ON m.id = l.member_id
             WHERE l.returned_at IS NULL AND l.due_on < ? ORDER BY l.due_on ASC LIMIT ' . max(1, $limit),
            [today()]
        );
    }

    /** @return array{shelf: int, lent: int, late: int, members: int, books: int, joined_this_week: int} */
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
            'members' => (int) $this->db->value("SELECT COUNT(*) FROM members WHERE status = 'active'"),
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

    /** @return array{books: list<array<string, mixed>>, members: list<array<string, mixed>>} */
    public function search(string $q, int $limit = 8): array
    {
        if ($q === '') {
            return ['books' => [], 'members' => []];
        }
        return ['books' => $this->books('all', $q, $limit), 'members' => $this->members('all', $q, $limit)];
    }
}
