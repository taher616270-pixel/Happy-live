<?php

namespace Modules\Targets\Tests\Feature\Targets;

use Modules\Gifts\Services\UpdateUserWhenSendGift;
use App\Helpers\Common;
use Modules\Targets\Entities\UnitTargetCounter;
use Modules\Targets\Entities\UnitTargetPolicy;
use App\Models\User;
use Modules\Targets\Services\Earnings\UnitTargetLedger;
use Modules\Targets\Services\Earnings\UnitTargetSystem;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Targets\Tests\Concerns\PurgesUnitTargetPolicyTables;
use Tests\TestCase;

/**
 * The wiring: diamonds actually arriving at a host reach the unit counter.
 *
 * Everything else about the engine can be true and the system still pay nobody
 * if the one call that receives a gift never reaches it. This drives
 * UpdateUserWhenSendGift - the class that raises total_diamond_received and
 * writes the monthly bucket for every gift on every surface - and reads the
 * counter back.
 *
 * NO DatabaseTransactions, deliberately: the accrual is dispatched afterCommit,
 * on purpose (see AccrueUnitTargetDiamonds), and a test transaction that never
 * commits would swallow it and report a green for a payment that never
 * happened. The fixture is committed and deleted again in tearDown.
 */
class UnitTargetGiftPathTest extends TestCase
{
    use PurgesUnitTargetPolicyTables;

    private ?int $agencyId = null;

