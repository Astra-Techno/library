<?php

declare(strict_types=1);

namespace Library\Controllers;

use Library\Request;
use Library\Response;
use Library\RuleError;

/**
 * The member's own pages, for their phone: their books, their library card,
 * finding books, holds, messages and their profile. Every page shows only the
 * signed-in member's own things, and never who else has a book.
 */
final class MeController extends Controller
{
    private const PER_PAGE = 30;

    /** The signed-in member, with their loan counts. */
    private function me(): array
    {
        $id = (int) ($this->app->auth()->member()['id'] ?? 0);
        return $this->lib->member($id) ?? $this->notFound('Member');
    }

    /** @param array<string, mixed> $vars */
    protected function view(string $template, array $vars = []): Response
    {
        $m = $vars['m'] ?? $this->me();
        return parent::view($template, $vars + [
            'area' => 'member',
            'm' => $m,
            'unread' => $this->lib->unreadNotices((int) $m['id']),
        ]);
    }

    public function home(Request $r): Response
    {
        $this->lib->tidyHolds();
        $m = $this->me();
        $id = (int) $m['id'];
        $current = $this->lib->memberLoans($id, true);
        foreach ($current as &$l) {
            $l['why_not'] = $this->lib->cannotExtendOnline($l, $m);
        }
        unset($l);
        $notices = array_values(array_filter($this->lib->notices($id, 5), static fn ($n) => $n['read_at'] === null));
        $res = $this->view('me/home', [
            'title' => 'My books',
            'nav' => 'me',
            'm' => $m,
            'current' => $current,
            'holds' => $this->lib->memberHolds($id),
            'notices' => $notices,
            'alerts' => $this->lib->memberAlerts($id),
            'push' => $this->pushVars($id),
            'pastCount' => (int) $this->app->db()->value('SELECT COUNT(*) FROM loans WHERE member_id = ? AND returned_at IS NOT NULL', [$id]),
        ]);
        $this->lib->markNoticesRead($id);
        return $res;
    }

    public function history(Request $r): Response
    {
        $m = $this->me();
        return $this->view('me/history', ['title' => 'Books I have read', 'nav' => 'me', 'm' => $m, 'history' => $this->lib->memberLoans((int) $m['id'], false, 200)]);
    }

