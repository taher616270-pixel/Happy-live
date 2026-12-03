<?php

namespace Modules\DailyPrize\Tests\Support;

use App\Services\AppFeatureService;
use Illuminate\Support\Facades\DB;
use Nwidart\Modules\Facades\Module;

/**
 * Some tests here need what OTHER features keep (the medals, the badges): they run when those features are installed and
 * say so when they are not, so the daily prize and its tasks are judged by their own behaviour alone.
 */
trait RequiresFeatures
{
    protected function requireFeatures(string ...$modules): void
    {
        foreach ($modules as $module) {
            if (! (Module::has($module) && Module::isEnabled($module))) {
                $this->markTestSkipped("needs the {$module} feature installed");
            }
        }
    }

    /**
     * A server where these features are not on, as the panel's switch leaves it: the owner's FeatureCalls answer nothing, so the consumer
     * answers with its own default. The switch is put back when the test ends (the answer is cached by slug, the rows roll back).
     */
    protected function closeFeatures(string ...$slugs): void
    {
        foreach ($slugs as $slug) {
            DB::table('app_features')->updateOrInsert(['slug' => $slug], ['name' => $slug, 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
            AppFeatureService::forgetStatus($slug);
            $this->beforeApplicationDestroyed(fn () => AppFeatureService::forgetStatus($slug));
        }
    }
}
