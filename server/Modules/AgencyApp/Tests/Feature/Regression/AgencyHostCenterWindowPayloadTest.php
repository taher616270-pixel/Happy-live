<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use App\Models\User;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Modules\AgencyApp\Support\TargetPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The host-center card (POST /api/agencies/host-reports) has to describe ONE
 * window end to end.
 *
 * AgencyHostCenterTargetPeriodTest already pins achieved_diamonds to the
 * window. This pins the three figures beside it that were still the month's:
 *
 *   window_diamonds      the owner's report — the card printed the month's
 *                        117.2K while the period was daily.
 *   window_live_minutes  mic time, same story.
 *   window_salary        "الأرباح" on this card is not a wallet balance; it is
 *                        what the host earned FROM THE TARGET in this window.
 *                        user_target_earnings holds one open row per window since
 *                        2026_09_06_210000, and the month sum adds them all up.
 *   period_start/end     the bounds themselves, which were not shipped at all,
 *                        so the app had nothing to count down to.
 *
 * MONTHLY IS THE CASE THAT MUST NOT MOVE. Three of the four live clients
 * (all but one) run monthly; under it every window_* field must equal
 * the monthly field it sits beside, to the character, and the monthly fields
 * themselves must be untouched.
 */
class AgencyHostCenterWindowPayloadTest extends AgencyRegressionTestCase
{

