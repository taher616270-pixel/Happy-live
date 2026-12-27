<?php

namespace Modules\AgencyApp\Tests\Feature\Targets;

use Modules\AgencyApp\Console\UpdateUserSalaries;
use Modules\AgencyApp\Jobs\ProcessTargetDiamonds;
use Modules\Wallet\Jobs\UpdateUserWalletBalances;
use Modules\AgencyApp\Entities\Target;
use Modules\AgencyApp\Entities\TargetGeneration;
use App\Models\User;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Modules\AgencyApp\Support\TargetPeriod;
use Carbon\Carbon;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * What happens to a target window AT THE MOMENT IT CLOSES.
 *
 * AgencyTargetPeriodEngineTest already proves the windows are cut correctly and
 * that two of them do not overwrite each other. It proves all of that by
 * calling HostEarningsService directly, which is the one thing production never
 * does: production reaches the engine through `users:update-salaries`, a sweep
 * that fires every ten minutes and only over hosts carrying
 * target_earning_needs_update = 1 - a bit raised by receiving a gift and by nothing else.
 *
 * Those two facts are what this file is about. A monthly window is closed by
 * `users:reset-monthly-diamond`, which runs at 00:00 on the 1st and recalculates
 * the month that just ended, so under the default period the last minutes of the
 * window and the final hours of a quiet host are both picked up. No such pass
 * existed for a daily, weekly or fifteen-day window, and the numbers below are
 * what that costs a host in dollars.
 */
class DailyWindowIntegrityTest extends AgencyRegressionTestCase
{

    /** 500,000 diamonds at 1,000 per USD against a 20% tier = a $100.00 tier. */
    private const TIER_DIAMONDS = 500000;

