<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts;

use Modules\VoiceRooms\Gifts\Events\RoomCharismaCredited;
use Modules\VoiceRooms\Gifts\Events\RoomGiftCounted;
use Modules\VoiceRooms\Gifts\Events\RoomGiftCredited;
use Modules\VoiceRooms\Gifts\Events\RoomGiftSent;
use App\Models\User;
use Modules\VoiceRooms\Gifts\Support\GiftRooms;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Gifts\Entities\Gift;
use Modules\VoiceRooms\Gifts\Services\GiftLogService;
use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\RoomPk\Jobs\UpdatePkAndSendToZigo;
use Tests\Support\AfterCommitAwareFakeQueue;
use Modules\Gifts\Tests\Support\CleansCommittedGiftRows;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * What a gift does INSIDE a room besides moving money is not the gifts feature's: the room target, the room PK, the room boom and the
 * charisma add-on each do their own part, hooked to an event the gifts feature fires (Modules\Gifts\Events). This pins both halves: each
 * add-on's listener does exactly what the send used to do inline, and the send itself does not need them - with the events heard by
 * nobody the sender is still charged, the receiver still credited, the ledger row still written and the room still told.
 */
class RoomGiftEventsReachTheAddOnsTest extends TestCase
{
    use CleansCommittedGiftRows;

    /** @var list<int> */
    private array $users = [];

    private function user(array $attrs = []): User
    {
        $u = User::factory()->create($attrs + ['notification_id' => null]);
        $this->users[] = $u->id;

        return $u;
    }

    private function room(User $owner, string $type = 'audio', bool $withTarget = true): int
    {
        return (int) DB::table('rooms')->insertGetId([
            'numid' => (string) random_int(100000, 999999) . random_int(10, 99),
            'uid' => $owner->id,
            'room_name' => 'QA-EVENTS-' . $type,
            'type' => $type,
            'created_at' => now(),
            'updated_at' => now(),
        ] + ($withTarget ? ['target_lifetime_diamonds' => 100] : []));
    }

