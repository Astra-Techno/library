<?php

declare(strict_types=1);

use Library\App;

/** Escape text for HTML output. */
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Build a URL inside the app, respecting a sub-folder install. */
function url(string $path = '/', array $query = []): string
{
    $base = App::instance()->basePath();
    $url = $base . '/' . ltrim($path, '/');
    $query = array_filter($query, static fn ($v) => $v !== null && $v !== '');
    if ($query) {
        $url .= '?' . http_build_query($query);
    }
    return $url === '' ? '/' : $url;
}

function asset(string $path): string
{
    $file = APP_ROOT . '/public/' . ltrim($path, '/');
    $v = is_file($file) ? substr(md5((string) filemtime($file)), 0, 8) : '1';
    return url($path) . '?v=' . $v;
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(\Library\Csrf::token()) . '">';
}

/**
 * "today", "tomorrow" or "on Sun, 27 Dec", for a due date.
 * With $long, a far date reads "on Sunday, 27 December" and near ones add it too.
 */
function due_words(string $date, bool $long = false): string
{
    $days = days_between(today(), $date);
    $word = $days === 0 ? 'today' : ($days === 1 ? 'tomorrow' : '');
    if ($word === '') {
        return 'on ' . ($long ? long_date($date) : nice_date($date));
    }
    return $long ? $word . ' (' . nice_date($date) . ')' : $word;
}

/**
 * A wa.me link that opens WhatsApp with the message typed out, ready to send.
 * Free: the desk presses Send on its own phone. Numbers without a country code get +91.
 */
function whatsapp_url(string $phone, string $text = ''): string
{
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    if (strlen($digits) === 10 && !str_starts_with(trim($phone), '+')) {
        $digits = '91' . $digits;
    }
    return 'https://wa.me/' . $digits . ($text !== '' ? '?text=' . rawurlencode($text) : '');
}

/** Two-letter initials for avatars. */
function initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $out = '';
    foreach ($parts as $p) {
        if ($p !== '') {
            $out .= mb_strtoupper(mb_substr($p, 0, 1));
        }
        if (mb_strlen($out) >= 2) {
            break;
        }
    }
    if (mb_strlen($out) < 2 && $parts) {
        $out = mb_strtoupper(mb_substr($parts[0], 0, 2));
    }
    return $out ?: '?';
}

/** Pick a stable soft colour pair for an avatar, from the name. */
function avatar_tone(string $seed): string
{
    $tones = ['teal', 'blue', 'amber', 'rose', 'violet', 'slate'];
    return $tones[abs(crc32($seed)) % count($tones)];
}

