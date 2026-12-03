<?php

namespace Modules\Mall\Tests\Feature\Store;

use App\Models\User;
use App\Support\UserExtensions;
use Illuminate\Support\Facades\DB;
use Modules\Mall\Providers\MallServiceProvider;
use Tests\Feature\Regression\RegressionTestCase;

/** W5-3a-store: the pack relations and readers live in the store's provider, with the constraints User.php had */
class UserPackRelationsTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        UserExtensions::flush();
        MallServiceProvider::registerUserExtensions();
        \Modules\Mall\Providers\MallServiceProvider::registerUserRelations();
        \Modules\Mall\Providers\MallServiceProvider::registerUserScopes();
    }

    protected function tearDown(): void
    {
        UserExtensions::flush();
        parent::tearDown();
    }

    private function pack(int $userId, int $type, int $isUsed = 1, int $expire = 0, ?int $sender = null, int $getType = 4): void
    {
        DB::table('packs')->insert([
            'user_id' => $userId, 'sender_id' => $sender, 'type' => $type, 'get_type' => $getType, 'target_id' => null, 'num' => 1, 'use_num' => 1,
            'expire' => $expire, 'is_used' => $isUsed, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_user_php_no_longer_declares_them_but_a_user_still_has_them(): void
    {
        $names = ['packs', 'userPacks', 'packsUser', 'followPacks', 'sendPacks', 'eligiblePacks', 'activePack20', 'hasPackOfType', 'getLoadedPacks'];
        $declared = array_map(fn ($m) => $m->name, (new \ReflectionClass(User::class))->getMethods());
        $u = new User();

        foreach ($names as $n) {
            $this->assertNotContains($n, $declared, "$n is still declared on User");
        }
        foreach (['packs', 'userPacks', 'packsUser', 'followPacks', 'sendPacks', 'eligiblePacks', 'activePack20'] as $rel) {
            $this->assertTrue($u->isRelation($rel), $rel);
        }
        $this->assertTrue(UserExtensions::hasMethod('hasPackOfType'));
        $this->assertTrue(UserExtensions::hasMethod('getLoadedPacks'));
    }

    public function test_eager_loaded_packs_are_only_the_live_ones_and_relation_loaded_is_true(): void
    {
        $u = $this->makeUser();
        $this->pack($u->id, 18, 1, 0);
        $this->pack($u->id, 19, 1, now()->timestamp + 3600);
        $this->pack($u->id, 20, 1, now()->timestamp - 3600);

        $m = User::with('packs')->find($u->id);

        $this->assertTrue($m->relationLoaded('packs'));
        $this->assertSame([18, 19], $m->packs->pluck('type')->sort()->values()->all(), 'the expired pack is not in packs');
    }

    public function test_the_other_relations_keep_their_filters(): void
    {
        $u = $this->makeUser();
        $o = $this->makeUser();
        $this->pack($u->id, 4);
        $this->pack($u->id, 18);
        $this->pack($u->id, 5, 1, 0, null, 1);
        $this->pack($u->id, 6, 0);
        $this->pack($u->id, 20, 0);
        $this->pack($u->id, 16);
        $this->pack($u->id, 20);
        $this->pack($o->id, 7, 1, 0, $u->id);
        $m = User::find($u->id);

        $this->assertSame([4, 18], $m->followPacks->pluck('type')->sort()->values()->all());
        $this->assertSame([4], $m->packsUser->pluck('type')->sort()->values()->all(), 'get_type 1 and unused are out');
        $this->assertSame(1, (int) $m->activePack20->is_used, "the unused type-20 pack is not the active one");
        $this->assertSame(7, $m->userPacks()->count());
        $this->assertSame(1, $m->sendPacks()->count());
        $this->assertSame([4, 5, 16, 18, 20], $m->eligiblePacks->pluck('type')->sort()->values()->all());
    }

    public function test_has_pack_of_type_answers_the_same_loaded_and_not_loaded(): void
    {
        $u = $this->makeUser();
        $this->pack($u->id, 18, 1);
        $this->pack($u->id, 21, 0);

        foreach ([User::find($u->id), User::with('packs')->find($u->id)] as $m) {
            $this->assertTrue($m->hasPackOfType(18, true));
            $this->assertTrue($m->hasPackOfType(21));
            $this->assertFalse($m->hasPackOfType(21, true));
            $this->assertFalse($m->hasPackOfType(99));
        }
    }

    public function test_get_loaded_packs_reads_once_per_user_instance(): void
    {
        $u = $this->makeUser();
        $this->pack($u->id, 18, 1);
        $this->pack($u->id, 19, 0);
        $m = User::find($u->id);

        DB::enableQueryLog();
        $first = $m->getLoadedPacks();
        $queries = count(DB::getQueryLog());
        $second = $m->getLoadedPacks();
        $this->assertSame($queries, count(DB::getQueryLog()), 'the second call is served from the instance');
        $this->assertSame($first, $second);
        $this->assertSame([18], $first->pluck('type')->all(), 'only used packs, with their ware loaded');
        $this->assertTrue($first->first()->relationLoaded('ware'));
    }
}
