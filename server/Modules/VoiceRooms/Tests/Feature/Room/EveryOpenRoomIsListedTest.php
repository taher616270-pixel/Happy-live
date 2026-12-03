<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Gifts\Support\RoomRank;
use Tests\TestCase;

/**
 * Owner, 2026-11-13: a voice room is listed in Most Popular even when nobody is in it (a live stream is the one that disappears
 * when empty). The old `make_rooms_top` setting decided it: off (the default) hid every room without a visitor, so the list the
 * owner opened on the test server read "no rooms" with his own room in the database. The setting is gone; this holds the rule.
 */
class EveryOpenRoomIsListedTest extends TestCase
{
    use DatabaseTransactions;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['rooms.shared_cache_enabled' => false]);
    }

    private function room(array $over = []): Room
    {
        $owner = $over['_owner'] ?? User::factory()->create();
        unset($over['_owner']);

        return Room::create(array_merge([
            'uid' => $owner->id,
            'numid' => 930000 + (++$this->seq) + random_int(0, 40000) * 10,
            'room_name' => 'QA Listed ' . $this->seq,
            'type' => 'audio',
            'room_status' => 1,
            'room_pass' => '',
            'pin' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], $over));
    }

    /** @return list<int> the room ids of every page of the list, in the order the app reads them */
    private function listed(): array
    {
        Sanctum::actingAs(User::factory()->create());
        $ids = [];
        for ($page = 1; $page <= 30; $page++) {
            $json = $this->getJson('/api/rooms?page=' . $page)->assertOk()->json();
            foreach ($json['data'] ?? [] as $row) {
                $ids[] = (int) $row['id'];
            }
            if (count($json['data'] ?? []) < 10) {
                break;
            }
        }

        return $ids;
    }

    private function setSwitch(?string $value): void
    {
        DB::table('settings')->where('key', 'make_rooms_top')->delete();
        if ($value !== null) {
            DB::table('settings')->insert(['key' => 'make_rooms_top', 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }
        Cache::flush();
    }

    public function test_an_empty_open_room_is_listed_whatever_the_old_setting_says(): void
    {
        $empty = $this->room();

        foreach ([null, '0', '1'] as $old) {
            $this->setSwitch($old);
            $this->assertContains($empty->id, $this->listed(), 'the empty room is listed with the old setting at ' . var_export($old, true));
        }
    }

    public function test_rooms_with_people_come_before_the_empty_ones(): void
    {
        $empty = $this->room();
        $busy = $this->room();
        $visitor = User::factory()->create();
        DB::table('room_visitors')->insert(['user_id' => $visitor->id, 'room_id' => $busy->id, 'created_at' => now(), 'updated_at' => now()]);

        $ids = $this->listed();
        $this->assertContains($empty->id, $ids);
        $this->assertLessThan(array_search($empty->id, $ids, true), array_search($busy->id, $ids, true), 'the room with a person is above the empty one');
    }

    private function visit(Room $room): void
    {
        DB::table('room_visitors')->insert(['user_id' => User::factory()->create()->id, 'room_id' => $room->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_a_busy_room_older_than_an_empty_one_still_comes_first(): void
    {
        $busy = $this->room(['created_at' => now()->subDays(5), 'updated_at' => now()->subDays(5)]);
        $this->visit($busy);
        $empty = $this->room();

        $ids = $this->listed();
        $this->assertLessThan(array_search($empty->id, $ids, true), array_search($busy->id, $ids, true), 'people decide the order, not the age of the room');
    }

    public function test_a_pinned_empty_room_comes_before_a_busy_one(): void
    {
        $busy = $this->room();
        $this->visit($busy);
        $pinned = $this->room(['pin' => 1]);

        $ids = $this->listed();
        $this->assertLessThan(array_search($busy->id, $ids, true), array_search($pinned->id, $ids, true), 'pin is above the visitors count');
    }

    public function test_a_top_room_that_is_empty_comes_before_a_busy_one_that_is_not(): void
    {
        $busy = $this->room();
        $this->visit($busy);
        $top = $this->room();
        DB::table('rooms')->where('id', $top->id)->update(['is_top' => 1]);

        $ids = $this->listed();
        $this->assertLessThan(array_search($busy->id, $ids, true), array_search($top->id, $ids, true), 'is_top is above the visitors count');
    }

    public function test_only_a_permanent_ban_hides_a_room_from_the_banned_viewer_a_timed_one_does_not(): void
    {
        $viewer = User::factory()->create();
        $permanent = $this->room();
        $timed = $this->room();
        $row = ['user_id' => $viewer->id, 'banned_by' => $permanent->uid, 'banned_at' => now(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()];
        DB::table('room_blacklist')->insert([
            $row + ['room_id' => $permanent->id, 'expires_at' => null, 'duration_seconds' => null],
            $row + ['room_id' => $timed->id, 'expires_at' => now()->addDay(), 'duration_seconds' => 86400],
        ]);
        Sanctum::actingAs($viewer);

        $ids = [];
        for ($page = 1; $page <= 30; $page++) {
            $json = $this->getJson('/api/rooms?page=' . $page)->assertOk()->json();
            $ids = array_merge($ids, array_map(fn ($r) => (int) $r['id'], $json['data'] ?? []));
            if (count($json['data'] ?? []) < 10) {
                break;
            }
        }

        $this->assertNotContains($permanent->id, $ids, 'a permanent ban hides the room');
        $this->assertContains($timed->id, $ids, 'a timed ban keeps the room in the list (he is only refused at the door until it ends)');
    }

    public function test_a_closed_room_and_a_room_whose_owner_is_gone_stay_hidden(): void
    {
        $closed = $this->room(['room_status' => 2]);
        $orphan = $this->room();
        DB::table('users')->where('id', $orphan->uid)->delete();

        $ids = $this->listed();
        $this->assertNotContains($closed->id, $ids);
        $this->assertNotContains($orphan->id, $ids);
    }

    /** the SQL with every IN (...) list and every number made alike: two pages differ in ids, not in the statements they run */
    private static function shapes(array $log): array
    {
        // NOT the rooms': the Vip feature's privilege lookup asks `users_vips` once per room owner shown (two statements per row, a page is at most ten rows);
        // and the app_features switch reads are memoised by slug, not per row (6 against 8 for 4 against 10 rooms); the VIP lookup is reported to its owner, it is the one thing that scales with the page and it did before the empty rooms were listed
        $log = array_values(array_filter($log, fn ($q) => ! str_contains($q['query'], '`users_vips`') && ! str_contains($q['query'], 'from `app_features`')));
        $shapes = array_map(fn ($q) => preg_replace(['/in \([^)]*\)/i', '/\d+/'], ['in (...)', 'N'], $q['query']), $log);
        sort($shapes);

        return $shapes;
    }

    public function test_the_list_runs_the_same_statements_for_a_few_rooms_as_for_a_full_page_of_empty_ones(): void
    {
        $made = [];
        for ($i = 0; $i < 4; $i++) {
            $made[] = $this->room()->id;
        }
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/rooms')->assertOk(); // the viewer's own first-request bookkeeping (ips, activity day) is not the list's
        Cache::flush();
        // the room rank counter is cold after a flush (and on the first request of a month): the reconcile writes every open room, with no gift as zero
        $warm = fn () => RoomRank::reconcile();
        $warm();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $res = $this->getJson('/api/rooms')->assertOk();
        $few = self::shapes(DB::getQueryLog());
        $fewRows = count($res->json('data'));

        for ($i = 0; $i < 12; $i++) {
            $made[] = $this->room()->id;
        }
        Cache::flush();
        $warm();
        DB::flushQueryLog();
        $res = $this->getJson('/api/rooms')->assertOk();
        $many = self::shapes(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertGreaterThanOrEqual(4, $fewRows);
        $this->assertSame(10, count($res->json('data')), 'a full page of ten came back');
        $manyCount = array_count_values($many);
        $diff = [];
        foreach (array_unique(array_merge(array_keys(array_count_values($few)), array_keys($manyCount))) as $sql) {
            if ((array_count_values($few)[$sql] ?? 0) !== ($manyCount[$sql] ?? 0)) {
                $diff[] = 'few ' . (array_count_values($few)[$sql] ?? 0) . 'x, many ' . ($manyCount[$sql] ?? 0) . "x: {$sql}";
            }
        }
        $this->assertSame([], $diff, 'the statements do not depend on the rows of the page (no query per room)');
        $this->assertSame([], array_values(array_filter($many, fn ($q) => str_contains($q, 'sum(giftPrice)'))), 'no SUM over the gift ledger for a room with no gift once the reconcile has run');
    }

    public function test_the_reconcile_is_scheduled_for_the_first_minute_of_the_month(): void
    {
        $events = array_values(array_filter(
            app(\Illuminate\Console\Scheduling\Schedule::class)->events(),
            fn ($e) => str_contains((string) $e->command, 'voice_rooms:room-rank-reconcile'),
        ));
        $expressions = array_map(fn ($e) => $e->expression, $events);

        $this->assertContains('1 0 1 * *', $expressions, 'at 00:01 on day 1');
    }
}
