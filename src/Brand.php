<?php

declare(strict_types=1);

namespace Library;

/**
 * The library's own look: its colour and its logo.
 *
 * The colour becomes a small stylesheet (/brand.css) that sets the app's colour
 * variables for light and dark mode, so pages keep no inline styles. The logo
 * shows in the header, on the sign-in page and on the phone home screens, and
 * square app icons made from it go in the manifest (home screen icon and the
 * splash screen). The phone makes the icons when the logo is chosen, so the
 * server needs no picture library; with GD the server can make them itself.
 *
 * Everything here is public: the sign-in page and the manifest need it before
 * anyone signs in.
 */
final class Brand
{
    public const DEFAULT_COLOR = '#0F6E64';
    /** Ready-made colours for the Settings page. */
    public const PRESETS = [
        '#0F6E64' => 'Teal',
        '#1D4F91' => 'Blue',
        '#4338CA' => 'Indigo',
        '#6B2FA3' => 'Purple',
        '#9D174D' => 'Maroon',
        '#B42318' => 'Red',
        '#B4510A' => 'Orange',
        '#2E7D32' => 'Green',
        '#6D4C2F' => 'Brown',
        '#334155' => 'Slate',
    ];
    /** Largest logo we keep. The phone shrinks it to LOGO_SIDE before sending. */
    public const MAX_LOGO = 1536 * 1024;
    public const LOGO_SIDE = 512;
    /** The app icons in the manifest: name => [size, share of the square the logo fills]. */
    public const ICONS = ['192' => [192, 0.78], '512' => [512, 0.78], 'maskable' => [512, 0.56]];
    private const MAX_ICON = 512 * 1024;
    private const TYPES = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];

    public function __construct(private Settings $settings, private string $dir)
    {
    }

    public function dir(): string
    {
        return $this->dir;
    }

    /** The colour in use, as #RRGGBB. */
    public function color(): string
    {
        return self::normalize($this->settings->get('brand_color')) ?? self::DEFAULT_COLOR;
    }

    public function hasLogo(): bool
    {
        return $this->logoPath() !== null;
    }

    /** True when the library changed anything from the standard look. */
    public function isCustom(): bool
    {
        return $this->color() !== self::DEFAULT_COLOR || $this->hasLogo();
    }

    /** Changes whenever the colour, logo or icons change, so browsers fetch the new ones. */
    public function version(): string
    {
        return substr(md5($this->color() . '|' . $this->settings->get('brand_logo') . '|' . $this->settings->get('brand_icons')), 0, 8);
    }

    /** "#abc", "#AABBCC" or "aabbcc" to "#AABBCC"; null for anything else. */
    public static function normalize(?string $hex): ?string
    {
        $hex = ltrim(trim((string) $hex), '#');
        if (preg_match('/^[0-9a-fA-F]{3}$/', $hex)) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        return preg_match('/^[0-9a-fA-F]{6}$/', $hex) ? '#' . strtoupper($hex) : null;
    }

    public function setColor(string $hex): void
    {
        $c = self::normalize($hex) ?? throw new RuleError('Please pick a colour.');
        $this->settings->set('brand_color', $c);
    }

    /* ------------------------------------------------------------ Colours */

    /** @return array{0: float, 1: float, 2: float} red, green, blue from 0 to 1 */
    private static function rgb(string $hex): array
    {
        $h = ltrim($hex, '#');
        return [hexdec(substr($h, 0, 2)) / 255, hexdec(substr($h, 2, 2)) / 255, hexdec(substr($h, 4, 2)) / 255];
    }

    private static function hex(float $r, float $g, float $b): string
    {
        $c = static fn (float $v): string => str_pad(dechex((int) round(max(0, min(1, $v)) * 255)), 2, '0', STR_PAD_LEFT);
        return strtoupper('#' . $c($r) . $c($g) . $c($b));
    }

    /** @return array{0: float, 1: float, 2: float} hue (0-360), saturation and lightness (0-1) */
    private static function hsl(string $hex): array
    {
        [$r, $g, $b] = self::rgb($hex);
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;
        if ($max === $min) {
            return [0.0, 0.0, $l];
        }
        $d = $max - $min;
        $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);
        $h = match ($max) {
            $r => fmod((($g - $b) / $d) + 6, 6),
            $g => ($b - $r) / $d + 2,
            default => ($r - $g) / $d + 4,
        };
        return [$h * 60, $s, $l];
    }

    private static function fromHsl(float $h, float $s, float $l): string
    {
        $c = (1 - abs(2 * $l - 1)) * $s;
        $x = $c * (1 - abs(fmod($h / 60, 2) - 1));
        $m = $l - $c / 2;
        [$r, $g, $b] = match (true) {
            $h < 60 => [$c, $x, 0],
            $h < 120 => [$x, $c, 0],
            $h < 180 => [0, $c, $x],
            $h < 240 => [0, $x, $c],
            $h < 300 => [$x, 0, $c],
            default => [$c, 0, $x],
        };
        return self::hex($r + $m, $g + $m, $b + $m);
    }

    /** Relative luminance (WCAG). */
    private static function luminance(string $hex): float
    {
        $lin = static fn (float $v): float => $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        [$r, $g, $b] = self::rgb($hex);
        return 0.2126 * $lin($r) + 0.7152 * $lin($g) + 0.0722 * $lin($b);
    }

    /** Contrast ratio between two colours (WCAG), from 1 to 21. */
    public static function contrast(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);
        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    /** Mix two colours: $t = 0 gives $a, 1 gives $b. */
    private static function mix(string $a, string $b, float $t): string
    {
        [$r1, $g1, $b1] = self::rgb($a);
        [$r2, $g2, $b2] = self::rgb($b);
        return self::hex($r1 + ($r2 - $r1) * $t, $g1 + ($g2 - $g1) * $t, $b1 + ($b2 - $b1) * $t);
    }

    /** Move the lightness until the colour reaches $ratio against $bg (darker or lighter as needed). */
    private static function readableOn(string $hex, string $bg, float $ratio, bool $darken): string
    {
        [$h, $s, $l] = self::hsl($hex);
        for ($i = 0; $i < 100 && self::contrast($hex, $bg) < $ratio; $i++) {
            $l = $darken ? max(0, $l - 0.01) : min(1, $l + 0.01);
            $hex = self::fromHsl($h, $s, $l);
        }
        return $hex;
    }

    /**
     * The app's colour variables for a colour, for light and dark mode.
     * Very light colours are darkened (and very dark ones lightened in dark mode)
     * just enough that text and buttons stay readable.
     *
     * @return array{light: array<string, string>, dark: array<string, string>, rgb: string, card: array{0: string, 1: string}}
     */
    public static function palette(string $hex): array
    {
        $base = self::normalize($hex) ?? self::DEFAULT_COLOR;
        [$h, $s] = self::hsl($base);
        // Light mode: links and buttons on white need 4.5:1.
        $primary = self::readableOn($base, '#FFFFFF', 4.5, true);
        $dark = self::mix($primary, '#000000', 0.28);
        $light = [
            '--primary' => $primary,
            '--primary-dark' => $dark,
            '--primary-soft' => self::mix($primary, '#FFFFFF', 0.88),
            '--primary-ink' => $dark,
            '--on-primary' => '#FFFFFF',
            '--fill' => $primary,
            '--on-fill' => '#FFFFFF',
            '--link' => $primary,
        ];
        // Dark mode: a lighter tint of the same hue on the dark background.
        $dp = self::readableOn(self::fromHsl($h, min(0.62, max(0.35, $s)), 0.55), '#1A1F23', 6.0, false);
        $darkSet = [
            '--primary' => $dp,
            '--primary-dark' => self::mix($dp, '#FFFFFF', 0.18),
            '--primary-soft' => self::mix($dp, '#101416', 0.78),
            '--primary-ink' => self::mix($dp, '#FFFFFF', 0.45),
            '--on-primary' => self::fromHsl($h, min(0.6, $s), 0.08),
            // Big filled buttons: a deep shade of the colour with white text, calm on a dark screen.
            '--fill' => self::readableOn(self::fromHsl($h, min(0.55, max(0.3, $s)), 0.3), '#FFFFFF', 4.5, true),
            '--on-fill' => '#FFFFFF',
            '--link' => $dp,
        ];
        [$r, $g, $b] = self::rgb($primary);
        return [
            'light' => $light,
            'dark' => $darkSet,
            'rgb' => (int) round($r * 255) . ', ' . (int) round($g * 255) . ', ' . (int) round($b * 255),
            'card' => [$primary, $dark],
        ];
    }

    /** The stylesheet at /brand.css. */
    public function css(): string
    {
        $p = self::palette($this->color());
        $vars = static function (array $set): string {
            $out = '';
            foreach ($set as $k => $v) {
                $out .= '  ' . $k . ': ' . $v . ";\n";
            }
            return $out;
        };
        return "/* The library's own colour, set in Settings. */\n"
            . ":root {\n" . $vars($p['light'])
            . '  --primary-rgb: ' . $p['rgb'] . ";\n"
            . '  --card-a: ' . $p['card'][0] . ";\n  --card-b: " . $p['card'][1] . ";\n}\n"
            . "@media (prefers-color-scheme: dark) {\n  :root {\n" . preg_replace('/^/m', '  ', rtrim($vars($p['dark']))) . "\n  }\n}\n";
    }

    /* ------------------------------------------------------------ Logo and icons */

    private function file(?string $name): ?string
    {
        if ($name === null || !preg_match('/^[a-f0-9]{16}\.(png|jpg|webp)$/', $name)) {
            return null;
        }
        $file = $this->dir . '/' . $name;
        return is_file($file) ? $file : null;
    }

    public function logoPath(): ?string
    {
        return $this->file($this->settings->get('brand_logo') ?: null);
    }

    /** @return array<string, string> icon name => file name */
    private function icons(): array
    {
        $icons = json_decode($this->settings->get('brand_icons') ?: '[]', true);
        return is_array($icons) ? array_filter($icons, 'is_string') : [];
    }

    public function iconPath(string $which): ?string
    {
        return $this->file($this->icons()[$which] ?? null);
    }

    public function hasIcons(): bool
    {
        foreach (array_keys(self::ICONS) as $k) {
            if ($this->iconPath((string) $k) === null) {
                return false;
            }
        }
        return true;
    }

    public static function mime(string $file): string
    {
        return Covers::MIME[pathinfo($file, PATHINFO_EXTENSION)] ?? 'application/octet-stream';
    }

    private function store(string $bytes, string $ext): string
    {
        if (!is_dir($this->dir) && !@mkdir($this->dir, 0775, true) && !is_dir($this->dir)) {
            throw new \RuntimeException('Cannot create the folder ' . $this->dir);
        }
        $name = bin2hex(random_bytes(8)) . '.' . $ext;
        if (file_put_contents($this->dir . '/' . $name, $bytes, LOCK_EX) === false) {
            throw new \RuntimeException('Cannot save the picture in ' . $this->dir);
        }
        return $name;
    }

    /**
     * Save a new logo, with the app icons the phone made from it (192, 512 and
     * maskable 512, all PNG). Icons that are missing or wrong are made here when
     * GD is installed; without GD the app keeps its standard icons.
     *
     * @param array<string, string> $iconBytes  icon name => PNG bytes
     */
    public function saveLogo(string $bytes, array $iconBytes = []): void
    {
        $info = $bytes === '' ? false : @getimagesizefromstring($bytes);
        if (!$info || !isset(self::TYPES[$info[2]])) {
            throw new RuleError('Please choose the logo as a picture (PNG, JPG or WebP).');
        }
        [$w, $h] = $info;
        if ($w < 32 || $h < 32 || $w * $h > 40_000_000) {
            throw new RuleError('This logo is too small. Please choose one at least 128 pixels wide.');
        }
        $ext = self::TYPES[$info[2]];
        if (max($w, $h) > self::LOGO_SIDE && ($small = self::resize($bytes, self::LOGO_SIDE)) !== null) {
            [$bytes, $ext] = [$small, 'png'];
        }
        if (strlen($bytes) > self::MAX_LOGO) {
            throw new RuleError('This logo is too big. Please choose a smaller picture.');
        }

        $icons = [];
        foreach (self::ICONS as $key => [$size, $fill]) {
            $png = self::validIcon($iconBytes[$key] ?? '', $size) ? $iconBytes[$key] : self::makeIcon($bytes, $size, $fill);
            if ($png !== null) {
                $icons[$key] = $png;
            }
        }

        $old = [$this->settings->get('brand_logo'), ...array_values($this->icons())];
        $this->settings->set('brand_logo', $this->store($bytes, $ext));
        $names = [];
        if (count($icons) === count(self::ICONS)) {
            foreach ($icons as $key => $png) {
                $names[$key] = $this->store($png, 'png');
            }
        }
        $this->settings->set('brand_icons', $names ? (string) json_encode($names) : '');
        foreach ($old as $name) {
            $this->delete($name);
        }
    }

    public function removeLogo(): void
    {
        $old = [$this->settings->get('brand_logo'), ...array_values($this->icons())];
        $this->settings->set('brand_logo', '');
        $this->settings->set('brand_icons', '');
        foreach ($old as $name) {
            $this->delete($name);
        }
    }

    private function delete(?string $name): void
    {
        $file = $this->file($name ?: null);
        if ($file !== null) {
            @unlink($file);
        }
    }

    private static function validIcon(string $bytes, int $size): bool
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_ICON) {
            return false;
        }
        $info = @getimagesizefromstring($bytes);
        return $info !== false && $info[2] === IMAGETYPE_PNG && $info[0] === $size && $info[1] === $size;
    }

    private static function hasGd(): bool
    {
        return function_exists('imagecreatefromstring') && function_exists('imagepng');
    }

    /** Shrink to $side on the longest edge, keeping see-through parts. Null without GD. */
    private static function resize(string $bytes, int $side): ?string
    {
        if (!self::hasGd() || !($src = @imagecreatefromstring($bytes))) {
            return null;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1, $side / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, (int) imagecolorallocatealpha($dst, 0, 0, 0, 127));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imagepng($dst, null, 9);
        return (string) ob_get_clean();
    }

    /** A square app icon: the logo in the middle of a white square. Null without GD. */
    private static function makeIcon(string $logo, int $size, float $fill): ?string
    {
        if (!self::hasGd() || !($src = @imagecreatefromstring($logo))) {
            return null;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = ($size * $fill) / max($w, $h);
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($size, $size);
        imagefill($dst, 0, 0, (int) imagecolorallocate($dst, 255, 255, 255));
        imagealphablending($dst, true);
        imagecopyresampled($dst, $src, intdiv($size - $nw, 2), intdiv($size - $nh, 2), 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imagepng($dst, null, 9);
        return (string) ob_get_clean();
    }

    /* ------------------------------------------------------------ Manifest */

    /**
     * The web app manifest: the library's name, colour (splash screen and
     * status bar) and, with a logo, its own icons.
     *
     * @return array<string, mixed>
     */
    public function manifest(string $name): array
    {
        $v = ['v' => $this->version()];
        $color = self::palette($this->color())['light']['--primary'];
        if ($this->hasIcons()) {
            $icons = [
                ['src' => self::rel(url('/brand/icon-192.png', $v)), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => self::rel(url('/brand/icon-512.png', $v)), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => self::rel(url('/brand/icon-maskable.png', $v)), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ];
            $small = self::rel(url('/brand/icon-192.png', $v));
        } else {
            $icons = [
                ['src' => 'icons/icon.svg', 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any'],
                ['src' => 'icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => 'icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => 'icons/maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ];
            $small = 'icons/icon-192.png';
        }
        $short = mb_strlen($name) > 14 ? mb_substr($name, 0, 14) : $name;
        return [
            'name' => $name,
            'short_name' => $short,
            'description' => 'Lend books, take them back and look after members.',
            'start_url' => './',
            'scope' => './',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'background_color' => $this->isCustom() ? $color : '#F2F2F0',
            'theme_color' => $color,
            'icons' => $icons,
            'shortcuts' => [
                ['name' => 'Lend a book', 'url' => './lend', 'icons' => [['src' => $small, 'sizes' => '192x192']]],
                ['name' => 'Take a book back', 'url' => './books?filter=out', 'icons' => [['src' => $small, 'sizes' => '192x192']]],
            ],
        ];
    }

    /** The manifest sits at the app's root, so its addresses are written relative to it. */
    private static function rel(string $url): string
    {
        $base = App::instance()->basePath();
        return ltrim($base !== '' && str_starts_with($url, $base) ? substr($url, strlen($base)) : $url, '/');
    }
}
