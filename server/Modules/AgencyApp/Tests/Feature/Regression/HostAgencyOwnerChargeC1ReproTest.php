<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\AgencyApp\Entities\Agency;
use App\Models\User;
use Modules\AgencyApp\Repositories\AgencyEarningsRepository;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C1 - Discriminating-power proof for HostAgencyOwnerChargeWalletDebitTest.
 *
 * A guard is only worth anything if it goes RED against the bug it claims to
 * catch. The fix is already in ChargeRepoService::chargeDollarForOwner and the
 * source may not be reverted here, so this test REPRODUCES the pre-fix
 * behaviour inline, from the same public building blocks the old code used:
 *
 *   OLD chargeDollarForOwner():
 *     $salary = $agency->salary;                 // reads the WALLET (available)
 *     if ($salary < $count) throw 'Low Balance';
 *     $this->agencySalaryRepository->incrementCutAmount($agency->id, $count);
 *                                                // debits agency_target_earnings — a
 *                                                // DIFFERENT ledger from the one
 *                                                // just read
 *     ... credit receiver ...
 *
 * Because the check reads users_wallets and the debit writes agency_target_earnings,
 * the wallet's available balance NEVER changes, so the same commission is spent
 * over and over. This test proves exactly that: with the old ledger target,
 *   - the wallet available stays at X after "spending" X, and
 *   - all N repeated charges succeed (coins minted N times).
 *
 * Contrast with HostAgencyOwnerChargeWalletDebitTest (real, fixed service):
 * available drops to 0 and exactly ONE charge succeeds. Same fixtures, opposite
 * outcome ⇒ the guard truly distinguishes fixed from broken.
 */
class HostAgencyOwnerChargeC1ReproTest extends AgencyRegressionTestCase
{
    private const RATE = 50;

    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasTable('agency_target_earnings')) {
            $this->markTestSkipped('agency_target_earnings not provisioned in meow_qa_test.');
        }

        $key = 'withdrawal_rate_user_to_user';
        Cache::forget($key);
        DB::table('settings')->updateOrInsert(
            ['key' => $key],
            ['value' => (string) self::RATE, 'updated_at' => now(), 'created_at' => now()]
        );
        Cache::forever($key, (string) self::RATE);
    }

    protected function tearDown(): void
    {
        Cache::forget('withdrawal_rate_user_to_user');
        parent::tearDown();
    }

    private function walletAvailable(int $agencyId): float
    {
        $w = DB::table('agency_wallets')->where('agency_id', $agencyId)->first();
        return round(((float) $w->balance) - ((float) $w->cut_amount) - ((float) $w->pending_amount), 2);
    }

    /**
     * Reproduces the OLD ledger split and shows it prints money: N identical
     * charges of the whole balance all succeed, the wallet never drops, and the
     * receiver is credited N times.
     */
    public function test_old_ledger_split_prints_money(): void
    {
        $x = 30.00;
        $attempts = 5;

        $owner = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0]);
        $agencyId = $this->insertAgency([
            'app_owner_id' => $owner->id,
            'type'         => 1,
            'status'       => 1,
            'is_frozen'    => 0,
            'coins'        => 0,
            'country_id'   => $this->sharedCountryId(),
        ]);
        DB::table('users')->where('id', $owner->id)->update(['agency_id' => $agencyId]);

        // Wallet the pre-fix check READS: available = X.
        // 2026-08-31: the agency's dollars moved to its OWN wallet (agency_wallets)
        // — `Agency::salary` no longer reads the owner's personal users_wallets row.
        // Fund the agency wallet so the historical repro still exercises the very
        // same read the pre-fix code did; the bug being demonstrated is unchanged.
        DB::table('agency_wallets')->updateOrInsert(
            ['agency_id' => $agencyId],
            ['balance' => $x, 'cut_amount' => 0, 'pending_amount' => 0, 'updated_at' => now(), 'created_at' => now()]
        );

        // The OTHER ledger the pre-fix code WROTE to — an open (unpaid) monthly row.
        DB::table('agency_target_earnings')->insert([
            'agency_id'  => $agencyId,
            'earning_usd'    => 0,
            'cut_amount' => 0,
            'month'      => (int) date('m'),
            'year'       => (int) date('Y'),
            'is_paid'    => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $receiver = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0]);
        Auth::login($owner);

        $agencySalaryRepo = app(AgencyEarningsRepository::class);
        $numDi = self::RATE * (int) $x;

        $successes = 0;
        for ($i = 0; $i < $attempts; $i++) {
            // ---- verbatim shape of the OLD chargeDollarForOwner ----
            $agency = Agency::find($agencyId);              // fresh read each loop
            $salary = (float) $agency->salary;              // reads the WALLET
            if ($salary < $x) {
                continue;                                   // 'Low Balance'
            }
            $agencySalaryRepo->incrementCutAmount($agencyId, (int) $x); // WRONG ledger
            DB::table('users')->where('id', $receiver->id)->increment('coin_balance', $numDi);
            $successes++;
            // --------------------------------------------------------
        }

        // The bug, demonstrated: every attempt passed the wallet check because
        // the wallet never moved.
        $this->assertSame($attempts, $successes,
            'PRE-FIX: all charges succeed — this is the money-printing bug.');
        $this->assertSame($x, $this->walletAvailable($agencyId),
            'PRE-FIX: wallet available is UNCHANGED after spending — the debit went to the wrong ledger.');
        $this->assertSame((float) ($attempts * $x), (float) DB::table('agency_target_earnings')
            ->where('agency_id', $agencyId)->value('cut_amount'),
            'PRE-FIX: the spend landed in agency_target_earnings, not the wallet.');
        $this->assertSame($attempts * $numDi, (int) DB::table('users')->where('id', $receiver->id)->value('coin_balance'),
            'PRE-FIX: receiver credited on every attempt — coins minted from nothing.');

        // The fixed service, on identical fixtures, yields available == 0 and
        // exactly ONE success (see HostAgencyOwnerChargeWalletDebitTest). The
        // guard therefore genuinely separates fixed from broken.
        $this->assertNotSame(1, $successes,
            'Sanity: the OLD path must NOT behave like the fixed path.');
    }
}