function today(): string
{
    return date('Y-m-d');
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

/** "Sun, 27 Dec" style date. */
function nice_date(?string $date, bool $withDay = true): string
{
    if (!$date) {
        return '';
    }
    $ts = strtotime($date);
    if ($ts === false) {
        return $date;
    }
    $sameYear = date('Y', $ts) === date('Y');
    $fmt = ($withDay ? 'D, ' : '') . 'j M' . ($sameYear ? '' : ' Y');
    return date($fmt, $ts);
}

function long_date(?string $date): string
{
    if (!$date) {
        return '';
    }
    $ts = strtotime($date);
    return $ts === false ? $date : date('l, j F', $ts);
}

/** Whole days between two Y-m-d dates (b - a). */
function days_between(string $a, string $b): int
{
    $da = new DateTimeImmutable($a);
    $db = new DateTimeImmutable($b);
    return (int) $da->diff($db)->format('%r%a');
}

function plural(int $n, string $one, ?string $many = null): string
{
    return $n . ' ' . ($n === 1 ? $one : ($many ?? $one . 's'));
}

function greeting(): string
{
    $h = (int) date('G');
    return $h < 12 ? 'Good morning' : ($h < 17 ? 'Good afternoon' : 'Good evening');
}

/** Normalise an Indian-style phone number to digits, keeping a leading +. */
function clean_phone(string $phone): string
{
    $phone = trim($phone);
    $plus = str_starts_with($phone, '+');
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    return ($plus ? '+' : '') . $digits;
}

function icon(string $name, int $size = 22, string $extra = ''): string
{
    static $paths = [
        'home' => '<path d="M3 10.5 12 3l9 7.5V21h-6v-6H9v6H3z"/>',
        'book' => '<path d="M4 19.5V5a2 2 0 0 1 2-2h14v16H6.5A2.5 2.5 0 0 0 4 21.5z"/><path d="M8 7h8"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',
        'users' => '<circle cx="9" cy="8" r="4"/><path d="M2 21c0-4 3-6 7-6s7 2 7 6"/><path d="M16 4a4 4 0 0 1 0 8"/><path d="M18 15c2.5.6 4 2.6 4 6"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        'arrow-right' => '<path d="M5 12h14"/><path d="M13 6l6 6-6 6"/>',
        'arrow-left' => '<path d="M19 12H5"/><path d="M11 6l-6 6 6 6"/>',
        'chevron-right' => '<path d="M9 6l6 6-6 6"/>',
        'chevron-left' => '<path d="M15 6l-6 6 6 6"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'image' => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>',
        'bell' => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10 21a2 2 0 0 0 4 0"/>',
        'check' => '<path d="M20 6 9 17l-5-5"/>',
        'x' => '<path d="M18 6 6 18M6 6l12 12"/>',
        'scan' => '<path d="M3 7V5a2 2 0 0 1 2-2h2M17 3h2a2 2 0 0 1 2 2v2M21 17v2a2 2 0 0 1-2 2h-2M7 21H5a2 2 0 0 1-2-2v-2"/><path d="M7 8v8M11 8v8M15 8v8M18 8v8"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/>',
        'edit' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        'trash' => '<path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        'message' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'camera' => '<path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/>',
        'power' => '<path d="M18.4 6.6a9 9 0 1 1-12.8 0"/><path d="M12 2v10"/>',
        'copy' => '<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
        'card' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M6 15h4M14 9v6M17 9v6"/>',
        'bookmark' => '<path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/>',
        'key' => '<circle cx="7.5" cy="15.5" r="4.5"/><path d="M10.7 12.3 21 2M16 7l3 3M19 4l2 2"/>',
        'user-plus' => '<circle cx="9" cy="8" r="4"/><path d="M2 21c0-4 3-6 7-6s7 2 7 6"/><path d="M19 8v6M16 11h6"/>',
        'book-out' => '<path d="M4 19.5V5a2 2 0 0 1 2-2h9v18H6.5A2.5 2.5 0 0 0 4 21.5z"/><path d="M15 12h7M19 9l3 3-3 3"/>',
        'book-in' => '<path d="M4 19.5V5a2 2 0 0 1 2-2h9v18H6.5A2.5 2.5 0 0 0 4 21.5z"/><path d="M22 12h-7M18 9l-3 3 3 3"/>',
        'mic' => '<rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v4M8 22h8"/>',
        'printer' => '<path d="M6 9V2h12v7"/><rect x="2" y="9" width="20" height="9" rx="2"/><path d="M6 14h12v8H6z"/>',
        'help' => '<circle cx="12" cy="12" r="10"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3"/><path d="M12 17h.01"/>',
        'undo' => '<path d="M3 7v6h6"/><path d="M21 17a9 9 0 0 0-15-6.7L3 13"/>',
        'alert' => '<circle cx="12" cy="12" r="10"/><path d="M12 7v6M12 17h.01"/>',
        'globe' => '<circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15 15 0 0 1 0 20M12 2a15 15 0 0 0 0 20"/>',
        'more' => '<circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/>',
        'phone' => '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/>',
        'list' => '<path d="M8 6h13M8 12h13M8 18h13"/><path d="M3 6h.01M3 12h.01M3 18h.01"/>',
        'palette' => '<circle cx="13.5" cy="6.5" r="1"/><circle cx="17.5" cy="10.5" r="1"/><circle cx="8.5" cy="7.5" r="1"/><circle cx="6.5" cy="12.5" r="1"/><path d="M12 2a10 10 0 0 0 0 20c1 0 1.7-.8 1.7-1.7 0-.4-.2-.8-.4-1.1-.3-.3-.4-.7-.4-1.1 0-.9.8-1.7 1.7-1.7H17a5 5 0 0 0 5-5C22 6 17.5 2 12 2z"/>',
        'link' => '<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/>',
    ];
    $p = $paths[$name] ?? '';
    return '<svg class="icon ' . e($extra) . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}

/** Render a template from views/ inside another template. */
function partial(string $template, array $vars = []): string
{
    return \Library\View::partial($template, $vars);
}

/** Desk screen words in the member of staff's language (English or Tamil). */
function tx(string $en, mixed ...$args): string
{
    return \Library\Desk::t($en, ...$args);
}

/**
 * The attributes that give a search box suggestions as the person types (app.js reads them).
 *
 * @param string $type  books, members or all
 * @param array<string, string> $pick  where a picked 'book' or 'member' goes, with {id} for its number
 * @param array<string, mixed> $opts  filter, for (the member being served), free (only free books can be picked),
 *                                    sheet (books open in the bottom sheet), desk (desk words and sizes), url
 */
function suggest_attrs(string $type, array $pick, array $opts = []): string
{
    $desk = !empty($opts['desk']);
    $attrs = [
        'data-suggest' => $type,
        'data-suggest-url' => (string) ($opts['url'] ?? url('/suggest')),
        'data-suggest-filter' => ($opts['filter'] ?? 'all') !== 'all' ? (string) $opts['filter'] : null,
        'data-suggest-for' => !empty($opts['for']) ? (string) (int) $opts['for'] : null,
        'data-suggest-free' => !empty($opts['free']) ? '1' : null,
        'data-suggest-sheet' => !empty($opts['sheet']) ? '1' : null,
        'data-suggest-desk' => $desk ? '1' : null,
        'data-suggest-more' => $desk ? tx('See all results') : 'See all results',
        'data-suggest-none' => $desk ? tx('Nothing matches yet. Keep typing.') : 'Nothing matches yet. Keep typing.',
        'data-suggest-label' => $desk ? tx('Suggestions') : 'Suggestions',
    ];
    foreach ($pick as $kind => $href) {
        $attrs['data-pick-' . $kind] = $href;
    }
    $out = '';
    foreach ($attrs as $k => $v) {
        if ($v !== null && $v !== '') {
            $out .= ' ' . $k . '="' . e($v) . '"';
        }
    }
    return $out;
}
