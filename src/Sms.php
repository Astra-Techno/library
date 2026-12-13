<?php

declare(strict_types=1);

namespace Library;

/**
 * SMS outbox. Every message is stored in sms_outbox first. The "log" driver
 * marks it as logged and writes it to storage/logs/sms.log, so nothing leaves
 * the server until a real gateway is added in deliver().
 */
final class Sms
{
    /** @param array<string, mixed> $config */
    public function __construct(private Db $db, private array $config)
    {
    }

    public function queue(string $phone, string $body, string $kind = 'info', ?int $loanId = null): int
    {
        return $this->db->insert('sms_outbox', [
            'phone' => $phone,
            'body' => $body,
            'kind' => $kind,
            'loan_id' => $loanId,
            'status' => 'queued',
            'created_at' => now(),
        ]);
    }

    /** Cancel queued messages for a loan, e.g. when a lend is undone. */
    public function cancelForLoan(int $loanId): void
    {
        $this->db->run("UPDATE sms_outbox SET status = 'cancelled' WHERE loan_id = ? AND status = 'queued'", [$loanId]);
    }

    /**
     * Send what is queued. Called by bin/send-sms.php from cron.
     * @return int Number of messages handled.
     */
    public function flush(int $limit = 100): int
    {
        $rows = $this->db->all("SELECT * FROM sms_outbox WHERE status = 'queued' ORDER BY id LIMIT " . max(1, $limit));
        foreach ($rows as $row) {
            $ok = $this->deliver((string) $row['phone'], (string) $row['body']);
            $this->db->run(
                'UPDATE sms_outbox SET status = ?, sent_at = ? WHERE id = ?',
                [$ok ? ($this->driver() === 'log' ? 'logged' : 'sent') : 'failed', now(), $row['id']]
            );
        }
        return count($rows);
    }

    public function driver(): string
    {
        return (string) ($this->config['driver'] ?? 'log');
    }

    private function deliver(string $phone, string $body): bool
    {
        if ($this->driver() === 'log') {
            $line = sprintf("[%s] to %s: %s\n", now(), $phone, str_replace("\n", ' ', $body));
            $dir = APP_ROOT . '/storage/logs';
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            return @file_put_contents($dir . '/sms.log', $line, FILE_APPEND | LOCK_EX) !== false;
        }
        // Add your SMS gateway here (for example an HTTP call with curl),
        // using keys from config.php. Return true when the gateway accepts it.
        return false;
    }
}
