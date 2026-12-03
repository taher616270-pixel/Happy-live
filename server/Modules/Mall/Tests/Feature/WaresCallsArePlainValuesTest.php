<?php

namespace Modules\Mall\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use App\Support\FeatureModels;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Mall\Models\PackageReward;
use Modules\Mall\Models\Ware;
use Modules\Mall\Providers\MallServiceProvider;
use Tests\TestCase;

/** What other features ask of the catalogue by name: ids in, bool / string / array out, never a model or a relation. */
class WaresCallsArePlainValuesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        MallServiceProvider::registerBagFeatureCalls();
    }

    private function ware(): int
    {
        return DB::table('wares')->insertGetId(['name' => 'WC-w', 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 4, 'get_type' => 4, 'price' => 1, 'expire' => 30, 'num' => 1, 'img1' => 'a.png', 'img2' => 'a.png', 'show_img' => 'a.png', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_exists_picker_find_answer_plain_values(): void
    {
        $id = $this->ware();

        $this->assertTrue(FeatureCalls::call('wares.exists', false, $id));
        $this->assertFalse(FeatureCalls::call('wares.exists', true, 999999999));
        $this->assertIsString(FeatureCalls::call('wares.picker', '', 'all'));
        $row = FeatureCalls::call('wares.find', null, $id);
        $this->assertIsArray($row);
        $this->assertSame('WC-w', $row['name']);
        $this->assertNull(FeatureCalls::call('wares.find', 'x', 999999999));
    }

    public function test_grant_takes_ids_and_puts_the_ware_in_the_bag(): void
    {
        $wareId = $this->ware();
        $userId = (int) DB::table('users')->insertGetId(['name' => 'WC-user', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertTrue(FeatureCalls::call('wares.grant', false, $userId, $wareId, 5, null, 'reward'));
        $this->assertSame(1, DB::table('packs')->where('user_id', $userId)->where('target_id', $wareId)->count());
        $this->assertFalse(FeatureCalls::call('wares.grant', true, 999999999, $wareId, 5, null, 'reward'), 'no such user: nothing granted');
        $this->assertNotNull(User::find($userId));
    }

    public function test_grant_ware_is_registered_by_the_store_and_gives_a_prize_product_with_its_source(): void
    {
        $this->assertTrue(FeatureCalls::has('mall.grant_ware'), 'RankingReward asks this name; nobody answered it before');
        $wareId = $this->ware();
        $user = User::findOrFail((int) DB::table('users')->insertGetId(['name' => 'WC-prize', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]));

        $this->assertTrue(FeatureCalls::call('mall.grant_ware', false, $user, $wareId, 7, 'gift-ranking'));
        $pack = DB::table('packs')->where('user_id', $user->id)->where('target_id', $wareId)->first();
        $this->assertNotNull($pack);
        $this->assertSame('gift-ranking', $pack->receive_type);
        $this->assertFalse(FeatureCalls::call('mall.grant_ware', true, $user, 999999999, 7, 'gift-ranking'), 'no such product: not given');
    }
}
