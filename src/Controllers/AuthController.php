<?php

declare(strict_types=1);

namespace Library\Controllers;

use Library\Auth;
use Library\Request;
use Library\Response;
use Library\RuleError;

final class AuthController extends Controller
{
    public function setupForm(Request $r): Response
    {
        if ($this->app->settings()->isSetUp()) {
            return Response::redirect(url('/'));
        }
        return $this->view('setup', ['title' => 'Set up your library', 'bare' => true, 'old' => []]);
    }

    public function setup(Request $r): Response
    {
        if ($this->app->settings()->isSetUp()) {
            return Response::redirect(url('/'));
        }
        $library = $r->str('library_name');
        $pin = $r->str('pin');
        $old = ['library_name' => $library, 'name' => $r->str('name'), 'phone' => $r->str('phone')];
        try {
            if ($library === '') {
                throw new RuleError('Please type the library\'s name.');
            }
            if ($pin !== $r->str('pin_confirm')) {
                throw new RuleError('The two PINs are different. Please type the same PIN twice.');
            }
            $id = $this->app->db()->transaction(function () use ($library, $r, $pin) {
                $id = $this->lib->saveStaff(['name' => $r->str('name'), 'phone' => $r->str('phone'), 'role' => 'admin', 'pin' => $pin]);
                $this->app->settings()->set('library_name', mb_substr($library, 0, 80));
                $this->app->settings()->set('set_up', '1');
                return $id;
            });
        } catch (RuleError $e) {
            return $this->view('setup', ['title' => 'Set up your library', 'bare' => true, 'old' => $old, 'error' => $e->getMessage()]);
        }
        $this->app->auth()->login($id);
        $this->app->flash('Your library is ready. Add your first book or member.');
        return Response::redirect(url('/'));
    }

    public function loginForm(Request $r): Response
    {
        if ($this->app->auth()->user()) {
            return Response::redirect(url('/'));
        }
        return $this->view('login', ['title' => 'Sign in', 'bare' => true, 'next' => $r->str('next'), 'phone' => '']);
    }

    public function login(Request $r): Response
    {
        $phone = $r->str('phone');
        $error = Auth::validPin($r->str('pin')) || $r->str('pin') === ''
            ? $this->app->auth()->attempt($phone, $r->str('pin'))
            : 'The PIN is 4 to 6 digits.';
        if ($error !== null) {
            return new Response(
                \Library\View::render('login', ['title' => 'Sign in', 'bare' => true, 'next' => $r->str('next'), 'phone' => $phone, 'error' => $error]),
                422
            );
        }
        $next = $r->str('next');
        $to = $next !== '' && str_starts_with($next, '/') && !str_starts_with($next, '//') ? url($next) : url('/');
        return Response::redirect($to);
    }

    public function logout(Request $r): Response
    {
        $this->app->auth()->logout();
        return Response::redirect(url('/login'));
    }
}
