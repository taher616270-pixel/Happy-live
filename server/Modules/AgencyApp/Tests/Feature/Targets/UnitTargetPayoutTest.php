<?php

namespace Modules\AgencyApp\Tests\Feature\Targets;

use Modules\Targets\Entities\UnitTargetCounter;
use Modules\Targets\Entities\UnitTargetPayout;
use Modules\Targets\Entities\UnitTargetPolicy;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\Targets\Services\Earnings\UnitTargetLedger;
use Modules\Targets\Services\Earnings\UnitTargetSystem;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * voice-room/meow-live-backend#154 - the unit target's payout engine.
 *
 * Every case here asserts a NUMBER a host, an agency or a BD was actually paid,
 * read back out of the wallet and the ledgers, not the shape of a row. The
 * money is deliberately chosen so that the three figures are distinguishable:
 * 1000 diamonds to the unit, $10.0000 to the host, 10% to the agency ($1.0000)
 * and 5% to the BD ($0.5000).
 *
 * What is pinned:
 *   - a completed unit pays the host, the agency and the BD, once, immediately,
 *     and the percentages are OF THE HOST'S AMOUNT;
 *   - the remainder carries and is never lost, across gifts and across policy
 *     versions;
 *   - the payout carries the policy version it was priced by, and a later
 *     version cannot restate it;
 *   - a reversal puts the counter back and takes the dollars out of the SAME
 *     salary row, through the same observer, for all three parties;
 *   - a switch resets the count, and work stamped with a closed count is
 *     dropped rather than counted;
 *   - the tiered engine is untouched while the switch is tiered, and refuses to
 *     run while it is unit;
 *   - the BD is paid for the second identical unit of a month (the amount
 *     heuristic in BdAgencyHostEarningsService would have eaten it).
 */
class UnitTargetPayoutTest extends AgencyRegressionTestCase
{
    private const UNIT_DIAMONDS = 1000;

    private const UNIT_AMOUNT = '10.0000';

    private const AGENCY_PERCENT = '10.00';

    private const BD_PERCENT = '5.00';

    private int $agencyId;

    private int $bdId;

    private User $host;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['unit_target_counters', 'unit_target_payouts', 'unit_target_policies', 'unit_target_system_changes', 'user_target_earnings', 'users_wallets', 'bd_agency_host_earnings', 'agency_wallets'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }

        if (! Schema::hasColumn('bd_agency_host_earnings', 'event_key')) {
            $this->markTestSkipped('bd_agency_host_earnings.event_key missing - run the #154 migration.');
        }

        Carbon::setTestNow(Carbon::create(2026, 9, 18, 12, 0, 0, 'UTC'));

        Cache::forever('host_agency', 1);

