<?php

namespace Modules\Mall\Tests\Feature\Wear;

use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Measured hard sample 3 of the "items and bag as its own feature" estimate: Common::getUserDress (AttributesTrait) is ALREADY a port: it asks
 * the 'pack_query' part for the packs and the 'ware_field' part for the image (NoPacksQuery when nobody answers). Pinned with real rows, with the
 * store and without it, so moving the packs to a feature of their own needs no change here.
 */
class UserDressReadsThePortsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
    }

    protected function tearDown(): void
    {
        \Modules\Mall\Providers\MallServiceProvider::registerFeatureCalls();
        \Modules\Mall\Providers\MallServiceProvider::registerBagFeatureCalls();
        parent::tearDown();
    }

    private function worn(bool $used): array
    {
        $uid = DB::table('users')->insertGetId(['name' => 'UD-user', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $ware = DB::table('wares')->insertGetId(['name' => 'UD-w', 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 4, 'get_type' => 4, 'price' => 1, 'expire' => 30, 'num' => 1, 'img1' => 'f1.png', 'img2' => 'f2.png', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('packs')->insert([
            'user_id' => $uid, 'type' => 4, 'target_id' => $ware, 'is_used' => $used ? 1 : 0, 'using' => $used ? 1 : 0, 'get_type' => 4, 'num' => 1,
            'expire' => time() + 864000, 'days' => 10, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$uid, $ware];
    }

    public function test_with_the_store_the_worn_item_gives_its_image_and_an_unworn_or_missing_one_gives_nothing(): void
    {
        [$uid, $ware] = $this->worn(true);
        [$uid2, $ware2] = $this->worn(false);

        $this->assertSame('f2.png', \Modules\Mall\Services\Packs\PackAccessService::getUserDress($uid, $ware, 4, 'img2', true));
        $this->assertSame('f1.png', \Modules\Mall\Services\Packs\PackAccessService::getUserDress($uid, $ware, 4, 'img1', true));
        $this->assertSame('', \Modules\Mall\Services\Packs\PackAccessService::getUserDress($uid2, $ware2, 4, 'img2', true), 'owned but not switched on');
        $this->assertSame('f2.png', \Modules\Mall\Services\Packs\PackAccessService::getUserDress($uid2, $ware2, 4, 'img2', false), 'owned counts when the switch is not asked');
        $this->assertSame('', \Modules\Mall\Services\Packs\PackAccessService::getUserDress($uid, 0, 4, 'img2', true), 'no ware in the slot');
    }

    public function test_without_the_store_the_answer_is_empty_and_nothing_breaks(): void
    {
        [$uid, $ware] = $this->worn(true);
        \App\Support\UserPayload::flush();

        $this->assertSame('', \Modules\Mall\Services\Packs\PackAccessService::getUserDress($uid, $ware, 4, 'img2', true));
        $this->assertSame('', \Modules\Mall\Services\Packs\PackAccessService::getUserDress($uid, $ware, 4, 'img2', false));
    }
}
