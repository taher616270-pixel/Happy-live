<?php

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * WLT-2: two REAL PHP processes spend with the SAME key at the same instant: exactly one takes the coins, the other is
 * `replayed`; with DIFFERENT keys and a balance for one spend, exactly one lands and the other is refused (no negative).
 * Real committed rows, so no DatabaseTransactions.
 */
class CoinDebitRaceTest extends TestCase
{
    private ?int $id = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs MySQL row locks');
        }
        $this->id = DB::table('users')->insertGetId(['name' => 'wlt2-race-' . uniqid(), 'uid' => 'WLT2R' . random_int(100000, 999999), 'coin_balance' => 100, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        if ($this->id) {
            DB::table('user_coin_logs')->where('user_id', $this->id)->delete();
            DB::table('users')->where('id', $this->id)->delete();
        }
        parent::tearDown();
    }

    private function worker(): string
    {
        return base_path('Modules/Wallet/Tests/Support/coin_debit_race_worker.php');
    }

    public function test_the_same_key_at_the_same_instant_takes_the_coins_once(): void
    {
        for ($round = 0; $round < 3; $round++) {
            DB::table('users')->where('id', $this->id)->update(['coin_balance' => 100]);
            DB::table('user_coin_logs')->where('user_id', $this->id)->delete();

            $r = TwoProcessRace::run($this->worker(), [$this->id, 30, 'same-' . $round], [$this->id, 30, 'same-' . $round], 1, ['ready' => true])[0];
            $out = [trim($r['a']['out']), trim($r['b']['out'])];
            $msg = 'round ' . $round . ': ' . json_encode([$out, $r['a']['stderr'] ?? '', $r['b']['stderr'] ?? '']);

            $this->assertSame(70, (int) DB::table('users')->where('id', $this->id)->value('coin_balance'), $msg);
            $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $this->id)->where('idempotency_key', 'same-' . $round)->count(), $msg);
            $this->assertSame(1, count(array_filter($out, fn ($o) => str_starts_with($o, 'CHARGED'))), $msg);
            $this->assertSame(1, count(array_filter($out, fn ($o) => str_starts_with($o, 'REPLAYED 70'))), $msg);
        }
    }

    public function test_two_different_keys_over_a_balance_for_one_spend_lands_one_and_refuses_one(): void
    {
        for ($round = 0; $round < 3; $round++) {
            DB::table('users')->where('id', $this->id)->update(['coin_balance' => 50]);
            DB::table('user_coin_logs')->where('user_id', $this->id)->delete();

            $r = TwoProcessRace::run($this->worker(), [$this->id, 40, 'a-' . $round], [$this->id, 40, 'b-' . $round], 1, ['ready' => true])[0];
            $out = [trim($r['a']['out']), trim($r['b']['out'])];
            $msg = 'round ' . $round . ': ' . json_encode($out);

            $this->assertSame(10, (int) DB::table('users')->where('id', $this->id)->value('coin_balance'), $msg);
            $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $this->id)->count(), $msg . ' (the refused spend left its key held)');
            $this->assertSame(1, count(array_filter($out, fn ($o) => str_starts_with($o, 'CHARGED'))), $msg);
            $this->assertSame(1, count(array_filter($out, fn ($o) => str_contains($o, 'NotInfMoneyException'))), $msg);
        }
    }
}