    private function pinSettings(string $boom = '0'): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'room_boom'], ['value' => $boom]);
        DB::table('settings')->updateOrInsert(['key' => 'close_open_gifts'], ['value' => '0']);
        DB::table('settings')->updateOrInsert(['key' => 'timezone'], ['value' => 'UTC']);
        DB::table('settings')->updateOrInsert(['key' => 'total_gift_price'], ['value' => '1000000']);
        Cache::flush();
    }

    private function send(int $roomId, User $sender, User $receiver, int $price = 500): void
    {
        $gift = Gift::factory()->create(['name' => 'QA-EVENTS-' . uniqid(), 'price' => $price, 'type' => 1, 'vip_level' => 0, 'img' => 'a.png', 'show_img' => 'a.svga', 'image_type' => 'svga', 'enable' => 1]);
        $request = Request::create('/', 'POST', ['place_id' => $roomId, 'id' => $gift->id, 'num' => 1, 'toUid' => (string) $receiver->id]);
        $request->setUserResolver(fn () => $sender);

        app(GiftLogService::class)->sendGift($request, new UpdateUserWhenSendGift());
    }

    #[Group('needs:RoomTarget')]
    public function test_the_room_target_adds_what_a_gift_earned_to_the_rooms_lifetime_counter(): void
    {
        $id = $this->room($this->user());

        event(new RoomGiftCredited($id, 250));

        $this->assertSame(350, (int) DB::table('rooms')->where('id', $id)->value('target_lifetime_diamonds'));
    }

    #[Group('needs:RoomBoom')]

    public function test_the_room_boom_counts_an_audio_gift_in_the_days_total_and_ignores_a_stream(): void
    {
        $this->pinSettings('0');
        $sender = $this->user();
        $audio = $this->room($this->user(), 'audio', false);
        $live = $this->room($this->user(), 'live', false);

        event(new RoomGiftCounted($audio, 'audio', $sender->id, 300));
        event(new RoomGiftCounted($live, 'live', $sender->id, 300));

        $this->assertSame(300, (int) DB::table('total_room_gifts')->where('room_id', $audio)->sum('current_total'));
        $this->assertSame(0, DB::table('total_room_gifts')->where('room_id', $live)->count(), 'a stream gift never feeds the room boom');
    }

    #[Group('needs:RoomPk')]

    public function test_the_pk_add_on_queues_the_score_job_after_the_commit_only_for_a_room_with_a_running_pk(): void
    {
        $fake = new AfterCommitAwareFakeQueue($this->app);
        $this->app->instance('queue', $fake);
        $sender = $this->user();
        $receiver = $this->user();
        $withPk = $this->room($this->user(), 'audio', false);
        $without = $this->room($this->user(), 'audio', false);
        DB::table('pks')->insert(['room_id' => $withPk, 'status' => 1, 'start_at' => now()->subMinute(), 'end_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now()]);
        $port = app(GiftRooms::class);

        DB::transaction(function () use ($fake, $port, $withPk, $without, $sender, $receiver) {
            event(new RoomGiftSent($port->find(null, $withPk), $sender->id, [$receiver->id], 500));
            event(new RoomGiftSent($port->find(null, $without), $sender->id, [$receiver->id], 500));
            $this->assertCount(0, $fake->pushed(UpdatePkAndSendToZigo::class), 'nothing is queued mid-transaction');
        });

        $pushed = $fake->pushed(UpdatePkAndSendToZigo::class);
        $this->assertCount(1, $pushed, 'only the room that has a PK');
    }

    #[Group('needs:RoomTarget')]
    #[Group('needs:RoomPk')]
    #[Group('needs:RoomBoom')]
    public function test_every_room_event_has_a_listener_from_the_add_on_that_owns_the_work(): void
    {
        foreach ([RoomGiftCredited::class, RoomGiftSent::class, RoomGiftCounted::class, RoomCharismaCredited::class] as $event) {
            $this->assertTrue(Event::hasListeners($event), $event . ' is heard by its add-on');
        }
    }

    public function test_a_room_gift_still_sends_when_nobody_listens_to_the_room_events(): void
    {
        $this->pinSettings('0');
        foreach ([RoomGiftCredited::class, RoomGiftSent::class, RoomGiftCounted::class, RoomCharismaCredited::class] as $event) {
            Event::forget($event);
        }
        $sender = $this->user(['coin_balance' => 9000]);
        $receiver = $this->user([]);
        $roomId = $this->room($this->user(), 'audio', false);

        $this->send($roomId, $sender, $receiver, 500);

        $this->assertSame(8500, (int) DB::table('users')->where('id', $sender->id)->value('coin_balance'), 'the sender was charged');
        $this->assertSame(1, DB::table('gift_logs')->where('sender_id', $sender->id)->where('receiver_id', $receiver->id)->count(), 'the ledger row was written');
        $this->assertSame(500, (int) DB::table('rooms')->where('id', $roomId)->value('session'), 'the room session total is the rooms feature\'s own and still grew');
    }

    #[Group('needs:RoomTarget')]
    #[Group('needs:RoomBoom')]
    public function test_with_nobody_listening_the_room_target_and_the_room_boom_do_not_move(): void
    {
        $this->pinSettings('0');
        foreach ([RoomGiftCredited::class, RoomGiftSent::class, RoomGiftCounted::class, RoomCharismaCredited::class] as $event) {
            Event::forget($event);
        }
        $sender = $this->user(['coin_balance' => 9000]);
        $receiver = $this->user([]);
        $roomId = $this->room($this->user());

        $this->send($roomId, $sender, $receiver, 500);

        $this->assertSame(100, (int) DB::table('rooms')->where('id', $roomId)->value('target_lifetime_diamonds'), 'no room target was listening, so its counter did not move');
        $this->assertSame(0, DB::table('total_room_gifts')->where('room_id', $roomId)->count(), 'no room boom was listening');
    }
}
