<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\AgencyApp\Entities\Target;
use Modules\AgencyApp\Entities\TargetGeneration;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;

/**
 * Characterization lock for the host salary engine, written BEFORE the
 * FixedTarget removal so it can be run unchanged on both sides of it.
 *
 * Why it exists
 * -------------
 * The "fixed target" feature was deleted. The class that carried it was not
 * the feature: it is the live monthly salary engine behind
 * users:update-salaries, my-store, the agency daily report and user-static,
 * and it now lives in Modules/AgencyApp/Services/Earnings/HostEarningsService.php.
 *
 * The fixed variant had been unreachable for a long time — getUserTargetType()
 * returned REGULAR unconditionally, the FIXED branch in calculateTarget() was
 * commented out, and calculateFixedTarget() passed 9 arguments to a
 * 12-parameter updateSalaries(), so it would have raised ArgumentCountError if
 * anyone had re-enabled it. Removing it therefore had to change no money at
 * all, and this file is what proved it: it was written and run green BEFORE
 * the removal, then run again unchanged after.
 *
 * "No money changed" is not a claim to be made in a commit message, so this
 * test pins the engine's ACTUAL OUTPUT for fixed inputs. Every expectation
 * below is a literal. Nothing here recomputes the formula: a test that
 * re-derives the number it is checking would follow the code into whatever it
 * became and pass either way.
 *
 * The cases are the live shapes of calculateRegularTarget():
 *   1.  a tier is matched and its hours and days are met -> the full payout write
 *   1b. a tier is matched in diamonds, its days missed   -> the level recorded, nothing paid
 *   1c. the agency has a BD                              -> the BD is paid the level's BD amount (9.7500)
 *   2.  no tier is matched                               -> the zeroing write
 *   3.  who is paid: a member (whatever type_user says); a user in no agency -> no write at all
 *
 * Since 2026-11-11 there is no partial achievement to observe: the hours and
 * days are conditions, so case 1 meets both and case 1b misses one.
 *
 * Reading the numbers
 * -------------------
 * RE-PINNED 2026-09-23 (owner, unified-earnings-engine step 6): the settings
 * used to be diamonds=40/hours=20/days=15 - 75, not 100. That was never a
 * legal split; it is exactly the silent-underpay drift
 * RegularTarget::resolveWeights() now refuses outright (a total that summed
 * to anything but 100 used to log CRITICAL and keep pricing on it anyway).
 * Every literal below is RECOMPUTED BY HAND against the new split -
 * diamonds=40/hours=25/days=35, still summing to 100 - and NOT by running the
 * engine and copying its output. Copying the output would only prove the
 * code agrees with itself; it would not catch the same class of bug this
 * file exists to catch, and it is the one thing "characterization test"
 * cannot mean here. This is the ONE time these literals move; a future move
 * with no settings change behind it is a real regression.
 *
 * settings: diamonds=40, hours=25, days=35, moments=10, reels=5,
 *           agency_target_diamonds_per_usd=1000
 * tier:     diamonds=500000, usd=20%, agency_share=10%, db=3%,
 *           hours=100, days=20, moment='2,5,3', reel='1,4,2'
 * host:     500000 diamonds, 120.00 live hours, monthly_days=10,
 *           moments 2 uploads / 5 likes / 3 comments,
 *           reels   1 upload  / 1 like  / 0 comments
 *
 * The app's share is NOT set by the fixture. Target::boot()'s saving hook
 * derives it as the residual of the other three:
 *     app_profit_percentage = 100 - usd - agency_share - db_percentage
 *                           = 100 - 20 - 10 - 3 = 67
 * so a tier whose usd/agency/db shares are pinned has its app share pinned
 * too. That derivation is part of what must not move.
 *
 * RE-PINNED 2026-11-17 (Salim, agencies split card 0; owner 2026-11-11, one pricing path): a level carries ABSOLUTE dollar
 * amounts - the host's, the agency's and the BD's - and no app share; its hours and days are CONDITIONS, not weights. A host at or
 * above both is paid the whole amounts, a host below either is paid nothing for the level. HAND-COMPUTED again, not copied:
 *
 * tier:     diamonds=500000, host_usd=65, agency_usd=32.5, bd_usd=9.75, hours=100, days=10 (the old usd/agency_share/db columns kept)
 * host:     500000 diamonds, 120.00 hours on 10 days (12.00 a day; a day counts from 2 hours, AchievedDay)
 * met:      hours 120 >= 100 and days 10 >= 10 -> the whole level
 * host    = 65.0000
 * agency  = 32.5000
 * app     =  0.0000 (no app share since 11-11)
 * bd (dB) =  0.0000 (the agency has no BD: BdEntitlement)
 * With days=20 asked the same host misses the days and every figure is 0.0000 (case 1b).
 *
 * Changed 2026-09-07 (owner): reels and moments left the target entirely, on
 * every period - they are to be rewarded by a mechanism of their own rather
 * than by weighting a salary tier. The fixture still SETS moments=10 and
 * reels=5 and still gives the host a passing moments quota, deliberately: if
 * either weight is ever read again, the fraction would move to 0.75
 * (0.40 + 0.25 + 0.10 moments), not stay at 0.65, and the test says so. The
 * share the host lost is exactly the 0.10 that moments used to grant.
 */
