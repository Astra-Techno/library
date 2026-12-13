<?php

declare(strict_types=1);

namespace Library;

/**
 * Sign-in with a phone number and a 4 to 6 digit PIN, for staff and for members.
 * Members may also use their library card number, since a family often shares
 * one phone. Five wrong PINs lock that account for 10 minutes. A browser is
 * signed in as one staff member or one library member, never both.
 */
final class Auth
{
    public const MAX_FAILS = 5;
    public const LOCK_MINUTES = 10;

    /** @var array<string, mixed>|null|false */
    private array|null|false $user = false;
    /** @var array<string, mixed>|null|false */
    private array|null|false $member = false;

    public function __construct(private Db $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function user(): ?array
    {
        if ($this->user === false) {
            $id = (int) ($_SESSION['staff_id'] ?? 0);
            $this->user = $id > 0
                ? $this->db->one('SELECT id, name, phone, role, note FROM staff WHERE id = ? AND active = 1', [$id])
                : null;
        }
        return $this->user;
    }

    public function isAdmin(): bool
    {
        return ($this->user()['role'] ?? '') === 'admin';
    }

    /**
     * @return string|null An error message, or null when signed in.
     */
    public function attempt(string $phone, string $pin): ?string
    {
        $phone = clean_phone($phone);
        $staff = $this->findByPhone($phone);
        $generic = 'That phone number and PIN do not match.';
        if (!$staff || !(int) $staff['active']) {
            static $dummy = null;
            $dummy ??= password_hash('0000', PASSWORD_DEFAULT);
            password_verify($pin, $dummy); // takes the same time as a real check
            return $generic;
        }
        if ($staff['locked_until'] && strtotime((string) $staff['locked_until']) > time()) {
            $mins = (int) ceil((strtotime((string) $staff['locked_until']) - time()) / 60);
            return 'Too many wrong PINs. Try again in ' . plural($mins, 'minute') . '.';
        }
        if (!password_verify($pin, (string) $staff['pin_hash'])) {
            $fails = (int) $staff['failed_logins'] + 1;
            $lock = $fails >= self::MAX_FAILS ? date('Y-m-d H:i:s', time() + self::LOCK_MINUTES * 60) : null;
            $this->db->run(
                'UPDATE staff SET failed_logins = ?, locked_until = ? WHERE id = ?',
                [$lock ? 0 : $fails, $lock, $staff['id']]
            );
            return $lock ? 'Too many wrong PINs. Try again in ' . self::LOCK_MINUTES . ' minutes.' : $generic;
        }
        $this->db->run('UPDATE staff SET failed_logins = 0, locked_until = NULL WHERE id = ?', [$staff['id']]);
        $this->login((int) $staff['id']);
        return null;
    }

    public function login(int $staffId): void
    {
        $this->fresh();
        $_SESSION['staff_id'] = $staffId;
    }

    public function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $this->user = null;
        $this->member = null;
    }

    /** A new session for a new sign-in, with nobody else's sign-in left in it. */
    private function fresh(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        unset($_SESSION['staff_id'], $_SESSION['member_id'], $_SESSION['_csrf']);
        $this->user = false;
        $this->member = false;
    }

    /* ------------------------------------------------------------ Members */

    /**
     * The library member signed in on this phone, or null. A deactivated
     * account stops working straight away, even mid-session.
     *
     * @return array<string, mixed>|null
     */
    public function member(): ?array
    {
        if ($this->member === false) {
            $id = (int) ($_SESSION['member_id'] ?? 0);
            $this->member = $id > 0
                ? $this->db->one("SELECT id, card_no, name, phone, valid_till, blocked, status, photo FROM members WHERE id = ? AND status = 'active'", [$id])
                : null;
        }
        return $this->member;
    }

    public function loginMember(int $memberId): void
    {
        $this->fresh();
        $_SESSION['member_id'] = $memberId;
    }

