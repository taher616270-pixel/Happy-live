<?php

namespace Modules\Mall\Tests\Feature\Store;

use App\Models\User;
use App\Support\UserPayload;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The anonymous entry is a VIP privilege the rooms register: a pack of type 17 in the bag no longer makes the me answer say `anonymous`,
 * and the store registers no `bag_anonymous` read.
 */
class TheStoreDoesNotAnswerTheAnonymousFlagTest extends RegressionTestCase
{
    public function test_a_pack_of_type_17_does_not_set_the_anonymous_flag_of_the_me_answer(): void
    {
        $user = $this->makeUser();
        $wareId = (int) DB::table('wares')->insertGetId([
            'name' => 'QA-anon', 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 17, 'get_type' => 4,
            'price' => 1, 'expire' => 30, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('packs')->insert([
            'user_id' => $user->id, 'type' => 17, 'get_type' => 4, 'target_id' => $wareId, 'num' => 1, 'days' => 30,
            'expire' => time() + 86400, 'is_used' => 1, 'using' => 1, 'use_num' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::find($user->id)->load('packs');

        $this->assertArrayNotHasKey('anonymous', UserPayload::extras(null, 'my_data', $user));
        $this->assertFalse(UserPayload::has('bag_anonymous'));
        $this->assertFalse(method_exists(\Modules\Mall\Support\UserPackHelper::class, 'hasAntBan'));
    }
}
