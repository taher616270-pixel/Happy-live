<?php

namespace Modules\Mall\Tests\Feature\Regression;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Mall\Services\MallService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * v13 crawl 2026-11-05: GET mall/padding listed VIP 2's bubble (get_type 1, price 0) while mall/wares?type=5 did not. The question: can a plain user
 * buy it, or be sent it, through the store? No: a product the store lists and sells is enable = 1 with get_type 4 or 6 (EloquentWareCatalog::onSale / forSale);
 * a VIP product is get_type 1 and is neither listed by the store's lists nor bought or sent, whatever its price, kind or level.
 * mall/padding and mall/wabbleAll are catalogues the app reads to DRAW what people wear (every product of the kind, by id); they sell nothing.
 */
class VipOnlyItemIsNotSoldByTheStoreTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Mall\Tests\Support\OpensTheWallet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWallet();
    }

    private function user(int $coins): User
    {
        $u = User::factory()->create(['notification_id' => null]);
        DB::table('users')->where('id', $u->id)->update(['coin_balance' => $coins]);

        return $u->fresh();
    }

    private function ware(int $type, array $o = []): int
    {
        return (int) DB::table('wares')->insertGetId(array_merge([
            'type' => $type, 'get_type' => 1, 'name' => 'QA-vip-only', 'price' => 0, 'expire' => 7, 'enable' => 1,
            'level' => 2, 'num' => 0, 'created_at' => now(), 'updated_at' => now(),
        ], $o));
    }

    /** the level gate is a second lock on a product with a level; one with none (level null / 0) is held by get_type alone */
    public static function kinds(): array
    {
        $out = [];
        foreach ([4, 5, 6, 7, 12, 28] as $type) {
            foreach ([2, 0, null] as $level) {
                $out["kind {$type} level " . var_export($level, true)] = [$type, $level];
            }
        }

        return $out;
    }

    #[DataProvider('kinds')]
    public function test_a_plain_user_cannot_buy_or_be_sent_a_vip_item(int $type, ?int $level): void
    {
        $id = $this->ware($type, ['level' => $level]);
        $payer = $this->user(100000);
        $receiver = $this->user(0);
        $mall = app(MallService::class);

        $this->assertSame(404, $mall->buyWares($payer, (string) $id, 1)->getStatusCode(), 'buy');
        $this->assertSame(404, $mall->sendWare($payer, (string) $id, (string) $receiver->id, 1)->getStatusCode(), 'send');
        $this->assertSame(404, $mall->sendWare($payer, (string) $id, (string) $payer->id, 1)->getStatusCode(), 'send to oneself');

        $this->assertSame(0, DB::table('packs')->whereIn('user_id', [$payer->id, $receiver->id])->count(), 'a pack was granted');
        $this->assertSame(100000, (int) DB::table('users')->where('id', $payer->id)->value('coin_balance'));
        $this->assertNotContains($id, $mall->getWares($payer->id, $type)->pluck('id')->all(), 'the store list shows it');
    }

    public function test_the_control_a_store_item_of_the_same_shape_is_listed_and_sold(): void
    {
        $id = $this->ware(5, ['get_type' => 4, 'level' => null, 'price' => 10]);
        $payer = $this->user(100);
        $mall = app(MallService::class);

        $this->assertContains($id, $mall->getWares($payer->id, 5)->pluck('id')->all());
        $this->assertSame(200, $mall->buyWares($payer, (string) $id, 1)->getStatusCode());
    }
}
