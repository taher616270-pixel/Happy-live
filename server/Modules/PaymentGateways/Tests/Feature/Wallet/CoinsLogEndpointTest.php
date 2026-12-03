<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Wallet;

use Modules\PaymentGateways\Http\Controllers\Api\V1\ChargeController;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\Wallet\Http\Controllers\Api\CoinsLogController;
use Tests\TestCase;

/**
 * GET api/coins-log, the wallet's coin record, now served by Modules/Wallet (it was ChargeController@coinsLog).
 *
 * The record is the signed-in user's own ledger: another user's rows never show, a `user_id` in the query is ignored, newest first,
 * 15 a page, `search_key` narrows by type or item name, the old raw word "rewards" is translated, and the amount keeps its sign.
 * Nothing here writes a balance: the feature reads the ledger only.
 */
final class CoinsLogEndpointTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int,string> one token per user: a second token would make the first one "another device" (505) */
    private array $tokens = [];

    private function asUser(User $user): self
    {
        $this->tokens[$user->id] ??= $user->createToken('wallet-test')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);

        return $this->withHeader('Authorization', 'Bearer ' . $this->tokens[$user->id]);
    }

    private function row(int $userId, int $amount, string $type = 'app_charge', ?string $item = null, int $before = 0, ?string $at = null): int
    {
        return (int) DB::table('user_coin_logs')->insertGetId([
            'user_id' => $userId,
            'type' => $type,
            'sub_type' => 'wallet-test',
            'item_name' => $item,
            'amount' => $amount,
            'amount_before' => $before,
            'from_date' => now(),
            'to_date' => now(),
            'created_at' => $at ?? now(),
            'updated_at' => $at ?? now(),
        ]);
    }

    public function test_the_route_is_served_by_the_wallet_module_and_the_base_controller_no_longer_has_it(): void
    {
        $route = Route::getRoutes()->match(\Illuminate\Http\Request::create('/api/coins-log', 'GET'));

        $this->assertSame(CoinsLogController::class . '@index', $route->getActionName());
        $this->assertFalse(method_exists(ChargeController::class, 'coinsLog'), 'the base keeps no second copy of the endpoint');
        $this->assertSame(['api', 'auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'], $route->gatherMiddleware());
    }

    public function test_only_the_signed_in_users_own_rows_show_even_when_another_id_is_asked_for(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $this->row($me->id, 111);
        $this->row($other->id, 222);

        $res = $this->asUser($me)->getJson('/api/coins-log?user_id=' . $other->id);

        $res->assertOk();
        $amounts = collect($res->json('data'))->pluck('amount')->all();
        $this->assertSame([111], $amounts);
    }

    public function test_it_needs_a_signed_in_user(): void
    {
        $this->getJson('/api/coins-log')->assertUnauthorized();
    }

    public function test_newest_first_fifteen_a_page_and_the_second_page_has_the_rest(): void
    {
        $me = User::factory()->create();
        for ($i = 1; $i <= 17; $i++) {
            $this->row($me->id, $i);
        }

        $first = $this->asUser($me)->getJson('/api/coins-log')->assertOk();
        $this->assertCount(15, $first->json('data'));
        $this->assertSame(17, $first->json('data.0.amount'), 'the newest row is first');
        $this->assertSame(3, $first->json('data.14.amount'));

        $second = $this->asUser($me)->getJson('/api/coins-log?page=2')->assertOk();
        $this->assertSame([2, 1], collect($second->json('data'))->pluck('amount')->all());
    }

    public function test_the_search_key_narrows_by_type_or_item_name(): void
    {
        $me = User::factory()->create();
        $this->row($me->id, 10, 'app_charge', 'package');
        $this->row($me->id, -5, 'gift', 'rose');
        $this->row($me->id, -7, 'gift', 'ring');

        $byType = $this->asUser($me)->getJson('/api/coins-log?search_key=gift')->assertOk();
        $this->assertEqualsCanonicalizing([-5, -7], collect($byType->json('data'))->pluck('amount')->all());

        $byItem = $this->asUser($me)->getJson('/api/coins-log?search_key=rose')->assertOk();
        $this->assertSame([-5], collect($byItem->json('data'))->pluck('amount')->all());
    }

    public function test_the_row_keeps_its_sign_and_the_old_rewards_word_is_translated(): void
    {
        $me = User::factory()->create();
        // a minute apart: the list is newest first, and two rows of the same second have no order to judge
        $this->row($me->id, 50, 'cashback', 'rewards', 10, now()->subMinute()->toDateTimeString());
        $this->row($me->id, -30, 'lucky_gift', 'rose', 60);

        App::setLocale('en');
        $rows = $this->asUser($me)->getJson('/api/coins-log')->assertOk()->json('data');

        $debit = $rows[0];
        $credit = $rows[1];
        $this->assertSame(-30, $debit['amount']);
        $this->assertFalse($debit['is_credit']);
        $this->assertSame('rose', $debit['item_name']);
        $this->assertSame(50, $credit['amount']);
        $this->assertTrue($credit['is_credit']);
        $this->assertSame('Reward', $credit['item_name'], 'the raw word "rewards" is never shown');
        $this->assertSame(10.0, (float) $credit['amount_before']);
        $this->assertSame(['id', 'type', 'title', 'sub_type', 'item_name', 'amount', 'amount_before', 'is_credit', 'created_at'], array_keys($credit));
    }

    public function test_reading_the_record_changes_no_balance_and_no_ledger_row(): void
    {
        $me = User::factory()->create(['coin_balance' => 500]);
        $this->row($me->id, 100);
        $rowsBefore = DB::table('user_coin_logs')->where('user_id', $me->id)->count();

        $this->asUser($me)->getJson('/api/coins-log')->assertOk();

        $this->assertSame(500, (int) DB::table('users')->where('id', $me->id)->value('coin_balance'));
        $this->assertSame($rowsBefore, DB::table('user_coin_logs')->where('user_id', $me->id)->count());
    }
}
