<?php

namespace Modules\VoiceRooms\Tests\Feature;

use Modules\VoiceRooms\Contracts\RoomBoxPresence;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Modules\VoiceRooms\Support\NullPorts\NullRoomBoxPresence;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Services\EloquentRoomBoxPresence;
use Tests\TestCase;

/**
 * The rooms ask the RoomBoxPresence port, they never name the lucky box: with the feature (installed, the rooms' own provider binds the real port over box_uses.venue_id) the room list flags the rooms that hold a
 * box the viewer has not picked from; without it (the Null port) the same endpoints answer 200 with the same keys and no box.
 */
class RoomHostsBoxesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['rooms.shared_cache_enabled' => false]);
    }

    private function room(User $owner, int $numid): Room
    {
        return Room::create([
            'uid' => $owner->id, 'type' => 'audio', 'numid' => $numid, 'room_name' => 'QA box room ' . $numid, 'room_status' => 1, 'room_pass' => '',
            'pin' => 1, 'target_lifetime_diamonds' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function box(Room $room, User $sender, array $over = []): int
    {
        return (int) DB::table('box_uses')->insertGetId($over + [
            'user_id' => $sender->id, 'venue_id' => $room->id, 'venue_uid' => $room->uid, 'coins' => 100, 'users_num' => 3, 'used_num' => 0,
            'not_used_num' => 3, 'used_coins' => 0, 'unused_coins' => 100, 'type' => 0, 'is_closed' => 0,
            'start_at' => time() - 5, 'end_at' => time() + 3600, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** the feature's provider registers Room::boxUse for the whole process; a server without the feature has no such relation */
    private function withoutTheBoxUseRelation(): void
    {
        $prop = new \ReflectionProperty(\Illuminate\Database\Eloquent\Model::class, 'relationResolvers');
        $all = $prop->getValue();
        $saved = $all[Room::class] ?? null;
        unset($all[Room::class]['boxUse']);
        $prop->setValue(null, $all);
        $this->beforeApplicationDestroyed(function () use ($prop, $saved) {
            $now = $prop->getValue();
            $now[Room::class] = $saved ?? [];
            $prop->setValue(null, $now);
        });
        $this->assertFalse(method_exists(Room::class, 'boxUse') || isset($prop->getValue()[Room::class]['boxUse']), 'the relation is gone for this test');
    }
    private function listRow(User $viewer, Room $room): array
    {
        Sanctum::actingAs($viewer);
        $response = $this->getJson('/api/rooms')->assertOk();
        $row = collect($response->json('data'))->firstWhere('id', $room->id);
        $this->assertNotNull($row, 'the seeded room did not come back in the list');

        return $row;
    }

    public function test_with_the_feature_the_list_flags_a_room_that_holds_a_box_the_viewer_has_not_picked(): void
    {
        // the shared list is the production path: the cached payload is overlaid per viewer through the port
        config(['rooms.shared_cache_enabled' => true]);
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $room = $this->room($owner, 929101);
        $other = $this->room(User::factory()->create(), 929102);
        $id = $this->box($room, $owner);

        $row = $this->listRow($viewer, $room);
        $this->assertTrue($row['is_lucky_box']);
        $this->assertFalse($this->listRow($viewer, $other)['is_lucky_box'], 'a room without a box is not flagged');

        DB::table('user_box_gifts')->insert(['box_uses_id' => $id, 'user_id' => $viewer->id, 'coins' => 10, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertFalse($this->listRow($viewer, $room)['is_lucky_box'], 'a viewer who picked from it no longer sees it flagged');
    }

    public function test_have_luck_box_is_true_only_for_a_room_with_a_working_box(): void
    {
        $viewer = User::factory()->create();
        $withBox = $this->room(User::factory()->create(), 929103);
        $empty = $this->room(User::factory()->create(), 929107);
        $closed = $this->room(User::factory()->create(), 929108);
        $expired = $this->room(User::factory()->create(), 929109);
        $this->box($withBox, $viewer);
        $this->box($closed, $viewer, ['is_closed' => 1]);
        $this->box($expired, $viewer, ['end_at' => time() - 60]);

        $this->assertTrue($this->listRow($viewer, $withBox)['have_luck_box']);
        $this->assertFalse($this->listRow($viewer, $empty)['have_luck_box'], 'a room without any box (it used to say true for every room)');
        $this->assertFalse($this->listRow($viewer, $closed)['have_luck_box'], 'a closed box is not a working box');
        $this->assertFalse($this->listRow($viewer, $expired)['have_luck_box'], 'a box past its end is not a working box');
    }

    public function test_is_lucky_box_is_right_on_the_per_user_list_too(): void
    {
        // the list that is not the shared one (shared cache off): the column was thrown away by the select() that came after it
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $room = $this->room($owner, 929110);
        $other = $this->room(User::factory()->create(), 929111);
        $id = $this->box($room, $owner);

        $this->assertTrue($this->listRow($viewer, $room)['is_lucky_box']);
        $this->assertFalse($this->listRow($viewer, $other)['is_lucky_box']);

        Cache::flush();
        DB::table('user_box_gifts')->insert(['box_uses_id' => $id, 'user_id' => $viewer->id, 'coins' => 10, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertFalse($this->listRow($viewer, $room)['is_lucky_box'], 'a viewer who picked from it no longer sees it flagged');
    }
    public function test_the_shared_list_and_the_per_user_list_agree_on_is_lucky_box(): void
    {
        // a room with a working box this viewer has not picked, a room with none, and a room whose box the viewer picked
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $withBox = $this->room($owner, 929120);
        $without = $this->room(User::factory()->create(), 929121);
        $picked = $this->room(User::factory()->create(), 929122);
        $this->box($withBox, $owner);
        $pickedBox = $this->box($picked, $owner);
        DB::table('user_box_gifts')->insert(['box_uses_id' => $pickedBox, 'user_id' => $viewer->id, 'coins' => 10, 'created_at' => now(), 'updated_at' => now()]);

        $flags = function (bool $shared) use ($viewer, $withBox, $without, $picked): array {
            config(['rooms.shared_cache_enabled' => $shared]);
            Cache::flush();

            return [
                'with' => $this->listRow($viewer, $withBox)['is_lucky_box'],
                'without' => $this->listRow($viewer, $without)['is_lucky_box'],
                'picked' => $this->listRow($viewer, $picked)['is_lucky_box'],
            ];
        };

        $shared = $flags(true);
        $perUser = $flags(false);

        $this->assertSame(['with' => true, 'without' => false, 'picked' => false], $shared);
        $this->assertSame($shared, $perUser, 'the two lists must not disagree about a room (the per-user one used to lose the column)');
    }
    public function test_the_extra_data_of_a_room_lists_the_boxes_of_that_room_not_of_the_room_whose_id_is_the_owners_id(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $room = $this->room($owner, 929130);
        $this->assertNotSame($owner->id, $room->id, 'the fixture needs a room id that is not its owner id');
        $mine = $this->box($room, $owner);
        // a box in whatever room carries the OWNER's id as its room id: the old code asked for this one
        $decoyRoom = Room::create([
            'id' => $owner->id, 'uid' => User::factory()->create()->id, 'type' => 'audio', 'numid' => 929131, 'room_name' => 'decoy', 'room_status' => 1,
            'room_pass' => '', 'pin' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $decoy = $this->box($decoyRoom, $viewer);

        Sanctum::actingAs($viewer);
        $boxes = collect($this->getJson('/api/rooms/' . $owner->id . '/extra-data')->assertOk()->json('data.boxes'))->pluck('id')->all();

        $this->assertContains($mine, $boxes, 'the room of this owner shows its box');
        $this->assertNotContains($decoy, $boxes, 'a box of the room that has the owner id as ITS id is not this room\'s');
    }
    public function test_without_the_feature_the_same_list_answers_with_the_same_keys_and_no_box(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $room = $this->room($owner, 929104);
        $this->box($room, $owner);
        $this->app->bind(RoomBoxPresence::class, NullRoomBoxPresence::class);
        $this->withoutTheBoxUseRelation();

        $row = $this->listRow($viewer, $room);

        $this->assertFalse($row['is_lucky_box']);
        $this->assertFalse($row['have_luck_box']);
    }

    public function test_the_port_reads(): void
    {
        $owner = User::factory()->create();
        $picker = User::factory()->create();
        $room = $this->room($owner, 929105);
        $empty = $this->room(User::factory()->create(), 929106);
        $id = $this->box($room, $owner);
        $this->box($room, $owner, ['is_closed' => 1, 'not_used_num' => 0]);
        $port = new EloquentRoomBoxPresence();

        $this->assertSame([$room->id], $port->roomsWithBoxFor([$room->id, $empty->id], $picker->id));
        $this->assertCount(1, $port->boxes($room->id, $picker->id));

        DB::table('user_box_gifts')->insert(['box_uses_id' => $id, 'user_id' => $picker->id, 'coins' => 10, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame([], $port->roomsWithBoxFor([$room->id], $picker->id));
        $this->assertCount(0, $port->boxes($room->id, $picker->id));

        $this->assertSame(['boxUse'], $port->eager());
        $this->assertSame(['boxUse:id,venue_id,is_closed,not_used_num,end_at'], $port->eager(RoomBoxPresence::FLAG));
        $this->assertSame([], (new NullRoomBoxPresence())->eager());
        $this->assertSame([], (new NullRoomBoxPresence())->roomsWithBoxFor([$room->id], $picker->id));
    }

    // ---- the rooms answer the lucky box's place calls ----

    public function test_the_rooms_answer_the_six_place_calls_of_the_box(): void
    {
        \Modules\VoiceRooms\Services\RoomBoxVenues::register();

        foreach (['find', 'members', 'card', 'frame', 'cards', 'owned_in', 'is_public'] as $name) {
            $this->assertTrue(\App\Support\FeatureCalls::has('box_venue.' . $name), "box_venue.{$name} is not answered");
        }
    }

    public function test_find_returns_the_room_and_members_are_the_people_inside_it(): void
    {
        \Modules\VoiceRooms\Services\RoomBoxVenues::register();
        $owner = User::factory()->create();
        $inside = User::factory()->create();
        $outside = User::factory()->create();
        $room = $this->room($owner, 929140);
        DB::table('room_visitors')->insert(['room_id' => $room->id, 'user_id' => $inside->id, 'created_at' => now(), 'updated_at' => now()]);

        $found = \App\Support\FeatureCalls::call('box_venue.find', null, null, $room->id);
        $this->assertSame($room->id, (int) $found->id);
        $this->assertSame($owner->id, (int) $found->uid);
        $this->assertNull(\App\Support\FeatureCalls::call('box_venue.find', 'none', null, 987654321));

        $members = \App\Support\FeatureCalls::call('box_venue.members', [], $room->id);
        $this->assertContains($inside->id, $members);
        $this->assertNotContains($outside->id, $members);
    }

    public function test_a_room_is_public_for_the_banner_only_with_no_password_and_when_not_hidden(): void
    {
        \Modules\VoiceRooms\Services\RoomBoxVenues::register();
        $open = $this->room(User::factory()->create(), 929150);
        $locked = $this->room(User::factory()->create(), 929151);
        DB::table('rooms')->where('id', $locked->id)->update(['room_pass' => 'secret']);

        $this->assertTrue(\App\Support\FeatureCalls::call('box_venue.is_public', false, $open->id));
        $this->assertFalse(\App\Support\FeatureCalls::call('box_venue.is_public', true, $locked->id), 'a room with a password is not public');
        $this->assertFalse(\App\Support\FeatureCalls::call('box_venue.is_public', true, 987654321), 'a room that does not exist is not public');
    }
}
