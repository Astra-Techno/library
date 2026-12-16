<?php

declare(strict_types=1);

namespace Library;

use Library\Controllers\AuthController;
use Library\Controllers\BrandController;
use Library\Controllers\BookController;
use Library\Controllers\DeskController;
use Library\Controllers\HomeController;
use Library\Controllers\JoinController;
use Library\Controllers\LendController;
use Library\Controllers\MeController;
use Library\Controllers\MemberController;
use Library\Controllers\SettingsController;
use Library\Controllers\SuggestController;

/** Wires everything together and turns a Request into a Response. */
final class App
{
    private static ?App $instance = null;

    private Db $db;
    private Settings $settings;
    private Auth $auth;
    private Sms $sms;
    private Covers $covers;
    private Covers $photos;
    private Brand $brand;
    private Library $lib;
    private Push $push;
    private AppPush $appPush;
    private ?AppShell $shell = null;
    private Router $router;

    /** @param array<string, mixed> $config */
    public function __construct(private array $config, private string $basePath = '')
    {
        self::$instance = $this;
        date_default_timezone_set((string) ($config['timezone'] ?? 'Asia/Kolkata'));
        $this->db = new Db($config['db'] ?? []);
        Schema::migrate($this->db);
        $this->settings = new Settings($this->db);
        $this->auth = new Auth($this->db);
        $this->sms = new Sms($this->db, (array) ($config['sms'] ?? []));
        $this->covers = new Covers(self::storeDir($config, 'covers_path', 'covers'), $config['cover_download'] ?? null);
        $this->photos = new Covers(self::storeDir($config, 'photos_path', 'photos'), null, 'a photo of a face');
        $this->brand = new Brand($this->settings, self::storeDir($config, 'brand_path', 'brand'));
        $this->push = new Push($this->db, $this->settings, (array) ($config['push'] ?? []), $config['push_transport'] ?? null);
        $this->appPush = new AppPush($this->db, (array) ($config['app_push'] ?? []), fn (): string => (string) $this->settings->get('site_url'));
        $this->lib = new Library($this->db, $this->settings, $this->sms, $this->covers, $this->photos, $this->push, $this->appPush);
        $this->router = new Router();
        $this->routes();
    }

    public static function instance(): self
    {
        return self::$instance ?? throw new \LogicException('App not started');
    }

    public function db(): Db { return $this->db; }
    public function settings(): Settings { return $this->settings; }
    public function auth(): Auth { return $this->auth; }
    public function sms(): Sms { return $this->sms; }
    public function lib(): Library { return $this->lib; }
    /** Free reminders on members' phones (web push). */
    public function push(): Push { return $this->push; }
    /** Reminders through the phone app's own push service (AppifyWeb24 and similar). */
    public function appPush(): AppPush { return $this->appPush; }
    /** True when the page is open inside the phone app rather than a browser. */
    public function inApp(): bool { return $this->shell?->inApp ?? false; }
    public function covers(): Covers { return $this->covers; }
    /** Members' profile pictures, stored the same way as book covers, in their own folder. */
    public function photos(): Covers { return $this->photos; }
    /** The library's own colour and logo. */
    public function brand(): Brand { return $this->brand; }
    public function basePath(): string { return $this->basePath; }
    public function debug(): bool { return (bool) ($this->config['debug'] ?? false); }

    /**
     * Pictures go in the folder set in config.php ('covers_path', 'photos_path'),
     * or else in a folder next to the SQLite file, so a disk that keeps the
     * database keeps them too. Profile photos sit beside book covers.
     *
     * @param array<string, mixed> $config
     */
    private static function storeDir(array $config, string $key, string $folder): string
    {
        if (!empty($config[$key])) {
            return rtrim((string) $config[$key], '/');
        }
        if ($folder !== 'covers' && !empty($config['covers_path'])) {
            return dirname(rtrim((string) $config['covers_path'], '/')) . '/' . $folder;
        }
        $db = (array) ($config['db'] ?? []);
        if (($db['driver'] ?? 'sqlite') === 'sqlite' && !empty($db['path']) && $db['path'] !== ':memory:') {
            return dirname((string) $db['path']) . '/' . $folder;
        }
        return APP_ROOT . '/storage/' . $folder;
    }

