<?php

namespace Modules\VoiceRooms\Tests\Feature\Rooms;

use Modules\VoiceRooms\Http\Resources\Api\V1\RoomSearchResource;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Modules\Mall\Models\Ware;
use Modules\VoiceRooms\Support\Rooms\RoomDirectory;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The avatar frame the search shows next to a room is the OWNER's worn frame. RoomSearchResource looked for the packs on the
 * Room (which has none), so the frame was empty for everyone; it now reads the owner's packs, the same lookup
 * RoomAdminsResource makes on its user.
 */
#[Group('needs:Mall')]
class RoomSearchOwnerFrameTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;
    use AppliesPanelBans;
    use \Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Mall');
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs the MySQL schema');
        }
    }

    private function frameWare(?string $img1, ?string $img2, int $type = 4): Ware
    {
        return Ware::forceCreate(['type' => $type, 'name' => 'frame', 'img1' => $img1, 'img2' => $img2]);
    }

    private function wear(User $user, Ware $ware, int $isUsed = 1, ?int $type = null): void
    {
        DB::table('packs')->insert([
            'user_id' => $user->id, 'type' => $type ?? $ware->type, 'target_id' => $ware->id, 'num' => 1,
            'expire' => 0, 'is_used' => $isUsed, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('users')->where('id', $user->id)->update(['dress_1' => $ware->id]);
    }

    private function roomOf(User $owner): Room
    {
        return Room::findOrFail($this->roomOwnedBy($owner, ['type' => 'audio']));
    }

    private function frameOf(Room $room): mixed
    {
        return (new RoomSearchResource(Room::findOrFail($room->id)))->toArray(request())['frame'];
    }

    public function test_the_owners_worn_frame_is_shown(): void
    {
        $owner = User::factory()->create(['status' => 1]);
        $this->wear($owner, $this->frameWare('frames/a1.png', 'frames/a2.png'));

        $this->assertSame('frames/a2.png', $this->frameOf($this->roomOf($owner)), 'the preferred image of the frame');
    }

    public function test_a_frame_with_only_the_plain_image_falls_back_to_it(): void
    {
        $owner = User::factory()->create(['status' => 1]);
        $this->wear($owner, $this->frameWare('frames/b1.png', null));

        $this->assertSame('frames/b1.png', $this->frameOf($this->roomOf($owner)));
    }

    public function test_an_owner_who_wears_nothing_has_no_frame(): void
    {
        $owner = User::factory()->create(['status' => 1]);

        $this->assertSame('', $this->frameOf($this->roomOf($owner)));
    }

    public function test_a_frame_that_is_owned_but_not_worn_is_not_shown(): void
    {
        $owner = User::factory()->create(['status' => 1]);
        $this->wear($owner, $this->frameWare('frames/c1.png', 'frames/c2.png'), isUsed: 0);

        $this->assertSame('', $this->frameOf($this->roomOf($owner)));
    }

    public function test_a_worn_pack_of_another_kind_is_not_taken_for_a_frame(): void
    {
        $owner = User::factory()->create(['status' => 1]);
        $bubble = $this->frameWare('b/1.png', 'b/2.png', 5);
        $this->wear($owner, $bubble, 1, 5); // a bubble (type 5) whose id the owner's dress_1 happens to point at

        $this->assertSame('', $this->frameOf($this->roomOf($owner)));
    }

    public function test_someone_elses_frame_is_not_the_owners(): void
    {
        $owner = User::factory()->create(['status' => 1]);
        $other = User::factory()->create(['status' => 1]);
        $this->wear($other, $this->frameWare('frames/d1.png', 'frames/d2.png'));

        $this->assertSame('', $this->frameOf($this->roomOf($owner)));
    }

    public function test_among_several_worn_frames_the_one_the_owner_selected_is_shown(): void
    {
        $owner = User::factory()->create(['status' => 1]);
        $old = $this->frameWare('frames/old1.png', 'frames/old2.png');
        $this->wear($owner, $old);
        $selected = $this->frameWare('frames/sel1.png', 'frames/sel2.png');
        $this->wear($owner, $selected); // wear() also points dress_1 at it

        $this->assertSame('frames/sel2.png', $this->frameOf($this->roomOf($owner)));
    }

    public function test_the_search_rows_carry_the_owners_frame_end_to_end(): void
    {
        $viewer = User::factory()->create();
        $owner = User::factory()->create(['status' => 1]);
        $this->wear($owner, $this->frameWare('frames/e1.png', 'frames/e2.png'));
        $this->roomOf($owner);
        Auth::login($viewer);

        $v1 = app(RoomDirectory::class)->searchRooms($viewer->id, (string) $owner->uid);
        $v2 = app(RoomDirectory::class)->searchRoomsV2($viewer->id, (string) $owner->uid, []);

        $this->assertSame('frames/e2.png', $v1[0]['frame'] ?? null);
        $this->assertSame('frames/e2.png', $v2[0]['frame'] ?? null);
    }
}