    /** @var array<int, string> one bearer token per host, minted on first use */
    private array $tokens = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'agency_join_requests', 'gift_logs', 'user_target_earnings', 'live_times',
            'monthly_diamond_receives', 'settings', 'users_joined_agencies',
        ] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the QA schema.");
            }
        }

        if (!Schema::hasColumn('user_target_earnings', 'period_start')) {
            $this->markTestSkipped('user_target_earnings.period_start missing — run the period-window migrations.');
        }

        $this->setSetting('timezone', 'UTC');
        $this->setSetting('agency_target_diamonds_per_usd', '1000');
        $this->setSetting('hours_days', '2');

        // Fourth adversarial review, 2026-09-23 (HIGH-4): getTarget()'s salary
        // distribution ratio reads these three keys unconditionally; without
        // them the RBAC/validation-guard layer this test's requests pass
        // through returns 422 before the controller ever runs, failing all 7
        // cases here regardless of what each one asserts.
        $this->setSetting('diamonds', '100');
        $this->setSetting('hours', '0');
        $this->setSetting('days', '0');

        // getTarget() is table-wide; a stray tier would put the engine on the
        // achieved branch and rewrite the salary rows these tests seed.
        // No purge needed: Target::currentLadder() only ever reads the LATEST
        // generation (voice-room/meow-live-backend#154 step 3), so a fresh
        // TargetGeneration::startNew() call in this test automatically
        // supersedes whatever an earlier test left behind - and `targets`
        // is DELETE-blocked by trigger now anyway.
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
        // BOTH slots: this fixture writes the row directly, so it never
        // reaches SettingObserver, and the period is read from the
        // namespaced slot since #154 closed the cache spoof on it.
        \App\Helpers\Common::forgetSettingCaches($key);
    }

    private function setPeriod(string $type): void
    {
        $this->setSetting(AgencyTargetPeriod::SETTING_KEY, $type);
    }

    private function seedHost(int $agencyId): User
    {
        $host = User::factory()->create(['agency_id' => $agencyId, 'type_user' => 1, 'monthly_days' => 0]);

        DB::table('agency_join_requests')->insert([
            'user_id' => $host->id, 'agency_id' => $agencyId, 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // Without a membership row Carbon::parse(null) resolves to NOW and the
        // report range collapses to [now, end of month].
        DB::table('users_joined_agencies')->insert([
            'agency_id' => $agencyId,
            'user_id' => $host->id,
            'type' => 1,
            'join_date' => Carbon::now('UTC')->startOfMonth(),
            'created_at' => Carbon::now('UTC')->startOfMonth(),
            'updated_at' => Carbon::now('UTC')->startOfMonth(),
        ]);

        return $host->fresh();
    }

    private function creditLedger(User $host, int $agencyId, int $diamonds, Carbon $at): void
    {
        DB::table('gift_logs')->insert([
            'type' => 2, 'giftId' => 1, 'giftName' => 'QA', 'giftNum' => 1,
            'giftPrice' => $diamonds, 'roomowner_id' => 0, 'sender_id' => 0,
            'receiver_id' => $host->id, 'agency_id' => $agencyId,
            'is_play' => 2, 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    private function creditMicTime(User $host, float $hours, Carbon $at): void
    {
        DB::table('live_times')->insert([
            'uid' => $host->id,
            'hours' => $hours,
            'days' => 1,
            'start_time' => $at->getTimestamp(),
            'end_time' => (string) $at->copy()->addMinutes((int) round($hours * 60))->getTimestamp(),
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }

    /**
     * One open salary row, as the engine writes them: keyed by the window.
     */
    private function seedSalaryRow(User $host, int $agencyId, string $periodType, string $periodStart, float $salary, float $cut): void
    {
        DB::table('user_target_earnings')->insert([
            'user_id' => $host->id,
            'user_agency_id' => $agencyId,
            'month' => (int) Carbon::parse($periodStart)->month,
            'year' => (int) Carbon::parse($periodStart)->year,
            'period_type' => $periodType,
            'period_start' => $periodStart,
            'period_end' => Carbon::parse($periodStart)->endOfMonth()->toDateString(),
            'earning_usd' => $salary,
            'cut_amount' => $cut,
            'is_finished' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Stop the controller re-running HostEarningsService before the report.
     *
     * The controller guards that run with Cache::add() on a 30-second key;
     * occupying the key is the production path for "a run already happened",
     * not a hook invented for the test. Without it the engine would rewrite
     * the CURRENT window's salary row — correct in production, but it would
     * overwrite the fixture whose sum these assertions are about.
     *
     * Key unified 2026-09-20: dailyReport used to share 'cache-data-my-store-'
     * with UserController::user_statistic, so occupying either endpoint's
     * bucket silently throttled the other (voice-room/meow-live-backend
     * money-safety audit). user_statistic stopped calling the engine inline
     * entirely; dailyReport now shares users:update-salaries' own
     * {user}-{year}-{month} bucket instead of a private one, so the two
     * cannot both run the engine on the same host inside the same window.
     */
    private function freezeEarningsEngine(User $host): void
    {
        $now = now();
        Cache::put("cache-data-mystore-{$host->id}-{$now->year}-{$now->month}", true, now()->addMinutes(5));
    }

    private function report(User $host): \Illuminate\Testing\TestResponse
    {
        $token = $this->tokens[$host->id] ??= $host->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $host->id);

        return $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/agencies/host-reports', [
                'month' => now()->format('m'),
                'year' => now()->year,
            ]);
    }

    // ------------------------------------------------- 1. the countdown bounds

    public function test_a_daily_window_ships_bounds_the_app_can_count_down_to(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-09 13:00:00', 'UTC'));
        $this->setPeriod(TargetPeriod::DAILY);

        $agencyId = $this->insertAgency();
        $host = $this->seedHost($agencyId);

        $res = $this->report($host->fresh());
        $res->assertStatus(200);

        // An instant, not a bare date: a 'Y-m-d' end would leave the client to
        // guess both the time of day (00:00 or 23:59:59 — a day apart) and the
        // zone (a host on UTC+3 would count to the wrong moment).
        $res->assertJsonPath('data.period_start', '2026-09-09T00:00:00+00:00');
        $res->assertJsonPath('data.period_end', '2026-09-09T23:59:59+00:00');

        $start = Carbon::parse($res->json('data.period_start'));
        $end = Carbon::parse($res->json('data.period_end'));

        $this->assertSame(0, $end->getOffset(), 'the offset must be carried, not inferred');
        $this->assertSame(86399, (int) $start->diffInSeconds($end), 'a daily window is one day long');
        $this->assertSame(
            (10 * 3600) + (59 * 60) + 59,
            (int) Carbon::now()->diffInSeconds($end),
            'the countdown the app will render'
        );
    }

    public function test_a_monthly_window_ships_the_month_as_bounds(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-09 13:00:00', 'UTC'));
        $this->setPeriod(TargetPeriod::MONTHLY);

        $agencyId = $this->insertAgency();
        $host = $this->seedHost($agencyId);

        $res = $this->report($host->fresh());

        $res->assertStatus(200);
        $res->assertJsonPath('data.period_start', '2026-09-01T00:00:00+00:00');
        $res->assertJsonPath('data.period_end', '2026-09-30T23:59:59+00:00');
    }

    // ----------------------------- 2. diamonds and mic time follow the window

    public function test_a_daily_window_reports_todays_diamonds_and_mic_time_not_the_months(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-09 13:00:00', 'UTC'));
        $this->setPeriod(TargetPeriod::DAILY);

        $agencyId = $this->insertAgency();
        $host = $this->seedHost($agencyId);

        $this->creditLedger($host, $agencyId, 400000, Carbon::parse('2026-09-07 20:00:00', 'UTC'));
        $this->creditLedger($host, $agencyId, 111, Carbon::parse('2026-09-09 00:00:00', 'UTC'));
        $this->creditMicTime($host, 2.5, Carbon::parse('2026-09-07 20:00:00', 'UTC'));
        $this->creditMicTime($host, 1.25, Carbon::parse('2026-09-09 09:00:00', 'UTC'));

        // The counter that the card used to be fed from holds the whole month.
        $this->creditCounterForMonth($host, $agencyId, 400111);

        $res = $this->report($host->fresh());
        $res->assertStatus(200);

        // Unchanged: the month's figures still feed the tables on the same
        // screen (daly_reports and the monthly section).
        $res->assertJsonPath('data.diamonds', '400.1K');
        $res->assertJsonPath('data.live_minutes', '03:45:00');

        // The card: today only.
        $res->assertJsonPath('data.window_diamonds', '111');
        $res->assertJsonPath('data.window_live_minutes', '01:15:00');
        $res->assertJsonPath('data.target_period', TargetPeriod::DAILY);

        // window_diamonds is achieved_diamonds, abbreviated — one window, one
        // diamond total, never two readings of it on one screen.
        $this->assertSame(111, $res->json('data.achieved_diamonds'));
    }

    // ------------------------------------------- 3. earnings follow the window

    public function test_a_daily_window_reports_the_earnings_of_todays_window_only(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-09 13:00:00', 'UTC'));
        $this->setPeriod(TargetPeriod::DAILY);

        $agencyId = $this->insertAgency();
        $host = $this->seedHost($agencyId);
        $this->freezeEarningsEngine($host);

        // Yesterday was a paid window; today is a smaller one. The month sum
        // adds both, which is what the card was printing.
        $this->seedSalaryRow($host, $agencyId, TargetPeriod::DAILY, '2026-09-08', 12.5, 4);
        $this->seedSalaryRow($host, $agencyId, TargetPeriod::DAILY, '2026-09-09', 3.25, 1);

        $res = $this->report($host->fresh());
        $res->assertStatus(200);

        // Unchanged: user_salary is still the month.
        $res->assertJsonPath('data.user_salary.salary', 15.75);
        $res->assertJsonPath('data.user_salary.cut_amount', 5);

        // The card: what the host earned from the target TODAY.
        $res->assertJsonPath('data.window_salary', 3.25);
        $res->assertJsonPath('data.window_cut_amount', 1);
    }

    public function test_a_daily_window_with_no_earnings_yet_does_not_show_yesterdays(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-09 13:00:00', 'UTC'));
        $this->setPeriod(TargetPeriod::DAILY);

        $agencyId = $this->insertAgency();
        $host = $this->seedHost($agencyId);
        $this->freezeEarningsEngine($host);

        $this->seedSalaryRow($host, $agencyId, TargetPeriod::DAILY, '2026-09-08', 12.5, 4);

        $res = $this->report($host->fresh());

        $res->assertStatus(200);
        $res->assertJsonPath('data.user_salary.salary', 12.5);
        $res->assertJsonPath('data.window_salary', 0);
        $res->assertJsonPath('data.window_cut_amount', 0);
    }

    // ------------------------------------------- the case that must not move

    public function test_a_monthly_period_mirrors_every_existing_figure_exactly(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-09 13:00:00', 'UTC'));
        $this->setPeriod(TargetPeriod::MONTHLY);

        $agencyId = $this->insertAgency();
        $host = $this->seedHost($agencyId);
        $this->freezeEarningsEngine($host);

        $this->creditLedger($host, $agencyId, 400000, Carbon::parse('2026-09-07 20:00:00', 'UTC'));
        $this->creditLedger($host, $agencyId, 111, Carbon::parse('2026-09-09 00:00:00', 'UTC'));
        $this->creditMicTime($host, 2.5, Carbon::parse('2026-09-07 20:00:00', 'UTC'));
        $this->creditMicTime($host, 1.25, Carbon::parse('2026-09-09 09:00:00', 'UTC'));
        $this->creditCounterForMonth($host, $agencyId, 400111);
        $this->seedSalaryRow($host, $agencyId, TargetPeriod::MONTHLY, '2026-09-01', 15.75, 5);

        $res = $this->report($host->fresh());
        $res->assertStatus(200);
        $data = $res->json('data');

        // The monthly figures themselves, to the character: three of the four
        // live clients read these.
        $this->assertSame('400.1K', $data['diamonds']);
        $this->assertSame('03:45:00', $data['live_minutes']);
        $this->assertSame(15.75, $data['user_salary']['salary']);
        $this->assertSame(5, $data['user_salary']['cut_amount']);

        // And under monthly the window IS the month — every new field equals
        // the one it sits beside.
        $this->assertSame($data['diamonds'], $data['window_diamonds']);
        $this->assertSame($data['live_minutes'], $data['window_live_minutes']);
        $this->assertSame($data['user_salary']['salary'], $data['window_salary']);
        $this->assertSame($data['user_salary']['cut_amount'], $data['window_cut_amount']);
    }

    public function test_an_unset_period_setting_mirrors_the_month_like_monthly(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-09 13:00:00', 'UTC'));
        DB::table('settings')->where('key', AgencyTargetPeriod::SETTING_KEY)->delete();
        Cache::forget(AgencyTargetPeriod::SETTING_KEY);

        $agencyId = $this->insertAgency();
        $host = $this->seedHost($agencyId);
        $this->freezeEarningsEngine($host);

        $this->creditLedger($host, $agencyId, 400000, Carbon::parse('2026-09-07 20:00:00', 'UTC'));
        $this->creditMicTime($host, 2.5, Carbon::parse('2026-09-07 20:00:00', 'UTC'));
        $this->seedSalaryRow($host, $agencyId, TargetPeriod::MONTHLY, '2026-09-01', 9.5, 2);

        $res = $this->report($host->fresh());
        $data = $res->json('data');

        $res->assertStatus(200);
        $res->assertJsonPath('data.target_period', TargetPeriod::MONTHLY);
        $this->assertSame($data['diamonds'], $data['window_diamonds']);
        $this->assertSame($data['live_minutes'], $data['window_live_minutes']);
        $this->assertSame(9.5, $data['window_salary']);
        $this->assertSame(2, $data['window_cut_amount']);
    }

    // ------------------------------------- the diamonds as numbers (11-20)

    /**
     * `diamonds`, `window_diamonds` and each day's `diamonds` are text the server shortened ("400.1K"), which the app cannot read back as a
     * number (it showed 0). The same figures ride as whole numbers next to them; the text keys keep name, value and place for old builds.
     */
    public function test_the_diamonds_ride_as_whole_numbers_next_to_the_text_old_builds_read(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-09 13:00:00', 'UTC'));
        $this->setPeriod(TargetPeriod::DAILY);

        $agencyId = $this->insertAgency();
        $host = $this->seedHost($agencyId);

        $this->creditLedger($host, $agencyId, 400000, Carbon::parse('2026-09-07 20:00:00', 'UTC'));
        $this->creditLedger($host, $agencyId, 111, Carbon::parse('2026-09-09 00:00:00', 'UTC'));
        $this->creditCounterForMonth($host, $agencyId, 400111);

        $res = $this->report($host->fresh());
        $res->assertStatus(200);
        $data = $res->json('data');

        $this->assertSame(400111, $data['diamonds_raw'], 'the month, whole');
        $this->assertSame(111, $data['window_diamonds_raw'], "the window (today), whole: the card's figure");
        $this->assertSame($data['achieved_diamonds'], $data['window_diamonds_raw']);

        $days = collect($data['daly_reports'])->keyBy('day');
        $this->assertSame(400000, $days['07-09']['diamonds_raw']);
        $this->assertSame(111, $days['09-09']['diamonds_raw']);
        $this->assertSame(0, $days['08-09']['diamonds_raw']);

        // the old keys, untouched
        $this->assertSame('400.1K', $data['diamonds']);
        $this->assertSame('111', $data['window_diamonds']);
        $this->assertSame('400K', $days['07-09']['diamonds']);

        // appended: every key an old build reads keeps its place, the new ones come after all of them
        $keys = array_keys($data);
        $this->assertSame(['diamonds_raw', 'window_diamonds_raw'], array_slice($keys, -2));
        $this->assertSame(['day', 'live_minutes', 'live_minutes_formatted', 'diamonds', 'is_active_day', 'diamonds_raw'], array_keys($days['07-09']));
    }

    public function test_under_a_monthly_window_the_raw_window_is_the_raw_month(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-09 13:00:00', 'UTC'));
        $this->setPeriod(TargetPeriod::MONTHLY);

        $agencyId = $this->insertAgency();
        $host = $this->seedHost($agencyId);
        $this->creditLedger($host, $agencyId, 400000, Carbon::parse('2026-09-07 20:00:00', 'UTC'));
        $this->creditLedger($host, $agencyId, 111, Carbon::parse('2026-09-09 00:00:00', 'UTC'));

        $data = $this->report($host->fresh())->assertStatus(200)->json('data');

        $this->assertSame(400111, $data['diamonds_raw']);
        $this->assertSame(400111, $data['window_diamonds_raw']);
    }

    private function creditCounterForMonth(User $host, int $agencyId, int $diamonds): void
    {
        MonthlyDiamondReceive::create([
            'user_id' => $host->id,
            'agency_id' => $agencyId,
            'month' => (int) now()->month,
            'year' => (int) now()->year,
            'monthly_diamond_received' => $diamonds,
        ]);
    }
}
