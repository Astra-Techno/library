<?php

declare(strict_types=1);

namespace Library\Controllers;

use Library\Desk;
use Library\HttpError;
use Library\Request;
use Library\Response;
use Library\RuleError;

/**
 * The desk: the staff screens that work like a cash machine.
 * One question per screen, big buttons, English or Tamil, and nothing is
 * saved until the member of staff presses a Confirm button.
 *
 *   Issue:   scan member card -> scan books -> confirm -> done (print receipt)
 *   Return:  scan book -> check borrower and lateness -> confirm -> done
 *   Find:    search (typed or spoken) -> book with shelf and AVAILABLE / ISSUED
 *   Members: search member, add new member, member profile with borrowed books
 */
final class DeskController extends Controller
{
    /** At most this many choices on one screen. */
    private const PICK = 4;

    /* ------------------------------------------------------------ Home, language, help */

    public function setLang(Request $r): Response
    {
        $lang = $r->str('lang');
        if (!isset(Desk::LANGS[$lang])) {
            $lang = 'en';
        }
        if ($id = $this->staffId()) {
            $this->app->settings()->set('desk_lang_' . $id, $lang);
        }
        return Response::redirect($this->app->back($r, '/'));
    }

    public function help(Request $r): Response
    {
        return $this->screen('desk/help', ['title' => tx('Help'), 'back' => url('/')]);
    }

    /* ------------------------------------------------------------ Issue */

    /** Step 1: whose card is it? */
    public function issue(Request $r): Response
    {
        $q = $this->query($r);
        $books = $this->basket($r);
        $error = null;
        $hits = [];
        $more = false;
        if ($q !== '') {
            if ($m = $this->lib->memberByCard($q)) {
                return Response::redirect(url('/desk/issue/books', ['member' => $m['id'], 'books' => $this->ids($books)]));
            }
            $hits = $this->lib->members('all', $q, self::PICK + 1);
            if (count($hits) === 1) {
                return Response::redirect(url('/desk/issue/books', ['member' => $hits[0]['id'], 'books' => $this->ids($books)]));
            }
            $more = count($hits) > self::PICK;
            $hits = array_slice($hits, 0, self::PICK);
            if (!$hits) {
                $error = tx('No member found for "%s".', $q);
            }
        }
        return $this->screen('desk/scan', [
            'title' => tx('Issue book'),
            'step' => [1, 3],
            'heading' => tx('Scan member card'),
            'hint' => tx('Show the card to the camera, or type the card number.'),
            'placeholder' => tx('Card number, name or phone'),
            'action' => url('/desk/issue'),
            'hidden' => ['books' => $this->ids($books)],
            'q' => $q,
            'error' => $error,
            'numeric' => true,
            'memberHits' => $hits,
            'more' => $more,
            'suggest' => 'members',
            'pickUrl' => fn (array $m) => url('/desk/issue/books', ['member' => $m['id'], 'books' => $this->ids($books)]),
            'back' => url('/'),
        ], $error ? 422 : 200);
    }

