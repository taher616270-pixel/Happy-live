<?php

namespace Modules\Vip\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;
use App\Facades\CustomNotification;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

/**
 * voice-room/meow-live-backend#232 (stage 09 independent review): a
 * level-gated ware's purchase went through MallService::buyWares() ->
 * \App\Services\MiscHelperService::userVipLevel() -> the class this stage moved that method to
 * (App\Services\MiscHelperService). That class imported App\Models\UserVip,
 * which does not exist -- the old Common resolved the bare `UserVip` name to
 * Modules\Vip\Entities\UserVip instead, via a `use` this stage's move dropped.
 * Every ware with a level (VIP-gated wares) fataled the purchase route with a
 * 500 instead of either the api.buyVip refusal or a successful sale.
 *
 * Locks the real route end to end so a future refactor of this path is
 * caught by a request, not by reading the diff.
 */
class BuyWareVipLevelGateTest extends RegressionTestCase
{
    use \Modules\Vip\Tests\Support\RequiresTheStore;

    use \Modules\Vip\Tests\Support\NeedsTables;

    private const WARE_LEVEL = 3;
    private const WARE_PRICE = 100;

    protected function setUp(): void
    {
        parent::setUp();
        $this->needsTheWallet();

        Queue::fake();
        Http::fake();
        CustomNotification::spy();

        \App\Facades\RedisService::swap(new class {
            public function __call($method, $arguments)
            {
                return null;
            }
        });

        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);

        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
    }

    private function ware(): int
    {
        return (int) DB::table('wares')->insertGetId([
            'name' => 'QA-232-VIP-WARE', 'enable' => 1, 'level' => self::WARE_LEVEL,
            'exp' => 0, 'type' => 4, 'get_type' => 4, 'price' => self::WARE_PRICE,
            'expire' => 7, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_non_vip_user_is_refused_the_buyvip_message_not_a_500(): void
    {
        $buyer = $this->makeUser(['coin_balance' => 100000, 'type_user' => 0]);
        Sanctum::actingAs($buyer);
        $wareId = $this->ware();

        $response = $this->postJson('/api/mall/buy', ['ware_id' => $wareId]);

        $response->assertStatus(404);
        $response->assertJson([
            'success' => false,
            'message' => __('mall::api.buyVip', ['level' => self::WARE_LEVEL]),
        ]);
        $this->assertSame(
            0,
            (int) DB::table('packs')->where('user_id', $buyer->id)->where('target_id', $wareId)->count(),
            'a refused purchase must not create a pack'
        );
        $this->assertSame(100000, (int) DB::table('users')->where('id', $buyer->id)->value('coin_balance'));
    }

    public function test_a_vip_user_at_the_required_level_can_buy_the_ware(): void
    {
        $buyer = $this->makeUser(['coin_balance' => 100000, 'type_user' => 0]);
        Sanctum::actingAs($buyer);
        $wareId = $this->ware();

        DB::table('users_vips')->insert([
            'user_id' => $buyer->id, 'vip_id' => 1, 'level' => self::WARE_LEVEL,
            'is_used' => 1, 'expire' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $response = $this->postJson('/api/mall/buy', ['ware_id' => $wareId]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
        $this->assertSame(
            1,
            (int) DB::table('packs')->where('user_id', $buyer->id)->where('target_id', $wareId)->count(),
            'a successful purchase must create exactly one pack'
        );
        $this->assertSame(100000 - self::WARE_PRICE, (int) DB::table('users')->where('id', $buyer->id)->value('coin_balance'));
    }
}
