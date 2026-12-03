<?php

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Modules\Wallet\Services\Ledger\CoinLedger;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * Real PHP processes (TwoProcessRace) credit the same user at the same instant. Same key: one credit, one ledger pair, the other is a replay.
 * Different keys: both land, two pairs, and the balance_after values chain. Committed rows: the ledger refuses DELETE, so the test users are
 * left in place (a ledger row outlives its user by design) and every run uses fresh keys.
 */
class CoinLedgerRaceTest extends TestCase
{
    private int $id;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs MySQL row locks');
        }
        $this->id = DB::table('users')->insertGetId(['name' => 'ledger-race-' . uniqid(), 'uid' => 'LGR' . random_int(100000, 999999), 'coin_balance' => 100, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        DB::table('user_coin_logs')->where('user_id', $this->id)->delete();
        parent::tearDown();
    }

    private function worker(): string
    {
        return base_path('Modules/Wallet/Tests/Support/coin_ledger_race_worker.php');
    }

    public function test_the_same_key_from_two_processes_writes_one_pair_and_credits_once(): void
    {
        $outs = [];
        for ($round = 0; $round < 3; $round++) {
            $key = 'race:' . uniqid() . ":{$round}";
            $r = TwoProcessRace::run($this->worker(), [$this->id, 10, $key], [$this->id, 10, $key], 1, ['ready' => true])[0];
            $outs[] = [$r['a']['out'], $r['b']['out']];

            $this->assertSame(1, DB::table(CoinLedger::TABLE)->where('user_id', $this->id)->where('idempotency_key', $key)->count(), 'round ' . $round . ': ' . json_encode($outs[$round]));
            $txn = DB::table(CoinLedger::TABLE)->where('user_id', $this->id)->where('idempotency_key', $key)->value('txn_id');
            $this->assertSame(0, (int) DB::table(CoinLedger::TABLE)->where('txn_id', $txn)->sum('amount'));
            $this->assertSame(2, DB::table(CoinLedger::TABLE)->where('txn_id', $txn)->count());
        }
        $this->assertSame(130, (int) DB::table('users')->where('id', $this->id)->value('coin_balance'), json_encode($outs));
        $this->assertSame(3, DB::table(CoinLedger::TABLE)->where('user_id', $this->id)->count());
    }

    public function test_two_keys_from_two_processes_both_land_and_the_balances_chain(): void
    {
        $r = TwoProcessRace::run($this->worker(), [$this->id, 10, 'race:' . uniqid() . ':a'], [$this->id, 20, 'race:' . uniqid() . ':b'], 1, ['ready' => true])[0];

        $rows = DB::table(CoinLedger::TABLE)->where('user_id', $this->id)->orderBy('balance_after')->get();
        $this->assertCount(2, $rows, json_encode([$r['a']['out'], $r['b']['out']]));
        $afters = $rows->map(fn ($l) => (int) $l->balance_after)->all();
        $this->assertTrue($afters === [110, 130] || $afters === [120, 130], 'balance_after does not chain: ' . json_encode($afters));
        $this->assertSame(130, (int) DB::table('users')->where('id', $this->id)->value('coin_balance'));
    }
}
