<?php

namespace Modules\Vip\Tests\Feature\WithStore\Regression;

use App\Facades\CustomNotification;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The VIP side of the store's send guard (#292): a ware locked to a VIP level is sent to a receiver who holds that level. The refusals
 * (receiver without the level, a self-send) stay with the store's SendWareGuardsTest.
 */
class SendWareToAVipReceiverTest extends RegressionTestCase
{
    use \Modules\Mall\Tests\Support\OpensTheWallet;
    use \Modules\Vip\Tests\Support\RequiresTheStore;

    private const WARE_LEVEL = 3;
    private const WARE_PRICE = 100;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWallet();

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

    private function ware(int $level = 0, int $price = self::WARE_PRICE): int
    {
        return (int) DB::table('wares')->insertGetId([
            'name' => 'QA-292-WARE-' . uniqid(), 'enable' => 1, 'level' => $level,
            'exp' => 0, 'type' => 4, 'get_type' => 4, 'price' => $price,
            'expire' => 7, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function giveVipLevel($user, int $level): void
    {
        DB::table('users_vips')->insert([
            'user_id' => $user->id, 'vip_id' => 1, 'level' => $level,
            'is_used' => 1, 'expire' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function balance(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('coin_balance');
    }

    public function test_sending_a_level_locked_ware_to_a_vip_receiver_succeeds(): void
    {
        $sender = $this->makeUser(['coin_balance' => 100000]);
        $receiver = $this->makeUser(['coin_balance' => 0]);
        $this->giveVipLevel($receiver, self::WARE_LEVEL);
        Sanctum::actingAs($sender);
        $wareId = $this->ware(self::WARE_LEVEL);

        $response = $this->postJson('/api/mall/send', ['ware_id' => $wareId, 'to_id' => $receiver->id, 'qty' => 1]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
        $this->assertSame(1, DB::table('packs')->where('user_id', $receiver->id)->where('target_id', $wareId)->count());
        $this->assertSame(100000 - self::WARE_PRICE, $this->balance($sender->id));
    }
}