    private function routes(): void
    {
        $r = $this->router;
        $auth = new AuthController($this);
        $home = new HomeController($this);
        $books = new BookController($this);
        $members = new MemberController($this);
        $lend = new LendController($this);
        $set = new SettingsController($this);
        $join = new JoinController($this);
        $mine = new MeController($this);
        $look = new BrandController($this);
        $desk = new DeskController($this);
        $suggest = new SuggestController($this);

        $r->get('/setup', [$auth, 'setupForm']);
        $r->post('/setup', [$auth, 'setup']);
        $r->get('/login', [$auth, 'loginForm']);
        $r->post('/login', [$auth, 'login']);
        $r->post('/logout', [$auth, 'logout']);
        $r->get('/manifest.webmanifest', [$look, 'manifest']);
        $r->get('/brand.css', [$look, 'css']);
        $r->get('/brand/logo', [$look, 'logo']);
        $r->get('/brand/icon-192.png', [$look, 'icon192']);
        $r->get('/brand/icon-512.png', [$look, 'icon512']);
        $r->get('/brand/icon-maskable.png', [$look, 'iconMaskable']);
        $r->get('/join', [$join, 'form']);
        $r->post('/join', [$join, 'store']);

        // Staff home: the dashboard, with the four big desk buttons on top.
        $r->get('/', [$home, 'index']);
        $r->get('/dashboard', [$home, 'index']);
        $r->post('/desk/lang', [$desk, 'setLang']);
        $r->get('/desk/help', [$desk, 'help']);
        $r->get('/desk/issue', [$desk, 'issue']);
        $r->get('/desk/issue/books', [$desk, 'issueBooks']);
        $r->get('/desk/issue/add', [$desk, 'issueAdd']);
        $r->get('/desk/issue/confirm', [$desk, 'issueConfirm']);
        $r->post('/desk/issue', [$desk, 'issueStore']);
        $r->get('/desk/issue/done', [$desk, 'issueDone']);
        $r->post('/desk/issue/undo', [$desk, 'issueUndo']);
        $r->get('/desk/return', [$desk, 'giveBack']);
        $r->get('/desk/return/confirm', [$desk, 'returnConfirm']);
        $r->post('/desk/return', [$desk, 'returnStore']);
        $r->get('/desk/return/done', [$desk, 'returnDone']);
        $r->get('/desk/find', [$desk, 'find']);
        $r->get('/desk/find/{id}', [$desk, 'findBook']);
        $r->get('/desk/members', [$desk, 'members']);
        $r->get('/desk/members/search', [$desk, 'memberSearch']);
        $r->get('/desk/members/new', [$desk, 'memberNew']);
        $r->post('/desk/members', [$desk, 'memberStore']);
        $r->get('/desk/members/{id}', [$desk, 'member']);
        $r->get('/desk/members/{id}/added', [$desk, 'memberAdded']);
        $r->get('/search', [$home, 'search']);
        // Suggestions under every book and member search box, as the person types.
        $r->get('/suggest', [$suggest, 'staff']);
        $r->get('/late', [$home, 'late']);
        $r->get('/how-it-works', [$home, 'help']);

        $r->get('/books', [$books, 'index']);
        $r->get('/books/new', [$books, 'create']);
        $r->post('/books', [$books, 'store']);
        $r->get('/books/{id}', [$books, 'show']);
        $r->get('/books/{id}/edit', [$books, 'edit']);
        $r->post('/books/{id}', [$books, 'update']);
        $r->post('/books/{id}/delete', [$books, 'destroy']);
        $r->get('/books/{id}/cover', [$books, 'cover']);
        $r->post('/books/{id}/cover/find', [$books, 'findCover']);

        $r->get('/members', [$members, 'index']);
        $r->get('/members/new', [$members, 'create']);
        $r->post('/members', [$members, 'store']);
        $r->get('/members/{id}', [$members, 'show']);
        $r->get('/members/{id}/edit', [$members, 'edit']);
        $r->post('/members/{id}', [$members, 'update']);
        $r->post('/members/{id}/renew', [$members, 'renew']);
        $r->post('/members/{id}/block', [$members, 'block']);
        $r->post('/members/{id}/unblock', [$members, 'unblock']);
        $r->post('/members/{id}/deactivate', [$members, 'deactivate']);
        $r->post('/members/{id}/activate', [$members, 'activate']);
        $r->post('/members/{id}/delete', [$members, 'destroy']);
        $r->post('/members/{id}/pin', [$members, 'setPin']);
        $r->get('/members/{id}/photo', [$members, 'photo']);
        $r->post('/holds/{id}/cancel', [$books, 'cancelHold']);

        $r->get('/lend', [$lend, 'form']);
        $r->post('/lend', [$lend, 'store']);
        $r->post('/loans/{id}/return', [$lend, 'giveBack']);
        $r->post('/loans/{id}/extend', [$lend, 'extend']);
        $r->post('/loans/{id}/undo', [$lend, 'undo']);
        $r->post('/loans/{id}/remind', [$lend, 'remind']);

        // The member's own pages, on their phone.
        $r->get('/me', [$mine, 'home']);
        $r->get('/me/history', [$mine, 'history']);
        $r->get('/me/books', [$mine, 'books']);
        $r->get('/me/suggest', [$suggest, 'forMember']);
        $r->get('/me/books/{id}', [$mine, 'book']);
        $r->post('/me/books/{id}/hold', [$mine, 'hold']);
        $r->post('/me/holds/{id}/cancel', [$mine, 'cancelHold']);
        $r->post('/me/loans/{id}/extend', [$mine, 'extend']);
        $r->get('/me/card', [$mine, 'card']);
        $r->post('/me/card/renew', [$mine, 'askRenew']);
        $r->get('/me/messages', [$mine, 'messages']);
        $r->get('/me/profile', [$mine, 'profile']);
        $r->post('/me/photo', [$mine, 'savePhoto']);
        $r->get('/me/photo', [$mine, 'photo']);
        $r->post('/me/pin', [$mine, 'changePin']);
        $r->post('/me/push', [$mine, 'pushOn']);
        $r->post('/me/push/off', [$mine, 'pushOff']);
        $r->post('/me/push/test', [$mine, 'pushTest']);
        $r->post('/me/app-push', [$mine, 'appPushOn']);
        $r->post('/me/app-push/off', [$mine, 'appPushOff']);

        $r->get('/settings', [$set, 'index']);
        foreach (array_keys(SettingsController::SECTIONS) as $section) {
            $r->get('/settings/' . $section, fn (Request $q) => $set->section($q, $section));
        }
        $r->post('/settings/rules', [$set, 'saveRules']);
        $r->post('/settings/pin', [$set, 'changePin']);
        $r->post('/settings/signup', [$set, 'saveSignup']);
        $r->post('/settings/look', [$set, 'saveLook']);
        $r->get('/settings/staff/new', [$set, 'staffCreate']);
        $r->post('/settings/staff', [$set, 'staffStore']);
        $r->get('/settings/staff/{id}/edit', [$set, 'staffEdit']);
        $r->post('/settings/staff/{id}', [$set, 'staffUpdate']);
        $r->post('/settings/staff/{id}/toggle', [$set, 'staffToggle']);
    }

