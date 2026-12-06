<?php

namespace App\Services\Feed;

use App\Exceptions\BookingException;
use Illuminate\Http\UploadedFile;

/**
 * Pictures for the Feed. A picture is checked by what is INSIDE the file (never by its name), re-drawn when the hosting has GD
 * (which also removes anything hidden in it), and saved under a long random name with a fixed extension.
 */
class FeedImages
{
    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public function root(): string
    {
        return rtrim((string) config('feed.root'), '/\\');
    }

    public function url(?string $path): ?string
    {
        return $path === null || $path === '' ? null : asset('uploads/'.$path);
    }

    /** @return string the path relative to the upload folder, e.g. feed/2026/12/ab12....jpg ($square: cut to a square, for profile pictures) */
    public function store(UploadedFile $file, string $folder = 'feed', bool $square = false): string
    {
        if (! in_array($folder, ['feed', 'store', 'avatars', 'offers'], true)) {
            throw new \InvalidArgumentException('Unknown picture folder.');
        }
        if (! $file->isValid()) {
            throw BookingException::invalid('The picture did not upload. It may be too big for this hosting.');
        }
        if ($file->getSize() > (int) config('feed.max_kb') * 1024) {
            throw BookingException::invalid('The picture is too big (at most '.(int) round(config('feed.max_kb') / 1024).' MB).');
        }
        $bytes = (string) file_get_contents($file->getRealPath());
        $info = @getimagesizefromstring($bytes);
        $mime = $info['mime'] ?? '';
        if ($info === false || ! isset(self::TYPES[$mime])) {
            throw BookingException::invalid('Choose a JPG, PNG or WebP picture.');
        }
        if ($info[0] < 1 || $info[1] < 1 || (int) config('feed.max_pixels') < $info[0] * $info[1]) {
            throw BookingException::invalid('The picture is too large in pixels. Use a smaller one.');
        }

        if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
            $out = $this->redraw($bytes, $info, $square);
            $ext = 'jpg';
        } else {
            $out = $bytes;   // no GD on this hosting: keep the file as it is (the type was checked inside it)
            $ext = self::TYPES[$mime];
        }
        $dir = $folder.'/'.date('Y').'/'.date('m');
        $abs = $this->root().'/'.$dir;
        if (! is_dir($abs) && ! @mkdir($abs, 0755, true) && ! is_dir($abs)) {
            throw BookingException::invalid('The upload folder cannot be written. Ask the person who looks after the hosting.');
        }
        $path = $dir.'/'.bin2hex(random_bytes(16)).'.'.$ext;
        if (file_put_contents($this->root().'/'.$path, $out) === false) {
            throw BookingException::invalid('The picture could not be saved.');
        }
        @chmod($this->root().'/'.$path, 0644);

        return $path;
    }

    /** Draw the picture again: smaller, upright, JPEG. Nothing else from the original file survives. */
    private function redraw(string $bytes, array $info, bool $square = false): string
    {
        $img = @imagecreatefromstring($bytes);
        if ($img === false) {
            throw BookingException::invalid('This picture type is not supported by the hosting. Please use a JPG.');
        }
        if ($info['mime'] === 'image/jpeg' && function_exists('exif_read_data')) {
            $tmp = 'data://image/jpeg;base64,'.base64_encode($bytes);
            $exif = @exif_read_data($tmp);
            $img = match ((int) ($exif['Orientation'] ?? 1)) {
                3 => imagerotate($img, 180, 0) ?: $img,
                6 => imagerotate($img, -90, 0) ?: $img,
                8 => imagerotate($img, 90, 0) ?: $img,
                default => $img,
            };
        }
        $w = imagesx($img);
        $h = imagesy($img);
        if ($square && $w !== $h) {   // a profile picture: the middle part, as a square
            $side = min($w, $h);
            $img = imagecrop($img, ['x' => intdiv($w - $side, 2), 'y' => intdiv($h - $side, 2), 'width' => $side, 'height' => $side]) ?: $img;
            $w = imagesx($img);
            $h = imagesy($img);
        }
        $max = $square ? 480 : (int) config('feed.max_side');
        if (max($w, $h) > $max) {
            $r = $max / max($w, $h);
            $img = imagescale($img, max(1, (int) round($w * $r)), max(1, (int) round($h * $r))) ?: $img;
        }
        $flat = imagecreatetruecolor(imagesx($img), imagesy($img));
        imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));   // a see-through PNG gets a white background
        imagecopy($flat, $img, 0, 0, 0, 0, imagesx($img), imagesy($img));
        ob_start();
        imagejpeg($flat, null, 82);

        return (string) ob_get_clean();
    }

    /** Delete a picture file. A file that is already gone counts as deleted. False only when it is there but cannot be removed. */
    public function delete(?string $path): bool
    {
        if ($path === null || $path === '' || ! preg_match('#^(feed|store|avatars|offers)/\d{4}/\d{2}/[0-9a-f]{32}\.(jpg|png|webp)$#', $path)) {
            return true;
        }
        $abs = $this->root().'/'.$path;

        return ! is_file($abs) || @unlink($abs) || ! is_file($abs);
    }

    /** Files nobody points to any more (a failed save, a row deleted by hand). Only files older than a day are removed. @return int how many */
    public function sweepOrphans(array $known): int
    {
        $known = array_flip($known);
        $n = 0;
        foreach (['feed', 'store', 'avatars', 'offers'] as $folder) {
            $base = $this->root().'/'.$folder;
            if (! is_dir($base)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if (! $f->isFile()) {
                    continue;
                }
                $rel = $folder.'/'.ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($base))), '/');
                if (! isset($known[$rel]) && $f->getMTime() < time() - 86400 && @unlink($f->getPathname())) {
                    $n++;
                }
            }
        }

        return $n;
    }
}
