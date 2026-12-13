<?php

declare(strict_types=1);

namespace Library\Controllers;

use Library\Request;
use Library\Response;
use Library\RuleError;

final class BookController extends Controller
{
    private const FILTERS = ['all' => 'All', 'shelf' => 'On the shelf', 'lent' => 'Lent out', 'late' => 'Late'];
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
            $id = $this->lib->saveBook($this->fields($r));
        } catch (RuleError $e) {
            return $this->view('books/form', ['title' => 'Add a book', 'nav' => 'books', 'book' => $this->fields($r), 'error' => $e->getMessage()]);
        }
        $book = $this->lib->book($id);
        if ($r->str('then') === 'another') {
            $this->app->flash('Added "' . $book['title'] . '". Add the next one.');
            return Response::redirect(url('/books/new'));
        }
        $this->app->flash('"' . $book['title'] . '" is on the shelf and ready to lend.');
        return Response::redirect(url('/books/' . $id));
    }

    public function show(Request $r, int $id): Response
    {
        $book = $this->lib->book($id) ?? $this->notFound('Book');
        return $this->view('books/show', [
            'title' => (string) $book['title'],
            'nav' => 'books',
            'book' => $book,
            'history' => $this->lib->bookHistory($id, 10),
            'backTo' => url('/books'),
        ]);
    }

    public function edit(Request $r, int $id): Response
    {
        $book = $this->lib->book($id) ?? $this->notFound('Book');
        return $this->view('books/form', ['title' => 'Edit book', 'nav' => 'books', 'book' => $book]);
    }

    public function update(Request $r, int $id): Response
    {
        $this->lib->book($id) ?? $this->notFound('Book');
        try {
            $this->lib->saveBook($this->fields($r), $id);
        } catch (RuleError $e) {
            return $this->view('books/form', ['title' => 'Edit book', 'nav' => 'books', 'book' => ['id' => $id] + $this->fields($r), 'error' => $e->getMessage()]);
        }
        $this->app->flash('Book saved.');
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
