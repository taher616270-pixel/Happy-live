<?php

namespace Modules\VoiceRooms\Tests\Feature\Rooms;

use App\Http\Resources\Api\V1\MiniUserResource;
use Modules\VoiceRooms\Http\Resources\Api\V1\RoomAdminsResource;
use Modules\VoiceRooms\Http\Resources\Api\V1\RoomResource;
use Modules\VoiceRooms\Http\Resources\Api\V1\RoomSearchResource;
use Modules\VoiceRooms\Http\Resources\Api\V1\RoomUserResource;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The frame of the mini-user card, the room-admins card and the search row comes from the worn_look_v2
 * payload part (one answer for every card), and the coloured name of a room user (18) is a VIP privilege read from the
 * PrivilegeReader. The frame values were pinned on the code that read the packs itself: they must not move.
 */
#[Group('needs:Vip')]
class RoomCardsWornLookGoldenTest extends TestCase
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

    private function ware(?string $img1, ?string $img2): int
    {
        return (int) DB::table('wares')->insertGetId([
            'name' => 'gold-' . uniqid(), 'get_type' => 2, 'type' => 4, 'price' => 1,
            'img1' => $img1, 'img2' => $img2, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return array{User,int} a user whose dress_1 is a frame ware, with the pack worn / unworn / absent */
    private function userWithFrame(?string $img1, ?string $img2, string $pack = 'worn'): User
    {
        $wareId = $this->ware($img1, $img2);
        $user = User::factory()->create(['status' => 1, 'dress_1' => $wareId]);
        if ($pack !== 'none') {
            DB::table('packs')->insert([
                'user_id' => $user->id, 'type' => 4, 'target_id' => $wareId, 'num' => 1, 'expire' => 0,
                'is_used' => $pack === 'worn' ? 1 : 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return User::with(['packs.ware', 'profile'])->find($user->id);
    }

    private function cases(): array
    {
        return [
            'both images' => ['f1.png', 'f2.png', 'worn'],
            'only img1' => ['f1.png', '', 'worn'],
            'only img2' => ['', 'f2.png', 'worn'],
            'not worn' => ['f1.png', 'f2.png', 'unworn'],
            'no pack' => ['f1.png', 'f2.png', 'none'],
        ];
    }

    public function test_the_mini_user_frame_is_img2_then_img1_of_the_worn_frame(): void
    {
        $expect = ['both images' => 'f2.png', 'only img1' => 'f1.png', 'only img2' => 'f2.png', 'not worn' => '', 'no pack' => ''];
        foreach ($this->cases() as $name => [$i1, $i2, $pack]) {
            $row = (new MiniUserResource($this->userWithFrame($i1, $i2, $pack)))->resolve(request());
            $this->assertSame($expect[$name], $row['frame'], $name);
        }
    }

    public function test_the_room_admins_frame_is_img2_else_img1_of_the_worn_frame(): void
    {
        // this card never fell back on an empty img2: '' stays ''. Pinned as it was.
        $expect = ['both images' => 'f2.png', 'only img1' => '', 'only img2' => 'f2.png', 'not worn' => '', 'no pack' => ''];
        foreach ($this->cases() as $name => [$i1, $i2, $pack]) {
            $row = (new RoomAdminsResource($this->userWithFrame($i1, $i2, $pack)))->resolve(request());
            $this->assertSame($expect[$name], $row['frame'], $name);
        }
    }

    public function test_the_search_row_frame_is_the_frame_the_room_owner_wears(): void
    {
        $expect = ['both images' => 'f2.png', 'only img1' => 'f1.png', 'only img2' => 'f2.png', 'not worn' => '', 'no pack' => ''];
        foreach ($this->cases() as $name => [$i1, $i2, $pack]) {
            $owner = $this->userWithFrame($i1, $i2, $pack);
            $room = Room::findOrFail($this->roomOwnedBy($owner, ['type' => 'audio']));
            $row = (new RoomSearchResource($room->fresh()))->toArray(request());
            $this->assertSame($expect[$name], $row['frame'] ?? null, $name);
        }
    }

    public function test_a_room_user_with_the_coloured_name_by_vip_and_no_pack_gets_has_color_name(): void
    {
        // a level no row holds yet: o_vips.level is unique, and a random pick could meet one already there
        $level = max(100, (int) DB::table('o_vips')->max('level') + 1);
        $vipId = (int) DB::table('o_vips')->insertGetId([
            'level' => $level, 'name' => 'L' . $level, 'img' => 'q.png', 'price' => 1, 'expire' => 30,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $privilege = DB::table('vip_privileges')->where('type', 18)->value('id') ?: DB::table('vip_privileges')->insertGetId([
            'name' => 'P18', 'title' => 't', 'img1' => 'a.png', 'img2' => 'b.png',
            'type' => 18, 'color' => '#ff0000', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('vip_prev')->insert(['o_vip_id' => $vipId, 'o_vip_privilege_id' => $privilege]);
        $user = User::factory()->create();
        DB::table('users_vips')->insert([
            'user_id' => $user->id, 'vip_id' => $vipId, 'level' => $level, 'is_used' => 1, 'expire' => time() + 86400 * 30,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertSame(0, DB::table('packs')->where('user_id', $user->id)->count(), 'precondition: no pack');

        $plain = User::factory()->create();

        $row = fn (User $u) => (new RoomUserResource(User::with(['packs', 'profile'])->find($u->id)))->resolve(request());

        $this->assertTrue($row($user)['has_color_name'], 'VIP holder without a pack');
        $this->assertFalse($row($plain)['has_color_name'], 'no VIP, no pack');
    }

    public function test_a_room_user_wearing_the_coloured_name_pack_keeps_has_color_name(): void
    {
        $user = User::factory()->create();
        $worn = User::factory()->create();
        DB::table('packs')->insert([
            ['user_id' => $worn->id, 'type' => 18, 'target_id' => 987018, 'num' => 1, 'expire' => 0, 'is_used' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $user->id, 'type' => 18, 'target_id' => 987018, 'num' => 1, 'expire' => 0, 'is_used' => 0, 'created_at' => now(), 'updated_at' => now()],
        ]);

        // The coloured name is held through a running VIP; 'owned, not worn' is the same VIP with the user's switch off
        $this->grantBehaviourByVip($worn->id, [18]);
        $this->grantBehaviourByVip($user->id, [18]);
        DB::table('user_privilege_switches')->insert(['user_id' => $user->id, 'type' => 18, 'is_on' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $row = fn (User $u) => (new RoomUserResource(User::with(['packs', 'profile'])->find($u->id)))->resolve(request());

        $this->assertTrue($row($worn)['has_color_name']);
        $this->assertFalse($row($user)['has_color_name'], 'owned, not worn');
    }
}