    /** Step 2: scan the books, one at a time. */
    public function issueBooks(Request $r): Response
    {
        $member = $this->lib->member($r->int('member')) ?? $this->missing();
        if ($problem = $this->lib->borrowProblem($member)) {
            return $this->problem(tx('Cannot issue'), (string) Desk::borrowProblem($problem), url('/desk/issue'), $member);
        }
        $books = $this->basket($r);
        $room = $this->lib->canStillTake($member);

        if ($drop = $r->int('drop')) {
            $books = array_values(array_filter($books, static fn (int $id) => $id !== $drop));
            return Response::redirect(url('/desk/issue/books', ['member' => $member['id'], 'books' => $this->ids($books)]));
        }

        $q = $this->query($r);
        $error = null;
        $hits = [];
        $more = false;
        if ($q !== '') {
            $book = $this->lib->bookByBarcode($q);
            if (!$book) {
                $found = $this->lib->books('all', $q, self::PICK + 1);
                if (count($found) === 1) {
                    $book = $found[0];
                } else {
                    $more = count($found) > self::PICK;
                    $hits = array_slice($found, 0, self::PICK);
                }
            }
            if ($book) {
                $error = $this->cannotAdd($book, $member, $books, $room);
                if ($error === null) {
                    $books[] = (int) $book['id'];
                    return Response::redirect(url('/desk/issue/books', ['member' => $member['id'], 'books' => $this->ids($books)]));
                }
            } elseif (!$hits) {
                $error = tx('No book found for "%s".', $q);
            }
        }

        $picked = $this->pickedBooks($books);
        return $this->screen('desk/scan', [
            'title' => tx('Issue book'),
            'step' => [2, 3],
            'heading' => tx('Scan book'),
            'hint' => $picked ? tx('Scan another book, or press Next.') : tx('Show the barcode to the camera, or type the book number or title.'),
            'placeholder' => tx('Barcode, ISBN or title'),
            'action' => url('/desk/issue/books'),
            'hidden' => ['member' => $member['id'], 'books' => $this->ids($books)],
            'q' => $q,
            'error' => $error,
            'numeric' => false,
            'member' => $member,
            'room' => $room,
            'picked' => $picked,
            'bookHits' => $hits,
            'more' => $more,
            'suggest' => 'books',
            'suggestOpts' => ['free' => true, 'for' => $member['id']],
            'pickUrl' => fn (array $b) => url('/desk/issue/add', ['member' => $member['id'], 'books' => $this->ids($books), 'book' => $b['id']]),
            'dropUrl' => fn (int $id) => url('/desk/issue/books', ['member' => $member['id'], 'books' => $this->ids($books), 'drop' => $id]),
            'next' => $picked ? url('/desk/issue/confirm', ['member' => $member['id'], 'books' => $this->ids($books)]) : null,
            'back' => url('/desk/issue', ['books' => null]),
        ], $error ? 422 : 200);
    }

    /** A book picked from a list (no barcode to type): add it by its id. */
    public function issueAdd(Request $r): Response
    {
        $member = $this->lib->member($r->int('member')) ?? $this->missing();
        $book = $this->lib->book($r->int('book')) ?? $this->missing();
        $books = $this->basket($r);
        $error = $this->cannotAdd($book, $member, $books, $this->lib->canStillTake($member));
        if ($error !== null) {
            return $this->problem(tx('Cannot issue'), $error, url('/desk/issue/books', ['member' => $member['id'], 'books' => $this->ids($books)]), $member);
        }
        $books[] = (int) $book['id'];
        return Response::redirect(url('/desk/issue/books', ['member' => $member['id'], 'books' => $this->ids($books)]));
    }

    /** Step 3: check everything before saving. */
    public function issueConfirm(Request $r): Response
    {
        $member = $this->lib->member($r->int('member')) ?? $this->missing();
        $books = $this->pickedBooks($this->basket($r));
        if (!$books) {
            return Response::redirect(url('/desk/issue/books', ['member' => $member['id']]));
        }
        if ($problem = $this->lib->borrowProblem($member)) {
            return $this->problem(tx('Cannot issue'), (string) Desk::borrowProblem($problem), url('/desk/issue'), $member);
        }
        return $this->screen('desk/issue_confirm', [
            'title' => tx('Check and confirm'),
            'step' => [3, 3],
            'member' => $member,
            'books' => $books,
            'dueOn' => $this->dueOn(),
            'back' => url('/desk/issue/books', ['member' => $member['id'], 'books' => $this->ids(array_column($books, 'id'))]),
        ]);
    }

    /** Save the issue: every book, or none. */
    public function issueStore(Request $r): Response
    {
        $memberId = $r->int('member');
        $ids = $this->basket($r);
        $member = $this->lib->member($memberId) ?? $this->missing();
        if (!$ids) {
            return Response::redirect(url('/desk/issue/books', ['member' => $memberId]));
        }
        $due = $this->dueOn();
        $staff = $this->staffId();
        try {
            if (count($ids) > $this->lib->canStillTake($member)) {
                throw new RuleError(tx('This member can take only %d more.', $this->lib->canStillTake($member)));
            }
            $loans = $this->app->db()->transaction(function () use ($ids, $memberId, $due, $staff) {
                $out = [];
                foreach ($ids as $bookId) {
                    $out[] = $this->lib->lend($memberId, $bookId, $due, $staff);
                }
                return $out;
            });
        } catch (RuleError $e) {
            return $this->problem(tx('Cannot issue'), $e->getMessage(), url('/desk/issue/books', ['member' => $memberId, 'books' => $this->ids($ids)]), $member);
        }
        return Response::redirect(url('/desk/issue/done', ['loans' => $this->ids($loans)]));
    }

