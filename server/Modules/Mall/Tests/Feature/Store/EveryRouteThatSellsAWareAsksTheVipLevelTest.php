<?php

namespace Modules\Mall\Tests\Feature\Store;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Support\UserPayload;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * A product with `level` is sold to a holder of that VIP level only, on EVERY route that charges for a ware: the store (POST mall/buy) and the
 * couple-slots card (POST buy-sets through the SeatCards port), which used to skip the gate and take the coins of a user with no VIP. The refusal comes
 * before any coin moves, and the two routes give the same answer (404 with `mall::api.buyVip`).
 */
#[\PHPUnit\Framework\Attributes\Group('needs:Wallet')]
class EveryRouteThatSellsAWareAsksTheVipLevelTest extends RegressionTestCase
{
    use \Modules\Mall\Tests\Support\OpensTheWallet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWallet();
        \Illuminate\Support\Facades\Queue::fake();
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);
        \App\Support\FeatureSwitch::flush();
    }

    private function holdsVip(bool $holds): void
    {
        UserPayload::register('membership_held', 'vip', fn ($uid, $r, $ctx) => $holds);
    }

    private function ware(int $type, int $level): int
    {
        return (int) DB::table('wares')->insertGetId([
            'name' => 'QA-gate-' . uniqid(), 'enable' => 1, 'level' => $level, 'exp' => 0, 'type' => $type, 'get_type' => 4,
            'price' => 100, 'expire' => 30, 'num' => $type === 100 ? 6 : 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** what POST buy-sets answers: the CP controller's own method, called as the route calls it (the CP feature may be off in this checkout, its routes with it) */
    private function buySets(int $wareId, string $locale = 'en')
    {
        app()->setLocale($locale);
        $response = app(\Modules\CP\Http\Controllers\Api\CpController::class)->extendCard(\Illuminate\Http\Request::create('/api/buy-sets', 'POST', ['ware_id' => $wareId]));

        return \Illuminate\Testing\TestResponse::fromBaseResponse($response);
    }

    public function test_a_level_locked_seats_card_is_refused_without_the_level_and_no_coin_moves(): void
    {
        $this->holdsVip(false);
        $id = $this->ware(100, 5);
        $user = $this->makeUser(['coin_balance' => 5000]);
        Sanctum::actingAs($user);

        foreach (['en', 'ar'] as $locale) {
            $r = $this->buySets($id, $locale);
            $r->assertStatus(404);
            $this->assertSame(__('mall::api.buyVip', ['level' => 5], $locale), $r->json('message'));
        }
        $this->assertSame(5000, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'));
        $this->assertSame(0, DB::table('packs')->where('user_id', $user->id)->count());
    }

    public function test_the_port_answers_level_required_with_the_level(): void
    {
        $this->holdsVip(false);
        $id = $this->ware(100, 5);
        $user = $this->makeUser(['coin_balance' => 5000]);

        $sale = app(\Modules\Mall\Contracts\SeatCards::class)->sell($user, $id);

        $this->assertSame(\Modules\Mall\Contracts\SeatCards::LEVEL_REQUIRED, $sale['result']);
        $this->assertSame(5, $sale['level']);
    }

    public function test_a_holder_of_the_level_buys_the_seats_card(): void
    {
        $this->holdsVip(true);
        $id = $this->ware(100, 5);
        $user = $this->makeUser(['coin_balance' => 5000]);
        Sanctum::actingAs($user);

        $this->buySets($id)->assertOk();

        $this->assertSame(4900, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'));
        $this->assertSame(1, DB::table('packs')->where('user_id', $user->id)->where('target_id', $id)->count());
    }

    public function test_a_holder_of_the_level_buys_from_the_store(): void
    {
        $this->holdsVip(true);
        $id = $this->ware(4, 5);
        $user = $this->makeUser(['coin_balance' => 5000]);
        Sanctum::actingAs($user);

        $this->postJson('/api/mall/buy', ['ware_id' => $id])->assertOk();

        $this->assertSame(4900, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'));
        $this->assertSame(1, DB::table('packs')->where('user_id', $user->id)->where('target_id', $id)->count());
    }
}
