<?php

declare(strict_types=1);

namespace Library;

/**
 * Creates and upgrades the tables. Runs on every request but only does work
 * when the stored schema version is behind.
 */
final class Schema
{
    public const VERSION = 5;

    public static function migrate(Db $db): void
    {
        $current = 0;
        try {
            $current = (int) $db->value("SELECT value FROM settings WHERE name = 'schema_version'");
        } catch (\PDOException) {
            $current = 0;
        }
        if ($current >= self::VERSION) {
            return;
        }

        $mysql = $db->driver() === 'mysql';
        if ($current < 1) {
            self::createTables($db, $mysql);
        }
        if ($current < 2) {
            self::addCoversAndSignUp($db, $mysql);
        }
        if ($current < 3) {
            self::addMemberApp($db, $mysql);
        }
        if ($current < 4) {
            self::addPush($db, $mysql);
        }
        if ($current < 5) {
            self::addAppDevices($db, $mysql);
        }

        $exists = $db->value("SELECT COUNT(*) FROM settings WHERE name = 'schema_version'");
        if ((int) $exists > 0) {
            $db->run("UPDATE settings SET value = ? WHERE name = 'schema_version'", [(string) self::VERSION]);
        } else {
            $db->run("INSERT INTO settings (name, value) VALUES ('schema_version', ?)", [(string) self::VERSION]);
        }
    }

    /** Version 1: the first tables. */
    private static function createTables(Db $db, bool $mysql): void
    {
        $pk = $mysql ? 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $fk = $mysql ? 'INT UNSIGNED' : 'INTEGER';
        $text = $mysql ? 'VARCHAR(255)' : 'TEXT';
        $date = $mysql ? 'DATE' : 'TEXT';
        $datetime = $mysql ? 'DATETIME' : 'TEXT';
        $engine = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
        $nocase = $mysql ? '' : ' COLLATE NOCASE';

        $statements = [
            "CREATE TABLE IF NOT EXISTS settings (
                name VARCHAR(64) PRIMARY KEY,
                value TEXT
            )$engine",

            "CREATE TABLE IF NOT EXISTS staff (
                id $pk,
                name $text NOT NULL,
                phone VARCHAR(20) NOT NULL UNIQUE,
                role VARCHAR(20) NOT NULL DEFAULT 'librarian',
                note $text,
                pin_hash $text NOT NULL,
                active INTEGER NOT NULL DEFAULT 1,
                failed_logins INTEGER NOT NULL DEFAULT 0,
                locked_until $datetime NULL,
                created_at $datetime NOT NULL
            )$engine",

