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
use App\Support\Boundaries;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The agency target running on the four windows, end to end through
 * HostEarningsService — the money path, not the calendar arithmetic
 * (AgencyTargetPeriodWindowsTest covers that).
 *
 * Three things are pinned here, in this order of importance:
 *
 *  1. MONTHLY IS A NO-OP. This is the whole safety argument for shipping to
 *     five live databases. Under the default period the engine must write the
 *     same single row, keyed the same way, that it wrote before period columns
 *     existed — the row the legacy (user_id, add_month, add_year) lookup still
 *     finds — and it must still read its diamonds from
 *     monthly_diamond_receives rather than switching source.
 *
 *  2. WINDOWS DO NOT OVERWRITE EACH OTHER. Before this change the upsert key
 *     was (user_id, add_month, add_year). Thirty daily windows inside one
 *     month all hash to that one key, so each day would have silently
 *     overwritten the day before it and the month would have ended holding
 *     nothing but the 31st. That is the defect the period_start key exists to
 *     stop, and it is asserted as two distinct rows.
 *
 *  3. THE BOUNDARY SECOND. A tier reached at 23:59:59 belongs to the window
 *     that is closing; the same gift one second later belongs to the one that
 *     opens. Asserted from both sides of the same instant.
 *
 * Plus the owner's rule in money: over a daily/weekly window the hours, days,
 * reels and moments requirements do not apply, so a host who reaches the
 * diamond tier is paid the FULL tier and not the diamonds share of it.
 */
class AgencyTargetPeriodEngineTest extends AgencyRegressionTestCase
{

    private const TIER_DIAMONDS = 500000;

