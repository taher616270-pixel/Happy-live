<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Gifts\Services\GiftLogService;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The place a gift is sent to is named place_id on the wire (request body, gift banner, lucky win banner); room_id is
 * refused, not read as an alias.
 */
class GiftWireNamesPlaceIdTest extends TestCase
{
    use DatabaseTransactions;

    private function sender(): User
    {
        DB::table('settings')->updateOrInsert(['key' => 'close_open_gifts'], ['value' => '0']);
        settings()->set('stop_luckyGift', 0);
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        return $user;
    }

    public function test_gift_send_refuses_the_old_room_id_key(): void
    {
        $this->sender();

        $answer = $this->postJson('/api/gifts/send', ['room_id' => 1, 'id' => 1, 'num' => 1, 'toUid' => '1']);

        $this->assertArrayHasKey('room_id', (array) ($answer->json('data') ?? []), 'the refusal names the old key: ' . $answer->getContent());
    }

    public function test_gift_send_accepts_place_id_without_a_validation_refusal(): void
    {
        $this->sender();

        $answer = $this->postJson('/api/gifts/send', ['place_id' => 999999999, 'id' => 1, 'num' => 1, 'toUid' => '1']);

        $this->assertArrayNotHasKey('place_id', (array) ($answer->json('data') ?? []), $answer->getContent());
        $this->assertArrayNotHasKey('room_id', (array) ($answer->json('data') ?? []), $answer->getContent());
    }

    #[Group('needs:LuckyGifts')]
    public function test_lucky_send_with_only_the_old_room_id_key_is_refused_and_charges_nothing(): void
    {
        $user = $this->sender();
        try {
            \Illuminate\Support\Facades\Redis::connection()->ping();
        } catch (\Throwable $e) {
            $this->fail('redis is not reachable (the lucky controller\'s abuse guard needs it)');
        }

        // everything a send needs EXCEPT the place's wire name: the gift exists and is lucky, the sender can pay, the room is real
        $gift = \Modules\Gifts\Entities\Gift::factory()->create(['name' => 'QA-LUCKY', 'price' => 100, 'type' => 6, 'enable' => 1, 'vip_level' => 0]);
        DB::table('users')->where('id', $user->id)->update(['coin_balance' => 10000]);
        $receiver = User::factory()->create();
        $roomId = (int) DB::table('rooms')->insertGetId([
            'numid' => (string) random_int(1000000, 9000000), 'uid' => $receiver->id, 'room_name' => 'QA', 'type' => 'audio',
            'target_lifetime_diamonds' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $rounds = DB::table('f_lucky__rounds')->count();
        $logs = DB::table('gift_logs')->count();

        $request = \Illuminate\Http\Request::create('/', 'POST', ['room_id' => $roomId, 'nonce' => 'wire-names-1', 'id' => $gift->id, 'num' => 1, 'toUid' => (string) $receiver->id]);
        $request->setUserResolver(fn () => $user);
        $answer = app(\Modules\LuckyGifts\Http\Controllers\Api\LuckyGiftController::class)->sendLuckyGift($request);
        $body = json_decode($answer->getContent(), true);

        // 258a5b8513 dropped the `room_id => prohibited` rule: the refusal is now that no place was named (place_id/place), which is the same
        // outcome for the client: nothing is played and nothing is taken
        $this->assertFalse((bool) ($body['success'] ?? true), $answer->getContent());
        $this->assertSame(__('luckygifts::api_responses.placeNotFound'), $body['message'] ?? null, $answer->getContent());
        $this->assertSame(10000, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'), 'a refused send takes no coin');
        $this->assertSame($rounds, DB::table('f_lucky__rounds')->count(), 'no round was played');
        $this->assertSame($logs, DB::table('gift_logs')->count(), 'nothing was booked');
    }

    public function test_the_gift_banner_names_the_place_place_id(): void
    {
        $banner = (new \ReflectionMethod(GiftLogService::class, 'buildStreamBannerJson'))
            ->invoke(app(GiftLogService::class), ['room_id' => '77']);

        $gift = json_decode($banner, true)['messageContent']['gift'];

        $this->assertSame('77', $gift['place_id']);
        $this->assertArrayNotHasKey('room_id', $gift);
    }
}
