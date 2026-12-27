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
 * voice-room/meow-live-backend#99 — two open salary rows for one host and one
 * monthly window, and the second credit that follows from them.
 *
 * How the pair was made (a client, 2026-09-07/08, measured): until 99f64c5b the
 * "no tier" branch created its row without period_start, and the achieved
 * branch looks its row up BY the window, so the moment a host crossed the tier
 * it walked past the windowless zero row and opened a second one. Users 7, 9,
 * 11 each got a zero row and, minutes later, an 8/1 row; user 8 got a zero row
 * at 22:12 and an 8/1 row at 06:20. No race: the gaps are minutes to hours.
 *
 * Why the pair still costs money after 99f64c5b: 2026_09_10_090000 gave the
 * zero rows their window, so every lookup now matches BOTH rows, and a bare
 * first() returns the lower id — the zero row. The next recompute promotes it
 * 0 -> 8 and UserEarningsObserver credits the diff to the wallet a second time.
 * On a client that is one wallet_logs row (+8.00, 2026-09-13), and it
 * is armed for users 7, 9 and 11 on their next gift.
 */
class SalaryDuplicateOpenRowIsNotCreditedTwiceTest extends AgencyRegressionTestCase
{
    use RunsHistoricalMigrationOnNewNames;


    private const TIER_DIAMONDS = 240000;

    private int $agencyId;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'targets', 'user_target_earnings', 'user_target', 'monthly_diamond_receives',
            'settings', 'live_times', 'users_joined_agencies',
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
        $this->setSetting('agency_target_diamonds_per_usd', '1000');
        $this->setSetting('all_target_or_nothing', 'false');
        $this->setSetting(AgencyTargetPeriod::SETTING_KEY, TargetPeriod::MONTHLY);

        // No purge needed: Target::currentLadder() only ever reads the LATEST
        // generation (voice-room/meow-live-backend#154 step 3), so a fresh
        // TargetGeneration::startNew() call in this test automatically
        // supersedes whatever an earlier test left behind - and `targets`
        // is DELETE-blocked by trigger now anyway.

        // TargetGeneration::startNew(), not Target::create(): a tier row can
        // never be inserted without a generation any more (voice-room/
        // meow-live-backend#154 step 3 - a BEFORE INSERT trigger refuses it).
        TargetGeneration::startNew([[
            'diamonds' => self::TIER_DIAMONDS,
            'usd' => 20,
            'agency_share' => 10,
            'db_percentage' => 3,
            'hours' => 0,
            'days' => 0,
            'moment' => '0,0,0',
            'reel' => '0,0,0',
        ]], Carbon::create(2020, 1, 1));

        $this->agencyId = $this->insertAgency();

