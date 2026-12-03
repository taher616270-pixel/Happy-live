<?php

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * `wallet.charge_coins` from two real PHP processes at the same instant: the same key takes the coins once and the other
 * answers replayed; two keys over a balance for one spend land one and refuse one, and the balance never goes below zero.
 */
class ChargeCoinsCallRaceTest extends TestCase
{
    private ?int $id = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs MySQL row locks');
        }
        $this->id = DB::table('users')->insertGetId(['name' => 'chc-race-' . uniqid(), 'uid' => 'CHCR' . random_int(100000, 999999), 'coin_balance' => 100, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        if ($this->id) {
            DB::table('user_coin_logs')->where('user_id', $this->id)->delete();
            DB::table('users')->where('id', $this->id)->delete();
        }
        parent::tearDown();
    }

    private function race(int $coins, string $keyA, string $keyB): array
    {
        $r = TwoProcessRace::run(base_path('Modules/Wallet/Tests/Support/charge_coins_call_race_worker.php'), [$this->id, $coins, $keyA], [$this->id, $coins, $keyB], 1, ['ready' => true])[0];

        return [trim($r['a']['out']), trim($r['b']['out']), json_encode([$r['a'], $r['b']])];
    }

    private function started(array $out, string $prefix): int
    {
        return count(array_filter([$out[0], $out[1]], fn ($o) => str_starts_with($o, $prefix)));
    }

    public function test_the_same_key_at_the_same_instant_takes_the_coins_once(): void
    {
        $out = $this->race(30, 'same-key', 'same-key');

        $this->assertSame(70, (int) DB::table('users')->where('id', $this->id)->value('coin_balance'), $out[2]);
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $this->id)->where('idempotency_key', 'same-key')->count(), $out[2]);
        $this->assertSame(1, $this->started($out, 'CHARGED 70'), $out[2]);
        $this->assertSame(1, $this->started($out, 'REPLAYED 70'), $out[2]);
    }

    public function test_two_keys_over_a_balance_for_one_spend_land_one_and_refuse_one(): void
    {
        DB::table('users')->where('id', $this->id)->update(['coin_balance' => 50]);

        $out = $this->race(40, 'key-a', 'key-b');

        $this->assertSame(10, (int) DB::table('users')->where('id', $this->id)->value('coin_balance'), $out[2]);
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $this->id)->count(), $out[2] . ' (the refused spend left its key held)');
        $this->assertSame(1, $this->started($out, 'CHARGED 10'), $out[2]);
        $this->assertSame(1, $this->started($out, 'SHORT'), $out[2]);
    }
}
