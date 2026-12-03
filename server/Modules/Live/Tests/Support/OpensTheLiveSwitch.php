<?php

namespace Modules\Live\Tests\Support;

use App\Models\AppFeature;
use Illuminate\Support\Facades\Cache;

/**
 * The live feature's switch (app_features.live) starts CLOSED on a fresh install, and a closed switch closes its API routes and its
 * live-spaces panel screens. A test that drives one of those opens it first.
 */
trait OpensTheLiveSwitch
{
    protected function openTheLiveSwitch(): void
    {
        AppFeature::query()->updateOrCreate(['slug' => 'live'], ['status' => 1, 'name' => 'live']);
        Cache::forget('app_feature_status_live');
    }
}
