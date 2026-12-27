<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\AgencyApp\Console\ResetUserMonthlyDiamond;
use Modules\AgencyApp\Console\UpdateUserSalaries;
use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\AgencyApp\Entities\TargetGeneration;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Console\OutputStyle;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * The salary sweep is allowed to lose a host. It is not allowed to lose one
 * quietly.
 *
 * Production ran 1122 `calculateUserSalary failed for a host` lines with no
 * owner, no host list and no alert: the handler ended at Log::error() into
 * storage/logs (wiped daily by the disk guard) while both scheduled commands
 * returned Command::SUCCESS regardless. Nothing that survives a log rotation
 * ever said a host had gone uncalculated.
 *
 * Two things are locked down here:
 *   1. the arithmetic is IDENTICAL to what it was before the reporting was
 *      added - the exact salary numbers for a known fixture, asserted to the
 *      cent, so any drift in the money path fails here and not in an auditor's
 *      spreadsheet;
 *   2. a failed host is loud - registered on the command, summarised at
 *      CRITICAL with its user id, and returned as a non-zero exit code by both
 *      users:update-salaries and users:reset-monthly-diamond.
 *
 * The failure is staged the way production would stage it:
 * monthly_diamond_receives.monthly_diamond_received is a SIGNED bigint while
 * user_target_earnings.achieved_diamond / .remaining_diamond are UNSIGNED on all five
 * live databases, so a negative running total (a clawback, a correction that
 * overshot) makes the salary write fail with MySQL 1264 under
 * STRICT_TRANS_TABLES - every ten minutes, forever, for that host.
 */
class SalarySweepFailureIsNotSilentTest extends AgencyRegressionTestCase
{
    private const MONTH = 9;

    private const YEAR = 2026;

    /** Diamonds the healthy fixture host earns; clears the tier seeded below. */
    private const EARNED = 120000;

    protected function setUp(): void
    {
        parent::setUp();

        // This fixture's whole design depends on self::MONTH/YEAR being read
        // as "the period we are standing in" (calculateUserSalary()'s
        // $isCurrentPeriod branch) rather than as a closed month - the sweep
        // takes a materially different code path for each (a month close
        // walks every host and restores the dirty bit; the current period
        // only recalculates dirty hosts and clears it). Hardcoded against the
        // real wall clock, this silently flipped branches the moment the
        // calendar crossed into the month after MONTH/YEAR (observed
        // 2026-10-01, no code change involved) and every assertion built on
        // the current-period behaviour failed. Pinned here instead so the
        // fixture's own month is permanently "now" for every run.
        Carbon::setTestNow(Carbon::create(self::YEAR, self::MONTH, 15, 12, 0, 0, 'UTC'));

        foreach (['user_target_earnings', 'monthly_diamond_receives', 'users_joined_agencies', 'targets'] as $table) {
            if (!Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in meow_qa_test.");
            }
        }

        // The sweep walks every eligible host in the schema. Park everyone else
        // so the assertions describe this fixture only; DatabaseTransactions
        // rolls it back.
        User::query()->where('target_earning_needs_update', 1)->update(['target_earning_needs_update' => 0]);

        Cache::forever('host_agency', true);

        // Moved here from the one test that set these inline (fifth
        // adversarial review, third pass, 2026-09-24): every other test in
        // this file reaches RegularTarget::resolveWeights() too (directly
        // via a matched tier, or via calculateRegularTarget()'s "no target"
        // branch for a host below every tier) and none of them configured
        // this - masked until now by the insert-only trigger throwing
        // before any of them got this far. Same disease HIGH-4 already
        // named for 12 other tests.
        $this->setSetting('diamonds', '100');
        $this->setSetting('hours', '0');
        $this->setSetting('days', '0');
        $this->setSetting(\Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY, '1000');
        $this->setSetting('zones_coins', '1000');
        Cache::flush();
        Cache::forever('host_agency', true);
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
        // handle() is called directly below, so the input artisan would bind
        // is bound here: the command reads --skip-backlog (#210).
        $command->setInput(new ArrayInput([], $command->getDefinition()));

        return $command;
    }

