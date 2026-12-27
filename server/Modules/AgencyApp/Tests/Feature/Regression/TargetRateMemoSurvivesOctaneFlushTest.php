<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Helpers\Common;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::getTargetDiamondsPerUsd() memoises the diamonds-per-USD rate in a
 * scoped container binding, and the comment above it says why: a plain static
 * would survive between Octane requests, so a rate saved in the panel would not
 * take effect until the workers restarted.
 *
 * The mechanism did not deliver that. forgetScopedInstances() -- what Octane's
 * FlushTemporaryContainerInstances calls between operations -- drops the
 * resolved instance but leaves the BINDING in place. bound() therefore stays
 * true, make() re-runs the closure, and a closure that had captured the rate by
 * value handed back the first request's number for the whole life of the worker.
 *
 * The rate divides every target payout (Common::getTargetUsd), so a stale one is
 * money computed against a number the owner already changed.
 *
 * This test fails on the capturing version and passes on the re-resolving one.
 */
class TargetRateMemoSurvivesOctaneFlushTest extends RegressionTestCase
{
    private function putRate(string $value): void
    {
        // Through the model, so SettingObserver clears the settings cache key the
        // way a real save from the panel does.
        $row = Setting::where('key', \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY)->first();

        if ($row) {
            $row->value = $value;
            $row->save();
            return;
        }

        Setting::create(['key' => \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY, 'value' => $value]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget(\Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY);
        Cache::forget('zones_coins');
        app()->forgetScopedInstances();
    }

    public function test_a_rate_saved_in_the_panel_takes_effect_on_the_next_request(): void
    {
        $this->putRate('100');

        $this->assertSame(
            100.0,
            \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::getTargetDiamondsPerUsd(),
            'Sanity check: the configured rate is what the helper returns.'
        );

        $this->putRate('250');

        // Octane hands the worker to the next request. This is the exact call
        // FlushTemporaryContainerInstances makes.
        app()->forgetScopedInstances();

        $this->assertSame(
            250.0,
            \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::getTargetDiamondsPerUsd(),
            'After the container flush that stands in for the next Octane request, the '
            . 'helper must read the rate the owner just saved. Getting 100.0 here means '
            . 'the memo closure captured the old value and the binding outlived the flush '
            . '-- every target payout would be divided by a number nobody set any more.'
        );
    }

    public function test_the_rate_is_still_memoised_within_one_request(): void
    {
        $this->putRate('40');

        $first = \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::getTargetDiamondsPerUsd();

        // Change the stored value WITHOUT a flush: within one request/job the
        // helper is expected to keep answering with the value it already
        // resolved -- the salary loop calls it once per host and must not
        // re-query, and must not change rate halfway through a run.
        $this->putRate('90');

        $this->assertSame(
            $first,
            \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::getTargetDiamondsPerUsd(),
            'Within a single request the rate must stay memoised; a salary run that '
            . 'changed rate partway through would pay two hosts differently for the '
            . 'same work.'
        );
    }
}