    /** Pages anyone can open without signing in. */
    private const PUBLIC_PATHS = ['/login', '/setup', '/join', '/logout'];
    /** The library's look: the sign-in page, the setup page and the manifest need these before anyone signs in. */
    private const LOOK_PATHS = ['/manifest.webmanifest', '/brand.css', '/brand/logo', '/brand/icon-192.png', '/brand/icon-512.png', '/brand/icon-maskable.png'];

    /** True for the member's own pages (/me and below). */
    public static function isMemberPath(string $path): bool
    {
        return $path === '/me' || str_starts_with($path, '/me/');
    }

    /** The path being answered, so a screen can light up the right tab. */
    private string $path = '/';

    public function path(): string
    {
        return $this->path;
    }

    public function handle(Request $request): Response
    {
        $this->path = $request->path;
        $this->shell = AppShell::detect($request, (array) ($this->config['app_shell'] ?? []));
        $response = $this->route($request);
        $https = ($request->headers['x-forwarded-proto'] ?? '') === 'https' || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        $cookie = $this->shell->cookieHeader($https);
        if ($cookie !== null) {
            $response->headers['Set-Cookie'] = $cookie;
        }
        return $response;
    }

    private function route(Request $request): Response
    {
        try {
            $look = in_array($request->path, self::LOOK_PATHS, true);
            if (!$this->settings->isSetUp() && $request->path !== '/setup' && !$look) {
                return Response::redirect(url('/setup'));
            }
            if ($this->settings->isSetUp() && !$look && !in_array($request->path, self::PUBLIC_PATHS, true) && ($stop = $this->gate($request))) {
                return $stop;
            }
            Desk::setLang(($id = $this->auth->user()['id'] ?? null) !== null ? $this->settings->get('desk_lang_' . (int) $id) : 'en');
            if ($request->method === 'POST' && !Csrf::check($request)) {
                return $this->fail($request, 'This page was open too long. Please try again.', 419);
            }

            $mismatch = false;
            $match = $this->router->match($request->method, $request->path, $mismatch);
            if (!$match) {
                throw new HttpError($mismatch ? 405 : 404);
            }
            [$handler, $params] = $match;
            $result = $handler($request, ...$params);
            return $result instanceof Response ? $result : new Response((string) $result);
        } catch (RuleError $e) {
            return $this->fail($request, $e->getMessage(), 422);
        } catch (HttpError $e) {
            return self::isDeskPath($request->path) ? $this->deskError($e->status, $e->getMessage()) : $this->errorPage($e->status, $e->getMessage());
        } catch (\Throwable $e) {
            error_log('[library] ' . $e);
            if (self::isDeskPath($request->path)) {
                return $this->deskError(500, $this->debug() ? $e->getMessage() : Desk::t('Something went wrong'));
            }
            return $this->errorPage(500, $this->debug() ? $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() : 'Something went wrong. Please try again.');
        }
    }

