<?php

declare(strict_types=1);

namespace Library\Controllers;

use Library\Brand;
use Library\Request;
use Library\Response;

/**
 * The library's look, served to anyone: the manifest (name, colour, icons),
 * the colour stylesheet, the logo and the app icons. Pages ask for these with
 * ?v=..., which changes when the look changes, so they can be kept for good.
 */
final class BrandController extends Controller
{
    public function manifest(Request $r): Response
    {
        $name = (string) $this->app->settings()->get('library_name');
        return new Response(
            (string) json_encode($this->app->brand()->manifest($name !== '' ? $name : 'Library'), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            200,
            ['Content-Type' => 'application/manifest+json; charset=utf-8', 'Cache-Control' => 'no-cache']
        );
    }

    public function css(Request $r): Response
    {
        return new Response($this->app->brand()->css(), 200, [
            'Content-Type' => 'text/css; charset=utf-8',
            'Cache-Control' => $this->cache($r),
        ]);
    }

    public function logo(Request $r): Response
    {
        return $this->picture($r, $this->app->brand()->logoPath());
    }

    public function icon192(Request $r): Response
    {
        return $this->picture($r, $this->app->brand()->iconPath('192'));
    }

    public function icon512(Request $r): Response
    {
        return $this->picture($r, $this->app->brand()->iconPath('512'));
    }

    public function iconMaskable(Request $r): Response
    {
        return $this->picture($r, $this->app->brand()->iconPath('maskable'));
    }

    private function picture(Request $r, ?string $file): Response
    {
        if ($file === null) {
            $this->notFound('Picture');
        }
        return new Response((string) file_get_contents($file), 200, [
            'Content-Type' => Brand::mime($file),
            'Cache-Control' => $this->cache($r),
            'Content-Disposition' => 'inline',
        ]);
    }

    /** Kept for good when the address carries the current version, otherwise checked each time. */
    private function cache(Request $r): string
    {
        return $r->str('v') === $this->app->brand()->version() ? 'public, max-age=31536000, immutable' : 'no-cache';
    }
}
