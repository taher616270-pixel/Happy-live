<?php

namespace Modules\AgencyApp\Tests\Feature\Targets;

use App\Support\FeatureCalls;
use Carbon\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\AgencyApp\Entities\Target;
use Modules\AgencyApp\Entities\TargetGeneration;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Services\Earnings\BdEntitlement;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;
use Modules\AgencyApp\Services\Earnings\TierAmounts;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\Targets\Jobs\ReconcileTargetSystemSwitchCarry;
use Modules\Targets\Jobs\SettleTargetSystemSwitch;
use Modules\Targets\Services\Earnings\UnitTargetLedger;
use Modules\Targets\Services\Earnings\UnitTargetSystem;
use Modules\Targets\Tests\Concerns\BuildsASwitchCarryWorld;

/**
 * The five mutations that survived Karam's run on the dollars model (11-11), each with the test that kills it:
 *  M1  a tier without amounts is priced from its percentages      -> it prices NOTHING (TierAmounts null, the row earns 0, a critical log)
 *  M2  the hours/days conditions are ignored (achieved = 1)        -> a tier whose hours are not met pays 0, met pays the amount
 *  M4  the BD amount is owed without the BD add-on                 -> BdEntitlement::forAgency is false until bd.installed answers true
 *  M7  a percent-shaped policy is derived at pay time              -> an accrual under it pays nothing
 *  M17 a misconfigured diamonds/hours/days split refuses to price  -> it is tolerated: the pass prices the tier's amounts
 */
class UsdModelReviewKillersTest extends AgencyRegressionTestCase
{
    use BuildsASwitchCarryWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildTheWorld();
        Carbon::setTestNow(Carbon::create(2026, 9, 18, 12, 0, 0, 'UTC'));
        Bus::fake([ReconcileTargetSystemSwitchCarry::class, SettleTargetSystemSwitch::class]);
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        $this->cleanUpTheWorld();
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** a legacy tier row: percentages only, no amounts (written past the model hook, as an old install holds it) */
    private function legacyTier(int $diamonds, int $hours = 0, int $days = 0): void
    {
        $now = Carbon::now();
        $genId = DB::table('target_generations')->insertGetId(['effective_from' => $now->copy()->subMonth(), 'created_at' => $now, 'updated_at' => $now]);
        DB::table('targets')->insert(['generation_id' => $genId, 'level' => 1, 'diamonds' => $diamonds, 'usd' => 70, 'agency_share' => 10, 'db_percentage' => 5, 'app_profit_percentage' => 15, 'hours' => $hours, 'days' => $days, 'moment' => '', 'reel' => '', 'created_at' => $now, 'updated_at' => $now]);
    }

    private function amountsTier(int $diamonds, string $hostUsd, int $hours = 0, int $days = 0): void
    {
        TargetGeneration::startNew([[
            'diamonds' => $diamonds, 'hours' => $hours, 'days' => $days,
            'host_usd' => $hostUsd, 'agency_usd' => '10.0000', 'bd_usd' => '5.0000',
            'usd' => 0, 'agency_share' => 0, 'app_profit_percentage' => 0, 'db_percentage' => 0,
        ]], Carbon::create(2026, 1, 1));
    }

    private function earningOf($host): string
    {
        $now = Carbon::now();

        return bcadd((string) UserTargetEarning::query()->where('user_id', $host->id)->where('month', (int) $now->month)->where('year', (int) $now->year)->orderByDesc('id')->value('earning_usd'), '0', 2);
    }

    public function test_M1_a_tier_without_amounts_prices_nothing(): void
    {
        $this->legacyTier(100000);
        $this->assertNull(TierAmounts::of(Target::currentLadder()->first()), 'no amounts on the row: TierAmounts answers null, never a figure from the percentages');

        Log::spy();
        $host = $this->host();
        $this->receivedThisMonth($host, 150000);

        $this->assertSame('0.00', $this->earningOf($host), 'a tier without amounts pays nothing');
        Log::shouldHaveReceived('critical')->atLeast()->once();
    }

