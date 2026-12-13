<?php

declare(strict_types=1);

namespace Library\Controllers;

use Library\App;
use Library\HttpError;
use Library\Library;
use Library\Response;
use Library\View;

abstract class Controller
{
    protected Library $lib;

    public function __construct(protected App $app)
    {
        $this->lib = $app->lib();
    }

    /** @param array<string, mixed> $vars */
    protected function view(string $template, array $vars = []): Response
    {
        return new Response(View::render($template, $vars));
    }

    protected function staffId(): ?int
    {
        $id = $this->app->auth()->user()['id'] ?? null;
        return $id === null ? null : (int) $id;
    }

    protected function notFound(string $what = 'Page'): never
    {
        throw new HttpError(404, $what . ' not found');
    }

    /** A stored profile photo. Each photo has its own address, so browsers may keep it for good. */
    protected function photoResponse(?string $name): Response
    {
        $file = $this->app->photos()->path($name) ?? $this->notFound('Picture');
        return new Response((string) file_get_contents($file), 200, [
            'Content-Type' => \Library\Covers::mime($file),
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'Content-Disposition' => 'inline',
        ]);
    }

    /** @return array{0: int, 1: int} page number and offset */
    protected function paging(\Library\Request $r, int $per): array
    {
        $page = max(1, $r->int('page', 1));
        return [$page, ($page - 1) * $per];
    }
}
