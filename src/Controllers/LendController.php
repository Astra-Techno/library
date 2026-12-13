<?php

declare(strict_types=1);

namespace Library\Controllers;

use Library\Request;
use Library\Response;
use Library\RuleError;

/** Lend a book in three steps, and everything that happens to a loan after. */
final class LendController extends Controller
{
    public function form(Request $r, ?string $error = null): Response
    {
        $memberId = $r->int('member');
        $bookId = $r->int('book');
        $mq = mb_substr($r->str('mq'), 0, 100);
        $bq = mb_substr($r->str('bq'), 0, 100);

        // A scanned barcode that matches one book on the shelf picks it straight away.
        if ($bq !== '' && !$bookId && ($hit = $this->lib->bookByBarcode($bq)) && empty($hit['loan_id'])) {
            return Response::redirect(url('/lend', ['member' => $memberId ?: null, 'book' => $hit['id']]));
        }

        // So does a library card number (typed, or scanned from the member's phone).
        if ($mq !== '' && !$memberId && ($card = $this->lib->memberByCard($mq))) {
            return Response::redirect(url('/lend', ['member' => $card['id'], 'book' => $bookId ?: null]));
        }

        $member = $memberId ? $this->lib->member($memberId) : null;
        $book = $bookId ? $this->lib->book($bookId) : null;

        return $this->view('lend', [
            'title' => 'Lend a book',
            'nav' => 'lend',
            'member' => $member,
            'memberProblem' => $member ? $this->lib->cannotBorrow($member) : null,
            'book' => $book,
            'mq' => $mq,
            'bq' => $bq,
            'memberHits' => !$member && $mq !== '' ? $this->lib->members('all', $mq, 8) : [],
            'bookHits' => !$book && $bq !== '' ? $this->lib->books('all', $bq, 8) : [],
            'loanDays' => max(1, $this->app->settings()->int('loan_days')),
            'due' => $r->str('due'),
            'dueDate' => $r->str('due_date'),
            'error' => $error,
            'back' => $r->str('back'),
        ]);
    }

    public function store(Request $r): Response
    {
        $choice = $r->str('due');
        $dueOn = match (true) {
            $choice === 'custom' => $r->str('due_date'),
            ctype_digit($choice) && (int) $choice > 0 && (int) $choice <= 365 => date('Y-m-d', strtotime('+' . (int) $choice . ' days')),
            default => '',
        };
        try {
            $loanId = $this->lib->lend($r->int('member_id'), $r->int('book_id'), $dueOn, $this->staffId());
        } catch (RuleError $e) {
            if ($r->wantsJson()) {
                return $this->app->fail($r, $e->getMessage());
            }
            return $this->form(new Request('GET', '/lend', [
                'member' => $r->int('member_id'), 'book' => $r->int('book_id'),
                'due' => $choice, 'due_date' => $r->str('due_date'), 'back' => $r->str('back'),
            ]), $e->getMessage());
        }
        $loan = $this->lib->loan($loanId);
        $msg = sprintf('Lent "%s" to %s. Due back %s.', $loan['title'], $loan['member_name'], nice_date((string) $loan['due_on']));
        return $this->app->done($r, $msg, $this->app->back($r), ['undo' => (string) $loanId]);
    }

    public function giveBack(Request $r, int $id): Response
    {
        $loan = $this->lib->returnLoan($id, $this->staffId());
        if (!empty($loan['kept_for'])) {
            return $this->app->done($r, '"' . $loan['title'] . '" is back. Keep it at the desk for ' . $loan['kept_for'] . ', who has it on hold.', null, ['kept_for' => $loan['kept_for']]);
        }
        return $this->app->done($r, '"' . $loan['title'] . '" is back on the shelf.');
    }

    public function extend(Request $r, int $id): Response
    {
        $due = $this->lib->extendLoan($id, 7);
        return $this->app->done($r, 'Given 1 more week. Due back ' . nice_date($due) . '.', null, ['due' => $due]);
    }

    public function undo(Request $r, int $id): Response
    {
        $this->lib->undoLend($id);
        return $this->app->done($r, 'Undone. The book is back on the shelf.');
    }

    public function remind(Request $r, int $id): Response
    {
        $this->lib->sendLateReminder($id);
        return $this->app->done($r, 'Reminder SMS queued.');
    }
}
