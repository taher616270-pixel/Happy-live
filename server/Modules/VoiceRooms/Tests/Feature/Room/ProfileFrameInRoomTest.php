<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

class ProfileFrameInRoomTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;

    use AppliesPanelBans;
    use DatabaseTransactions;

    private function frame(string $img, string $type): int
    {
        return (int) DB::table('wares')->insertGetId([
            'name' => 'i756 pf ' . uniqid(), 'type' => 28, 'get_type' => 4, 'price' => 100, 'expire' => 30,
            'img2' => $img, 'image_type' => $type, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function pack(User $u, int $ware, array $a = []): void
    {
        DB::table('packs')->insert($a + [
            'user_id' => $u->id, 'type' => 28, 'get_type' => 4, 'target_id' => $ware, 'num' => 1, 'days' => 30,
            'is_read' => 1, 'is_used' => 1, 'using' => 1, 'expire' => time() + 86400 * 30,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * A bought frame (vap .mp4 or svga), worn from the bag, next to an older unworn one and an ended VIP
     * frame, is what the room payloads carry as profile_frame / profile_frame_id. Measured the same way.
     */
    #[Group('needs:Mall')]
    public function test_the_worn_bought_frame_wins_over_unworn_and_ended_vip_frames(): void
    {
        $this->requireFeatures('Mall');
        $u = $this->appUser();
        $vip = $this->frame('files/vip.mp4', 'vap');
        $old = $this->frame('files/old.svga', 'svga');
        $worn = $this->frame('files/new.mp4', 'vap');
        $this->pack($u, $vip, ['is_used' => 0, 'expire' => time() - 100, 'get_type' => 1]);
        $this->pack($u, $old, ['is_used' => 0, 'updated_at' => now()->addMinute()]);
        $this->pack($u, $worn);

        $r = (new UserResource(User::find($u->id)))->resolve(request());

        $this->assertSame('files/new.mp4', $r['profile_frame']);
        $this->assertSame($worn, $r['profile_frame_id']);
    }

    #[Group('needs:Mall')]
    public function test_a_worn_svga_frame_is_carried_too(): void
    {
        $this->requireFeatures('Mall');
        $u = $this->appUser();
        $w = $this->frame('files/s.svga', 'svga');
        $this->pack($u, $w);

        $r = (new UserResource(User::find($u->id)))->resolve(request());

        $this->assertSame('files/s.svga', $r['profile_frame']);
        $this->assertSame($w, $r['profile_frame_id']);
    }
}
