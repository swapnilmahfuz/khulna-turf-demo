<?php

namespace App\Support;

/**
 * Address of a style sheet or script with a "?v=" fingerprint of the file itself.
 * After an update the fingerprint changes, so every browser fetches the new file at once;
 * without it a browser can keep showing the new pages with the OLD style sheet (broken layout).
 */
final class Assets
{
    /** @var array<string,string> */
    private static array $seen = [];

    public static function url(string $path): string
    {
        $path = ltrim($path, '/');
        $file = public_path($path);
        $key = self::$seen[$path] ??= is_file($file) ? substr((string) md5_file($file), 0, 10) : '0';

        return asset($path).'?v='.$key;
    }
}
