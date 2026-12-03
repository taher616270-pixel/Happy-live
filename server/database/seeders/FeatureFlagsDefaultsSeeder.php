<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;

/**
 * Seed the "on by default" state for every in-app feature toggle.
 *
 * The feature middlewares read `Setting::where('key',$k)->value('value') ?? 0`,
 * so a MISSING row means the feature is OFF. On a clean install none of these
 * rows exist, so every feature shipped disabled — the user hit "this feature is not enabled".
 * The product rule is the opposite: every feature an app ships MUST default to
 * enabled, and the admin turns OFF what they don't want. This plants those
 * enabled defaults from the root so any new client is fully-featured out of the
 * box.
 *
 * Insert-only: we ONLY create a row when the key is absent. An existing install
 * where the admin already flipped a toggle keeps that choice untouched — this
 * never overwrites a deliberate value. The paired/string-valued keys use the
 * exact shape each reader compares against (see the note per group).
 */
class FeatureFlagsDefaultsSeeder extends Seeder
{
    public function run(): void
    {
        // key => enabled value expected by its reader.
        // Numeric readers compare truthiness (1). String readers compare == 'on'.
        $defaults = [
        ];

        // the feature-owned rows come from the features' own providers (FeatureRegistrations::settingDefault)
        $defaults += \App\Support\FeatureRegistrations::settingDefaults();

        foreach ($defaults as $key => $value) {
            $exists = Setting::where('key', $key)->exists();
            if ($exists) {
                continue; // never overwrite an admin's deliberate choice
            }

            Setting::create(['key' => $key, 'value' => $value]);
            // The readers cache with rememberForever; drop any stale miss so the
            // new default is seen immediately without a full cache flush.
            Cache::forget($key);
        }
    }
}
