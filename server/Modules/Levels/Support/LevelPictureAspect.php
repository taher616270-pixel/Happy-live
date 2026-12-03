<?php

declare(strict_types=1);

namespace Modules\Levels\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * The shape (width / height) of a level picture, measured from the stored file and cached by its path, so the app draws each plate in a box of its own
 * shape instead of one assumed shape. A picture that cannot be read (not on the media disk, not an image) answers the plate shape the feature ships (228 x 73);
 * that answer is kept only a few minutes so a picture uploaded later is measured.
 */
final class LevelPictureAspect
{
    public const FALLBACK = 228 / 73;

    public static function of(string $img): float
    {
        $img = trim($img);
        if ($img === '') {
            return self::FALLBACK;
        }
        $key = 'levels:picture-aspect:' . md5($img);
        $cached = Cache::get($key);
        if (is_numeric($cached) && (float) $cached > 0) {
            return (float) $cached;
        }

        $measured = self::measure($img);
        Cache::put($key, $measured ?? self::FALLBACK, $measured === null ? now()->addMinutes(5) : now()->addDay());

        return $measured ?? self::FALLBACK;
    }

    private static function measure(string $img): ?float
    {
        foreach (array_unique([(string) config('filesystems.default'), 'public']) as $disk) {
            try {
                $body = Storage::disk($disk)->get($img);
                $size = is_string($body) && $body !== '' ? @getimagesizefromstring($body) : false;
                if (is_array($size) && $size[0] > 0 && $size[1] > 0) {
                    return round($size[0] / $size[1], 4);
                }
            } catch (\Throwable) {
                // this disk does not have it: the next one, then the plate shape
            }
        }

        return null;
    }
}
