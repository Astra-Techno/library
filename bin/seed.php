<?php

declare(strict_types=1);

/*
 * Fills an empty library with sample books and members to try the app:
 *   php bin/seed.php
 * Run it after the first-time setup screen. It refuses if books already exist.
 */

if (PHP_SAPI !== 'cli') {
    exit("Run this from the command line.\n");
}

require dirname(__DIR__) . '/src/bootstrap.php';

$app = new Library\App(library_config());
$lib = $app->lib();
if (!$app->settings()->isSetUp()) {
    exit("Open the app in a browser and finish the setup screen first.\n");
}
if ((int) $app->db()->value('SELECT COUNT(*) FROM books') > 0) {
    exit("This library already has books. Sample data is only added to an empty library.\n");
}

$books = [
    ['Ponniyin Selvan', 'Kalki Krishnamurthy', 'Tamil A1'], ['Wings of Fire', 'A. P. J. Abdul Kalam', 'Bio B2'],
    ['The Guide', 'R. K. Narayan', 'Fiction C1'], ['Thirukkural', 'Thiruvalluvar', 'Tamil A2'],
    ['Malgudi Days', 'R. K. Narayan', 'Fiction C1'], ['The God of Small Things', 'Arundhati Roy', 'Fiction C2'],
    ['Sapiens', 'Yuval Noah Harari', 'History D1'], ['Atomic Habits', 'James Clear', 'Self E1'],
    ['Discovery of India', 'Jawaharlal Nehru', 'History D2'], ['Panchatantra', 'Vishnu Sharma', 'Kids K1'],
    ['Train to Pakistan', 'Khushwant Singh', 'Fiction C3'], ['Sivagamiyin Sabatham', 'Kalki Krishnamurthy', 'Tamil A1'],
];
$bookIds = [];
foreach ($books as $i => [$title, $author, $shelf]) {
    $bookIds[] = $lib->saveBook(['title' => $title, 'author' => $author, 'shelf' => $shelf, 'barcode' => (string) (9780000000000 + $i + 1)]);
}

$people = [['Ravi Kumar', '9840000001'], ['Meena S', '9840000002'], ['Karthik R', '9840000003'], ['Divya P', '9840000004'], ['Arun M', '9840000005']];
$memberIds = [];
foreach ($people as [$name, $phone]) {
    $memberIds[] = $lib->saveMember(['name' => $name, 'phone' => $phone]);
}

// A few books out, one of them late, so every screen has something to show.
$lib->lend($memberIds[0], $bookIds[0], date('Y-m-d', strtotime('+10 days')), null);
$lib->lend($memberIds[1], $bookIds[1], date('Y-m-d', strtotime('+1 day')), null);
$late = $lib->lend($memberIds[2], $bookIds[2], date('Y-m-d', strtotime('+7 days')), null);
$app->db()->run('UPDATE loans SET due_on = ?, lent_at = ? WHERE id = ?', [date('Y-m-d', strtotime('-3 days')), date('Y-m-d H:i:s', strtotime('-17 days')), $late]);
// Nothing from the sample data should go out by SMS.
$app->db()->run("UPDATE sms_outbox SET status = 'cancelled' WHERE status = 'queued'");

printf("Added %d books and %d members, with 3 books lent out (1 late).\n", count($bookIds), count($memberIds));
