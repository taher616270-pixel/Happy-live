<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\AgencyApp\Entities\Target;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Modules\AgencyApp\Services\Earnings\RegularTarget;
use Modules\AgencyApp\Support\TargetPeriod;
use Illuminate\Support\Facades\DB;

/**
 * Owner, 2026-09-07, two decisions in one:
 *
 *  1. Reels and moments leave the target entirely, on every period. They are to
 *     be rewarded through a mechanism of their own instead of by weighting a
 *     salary tier. What remains is diamonds + hours + days, summing to 100.
 *
 *  2. His 2026-09-06 rule is withdrawn. That rule waived hours and days on the
 *     daily and weekly windows and counted them as MET - so a daily host
 *     collected both shares without going live at all. The window now bounds the
 *     requirement instead of waiving it: a daily target cannot ask for more than
 *     one live day, and hours and days are earned on every period.
 *
 * The second point is the one with money behind it, so it is asserted as
 * behaviour, not as configuration: a host who did nothing must be paid the
 * diamonds share and nothing else, on a daily window as much as a monthly one.
 */
class TargetSharesAreHoursDaysAndDiamondsOnlyTest extends RegressionTestCase
{
    private function withWeights(int $hours, int $days, int $diamonds, callable $body): void
    {
        $previous = [];
        foreach (['hours' => $hours, 'days' => $days, 'diamonds' => $diamonds] as $key => $value) {
            $previous[$key] = DB::table('settings')->where('key', $key)->value('value');
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => (string) $value]);
        }

        \Illuminate\Support\Facades\Cache::flush();

        try {
            $body();
        } finally {
            foreach ($previous as $key => $value) {
                if ($value === null) {
                    DB::table('settings')->where('key', $key)->delete();
                } else {
                    DB::table('settings')->where('key', $key)->update(['value' => $value]);
                }
            }
            \Illuminate\Support\Facades\Cache::flush();
        }
    }

    private function target(int $hours, int $days): Target
    {
        return new Target(['diamonds' => 1000, 'usd' => 10, 'hours' => $hours, 'days' => $days]);
    }

    public function test_a_host_who_did_nothing_earns_only_the_diamonds_share_on_every_period(): void
    {
        $this->withWeights(hours: 20, days: 20, diamonds: 60, body: function () {
            $engine = new RegularTarget();
            $target = $this->target(hours: 5, days: 1);

            // Nothing achieved: 0 hours, 0 days. Only the diamonds share is banked.
            $share = $engine->calculatePercentageAchieved($target, 0.0, 0);

            $this->assertEqualsWithDelta(0.60, $share, 0.0001,
                'a host who never went live was paid an hours or days share - the withdrawn '
                . '2026-09-06 waiver has come back'
            );
        });
    }

    public function test_meeting_hours_and_days_pays_the_whole_tier(): void
    {
        $this->withWeights(hours: 20, days: 20, diamonds: 60, body: function () {
            $engine = new RegularTarget();
            $target = $this->target(hours: 5, days: 1);

            $this->assertEqualsWithDelta(1.0, $engine->calculatePercentageAchieved($target, 5.0, 1), 0.0001);
            $this->assertEqualsWithDelta(0.80, $engine->calculatePercentageAchieved($target, 5.0, 0), 0.0001);
            $this->assertEqualsWithDelta(0.80, $engine->calculatePercentageAchieved($target, 0.0, 1), 0.0001);
        });
    }

    public function test_the_engine_no_longer_reads_a_reels_or_moments_weight(): void
    {
        $source = file_get_contents(base_path('Modules/AgencyApp/Services/Earnings/RegularTarget.php'));

        foreach (["getSettingsValue('reels')", "getSettingsValue('moments')"] as $needle) {
            $this->assertStringNotContainsString($needle, $source,
                'the target engine still weights ' . $needle . ', which the owner removed on 2026-09-07'
            );
        }
    }

    public function test_the_days_a_target_may_require_is_bounded_by_its_window(): void
    {
        $this->assertSame(1,  AgencyTargetPeriod::maxDays(TargetPeriod::DAILY));
        $this->assertSame(7,  AgencyTargetPeriod::maxDays(TargetPeriod::WEEKLY));
        $this->assertSame(15, AgencyTargetPeriod::maxDays(TargetPeriod::FIFTEEN_DAYS));
        $this->assertSame(30, AgencyTargetPeriod::maxDays(TargetPeriod::MONTHLY));
    }
}
