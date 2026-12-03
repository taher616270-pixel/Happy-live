<?php

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/** `wallet.credit_coins` from two real PHP processes at the same instant: both credits land and the ledger lines are all there. */
class CreditCoinsCallRaceTest extends TestCase
{
    private ?int $id = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs MySQL row locks');
        }
        $this->id = DB::table('users')->insertGetId(['name' => 'ccc-race-' . uniqid(), 'uid' => 'CCCR' . random_int(100000, 999999), 'coin_balance' => 100, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        if ($this->id) {
            DB::table('user_coin_logs')->where('user_id', $this->id)->delete();
            DB::table('users')->where('id', $this->id)->delete();
        }
        parent::tearDown();
    }

    public function test_two_simultaneous_calls_both_land(): void
    {
        $r = TwoProcessRace::run(base_path('Modules/Wallet/Tests/Support/credit_coins_call_race_worker.php'), [$this->id, 10], [$this->id, 20], 2, ['ready' => true]);

        foreach ($r as $round => $res) {
            $this->assertStringNotContainsString('EXC', $res['a']['out'] . $res['b']['out'], 'round ' . $round . ': ' . json_encode([$res['a'], $res['b']]));
        }
        $this->assertEquals(160, DB::table('users')->where('id', $this->id)->value('coin_balance'));
        $logs = DB::table('user_coin_logs')->where('user_id', $this->id)->orderBy('id')->get();
        $this->assertCount(4, $logs);
        $this->assertSame(['gift-ranking'], $logs->pluck('item_name')->unique()->values()->all());
    }
}
