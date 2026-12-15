<?php

declare(strict_types=1);

namespace Library\Controllers;

use Library\Desk;
use Library\Library;
use Library\Request;
use Library\Response;

/**
 * Suggestions under the search boxes, as the person types: a short JSON list
 * of books or members, best match first. Every search box still works without
 * them; pressing Search shows the full results as before.
 *
 *   GET /suggest?type=books|members|all&q=...   staff (desk=1 for the desk's words)
 *   GET /me/suggest?q=...                       a signed-in member, books only
 */
final class SuggestController extends Controller
{
    /** Rows in the list. A phone shows this many above its keyboard. */
    private const LIMIT = 6;

    private const BOOK_FILTERS = ['all', 'shelf', 'lent', 'late', 'out', 'held', 'free'];
    private const MEMBER_FILTERS = ['all', 'books', 'late', 'blocked', 'inactive', 'online', 'renew', 'expiring'];

    public function staff(Request $r): Response
    {
        $q = $this->query($r);
        $type = in_array($r->str('type'), ['books', 'members', 'all'], true) ? $r->str('type') : 'all';
        $desk = $r->str('desk') === '1';
        $for = $r->int('for');
        $filter = $r->str('filter', 'all');
        $per = $type === 'all' ? intdiv(self::LIMIT, 2) : self::LIMIT;
        $items = [];
        $more = false;
        if ($q !== '' && $type !== 'members') {
            $books = $this->lib->suggestBooks($q, in_array($filter, self::BOOK_FILTERS, true) ? $filter : 'all', $per + 1);
            $more = count($books) > $per;
            foreach (array_slice($books, 0, $per) as $b) {
                $items[] = $this->book($b, $desk, $for);
            }
        }
        if ($q !== '' && $type !== 'books') {
            $members = $this->lib->suggestMembers($q, $type === 'members' && in_array($filter, self::MEMBER_FILTERS, true) ? $filter : 'all', $per + 1);
            $more = $more || count($members) > $per;
            foreach (array_slice($members, 0, $per) as $m) {
                $items[] = $this->member($m, $desk);
            }
        }
        return $this->answer($q, $items, $more);
    }

    /** The member's own "Find a book": titles, authors and whether a book is free. No one else's name. */
    public function forMember(Request $r): Response
    {
        $q = $this->query($r);
        $me = (int) ($this->app->auth()->member()['id'] ?? 0);
        $filter = $r->str('filter') === 'free' ? 'free' : 'all';
        $books = $q !== '' ? $this->lib->suggestBooks($q, $filter, self::LIMIT + 1) : [];
        $items = [];
        foreach (array_slice($books, 0, self::LIMIT) as $b) {
            $st = Library::bookStatusFor($b, $me);
            $items[] = [
                'kind' => 'book',
                'id' => (int) $b['id'],
                'title' => (string) $b['title'],
                'sub' => (string) $b['author'],
                'badge' => ['key' => $st['key'], 'label' => $st['label']],
                'img' => Library::coverUrl($b),
                'letters' => self::letters((string) $b['title']),
                'tone' => avatar_tone((string) $b['title']),
                'free' => true,
            ];
        }
        return $this->answer($q, $items, count($books) > self::LIMIT);
    }

    /** @return array<string, mixed> */
    private function book(array $b, bool $desk, int $for): array
    {
        $author = trim((string) $b['author']);
        if ($desk) {
            $st = Desk::bookState($b);
            $shelf = trim((string) $b['shelf']);
            $sub = implode(' · ', array_filter([$author !== '' ? tx('By %s', $author) : '', $shelf !== '' ? tx('Shelf %s', $shelf) : '']));
            $badge = ['key' => $st['key'], 'label' => $st['label']];
        } else {
            $st = Library::bookStatus($b);
            $sub = !empty($b['loan_id']) && !empty($b['member_name'])
                ? 'With ' . $b['member_name']
                : implode(' · ', array_filter([$author, trim((string) $b['shelf'])]));
            $badge = ['key' => $st['key'], 'label' => $st['label']];
        }
        // Free to lend now: not lent, and not kept for someone else (the member being served may take their own hold).
        $free = empty($b['loan_id']) && (empty($b['hold_id']) || ($for > 0 && (int) $b['hold_member_id'] === $for));
        return [
            'kind' => 'book',
            'id' => (int) $b['id'],
            'title' => (string) $b['title'],
            'sub' => $sub,
            'badge' => $badge,
            'img' => Library::coverUrl($b),
            'letters' => self::letters((string) $b['title']),
            'tone' => avatar_tone((string) $b['title']),
            'free' => $free,
        ];
    }

    /** @return array<string, mixed> */
    private function member(array $m, bool $desk): array
    {
        $st = $this->lib->memberStatus($m);
        return [
            'kind' => 'member',
            'id' => (int) $m['id'],
            'title' => (string) $m['name'],
            'sub' => $desk
                ? tx('Card number') . ' ' . $m['card_no']
                : 'Card ' . $m['card_no'] . ' · ' . $this->lib->memberSummary($m),
            'badge' => !$desk && $st['key'] !== 'active' ? ['key' => $st['key'], 'label' => $st['label']] : null,
            'img' => Library::photoUrl($m),
            'letters' => initials((string) $m['name']),
            'tone' => avatar_tone((string) $m['name']),
            'free' => true,
        ];
    }

    private function answer(string $q, array $items, bool $more): Response
    {
        $res = Response::json(['ok' => true, 'q' => $q, 'items' => $items, 'more' => $more]);
        $res->headers['Cache-Control'] = 'private, no-store';
        return $res;
    }

    private function query(Request $r): string
    {
        return mb_substr($r->str('q'), 0, 100);
    }

    /** The first letters of a title, as on a book with no cover picture. */
    private static function letters(string $title): string
    {
        $clean = preg_replace('/[^\p{L}\p{N}]/u', '', $title) ?: '?';
        return mb_convert_case(mb_substr($clean, 0, 2), MB_CASE_TITLE);
    }
}