    /**
     * A member signs in with their phone number or card number, and their PIN.
     *
     * @return string|null An error message, or null when signed in.
     */
    public function attemptMember(string $login, string $pin): ?string
    {
        $generic = 'That phone or card number and PIN do not match.';
        $candidates = array_values(array_filter(
            $this->findMembers($login),
            static fn (array $m) => ($m['status'] ?? 'active') === 'active'
        ));
        if (!$candidates) {
            $this->slowFail($pin);
            return $generic;
        }
        $withPin = array_values(array_filter($candidates, static fn (array $m) => !empty($m['pin_hash'])));
        if (!$withPin) {
            $this->slowFail($pin);
            return 'You don\'t have a sign-in PIN yet. Ask at the library desk to set one, then sign in here.';
        }
        $open = array_values(array_filter($withPin, static fn (array $m) => !self::isLocked($m)));
        if (!$open) {
            return 'Too many wrong PINs. Try again in ' . plural(self::minutesLeft($withPin[0]), 'minute') . '.';
        }
        $hits = array_values(array_filter($open, static fn (array $m) => password_verify($pin, (string) $m['pin_hash'])));
        if (count($hits) > 1) {
            return 'More than one member uses this phone number. Please sign in with your library card number instead.';
        }
        if (!$hits) {
            $locked = false;
            foreach ($open as $m) {
                $fails = (int) $m['failed_logins'] + 1;
                $lock = $fails >= self::MAX_FAILS ? date('Y-m-d H:i:s', time() + self::LOCK_MINUTES * 60) : null;
                $this->db->run('UPDATE members SET failed_logins = ?, locked_until = ? WHERE id = ?', [$lock ? 0 : $fails, $lock, $m['id']]);
                $locked = $locked || ($lock !== null && count($open) === 1);
            }
            return $locked ? 'Too many wrong PINs. Try again in ' . self::LOCK_MINUTES . ' minutes.' : $generic;
        }
        $this->db->run('UPDATE members SET failed_logins = 0, locked_until = NULL WHERE id = ?', [$hits[0]['id']]);
        $this->loginMember((int) $hits[0]['id']);
        return null;
    }

    /**
     * Members a sign-in name could mean: the one with that card number, or
     * everyone with that phone number ("+91 98400 12345", "919840012345" and
     * "9840012345" are the same number).
     *
     * @return list<array<string, mixed>>
     */
    public function findMembers(string $login): array
    {
        $login = trim($login);
        $digits = preg_replace('/\D+/', '', $login) ?? '';
        if ($digits === '') {
            return [];
        }
        if (strlen($digits) < 10) {
            $cast = $this->db->driver() === 'mysql' ? 'CAST(card_no AS UNSIGNED)' : 'CAST(card_no AS INTEGER)';
            return $this->db->all("SELECT * FROM members WHERE card_no = ? OR $cast = ?", [$login, (int) $digits]);
        }
        $last10 = substr($digits, -10);
        $rows = $this->db->all('SELECT * FROM members WHERE phone LIKE ?', ['%' . $last10]);
        return array_values(array_filter($rows, static function (array $m) use ($digits, $last10) {
            $d = ltrim((string) $m['phone'], '+');
            return $d === $digits || substr($d, -10) === $last10;
        }));
    }

    private function slowFail(string $pin): void
    {
        static $dummy = null;
        $dummy ??= password_hash('0000', PASSWORD_DEFAULT);
        password_verify($pin, $dummy); // takes the same time as a real check
    }

    /** @param array<string, mixed> $row */
    private static function isLocked(array $row): bool
    {
        return !empty($row['locked_until']) && strtotime((string) $row['locked_until']) > time();
    }

    /** @param array<string, mixed> $row */
    private static function minutesLeft(array $row): int
    {
        return max(1, (int) ceil((strtotime((string) $row['locked_until']) - time()) / 60));
    }

    /** @return array<string, mixed>|null */
    public function findByPhone(string $phone): ?array
    {
        $phone = clean_phone($phone);
        $digits = ltrim($phone, '+');
        $last10 = substr($digits, -10);
        // Match "+91 98xxxxxxx", "9198xxxxxxx" and "98xxxxxxx" as the same number.
        foreach ($this->db->all('SELECT * FROM staff') as $row) {
            $d = ltrim((string) $row['phone'], '+');
            if ($d === $digits || ($last10 !== '' && strlen($last10) === 10 && substr($d, -10) === $last10)) {
                return $row;
            }
        }
        return null;
    }

    public static function validPin(string $pin): bool
    {
        return (bool) preg_match('/^\d{4,6}$/', $pin);
    }
}
