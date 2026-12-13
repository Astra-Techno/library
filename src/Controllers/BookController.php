<?php

declare(strict_types=1);

namespace Library\Controllers;

use Library\Request;
use Library\Response;
use Library\RuleError;

final class BookController extends Controller
{
    private const FILTERS = ['all' => 'All', 'shelf' => 'On the shelf', 'lent' => 'Lent out', 'late' => 'Late', 'held' => 'Kept for holds'];
    private const PER_PAGE = 40;

    public function index(Request $r): Response
    {
        $filter = $r->str('filter', 'all');
        if (!array_key_exists($filter, self::FILTERS) && $filter !== 'out') {
            $filter = 'all';
        }
        $q = mb_substr($r->str('q'), 0, 100);
        [$page, $offset] = $this->paging($r, self::PER_PAGE);
        $total = $this->lib->countBooks($filter, $q);
        return $this->view('books/index', [
            'title' => $filter === 'out' ? 'Take a book back' : 'Books',
            'nav' => 'books',
            'filters' => self::FILTERS,
            'filter' => $filter,
            'q' => $q,
            'books' => $this->lib->books($filter, $q, self::PER_PAGE, $offset),
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / self::PER_PAGE)),
            'fab' => true,
        ]);
    }

    public function create(Request $r): Response
    {
        return $this->view('books/form', ['title' => 'Add a book', 'nav' => 'books', 'book' => ['barcode' => $r->str('barcode')], 'errors' => null]);
    }

    public function store(Request $r): Response
    {
        try {
            [$id, $found] = $this->save($r, null);
        } catch (RuleError $e) {
            return $this->view('books/form', ['title' => 'Add a book', 'nav' => 'books', 'book' => $this->fields($r), 'error' => $e->getMessage()]);
        }
        $book = $this->lib->book($id);
        $extra = $found ? ' Found its cover online.' : '';
        if ($r->str('then') === 'another') {
            $this->app->flash('Added "' . $book['title'] . '".' . $extra . ' Add the next one.');
            return Response::redirect(url('/books/new'));
        }
        $this->app->flash('"' . $book['title'] . '" is on the shelf and ready to lend.' . $extra);
        return Response::redirect(url('/books/' . $id));
    }

    /**
     * Save the book's details and its picture together.
     * A new photo wins; otherwise "remove" clears it; otherwise, if asked, look
     * the cover up online by ISBN. The photo is checked before anything is saved,
     * so a bad file never leaves a half-saved book.
     *
     * @return array{0: int, 1: bool} the book id, and whether a cover was found online
     */
    private function save(Request $r, ?int $id): array
    {
        $covers = $this->app->covers();
        $upload = $r->file('cover');
        $newCover = $upload ? $covers->fromUpload($upload) : null;
        try {
            $id = $this->lib->saveBook($this->fields($r), $id);
        } catch (RuleError $e) {
            $covers->delete($newCover);
            throw $e;
        }
        if ($newCover !== null) {
            $this->lib->setCover($id, $newCover);
            return [$id, false];
        }
        if ($r->str('remove_cover') === '1') {
            $this->lib->setCover($id, null);
            return [$id, false];
        }
        if ($r->str('find_cover') === '1' && empty($this->lib->book($id)['cover'])) {
            return [$id, $this->lib->findCoverOnline($id)];
        }
        return [$id, false];
    }

    /** The cover picture itself. Each picture has its own address, so browsers may keep it for good. */
    public function cover(Request $r, int $id): Response
    {
        $book = $this->lib->book($id) ?? $this->notFound('Book');
        $file = $this->app->covers()->path($book['cover'] ?? null) ?? $this->notFound('Picture');
        return new Response((string) file_get_contents($file), 200, [
            'Content-Type' => \Library\Covers::mime($file),
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'Content-Disposition' => 'inline',
        ]);
    }

    public function findCover(Request $r, int $id): Response
    {
        $book = $this->lib->book($id) ?? $this->notFound('Book');
        $isbn = \Library\Covers::isbn($book['isbn'] ?? null) ?? \Library\Covers::isbn($book['barcode'] ?? null);
        if ($isbn === null) {
            return $this->app->fail($r, 'Add the book\'s ISBN first. It is the number under the barcode on the back cover.', 422, url('/books/' . $id . '/edit'));
        }
        if (!$this->lib->findCoverOnline($id)) {
            return $this->app->fail($r, 'No cover was found online for ISBN ' . $isbn . '. You can take a photo of it instead.', 422, url('/books/' . $id));
        }
        return $this->app->done($r, 'Found the cover online.', url('/books/' . $id));
    }

    public function show(Request $r, int $id): Response
    {
        $this->lib->tidyHolds();
        $book = $this->lib->book($id) ?? $this->notFound('Book');
        return $this->view('books/show', [
            'title' => (string) $book['title'],
            'nav' => 'books',
            'book' => $book,
            'history' => $this->lib->bookHistory($id, 10),
            'holds' => $this->lib->bookHolds($id),
            'backTo' => url('/books'),
        ]);
    }

    /** Staff cancel a member's hold. The member gets a message in their app. */
    public function cancelHold(Request $r, int $id): Response
    {
        $hold = $this->lib->cancelHold($id, null);
        return $this->app->done($r, $hold['member_name'] . '\'s hold on "' . $hold['title'] . '" is cancelled.', url('/books/' . $hold['book_id']));
    }

    public function edit(Request $r, int $id): Response
    {
        $book = $this->lib->book($id) ?? $this->notFound('Book');
        return $this->view('books/form', ['title' => 'Edit book', 'nav' => 'books', 'book' => $book]);
    }

    public function update(Request $r, int $id): Response
    {
        $old = $this->lib->book($id) ?? $this->notFound('Book');
        try {
            [, $found] = $this->save($r, $id);
        } catch (RuleError $e) {
            return $this->view('books/form', ['title' => 'Edit book', 'nav' => 'books', 'book' => ['id' => $id, 'cover' => $old['cover'] ?? null] + $this->fields($r), 'error' => $e->getMessage()]);
        }
        $this->app->flash('Book saved.' . ($found ? ' Found its cover online.' : ''));
        return Response::redirect(url('/books/' . $id));
    }

    public function destroy(Request $r, int $id): Response
    {
        $this->app->requireAdmin();
        $book = $this->lib->book($id) ?? $this->notFound('Book');
        $this->lib->deleteBook($id);
        return $this->app->done($r, '"' . $book['title'] . '" was removed.', url('/books'));
    }

    /** @return array<string, string> */
    private function fields(Request $r): array
    {
        return [
            'title' => $r->str('title'),
            'author' => $r->str('author'),
            'shelf' => $r->str('shelf'),
            'barcode' => $r->str('barcode'),
            'isbn' => $r->str('isbn'),
            'note' => $r->str('note'),
        ];
    }
}