    public function books(Request $r): Response
    {
        $this->lib->tidyHolds();
        $q = mb_substr($r->str('q'), 0, 100);
        $filter = $r->str('filter') === 'free' ? 'free' : 'all';
        [$page, $offset] = $this->paging($r, self::PER_PAGE);
        $total = $this->lib->countBooks($filter, $q);
        return $this->view('me/books', [
            'title' => 'Find a book',
            'nav' => 'me-books',
            'q' => $q,
            'filter' => $filter,
            'books' => $this->lib->books($filter, $q, self::PER_PAGE, $offset),
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / self::PER_PAGE)),
        ]);
    }

    public function book(Request $r, int $id): Response
    {
        $this->lib->tidyHolds();
        $book = $this->lib->book($id) ?? $this->notFound('Book');
        $m = $this->me();
        $hold = $this->app->db()->one("SELECT * FROM holds WHERE book_id = ? AND member_id = ? AND status IN ('waiting', 'ready')", [$id, $m['id']]);
        if ($hold && $hold['status'] === 'waiting') {
            $hold['place'] = $this->lib->queuePlace((int) $hold['id']);
        }
        return $this->view('me/book', [
            'title' => (string) $book['title'],
            'nav' => 'me-books',
            'm' => $m,
            'book' => $book,
            'hold' => $hold,
        ]);
    }

    public function hold(Request $r, int $id): Response
    {
        $book = $this->lib->book($id) ?? $this->notFound('Book');
        $place = $this->lib->placeHold((int) $this->me()['id'], $id);
        $msg = 'You have "' . $book['title'] . '" on hold. ' . ($place === 1
            ? 'You are next in line.'
            : 'You are number ' . $place . ' in line.') . ' You will get a message here when it is ready.';
        return $this->app->done($r, $msg, url('/me/books/' . $id));
    }

    public function cancelHold(Request $r, int $id): Response
    {
        $hold = $this->lib->cancelHold($id, (int) $this->me()['id']);
        return $this->app->done($r, 'Your hold on "' . $hold['title'] . '" is cancelled.', url('/me'));
    }

    public function extend(Request $r, int $id): Response
    {
        $due = $this->lib->extendOnline($id, (int) $this->me()['id']);
        return $this->app->done($r, 'Added 1 week. Now due back ' . nice_date($due) . '.', url('/me'), ['due' => $due]);
    }

    public function card(Request $r): Response
    {
        return $this->view('me/card', ['title' => 'My library card', 'nav' => 'me-card']);
    }

    public function askRenew(Request $r): Response
    {
        $this->lib->requestRenewal((int) $this->me()['id']);
        return $this->app->done($r, 'Thank you. The library will renew your card and you will get a message here.', url('/me/card'));
    }

    public function messages(Request $r): Response
    {
        $m = $this->me();
        $res = $this->view('me/messages', ['title' => 'Messages', 'nav' => 'me', 'm' => $m, 'notices' => $this->lib->notices((int) $m['id'], 100)]);
        $this->lib->markNoticesRead((int) $m['id']);
        return $res;
    }

    public function profile(Request $r): Response
    {
        $m = $this->me();
        return $this->view('me/profile', ['title' => 'My profile', 'nav' => 'me-profile', 'm' => $m, 'push' => $this->pushVars((int) $m['id'])]);
    }

    /** @return array{key: string, phones: int} what the page needs to turn reminders on (no key when this server can't send them) */
    private function pushVars(int $memberId): array
    {
        $push = $this->app->push();
        $app = $this->app->appPush();
        return [
            'key' => \Library\Push::available() ? $push->publicKey() : '',
            'phones' => $push->count($memberId),
            'inApp' => $this->app->inApp(),
            'appReady' => $app->enabled(),
            'appPhones' => $app->count($memberId),
        ];
    }

    /** This phone turned reminders on. */
    public function pushOn(Request $r): Response
    {
        $m = $this->me();
        $this->app->push()->subscribe((int) $m['id'], $r->str('endpoint'), $r->str('p256dh'), $r->str('auth'), $r->str('device'));
        $this->rememberSite($r);
        return $this->app->done($r, 'Reminders are on for this phone.', url('/me/profile'));
    }

    public function pushOff(Request $r): Response
    {
        $this->app->push()->unsubscribe((int) $this->me()['id'], $r->str('endpoint'));
        return $this->app->done($r, 'Reminders are off for this phone.', url('/me/profile'));
    }

    /** Send a test alert to the member's phones, so they can see it works. */
    public function pushTest(Request $r): Response
    {
        $m = $this->me();
        $sent = $this->app->lib()->alertMember((int) $m['id'], [
            'title' => $this->app->settings()->get('library_name'),
            'body' => 'Reminders work. You will get a message here before a book is due.',
            'url' => url('/me'),
            'tag' => 'library-test',
        ]);
        if ($sent === 0) {
            throw new RuleError('The reminder did not reach your phone. Turn reminders off and on again, then try once more.');
        }
        return $this->app->done($r, 'Sent. It should show on your phone in a moment.', url('/me/profile'));
    }

    /** The phone app (AppifyWeb24 or similar) handed the page its push token: send reminders there. */
    public function appPushOn(Request $r): Response
    {
        $m = $this->me();
        $this->app->appPush()->register((int) $m['id'], $r->str('token'), $r->str('platform', 'other'));
        $this->rememberSite($r);
        return $this->app->done($r, 'Reminders are on for this phone.', url('/me/profile'));
    }

    public function appPushOff(Request $r): Response
    {
        $this->app->appPush()->unregister((int) $this->me()['id'], $r->str('token'));
        return $this->app->done($r, 'Reminders are off for this phone.', url('/me/profile'));
    }

    /**
     * Keep the app's own address, for links in reminders and for the push
     * services, which want to know whose server is sending.
     */
    private function rememberSite(Request $r): void
    {
        $host = $r->headers['host'] ?? '';
        $https = ($r->headers['x-forwarded-proto'] ?? '') === 'https' || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        $settings = $this->app->settings();
        if ($settings->get('push_base') !== $this->app->basePath()) {
            $settings->set('push_base', $this->app->basePath());
        }
        if ($https && preg_match('/^[a-z0-9.-]+(:\d{1,5})?$/i', $host)) {
            $site = 'https://' . strtolower($host) . $this->app->basePath();
            if ($settings->get('site_url') !== $site) {
                $settings->set('site_url', $site);
            }
        }
    }

    public function savePhoto(Request $r): Response
    {
        $m = $this->me();
        if ($r->str('remove') === '1') {
            $this->lib->setPhoto((int) $m['id'], null);
            return $this->app->done($r, 'Your photo is removed.', url('/me/profile'));
        }
        $upload = $r->file('photo') ?? throw new RuleError('Please choose a photo first.');
        $name = $this->app->photos()->fromUpload($upload);
        $this->lib->setPhoto((int) $m['id'], $name);
        return $this->app->done($r, 'Your photo is saved.', url('/me/profile'));
    }

    public function photo(Request $r): Response
    {
        return $this->photoResponse($this->app->auth()->member()['photo'] ?? null);
    }

    public function changePin(Request $r): Response
    {
        $this->lib->changeMemberPin((int) $this->me()['id'], $r->str('current_pin'), $r->str('new_pin'), $r->str('new_pin_confirm'));
        return $this->app->done($r, 'Your PIN is changed.', url('/me/profile'));
    }
}
