<?php

declare(strict_types=1);

namespace Library\Controllers;

use Library\Request;
use Library\Response;

final class HomeController extends Controller
{
    public function index(Request $r): Response
    {
        return $this->view('home', [
            'title' => 'Home',
            'nav' => 'home',
            'stats' => $this->lib->stats(),
            'late' => $this->lib->lateLoans(5),
            'fab' => true,
        ]);
    }

    public function search(Request $r): Response
    {
        $q = mb_substr($r->str('q'), 0, 100);
        $hits = $this->lib->search($q, 10);
        // A barcode scan that matches exactly one book goes straight to it.
        if ($q !== '' && ($book = $this->lib->bookByBarcode($q))) {
            return Response::redirect(url('/books/' . $book['id']));
        }
        return $this->view('search', ['title' => 'Search', 'nav' => 'home', 'q' => $q, 'hits' => $hits]);
    }

    public function late(Request $r): Response
    {
        return $this->view('late', ['title' => 'Late returns', 'nav' => 'home', 'late' => $this->lib->lateLoans(200)]);
    }

    public function help(Request $r): Response
    {
        return $this->view('help', ['title' => 'How the library app works', 'nav' => 'settings']);
    }
}
