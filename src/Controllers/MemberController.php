<?php

declare(strict_types=1);

namespace Library\Controllers;

use Library\Request;
use Library\Response;
use Library\RuleError;

final class MemberController extends Controller
{
    private const FILTERS = ['all' => 'All', 'books' => 'Has books', 'late' => 'Late', 'blocked' => 'Blocked', 'expiring' => 'Renew soon', 'renew' => 'Asked to renew', 'online' => 'Joined online', 'inactive' => 'Deactivated'];
    private const PER_PAGE = 40;

    public function index(Request $r): Response
    {
        $filter = $r->str('filter', 'all');
        if (!array_key_exists($filter, self::FILTERS)) {
            $filter = 'all';
        }
        $q = mb_substr($r->str('q'), 0, 100);
        [$page, $offset] = $this->paging($r, self::PER_PAGE);
        $total = $this->lib->countMembers($filter, $q);
        return $this->view('members/index', [
            'title' => 'Members',
            'nav' => 'members',
            'filters' => self::FILTERS,
            'filter' => $filter,
            'q' => $q,
            'members' => $this->lib->members($filter, $q, self::PER_PAGE, $offset),
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / self::PER_PAGE)),
            'fab' => true,
        ]);
    }

    public function create(Request $r): Response
    {
        return $this->view('members/form', [
            'title' => 'New member',
            'nav' => 'members',
            'member' => ['name' => $r->str('name')],
            'cardNo' => $this->lib->nextCardNo(),
        ]);
    }

    public function store(Request $r): Response
    {
        $data = $this->fields($r) + ['send_card' => $r->str('send_card'), 'pin' => $r->str('pin')];
        $photo = null;
        try {
            $photo = $this->uploadedPhoto($r);
            $id = $this->lib->saveMember($data);
        } catch (RuleError $e) {
            $this->app->photos()->delete($photo);
            unset($data['pin']);
            return $this->view('members/form', [
                'title' => 'New member', 'nav' => 'members', 'member' => $data,
                'cardNo' => $this->lib->nextCardNo(), 'error' => $e->getMessage(),
            ]);
        }
        if ($photo !== null) {
            $this->lib->setPhoto($id, $photo);
        }
        $m = $this->lib->member($id);
        $this->app->flash($m['name'] . ' is a member now. Card number ' . $m['card_no'] . '.');
        if ($r->str('then') === 'lend') {
            return Response::redirect(url('/lend', ['member' => $id]));
        }
        return Response::redirect(url('/members/' . $id));
    }

    public function show(Request $r, int $id): Response
    {
        $m = $this->lib->member($id) ?? $this->notFound('Member');
        return $this->view('members/show', [
            'title' => (string) $m['name'],
            'nav' => 'members',
            'm' => $m,
            'status' => $this->lib->memberStatus($m),
            'current' => $this->lib->memberLoans($id, true),
            'history' => $this->lib->memberLoans($id, false, 20),
            'holds' => $this->lib->memberHolds($id),
            'pushPhones' => $this->app->lib()->alertPhones($id),
        ]);
    }

    public function edit(Request $r, int $id): Response
    {
        $m = $this->lib->member($id) ?? $this->notFound('Member');
        return $this->view('members/form', ['title' => 'Edit member', 'nav' => 'members', 'member' => $m, 'cardNo' => $m['card_no']]);
    }

    public function update(Request $r, int $id): Response
    {
        $m = $this->lib->member($id) ?? $this->notFound('Member');
        $data = $this->fields($r) + ['valid_till' => $r->str('valid_till')];
        $photo = null;
        try {
            $photo = $this->uploadedPhoto($r);
            $this->lib->saveMember($data, $id);
        } catch (RuleError $e) {
            $this->app->photos()->delete($photo);
            return $this->view('members/form', [
                'title' => 'Edit member', 'nav' => 'members', 'member' => ['id' => $id, 'card_no' => $m['card_no']] + $data,
                'cardNo' => $m['card_no'], 'error' => $e->getMessage(),
            ]);
        }
        if ($photo !== null) {
            $this->lib->setPhoto($id, $photo);
        } elseif ($r->str('remove_photo') === '1') {
            $this->lib->setPhoto($id, null);
        }
        $this->app->flash('Member saved.');
        return Response::redirect(url('/members/' . $id));
    }

    public function renew(Request $r, int $id): Response
    {
        $till = $this->lib->renewMember($id);
        return $this->app->done($r, 'Card renewed. Valid till ' . nice_date($till) . '.', url('/members/' . $id));
    }

    public function block(Request $r, int $id): Response
    {
        $m = $this->lib->member($id) ?? $this->notFound('Member');
        $this->lib->setBlocked($id, true);
        return $this->app->done($r, $m['name'] . ' is blocked and can\'t borrow books.', url('/members/' . $id));
    }

    public function unblock(Request $r, int $id): Response
    {
        $m = $this->lib->member($id) ?? $this->notFound('Member');
        $this->lib->setBlocked($id, false);
        return $this->app->done($r, $m['name'] . ' can borrow books again.', url('/members/' . $id));
    }

    /** Any staff member can switch a member's account off; the member then can't borrow. */
    public function deactivate(Request $r, int $id): Response
    {
        $m = $this->lib->member($id) ?? $this->notFound('Member');
        $this->lib->setActive($id, false);
        $note = (int) $m['open_loans'] > 0 ? ' They still have ' . plural((int) $m['open_loans'], 'book') . ' to bring back.' : '';
        return $this->app->done($r, $m['name'] . '\'s account is deactivated. They can\'t borrow books.' . $note, url('/members/' . $id));
    }

    public function activate(Request $r, int $id): Response
    {
        $m = $this->lib->member($id) ?? $this->notFound('Member');
        $this->lib->setActive($id, true);
        return $this->app->done($r, $m['name'] . '\'s account is active again.', url('/members/' . $id));
    }

    public function destroy(Request $r, int $id): Response
    {
        $this->app->requireAdmin();
        $m = $this->lib->member($id) ?? $this->notFound('Member');
        $this->lib->deleteMember($id);
        return $this->app->done($r, $m['name'] . ' was removed.', url('/members'));
    }

    /**
     * Set the member's sign-in PIN at the desk: for members who joined before
     * member sign-in existed, and for anyone who forgot theirs. It also lifts
     * a lock from too many wrong tries.
     */
    public function setPin(Request $r, int $id): Response
    {
        $m = $this->lib->member($id) ?? $this->notFound('Member');
        if ($r->str('pin') !== $r->str('pin_confirm')) {
            throw new RuleError('The two PINs are different. Please type the same PIN twice.');
        }
        $had = !empty($m['pin_hash']);
        $this->lib->setMemberPin($id, $r->str('pin'));
        return $this->app->done(
            $r,
            ($had ? 'New PIN set for ' : 'PIN set for ') . $m['name'] . '. They can sign in with their phone or card number and this PIN.',
            url('/members/' . $id)
        );
    }

    public function photo(Request $r, int $id): Response
    {
        $m = $this->lib->member($id) ?? $this->notFound('Member');
        return $this->photoResponse($m['photo'] ?? null);
    }

    /** A profile photo picked on the member form, stored; null when none was picked. */
    private function uploadedPhoto(Request $r): ?string
    {
        $file = $r->file('photo');
        return $file === null ? null : $this->app->photos()->fromUpload($file);
    }

    /** @return array<string, string> */
    private function fields(Request $r): array
    {
        return ['name' => $r->str('name'), 'phone' => $r->str('phone'), 'note' => $r->str('note')];
    }
}
