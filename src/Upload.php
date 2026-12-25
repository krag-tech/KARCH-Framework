<?php

declare(strict_types=1);

namespace Krag\Karch;

use Krag\Sroute\InvalidInput;
use Krag\Sroute\SrouteException;

/** Keeps an uploaded file, after looking at what is really inside it. */
class Upload
{
    // No SVG, HTML or PHP: those can run code when someone opens them.
    private const KINDS = [
        'image' => ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'],
        'pdf' => ['application/pdf' => 'pdf'],
    ];

    /**
     * @param  array<string, mixed>|null  $file  one entry of $_FILES
     * @return string|null the address to save, such as /uploads/ab12.jpg, or null when nothing was sent
     */
    public static function save(?array $file, string $field, string $public, string $kind = 'image', int $megabytes = 5): ?string
    {
        $types = self::KINDS[$kind] ?? throw new SrouteException("upload() knows 'image' and 'pdf'.");
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        $temporary = $file['tmp_name'] ?? null;
        if (! is_string($temporary)) {
            throw new InvalidInput([$field => 'Send one file at a time.']);
        }
        if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($file['error'] === UPLOAD_ERR_OK && (int) @filesize($temporary) > $megabytes * 1024 * 1024)) {
            throw new InvalidInput([$field => "The file can be at most $megabytes MB."]);
        }
        if ($file['error'] !== UPLOAD_ERR_OK || ! self::cameFromVisitor($temporary)) {
            throw new InvalidInput([$field => 'The file didn\'t arrive. Try again.']);
        }
        $end = $types[(string) (new \finfo(FILEINFO_MIME_TYPE))->file($temporary)] ?? null;
        if ($end === null || ($kind === 'image' && @getimagesize($temporary) === false)) {
            throw new InvalidInput([$field => $kind === 'image' ? 'Use a JPG, PNG, WebP or GIF picture.' : 'Use a PDF file.']);
        }
        if (! is_dir("$public/uploads")) {
            mkdir("$public/uploads", 0775, true);
        }
        // The visitor's file name is never used.
        $name = bin2hex(random_bytes(16)).".$end";
        if (! (is_uploaded_file($temporary) ? move_uploaded_file($temporary, "$public/uploads/$name") : copy($temporary, "$public/uploads/$name"))) {
            throw new SrouteException("Karch can't write to public/uploads. Give the web server permission.");
        }

        return "/uploads/$name";
    }

    private static function cameFromVisitor(string $file): bool
    {
        return is_uploaded_file($file) || (PHP_SAPI === 'cli' && is_file($file));
    }
}
