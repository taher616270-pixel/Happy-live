<?php

namespace Modules\VoiceRooms\Tests\Feature\Rooms;

use Modules\VoiceRooms\Domain\Repositories\RoomRepository;
use App\Http\Resources\Api\V1\MiniUserResource;
use Modules\VoiceRooms\Http\Resources\Api\V1\RoomAdminsResource;
use Modules\VoiceRooms\Http\Resources\Api\V1\RoomResource;
use Modules\VoiceRooms\Http\Resources\Api\V1\RoomSearchResource;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Modules\Vip\Support\Privileges\PrivilegeReader;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The rooms' resources ask the PrivilegeReader port for the privilege flags (13 hide country, 16 hide room, 18
 * colour name) instead of the User pack extensions. The answers must be the ones they gave before. These tests state the
 * behaviour in terms of real rows (a worn pack, an unworn one, an expired one, none), so they pass on the code before the move
 * and after it; 16 is only READ (no new enforcement).
 */
#[Group('needs:Vip')]
class RoomPrivilegeFlagsParityTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;
    use AppliesPanelBans;
    use \Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
    use DatabaseTransactions;
    use \Modules\Vip\Tests\Support\GrantsBehaviourByVip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Vip');
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs the MySQL schema');
        }
    }

    /** @param  'worn'|'unworn'|'expired'  $state */
    private function hold(User $user, int $type, string $state): void
    {
        // A privilege is held through a running VIP whose level carries it; 'worn' = that VIP, 'unworn' = the VIP and the
        // user's own switch OFF (13 and 18 have one; 16 is read only), 'expired' = an ended subscription. The pack rows stay as they were.
        $this->grantBehaviourByVip($user->id, [$type], [], $state === 'expired' ? time() - 3600 : null);
        if ($state === 'unworn' && in_array($type, \Modules\Vip\Support\Privileges\PrivilegeKinds::enforced(), true)) {
            DB::table('user_privilege_switches')->updateOrInsert(['user_id' => $user->id, 'type' => $type], ['is_on' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('packs')->insert([
            'user_id' => $user->id, 'type' => $type, 'target_id' => 987000 + $type, 'num' => 1,
            'expire' => $state === 'expired' ? time() - 3600 : 0,
            'is_used' => $state === 'unworn' ? 0 : 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function ownerWithRoom(?string $privilegeState = null, int $type = 13): array
    {
        $owner = User::factory()->create(['status' => 1]);
        $room = Room::findOrFail($this->roomOwnedBy($owner, ['type' => 'audio']));
        if ($privilegeState !== null) {
            $this->hold($owner, $type, $privilegeState);
        }

        return [$owner->fresh(), $room->fresh()];
    }

    public function test_the_reader_answers_what_the_pack_extensions_answered(): void
    {
        $reader = app(PrivilegeReader::class);
        // 16 (hide my room) is not a Mall behaviour type: the pack reader answers it from the bag, the room reads it through the VIP (the next test)
        foreach ([13, 18] as $type) {
            foreach ([null, 'worn', 'unworn', 'expired'] as $state) {
                $user = User::factory()->create();
                if ($state !== null) {
                    $this->hold($user, $type, $state);
                }
                $user = $user->fresh();
                $old = (bool) $user->getPackWithTypeV2($type);

                $this->assertSame($old, $reader->has($user, $type), "type $type, pack: " . ($state ?? 'none'));
            }
        }
    }

    public function test_which_packs_hold_each_privilege(): void
    {
        $reader = app(PrivilegeReader::class);
        // 13 and 18 need a WORN pack that has not expired; 16 (hide my room) is held by an owned unexpired pack, worn or not
        $expected = [
            13 => ['worn' => true, 'unworn' => false, 'expired' => false],
            16 => ['worn' => true, 'unworn' => true, 'expired' => false],
            18 => ['worn' => true, 'unworn' => false, 'expired' => false],
        ];
        foreach ($expected as $type => $states) {
            foreach ($states as $state => $holds) {
                $user = User::factory()->create();
                $this->hold($user, $type, $state);
                $this->assertSame($holds, $reader->has($user->fresh(), $type), "type $type $state");
            }
        }
    }

    public function test_the_search_row_hides_the_country_of_an_owner_wearing_13(): void
    {
        [, $hidden] = $this->ownerWithRoom('worn', 13);
        [, $shown] = $this->ownerWithRoom(null);
        [, $unworn] = $this->ownerWithRoom('unworn', 13);
        [, $expired] = $this->ownerWithRoom('expired', 13);

        $country = fn (Room $r) => (new RoomSearchResource($r))->toArray(request())['country'];

        $this->assertEquals((object) [], $country($hidden), 'hidden');
        $this->assertNotEquals((object) [], $country($shown), 'no pack: shown');
        $this->assertNotEquals((object) [], $country($unworn), 'owned, not worn: shown');
        $this->assertNotEquals((object) [], $country($expired), 'expired: shown');
    }

    public function test_the_room_rows_hide_the_country_of_an_owner_wearing_13(): void
    {
        // RoomResource and NowRoomUserResource computed the flag and never used it, so the country was listed anyway.
        [, $hidden] = $this->ownerWithRoom('worn', 13);
        [, $shown] = $this->ownerWithRoom(null);
        [, $unworn] = $this->ownerWithRoom('unworn', 13);
        [, $expired] = $this->ownerWithRoom('expired', 13);

        foreach ([RoomResource::class, \Modules\VoiceRooms\Http\Resources\Api\V1\NowRoomUserResource::class] as $resource) {
            $country = fn (Room $r) => (new $resource($r))->toArray(request())['country'];

            $this->assertEquals((object) [], $country($hidden), "$resource hidden");
            $this->assertNotEquals((object) [], $country($shown), "$resource no pack: shown");
            $this->assertNotEquals((object) [], $country($unworn), "$resource owned, not worn: shown");
            $this->assertNotEquals((object) [], $country($expired), "$resource expired: shown");
        }
    }

    public function test_the_enter_room_response_hides_the_owner_country_when_the_owner_wears_13(): void
    {
        [, $hidden] = $this->ownerWithRoom('worn', 13);
        [, $shown] = $this->ownerWithRoom(null);
        [, $unworn] = $this->ownerWithRoom('unworn', 13);
        [, $expired] = $this->ownerWithRoom('expired', 13);

        $country = fn (Room $r) => (new \Modules\VoiceRooms\Http\Resources\Api\V1\EnterRoomCollection($r))->toArray(request())['owner_country'];

        $this->assertEquals((object) [], $country($hidden), 'hidden');
        $this->assertNotEquals((object) [], $country($shown), 'no pack: shown');
        $this->assertNotEquals((object) [], $country($unworn), 'owned, not worn: shown');
        $this->assertNotEquals((object) [], $country($expired), 'expired: shown');
    }

    public function test_a_user_in_a_room_whose_owner_wears_16_has_no_current_room(): void
    {
        $repo = app(RoomRepository::class);
        $now = new \ReflectionMethod($repo, 'getNowRooms');
        $now->setAccessible(true);

        [, $hiddenRoom] = $this->ownerWithRoom('worn', 16);
        [, $openRoom] = $this->ownerWithRoom(null);
        // users.now_room_uid holds the id of the room the user is in
        $visitorOfHidden = User::factory()->create(['now_room_uid' => $hiddenRoom->id]);
        $visitorOfOpen = User::factory()->create(['now_room_uid' => $openRoom->id]);

        $this->assertEquals((object) [], $now->invoke($repo, $visitorOfHidden->fresh()), 'the hidden room is not shown');
        $this->assertNotEquals((object) [], $now->invoke($repo, $visitorOfOpen->fresh()), 'an open room is');
    }

    public function test_the_colour_name_flag_follows_18_in_the_admin_and_mini_user_rows(): void
    {
        $with = User::factory()->create(['status' => 1]);
        $without = User::factory()->create(['status' => 1]);
        $this->hold($with, 18, 'worn');
        $this->hold($without, 18, 'expired');

        foreach ([RoomAdminsResource::class, MiniUserResource::class] as $resource) {
            $this->assertTrue((bool) (new $resource($with->fresh()))->toArray(request())['has_color_name'], "$resource worn");
            $this->assertFalse((bool) (new $resource($without->fresh()))->toArray(request())['has_color_name'], "$resource expired");
        }
    }

    public function test_the_resources_name_no_pack_extension_for_these_flags(): void
    {
        foreach ([
            'app/Http/Resources/Api/V1/MiniUserResource.php',
            'Modules/VoiceRooms/Http/Resources/Api/V1/NowRoomUserResource.php',
            'Modules/VoiceRooms/Http/Resources/Api/V1/RoomAdminsResource.php',
            'Modules/VoiceRooms/Http/Resources/Api/V1/RoomResource.php',
            'Modules/VoiceRooms/Http/Resources/Api/V1/RoomSearchResource.php',
            'Modules/VoiceRooms/Domain/Repositories/RoomRepository.php',
        ] as $f) {
            $this->assertDoesNotMatchRegularExpression('/getPackWithType(V2|V3)?\((13|16|18)\)/', file_get_contents(base_path($f)), $f);
        }
    }
}
