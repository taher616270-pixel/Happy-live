<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use App\Support\Account\AccountForfeiters;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Wallet\Services\Ledger\CoinLedger;
use Modules\Wallet\Services\Ledger\ForfeitCall;
use Modules\Wallet\Support\CoinRate;
use Tests\TestCase;

/**
 * The settler of the charge agency against the wallet's REAL ledger (no stand-in): a deleted charge agency's coins are zeroed and ONE profit line is written
 * on the account of the agency itself (account_kind `agency`, account_ref = the agency id, no user), for exactly the coins it held; the same delete twice is one line.
 */
final class ChargeAgencySettlerRealLedgerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasTable('agencies') || ! Schema::hasColumn('agencies', 'pending_coins') || ! Schema::hasTable(CoinLedger::TABLE)) {
            $this->markTestSkipped('needs the payment gateways and the wallet installed.');
        }
        (new CoinRate())->change(10000, '10000', 1);
    }

    private function agency(?int $owner, int $coins): int
    {
        return (int) DB::table('agencies')->insertGetId(['name' => 'QA-RL-' . uniqid(), 'app_owner_id' => $owner, 'type' => 2, 'is_frozen' => 0, 'coins' => $coins, 'pending_coins' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return list<object> */
    private function lines(int $agency): array
    {
        return DB::table(CoinLedger::TABLE)->where('class', 'burn_forfeit')->where('leg_no', 1)->where('account_kind', 'agency')->where('account_ref', (string) $agency)->get()->all();
    }

    public function test_the_coins_of_a_deleted_charge_agency_are_zeroed_and_recorded_exactly_on_the_agency_account(): void
    {
        $owner = (int) DB::table('users')->insertGetId(['name' => 'rl-' . uniqid(), 'uid' => 'RL' . random_int(1000000, 9999999), 'type_user' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $agency = $this->agency($owner, 7345);

        app(AccountForfeiters::class)->run('agency', $agency);

        $this->assertSame(0, (int) DB::table('agencies')->where('id', $agency)->value('coins'));
        $lines = $this->lines($agency);
        $this->assertCount(1, $lines);
        $this->assertSame(
            [-7345, 'coin', 'wallet', "account_deleted_charge_agency_{$agency}_coins", ForfeitCall::key($agency, 'payment_gateways', "charge_agency_{$agency}_coins", null, 'agency'), null],
            [(int) $lines[0]->amount, $lines[0]->unit, $lines[0]->feature, $lines[0]->reason, $lines[0]->idempotency_key, $lines[0]->user_id],
        );
        $this->assertSame(0, DB::table(CoinLedger::TABLE)->where('class', 'burn_forfeit')->where('account_kind', 'user')->where('account_ref', (string) $owner)->count(), 'the owner\'s own account is not touched');
    }

    public function test_the_same_delete_twice_is_one_line_and_the_amount_is_not_doubled(): void
    {
        $agency = $this->agency(null, 1200);

        app(AccountForfeiters::class)->run('agency', $agency);
        DB::table('agencies')->where('id', $agency)->update(['coins' => 1200]);
        app(AccountForfeiters::class)->run('agency', $agency);

        $lines = $this->lines($agency);
        $this->assertCount(1, $lines, 'the same agency in the same round is the same line');
        $this->assertSame(-1200, (int) $lines[0]->amount);
        $this->assertSame(0, (int) DB::table('agencies')->where('id', $agency)->value('coins'));
    }
}