        Carbon::setTestNow(Carbon::parse('2026-09-07 22:40:05', 'UTC'));
    }

    /**
     * The duplicate this file replays cannot be written once
     * uq_user_sallaries_open_window exists (#107). It still exists wherever
     * that migration refused - a client until #99's correction runs - and the
     * engine must behave there, so this file runs on the schema without the
     * guard. The DDL runs outside the test's transaction: dropped before it
     * opens, restored after it rolls back.
     */
    public function beginDatabaseTransaction(): void
    {
        $guard = $this->historicalMigrationOnNewNames('2026_09_17_230000_agencies_unique_open_salary_row');
        $guard->down();

        parent::beginDatabaseTransaction();

        $this->beforeApplicationDestroyed(fn () => $guard->up());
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
            'type' => 2,
            'join_date' => Carbon::now('UTC')->subHour(),
            'created_at' => Carbon::now('UTC')->subHour(),
            'updated_at' => Carbon::now('UTC')->subHour(),
        ]);

        return $host->fresh();
    }

    private function setCounter(User $host, int $diamonds): void
    {
        MonthlyDiamondReceive::query()->updateOrCreate(
            ['user_id' => $host->id, 'agency_id' => $this->agencyId, 'month' => 9, 'year' => 2026],
            ['monthly_diamond_received' => $diamonds]
        );
    }

    private function runEngine(User $host): void
    {
        (new HostEarningsService($host->fresh(), month: 9, year: 2026))->calculateTarget(9, 2026);
    }

    private function credited(User $host): float
    {
        return (float) DB::table('wallet_logs')->where('user_id', $host->id)->sum('amount');
    }

    /**
     * Replays that client's history for one host and returns [zeroRowId, earnedRowId].
     */
    private function seedClientDuplicate(User $host): array
    {
        // 22:40 — below the tier: the quiet branch opens the zero row.
        $this->setCounter($host, 220000);
        $this->runEngine($host);
        $zeroId = (int) DB::table('user_target_earnings')->where('user_id', $host->id)->value('id');

        // What the quiet branch wrote before 99f64c5b: no window.
        DB::table('user_target_earnings')->where('id', $zeroId)
            ->update(['period_start' => null, 'period_end' => null]);

        // 23:00 — the tier is crossed; the achieved branch walks past it.
        Carbon::setTestNow(Carbon::parse('2026-09-07 23:00:08', 'UTC'));
        $this->setCounter($host, 261133);
        $this->runEngine($host);

        // The deploy that shipped 99f64c5b restated the zero row's window.
        $this->historicalMigrationOnNewNames('2026_09_10_090000_restate_windowless_salary_rows')->up();

        $rows = DB::table('user_target_earnings')->where('user_id', $host->id)->orderBy('id')->get();
        $this->assertCount(2, $rows, 'The fixture must reproduce the client: two open rows for one window.');
        $this->assertSame($zeroId, (int) $rows[0]->id);
        $this->assertSame(0.0, (float) $rows[0]->earning_usd);
        $this->assertGreaterThan(0.0, (float) $rows[1]->earning_usd);
        $this->assertSame('2026-09-01', Carbon::parse($rows[0]->period_start)->format('Y-m-d'));

        return [$zeroId, (int) $rows[1]->id];
    }

    public function test_a_recompute_does_not_promote_the_zero_twin_and_credit_the_target_again(): void
    {
        $host = $this->seedHost();
        [$zeroId, $earnedId] = $this->seedClientDuplicate($host);

        $earned = (float) DB::table('user_target_earnings')->where('id', $earnedId)->value('earning_usd');
        $this->assertSame($earned, $this->credited($host), 'The first crossing credits the tier once.');

        // 2026-09-13 — one more gift, same tier.
        Carbon::setTestNow(Carbon::parse('2026-09-13 13:11:55', 'UTC'));
        $this->setCounter($host, 421778);
        $this->runEngine($host);

        $this->assertSame(
            $earned,
            $this->credited($host),
            'The same tier was credited to the wallet a second time: the recompute picked the zero twin '
            . 'and moved it 0 -> tier, and the observer paid the diff (a client wallet_logs row).'
        );
        $this->assertSame(0.0, (float) DB::table('user_target_earnings')->where('id', $zeroId)->value('earning_usd'));
        $this->assertSame(421778.0, (float) DB::table('user_target_earnings')->where('id', $earnedId)->value('achieved_diamond'));
    }

    public function test_falling_below_every_tier_takes_the_credit_back_from_the_row_that_holds_it(): void
    {
        $host = $this->seedHost();
        [$zeroId, $earnedId] = $this->seedClientDuplicate($host);

        Carbon::setTestNow(Carbon::parse('2026-09-13 13:11:55', 'UTC'));
        $this->setCounter($host, 1000);
        $this->runEngine($host);

        $this->assertSame(
            0.0,
            $this->credited($host),
            'Below every tier the wallet must hold nothing from this window; the quiet branch zeroed the '
            . 'empty twin and left the tier sitting in the other one.'
        );
        $this->assertSame(0.0, (float) DB::table('user_target_earnings')->where('id', $earnedId)->value('earning_usd'));
    }
}
