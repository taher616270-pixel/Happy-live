<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Entities\AgencyWalletLog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Exceptions\LedgerContractException;
use Tests\TestCase;

/**
 * #637 / #565: AgencyWalletLog obeys the same ledger contract as WalletLog: amount == after_amount - before_amount (in
 * AVAILABLE money) at write time, and a row is never updated.
 */
class AgencyWalletLogLedgerContractTest extends TestCase
{
    use DatabaseTransactions;

    private function row(array $over = []): array
    {
        $agencyId = DB::table('agencies')->insertGetId(['name' => 'QA-637-' . uniqid(), 'type' => 1, 'is_frozen' => 0, 'coins' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $walletId = DB::table('agency_wallets')->insertGetId(['agency_id' => $agencyId, 'balance' => 100, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return $over + ['wallet_id' => $walletId, 'agency_id' => $agencyId, 'amount' => -40, 'operation' => 'payout', 'type' => 'agency_owner', 'before_amount' => 100, 'after_amount' => 60];
    }

    public function test_a_consistent_row_is_written(): void
    {
        $log = AgencyWalletLog::create($this->row());

        $this->assertNotNull($log->id);
    }

    public function test_a_row_whose_amount_is_not_the_move_of_the_available_money_is_refused(): void
    {
        $this->expectException(LedgerContractException::class);
        AgencyWalletLog::create($this->row(['amount' => 40])); // sign flipped: the old payout shape
    }

    public function test_a_stale_before_is_refused(): void
    {
        $this->expectException(LedgerContractException::class);
        AgencyWalletLog::create($this->row(['before_amount' => 100, 'after_amount' => -100, 'amount' => -100]) + ['amount' => -100]);
    }

    public function test_a_row_is_never_updated(): void
    {
        $log = AgencyWalletLog::create($this->row());

        $this->expectException(LedgerContractException::class);
        $log->update(['type' => 'edited']);
    }
}
