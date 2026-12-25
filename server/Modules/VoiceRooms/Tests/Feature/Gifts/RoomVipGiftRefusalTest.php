<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Feature\Gifts;

use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\VoiceRooms\Gifts\Services\GiftLogService;
use Modules\Gifts\Exceptions\GiftNotSendableException;
use Modules\Gifts\Http\Resources\GiftResource;
use Modules\Gifts\Entities\Gift;
use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Entities\UserVip;
use Tests\TestCase;
use Modules\Gifts\Support\GiftLedger\LedgerNames;
use PHPUnit\Framework\Attributes\Group;

/**
 * A gift that asks for vip level N opens for a user whose ACTIVE vip (the vip centre) is N or above - the very condition the send
 * checks (GiftPayment::assertVipAllowed). What the user spent is not a vip level. The resource used to read the level of `$this->receiver`
 * - an attribute a gift never has - so every vip gift stayed locked. Real users_vips rows, the real FeatureCalls registration of the vip
 * feature, and the room send for the refusal.
 */
#[Group('needs:Vip')]
final class RoomVipGiftRefusalTest extends TestCase
{
    use DatabaseTransactions;

    private function user(?int $vipLevel = null, int $expire = 0, int $isUsed = 1): User
    {
        $user = User::factory()->create(['coin_balance' => 100000]);
        if ($vipLevel !== null) {
            UserVip::create(['user_id' => $user->id, 'vip_id' => 1, 'level' => $vipLevel, 'expire' => $expire, 'is_used' => $isUsed]);
        }

        return $user->fresh();
    }

    private function row(Gift $gift, ?User $viewer): array
    {
        $request = Request::create('/api/v1/gifts', 'GET');
        $request->setUserResolver(fn () => $viewer);

        return (new GiftResource($gift))->toArray($request);
    }

    private function giftNeeding(int $vip): Gift
    {
        return Gift::factory()->create(['name' => 'vipg' . $vip, 'price' => 10, 'type' => 1, 'vip_level' => $vip]);
    }







    /** The send the list must agree with: a room send of a vip gift is refused to a sender without the vip, whatever they spent. */
    public function test_the_room_send_refuses_a_vip_gift_to_a_sender_without_the_vip(): void
    {
        foreach (['room_boom' => '0', 'close_open_gifts' => '0', 'timezone' => 'UTC', 'total_gift_price' => '1000000'] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value]);
        }
        $owner = User::factory()->create();
        $sender = $this->user(1);
        $receiver = User::factory()->create([]);
        $gift = $this->giftNeeding(2);
        $roomId = DB::table('rooms')->insertGetId([
            'numid' => (string) random_int(100000, 999999), 'uid' => $owner->id, 'room_name' => 'QA-VIP-ROOM', 'type' => 'audio',
            'target_lifetime_diamonds' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $request = Request::create('/', 'POST', ['place_id' => $roomId, 'id' => $gift->id, 'num' => 1, 'toUid' => (string) $receiver->id]);
        $request->setUserResolver(fn () => $sender);
        $before = (int) DB::table('users')->where('id', $sender->id)->value('coin_balance');

        try {
            app(GiftLogService::class)->sendGift($request, new UpdateUserWhenSendGift());
            $this->fail('a vip 1 sender must not send a vip 2 gift');
        } catch (GiftNotSendableException $e) {
            $this->assertSame(__('gifts::api.gift_needs_vip', ['level' => 2]), $e->getMessage());
            $this->assertStringContainsString('2', $e->getMessage());
            $this->assertStringNotContainsString('gift_needs_vip', $e->getMessage(), 'the key is translated, not echoed');
        }

        $this->assertSame($before, (int) DB::table('users')->where('id', $sender->id)->value('coin_balance'), 'nothing was charged');
        $this->assertSame(0, DB::table('gift_logs')->where('sender_id', $sender->id)->count());
    }
}
