<?php

namespace Modules\VoiceRooms\Tests\Feature\Wallet;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Domain\Services\RoomCreator;
use ReflectionMethod;
use Tests\TestCase;

/**
 * The price of a paid room goes through the wallet under the feature's own reason (`create-room`, ledger type `create_room`). The wallet's enum
 * case for it is gone (wallet 1.13/1.14), and the old code named it: creating a paid room died with an undefined constant.
 */
class PaidRoomChargesThroughTheWalletTest extends TestCase
{
    use DatabaseTransactions;

    private function charge(User $user, int $amount): void
    {
        $method = new ReflectionMethod(RoomCreator::class, 'chargeCreateRoom');
        $method->setAccessible(true);
        $method->invoke(app(RoomCreator::class), $user, $amount, 'you do not have enough coins for creating a room');
    }

    public function test_a_paid_room_takes_the_price_and_writes_one_create_room_ledger_line(): void
    {
        $user = User::factory()->create(['coin_balance' => 1000]);

        $this->charge($user, 300);

        $this->assertSame(700, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'));
        $this->assertSame(700, (int) $user->coin_balance, 'the caller keeps a model that shows the new balance');
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $user->id)->where('type', 'create_room')->where('amount', -300)->count());
    }

    public function test_a_free_room_takes_nothing(): void
    {
        $user = User::factory()->create(['coin_balance' => 1000]);

        $this->charge($user, 0);

        $this->assertSame(1000, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'));
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $user->id)->where('type', 'create_room')->count());
    }

    public function test_a_balance_that_is_short_refuses_the_room_and_takes_nothing(): void
    {
        $user = User::factory()->create(['coin_balance' => 100]);

        try {
            $this->charge($user, 300);
            $this->fail('a short balance must refuse the room');
        } catch (\Exception $e) {
            $this->assertSame('you do not have enough coins for creating a room', $e->getMessage());
        }

        $this->assertSame(100, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'));
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $user->id)->where('type', 'create_room')->count());
    }
}
