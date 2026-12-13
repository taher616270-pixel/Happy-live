<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use App\Helpers\Common;
use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\AgencyApp\Entities\TargetGeneration;
use Modules\Targets\Entities\UnitTargetPayout;
use Modules\Targets\Entities\UnitTargetPolicy;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;
use Modules\Targets\Services\Earnings\UnitTargetLedger;
use Modules\Targets\Services\Earnings\UnitTargetSystem;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * voice-room/meow-live-backend#154 step 4 - unifying HostEarningsService's and
 * UnitTargetLedger's two definitions of "percentage" (owner, 2026-09-23).
 *
 * THE BUG, MEASURED. Both engines used to split 100,000 diamonds at a rate of
 * 1000 diamonds/USD ($100 of value) with "the host gets 50%, the agency gets
 * 30%" typed identically into both screens:
 *   - the tiered engine (targets.usd/agency_share) paid the agency 30% OF THE
 *     $100 DIAMOND VALUE = $30.00;
 *   - the unit engine (unit_amount/agency_percent) paid the agency 30% OF THE
 *     HOST'S OWN $50 = $15.00.
 * Same two numbers typed in, same diamonds, same rate, two different amounts
 * paid to the agency - a base mismatch, not a rounding difference. This class
 * pins that divergence on the legacy shape (still live for backward
 * compatibility, see UnitTargetPolicy's class docblock) and then pins that a
 * NEW-shape policy, given the SAME percentages, now agrees with the tiered
 * engine to the cent - including a fourth share the legacy shape never had at
 * all: the app's.
 */
class UnifiedPercentageFormulaTest extends AgencyRegressionTestCase
{

    private const DIAMONDS = 100000;

    private const RATE = 1000; // -> $100.00 diamond value at this size.

    private int $agencyId;

    private User $host;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'targets', 'user_target_earnings', 'user_target', 'monthly_diamond_receives', 'settings',
            'unit_target_counters', 'unit_target_payouts', 'unit_target_policies', 'unit_target_system_changes',
        ] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in meow_qa_test.");
            }
        }

        if (! Schema::hasColumn('unit_target_policies', 'host_percent')) {
            $this->markTestSkipped('unit_target_policies.host_percent missing - run the step-4 migration.');
        }

        Carbon::setTestNow(Carbon::create(2026, 9, 23, 12, 0, 0, 'UTC'));

        // No purge needed: Target::currentLadder() only ever reads the LATEST
        // generation (voice-room/meow-live-backend#154 step 3), so a fresh
        // TargetGeneration::startNew() call in this test automatically
        // supersedes whatever an earlier test left behind - and `targets`
        // is DELETE-blocked by trigger now anyway.
        DB::table('settings')->whereIn('key', ['agency_target_diamonds_per_usd', 'zones_coins', 'diamonds', 'hours', 'days'])->delete();
        Cache::flush();

        $this->setSetting('diamonds', '100');
        $this->setSetting('hours', '0');
        $this->setSetting('days', '0');
        $this->setSetting(\Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY, (string) self::RATE);

        $this->agencyId = $this->insertAgency();
        $this->host = $this->makeUser(['agency_id' => $this->agencyId, 'type_user' => 1, 'monthly_days' => 0]);

        UsersJoinedAgency::create([
            'agency_id' => $this->agencyId,
            'user_id' => $this->host->id,
            'type' => UsersJoinedAgency::JOINED_AS_MEMBER,
            'join_date' => Carbon::now()->copy()->subMonth(),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Cache::flush();
        parent::tearDown();
    }

    private function setSetting(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget($key);
    }

    private function assertMoney(string $expected, string $actual, string $message = 'amount'): void
    {
        $this->assertSame(0, bccomp($expected, $actual, 4), $message . " (expected {$expected}, got {$actual})");
    }

    /** The tiered engine's own answer for the exact same diamonds/rate/percentages. */
    private function tieredSalary(): UserTargetEarning
    {
        // TargetGeneration::startNew(), not Target::create(): a tier row can
        // never be inserted without a generation any more (voice-room/
        // meow-live-backend#154 step 3, 1609efc3's BEFORE INSERT trigger), and
        // RegularTarget::getTarget() only ever reads Target::currentLadder().
        TargetGeneration::startNew([[
            'diamonds' => self::DIAMONDS,
            'usd' => 50,
            'agency_share' => 30,
            'db_percentage' => 10,
            'hours' => 0,
            'days' => 0,
        ]], Carbon::create(2020, 1, 1));

        MonthlyDiamondReceive::create([
            'user_id' => $this->host->id,
            'agency_id' => $this->agencyId,
            'month' => (int) now()->month,
            'year' => (int) now()->year,
            'monthly_diamond_received' => self::DIAMONDS,
        ]);

        (new HostEarningsService($this->host, month: (int) now()->month, year: (int) now()->year))
            ->calculateTarget();

        return UserTargetEarning::query()
            ->where('user_id', $this->host->id)
            ->where('user_agency_id', $this->agencyId)
            ->where('month', (int) now()->month)
            ->where('year', (int) now()->year)
            ->firstOrFail();
    }

    private function legacyPolicy(): UnitTargetPolicy
    {
        $now = Carbon::now();
        $policy = new UnitTargetPolicy([
            'unit_diamonds' => self::DIAMONDS,
            // The host's tiered amount ($50) restated as the legacy shape's
            // flat dollar figure, so both engines start from the same host
            // payout and only the AGENCY'S base differs.
            'unit_amount' => '50.0000',
            'agency_percent' => '30.00',
            'bd_percent' => '10.00',
            'effective_from' => $now->copy(),
        ]);
        $policy->validatedAt = $now;
        $policy->save();

        return $policy;
    }

    private function newShapePolicy(): UnitTargetPolicy
    {
        $now = Carbon::now();
        $policy = new UnitTargetPolicy([
            'unit_diamonds' => self::DIAMONDS,
            'host_percent' => '50.00',
            'agency_percent' => '30.00',
            'bd_percent' => '10.00',
            'effective_from' => $now->copy(),
        ]);
        $policy->validatedAt = $now;
        $policy->save();

        return $policy;
    }

    /**
     * @param bool $bypassShapeGate UnitTargetSystem::switchTo() now refuses to
     *        put a host_percent policy in force at all (owner, 2026-09-24 -
     *        it cannot price a unit correctly, see the class's own docblock
     *        and UnitTargetSystem::switchTo()'s). This class's GREEN case
     *        still needs the pricing FORMULA itself proven correct for a row
     *        already saved this way (insert-only: it must keep reading back
     *        consistently even though nothing writes it any longer) - so it
     *        flips the setting the same way switchTo() does, minus the
     *        refusal that exists only to stop an OPERATOR from choosing this
     *        shape today, not to stop the engine from pricing a historical
     *        row.
     */
    private function accrueOneUnit(bool $bypassShapeGate = false): void
    {
        if ($bypassShapeGate) {
            \App\Helpers\Common::withGuardedKeyWrite(
                fn () => \App\Models\Setting::updateOrCreate(
                    ['key' => UnitTargetSystem::SETTING_KEY],
                    ['value' => UnitTargetSystem::UNIT]
                )
            );
            \Illuminate\Support\Facades\Cache::forget(UnitTargetSystem::SETTING_KEY);
            \Illuminate\Support\Facades\Cache::forget(\App\Helpers\Common::settingCacheKey(UnitTargetSystem::SETTING_KEY));
        } else {
            UnitTargetSystem::switchTo(UnitTargetSystem::UNIT, null);
        }

        app(UnitTargetLedger::class)->accrue(
            (int) $this->host->id,
            $this->agencyId,
            self::DIAMONDS,
            UnitTargetLedger::currentEpoch(),
            UnitTargetLedger::SOURCE_GIFT,
            null,
            'unified-formula-test-' . Str::uuid()
        );
    }

    /**
     * THE RED CASE: proves the two engines disagreed, to the cent, on the
     * exact numbers the owner used as his own example.
     */
    public function test_the_two_engines_disagreed_on_the_agencys_share_of_identical_inputs(): void
    {
        $tiered = $this->tieredSalary();
        $this->assertMoney('50.0000', (string) $tiered->earning_usd, 'host: 50% of the $100 diamond value');
        $this->assertMoney('30.0000', (string) $tiered->agency_earning_usd, 'agency: 30% of the $100 diamond value');

        $this->legacyPolicy();
        $this->accrueOneUnit();

        $payout = UnitTargetPayout::query()->where('user_id', $this->host->id)->sole();
        $this->assertMoney('50.0000', (string) $payout->unit_amount, 'host: same $50, by construction of this fixture');
        $this->assertMoney(
            '15.0000',
            (string) $payout->agency_unit_amount,
            'THE BUG: the legacy shape pays the agency 30% OF THE HOST\'S $50 ($15.00), '
            . 'not 30% of the $100 diamond value ($30.00) the tiered engine just paid for the identical inputs.'
        );

        // The $30.00 vs $15.00 divergence, spelled out as a comparison.
        $this->assertNotSame(
            (string) $tiered->agency_earning_usd,
            (string) $payout->agency_unit_amount,
            'same 30%, same diamonds, same rate, two different dollar amounts to the agency - the bug this class documents.'
        );

        // And the fourth share never existed at all under the legacy shape.
        $this->assertMoney('0.0000', (string) ($payout->app_unit_amount ?? '0'), 'the legacy shape has no app share, by design (see UnitTargetPolicy).');
    }

    /**
     * THE GREEN CASE: the same percentages, on a NEW-shape policy, now agree
     * with the tiered engine to the cent - host, agency, BD and the
     * previously-missing app share.
     */
    public function test_the_new_shape_agrees_with_the_tiered_engine_to_the_cent(): void
    {
        $tiered = $this->tieredSalary();

        $this->newShapePolicy();
        // the coin's price, apart from the old target rate the amounts were derived at
        $this->app->instance(\App\Contracts\CoinRate::class, new class implements \App\Contracts\CoinRate {
            public function current(): int
            {
                return 7777;
            }
        });
        $this->accrueOneUnit(bypassShapeGate: true);

        $payout = UnitTargetPayout::query()->where('user_id', $this->host->id)->sole();

        $this->assertMoney((string) $tiered->earning_usd, (string) $payout->unit_amount, 'host');
        $this->assertMoney((string) $tiered->agency_earning_usd, (string) $payout->agency_unit_amount, 'agency - the $30.00 the legacy shape got wrong');
        $this->assertMoney((string) $tiered->bd_commission_usd, (string) $payout->bd_unit_amount, 'BD');
        $this->assertMoney(
            (string) $tiered->app_profit,
            (string) $payout->app_unit_amount,
            'app - paid nothing under every unit ever completed before this fix (a client: $0.00 on its payouts)'
        );

        // The payout records a rate (the legacy shape recorded none): the coin's price - its version's coin_rate, or, for a version
        // split at no coin price as this one, the coin's price now (Adam's P3 11-18), never the old target rate nothing writes any more.
        $this->assertMoney('7777', (string) $payout->target_rate_diamonds_per_usd, 'a version with no coin price records the coin\'s price now');

        $unitRow = UserTargetEarning::query()
            ->where('user_id', $this->host->id)
            ->where('period_type', UnitTargetLedger::PERIOD_TYPE)
            ->firstOrFail();
        // owner 2026-11-11: no app share in the pricing model (the app's margin lives in the exchange rate); the column reads 0 for every new unit
        $this->assertMoney('0.0000', (string) $unitRow->app_profit, 'no app share reaches user_target_earnings.app_profit under the amounts model');
    }
}
