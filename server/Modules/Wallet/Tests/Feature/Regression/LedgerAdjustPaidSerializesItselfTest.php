<?php

namespace Modules\Wallet\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\Feature\Regression\EarningsActionRaceTest;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * #603 gap (Mariam): EarningsAction takes a row lock on the wallet, but removing that lock does not fail
 * EarningsActionRaceTest, because the real protection is one level down: WalletHelper / AgencyWalletHelper::adjustPaid
 * (ManagesLedgerWallet::ledgerAdjustPaid) locks the wallet row itself, re-reads what is available under that lock and
 * refuses a payout above it. This test calls adjustPaid DIRECTLY from two real processes released together, with no
 * EarningsAction in front, for the whole balance: exactly one may pay. Real committed rows (no DatabaseTransactions).
 */
class LedgerAdjustPaidSerializesItselfTest extends TestCase
{
    private ?int $userId = null;
    private ?int $agencyId = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs MySQL row locks');
        }
        foreach (['users_wallets', 'wallet_logs', 'agencies', 'agency_wallets', 'agency_wallet_logs'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing");
            }
        }
        $this->userId = User::factory()->create(['notification_id' => null])->id;
        $this->agencyId = DB::table('agencies')->insertGetId(['name' => 'QA-603l-' . uniqid(), 'type' => 1, 'is_frozen' => 0, 'coins' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        if ($this->userId) {
            DB::table('wallet_logs')->where('user_id', $this->userId)->delete();
            DB::table('users_wallets')->where('user_id', $this->userId)->delete();
            DB::table('users')->where('id', $this->userId)->delete();
        }
        if ($this->agencyId) {
            DB::table('agency_wallet_logs')->where('agency_id', $this->agencyId)->delete();
            DB::table('agency_wallets')->where('agency_id', $this->agencyId)->delete();
            DB::table('agencies')->where('id', $this->agencyId)->delete();
        }
        parent::tearDown();
    }

    /** @return list<string> */
    private function raceTwo(string $kind, int $ownerId, string $amount): array
    {
        $args = [$kind, $ownerId, $amount];
        $r = TwoProcessRace::run(base_path('Modules/Wallet/Tests/Support/ledger_adjust_paid_race_worker.php'), $args, $args, 1, ['ready' => true])[0];

        return [trim($r['a']['out']), trim($r['b']['out'])];
    }

    public function test_two_direct_payouts_of_the_whole_user_balance_pay_once(): void
    {
        for ($round = 0; $round < 4; $round++) {
            DB::table('users_wallets')->updateOrInsert(['user_id' => $this->userId], ['balance' => 100, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('wallet_logs')->where('user_id', $this->userId)->delete();

            $outs = $this->raceTwo('user', $this->userId, '100');

            $this->assertSame(1, count(array_filter($outs, fn ($o) => $o === 'ok')), 'round ' . $round . ': ' . json_encode($outs));
            $this->assertEquals(100, DB::table('users_wallets')->where('user_id', $this->userId)->value('cut_amount'), 'paid once, not twice');
            $this->assertSame(1, DB::table('wallet_logs')->where('user_id', $this->userId)->where('operation', 'payout')->count());
        }
    }

    /** @return list<string> */
    private function raceWithoutTheLock(string $kind, int $ownerId): array
    {
        // a mutated copy of ManagesLedgerWallet (no row lock, 0.4s between the read and the write) defined before the
        // real one in both worker processes: what is left standing when the lock is gone
        $prepend = base_path('Modules/Wallet/Tests/Support/ledger_adjust_paid_nolock_prepend.php');
        putenv('TWO_PROCESS_RACE_PREPEND=' . $prepend);
        try {
            return $this->raceTwo($kind, $ownerId, '100');
        } finally {
            putenv('TWO_PROCESS_RACE_PREPEND');
        }
    }

    public function test_even_without_the_row_lock_the_agency_wallet_pays_once_because_the_ledger_contract_refuses_the_second(): void
    {
        for ($round = 0; $round < 3; $round++) {
            DB::table('agency_wallets')->updateOrInsert(['agency_id' => $this->agencyId], ['balance' => 100, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('agency_wallet_logs')->where('agency_id', $this->agencyId)->delete();

            $outs = $this->raceWithoutTheLock('agency', $this->agencyId);

            $this->assertSame(1, count(array_filter($outs, fn ($o) => $o === 'ok')), 'round ' . $round . ': ' . json_encode($outs));
            $this->assertContains('Modules\Wallet\Exceptions\LedgerContractException', $outs, 'the second payout was not refused by the ledger contract: ' . json_encode($outs));
            $this->assertSame(1, DB::table('agency_wallet_logs')->where('agency_id', $this->agencyId)->where('operation', 'payout')->count());
        }
    }

    public function test_even_without_the_row_lock_the_user_wallet_pays_once(): void
    {
        for ($round = 0; $round < 3; $round++) {
            DB::table('users_wallets')->updateOrInsert(['user_id' => $this->userId], ['balance' => 100, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('wallet_logs')->where('user_id', $this->userId)->delete();

            $outs = $this->raceWithoutTheLock('user', $this->userId);

            $this->assertSame(1, count(array_filter($outs, fn ($o) => $o === 'ok')), 'round ' . $round . ': ' . json_encode($outs));
        }
    }

    public function test_two_direct_payouts_of_the_whole_agency_balance_pay_once(): void
    {
        for ($round = 0; $round < 4; $round++) {
            DB::table('agency_wallets')->updateOrInsert(['agency_id' => $this->agencyId], ['balance' => 100, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('agency_wallet_logs')->where('agency_id', $this->agencyId)->delete();

            $outs = $this->raceTwo('agency', $this->agencyId, '100');

            $this->assertSame(1, count(array_filter($outs, fn ($o) => $o === 'ok')), 'round ' . $round . ': ' . json_encode($outs));
            $this->assertEquals(100, DB::table('agency_wallets')->where('agency_id', $this->agencyId)->value('cut_amount'), 'paid once, not twice');
            $this->assertSame(1, DB::table('agency_wallet_logs')->where('agency_id', $this->agencyId)->where('operation', 'payout')->count());
        }
    }
}
