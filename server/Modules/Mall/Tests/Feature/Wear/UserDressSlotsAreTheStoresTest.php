<?php

namespace Modules\Mall\Tests\Feature\Wear;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Measured hard sample 2 of the "items and bag as its own feature" estimate: the dress relations (dress1/2/3) and the frame / intro / bubble
 * attributes are no longer declared by the User model; the store registers them (resolveRelationUsing + UserExtensions::attribute). Real rows pin
 * that the answers are the ones the model gave: each slot's ware, and the image of the worn item.
 */
class UserDressSlotsAreTheStoresTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // a test that ran before asked for users "without the profile appends" and that switch is static: it would switch the frame attribute off here
        User::$withoutAppends = false;
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
    }

    private function ware(int $type, string $img): int
    {
        return DB::table('wares')->insertGetId(['name' => 'DS-w', 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4, 'price' => 1, 'expire' => 30, 'num' => 1, 'img1' => $img, 'img2' => $img, 'show_img' => $img, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function wear(int $userId, int $type, int $ware): void
    {
        DB::table('packs')->insert([
            'user_id' => $userId, 'type' => $type, 'target_id' => $ware, 'is_used' => 1, 'using' => 1, 'get_type' => 4, 'num' => 1,
            'expire' => time() + 864000, 'days' => 10, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_each_slot_points_at_its_ware_and_the_attributes_give_the_worn_image(): void
    {
        $frame = $this->ware(4, 'frame.png');
        $bubble = $this->ware(5, 'bubble.png');
        $intro = $this->ware(6, 'intro.png');
        $id = DB::table('users')->insertGetId(['name' => 'DS-user', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'dress_1' => $frame, 'dress_2' => $bubble, 'dress_3' => $intro, 'created_at' => now(), 'updated_at' => now()]);
        $this->wear($id, 4, $frame);
        $this->wear($id, 5, $bubble);
        $this->wear($id, 6, $intro);

        $user = User::with(['dress1', 'dress2', 'dress3'])->findOrFail($id);

        $this->assertSame($frame, (int) $user->dress1->id);
        $this->assertSame($bubble, (int) $user->dress2->id);
        $this->assertSame($intro, (int) $user->dress3->id);
        $this->assertSame('bubble.png', $user->dress2->show_img);
        $this->assertNotEmpty($user->frame, 'the frame attribute gives the worn frame image');
        $this->assertNotEmpty($user->bubble, 'the bubble attribute gives the worn bubble image');
        $this->assertNotEmpty($user->intro, 'the intro attribute gives the worn entrance image');
    }

    public function test_a_user_with_nothing_worn_has_no_slot_and_empty_attributes(): void
    {
        $id = DB::table('users')->insertGetId(['name' => 'DS-bare', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $user = User::with(['dress1', 'dress2', 'dress3'])->findOrFail($id);

        $this->assertNull($user->dress1);
        $this->assertNull($user->dress2);
        $this->assertNull($user->dress3);
        $this->assertEmpty($user->frame);
        $this->assertEmpty($user->bubble);
        $this->assertEmpty($user->intro);
    }
}
