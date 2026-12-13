<?php

declare(strict_types=1);

namespace Library;

/** Library name and lending rules, kept in the settings table. */
final class Settings
{
    public const DEFAULTS = [
        'library_name' => 'My Library',
        'books_per_member' => '3',
        'loan_days' => '14',
        'reminder_days_before' => '1',
        'block_after_late' => '3',
        'card_valid_months' => '12',
        'sms_on_lend' => '1',
        'allow_signup' => '1',
        'online_extensions' => '1',
        'holds_per_member' => '3',
        'hold_keep_days' => '3',
    ];

    /** @var array<string, string>|null */
    private ?array $cache = null;

    public function __construct(private Db $db)
    {
    }

    public function get(string $name): string
    {
        $this->load();
        return $this->cache[$name] ?? (self::DEFAULTS[$name] ?? '');
    }

    public function int(string $name): int
    {
        return (int) $this->get($name);
    }

    public function set(string $name, string $value): void
    {
        $this->load();
        if (array_key_exists($name, $this->cache)) {
            $this->db->run('UPDATE settings SET value = ? WHERE name = ?', [$value, $name]);
        } else {
            $this->db->run('INSERT INTO settings (name, value) VALUES (?, ?)', [$name, $value]);
        }
        $this->cache[$name] = $value;
    }

    private function load(): void
    {
        if ($this->cache !== null) {
            return;
        }
        $this->cache = [];
        foreach ($this->db->all('SELECT name, value FROM settings') as $row) {
            $this->cache[(string) $row['name']] = (string) $row['value'];
        }
    }

    public function isSetUp(): bool
    {
        $this->load();
        return ($this->cache['set_up'] ?? '') === '1';
    }
}
