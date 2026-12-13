<?php

declare(strict_types=1);

namespace Library;

use Library\Controllers\AuthController;
use Library\Controllers\BookController;
use Library\Controllers\HomeController;
use Library\Controllers\LendController;
use Library\Controllers\MemberController;
use Library\Controllers\SettingsController;

/** Wires everything together and turns a Request into a Response. */
final class App
{
    private static ?App $instance = null;

    private Db $db;
    private Settings $settings;
    private Auth $auth;
    private Sms $sms;
    private Library $lib;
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
        $this->lib = new Library($this->db, $this->settings, $this->sms);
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
    public function basePath(): string { return $this->basePath; }
    public function debug(): bool { return (bool) ($this->config['debug'] ?? false); }

    private function routes(): void
    {
        $r = $this->router;
        $auth = new AuthController($this);
        $home = new HomeController($this);
        $books = new BookController($this);
        $members = new MemberController($this);
        $lend = new LendController($this);
        $set = new SettingsController($this);

        $r->get('/setup', [$auth, 'setupForm']);
        $r->post('/setup', [$auth, 'setup']);
        $r->get('/login', [$auth, 'loginForm']);
        $r->post('/login', [$auth, 'login']);
        $r->post('/logout', [$auth, 'logout']);

        $r->get('/', [$home, 'index']);
        $r->get('/search', [$home, 'search']);
        $r->get('/late', [$home, 'late']);
        $r->get('/how-it-works', [$home, 'help']);

        $r->get('/books', [$books, 'index']);
        $r->get('/books/new', [$books, 'create']);
        $r->post('/books', [$books, 'store']);
        $r->get('/books/{id}', [$books, 'show']);
        $r->get('/books/{id}/edit', [$books, 'edit']);
        $r->post('/books/{id}', [$books, 'update']);
        $r->post('/books/{id}/delete', [$books, 'destroy']);

        $r->get('/members', [$members, 'index']);
        $r->get('/members/new', [$members, 'create']);
        $r->post('/members', [$members, 'store']);
        $r->get('/members/{id}', [$members, 'show']);
        $r->get('/members/{id}/edit', [$members, 'edit']);
        $r->post('/members/{id}', [$members, 'update']);
        $r->post('/members/{id}/renew', [$members, 'renew']);
        $r->post('/members/{id}/block', [$members, 'block']);
        $r->post('/members/{id}/unblock', [$members, 'unblock']);
        $r->post('/members/{id}/delete', [$members, 'destroy']);

        $r->get('/lend', [$lend, 'form']);
        $r->post('/lend', [$lend, 'store']);
        $r->post('/loans/{id}/return', [$lend, 'giveBack']);
        $r->post('/loans/{id}/extend', [$lend, 'extend']);
        $r->post('/loans/{id}/undo', [$lend, 'undo']);
        $r->post('/loans/{id}/remind', [$lend, 'remind']);

        $r->get('/settings', [$set, 'index']);
        $r->post('/settings/rules', [$set, 'saveRules']);
        $r->post('/settings/pin', [$set, 'changePin']);
        $r->get('/settings/staff/new', [$set, 'staffCreate']);
        $r->post('/settings/staff', [$set, 'staffStore']);
        $r->get('/settings/staff/{id}/edit', [$set, 'staffEdit']);
        $r->post('/settings/staff/{id}', [$set, 'staffUpdate']);
        $r->post('/settings/staff/{id}/toggle', [$set, 'staffToggle']);
    }

    /** Pages anyone can open without signing in. */
    private const PUBLIC_PATHS = ['/login', '/setup'];

    public function handle(Request $request): Response
    {
        try {
            if (!$this->settings->isSetUp() && $request->path !== '/setup') {
                return Response::redirect(url('/setup'));
            }
            if ($this->settings->isSetUp() && !in_array($request->path, self::PUBLIC_PATHS, true) && !$this->auth->user()) {
                if ($request->method !== 'GET' || $request->wantsJson()) {
                    return $this->fail($request, 'Please sign in again.', 401, url('/login'));
                }
                return Response::redirect(url('/login', ['next' => $request->path === '/' ? null : $request->path]));
            }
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
            return $this->errorPage($e->status, $e->getMessage());
        } catch (\Throwable $e) {
            error_log('[library] ' . $e);
            return $this->errorPage(500, $this->debug() ? $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() : 'Something went wrong. Please try again.');
        }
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
