<?php

declare(strict_types=1);

namespace Library;

/**
 * Sample books, members, loans and holds for trying the app (bin/seed.php).
 * It only adds: nothing already in the library is changed or removed, and it
 * adds the set once. The sample members have made-up phone numbers 90000 00001 to 05.
 */
final class SampleData
{
    public const FIRST_PHONE = '+919000000001';

    /** @return string what happened, in a sentence */
    public static function add(App $app, string $sample): string
    {
        $lib = $app->lib();
        $db = $app->db();
        if (!$app->settings()->isSetUp()) {
            return 'Sample data: not added. Open the app in a browser and finish the setup screen first.';
        }
        if ($db->value('SELECT id FROM members WHERE phone = ?', [self::FIRST_PHONE])) {
            return 'Sample data: already added, nothing to do.';
        }

        $ago = static fn (int $days, string $time = '11:00:00'): string => date('Y-m-d', strtotime("-$days days")) . ' ' . $time;
        $day = static fn (int $days): string => date('Y-m-d', strtotime(($days >= 0 ? '+' : '') . $days . ' days'));

        $books = [
            ['Ponniyin Selvan', 'Kalki Krishnamurthy', 'Tamil A1'], ['Wings of Fire', 'A. P. J. Abdul Kalam', 'Biography B2'],
            ['The Guide', 'R. K. Narayan', 'Fiction C1'], ['Thirukkural', 'Thiruvalluvar', 'Tamil A2'],
            ['Malgudi Days', 'R. K. Narayan', 'Fiction C1'], ['The God of Small Things', 'Arundhati Roy', 'Fiction C2'],
            ['Sapiens', 'Yuval Noah Harari', 'History D1'], ['Atomic Habits', 'James Clear', 'Self-help E1'],
            ['The Discovery of India', 'Jawaharlal Nehru', 'History D2'], ['Panchatantra', 'Vishnu Sharma', 'Children K1'],
            ['Train to Pakistan', 'Khushwant Singh', 'Fiction C3'], ['Sivagamiyin Sabatham', 'Kalki Krishnamurthy', 'Tamil A1'],
        ];

        $db->transaction(function () use ($app, $lib, $db, $books, $sample, $ago, $day) {
            $b = [];
            foreach ($books as $i => [$title, $author, $shelf]) {
                $barcode = sprintf('SAMPLE%03d', $i + 1);
                $id = (int) ($db->value('SELECT id FROM books WHERE barcode = ?', [$barcode]) ?: 0);
                if (!$id) {
                    $id = $lib->saveBook(['title' => $title, 'author' => $author, 'shelf' => $shelf, 'barcode' => $barcode, 'note' => 'Sample book']);
                    $file = sprintf('%s/covers/%02d.jpg', $sample, $i + 1);
                    if (is_file($file)) {
                        $lib->setCover($id, $app->covers()->fromBytes((string) file_get_contents($file)));
                    }
                }
                $b[] = $id;
            }

            $people = [
                ['Asha Sample', '9000000001', '1111', 'a'], ['Bala Sample', '9000000002', '2222', 'b'],
                ['Chitra Sample', '9000000003', '3333', 'c'], ['Deepak Sample', '9000000004', '4444', 'd'],
                ['Ezhil Sample', '9000000005', '', null],
            ];
            $m = [];
            foreach ($people as [$name, $phone, $pin, $photo]) {
                $id = $lib->saveMember(['name' => $name, 'phone' => $phone, 'pin' => $pin, 'note' => 'Sample member']);
                $db->run('UPDATE members SET created_at = ? WHERE id = ?', [$ago(60, '10:00:00'), $id]);
                if ($photo && is_file("$sample/photos/$photo.jpg")) {
                    $lib->setPhoto($id, $app->photos()->fromBytes((string) file_get_contents("$sample/photos/$photo.jpg")));
                }
                $m[] = $id;
            }
            [$asha, $bala, $chitra, $deepak] = $m;

            // Lend a book, then move its dates into the past, as if it happened then.
            $lent = function (int $member, int $book, int $daysAgo, int $dueIn) use ($lib, $db, $ago, $day): int {
                $loan = $lib->lend($member, $book, $day(max(0, $dueIn)), null);
                $db->run('UPDATE loans SET lent_at = ?, due_on = ? WHERE id = ?', [$ago($daysAgo), $day($dueIn), $loan]);
                return $loan;
            };
            $returned = function (int $loan, int $daysAgo) use ($lib, $db, $ago): void {
                $lib->returnLoan($loan, null);
                $db->run('UPDATE loans SET returned_at = ? WHERE id = ?', [$ago($daysAgo, '17:30:00'), $loan]);
            };

            // Past loans, so history pages have something in them.
            $returned($lent($deepak, $b[6], 40, -26), 27);
            $returned($lent($deepak, $b[7], 25, -11), 12);
            $returned($lent($asha, $b[3], 30, -16), 18);
            $returned($lent($bala, $b[9], 20, -6), 8);

            // Books out now.
            $lent($asha, $b[0], 4, 10);
            $lent($asha, $b[4], 9, 5);
            $lent($bala, $b[2], 17, -3);  // 3 days late
            $lent($bala, $b[5], 13, 1);   // due tomorrow
            $lent($deepak, $b[10], 2, 12);

            // Asha holds The Guide, which Bala has.
            $lib->placeHold($asha, $b[2]);

            // Chitra held Sivagamiyin Sabatham; it came back and is kept at the desk for her (she gets a message).
            $loan = $lent($deepak, $b[11], 15, -1);
            $lib->placeHold($chitra, $b[11]);
            $lib->returnLoan($loan, null);

            // Chitra's card runs out in 12 days and she asked to renew it.
            $db->run('UPDATE members SET valid_till = ? WHERE id = ?', [$day(12), $chitra]);
            $lib->requestRenewal($chitra);

            // Nothing from the sample data should go out by SMS.
            $db->run("UPDATE sms_outbox SET status = 'cancelled' WHERE status = 'queued'");
        });

        return 'Sample data: added 12 books and 5 members (Asha, Bala, Chitra, Deepak and Ezhil Sample), with loans, holds and a renewal request.';
    }
}