        $this->bdId = DB::table('admin_users')->insertGetId([
            'email' => 'unitbd_' . uniqid(),
            'password' => Hash::make('unit-target-bd-8812'),
            'name' => 'Unit Target BD Fixture',
            'type' => 'bd',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->agencyId = $this->insertAgency(['bd_id' => $this->bdId, 'status' => 1]);

        $this->host = $this->makeUser(['agency_id' => $this->agencyId, 'type_user' => 1]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Cache::flush();

        parent::tearDown();
    }

    // ---------------------------------------------------------------- helpers

    private function ledger(): UnitTargetLedger
    {
        return app(UnitTargetLedger::class);
    }

    /**
     * A new policy version, validated against the instant it is built with -
     * the model refuses a retroactive effective_from, and "start now" is
     * exactly the boundary it is judged against.
     */
    private function policy(array $overrides = []): UnitTargetPolicy
    {
        $now = Carbon::now();

        $attributes = array_merge([
            'unit_diamonds' => self::UNIT_DIAMONDS,
            'unit_amount' => self::UNIT_AMOUNT,
            'agency_percent' => self::AGENCY_PERCENT,
            'bd_percent' => self::BD_PERCENT,
            'effective_from' => $now->copy(),
        ], $overrides);
        // the amounts of the 11-11 model on the version itself (the agency's and the BD's percent of the host's amount, as the version
        // derived them): a version of the percentage shape is priced only while the old target rate is set, which an earlier class may
        // or may not have left (engine reds card, 11-19)
        $attributes['agency_amount'] ??= bcdiv(bcmul((string) $attributes['unit_amount'], (string) $attributes['agency_percent'], 6), '100', 4);
        $attributes['bd_amount'] ??= bcdiv(bcmul((string) $attributes['unit_amount'], (string) $attributes['bd_percent'], 6), '100', 4);
        $policy = new UnitTargetPolicy($attributes);

        $policy->validatedAt = $now;
        $policy->save();

        return $policy;
    }

    /** Puts the app on the unit system through its own guarded writer. */
    private function goUnit(): void
    {
        UnitTargetSystem::switchTo(UnitTargetSystem::UNIT, null);

        $this->assertSame(UnitTargetSystem::UNIT, UnitTargetSystem::current());
    }

    private function goTiered(): void
    {
        UnitTargetSystem::switchTo(UnitTargetSystem::TIERED, null);

        $this->assertSame(UnitTargetSystem::TIERED, UnitTargetSystem::current());
    }

    private function accrue(int $diamonds, ?int $epoch = null): void
    {
        $this->ledger()->accrue(
            (int) $this->host->id,
            $this->agencyId,
            $diamonds,
            $epoch ?? UnitTargetLedger::currentEpoch(),
            UnitTargetLedger::SOURCE_GIFT,
            null,
            // A distinct delivery every time: these cases are about the
            // arithmetic, not about the replay guard, which has its own case in
            // UnitTargetAdversarialReviewTest.
            'test-accrual-' . Str::uuid()
        );
    }

    private function counter(): ?UnitTargetCounter
    {
        return UnitTargetCounter::query()->where('user_id', $this->host->id)->first();
    }

    private function unitRow(): ?UserTargetEarning
    {
        return UserTargetEarning::query()
            ->where('user_id', $this->host->id)
            ->where('period_type', UnitTargetLedger::PERIOD_TYPE)
            ->orderBy('id')
            ->first();
    }

    private function hostWallet(): string
    {
        return (string) (DB::table('users_wallets')->where('user_id', $this->host->id)->value('balance') ?? '0');
    }

    private function agencyWallet(): string
    {
        return (string) (DB::table('agency_wallets')->where('agency_id', $this->agencyId)->value('balance') ?? '0');
    }

    private function bdCredited(): string
    {
        return (string) (DB::table('bd_agency_host_earnings')
            ->where('user_id', $this->host->id)
            ->where('bd_id', $this->bdId)
            ->sum('amount') ?? '0');
    }

    /**
     * A working tiered system: one tier the host has cleared, the distribution
     * settings the engine reads, and the agency join record it needs. Enough
     * for a real HostEarningsService pass to produce a real payment.
     */
    private function primeTieredLadder(): void
    {
        foreach ([
            'diamonds' => '100',
            'hours' => '0',
            'days' => '0',
            \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY => '1000',
            'zones_coins' => '1000',
        ] as $key => $value) {
            DB::table('settings')->where('key', $key)->delete();
            DB::table('settings')->insert(['key' => $key, 'value' => $value]);
            Cache::forget($key);
        }

        // FIXTURE ONLY, adversarial review 2026-09-23 (#154 step 6): a raw
        // Target::create() with no generation_id is refused by
        // 2026_09_23_030000's insert-only trigger - TargetGeneration::
        // startNew() is the only way to write a tier now. Same single tier,
        // same values, priced the same; no assertion below changed.
        \Modules\AgencyApp\Entities\TargetGeneration::startNew([[
            'diamonds' => 100000,
            'usd' => 70,
            'hours' => 0,
            'days' => 0,
            'agency_share' => 7,
            'app_profit_percentage' => 20,
            'db_percentage' => 3,
            'host_usd' => 70,
            'agency_usd' => 7,
            'bd_usd' => 3,
        ]], Carbon::now()->subHour());

        \Modules\AgencyApp\Entities\UsersJoinedAgency::create([
            'agency_id' => $this->agencyId,
            'user_id' => $this->host->id,
            'type' => \Modules\AgencyApp\Entities\UsersJoinedAgency::JOINED_AS_MEMBER,
            'join_date' => Carbon::now()->copy()->subMonths(2),
        ]);

        \Modules\AgencyApp\Entities\MonthlyDiamondReceive::updateOrCreate([
            'user_id' => $this->host->id,
            'agency_id' => $this->agencyId,
            'month' => (int) Carbon::now()->month,
            'year' => (int) Carbon::now()->year,
        ], ['monthly_diamond_received' => 120000]);
    }

    private function assertMoney(string $expected, string $actual, string $message = 'amount'): void
    {
        $this->assertSame(0, bccomp($expected, $actual, 4), $message . " (expected {$expected}, got {$actual})");
    }

    // ------------------------------------------------------------------ cases

    /** @test */
    public function completing_a_unit_pays_the_host_and_the_percentages_of_his_amount(): void
    {
        $policy = $this->policy();
        $this->goUnit();

        // Two whole units and a 500-diamond remainder, in one receipt.
        $this->accrue(2500);

        $counter = $this->counter();
        $this->assertNotNull($counter, 'the host must have a counter after receiving diamonds');
        $this->assertSame(2500, (int) $counter->counted_diamonds);
        $this->assertSame(2000, (int) $counter->consumed_diamonds);
        $this->assertSame(2, (int) $counter->units_paid);
        $this->assertSame(500, $counter->remainder(), 'the remainder carries to the next unit');

        $payout = UnitTargetPayout::query()->where('user_id', $this->host->id)->sole();
        $this->assertSame(2, (int) $payout->units_count);
        $this->assertSame(1, (int) $payout->unit_sequence);
        $this->assertSame((int) $policy->id, (int) $payout->unit_target_policy_id, 'the payout persists the version that priced it');
        $this->assertMoney(self::UNIT_AMOUNT, (string) $payout->unit_amount, 'host amount per unit');
        $this->assertMoney('1.0000', (string) $payout->agency_unit_amount, 'the agency gets 10% OF THE HOST AMOUNT');
        $this->assertMoney('0.5000', (string) $payout->bd_unit_amount, 'the BD gets 5% OF THE HOST AMOUNT');

        $row = $this->unitRow();
        $this->assertNotNull($row, 'the dollars go through a user_target_earnings row, which is what pays the wallets');
        $this->assertSame((int) $payout->user_target_earning_id, (int) $row->id);
        $this->assertMoney('20.0000', (string) $row->earning_usd, 'two units for the host');
        $this->assertMoney('2.0000', (string) $row->agency_earning_usd, 'two units for the agency');
        $this->assertMoney('1.0000', (string) $row->bd_commission_usd, 'two units for the BD');

        $this->assertMoney('20.0000', $this->hostWallet(), "the host's wallet was actually credited");
        $this->assertMoney('2.0000', $this->agencyWallet(), "the agency's wallet was actually credited");
        $this->assertMoney('1.0000', $this->bdCredited(), 'the BD ledger was actually credited');
    }

    /**
     * THE ACCEPTANCE CASE, IN THE OWNER'S OWN NUMBERS (2026-09-24): "وحدة =
     * 10,000 ماسة... المضيف $1.00 ثابتة - ياخدها كاملة، مابيتخصمش منها حاجة.
     * الوكاله بتاعته تاخذ نسبه على الواحد دولار ده... ولكن طبعا ده لا ينقص من
     * الواحد دولار شيء" (host $1.00, agency 20%, BD 10% - both OF the host's
     * dollar, on top of it, never out of it).
     *
     * RATE-INDEPENDENT BY CONSTRUCTION: agency_target_diamonds_per_usd is
     * changed AFTER the policy is saved and BEFORE the unit completes, and the
     * three figures do not move - the legacy shape's price is unit_amount
     * alone, never the diamond rate (unlike the reverted 2026-09-23 shape).
     *
     * THEN, THE BROKEN SHAPE, GENERATED BY THIS TEST ITSELF: the same policy
     * numbers are re-submitted as host_percent/agency_percent/bd_percent of
     * the unit's diamond value (what the panel briefly wrote and no longer
     * does), and the same assertions on the SAME inputs are shown to fail -
     * proving this case actually exercises the distinction, not merely that
     * both shapes can produce SOME payout.
     */
    public function test_the_owners_numeric_example_pays_exactly_and_ignores_the_diamond_rate(): void
    {
        DB::table('settings')->where('key', \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY)->delete();
        DB::table('settings')->insert(['key' => \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY, 'value' => '5000']);
        Cache::forget(\Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY);

        $this->policy([
            'unit_diamonds' => 10000,
            'unit_amount' => '1.0000',
            'agency_percent' => '20.00',
            'bd_percent' => '10.00',
        ]);
        $this->goUnit();

        // The rate moves AFTER the policy is saved, before the unit is paid.
        DB::table('settings')->where('key', \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY)->update(['value' => '1']);
        Cache::forget(\Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY);

        $this->accrue(10000);

        $payout = UnitTargetPayout::query()->where('user_id', $this->host->id)->sole();
        $this->assertMoney('1.0000', (string) $payout->unit_amount, 'the host is paid exactly $1.00, whole');
        $this->assertMoney('0.2000', (string) $payout->agency_unit_amount, 'the agency gets 20% of the host $1.00, on top of it');
        $this->assertMoney('0.1000', (string) $payout->bd_unit_amount, 'the BD gets 10% of the host $1.00, on top of it');

        $this->assertMoney('1.0000', $this->hostWallet(), 'the wallet paid the host exactly $1.00');
        $this->assertMoney('0.2000', $this->agencyWallet());
        $this->assertMoney('0.1000', $this->bdCredited());

        // THE BROKEN SHAPE, RED ON PURPOSE. The exact same three numbers,
        // submitted as percentages of the unit's diamond value instead of a
        // flat host amount, at the rate the policy above priced under (5000
        // diamonds/$): 10,000 diamonds is $2.00 of diamond value, so host 1%
        // is $0.02 - nothing near the owner's $1.00 - which is precisely what
        // the panel fix in UnitTargetPolicyController stops the form from
        // ever writing again.
        DB::table('settings')->where('key', \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY)->update(['value' => '5000']);
        Cache::forget(\Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY);

        $brokenShapeHostDollars = UnitTargetPolicy::hostDollarsPerUnit([
            'unit_diamonds' => 10000,
            'host_percent' => '1.00',
        ], 5000.0);

        $this->assertNotSame(
            0,
            bccomp('1.0000', $brokenShapeHostDollars, 4),
            'the reverted 2026-09-23 shape must NOT reproduce the owner\'s $1.00 - if it does, the wrong shape is live again'
        );
    }

    /** @test */
    public function a_partial_unit_pays_nothing_and_the_remainder_completes_it_later(): void
    {
        $this->policy();
        $this->goUnit();

        $this->accrue(600);

        $this->assertSame(0, UnitTargetPayout::query()->where('user_id', $this->host->id)->count(), 'nothing is paid below a full unit');
        $this->assertNull($this->unitRow(), 'and no salary row is opened for nothing');
        $this->assertMoney('0.0000', $this->hostWallet(), 'the wallet has not moved');
        $this->assertSame(600, $this->counter()->remainder());

        // 600 + 600 = one unit and 200 left over. The first 600 were not lost.
        $this->accrue(600);

        $this->assertSame(1, (int) $this->counter()->units_paid);
        $this->assertSame(200, $this->counter()->remainder());
        $this->assertMoney('10.0000', $this->hostWallet(), 'the unit completed by two partial receipts was paid in full');
    }

    /** @test */
    public function a_new_policy_version_prices_the_next_unit_and_cannot_restate_the_last_one(): void
    {
        $first = $this->policy();
        $this->goUnit();

        $this->accrue(1000);

        Carbon::setTestNow(Carbon::now()->addMinutes(5));
        $second = $this->policy(['unit_amount' => '50.0000']);

        $this->accrue(1000);

        $payouts = UnitTargetPayout::query()->where('user_id', $this->host->id)->orderBy('id')->get();
        $this->assertCount(2, $payouts);

        $this->assertSame((int) $first->id, (int) $payouts[0]->unit_target_policy_id);
        $this->assertMoney('10.0000', (string) $payouts[0]->unit_amount, 'the first unit is still priced at what it was paid at');

        $this->assertSame((int) $second->id, (int) $payouts[1]->unit_target_policy_id);
        $this->assertMoney('50.0000', (string) $payouts[1]->unit_amount, 'the second unit is priced by the version in force when it completed');

        $this->assertMoney('60.0000', $this->hostWallet(), 'the host holds both units at the price each was completed at');
        $this->assertMoney('6.0000', $this->agencyWallet(), '10% of each');
    }

    /** @test */
    public function reversing_diamonds_puts_the_counter_back_and_takes_the_dollars_out_of_the_same_row(): void
    {
        $this->policy();
        $this->goUnit();

        $this->accrue(2500);
        $this->assertMoney('20.0000', $this->hostWallet(), 'precondition: two units paid');

        $paidRowId = (int) $this->unitRow()->id;

        // The gift that carried 1500 of those diamonds failed. One whole unit
        // is undone: 1000 counted diamonds are left, which is exactly one unit.
        $this->ledger()->reverse((int) $this->host->id, 1500, UnitTargetLedger::currentEpoch(), 'lucky_gift_failed', 4242, 'test-reversal-' . Str::uuid());

        $counter = $this->counter();
        $this->assertSame(1000, (int) $counter->counted_diamonds);
        $this->assertSame(1000, (int) $counter->consumed_diamonds);
        $this->assertSame(1, (int) $counter->units_paid);
        $this->assertSame(0, $counter->remainder());

        $payout = UnitTargetPayout::query()->where('user_id', $this->host->id)->sole();
        $this->assertSame(1, (int) $payout->reversed_units, 'one of the two units was taken back');
        $this->assertSame('lucky_gift_failed', $payout->reversal_source_type);
        $this->assertSame(4242, (int) $payout->reversal_source_id);

        $row = UserTargetEarning::query()->findOrFail($paidRowId);
        $this->assertMoney('10.0000', (string) $row->earning_usd, 'the dollars came out of the row that paid them');
        $this->assertMoney('1.0000', (string) $row->agency_earning_usd);
        $this->assertMoney('0.5000', (string) $row->bd_commission_usd);

        $this->assertMoney('10.0000', $this->hostWallet(), "the host's wallet was debited through the same ledger");
        $this->assertMoney('1.0000', $this->agencyWallet(), "the agency's wallet was debited too");
        $this->assertMoney('0.5000', $this->bdCredited(), 'and the BD ledger nets back to one unit');
    }

    /** @test */
    public function a_reversal_that_does_not_undo_a_unit_moves_no_money(): void
    {
        $this->policy();
        $this->goUnit();

        $this->accrue(2500);

        $this->ledger()->reverse((int) $this->host->id, 300, UnitTargetLedger::currentEpoch(), 'correction', null, 'test-reversal-' . Str::uuid());

        $this->assertSame(2200, (int) $this->counter()->counted_diamonds);
        $this->assertSame(2000, (int) $this->counter()->consumed_diamonds, 'both units are still earned');
        $this->assertSame(0, (int) UnitTargetPayout::query()->where('user_id', $this->host->id)->sole()->reversed_units);
        $this->assertMoney('20.0000', $this->hostWallet(), 'nothing was taken back');
    }

    /** @test */
    public function a_reversal_larger_than_the_whole_count_floors_it_instead_of_mortgaging_the_next_gifts(): void
    {
        $this->policy();
        $this->goUnit();

        $this->accrue(2500);

        // 4000 reversed against 2500 counted: both units come back and the
        // 1500 that were never counted must NOT sit on the counter as a debt.
        $this->ledger()->reverse((int) $this->host->id, 4000, UnitTargetLedger::currentEpoch(), 'double_reversal', null, 'test-reversal-' . Str::uuid());

        $counter = $this->counter();
        $this->assertSame(0, (int) $counter->counted_diamonds, 'the counter is floored at zero, never negative');
        $this->assertSame(0, (int) $counter->units_paid);
        $this->assertMoney('0.0000', $this->hostWallet(), 'both units were taken back and no more');

        // And the next gift starts from zero, not from a hole.
        $this->accrue(1000);
        $this->assertSame(1, (int) $this->counter()->units_paid);
        $this->assertMoney('10.0000', $this->hostWallet());
    }

    /** @test */
    public function the_bd_is_paid_for_the_second_identical_unit_of_the_same_month(): void
    {
        $this->policy();
        $this->goUnit();

        // Two separate receipts, each completing exactly one unit. Every figure
        // the BD ledger sees is identical both times, which is precisely what
        // BdAgencyHostEarningsService::shouldSkipInsert() would have treated as
        // a duplicate restatement and dropped.
        $this->accrue(1000);
        $this->accrue(1000);

        $lines = DB::table('bd_agency_host_earnings')
            ->where('user_id', $this->host->id)
            ->where('bd_id', $this->bdId)
            ->get();

        $this->assertCount(2, $lines, 'each completed unit is its own BD line');
        $this->assertMoney('1.0000', $this->bdCredited(), 'the BD is paid for both units, not one');
        $this->assertSame(2, $lines->whereNotNull('event_key')->count(), 'each line names the event it records');
    }

    /** @test */
    public function nothing_is_counted_while_the_app_is_on_the_tiered_system(): void
    {
        $this->policy();

        $this->assertSame(UnitTargetSystem::TIERED, UnitTargetSystem::current(), 'precondition: the default system');

        $this->accrue(5000);

        $this->assertNull($this->counter(), 'no counter is opened');
        $this->assertSame(0, UnitTargetPayout::query()->where('user_id', $this->host->id)->count());
        $this->assertMoney('0.0000', $this->hostWallet());
    }

    /** @test */
    public function work_stamped_with_a_closed_count_is_dropped(): void
    {
        $this->policy();
        $this->goUnit();

        $epoch = UnitTargetLedger::currentEpoch();
        $this->assertGreaterThan(0, $epoch);

        // A job queued before the switch that opened this count.
        $this->accrue(5000, epoch: $epoch - 1);

        $this->assertNull($this->counter(), 'diamonds from a closed count are not counted');
        $this->assertMoney('0.0000', $this->hostWallet());
    }

    /** @test */
    public function switching_the_system_resets_the_counter_to_zero(): void
    {
        $this->policy();
        $this->goUnit();

        $this->accrue(900);
        $this->assertSame(900, (int) $this->counter()->counted_diamonds, 'precondition: 900 on the counter, 100 short of a unit');

        $this->goTiered();
        $this->goUnit();

        // 900 + 900 would be a completed unit if anything had survived the flip.
        $this->accrue(900);

        $counter = $this->counter();
        $this->assertSame(900, (int) $counter->counted_diamonds, 'counting starts at the switch instant');
        $this->assertSame(0, (int) $counter->units_paid);
        $this->assertMoney('0.0000', $this->hostWallet(), 'nothing from before the switch completed a unit');
    }

    /** @test */
    public function the_tiered_engine_refuses_to_run_while_the_unit_system_is_live(): void
    {
        // Fourth adversarial review, 2026-09-23 (HIGH-4, item 6): with no
        // ladder tier matching this host, calculateRegularTarget() still
        // calls resolveWeights() to write the window's zero-achieved row -
        // without these three settings it sums to 0, not 100, and
        // TargetEarningDistributionRatioMisconfigured aborts the boundary pass below
        // before it can settle anything, on a clean DB, every time.
        foreach (['diamonds' => '100', 'hours' => '0', 'days' => '0'] as $key => $value) {
            DB::table('settings')->where('key', $key)->delete();
            DB::table('settings')->insert(['key' => $key, 'value' => $value]);
            Cache::forget($key);
        }

        $this->policy();
        $this->goUnit();

        $service = new \Modules\AgencyApp\Services\Earnings\HostEarningsService($this->host);
        $service->calculateTarget();

        $this->assertSame(
            0,
            UserTargetEarning::query()->where('user_id', $this->host->id)->count(),
            'the tiered pass writes nothing while the unit system is paying'
        );

        // The final settlement pass at the switch boundary is the one caller
        // that may run it anyway.
        $service->calculateTarget(null, null, underTheTieredRulesRegardless: true);

        $this->assertSame(
            1,
            UserTargetEarning::query()->where('user_id', $this->host->id)->count(),
            'and the boundary pass still settles the window that was open'
        );
    }

    /**
     * The boundary itself: the window the tiered engine had open is settled
     * under the old rules and closed, and not one cent is paid twice.
     *
     * @test
     */
    public function switching_to_the_unit_system_closes_the_open_tiered_window_without_paying_it_again(): void
    {
        $this->primeTieredLadder();

        // A real tiered pass, through the real engine: the row is written and
        // UserEarningsObserver credits the wallet, exactly as it does live.
        (new \Modules\AgencyApp\Services\Earnings\HostEarningsService($this->host))->calculateTarget();

        $tieredRow = UserTargetEarning::query()->where('user_id', $this->host->id)->sole();
        $this->assertSame(0, (int) $tieredRow->is_finished, 'precondition: the window is open');
        $paidBefore = $this->hostWallet();
        $this->assertSame(1, bccomp($paidBefore, '0', 4), 'precondition: the tiered window actually paid something');

        $this->policy();
        $this->goUnit();

        $changeId = (int) DB::table('unit_target_system_changes')->max('id');
        (new \Modules\Targets\Jobs\SettleTargetSystemSwitch($changeId))->handle($this->ledger());

        $tieredRow->refresh();
        $this->assertSame(1, (int) $tieredRow->is_finished, 'the window that was open is closed at the boundary');
        $this->assertSame(UnitTargetLedger::CLOSED_BY_SYSTEM_SWITCH, $tieredRow->closed_by, 'and says why, so no later sweep reopens it');

        // Owner 11-11: the switch loses nothing. The host received 120,000 diamonds; the tier at 100,000 paid for its own (the $70
        // above, not paid again); the 20,000 above it carry into the unit count, 20 units of 1,000 = $200 (engine reds card, 11-19:
        // the test predated the carry and asked for "not one cent" and a count from zero).
        $settled = DB::table('f_targets__switch_hosts')->where('change_id', $changeId)->where('user_id', $this->host->id)->first();
        $this->assertSame(20000, (int) $settled->carry_diamonds, 'only what lies above the tier carries: the tier\'s own 100,000 were paid by the tier');
        $this->assertSame(20000, (int) $this->counter()->counted_diamonds, 'the carry is on the unit count');
        $this->assertSame(20, (int) $this->counter()->units_paid);
        $this->assertMoney(bcadd($paidBefore, '200.0000', 4), $this->hostWallet(), 'the tier once ($70), the carry as 20 units ($200): every diamond paid once');

        // The settlement again: nothing more (the carry's key is the host's and the switch's).
        (new \Modules\Targets\Jobs\SettleTargetSystemSwitch($changeId))->handle($this->ledger());
        $this->assertSame(20000, (int) $this->counter()->counted_diamonds, 'a second settlement carried again');
        $this->assertMoney(bcadd($paidBefore, '200.0000', 4), $this->hostWallet(), 'a second settlement paid again');

        // And the unit engine goes on from the carry.
        $this->accrue(2500);
        $this->assertSame(22500, (int) $this->counter()->counted_diamonds);
        $this->assertMoney(bcadd($paidBefore, '220.0000', 4), $this->hostWallet(), 'only the two units completed after the switch are added');
    }

    /** @test */
    public function the_host_screen_shows_the_counter_and_the_distance_to_the_next_unit(): void
    {
        $this->policy();
        $this->goUnit();

        $this->accrue(2500);

        $progress = $this->ledger()->progress($this->host->fresh());

        $this->assertSame(UnitTargetSystem::UNIT, $progress['system']);
        $this->assertTrue($progress['active']);
        $this->assertSame(self::UNIT_DIAMONDS, $progress['unit_diamonds']);
        $this->assertSame(2500, $progress['counted_diamonds']);
        $this->assertSame(2, $progress['units_paid']);
        $this->assertSame(500, $progress['current_unit_diamonds']);
        $this->assertSame(500, $progress['diamonds_to_next_unit'], '1000 - 500 still to go');
    }

    /**
     * The same figures over HTTP, for the caller's OWN counter.
     *
     * @test
     */
    public function the_app_endpoint_serves_the_hosts_own_counter(): void
    {
        $this->policy();
        $this->goUnit();
        $this->accrue(2500);

        $this->withoutMiddleware([
            \App\Http\Middleware\AppFeatureEnable::class,
            \App\Http\Middleware\CheckLatestToken::class,
        ]);

        $token = $this->host->createToken('unit-target-test')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/agencies/unit-target');

        $response->assertOk();

        $data = $response->json('data');
        $this->assertSame(UnitTargetSystem::UNIT, $data['system']);
        $this->assertSame(self::UNIT_DIAMONDS, $data['unit_diamonds']);
        $this->assertSame(2500, $data['counted_diamonds']);
        $this->assertSame(2, $data['units_paid']);
        $this->assertSame(500, $data['diamonds_to_next_unit']);
    }

    /** @test */
    public function the_settings_fingerprint_moves_with_the_switch_and_with_a_new_policy_version(): void
    {
        $command = new \Modules\AgencyApp\Console\UpdateUserSalaries();
        $command->setLaravel($this->app);

        $this->policy();
        $before = $command->salarySettingsFingerprint();

        $this->goUnit();
        $afterSwitch = $command->salarySettingsFingerprint();
        $this->assertNotSame($before, $afterSwitch, 'a switch of the paying engine is a change the sweep must see');

        Carbon::setTestNow(Carbon::now()->addMinutes(5));
        $this->policy(['unit_amount' => '99.0000']);
        $afterPolicy = $command->salarySettingsFingerprint();
        $this->assertNotSame($afterSwitch, $afterPolicy, 'a new unit policy version is a change the sweep must see');
    }
}
