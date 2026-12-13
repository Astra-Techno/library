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
        if ($this->app->auth()->member()) {
            return Response::redirect(url('/me'));
        }
        $as = $r->str('as') === 'member' ? 'member' : 'staff';
        return $this->view('login', ['title' => 'Sign in', 'bare' => true, 'next' => $r->str('next'), 'phone' => '', 'as' => $as]);
    }

    /**
     * Staff sign in with their phone number and PIN. Members do the same with
     * their phone or library card number and the PIN they chose (the form's
     * "as" field says which). Forms without "as" are staff, as before.
     */
    public function login(Request $r): Response
    {
        $phone = $r->str('phone');
        $pin = $r->str('pin');
        $as = $r->str('as') === 'member' ? 'member' : 'staff';
        if (!Auth::validPin($pin) && $pin !== '') {
            $error = 'The PIN is 4 to 6 numbers.';
        } elseif ($as === 'member') {
            $error = $this->app->auth()->attemptMember($phone, $pin);
        } else {
            $error = $this->app->auth()->attempt($phone, $pin);
        }
        if ($error !== null) {
            return new Response(
                \Library\View::render('login', ['title' => 'Sign in', 'bare' => true, 'next' => $r->str('next'), 'phone' => $phone, 'as' => $as, 'error' => $error]),
                422
            );
        }
        $home = $as === 'member' ? '/me' : '/';
        $next = $r->str('next');
        $ok = $next !== '' && str_starts_with($next, '/') && !str_starts_with($next, '//')
            && ($as === 'member') === \Library\App::isMemberPath($next);
        return Response::redirect(url($ok ? $next : $home));
    }

    public function logout(Request $r): Response
    {
        $wasMember = $this->app->auth()->member() !== null;
        $this->app->auth()->logout();
        return Response::redirect(url('/login', $wasMember ? ['as' => 'member'] : []));
    }
}
