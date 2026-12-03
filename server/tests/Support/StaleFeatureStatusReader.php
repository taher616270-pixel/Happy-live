<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\AppFeature;
use Illuminate\Support\Facades\Cache;

/**
 * Plays the request that lands between a feature switch's save and the COMMIT of the transaction that saved it: it reads the OLD answer from the table and
 * the switch remembers it for good. Listen it on `eloquent.saved: App\Models\AppFeature` AFTER the model's own hook (which forgets the answer inside the
 * transaction); it lives under tests/ because a listener written inside a feature's module is not run while that feature is switched off.
 */
final class StaleFeatureStatusReader
{
    public static int $planted = 0;

    public static bool $active = false;

    public static function reset(): void
    {
        self::$planted = 0;
        self::$active = false;
    }

    public static function handle(mixed $feature): void
    {
        if (self::$active && $feature instanceof AppFeature) {
            self::$planted++;
            Cache::forever('app_feature_status_' . $feature->slug, true);
        }
    }
}
