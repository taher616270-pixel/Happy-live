<?php

namespace App\Support\Media;

use Intervention\Image\ImageManager;

/**
 * The one place that encodes a picture as WebP with Intervention Image 2.x (what composer installs: ^2.1) - make(), widen(), encode().
 * The v3 calls (Drivers\Gd\Driver, read(), scaleDown(), toWebp()) do not exist in v2: they threw, so every picture went to ffmpeg, and where
 * there was none the conversion failed or the original was kept.
 */
final class WebpEncoder
{
    /**
     * @param  int|null  $maxWidth  a wider picture is brought down to it; a narrower one is never enlarged; null keeps the size
     * @return string the WebP bytes (throws when the file cannot be read as a picture)
     */
    public static function encode(string $source, ?int $maxWidth, int $quality): string
    {
        self::refuseWhatCannotBeDecoded($source);

        $image = (new ImageManager(['driver' => 'gd']))->make($source);

        if (function_exists('exif_read_data')) {
            $image->orientate();
        }
        if ($maxWidth !== null && $image->width() > $maxWidth) {
            $image->widen($maxWidth);
        }

        return (string) $image->encode('webp', $quality);
    }

    /** most pixels a picture may have to be opened here (the size on disk says nothing: a 62 KB PNG can be 8000 x 8000) */
    public const MAX_PIXELS = 24_000_000;

    /**
     * GD opens a picture whole - about 4 bytes a pixel and a copy while it is resized - and running out of memory there is a fatal error, not an
     * exception: it kills the worker (or the request) and no fallback runs. So the size is read from the header first and a picture that is too
     * big for the cap, or for the memory left, is refused with an ordinary exception (the callers then go to ffmpeg, or keep the original).
     */
    private static function refuseWhatCannotBeDecoded(string $source): void
    {
        $size = @getimagesize($source);
        if (! is_array($size) || $size[0] < 1 || $size[1] < 1) {
            throw new \RuntimeException('not a picture GD can open');
        }
        $pixels = $size[0] * $size[1];
        if ($pixels > self::MAX_PIXELS) {
            throw new \RuntimeException("picture too large to decode: {$size[0]}x{$size[1]}");
        }
        $limit = self::memoryLimitBytes();
        if ($limit !== null && $pixels * 5 > $limit - memory_get_usage()) {
            throw new \RuntimeException("not enough memory to decode {$size[0]}x{$size[1]}");
        }
    }

    /** the memory_limit in bytes, or null when there is none */
    private static function memoryLimitBytes(): ?int
    {
        $raw = trim((string) ini_get('memory_limit'));
        if ($raw === '' || $raw === '-1') {
            return null;
        }
        $n = (int) $raw;
        return match (strtolower(substr($raw, -1))) {
            'g' => $n * 1024 ** 3,
            'm' => $n * 1024 ** 2,
            'k' => $n * 1024,
            default => $n,
        };
    }
}
