<?php

namespace Modules\AgencyApp\Tests\Feature\Targets;

use Modules\AgencyApp\Console\FreezeUsersCommand;
use App\Console\Commands\PruneFailedJobsKeepingRecords;
use Modules\Targets\Console\PruneUnitTargetAccrualsCommand;
use Modules\AgencyApp\Console\RemainingDiamondUsersCommand;
use App\Helpers\Common;
use Modules\Targets\Jobs\AccrueUnitTargetDiamonds;
use Modules\Targets\Jobs\SettleTargetSystemSwitch;
use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use App\Models\Setting;
use Modules\AgencyApp\Entities\Target;
use Modules\AgencyApp\Entities\TargetGeneration;
use Modules\Targets\Entities\UnitTargetAccrual;
use Modules\Targets\Entities\UnitTargetCounter;
use Modules\Targets\Entities\UnitTargetPayout;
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
use Illuminate\Console\OutputStyle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * The findings of the adversarial review of 3b87add4
 * (voice-room/meow-live-backend#154), each one written before its fix.
 *
 * They are all the same shape: the unit system introduced a THIRD kind of
 * user_target_earnings row - closed_by = 'system_switch', and an open row with
 * period_type = 'unit' that never closes - into a table whose other readers
 * were written when there were only two. Every one of them is a real payment
 * or a real user-facing block, reachable without a race.
 *
 *   C1  a tiered -> unit -> tiered round trip inside one month paid the whole
 *       window a second time, because reopenableClosedRow() did not know the
 *       new closed_by marker and a fresh row is diffed against zero;
 *   H2  a redelivered accrual job counted the same gift twice;
 *   H3  the sharp-change confirmation guarded the amount, not the RATE, so
 *       shrinking unit_diamonds re-diced every host's carry unconfirmed;
 *   H4  remaining-diamonds paid the unit carry out AS COINS while the unit
 *       engine was still going to pay it as dollars;
 *   H5  the switch left every active host with the open+closed pair
 *       users:freeze-unfinished looks for, blocking salary transfer;
 *   M6  nothing asserted the unique index the concurrency proof rests on;
 *   M7  the epoch cache was invalidated inside the switch transaction;
 *   L10 a floored counter could be left with a negative remainder.
 */
class UnitTargetAdversarialReviewTest extends AgencyRegressionTestCase
{
    private const UNIT_DIAMONDS = 1000;

    private int $agencyId;

    private int $bdId;

    private User $host;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['unit_target_counters', 'unit_target_payouts', 'unit_target_accruals', 'remaining_diamonds', 'unit_target_returned_carries'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing - run the #154 migrations.");
            }
        }

        Carbon::setTestNow(Carbon::create(2026, 9, 18, 12, 0, 0, 'UTC'));

        Cache::forever('host_agency', 1);

        $this->bdId = DB::table('admin_users')->insertGetId([
            'email' => 'unitadv_' . uniqid(),
            'password' => Hash::make('unit-target-adv-5521'),
            'name' => 'Unit Target Review BD',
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

    // ------------------------------------------------------------------- C1

    /**
     * C1. Tiered, switch to unit, switch back, inside one month.
     *
     * The window was paid once by the tiered engine. The boundary closed it
     * with closed_by = 'system_switch'. The first sweep after the switch back
     * must RE-OPEN that row and credit only the difference; opening a second
     * row beside it makes UserEarningsObserver::creating diff a fresh row
     * against zero and pay the whole window again. Measured before the fix:
     * two rows, the host's wallet 70.00 -> 140.00.
     *
     * @test
     */
    public function a_round_trip_through_the_unit_system_does_not_pay_the_tiered_window_twice(): void
    {
        $this->primeTieredLadder();
        $this->giftWhileTiered(120000);

        (new HostEarningsService($this->host))->calculateTarget();

        $paidOnce = $this->hostWallet();
        $this->assertSame(1, bccomp($paidOnce, '0', 4), 'precondition: the tiered window paid something');
        $this->assertSame(1, UserTargetEarning::query()->where('user_id', $this->host->id)->count());

        $this->policy();
        $this->goUnit();
        (new SettleTargetSystemSwitch($this->lastChangeId()))->handle($this->ledger());

        $this->goTiered();

        // The ordinary ten-minute sweep, on the very same window.
        (new HostEarningsService($this->host))->calculateTarget();

        $this->assertSame(
            1,
            // tiered rows only: the 20,000 above the 100,000 tier carried into the unit count at the switch and opened a unit row of their own (owner, 2026-11-11)
            UserTargetEarning::query()->where('user_id', $this->host->id)->where('period_type', '!=', UnitTargetLedger::PERIOD_TYPE)->count(),
            'the closed window is reopened, never opened again beside itself'
        );
        $this->assertMoney(bcadd($paidOnce, '200.0000', 4), $this->hostWallet(), 'the same window was paid a second time (only the 20 carried units may be added)');
    }

    /**
     * C1, the racy half: a sweep worker that was already past the isUnit() gate
     * when the flip committed, and writes after the boundary has closed the row.
     *
     * @test
     */
    public function a_sweep_that_lands_after_the_boundary_reopens_the_row_instead_of_paying_it_again(): void
    {
        $this->primeTieredLadder();
        $this->giftWhileTiered(120000);

        (new HostEarningsService($this->host))->calculateTarget();
        $paidOnce = $this->hostWallet();

        // The worker resolved its gate here, before the flip.
        $inFlight = new HostEarningsService($this->host->fresh());

        $this->policy();
        $this->goUnit();
        (new SettleTargetSystemSwitch($this->lastChangeId()))->handle($this->ledger());

        // ... and only now reaches the write, with the live system already unit.
        $inFlight->calculateTarget(null, null, underTheTieredRulesRegardless: true);

        $this->assertSame(1, UserTargetEarning::query()->where('user_id', $this->host->id)->where('period_type', '!=', UnitTargetLedger::PERIOD_TYPE)->count());
        $this->assertMoney(bcadd($paidOnce, '200.0000', 4), $this->hostWallet(), 'the late worker paid the window again (only the 20 carried units may be added)');
    }

    // ------------------------------------------------------------------ CR1

    /**
     * CRITICAL-1. The tiered engine must never be paid again for diamonds the
     * unit engine has already paid for.
     *
     * Both engines read the same diamonds. UpdateUserWhenSendGift keeps writing
     * monthly_diamond_receives while the unit system is live - it has to, half
     * the app reads that counter - and the unit engine pays those diamonds as
     * dollars. When the switch goes back, HostEarningsService scores the window
     * off the FULL monthly total, including everything the unit engine already
     * settled, and the tier that total reaches is paid on top.
     *
     * Measured before the fix, on the ladder below: 120k tiered -> 70.00;
     * 100k more under the unit system -> 1070.00 (100 units); switch back and
     * sweep -> 1140.00, because 220k reaches the 200k tier. The host is paid
     * twice for the same 100k, and the agency's share doubles with it.
     *
     * The full matrix, with a sweep in every gap, because each switch has to
     * leave the next one correct.
     *
     * @test
     */
    public function the_tiered_engine_never_rescores_diamonds_the_unit_engine_already_paid(): void
    {
        $this->primeTieredLadder();

        // ---- tiered: 120k reaches the first tier.
        $this->giftWhileTiered(120000);
        $this->sweep();

        $afterFirstTier = $this->hostWallet();
        $agencyAfterFirstTier = $this->agencyWallet();
        $this->assertSame(1, bccomp($afterFirstTier, '0', 4), 'precondition: the tiered window paid');

        // ---- unit: 100k more, paid as 100 units of $10.
        $this->policy();
        $this->goUnit();
        $this->sweep(); // gated; must change nothing

        $this->giftWhileUnit(100000);

        // 100 units from the gift + the 20 units the switch carried (120,000 - the 100,000 tier; owner 2026-11-11).
        $afterUnits = bcadd($afterFirstTier, '1200.0000', 4);
        $this->assertMoney($afterUnits, $this->hostWallet(), '100 units at $10 each plus the 20 carried');
        // 10% of each unit, on top of the tier share the agency already held.
        $agencyAfterUnits = bcadd($agencyAfterFirstTier, '120.0000', 4);
        $this->assertMoney($agencyAfterUnits, $this->agencyWallet(), 'the agency share of the units');
        $this->assertSame(220000, $this->monthlyCounter(), 'the shared monthly counter climbed with them');

        // ---- back to tiered. 220k would reach the 200k tier; 100k of it has
        // already been paid in dollars, so the window is still the first tier.
        $this->goTiered();
        (new SettleTargetSystemSwitch($this->lastChangeId()))->handle($this->ledger());
        $this->sweep();

        $this->assertMoney($afterUnits, $this->hostWallet(), 'the tiered sweep re-paid diamonds already paid as units');
        $this->assertMoney($agencyAfterUnits, $this->agencyWallet(), 'and the agency was paid for them twice');

        // ---- and again, so the baseline has to survive repeated switches in
        // the same month rather than being overwritten by the last one.
        $this->policy();
        $this->goUnit();
        $this->giftWhileUnit(50000);

        $afterMoreUnits = bcadd($afterUnits, '500.0000', 4);
        $agencyAfterMoreUnits = bcadd($agencyAfterUnits, '50.0000', 4);
        $this->assertMoney($afterMoreUnits, $this->hostWallet(), '50 more units');

        $this->goTiered();
        (new SettleTargetSystemSwitch($this->lastChangeId()))->handle($this->ledger());
        $this->sweep();
        $this->sweep();

        $this->assertSame(270000, $this->monthlyCounter(), 'every diamond is still in the shared counter');
        $this->assertMoney($afterMoreUnits, $this->hostWallet(), 'the second round trip re-paid the units again');
        $this->assertMoney($agencyAfterMoreUnits, $this->agencyWallet());

        // ---- and a genuinely new tiered gift is still scored, in full.
        $this->giftWhileTiered(100000);
        $this->sweep();

        $this->assertSame(
            1,
            bccomp($this->hostWallet(), $afterMoreUnits, 4),
            'diamonds that were never paid as units must still reach the next tier'
        );
    }

    /**
     * CRITICAL-1, with an agency change in the middle: what the unit engine
     * paid for at agency A must not be re-scored at agency A, and must not
     * shrink the window the host earns at agency B.
     *
     * @test
     */
    public function the_baseline_belongs_to_the_agency_the_units_were_paid_in(): void
    {
        $this->primeTieredLadder();

        $this->policy();
        $this->goUnit();
        $this->giftWhileUnit(100000);

        $paidAsUnits = $this->hostWallet();

        // The host moves. UsersJoinedAgency and the salary rows are the panel's
        // business; what matters here is that the new agency's window is scored
        // from its own diamonds.
        $other = $this->insertAgency(['bd_id' => $this->bdId, 'status' => 1]);
        UsersJoinedAgency::create([
            'agency_id' => $other,
            'user_id' => $this->host->id,
            'type' => UsersJoinedAgency::JOINED_AS_MEMBER,
            'join_date' => Carbon::now(),
        ]);
        User::query()->whereKey($this->host->id)->update(['agency_id' => $other]);
        $this->host = $this->host->fresh();

        $this->goTiered();
        (new SettleTargetSystemSwitch($this->lastChangeId()))->handle($this->ledger());

        // 120k earned at the NEW agency, none of it ever paid as units.
        $this->giftWhileTiered(120000, $other);
        $this->sweep();

        $this->assertSame(
            1,
            bccomp($this->hostWallet(), $paidAsUnits, 4),
            "the new agency's own diamonds must still be scored in full"
        );
        $this->assertMoney(
            bcadd($paidAsUnits, '70.0000', 4),
            $this->hostWallet(),
            'the first tier, once - the other agency\'s baseline must not follow the host'
        );
    }

    /**
     * HIGH-1. The offset must be dated by the GIFT, not by the worker.
     *
     * The diamonds are dated by the gift everywhere else - gift_logs.created_at
     * for DiamondReadService, and the $sentAt incrementMonthlyDiamondBatch
     * books the monthly bucket with. The accrual is queued afterCommit on a
     * queue with retry_after 300 and backoff 30/60/120, so the two clocks
     * straddle a boundary routinely. Measured: a gift at 23:59:58 accrued at
     * 00:00:03 booked the offset on the NEXT day, which left the gift's own day
     * paying its tier a second time on top of the unit, and the next day
     * scoring zero for a real day of work.
     *
     * NO Carbon::setTestNow HERE. The whole point is that the worker's clock
     * and the gift's instant disagree; freezing one clock for both is the bug
     * written into the fixture. The gift is given a real timestamp in the past
     * and the accrual runs at the real current time.
     *
     * @test
     */
    public function the_offset_is_dated_by_the_gift_not_by_the_worker_that_processes_it(): void
    {
        Carbon::setTestNow();

        $this->policy();
        $this->goUnit();

        // 23:59:58 four days ago - a real instant, on a day that is not today
        // whatever hour this suite runs at.
        $sentAt = Carbon::now()->subDays(4)->setTime(23, 59, 58);
        $workerDay = Carbon::now()->format('Y-m-d');

        $this->ledger()->accrue(
            (int) $this->host->id,
            $this->agencyId,
            self::UNIT_DIAMONDS,
            UnitTargetLedger::currentEpoch(),
            UnitTargetLedger::SOURCE_GIFT,
            null,
            'test-accrual-' . Str::uuid(),
            $sentAt->getTimestamp()
        );

        $days = DB::table('unit_target_diamond_offsets')
            ->where('user_id', $this->host->id)
            ->pluck('diamonds', 'offset_date');

        $this->assertSame(
            [$sentAt->format('Y-m-d')],
            array_map(fn ($d) => substr((string) $d, 0, 10), array_keys($days->all())),
            'the offset was dated by the worker, not by the gift'
        );
        $this->assertNotSame($sentAt->format('Y-m-d'), $workerDay, 'fixture sanity: the two days really differ');
        $this->assertSame(self::UNIT_DIAMONDS, (int) $days->first());
    }

    /**
     * HIGH-2. The carry belongs to somebody after a switch.
     *
     * The offset is written for every diamond the unit engine COUNTS, carry
     * included, because the carry is still going to complete a unit. After a
     * switch it never will - the next count starts at zero - so those diamonds
     * are discarded by the unit engine and still subtracted from the tiered
     * window, for ever. Measured: 900 diamonds under a 1000-diamond unit,
     * switch back, wallet 0.00, monthly counter 900, tiered window scores 0.
     *
     * @test
     */
    public function the_unpaid_carry_goes_back_to_the_tiered_engine_when_the_system_switches_away(): void
    {
        // A tier small enough that 900 diamonds are worth something.
        $this->primeTieredLadder();

        // FIXTURE ONLY, adversarial review 2026-09-23 (#154 step 6): this used
        // to be a plain Target::create() adding a third row beside the two
        // primeTieredLadder() just wrote - refused now by 2026_09_23_030000's
        // insert-only trigger. A generation is the whole ladder, not one row,
        // so the fix reads the ladder primeTieredLadder() just created and
        // rewrites it as one new generation carrying all three tiers
        // together - the same final ladder (500/100000/200000), not a
        // different one.
        TargetGeneration::startNew(
            [
                ...Target::currentLadder()->map(fn ($tier) => [
                    'diamonds' => $tier->diamonds, 'usd' => $tier->usd,
                    'hours' => $tier->hours, 'days' => $tier->days,
                    'agency_share' => $tier->agency_share,
                    'app_profit_percentage' => $tier->app_profit_percentage,
                    'db_percentage' => $tier->db_percentage,
                ])->all(),
                [
                    'diamonds' => 500, 'usd' => 70, 'hours' => 0, 'days' => 0,
                    'agency_share' => 7, 'app_profit_percentage' => 20, 'db_percentage' => 3,
                ],
            ],
            Carbon::now()
        );

        $this->policy();
        $this->goUnit();

        // 900 of a 1000-diamond unit: counted, not paid.
        $this->giftWhileUnit(900);

        $this->assertMoney('0.0000', $this->hostWallet(), 'precondition: no unit completed, so nothing paid');
        $this->assertSame(900, $this->monthlyCounter(), 'precondition: the shared counter has them');
        $this->assertSame(900, $this->offsetTotal(), 'precondition: and the tiered engine is told to ignore them');

        $this->goTiered();
        (new SettleTargetSystemSwitch($this->lastChangeId()))->handle($this->ledger());

        // CORRECTED, adversarial review 2026-09-24: the offset on the ORIGINAL
        // day is no longer reduced (see UnitTargetLedger::returnOneCarry()'s
        // docblock) - it is a historical fact about a day that may already be
        // gone, left exactly as accrual wrote it. The carry is credited to
        // TODAY instead, in a separate table ADDED to the window's raw total,
        // never subtracted from the offset that hides it.
        $this->assertSame(900, $this->offsetTotal(), 'the original day\'s offset is a historical fact, never rewritten');
        $this->assertSame(900, $this->returnedCarryTotal(), 'the carry must be credited to today');
        $this->assertSame(0, $this->counter()->remainder(), 'and the counter still claims to be holding it');

        $this->sweep();

        $row = UserTargetEarning::query()->where('user_id', $this->host->id)->sole();
        $this->assertSame(900, (int) $row->achieved_diamond, 'the tiered window must score the diamonds nobody paid for');
        $this->assertSame(1, bccomp($this->hostWallet(), '0', 4), 'the host was paid by neither engine');

        // Running the settlement again must not hand the same carry back twice.
        (new SettleTargetSystemSwitch($this->lastChangeId()))->handle($this->ledger());

        $this->assertSame(900, $this->returnedCarryTotal(), 'a second settlement credited the carry again');
    }

    /**
     * LOW-6. A corrupt negative monthly counter must fail loudly for a host who
     * has accrued units too - the narrowest version of the mistake, and the one
     * hardest to see, because the guard would still fire for everybody else.
     *
     * @test
     */
    public function a_negative_monthly_counter_still_fails_loudly_for_a_host_who_has_accrued_units(): void
    {
        $this->primeTieredLadder();

        $this->policy();
        $this->goUnit();

        // One unit completed and 500 carried. CORRECTED, adversarial review
        // 2026-09-24: the switch no longer reduces the offset when it hands
        // the carry back (see UnitTargetLedger::returnOneCarry()'s docblock),
        // so all 1500 accrued diamonds stay offset - a host the subtraction
        // still applies to either way.
        $this->giftWhileUnit(1500);
        $this->goTiered();

        $this->assertSame(1500, $this->offsetTotal(), 'precondition: this host has a live offset');

        // The corruption SalarySweepFailureIsNotSilentTest pins by fixture.
        DB::table('monthly_diamond_receives')
            ->where('user_id', $this->host->id)
            ->where('agency_id', $this->agencyId)
            ->update(['monthly_diamond_received' => -1]);

        $threw = false;

        try {
            $this->sweep();
        } catch (\Throwable $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'the negative counter was silently repaired for a host with an offset');
    }

    // ------------------------------------------------------------------ HA

    /**
     * HIGH-A. A settlement is only ever valid for the flip that is still live.
     *
     * The job runs on the `wallet` queue, so a backed-up queue is all it takes
     * for it to arrive after two more flips. Measured before the guards: era E1
     * carries 300, flip to tiered (this job queued), flip back to unit (E2), the
     * host earns 900 - and then the old job runs, zeroing a remainder of 900,
     * wiping the offsets that keep the tiered engine off those diamonds, and
     * closing every open unit row WHILE THE UNIT SYSTEM IS LIVE.
     *
     * @test
     */
    public function a_settlement_from_a_superseded_switch_never_touches_the_live_count(): void
    {
        $this->policy();
        $this->goUnit();
        $this->giftWhileUnit(300);

        // The flip that queues the job.
        $this->goTiered();
        $staleJob = new SettleTargetSystemSwitch($this->lastChangeId());

        // ... and two more flips before the queue gets to it. 1900 is one
        // completed unit and a 900 carry, so the live era has BOTH an open unit
        // row and a remainder - without the completed unit the row-closing half
        // of the damage has nothing to close and the case is vacuous.
        $this->goUnit();
        $this->giftWhileUnit(1900);

        $liveRemainder = $this->counter()->remainder();
        $liveOffsets = $this->offsetTotal();
        $openUnitRows = $this->openUnitRowCount();

        // 300 carried over from the closed count (owner 2026-11-11: a switch loses
        // nothing) + 1,900 = 2,200: two units paid, 200 left in the live count.
        $this->assertSame(200, $liveRemainder, 'precondition: the live count is carrying the new era diamonds plus the returned 300');
        $this->assertSame(1, $openUnitRows, 'precondition: and the live era has an open unit row to lose');

        $staleJob->handle($this->ledger());

        $this->assertSame($liveRemainder, $this->counter()->remainder(), 'a stale settlement threw away the live carry');
        $this->assertSame($liveOffsets, $this->offsetTotal(), 'a stale settlement wiped the live offsets');
        $this->assertSame(
            $openUnitRows,
            $this->openUnitRowCount(),
            'a stale settlement closed unit rows while the unit system is live'
        );
    }

    /**
     * HIGH-A, the other half: the carry of a host who has already moved on to a
     * NEWER count must not be settled by the job that closed the old one. The
     * chunk query filters on the epoch; the re-read under the lock has to as
     * well, or the host's live carry is thrown away between the two.
     *
     * @test
     */
    public function the_carry_return_only_touches_counters_of_the_count_being_closed(): void
    {
        $this->policy();
        $this->goUnit();
        $this->giftWhileUnit(300);

        $closedEpoch = UnitTargetLedger::currentEpoch();

        $this->goTiered();
        $this->goUnit();
        $this->giftWhileUnit(700);

        // The 300 of the closed count came back as carry into the new one (owner
        // 2026-11-11): 300 + 700 = one unit paid, nothing left - and the old
        // count's return pass below must still change none of it.
        $this->assertSame(0, $this->counter()->remainder(), 'precondition: the host is on the new count, the returned 300 counted with the 700');
        $this->assertSame(1, (int) $this->counter()->units_paid);

        // The old era's settlement, run directly against the epoch it closed.
        $this->ledger()->returnUnpaidCarryToTheTieredEngine($closedEpoch);

        $this->assertSame(0, $this->counter()->remainder(), 'the live count was settled by the old count job');
        $this->assertSame(1, (int) $this->counter()->units_paid, 'the old count job unwound a paid unit');
    }

    // ------------------------------------------------------------------ HC

    /**
     * HIGH-C, REVERSED (owner, 2026-09-24 - voice-room/meow-live-backend#214).
     * REMOVED, NAMED HERE: the_unit_system_is_refused_on_any_period_but_
     * monthly and the_period_cannot_be_moved_off_monthly_while_the_unit_
     * system_is_live guarded the exact combination the owner has now
     * required - "a switch must never require moving the period" - so both
     * asserted the wrong direction and are replaced, not merely loosened.
     *
     * The unit system used to refuse to turn on under anything but monthly
     * because SettleTargetSystemSwitch::settleTieredWindows() read the LIVE
     * period to close the outgoing tiered window, and by the time it ran the
     * live period could no longer be trusted to describe what that window had
     * actually run under. UnitTargetSystemChange.from_period is the fix:
     * frozen inside switchTo()'s own transaction, before anything flips, and
     * read by the settle job instead of AgencyTargetPeriod::type() - see both
     * classes' docblocks. This proves the capture happens and survives the
     * switch; the settle job itself reading it correctly is pinned in
     * UnitTargetSystemSwitchWeeklyPeriodTest.
     *
     * @test
     */
    public function switching_to_the_unit_system_no_longer_requires_the_monthly_period(): void
    {
        $this->policy();

        $this->setSetting(AgencyTargetPeriod::SETTING_KEY, TargetPeriod::DAILY);
        $this->assertSame(TargetPeriod::DAILY, AgencyTargetPeriod::type(), 'precondition: a sub-monthly period');

        UnitTargetSystem::switchTo(UnitTargetSystem::UNIT, null);

        $this->assertSame(UnitTargetSystem::UNIT, UnitTargetSystem::current());
        $this->assertSame(
            TargetPeriod::DAILY,
            AgencyTargetPeriod::type(),
            'the switch must never move the period it found'
        );
        $this->assertSame(
            TargetPeriod::DAILY,
            DB::table('unit_target_system_changes')->orderByDesc('id')->value('from_period'),
            'the period the outgoing system actually ran on was not captured'
        );
    }

    /**
     * THE OTHER HALF: the period is the level system's setting, never the
     * switch's business, so nothing about turning units on or off may ever
     * refuse an ordinary edit of it - REPLACES the_period_cannot_be_moved_
     * off_monthly_while_the_unit_system_is_live and test_the_period_guard_
     * only_bites_on_the_combination_it_is_about, both of which asserted a
     * DomainException here that the owner's rule says must never exist.
     *
     * @test
     */
    public function the_period_is_never_touched_or_refused_by_either_direction_of_the_switch(): void
    {
        $this->policy();
        $this->setSetting(AgencyTargetPeriod::SETTING_KEY, TargetPeriod::WEEKLY);

        $this->goUnit();
        $this->assertSame(TargetPeriod::WEEKLY, AgencyTargetPeriod::type(), 'the switch moved the period');

        // The level system's own setting is still the operator's business at
        // any time, unit system live or not - no exception, no stripped key.
        Setting::updateOrCreate(['key' => AgencyTargetPeriod::SETTING_KEY], ['value' => TargetPeriod::DAILY]);
        Cache::flush();
        Cache::forever('host_agency', 1);
        $this->assertSame(TargetPeriod::DAILY, AgencyTargetPeriod::type());

        $this->goTiered();
        $this->assertSame(
            TargetPeriod::DAILY,
            AgencyTargetPeriod::type(),
            'the level system finds its own setting exactly as it left it'
        );
    }

    /**
     * REMOVED, NAMED HERE: both_settings_screens_are_refused_the_forbidden_
     * period, neither_guard_can_be_talked_out_of_refusing_by_the_cache and
     * a_refused_period_does_not_half_write_the_settings_page all guarded
     * Common::withoutTheTargetPeriodWhileUnitsAreLive() and Setting::
     * refuseAPeriodTheUnitSystemCannotPayOn() - both deleted with the
     * guard they served (see Setting's and UnitTargetSystemChange's class
     * docblocks). There is no combination left for either screen to refuse,
     * so this replaces all three with the positive case: both screens save
     * the period like any other key while the unit system is live.
     *
     * @test
     */
    public function both_settings_screens_save_the_period_normally_while_the_unit_system_is_live(): void
    {
        $this->policy();
        $this->goUnit();
        $this->actingAs($this->platformAdmin(), 'admin');

        (new \Modules\AgencyApp\Http\Controllers\Admin\AddTargetToJsonController())->targetPercentage(
            Request::create('/target-percentage', 'POST', [
                'hours' => 0, 'days' => 0, 'reels' => 0, 'moments' => 0, 'diamonds' => 100,
                AgencyTargetPeriod::SETTING_KEY => TargetPeriod::DAILY,
            ])
        );

        Cache::flush();
        Cache::forever('host_agency', 1);
        $this->assertSame(TargetPeriod::DAILY, AgencyTargetPeriod::type(), 'agency settings did not save the period');

        (new \App\Http\Controllers\SettingsController())->update(
            Request::create('/app-settings/update', 'POST', [
                AgencyTargetPeriod::SETTING_KEY => TargetPeriod::WEEKLY,
            ])
        );

        Cache::flush();
        Cache::forever('host_agency', 1);
        $this->assertSame(TargetPeriod::WEEKLY, AgencyTargetPeriod::type(), 'app settings did not save the period');
        $this->assertSame(UnitTargetSystem::UNIT, UnitTargetSystem::current(), 'the unit system must still be live');
    }

    /**
     * MEDIUM. The period was readable out of the SHARED cache namespace, so a
     * value with no row behind it decided it.
     *
     * Common::getSettingValue is cache-first and Common::settingCacheKey
     * namespaced only the protected keys, so - measured with ZERO rows in
     * `settings` - one Cache::forever('agency_target_period', 'daily') made
     * AgencyTargetPeriod::type() answer daily. And the write guard never ran,
     * because there was no write. It is the same spoof already closed for
     * agency_target_system, and it matters for the same reason: it puts the
     * forbidden pair live without touching a row.
     *
     * @test
     */
    public function the_period_cannot_be_spoofed_through_the_shared_cache_namespace(): void
    {
        DB::table('settings')->where('key', AgencyTargetPeriod::SETTING_KEY)->delete();
        Cache::flush();
        Cache::forever('host_agency', 1);

        // Exactly what any other writer in this app does when it primes a
        // setting by hand - and with no row behind it.
        Cache::forever(AgencyTargetPeriod::SETTING_KEY, TargetPeriod::DAILY);

        $this->assertSame(
            TargetPeriod::MONTHLY,
            AgencyTargetPeriod::type(),
            'a cached value with no row behind it decided the target period'
        );

        // And the switch still reads the real answer, so the pair stays legal.
        $this->policy();
        $this->goUnit();
    }

    // ------------------------------------------------------------------ N1

    /**
     * N1, CORRECTED (adversarial review 2026-09-24): the carry is credited to
     * TODAY, never to the days it accrued on (see UnitTargetLedger::
     * returnOneCarry()'s docblock - crediting the original day pays nothing
     * the instant that day's window has closed, which for a switch back is
     * the ordinary case, not the exception). The original per-day offsets
     * are read, in NEWEST-FIRST order, only to attribute the carry to the
     * agency each slice accrued under - never written. A carry that never
     * changes agency (this case) has nothing further to observe from the
     * order; UnitTargetSystemSwitchWeeklyPeriodTest pins the day-of-return
     * credit itself across a closed window.
     *
     * @test
     */
    public function the_carry_is_credited_to_today_and_the_original_offsets_are_left_untouched(): void
    {
        $this->policy();
        $this->goUnit();

        // Three days, 700 each: 2100 counted, two units consume 2000, and the
        // 100 left over are the NEWEST day's.
        $days = [];

        foreach ([3, 2, 1] as $back) {
            $day = Carbon::now()->copy()->subDays($back);
            $days[$back] = $day->format('Y-m-d');
            $this->accrueAt(700, $day);
        }

        $this->assertSame(2, (int) $this->counter()->units_paid, 'precondition: two units completed');
        $this->assertSame(100, $this->counter()->remainder(), 'precondition: 100 carried');

        $this->goTiered();
        (new SettleTargetSystemSwitch($this->lastChangeId()))->handle($this->ledger());

        $unchanged = $this->offsetsByDay();

        $this->assertSame(2100, array_sum($unchanged), 'the original offsets must not be rewritten by the return');
        $this->assertSame(700, $unchanged[$days[1]] ?? -1, 'the newest day is untouched, not reduced');
        $this->assertSame(700, $unchanged[$days[2]] ?? -1);
        $this->assertSame(700, $unchanged[$days[3]] ?? -1);

        $this->assertSame(100, $this->returnedCarryTotal(), 'the 100-diamond carry must be credited to today');
    }

    // ------------------------------------------------------------------ M5

    /**
     * M5. A failed accrual is money nothing re-derives, so it must be in
     * PruneFailedJobsKeepingRecords's keep list - which was only ever asserted by
     * a comment.
     *
     * @test
     */
    public function a_failed_accrual_job_is_never_pruned_from_failed_jobs(): void
    {
        $uid = (string) Str::uuid();

        DB::table('failed_jobs')->insert([
            'uuid' => $uid,
            'connection' => 'database',
            'queue' => 'increment-diamond',
            'payload' => json_encode([
                'uuid' => $uid,
                'displayName' => AccrueUnitTargetDiamonds::class,
                'data' => ['commandName' => AccrueUnitTargetDiamonds::class, 'command' => 'x'],
            ]),
            'exception' => 'worker killed',
            'failed_at' => Carbon::now()->subDays(400),
        ]);

        $this->runCommand(new PruneFailedJobsKeepingRecords(), ['--hours' => 720]);

        $this->assertTrue(
            DB::table('failed_jobs')->where('uuid', $uid)->exists(),
            'a failed accrual - diamonds a host received that nothing re-derives - was pruned'
        );
    }

    // ------------------------------------------------------------------ MD

    /**
     * MEDIUM-D. One unreadable failed payload must not silence the pruner for
     * ever: that failed_jobs row is deliberately never deleted, so the refusal
     * would be permanent on the table that grows ~60 GB a year.
     *
     * @test
     */
    public function one_unreadable_failed_payload_refuses_but_can_be_overridden(): void
    {
        $this->policy();
        $this->goUnit();
        $this->accrue(100);

        DB::table('unit_target_accruals')
            ->where('user_id', $this->host->id)
            ->update(['created_at' => Carbon::now()->subDays(40)]);

        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => 'increment-diamond',
            // Names the class, and the command is not a job at all.
            'payload' => json_encode([
                'displayName' => AccrueUnitTargetDiamonds::class,
                'data' => ['command' => 'not-a-serialized-job'],
            ]),
            'exception' => 'worker killed',
            'failed_at' => Carbon::now()->subDays(40),
        ]);

        $refused = $this->runCommand(new PruneUnitTargetAccrualsCommand(), ['--days' => 7]);

        $this->assertSame(PruneUnitTargetAccrualsCommand::FAILURE, $refused);
        $this->assertSame(1, $this->receiptCount(), 'the default must still refuse rather than guess');

        $overridden = $this->runCommand(
            new PruneUnitTargetAccrualsCommand(),
            ['--days' => 7, '--skip-unreadable' => true]
        );

        $this->assertSame(0, $this->receiptCount(), 'the operator override must actually prune');
        $this->assertSame(
            PruneUnitTargetAccrualsCommand::FAILURE,
            $overridden,
            'and it must still end non-zero, or nobody ever hears about the unreadable payload'
        );
    }

    // ------------------------------------------------------------------ M8

    /**
     * M8, DECIDED by the owner on 2026-09-18 and pinned here so nobody "fixes"
     * it later: the counter follows the HOST, so a unit completed at the new
     * agency pays that agency's share in full and the old agency gets nothing.
     *
     * "7000 with the old agency, 3000 with the new one - the unit completes and
     * the new agent takes his share; the difference is tiny." The alternatives
     * were both worse: splitting a unit means paying for part of a unit, and a
     * per-(host, agency) counter loses the carry on every transfer.
     *
     * @test
     */
    public function a_unit_completed_after_a_transfer_pays_the_new_agency_in_full(): void
    {
        $this->policy();
        $this->goUnit();

        // 700 of a 1000-diamond unit earned at the first agency.
        $this->giftWhileUnit(700);
        $this->assertMoney('0.0000', $this->hostWallet(), 'precondition: no unit completed yet');

        $oldAgency = $this->agencyId;

        $newAgency = $this->insertAgency(['bd_id' => $this->bdId, 'status' => 1]);
        UsersJoinedAgency::create([
            'agency_id' => $newAgency,
            'user_id' => $this->host->id,
            'type' => UsersJoinedAgency::JOINED_AS_MEMBER,
            'join_date' => Carbon::now(),
        ]);
        User::query()->whereKey($this->host->id)->update(['agency_id' => $newAgency]);
        $this->host = $this->host->fresh();
        $this->agencyId = $newAgency;

        // The 300 that complete it are earned at the new agency.
        $this->giftWhileUnit(300);

        $this->assertMoney('10.0000', $this->hostWallet(), 'the host is paid the whole unit, carry and all');

        $payout = UnitTargetPayout::query()->where('user_id', $this->host->id)->sole();
        $this->assertSame($newAgency, (int) $payout->agency_id, 'the unit belongs to the agency it completed in');

        $this->assertMoney('1.0000', $this->agencyWallet($newAgency), 'the new agency takes the whole agency share');
        $this->assertMoney('0.0000', $this->agencyWallet($oldAgency), 'and the old agency takes none of it - decided, not overlooked');
    }

    // ------------------------------------------------------------------- H2

    /**
     * H2. The accrual queue is the database driver with retry_after 300 and no
     * worker --timeout, so an ordinary redelivery after a killed worker runs
     * the SAME job payload twice. The sequence unique cannot catch it: a replay
     * is handed a fresh ordinal, and the second payout is perfectly legal.
     *
     * Measured before the fix: counted 2000, units_paid 2, wallet 20.00 for one
     * 1000-diamond gift.
     *
     * @test
     */
    public function a_redelivered_accrual_job_counts_the_gift_once(): void
    {
        $this->policy();
        $this->goUnit();

        $job = new AccrueUnitTargetDiamonds(
            (int) $this->host->id,
            $this->agencyId,
            self::UNIT_DIAMONDS,
            UnitTargetLedger::currentEpoch(),
            UnitTargetLedger::SOURCE_GIFT,
            null
        );

        // Exactly what a redelivery is: the same serialized payload, handled
        // again, because the first attempt's worker died after committing.
        $job->handle($this->ledger());
        $job->handle($this->ledger());

        $counter = $this->counter();
        $this->assertSame(self::UNIT_DIAMONDS, (int) $counter->counted_diamonds, 'the gift was counted twice');
        $this->assertSame(1, (int) $counter->units_paid);
        $this->assertSame(1, UnitTargetPayout::query()->where('user_id', $this->host->id)->count());
        $this->assertMoney('10.0000', $this->hostWallet(), 'the host was paid twice for one gift');
    }

    /** Two DIFFERENT gifts of the same size are two accruals, not a duplicate. */
    public function test_two_separate_gifts_of_the_same_size_are_both_counted(): void
    {
        $this->policy();
        $this->goUnit();

        $epoch = UnitTargetLedger::currentEpoch();

        foreach ([1, 2] as $ignored) {
            (new AccrueUnitTargetDiamonds(
                (int) $this->host->id,
                $this->agencyId,
                self::UNIT_DIAMONDS,
                $epoch,
                UnitTargetLedger::SOURCE_GIFT,
                null
            ))->handle($this->ledger());
        }

        $this->assertSame(2 * self::UNIT_DIAMONDS, (int) $this->counter()->counted_diamonds);
        $this->assertMoney('20.0000', $this->hostWallet());
    }

    /**
     * MEDIUM-2. A job queued by the previous deploy unserialises with no
     * accrual key at all - SerializesModels only restores the properties that
     * were set - and a typed property with no default cannot even be READ.
     * Before the default, that was "must not be accessed before initialization"
     * thrown inside handle() AND inside failed(), so the Log::critical saying a
     * host had not been credited was never written either.
     *
     * @test
     */
    public function a_job_payload_from_before_the_accrual_key_still_counts_once_and_never_throws(): void
    {
        $this->policy();
        $this->goUnit();

        $legacy = $this->jobWithNoAccrualKey(self::UNIT_DIAMONDS);

        $legacy->handle($this->ledger());
        $legacy->handle($this->ledger());

        $this->assertSame(self::UNIT_DIAMONDS, (int) $this->counter()->counted_diamonds, 'the old payload was counted twice');
        $this->assertMoney('10.0000', $this->hostWallet());

        // And the failure path can still say what was lost.
        $this->jobWithNoAccrualKey(500)->failed(new \RuntimeException('queue gave up'));
    }

    // ------------------------------------------------------------------- M3

    /**
     * MEDIUM-3. The receipts are only needed until the queue can no longer
     * redeliver their job; kept for ever they are roughly 60 GB a year on a
     * million gifts a day.
     *
     * @test
     */
    public function the_pruner_drops_receipts_the_queue_can_no_longer_need_and_keeps_the_rest(): void
    {
        $this->policy();
        $this->goUnit();

        $this->accrue(100);
        DB::table('unit_target_accruals')
            ->where('user_id', $this->host->id)
            ->update(['created_at' => Carbon::now()->subDays(30)]);

        $this->accrue(100);

        $this->assertSame(2, $this->receiptCount(), 'precondition: one stale receipt and one fresh');

        $this->runCommand(new PruneUnitTargetAccrualsCommand(), ['--days' => 7]);

        $this->assertSame(1, $this->receiptCount(), 'the stale receipt is gone and the fresh one is not');
    }

    /**
     * MEDIUM-4. A failed accrual is kept in failed_jobs by
     * PruneFailedJobsKeepingRecords and this repo replays such rows on purpose,
     * so its receipt must survive any age-based retention - or the replay
     * counts the gift a second time.
     *
     * @test
     */
    public function a_receipt_whose_job_is_still_in_failed_jobs_is_never_pruned(): void
    {
        $this->policy();
        $this->goUnit();

        $failedJob = new AccrueUnitTargetDiamonds(
            (int) $this->host->id,
            $this->agencyId,
            100,
            UnitTargetLedger::currentEpoch(),
            UnitTargetLedger::SOURCE_GIFT,
            null
        );

        // The receipt this job wrote before the worker died on a later attempt.
        $this->ledger()->accrue(
            (int) $this->host->id,
            $this->agencyId,
            100,
            UnitTargetLedger::currentEpoch(),
            UnitTargetLedger::SOURCE_GIFT,
            null,
            $failedJob->accrualKey()
        );

        // And an unrelated one, to prove the pruner still does its job.
        $this->accrue(100);

        DB::table('unit_target_accruals')
            ->where('user_id', $this->host->id)
            ->update(['created_at' => Carbon::now()->subDays(40)]);

        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => 'increment-diamond',
            // The shape Laravel writes, displayName included: that is the
            // field PruneFailedJobsKeepingRecords matches a job class on, and a
            // hand-rolled payload without it would let this pass for the wrong
            // reason.
            'payload' => json_encode([
                'uuid' => (string) Str::uuid(),
                'displayName' => AccrueUnitTargetDiamonds::class,
                'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
                'data' => [
                    'commandName' => AccrueUnitTargetDiamonds::class,
                    'command' => serialize($failedJob),
                ],
            ]),
            'exception' => 'worker killed',
            'failed_at' => Carbon::now()->subDays(40),
        ]);

        $this->assertSame(2, $this->receiptCount(), 'precondition: two stale receipts');

        $this->runCommand(new PruneUnitTargetAccrualsCommand(), ['--days' => 7]);

        $this->assertSame(
            1,
            $this->receiptCount(),
            'the receipt of a job that can still be replayed out of failed_jobs was pruned'
        );
        $this->assertTrue(
            DB::table('unit_target_accruals')
                ->where('accrual_digest', UnitTargetAccrual::digestFor($failedJob->accrualKey()))
                ->exists(),
            'and it is the replayable one that survived'
        );
    }

    /** And it refuses a retention short enough to let a redelivery double-count. */
    public function test_the_pruner_refuses_to_drop_receipts_a_redelivery_could_still_need(): void
    {
        $this->policy();
        $this->goUnit();
        $this->accrue(100);

        DB::table('unit_target_accruals')
            ->where('user_id', $this->host->id)
            ->update(['created_at' => Carbon::now()->subDays(30)]);

        $exit = $this->runCommand(new PruneUnitTargetAccrualsCommand(), ['--days' => 1]);

        $this->assertSame(PruneUnitTargetAccrualsCommand::FAILURE, $exit);
        $this->assertSame(1, $this->receiptCount(), 'nothing may be dropped when the retention is refused');
    }

    /**
     * MEDIUM-3. The two halves of the digest definition must agree.
     *
     * 2026_09_18_130000 backfills with the SERVER's SHA2(); every lookup
     * afterwards uses PHP's hash(). If those ever differed, every receipt
     * written before the conversion would stop matching its own job and every
     * one of those gifts would be counted twice on redelivery - silently, with
     * the unique index doing exactly what it was told.
     *
     * Asserted as the expression, not by running the migration: a test that
     * takes the table down to the old shape and back is DDL, it commits the
     * test transaction, and - measured while writing this - it cannot restore a
     * database that is itself half way through the conversion. The ordering
     * that makes the conversion safe is structural (the new unique is added
     * before the old one is dropped, the re-entry guard asks for the FINAL
     * state, and 2026_09_18_140000 converges anything the first version left);
     * what needs checking here is the arithmetic.
     *
     * @test
     */
    public function the_server_side_backfill_computes_the_digest_php_looks_receipts_up_by(): void
    {
        foreach (['conversion-fixture', 'legacy-key-one', str_repeat('k', 64)] as $key) {
            $fromTheServer = strtolower((string) DB::selectOne(
                'SELECT HEX(UNHEX(LEFT(SHA2(?, 256), 32))) AS digest',
                [$key]
            )->digest);

            $this->assertSame(
                bin2hex(UnitTargetAccrual::digestFor($key)),
                $fromTheServer,
                "the migration's backfill and the runtime lookup disagree for {$key}"
            );
        }
    }

    // ------------------------------------------------------------------- H3

    /**
     * H3. What a unit is worth is unit_amount PER unit_diamonds. Guarding the
     * amount alone lets the rate move by any factor as long as the amount does
     * not: 10000 diamonds for $10 replaced by 100 diamonds for $10 is a
     * hundredfold rate rise, and a host carrying 9999 diamonds is paid $1000 by
     * the next single diamond.
     *
     * @test
     */
    public function a_sharp_change_in_the_rate_needs_confirming_even_when_the_amount_does_not_move(): void
    {
        $previous = $this->policy(['unit_diamonds' => 10000, 'unit_amount' => '10.0000']);

        $this->assertTrue(
            UnitTargetPolicy::isSharpRateChange('10.0000', 100, $previous),
            'a hundredfold rate rise must be confirmed, whatever the amount says'
        );

        $this->assertFalse(
            UnitTargetPolicy::isSharpRateChange('11.0000', 10000, $previous),
            'an ordinary rate change must not nag'
        );

        $this->assertTrue(
            UnitTargetPolicy::isSharpRateChange('1000.0000', 10000, $previous),
            'and the amount on its own is still guarded'
        );

        $this->assertFalse(
            UnitTargetPolicy::isSharpRateChange('10.0000', 1000, null),
            'a first version has nothing to deviate from'
        );
    }

    // ------------------------------------------------------------------- H4

    /**
     * H4. remaining-diamonds converts the carry of an OPEN salary row into
     * coins at the end of the month. A unit row is open for ever and its
     * remaining_diamond is the live carry toward the next unit, so the same
     * diamonds were paid once as coins and again as dollars the moment the
     * carry completed.
     *
     * @test
     */
    public function the_month_end_remaining_diamonds_sweep_never_touches_a_unit_rows_carry(): void
    {
        // Last month, so the command's "previous month" window sees the row.
        Carbon::setTestNow(Carbon::create(2026, 8, 20, 12, 0, 0, 'UTC'));
        $this->policy();
        $this->goUnit();
        $this->accrue(1500);
        Carbon::setTestNow(Carbon::create(2026, 9, 18, 12, 0, 0, 'UTC'));

        $row = UserTargetEarning::query()->where('user_id', $this->host->id)->sole();
        $this->assertSame(500, (int) $row->remaining_diamond, 'precondition: the row carries the live remainder');

        $this->setSetting('remaining_diamonds_action', '1');
        $this->setSetting('remaining_diamonds', 'coins');
        $this->setSetting('exchange_coin_percentage', '100');

        $coinsBefore = (int) User::query()->whereKey($this->host->id)->value('coin_balance');

        $this->runCommand(new RemainingDiamondUsersCommand());

        $this->assertSame(
            $coinsBefore,
            (int) User::query()->whereKey($this->host->id)->value('coin_balance'),
            'the carry toward the next unit was paid out as coins as well'
        );
        $this->assertSame(
            0,
            DB::table('remaining_diamonds')->where('user_id', $this->host->id)->count(),
            'and a conversion was recorded for it'
        );
    }

    // ------------------------------------------------------------------- H5

    /**
     * H5. users:freeze-unfinished raises earnings_transfer_enabled when a host has one
     * open and one closed row for the same (month, year, agency). A switch to
     * the unit system creates exactly that pair for every active host - the
     * tiered row it closes, and the unit row the first gift opens - and
     * ChargeController then answers 407 "Transfer salary has been disabled" to
     * all of them, within ten minutes of the flip.
     *
     * @test
     */
    public function switching_to_the_unit_system_does_not_freeze_every_hosts_salary_transfer(): void
    {
        $this->primeTieredLadder();
        $this->giftWhileTiered(120000);
        (new HostEarningsService($this->host))->calculateTarget();

        $this->policy();
        $this->goUnit();
        (new SettleTargetSystemSwitch($this->lastChangeId()))->handle($this->ledger());

        $this->accrue(1500);

        $this->assertSame(
            2,
            UserTargetEarning::query()->where('user_id', $this->host->id)->count(),
            'precondition: the closed tiered row and the open unit row, same month, same agency'
        );

        $this->runCommand(new FreezeUsersCommand());

        $this->assertSame(
            0,
            (int) User::query()->whereKey($this->host->id)->value('earnings_transfer_enabled'),
            'the host lost salary transfer because the two systems each left a row'
        );
    }

    // ------------------------------------------------------------------- M6

    /** @test */
    public function the_indexes_the_no_double_pay_proof_rests_on_exist(): void
    {
        $this->assertTrue(
            $this->indexExists('unit_target_payouts', 'uq_unit_target_payouts_sequence'),
            'without this unique index two writers can both pay the same unit ordinal'
        );
        $this->assertTrue(
            $this->indexExists('unit_target_counters', 'uq_unit_target_counters_user'),
            'without this unique index a host can end up with two counters'
        );
        $this->assertTrue(
            $this->indexExists('unit_target_accruals', 'uq_unit_target_accruals_digest'),
            'without this unique index a redelivered accrual is counted twice'
        );
    }

    // ------------------------------------------------------------------- M7

    /**
     * M7. currentEpoch() is remembered for ever, and the observer forgot it
     * INSIDE the switch transaction. Any reader between the forget and the
     * commit re-cached the pre-commit answer permanently - and progress() calls
     * it on every request, including while the app is tiered and the epoch
     * means nothing.
     *
     * @test
     */
    public function the_epoch_is_not_cached_by_a_reader_while_the_app_is_tiered(): void
    {
        Cache::forget(UnitTargetLedger::EPOCH_CACHE_KEY);

        $this->ledger()->progress($this->host);

        $this->assertFalse(
            Cache::has(UnitTargetLedger::EPOCH_CACHE_KEY),
            'a tiered read must not put an epoch in a cache that is kept for ever'
        );
    }

    /** And after a switch the cached epoch is the one that committed. */
    public function test_the_cached_epoch_follows_the_switch(): void
    {
        $this->policy();
        $this->goUnit();

        $this->assertSame($this->lastChangeId(), UnitTargetLedger::currentEpoch());

        $this->goTiered();
        $this->policy();
        $this->goUnit();

        $this->assertSame($this->lastChangeId(), UnitTargetLedger::currentEpoch(), 'a second round trip opens a new count');
    }

    // ------------------------------------------------------------------ L10

    /**
     * L10. The reversal floors counted_diamonds at zero. Leaving
     * consumed_diamonds above it makes remainder() negative, and the host's
     * next diamonds disappear into it.
     *
     * The inconsistent state is written directly: the loop cannot normally
     * produce it, and an invariant that only holds while nothing else is wrong
     * is not an invariant.
     *
     * @test
     */
    public function a_floored_counter_can_never_be_left_with_a_negative_remainder(): void
    {
        $this->policy();
        $this->goUnit();

        $this->accrue(1000);

        // Consumed stays where it is while the counted total is wiped - the
        // shape a lost payout row or a hand-edited counter leaves behind.
        DB::table('unit_target_counters')
            ->where('user_id', $this->host->id)
            ->update(['counted_diamonds' => 0]);
        DB::table('unit_target_payouts')->where('user_id', $this->host->id)->delete();

        $this->ledger()->reverse(
            (int) $this->host->id,
            100,
            UnitTargetLedger::currentEpoch(),
            'correction',
            null,
            'test-reversal-' . Str::uuid()
        );

        $counter = $this->counter();
        $this->assertSame(0, (int) $counter->counted_diamonds);
        $this->assertGreaterThanOrEqual(0, $counter->remainder(), 'a negative remainder eats the next gifts silently');

        // And the next gift is counted from zero, not against a hole: a full
        // unit of diamonds completes a full unit.
        $unitsBefore = (int) $counter->units_paid;
        $this->accrue(self::UNIT_DIAMONDS);

        $this->assertSame($unitsBefore + 1, (int) $this->counter()->units_paid, 'the next gift fell into the hole');
        $this->assertSame(0, $this->counter()->remainder());
    }

    // -------------------------------------------------------------- fixtures

    private function ledger(): UnitTargetLedger
    {
        return app(UnitTargetLedger::class);
    }

    private function policy(array $overrides = []): UnitTargetPolicy
    {
        $now = Carbon::now();

        $attributes = array_merge([
            'unit_diamonds' => self::UNIT_DIAMONDS,
            'unit_amount' => '10.0000',
            'agency_percent' => '10.00',
            'bd_percent' => '5.00',
            'effective_from' => $now->copy(),
        ], $overrides);
        // the amounts of the 11-11 model on the version itself (the agency's and the BD's percent of the host's amount): a version of the
        // percentage shape is priced only while the old target rate is set, which an earlier class may or may not have left (engine reds
        // card, 11-19: 19 tests here errored "the policy in force carries no dollar amounts" when this class ran first)
        $attributes['agency_amount'] ??= bcdiv(bcmul((string) $attributes['unit_amount'], (string) $attributes['agency_percent'], 6), '100', 4);
        $attributes['bd_amount'] ??= bcdiv(bcmul((string) $attributes['unit_amount'], (string) $attributes['bd_percent'], 6), '100', 4);
        $policy = new UnitTargetPolicy($attributes);

        $policy->validatedAt = $now;
        $policy->save();

        return $policy;
    }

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

    private function lastChangeId(): int
    {
        return (int) DB::table('unit_target_system_changes')->max('id');
    }

    private function accrue(int $diamonds): void
    {
        $this->ledger()->accrue(
            (int) $this->host->id,
            $this->agencyId,
            $diamonds,
            UnitTargetLedger::currentEpoch(),
            UnitTargetLedger::SOURCE_GIFT,
            null,
            'test-accrual-' . Str::uuid()
        );
    }

    /**
     * A gift received while the TIERED system is live: the monthly bucket, and
     * nothing else - exactly what UpdateUserWhenSendGift writes.
     */
    private function giftWhileTiered(int $diamonds, ?int $agencyId = null): void
    {
        incrementMonthlyDiamondBatch([[$this->host->id, $agencyId ?? $this->agencyId, $diamonds]]);
    }

    /**
     * A gift received while the UNIT system is live: the SAME monthly bucket
     * write - the counter is shared and half the app reads it, so it keeps
     * climbing - plus the accrual the gift path dispatches.
     */
    private function giftWhileUnit(int $diamonds): void
    {
        incrementMonthlyDiamondBatch([[$this->host->id, $this->agencyId, $diamonds]]);
        $this->accrue($diamonds);
    }

    /** One ordinary ten-minute sweep of this host. */
    private function sweep(): void
    {
        (new HostEarningsService($this->host->fresh()))->calculateTarget();
    }

    /**
     * A platform admin, so the two settings screens get past their permission
     * check and actually reach the write this case is about.
     */
    private function platformAdmin(): \App\Models\Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'i154hc_' . uniqid(),
            'password' => bcrypt('x'),
            'name' => 'issue 154 HIGH-C',
            'type' => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return \App\Models\Admin::findOrFail($id);
    }

    private function openUnitRowCount(): int
    {
        return UserTargetEarning::query()
            ->where('user_id', $this->host->id)
            ->where('period_type', UnitTargetLedger::PERIOD_TYPE)
            ->where('is_finished', 0)
            ->count();
    }

    /** @return array<string, int> offset diamonds per day */
    private function offsetsByDay(): array
    {
        $rows = [];

        foreach (DB::table('unit_target_diamond_offsets')->where('user_id', $this->host->id)->get() as $row) {
            $rows[substr((string) $row->offset_date, 0, 10)] = (int) $row->diamonds;
        }

        return $rows;
    }

    /** An accrual stamped with the instant a gift was really sent. */
    private function accrueAt(int $diamonds, \Carbon\Carbon $sentAt): void
    {
        $this->ledger()->accrue(
            (int) $this->host->id,
            $this->agencyId,
            $diamonds,
            UnitTargetLedger::currentEpoch(),
            UnitTargetLedger::SOURCE_GIFT,
            null,
            'test-accrual-' . Str::uuid(),
            $sentAt->getTimestamp()
        );
    }

    private function offsetTotal(): int
    {
        return (int) DB::table('unit_target_diamond_offsets')
            ->where('user_id', $this->host->id)
            ->sum('diamonds');
    }

    /** unit_target_returned_carries - the carry credited to the day of a return, see UnitTargetReturnedCarry. */
    private function returnedCarryTotal(): int
    {
        return (int) DB::table('unit_target_returned_carries')
            ->where('user_id', $this->host->id)
            ->sum('diamonds');
    }

    private function monthlyCounter(?int $agencyId = null): int
    {
        return (int) DB::table('monthly_diamond_receives')
            ->where('user_id', $this->host->id)
            ->where('agency_id', $agencyId ?? $this->agencyId)
            ->where('month', (int) Carbon::now()->month)
            ->where('year', (int) Carbon::now()->year)
            ->value('monthly_diamond_received');
    }

    private function agencyWallet(?int $agencyId = null): string
    {
        return (string) (DB::table('agency_wallets')
            ->where('agency_id', $agencyId ?? $this->agencyId)
            ->value('balance') ?? '0');
    }

    private function counter(): ?UnitTargetCounter
    {
        return UnitTargetCounter::query()->where('user_id', $this->host->id)->first();
    }

    private function hostWallet(): string
    {
        return (string) (DB::table('users_wallets')->where('user_id', $this->host->id)->value('balance') ?? '0');
    }

    private function assertMoney(string $expected, string $actual, string $message = 'amount'): void
    {
        $this->assertSame(0, bccomp($expected, $actual, 4), $message . " (expected {$expected}, got {$actual})");
    }

    private function setSetting(string $key, string $value): void
    {
        DB::table('settings')->where('key', $key)->delete();
        DB::table('settings')->insert(['key' => $key, 'value' => $value]);
        Cache::forget($key);
        Cache::forget(Common::settingCacheKey($key));
    }

    private function primeTieredLadder(): void
    {
        foreach ([
            'diamonds' => '100',
            'hours' => '0',
            'days' => '0',
            \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY => '1000',
            'zones_coins' => '1000',
        ] as $key => $value) {
            $this->setSetting($key, $value);
        }

        // TWO tiers. One tier cannot show the finding at all: the tiered payout
        // is a function of the TIER's diamonds, not the host's, so a host who
        // stays inside one tier is paid the same figure whatever the counter
        // says. The double pay appears the moment the units push the shared
        // counter over the NEXT tier.
        //
        // FIXTURE ONLY, adversarial review 2026-09-23 (#154 step 6): a raw
        // Target::create() with no generation_id is refused by
        // 2026_09_23_030000's BEFORE INSERT trigger - TargetGeneration::
        // startNew() is the only way to write a tier now. No assertion below
        // changed; this is the same two tiers, same values, priced the same.
        TargetGeneration::startNew(
            array_map(fn ($diamonds) => [
                'diamonds' => $diamonds,
                'usd' => 70,
                'hours' => 0,
                'days' => 0,
                'agency_share' => 7,
                'app_profit_percentage' => 20,
                'db_percentage' => 3,
            ], [100000, 200000]),
            Carbon::now()->subHour()
        );

        UsersJoinedAgency::create([
            'agency_id' => $this->agencyId,
            'user_id' => $this->host->id,
            'type' => UsersJoinedAgency::JOINED_AS_MEMBER,
            'join_date' => Carbon::now()->copy()->subMonths(2),
        ]);

    }

    private function runCommand($command, array $options = []): int
    {
        $command->setLaravel($this->app);

        $input = new ArrayInput($options);

        if ($options !== []) {
            // The command reads its flags off the bound input, so a command
            // under test has to be given one that actually carries them.
            $input->bind($command->getDefinition());
        }

        $command->setInput($input);
        $command->setOutput(new OutputStyle($input, new BufferedOutput()));

        return (int) $command->handle();
    }

    /**
     * A job exactly as the previous deploy's payload unserialises: every
     * property set except the accrual key, which did not exist yet.
     */
    private function jobWithNoAccrualKey(int $diamonds): AccrueUnitTargetDiamonds
    {
        $job = new AccrueUnitTargetDiamonds(
            (int) $this->host->id,
            $this->agencyId,
            $diamonds,
            UnitTargetLedger::currentEpoch(),
            UnitTargetLedger::SOURCE_GIFT,
            null
        );

        $property = new \ReflectionProperty($job, 'accrualKey');
        $property->setAccessible(true);
        $property->setValue($job, '');

        return $job;
    }

    private function receiptCount(): int
    {
        return (int) DB::table('unit_target_accruals')->where('user_id', $this->host->id)->count();
    }

    private function indexExists(string $table, string $index): bool
    {
        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->where('index_name', $index)
            ->exists();
    }
}
