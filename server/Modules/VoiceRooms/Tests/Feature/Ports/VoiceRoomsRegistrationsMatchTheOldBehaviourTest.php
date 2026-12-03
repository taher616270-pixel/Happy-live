<?php

namespace Modules\VoiceRooms\Tests\Feature\Ports;

use Modules\VoiceRooms\Http\Resources\Api\V1\RoomResource;
use Modules\Profile\Social\Entities\Follow;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use App\Support\FeatureCalls;
use App\Support\UserInfoSections;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * U1 (#1270): what the voice rooms provider registers for the base - the audio room of a user and the rooms a user follows - run
 * through the REAL provider (no flush: the registry holds exactly what the booted app registered) on real rows, and compared with
 * what UserService used to compute itself.
 */
class VoiceRoomsRegistrationsMatchTheOldBehaviourTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;

    use AppliesPanelBans;
    use \Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
    }

    public function test_the_voice_rooms_provider_owns_both_registrations(): void
    {
        $this->assertSame('rooms', FeatureCalls::registered()['rooms.audio_room_id'] ?? null);
        $this->assertSame('rooms', UserInfoSections::registered()['lists']['followed-rooms'] ?? null);
    }

    public function test_audio_room_id_is_the_users_audio_room_not_another_type(): void
    {
        $someoneElse = User::factory()->create();
        $this->roomOwnedBy($someoneElse, ['type' => 'audio']); // an earlier audio room that is not his
        $owner = User::factory()->create();
        $this->roomOwnedBy($owner, ['type' => 'live']);
        $audio = $this->roomOwnedBy($owner, ['type' => 'audio']);

        // what UserService::roomRanking used to read
        $old = Room::where('uid', $owner->id)->where('type', 'audio')->first();

        $this->assertSame($audio, $old->id);
        $this->assertSame($old->id, FeatureCalls::call('rooms.audio_room_id', 'DEFAULT', $owner->id));
    }

    public function test_a_user_with_only_a_live_room_has_no_audio_room(): void
    {
        $owner = User::factory()->create();
        $this->roomOwnedBy($owner, ['type' => 'live']);

        $this->assertNull(FeatureCalls::call('rooms.audio_room_id', 'DEFAULT', $owner->id));
    }

    public function test_a_user_with_no_room_at_all_gets_null_not_the_default(): void
    {
        $nobody = User::factory()->create();

        $this->assertNull(FeatureCalls::call('rooms.audio_room_id', 'DEFAULT', $nobody->id));
    }

    public function test_followed_rooms_are_what_the_old_screen_built_for_this_user_only(): void
    {
        $this->requireFeatures('Profile');
        $me = User::factory()->create();
        $stranger = User::factory()->create();
        $liveOwner = User::factory()->create();
        $emptyOwner = User::factory()->create();
        $strangersOwner = User::factory()->create();
        $liveRoom = $this->roomOwnedBy($liveOwner, ['count_room_socket' => 3]);
        $this->roomOwnedBy($emptyOwner, ['count_room_socket' => 0]);
        $strangersRoom = $this->roomOwnedBy($strangersOwner, ['count_room_socket' => 5]);
        foreach ([$liveOwner, $emptyOwner] as $o) {
            Follow::create(['user_id' => $me->id, 'followed_user_id' => $o->id]);
        }
        Follow::create(['user_id' => $stranger->id, 'followed_user_id' => $strangersOwner->id]);

        $new = UserInfoSections::listFor('followed-rooms', $me, [], 'DEFAULT');
        $new = $new->resolve();

        $ids = array_map(fn ($r) => (int) ($r['id'] ?? $r['room_id'] ?? 0), $new);
        $this->assertSame([$liveRoom], $ids, 'only my followed room that has people in it');
        $this->assertNotContains($strangersRoom, $ids);
    }
}
