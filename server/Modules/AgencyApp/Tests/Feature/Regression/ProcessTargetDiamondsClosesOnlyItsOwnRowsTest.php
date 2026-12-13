<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Regression;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\Targets\Entities\Target;
use Modules\Targets\Entities\TargetGeneration;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Jobs\ProcessTargetDiamonds;
use Modules\AgencyApp\Support\TargetPeriod;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * Mariam 11-18 (card 1): two guards of the job that closes a reached tier had no test - a mutant of each lived.
 *  - Monthly rows only (#106): a daily or weekly window is scored from the gift ledger, which this job does not consume; closing its row
 *    made the next sweep open a second row for the same window and pay the tier again.
 *  - A host moved to another agency meanwhile is not consumed here (Youssef 11-13): his row is the old agency's, his counter there is not
 *    the one he earns on now.
 * Each next to a control the job closes, with the same tier and a counter that reaches it.
 */
final class ProcessTargetDiamondsClosesOnlyItsOwnRowsTest extends AgencyRegressionTestCase
{
    private const TIER = 400000;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['timezone' => 'UTC', 'diamonds' => '100', 'hours' => '0', 'days' => '0', 'agency_target_diamonds_per_usd' => '1000'] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
            Cache::forget($key);
        }
    }

    protected function tearDown(): void
    {
        Cache::flush();
        parent::tearDown();
    }

    private function tier(): Target
    {
        $generation = TargetGeneration::startNew([[
            'diamonds' => self::TIER, 'usd' => 10, 'agency_share' => 10, 'app_profit_percentage' => 5, 'db_percentage' => 5,
            'hours' => 0, 'days' => 0, 'moment' => '0,0,0', 'reel' => '0,0,0',
        ]], Carbon::create(2020, 1, 1));

        return Target::where('generation_id', $generation->id)->firstOrFail();
    }

    private function counter(User $host, int $agencyId, ?int $set = null): int
    {
        $now = Carbon::now();
        $key = ['user_id' => $host->id, 'agency_id' => $agencyId, 'month' => $now->month, 'year' => $now->year];
        if ($set !== null) {
            MonthlyDiamondReceive::updateOrCreate($key, ['monthly_diamond_received' => $set]);
        }

        return (int) MonthlyDiamondReceive::where($key)->value('monthly_diamond_received');
    }

    private function openRow(User $host, int $agencyId, Target $target, string $period): int
    {
        $now = Carbon::now();

        return (int) UserTargetEarning::create([
            'user_id' => $host->id, 'user_agency_id' => $agencyId, 'target_id' => $target->id, 'month' => $now->month, 'year' => $now->year,
            'is_finished' => 0, 'period_type' => $period, 'period_start' => $now->copy()->startOfDay()->format('Y-m-d'),
        ])->getKey();
    }

    private function finished(int $rowId): int
    {
        return (int) DB::table('user_target_earnings')->where('id', $rowId)->value('is_finished');
    }

    public function test_a_daily_or_weekly_row_on_the_tier_is_not_closed_a_monthly_one_is(): void
    {
        $agencyId = $this->insertAgency();
        $target = $this->tier();
        $rows = [];
        foreach ([TargetPeriod::MONTHLY, TargetPeriod::DAILY, TargetPeriod::WEEKLY] as $period) {
            $host = $this->makeUser(['agency_id' => $agencyId, 'type_user' => 1]);
            $this->counter($host, $agencyId, self::TIER);
            $rows[$period] = [$host, $this->openRow($host, $agencyId, $target, $period)];
        }

        (new ProcessTargetDiamonds($target))->handle();

        $this->assertSame(1, $this->finished($rows[TargetPeriod::MONTHLY][1]), 'the control: the monthly row is closed');
        $this->assertSame(0, $this->counter($rows[TargetPeriod::MONTHLY][0], $agencyId), 'and its tier consumed');
        foreach ([TargetPeriod::DAILY, TargetPeriod::WEEKLY] as $period) {
            [$host, $rowId] = $rows[$period];
            $this->assertSame(0, $this->finished($rowId), "a {$period} row stays open (#106)");
            $this->assertSame(self::TIER, $this->counter($host, $agencyId), "a {$period} host's counter is not consumed");
        }
    }

    public function test_the_row_of_a_host_moved_to_another_agency_is_not_closed(): void
    {
        $old = $this->insertAgency();
        $new = $this->insertAgency();
        $target = $this->tier();

        $stayed = $this->makeUser(['agency_id' => $old, 'type_user' => 1]);
        $this->counter($stayed, $old, self::TIER);
        $control = $this->openRow($stayed, $old, $target, TargetPeriod::MONTHLY);

        $moved = $this->makeUser(['agency_id' => $old, 'type_user' => 1]);
        $this->counter($moved, $old, self::TIER);
        $row = $this->openRow($moved, $old, $target, TargetPeriod::MONTHLY);
        DB::table('users')->where('id', $moved->id)->update(['agency_id' => $new]);

        (new ProcessTargetDiamonds($target))->handle();

        $this->assertSame(1, $this->finished($control), 'the control: the host who stayed is closed');
        $this->assertSame(0, $this->finished($row), 'the moved host\'s row in the old agency stays open');
        $this->assertSame(self::TIER, $this->counter($moved, $old), 'and his counter there is not consumed');
    }
}