    public function issueDone(Request $r): Response
    {
        $loans = $this->loans($r);
        if (!$loans) {
            return Response::redirect(url('/'));
        }
        $member = $this->lib->member((int) $loans[0]['member_id']);
        return $this->screen('desk/issue_done', [
            'title' => count($loans) === 1 ? tx('Book issued') : tx('%d books issued', count($loans)),
            'loans' => $loans,
            'member' => $member,
            'books' => array_map(fn (array $l) => $this->lib->book((int) $l['book_id']) ?? $l, $loans),
            'canUndo' => array_reduce($loans, static fn (bool $ok, array $l) => $ok && !$l['returned_at'] && strtotime((string) $l['lent_at']) >= time() - 120, true),
            'noNav' => true,
        ]);
    }

    /** "Wrong book? Undo", for two minutes after an issue. */
    public function issueUndo(Request $r): Response
    {
        $loans = $this->loans($r);
        try {
            $this->app->db()->transaction(function () use ($loans) {
                foreach ($loans as $l) {
                    $this->lib->undoLend((int) $l['id']);
                }
            });
        } catch (RuleError $e) {
            return $this->problem(tx('Something went wrong'), $e->getMessage(), url('/'));
        }
        return $this->screen('desk/message', [
            'title' => tx('Issue undone'),
            'tone' => 'ok',
            'text' => tx('The books are back on the shelf list.'),
            'noNav' => true,
            'actions' => [[url('/desk/issue'), tx('Issue another'), 'book-out'], [url('/'), tx('Home'), 'home']],
        ]);
    }

    /* ------------------------------------------------------------ Return */

    public function giveBack(Request $r): Response
    {
        $q = $this->query($r);
        $error = null;
        $hits = [];
        $more = false;
        if ($q !== '') {
            $book = $this->lib->bookByBarcode($q);
            if ($book && empty($book['loan_id'])) {
                return $this->problem(tx('Cannot return'), tx('This book is not issued. It should be on the shelf.'), url('/desk/return'), null, $book);
            }
            if (!$book) {
                $found = $this->lib->books('out', $q, self::PICK + 1);
                if (count($found) === 1) {
                    $book = $found[0];
                }
                $more = count($found) > self::PICK;
                $hits = $book ? [] : array_slice($found, 0, self::PICK);
            }
            if ($book) {
                return Response::redirect(url('/desk/return/confirm', ['book' => $book['id']]));
            }
            if (!$hits) {
                $error = tx('No book found for "%s".', $q);
            }
        }
        return $this->screen('desk/scan', [
            'title' => tx('Return book'),
            'step' => [1, 2],
            'heading' => tx('Scan book'),
            'hint' => tx('Show the barcode to the camera, or type the book number or title.'),
            'placeholder' => tx('Barcode, ISBN or title'),
            'action' => url('/desk/return'),
            'hidden' => [],
            'q' => $q,
            'error' => $error,
            'numeric' => false,
            'bookHits' => $hits,
            'more' => $more,
            'suggest' => 'books',
            'suggestOpts' => ['filter' => 'out'],
            'pickUrl' => fn (array $b) => url('/desk/return/confirm', ['book' => $b['id']]),
            'back' => url('/'),
        ], $error ? 422 : 200);
    }

    public function returnConfirm(Request $r): Response
    {
        $book = $this->lib->book($r->int('book')) ?? $this->missing();
        if (empty($book['loan_id'])) {
            return $this->problem(tx('Cannot return'), tx('This book is not issued. It should be on the shelf.'), url('/desk/return'), null, $book);
        }
        return $this->screen('desk/return_confirm', [
            'title' => tx('Check and confirm'),
            'step' => [2, 2],
            'book' => $book,
            'member' => $this->lib->member((int) $book['member_id']),
            'late' => Desk::lateness((string) $book['due_on']),
            'back' => url('/desk/return'),
        ]);
    }

    public function returnStore(Request $r): Response
    {
        $loanId = $r->int('loan');
        try {
            $this->lib->returnLoan($loanId, $this->staffId());
        } catch (RuleError $e) {
            return $this->problem(tx('Cannot return'), $e->getMessage(), url('/desk/return'));
        }
        return Response::redirect(url('/desk/return/done', ['loan' => $loanId]));
    }

