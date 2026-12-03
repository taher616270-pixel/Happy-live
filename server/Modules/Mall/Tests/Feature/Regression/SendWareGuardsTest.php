<?php

namespace Modules\Mall\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Facades\CustomNotification;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

/**
 * voice-room/meow-live-backend#292: MallService::buyWares() has gated a
 * level-locked ware since BuyWareVipLevelGateTest was written (#232);
 * MallService::sendWare() never did, so a hand-built /api/mall/send call
 * handed anyone a VIP-exclusive item - including to themselves, bypassing the
 * purchase gate entirely. It also charged price*qty while always delivering
 * exactly ONE item (`num` was hardcoded), and silently dropped a repurchase
 * of an item whose old pack had genuinely expired (no charge, no item, no
 * error - MallService::updatePack()'s last branch deleted the stale row and
 * returned nothing).
 */
class SendWareGuardsTest extends RegressionTestCase
{
    use \Modules\Mall\Tests\Support\OpensTheWallet;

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

    public function test_sending_a_level_locked_ware_to_someone_without_the_level_is_refused(): void
    {
        $sender = $this->makeUser(['coin_balance' => 100000]);
        $receiver = $this->makeUser(['coin_balance' => 0]);
        Sanctum::actingAs($sender);
        $wareId = $this->ware(self::WARE_LEVEL);

        $response = $this->postJson('/api/mall/send', ['ware_id' => $wareId, 'to_id' => $receiver->id, 'qty' => 1]);

        $response->assertStatus(404);
        $response->assertJson(['success' => false, 'message' => __('mall::api.buyVip', ['level' => self::WARE_LEVEL])]);
        $this->assertSame(0, DB::table('packs')->where('user_id', $receiver->id)->where('target_id', $wareId)->count());
        $this->assertSame(100000, $this->balance($sender->id), 'a refused send must not charge the sender');
    }

    /**
     * The specific loophole the card names: sending a VIP-locked item to
     * YOURSELF used to bypass buyWares()'s gate entirely, because sendWare()
     * had none at all. Checking the RECEIVER's level closes it - a self-send
     * is just $toUser === $auth failing the exact same check.
     */
    public function test_sending_a_level_locked_ware_to_yourself_without_the_level_is_refused(): void
    {
        $user = $this->makeUser(['coin_balance' => 100000]);
        Sanctum::actingAs($user);
        $wareId = $this->ware(self::WARE_LEVEL);

        $response = $this->postJson('/api/mall/send', ['ware_id' => $wareId, 'to_id' => $user->id, 'qty' => 1]);

        $response->assertStatus(404);
        $this->assertSame(0, DB::table('packs')->where('user_id', $user->id)->where('target_id', $wareId)->count());
        $this->assertSame(100000, $this->balance($user->id));
    }

    /**
     * RED before the fix: 'num' was hardcoded to 1 in the "no existing pack"
     * branch regardless of $quantity, so a send of qty=3 charged 3*price and
     * delivered a pack holding exactly 1 item.
     */
    public function test_sending_a_quantity_greater_than_one_delivers_that_many_items(): void
    {
        $sender = $this->makeUser(['coin_balance' => 100000]);
        $receiver = $this->makeUser(['coin_balance' => 0]);
        Sanctum::actingAs($sender);
        $wareId = $this->ware(0, self::WARE_PRICE);

        $response = $this->postJson('/api/mall/send', ['ware_id' => $wareId, 'to_id' => $receiver->id, 'qty' => 3]);

        $response->assertStatus(200);
        $pack = DB::table('packs')->where('user_id', $receiver->id)->where('target_id', $wareId)->first();
        $this->assertNotNull($pack, 'the send must create a pack');
        $this->assertSame(3, (int) $pack->num, 'a send of qty=3 must deliver 3 items, not 1');
        $this->assertSame(
            100000 - (self::WARE_PRICE * 3),
            $this->balance($sender->id),
            'the sender was charged for 3 - the receiver must get 3'
        );
    }

    /**
     * RED before the fix: MallService::updatePack()'s final branch deleted
     * the genuinely-expired pack and returned nothing - no charge, no new
     * pack, an empty HTTP body.
     */
    public function test_rebuying_an_item_whose_old_pack_expired_actually_completes_the_purchase(): void
    {
        $buyer = $this->makeUser(['coin_balance' => 100000]);
        Sanctum::actingAs($buyer);
        $wareId = $this->ware(0, self::WARE_PRICE);

        DB::table('packs')->insert([
            'user_id' => $buyer->id, 'target_id' => $wareId, 'type' => 1, 'get_type' => 4,
            'num' => 1, 'price' => self::WARE_PRICE, 'expire' => now()->subDay()->timestamp,
            'receive_type' => 'buy-ware', 'created_at' => now()->subDays(30), 'updated_at' => now()->subDays(30),
        ]);

        $response = $this->postJson('/api/mall/buy', ['ware_id' => $wareId, 'qty' => 1]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
        $this->assertSame(
            1,
            DB::table('packs')->where('user_id', $buyer->id)->where('target_id', $wareId)->whereNull('deleted_at')->count(),
            'the expired row must be replaced by a fresh, valid pack - not just deleted'
        );
        $this->assertSame(100000 - self::WARE_PRICE, $this->balance($buyer->id), 'the repurchase must actually charge the buyer');
    }

    /** Same fix, the send side: the receiver's old pack for this ware expired. */
    public function test_resending_an_item_whose_receivers_old_pack_expired_actually_completes_the_send(): void
    {
        $sender = $this->makeUser(['coin_balance' => 100000]);
        $receiver = $this->makeUser(['coin_balance' => 0]);
        Sanctum::actingAs($sender);
        $wareId = $this->ware(0, self::WARE_PRICE);

        DB::table('packs')->insert([
            'user_id' => $receiver->id, 'target_id' => $wareId, 'type' => 1, 'get_type' => 4,
            'num' => 1, 'price' => self::WARE_PRICE, 'expire' => now()->subDay()->timestamp,
            'receive_type' => 'send-ware', 'sender_id' => $sender->id,
            'created_at' => now()->subDays(30), 'updated_at' => now()->subDays(30),
        ]);

        $response = $this->postJson('/api/mall/send', ['ware_id' => $wareId, 'to_id' => $receiver->id, 'qty' => 1]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
        $this->assertSame(
            1,
            DB::table('packs')->where('user_id', $receiver->id)->where('target_id', $wareId)->whereNull('deleted_at')->count(),
            'the expired row must be replaced by a fresh pack for the receiver'
        );
        $this->assertSame(100000 - self::WARE_PRICE, $this->balance($sender->id), 'the resend must actually charge the sender');
    }
}
