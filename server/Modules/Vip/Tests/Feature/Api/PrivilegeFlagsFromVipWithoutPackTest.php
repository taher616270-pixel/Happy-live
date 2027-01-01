<?php

namespace Modules\Vip\Tests\Feature\Api;

use App\Http\Resources\Api\V1\OnlineResource;
use App\Http\Resources\Api\V1\UserResourceSerche;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Coloured name (18) and hiding the country (13) are VIP privileges (owner decision): a user whose VIP level carries them HAS them
 * with no pack at all. The search card and the online list used to ask the packs (or nobody): a VIP holder without a pack showed
 * the country and no coloured name. They ask the PrivilegeReader now - the one answer the VIP centre and every other card give.
 */
class PrivilegeFlagsFromVipWithoutPackTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;

    use \Modules\Vip\Tests\Support\NeedsTables;

    protected function setUp(): void
    {
        parent::setUp();
        $this->needsTables('countries');
        // the country relation of a user is the countries feature's: a server without it has no country on a card to hide
        if (! (new User)->isRelation('country')) {
            $this->markTestSkipped('needs the countries feature (User::country)');
        }
    }

    use DatabaseTransactions;

    /** a user whose active VIP level carries privileges 13 and 18 and who owns no pack at all, with a country set */
    private function vipHolderWithoutAnyPack(): User
    {
        $level = random_int(100, 900);
        $vipId = (int) DB::table('o_vips')->insertGetId([
            'level' => $level, 'name' => 'L' . $level, 'img' => 'q.png', 'price' => 1, 'expire' => 30,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([13, 18] as $type) {
            $privilege = DB::table('vip_privileges')->where('type', $type)->value('id') ?: DB::table('vip_privileges')->insertGetId([
                'name' => 'P' . $type, 'title' => 't', 'img1' => 'a.png', 'img2' => 'b.png',
                'type' => $type, 'color' => '#ff0000', 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('vip_prev')->insert(['o_vip_id' => $vipId, 'o_vip_privilege_id' => $privilege]);
        }

        $country = DB::table('countries')->value('id') ?: DB::table('countries')->insertGetId(['name' => 'QA', 'iso' => 'QA', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $user = User::factory()->create(['country_id' => $country]);
        DB::table('users_vips')->insert([
            'user_id' => $user->id, 'vip_id' => $vipId, 'level' => $level, 'is_used' => 1, 'expire' => time() + 86400 * 30,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertSame(0, DB::table('packs')->where('user_id', $user->id)->count(), 'precondition: no pack');

        return User::with(['chatRoomsAsUser', 'chatRoomsAsUser2', 'profile', 'packs', 'country'])->find($user->id);
    }

    public function test_the_search_card_gives_a_vip_holder_the_coloured_name_and_hides_the_country(): void
    {
        $card = (new UserResourceSerche($this->vipHolderWithoutAnyPack()))->resolve(request());

        $this->assertTrue($card['has_color_name']);
        $this->assertTrue($card['country_hidden']);
        $this->assertEquals((object) [], $card['country'], 'a hidden country is the empty object, like the search card');
    }

    public function test_the_online_list_hides_the_country_of_a_vip_holder_with_no_pack(): void
    {
        $card = (new OnlineResource($this->vipHolderWithoutAnyPack()))->resolve(request());

        $this->assertEquals((object) [], $card['country']);
    }

    public function test_a_user_without_the_privileges_still_shows_the_country(): void
    {
        $country = DB::table('countries')->value('id') ?: DB::table('countries')->insertGetId(['name' => 'QA', 'iso' => 'QA', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $plain = User::with(['chatRoomsAsUser', 'chatRoomsAsUser2', 'profile', 'packs', 'country'])->find(User::factory()->create(['country_id' => $country])->id);

        $search = (new UserResourceSerche($plain))->resolve(request());
        $online = (new OnlineResource($plain))->resolve(request());

        $this->assertFalse($search['has_color_name']);
        $this->assertFalse($search['country_hidden']);
        $this->assertNotEmpty((array) $search['country']);
        $this->assertNotEmpty((array) $online['country']);
    }
}
