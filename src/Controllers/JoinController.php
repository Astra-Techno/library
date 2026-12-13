<?php

declare(strict_types=1);

namespace Library\Controllers;

use Library\Request;
use Library\Response;
use Library\RuleError;
use Library\View;

/**
 * The public sign-up page. Anyone with the link can join; they become a
 * member straight away, choose a PIN, and see their card number. They are
 * signed in to their member pages right away. Staff can deactivate the
 * account later from the member's profile.
 */
final class JoinController extends Controller
{
    public function form(Request $r): Response
    {
        $joined = null;
        if ($r->str('done') === '1' && !empty($_SESSION['joined'])) {
            $joined = $this->lib->member((int) $_SESSION['joined']);
        }
        return $this->page(['joined' => $joined]);
    }

    public function store(Request $r): Response
    {
        $old = ['name' => $r->str('name'), 'phone' => $r->str('phone')];
        if (!$this->lib->signupOpen()) {
            return $this->page([], 403);
        }
        // A hidden field people never see. Bots that fill in every box get a polite page and nothing is saved.
        if ($r->str('website') !== '') {
            return $this->page(['old' => [], 'error' => 'Thank you. Please visit the library desk to finish joining.'], 422);
        }
        try {
            $id = $this->lib->signUp($old + ['pin' => $r->str('pin'), 'pin_confirm' => $r->str('pin_confirm')], hash('sha256', 'join|' . $r->clientIp()));
        } catch (RuleError $e) {
            return $this->page(['old' => $old, 'error' => $e->getMessage()], 422);
        }
        // Sign the new member in on their phone. Not when staff are signed in on
        // this device (someone joining at the desk), so staff stay signed in.
        if (!$this->app->auth()->user()) {
            $this->app->auth()->loginMember($id);
        }
        $_SESSION['joined'] = $id;
        return Response::redirect(url('/join', ['done' => '1']));
    }

    /** @param array<string, mixed> $vars */
    private function page(array $vars, int $status = 200): Response
    {
        return new Response(View::render('join', $vars + [
            'title' => 'Join the library',
            'bare' => true,
            'open' => $this->lib->signupOpen(),
            'old' => [],
            'joined' => null,
        ]), $status);
    }
}