    public function returnDone(Request $r): Response
    {
        $loan = $this->lib->loan($r->int('loan'));
        if (!$loan || !$loan['returned_at']) {
            return Response::redirect(url('/desk/return'));
        }
        $book = $this->lib->book((int) $loan['book_id']);
        return $this->screen('desk/return_done', [
            'title' => tx('Book returned'),
            'loan' => $loan,
            'book' => $book,
            'lateDays' => max(0, days_between((string) $loan['due_on'], substr((string) $loan['returned_at'], 0, 10))),
            'keptFor' => $book && !empty($book['hold_id']) ? (string) $book['hold_member_name'] : null,
            'noNav' => true,
        ]);
    }

    /* ------------------------------------------------------------ Find */

    public function find(Request $r): Response
    {
        $q = $this->query($r);
        if ($q !== '' && ($book = $this->lib->bookByBarcode($q))) {
            return Response::redirect(url('/desk/find/' . $book['id']));
        }
        $page = max(1, $r->int('page', 1));
        $books = $q !== '' ? $this->lib->books('all', $q, self::PICK, ($page - 1) * self::PICK) : [];
        $total = $q !== '' ? $this->lib->countBooks('all', $q) : 0;
        return $this->screen('desk/find', [
            'title' => tx('Find book'),
            'q' => $q,
            'books' => $books,
            'nextPage' => $total > $page * self::PICK ? url('/desk/find', ['q' => $q, 'page' => $page + 1]) : null,
            'error' => $q !== '' && !$books ? tx('No book found for "%s".', $q) : null,
            'back' => $page > 1 ? url('/desk/find', ['q' => $q, 'page' => $page - 1]) : url('/'),
        ]);
    }

    public function findBook(Request $r, int $id): Response
    {
        $book = $this->lib->book($id) ?? $this->missing();
        return $this->screen('desk/book', [
            'title' => (string) $book['title'],
            'book' => $book,
            'state' => Desk::bookState($book),
            'back' => $this->app->back($r, '/desk/find'),
        ]);
    }

    /* ------------------------------------------------------------ Members */

    public function members(Request $r): Response
    {
        return $this->screen('desk/members', ['title' => tx('Members'), 'back' => url('/')]);
    }

    public function memberSearch(Request $r): Response
    {
        $q = $this->query($r);
        $hits = [];
        $more = false;
        $error = null;
        if ($q !== '') {
            if ($m = $this->lib->memberByCard($q)) {
                return Response::redirect(url('/desk/members/' . $m['id']));
            }
            $hits = $this->lib->members('all', $q, self::PICK + 1);
            if (count($hits) === 1) {
                return Response::redirect(url('/desk/members/' . $hits[0]['id']));
            }
            $more = count($hits) > self::PICK;
            $hits = array_slice($hits, 0, self::PICK);
            if (!$hits) {
                $error = tx('No member found for "%s".', $q);
            }
        }
        return $this->screen('desk/scan', [
            'title' => tx('Search member'),
            'heading' => tx('Search member'),
            'hint' => tx('Show the card to the camera, or type the card number.'),
            'placeholder' => tx('Card number, name or phone'),
            'action' => url('/desk/members/search'),
            'hidden' => [],
            'q' => $q,
            'error' => $error,
            'numeric' => false,
            'memberHits' => $hits,
            'more' => $more,
            'suggest' => 'members',
            'pickUrl' => fn (array $m) => url('/desk/members/' . $m['id']),
            'back' => url('/desk/members'),
        ], $error ? 422 : 200);
    }

    public function memberNew(Request $r, ?string $error = null, array $old = []): Response
    {
        return $this->screen('desk/member_new', [
            'title' => tx('Add new member'),
            'error' => $error,
            'old' => $old,
            'back' => url('/desk/members'),
        ], $error ? 422 : 200);
    }

    public function memberStore(Request $r): Response
    {
        $data = ['name' => $r->str('name'), 'phone' => $r->str('phone'), 'send_card' => '1'];
        try {
            $id = $this->lib->saveMember($data);
        } catch (RuleError $e) {
            return $this->memberNew($r, $e->getMessage(), $data);
        }
        return Response::redirect(url('/desk/members/' . $id . '/added'));
    }

