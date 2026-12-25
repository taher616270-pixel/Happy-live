<?php

namespace Modules\VoiceRooms\Tests\Feature\Rooms;

use Modules\Profile\PersonalData\Entities\Country;
use App\Models\User;
use App\Support\KnownRelations;
use App\Support\NullRelations\NullRelation;
use App\Support\NullRelations\NullRelations;
use App\Support\UserPayload;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Http\Resources\Api\V1\NowRoomResource;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Clean separation: the base's User and Country name no room class, and the base's user resources ask the voice rooms
 * where a user is (user payload keys now_room / current_room_id) instead of reading a room table or resource themselves.
 *
 * The rooms ON half proves the feature gives the same answers the base used to compute itself; the rooms OFF half (the keys and the
 * relations the feature registers are taken away) proves the base answers its own defaults and a Null relation, with no error.
 */
class BaseAsksTheRoomsWhereAUserIsTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;

    use DatabaseTransactions;

    private function room(User $owner): Room
    {
        return Room::query()->create([
            'uid' => $owner->id,
            'numid' => (string) random_int(1000000, 9999999),
            'room_name' => 'where-' . uniqid(),
            'type' => 'audio',
        ]);
    }

    private function inside(User $user, Room $room): void
    {
        DB::table('users')->where('id', $user->id)->update(['now_room_uid' => $room->id]);
        DB::table('room_visitors')->insert(['user_id' => $user->id, 'room_id' => $room->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_the_models_of_the_base_name_no_room_class(): void
    {
        foreach (['app/Models/User.php', 'Modules/Profile/PersonalData/Entities/Country.php'] as $file) {
            $this->assertStringNotContainsString('VoiceRooms', (string) file_get_contents(base_path($file)), $file);
        }
    }

    public function test_with_the_rooms_on_the_user_and_the_country_have_the_room_relations(): void
    {
        $user = User::factory()->create();

        $this->assertInstanceOf(HasMany::class, $user->rooms());
        $this->assertInstanceOf(HasOne::class, $user->ownerRoom());
        $this->assertInstanceOf(HasOne::class, $user->myroom());
        $this->assertInstanceOf(HasOne::class, $user->room());
        $this->assertInstanceOf(HasOneThrough::class, $user->nowRoomOwner());
        $this->assertSame(Room::class, get_class($user->ownerAudioRoom()->getRelated()));
        $this->assertSame(Room::class, get_class((new Country())->rooms()->getRelated()));
    }

    public function test_the_relations_return_the_users_own_and_current_room(): void
    {
        $owner = User::factory()->create();
        $visitor = User::factory()->create();
        $room = $this->room($owner);
        $this->inside($visitor, $room);

        $this->assertSame($room->id, $owner->ownerRoom->id);
        $this->assertSame($room->id, $owner->ownerAudioRoom->id);
        $this->assertSame([$room->id], $owner->rooms->pluck('id')->all());
        $this->assertSame($room->id, $visitor->fresh()->room->id);
        $this->assertSame($owner->id, $visitor->fresh()->nowRoomOwner->id);
        $this->assertSame(1, $visitor->roomVisitors()->count());
    }

    public function test_every_room_relation_has_its_null_twin_in_the_registry(): void
    {
        $registry = NullRelations::registry();

        foreach (['rooms' => 'many', 'ownerRoom' => 'one', 'myroom' => 'one', 'ownerAudioRoom' => 'one', 'room' => 'one', 'nowRoom' => 'one', 'nowAudioRoom' => 'one', 'nowRoomOwner' => 'one', 'roomVisitors' => 'many'] as $name => $kind) {
            $this->assertSame($kind, $registry[User::class][$name] ?? null, "User::{$name}");
        }
        $this->assertSame('many', $registry[Country::class]['rooms'] ?? null);
    }

    public function test_the_card_a_user_inside_a_room_gets_is_the_rooms_own(): void
    {
        $owner = User::factory()->create();
        $visitor = User::factory()->create();
        $room = $this->room($owner);
        $this->inside($visitor, $room);
        $visitor = User::query()->find($visitor->id);

        $profile = UserPayload::value($visitor, 'now_room', $visitor, []);
        $this->assertInstanceOf(NowRoomResource::class, $profile);
        $this->assertSame($room->id, $profile->toArray(request())['id']);

        $v1 = UserPayload::value($visitor, 'now_room', $visitor, (object) [], ['as' => 'v1']);
        $this->assertIsArray($v1);
        $this->assertSame($room->id, $v1['id']);

        $this->assertSame($room->id, UserPayload::value($visitor, 'current_room_id', $visitor, null));
    }

    public function test_a_stale_now_room_marker_without_a_visitor_row_shows_no_room(): void
    {
        $owner = User::factory()->create();
        $ghost = User::factory()->create();
        $room = $this->room($owner);
        DB::table('users')->where('id', $ghost->id)->update(['now_room_uid' => $room->id]);
        $ghost = User::query()->find($ghost->id);

        $this->assertSame([], (new NowRoomResource($ghost))->toArray(request()));
        $this->assertNull(UserPayload::value($ghost, 'current_room_id', $ghost, 'DEFAULT'));
        $this->assertEquals((object) [], UserPayload::value($ghost, 'now_room', $ghost, 'DEFAULT', ['as' => 'v1']));
    }

    public function test_without_the_rooms_the_base_answers_its_defaults_and_null_relations(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['now_room_uid' => 5]);

        $kept = UserPayload::registered();
        $this->assertSame('rooms', $kept['now_room'] ?? null, 'the rooms register the key: the test would prove nothing otherwise');
        $this->assertSame('rooms', $kept['current_room_id'] ?? null);

        UserPayload::flush();
        try {
            $this->assertSame([], UserPayload::value($user, 'now_room', $user, []));
            $this->assertEquals((object) [], UserPayload::value($user, 'now_room', $user, (object) [], ['as' => 'v1']));
            $this->assertNull(UserPayload::value($user, 'current_room_id', $user, null));
        } finally {
            // the next test boots its own app, whose providers register again
            UserPayload::flush();
        }
    }

    public function test_a_relation_of_a_model_that_is_not_there_keeps_no_nested_relation(): void
    {
        // the rooms' own model knows the room-backgrounds add-on's relation only when that add-on registered it
        $with = KnownRelations::onRelated(User::class, 'room', ['backgroundImage', 'noSuchRelation'], 'room.');
        $expected = (new Room())->isRelation('backgroundImage') ? ['room.backgroundImage'] : [];
        $this->assertSame($expected, $with);

        $this->assertSame([], KnownRelations::onRelated(User::class, 'room', ['noSuchRelation:id,x']));

        // a relation that is only a Null twin reaches the parent model, which knows none of the add-on's relations
        User::resolveRelationUsing('qa_none_room', fn (User $u) => new NullRelation($u, false));
        $this->assertSame([], KnownRelations::onRelated(User::class, 'qa_none_room', ['backgroundImage'], 'x.'));
    }

    public function test_a_screen_that_filters_by_a_room_column_through_a_null_relation_finds_nothing_and_does_not_fail(): void
    {
        $user = User::factory()->create();
        User::resolveRelationUsing('qa_none_rooms', fn (User $u) => new NullRelation($u, false));

        // the closure names the rooms' columns (and a scope the users' builder does not have): the Null relation has no table of its own
        $found = User::query()->whereKey($user->id)
            ->whereHas('qa_none_rooms', fn ($q) => $q->where('type', 'live')->where('is_live', 1)->whereNotIn('id', [1])->withoutProfileAppends())
            ->count();
        $this->assertSame(0, $found);

        $this->assertSame(0, User::query()->whereKey($user->id)->has('qa_none_rooms')->count());
        $this->assertSame(1, User::query()->whereKey($user->id)->doesntHave('qa_none_rooms')->count());
        $this->assertSame(0, (int) User::query()->whereKey($user->id)->withCount('qa_none_rooms')->first()->qa_none_rooms_count);
    }

    #[Group('needs:Achievement')]
    public function test_a_dotted_nested_relation_is_judged_by_its_first_segment_and_dropped_when_the_relation_is_only_a_null_twin(): void
    {
        $this->requireFeatures('Achievement');
        // the medals feature registers User::medals; its nested achievementLevel exists on the medal model only
        $this->assertSame(['medals.achievementLevel.achievement'], KnownRelations::onRelated(User::class, 'medals', ['achievementLevel.achievement'], 'medals.'));

        User::resolveRelationUsing('qa_none_medals', fn (User $u) => new NullRelation($u, true));
        $this->assertSame([], KnownRelations::onRelated(User::class, 'qa_none_medals', ['achievementLevel.achievement'], 'qa_none_medals.'));
    }
}
