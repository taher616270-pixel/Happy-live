<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Regression;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\AgencyApp\Entities\TargetGeneration;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\AgencyApp\Tests\Concerns\BuildsHostWithTargetsWorld;

/**
 * 1.7.91 (Mariam 11-17, P3 on 1.7.86): a level written with a host amount below the cent (33.3333, the levels page took four decimals)
 * is paid 33.33 - user_target.user_obtain is DECIMAL(15,2) - and the host centre compared that to 33.3333: 99.99% and "not achieved" on
 * a level paid in full. The centre compares in cents now.
 */
final class HostCentreSubCentLevelTest extends AgencyRegressionTestCase
{
    use BuildsHostWithTargetsWorld;

    private array $world;
    private array $tokens = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2026, 10, 15, 12, 0, 0, 'UTC'));
        foreach (['timezone' => 'UTC', 'agency_target_diamonds_per_usd' => '1000', 'hours_days' => '2', 'agency_target_period' => 'monthly'] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
            \App\Helpers\Common::forgetSettingCaches($key);
        }
        Cache::flush();
        Cache::forever('host_agency', 1);
        $this->world = $this->buildHostWithTargetsWorld(974392);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Cache::flush();
        parent::tearDown();
    }

    public function test_a_level_of_33_3333_paid_33_33_is_achieved_at_100_percent(): void
    {
        $centre = $this->centreAfterTheSweep('33.3333');

        $this->assertSame(33.33, round((float) DB::table('user_target')->where('user_id', $this->world['host']->id)->value('user_obtain'), 2), 'the engine paid the level in cents');
        $this->assertEquals(100, $centre['percentage_achieved']);
        $this->assertTrue($centre['is_current_achieved']);
    }

    private function centreAfterTheSweep(string $hostUsd): array
    {
        $host = $this->world['host'];
        TargetGeneration::startNew([['diamonds' => 100000, 'usd' => 5, 'host_usd' => $hostUsd, 'agency_usd' => 7, 'bd_usd' => 0, 'hours' => 2, 'days' => 1]], Carbon::create(2026, 1, 1));
        $agency = (int) $this->world['agency']->id;
        MonthlyDiamondReceive::updateOrCreate(['user_id' => $host->id, 'agency_id' => $agency, 'month' => 10, 'year' => 2026], ['monthly_diamond_received' => 150000]);
        DB::table('gift_logs')->insert([
            'type' => 2, 'giftId' => 1, 'giftName' => 'QA', 'giftNum' => 1, 'giftPrice' => 150000, 'roomowner_id' => 0, 'sender_id' => 0,
            'receiver_id' => $host->id, 'agency_id' => $agency, 'is_play' => 2, 'created_at' => '2026-10-10 15:00:00', 'updated_at' => '2026-10-10 15:00:00',
        ]);
        $start = Carbon::parse('2026-10-10 10:00:00', 'UTC');
        DB::table('live_times')->insert([
            'uid' => $host->id, 'hours' => 3.0, 'days' => 1, 'start_time' => $start->getTimestamp(),
            'end_time' => (string) $start->copy()->addHours(3)->getTimestamp(), 'created_at' => $start, 'updated_at' => $start,
        ]);

        Cache::flush();
        Cache::forever('host_agency', 1);
        (new HostEarningsService($host->fresh(), month: 10, year: 2026))->calculateTarget(10, 2026);

        return $this->centre($host);
    }

    private function centre(User $user): array
    {
        Cache::flush();
        Cache::forever('host_agency', 1);
        $token = $this->tokens[$user->id] ??= $user->createToken('p')->plainTextToken; // one token per person: a second makes the first stale
        Cache::forget('latest_token_id_' . $user->id);

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)->postJson('/api/agencies/host-reports', ['month' => '10', 'year' => 2026]);
        $response->assertOk();

        return (array) $response->json('data');
    }
}