    private ?int $hostId = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the real schema.');
        }

        if (! Schema::hasTable('unit_target_counters')) {
            $this->markTestSkipped('run the migration first.');
        }

        Cache::forever('host_agency', 1);
    }

    protected function tearDown(): void
    {
        DB::table('settings')->where('key', UnitTargetSystem::SETTING_KEY)->delete();
        $this->purgeUnitTargetPolicyTables();

        Cache::forget(Common::settingCacheKey(UnitTargetSystem::SETTING_KEY));
        Cache::forget(UnitTargetSystem::SETTING_KEY);
        Cache::forget(UnitTargetLedger::EPOCH_CACHE_KEY);

        if ($this->hostId !== null) {
            DB::table('unit_target_accruals')->where('user_id', $this->hostId)->delete();
            DB::table('unit_target_payouts')->where('user_id', $this->hostId)->delete();
            DB::table('unit_target_counters')->where('user_id', $this->hostId)->delete();
            DB::table('monthly_diamond_receives')->where('user_id', $this->hostId)->delete();
            DB::table('wallet_logs')->where('user_id', $this->hostId)->delete();
            DB::table('users_wallets')->where('user_id', $this->hostId)->delete();
            DB::table('user_target_earnings')->where('user_id', $this->hostId)->delete();
            DB::table('users')->where('id', $this->hostId)->delete();
        }

        if ($this->agencyId !== null) {
            DB::table('agency_wallet_logs')->where('agency_id', $this->agencyId)->delete();
            DB::table('agency_wallets')->where('agency_id', $this->agencyId)->delete();
            DB::table('agency_target_earnings')->where('agency_id', $this->agencyId)->delete();
            DB::table('agencies')->where('id', $this->agencyId)->delete();
        }

        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @test */
    public function a_received_gift_reaches_the_counter_and_completes_a_unit(): void
    {
        $host = $this->host();
        $this->putTheAppOnTheUnitSystem();

        (new UpdateUserWhenSendGift())->update(2500, $host, 'k-' . uniqid());

        $counter = UnitTargetCounter::query()->where('user_id', $this->hostId)->first();
        $this->assertNotNull($counter, 'the gift reached the unit counter');
        $this->assertSame(2500, (int) $counter->counted_diamonds);
        $this->assertSame(2, (int) $counter->units_paid, 'two units completed by one gift');
        $this->assertSame(500, $counter->remainder(), 'and the rest is carried');

        $this->assertSame(
            0,
            bccomp('20.0000', (string) DB::table('users_wallets')->where('user_id', $this->hostId)->value('balance'), 4),
            'the host was paid for both, through the ordinary salary-row pipeline'
        );
    }

    /** @test */
    public function the_same_gift_touches_nothing_while_the_app_is_on_the_tiered_system(): void
    {
        $host = $this->host();

        // A policy exists; only the switch is off. Nothing about the unit system
        // may happen until it is thrown.
        $this->policy();

        $this->assertSame(UnitTargetSystem::TIERED, UnitTargetSystem::current());

        (new UpdateUserWhenSendGift())->update(2500, $host, 'k-' . uniqid());

        $this->assertNull(
            UnitTargetCounter::query()->where('user_id', $this->hostId)->first(),
            'no counter, no payout, no row: the tiered system is untouched'
        );
        $this->assertNull(DB::table('users_wallets')->where('user_id', $this->hostId)->value('balance'));
    }

    /** @test */
    public function a_user_the_tiered_system_would_never_have_paid_is_not_paid_by_units_either(): void
    {
        // No agency: the same gate HostEarningsService::calculateRegularTarget
        // applies before it pays anybody.
        $host = $this->host(['agency_id' => 0]);
        $this->putTheAppOnTheUnitSystem();

        (new UpdateUserWhenSendGift())->update(5000, $host, 'k-' . uniqid());

        $this->assertNull(UnitTargetCounter::query()->where('user_id', $this->hostId)->first());
    }

    /**
     * A completed unit's payout row records the coin's price its version was split at (coin_rate), the coin's
     * price now for a version typed in dollars - never the old target rate nothing writes any more (here at 412.5 on purpose).
     */
    private function recordedRates(array $policy): array
    {
        $before = DB::table('settings')->where('key', 'agency_target_diamonds_per_usd')->first(['value']);
        DB::table('settings')->updateOrInsert(['key' => 'agency_target_diamonds_per_usd'], ['value' => '412.5']);
        Cache::flush();
        Cache::forever('host_agency', 1);
        $this->app->instance(\App\Contracts\CoinRate::class, new class implements \App\Contracts\CoinRate {
            public function current(): int
            {
                return 2000;
            }
        });

        try {
            $host = $this->host();
            $this->putTheAppOnTheUnitSystem($policy);
            (new UpdateUserWhenSendGift())->update(1000, $host, 'k-' . uniqid());

            return DB::table('unit_target_payouts')->where('user_id', $this->hostId)->pluck('target_rate_diamonds_per_usd')->map(fn ($r) => (float) $r)->all();
        } finally {
            // put back what the class found (it commits)
            $before === null
                ? DB::table('settings')->where('key', 'agency_target_diamonds_per_usd')->delete()
                : DB::table('settings')->where('key', 'agency_target_diamonds_per_usd')->update(['value' => $before->value]);
            Cache::flush();
        }
    }

    /** @test */
    public function a_completed_unit_records_the_coin_price_its_version_was_split_at(): void
    {
        $rates = $this->recordedRates(['coin_rate' => 1000]);

        $this->assertNotEmpty($rates, 'a unit was paid');
        $this->assertSame([1000.0], array_values(array_unique($rates)));
    }

    /** @test */
    public function a_completed_unit_of_a_version_typed_in_dollars_records_the_coin_price_now(): void
    {
        $rates = $this->recordedRates([]);

        $this->assertNotEmpty($rates, 'a unit was paid');
        $this->assertSame([2000.0], array_values(array_unique($rates)), 'not the old target rate (412.5)');
    }

    // ---------------------------------------------------------------- fixture

    private function host(array $overrides = []): User
    {
        $this->agencyId = DB::table('agencies')->insertGetId([
            'name' => 'UNIT-GIFT-' . uniqid(),
            'app_owner_id' => null,
            'type' => 1,
            'status' => 1,
            'is_frozen' => 0,
            'coins' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $host = User::factory()->create(array_merge([
            'agency_id' => $this->agencyId,
            'type_user' => 1,
        ], $overrides));

        $this->hostId = (int) $host->id;

        return $host;
    }

    private function policy(array $extra = []): UnitTargetPolicy
    {
        $now = Carbon::now();

        // the amounts on the version itself: an older percentage-shaped version is priced only while the old target rate is
        // set, which this class does not set (it read whatever an earlier class had left)
        $policy = new UnitTargetPolicy([
            'unit_diamonds' => 1000,
            'unit_amount' => '10.0000',
            'agency_percent' => '10.00',
            'bd_percent' => '5.00',
            'agency_amount' => '1.0000',
            'bd_amount' => '0.5000',
            'effective_from' => $now->copy(),
        ] + $extra);

        $policy->validatedAt = $now;
        $policy->save();

        return $policy;
    }

    private function putTheAppOnTheUnitSystem(array $policy = []): void
    {
        $this->policy($policy);

        UnitTargetSystem::switchTo(UnitTargetSystem::UNIT, null);

        $this->assertSame(UnitTargetSystem::UNIT, UnitTargetSystem::current());
    }
}
