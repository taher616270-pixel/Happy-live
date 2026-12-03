<?php

namespace Modules\Mall\Tests\Feature\Wear;

use App\Models\User;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 'worn_look_v2' answers the ware of a slot only when the user WEARS it: a used pack of the slot's type whose target_id is the ware that
 * users.dress_N points at. A used pack of the right type for another ware, an unused one, and a pack of another type all answer ''.
 * (Found by a mutation that dropped the target_id = dress_N condition and survived the golden test.)
 */
class WornLookV2ReadsOnlyTheDressedWareTest extends TestCase
{
    use DatabaseTransactions;

    private function ware(int $type, string $tag): int
    {
        return DB::table('wares')->insertGetId([
            'name' => 'WV2-' . $tag, 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4, 'price' => 1, 'expire' => 30, 'num' => 1,
            'img1' => $tag . '-1.png', 'img2' => $tag . '-2.svga', 'show_img' => $tag . '-show.png', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function pack(int $userId, int $type, int $ware, bool $used = true): void
    {
        DB::table('packs')->insert([
            'user_id' => $userId, 'type' => $type, 'target_id' => $ware, 'is_used' => $used ? 1 : 0, 'using' => $used ? 1 : 0, 'get_type' => 4, 'num' => 1,
            'expire' => time() + 864000, 'days' => 10, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function look(int $userId): array
    {
        $user = User::with('packs.ware')->findOrFail($userId);

        return UserPayload::value($user, 'worn_look_v2', $user, []);
    }

    private function user(array $dress): int
    {
        return DB::table('users')->insertGetId(['name' => 'WV2', 'uid' => (string) random_int(10000000, 99999999), 'coin_balance' => 0, 'dress_1' => $dress[0], 'dress_2' => $dress[1], 'dress_3' => $dress[2], 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_the_worn_wares_of_the_three_slots_are_answered(): void
    {
        [$f, $b, $i] = [$this->ware(4, 'frame'), $this->ware(5, 'bubble'), $this->ware(6, 'intro')];
        $id = $this->user([$f, $b, $i]);
        $this->pack($id, 4, $f);
        $this->pack($id, 5, $b);
        $this->pack($id, 6, $i);

        $look = $this->look($id);

        $this->assertSame('frame-1.png', $look['frame']['img1']);
        $this->assertSame('frame-2.svga', $look['frame']['img2']);
        $this->assertSame('bubble-show.png', $look['bubble']['show_img']);
        $this->assertSame('intro-1.png', $look['intro']['img1']);
    }

    public function test_a_used_pack_of_another_ware_than_the_dressed_one_answers_nothing(): void
    {
        [$f, $b, $i] = [$this->ware(4, 'frame'), $this->ware(5, 'bubble'), $this->ware(6, 'intro')];
        [$otherF, $otherB, $otherI] = [$this->ware(4, 'oframe'), $this->ware(5, 'obubble'), $this->ware(6, 'ointro')];
        $id = $this->user([$f, $b, $i]);
        // the user holds and uses OTHER wares of each type; the dressed ones are not in the bag
        $this->pack($id, 4, $otherF);
        $this->pack($id, 5, $otherB);
        $this->pack($id, 6, $otherI);

        $look = $this->look($id);

        $this->assertSame(['img1' => '', 'img2' => ''], $look['frame']);
        $this->assertSame(['show_img' => ''], $look['bubble']);
        $this->assertSame('', $look['intro']['img1']);
    }

    public function test_an_unused_pack_of_the_dressed_ware_answers_nothing(): void
    {
        $f = $this->ware(4, 'frame');
        $id = $this->user([$f, 0, 0]);
        $this->pack($id, 4, $f, false);

        $this->assertSame(['img1' => '', 'img2' => ''], $this->look($id)['frame']);
    }

    public function test_a_pack_of_another_type_for_the_dressed_ware_id_answers_nothing(): void
    {
        $f = $this->ware(4, 'frame');
        $id = $this->user([$f, 0, 0]);
        $this->pack($id, 5, $f);   // right ware id, wrong type for the frame slot

        $this->assertSame(['img1' => '', 'img2' => ''], $this->look($id)['frame']);
    }
}
