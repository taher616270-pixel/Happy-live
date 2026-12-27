<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use App\Helpers\Common;
use Modules\AgencyApp\Entities\TargetGeneration;
use Modules\Targets\Entities\UnitTargetPolicy;
use App\Models\User;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Modules\Targets\Services\Earnings\UnitTargetLedger;
use Modules\Targets\Services\Earnings\UnitTargetSystem;
use Modules\AgencyApp\Support\TargetPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The host-center report (POST /api/agencies/host-reports) under the unit
 * target system: the card the app shows instead of the tier ladder.
 *
 * ADDITIVE ONLY. Old app builds stay on clients for weeks, so every field the
 * report already shipped keeps its name, position and value; the unit card is
 * carried by two keys appended AFTER them - `target_system` and `unit_target`.
 *
 *   diamonds  the diamonds the unit counter counted in the window
 *             (unit_target_diamond_offsets, dated by the gift)
 *   units /   the units completed in the window, net of reversals
 *   dollars   (unit_target_payouts, dated by completion)
 *
 * The fixtures are shaped like a client on 2026-09-24, the first client on units:
 * an EMPTY tier ladder, and user_target rows pointing at a tier that no longer
 * exists. The reference figures are that client's own, measured read-only that day.
 */
class AgencyHostCenterUnitStatsTest extends AgencyRegressionTestCase
{
    /** The report's keys before the unit card, in the order they ship. */
    public const LEGACY_KEYS = [
        'user_salary', 'request_leave_agency', 'host_can_leave_agency',
        'leave_window', 'withdraw_window', 'min_withdraw_shipping', 'diamonds',
        'live_minutes', 'active_days', 'current_target', 'is_current_achieved',
        'next_target', 'achieved_diamonds', 'target_period', 'period_start',
        'period_end', 'window_diamonds', 'window_live_minutes', 'window_salary',
        'window_cut_amount', 'percentage_achieved', 'daly_reports',
    ];

    /** @var array<int, string> */
    private array $tokens = [];

