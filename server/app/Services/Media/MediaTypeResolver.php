<?php

namespace App\Services\Media;

use Illuminate\Support\Facades\Log;

/**
 * Precedence rule between the auto-detected media type and the type the admin
 * posted from the (still editable) select. One rule for the whole panel:
 *
 * - New file uploaded  -> the DETECTED type wins, unless the admin explicitly
 *   changed the select after detection ran (the UI sets a manual-override
 *   marker, see MediaTypeHint). An honored manual override that contradicts
 *   detection is logged as a warning.
 * - No new file        -> the posted value (or the previously stored one).
 *
 * Context mapping: the client apps only understand a fixed type vocabulary
 * per surface. A surface that keeps animated webp as "webp" (CONTEXT_ANIMATED_WEBP); every other surface
 *  historically stores any image —
 * including animated webp — as "png". detect() output is normalized here so
 * callers never write a type the app can't render.
 */
final class MediaTypeResolver
{
    public const CONTEXT_GENERIC = 'generic';
    public const CONTEXT_ANIMATED_WEBP = 'animated_webp';

    public static function resolve(
        ?string $detected,
        ?string $posted,
        ?string $previous,
        string $context = self::CONTEXT_GENERIC,
        bool $manualOverride = false,
    ): ?string {
        $detected = self::forContext($detected, $context);

        if ($detected === null) {
            return $posted ?: $previous;
        }

        if ($manualOverride && $posted && $posted !== $detected) {
            Log::warning('MediaTypeResolver: manual type override kept against detection', [
                'detected' => $detected,
                'posted' => $posted,
                'previous' => $previous,
                'context' => $context,
            ]);

            return $posted;
        }

        return $detected;
    }

    /** Map the canonical detected type into the vocabulary a surface stores. */
    public static function forContext(?string $type, string $context): ?string
    {
        if ($type === MediaTypeDetector::WEBP && $context !== self::CONTEXT_ANIMATED_WEBP) {
            return MediaTypeDetector::IMAGE;
        }

        return $type;
    }

    /** Read the UI's manual-override marker for a given type field. */
    public static function manualFlag(string $typeField): bool
    {
        return (bool) request()->input("_media_type_manual.{$typeField}", false);
    }
}