class SalaryEngineCharacterizationTest extends AgencyRegressionTestCase
{

    private const TIER_DIAMONDS      = 500000;
    private const NEXT_TIER_DIAMONDS = 900000;

    /**
     * The engine's output for the fixture above. Literals, HAND-COMPUTED from
     * the docblock's arithmetic above - never recomputed by running the
     * engine and reading its own output back.
     */
    private const EXPECT_SALARY        = '65.0000';
    private const EXPECT_AGENCY_SALARY = '32.5000';
    private const EXPECT_APP_PROFIT     = '0.0000';
    private const EXPECT_DB             = '0.0000';

    private int $month;
    private int $year;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'targets', 'user_target_earnings', 'user_target', 'monthly_diamond_receives',
            'settings', 'live_times', 'users_joined_agencies', 'moment', 'reals',
            'moment_user_likes', 'moment_user_comments', 'real_user_likes', 'real_user_comments',
        ] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in meow_qa_test.");
            }
        }

        // Pinned so the arithmetic below is the arithmetic that runs, whatever
        // the QA schema happens to carry in `settings`.
        $this->setSetting('timezone', 'UTC');
        $this->setSetting('diamonds', '40');
        $this->setSetting('hours', '25');
        $this->setSetting('days', '35');
        $this->setSetting('moments', '10');
        $this->setSetting('reels', '5');
        $this->setSetting('agency_target_diamonds_per_usd', '1000');
        // all_target_or_nothing would clamp a sub-100% achievement to zero and
        // erase exactly the partial-credit detail this fixture exists to pin.
        $this->setSetting('all_target_or_nothing', 'false');

        // RegularTarget::getTarget() picks the highest tier at or below the
        // host's diamonds, and updateSalaries() reads the next tier above it.
        // Both are table-wide queries, so a stray tier in the QA schema would
        // silently replace the fixture. No FK references `targets`, and
        // DatabaseTransactions rolls this back.
        // No purge needed: Target::currentLadder() only ever reads the LATEST
        // generation (voice-room/meow-live-backend#154 step 3), so a fresh
        // TargetGeneration::startNew() call in this test automatically
        // supersedes whatever an earlier test left behind - and `targets`
        // is DELETE-blocked by trigger now anyway.

        $now         = Carbon::now('UTC');
        $this->month = (int) $now->month;
        $this->year  = (int) $now->year;
    }

    protected function tearDown(): void
    {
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

    private function periodStart(): Carbon
    {
        return Carbon::create($this->year, $this->month, 1, 0, 0, 0, 'UTC');
    }

    /** Inside the period and at/after the join date, so it counts. */
    private function contentAt(): Carbon
    {
        return $this->periodStart()->copy()->addHours(12);
    }

    private function makeTier(int $diamonds, int $level): Target
    {
        // TargetGeneration::startNew(), not Target::create(): a tier row can
        // never be inserted without a generation any more (voice-room/
        // meow-live-backend#154 step 3 - a BEFORE INSERT trigger refuses it).
        $generation = TargetGeneration::startNew([[
            'diamonds'              => $diamonds,
            'usd'                   => 20,
            'agency_share'          => 10,
            // app_profit_percentage is intentionally absent: Target::boot()
            // overwrites it with 100 - usd - agency_share - db_percentage.
            'db_percentage'         => 3,
            // the level's absolute amounts (owner 11-11): what is paid when its hours and days are met
            'host_usd'              => 65,
            'agency_usd'            => 32.5,
            'bd_usd'                => 9.75,
            'hours'                 => 100,
            'days'                  => 10,
            'moment'                => '2,5,3',
            'reel'                  => '1,4,2',
        ]], Carbon::create(2020, 1, 1));

        return Target::where('generation_id', $generation->id)->where('diamonds', $diamonds)->firstOrFail();
    }

    /**
     * Both tiers of the ladder in ONE generation - TargetGeneration::
     * startNew() takes the whole ladder per call, so two separate makeTier()
     * calls would open two generations and the second would supersede the
     * first for Target::currentLadder(), making the lower tier invisible.
     */
    private function makeTierLadder(int $lowerDiamonds, int $higherDiamonds, int $days = 10): Target
    {
        $row = fn (int $diamonds) => [
            'diamonds'              => $diamonds,
            'usd'                   => 20,
            'agency_share'          => 10,
            'db_percentage'         => 3,
            'host_usd'              => 65,
            'agency_usd'            => 32.5,
            'bd_usd'                => 9.75,
            'hours'                 => 100,
            'days'                  => $days,
            'moment'                => '2,5,3',
            'reel'                  => '1,4,2',
        ];

        $generation = TargetGeneration::startNew([$row($lowerDiamonds), $row($higherDiamonds)], Carbon::create(2020, 1, 1));

        return Target::where('generation_id', $generation->id)->where('diamonds', $lowerDiamonds)->firstOrFail();
    }

    /**
     * A host who has met hours and moments but missed days and reels.
     */
    private function seedHost(int $agencyId, int $diamonds): User
    {
        $host = $this->makeUser([
            'agency_id'    => $agencyId,
            'type_user'    => 1,
            'monthly_days' => 10,
        ]);

        // The engine clamps the statistics window to the membership join date
        // (HostEarningsService::calculateRegularTarget). With no row here
        // Carbon::parse(null) resolves to NOW, the window collapses to
        // [now, end of month] and every seeded moment/reel falls outside it.
        DB::table('users_joined_agencies')->insert([
            'agency_id'  => $agencyId,
            'user_id'    => $host->id,
            'type'       => 1,
            'join_date'  => $this->periodStart(),
            'created_at' => $this->periodStart(),
            'updated_at' => $this->periodStart(),
        ]);

        MonthlyDiamondReceive::create([
            'user_id'                  => $host->id,
            'agency_id'                => $agencyId,
            'month'                    => $this->month,
            'year'                     => $this->year,
            'monthly_diamond_received' => $diamonds,
        ]);

        // 10 x 12.00 = 120.00 hours, above the tier's 100, on 10 days: the target's days are the mic log's days (owner 11-16, AchievedDay),
        // so the log says the same 10 days monthly_days says (it was 3 x 40 hours on one day, read as 10 days from the counter)
        for ($i = 0; $i < 10; $i++) {
            $at = $this->contentAt()->addDays($i);
            DB::table('live_times')->insert([
                'uid'        => $host->id,
                'user_id'    => $host->id,
                'start_time' => $at->timestamp,
                'end_time'   => (string) $at->copy()->addHours(12)->timestamp,
                'hours'      => 12.00,
                'days'       => 1,
                'created_at' => $at,
                'updated_at' => $at,
            ]);
        }

        // moments: 2 uploads, 5 likes, 3 comments -> meets '2,5,3'
        $momentId = null;
        for ($i = 0; $i < 2; $i++) {
            $momentId = DB::table('moment')->insertGetId([
                'user_id'    => $host->id,
                'description' => 'qa',
                'img'        => '',
                'created_at' => $at,
                'updated_at' => $at,
            ]);
        }
        for ($i = 0; $i < 5; $i++) {
            DB::table('moment_user_likes')->insert([
                'moment_id'  => $momentId,
                'user_id'    => $host->id,
                'created_at' => $at,
                'updated_at' => $at,
            ]);
        }
        for ($i = 0; $i < 3; $i++) {
            DB::table('moment_user_comments')->insert([
                'moment_id'  => $momentId,
                'user_id'    => $host->id,
                'comment'    => 'qa',
                'created_at' => $at,
                'updated_at' => $at,
            ]);
        }

        // reels: 1 upload, 1 like, 0 comments -> misses '1,4,2' on likes
        $realId = DB::table('reals')->insertGetId([
            'user_id'    => $host->id,
            'url'        => 'qa.mp4',
            'status'     => 'ready',
            'created_at' => $at,
            'updated_at' => $at,
        ]);
        DB::table('real_user_likes')->insert([
            'real_id'    => $realId,
            'user_id'    => $host->id,
            'created_at' => $at,
            'updated_at' => $at,
        ]);

        return $host->fresh();
    }

    private function runEngine(User $host): void
    {
        (new HostEarningsService($host, month: $this->month, year: $this->year))
            ->calculateTarget($this->month, $this->year);
    }

    /** The achieved/target labels the engine stores, component by component. */
    /**
     * Empty since 2026-09-07 (owner): reels and moments left the target, so the
     * salary row no longer carries a progress payload measured against a quota
     * that is no longer asked for. The double-encoding assertion below still
     * applies and is the reason this stays an array rather than becoming null -
     * the stored shape must not change for the readers that decode it twice.
     */
    private function expectedExtras(): array
    {
        return [];
    }

    /**
     * `extras` is stored DOUBLE-encoded, and that is deliberate to preserve:
     * updateSalaries() writes json_encode($extra) while both UserTargetEarning and
     * UserTarget cast `extras` to 'json', so Eloquent encodes the string a
     * second time. Every reader in the product decodes twice to match.
     *
     * Passing the raw array instead is the obvious tidy-up and would silently
     * change the stored shape for every consumer, so the first assertion here
     * exists specifically to fail if someone makes it.
     */
    private function assertExtras(?string $stored, string $where): void
    {
        $once = json_decode((string) $stored, true);

        $this->assertIsString(
            $once,
            $where . ' must stay double-encoded: one decode yields the inner JSON string.'
        );
        $this->assertSame($this->expectedExtras(), json_decode($once, true), $where);
    }

    /**
     * Case 1 — a matched, partially achieved tier. This is the write that pays
     * the host, the agency, the app and the BD.
     */
    public function test_matched_tier_writes_exactly_these_salary_numbers(): void
    {
        $agencyId = $this->insertAgency();
        $tier     = $this->makeTierLadder(self::TIER_DIAMONDS, self::NEXT_TIER_DIAMONDS);
        $host = $this->seedHost($agencyId, self::TIER_DIAMONDS);

        $this->runEngine($host);

        $salary = DB::table('user_target_earnings')
            ->where('user_id', $host->id)
            ->where('user_agency_id', $agencyId)
            ->where('month', $this->month)->where('year', $this->year)
            ->first();

        $this->assertNotNull($salary, 'the engine must write a user_target_earnings row.');

        $this->assertSame(self::EXPECT_SALARY, (string) $salary->earning_usd, 'host earning_usd');
        $this->assertSame(self::EXPECT_AGENCY_SALARY, (string) $salary->agency_earning_usd, 'agency_earning_usd');
        $this->assertSame(self::EXPECT_APP_PROFIT, (string) $salary->app_profit, 'app_profit');
        $this->assertSame(self::EXPECT_DB, (string) $salary->bd_commission_usd, 'bd_commission_usd');

        // two decimals whatever the mic log's SUM precision is (defect 2 of the card 0 pins: it read '120.00000 / 100')
        $this->assertSame('120.00 / 100', $salary->hours, 'hours label');
        $this->assertSame('10 / 10', $salary->days, 'days label');
        $this->assertSame('500000 / 500000', $salary->diamond, 'diamond label');
        $this->assertSame(120, (int) $salary->achieved_hours, 'achieved_hours');
        $this->assertSame(10, (int) $salary->achieved_days, 'achieved_days');
        $this->assertSame(500000, (int) $salary->achieved_diamond, 'achieved_diamond');
        $this->assertSame(0, (int) $salary->remaining_diamond, 'remaining_diamond');
        $this->assertSame(500000, (int) $salary->target_diamonds, 'target_diamonds');
        $this->assertSame((int) $tier->id, (int) $salary->target_id, 'target_id');
        $this->assertSame(0, (int) $salary->is_finished, 'is_finished');

        $this->assertExtras($salary->extras, 'user_target_earnings.extras');

        $this->assertSame(
            0,
            (int) DB::table('users')->where('id', $host->id)->value('target_earning_needs_update'),
            'calculateTarget must clear target_earning_needs_update so the sweep does not reprocess the host.'
        );
    }

    /**
     * The reporting half of the same write. user_target feeds the agency
     * counters and the host's target screen; its user_obtain / agency_obtain
     * are the same two numbers the salary row pays, so they are pinned too.
     */
    public function test_matched_tier_writes_exactly_these_user_target_numbers(): void
    {
        $agencyId = $this->insertAgency();
        $tier     = $this->makeTierLadder(self::TIER_DIAMONDS, self::NEXT_TIER_DIAMONDS);
        $host = $this->seedHost($agencyId, self::TIER_DIAMONDS);

        $this->runEngine($host);

        $target = DB::table('user_target')
            ->where('user_id', $host->id)
            ->where('add_month', $this->month)->where('add_year', $this->year)
            ->first();

        if ($target === null) {
            $this->skipIfUserTargetDefinerIsBroken();
        }

        $this->assertNotNull($target, 'the engine must write a user_target row.');
        $this->assertSame((int) $tier->id, (int) $target->target_id, 'user_target.target_id');
        $this->assertSame(500000.0, (float) $target->target_diamonds, 'user_target.target_diamonds');
        // the tier's `usd` COLUMN (a percentage), not the computed dollars
        $this->assertSame(20.0, (float) $target->target_usd, 'user_target.target_usd');
        $this->assertSame(100, (int) $target->target_hours, 'user_target.target_hours');
        $this->assertSame(10, (int) $target->target_days, 'user_target.target_days');
        $this->assertSame(10.0, (float) $target->target_agency_share, 'user_target.target_agency_share');
        $this->assertSame(500000.0, (float) $target->user_diamonds, 'user_target.user_diamonds');
        $this->assertSame(120, (int) $target->user_hours, 'user_target.user_hours');
        $this->assertSame(10, (int) $target->user_days, 'user_target.user_days');
        $this->assertSame(65.0, (float) $target->user_obtain, 'user_target.user_obtain');
        $this->assertSame(32.5, (float) $target->agency_obtain, 'user_target.agency_obtain');
        $this->assertSame(400000.0, (float) $target->next_diamond, 'user_target.next_diamond');
        $this->assertExtras($target->extras, 'user_target.extras');
    }

    /**
     * user_target carries three AFTER INSERT/UPDATE triggers
     * (update_agrncy_target, update_agrncy_target1,
     * update_agrncy_target_after_change_agency). A database restored from a
     * dump keeps the dump's definer, and where that account does not exist
     * MySQL raises 1449 on every write to the table — which
     * HostEarningsService::updateSalaries() catches and logs rather than
     * propagates, so the salary is paid and only the reporting row is lost.
     * That is the same definer fault that emptied the agency targets on two
     * customers.
     *
     * On a box missing the account this test cannot observe the write at all,
     * so it says exactly that instead of reporting a false failure. The salary
     * assertions are unaffected: they do not touch this table.
     */
    private function skipIfUserTargetDefinerIsBroken(): void
    {
        try {
            $definers = DB::select(
                'SELECT DISTINCT DEFINER AS d FROM information_schema.TRIGGERS'
                . ' WHERE EVENT_OBJECT_SCHEMA = DATABASE() AND EVENT_OBJECT_TABLE = ?',
                ['user_target']
            );

            foreach ($definers as $row) {
                [$user, $host] = array_pad(explode('@', (string) $row->d, 2), 2, '');

                $exists = DB::select(
                    'SELECT 1 FROM mysql.user WHERE user = ? AND host = ? LIMIT 1',
                    [$user, $host]
                );

                if ($exists === []) {
                    $this->markTestSkipped(
                        'user_target trigger definer `' . $user . '`@`' . $host . '` does not exist on'
                        . ' this MySQL instance, so every write to the table raises 1449 and'
                        . ' HostEarningsService swallows it. Create the account, or recreate the'
                        . ' triggers with a resolvable definer, to run this assertion.'
                    );
                }
            }
        } catch (\Throwable $e) {
            if ($e instanceof \PHPUnit\Framework\SkippedWithMessageException) {
                throw $e;
            }
            // mysql.user not readable: fall through and let the assertion fail
            // with the plain "row is missing" message.
        }
    }

    /**
     * Case 2 — the host is below every tier. RegularTarget::getTarget() returns
     * null and the engine takes its else branch, which zeroes the money columns
     * while still recording the progress. It writes NO user_target row.
     */
    public function test_no_matched_tier_writes_the_zeroed_salary_row_and_no_user_target(): void
    {
        $agencyId = $this->insertAgency();
        $this->makeTier(self::TIER_DIAMONDS, 1);
        $host = $this->seedHost($agencyId, 100);

        $this->runEngine($host);

        $salary = DB::table('user_target_earnings')
            ->where('user_id', $host->id)
            ->where('user_agency_id', $agencyId)
            ->where('month', $this->month)->where('year', $this->year)
            ->first();

        $this->assertNotNull($salary, 'the engine must still open a salary row below the first tier.');
        $this->assertSame('0.0000', (string) $salary->earning_usd, 'earning_usd must be zero below the first tier');
        $this->assertSame('0.0000', (string) $salary->agency_earning_usd, 'agency_earning_usd must be zero');
        $this->assertSame('0.0000', (string) $salary->app_profit, 'app_profit must be zero');
        $this->assertSame('0.0000', (string) $salary->bd_commission_usd, 'dB must be zero');
        $this->assertSame('100 / 0', $salary->diamond, 'diamond label');
        $this->assertSame(120, (int) $salary->achieved_hours, 'achieved_hours still recorded');
        $this->assertSame(10, (int) $salary->achieved_days, 'achieved_days still recorded');
        $this->assertSame(100, (int) $salary->achieved_diamond, 'achieved_diamond still recorded');
        $this->assertSame(0, (int) $salary->target_diamonds, 'target_diamonds zeroed');
        $this->assertSame(100, (int) $salary->remaining_diamond, 'remaining_diamond');

        $this->assertSame(
            0,
            DB::table('user_target')->where('user_id', $host->id)
                ->where('add_month', $this->month)->where('add_year', $this->year)->count(),
            'the no-tier branch must not write a user_target row.'
        );
    }

    /**
     * Case 1b - the level is reached in diamonds but its days are not (10 of 20): the hours and days are conditions (owner 11-11), so the
     * level is the one recorded and nothing of it is paid - not a share of it.
     */
    /**
     * Case 1c (Mariam 11-17) - an agency with a BD: the BD is paid the level's BD amount, hand-computed: bd_usd 9.75 when the hours and
     * days are met. Without it no case has a BD figure above 0, and a refactor that dropped the BD amount (TierAmounts bd => 0) went unseen.
     */
    public function test_an_agency_with_a_bd_pays_the_bd_the_levels_bd_amount(): void
    {
        $this->assertTrue(\Modules\AgencyApp\Services\Earnings\BdEntitlement::addonInstalled(), 'the BD add-on is open in the test statuses: this case needs it, it is not skipped');
        $bdId = (int) DB::table('admin_users')->insertGetId([
            'email' => null, 'password' => bcrypt('x'), 'name' => 'sec bd', 'type' => 'bd', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $agencyId = $this->insertAgency(['bd_id' => $bdId]);
        $this->makeTierLadder(self::TIER_DIAMONDS, self::NEXT_TIER_DIAMONDS);
        $host = $this->seedHost($agencyId, self::TIER_DIAMONDS);

        $this->runEngine($host);

        $salary = DB::table('user_target_earnings')->where('user_id', $host->id)->where('user_agency_id', $agencyId)
            ->where('month', $this->month)->where('year', $this->year)->first();
        $this->assertNotNull($salary);
        $this->assertSame(
            [self::EXPECT_SALARY, self::EXPECT_AGENCY_SALARY, '0.0000', '9.7500'],
            [(string) $salary->earning_usd, (string) $salary->agency_earning_usd, (string) $salary->app_profit, (string) $salary->bd_commission_usd],
            'host, agency, app, BD'
        );
    }

    public function test_a_level_whose_days_are_missed_pays_nothing_of_it(): void
    {
        $agencyId = $this->insertAgency();
        $tier     = $this->makeTierLadder(self::TIER_DIAMONDS, self::NEXT_TIER_DIAMONDS, 20);
        $host = $this->seedHost($agencyId, self::TIER_DIAMONDS);

        $this->runEngine($host);

        $salary = DB::table('user_target_earnings')->where('user_id', $host->id)->where('user_agency_id', $agencyId)
            ->where('month', $this->month)->where('year', $this->year)->first();
        $this->assertNotNull($salary);
        $this->assertSame((int) $tier->id, (int) $salary->target_id, 'the level reached in diamonds is the one recorded');
        $this->assertSame('10 / 20', $salary->days, 'days label');
        foreach (['earning_usd', 'agency_earning_usd', 'app_profit', 'bd_commission_usd'] as $column) {
            $this->assertSame('0.0000', (string) $salary->{$column}, $column);
        }
    }

    /**
     * Case 3 - who is paid is decided by the membership (owner 2026-11-14: the roles are separate, a host = a member of a host agency, not
     * users.type_user). A member whose stored label says 3 is still a host of the agency he is in and is paid as any host; a user in no
     * agency is written nothing. A refactor that went back to the label would stop paying the first; one that dropped the agency guard would
     * start paying the second.
     */
    public function test_the_membership_decides_who_is_paid_not_the_type_user_label(): void
    {
        $agencyId = $this->insertAgency();
        $this->makeTier(self::TIER_DIAMONDS, 1);

        $labelled = $this->seedHost($agencyId, self::TIER_DIAMONDS);
        DB::table('users')->where('id', $labelled->id)->update(['type_user' => 3]);

        $this->runEngine($labelled->fresh());

        $this->assertSame(self::EXPECT_SALARY, (string) DB::table('user_target_earnings')->where('user_id', $labelled->id)->value('earning_usd'),
            'a member is paid as a host whatever type_user says');

        $loner = $this->seedHost($agencyId, self::TIER_DIAMONDS);
        DB::table('users')->where('id', $loner->id)->update(['agency_id' => 0]);

        $this->runEngine($loner->fresh());

        $this->assertSame(0, DB::table('user_target_earnings')->where('user_id', $loner->id)->count(),
            'a user with no agency must not be paid an agency salary.');
        $this->assertSame(0, DB::table('user_target')->where('user_id', $loner->id)->count(),
            'a user with no agency must not get a user_target row.');
    }
}
