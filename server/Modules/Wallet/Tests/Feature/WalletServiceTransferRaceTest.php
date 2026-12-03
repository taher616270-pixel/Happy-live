<?php

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * P1 (cloud-backend-security-audit 2026-10-11, item 2): WalletService::transfer locked both wallet rows, then re-read
 * them with a plain SELECT. Under REPEATABLE READ that read comes from the snapshot taken before the lock, so two
 * simultaneous 10 transfers out of a 10 balance both passed the check: 20 arrived, 10 left.
 * Two REAL PHP processes, real committed rows (no DatabaseTransactions).
 */
class WalletServiceTransferRaceTest extends TestCase
{
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs MySQL row locks');
        }
        foreach (['from', 'to'] as $k) {
            $this->ids[$k] = DB::table('users')->insertGetId(['name' => 'wlt-xfer-' . $k . uniqid(), 'uid' => 'WXF' . random_int(1000000, 9999999), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    protected function tearDown(): void
    {
        if ($this->ids) {
            // by user_id, not by the wallet ids that are alive now: the race test re-creates the two wallets every round, so the logs of
            // the earlier rounds point at wallets that no longer exist and a wallet_id filter leaves them behind (8 rows per run)
            DB::table('wallet_logs')->whereIn('user_id', $this->ids)->delete();
            DB::table('users_wallets')->whereIn('user_id', $this->ids)->delete();
            DB::table('users')->whereIn('id', $this->ids)->delete();
        }
        parent::tearDown();
    }

    private function balance(int $userId): float
    {
        return (float) DB::table('users_wallets')->where('user_id', $userId)->value('balance');
    }

    public function test_a_transfer_to_the_same_wallet_is_refused_and_writes_nothing(): void
    {
        DB::table('users_wallets')->insert(['user_id' => $this->ids['from'], 'balance' => 10, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $r = app(\Modules\Wallet\Services\WalletService::class)->transfer($this->ids['from'], $this->ids['from'], 5);

        $this->assertSame('error', $r['status']);
        $row = DB::table('users_wallets')->where('user_id', $this->ids['from'])->first();
        $this->assertSame(10.0, (float) $row->balance);
        $this->assertSame(0.0, (float) $row->cut_amount);
        $this->assertSame(0, DB::table('wallet_logs')->where('wallet_id', $row->id)->count());
    }

    public function test_an_amount_that_rounds_to_zero_is_refused_and_writes_nothing(): void
    {
        DB::table('users_wallets')->insert(['user_id' => $this->ids['from'], 'balance' => 10, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $r = app(\Modules\Wallet\Services\WalletService::class)->transfer($this->ids['from'], $this->ids['to'], 0.004);

        $this->assertSame('error', $r['status']);
        $this->assertSame(0, DB::table('wallet_logs')->where('user_id', $this->ids['from'])->count());
        $this->assertSame(0.0, (float) DB::table('users_wallets')->where('user_id', $this->ids['from'])->value('cut_amount'));
    }

    public function test_two_simultaneous_transfers_over_a_balance_for_one_land_one_and_refuse_one(): void
    {
        $worker = base_path('Modules/Wallet/Tests/Support/wallet_transfer_race_worker.php');

        for ($round = 0; $round < 5; $round++) {
            DB::table('wallet_logs')->whereIn('user_id', $this->ids)->delete();
            DB::table('users_wallets')->whereIn('user_id', $this->ids)->delete();
            DB::table('users_wallets')->insert([
                ['user_id' => $this->ids['from'], 'balance' => 10, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()],
                ['user_id' => $this->ids['to'], 'balance' => 0, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()],
            ]);

            $args = [$this->ids['from'], $this->ids['to'], 10];
            $r = TwoProcessRace::run($worker, $args, $args, 1, ['ready' => true])[0];
            $out = [trim($r['a']['out']), trim($r['b']['out'])];
            $msg = 'round ' . $round . ': ' . json_encode([$out, $r['a']['stderr'] ?? '', $r['b']['stderr'] ?? '']);

            $this->assertSame(1, count(array_filter($out, fn ($o) => $o === 'OK')), $msg);
            $this->assertSame(1, count(array_filter($out, fn ($o) => $o === 'REFUSED')), $msg);
            $this->assertSame(10.0, $this->balance($this->ids['to']), 'the receiver got more than the sender had. ' . $msg);
            $row = DB::table('users_wallets')->where('user_id', $this->ids['from'])->first();
            $this->assertSame(10.0, (float) $row->cut_amount, $msg);
            $this->assertSame(1, DB::table('wallet_logs')->where('wallet_id', $row->id)->count(), $msg);
        }
    }
}