    public function test_M2_the_hours_condition_decides_whether_the_tier_is_paid(): void
    {
        $this->amountsTier(100000, '70.0000', hours: 3);
        $host = $this->host();
        $this->receivedThisMonth($host, 150000);
        $this->assertSame('0.00', $this->earningOf($host), 'the hours condition is not met: nothing is paid');

        TargetGeneration::startNew([['diamonds' => 100000, 'hours' => 0, 'days' => 0, 'host_usd' => '70.0000', 'agency_usd' => '10.0000', 'bd_usd' => '5.0000', 'usd' => 0, 'agency_share' => 0, 'app_profit_percentage' => 0, 'db_percentage' => 0]], Carbon::now());
        (new HostEarningsService($host, month: (int) Carbon::now()->month, year: (int) Carbon::now()->year))->calculateTarget((int) Carbon::now()->month, (int) Carbon::now()->year);
        $this->assertSame('70.00', $this->earningOf($host), 'the condition met: the amount, whole, not a fraction');
    }


    public function test_M7_a_percent_shaped_policy_pays_no_unit(): void
    {
        $this->ladder(100000000);
        $host = $this->host();
        $this->receivedThisMonth($host, 0);
        DB::table('users_wallets')->insertOrIgnore(['user_id' => $host->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('agency_wallets')->insertOrIgnore(['agency_id' => $this->agencyId, 'created_at' => now(), 'updated_at' => now()]);
        $this->policy(10000, '1.0000');
        $changeId = $this->switchTo(UnitTargetSystem::UNIT);
        $before = $this->hostBalance($host);

        // a newer version in the old shape (past the hooks, as an old install holds it) is the one in force now
        DB::table('unit_target_policies')->insert(['unit_diamonds' => 10000, 'host_percent' => '80.00', 'agency_percent' => '10.00', 'bd_percent' => '5.00', 'effective_from' => Carbon::now()->addSecond()->format('Y-m-d H:i:s'), 'created_at' => now(), 'updated_at' => now()]);
        Carbon::setTestNow(Carbon::now()->addSeconds(2));

        $this->ledger()->accrue((int) $host->id, $this->agencyId, 20000, $changeId, UnitTargetLedger::SOURCE_GIFT, null, 'm7-' . uniqid(), time());

        $this->assertSame(0, bccomp($before, $this->hostBalance($host), 4), 'a policy without amounts prices no unit (never derived at pay time)');
    }

    public function test_M17_a_misconfigured_split_is_tolerated_and_the_amounts_are_paid(): void
    {
        foreach (['diamonds' => '50', 'hours' => '10', 'days' => '10'] as $key => $value) {
            DB::table('settings')->where('key', $key)->delete();
            DB::table('settings')->insert(['key' => $key, 'value' => $value]);
            \Illuminate\Support\Facades\Cache::forget($key);
        }
        \Illuminate\Support\Facades\Cache::flush();
        $this->amountsTier(100000, '70.0000');
        $host = $this->host();

        $this->receivedThisMonth($host, 150000);

        $this->assertSame('70.00', $this->earningOf($host), 'the split is not a pricing input any more: the tier amount is paid');
    }

    public function test_M4_last_the_bd_amount_is_owed_only_with_the_add_on_installed(): void
    {
        DB::table('agencies')->where('id', $this->agencyId)->update(['bd_id' => 1]);
        // the real BD add-on may be installed on this database: the port table is emptied so the question is asked of nothing
        // (last test of the file on purpose: nothing after it needs a port)
        FeatureCalls::flush();

        $this->assertFalse(BdEntitlement::forAgency($this->agencyId), 'an agency with a BD but no add-on: nothing is owed');

        FeatureCalls::register('bd.installed', 'agencies', fn (): bool => true);
        $this->assertTrue(BdEntitlement::forAgency($this->agencyId));
    }
}
