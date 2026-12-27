<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\AgencyApp\Console\UpdateUserSalaries;
use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\AgencyApp\Entities\Target;
use Modules\AgencyApp\Entities\TargetGeneration;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Carbon\Carbon;
use Illuminate\Console\OutputStyle;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * A host's salary is not a function of his diamonds alone.
 *
 * The sweep only ever looked at `target_earning_needs_update`, a dirty bit raised by
 * UpdateUserWhenSendGift when a gift arrives. That answers "did he EARN since we
 * last looked" - and says nothing about the tier ladder or the distribution
 * shares, which are the other half of the equation. A host who stops earning
 * therefore leaves the sweep permanently and keeps being carried at whatever the
 * settings were the last time someone sent him a gift.
 *
 * Measured on a client: one user_target_earnings row frozen at
 * 2026-09-05 12:30 carrying 110.00, against the 65.90 the shares that replaced
 * them on 09-07 produce. Nine days.
 *
 * What is locked down here:
 *   1. a settings or tier edit puts a host who earned NOTHING back in the sweep;
 *   2. an ordinary run does NOT - the sweep stays incremental, it does not become
 *      a full pass over every host of every client 144 times a day;
 *   3. the first run after a deploy or a cache flush restates nothing, because
 *      the owner's rule is that the new arithmetic applies from now on and never
 *      backwards over what a host has already been credited with;
 *   4. a settled month is never reconciled.
 *
 * The amounts are asserted literally, from the settings, exactly as the money
 * guard in SalarySweepFailureIsNotSilentTest does.
 */
class SalarySweepFollowsSettingsChangesTest extends AgencyRegressionTestCase
{
    private const MONTH = 9;

    private const YEAR = 2026;