    private int $sequence = 1;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'agency_join_requests', 'user_target_earnings', 'user_target', 'settings',
            'users_joined_agencies', 'unit_target_payouts', 'unit_target_policies',
            'unit_target_diamond_offsets', 'unit_target_system_changes', 'target_generations',
        ] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the QA schema.");
            }
        }

        Carbon::setTestNow(Carbon::parse('2026-09-24 14:54:19', 'UTC'));
        Cache::forever('host_agency', 1);

        $this->setSetting('timezone', 'UTC');
        $this->setSetting(\Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY, '1000');
        $this->setSetting('hours_days', '2');
        $this->setSetting('diamonds', '100');
        $this->setSetting('hours', '0');
        $this->setSetting('days', '0');
        $this->setSetting(AgencyTargetPeriod::SETTING_KEY, TargetPeriod::MONTHLY);

        // the client's ladder: nothing in force. A new, empty generation supersedes
        // whatever an earlier test left behind (targets is DELETE-blocked).
        TargetGeneration::startNew([], Carbon::now()->subDays(10));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Cache::flush();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ helpers

    private function setSetting(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => $key],
            ['value' => $value, 'created_at' => now(), 'updated_at' => now()]
        );
        Common::forgetSettingCaches($key);
    }

    private function policy(array $overrides = []): UnitTargetPolicy
    {
        $now = Carbon::now();

        $policy = new UnitTargetPolicy(array_merge([
            'unit_diamonds' => 6667,
            'unit_amount' => '1.0000',
            'agency_percent' => '7.20',
            'bd_percent' => '2.50',
            'effective_from' => $now->copy(),
        ], $overrides));
        $policy->validatedAt = $now;
        $policy->save();

        return $policy;
    }

    /** the client's switch: a legacy $1.00 policy, then the guarded writer. */
    private function goUnit(array $policy = []): UnitTargetPolicy
    {
        $row = $this->policy($policy);
        UnitTargetSystem::switchTo(UnitTargetSystem::UNIT, null);
        $this->assertSame(UnitTargetSystem::UNIT, UnitTargetSystem::current());

        return $row;
    }

    private function seedHost(int $agencyId, int $typeUser = 1): User
    {
        $host = User::factory()->create(['agency_id' => $agencyId, 'type_user' => $typeUser, 'monthly_days' => 0]);

        DB::table('agency_join_requests')->insert([
            'user_id' => $host->id, 'agency_id' => $agencyId, 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('users_joined_agencies')->insert([
            'agency_id' => $agencyId, 'user_id' => $host->id, 'type' => 1,
            'join_date' => Carbon::now()->startOfMonth(),
            'created_at' => Carbon::now()->startOfMonth(),
            'updated_at' => Carbon::now()->startOfMonth(),
        ]);

        return $host->fresh();
    }

    /**
     * the client's user_target shape: the month's row from before the switch,
     * pointing at a tier id the ladder no longer has.
     */
    private function seedStaleTierRow(User $host, int $agencyId, float $diamonds, float $obtain): void
    {
        DB::table('user_target')->insert([
            'user_id' => $host->id,
            'agency_id' => $agencyId,
            'target_id' => 4000000000,
            'target_diamonds' => $diamonds,
            'target_usd' => 70,
            'user_obtain' => $obtain,
            'add_month' => (int) now()->month,
            'add_year' => (int) now()->year,
            'period_type' => TargetPeriod::MONTHLY,
            'period_start' => now()->startOfMonth()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function offset(User $host, int $agencyId, string $day, int $diamonds): void
    {
        DB::table('unit_target_diamond_offsets')->insert([
            'user_id' => $host->id, 'agency_id' => $agencyId, 'offset_date' => $day,
            'diamonds' => $diamonds, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function payout(User $host, int $agencyId, string $at, int $units, int $policyId, string $amount = '1.0000', int $unitDiamonds = 6667, int $reversed = 0): void
    {
        DB::table('unit_target_payouts')->insert([
            'user_id' => $host->id,
            'agency_id' => $agencyId,
            'epoch' => 1,
            'unit_sequence' => $this->sequence,
            'units_count' => $units,
            'reversed_units' => $reversed,
            'unit_target_policy_id' => $policyId,
            'unit_diamonds' => $unitDiamonds,
            'unit_amount' => $amount,
            'agency_unit_amount' => '0.0720',
            'bd_unit_amount' => '0.0250',
            'source_type' => 'gift',
            'created_at' => $at,
            'updated_at' => $at,
        ]);
        $this->sequence += $units;
    }

    /** Keeps the controller from re-running the salary engine over the fixture. */
    private function freezeEarningsEngine(User $host): void
    {
        $now = now();
        Cache::put("cache-data-mystore-{$host->id}-{$now->year}-{$now->month}", true, now()->addMinutes(5));
    }

    private function report(User $host): \Illuminate\Testing\TestResponse
    {
        $token = $this->tokens[$host->id] ??= $host->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $host->id);
        // One test asks for three hosts in a row; the guard remembers the first.
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/agencies/host-reports', [
                'month' => now()->format('m'),
                'year' => now()->year,
            ]);
    }

    private function assertWindow(array $data, string $window, int $diamonds, int $units, string $dollars): void
    {
        $stats = $data['unit_target']['stats'][$window];
        $this->assertSame($diamonds, $stats['diamonds'], "{$window}: diamonds");
        $this->assertSame($units, $stats['units'], "{$window}: units");
        $this->assertSame($dollars, $stats['dollars'], "{$window}: dollars");
    }

    /**
     * The tiered report the old apps read, fully populated: gifts, mic time,
     * an open salary row, the stale tier row. Returns the host.
     */
    public function seedTieredScenario(): User
    {
        $agencyId = $this->insertAgency();
        $host = $this->seedHost($agencyId);
        $this->freezeEarningsEngine($host);
        $this->seedStaleTierRow($host, $agencyId, 57000, 5.99);

        DB::table('gift_logs')->insert([
            'type' => 2, 'giftId' => 1, 'giftName' => 'QA', 'giftNum' => 1,
            'giftPrice' => 400000, 'roomowner_id' => 0, 'sender_id' => 0,
            'receiver_id' => $host->id, 'agency_id' => $agencyId, 'is_play' => 2,
            'created_at' => '2026-09-22 20:00:00', 'updated_at' => '2026-09-22 20:00:00',
        ]);
        DB::table('live_times')->insert([
            'uid' => $host->id, 'hours' => 2.5, 'days' => 1,
            'start_time' => Carbon::parse('2026-09-22 20:00:00')->getTimestamp(),
            'end_time' => (string) Carbon::parse('2026-09-22 22:30:00')->getTimestamp(),
            'created_at' => '2026-09-22 20:00:00', 'updated_at' => '2026-09-22 20:00:00',
        ]);
        DB::table('user_target_earnings')->insert([
            'user_id' => $host->id, 'user_agency_id' => $agencyId, 'month' => 9, 'year' => 2026,
            'period_type' => TargetPeriod::MONTHLY, 'period_start' => '2026-09-01', 'period_end' => '2026-09-30',
            'earning_usd' => 15.75, 'cut_amount' => 5, 'is_finished' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $host;
    }

    public function tieredReport(User $host): \Illuminate\Testing\TestResponse
    {
        return $this->report($host);
    }

    // ---------------------------------------- 1. tiered: the old report, intact

    public function test_under_the_tiered_system_every_old_key_ships_unchanged_and_the_new_ones_come_after(): void
    {
        $host = $this->seedTieredScenario();

        $res = $this->report($host);
        $res->assertStatus(200);
        $data = $res->json('data');

        $this->assertSame(
            array_merge(self::LEGACY_KEYS, ['user_target_earning', 'window_target_earning', 'target_system', 'unit_target', 'leave_mode', 'diamonds_raw', 'window_diamonds_raw']),
            array_keys($data),
            'old keys in their old order, the new ones appended (the two earning names of phase 4, then the unit card)'
        );
        $this->assertSame(UnitTargetSystem::TIERED, $data['target_system']);
        $this->assertNull($data['unit_target']);

        // The old figures themselves, to the character.
        $this->assertSame('400K', $data['diamonds']);
        // the mic hours are the voice rooms' (mic_hours.* on FeatureCalls, the live_times row above): a server without them counts none
        $this->assertSame(app(\Modules\AgencyApp\Support\MicHours::class)->installed() ? '02:30:00' : '00:00:00', $data['live_minutes']);
        $this->assertSame(15.75, $data['user_salary']['salary']);
        $this->assertSame(5, $data['user_salary']['cut_amount']);
        $this->assertSame(15.75, $data['window_salary']);
        $this->assertSame(TargetPeriod::MONTHLY, $data['target_period']);

        // Byte level: the body is the old body with exactly this appended to
        // `data` - nothing inserted before it, nothing re-encoded.
        $this->assertStringEndsWith(
            ',"target_system":"tiered","unit_target":null,"leave_mode":"self","diamonds_raw":400000,"window_diamonds_raw":400000},"paginates":null}',
            $res->getContent()
        );
    }

    public function test_a_misconfigured_tier_ratio_still_refuses_the_tiered_report(): void
    {
        $host = $this->seedTieredScenario();
        $this->setSetting('diamonds', '60');

        $this->report($host)->assertStatus(422);
    }

    // --------------------------------------- 2. the client's own figures, week of 09-21

    public function test_tegos_three_unit_hosts_see_their_measured_week_and_month(): void
    {
        $policy = $this->goUnit();
        $agency10 = $this->insertAgency();
        $agency13 = $this->insertAgency();

        $h74 = $this->seedHost($agency10);
        $h76 = $this->seedHost($agency10, 2);
        $h83 = $this->seedHost($agency13, 2);

        // Each tier fully obtained before the switch (client: user_obtain equal
        // to the tier's host share), priced at this fixture's 1000/USD rate.
        $this->seedStaleTierRow($h74, $agency10, 2850000, 1995.0);
        $this->seedStaleTierRow($h76, $agency10, 57000, 39.9);
        $this->seedStaleTierRow($h83, $agency13, 2850000, 1995.0);

        // unit_target_diamond_offsets on the client, row for row.
        $this->offset($h74, $agency10, '2026-09-21', 935170);
        $this->offset($h74, $agency10, '2026-09-22', 4369405);
        $this->offset($h74, $agency10, '2026-09-23', 660000);
        $this->offset($h76, $agency10, '2026-09-21', 4750000);
        $this->offset($h83, $agency13, '2026-09-21', 3011200);
        $this->offset($h83, $agency13, '2026-09-22', 294615);

        // unit_target_payouts on the client, per (host, day, unit size).
        $this->payout($h74, $agency10, '2026-09-21 11:00:00', 140, $policy->id);
        $this->payout($h74, $agency10, '2026-09-22 11:00:00', 655, $policy->id);
        $this->payout($h74, $agency10, '2026-09-23 11:52:40', 99, $policy->id);
        $this->payout($h76, $agency10, '2026-09-21 10:28:05', 316, $policy->id, '1.0000', 6660);
        $this->payout($h76, $agency10, '2026-09-21 10:50:00', 396, $policy->id);
        $this->payout($h83, $agency13, '2026-09-21 12:00:00', 451, $policy->id);
        $this->payout($h83, $agency13, '2026-09-22 12:00:00', 44, $policy->id);

        foreach ([
            [$h74, 5964575, 894, '894.0000'],
            [$h76, 4750000, 712, '712.0000'],
            [$h83, 3305815, 495, '495.0000'],
        ] as [$host, $diamonds, $units, $dollars]) {
            $this->freezeEarningsEngine($host);
            $res = $this->report($host);
            $res->assertStatus(200);
            $data = $res->json('data');

            $this->assertSame(UnitTargetSystem::UNIT, $data['target_system']);
            $this->assertSame(6667, $data['unit_target']['unit_diamonds']);
            $this->assertSame('1.0000', $data['unit_target']['host_amount_per_unit']);

            $this->assertWindow($data, 'today', 0, 0, '0.0000');
            $this->assertWindow($data, 'week', $diamonds, $units, $dollars);
            $this->assertWindow($data, 'month', $diamonds, $units, $dollars);

            $this->assertSame('2026-09-24T00:00:00+00:00', $data['unit_target']['stats']['today']['start']);
            $this->assertSame('2026-09-20T00:00:00+00:00', $data['unit_target']['stats']['week']['start']);
            $this->assertSame('2026-09-26T23:59:59+00:00', $data['unit_target']['stats']['week']['end']);
            $this->assertSame('2026-09-01T00:00:00+00:00', $data['unit_target']['stats']['month']['start']);

            // The old keys are still there, in order, for the old apps - with
            // the very stale-tier card the client's hosts see today (owner: old
            // builds stay as they are until they update).
            $this->assertSame(
                array_merge(self::LEGACY_KEYS, ['user_target_earning', 'window_target_earning', 'target_system', 'unit_target', 'leave_mode', 'diamonds_raw', 'window_diamonds_raw']),
                array_keys($data)
            );
            $this->assertNull($data['current_target']['level']);
            $this->assertTrue($data['is_current_achieved']);
            $this->assertNull($data['next_target']);
        }
    }

    // ------------------- 2b. the current level's price on the old apps' card (Salim 11-19)

    /** the month's user_target row on a level (by id), and the salary row of the window with (or without) the rate it was priced at */
    private function levelRow(User $host, int $agencyId, int $targetId, float $diamonds, float $obtain, ?float $rate, float $percent = 70): void
    {
        DB::table('user_target')->insert([
            'user_id' => $host->id, 'agency_id' => $agencyId, 'target_id' => $targetId, 'target_diamonds' => $diamonds, 'target_usd' => $percent,
            'user_obtain' => $obtain, 'add_month' => (int) now()->month, 'add_year' => (int) now()->year,
            'period_type' => TargetPeriod::MONTHLY, 'period_start' => now()->startOfMonth()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('user_target_earnings')->insert([
            'user_id' => $host->id, 'user_agency_id' => $agencyId, 'month' => (int) now()->month, 'year' => (int) now()->year,
            'period_type' => TargetPeriod::MONTHLY, 'period_start' => now()->startOfMonth()->toDateString(), 'period_end' => now()->endOfMonth()->toDateString(),
            'earning_usd' => $obtain, 'cut_amount' => 0, 'is_finished' => 0, 'target_rate_diamonds_per_usd' => $rate,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return array{0: bool, 1: float, 2: float|int} is_current_achieved, percentage_achieved, current_target.dollar_value */
    private function card(int $targetId, float $obtain, ?float $rate, float $percent = 70): array
    {
        $agencyId = $this->insertAgency();
        $host = $this->seedHost($agencyId);
        $this->freezeEarningsEngine($host);
        // 2,850,000 diamonds at the 1,000 the row was priced at, the host's 70% = $1,995
        $this->levelRow($host, $agencyId, $targetId, 2850000, $obtain, $rate, $percent);

        $data = $this->report($host)->assertStatus(200)->json('data');

        return [$data['is_current_achieved'], (float) $data['percentage_achieved'], $data['current_target']['dollar_value']];
    }

    public function test_an_old_level_is_priced_at_the_rate_it_was_priced_at_and_a_host_paid_in_full_has_achieved_it(): void
    {
        // a level no ladder has any more (the client's rows from before the switch): 19aa7df262 read $0 for it, so 0%, "not achieved"
        [$achieved, $percent, $dollars] = $this->card(4000000000, 1995.0, 1000.0);

        $this->assertTrue($achieved);
        $this->assertSame(100.0, $percent);
        $this->assertEquals(1995.0, $dollars, 'what the level paid, at the rate it was priced at');
    }

    public function test_an_old_level_paid_in_part_reads_its_part_and_is_not_achieved(): void
    {
        [$achieved, $percent, $dollars] = $this->card(4000000000, 1496.25, 1000.0);

        $this->assertFalse($achieved, 'a host paid 75% of the level has not achieved it');
        $this->assertSame(75.0, $percent);
        $this->assertEquals(1995.0, $dollars);
    }

    public function test_an_old_level_not_paid_yet_reads_0_and_is_not_achieved(): void
    {
        [$achieved, $percent] = $this->card(4000000000, 0.0, 1000.0);

        $this->assertFalse($achieved);
        $this->assertSame(0.0, $percent);
    }

    public function test_an_old_level_with_no_rate_on_its_salary_row_reads_what_was_paid(): void
    {
        // the last resort: the price it was paid at is not known, the payment is
        [$achieved, $percent, $dollars] = $this->card(4000000000, 39.9, null);
        $this->assertTrue($achieved);
        $this->assertSame(100.0, $percent);
        $this->assertEquals(39.9, $dollars);

        [$achieved, $percent] = $this->card(4000000000, 0.0, null);
        $this->assertFalse($achieved, 'nothing paid, no rate: not achieved');
        $this->assertSame(0.0, $percent, 'and 0%, never a division by zero');
    }

    /** Adam's P3 (11-19): an old row with no host percentage cannot be priced at its rate ($0 would read a paid host 0%): what was paid */
    public function test_an_old_level_with_no_host_percentage_reads_what_was_paid(): void
    {
        [$achieved, $percent, $dollars] = $this->card(4000000000, 20.0, 1000.0, 0);

        $this->assertTrue($achieved);
        $this->assertSame(100.0, $percent);
        $this->assertEquals(20.0, $dollars, 'not $0: the percentage at the rate prices nothing, the payment is known');
    }

    public function test_a_level_with_amounts_is_priced_by_them_whatever_rate_the_row_recorded(): void
    {
        // the owner's 11-11 model: the level pays its host amount ($50 here), not the percentage at a rate (it would read $1,995)
        TargetGeneration::startNew([[
            'diamonds' => 2850000, 'usd' => 70, 'agency_share' => 7, 'db_percentage' => 3,
            'host_usd' => 50, 'agency_usd' => 5, 'bd_usd' => 1, 'hours' => 0, 'days' => 0,
        ]], Carbon::now()->subDay());
        $level = app(\Modules\AgencyApp\Contracts\TargetLadder::class)->levels()->first();

        [$achieved, $percent, $dollars] = $this->card((int) $level->id, 25.0, 1000.0);

        $this->assertEquals(50.0, $dollars);
        $this->assertSame(50.0, $percent);
        $this->assertFalse($achieved);
    }

    // ------------------------------------------------------ 3. window edges

    public function test_each_window_cuts_at_its_own_edge_to_the_second_and_the_day(): void
    {
        $policy = $this->goUnit();
        $agencyId = $this->insertAgency();
        $host = $this->seedHost($agencyId);
        $this->freezeEarningsEngine($host);

        // Yesterday's last second: in the week and the month, not today.
        $this->offset($host, $agencyId, '2026-09-23', 1000);
        $this->payout($host, $agencyId, '2026-09-23 23:59:59', 1, $policy->id);
        // Today's first second.
        $this->offset($host, $agencyId, '2026-09-24', 20);
        $this->payout($host, $agencyId, '2026-09-24 00:00:00', 2, $policy->id);
        // Last week's Saturday (the week starts on Sunday): in the month only.
        $this->offset($host, $agencyId, '2026-09-19', 300);
        $this->payout($host, $agencyId, '2026-09-19 23:59:59', 4, $policy->id);
        // Last month: in nothing.
        $this->offset($host, $agencyId, '2026-08-31', 5000);
        $this->payout($host, $agencyId, '2026-08-31 23:59:59', 8, $policy->id);

        $data = $this->report($host)->assertStatus(200)->json('data');

        $this->assertWindow($data, 'today', 20, 2, '2.0000');
        $this->assertWindow($data, 'week', 1020, 3, '3.0000');
        $this->assertWindow($data, 'month', 1320, 7, '7.0000');
    }

    public function test_the_last_second_of_a_window_still_belongs_to_it(): void
    {
        // Saturday 23:59:59 - the last second of the day and of the week.
        Carbon::setTestNow(Carbon::parse('2026-09-26 23:59:59', 'UTC'));
        $policy = $this->goUnit();
        $agencyId = $this->insertAgency();
        $host = $this->seedHost($agencyId);
        $this->freezeEarningsEngine($host);

        $this->offset($host, $agencyId, '2026-09-26', 6667);
        $this->payout($host, $agencyId, '2026-09-26 23:59:59', 1, $policy->id);

        $data = $this->report($host)->assertStatus(200)->json('data');

        $this->assertWindow($data, 'today', 6667, 1, '1.0000');
        $this->assertWindow($data, 'week', 6667, 1, '1.0000');
    }

    public function test_a_week_that_starts_in_the_previous_month_counts_those_days_in_the_week_only(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-01 01:00:00', 'UTC'));
        $policy = $this->goUnit();
        $agencyId = $this->insertAgency();
        $host = $this->seedHost($agencyId);
        $this->freezeEarningsEngine($host);

        // Sunday 2026-08-30 opens the week of Tuesday 2026-09-01 (08-31 is in it); Saturday 08-29 is the week before.
        $this->offset($host, $agencyId, '2026-08-31', 7000);
        $this->payout($host, $agencyId, '2026-08-31 18:00:00', 1, $policy->id);
        $this->offset($host, $agencyId, '2026-08-29', 900);
        $this->payout($host, $agencyId, '2026-08-29 18:00:00', 5, $policy->id);

        $data = $this->report($host)->assertStatus(200)->json('data');

        $this->assertWindow($data, 'today', 0, 0, '0.0000');
        $this->assertWindow($data, 'week', 7000, 1, '1.0000');
        $this->assertWindow($data, 'month', 0, 0, '0.0000');
    }

    public function test_the_week_is_sunday_to_saturday(): void
    {
        $policy = $this->goUnit();
        $agencyId = $this->insertAgency();
        $host = $this->seedHost($agencyId);
        $this->freezeEarningsEngine($host);

        // Thursday 09-24 -> the week is Sunday 09-20 .. Saturday 09-26; Saturday night 09-19 belongs to the week before.
        $this->offset($host, $agencyId, '2026-09-20', 11);
        $this->payout($host, $agencyId, '2026-09-20 00:00:00', 1, $policy->id);
        $this->offset($host, $agencyId, '2026-09-19', 500);
        $this->payout($host, $agencyId, '2026-09-19 23:59:59', 2, $policy->id);

        $data = $this->report($host)->assertStatus(200)->json('data');

        $this->assertSame('2026-09-20T00:00:00+00:00', $data['unit_target']['stats']['week']['start']);
        $this->assertWindow($data, 'week', 11, 1, '1.0000');
        $this->assertWindow($data, 'month', 511, 3, '3.0000');
    }

    // ------------------------------------------------- 4. what is counted

    public function test_reversed_units_are_not_counted_as_earned(): void
    {
        $policy = $this->goUnit();
        $agencyId = $this->insertAgency();
        $host = $this->seedHost($agencyId);
        $this->freezeEarningsEngine($host);

        $this->payout($host, $agencyId, '2026-09-24 09:00:00', 5, $policy->id, '1.0000', 6667, 2);

        $data = $this->report($host)->assertStatus(200)->json('data');

        $this->assertWindow($data, 'today', 0, 3, '3.0000');
    }

    public function test_dollars_are_each_payouts_own_amount_never_an_assumed_one_dollar(): void
    {
        $policy = $this->goUnit();
        $agencyId = $this->insertAgency();
        $host = $this->seedHost($agencyId);
        $this->freezeEarningsEngine($host);

        $this->payout($host, $agencyId, '2026-09-24 09:00:00', 3, $policy->id, '2.5000');
        $this->payout($host, $agencyId, '2026-09-24 10:00:00', 1, $policy->id, '0.3333');

        $data = $this->report($host)->assertStatus(200)->json('data');

        $this->assertWindow($data, 'today', 0, 4, '7.8333');
    }

    public function test_a_host_who_moved_agency_sees_his_own_totals_from_both(): void
    {
        $policy = $this->goUnit();
        $oldAgency = $this->insertAgency();
        $newAgency = $this->insertAgency();
        $host = $this->seedHost($newAgency);
        $this->freezeEarningsEngine($host);

        $this->offset($host, $oldAgency, '2026-09-22', 7000);
        $this->payout($host, $oldAgency, '2026-09-22 10:00:00', 1, $policy->id);
        $this->offset($host, $newAgency, '2026-09-23', 6334);
        $this->payout($host, $newAgency, '2026-09-23 10:00:00', 1, $policy->id);

        $data = $this->report($host)->assertStatus(200)->json('data');

        $this->assertWindow($data, 'week', 13334, 2, '2.0000');
    }

    public function test_another_hosts_rows_never_reach_the_card(): void
    {
        $policy = $this->goUnit();
        $agencyId = $this->insertAgency();
        $host = $this->seedHost($agencyId);
        $other = $this->seedHost($agencyId);
        $this->freezeEarningsEngine($host);

        $this->offset($other, $agencyId, '2026-09-24', 99999);
        $this->payout($other, $agencyId, '2026-09-24 10:00:00', 9, $policy->id);

        $data = $this->report($host)->assertStatus(200)->json('data');

        $this->assertWindow($data, 'month', 0, 0, '0.0000');
    }

    // ------------------------------------------ 5. the real engine, end to end

    public function test_the_card_reads_exactly_what_the_engine_paid(): void
    {
        $this->goUnit(['unit_diamonds' => 1000, 'unit_amount' => '2.5000']);
        $agencyId = $this->insertAgency();
        $host = $this->seedHost($agencyId);
        $this->freezeEarningsEngine($host);

        foreach ([1500, 700, 1900] as $diamonds) {
            app(UnitTargetLedger::class)->accrue(
                (int) $host->id,
                $agencyId,
                $diamonds,
                UnitTargetLedger::currentEpoch(),
                UnitTargetLedger::SOURCE_GIFT,
                null,
                'unit-stats-' . Str::uuid(),
                Carbon::now()->getTimestamp()
            );
        }

        $data = $this->report($host)->assertStatus(200)->json('data');

        // 4100 counted -> 4 units of $2.50, 100 carried.
        $this->assertSame('2.5000', $data['unit_target']['host_amount_per_unit']);
        $this->assertSame(1000, $data['unit_target']['unit_diamonds']);
        $this->assertWindow($data, 'today', 4100, 4, '10.0000');
        $this->assertWindow($data, 'month', 4100, 4, '10.0000');

        $this->assertSame(
            '10.0000',
            bcadd((string) DB::table('user_target_earnings')->where('user_id', $host->id)->where('period_type', 'unit')->sum('earning_usd'), '0', 4),
            'the card and the salary row the wallet was paid from agree'
        );
    }

    public function test_a_percentage_shaped_policy_quotes_the_host_amount_it_would_pay(): void
    {
        $this->goUnit();
        $agencyId = $this->insertAgency();
        $host = $this->seedHost($agencyId);
        $this->freezeEarningsEngine($host);

        // The demo's in-force row shape (host_percent set, unit_amount NULL),
        // created after the switch. 6667 / 1000 x 80% = 5.3336.
        if (! Schema::hasColumn('unit_target_policies', 'host_percent')) {
            $this->markTestSkipped('unit_target_policies.host_percent missing.');
        }
        Carbon::setTestNow(Carbon::now()->addSecond());
        $this->policy([
            'unit_amount' => null, 'host_percent' => '80.00',
            'agency_percent' => '10.00', 'bd_percent' => '5.00', 'app_percent' => '5.00',
        ]);

        $data = $this->report($host)->assertStatus(200)->json('data');

        $this->assertSame('5.3336', $data['unit_target']['host_amount_per_unit']);
    }

    // ------------------------------------------------ 6. the 422 under units

    public function test_a_misconfigured_tier_ratio_does_not_block_the_unit_card(): void
    {
        $policy = $this->goUnit();
        $agencyId = $this->insertAgency();
        $host = $this->seedHost($agencyId);
        $this->freezeEarningsEngine($host);
        $this->setSetting('diamonds', '60');

        $this->offset($host, $agencyId, '2026-09-24', 42);
        $this->payout($host, $agencyId, '2026-09-24 09:00:00', 1, $policy->id);

        $data = $this->report($host)->assertStatus(200)->json('data');

        $this->assertWindow($data, 'today', 42, 1, '1.0000');
    }
}