    private int $agencyId;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'targets', 'user_target_earnings', 'user_target', 'settings',
            'live_times', 'users_joined_agencies', 'gift_logs', 'agencies',
        ] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }

        if (!Schema::hasColumn('user_target_earnings', 'period_start')) {
            $this->markTestSkipped('user_target_earnings.period_start missing - run the period-window migration.');
        }

        // FIXED TO SUM TO 100 (owner, 2026-09-23, unified-earnings-engine step
        // 6). This used to be diamonds=40/hours=20/days=15 (75 total) "on
        // purpose, not 100" - chosen so the diamonds-only, diamonds+hours,
        // diamonds+days and full payouts were all distinguishable dollar
        // figures, letting a test say WHICH share was lost rather than only
        // that the total was wrong. That reasoning still holds; the total
        // does not need to be 75 to get it. diamonds=40/hours=25/days=35 sums
        // to 100 - the total is now a real value (the full $100.00 tier, not
        // 75% of it) - and keeps every combination distinct: D=40, H=25,
        // Y=35, D+H=65, D+Y=75, H+Y=60, D+H+Y=100. Every dollar figure below
        // was recomputed BY HAND against this split, never by running the
        // engine and copying its output - see SalaryEngineCharacterizationTest
        // for why that distinction matters.
        $this->setSetting('timezone', 'UTC');
        $this->setSetting('diamonds', '40');
        $this->setSetting('hours', '25');
        $this->setSetting('days', '35');
        $this->setSetting('agency_target_diamonds_per_usd', '1000');
        $this->setSetting('all_target_or_nothing', 'false');
        $this->setSetting(AgencyTargetPeriod::SETTING_KEY, TargetPeriod::DAILY);

        // getTarget() is table-wide; a stray tier would silently replace the
        // fixture. DatabaseTransactions rolls this back.
        // No purge needed: Target::currentLadder() only ever reads the LATEST
        // generation (voice-room/meow-live-backend#154 step 3), so a fresh
        // TargetGeneration::startNew() call in this test automatically
        // supersedes whatever an earlier test left behind - and `targets`
        // is DELETE-blocked by trigger now anyway.

        // The sweep is a no-op unless the host-agency feature is on.
        Cache::put('host_agency', true);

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
        // BOTH slots: this writes the row directly, so it never reaches
        // SettingObserver - and a key read from the namespaced slot
        // (Common::settingCacheKey) keeps its previous answer if only the bare
        // name is forgotten.
        \App\Helpers\Common::forgetSettingCaches($key);
    }

    /**
     * A tier reachable inside one day: 5 live hours and 1 live day, both of
     * which a daily window can actually hold.
     */
    private function makeTier(): Target
    {
        // TargetGeneration::startNew(), not Target::create(): a tier row can
        // never be inserted without a generation any more (voice-room/
        // meow-live-backend#154 step 3 - a BEFORE INSERT trigger refuses it).
        $generation = TargetGeneration::startNew([[
            'diamonds' => self::TIER_DIAMONDS,
            'usd' => 20,
            'agency_share' => 10,
            'db_percentage' => 3,
            'hours' => 5,
            'days' => 1,
            'moment' => '0,0,0',
            'reel' => '0,0,0',
        ]], Carbon::create(2020, 1, 1));

        return Target::where('generation_id', $generation->id)->firstOrFail();
    }

    private function seedHost(): User
    {
        $host = $this->makeUser([
            'agency_id' => $this->agencyId,
            'type_user' => 1,
            'monthly_days' => 0,
            'target_earning_needs_update' => 0,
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

    /**
     * A gift, exactly as production records one: the ledger row plus the dirty
     * bit that is the only thing putting this host into the next sweep.
     */
    private function receiveGift(User $host, int $diamonds, Carbon $at): void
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

        DB::table('users')->where('id', $host->id)->update(['target_earning_needs_update' => 1]);
    }

    /** One live session. Nothing about going live raises target_earning_needs_update. */
    private function goLive(User $host, float $hours, Carbon $at): void
    {
        DB::table('live_times')->insert([
            'uid' => $host->id,
            'user_id' => $host->id,
            'start_time' => $at->getTimestamp(),
            'end_time' => (string) $at->copy()->addHours((int) $hours)->getTimestamp(),
            'hours' => $hours,
            'days' => 1,
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }

    /** The scheduled ten-minute sweep, at the current test clock. */
    private function runScheduledSweep(): void
    {
        Artisan::call('users:update-salaries');
    }

    /** The pass that closes a window which has just ended. */
    private function runWindowClose(): void
    {
        Artisan::call('agencies:close-target-window');
    }

    /** @var array<int, float> earning_usd credited to each wallet, by user id */
    private array $credited = [];

    /**
     * What UserEarningsObserver actually hands the wallet: new earning_usd minus old,
     * summed over every UpdateUserWalletBalances job that runs (queue is sync).
     */
    private function recordSalaryCredits(): void
    {
        Queue::before(function (JobProcessing $event) {
            $job = unserialize($event->job->payload()['data']['command']);
            if ($job instanceof UpdateUserWalletBalances) {
                $read = fn () => [$this->userId, $this->newData, $this->oldData];
                [$userId, $new, $old] = \Closure::bind($read, $job, UpdateUserWalletBalances::class)();
                $this->credited[$userId] = ($this->credited[$userId] ?? 0)
                    + (float) ($new['user_target_earning'] ?? $new['sallary'] ?? 0) - (float) ($old['user_target_earning'] ?? $old['sallary'] ?? 0); // legacy-alias: queued payloads may still carry the old key
            }
        });
    }

    private function salaryRow(User $host, string $periodStart): ?object
    {
        return DB::table('user_target_earnings')
            ->where('user_id', $host->id)
            ->where('period_start', $periodStart)
            ->first();
    }

    // ------------------------------------------------------------------ 1

    /**
     * The last ten minutes of a daily window.
     *
     * The sweep fires on the ten-minute mark, so 23:50 is the last one that can
     * still see today. A gift at 23:55 raises the dirty bit, the 00:00 sweep
     * consumes that bit - and spends it on TOMORROW's window, because
     * HostEarningsService derives its bounds from "now". Yesterday's row is
     * never looked at again by anything.
     *
     * In money: the host crossed a $100.00 tier at 23:55 and the closed window
     * paid $0.00.
     */
    public function test_diamonds_received_after_the_last_sweep_of_a_daily_window_are_still_counted(): void
    {
        $this->makeTier();

        Carbon::setTestNow(Carbon::parse('2026-09-06 09:00:00', 'UTC'));
        $host = $this->seedHost();

        // 23:50 - the last scheduled sweep inside the window. The host is one
        // diamond short of the tier, so the window is worth nothing yet.
        Carbon::setTestNow(Carbon::parse('2026-09-06 23:50:00', 'UTC'));
        $this->goLive($host, 6, Carbon::parse('2026-09-06 12:00:00', 'UTC'));
        $this->receiveGift($host, self::TIER_DIAMONDS - 1, Carbon::now());
        $this->runScheduledSweep();

        $this->assertSame(
            0.0,
            round((float) $this->salaryRow($host, '2026-09-06')?->earning_usd, 2),
            'Below the tier: nothing is owed yet.'
        );

        // 23:55 - one diamond arrives and the host is over the tier.
        Carbon::setTestNow(Carbon::parse('2026-09-06 23:55:00', 'UTC'));
        $this->receiveGift($host, 1, Carbon::now());

        // 00:00 - the next scheduled sweep. It belongs to 2026-09-07.
        Carbon::setTestNow(Carbon::parse('2026-09-07 00:00:00', 'UTC'));
        $this->runScheduledSweep();
        $this->runWindowClose();

        $closed = $this->salaryRow($host, '2026-09-06');

        $this->assertNotNull($closed, 'The window that just closed must have a salary row.');
        $this->assertSame(
            (float) self::TIER_DIAMONDS,
            (float) $closed->achieved_diamond,
            'All 500,000 diamonds of 2026-09-06 belong to 2026-09-06, including the ones that '
            . 'arrived after the last ten-minute sweep of the day.'
        );

        // diamonds 40% + hours 25% (6 live hours against a 5-hour requirement,
        // met) + days 35% (1 live day against a 1-day requirement, met) =
        // 1.00 of a $100.00 tier - every requirement was met, so the FULL
        // tier is owed.
        $this->assertSame(
            100.0,
            round((float) $closed->earning_usd, 2),
            'The host cleared the tier inside the window and must be paid for it: $0.00 -> $100.00.'
        );
    }

    // ------------------------------------------------------------------ 2

    /**
     * Hours earned after the last gift of the window.
     *
     * The engine only ever runs for a host who has just received a gift, so the
     * live hours written into the salary row are the hours as of the last gift,
     * not as of the window's end. Under a monthly window the month-close pass
     * restates them; under a daily one nothing did, and the hours share of the
     * tier was never paid.
     */
    public function test_hours_completed_after_the_last_gift_of_a_daily_window_are_still_paid(): void
    {
        $this->makeTier();

        Carbon::setTestNow(Carbon::parse('2026-09-06 08:00:00', 'UTC'));
        $host = $this->seedHost();

        // 08:00 - the host clears the whole tier in diamonds with 1 hour live.
        $this->goLive($host, 1, Carbon::now());
        $this->receiveGift($host, self::TIER_DIAMONDS, Carbon::now());

        Carbon::setTestNow(Carbon::parse('2026-09-06 08:10:00', 'UTC'));
        $this->runScheduledSweep();

        $row = $this->salaryRow($host, '2026-09-06');
        $this->assertNotNull($row);
        // Owner 11-11: a tier pays its amount whole, its hours and days are conditions (no longer weights that paid a part: the $75 of
        // diamonds 40% + days 35% this test once read). The 5-hour condition is not met yet: nothing (engine reds card, 11-19).
        $this->assertSame(
            0.0,
            round((float) $row->earning_usd, 2),
            'the 5-hour condition is not met yet: the tier pays nothing until it is.'
        );

        // Five more hours live before the day ends, and not one more gift. The
        // dirty bit was cleared by the sweep above and going live never raises it.
        Carbon::setTestNow(Carbon::parse('2026-09-06 18:00:00', 'UTC'));
        $this->goLive($host, 5, Carbon::now());

        Carbon::setTestNow(Carbon::parse('2026-09-07 00:00:00', 'UTC'));
        $this->runScheduledSweep();
        $this->runWindowClose();

        $closed = $this->salaryRow($host, '2026-09-06');

        $this->assertSame(
            6,
            (int) $closed->achieved_hours,
            'Six live hours inside the window, whatever the host was gifted for them.'
        );
        $this->assertSame(
            100.0,
            round((float) $closed->earning_usd, 2),
            'The hours requirement was met before the window closed, so the hours share is owed: '
            . '$75.00 -> $100.00. Losing it costs this host $25.00 on this one day.'
        );
    }

    // ------------------------------------------------------------------ 3

    /**
     * A host who went live all day and was gifted nothing.
     *
     * Not a payout on its own - no diamonds, no tier, no money. It is the
     * window's record of the hours and days the host did serve, which every
     * host-center screen reads. Under a daily period that record did not exist
     * at all: the engine is entered through a gift and through nothing else.
     */
    public function test_a_window_a_host_streamed_through_without_gifts_is_still_recorded(): void
    {
        $this->makeTier();

        Carbon::setTestNow(Carbon::parse('2026-09-06 09:00:00', 'UTC'));
        $host = $this->seedHost();
        $this->goLive($host, 7, Carbon::now());

        Carbon::setTestNow(Carbon::parse('2026-09-06 23:50:00', 'UTC'));
        $this->runScheduledSweep();

        Carbon::setTestNow(Carbon::parse('2026-09-07 00:00:00', 'UTC'));
        $this->runScheduledSweep();
        $this->runWindowClose();

        $closed = $this->salaryRow($host, '2026-09-06');

        $this->assertNotNull(
            $closed,
            'Seven live hours is a window that happened. A gift-driven engine records nothing for it.'
        );
        $this->assertSame(7, (int) $closed->achieved_hours);
        $this->assertSame(0.0, round((float) $closed->earning_usd, 2), 'No diamonds, no tier, no money.');
    }

    // ------------------------------------------------------------------ 4

    /**
     * The close pass must not reach back past the window that just ended.
     *
     * This is the whole safety argument for scheduling it. A pass that walked
     * every open window would restate amounts hosts have already been credited
     * with in their wallets, which is an owner decision and not a bug fix.
     */
    public function test_the_close_pass_never_touches_a_window_older_than_the_one_that_just_ended(): void
    {
        $this->makeTier();

        Carbon::setTestNow(Carbon::parse('2026-09-04 10:00:00', 'UTC'));
        $host = $this->seedHost();
        $this->receiveGift($host, self::TIER_DIAMONDS, Carbon::now());
        $this->runScheduledSweep();

        // A late gift on the 4th that the 4th never saw - exactly the loss
        // test 1 is about, but two windows in the past by the time we close.
        Carbon::setTestNow(Carbon::parse('2026-09-04 23:55:00', 'UTC'));
        $this->receiveGift($host, 9_000_000, Carbon::now());

        $before = (float) $this->salaryRow($host, '2026-09-04')->earning_usd;

        Carbon::setTestNow(Carbon::parse('2026-09-07 00:00:00', 'UTC'));
        $this->runWindowClose();

        $this->assertSame(
            $before,
            (float) $this->salaryRow($host, '2026-09-04')->earning_usd,
            'The 4th is history. Repairing it retroactively changes an amount already paid out '
            . 'and is the owner\'s call, not the scheduler\'s.'
        );
    }

    /**
     * Under the default period the close pass must do nothing at all, because
     * `users:reset-monthly-diamond` already closes a month at 00:00 on the 1st.
     * Two passes over the same window is two chances to restate a settled row.
     */
    public function test_the_close_pass_is_inert_while_the_period_is_monthly(): void
    {
        $this->setSetting(AgencyTargetPeriod::SETTING_KEY, TargetPeriod::MONTHLY);
        $this->makeTier();

        Carbon::setTestNow(Carbon::parse('2026-09-06 10:00:00', 'UTC'));
        $host = $this->seedHost();

        Carbon::setTestNow(Carbon::parse('2026-09-07 00:00:00', 'UTC'));
        $this->runWindowClose();

        $this->assertSame(
            0,
            DB::table('user_target_earnings')->where('user_id', $host->id)->count(),
            'Monthly is closed by users:reset-monthly-diamond. This command must stay out of it.'
        );
    }

    // ------------------------------------------------------------------ 5

    /**
     * FIXED (voice-room/meow-live-backend#17, owner-approved). agencies.target_usd
     * under a daily period.
     *
     * The three user_target triggers were re-pointed on 2026-09-06 from
     * `add_month = MONTH(CURDATE())` to `CURDATE() BETWEEN period_start AND
     * period_end`, and their body is `SET target_usd = (SELECT SUM(...))` - a
     * full recompute, never a `+=`. Under that predicate, under a daily period,
     * every midnight dropped everything the agency earned on earlier days of the
     * SAME month: this test used to pin that exact defect (measured: $30 on day
     * one, $12 - not $42 - the moment day two's row existed).
     *
     * 2026_10_01_030000_widen_agency_target_trigger_to_calendar_month widened
     * the predicate to `period_start >= <first of this month> AND period_end <=
     * <last of this month>` - every window that closed earlier THIS month now
     * stays in the SUM, and a window from an EARLIER month still does not
     * (DailyWindowIntegrityTest's own month-boundary coverage - the weekly
     * tests below - is unaffected: this only widens what counts as "this
     * month's window", never what counts as "this month").
     */
    public function test_agency_target_usd_sums_every_window_closed_so_far_this_month(): void
    {
        $today = Carbon::today();
        // Guaranteed to stay inside the same calendar month as $today - every
        // Gregorian month has at least 28 days, so one of +1/-1 day always does.
        $otherDayThisMonth = $today->copy()->addDay()->isSameMonth($today)
            ? $today->copy()->addDay()
            : $today->copy()->subDay();

        $this->insertAgencyObtain(30.00, $today->format('Y-m-d'));

        $this->assertSame(
            30.0,
            round((float) DB::table('agencies')->where('id', $this->agencyId)->value('target_usd'), 2),
            'The live trigger fired and the agency shows the window it just wrote.'
        );

        $this->insertAgencyObtain(12.00, $otherDayThisMonth->format('Y-m-d'));

        $this->assertSame(
            42.0,
            round((float) DB::table('agencies')->where('id', $this->agencyId)->value('target_usd'), 2),
            'THE FIX: a second daily window closed earlier this month must still be summed in - '
            . '30 + 12 = 42, never reset to only the window just written.'
        );
    }

    // ------------------------------------------------------------------ 6

    /**
     * A weekly window that opens in one month and closes in the next
     * (voice-room/meow-live-backend#48).
     *
     * Sun 2026-08-30 .. Sat 2026-09-05. The salary row is created by the creating
     * observer, which credits the whole of `earning_usd` to the wallet against an old
     * value of 0. The engine used to look its row up by the month it was RUNNING
     * in as well as by the window, so the first sweep of September missed the
     * August-filed row, opened a second one for the same window and credited the
     * same tier a second time.
     */
    public function test_a_weekly_window_across_a_month_end_keeps_one_salary_row_and_pays_once(): void
    {
        $this->setSetting(AgencyTargetPeriod::SETTING_KEY, TargetPeriod::WEEKLY);
        $this->makeTier();

        $this->recordSalaryCredits();

        Carbon::setTestNow(Carbon::parse('2026-08-31 09:00:00', 'UTC'));
        $host = $this->seedHost();
        $this->goLive($host, 6, Carbon::now());
        $this->receiveGift($host, self::TIER_DIAMONDS, Carbon::now());

        Carbon::setTestNow(Carbon::parse('2026-08-31 10:00:00', 'UTC'));
        $this->runScheduledSweep();

        Carbon::setTestNow(Carbon::parse('2026-09-01 10:00:00', 'UTC'));
        $this->receiveGift($host, 1, Carbon::now());

        Carbon::setTestNow(Carbon::parse('2026-09-01 10:10:00', 'UTC'));
        $this->runScheduledSweep();

        Carbon::setTestNow(Carbon::parse('2026-09-06 00:00:00', 'UTC'));
        $this->runWindowClose();

        $rows = DB::table('user_target_earnings')
            ->where('user_id', $host->id)
            ->where('period_start', '2026-08-30')
            ->get();

        $this->assertCount(1, $rows, 'One window is one salary row, whichever month the sweep runs in.');
        // 6 live hours (>= 5 req) and 1 live day (>= 1 req): both met, so the
        // full $100.00 tier is owed.
        $this->assertSame(100.0, round((float) $rows->sum('earning_usd'), 2));
        $this->assertSame(
            100.0,
            round((float) ($this->credited[$host->id] ?? 0), 2),
            'The $100.00 tier is credited to the wallet once, not once per calendar month the week touches.'
        );

        $this->assertSame(
            [8, 2026],
            [(int) $rows->first()->month, (int) $rows->first()->year],
            'A window is filed under the month its first day falls in.'
        );
        $this->assertSame(
            [8, 2026],
            array_map('intval', array_values((array) DB::table('user_target')
                ->where('user_id', $host->id)
                ->where('period_start', '2026-08-30')
                ->first(['add_month', 'add_year']))),
            'user_target files the same window under the same month as user_target_earnings.'
        );
    }

    // ------------------------------------------------------------------ 7

    public static function subMonthlyPeriods(): array
    {
        return [
            'daily (a client)' => [TargetPeriod::DAILY, '2026-09-08'],
            'weekly (demo)' => [TargetPeriod::WEEKLY, '2026-09-06'],
        ];
    }

    /**
     * The confirm button on the targets page (voice-room/meow-live-backend#106).
     *
     * TargetController::confirm dispatches ProcessTargetDiamonds, which closes
     * the open salary row (is_finished = 1) and consumes the tier from the
     * monthly counter. Under monthly that counter is what the next sweep reads,
     * so the tier is not matched again. Under daily and weekly the sweep reads
     * the gift ledger for the window, which nothing consumes: the next gift finds
     * no open row, creates one for the same window, and the creating observer
     * credits the whole tier a second time.
     *
     * @dataProvider subMonthlyPeriods
     */
    public function test_confirming_targets_inside_a_sub_monthly_window_does_not_pay_the_window_twice(string $period, string $day): void
    {
        $this->setSetting(AgencyTargetPeriod::SETTING_KEY, $period);
        $tier = $this->makeTier();
        $this->recordSalaryCredits();

        Carbon::setTestNow(Carbon::parse("{$day} 09:00:00", 'UTC'));
        $host = $this->seedHost();
        $this->goLive($host, 6, Carbon::now());
        $this->receiveGift($host, self::TIER_DIAMONDS, Carbon::now());

        Carbon::setTestNow(Carbon::parse("{$day} 10:00:00", 'UTC'));
        $this->runScheduledSweep();

        // An admin confirms a target edit.
        Carbon::setTestNow(Carbon::parse("{$day} 10:05:00", 'UTC'));
        (new ProcessTargetDiamonds($tier->fresh()))->handle();

        Carbon::setTestNow(Carbon::parse("{$day} 11:00:00", 'UTC'));
        $this->receiveGift($host, 1, Carbon::now());

        Carbon::setTestNow(Carbon::parse("{$day} 11:10:00", 'UTC'));
        $this->runScheduledSweep();

        $rows = DB::table('user_target_earnings')
            ->where('user_id', $host->id)
            ->where('period_start', $day)
            ->get();

        // 6 live hours (>= 5 req) and 1 live day (>= 1 req): both met, so the
        // full $100.00 tier is owed.
        $this->assertSame(
            100.0,
            round((float) ($this->credited[$host->id] ?? 0), 2),
            "One {$period} window reaching one \$100.00 tier is credited once; got rows "
            . $rows->map(fn ($r) => "#{$r->id} finished={$r->is_finished} earning_usd={$r->earning_usd}")->implode(', ')
        );
        $this->assertCount(1, $rows);
        $this->assertSame(0, (int) $rows->first()->is_finished);
    }

    /** The legitimate close stays: a monthly row is still closed and its tier consumed. */
    public function test_confirming_targets_still_closes_a_monthly_row(): void
    {
        $this->setSetting(AgencyTargetPeriod::SETTING_KEY, TargetPeriod::MONTHLY);
        $tier = $this->makeTier();

        Carbon::setTestNow(Carbon::parse('2026-09-08 10:00:00', 'UTC'));
        $host = $this->seedHost();

        $rowId = DB::table('user_target_earnings')->insertGetId([
            'user_id' => $host->id,
            'user_agency_id' => $this->agencyId,
            'month' => 9,
            'year' => 2026,
            'period_type' => TargetPeriod::MONTHLY,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'target_id' => $tier->id,
            'is_finished' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        (new ProcessTargetDiamonds($tier->fresh()))->handle();

        $this->assertSame(1, (int) DB::table('user_target_earnings')->where('id', $rowId)->value('is_finished'));
    }

    /**
     * The same button ran `users:update-salaries` through Artisan::call, which
     * never passes through the scheduler's withoutOverlapping() - so a click
     * during a scheduled sweep ran a second sweep over the same hosts.
     */
    public function test_the_salary_sweep_does_not_run_while_another_sweep_holds_it(): void
    {
        $this->setSetting(AgencyTargetPeriod::SETTING_KEY, TargetPeriod::DAILY);
        $this->makeTier();

        Carbon::setTestNow(Carbon::parse('2026-09-08 09:00:00', 'UTC'));
        $host = $this->seedHost();
        $this->receiveGift($host, self::TIER_DIAMONDS, Carbon::now());

        $held = Cache::lock(UpdateUserSalaries::LOCK, 60);
        $this->assertTrue($held->get());

        try {
            $this->runScheduledSweep();
        } finally {
            $held->release();
        }

        $this->assertNull(
            $this->salaryRow($host, '2026-09-08'),
            'A sweep started while another holds the lock must leave the hosts to the one running.'
        );

        $this->runScheduledSweep();

        $this->assertNotNull($this->salaryRow($host, '2026-09-08'), 'Once released, the next sweep runs.');
    }

    // ------------------------------------------------------------------ 8

    public static function allPeriods(): array
    {
        return [
            'daily (a client)' => [TargetPeriod::DAILY, '2026-09-08'],
            'weekly (demo)' => [TargetPeriod::WEEKLY, '2026-09-06'],
            'monthly (clients)' => [TargetPeriod::MONTHLY, '2026-09-08'],
        ];
    }

    /**
     * Under monthly the engine scores the counter, not the ledger; production's
     * gift path raises both, so the fixture does too.
     */
    private function receiveCountedGift(User $host, int $agencyId, int $diamonds, Carbon $at): void
    {
        $this->receiveGift($host, $diamonds, $at);

        DB::table('gift_logs')->where('receiver_id', $host->id)->latest('id')->limit(1)->update(['agency_id' => $agencyId]);

        $key = ['user_id' => $host->id, 'agency_id' => $agencyId, 'month' => $at->month, 'year' => $at->year];
        $current = (int) DB::table('monthly_diamond_receives')->where($key)->value('monthly_diamond_received');
        DB::table('monthly_diamond_receives')->updateOrInsert(
            $key,
            ['monthly_diamond_received' => $current + $diamonds, 'created_at' => $at, 'updated_at' => $at]
        );
    }

    /**
     * Leaving an agency and coming back inside the same window
     * (voice-room/meow-live-backend#116).
     *
     * UserHandling::changeUserAgency closes the host's open salary row. The
     * window's diamonds are not consumed by that - the ledger (daily/weekly) and
     * the per-agency counter (monthly) both keep them - so back in the same
     * agency, the next gift found no open row, created one, and the creating
     * observer credited the whole window again.
     *
     * @dataProvider allPeriods
     */
    public function test_leaving_and_rejoining_the_same_agency_inside_a_window_does_not_pay_it_twice(string $period, string $day): void
    {
        $this->setSetting(AgencyTargetPeriod::SETTING_KEY, $period);
        $this->makeTier();
        $this->recordSalaryCredits();
        $otherAgencyId = $this->insertAgency();
        $handling = app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class);

        Carbon::setTestNow(Carbon::parse("{$day} 09:00:00", 'UTC'));
        $host = $this->seedHost();
        $this->goLive($host, 6, Carbon::now());
        $this->receiveCountedGift($host, $this->agencyId, self::TIER_DIAMONDS, Carbon::now());

        Carbon::setTestNow(Carbon::parse("{$day} 10:00:00", 'UTC'));
        $this->runScheduledSweep();
        $paid = round((float) ($this->credited[$host->id] ?? 0), 2);
        $this->assertGreaterThan(0.0, $paid, 'The fixture must reach the tier.');

        Carbon::setTestNow(Carbon::parse("{$day} 10:30:00", 'UTC'));
        $handling->changeUserAgency($host, $otherAgencyId);
        $handling->changeUserAgency($host, $this->agencyId);

        Carbon::setTestNow(Carbon::parse("{$day} 11:00:00", 'UTC'));
        $this->receiveCountedGift($host, $this->agencyId, 1, Carbon::now());

        Carbon::setTestNow(Carbon::parse("{$day} 11:10:00", 'UTC'));
        $this->runScheduledSweep();

        $rows = DB::table('user_target_earnings')->where('user_id', $host->id)->where('period_start', $period === TargetPeriod::MONTHLY ? '2026-09-01' : $day)->get();

        $this->assertSame(
            $paid,
            round((float) ($this->credited[$host->id] ?? 0), 2),
            "The {$period} window was paid its tier (\${$paid}) before the host left; coming back must not pay it again. Rows: "
            . $rows->map(fn ($r) => "#{$r->id} agency={$r->user_agency_id} finished={$r->is_finished} earning_usd={$r->earning_usd}")->implode(', ')
        );
        $this->assertSame(1, $rows->where('is_finished', 0)->count(), 'One open row for the window, in the agency the host is in.');
    }

    public static function kickPeriods(): array
    {
        return [
            'monthly (clients)' => [TargetPeriod::MONTHLY, '2026-09-08', '2026-09-01'],
            'daily (a client)' => [TargetPeriod::DAILY, '2026-09-08', '2026-09-08'],
        ];
    }

    /**
     * Kicked out and taken back into the same agency inside the window.
     *
     * kickUserFromAgency() zeroes users.monthly_days (UserHandling::resetUserAgencyData),
     * and a monthly window scores its days share from that column. Reopening the paid
     * row and recomputing it with the days share gone lowered earning_usd, agency_earning_usd
     * and dB, and UserEarningsObserver::updating sent the negative diff to all three
     * wallets - money taken back from a host for being kicked, which the owner ruled
     * out (UserHandling.php:125-131).
     *
     * @dataProvider kickPeriods
     */
    public function test_being_kicked_and_taken_back_never_takes_back_what_the_window_already_paid(string $period, string $day, string $windowStart): void
    {
        $this->setSetting(AgencyTargetPeriod::SETTING_KEY, $period);
        $this->makeTier();
        $this->recordSalaryCredits();
        $handling = app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class);

        Carbon::setTestNow(Carbon::parse("{$day} 09:00:00", 'UTC'));
        $host = $this->seedHost();
        DB::table('users')->where('id', $host->id)->update(['monthly_days' => 3]);
        $host = $host->fresh();
        $this->goLive($host, 6, Carbon::now());
        $this->receiveCountedGift($host, $this->agencyId, self::TIER_DIAMONDS, Carbon::now());

        Carbon::setTestNow(Carbon::parse("{$day} 10:00:00", 'UTC'));
        $this->runScheduledSweep();
        $paid = round((float) ($this->credited[$host->id] ?? 0), 2);
        $this->assertGreaterThan(0.0, $paid, 'The fixture must reach the tier.');
        $before = DB::table('user_target_earnings')->where('user_id', $host->id)->where('period_start', $windowStart)->first();

        Carbon::setTestNow(Carbon::parse("{$day} 10:30:00", 'UTC'));
        $host = $host->fresh();
        $handling->kickUserFromAgency($host, 0, $this->agencyId);
        $host = $host->fresh();
        $handling->changeUserAgency($host, $this->agencyId, 1);

        // Several sweeps, not one: the first write after the reopen is not the only
        // one that recomputes the row from the reset days.
        foreach ([11, 12, 13] as $hour) {
            Carbon::setTestNow(Carbon::parse(sprintf('%s %02d:00:00', $day, $hour), 'UTC'));
            $this->receiveCountedGift($host, $this->agencyId, 1, Carbon::now());

            Carbon::setTestNow(Carbon::parse(sprintf('%s %02d:10:00', $day, $hour), 'UTC'));
            $this->runScheduledSweep();

            $after = DB::table('user_target_earnings')->where('id', $before->id)->first();

            $this->assertSame(
                $paid,
                round((float) ($this->credited[$host->id] ?? 0), 2),
                "The host must hold what the window already paid (sweep at {$hour}:10)."
            );
            foreach (['earning_usd', 'agency_earning_usd', 'bd_commission_usd', 'app_profit'] as $column) {
                $this->assertGreaterThanOrEqual(
                    (float) $before->{$column},
                    (float) $after->{$column},
                    "{$column} of an already-paid window went down after the host was taken back (sweep at {$hour}:10)."
                );
            }
        }
    }

    /**
     * A host moved to another agency inside a window carries his progress (owner 11-13, a_moved_host_carries_his_window): the new
     * agency's row is its own, and it records what the window had already paid, so the tier the window reached is paid ONCE, whichever
     * agency it was reached in. (This test once asked for a second full salary - "a different agency is a different salary" - which the
     * owner's decision replaced: engine reds card, 11-19.)
     */
    public function test_moving_to_a_different_agency_inside_a_window_pays_that_agency_its_own_row(): void
    {
        $this->setSetting(AgencyTargetPeriod::SETTING_KEY, TargetPeriod::DAILY);
        $this->makeTier();
        $this->recordSalaryCredits();
        $otherAgencyId = $this->insertAgency();

        Carbon::setTestNow(Carbon::parse('2026-09-08 09:00:00', 'UTC'));
        $host = $this->seedHost();
        $this->goLive($host, 6, Carbon::now());
        $this->receiveCountedGift($host, $this->agencyId, self::TIER_DIAMONDS, Carbon::now());

        Carbon::setTestNow(Carbon::parse('2026-09-08 10:00:00', 'UTC'));
        $this->runScheduledSweep();
        $paid = round((float) ($this->credited[$host->id] ?? 0), 2);
        $this->assertGreaterThan(0.0, $paid, 'The fixture must reach the tier.');

        (app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class))->changeUserAgency($host, $otherAgencyId);
        DB::table('users_joined_agencies')->insert([
            'agency_id' => $otherAgencyId, 'user_id' => $host->id, 'type' => 1,
            'join_date' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        Carbon::setTestNow(Carbon::parse('2026-09-08 11:00:00', 'UTC'));
        $this->receiveCountedGift($host, $otherAgencyId, self::TIER_DIAMONDS, Carbon::now());

        Carbon::setTestNow(Carbon::parse('2026-09-08 11:10:00', 'UTC'));
        $this->runScheduledSweep();

        $this->assertSame($paid, round((float) ($this->credited[$host->id] ?? 0), 2), 'the tier of the window is paid once, across the two agencies');
        $rows = DB::table('user_target_earnings')->where('user_id', $host->id)->where('period_start', '2026-09-08')->orderBy('id')->get();
        $this->assertSame([1, 0], $rows->pluck('is_finished')->map(fn ($v) => (int) $v)->all(), 'the first agency\'s row is closed, the new one open');
        $this->assertSame([$this->agencyId, $otherAgencyId], $rows->pluck('user_agency_id')->map(fn ($v) => (int) $v)->all(), 'the new agency has its own row');
        $this->assertSame((float) self::TIER_DIAMONDS, (float) $rows[1]->carried_diamonds, 'the new row carries the window\'s diamonds');
        $this->assertSame($paid, round((float) $rows[1]->carried_paid_host, 2), 'and what they had already paid the host');
    }

    /**
     * A monthly tier consumed by the confirm button, then earned a second time
     * from new diamonds, is a second salary - the closed row is NOT a baseline.
     */
    public function test_a_monthly_tier_earned_again_after_it_was_consumed_is_paid_again(): void
    {
        $this->setSetting(AgencyTargetPeriod::SETTING_KEY, TargetPeriod::MONTHLY);
        $tier = $this->makeTier();
        $this->recordSalaryCredits();

        Carbon::setTestNow(Carbon::parse('2026-09-08 09:00:00', 'UTC'));
        $host = $this->seedHost();
        $this->goLive($host, 6, Carbon::now());
        $this->receiveCountedGift($host, $this->agencyId, self::TIER_DIAMONDS, Carbon::now());

        Carbon::setTestNow(Carbon::parse('2026-09-08 10:00:00', 'UTC'));
        $this->runScheduledSweep();
        $paid = round((float) ($this->credited[$host->id] ?? 0), 2);
        $this->assertGreaterThan(0.0, $paid, 'The fixture must reach the tier.');

        (new ProcessTargetDiamonds($tier->fresh()))->handle();

        Carbon::setTestNow(Carbon::parse('2026-09-09 11:00:00', 'UTC'));
        $this->receiveCountedGift($host, $this->agencyId, self::TIER_DIAMONDS, Carbon::now());

        Carbon::setTestNow(Carbon::parse('2026-09-09 11:10:00', 'UTC'));
        $this->runScheduledSweep();

        $this->assertSame(2 * $paid, round((float) ($this->credited[$host->id] ?? 0), 2));
    }

    /**
     * The sweep read the counter before it locked the salary row. If the confirm
     * button's ProcessTargetDiamonds closed that row and consumed the tier in
     * between, the sweep found no open row and paid the tier again from the
     * figure it had read before the consumption.
     */
    public function test_a_tier_consumed_between_the_sweeps_read_and_its_row_lock_is_not_paid_twice(): void
    {
        $this->setSetting(AgencyTargetPeriod::SETTING_KEY, TargetPeriod::MONTHLY);
        $tier = $this->makeTier();
        $this->recordSalaryCredits();

        Carbon::setTestNow(Carbon::parse('2026-09-08 09:00:00', 'UTC'));
        $host = $this->seedHost();
        $this->goLive($host, 6, Carbon::now());
        $this->receiveCountedGift($host, $this->agencyId, self::TIER_DIAMONDS, Carbon::now());

        Carbon::setTestNow(Carbon::parse('2026-09-08 10:00:00', 'UTC'));
        $this->runScheduledSweep();
        $paid = round((float) ($this->credited[$host->id] ?? 0), 2);
        $this->assertGreaterThan(0.0, $paid, 'The fixture must reach the tier.');

        Carbon::setTestNow(Carbon::parse('2026-09-08 11:00:00', 'UTC'));
        $this->receiveCountedGift($host, $this->agencyId, 1, Carbon::now());

        $fired = false;
        DB::connection()->beforeExecuting(function (string $sql) use (&$fired, $tier) {
            if (!$fired && str_contains($sql, 'from `user_target_earnings`') && str_contains($sql, 'for update')) {
                $fired = true;
                (new ProcessTargetDiamonds($tier->fresh()))->handle();
            }
        });

        Carbon::setTestNow(Carbon::parse('2026-09-08 11:10:00', 'UTC'));
        $this->runScheduledSweep();

        $this->assertTrue($fired, 'The seam never fired, so the race was not exercised.');
        $this->assertSame(
            $paid,
            round((float) ($this->credited[$host->id] ?? 0), 2),
            'The tier was paid once and then consumed; the racing sweep must not pay it again.'
        );
    }

    private function insertAgencyObtain(float $amount, string $day): void
    {
        DB::table('user_target')->insert([
            'user_id' => 0,
            'agency_id' => $this->agencyId,
            'add_month' => (int) Carbon::parse($day)->month,
            'add_year' => (int) Carbon::parse($day)->year,
            'period_type' => TargetPeriod::DAILY,
            'period_start' => $day,
            'period_end' => $day,
            'agency_obtain' => $amount,
            'user_obtain' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

}