    public function memberAdded(Request $r, int $id): Response
    {
        $m = $this->lib->member($id) ?? $this->missing();
        return $this->screen('desk/member_added', ['title' => tx('Member added'), 'member' => $m, 'noNav' => true]);
    }

    public function member(Request $r, int $id): Response
    {
        $m = $this->lib->member($id) ?? $this->missing();
        return $this->screen('desk/member', [
            'title' => (string) $m['name'],
            'member' => $m,
            'problem' => Desk::borrowProblem($this->lib->borrowProblem($m)),
            'loans' => $this->lib->memberLoans($id, true),
            'back' => $this->app->back($r, '/desk/members'),
        ]);
    }

    /* ------------------------------------------------------------ Helpers */

    /** Render a desk screen in the member of staff's language. */
    private function screen(string $view, array $vars, int $status = 200): Response
    {
        // Light up the tab the job belongs to: Lend for issuing, Books for finding, Members for members.
        $path = $this->app->path();
        $vars += ['nav' => match (true) {
            str_contains($path, '/desk/issue') => 'lend',
            str_contains($path, '/desk/find') => 'books',
            str_contains($path, '/desk/members') => 'members',
            default => 'home',
        }];
        return new Response(Desk::page($view, $vars), $status);
    }

    /** The error screen: what went wrong, in big words, and how to go on. */
    private function problem(string $title, string $text, string $tryAgain, ?array $member = null, ?array $book = null): Response
    {
        return $this->screen('desk/message', [
            'title' => $title,
            'tone' => 'error',
            'text' => $text,
            'member' => $member,
            'book' => $book,
            'actions' => [[$tryAgain, tx('Try again'), 'undo']],
            'back' => $tryAgain,
        ], 422);
    }

    private function missing(): never
    {
        throw new HttpError(404, tx('Not found'));
    }

    private function query(Request $r): string
    {
        return mb_substr($r->str('q'), 0, 100);
    }

    /** The books picked so far, kept in the address as "books=4,9". At most 20. */
    private function basket(Request $r): array
    {
        $raw = $r->input('books', '');
        $parts = is_array($raw) ? $raw : explode(',', (string) $raw);
        $ids = [];
        foreach ($parts as $p) {
            $p = trim((string) $p);
            if (ctype_digit($p) && (int) $p > 0 && !in_array((int) $p, $ids, true)) {
                $ids[] = (int) $p;
            }
        }
        return array_slice($ids, 0, 20);
    }

    private function ids(array $ids): ?string
    {
        return $ids ? implode(',', array_map('intval', $ids)) : null;
    }

    /** @return list<array<string, mixed>> */
    private function pickedBooks(array $ids): array
    {
        return array_values(array_filter(array_map(fn (int $id) => $this->lib->book($id), $ids)));
    }

    /** @return list<array<string, mixed>> the loans named in the address (loans=3,4), all one member's */
    private function loans(Request $r): array
    {
        $raw = $r->input('loans', '');
        $out = [];
        $member = null;
        foreach (is_array($raw) ? $raw : explode(',', (string) $raw) as $id) {
            $id = trim((string) $id);
            if (ctype_digit($id) && ($l = $this->lib->loan((int) $id))) {
                $member ??= (int) $l['member_id'];
                if ($member !== (int) $l['member_id']) {
                    continue;
                }
                $out[(int) $id] = $l;
            }
        }
        return array_values(array_slice($out, 0, 20, true));
    }

    private function dueOn(): string
    {
        return date('Y-m-d', strtotime('+' . max(1, $this->app->settings()->int('loan_days')) . ' days'));
    }

    /** Why this book can't go on this member's list, or null. */
    private function cannotAdd(array $book, array $member, array $books, int $room): ?string
    {
        if (in_array((int) $book['id'], $books, true)) {
            return tx('This book is already in the list.');
        }
        if (!empty($book['loan_id'])) {
            return tx('This book is already issued to %s.', (string) $book['member_name']);
        }
        if (!empty($book['hold_id']) && (int) $book['hold_member_id'] !== (int) $member['id']) {
            return tx('This book is kept for %s until %s.', (string) $book['hold_member_name'], Desk::date((string) $book['hold_keep_till']));
        }
        if (count($books) >= $room) {
            return tx('This member can take only %d more.', $room);
        }
        return null;
    }
}
