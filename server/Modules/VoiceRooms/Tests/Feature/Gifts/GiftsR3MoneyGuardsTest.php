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
use Modules\Moment\Http\Controllers\MomentUserGiftsController;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Money guards of the gifts. Every claim here was proven red by a mutation:
 * the room events fire once and inside the send's own transaction, a refused or failed send writes nothing, the feed gifts port
 * answers 404 with zero writes when the gifts are absent, and nothing else
 * refuse EVERY writer (not only the seven the first test named). Real committed rows (no DatabaseTransactions: the send owns its
 * transaction), cleaned in tearDown.
 */
class GiftsR3MoneyGuardsTest extends TestCase
{
    use AppliesPanelBans;
    use \Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;

    /** @var list<int> */
    private array $users = [];
    /** @var list<int> */
    private array $gifts = [];
    /** @var list<int> */
    private array $rooms = [];
    /** the moment tables are the Moment feature's: only a needs:Moment test that built a post has rows there to clean */
    private bool $builtAMoment = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs the MySQL schema (row locks, real commits)');
        }
        Cache::flush();
        foreach (['room_boom' => '0', 'close_open_gifts' => '0', 'timezone' => 'UTC', 'total_gift_price' => '1000000'] as $k => $v) {
            DB::table('settings')->updateOrInsert(['key' => $k], ['value' => $v]);
        }
    }

    protected function tearDown(): void
    {
        DB::table('gift_logs')->whereIn('sender_id', $this->users)->delete();
        DB::table('gift_logs')->whereIn('receiver_id', $this->users)->delete();
        if ($this->builtAMoment) {
            DB::table('moment_user_gifts')->whereIn('user_id', $this->users)->delete();
        }
        DB::table('rooms')->whereIn('id', $this->rooms)->delete();
        // the diamond ledger is the agencies' table: a run without them has none
        if (\Illuminate\Support\Facades\Schema::hasTable('user_diamond_logs')) {
            DB::table('user_diamond_logs')->whereIn('user_id', $this->users)->delete();
        }
        DB::table('user_coin_logs')->whereIn('user_id', $this->users)->delete();
        if ($this->builtAMoment) {
            DB::table('moment')->whereIn('user_id', $this->users)->delete();
        }
        DB::table('users')->whereIn('id', $this->users)->delete();
        DB::table('gifts')->whereIn('id', $this->gifts)->delete();
        parent::tearDown();
    }

    private function user(array $a = []): User
    {
        $u = User::factory()->create($a + ['notification_id' => null, 'uid' => (string) random_int(10000000, 99999999)]);
        $this->users[] = $u->id;

        return $u;
    }

    private function gift(int $price = 100, int $type = 1): Gift
    {
        $g = Gift::factory()->create(['name' => 'YSF-' . uniqid(), 'price' => $price, 'type' => $type, 'vip_level' => 0,
            'img' => 'files/g.png', 'show_img' => 'files/g.svga', 'image_type' => 'svga']);
        $this->gifts[] = $g->id;

        return $g;
    }

    private function room(User $owner): int
    {
        return $this->rooms[] = $this->roomOwnedBy($owner);
    }

    /** a room that has the room-target add-on's counter column (only the needs:RoomTarget tests build it) */
    private function roomWithTarget(User $owner): int
    {
        return $this->rooms[] = $this->roomOwnedBy($owner, ['target_lifetime_diamonds' => 0]);
    }

    private function req(int $roomId, Gift $gift, User $sender, array $rec, int $num = 1): Request
    {
        $r = Request::create('/', 'POST', ['place_id' => $roomId, 'id' => $gift->id, 'num' => $num, 'toUid' => implode(',', $rec)]);
        $r->setUserResolver(fn () => $sender);

        return $r;
    }

    private function coinBalance(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    private function life(int $roomId): int
    {
        return (int) DB::table('rooms')->where('id', $roomId)->value('target_lifetime_diamonds');
    }

    // ------------------------------------------------------------------ the room send

    /** Without the add-ons nobody listens; with them, one each. Never two: two listeners = a double credit. */
    public function test_no_room_gift_event_has_more_than_one_listener(): void
    {
        foreach ([RoomGiftCredited::class, RoomGiftSent::class, RoomGiftCounted::class, RoomCharismaCredited::class] as $e) {
            $this->assertLessThanOrEqual(1, count(Event::getListeners($e)), "{$e} has more than one listener (two = a double credit)");
        }
    }

    // the listeners are the add-ons' and the rooms' own: RoomGiftCredited the room target, RoomGiftSent the room PK, RoomGiftCounted the room boom, RoomCharismaCredited the charisma of the rooms
    #[Group('needs:RoomTarget')]
    #[Group('needs:RoomPk')]
    #[Group('needs:RoomBoom')]
    public function test_each_room_gift_event_has_exactly_one_listener(): void
    {
        foreach ([RoomGiftCredited::class, RoomGiftSent::class, RoomGiftCounted::class, RoomCharismaCredited::class] as $e) {
            $this->assertCount(1, Event::getListeners($e), "{$e} must have exactly one listener (two = a double credit)");
        }
    }

    public function test_a_room_gift_debits_once_and_credits_once(): void
    {
        $sender = $this->user(['coin_balance' => 1000]);
        $rec = $this->user([]);
        $gift = $this->gift(100);
        $room = $this->room($this->user());

        app(GiftLogService::class)->sendGift($this->req($room, $gift, $sender, [$rec->id], 2), new UpdateUserWhenSendGift());

        $this->assertSame(800, $this->coinBalance($sender), 'debit exactly 2 x 100');
        $this->assertSame(1, DB::table('gift_logs')->where('sender_id', $sender->id)->count());
        $this->assertSame(200.0, (float) DB::table('gift_logs')->where('sender_id', $sender->id)->value('giftPrice'));
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $sender->id)->count());
    }

    #[Group('needs:RoomTarget')]
    public function test_a_room_gift_moves_the_room_target_counter_once(): void
    {
        $sender = $this->user(['coin_balance' => 1000]);
        $rec = $this->user([]);
        $gift = $this->gift(100);
        $room = $this->roomWithTarget($this->user());

        app(GiftLogService::class)->sendGift($this->req($room, $gift, $sender, [$rec->id], 2), new UpdateUserWhenSendGift());

        $this->assertSame(200, $this->life($room), 'RoomGiftCredited reached the room target exactly once');
    }

    public function test_an_unaffordable_gift_writes_nothing_anywhere(): void
    {
        $sender = $this->user(['coin_balance' => 50]);
        $rec = $this->user([]);
        $gift = $this->gift(100);
        $room = $this->room($this->user());

        try {
            app(GiftLogService::class)->sendGift($this->req($room, $gift, $sender, [$rec->id]), new UpdateUserWhenSendGift());
            $this->fail('must refuse');
        } catch (\Throwable $e) {
            $this->assertStringNotContainsString('SQLSTATE', $e->getMessage());
        }

        $this->assertSame(50, $this->coinBalance($sender));
        $this->assertSame(0, DB::table('gift_logs')->where('sender_id', $sender->id)->count());
    }

    #[Group('needs:RoomTarget')]
    public function test_an_unaffordable_gift_leaves_the_room_target_counter_at_zero(): void
    {
        $sender = $this->user(['coin_balance' => 50]);
        $rec = $this->user([]);
        $gift = $this->gift(100);
        $room = $this->roomWithTarget($this->user());

        try {
            app(GiftLogService::class)->sendGift($this->req($room, $gift, $sender, [$rec->id]), new UpdateUserWhenSendGift());
            $this->fail('must refuse');
        } catch (\Throwable $e) {
            $this->assertStringNotContainsString('SQLSTATE', $e->getMessage());
        }

        $this->assertSame(0, $this->life($room));
    }

    public function test_a_failing_late_listener_rolls_back_the_debit_and_the_log(): void
    {
        $sender = $this->user(['coin_balance' => 1000]);
        $rec = $this->user([]);
        $gift = $this->gift(100);
        $room = $this->room($this->user());

        Event::listen(RoomGiftCounted::class, function () {
            throw new \RuntimeException('boom-after-credit');
        });
        try {
            app(GiftLogService::class)->sendGift($this->req($room, $gift, $sender, [$rec->id]), new UpdateUserWhenSendGift());
            $this->fail('should have thrown');
        } catch (\RuntimeException $e) {
            $this->assertSame('boom-after-credit', $e->getMessage());
        }

        $this->assertSame(1000, $this->coinBalance($sender), 'a debit that stays after a failed send is a lost coin');
        $this->assertSame(0, DB::table('gift_logs')->where('sender_id', $sender->id)->count());
    }

    #[Group('needs:RoomTarget')]
    public function test_a_failing_late_listener_rolls_back_the_room_target_counter(): void
    {
        $sender = $this->user(['coin_balance' => 1000]);
        $rec = $this->user([]);
        $gift = $this->gift(100);
        $room = $this->roomWithTarget($this->user());

        Event::listen(RoomGiftCounted::class, function () {
            throw new \RuntimeException('boom-after-credit');
        });
        try {
            app(GiftLogService::class)->sendGift($this->req($room, $gift, $sender, [$rec->id]), new UpdateUserWhenSendGift());
            $this->fail('should have thrown');
        } catch (\RuntimeException $e) {
            $this->assertSame('boom-after-credit', $e->getMessage());
        }

        $this->assertSame(0, $this->life($room), 'the RoomGiftCredited listener ran inside the send transaction, so it rolls back too');
    }

    // ------------------------------------------------------------------ feed gifts (moments, reels)

    private function moment(User $author): int
    {
        $this->builtAMoment = true;

        return DB::table('moment')->insertGetId(['user_id' => $author->id, 'description' => 'YSF', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function momentReq(Gift $gift, User $sender, $num = 1): Request
    {
        $r = Request::create('/', 'POST', ['gift_id' => $gift->id, 'num' => $num]);
        $r->setUserResolver(fn () => $sender);

        return $r;
    }

    #[Group('needs:Moment')]

    public function test_a_feed_gift_without_the_gifts_feature_is_404_and_writes_nothing(): void
    {
        // no gifts feature: nothing is registered under feed_gifts, so the moment finds no gift list to charge
        $saved = (new \ReflectionProperty(\App\Support\FeatureCalls::class, 'calls'))->getValue();
        // what this test removes it gives back, so the next test of the folder still finds the gifts' calls
        $this->beforeApplicationDestroyed(fn () => (new \ReflectionProperty(\App\Support\FeatureCalls::class, 'calls'))->setValue(null, $saved));
        \App\Support\FeatureCalls::flush();
        $sender = $this->user(['coin_balance' => 500]);
        $gift = $this->gift(100);
        $m = $this->moment($this->user());

        $resp = (new MomentUserGiftsController())->store($this->momentReq($gift, $sender), $m);

        $this->assertSame(404, $resp->getStatusCode());
        $this->assertSame(500, $this->coinBalance($sender));
        $this->assertSame(0, DB::table('gift_logs')->where('sender_id', $sender->id)->count());
        $this->assertSame(0, DB::table('moment_user_gifts')->where('user_id', $sender->id)->count());
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $sender->id)->count());
    }

    #[Group('needs:Moment')]

    public function test_a_feed_gift_is_paid_once_and_booked_once(): void
    {
        $sender = $this->user(['coin_balance' => 500]);
        $author = $this->user([]);
        $gift = $this->gift(100);
        $m = $this->moment($author);

        $resp = (new MomentUserGiftsController())->store($this->momentReq($gift, $sender, 3), $m);

        $this->assertSame(200, $resp->getStatusCode(), (string) $resp->getContent());
        $this->assertSame(200, $this->coinBalance($sender));
        $this->assertSame(1, DB::table('gift_logs')->where('sender_id', $sender->id)->count());
        $this->assertSame(1, DB::table('moment_user_gifts')->where('user_id', $sender->id)->count());
    }

    #[Group('needs:Moment')]

    public function test_a_lucky_gift_and_bad_numbers_move_nothing_on_a_feed_post(): void
    {
        $sender = $this->user(['coin_balance' => 500]);
        $author = $this->user([]);
        $lucky = $this->gift(100, 6);
        $gift = $this->gift(100);
        $m = $this->moment($author);

        $this->assertSame(404, (new MomentUserGiftsController())->store($this->momentReq($lucky, $sender), $m)->getStatusCode());
        foreach ([0, -5, '0.5', '-1'] as $bad) {
            $this->assertNotSame(200, (new MomentUserGiftsController())->store($this->momentReq($gift, $sender, $bad), $m)->getStatusCode(), "num={$bad}");
        }

        $this->assertSame(500, $this->coinBalance($sender));
        $this->assertSame(0, DB::table('gift_logs')->where('sender_id', $sender->id)->count());
    }
}
