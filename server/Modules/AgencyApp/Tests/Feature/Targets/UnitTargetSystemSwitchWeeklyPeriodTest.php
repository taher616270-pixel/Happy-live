<?php

namespace Modules\AgencyApp\Tests\Feature\Targets;

use App\Helpers\Common;
use Modules\Targets\Jobs\SettleTargetSystemSwitch;
use App\Models\Setting;
use Modules\AgencyApp\Entities\TargetGeneration;
use Modules\Targets\Entities\UnitTargetPolicy;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;
use Modules\Targets\Services\Earnings\UnitTargetLedger;
use Modules\Targets\Services\Earnings\UnitTargetSystem;
use Modules\AgencyApp\Support\TargetPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * voice-room/meow-live-backend#214 - a switch between the two target systems
 * must never require the level system's period to be, or become, monthly.
 *
 * THE OWNER'S RULE, VERBATIM: "التحويل للوحدات مايطلبش منه يغيّر أي فترة...
 * إعداد فترة المستويات (weekly عنده) مايتلمسش... وكل اللي بيعتمد على الفترة
 * وهو شغّال على الوحدات يستخدم الشهر داخليًا [للدفتر بس، مش للفترة الظاهرة]."
 *
 * WHAT USED TO MAKE THAT IMPOSSIBLE, AND WHERE THE FIX ACTUALLY LIVES:
 *
 *   FORWARD (tiered -> unit). SettleTargetSystemSwitch::settleTieredWindows()
 *   closes the tiered window open at the instant of the flip, and by the time
 *   it runs agency_target_system already says 'unit' - so reading the LIVE
 *   AgencyTargetPeriod::type() no longer describes what that window actually
 *   ran on. UnitTargetSystemChange.from_period freezes the real answer inside
 *   UnitTargetSystem::switchTo()'s own transaction, before anything flips, and
 *   HostEarningsService's periodTypeOverride is what the settle job passes
 *   instead of trusting the live setting.
 *
 *   RETURN (unit -> tiered). HostEarningsService::netDiamondsForWindow() used
 *   to subtract unit_target_diamond_offsets only under a MONTHLY window,
 *   reasoning the unit system could never be live under anything else. It now
 *   can, and the subtraction needed no such restriction at all: offsets are
 *   day-grained and a window's raw total is already bounded to the same
 *   [start, end], so it is correct at any period length once generalized.
 *
 * BOTH MUTATIONS ARE PROVEN BY HAND (measured, not asserted in code): reverting
 * either fix to its pre-#214 shape was run against the cases below and turned
 * them red - see this file's accompanying report for the exact numbers.
 */
class UnitTargetSystemSwitchWeeklyPeriodTest extends AgencyRegressionTestCase
{
    private const UNIT_DIAMONDS = 1000;

    private int $agencyId;

    private int $bdId;

