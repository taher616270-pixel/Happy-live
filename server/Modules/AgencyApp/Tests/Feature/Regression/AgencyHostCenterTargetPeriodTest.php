<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\AgencyApp\Entities\Target;
use Modules\AgencyApp\Entities\TargetGeneration;
use App\Models\User;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Modules\AgencyApp\Support\TargetPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "التارجت المحقق" on the host-center screen (POST /api/agencies/host-reports)
 * must belong to the window the agency target actually runs on.
 *
 * Reported by the owner and reproduced here: with agency_target_period = daily
 * the card kept adding yesterday and the day before into today. The engine was
 * already right — HostEarningsService scores each window on
 * DiamondReadService — but the screen was reading
 * users.monthly_diamond_received, a counter keyed (month, year) that has no
 * resolution finer than a month and therefore can only ever answer "this month
 * so far". A daily card fed by a monthly counter resets on the 1st, not at
 * 00:00 UTC.
 *
 * The same mismatch reached the tier: user_target was looked up by
 * (add_month, add_year), a key every window of the month shares, so
 * percentage_achieved on a quiet day showed the last day that happened to hit
 * a tier.
 *
 * MONTHLY IS THE NO-OP CASE and is asserted as hard as the bug is: under the
 * default period the card must still read the counter, verbatim, including the
 * counter's known drift from the ledger — otherwise turning the setting to
 * monthly would silently move numbers on five live databases.
 */
class AgencyHostCenterTargetPeriodTest extends AgencyRegressionTestCase
{

    private const TIER_DIAMONDS = 500000;

