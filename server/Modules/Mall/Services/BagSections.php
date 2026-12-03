<?php

namespace Modules\Mall\Services;

use App\Models\User;
use App\Services\AppFeatureService;
use Closure;
use Illuminate\Support\Facades\Log;

/**
 * The sections a feature adds to the bag next to the store's own kinds (a feature that owns something a user keeps offers it here,
 * the bag never names the feature). The Closure takes the User and returns the ready items, each [id, name, image, expires_at];
 * it is the feature's own API that builds them. A section shows only while its feature is installed and open, and a Closure that
 * fails costs only its own section.
 */
final class BagSections
{
    /** @var array<string, array{position:int, items:Closure}> */
    private static array $sections = [];

    public static function offer(string $slug, int $position, Closure $items): void
    {
        self::$sections[$slug] = ['position' => $position, 'items' => $items];
    }

    /** tests only */
    public static function flush(): void
    {
        self::$sections = [];
    }

    /** @return array<int, array{slug:string, position:int, items:array}> the open sections, in order */
    public static function forUser(User $user): array
    {
        $out = [];
        foreach (self::$sections as $slug => $section) {
            if (! AppFeatureService::isEnable($slug)) {
                continue;
            }
            try {
                $items = array_values((array) ($section['items'])($user));
            } catch (\Throwable $e) {
                Log::warning('BagSections: section failed', ['slug' => $slug, 'error' => $e->getMessage()]);
                continue;
            }
            $out[] = ['slug' => $slug, 'position' => $section['position'], 'items' => $items];
        }
        usort($out, fn ($a, $b) => $a['position'] <=> $b['position']);

        return $out;
    }
}
