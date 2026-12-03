<?php

namespace App\Services;

use App\Models\AppFeature;
use Illuminate\Support\Facades\Cache;
use Nette\Schema\ValidationException;

class AppFeatureService
{

    /**
     * Forget the remembered answer of isEnable() for a switch. A write through the AppFeature model does it by itself (its saved hook); a write
     * straight to the table (the remover closing a feature, the seeder planting a row) does not, and the old answer would stay for good.
     */
    public static function forgetStatus(string $slug): void
    {
        Cache::forget("app_feature_status_{$slug}");
        \App\Support\FeatureSwitch::flush();
    }

    /**
     * The answer, or the reason it could not be read (the cache or the database is down). A feature that cannot be asked about is closed
     * (FeatureSwitch); the legacy isEnable() below keeps its open answer for the code that loads routes at build time.
     */
    public static function readStatus($slug): bool
    {
        // a legacy switch of a module that is not installed is closed (no row to ask: a missing row means open)
        if (! \App\Support\FeatureSwitchModules::moduleInstalled((string) $slug)) {
            return false;
        }

        return Cache::rememberForever("app_feature_status_{$slug}", function () use ($slug) {
            // Cold-boot safety: table is absent before migrations run.
            if (!\App\Support\SchemaProbe::hasTable('app_features')) {
                return true;
            }
            $feature = AppFeature::where('slug', $slug)->first();
            if ($feature && $feature->status == 0) {
                return false;
            }
            return true;
        });
    }

    public static function isEnable($slug)
    {
        // a legacy switch of a module that is not installed is closed (no row to ask: a missing row means open)
        if (! \App\Support\FeatureSwitchModules::moduleInstalled((string) $slug)) {
            return false;
        }

        // Hermetic build: rememberForever opens a cache (Redis) connection to
        // read the key BEFORE the closure runs, so it throws during image build
        // (package:discover / view:cache — RouteServiceProvider calls this while
        // loading routes) when no Redis is up. Catch it and default to enabled;
        // runtime always has the stack and behaves exactly as before.
        try {
            return self::readStatus($slug);
        } catch (\Throwable $e) {
            return true;
        }
    }
    //a feature job
    public function validateStatusEnable($slug)
    {
        $appFeature = AppFeature::where("slug",$slug)->first();
        if ($appFeature != null && $appFeature->status == 0) {
            abort(403, __('This feature has not been activated for you'));
        }
        return true;
    }
}
