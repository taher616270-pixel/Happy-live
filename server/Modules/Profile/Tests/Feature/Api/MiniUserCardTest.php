<?php

namespace Modules\Profile\Tests\Feature\Api;

use App\Http\Resources\Api\V1\MiniUserResource;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * MiniUserResource is the base's small user card (the owner of an agency in the profile and in the search, an agency's
 * owner). It names no feature: the frame is the worn one (worn_look_v2), the coloured-name flag is the VIP privilege 18 asked of the
 * PrivilegeReader - a VIP holder with no pack has it - and its colour is the privilege's own (#1309: the pack alone grants nothing).
 */
class MiniUserCardTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Vip\Tests\Support\GrantsBehaviourByVip;
    use \Modules\Profile\Tests\Support\RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Mall', 'Vip');
    }

    private function ware(int $type, array $extra = []): int
    {
        return (int) DB::table('wares')->insertGetId(array_merge([
            'name' => 'QA-MU-' . $type . '-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 1, 'price' => 1,
            'expire' => 0, 'num' => 1, 'img1' => 'mu-1.png', 'img2' => 'mu-2.png', 'show_img' => 'mu-show.png', 'created_at' => now(), 'updated_at' => now(),
        ], $extra));
    }

    private function pack(int $user, int $type, int $ware, int $used = 1): void
    {
        DB::table('packs')->insert([
            'user_id' => $user, 'type' => $type, 'get_type' => 1, 'target_id' => $ware, 'num' => 1, 'days' => 30, 'expire' => 0,
            'is_used' => $used, 'using' => $used, 'use_num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function card(User $user): array
    {
        return (new MiniUserResource(User::with(['packs.ware', 'profile'])->find($user->id)))->resolve(request());
    }

    public function test_a_user_who_wears_a_frame_and_a_coloured_name(): void
    {
        $frame = $this->ware(4);
        $user = User::factory()->create(['dress_1' => $frame]);
        $this->pack($user->id, 4, $frame);
        $this->grantBehaviourByVip($user->id, [18], [18 => '#ff0000']);

        $card = $this->card($user);

        $this->assertSame('mu-2.png', $card['frame']);
        $this->assertSame($frame, (int) $card['frame_id']);
        $this->assertTrue($card['has_color_name']);
        $this->assertSame('#ff0000', $card['colored_name'], 'the colour is the privilege\'s own');
    }

    public function test_a_user_with_nothing_has_a_plain_card(): void
    {
        $card = $this->card(User::factory()->create());

        $this->assertSame('', $card['frame']);
        $this->assertFalse($card['has_color_name']);
        $this->assertSame('', $card['colored_name']);
    }

    public function test_a_vip_holder_with_no_pack_has_the_coloured_name_flag(): void
    {
        $user = User::factory()->create();
        $this->grantBehaviourByVip($user->id, [18], [18 => '#00ff00']);

        $card = $this->card($user);

        $this->assertTrue($card['has_color_name']);
        $this->assertSame('#00ff00', $card['colored_name'], 'a holder without a pack gets the privilege colour');
    }
}
