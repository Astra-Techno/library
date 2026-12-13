<?php

declare(strict_types=1);

namespace Library;

/**
 * Book cover pictures, and members' profile photos (a second instance with its
 * own folder). Files live in their own folder next to the database
 * (on Railway that is the /data volume), never inside public/, and are served
 * by the app to signed-in people only. Each picture gets a new random name, so a
 * changed picture also gets a new address and browsers can cache them for good.
 */
final class Covers
{
    /** Largest upload we accept at all. The app's script shrinks photos before sending. */
    public const MAX_UPLOAD = 10 * 1024 * 1024;
    /** Without GD we can't shrink on the server, so we only keep files up to this size. */
    public const MAX_STORED = 1536 * 1024;
    /** Longest side of a stored picture, in pixels. */
    public const MAX_SIDE = 640;

    private const TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    public const MIME = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    /** @var \Closure(string): ?string  downloads a URL, returns the bytes or null */
    private \Closure $download;

    /** @param string $subject what the picture should show, for the "too small" message */
    public function __construct(private string $dir, ?\Closure $download = null, private string $subject = 'the book\'s cover')
    {
        $this->download = $download ?? self::httpGet(...);
    }

    public function dir(): string
    {
        return $this->dir;
    }

    /** Full path of a stored picture, or null if the name is not one of ours or the file is gone. */
    public function path(?string $name): ?string
    {
        if ($name === null || !preg_match('/^[a-f0-9]{16}\.(jpg|png|webp)$/', $name)) {
            return null;
        }
        $file = $this->dir . '/' . $name;
        return is_file($file) ? $file : null;
    }

    public static function mime(string $name): string
    {
        return self::MIME[pathinfo($name, PATHINFO_EXTENSION)] ?? 'application/octet-stream';
    }

    /**
     * Store an uploaded photo.
     * @param array<string, mixed> $file  one entry of $_FILES
     * @return string the stored file name
     */
    public function fromUpload(array $file): string
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || (int) ($file['size'] ?? 0) > self::MAX_UPLOAD) {
            throw new RuleError('This photo is too big. Please choose a smaller one.');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        // The tests run on the command line with ordinary temp files; a web request must be a real upload.
        if ($error !== UPLOAD_ERR_OK || $tmp === '' || (PHP_SAPI !== 'cli' && !is_uploaded_file($tmp))) {
            throw new RuleError('The photo did not upload. Please try again.');
        }
        return $this->fromBytes((string) file_get_contents($tmp));
    }

    /** Check the bytes are a real picture, shrink it when we can, and save it. */
    public function fromBytes(string $bytes): string
    {
        $info = $bytes === '' ? false : @getimagesizefromstring($bytes);
        if (!$info || !isset(self::TYPES[$info[2]])) {
            throw new RuleError('Please choose a photo (JPG, PNG or WebP).');
        }
        [$w, $h] = $info;
        if ($w < 16 || $h < 16 || $w * $h > 40_000_000) {
            throw new RuleError('Please choose a photo of ' . $this->subject . '.');
        }
        $ext = self::TYPES[$info[2]];

        $small = $w * $h <= 24_000_000 ? $this->shrink($bytes, $w, $h) : null;
        if ($small !== null) {
            [$bytes, $ext] = [$small, 'jpg'];
        } elseif (strlen($bytes) > self::MAX_STORED) {
            throw new RuleError('This photo is too big. Please choose a smaller one.');
        }

        if (!is_dir($this->dir) && !@mkdir($this->dir, 0775, true) && !is_dir($this->dir)) {
            throw new \RuntimeException('Cannot create the covers folder ' . $this->dir);
        }
        $name = bin2hex(random_bytes(8)) . '.' . $ext;
        if (file_put_contents($this->dir . '/' . $name, $bytes, LOCK_EX) === false) {
            throw new \RuntimeException('Cannot save the cover picture in ' . $this->dir);
        }
        return $name;
    }

    /** Resize to MAX_SIDE and re-encode as JPEG (drops hidden photo data such as location). Null without GD. */
    private function shrink(string $bytes, int $w, int $h): ?string
    {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
            return null;
        }
        $src = @imagecreatefromstring($bytes);
        if ($src === false) {
            return null;
        }
        $scale = min(1, self::MAX_SIDE / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, (int) imagecolorallocate($dst, 255, 255, 255)); // transparent PNGs get a white page
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imagejpeg($dst, null, 82);
        return (string) ob_get_clean();
    }

    public function delete(?string $name): void
    {
        $file = $this->path($name);
        if ($file !== null) {
            @unlink($file);
        }
    }

    /** Turns "978-81-8368-123-4" into "9788183681234". Null if it isn't an ISBN. */
    public static function isbn(?string $text): ?string
    {
        $isbn = strtoupper(preg_replace('/[^0-9Xx]/', '', (string) $text) ?? '');
        if (preg_match('/^97[89]\d{10}$/', $isbn) || preg_match('/^\d{9}[\dX]$/', $isbn)) {
            return $isbn;
        }
        return null;
    }

    /**
     * Look for a cover on Open Library (free, no account) by ISBN.
     * @return string|null the stored file name, or null when none was found
     */
    public function fromIsbn(string $isbn): ?string
    {
        $isbn = self::isbn($isbn);
        if ($isbn === null) {
            return null;
        }
        $bytes = ($this->download)('https://covers.openlibrary.org/b/isbn/' . $isbn . '-L.jpg?default=false');
        if ($bytes === null || $bytes === '') {
            return null;
        }
        try {
            return $this->fromBytes($bytes);
        } catch (RuleError) {
            return null;
        }
    }

    private static function httpGet(string $url): ?string
    {
        $ctx = stream_context_create([
            'http' => [
                'timeout' => 6,
                'follow_location' => 1,
                'max_redirects' => 4,
                'ignore_errors' => true,
                'header' => "User-Agent: LibraryApp/1.0\r\nAccept: image/*\r\n",
            ],
        ]);
        $bytes = @file_get_contents($url, false, $ctx, 0, self::MAX_UPLOAD);
        $status = 0;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $status = (int) $m[1]; // the last status line is the final answer after redirects
            }
        }
        return $bytes !== false && $status === 200 ? $bytes : null;
    }
}