    private int $agencyId;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'targets', 'user_target_earnings', 'user_target', 'monthly_diamond_receives',
            'settings', 'live_times', 'users_joined_agencies', 'gift_logs',
        ] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in meow_qa_test.");
            }
        }

        if (!Schema::hasColumn('user_target', 'period_start')) {
            $this->markTestSkipped('user_target.period_start missing — run the period-window migration.');
        }

        // Pinned so the arithmetic under test is the arithmetic that runs.
        // diamonds+hours+days must sum to 100 on their own (RegularTarget::
        // resolveWeights() refuses any other total, owner 2026-09-23) -
        // moments/reels are set below only because the Salary Distribution
        // Ratio page's own form still validates a five-field total including
        // them, but achievedShare() has not read either since 2026-09-07, so
        // they do not enter this arithmetic at all. diamonds=40/hours=25/
        // days=35 is what "everything met" being exactly 1.00 of a tier
        // actually requires.
        $this->setSetting('timezone', 'UTC');
        $this->setSetting('diamonds', '40');
        $this->setSetting('hours', '25');
        $this->setSetting('days', '35');
        $this->setSetting('moments', '10');
        $this->setSetting('reels', '15');
        $this->setSetting('agency_target_diamonds_per_usd', '1000');
        $this->setSetting('all_target_or_nothing', 'false');
        // no week here: the week is Sunday to Saturday on every server (#1314); a test of the switch writes the freeze's keys itself

        // getTarget() and the next-tier read are table-wide, so a stray tier in
        // the QA schema would silently replace the fixture. DatabaseTransactions
        // rolls this back and no FK references `targets`.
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
        Boundaries::flush();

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

    /**
     * A tier whose hours/days/reels/moments requirements are all far out of
     * reach, so any credit the host receives for them can only have come from
     * the period rule and never from actually meeting them.
     */
    private function makeTier(int $hours = 100, int $days = 20): Target
    {
        // TargetGeneration::startNew(), not Target::create(): a tier row can
        // never be inserted without a generation any more (voice-room/
        // meow-live-backend#154 step 3 - a BEFORE INSERT trigger refuses it).
        $generation = TargetGeneration::startNew([[
            'diamonds' => self::TIER_DIAMONDS,
            'usd' => 20,
            // the level's absolute amounts (owner 11-11): the host's 100 is what the shares below are taken of
            'host_usd' => 100,
            'agency_usd' => 10,
            'bd_usd' => 0,
            'agency_share' => 10,
            'db_percentage' => 3,
            'hours' => $hours,
            'days' => $days,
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

        // Without a membership row Carbon::parse(null) resolves to NOW and the
        // statistics window collapses to [now, end of period].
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
    private function creditCounter(User $host, int $diamonds, Carbon $at): void
    {
        MonthlyDiamondReceive::create([
            'user_id' => $host->id,
            'agency_id' => $this->agencyId,
            'month' => (int) $at->month,
            'year' => (int) $at->year,
            'monthly_diamond_received' => $diamonds,
        ]);
    }

    /** The per-gift ledger every sub-monthly period reads (DiamondReadService). */
    private function creditLedger(User $host, int $diamonds, Carbon $at): void
    {
        DB::table('gift_logs')->insert([
            'giftId' => 1,
            'giftName' => 'QA-ATPE',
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

        (new HostEarningsService($host, month: (int) $now->month, year: (int) $now->year))
            ->calculateTarget((int) $now->month, (int) $now->year);
    }

    /** @return \Illuminate\Support\Collection<int, object> */
    private function targetRows(User $host)
    {
        return DB::table('user_target')
            ->where('user_id', $host->id)
            ->orderBy('period_start')
            ->get();
    }

    // ------------------------------------------------- 1. monthly is a no-op

    public function test_monthly_writes_one_row_whose_window_is_the_month_the_legacy_key_already_pointed_at(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-06 13:41:07', 'UTC'));
        $this->setPeriod(TargetPeriod::MONTHLY);
        $this->makeTier();

        $host = $this->seedHost();
        $this->creditCounter($host, self::TIER_DIAMONDS, Carbon::now());

        $this->runEngine($host);

        $rows = $this->targetRows($host);
        $this->assertCount(1, $rows, 'A monthly period writes exactly one row per month, as it always did.');

        $row = $rows->first();
        $this->assertSame(TargetPeriod::MONTHLY, $row->period_type);
        $this->assertSame('2026-09-01', Carbon::parse($row->period_start)->format('Y-m-d'));
        $this->assertSame('2026-09-30', Carbon::parse($row->period_end)->format('Y-m-d'));
        $this->assertSame(9, (int) $row->add_month);
        $this->assertSame(2026, (int) $row->add_year);

        // The legacy lookup must still find that exact row — this is the whole
        // reason the five live databases can take the migration unchanged.
        $legacy = DB::table('user_target')
            ->where('user_id', $host->id)
            ->where('add_month', 9)
            ->where('add_year', 2026)
            ->get();

        $this->assertCount(1, $legacy);
        $this->assertSame((int) $row->id, (int) $legacy->first()->id);
    }

    public function test_monthly_still_reads_the_counter_and_not_the_gift_ledger(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-06 13:41:07', 'UTC'));
        $this->setPeriod(TargetPeriod::MONTHLY);
        $this->makeTier();

        $host = $this->seedHost();
        // The two sources deliberately disagree: only the counter clears the
        // tier. If the monthly path had been switched to the ledger, the host
        // would fall below the tier and no row would be written at all.
        $this->creditCounter($host, self::TIER_DIAMONDS, Carbon::now());
        $this->creditLedger($host, 1, Carbon::now());

        $this->runEngine($host);

        $row = $this->targetRows($host)->first();
        $this->assertNotNull($row);
        $this->assertSame((float) self::TIER_DIAMONDS, (float) $row->user_diamonds);
    }

    // -------------------------------------- 2. windows do not overwrite each other

    public function test_two_daily_windows_in_one_month_are_two_rows_not_one_overwritten_row(): void
    {
        $this->setPeriod(TargetPeriod::DAILY);
        $this->makeTier();

        Carbon::setTestNow(Carbon::parse('2026-09-06 10:00:00', 'UTC'));
        $host = $this->seedHost();
        $this->creditLedger($host, self::TIER_DIAMONDS, Carbon::now());
        $this->runEngine($host);

        Carbon::setTestNow(Carbon::parse('2026-09-07 10:00:00', 'UTC'));
        $this->creditLedger($host, self::TIER_DIAMONDS + 111, Carbon::now());
        $this->runEngine($host->fresh());

        $rows = $this->targetRows($host);

        $this->assertCount(
            2,
            $rows,
            'Both days share (user_id, add_month=9, add_year=2026). Under the old key the second '
            . 'run would have overwritten the first and the month would end holding one day.'
        );

        $this->assertSame(
            ['2026-09-06', '2026-09-07'],
            $rows->map(fn ($r) => Carbon::parse($r->period_start)->format('Y-m-d'))->all()
        );

        // Each window counts only its own gifts — day 2 is not day 1 + day 2.
        $this->assertSame((float) self::TIER_DIAMONDS, (float) $rows[0]->user_diamonds);
        $this->assertSame((float) (self::TIER_DIAMONDS + 111), (float) $rows[1]->user_diamonds);
    }

    public function test_a_weekly_window_that_straddles_a_month_end_stays_one_row(): void
    {
        $this->setPeriod(TargetPeriod::WEEKLY);
        $this->makeTier();

        // 2026-08-31 is a Monday, 2026-09-01 the Tuesday: both in the Sunday week of 2026-08-30 .. 2026-09-05.
        Carbon::setTestNow(Carbon::parse('2026-08-31 10:00:00', 'UTC'));
        $host = $this->seedHost();
        $this->creditLedger($host, self::TIER_DIAMONDS, Carbon::now());
        $this->runEngine($host);

        Carbon::setTestNow(Carbon::parse('2026-09-01 10:00:00', 'UTC'));
        $this->creditLedger($host, 1000, Carbon::now());
        $this->runEngine($host->fresh());

        $rows = $this->targetRows($host);

        $this->assertCount(1, $rows, 'A month end is not a week boundary.');
        $this->assertSame('2026-08-30', Carbon::parse($rows[0]->period_start)->format('Y-m-d'));
        $this->assertSame(
            (float) (self::TIER_DIAMONDS + 1000),
            (float) $rows[0]->user_diamonds,
            'Both days of the week count toward the same window, across the month end.'
        );
    }

    /** the `week_cutover` the upgrade writes once on a server whose old week was not Sunday to Saturday (App\Support\Boundaries) */
    private function setCutover(array $plan): void
    {
        $this->setSetting(Boundaries::CUTOVER_KEY, json_encode($plan));
        Boundaries::flush();
    }

    /**
     * #1314, the money condition: the Monday week that is open the day the fixed Sunday week ships ends on its own old edge (its row is keyed by
     * (user, period, window start), so nobody's number moves), the days from there to the next Sunday are in the FIRST new week (it ends on the first
     * Saturday that makes it 7 days or more: a one-day week must never earn a whole week's reward), then the Sunday weeks. No day is paid twice or lost.
     */
    public function test_the_open_monday_week_closes_on_its_own_edge_and_the_first_new_week_takes_the_days_to_the_saturday_then_the_sunday_week(): void
    {
        $this->setPeriod(TargetPeriod::WEEKLY);
        $this->setCutover(Boundaries::cutoverFrom(Carbon::parse('2026-08-31', 'UTC'), Carbon::parse('2026-09-06', 'UTC')));   // old Mon..Sun, first new 09-07..09-19
        $this->makeTier();

        Carbon::setTestNow(Carbon::parse('2026-08-31 10:00:00', 'UTC'));   // Monday: the old window opens
        $host = $this->seedHost();
        $this->creditLedger($host, self::TIER_DIAMONDS, Carbon::now());
        $this->runEngine($host);

        Carbon::setTestNow(Carbon::parse('2026-09-06 12:00:00', 'UTC'));   // the old Sunday: still the old window
        $this->creditLedger($host, 1000, Carbon::now());
        $this->runEngine($host->fresh());

        $rows = $this->targetRows($host);
        $this->assertCount(1, $rows, 'the old Sunday is not a new window');
        $this->assertSame('2026-08-31', Carbon::parse($rows[0]->period_start)->format('Y-m-d'));
        $this->assertSame((float) (self::TIER_DIAMONDS + 1000), (float) $rows[0]->user_diamonds);

        foreach (['2026-09-09 12:00:00' => 100, '2026-09-13 12:00:00' => 400] as $at => $diamonds) {   // a day of the first new week, and its own Sunday
            Carbon::setTestNow(Carbon::parse($at, 'UTC'));
            $this->creditLedger($host, $diamonds + ($diamonds === 100 ? self::TIER_DIAMONDS : 0), Carbon::now());
            $this->runEngine($host->fresh());
        }
        $rows = $this->targetRows($host);
        $this->assertSame(['2026-08-31', '2026-09-07'], $rows->map(fn ($r) => Carbon::parse($r->period_start)->format('Y-m-d'))->all(), 'the first new week starts the day after the old one and holds its Sunday');
        $this->assertSame((float) (self::TIER_DIAMONDS + 1000), (float) $rows[0]->user_diamonds, 'the old window is not touched by the new one');
        $this->assertSame((float) (self::TIER_DIAMONDS + 500), (float) $rows[1]->user_diamonds, 'the first new week counts its own days, the Sunday inside it too');

        Carbon::setTestNow(Carbon::parse('2026-09-20 10:00:00', 'UTC'));   // the Sunday after the first new week: the Sunday weeks start
        $this->creditLedger($host, self::TIER_DIAMONDS + 7, Carbon::now());
        $this->runEngine($host->fresh());
        $rows = $this->targetRows($host);
        $this->assertSame(['2026-08-31', '2026-09-07', '2026-09-20'], $rows->map(fn ($r) => Carbon::parse($r->period_start)->format('Y-m-d'))->all());
    }

    /**
     * Mariam 11-26, the money condition: Nuo's week was Saturday..Friday and 11-21..11-27 was settled on 11-28. A host got diamonds on every day of
     * 11-22..11-27. The upgrade wrote the cutover of the week that was open (11-28..12-04): the window of 11-28 must not count those days: the Sunday
     * week of 11-28 would have started on 11-22. (This is what the floor of the settled windows did; the cutover does it with no second source.)
     */
    public function test_the_days_of_a_settled_week_are_not_counted_again_by_the_next_window(): void
    {
        $this->setPeriod(TargetPeriod::WEEKLY);
        $this->setCutover(Boundaries::planCutover(Carbon::parse('2026-11-28 09:00:00', 'UTC'), Carbon::SATURDAY));
        $this->makeTier();

        Carbon::setTestNow(Carbon::parse('2026-11-21 09:00:00', 'UTC'));
        $host = $this->seedHost();
        foreach (['2026-11-22', '2026-11-23', '2026-11-24', '2026-11-25', '2026-11-26', '2026-11-27'] as $day) {
            $this->creditLedger($host, self::TIER_DIAMONDS, Carbon::parse($day . ' 12:00:00', 'UTC'));
        }

        Carbon::setTestNow(Carbon::parse('2026-11-28 15:00:00', 'UTC'));   // after the deploy: the next window
        $this->creditLedger($host, self::TIER_DIAMONDS + 7, Carbon::now());
        $this->runEngine($host->fresh());

        $rows = $this->targetRows($host)->filter(fn ($r) => Carbon::parse($r->period_start)->gte(Carbon::parse('2026-11-28')))->values();
        $this->assertCount(1, $rows, 'one row for the window after the settled one');
        $this->assertSame('2026-11-28', Carbon::parse($rows[0]->period_start)->format('Y-m-d'), 'it starts the day after the settled window, never on 11-22');
        $this->assertSame((float) (self::TIER_DIAMONDS + 7), (float) $rows[0]->user_diamonds, 'only its own day: the settled days 11-22..11-27 are not paid again');
    }

    public function test_the_fifteen_day_halves_of_a_month_are_two_separate_windows(): void
    {
        $this->setPeriod(TargetPeriod::FIFTEEN_DAYS);
        $this->makeTier();

        Carbon::setTestNow(Carbon::parse('2026-09-15 23:00:00', 'UTC'));
        $host = $this->seedHost();
        $this->creditLedger($host, self::TIER_DIAMONDS, Carbon::now());
        $this->runEngine($host);

        Carbon::setTestNow(Carbon::parse('2026-09-16 00:30:00', 'UTC'));
        $this->creditLedger($host, self::TIER_DIAMONDS, Carbon::now());
        $this->runEngine($host->fresh());

        $rows = $this->targetRows($host);

        $this->assertCount(2, $rows);
        $this->assertSame('2026-09-01', Carbon::parse($rows[0]->period_start)->format('Y-m-d'));
        $this->assertSame('2026-09-15', Carbon::parse($rows[0]->period_end)->format('Y-m-d'));
        $this->assertSame('2026-09-16', Carbon::parse($rows[1]->period_start)->format('Y-m-d'));
        $this->assertSame('2026-09-30', Carbon::parse($rows[1]->period_end)->format('Y-m-d'));
    }

    // ------------------------------------------------- 3. the boundary second

    public function test_a_tier_reached_on_the_last_second_of_a_window_is_booked_to_that_window(): void
    {
        $this->setPeriod(TargetPeriod::DAILY);
        $this->makeTier();

        Carbon::setTestNow(Carbon::parse('2026-09-06 23:59:59', 'UTC'));
        $host = $this->seedHost();
        $this->creditLedger($host, self::TIER_DIAMONDS, Carbon::now());
        $this->runEngine($host);

        $rows = $this->targetRows($host);

        $this->assertCount(1, $rows);
        $this->assertSame('2026-09-06', Carbon::parse($rows[0]->period_start)->format('Y-m-d'));
        $this->assertSame(
            (float) self::TIER_DIAMONDS,
            (float) $rows[0]->user_diamonds,
            'A gift at 23:59:59 is inside the window that closes at 23:59:59, not lost between two.'
        );
        $this->assertSame((float) self::TIER_DIAMONDS, (float) $rows[0]->target_diamonds);
    }

    public function test_the_very_next_second_opens_a_new_window_and_leaves_the_closed_one_intact(): void
    {
        $this->setPeriod(TargetPeriod::DAILY);
        $this->makeTier();

        Carbon::setTestNow(Carbon::parse('2026-09-06 23:59:59', 'UTC'));
        $host = $this->seedHost();
        $this->creditLedger($host, self::TIER_DIAMONDS, Carbon::now());
        $this->runEngine($host);

        // The new window has to clear the tier in its own right. A window whose
        // diamonds land below every tier writes no user_target row at all —
        // getTarget() returns null and calculateRegularTarget() takes the "no
        // target" branch (the rule HostZeroTargetTest pins). That is unchanged
        // by periods, but it is now reachable a lot more often: under a daily
        // period a quiet day is a whole empty window, not a slow morning.
        Carbon::setTestNow(Carbon::parse('2026-09-07 00:00:00', 'UTC'));
        $this->creditLedger($host, self::TIER_DIAMONDS + 7, Carbon::now());
        $this->runEngine($host->fresh());

        $rows = $this->targetRows($host);

        $this->assertCount(2, $rows);
        $this->assertSame(
            (float) self::TIER_DIAMONDS,
            (float) $rows[0]->user_diamonds,
            'The closed window keeps what it earned; the next second does not reach back into it.'
        );
        $this->assertSame(
            (float) (self::TIER_DIAMONDS + 7),
            (float) $rows[1]->user_diamonds,
            'And the window that just opened counts only its own second, not the one before it.'
        );
    }

    public function test_a_window_that_stays_below_every_tier_writes_no_target_row_for_that_window(): void
    {
        $this->setPeriod(TargetPeriod::DAILY);
        $this->makeTier();

        Carbon::setTestNow(Carbon::parse('2026-09-06 10:00:00', 'UTC'));
        $host = $this->seedHost();
        $this->creditLedger($host, self::TIER_DIAMONDS, Carbon::now());
        $this->runEngine($host);

        Carbon::setTestNow(Carbon::parse('2026-09-07 10:00:00', 'UTC'));
        $this->creditLedger($host, 7, Carbon::now());
        $this->runEngine($host->fresh());

        $rows = $this->targetRows($host);

        $this->assertCount(
            1,
            $rows,
            'A quiet day earns no tier and so books no target row — the same rule a quiet month '
            . 'has always followed. What must not happen is the quiet day OVERWRITING the good one.'
        );
        $this->assertSame('2026-09-06', Carbon::parse($rows[0]->period_start)->format('Y-m-d'));
        $this->assertSame(
            (float) self::TIER_DIAMONDS,
            (float) $rows[0]->user_diamonds,
            'The earned window survives the empty one that follows it.'
        );
    }

    // ------------------------------- the owner's rule, measured in the payout

    public function test_a_daily_window_withholds_the_shares_the_host_did_not_earn(): void
    {
        // Owner, 2026-09-07, replacing his rule of 2026-09-06.
        //
        // The 09-06 rule waived hours and days on the short windows and counted
        // them as MET, because a one-day window cannot satisfy a monthly
        // "20 days live" quota. That was right about the quota and wrong about
        // the fix: it paid a daily host the full tier for streaming nothing.
        //
        // The window now BOUNDS the requirement instead of waiving it - a daily
        // target cannot ask for more than one day - so hours and days are real
        // on every period and have to be earned. Since 2026-11-11 (one pricing
        // path) they are conditions, not a weighted share: a host below either is
        // paid nothing for the level, on a day exactly as on a month.
        $this->setPeriod(TargetPeriod::DAILY);
        $this->makeTier();

        Carbon::setTestNow(Carbon::parse('2026-09-06 10:00:00', 'UTC'));
        $host = $this->seedHost();
        $this->creditLedger($host, self::TIER_DIAMONDS, Carbon::now());

        $this->runEngine($host);

        // the level pays the host 100 USD (host_usd, an absolute amount since 11-11).
        // Streamed nothing: the level's hours and days are not met, so nothing (not the 100).
        $row = $this->targetRows($host)->first();
        $this->assertNotNull($row);
        $this->assertNotNull($row->target_id, 'the diamonds reached the level: the 0 is the hours and days, not a level missed');
        $this->assertEqualsWithDelta(
            0.0,
            (float) $row->user_obtain,
            0.0001,
            'A daily host who never went live was paid an hours or days share - the withdrawn '
            . '2026-09-06 waiver has come back.'
        );
    }

    public function test_a_monthly_window_still_withholds_the_shares_whose_requirements_were_missed(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-06 10:00:00', 'UTC'));
        $this->setPeriod(TargetPeriod::MONTHLY);
        $this->makeTier();

        $host = $this->seedHost();
        $this->creditCounter($host, self::TIER_DIAMONDS, Carbon::now());

        $this->runEngine($host);

        $row = $this->targetRows($host)->first();
        $this->assertNotNull($row);
        $this->assertNotNull($row->target_id, 'the diamonds reached the level: the 0 is the hours and days, not a level missed');
        $this->assertEqualsWithDelta(
            0.0,
            (float) $row->user_obtain,
            0.0001,
            'Over a month the hours and days are real conditions: a host who met neither is paid '
            . 'nothing for the level (owner 2026-11-11), whatever his diamonds.'
        );
    }

    /** a requirement of 0 is met by a host who streamed nothing: the level asks for the other one only */
    public static function oneConditionMet(): array
    {
        return [
            'the hours only (days asked)' => [0, 20, 0.0],
            'the days only (hours asked)' => [100, 0, 0.0],
            'both (nothing asked): the control' => [0, 0, 100.0],
        ];
    }

    /**
     * Jamal 11-17: the hours AND the days are the condition - a host who meets one of them only is paid nothing for the level (a mutant that
     * read them as "or" lived). The control (both met) is paid the whole 100, so the zeros are the condition and not a level missed.
     *
     * @dataProvider oneConditionMet
     */
    public function test_a_host_who_meets_one_of_hours_and_days_only_is_paid_nothing_for_the_level(int $hours, int $days, float $paid): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-06 10:00:00', 'UTC'));
        $this->setPeriod(TargetPeriod::MONTHLY);
        $this->makeTier($hours, $days);

        $host = $this->seedHost();
        $this->creditCounter($host, self::TIER_DIAMONDS, Carbon::now());

        $this->runEngine($host);

        $row = $this->targetRows($host)->first();
        $this->assertNotNull($row);
        $this->assertNotNull($row->target_id, 'the diamonds reached the level');
        $this->assertEqualsWithDelta($paid, (float) $row->user_obtain, 0.0001);
    }
}