            "CREATE TABLE IF NOT EXISTS members (
                id $pk,
                card_no VARCHAR(20) NOT NULL UNIQUE,
                name $text$nocase NOT NULL,
                phone VARCHAR(20) NOT NULL,
                valid_till $date NOT NULL,
                blocked INTEGER NOT NULL DEFAULT 0,
                note $text,
                created_at $datetime NOT NULL
            )$engine",

            "CREATE TABLE IF NOT EXISTS books (
                id $pk,
                title $text$nocase NOT NULL,
                author $text$nocase NOT NULL DEFAULT '',
                shelf VARCHAR(64) NOT NULL DEFAULT '',
                barcode VARCHAR(64) NULL UNIQUE,
                isbn VARCHAR(20) NULL,
                note $text,
                created_at $datetime NOT NULL
            )$engine",

            "CREATE TABLE IF NOT EXISTS loans (
                id $pk,
                book_id $fk NOT NULL,
                member_id $fk NOT NULL,
                lent_at $datetime NOT NULL,
                due_on $date NOT NULL,
                returned_at $datetime NULL,
                extended INTEGER NOT NULL DEFAULT 0,
                lent_by $fk NULL,
                returned_by $fk NULL,
                FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE,
                FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE
            )$engine",

            "CREATE TABLE IF NOT EXISTS sms_outbox (
                id $pk,
                phone VARCHAR(20) NOT NULL,
                body TEXT NOT NULL,
                kind VARCHAR(20) NOT NULL DEFAULT 'info',
                loan_id $fk NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'queued',
                created_at $datetime NOT NULL,
                sent_at $datetime NULL
            )$engine",

            'CREATE INDEX ' . ($mysql ? '' : 'IF NOT EXISTS ') . 'loans_open ON loans (returned_at, due_on)',
            'CREATE INDEX ' . ($mysql ? '' : 'IF NOT EXISTS ') . 'loans_book ON loans (book_id)',
            'CREATE INDEX ' . ($mysql ? '' : 'IF NOT EXISTS ') . 'loans_member ON loans (member_id)',
        ];

        self::exec($db, $mysql, $statements);
    }

    /**
     * Version 2: book cover pictures, member accounts that staff can switch off,
     * and online sign-up (with a small log to slow down floods of sign-ups).
     */
    private static function addCoversAndSignUp(Db $db, bool $mysql): void
    {
        $pk = $mysql ? 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $datetime = $mysql ? 'DATETIME' : 'TEXT';
        $engine = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
        $columns = [
            ['books', 'cover', 'VARCHAR(100) NULL'],
            ['members', 'status', "VARCHAR(20) NOT NULL DEFAULT 'active'"],
            ['members', 'joined_online', 'INTEGER NOT NULL DEFAULT 0'],
        ];
        foreach ($columns as [$table, $column, $type]) {
            if (!self::hasColumn($db, $mysql, $table, $column)) {
                $db->pdo()->exec("ALTER TABLE $table ADD COLUMN $column $type");
            }
        }
        self::exec($db, $mysql, [
            "CREATE TABLE IF NOT EXISTS signups (
                id $pk,
                client VARCHAR(64) NOT NULL,
                created_at $datetime NOT NULL
            )$engine",
            'CREATE INDEX ' . ($mysql ? '' : 'IF NOT EXISTS ') . 'signups_when ON signups (created_at)',
        ]);
    }

    /**
     * Version 3: members sign in on their phone (PIN, photo, renewal requests),
     * extend loans online, hold books that are lent out, and get messages in the app.
     */
    private static function addMemberApp(Db $db, bool $mysql): void
    {
        $pk = $mysql ? 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $fk = $mysql ? 'INT UNSIGNED' : 'INTEGER';
        $date = $mysql ? 'DATE' : 'TEXT';
        $datetime = $mysql ? 'DATETIME' : 'TEXT';
        $engine = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
        $columns = [
            ['members', 'pin_hash', 'VARCHAR(255) NULL'],
            ['members', 'failed_logins', 'INTEGER NOT NULL DEFAULT 0'],
            ['members', 'locked_until', "$datetime NULL"],
            ['members', 'photo', 'VARCHAR(100) NULL'],
            ['members', 'renew_requested_at', "$datetime NULL"],
            ['loans', 'online_extended', 'INTEGER NOT NULL DEFAULT 0'],
        ];
        foreach ($columns as [$table, $column, $type]) {
            if (!self::hasColumn($db, $mysql, $table, $column)) {
                $db->pdo()->exec("ALTER TABLE $table ADD COLUMN $column $type");
            }
        }
        self::exec($db, $mysql, [
            "CREATE TABLE IF NOT EXISTS holds (
                id $pk,
                book_id $fk NOT NULL,
                member_id $fk NOT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'waiting',
                created_at $datetime NOT NULL,
                ready_at $datetime NULL,
                keep_till $date NULL,
                closed_at $datetime NULL,
                FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE,
                FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE
            )$engine",
            "CREATE TABLE IF NOT EXISTS notices (
                id $pk,
                member_id $fk NOT NULL,
                body TEXT NOT NULL,
                created_at $datetime NOT NULL,
                read_at $datetime NULL,
                FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE
            )$engine",
            'CREATE INDEX ' . ($mysql ? '' : 'IF NOT EXISTS ') . 'holds_book ON holds (book_id, status)',
            'CREATE INDEX ' . ($mysql ? '' : 'IF NOT EXISTS ') . 'holds_member ON holds (member_id, status)',
            'CREATE INDEX ' . ($mysql ? '' : 'IF NOT EXISTS ') . 'notices_member ON notices (member_id, read_at)',
        ]);
    }

    /**
     * Version 4: free reminders on members' phones (web push). Each phone that
     * turned reminders on, and which due and late alerts went out, so a book
     * gets each alert once (a late book again after a week).
     */
    private static function addPush(Db $db, bool $mysql): void
    {
        $pk = $mysql ? 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $fk = $mysql ? 'INT UNSIGNED' : 'INTEGER';
        $date = $mysql ? 'DATE' : 'TEXT';
        $datetime = $mysql ? 'DATETIME' : 'TEXT';
        $engine = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
        self::exec($db, $mysql, [
            "CREATE TABLE IF NOT EXISTS push_subscriptions (
                id $pk,
                member_id $fk NOT NULL,
                endpoint TEXT NOT NULL,
                endpoint_hash VARCHAR(64) NOT NULL UNIQUE,
                p256dh VARCHAR(100) NOT NULL,
                auth VARCHAR(40) NOT NULL,
                device VARCHAR(120) NOT NULL DEFAULT '',
                failures INTEGER NOT NULL DEFAULT 0,
                created_at $datetime NOT NULL,
                last_ok_at $datetime NULL,
                FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE
            )$engine",
            "CREATE TABLE IF NOT EXISTS push_log (
                id $pk,
                loan_id $fk NOT NULL,
                kind VARCHAR(20) NOT NULL,
                due_on $date NOT NULL,
                sent_on $date NOT NULL,
                FOREIGN KEY (loan_id) REFERENCES loans(id) ON DELETE CASCADE
            )$engine",
            'CREATE INDEX ' . ($mysql ? '' : 'IF NOT EXISTS ') . 'push_member ON push_subscriptions (member_id)',
            'CREATE INDEX ' . ($mysql ? '' : 'IF NOT EXISTS ') . 'push_log_loan ON push_log (loan_id, kind)',
        ]);
    }

    /**
     * Version 5: reminders inside the phone app (AppifyWeb24 and similar
     * wrappers). Each phone where a member has the app, by its push token.
     */
    private static function addAppDevices(Db $db, bool $mysql): void
    {
        $pk = $mysql ? 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $fk = $mysql ? 'INT UNSIGNED' : 'INTEGER';
        $datetime = $mysql ? 'DATETIME' : 'TEXT';
        $engine = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
        self::exec($db, $mysql, [
            "CREATE TABLE IF NOT EXISTS app_devices (
                id $pk,
                member_id $fk NOT NULL,
                token TEXT NOT NULL,
                token_hash VARCHAR(64) NOT NULL UNIQUE,
                platform VARCHAR(20) NOT NULL DEFAULT 'other',
                failures INTEGER NOT NULL DEFAULT 0,
                created_at $datetime NOT NULL,
                last_ok_at $datetime NULL,
                FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE
            )$engine",
            'CREATE INDEX ' . ($mysql ? '' : 'IF NOT EXISTS ') . 'app_devices_member ON app_devices (member_id)',
        ]);
    }

    private static function hasColumn(Db $db, bool $mysql, string $table, string $column): bool
    {
        if ($mysql) {
            return $db->one("SHOW COLUMNS FROM $table LIKE ?", [$column]) !== null;
        }
        foreach ($db->all("PRAGMA table_info($table)") as $col) {
            if ($col['name'] === $column) {
                return true;
            }
        }
        return false;
    }

    /** @param list<string> $statements */
    private static function exec(Db $db, bool $mysql, array $statements): void
    {
        foreach ($statements as $sql) {
            try {
                $db->pdo()->exec($sql);
            } catch (\PDOException $e) {
                // MySQL has no "CREATE INDEX IF NOT EXISTS": ignore "duplicate key name".
                if (!($mysql && str_contains($e->getMessage(), 'Duplicate key name'))) {
                    throw $e;
                }
            }
        }
    }
}
