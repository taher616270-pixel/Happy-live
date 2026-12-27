<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\AgencyApp\Entities\Target;
use Modules\AgencyApp\Entities\TargetGeneration;
use App\Models\User;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;
use Modules\AgencyApp\Support\TargetPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Tests\Support\RunsHistoricalMigrationOnNewNames;

/**
 * user_target_earnings, on the branch a host takes when they reach NO tier.
 *
 * AgencyTargetPeriodEngineTest pins the same rule for user_target — the table
 * the ACHIEVED branch writes. This file pins it for the other branch and the
 * other table, because only one of the two was ever keyed by the window:
 *
 *   achieved     HostEarningsService.php:234-242 — user_id, month, year,
 *                period_type, period_start, user_agency_id, is_finished
 *   not achieved HostEarningsService.php:305-311 — user_id, month, year,
 *                user_agency_id, is_finished
 *
 * The second key has no window in it, so under a sub-monthly period it means
 * "any open salary row anywhere in this calendar month". A host who cleared a
 * tier yesterday and takes one small gift today therefore has YESTERDAY's row
 * returned by that lookup and overwritten with agency_earning_usd = 0, earning_usd = 0
 * and today's diamonds. A paid window is erased by a quiet one, silently, with
 * no row deleted and nothing in the log.
 *
 * Reachable today: agency_target_period is `daily` on a client (live). It has not
 * fired there yet only because that agency holds one host.
 *
 * THE CONDITION THIS FILE EXISTS TO HOLD. Under TargetPeriod::MONTHLY not one
 * number may move. period_start is a pure function of (month, year) and the
 * 2026_09_06_210000 migration backfilled every pre-existing row to exactly
 * that value, so the two extra terms in the WHERE are a restatement of terms
 * already in it and the selected row is the same row. That is asserted here
 * three ways — same single row, same primary key, and against a row inserted
 * in the shape the backfill leaves behind — rather than argued.
 */
class SalaryQuietWindowDoesNotEraseAnEarnedWindowTest extends AgencyRegressionTestCase
{
    use RunsHistoricalMigrationOnNewNames;


    private const TIER_DIAMONDS = 500000;

    /** Far below the tier, so getTarget() returns null and the quiet branch runs. */
    private const QUIET_DIAMONDS = 7;

