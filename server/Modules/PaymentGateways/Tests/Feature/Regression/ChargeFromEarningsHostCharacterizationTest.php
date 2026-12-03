<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Services\ChargeRepoService;
use Modules\Wallet\Support\ConvertRates;

/**
 * CHARACTERIZATION of the host's dollars-to-coins transfer (a user sending his earnings as coins to himself, to another user, or to a charge agency): everything it
 * writes and answers today, to the letter. It is the safety net under the move of this path onto the dollar pots (one execution for every kind of payer): the
 * balances, the answer and every row stay as they are, and the ONLY thing the move may add is the usd_to_coin line of the one coin ledger (asserted apart).
 */
class ChargeFromEarningsHostCharacterizationTest extends AgencyRegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['user_target_earnings', 'charges', 'users_wallets'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("`{$table}` missing in the test DB.");
            }
        }
        if (! Schema::hasColumn('charges', 'convert_bp')) {
            $this->markTestSkipped('charges.convert_bp is added by a migration: run the migrations on the test DB.');
        }
        ConvertRates::set(ConvertRates::SELF, 9000);
        ConvertRates::set(ConvertRates::USER, 8000);
        ConvertRates::set(ConvertRates::AGENT, 5000);
    }

    private function sender(): \App\Models\User
    {
        $user = $this->makeUser(['coin_balance' => 0]);
        \Modules\Wallet\Services\UserWalletService::storeTransaction($user->id, 'add', 100.0, 'user_transaction', 'qa_fixture_fund', [], 'qa_seed');
        DB::table('user_target_earnings')->insert([
            'user_id' => $user->id, 'earning_usd' => '100', 'agency_earning_usd' => '0', 'db' => '0', 'app_profit' => '0', 'cut_amount' => '0',
            'month' => (int) date('m'), 'year' => (int) date('Y'), 'is_paid' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Auth::login($user);

        return $user->fresh();
    }

    /** every figure and row of the transfer, ids and times left out: what the sender, the receiver and the charge look like afterwards */
    private function snapshot(int $senderId, string $receiverTable, int $receiverId): array
    {
        $wallet = DB::table('users_wallets')->where('user_id', $senderId)->first(['balance', 'cut_amount', 'pending_amount']);
        $charges = DB::table('charges')->where('charger_id', $senderId)->orderBy('id')->get(['charger_type', 'user_id', 'user_type', 'amount', 'amount_type', 'usd', 'rate_n', 'convert_bp', 'is_used_transferred'])
            ->map(fn ($r) => array_map(fn ($v) => is_numeric($v) ? (string) (0 + $v) : $v, (array) $r))->all();

        return [
            'earnings_cut' => bcadd((string) DB::table('user_target_earnings')->where('user_id', $senderId)->value('cut_amount'), '0', 2),
            'wallet' => $wallet === null ? null : array_map(fn ($v) => bcadd((string) $v, '0', 2), (array) $wallet),
            'receiver_coins' => (int) DB::table($receiverTable)->where('id', $receiverId)->value($receiverTable === 'users' ? 'coin_balance' : 'coins'),
            'sender_coins' => (int) DB::table('users')->where('id', $senderId)->value('coin_balance'),
            'charges' => $charges,
            'coin_logs' => $this->coinLogs($receiverTable, $receiverId),
            'wallet_log_types' => DB::table('wallet_logs')->where('user_id', $senderId)->orderBy('id')->pluck('type')->all(),
        ];
    }

    private function coinLogs(string $receiverTable, int $receiverId): array
    {
        if ($receiverTable !== 'users' || ! Schema::hasTable('user_coin_logs')) {
            return [];
        }

        return DB::table('user_coin_logs')->where('user_id', $receiverId)->orderBy('id')->get(['type', 'amount'])->map(fn ($r) => [(string) $r->type, (string) (0 + $r->amount)])->all();
    }

    public function test_the_host_sends_to_himself(): void
    {
        $from = $this->sender();

        $priced = app(ChargeRepoService::class)->chargeTo($from, $from, '10.00');

        $this->assertSame(['coins' => 90000, 'rate_n' => 10000, 'bp' => 9000], array_intersect_key($priced, array_flip(['coins', 'rate_n', 'bp'])));
        $this->assertSame($this->expect($from->id, 'user', '90000', 9000, 90000, 90000, [['app_charge', '90000']]), $this->snapshot($from->id, 'users', $from->id));
    }

    public function test_the_host_sends_to_another_user(): void
    {
        $from = $this->sender();
        $to = $this->makeUser(['coin_balance' => 0]);

        $priced = app(ChargeRepoService::class)->chargeTo($from, $to, '10.00');

        $this->assertSame(['coins' => 80000, 'rate_n' => 10000, 'bp' => 8000], array_intersect_key($priced, array_flip(['coins', 'rate_n', 'bp'])));
        $this->assertSame($this->expect($to->id, 'user', '80000', 8000, 80000, 0, [['app_charge', '80000']]), $this->snapshot($from->id, 'users', $to->id));
    }

    public function test_the_host_sells_to_a_charge_agency(): void
    {
        $from = $this->sender();
        $agencyId = $this->insertAgency(['app_owner_id' => $this->makeUser()->id, 'type' => 2, 'coins' => 0, 'country_id' => $this->sharedCountryId()]);

        $priced = app(ChargeRepoService::class)->chargeToAgency($from, ShippingAgency::findOrFail($agencyId), '10.00');

        $this->assertSame(['coins' => 50000, 'rate_n' => 10000, 'bp' => 5000, 'cost' => '10.00'], array_intersect_key($priced, array_flip(['coins', 'rate_n', 'bp', 'cost'])));
        $this->assertSame($this->expect($agencyId, 'agency', '50000', 5000, 50000, 0, []), $this->snapshot($from->id, 'agencies', $agencyId));
    }

    /** the figures every transfer of 10.00 leaves: the earnings and the wallet cut 10, the sender's wallet balance untouched, the two wallet lines, the one charge row */
    private function expect(int $receiverId, string $receiverType, string $amount, int $bp, int $receiverCoins, int $senderCoins, array $coinLogs): array
    {
        return [
            'earnings_cut' => '10.00',
            'wallet' => ['balance' => '100.00', 'cut_amount' => '10.00', 'pending_amount' => '0.00'],
            'receiver_coins' => $receiverCoins,
            'sender_coins' => $senderCoins,
            'charges' => [[
                'charger_type' => 'user', 'user_id' => (string) $receiverId, 'user_type' => $receiverType, 'amount' => $amount, 'amount_type' => '2',
                'usd' => '10', 'rate_n' => '10000', 'convert_bp' => (string) $bp, 'is_used_transferred' => '0',
            ]],
            'coin_logs' => $coinLogs,
            'wallet_log_types' => ['user_transaction', 'user_transaction'],
        ];
    }
}
