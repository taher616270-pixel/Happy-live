<?php

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * #623: two real PHP processes credit the same user at the same instant (TwoProcessRace). Both land (the database adds
 * on the live row) and the ledger "before" values chain, because each line takes its before from the balance its own
 * credit produced. Real committed rows, so no DatabaseTransactions.
 */
class CoinCreditRaceTest extends TestCase
{
    private ?int $id = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs MySQL row locks');
        }
        $this->id = DB::table('users')->insertGetId(['name' => 'i623c-race-' . uniqid(), 'uid' => 'C623R' . random_int(100000, 999999), 'coin_balance' => 100, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        if ($this->id) {
            DB::table('user_coin_logs')->where('user_id', $this->id)->delete();
            DB::table('users')->where('id', $this->id)->delete();
        }
        parent::tearDown();
    }

    public function test_two_simultaneous_credits_both_land_and_the_ledger_chains(): void
    {
        for ($round = 0; $round < 3; $round++) {
            DB::table('users')->where('id', $this->id)->update(['coin_balance' => 100]);
            DB::table('user_coin_logs')->where('user_id', $this->id)->delete();

            $r = TwoProcessRace::run(base_path('Modules/Wallet/Tests/Support/coin_credit_race_worker.php'), [$this->id, 10], [$this->id, 20], 1, ['ready' => true])[0];

            $this->assertEquals(130, DB::table('users')->where('id', $this->id)->value('coin_balance'), 'round ' . $round . ': ' . json_encode([$r['a']['out'], $r['b']['out']]));
            $logs = DB::table('user_coin_logs')->where('user_id', $this->id)->orderBy('id')->get();
            $this->assertCount(2, $logs);
            $befores = $logs->map(fn ($l) => (float) $l->amount_before)->sort()->values()->all();
            $this->assertTrue($befores === [100.0, 110.0] || $befores === [100.0, 120.0], 'the ledger "before" values do not chain: ' . json_encode($befores));
        }
    }
}
