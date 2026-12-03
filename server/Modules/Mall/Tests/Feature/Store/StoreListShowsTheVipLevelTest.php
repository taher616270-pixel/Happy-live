<?php

namespace Modules\Mall\Tests\Feature\Store;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Owner 2026-11-16: a product that needs a VIP level says so on its card before the user buys. The list of GET mall/wares carries `vip_level`
 * (the product's own `level` column: 0 = open to everyone), read from the rows the list already loads: no query per product. A purchase without
 * the level is refused in the reader's language with the level in the text, before a coin moves.
 */
#[\PHPUnit\Framework\Attributes\Group('needs:Wallet')]
class StoreListShowsTheVipLevelTest extends RegressionTestCase
{
    use \Modules\Mall\Tests\Support\OpensTheWallet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWallet();
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);
        \App\Support\FeatureSwitch::flush();
    }

    private function ware(int $level, int $type = 4, int $price = 44): int
    {
        return (int) DB::table('wares')->insertGetId([
            'name' => 'QA-vip-' . uniqid(), 'enable' => 1, 'level' => $level, 'exp' => 0, 'type' => $type, 'get_type' => 4,
            'price' => $price, 'expire' => 30, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_list_says_which_vip_level_each_product_needs(): void
    {
        $locked = $this->ware(1);
        $high = $this->ware(7);
        $open = $this->ware(0);
        Sanctum::actingAs($this->makeUser());

        $rows = collect($this->getJson('/api/mall/wares?type=4')->assertOk()->json('data'))->keyBy('id');

        $this->assertSame(1, $rows[$locked]['vip_level']);
        $this->assertSame(7, $rows[$high]['vip_level']);
        $this->assertSame(0, $rows[$open]['vip_level']);
    }

    public function test_a_product_with_no_level_set_says_zero(): void
    {
        $id = (int) DB::table('wares')->insertGetId([
            'name' => 'QA-vip-null', 'enable' => 1, 'level' => null, 'exp' => 0, 'type' => 4, 'get_type' => 4,
            'price' => 5, 'expire' => 30, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Sanctum::actingAs($this->makeUser());

        $row = collect($this->getJson('/api/mall/wares?type=4')->json('data'))->firstWhere('id', $id);

        $this->assertSame(0, $row['vip_level']);
    }

    public function test_the_level_costs_no_query_per_product(): void
    {
        Sanctum::actingAs($user = $this->makeUser());
        $this->ware(1);
        $this->ware(2);
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/api/mall/wares?type=4')->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $this->getJson('/api/mall/wares?type=4');   // warm the per-request caches
        $few = $count();
        for ($i = 0; $i < 12; $i++) {
            $this->ware($i % 5);
        }
        $many = $count();

        $this->assertSame($few, $many, 'the list asks the database a different number of times for 14 products than for 2');
    }

    public function test_buying_without_the_level_is_refused_with_the_level_in_the_text_in_both_languages(): void
    {
        $id = $this->ware(1, 4, 44);
        $user = $this->makeUser(['coin_balance' => 5000]);
        Sanctum::actingAs($user);

        foreach (['en' => 1, 'ar' => 2] as $locale => $qty) {   // a different quantity: an identical repeat inside the window is the idempotency guard's 409
            $response = $this->withHeaders(['X-localization' => $locale])->postJson('/api/mall/buy', ['ware_id' => $id, 'qty' => $qty]);
            $response->assertStatus(404);
            $message = (string) $response->json('message');
            $this->assertSame(__('mall::api.buyVip', ['level' => 1], $locale), $message);
            $this->assertStringContainsString('1', $message);
            $this->assertStringNotContainsString(':level', $message);
        }
        $this->assertSame(5000, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'), 'a refused purchase charges nothing');
        $this->assertSame(0, DB::table('packs')->where('user_id', $user->id)->where('target_id', $id)->count());
    }
}
