<?php

namespace Modules\VoiceRooms\Tests\Feature\Wallet;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Domain\Services\RoomCoinCharge;
use Modules\Wallet\Enum\UserCoinLogType;
use Tests\TestCase;

/**
 * The coin charge of the paid private comment, now its own small class (moved out of RoomCreator word for word): it debits only a balance
 * that covers the price, writes its ledger row with the debit or neither, and does nothing below one coin.
 */
class RoomCoinChargeTest extends TestCase
{
    use DatabaseTransactions;

    private function holder(int $balance): User
    {
        return User::factory()->create(['type_user' => 0, 'agency_id' => 0, 'is_host' => 0, 'coin_balance' => $balance]);
    }

    private function balance(User $user): int
    {
        return (int) DB::table('users')->where('id', $user->id)->value('coin_balance');
    }

    public function test_it_debits_the_price_and_keeps_the_model_in_step(): void
    {
        $user = $this->holder(300);

        app(RoomCoinCharge::class)->chargeCoins($user, 100, UserCoinLogType::PRIVATE_COMMENT, 'not enough coins');

        $this->assertSame(200, $this->balance($user));
        $this->assertSame(200, (int) $user->coin_balance);
        $this->assertFalse($user->isDirty('coin_balance'), 'a later save() must not write the balance back absolutely');
    }

    public function test_a_balance_that_does_not_cover_the_price_is_refused_and_nothing_moves(): void
    {
        $user = $this->holder(50);

        try {
            app(RoomCoinCharge::class)->chargeCoins($user, 100, UserCoinLogType::PRIVATE_COMMENT, 'not enough coins');
            $this->fail('a short balance was charged');
        } catch (\Exception $e) {
            $this->assertSame('not enough coins', $e->getMessage());
        }

        $this->assertSame(50, $this->balance($user));
    }

    public function test_below_one_coin_it_does_nothing(): void
    {
        $user = $this->holder(50);

        app(RoomCoinCharge::class)->chargeCoins($user, 0, UserCoinLogType::PRIVATE_COMMENT, 'not enough coins');

        $this->assertSame(50, $this->balance($user));
    }
}
