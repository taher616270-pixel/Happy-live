<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Entities\Room;
use Tests\TestCase;

/**
 * Owner, 2026-11-27 (V-One «Global» button): `room-countries?with_rooms=1` answers only the countries that have an open room,
 * each with its count, biggest first; without the flag the old answer stays exactly as it was.
 */
class RoomCountriesWithRoomsTest extends TestCase
{
    use DatabaseTransactions;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    private function country(int $status = 1): int
    {
        return (int) DB::table('countries')->insertGetId([
            'name' => 'RC-' . uniqid(),
            'e_name' => 'rc' . uniqid(),
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function room(int $countryId, array $over = []): Room
    {
        $owner = User::factory()->create(['country_id' => $countryId]);

        return Room::create(array_merge([
            'uid' => $owner->id,
            'numid' => 940000 + (++$this->seq) + random_int(0, 40000) * 10,
            'room_name' => 'RC Room ' . $this->seq,
            'type' => 'audio',
            'room_status' => 1,
            'room_pass' => '',
            'pin' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], $over));
    }

    private function ask(string $query, string $lang = 'ar'): array
    {
        Sanctum::actingAs(User::factory()->create());

        return $this->withHeader('X-localization', $lang)->getJson('/api/room-countries' . $query)->assertOk()->json('data');
    }

    /** @param list<int> $mine */
    private function mine(array $rows, array $mine): array
    {
        return array_values(array_filter($rows, fn ($r) => in_array((int) $r['id'], $mine, true)));
    }

    public function test_only_countries_with_an_open_room_come_back_with_their_count_biggest_first(): void
    {
        $two = $this->country();
        $three = $this->country();
        $none = $this->country();
        $closedOnly = $this->country();
        $this->room($two);
        $this->room($two);
        $this->room($three);
        $this->room($three);
        $this->room($three);
        $this->room($closedOnly, ['room_status' => 2]);
        $orphan = $this->room($closedOnly);
        DB::table('users')->where('id', $orphan->uid)->delete();

        $rows = $this->mine($this->ask('?with_rooms=1'), [$two, $three, $none, $closedOnly]);

        $this->assertSame([$three, $two], array_map(fn ($r) => (int) $r['id'], $rows), 'only the countries with open rooms, the bigger one first');
        $this->assertSame([3, 2], array_map(fn ($r) => $r['rooms_count'], $rows));
        $this->assertSame([$three, $two], array_map(fn ($r) => $r['country_id'], $rows));
    }

    public function test_a_country_whose_only_room_owner_is_soft_deleted_is_not_offered(): void
    {
        $gone = $this->country();
        $kept = $this->country();
        $room = $this->room($gone);
        $this->room($kept);
        DB::table('users')->where('id', $room->uid)->update(['deleted_at' => now()]);

        $this->assertNotNull(DB::table('users')->where('id', $room->uid)->value('deleted_at'), 'a soft delete, the row stays');
        $this->assertSame([$kept], array_map(fn ($r) => (int) $r['id'], $this->mine($this->ask('?with_rooms=1'), [$gone, $kept])));
    }

    public function test_without_the_flag_the_answer_is_the_old_one(): void
    {
        $empty = $this->country();
        $busy = $this->country();
        $this->room($busy);

        $rows = $this->mine($this->ask(''), [$empty, $busy]);

        $this->assertCount(2, $rows, 'the country without a room is still offered');
        foreach ($rows as $row) {
            $this->assertSame(['id', 'name', 'flag'], array_keys($row));
        }
    }

    public function test_a_disabled_country_is_not_offered_even_with_rooms(): void
    {
        $off = $this->country(0);
        $this->room($off);

        $this->assertSame([], $this->mine($this->ask('?with_rooms=1'), [$off]));
    }

    public function test_the_count_costs_the_same_statements_for_one_country_as_for_five(): void
    {
        $a = $this->country();
        $this->room($a);
        $this->ask('?with_rooms=1');
        Cache::flush();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->ask('?with_rooms=1');
        $one = self::countryStatements(DB::getQueryLog());

        for ($i = 0; $i < 4; $i++) {
            $this->room($this->country());
        }
        Cache::flush();
        DB::flushQueryLog();
        $this->ask('?with_rooms=1');
        $five = self::countryStatements(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertNotEmpty($one);
        $this->assertSame($one, $five, 'no query per country');
    }

    /** a row of an excluded region (App\Support\Regions\ExcludedRegions), as an old database may still hold one */
    private function excludedRegion(): int
    {
        $iso = \App\Support\Regions\ExcludedRegions::isos()[0];
        $id = DB::table('countries')->where('iso', $iso)->value('id');

        return (int) ($id ?: DB::table('countries')->insertGetId([
            'name' => 'RC-X', 'e_name' => 'rcx', 'iso' => $iso, 'iso3' => \App\Support\Regions\ExcludedRegions::iso3s()[0], 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    public function test_an_excluded_region_is_never_offered_even_with_open_rooms_and_even_without_the_flag(): void
    {
        $il = $this->excludedRegion();
        DB::table('countries')->where('id', $il)->update(['status' => 1]);
        $ok = $this->country();
        $this->room($il);
        $this->room($il);
        $this->room($ok);

        $this->assertSame([$ok], array_map(fn ($r) => (int) $r['id'], $this->mine($this->ask('?with_rooms=1'), [$il, $ok])));
        Cache::flush();
        $this->assertSame([$ok], array_map(fn ($r) => (int) $r['id'], $this->mine($this->ask(''), [$il, $ok])), 'the old list drops it too');
    }

    public function test_each_row_carries_iso_name_flag_and_active_rooms_and_the_name_follows_the_reader_language(): void
    {
        $id = $this->country();
        DB::table('countries')->where('id', $id)->update(['name' => 'دولة اختبار', 'e_name' => 'Test land', 'iso' => 'ZQ', 'flag' => 'f.png']);
        $this->room($id);
        $this->room($id);

        $row = $this->mine($this->ask('?with_rooms=1'), [$id])[0];

        $this->assertSame('ZQ', $row['iso']);
        $this->assertSame('دولة اختبار', $row['name']);
        $this->assertSame('Test land', $this->mine($this->ask('?with_rooms=1', 'en'), [$id])[0]['name'], 'the reader language decides the name');
        $this->assertSame(2, $row['active_rooms']);
        $this->assertArrayHasKey('flag', $row);
    }

    public function test_the_counts_are_kept_for_thirty_seconds_in_one_cache_entry(): void
    {
        $id = $this->country();
        $this->room($id);
        $this->ask('?with_rooms=1');
        $this->room($id);

        $this->assertSame(1, $this->mine($this->ask('?with_rooms=1'), [$id])[0]['active_rooms'], 'the second room is not seen until the entry expires');
        $this->travel(31)->seconds();
        $this->assertSame(2, $this->mine($this->ask('?with_rooms=1'), [$id])[0]['active_rooms']);
    }

    /** the statements that read countries or count rooms: the VIP hidden-owner lookup and the viewer bookkeeping are not this list's */
    private static function countryStatements(array $log): int
    {
        return count(array_filter($log, fn ($q) => str_contains($q['query'], 'from `countries`') || str_contains($q['query'], 'from `rooms`')));
    }
}