    private User $host;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'unit_target_counters', 'unit_target_payouts', 'unit_target_policies',
            'unit_target_system_changes', 'unit_target_diamond_offsets',
            'unit_target_returned_carries',
            'user_target_earnings', 'gift_logs', 'target_generations',
        ] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing.");
            }
        }

        if (! Schema::hasColumn('unit_target_system_changes', 'from_period')) {
            $this->markTestSkipped('unit_target_system_changes.from_period missing - run the #214 migration.');
        }

        Cache::forever('host_agency', 1);

        // UnitTargetSystemChangeObserver dispatches SettleTargetSystemSwitch
        // ->afterCommit() the instant switchTo()'s transaction commits, and
        // the testing queue connection is sync - so an unfaked dispatch would
        // settle the switch immediately, before this file's cases get a
        // chance to change anything in between. Faked here, invoked by hand
        // at the exact moment each case wants it to run - which is also the
        // realistic case: a real queue is not instant (see the job's own
        // docblock, "a backed-up queue is enough").
        Bus::fake([SettleTargetSystemSwitch::class]);

        $this->bdId = DB::table('admin_users')->insertGetId([
            'email' => 'unitwk_' . uniqid(),
            'password' => Hash::make('unit-target-week-8831'),
            'name' => 'Unit Target Weekly Period Fixture',
            'type' => 'bd',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->agencyId = $this->insertAgency(['bd_id' => $this->bdId, 'status' => 1]);
        $this->host = $this->makeUser(['agency_id' => $this->agencyId, 'type_user' => 1]);

        UsersJoinedAgency::create([
            'agency_id' => $this->agencyId,
            'user_id' => $this->host->id,
            'type' => UsersJoinedAgency::JOINED_AS_MEMBER,
            'join_date' => Carbon::now()->copy()->subMonths(2),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Cache::flush();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ FWD

    /**
     * FORWARD DIRECTION. Two tiers priced differently (500 diamonds -> $1,
     * 1500 -> $3) so a window scored on the wrong period pays a different
     * dollar figure, not merely a different label.
     *
     * 1000 diamonds sit in a PRIOR week of the same month; 500 sit in THIS
     * week. Under weekly bounds the open window sees only the 500 (tier 1,
     * $1). The level period is then moved to monthly - a real, unblocked
     * settings edit, exactly what an operator between the switch and the
     * (queued) settle job running is free to do - before the settle job
     * actually runs. It must still price the window at $1, off the period
     * frozen at the moment of the switch, never the $3 a live monthly read
     * would now produce (1000 + 500 = 1500 reaches tier 2).
     *
     * @test
     */
    public function switching_tiered_to_units_settles_the_outgoing_window_by_the_period_it_actually_ran_on(): void
    {
        $this->setSetting(AgencyTargetPeriod::SETTING_KEY, TargetPeriod::WEEKLY);
        $this->primeWeights();

        TargetGeneration::startNew([
            ['diamonds' => 500, 'usd' => 100, 'hours' => 0, 'days' => 0, 'agency_share' => 0, 'app_profit_percentage' => 0, 'db_percentage' => 0],
            ['diamonds' => 1500, 'usd' => 100, 'hours' => 0, 'days' => 0, 'agency_share' => 0, 'app_profit_percentage' => 0, 'db_percentage' => 0],
        ], Carbon::now()->subHour());

        [$weekStart] = AgencyTargetPeriod::bounds();

        $this->giftLog(1000, $weekStart->copy()->subWeek()->addHours(2));
        $this->giftLog(500, $weekStart->copy()->addHours(2));

        (new HostEarningsService($this->host))->calculateTarget();

        $this->assertMoney('1.0000', $this->hostWallet(), 'precondition: the open window is priced on THIS week alone');

        $this->policy();
        UnitTargetSystem::switchTo(UnitTargetSystem::UNIT, null);

        $this->assertSame(
            TargetPeriod::WEEKLY,
            DB::table('unit_target_system_changes')->orderByDesc('id')->value('from_period'),
            'the period the outgoing window actually ran on was not captured'
        );

        // THE REALISTIC RACE: the level period changes AFTER the switch,
        // BEFORE the queued settle job runs - completely legal now that
        // neither direction of the switch touches or is refused by it.
        Setting::updateOrCreate(['key' => AgencyTargetPeriod::SETTING_KEY], ['value' => TargetPeriod::MONTHLY]);
        Cache::flush();
        Cache::forever('host_agency', 1);
        $this->assertSame(TargetPeriod::MONTHLY, AgencyTargetPeriod::type(), 'precondition: the live period has since moved');

        (new SettleTargetSystemSwitch($this->lastChangeId()))->handle(app(UnitTargetLedger::class));

        $this->assertMoney(
            '1.0000',
            $this->hostWallet(),
            'the settle read the LIVE period instead of the one recorded at the switch'
        );
        $this->assertSame(
            1,
            UserTargetEarning::query()->where('user_id', $this->host->id)->where('is_finished', 1)->count()
        );
    }

    // ------------------------------------------------------------------ RET

    /**
     * RETURN DIRECTION. unit_diamonds=1000, $10/unit, agency 10%, BD 5%. 2500
     * diamonds received while units are live, all inside the SAME still-open
     * week: two units complete ($20 to the host, $2 agency, $1 BD) and 500
     * diamonds carry, unpaid by either engine.
     *
     * Switching back to tiered - period still weekly, never touched - must
     * see EXACTLY the 500-diamond carry: not 0 (the carry silently lost) and
     * not 2500 (the 2000 already-paid diamonds double-counted). A single
     * 500-diamond tier prices that carry at exactly $1 more.
     *
     * @test
     */
    public function switching_units_back_to_tiered_under_a_weekly_period_neither_loses_nor_double_counts_a_diamond(): void
    {
        $this->setSetting(AgencyTargetPeriod::SETTING_KEY, TargetPeriod::WEEKLY);
        $this->primeWeights();

        TargetGeneration::startNew([
            ['diamonds' => 500, 'usd' => 100, 'hours' => 0, 'days' => 0, 'agency_share' => 0, 'app_profit_percentage' => 0, 'db_percentage' => 0],
        ], Carbon::now()->subHour());

        $this->policy();
        UnitTargetSystem::switchTo(UnitTargetSystem::UNIT, null);

        [$weekStart] = AgencyTargetPeriod::bounds();
        $sentAt = $weekStart->copy()->addHours(2);

        $this->giftLog(2500, $sentAt);
        incrementMonthlyDiamondBatch([[$this->host->id, $this->agencyId, 2500]], $sentAt->getTimestamp());
        app(UnitTargetLedger::class)->accrue(
            (int) $this->host->id,
            $this->agencyId,
            2500,
            UnitTargetLedger::currentEpoch(),
            UnitTargetLedger::SOURCE_GIFT,
            null,
            'test-accrual-' . Str::uuid()
        );

        $this->assertMoney('20.0000', $this->hostWallet(), 'precondition: two completed units paid $10 each');

        UnitTargetSystem::switchTo(UnitTargetSystem::TIERED, null);
        $this->assertSame(TargetPeriod::WEEKLY, AgencyTargetPeriod::type(), 'the return must never touch the period');

        (new SettleTargetSystemSwitch($this->lastChangeId()))->handle(app(UnitTargetLedger::class));
        (new HostEarningsService($this->host->fresh()))->calculateTarget();

        $row = UserTargetEarning::query()->where('user_id', $this->host->id)
            ->where('period_type', '!=', UnitTargetLedger::PERIOD_TYPE)
            ->sole();

        $this->assertSame(
            500,
            (int) $row->achieved_diamond,
            'the tiered window must see exactly the unpaid carry - neither lost nor double counted'
        );
        $this->assertMoney(
            '21.0000',
            $this->hostWallet(),
            '$20 from the two units plus exactly $1 for the 500-diamond carry the tiered engine now prices'
        );
        $this->assertSame(TargetPeriod::WEEKLY, AgencyTargetPeriod::type(), 'the period moved during the switch back');
    }

    /**
     * THE CARRY MUST NEVER LAND IN A CLOSED WINDOW (owner's rule: "الباقي
     * ممنوع يضيع", adversarial review 2026-09-24 - not ready for the demo).
     * 900 diamonds accrue under a 1000-diamond unit on one day; the switch
     * back to tiered happens 8 days later, into a different weekly window -
     * the week the diamonds actually arrived in has already closed and
     * nothing will ever sweep it again (agencies:close-target-window reserves it,
     * Modules/AgencyApp/Console/CloseTargetWindow.php:80). Crediting the carry to
     * that original day, the pre-#214 behaviour, pays nobody: wallet 0.00,
     * forever. Crediting it to the day of the RETURN instead lands it inside
     * whatever window is open right now, which is swept normally.
     *
     * @test
     */
    public function the_unpaid_carry_is_credited_to_the_day_of_the_return_not_the_day_it_accrued(): void
    {
        $this->setSetting(AgencyTargetPeriod::SETTING_KEY, TargetPeriod::WEEKLY);
        $this->primeWeights();

        TargetGeneration::startNew([
            ['diamonds' => 500, 'usd' => 100, 'hours' => 0, 'days' => 0, 'agency_share' => 0, 'app_profit_percentage' => 0, 'db_percentage' => 0],
        ], Carbon::now()->subHour());

        $this->policy();
        UnitTargetSystem::switchTo(UnitTargetSystem::UNIT, null);

        $accrualAt = Carbon::now();
        $this->giftLog(900, $accrualAt);
        app(UnitTargetLedger::class)->accrue(
            (int) $this->host->id,
            $this->agencyId,
            900,
            UnitTargetLedger::currentEpoch(),
            UnitTargetLedger::SOURCE_GIFT,
            null,
            'test-accrual-' . Str::uuid(),
            $accrualAt->getTimestamp()
        );

        $this->assertMoney('0.0000', $this->hostWallet(), 'precondition: 900 of a 1000-diamond unit completes nothing');

        // EIGHT DAYS LATER - the week the diamonds arrived in is long closed.
        Carbon::setTestNow($accrualAt->copy()->addDays(8));

        UnitTargetSystem::switchTo(UnitTargetSystem::TIERED, null);
        $this->assertSame(TargetPeriod::WEEKLY, AgencyTargetPeriod::type(), 'the return must never touch the period');

        (new SettleTargetSystemSwitch($this->lastChangeId()))->handle(app(UnitTargetLedger::class));
        (new HostEarningsService($this->host->fresh()))->calculateTarget();

        $row = UserTargetEarning::query()->where('user_id', $this->host->id)
            ->where('period_type', '!=', UnitTargetLedger::PERIOD_TYPE)
            ->sole();

        $this->assertSame(
            900,
            (int) $row->achieved_diamond,
            'the 900-diamond carry did not reach the new window - it was lost in the closed one it originally accrued in'
        );
        $this->assertMoney('1.0000', $this->hostWallet(), 'the carry, credited to the day of the return, was never paid');
    }

    // ------------------------------------------------------------------ MIX

    /**
     * THE DECISIVE CASE (adversarial review, 2026-09-24 - not ready for the
     * demo). SettleTargetSystemSwitch::settleTieredWindows() used to settle
     * EVERY open tiered row on the ONE period captured at the switch
     * ($fromPeriod), never the row's OWN period_type/period_start - and a
     * real install accumulates open rows under whichever period was live
     * when EACH ONE opened. Measured on the demo right now: 42 open rows
     * across four period lengths (16 monthly, 21 weekly, 4 daily, 1
     * fifteen_days) at once. A monthly row from August, settled as "the last
     * week of August" because the live period had since moved to weekly,
     * paid $1.00 on 600 diamonds a SECOND time - HostEarningsService's row
     * lookup does not recognise a monthly row's own key under a weekly
     * window, so it opened a brand new row instead of crediting the
     * difference on the one already there, and the wallet went 1.00 -> 2.00
     * with the new row left open.
     *
     * Three hosts, three period lengths, all open at once, then ONE switch
     * and ONE settle: each row must close on ITS OWN bounds, for exactly what
     * it already held - no new row, no second payment.
     *
     * @test
     */
    public function settling_mixed_period_rows_prices_each_on_its_own_period_never_one_period_for_all(): void
    {
        $this->primeWeights();

        TargetGeneration::startNew([
            ['diamonds' => 500, 'usd' => 100, 'hours' => 0, 'days' => 0, 'agency_share' => 0, 'app_profit_percentage' => 0, 'db_percentage' => 0],
            ['diamonds' => 1500, 'usd' => 100, 'hours' => 0, 'days' => 0, 'agency_share' => 0, 'app_profit_percentage' => 0, 'db_percentage' => 0],
        ], Carbon::now()->subHour());

        $monthlyHost = $this->host;
        $weeklyHost = $this->makeAnotherHost();
        $dailyHost = $this->makeAnotherHost();

        // Each host's row opens under a DIFFERENT live period, oldest first -
        // exactly how a real install accumulates mixed-period history one
        // settings change at a time, never all four at once.
        $this->setSetting(AgencyTargetPeriod::SETTING_KEY, TargetPeriod::MONTHLY);
        $this->giftLog(600, Carbon::now(), $monthlyHost->id);
        (new HostEarningsService($monthlyHost))->calculateTarget();

        $this->setSetting(AgencyTargetPeriod::SETTING_KEY, TargetPeriod::WEEKLY);
        $this->giftLog(600, Carbon::now(), $weeklyHost->id);
        (new HostEarningsService($weeklyHost))->calculateTarget();

        $this->setSetting(AgencyTargetPeriod::SETTING_KEY, TargetPeriod::DAILY);
        $this->giftLog(600, Carbon::now(), $dailyHost->id);
        (new HostEarningsService($dailyHost))->calculateTarget();

        // Precondition: three hosts, three period lengths, $1.00 each, one
        // open row each.
        foreach ([$monthlyHost, $weeklyHost, $dailyHost] as $host) {
            $this->assertMoney('1.0000', $this->hostWallet($host->id), "precondition: host {$host->id} paid \$1.00");
            $this->assertSame(1, UserTargetEarning::query()->where('user_id', $host->id)->count(), "precondition: host {$host->id} has one row");
        }
        $this->assertSame(
            ['monthly', 'weekly', 'daily'],
            [
                UserTargetEarning::query()->where('user_id', $monthlyHost->id)->value('period_type'),
                UserTargetEarning::query()->where('user_id', $weeklyHost->id)->value('period_type'),
                UserTargetEarning::query()->where('user_id', $dailyHost->id)->value('period_type'),
            ],
            'precondition: three different period lengths, all open at once'
        );

        // The live period is 'daily' the instant the switch happens - the
        // exact combination that used to settle the monthly and weekly rows
        // wrong and leave the daily one (a coincidence of it matching
        // $fromPeriod) the only one right by accident.
        $this->assertSame(TargetPeriod::DAILY, AgencyTargetPeriod::type(), 'precondition: the live period at the switch');

        $this->policy();
        UnitTargetSystem::switchTo(UnitTargetSystem::UNIT, null);
        (new SettleTargetSystemSwitch($this->lastChangeId()))->handle(app(UnitTargetLedger::class));

        foreach ([
            'monthly host' => $monthlyHost,
            'weekly host' => $weeklyHost,
            'daily host' => $dailyHost,
        ] as $label => $host) {
            $this->assertMoney(
                '1.0000',
                $this->hostWallet($host->id),
                "{$label}: settled on the wrong period and paid a second time"
            );
            $this->assertSame(
                1,
                UserTargetEarning::query()->where('user_id', $host->id)->count(),
                "{$label}: a second row was opened instead of closing the one already there"
            );
            $this->assertSame(
                1,
                UserTargetEarning::query()->where('user_id', $host->id)->where('is_finished', 1)->count(),
                "{$label}: the row was not closed"
            );
        }
    }

    // ------------------------------------------------------------------ helpers

    private function policy(array $overrides = []): UnitTargetPolicy
    {
        $now = Carbon::now();

        $policy = new UnitTargetPolicy(array_merge([
            'unit_diamonds' => self::UNIT_DIAMONDS,
            'unit_amount' => '10.0000',
            'agency_percent' => '10.00',
            'bd_percent' => '5.00',
            'effective_from' => $now->copy(),
        ], $overrides));

        $policy->validatedAt = $now;
        $policy->save();

        return $policy;
    }

    private function lastChangeId(): int
    {
        return (int) DB::table('unit_target_system_changes')->max('id');
    }

    private function setSetting(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now(), 'created_at' => now()]);
        Common::forgetSettingCaches($key);
    }

    /** The three weights RegularTarget::achievedShare() reads, all on diamonds. */
    private function primeWeights(): void
    {
        foreach ([
            'diamonds' => '100',
            'hours' => '0',
            'days' => '0',
            // 500 diamonds per dollar of tier pool, so a 500-diamond tier is a
            // clean $1 - Target.usd is the HOST'S PERCENTAGE of that pool
            // (Target::boot() derives app_profit_percentage as the 100 -
            // usd - agency_share - db_percentage remainder), not a dollar
            // figure by itself.
            \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY => '500',
            'zones_coins' => '1000',
        ] as $key => $value) {
            $this->setSetting($key, $value);
        }
    }

    /** A real GiftLog row, dated $at - what the tiered engine's sub-monthly window actually reads. */
    /**
     * A real GiftLog row, dated $at - what the tiered engine's sub-monthly
     * window reads - AND the monthly_diamond_receives counter every real gift
     * also raises, exactly like UpdateUserWhenSendGift does both. Without the
     * second write, a period misread that falls back to the MONTHLY branch
     * (getMonthlyDiamondReceivedForAgency, not GiftLog) reads a counter this
     * fixture never touched and answers a WRONG figure that happens to be
     * lower than the correct one - invisible to a sweep that never restates a
     * window downward, and exactly the false negative that made this file's
     * first draft fail to catch the mutation it exists to catch.
     */
    private function giftLog(int $diamonds, Carbon $at, ?int $userId = null, ?int $agencyId = null): void
    {
        $userId ??= $this->host->id;
        $agencyId ??= $this->agencyId;

        DB::table('gift_logs')->insert([
            'type' => 1,
            'giftId' => 0,
            'giftName' => 'unit-period-fixture',
            'giftNum' => 1,
            'giftPrice' => $diamonds,
            'sender_id' => 0,
            'receiver_id' => $userId,
            'roomowner_id' => 0,
            'agency_id' => $agencyId,
            'pk' => 0,
            'created_at' => $at,
            'updated_at' => $at,
        ]);

        incrementMonthlyDiamondBatch([[$userId, $agencyId, $diamonds]], $at->getTimestamp());
    }

    private function hostWallet(?int $userId = null): string
    {
        return (string) (DB::table('users_wallets')->where('user_id', $userId ?? $this->host->id)->value('balance') ?? '0');
    }

    /** A second (or third) host in the same agency, joined the same way $this->host is. */
    private function makeAnotherHost(): User
    {
        $user = $this->makeUser(['agency_id' => $this->agencyId, 'type_user' => 1]);

        UsersJoinedAgency::create([
            'agency_id' => $this->agencyId,
            'user_id' => $user->id,
            'type' => UsersJoinedAgency::JOINED_AS_MEMBER,
            'join_date' => Carbon::now()->copy()->subMonths(2),
        ]);

        return $user;
    }

    private function assertMoney(string $expected, string $actual, string $message = 'amount'): void
    {
        $this->assertSame(0, bccomp($expected, $actual, 4), $message . " (expected {$expected}, got {$actual})");
    }
}
