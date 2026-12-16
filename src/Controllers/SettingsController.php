<?php

declare(strict_types=1);

namespace Library\Controllers;

use Library\Auth;
use Library\Brand;
use Library\Request;
use Library\Response;
use Library\RuleError;

final class SettingsController extends Controller
{
    /** The sub-pages of More, with their titles. */
    public const SECTIONS = [
        'look' => 'Library look',
        'rules' => 'Library rules',
        'staff' => 'Staff',
        'signup' => 'Online sign-up',
        'signin' => 'Signing in',
        'pin' => 'Change my PIN',
    ];

    /** More: a short menu, like a phone's Settings app. Each row opens one page. */
    public function index(Request $r): Response
    {
        return $this->view('settings/index', [
            'title' => 'More',
            'nav' => 'settings',
            'section' => null,
        ]);
    }

    public function section(Request $r, string $section): Response
    {
        if (!isset(self::SECTIONS[$section])) {
            $this->notFound('Page');
        }
        if (in_array($section, ['look', 'staff'], true)) {
            $this->app->requireAdmin();
        }
        return $this->view('settings/index', [
            'title' => self::SECTIONS[$section],
            'nav' => 'settings',
            'section' => $section,
            'staff' => $this->app->auth()->isAdmin() ? $this->lib->staff() : [],
            'joinUrl' => $this->joinUrl($r),
            'memberUrl' => $this->joinUrl($r, '/login?as=member'),
        ]);
    }

    public function saveSignup(Request $r): Response
    {
        $this->app->requireAdmin();
        $on = $r->str('allow_signup') === '1';
        $this->app->settings()->set('allow_signup', $on ? '1' : '0');
        return $this->app->done($r, $on ? 'People can join the library online.' : 'Online sign-up is turned off.', url('/settings/signup'));
    }

    /**
     * The library's own look: its colour and logo. The phone sends the logo
     * already shrunk, with the app icons it made from it.
     */
    public function saveLook(Request $r): Response
    {
        $this->app->requireAdmin();
        $brand = $this->app->brand();
        $brand->setColor($r->str('brand_color', Brand::DEFAULT_COLOR));
        $said = 'The library\'s colour is saved.';
        if ($r->str('remove_logo') === '1') {
            $brand->removeLogo();
            $said = 'The logo is removed. The app shows its standard book icon again.';
        } elseif (($logo = $r->file('logo')) !== null) {
            $icons = [];
            foreach (array_keys(Brand::ICONS) as $key) {
                if (($f = $r->file('icon_' . $key)) !== null) {
                    $icons[(string) $key] = $this->uploaded($f, 512 * 1024);
                }
            }
            $brand->saveLogo($this->uploaded($logo, Brand::MAX_LOGO * 4), $icons);
            $said = $brand->hasIcons()
                ? 'The new look is saved. Phones show the new app icon the next time the app is added to the home screen.'
                : 'The new look is saved. The logo shows in the app; the home screen icon stays the standard one.';
        }
        return $this->app->done($r, $said, url('/settings/look'));
    }

