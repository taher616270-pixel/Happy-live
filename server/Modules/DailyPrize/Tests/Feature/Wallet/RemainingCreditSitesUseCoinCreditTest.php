<?php

namespace Modules\DailyPrize\Tests\Feature\Wallet;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\DailyPrize\Http\Controllers\Api\DailyGiftController;
use Tests\TestCase;

/**
 * #638 phase 1: the daily gift pays through CoinCredit (the charge-event claim is covered in
 * tests/Feature/Events/ChargeEventClaimUsesCoinCreditTest.php). The shape that used to be wrong, built on purpose: a
 * NULL balance (the old statement was `coin_balance = coin_balance + ?`, so NULL stayed NULL and the prize vanished), a stale cache, a
 * debit that landed after the model was loaded.
 */
class RemainingCreditSitesUseCoinCreditTest extends TestCase
{
    use DatabaseTransactions;

    private function user(?int $coinBalance): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'i638-' . uniqid(), 'uid' => 'I638' . random_int(100000, 999999), 'coin_balance' => $coinBalance, 'new_gift' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function claim(User $user, int $amount): void
    {
        app(DailyGiftController::class)->assignGiftToUser('coins', $user, $amount, 0);
    }

    public function test_the_daily_gift_to_a_null_balance_is_the_prize_not_null(): void
    {
        $u = $this->user(null);

        $this->claim($u, 500);

        $this->assertEquals(500, DB::table('users')->where('id', $u->id)->value('coin_balance'), 'a NULL balance swallowed the daily prize');
        $this->assertEquals(1, DB::table('users')->where('id', $u->id)->value('new_gift'));
        $log = DB::table('user_coin_logs')->where('user_id', $u->id)->first();
        $this->assertNotNull($log);
        $this->assertEquals(0, $log->amount_before);
        $this->assertEquals(500, $log->amount);
    }

    public function test_the_daily_gift_clears_the_cached_user_payload_and_survives_a_concurrent_spend(): void
    {
        $u = $this->user(1000);
        $inFlight = User::findOrFail($u->id);
        Cache::put("data_user_{$u->id}", 'stale', 600);
        DB::table('users')->where('id', $u->id)->decrement('coin_balance', 200);

        $this->claim($inFlight, 500);

        $this->assertEquals(1300, DB::table('users')->where('id', $u->id)->value('coin_balance'));
        $this->assertNull(Cache::get("data_user_{$u->id}"));
        $this->assertEquals(800, DB::table('user_coin_logs')->where('user_id', $u->id)->value('amount_before'), 'the ledger before is the balance the prize landed on');
    }
}