    private function makeHost(int $agencyId): User
    {
        $host = $this->makeUser([
            'agency_id'         => $agencyId,
            'type_user'         => 1,
            'target_earning_needs_update' => 1,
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
        MonthlyDiamondReceive::create([
            'user_id'                  => $host->id,
            'agency_id'                => $agencyId,
            'month'                    => self::MONTH,
            'year'                     => self::YEAR,
            'monthly_diamond_received' => $amount,
        ]);
    }

    /**
     * A tier the fixture host clears, with no hours/days requirement, so the
     * expected payout is a pure function of the numbers written here.
     */
    // the class itself, not the agencies' old name: Targets' MovedClasses makes that alias on the first autoload of the old name, and a
    // return type check autoloads nothing, so run on its own (nothing before it named the old class) this answered a TypeError
    private function seedTier(): \Modules\Targets\Entities\Target
    {
        // TargetGeneration::startNew(), not Target::create() (fifth
        // adversarial review, third pass, 2026-09-24 - a bare insert is
        // refused by the insert-only trigger, 2026_09_23_030000, dead since
        // that migration shipped with zero assertions ever running).
        return TargetGeneration::startNew([[
            'diamonds'              => 100000,
            'usd'                   => 70,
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

    private function setSetting(string $key, string $value): void
    {
        DB::table('settings')->where('key', $key)->delete();
        DB::table('settings')->insert(['key' => $key, 'value' => $value]);
    }

    /**
     * THE MONEY GUARD. Nothing added for reporting may move a cent.
     *
     * At 1000 diamonds per USD with the diamonds share at 100%, a
     * 100,000-diamond tier paying 70% to the host is 100000/1000 * 70/100 = $70,
     * the agency's 7% is $7 and the BD's 3% is $3; the app takes no share (owner 11-11, the amounts model). Those
     * four numbers are the contract; they are asserted literally rather than
     * recomputed through the same helper the code under test uses, which would
     * only prove the code agrees with itself.
     */
    public function test_a_healthy_host_is_paid_exactly_what_it_was_paid_before(): void
    {
        // a BD's share is paid only to an agency that has a BD (owner 11-11, BdEntitlement, c2444f44ab): the agency gets one, so the BD's
        // $3 is still asserted literally
        $bd = (int) DB::table('admin_users')->insertGetId(['email' => 'qa-sweep-bd-' . uniqid() . '@x.test', 'password' => bcrypt('x'), 'name' => 'QA SWEEP BD', 'type' => 'bd', 'default' => 1, 'country_id' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $agencyId = $this->insertAgency(['bd_id' => $bd]);
        $this->assertTrue(\Modules\AgencyApp\Services\Earnings\BdEntitlement::forAgency($agencyId), 'the BD add-on is installed and the agency has its BD');
        $host     = $this->makeHost($agencyId);
        $tier     = $this->seedTier();

        $this->recordDiamonds($host, $agencyId, self::EARNED);

        $command = $this->command();
        $command->calculateUserSalary(month: self::MONTH, year: self::YEAR);

        $row = $this->salaryRow($host);

        $this->assertNotNull($row, 'The healthy host must be paid.');
        $this->assertSame([], $command->salaryFailures, 'A healthy sweep registers no failure.');

        $this->assertSame(70.0, round((float) $row->earning_usd, 2), 'host share');
        $this->assertSame(7.0, round((float) $row->agency_earning_usd, 2), 'agency share');
        // owner 11-11, the amounts model (c2444f44ab): a level pays the host, the agency and the BD their dollar amounts; the app's profit
        // is no share of the salary any more (it is earned on the features), so the row records none
        $this->assertSame(0.0, round((float) $row->app_profit, 2), 'app share');
        $this->assertSame(3.0, round((float) $row->bd_commission_usd, 2), 'BD share');
        $this->assertSame(self::EARNED, (int) $row->achieved_diamond);
        $this->assertSame((int) $tier->id, (int) $row->target_id);

        $this->assertSame(
            0,
            (int) User::whereKey($host->id)->value('target_earning_needs_update'),
            'A calculated host is cleared, exactly as before.'
        );
    }

    /**
     * The failed host is named on the command, so the caller can act on it
     * without reading a log file that will not exist tomorrow.
     */
    public function test_a_failing_host_is_registered_on_the_command(): void
    {
        $agencyId = $this->insertAgency();
        $doomed   = $this->makeHost($agencyId);
        $healthy  = $this->makeHost($agencyId);

        $this->recordDiamonds($doomed, $agencyId, -1);
        $this->recordDiamonds($healthy, $agencyId, 33000);

        $command = $this->command();
        $command->calculateUserSalary(month: self::MONTH, year: self::YEAR);

        $this->assertNull($this->salaryRow($doomed), 'Sanity: this fixture is meant to fail.');
        $this->assertSame(
            [$doomed->id],
            array_keys($command->salaryFailures),
            'Exactly the host that threw must be registered - and it must be registered.'
        );

        $this->assertSame(
            33000,
            (int) $this->salaryRow($healthy)?->achieved_diamond,
            'The rest of the sweep still runs.'
        );
    }

    /**
     * One line at CRITICAL naming every lost host - the summary that did not
     * exist, so nobody could tell 1122 repeats of one host from 1122 hosts.
     */
    public function test_the_sweep_summarises_its_losses_at_critical(): void
    {
        $agencyId = $this->insertAgency();
        $doomed   = $this->makeHost($agencyId);

        $this->recordDiamonds($doomed, $agencyId, -1);

        Log::spy();

        $this->command()->calculateUserSalary(month: self::MONTH, year: self::YEAR);

        Log::shouldHaveReceived('critical')
            ->withArgs(function ($message, $context = []) use ($doomed) {
                return $message === 'users salary sweep left hosts uncalculated'
                    && ($context['failed'] ?? null) === 1
                    && ($context['attempted'] ?? null) === 1
                    && ($context['user_ids'] ?? []) === [$doomed->id]
                    && ($context['period'] ?? null) === '2026-09';
            })
            ->once();
    }

    /**
     * The only signal that survives a log rotation: the exit code.
     */
    public function test_update_salaries_exits_non_zero_when_a_host_was_lost(): void
    {
        $agencyId = $this->insertAgency();
        $doomed   = $this->makeHost($agencyId);
        $this->recordDiamonds($doomed, $agencyId, -1);

        Carbon::setTestNow(Carbon::create(self::YEAR, self::MONTH, 15, 12, 0, 0, 'UTC'));

        $this->assertSame(Command::FAILURE, $this->command()->handle());
    }

    public function test_update_salaries_still_exits_zero_on_a_clean_sweep(): void
    {
        $agencyId = $this->insertAgency();
        $host     = $this->makeHost($agencyId);
        $this->seedTier();
        $this->recordDiamonds($host, $agencyId, self::EARNED);

        Carbon::setTestNow(Carbon::create(self::YEAR, self::MONTH, 15, 12, 0, 0, 'UTC'));

        $this->assertSame(Command::SUCCESS, $this->command()->handle());
    }

    /**
     * The monthly close is the run nobody watches, and it used to swallow
     * everything: it caught \Exception (not \Throwable) and fell out of
     * handle() returning null, which artisan reads as exit code 0.
     */
    public function test_the_monthly_close_exits_non_zero_when_a_host_was_lost(): void
    {
        $agencyId = $this->insertAgency();
        $doomed   = $this->makeHost($agencyId);
        $this->recordDiamonds($doomed, $agencyId, -1);

        // Not the 1st: the close then works on the current period, which is the
        // one this fixture is written for.
        Carbon::setTestNow(Carbon::create(self::YEAR, self::MONTH, 15, 12, 0, 0, 'UTC'));

        $command = new ResetUserMonthlyDiamond();
        $command->setLaravel($this->app);
        $command->setOutput(new OutputStyle(new ArrayInput([]), new BufferedOutput()));

        $this->assertSame(Command::FAILURE, $command->handle());
    }
}
