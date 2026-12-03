<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Feature\Gifts;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Exceptions\GiftNotSendableException;
use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\VoiceRooms\Gifts\Services\GiftLogService;
use Tests\TestCase;

/**
 * A room send whose `toUid` names nobody (a wrong id, a deleted user) used to charge the sender and send the gift to no one: the receivers were
 * looked up AFTER the charge's inputs were counted, and an empty answer let the send finish. The sender must be told, and keep the coins.
 * Real rows, the real service, the real charge.
 */
final class RoomGiftToNobodyIsNotChargedTest extends TestCase
{
    use DatabaseTransactions;

    private function send(string $toUid, int $num = 2): array
    {
        foreach (['room_boom' => '0', 'close_open_gifts' => '0', 'timezone' => 'UTC', 'total_gift_price' => '1000000'] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value]);
        }
        $owner = User::factory()->create();
        $sender = User::factory()->create(['coin_balance' => 100000]);
        $gift = Gift::factory()->create(['name' => 'nobody', 'price' => 10, 'type' => 1]);
        $roomId = DB::table('rooms')->insertGetId([
            'numid' => (string) random_int(100000, 999999), 'uid' => $owner->id, 'room_name' => 'QA-NOBODY-ROOM', 'type' => 'audio',
            'target_lifetime_diamonds' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $request = Request::create('/', 'POST', ['place_id' => $roomId, 'id' => $gift->id, 'num' => $num, 'toUid' => $toUid]);
        $request->setUserResolver(fn () => $sender);
        $before = (int) DB::table('users')->where('id', $sender->id)->value('coin_balance');

        $thrown = null;
        try {
            app(GiftLogService::class)->sendGift($request, new UpdateUserWhenSendGift());
        } catch (GiftNotSendableException $e) {
            $thrown = $e;
        }

        return [$thrown, $before, (int) DB::table('users')->where('id', $sender->id)->value('coin_balance'), (int) DB::table('gift_logs')->where('sender_id', $sender->id)->count()];
    }

    public function test_a_send_to_an_id_that_is_nobody_is_refused_and_charges_nothing(): void
    {
        [$thrown, $before, $after, $logs] = $this->send('99999999');

        $this->assertNotNull($thrown, 'a gift to nobody is refused');
        $this->assertSame(__('gifts::api.gift_no_receiver'), $thrown->getMessage());
        $this->assertSame($before, $after, 'the coins stay with the sender');
        $this->assertSame(0, $logs);
    }

    public function test_a_send_where_one_of_the_ids_is_nobody_is_refused_whole(): void
    {
        $real = User::factory()->create(['agency_id' => 0]);
        [$thrown, $before, $after, $logs] = $this->send($real->id . ',99999999');

        $this->assertNotNull($thrown, 'one wrong id refuses the whole send, not a charge for a receiver that does not exist');
        $this->assertSame($before, $after);
        $this->assertSame(0, $logs);
    }

    public function test_a_send_to_a_real_receiver_still_goes_through(): void
    {
        $real = User::factory()->create(['agency_id' => 0]);
        [$thrown, $before, $after, $logs] = $this->send((string) $real->id);

        $this->assertNull($thrown);
        $this->assertSame($before - 20, $after, 'price 10 x 2');
        $this->assertSame(1, $logs);
    }

    public function test_a_repeated_id_is_one_receiver_charged_once_for_the_exact_amount(): void
    {
        $real = User::factory()->create(['agency_id' => 0]);
        [$thrown, $before, $after, $logs] = $this->send($real->id . ',' . $real->id);

        $this->assertNull($thrown);
        $this->assertSame($before - 20, $after, 'price 10 x 2 for ONE receiver, not x 2 receivers');
        $this->assertSame(1, $logs, 'one receiver, one row');
    }

    public function test_a_list_with_the_same_id_many_times_and_spaces_is_still_one_receiver(): void
    {
        $real = User::factory()->create(['agency_id' => 0]);
        [$thrown, $before, $after, $logs] = $this->send(" {$real->id} , {$real->id},{$real->id} ");

        $this->assertNull($thrown);
        $this->assertSame($before - 20, $after);
        $this->assertSame(1, $logs);
    }

    public function test_two_different_receivers_are_charged_for_both(): void
    {
        $a = User::factory()->create(['agency_id' => 0]);
        $b = User::factory()->create(['agency_id' => 0]);
        [$thrown, $before, $after, $logs] = $this->send($a->id . ',' . $b->id);

        $this->assertNull($thrown);
        $this->assertSame($before - 40, $after, 'price 10 x 2 x 2 receivers');
        $this->assertSame(2, $logs);
    }
}
