<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Queue;
use Modules\Gifts\Events\GiftCredited;
use Modules\Gifts\Events\GiftSent;
use Modules\VoiceRooms\Gifts\Support\RoomGiftContext;
use Modules\VoiceRooms\Jobs\PushStreamDataJob;
use Modules\VoiceRooms\Gifts\Support\RoomRank;
use Modules\VoiceRooms\Services\RoomRankBoard;
use Tests\TestCase;

/**
 * Room Rank: the number on top of the room is what was sent in it this month (the app's month), lucky gifts included, and it is the monthly tab
 * of the room's rank sheet (POST ranking/one-room) summed up. The counter must not run a SUM over the ledger per gift.
 */
class RoomRankTest extends TestCase
{
    /** @var list<int> */
    private array $rooms = [];

    /** @var list<int> */
    private array $users = [];

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        DB::table('gift_logs')->whereIn('room_id', $this->rooms)->delete();
        DB::table('room_visitors')->whereIn('room_id', $this->rooms)->delete();
        \Modules\VoiceRooms\Entities\RoomBlacklist::whereIn('room_id', $this->rooms)->delete();
        DB::table('rooms')->whereIn('id', $this->rooms)->delete();
        DB::table('users')->whereIn('id', $this->users)->delete();
        parent::tearDown();
    }

    private function user(): User
    {
        $u = User::factory()->create(['notification_id' => null]);
        $this->users[] = $u->id;

        return $u;
    }

    private function room(User $owner): int
    {
        $id = (int) DB::table('rooms')->insertGetId([
            'numid' => (string) random_int(100000, 999999) . random_int(10, 99),
            'uid' => $owner->id,
            'room_name' => 'QA-RANK',
            'room_cover' => 'cover.png',
            'type' => 'audio',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Cache::flush();

        return $this->rooms[] = $id;
    }

    private function gift(int $roomId, int $sender, int $receiver, float $price, string $at): void
    {
        DB::table('gift_logs')->insert([
            'type' => 2, 'giftId' => 1, 'giftName' => 'Q', 'giftNum' => 1, 'giftPrice' => $price, 'roomowner_id' => 0, 'room_id' => $roomId,
            'sender_id' => $sender, 'receiver_id' => $receiver, 'is_play' => 2, 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    public function test_the_rank_is_the_months_sum_and_the_boundary_between_two_months_is_exact(): void
    {
        $a = $this->user();
        $b = $this->user();
        $id = $this->room($a);
        $this->gift($id, $a->id, $b->id, 100, '2026-03-31 23:59:59');
        $this->gift($id, $a->id, $b->id, 40, '2026-04-01 00:00:00');
        $this->gift($id, $b->id, $a->id, 2, '2026-04-30 23:59:59');

        Carbon::setTestNow('2026-03-31 23:59:59');
        $this->assertSame(100, RoomRank::value($id), 'March ends at its last second');

        Cache::flush();
        Carbon::setTestNow('2026-04-01 00:00:00');
        $this->assertSame(42, RoomRank::value($id), 'April starts at its first second and holds none of March');
    }

    public function test_a_committed_send_moves_the_counter_once_without_a_sum_over_the_ledger_and_a_missing_counter_is_rebuilt_first(): void
    {
        $a = $this->user();
        $b = $this->user();
        $id = $this->room($a);
        Carbon::setTestNow('2026-05-10 12:00:00');
        $this->gift($id, $a->id, $b->id, 70, '2026-05-02 10:00:00');
        $this->gift($id, $a->id, $b->id, 30, '2026-05-10 11:59:00'); // the send that was just committed: its row is in the ledger

        // no counter yet: it is built from the ledger, which already holds the send
        $this->assertTrue(RoomRank::applySent('batch-1', $id, 30));
        $this->assertSame(100, RoomRank::value($id));

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->assertTrue(RoomRank::applySent('batch-2', $id, 5));
        $this->assertFalse(RoomRank::applySent('batch-2', $id, 5), 'the same send (a retry, an event delivered twice) counts once');
        $this->assertSame(105, RoomRank::value($id));
        $ledger = array_filter(DB::getQueryLog(), fn ($q) => str_contains($q['query'], 'gift_logs'));
        $this->assertCount(0, $ledger, 'a gift never reads the ledger once the month has its counter');
    }

    public function test_a_price_with_a_fraction_adds_up_the_way_the_ledger_does(): void
    {
        $a = $this->user();
        $id = $this->room($a);
        Carbon::setTestNow('2026-05-10 12:00:00');
        RoomRank::rebuild($id, 0.0);

        // ten sends of 0.4 (a lucky host cut): rounding each to a whole coin would make it 0, the ledger says 4
        for ($i = 0; $i < 10; $i++) {
            RoomRank::applySent('frac-' . $i, $id, 0.4);
        }

        $this->assertSame(4, RoomRank::value($id));
    }

    public function test_the_hourly_reconcile_writes_every_room_from_the_ledger_in_one_grouped_read(): void
    {
        $a = $this->user();
        $b = $this->user();
        $one = $this->room($a);
        $two = $this->room($a);
        Carbon::setTestNow('2026-05-10 12:00:00');
        $this->gift($one, $a->id, $b->id, 60, '2026-05-02 10:00:00');
        $this->gift($two, $a->id, $b->id, 15, '2026-05-03 10:00:00');
        RoomRank::rebuild($one, 9999.0);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $written = RoomRank::reconcile();
        $reads = array_filter(DB::getQueryLog(), fn ($q) => str_contains($q['query'], 'gift_logs'));

        $this->assertGreaterThanOrEqual(2, $written);
        $this->assertSame(60, RoomRank::value($one));
        $this->assertSame(15, RoomRank::value($two));
        $this->assertCount(1, $reads, 'one grouped read for all the rooms');
    }

    public function test_the_month_is_the_apps_month_in_a_time_zone_that_is_not_utc(): void
    {
        $previous = date_default_timezone_get();
        date_default_timezone_set('Asia/Riyadh');
        try {
            $a = $this->user();
            $b = $this->user();
            $id = $this->room($a);
            $this->gift($id, $a->id, $b->id, 100, '2026-05-31 23:59:59');
            $this->gift($id, $a->id, $b->id, 40, '2026-06-01 00:00:00');

            // 20:59:59 UTC on May 31 is 23:59:59 in Riyadh: still May there
            Carbon::setTestNow(Carbon::parse('2026-05-31 23:59:59', 'Asia/Riyadh'));
            $this->assertSame(100, RoomRank::value($id));

            Cache::flush();
            // one second later it is June in Riyadh, though it is still May 31 in UTC
            Carbon::setTestNow(Carbon::parse('2026-06-01 00:00:00', 'Asia/Riyadh'));
            $this->assertSame(40, RoomRank::value($id));
        } finally {
            date_default_timezone_set($previous);
        }
    }

    public function test_the_gifts_event_is_wired_to_the_counter_and_a_credit_inside_a_transaction_is_not(): void
    {
        $a = $this->user();
        $b = $this->user();
        $id = $this->room($a);
        Carbon::setTestNow('2026-05-10 12:00:00');
        $this->gift($id, $a->id, $b->id, 50, '2026-05-10 11:00:00');
        RoomRank::rebuild($id, 50.0);
        $audio = RoomGiftContext::KIND_AUDIO;

        // the credit the send makes INSIDE its transaction (before the rows are written, before the commit) does not count: a rollback or a retry
        // of that transaction would leave the number wrong
        event(new GiftCredited($audio, $id, 700));
        $this->assertSame(50, RoomRank::value($id));

        // the event the send dispatches after the commit does, through the listener the provider registers
        event(new GiftSent($audio, $id, $a->id, [$b->id], 1, 1, 20, (string) Str::uuid()));
        $this->assertSame(70, RoomRank::value($id));

        // a place that is not a room is not the rooms' business
        event(new GiftSent(RoomGiftContext::KIND_LIVE, $id, $a->id, [$b->id], 1, 1, 20, (string) Str::uuid()));
        $this->assertSame(70, RoomRank::value($id));

        // several receivers: what the rows carry is the price per receiver times the receivers
        event(new GiftSent($audio, $id, $a->id, [$b->id, $a->id, 9], 1, 1, 10, (string) Str::uuid()));
        $this->assertSame(100, RoomRank::value($id));
    }

    public function test_only_a_lucky_gift_tells_the_room_its_new_rank_and_a_normal_send_does_not(): void
    {
        $a = $this->user();
        $b = $this->user();
        $id = $this->room($a);
        Carbon::setTestNow('2026-05-10 12:00:00');
        RoomRank::rebuild($id, 0.0);
        Queue::fake();
        $audio = RoomGiftContext::KIND_AUDIO;

        // a normal send ships the figure in its own gift frame: its batch key is a uuid
        event(new GiftSent($audio, $id, $a->id, [$b->id], 1, 1, 20, (string) Str::uuid()));
        Queue::assertNotPushed(PushStreamDataJob::class);

        // a lucky gift is booked after the fact, under the round's own key: nothing else carries its effect, so the room is told
        event(new GiftSent($audio, $id, $a->id, [$b->id], 1, 1, 20, 'round:55'));
        Queue::assertPushed(PushStreamDataJob::class, 1);
        $this->assertSame(40, RoomRank::value($id));
    }

    public function test_the_gift_frame_and_the_card_read_the_same_figure(): void
    {
        $a = $this->user();
        $id = $this->room($a);
        Carbon::setTestNow('2026-05-13 12:00:00');
        RoomRank::rebuild($id, 1500.0);

        $room = \Modules\VoiceRooms\Entities\Room::find($id);
        $this->assertSame(numToString(1500), $room->session_string);

        $port = app(\Modules\VoiceRooms\Services\EloquentGiftRooms::class);
        $giftRoom = $port->find(null, $id);
        $this->assertSame(1500, $giftRoom->lifetimeDiamonds);

        RoomRank::applySent('card-1', $id, 500);
        $port->refreshLifetime($giftRoom);
        $this->assertSame(2000, $giftRoom->lifetimeDiamonds);
    }

    public function test_the_sheet_is_for_the_people_the_room_lets_in(): void
    {
        $owner = $this->user();
        $stranger = $this->user();
        $inside = $this->user();
        $admin = $this->user();
        $banned = $this->user();
        $id = $this->room($owner);
        DB::table('rooms')->where('id', $id)->update(['room_pass' => 'secret', 'room_admin' => (string) $admin->id]);
        DB::table('room_visitors')->insert(['room_id' => $id, 'user_id' => $inside->id, 'created_at' => now(), 'updated_at' => now()]);
        app(\Modules\VoiceRooms\Repositories\RoomBlacklistRepository::class)->addBan($id, $banned->id, $owner->id);
        Cache::flush();

        $get = function (User $who) use ($id) {
            // one app instance serves every call of the test: the guard remembers the person of the call before
            $this->app['auth']->forgetGuards();

            return $this->withHeader('Authorization', 'Bearer ' . $who->createToken('sheet')->plainTextToken)
                ->postJson('/api/ranking/one-room', ['roomId' => $id, 'class' => 2, 'type' => 3]);
        };

        $expect = function (User $who, int $status, string $label) use ($get): void {
            $answer = $get($who);
            $this->assertSame($status, $answer->status(), $label . ': ' . $answer->getContent());
        };
        $expect($stranger, 403, 'a stranger at a locked room');
        $expect($banned, 403, 'a person the room blacklisted');
        $expect($owner, 200, 'the owner');
        $expect($inside, 200, 'a person already inside');
        $expect($admin, 200, 'an admin of the room');

        // the same room unlocked is open to the stranger
        DB::table('rooms')->where('id', $id)->update(['room_pass' => null]);
        $expect($stranger, 200, 'a stranger at the same room unlocked');
    }

    public function test_the_special_message_banner_carries_the_room_rank_not_the_ladder_counter(): void
    {
        $owner = $this->user();
        $id = $this->room($owner);
        Carbon::setTestNow('2026-05-10 12:00:00');
        DB::table('rooms')->where('id', $id)->update(['target_lifetime_diamonds' => 777]);
        RoomRank::rebuild($id, 1234.0);
        DB::table('configs')->updateOrInsert(['name' => 'special_message_coin'], ['value' => '0']);
        Cache::flush();
        RoomRank::rebuild($id, 1234.0);
        Queue::fake();

        try {
            (new \Modules\SpecialMessage\Http\Services\SpecialMessageService())->send($owner, ['room_id' => $id, 'message' => 'hello']);
        } finally {
            DB::table('configs')->where('name', 'special_message_coin')->delete();
        }

        $frame = null;
        foreach (Queue::pushedJobs()[\Modules\VoiceRooms\Jobs\SendRoomDataJob::class] ?? [] as $pushed) {
            $property = new \ReflectionProperty($pushed['job'], 'jsonFrames');
            $frame = json_decode($property->getValue($pushed['job'])[0], true);
        }
        $this->assertNotNull($frame, 'the banner reached the room');
        $this->assertSame(1234.0, (float) $frame['messageContent']['room']['gift_price']);
    }

    public function test_the_sheets_monthly_tab_is_the_rank_and_it_puts_a_drifted_counter_right(): void
    {
        $a = $this->user();
        $b = $this->user();
        $id = $this->room($a);
        Carbon::setTestNow('2026-05-10 12:00:00');
        $this->gift($id, $a->id, $b->id, 60, '2026-05-02 10:00:00');
        $this->gift($id, $b->id, $a->id, 25, '2026-05-09 10:00:00');
        RoomRank::rebuild($id, 9999); // a counter that ran ahead of the ledger

        $sheet = app(RoomRankBoard::class)->build($a, $id, 2, 3);

        $rows = array_merge($sheet['top'], $sheet['other']);
        $sum = array_sum(array_map(fn ($r) => $r['rank'] > 0 && isset($r['score']) ? $r['score'] : 0, $rows));
        $this->assertSame(60, $sum, 'the reader sees his own score on his own row');
        $this->assertSame(85, RoomRank::value($id), 'the monthly tab rewrote the counter from the ledger sum, which is what Room Rank shows');
    }

    public function test_the_three_periods_and_the_two_classes(): void
    {
        $a = $this->user();
        $b = $this->user();
        $c = $this->user();
        $id = $this->room($a);
        Carbon::setTestNow('2026-05-13 12:00:00'); // a Wednesday: the week started on Monday the 11th
        $this->gift($id, $a->id, $b->id, 10, '2026-05-13 08:00:00');  // today
        $this->gift($id, $c->id, $b->id, 20, '2026-05-11 08:00:00');  // this week
        $this->gift($id, $c->id, $a->id, 50, '2026-05-03 08:00:00');  // this month

        $board = app(RoomRankBoard::class);
        $ids = fn (array $s): array => array_values(array_filter(array_map(fn ($r) => $r['user_id'], array_merge($s['top'], $s['other']))));

        $this->assertSame([$a->id], $ids($board->build($b, $id, 2, 1)), 'coins sent today');
        $this->assertSame([$c->id, $a->id], $ids($board->build($b, $id, 2, 2)), 'coins sent this week: 20 then 10');
        $this->assertSame([$c->id, $a->id], $ids($board->build($b, $id, 2, 3)), 'coins sent this month: 70 then 10');
        $this->assertSame([$b->id], $ids($board->build($b, $id, 1, 1)), 'who was given today');
        $this->assertSame([$a->id, $b->id], $ids($board->build($b, $id, 1, 3)), 'who was given this month: a 50, then b 30');
    }

    public function test_a_row_carries_the_medals_the_achievement_feature_answers(): void
    {
        $a = $this->user();
        $b = $this->user();
        $id = $this->room($a);
        Carbon::setTestNow('2026-05-13 12:00:00');
        $this->gift($id, $a->id, $b->id, 10, '2026-05-13 08:00:00');
        // the feature's own answer for a person: its medals, as the feature draws them
        \App\Support\UserPayload::register('user_achievement_levels', 'achievement', fn ($u) => [
            ['id' => 1, 'image' => 'medal-' . $u->id . '.png', 'description' => 'Star', 'type' => 1],
            ['id' => 2, 'image' => '', 'description' => 'a medal with no picture', 'type' => 1],
        ]);

        $sheet = app(RoomRankBoard::class)->build($b, $id, 2, 1);

        $this->assertSame([['image' => 'medal-' . $a->id . '.png', 'title' => 'Star', 'created_at' => null]], $sheet['top'][0]['achievement_images']);
    }

    public function test_the_sheet_answers_the_old_uri_and_reads_the_room_id_and_the_class(): void
    {
        $a = $this->user();
        $b = $this->user();
        $id = $this->room($a);
        Carbon::setTestNow('2026-05-13 12:00:00');
        $this->gift($id, $a->id, $b->id, 10, '2026-05-13 08:00:00');
        $this->gift($id, $b->id, $a->id, 90, '2026-05-13 09:00:00');

        $token = $a->createToken('rank-test')->plainTextToken;
        $post = fn (array $body) => $this->withHeader('Authorization', 'Bearer ' . $token)->postJson('/api/ranking/one-room', $body);

        $coins = $post(['roomId' => $id, 'class' => '2', 'type' => '1']);
        $coins->assertOk();
        $this->assertSame($b->id, $coins->json('data.top.0.user_id'), 'class 2 is coins: the one who sent most');

        $diamonds = $post(['roomId' => $id, 'class' => '1', 'type' => '1']);
        $this->assertSame($a->id, $diamonds->json('data.top.0.user_id'), 'class 1 is diamonds: the one who was given most');

        $post(['roomId' => 0, 'class' => 1, 'type' => 1])->assertStatus(422);
        $post(['roomId' => $id, 'class' => 3, 'type' => 1])->assertStatus(422);
        $post(['roomId' => $id, 'class' => 1, 'type' => 4])->assertStatus(422);
    }

    public function test_the_sheet_reads_a_constant_number_of_queries_whatever_the_board_holds(): void
    {
        $owner = $this->user();
        $id = $this->room($owner);
        Carbon::setTestNow('2026-05-13 12:00:00');
        $senders = [];
        for ($i = 0; $i < 12; $i++) {
            $senders[] = $this->user();
            $this->gift($id, $senders[$i]->id, $owner->id, 10 + $i, '2026-05-13 08:00:00');
        }

        // the ledger and the users are read once for the whole board, whatever its size (the decorations of a row, the frame and the
        // vip, are the other features' own answers and are not counted here: the store's worn-icon read, which reads users itself, is
        // stood in for by an empty answer, and its call is counted on its own)
        $calls = new \ReflectionProperty(\App\Support\FeatureCalls::class, 'calls');
        $original = $calls->getValue()['mall.vip_icons_media'] ?? null;
        $asked = [];
        \App\Support\FeatureCalls::register('mall.vip_icons_media', 'mall', function (array $ids) use (&$asked): array {
            $asked[] = $ids;

            return [];
        });
        $this->beforeApplicationDestroyed(function () use ($calls, $original) {
            $all = $calls->getValue();
            $original !== null ? $all['mall.vip_icons_media'] = $original : $all = array_diff_key($all, ['mall.vip_icons_media' => 1]);
            $calls->setValue(null, $all);
        });
        $count = function (int $rows, string $pattern) use ($id, $owner): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            app(RoomRankBoard::class)->build($owner, $id, 2, 1, $rows);

            return count(array_filter(DB::getQueryLog(), fn ($q) => preg_match($pattern, $q['query']) === 1));
        };

        $ledger = '/from `gift_logs`/';
        $hydrate = '/from `users` where (`users`\.)?`id` in/';
        $this->assertSame($count(3, $ledger), $count(12, $ledger), 'one ledger read per board, not one per row');
        $this->assertSame(1, $count(12, $hydrate), 'the people of the board are read once, by id, whatever its size');
        $this->assertGreaterThan(0, $count(12, $ledger));
        $asked = [];
        $count(12, $ledger);
        $this->assertCount(1, $asked, 'the worn icons of the whole board are one call to the store, not one per row');
    }

    public function test_a_gift_that_lands_between_the_ledger_read_and_the_zero_write_is_not_covered_by_the_zero(): void
    {
        $id = $this->room($this->user());
        $fired = false;
        DB::listen(function ($q) use (&$fired, $id) {
            if (! $fired && str_contains($q->sql, 'from `rooms`') && str_contains($q->sql, 'room_status')) {
                $fired = true;
                $this->gift($id, 1, 2, 500, now()->toDateTimeString());
                RoomRank::applySent('zero-race', $id, 500);
            }
        });

        RoomRank::reconcile();

        $this->assertTrue($fired, 'the open rooms read was seen, the gift came in after the ledger read');
        $this->assertSame(500, RoomRank::value($id), 'the zero is written only where there is no line, so it did not cover the gift');
    }

    public function test_a_closed_room_is_not_written_a_zero_and_an_open_one_is(): void
    {
        $owner = $this->user();
        $open = $this->room($owner);
        $closed = $this->room($owner);
        DB::table('rooms')->where('id', $closed)->update(['room_status' => 2]);
        Cache::flush();
        $key = fn (int $id) => 'voice_rooms:room_rank:' . $id . ':' . now()->format('Ym');

        RoomRank::reconcile();

        $this->assertTrue(Cache::has($key($open)), 'an open room with no gift has its zero line');
        $this->assertFalse(Cache::has($key($closed)), 'a closed room is not written');
    }
}
