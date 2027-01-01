<?php

namespace Modules\Vip\Tests\Feature\Purchases;

use App\Facades\CustomNotification;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * #284 follow-up (adversarial re-review, mutation M7): the inline qty
 * validation added to VipController::buyVip() had no HTTP test of its own -
 * the sibling `buy-vip-percentage` route (since removed)
 * route. Removing that validation block fails no test: qty=2.5 would have
 * paid for 2.5 units (2500 coins for a 90-day grant off a 1000-coin/30-day
 * vip - PHP happily multiplies a float qty into $total), qty=13/qty=0 would
 * pass straight through to the service (0 falls back to `?: 1` inside
 * VipService::buyVip(), silently buying one unit instead of refusing an
 * obviously-wrong request), and qty='abc' would 500 instead of 422ing
 * (`$vip->price * 'abc'` is a TypeError in PHP 8).
 */
class BuyVipQuantityValidationTest extends RegressionTestCase
{
    use \Modules\Vip\Tests\Support\NeedsTables;

    private const START_BALANCE = 100000;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->needsTheWallet();

        Queue::fake();
        Http::fake();
        CustomNotification::spy();

        DB::table('app_features')->update(['status' => 1]);
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);

        $this->buyer = $this->makeUser(['coin_balance' => self::START_BALANCE, 'type_user' => 0]);
        Sanctum::actingAs($this->buyer);
    }

    private function oVip(int $price = 1000): int
    {
        return (int) DB::table('o_vips')->insertGetId([
            'name'       => 'QA-284-BUYVIP',
            'level'      => ((int) DB::table('o_vips')->max('level')) + 1,
            'price'      => $price,
            'expire'     => 30,
            'img'        => 'qa/vip.png',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @dataProvider badQuantities
     */
    public function test_a_bad_quantity_is_422_and_charges_nothing($badQty): void
    {
        $vipId = $this->oVip();

        $response = $this->postJson('/api/vips/buyVip', ['vip_id' => $vipId, 'type' => '0', 'qty' => $badQty]);

        $response->assertStatus(422, "qty=" . var_export($badQty, true) . " must be refused, got {$response->getStatusCode()}: {$response->getContent()}");
        $this->assertSame(
            self::START_BALANCE,
            (int) DB::table('users')->where('id', $this->buyer->id)->value('coin_balance'),
            'a refused qty must move no coins'
        );
        $this->assertSame(0, DB::table('users_vips')->where('user_id', $this->buyer->id)->count());
    }

    public static function badQuantities(): array
    {
        return [
            'negative'    => [-5],
            'fractional'  => [2.5],
            'over cap'    => [13],
            'zero'        => [0],
            'non-numeric' => ['abc'],
        ];
    }

    /**
     * The validation is additive, not a regression: a legitimate qty inside
     * [1, 12] still buys normally.
     */
    public function test_a_valid_quantity_still_purchases_normally(): void
    {
        $vipId = $this->oVip(1000);

        $response = $this->postJson('/api/vips/buyVip', ['vip_id' => $vipId, 'type' => '0', 'qty' => 3]);

        $response->assertStatus(201);
        $this->assertSame(self::START_BALANCE - 3000, (int) DB::table('users')->where('id', $this->buyer->id)->value('coin_balance'));
        $this->assertSame(1, DB::table('users_vips')->where('user_id', $this->buyer->id)->count());
    }
}