    /** @param array<string, mixed> $file  one entry of $_FILES */
    private function uploaded(array $file, int $max): string
    {
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || $tmp === '' || (PHP_SAPI !== 'cli' && !is_uploaded_file($tmp))) {
            throw new RuleError('The logo did not upload. Please try again.');
        }
        if ((int) ($file['size'] ?? 0) > $max || filesize($tmp) > $max) {
            throw new RuleError('This logo is too big. Please choose a smaller picture.');
        }
        return (string) file_get_contents($tmp);
    }

    /** The full address of a public page (the sign-up page by default), to share or print as a QR code. */
    private function joinUrl(Request $r, string $path = '/join'): string
    {
        $host = $r->headers['x-forwarded-host'] ?? $r->headers['host'] ?? '';
        if ($host === '' || !preg_match('/^[A-Za-z0-9.\-]+(:\d+)?$/', $host)) {
            return url($path);
        }
        $https = ($r->headers['x-forwarded-proto'] ?? '') === 'https' || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        return ($https ? 'https://' : 'http://') . $host . url($path);
    }

    public function saveRules(Request $r): Response
    {
        $this->app->requireAdmin();
        $s = $this->app->settings();
        $name = mb_substr($r->str('library_name'), 0, 80);
        if ($name === '') {
            throw new RuleError('Please type the library\'s name.');
        }
        $ints = [
            'books_per_member' => [1, 50],
            'loan_days' => [1, 365],
            'reminder_days_before' => [0, 30],
            'block_after_late' => [1, 50],
            'card_valid_months' => [1, 120],
        ];
        foreach ($ints as $key => [$min, $max]) {
            $v = $r->str($key);
            if (!ctype_digit($v) || (int) $v < $min || (int) $v > $max) {
                throw new RuleError('Please use a number from ' . $min . ' to ' . $max . ' for every rule.');
            }
        }
        $s->set('library_name', $name);
        foreach (array_keys($ints) as $key) {
            $s->set($key, (string) (int) $r->str($key));
        }
        // Rules for the member app. Older forms without them keep what is set.
        $memberRules = ['online_extensions' => [0, 5], 'holds_per_member' => [1, 20], 'hold_keep_days' => [1, 14]];
        foreach ($memberRules as $key => [$min, $max]) {
            if ($r->input($key) === null) {
                continue;
            }
            $v = $r->str($key);
            if (!ctype_digit($v) || (int) $v < $min || (int) $v > $max) {
                throw new RuleError('Please use a number from ' . $min . ' to ' . $max . ' for every rule.');
            }
        }
        foreach (array_keys($memberRules) as $key) {
            if ($r->input($key) !== null) {
                $s->set($key, (string) (int) $r->str($key));
            }
        }
        $s->set('sms_on_lend', $r->str('sms_on_lend') === '1' ? '1' : '0');
        return $this->app->done($r, 'Library rules saved.', url('/settings/rules'));
    }

    public function changePin(Request $r): Response
    {
        $me = $this->app->auth()->user();
        $row = $this->app->db()->one('SELECT pin_hash FROM staff WHERE id = ?', [$me['id']]);
        if (!password_verify($r->str('current_pin'), (string) $row['pin_hash'])) {
            throw new RuleError('Your current PIN is not right.');
        }
        $pin = $r->str('new_pin');
        if (!Auth::validPin($pin)) {
            throw new RuleError('The new PIN must be 4 to 6 digits.');
        }
        if ($pin !== $r->str('new_pin_confirm')) {
            throw new RuleError('The two new PINs are different.');
        }
        $this->app->db()->run('UPDATE staff SET pin_hash = ? WHERE id = ?', [password_hash($pin, PASSWORD_DEFAULT), $me['id']]);
        return $this->app->done($r, 'Your PIN is changed.', url('/settings/pin'));
    }

    public function staffCreate(Request $r): Response
    {
        $this->app->requireAdmin();
        return $this->view('settings/staff', ['title' => 'Add staff', 'nav' => 'settings', 'person' => ['role' => 'librarian']]);
    }

    public function staffStore(Request $r): Response
    {
        $this->app->requireAdmin();
        $data = $this->fields($r);
        try {
            $this->lib->saveStaff($data);
        } catch (RuleError $e) {
            return $this->view('settings/staff', ['title' => 'Add staff', 'nav' => 'settings', 'person' => $data, 'error' => $e->getMessage()]);
        }
        $this->app->flash($data['name'] . ' can sign in now with their phone number and PIN.');
        return Response::redirect(url('/settings/staff'));
    }

    public function staffEdit(Request $r, int $id): Response
    {
        $this->app->requireAdmin();
        $person = $this->app->db()->one('SELECT id, name, phone, role, note, active FROM staff WHERE id = ?', [$id]) ?? $this->notFound('Staff member');
        return $this->view('settings/staff', ['title' => 'Edit staff', 'nav' => 'settings', 'person' => $person]);
    }

    public function staffUpdate(Request $r, int $id): Response
    {
        $this->app->requireAdmin();
        $person = $this->app->db()->one('SELECT id, active FROM staff WHERE id = ?', [$id]) ?? $this->notFound('Staff member');
        $data = $this->fields($r);
        try {
            $this->lib->saveStaff($data, $id);
        } catch (RuleError $e) {
            return $this->view('settings/staff', ['title' => 'Edit staff', 'nav' => 'settings', 'person' => ['id' => $id, 'active' => $person['active']] + $data, 'error' => $e->getMessage()]);
        }
        $this->app->flash('Saved.');
        return Response::redirect(url('/settings/staff'));
    }

    public function staffToggle(Request $r, int $id): Response
    {
        $this->app->requireAdmin();
        $person = $this->app->db()->one('SELECT id, name, active FROM staff WHERE id = ?', [$id]) ?? $this->notFound('Staff member');
        if ((int) $person['id'] === $this->staffId()) {
            throw new RuleError('You can\'t turn off your own sign-in.');
        }
        $on = !(int) $person['active'];
        $this->lib->setStaffActive($id, $on);
        return $this->app->done($r, $person['name'] . ($on ? ' can sign in again.' : ' can no longer sign in.'), url('/settings/staff'));
    }

    /** @return array<string, string> */
    private function fields(Request $r): array
    {
        return ['name' => $r->str('name'), 'phone' => $r->str('phone'), 'role' => $r->str('role'), 'note' => $r->str('note'), 'pin' => $r->str('pin')];
    }
}
