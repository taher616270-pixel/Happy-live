<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts;

use Modules\VoiceRooms\Gifts\Events\RoomCharismaCredited;
use Modules\VoiceRooms\Gifts\Events\RoomGiftCounted;
use Modules\VoiceRooms\Gifts\Events\RoomGiftCredited;
use Modules\VoiceRooms\Gifts\Events\RoomGiftSent;
use App\Models\User;
use Modules\Gifts\Support\GiftLedger\GiftLedger;
use Modules\VoiceRooms\Gifts\Support\GiftRooms;
use Modules\Gifts\Support\Gifts\Rows;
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

/**
 * Adversarial money guards of the gifts clean-r3 refactor (review: Youssef). Every claim here was proven red by a mutation:
 * the room events fire once and inside the send's own transaction, a refused or failed send writes nothing, the feed gifts port
 * answers 404 with zero writes when the gifts are absent, the carry is idempotent per user + key, and the read-only gift rows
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

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema (row locks, real commits)');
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
        DB::table('moment_user_gifts')->whereIn('user_id', $this->users)->delete();
        DB::table('rooms')->whereIn('id', $this->rooms)->delete();
        DB::table('user_diamond_logs')->whereIn('user_id', $this->users)->delete();
        DB::table('user_coin_logs')->whereIn('user_id', $this->users)->delete();
        DB::table('moment')->whereIn('user_id', $this->users)->delete();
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

    public function test_each_room_gift_event_has_exactly_one_listener(): void
    {
        foreach ([RoomGiftCredited::class, RoomGiftSent::class, RoomGiftCounted::class, RoomCharismaCredited::class] as $e) {
            $this->assertCount(1, Event::getListeners($e), "{$e} must have exactly one listener (two = a double credit)");
        }
    }

    public function test_a_room_gift_debits_once_credits_once_and_the_room_counter_moves_once(): void
    {
        $sender = $this->user(['coin_balance' => 1000]);
        $rec = $this->user(['agency_id' => 0]);
        $gift = $this->gift(100);
        $room = $this->room($this->user());

        app(GiftLogService::class)->sendGift($this->req($room, $gift, $sender, [$rec->id], 2), new UpdateUserWhenSendGift());

        $this->assertSame(800, $this->coinBalance($sender), 'debit exactly 2 x 100');
        $this->assertSame(1, DB::table('gift_logs')->where('sender_id', $sender->id)->count());
        $this->assertSame(200.0, (float) DB::table('gift_logs')->where('sender_id', $sender->id)->value('giftPrice'));
        $this->assertSame(200, $this->life($room), 'RoomGiftCredited reached the room target exactly once');
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $sender->id)->count());
    }

    public function test_an_unaffordable_gift_writes_nothing_anywhere(): void
    {
        $sender = $this->user(['coin_balance' => 50]);
        $rec = $this->user(['agency_id' => 0]);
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
        $this->assertSame(0, $this->life($room));
    }

    public function test_a_failing_late_listener_rolls_back_the_debit_the_log_and_the_room_counter(): void
    {
        $sender = $this->user(['coin_balance' => 1000]);
        $rec = $this->user(['agency_id' => 0]);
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
        $this->assertSame(0, $this->life($room), 'the RoomGiftCredited listener ran inside the send transaction, so it rolls back too');
    }

    // ------------------------------------------------------------------ feed gifts (moments, reels)

    private function moment(User $author): int
    {
        return DB::table('moment')->insertGetId(['user_id' => $author->id, 'description' => 'YSF', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function momentReq(Gift $gift, User $sender, $num = 1): Request
    {
        $r = Request::create('/', 'POST', ['gift_id' => $gift->id, 'num' => $num]);
        $r->setUserResolver(fn () => $sender);

        return $r;
    }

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

    public function test_a_feed_gift_is_paid_once_and_booked_once(): void
    {
        $sender = $this->user(['coin_balance' => 500]);
        $author = $this->user(['agency_id' => 0]);
        $gift = $this->gift(100);
        $m = $this->moment($author);

        $resp = (new MomentUserGiftsController())->store($this->momentReq($gift, $sender, 3), $m);

        $this->assertSame(200, $resp->getStatusCode(), (string) $resp->getContent());
        $this->assertSame(200, $this->coinBalance($sender));
        $this->assertSame(1, DB::table('gift_logs')->where('sender_id', $sender->id)->count());
        $this->assertSame(1, DB::table('moment_user_gifts')->where('user_id', $sender->id)->count());
    }

    public function test_a_lucky_gift_and_bad_numbers_move_nothing_on_a_feed_post(): void
    {
        $sender = $this->user(['coin_balance' => 500]);
        $author = $this->user(['agency_id' => 0]);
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

    // ------------------------------------------------------------------ the carry and the agency close

    public function test_a_carry_is_idempotent_per_user_and_key_and_a_bad_key_is_refused(): void
    {
        $a = $this->user();
        $b = $this->user();
        $ledger = app(GiftLedger::class);

        $first = $ledger->recordCarry($a->id, 700, null, null, 'remaining:2026-9:' . $a->id);
        $again = $ledger->recordCarry($a->id, 999, null, null, 'remaining:2026-9:' . $a->id);
        $this->assertSame($first, $again, 'a duplicate answers the first row id');
        $this->assertSame(1, DB::table('gift_logs')->where('receiver_id', $a->id)->count());
        $this->assertSame(700.0, (float) DB::table('gift_logs')->where('id', $first)->value('giftPrice'), 'the second amount is dropped, never added');
        $this->assertNotSame($first, $ledger->recordCarry($b->id, 5, null, null, 'remaining:2026-9:' . $a->id), 'the same key for another user is another row');
        $this->assertNotSame($first, $ledger->recordCarry($a->id, 5, null, null, 'remaining:2026-10:' . $a->id), 'another month is another carry');

        foreach (['K1', '', 'a b', "a\n", str_repeat('a', 250), 'é', 'a%'] as $bad) {
            try {
                $ledger->recordCarry($a->id, 1, null, null, $bad);
                $this->fail('accepted ' . json_encode($bad));
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $ledger->recordCarry($a->id, 1, null, null, str_repeat('a', 249));
        $this->assertSame(3, DB::table('gift_logs')->where('receiver_id', $a->id)->count());
    }

    public function test_a_window_carry_carries_the_agency_the_date_and_the_marker(): void
    {
        $a = $this->user();
        $at = now()->subDays(3)->startOfSecond();

        $id = app(GiftLedger::class)->recordCarry($a->id, 40, 77, $at, 'remaining:weekly:2026-10-12:' . $a->id);

        $row = DB::table('gift_logs')->where('id', $id)->first();
        $this->assertSame(77, (int) $row->agency_id);
        $this->assertSame($at->format('Y-m-d H:i:s'), (string) $row->created_at);
        $this->assertSame([0, 0, 0], [(int) $row->giftId, (int) $row->sender_id, (int) $row->roomowner_id]);
        $this->assertSame('carry:remaining:weekly:2026-10-12:' . $a->id, $row->source_type);
    }

    public function test_closing_an_agency_closes_only_that_receivers_rows_of_that_agency(): void
    {
        $a = $this->user();
        $b = $this->user();
        $ins = fn ($rid, $ag) => DB::table('gift_logs')->insertGetId(['giftId' => 0, 'giftName' => '', 'roomowner_id' => 0, 'giftPrice' => 1, 'giftNum' => 1,
            'sender_id' => 0, 'receiver_id' => $rid, 'agency_id' => $ag, 'created_at' => now(), 'updated_at' => now()]);
        $a7 = $ins($a->id, 7);
        $a8 = $ins($a->id, 8);
        $aNull = $ins($a->id, null);
        $b7 = $ins($b->id, 7);

        $this->assertSame(1, app(GiftLedger::class)->closeAgencyLogs($a->id, 7));

        $finished = fn ($id) => (int) DB::table('gift_logs')->where('id', $id)->value('is_finished');
        $this->assertSame([1, 0, 0, 0], [$finished($a7), $finished($a8), $finished($aNull), $finished($b7)]);
    }

    // ------------------------------------------------------------------ the read-only rows

    public function test_every_writer_is_refused_by_the_read_only_gift_rows(): void
    {
        $a = $this->user();
        $id = DB::table('gift_logs')->insertGetId(['giftId' => 0, 'giftName' => '', 'roomowner_id' => 0, 'giftPrice' => 5, 'giftNum' => 1, 'sender_id' => 0,
            'receiver_id' => $a->id, 'created_at' => now(), 'updated_at' => now()]);
        $cols = ['giftId', 'roomowner_id', 'giftPrice', 'giftNum', 'sender_id', 'receiver_id'];
        $sub = fn () => DB::table('gift_logs')->where('id', $id)->select($cols);
        $writers = [
            'create' => fn ($q) => $q->create(['giftId' => 0]),
            'forceCreate' => fn ($q) => $q->forceCreate(['giftId' => 0]),
            'firstOrCreate' => fn ($q) => $q->firstOrCreate(['giftId' => 0]),
            'createOrFirst' => fn ($q) => $q->createOrFirst(['giftId' => 0]),
            'updateOrCreate' => fn ($q) => $q->updateOrCreate(['giftId' => 0], ['giftNum' => 1]),
            'update' => fn ($q) => $q->update(['giftPrice' => 1]),
            'upsert' => fn ($q) => $q->upsert([['id' => $id, 'giftPrice' => 1]], ['id'], ['giftPrice']),
            'delete' => fn ($q) => $q->delete(),
            'forceDelete' => fn ($q) => $q->forceDelete(),
            'increment' => fn ($q) => $q->increment('giftPrice', 9),
            'decrement' => fn ($q) => $q->decrement('giftPrice', 1),
            'insert' => fn ($q) => $q->insert(['giftId' => 0]),
            'insertGetId' => fn ($q) => $q->insertGetId(['giftId' => 0]),
            'insertOrIgnore' => fn ($q) => $q->insertOrIgnore(['giftId' => 0]),
            'truncate' => fn ($q) => $q->truncate(),
            'updateOrInsert' => fn ($q) => $q->updateOrInsert(['id' => $id], ['giftPrice' => 1]),
            'insertUsing' => fn ($q) => $q->insertUsing($cols, $sub()),
            'insertOrIgnoreUsing' => fn ($q) => $q->insertOrIgnoreUsing($cols, $sub()),
            'incrementEach' => fn ($q) => $q->incrementEach(['giftPrice' => 9]),
            'decrementEach' => fn ($q) => $q->decrementEach(['giftPrice' => 1]),
        ];

        foreach ($writers as $name => $write) {
            try {
                $write(Rows::logs()->where('receiver_id', $a->id));
                $this->fail("{$name} went through a read-only query");
            } catch (\LogicException $e) {
                $this->assertStringContainsString('read-only', $e->getMessage(), $name);
            }
        }

        $this->assertSame(1, DB::table('gift_logs')->where('receiver_id', $a->id)->count(), 'nothing was inserted or deleted');
        $this->assertSame(5.0, (float) DB::table('gift_logs')->where('id', $id)->value('giftPrice'), 'nothing was updated');
    }
}
