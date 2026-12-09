<?php

namespace Modules\AgencyApp\Tests\Feature\Phase4Money;

use Modules\AgencyApp\Entities\Agency;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\AgencyApp\Tests\Support\EarningNames;
use Modules\AgencyApp\Tests\Support\SeedsEarningsWorld;

/**
 * Phase 4 money pin 1 of 4 - CALCULATION, end to end: engine -> earnings row -> observer -> agency row -> wallets.
 *
 * Written with the OLD names and run unchanged before and after the rename (EarningNames answers with the names of the schema in
 * front of it). Every number is a literal, hand-computed in SeedsEarningsWorld's docblock - never read back from the engine - so the
 * file fails if the rename moves one cent, and not only if it breaks a name.
 *
 * What the rename can break and this pins: the engine's writes (column names inside HostEarningsService / RegularTarget), the
 * observer (UserEarningsObserver builds the wallet payload and the agency row), WalletHelper reading that payload, and the sweep
 * command (users:update-salaries, which Phase 4 renames behind an alias).
 */
class EarningsEngineMoneyPinTest extends AgencyRegressionTestCase
{
    use SeedsEarningsWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedEarningsSettings();
        // UserEarningsObserver only mirrors the agency row when the host-agency feature is on
        Cache::put('host_agency', true);
    }

    public function test_a_matched_tier_pays_exactly_these_numbers_to_the_row_the_agency_row_and_both_wallets(): void
    {
        $agencyId = $this->insertAgency(['bd_id' => $this->earningBd()]); // the BD share is paid to an agency that has a BD
        $ownerId = (int) DB::table('users')->insertGetId(['name' => 'ph4-owner', 'uid' => random_int(10000000, 99999999), 'created_at' => now(), 'updated_at' => now()]);
        $this->makeEarningLadder();
        $host = $this->seedEarningHost($agencyId, 500000);

        $this->runEarningEngine($host);

        $row = $this->earningRow($host->id, $agencyId);
        $this->assertNotNull($row, 'the engine writes the earnings row');
        $this->assertSame('65.0000', $this->earningOf($row, 'sallary')); // legacy-alias
        $this->assertSame('32.5000', $this->earningOf($row, 'agency_sallary')); // legacy-alias
        $this->assertSame('0.0000', (string) $row->app_profit, 'no app share under the amounts model (owner 11-11; 217.75 before)');
        $this->assertSame('9.7500', $this->earningOf($row, 'dB')); // legacy-alias
        $this->assertSame('120.00 / 100', $row->hours);
        $this->assertSame('500000 / 500000', $row->diamond);

        // the observer mirrors the agency's share into the agency's monthly row
        $agencyRow = DB::table(EarningNames::table('agency_sallaries')) // legacy-alias
            ->where('agency_id', $agencyId)->where('month', $this->earnMonth)->where('year', $this->earnYear)->first();
        $this->assertNotNull($agencyRow, 'the observer opens the agency monthly row');
        $this->assertSame('32.5000', (string) EarningNames::get($agencyRow, 'agency_sallaries', 'sallary')); // legacy-alias

        // and the same two numbers reach the wallets: the host's own wallet, the agency's own wallet (never the owner's personal one)
        $this->assertSame('65.0000', $this->walletBalance($host->id));
        $this->assertSame('32.50', number_format((float) DB::table('agency_wallets')->where('agency_id', $agencyId)->value('balance'), 2, '.', ''));
        $this->assertNull(DB::table('users_wallets')->where('user_id', $ownerId)->value('balance'), 'the owner personal wallet is not touched');
    }

    public function test_the_same_pass_run_twice_pays_once(): void
    {
        $agencyId = $this->insertAgency();
        $this->makeEarningLadder();
        $host = $this->seedEarningHost($agencyId, 500000);

        $this->runEarningEngine($host);
        $this->runEarningEngine($host);

        $this->assertSame(1, DB::table(EarningNames::table('user_sallaries'))->where('user_id', $host->id)->count(), 'one row per window'); // legacy-alias
        $this->assertSame('65.0000', $this->earningOf($this->earningRow($host->id, $agencyId), 'sallary')); // legacy-alias
        $this->assertSame('65.0000', $this->walletBalance($host->id), 'the wallet was credited once');
        $this->assertSame('32.50', number_format((float) DB::table('agency_wallets')->where('agency_id', $agencyId)->value('balance'), 2, '.', ''));
    }

    public function test_more_diamonds_raise_the_row_and_the_wallets_by_the_difference_only(): void
    {
        $agencyId = $this->insertAgency(['bd_id' => $this->earningBd()]);
        $this->makeEarningLadder();
        $host = $this->seedEarningHost($agencyId, 500000);
        $this->runEarningEngine($host);

        $this->setHostDiamonds($host, 900000);
        $this->runEarningEngine($host);

        $row = $this->earningRow($host->id, $agencyId);
        $this->assertSame('117.0000', $this->earningOf($row, 'sallary')); // legacy-alias
        $this->assertSame('58.5000', $this->earningOf($row, 'agency_sallary')); // legacy-alias
        $this->assertSame('0.0000', (string) $row->app_profit, 'no app share under the amounts model (owner 11-11; 391.95 before)');
        $this->assertSame('17.5500', $this->earningOf($row, 'dB')); // legacy-alias
        $this->assertSame('117.0000', $this->walletBalance($host->id), '65 first, then +52: the wallet holds the new total, not 65 + 117');
        $this->assertSame('58.50', number_format((float) DB::table('agency_wallets')->where('agency_id', $agencyId)->value('balance'), 2, '.', ''));
        $this->assertSame('58.5000', (string) EarningNames::get(
            DB::table(EarningNames::table('agency_sallaries'))->where('agency_id', $agencyId)->first(), 'agency_sallaries', 'sallary' // legacy-alias
        ));
    }

    public function test_a_host_below_the_first_tier_is_written_zero_and_credited_nothing(): void
    {
        $agencyId = $this->insertAgency();
        $this->makeEarningLadder();
        $host = $this->seedEarningHost($agencyId, 100);

        $this->runEarningEngine($host);

        $row = $this->earningRow($host->id, $agencyId);
        $this->assertNotNull($row);
        $this->assertSame('0.0000', $this->earningOf($row, 'sallary')); // legacy-alias
        $this->assertSame('0.0000', $this->earningOf($row, 'agency_sallary')); // legacy-alias
        $this->assertSame('0.0000', $this->earningOf($row, 'dB')); // legacy-alias
        $this->assertSame('0.0000', (string) $row->app_profit);
        $this->assertSame('0.0000', $this->walletBalance($host->id), 'nothing earned, nothing credited');
    }

    /**
     * A user in no agency is never paid. A member of an agency labelled a charge agent (type_user 3) is a host like any other (owner 11-14:
     * a host who owns a charge agency is a host; the label no longer keeps him out, agencies 1.7.66): the engine writes his row.
     */
    public function test_an_agencyless_user_is_never_paid_and_a_member_labelled_a_charge_agent_is_a_host(): void
    {
        $agencyId = $this->insertAgency();
        $this->makeEarningLadder();

        $shipper = $this->seedEarningHost($agencyId, 500000);
        DB::table('users')->where('id', $shipper->id)->update(['type_user' => 3]);
        $this->runEarningEngine($shipper);

        $loner = $this->seedEarningHost($agencyId, 500000);
        DB::table('users')->where('id', $loner->id)->update(['agency_id' => 0]);
        $this->runEarningEngine($loner);

        $this->assertSame(0, DB::table(EarningNames::table('user_sallaries'))->where('user_id', $loner->id)->count()); // legacy-alias
        $this->assertSame('0.0000', $this->walletBalance($loner->id));
        $this->assertSame(1, DB::table(EarningNames::table('user_sallaries'))->where('user_id', $shipper->id)->count(), 'the member is priced as a host'); // legacy-alias
    }

    public function test_two_hosts_of_one_agency_add_up_in_the_agency_row_and_the_agency_wallet(): void
    {
        $agencyId = $this->insertAgency();
        $this->makeEarningLadder();
        $a = $this->seedEarningHost($agencyId, 500000);
        $b = $this->seedEarningHost($agencyId, 900000);

        $this->runEarningEngine($a);
        $this->runEarningEngine($b);

        $this->assertSame('65.0000', $this->earningOf($this->earningRow($a->id, $agencyId), 'sallary')); // legacy-alias
        $this->assertSame('117.0000', $this->earningOf($this->earningRow($b->id, $agencyId), 'sallary')); // legacy-alias
        $agencyRow = DB::table(EarningNames::table('agency_sallaries'))->where('agency_id', $agencyId)->first(); // legacy-alias
        $this->assertSame('91.0000', (string) EarningNames::get($agencyRow, 'agency_sallaries', 'sallary'), '32.5 + 58.5'); // legacy-alias
        $this->assertSame('91.00', number_format((float) DB::table('agency_wallets')->where('agency_id', $agencyId)->value('balance'), 2, '.', ''));
    }

    public function test_the_dirty_bit_the_sweep_reads_is_cleared_by_a_pass(): void
    {
        $agencyId = $this->insertAgency();
        $this->makeEarningLadder();
        $host = $this->seedEarningHost($agencyId, 500000);
        $bit = EarningNames::col('users', 'salary_is_updated'); // legacy-alias
        DB::table('users')->where('id', $host->id)->update([$bit => 1]);

        $this->runEarningEngine($host);

        $this->assertSame(0, (int) DB::table('users')->where('id', $host->id)->value($bit));
    }

    public function test_the_sweep_command_pays_the_same_numbers_under_the_old_and_the_new_command_name(): void
    {
        $agencyId = $this->insertAgency();
        $this->makeEarningLadder();
        $host = $this->seedEarningHost($agencyId, 500000);
        $bit = EarningNames::col('users', 'salary_is_updated'); // legacy-alias
        DB::table('users')->where('id', $host->id)->update([$bit => 1]);
        Cache::forget('users:update-salaries:running');

        // the signature Phase 4 keeps working (setAliases): the scheduler and the ops docs call this name
        $exit = \Artisan::call('users:update-salaries', ['--skip-backlog' => true]);

        $this->assertContains($exit, [0, 3], 'the sweep ran (0) or was skipped by its own lock (3) - never failed');
        $row = $this->earningRow($host->id, $agencyId);
        $this->assertNotNull($row, 'the sweep opened the host row');
        $this->assertSame('65.0000', $this->earningOf($row, 'sallary')); // legacy-alias
        $this->assertSame('65.0000', $this->walletBalance($host->id));
    }
}