    /** Clears the tier seeded below with room to spare. */
    private const EARNED = 120000;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['user_target_earnings', 'monthly_diamond_receives', 'users_joined_agencies', 'targets', 'settings'] as $table) {
            if (!Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in meow_qa_test.");
            }
        }

        // A settings change makes the sweep walk EVERY host, so "every host" has
        // to be this fixture and nothing else for the counts below to mean
        // anything. DatabaseTransactions rolls this back.
        User::query()->where('agency_id', '!=', 0)->update(['agency_id' => 0, 'target_earning_needs_update' => 0]);
        Target::query()->delete();

        Carbon::setTestNow(Carbon::create(self::YEAR, self::MONTH, 15, 12, 0, 0, 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Cache::flush();
        parent::tearDown();
    }

    private function command(): UpdateUserSalaries
    {
        $command = new UpdateUserSalaries();
        $command->setLaravel($this->app);
        $command->setOutput(new OutputStyle(new ArrayInput([]), new BufferedOutput()));

        return $command;
    }

    /**
     * The whole distribution, written to the table and read back through an
     * empty cache - the state a live panel leaves behind on save.
     */
    private function setSetting(string $key, string $value): void
    {
        DB::table('settings')->where('key', $key)->delete();
        DB::table('settings')->insert(['key' => $key, 'value' => $value]);
        Cache::forget($key);
    }

    /** Diamonds share 100%, no hours/days requirement, 1000 diamonds to the USD. */
    private function primeSettings(string $diamondsShare = '100'): void
    {
        $this->setSetting('diamonds', $diamondsShare);
        $this->setSetting('hours', '0');
        $this->setSetting('days', '0');
        $this->setSetting(\Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY, '1000');
        $this->setSetting('zones_coins', '1000');

        Cache::forever('host_agency', true);
    }

    private function makeHost(int $agencyId, int $dirty = 1): User
    {
        $host = $this->makeUser([
            'agency_id'         => $agencyId,
            'type_user'         => 1,
            'target_earning_needs_update' => $dirty,
            'monthly_days'      => 0,
        ]);

        UsersJoinedAgency::create([
            'agency_id' => $agencyId,
            'user_id'   => $host->id,
            'type'      => UsersJoinedAgency::JOINED_AS_MEMBER,
            'join_date' => Carbon::create(self::YEAR, 1, 1, 0, 0, 0, 'UTC'),
        ]);

        return $host;
    }

    private function recordDiamonds(User $host, int $agencyId, int $amount): void
    {
        MonthlyDiamondReceive::updateOrCreate(
            [
                'user_id'   => $host->id,
                'agency_id' => $agencyId,
                'month'     => self::MONTH,
                'year'      => self::YEAR,
            ],
            ['monthly_diamond_received' => $amount]
        );
    }

    private function seedTier(float $usd = 70): Target
    {
        // TargetGeneration::startNew(), not Target::create() (fifth
        // adversarial review, third pass, 2026-09-24 - a bare insert is
        // refused by the insert-only trigger, 2026_09_23_030000, dead since
        // that migration shipped with zero assertions ever running).
        return TargetGeneration::startNew([[
            'diamonds'              => 100000,
            'usd'                   => $usd,
            'hours'                 => 0,
            'days'                  => 0,
            'agency_share'          => 7,
            'app_profit_percentage' => 20,
            'db_percentage'         => 3,
        ]], Carbon::now()->subHour())->tiers()->first();
    }

    private function salaryRow(User $host): ?UserTargetEarning
    {
        return UserTargetEarning::where('user_id', $host->id)
            ->where('month', self::MONTH)
            ->where('year', self::YEAR)
            ->first();
    }

    /**
     * One scheduled run.
     *
     * The clock is moved first, and that is load-bearing: the sweep de-duplicates
     * hosts with a 30-second Cache::add() lock, so two runs against a frozen
     * clock make the second one a silent no-op and every assertion below would
     * pass for the wrong reason. Ten minutes is the real interval.
     *
     * Returns the command instance (MEDIUM-E, ninth adversarial review,
     * 2026-09-24): Cache::add()'s claim key
     * (UserEarningsTrait::calculateUserSalary()) is set BEFORE the try block
     * that actually prices the host, so Cache::has() alone proves only "was
     * claimed", not "was priced" - a host whose pricing throws still leaves
     * that key set. $command->salaryFailures (public, reset per call) is the
     * only signal that distinguishes the two; callers that need real proof
     * of settlement assert on it, not just on the claim key.
     */
    private function sweep(int $month = self::MONTH): UpdateUserSalaries
    {
        Carbon::setTestNow(Carbon::now()->addMinutes(10));

        $command = $this->command();
        $command->calculateUserSalary(month: $month, year: self::YEAR);

        return $command;
    }

    /**
     * Brings the host to a calculated, clean state (dirty bit cleared) and
     * leaves the settings fingerprint recorded - the steady state every
     * assertion below starts from.
     */
    private function settleHost(User $host): void
    {
        $this->sweep();

        $this->assertSame(
            0,
            (int) User::whereKey($host->id)->value('target_earning_needs_update'),
            'Fixture precondition: the host has been calculated and is no longer dirty.'
        );
        $this->assertNotNull(
            Cache::get(UpdateUserSalaries::SETTINGS_FINGERPRINT_KEY),
            'Fixture precondition: the sweep recorded the settings it ran under.'
        );
    }

    /**
     * THE PERFORMANCE GUARD. The sweep runs 144 times a day on five live
     * databases; if an ordinary run walked every host it would be a full pass
     * every ten minutes on every client.
     *
     * Proven by consequence, not by counting queries: the host's diamonds are
     * moved behind the sweep's back without raising the dirty bit. A sweep that
     * still reads 120,000 did not look at him.
     */
    public function test_an_ordinary_run_does_not_touch_a_host_who_earned_nothing(): void
    {
        $this->primeSettings();

        $agencyId = $this->insertAgency();
        $host     = $this->makeHost($agencyId);
        $idle     = $this->makeHost($agencyId, dirty: 0);
        $this->seedTier();
        $this->recordDiamonds($host, $agencyId, self::EARNED);

        $this->settleHost($host);
        $this->assertSame(70.0, round((float) $this->salaryRow($host)->earning_usd, 2));

        // Neither the settings nor the tier ladder move; only the diamonds do,
        // and nothing marks the host dirty.
        $this->recordDiamonds($host, $agencyId, 200000);
        $this->recordDiamonds($idle, $agencyId, 200000);

        $this->sweep();

        $this->assertSame(
            self::EARNED,
            (int) $this->salaryRow($host)->achieved_diamond,
            'A clean host must stay out of an unchanged sweep.'
        );
        $this->assertNull(
            $this->salaryRow($idle),
            'A host who was never dirty must not be pulled in by an unchanged sweep.'
        );
    }

    /**
     * THE HOLE, CLOSED — AND THEN BOUNDED (owner, unified-earnings-engine step
     * 2, 2026-09-21). The shares move; the host has received nothing since,
     * so his dirty bit is down - and he IS recalculated anyway, an UPWARD
     * move applying in full.
     *
     * A DOWNWARD move is a different question, and this fixture is a downward
     * one on purpose: halving the diamonds share would otherwise halve every
     * one of the four terms, 70/7/20/3 -> 35.00/3.50/10.00/1.50. Measured
     * against the code before the floor widened, that recompute really did
     * walk users_wallets.balance from 70.0000 down to 35.0000 (sync queue,
     * UpdateUserWalletBalances -> WalletHelper::addAllBalancesByDiffs) - a
     * genuine withdrawal of money already paid, the same shape as incident #6.
     * The owner's rule ("طالما نزل في المحفظة خلاص بقى سجل ما ينفعش يتعدل
     * عليه") means the reconciliation may still RUN for this host - the
     * fingerprint still advances below - but its result on an existing row is
     * now floored at what that row already held
     * (HostEarningsService::neverBelowWhatWasAlreadyPaid). Correcting a
     * genuine overpayment needs a separate, signed reversal entry, which does
     * not exist yet (unified-earnings-engine step 5) - until it does, an
     * overpayment simply holds rather than being clawed back silently.
     */
    public function test_a_shares_change_recalculates_a_host_who_earned_nothing(): void
    {
        $this->primeSettings();

        $agencyId = $this->insertAgency();
        $host     = $this->makeHost($agencyId);
        $this->seedTier();
        $this->recordDiamonds($host, $agencyId, self::EARNED);

        $this->settleHost($host);
        $before = Cache::get(UpdateUserSalaries::SETTINGS_FINGERPRINT_KEY);
        $walletBeforeReprice = (float) DB::table('users_wallets')->where('user_id', $host->id)->value('balance');

        $this->setSetting('diamonds', '50');

        $command = $this->sweep();

        $row = $this->salaryRow($host);

        $this->assertSame(70.0, round((float) $row->earning_usd, 2), 'host share must hold at what was already paid, not fall to 35.0');
        $this->assertSame(7.0, round((float) $row->agency_earning_usd, 2), 'agency share');
        // owner 2026-11-11: no app share in the pricing model; a BD amount is owed only where the agency has a BD (none here)
        $this->assertSame(0.0, round((float) $row->app_profit, 2), 'app share');
        $this->assertSame(0.0, round((float) $row->bd_commission_usd, 2), 'BD share');
        $this->assertSame(
            self::EARNED,
            (int) $row->achieved_diamond,
            'The diamonds are the host\'s own and must not move.'
        );

        $this->assertSame(
            $walletBeforeReprice,
            (float) DB::table('users_wallets')->where('user_id', $host->id)->value('balance'),
            'the reconciliation must not debit money already credited for this window.'
        );

        $this->assertNotSame(
            $before,
            Cache::get(UpdateUserSalaries::SETTINGS_FINGERPRINT_KEY),
            'The sweep must record the settings it has now reconciled onto, even though the floor held the amount.'
        );

        // THIS HOST WAS ACTUALLY VISITED - not inferred from a number the
        // floor made identical to "never touched" (fifth adversarial
        // review, sixth pass, 2026-09-24, HIGH-5: the twelve tests this
        // whole file's own trigger fix revived went 12/12 green under a
        // one-line mutation gutting the reconciliation entirely, because
        // "computed and floored back to the same figure" and "never
        // computed at all" produce an identical earning_usd column once the
        // floor is doing its job). The per-host throttle claim
        // (UserEarningsTrait::calculateUserSalary()'s own Cache::add() at
        // the moment it actually processes this host) is ground truth,
        // independent of what the computation concluded.
        $this->assertTrue(
            Cache::has('cache-data-mystore-' . $host->id . '-' . self::YEAR . '-' . self::MONTH),
            'THE FIX: the host must have been claimed and processed by this sweep, not merely agree with the number it would have had anyway'
        );

        // MEDIUM-E, ninth adversarial review, 2026-09-24: the claim key above
        // is set before calculateTarget() runs at all, so it cannot tell
        // "settled" from "thrown and caught" - $command->salaryFailures is
        // the one signal that can. An empty list here is the actual proof
        // this host was recomputed, not merely claimed by a sweep whose
        // pricing pass then failed silently underneath the floor.
        $this->assertSame(
            [],
            $command->salaryFailures,
            'THE REAL PROOF: this host must have been recomputed without error, not just claimed'
        );
    }

    /**
     * The reconciliation is a one-off, not a new mode: the run after it is
     * incremental again. Otherwise one settings edit would cost a full pass
     * every ten minutes for the rest of the month.
     */
    public function test_the_reconciliation_does_not_persist_into_the_next_run(): void
    {
        $this->primeSettings();

        $agencyId = $this->insertAgency();
        $host     = $this->makeHost($agencyId);
        $this->seedTier();
        $this->recordDiamonds($host, $agencyId, self::EARNED);

        $this->settleHost($host);
        $this->setSetting('diamonds', '50');

        $this->sweep();
        // Floored at what was already paid — see test_a_shares_change_recalculates_a_host_who_earned_nothing.
        $this->assertSame(70.0, round((float) $this->salaryRow($host)->earning_usd, 2));

        // Behind the sweep's back again, dirty bit still down.
        $this->recordDiamonds($host, $agencyId, 200000);

        $this->sweep();

        $this->assertSame(
            self::EARNED,
            (int) $this->salaryRow($host)->achieved_diamond,
            'With the settings settled again the sweep must be incremental.'
        );
    }

    /**
     * A tier edit is a settings change: it is half of the payout formula. A
     * DOWNWARD edit is floored at what the row already holds, for the same
     * reason a downward shares change is (see
     * test_a_shares_change_recalculates_a_host_who_earned_nothing) - the tier
     * edit here (70% of the tier to the host down to 50%) is not
     * distinguishable from a shares edit at the wallet: both are a decrease on
     * an existing row.
     */
    public function test_a_tier_edit_recalculates_a_host_who_earned_nothing(): void
    {
        $this->primeSettings();

        $agencyId = $this->insertAgency();
        $host     = $this->makeHost($agencyId);
        $tier     = $this->seedTier();
        $this->recordDiamonds($host, $agencyId, self::EARNED);

        $this->settleHost($host);

        // 70% of the tier to the host becomes 50% - a NEW generation, not a
        // raw UPDATE (fifth adversarial review, third pass, 2026-09-24: a
        // tier row is insert-only, 2026_09_23_030000). This does not go
        // through TargetController's panel action (no admin, no lock, no
        // closeOpenTieredWindowsForLadderChange()) - it is simulating the
        // ladder simply being DIFFERENT the next time this host is swept,
        // exactly like the pre-#154 test did with a raw column update. The
        // host's already-open row stays open and gets recomputed in place
        // against the new generation, which is exactly what this test's own
        // floor guard (neverBelowWhatWasAlreadyPaid) needs to be exercised.
        TargetGeneration::startNew([[
            'diamonds' => (float) $tier->diamonds,
            'usd' => 50,
            'hours' => (float) $tier->hours,
            'days' => (float) $tier->days,
            'agency_share' => (float) $tier->agency_share,
            'app_profit_percentage' => (float) $tier->app_profit_percentage,
            'db_percentage' => (float) $tier->db_percentage,
        ]], Carbon::now());

        $command = $this->sweep();

        $this->assertSame(
            70.0,
            round((float) $this->salaryRow($host)->earning_usd, 2),
            'A downward tier edit must not claw back what this host was already paid for this window.'
        );

        // THIS HOST WAS ACTUALLY VISITED, not inferred from the floored
        // number alone (fifth adversarial review, sixth pass, 2026-09-24,
        // HIGH-5 - see the shares-change test above for the full reasoning).
        $this->assertTrue(
            Cache::has('cache-data-mystore-' . $host->id . '-' . self::YEAR . '-' . self::MONTH),
            'THE FIX: the host must have been claimed and processed by this sweep'
        );

        // MEDIUM-E, ninth adversarial review, 2026-09-24 - see the
        // shares-change test above for why the claim key alone is not proof.
        $this->assertSame(
            [],
            $command->salaryFailures,
            'THE REAL PROOF: this host must have been recomputed without error, not just claimed'
        );
    }

    /**
     * THE OWNER'S RULE: what a host has already been credited with is respected;
     * the new arithmetic applies from now on, never backwards.
     *
     * A missing fingerprint - first run after this ships, after a deploy, after
     * an octane reload - must therefore mean "record where we are", not "replay
     * every settings change anyone ever made over the open month".
     */
    public function test_the_first_run_with_no_recorded_settings_restates_nothing(): void
    {
        $this->primeSettings();

        $agencyId = $this->insertAgency();
        $idle     = $this->makeHost($agencyId, dirty: 0);
        $this->seedTier();
        $this->recordDiamonds($idle, $agencyId, self::EARNED);

        $this->assertNull(Cache::get(UpdateUserSalaries::SETTINGS_FINGERPRINT_KEY), 'Precondition: nothing recorded yet.');

        $this->sweep();

        $this->assertNull(
            $this->salaryRow($idle),
            'An absent stamp is not a settings change and must not restate a host.'
        );
        $this->assertNotNull(
            Cache::get(UpdateUserSalaries::SETTINGS_FINGERPRINT_KEY),
            'It must arm the next real edit, though.'
        );
    }

    /**
     * users:reset-monthly-diamond closes the PREVIOUS month on the 1st. Replaying
     * today's settings over a month that has already been settled and paid is the
     * one thing this change must never do.
     */
    public function test_a_settled_month_is_never_reconciled(): void
    {
        $this->primeSettings();

        $agencyId = $this->insertAgency();
        $host     = $this->makeHost($agencyId);
        $this->seedTier();
        $this->recordDiamonds($host, $agencyId, self::EARNED);

        $this->settleHost($host);
        $this->setSetting('diamonds', '50');

        // August, while standing in September.
        $this->sweep(month: 8);

        // A month-close pass over August writes at most a QUIET row (nothing earned, nothing paid): the
        // settings edit must never reprice a settled month. (Before the amounts model a split that did not
        // sum to 100 refused the whole pass, which satisfied an assertNull here by accident; owner 2026-11-11:
        // the split prices nothing any more, so the pass runs and this pins what actually matters.)
        $august = UserTargetEarning::where('user_id', $host->id)->where('month', 8)->where('year', self::YEAR)->first();
        $this->assertTrue(
            $august === null || (bccomp((string) $august->earning_usd, '0', 4) === 0 && bccomp((string) $august->agency_earning_usd, '0', 4) === 0),
            'A closed period must stay on the dirty bit alone: no dollar may be written for August by a settings edit.'
        );
        $this->assertSame(
            70.0,
            round((float) $this->salaryRow($host)->earning_usd, 2),
            'And the open month must be left exactly where the last sweep put it.'
        );
    }
}
