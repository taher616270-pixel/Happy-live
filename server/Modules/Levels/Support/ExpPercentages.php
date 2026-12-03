<?php

namespace Modules\Levels\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;

/** The experience percentages of the level system (exp_* settings), cached and held in config('exp_percentages'). */
final class ExpPercentages
{
    /** Warm config('exp_percentages') at boot; a build with no services up skips it and the first real request fills it. */
    public static function warm(): void
    {
        try {
            Config::set('exp_percentages', self::get());
        } catch (\Throwable $e) {
            // no services during build
        }
    }

    public static function get(): array
    {
        $values = Cache::remember('exp_percentages', now()->addMinutes(60), function () {
            $keys = [
                'exp_charge_percentage'
            ];

            $collection = \App\Services\AppConfigService::getConfFromKey($keys);
            $values = [];

            foreach ($keys as $key) {
                $config = $collection->where('name', $key)->first();
                $values[$key] = $config ? $config->value  : 1;
            }

            return $values;
        });

        // The wire contract is a number (api/user-levels exp_sender/exp_receiver/exp_charge).
        // Cast on the way OUT, not only when building: the cache is also written by
        // LevelSettingsController::rebuildExpPercentages and may hold strings from before.
        return array_map('floatval', $values);
    }
}