    /**
     * Who may open what. Staff use every page except the member's own (/me);
     * a signed-in member uses /me and may see book covers. A member who opens a
     * staff page is taken to their own home page.
     */
    private function gate(Request $request): ?Response
    {
        $path = $request->path;
        $quiet = $request->method !== 'GET' || $request->wantsJson();
        if (self::isMemberPath($path)) {
            if ($this->auth->member()) {
                return null;
            }
            if ($quiet) {
                return $this->fail($request, 'Please sign in again.', 401, url('/login', ['as' => 'member']));
            }
            return Response::redirect(url('/login', ['as' => 'member', 'next' => $path === '/me' ? null : $path]));
        }
        if ($this->auth->user()) {
            return null;
        }
        if ($this->auth->member()) {
            if ($request->method === 'GET' && preg_match('#^/books/\d+/cover$#', $path)) {
                return null;
            }
            if ($quiet) {
                return $this->fail($request, 'Only library staff can do this.', 403, url('/me'));
            }
            return Response::redirect(url('/me'));
        }
        if ($quiet) {
            return $this->fail($request, 'Please sign in again.', 401, url('/login'));
        }
        return Response::redirect(url('/login', ['next' => $path === '/' ? null : $path]));
    }

    /** Show a problem: JSON for our scripts, otherwise a message on the page the user came from. */
    public function fail(Request $request, string $message, int $status = 422, ?string $to = null): Response
    {
        if ($request->wantsJson()) {
            return Response::json(['ok' => false, 'message' => $message], $status);
        }
        $this->flash($message, 'error');
        return Response::redirect($to ?? $this->back($request));
    }

    /** Success: JSON for our scripts, otherwise redirect with a message. */
    public function done(Request $request, string $message, ?string $to = null, array $extra = []): Response
    {
        if ($request->wantsJson()) {
            return Response::json(['ok' => true, 'message' => $message] + $extra);
        }
        $this->flash($message, 'ok', $extra['undo'] ?? null);
        return Response::redirect($to ?? $this->back($request));
    }

    public function flash(string $text, string $type = 'ok', ?string $undo = null): void
    {
        $_SESSION['flash'] = ['text' => $text, 'type' => $type, 'undo' => $undo];
    }

    /** @return array{text: string, type: string, undo: ?string}|null */
    public function takeFlash(): ?array
    {
        $f = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        return $f;
    }

    /** Where to go after a form: the "back" field if it is a local path, else the referring page. */
    public function back(Request $request, string $fallback = '/'): string
    {
        $back = $request->str('back');
        if ($back !== '' && str_starts_with($back, '/') && !str_starts_with($back, '//')) {
            return $back;
        }
        $ref = $request->headers['referer'] ?? '';
        $host = $request->headers['host'] ?? '';
        if ($ref !== '' && $host !== '' && parse_url($ref, PHP_URL_HOST) === parse_url('http://' . $host, PHP_URL_HOST)) {
            $path = (string) parse_url($ref, PHP_URL_PATH);
            $q = parse_url($ref, PHP_URL_QUERY);
            return $path . ($q ? '?' . $q : '');
        }
        return url($fallback);
    }

    /** The desk steps show problems on their own big-button screen. */
    public static function isDeskPath(string $path): bool
    {
        return $path === '/desk' || str_starts_with($path, '/desk/');
    }

    private function deskError(int $status, string $message): Response
    {
        $html = Desk::page('desk/message', [
            'title' => $status === 404 ? Desk::t('Not found') : Desk::t('Something went wrong'),
            'tone' => 'error',
            'text' => $message,
            'actions' => [[url('/'), Desk::t('Home'), 'home']],
        ]);
        return new Response($html, $status);
    }

    public function errorPage(int $status, string $message): Response
    {
        $html = View::render('error', ['status' => $status, 'message' => $message, 'title' => $status === 404 ? 'Not found' : 'Problem']);
        return new Response($html, $status);
    }

    public function requireAdmin(): void
    {
        if (!$this->auth->isAdmin()) {
            throw new HttpError(403, 'Only an admin can do this.');
        }
    }
}