    private int $agencyId;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'targets', 'user_target_earnings', 'user_target', 'monthly_diamond_receives',
            'settings', 'live_times', 'users_joined_agencies', 'gift_logs',
        ] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the QA schema.");
            }
        }

        if (!Schema::hasColumn('user_target_earnings', 'period_start')) {
            $this->markTestSkipped('user_target_earnings.period_start missing — run the period-window migration.');
        }

        $this->setSetting('timezone', 'UTC');
        // diamonds+hours+days sums to 100 (owner, 2026-09-23) - was 40/20/15
        // (75 total), which RegularTarget::resolveWeights() now refuses.
        $this->setSetting('diamonds', '40');
        $this->setSetting('hours', '25');
        $this->setSetting('days', '35');
        $this->setSetting('moments', '10');
        $this->setSetting('reels', '15');
        $this->setSetting('agency_target_diamonds_per_usd', '1000');
        $this->setSetting('all_target_or_nothing', 'false');

        // getTarget() is table-wide: a stray tier in the QA schema would replace
        // the fixture and a "quiet" window would silently reach one.
        // No purge needed: Target::currentLadder() only ever reads the LATEST
        // generation (voice-room/meow-live-backend#154 step 3), so a fresh
        // TargetGeneration::startNew() call in this test automatically
        // supersedes whatever an earlier test left behind - and `targets`
        // is DELETE-blocked by trigger now anyway.

        $this->agencyId = $this->insertAgency();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Cache::flush();

        parent::tearDown();
    }

    private function setSetting(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => $key],
            ['value' => $value, 'created_at' => now(), 'updated_at' => now()]
        );
        Cache::forget($key);
    }

    private function setPeriod(string $type): void
    {
        $this->setSetting(AgencyTargetPeriod::SETTING_KEY, $type);
    }

    private function makeTier(): Target
    {
        // TargetGeneration::startNew(), not Target::create(): a tier row can
        // never be inserted without a generation any more (voice-room/
        // meow-live-backend#154 step 3 - a BEFORE INSERT trigger refuses it).
        // The owner's 11-11 model: the tier pays its saved dollar amounts (a percentage-only tier pays nothing) and its hours and days
        // are conditions (unmet: nothing). The tier was of both old shapes, so the earned window paid $0 and "an earned window" was never
        // earned (engine reds card, 11-19): 500,000 diamonds at 1,000 = $500, the host 20% = $100, the agency 10% = $50, the BD 3% = $15.
        $generation = TargetGeneration::startNew([[
            'diamonds' => self::TIER_DIAMONDS,
            'usd' => 20,
            'agency_share' => 10,
            'db_percentage' => 3,
            'host_usd' => 100,
            'agency_usd' => 50,
            'bd_usd' => 15,
            'hours' => 0,
            'days' => 0,
            'moment' => '5,5,5',
            'reel' => '5,5,5',
        ]], Carbon::create(2020, 1, 1));

        return Target::where('generation_id', $generation->id)->firstOrFail();
    }

    private function seedHost(): User
    {
        $host = $this->makeUser([
            'agency_id' => $this->agencyId,
            'type_user' => 1,
            'monthly_days' => 0,
        ]);

        DB::table('users_joined_agencies')->insert([
            'agency_id' => $this->agencyId,
            'user_id' => $host->id,
            'type' => 1,
            'join_date' => Carbon::now('UTC')->subYear(),
            'created_at' => Carbon::now('UTC')->subYear(),
            'updated_at' => Carbon::now('UTC')->subYear(),
        ]);

        return $host->fresh();
    }

    /** The month-granular counter the MONTHLY period reads. */
    private function setCounter(User $host, int $diamonds, Carbon $at): void
    {
        MonthlyDiamondReceive::query()->updateOrCreate(
            [
                'user_id' => $host->id,
                'agency_id' => $this->agencyId,
                'month' => (int) $at->month,
                'year' => (int) $at->year,
            ],
            ['monthly_diamond_received' => $diamonds]
        );
    }

    /** The per-gift ledger every sub-monthly period reads. */
    private function creditLedger(User $host, int $diamonds, Carbon $at): void
    {
        DB::table('gift_logs')->insert([
            'giftId' => 1, 'giftName' => 'QA',
            'roomowner_id' => $host->id,
            'giftNum' => 1,
            'giftPrice' => $diamonds,
            'sender_id' => $host->id,
            'receiver_id' => $host->id,
            'agency_id' => $this->agencyId,
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }

    private function runEngine(User $host): void
    {
        $now = Carbon::now();

        (new HostEarningsService($host->fresh(), month: (int) $now->month, year: (int) $now->year))
            ->calculateTarget((int) $now->month, (int) $now->year);
    }

    /** @return \Illuminate\Support\Collection<int, object> */
    private function salaryRows(User $host)
    {
        return DB::table('user_target_earnings')
            ->where('user_id', $host->id)
            ->orderBy('id')
            ->get();
    }

    // ------------------------------------------------------------- the defect

    public function test_a_quiet_daily_window_does_not_erase_the_salary_the_previous_window_earned(): void
    {
        $this->setPeriod(TargetPeriod::DAILY);
        $this->makeTier();

        // Yesterday: the tier is cleared and a salary is booked.
        Carbon::setTestNow(Carbon::parse('2026-09-06 10:00:00', 'UTC'));
        $host = $this->seedHost();
        $this->creditLedger($host, self::TIER_DIAMONDS, Carbon::now());
        $this->runEngine($host);

        $earned = $this->salaryRows($host)->first();
        $this->assertNotNull($earned, 'The achieved branch must have booked yesterday.');
        $this->assertGreaterThan(0.0, (float) $earned->earning_usd);
        $this->assertGreaterThan(0.0, (float) $earned->agency_earning_usd);
        $this->assertSame('2026-09-06', Carbon::parse($earned->period_start)->format('Y-m-d'));

        $earnedId = (int) $earned->id;
        $earnedSallary = (float) $earned->earning_usd;
        $earnedAgencySallary = (float) $earned->agency_earning_usd;

        // Today: one small gift, nowhere near any tier. Same calendar month,
        // same agency, same is_finished = 0 — every term of the old key.
        Carbon::setTestNow(Carbon::parse('2026-09-07 10:00:00', 'UTC'));
        $this->creditLedger($host, self::QUIET_DIAMONDS, Carbon::now());
        $this->runEngine($host);

        $after = DB::table('user_target_earnings')->where('id', $earnedId)->first();

        $this->assertNotNull($after, 'Yesterday\'s salary row disappeared.');
        $this->assertSame(
            $earnedSallary,
            (float) $after->earning_usd,
            'A quiet day zeroed the salary an earlier window had already earned. The quiet branch '
            . '(HostEarningsService:305-311) is looking the row up without period_type/period_start, '
            . 'so it found yesterday and overwrote it.'
        );
        $this->assertSame(
            $earnedAgencySallary,
            (float) $after->agency_earning_usd,
            'The agency share of an earned window was zeroed by the window that followed it.'
        );
        $this->assertSame(
            (float) self::TIER_DIAMONDS,
            (float) $after->achieved_diamond,
            'Yesterday\'s row is now carrying today\'s diamonds.'
        );
        $this->assertSame('2026-09-06', Carbon::parse($after->period_start)->format('Y-m-d'));
    }

    public function test_the_quiet_daily_window_books_a_row_of_its_own_carrying_its_own_window(): void
    {
        $this->setPeriod(TargetPeriod::DAILY);
        $this->makeTier();

        Carbon::setTestNow(Carbon::parse('2026-09-06 10:00:00', 'UTC'));
        $host = $this->seedHost();
        $this->creditLedger($host, self::TIER_DIAMONDS, Carbon::now());
        $this->runEngine($host);

        Carbon::setTestNow(Carbon::parse('2026-09-07 10:00:00', 'UTC'));
        $this->creditLedger($host, self::QUIET_DIAMONDS, Carbon::now());
        $this->runEngine($host);

        $rows = $this->salaryRows($host);

        $this->assertCount(2, $rows, 'The earned window and the quiet one are two windows, so two rows.');

        $this->assertSame(
            ['2026-09-06', '2026-09-07'],
            $rows->map(fn ($r) => Carbon::parse($r->period_start)->format('Y-m-d'))->all()
        );

        // The insert half of the same defect: a row created by the quiet branch
        // has to state its window, or the next quiet day finds it by month alone.
        $quiet = $rows[1];
        $this->assertSame(TargetPeriod::DAILY, $quiet->period_type);
        $this->assertSame('2026-09-07', Carbon::parse($quiet->period_end)->format('Y-m-d'));
        $this->assertSame(0.0, (float) $quiet->earning_usd);
        $this->assertSame(0.0, (float) $quiet->agency_earning_usd);
        $this->assertSame((float) self::QUIET_DIAMONDS, (float) $quiet->achieved_diamond);
    }

    public function test_two_quiet_daily_windows_do_not_collapse_into_one_row(): void
    {
        $this->setPeriod(TargetPeriod::DAILY);
        $this->makeTier();

        Carbon::setTestNow(Carbon::parse('2026-09-06 10:00:00', 'UTC'));
        $host = $this->seedHost();
        $this->creditLedger($host, 3, Carbon::now());
        $this->runEngine($host);

        Carbon::setTestNow(Carbon::parse('2026-09-07 10:00:00', 'UTC'));
        $this->creditLedger($host, 11, Carbon::now());
        $this->runEngine($host);

        $rows = $this->salaryRows($host);

        $this->assertCount(2, $rows);
        $this->assertSame(3.0, (float) $rows[0]->achieved_diamond);
        $this->assertSame(11.0, (float) $rows[1]->achieved_diamond, 'Each window counts only its own gifts.');
    }

    // ------------------------------------------- monthly: not one number moves

    public function test_monthly_still_updates_the_one_row_it_always_did_when_the_host_falls_below_every_tier(): void
    {
        // The identical shape as the daily test above, run on the default
        // period. Here the overwrite is CORRECT and must survive the fix: both
        // engine runs are inside the one window 2026-09-01..2026-09-30, so the
        // second run is a recompute of the first, not a different window.
        $this->setPeriod(TargetPeriod::MONTHLY);
        $this->makeTier();

        Carbon::setTestNow(Carbon::parse('2026-09-06 10:00:00', 'UTC'));
        $host = $this->seedHost();
        $this->setCounter($host, self::TIER_DIAMONDS, Carbon::now());
        $this->runEngine($host);

        $earned = $this->salaryRows($host)->first();
        $this->assertNotNull($earned);
        $this->assertGreaterThan(0.0, (float) $earned->earning_usd);
        $earnedId = (int) $earned->id;

        // A recompute that lands below every tier — the counter revised down,
        // or the tier table raised. Same month, same window.
        Carbon::setTestNow(Carbon::parse('2026-09-07 10:00:00', 'UTC'));
        $this->setCounter($host, self::QUIET_DIAMONDS, Carbon::now());
        $this->runEngine($host);

        $rows = $this->salaryRows($host);

        $this->assertCount(
            1,
            $rows,
            'Monthly must still hold ONE open row per (host, month, agency). A second row here would '
            . 'mean the added period terms failed to match the row that already existed — the exact '
            . 'regression the five live databases cannot take.'
        );
        $this->assertSame($earnedId, (int) $rows[0]->id, 'It must be the SAME row, by primary key.');
        $this->assertSame(0.0, (float) $rows[0]->earning_usd);
        $this->assertSame(0.0, (float) $rows[0]->agency_earning_usd);
        $this->assertSame((float) self::QUIET_DIAMONDS, (float) $rows[0]->achieved_diamond);
        $this->assertSame('2026-09-01', Carbon::parse($rows[0]->period_start)->format('Y-m-d'));
    }

    public function test_monthly_finds_a_row_left_in_the_shape_the_backfill_migration_produced(): void
    {
        // The safety argument in one assertion. Every user_target_earnings row on the
        // five live databases predates the period columns and was restated by
        // 2026_09_06_210000 as period_type='monthly', period_start = the 1st of
        // (year, month). If that restatement is not exactly what the engine
        // computes, the new WHERE misses those rows and the next quiet recompute
        // inserts a duplicate open row beside every real one.
        $this->setPeriod(TargetPeriod::MONTHLY);
        $this->makeTier();

        Carbon::setTestNow(Carbon::parse('2026-09-07 10:00:00', 'UTC'));
        $host = $this->seedHost();

        $legacyId = DB::table('user_target_earnings')->insertGetId([
            'user_id' => $host->id,
            'month' => 9,
            'year' => 2026,
            'user_agency_id' => $this->agencyId,
            'is_finished' => 0,
            'earning_usd' => 123.4500,
            'agency_earning_usd' => 67.8900,
            'achieved_diamond' => self::TIER_DIAMONDS,
            // Exactly what addWindow()'s UPDATE writes.
            'period_type' => 'monthly',
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->setCounter($host, self::QUIET_DIAMONDS, Carbon::now());
        $this->runEngine($host);

        $rows = $this->salaryRows($host);

        $this->assertCount(1, $rows, 'A backfilled row was not matched, so a duplicate open row was inserted.');
        $this->assertSame($legacyId, (int) $rows[0]->id);
        $this->assertSame((float) self::QUIET_DIAMONDS, (float) $rows[0]->achieved_diamond);
    }

    public function test_the_heal_migration_restates_a_row_the_old_quiet_branch_left_with_no_window(): void
    {
        // The 2026_09_06_210000 backfill covered every row that existed WHEN IT
        // RAN. It could not cover the rows the quiet branch has created SINCE:
        // its create() (HostEarningsService:329-336, before this change) never
        // wrote the period columns, so those rows carry period_type='monthly'
        // from the column default and period_start = NULL.
        //
        // NULL does not equal '2026-09-01'. Left alone, the new WHERE walks
        // straight past such a row and opens a SECOND row beside it for the same
        // host, month and agency — the one way this fix could move a monthly
        // number. Measured, not assumed: without the migration below this test
        // reports two rows.
        $this->setPeriod(TargetPeriod::MONTHLY);
        $this->makeTier();

        Carbon::setTestNow(Carbon::parse('2026-09-07 10:00:00', 'UTC'));
        $host = $this->seedHost();

        $orphanId = DB::table('user_target_earnings')->insertGetId([
            'user_id' => $host->id,
            'month' => 9,
            'year' => 2026,
            'user_agency_id' => $this->agencyId,
            'is_finished' => 0,
            'earning_usd' => 0,
            'agency_earning_usd' => 0,
            'achieved_diamond' => 3,
            'period_type' => 'monthly',
            'period_start' => null,
            'period_end' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // The deploy runs this. It is the same restatement 2026_09_06_210000
        // applied, over the rows that appeared after it.
        $this->historicalMigrationOnNewNames('2026_09_10_090000_restate_windowless_salary_rows')->up();

        $healed = DB::table('user_target_earnings')->where('id', $orphanId)->first();
        $this->assertSame('2026-09-01', Carbon::parse($healed->period_start)->format('Y-m-d'));
        $this->assertSame('2026-09-30', Carbon::parse($healed->period_end)->format('Y-m-d'));
        $this->assertSame('monthly', $healed->period_type);
        $this->assertSame(3.0, (float) $healed->achieved_diamond, 'The restatement touches the window columns and nothing else.');

        $this->setCounter($host, self::QUIET_DIAMONDS, Carbon::now());
        $this->runEngine($host);

        $rows = $this->salaryRows($host);

        $this->assertCount(
            1,
            $rows,
            'A windowless row was not matched, so the engine opened a duplicate beside it. Two open '
            . 'rows for one host/month/agency is exactly the monthly change this fix may not make.'
        );
        $this->assertSame($orphanId, (int) $rows[0]->id);
        $this->assertSame((float) self::QUIET_DIAMONDS, (float) $rows[0]->achieved_diamond);
    }

    public function test_monthly_writes_the_month_as_the_window_when_it_creates_the_first_row(): void
    {
        $this->setPeriod(TargetPeriod::MONTHLY);
        $this->makeTier();

        Carbon::setTestNow(Carbon::parse('2026-09-07 10:00:00', 'UTC'));
        $host = $this->seedHost();
        $this->setCounter($host, self::QUIET_DIAMONDS, Carbon::now());
        $this->runEngine($host);

        $rows = $this->salaryRows($host);

        $this->assertCount(1, $rows);
        $this->assertSame(TargetPeriod::MONTHLY, $rows[0]->period_type);
        $this->assertSame('2026-09-01', Carbon::parse($rows[0]->period_start)->format('Y-m-d'));
        $this->assertSame('2026-09-30', Carbon::parse($rows[0]->period_end)->format('Y-m-d'));
        $this->assertSame(9, (int) $rows[0]->month);
        $this->assertSame(2026, (int) $rows[0]->year);

        // The legacy (user_id, month, year, agency, is_finished) lookup that the
        // rest of the codebase still uses must land on that same row.
        $legacy = DB::table('user_target_earnings')
            ->where(['user_id' => $host->id, 'month' => 9, 'year' => 2026, 'user_agency_id' => $this->agencyId, 'is_finished' => 0])
            ->get();

        $this->assertCount(1, $legacy);
        $this->assertSame((int) $rows[0]->id, (int) $legacy->first()->id);
    }
}