    /** @var array<int, string> one bearer token per host, minted on first use */
    private array $tokens = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'agency_join_requests', 'gift_logs', 'targets', 'user_target',
            'user_target_earnings', 'live_times', 'monthly_diamond_receives',
            'settings', 'users_joined_agencies',
        ] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in meow_qa_test.");
            }
        }

        if (!Schema::hasColumn('user_target', 'period_start')) {
            $this->markTestSkipped('user_target.period_start missing — run the period-window migration.');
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

        // getTarget() and the next-tier read are table-wide, so a stray tier in
        // the QA schema would replace the fixture. DatabaseTransactions rolls
        // this back.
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
            'hours' => 100,
            'days' => 20,
            'moment' => '5,5,5',
            'reel' => '5,5,5',
        ]], Carbon::create(2020, 1, 1));

        return Target::where('generation_id', $generation->id)->firstOrFail();
    }

    private function seedHost(int $agencyId): User
    {
        $host = User::factory()->create(['agency_id' => $agencyId, 'type_user' => 1, 'monthly_days' => 0]);

        DB::table('agency_join_requests')->insert([
            'user_id' => $host->id, 'agency_id' => $agencyId, 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // Without a membership row Carbon::parse(null) resolves to NOW and the
        // engine's window collapses to [now, end of period].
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

    /** The per-gift ledger every sub-monthly window is scored on. */
    private function creditLedger(User $host, int $agencyId, int $diamonds, Carbon $at): void
    {
        DB::table('gift_logs')->insert([
            'type' => 2, 'giftId' => 1, 'giftName' => 'QA', 'giftNum' => 1,
            'giftPrice' => $diamonds, 'roomowner_id' => 0, 'sender_id' => 0,
            'receiver_id' => $host->id, 'agency_id' => $agencyId,
            'is_play' => 2, 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    /** The month-granular counter the MONTHLY window is scored on. */
    private function creditCounter(User $host, int $agencyId, int $diamonds, Carbon $at): void
    {
        MonthlyDiamondReceive::create([
            'user_id' => $host->id,
            'agency_id' => $agencyId,
            'month' => (int) $at->month,
            'year' => (int) $at->year,
            'monthly_diamond_received' => $diamonds,
        ]);
    }

    private function report(User $host): \Illuminate\Testing\TestResponse
    {
        // ONE device session for the whole test, minted once and reused: these
        // tests call the endpoint twice (yesterday's window, then today's), and
        // CheckLatestToken answers 505 to any token that is not the newest.
        $token = $this->tokens[$host->id] ??= $host->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $host->id);

        return $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/agencies/host-reports', [
                'month' => now()->format('m'),
                'year' => now()->year,
            ]);
    }

    // ------------------------------------------------------- the reported bug

    public function test_a_daily_period_counts_todays_gifts_and_not_yesterdays(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-09 13:00:00', 'UTC'));
        $this->setPeriod(TargetPeriod::DAILY);
        $this->makeTier();

        $agencyId = $this->insertAgency();
        $host = $this->seedHost($agencyId);

        $this->creditLedger($host, $agencyId, 400000, Carbon::parse('2026-09-07 20:00:00', 'UTC'));
        $this->creditLedger($host, $agencyId, 90000, Carbon::parse('2026-09-08 23:59:59', 'UTC'));
        $this->creditLedger($host, $agencyId, 111, Carbon::parse('2026-09-09 00:00:00', 'UTC'));

        // The month counter holds all three, which is exactly what the card
        // used to print on a daily period.
        $this->creditCounter($host, $agencyId, 490111, Carbon::now());

        $res = $this->report($host->fresh());

        $res->assertStatus(200);
        $res->assertJsonPath('data.achieved_diamonds', 111);
        $res->assertJsonPath('data.target_period', TargetPeriod::DAILY);

        // Same figure, one step further: the next tier is measured from the
        // window's diamonds too, not from the month's.
        $res->assertJsonPath('data.next_target.remaining_diamonds', self::TIER_DIAMONDS - 111);
    }

    public function test_a_daily_period_reads_the_tier_of_todays_window_not_the_last_day_that_hit_one(): void
    {
        $this->setPeriod(TargetPeriod::DAILY);
        $this->makeTier();

        $agencyId = $this->insertAgency();

        // Yesterday: the tier is cleared, so the engine books a user_target row
        // whose (add_month, add_year) is the same pair today's lookup used.
        Carbon::setTestNow(Carbon::parse('2026-09-08 12:00:00', 'UTC'));
        $host = $this->seedHost($agencyId);
        $this->creditLedger($host, $agencyId, self::TIER_DIAMONDS, Carbon::now());
        $this->report($host->fresh())->assertStatus(200);

        // Today: a quiet day. The card must show today's window — no tier — and
        // not yesterday's achievement.
        Carbon::setTestNow(Carbon::parse('2026-09-09 12:00:00', 'UTC'));
        $this->creditLedger($host, $agencyId, 7, Carbon::now());

        $res = $this->report($host->fresh());

        $res->assertStatus(200);
        $res->assertJsonPath('data.achieved_diamonds', 7);
        $res->assertJsonPath('data.percentage_achieved', 0);
        $res->assertJsonPath('data.is_current_achieved', false);
        $res->assertJsonPath('data.current_target', null);

        // And yesterday's window still exists — the fix is about which row the
        // card reads, not about deleting the one it used to read.
        $this->assertDatabaseHas('user_target', [
            'user_id' => $host->id,
            'period_type' => TargetPeriod::DAILY,
            'period_start' => '2026-09-08',
        ]);
    }

    // ------------------------------------------- the case that must not move

    public function test_a_monthly_period_still_shows_the_monthly_counter_verbatim(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-09 13:00:00', 'UTC'));
        $this->setPeriod(TargetPeriod::MONTHLY);
        $this->makeTier();

        $agencyId = $this->insertAgency();
        $host = $this->seedHost($agencyId);

        // The two sources deliberately disagree, the way they measurably do on
        // the live databases (counter drift). Monthly must answer with the
        // counter, to the diamond.
        $this->creditCounter($host, $agencyId, 777777, Carbon::now());
        $this->creditLedger($host, $agencyId, 400000, Carbon::parse('2026-09-07 20:00:00', 'UTC'));
        $this->creditLedger($host, $agencyId, 111, Carbon::now());

        $res = $this->report($host->fresh());

        $res->assertStatus(200);
        $res->assertJsonPath('data.achieved_diamonds', 777777);
        $res->assertJsonPath('data.target_period', TargetPeriod::MONTHLY);
        $res->assertJsonPath('data.next_target', null);
    }

    public function test_an_unset_period_setting_behaves_exactly_like_monthly(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-09 13:00:00', 'UTC'));
        DB::table('settings')->where('key', AgencyTargetPeriod::SETTING_KEY)->delete();
        Cache::forget(AgencyTargetPeriod::SETTING_KEY);
        $this->makeTier();

        $agencyId = $this->insertAgency();
        $host = $this->seedHost($agencyId);

        $this->creditCounter($host, $agencyId, 12345, Carbon::now());
        $this->creditLedger($host, $agencyId, 999, Carbon::parse('2026-09-01 10:00:00', 'UTC'));

        $res = $this->report($host->fresh());

        $res->assertStatus(200);
        $res->assertJsonPath('data.achieved_diamonds', 12345);
        $res->assertJsonPath('data.target_period', TargetPeriod::MONTHLY);
    }

    // ------------------------------------ the monthly tables stay monthly

    public function test_the_daily_and_monthly_report_tables_are_untouched_by_a_daily_period(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-09 13:00:00', 'UTC'));
        $this->setPeriod(TargetPeriod::DAILY);
        $this->makeTier();

        $agencyId = $this->insertAgency();
        $host = $this->seedHost($agencyId);

        $this->creditLedger($host, $agencyId, 400000, Carbon::parse('2026-09-07 20:00:00', 'UTC'));
        $this->creditLedger($host, $agencyId, 111, Carbon::now());

        $res = $this->report($host->fresh());

        $res->assertStatus(200);
        // "diamonds" and daly_reports feed the month's day-by-day tables on the
        // same screen. The owner asked for the TARGET CARD to follow the
        // period; these stay the month, and the 7th is still in them.
        // numToStringNew() abbreviates the header figure; the month's two days
        // are both in it (400,000 + 111).
        $res->assertJsonPath('data.diamonds', '400.1K');

        $days = collect($res->json('data.daly_reports'))->keyBy('day');
        $this->assertSame('400K', $days['07-09']['diamonds']);
        $this->assertSame('111', $days['09-09']['diamonds']);
    }
}
