<?php

declare(strict_types=1);

namespace Library;

/**
 * Staff sign-in with phone number and a 4 to 6 digit PIN.
 * Five wrong PINs lock that account for 10 minutes.
 */
final class Auth
{
    public const MAX_FAILS = 5;
    public const LOCK_MINUTES = 10;

    /** @var array<string, mixed>|null|false */
    private array|null|false $user = false;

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
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['staff_id'] = $staffId;
        unset($_SESSION['_csrf']);
        $this->user = false;
    }

    public function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $this->user = null;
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
