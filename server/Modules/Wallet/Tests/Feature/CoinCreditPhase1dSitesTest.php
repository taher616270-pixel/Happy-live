<?php

namespace Modules\Wallet\Tests\Feature;

use Modules\Wallet\Enum\UserCoinLogType;
use App\Models\User;
use Modules\Wallet\Services\Ledger\CoinCredit;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Mockery;
use Tests\TestCase;

/**
 * #638 phase 1d: the non-payment `increment('coin_balance', n)` sites credit through CoinCredit / CoinBalance. The old shape wrote
 * the ledger "before" from a number read earlier (a stale model, or a lock on a different read), left a NULL balance NULL,
 * raised no new_gift and cleared no cache. Each test builds that shape on purpose: a NULL balance, a balance that was
 * spent down after the model was loaded, a stale cache entry.
 */
class CoinCreditPhase1dSitesTest extends TestCase
{
    use DatabaseTransactions;

    private function user(?int $coinBalance): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'i638d-' . uniqid(), 'uid' => 'I638D' . random_int(100000, 999999), 'coin_balance' => $coinBalance, 'new_gift' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function row(User|int $u): object
    {
        return DB::table('users')->where('id', $u instanceof User ? $u->id : $u)->first();
    }

    private function ledger(User $u, UserCoinLogType $type)
    {
        return DB::table('user_coin_logs')->where('user_id', $u->id)->where('type', $type->value)->get();
    }

    /** the balance, the gift badge, the cache and ONE ledger line whose "before" is the live balance */
    private function assertCredited(User $u, UserCoinLogType $type, int $before, int $coins): void
    {
        $this->assertEquals($before + $coins, $this->row($u)->coin_balance, 'the credit did not land on the live balance');
        $this->assertEquals(1, $this->row($u)->new_gift);
        $this->assertNull(Cache::get("data_user_{$u->id}"), 'the cached user payload survived');
        $lines = $this->ledger($u, $type);
        $this->assertCount(1, $lines);
        $this->assertEquals($coins, $lines[0]->amount);
        $this->assertEquals($before, $lines[0]->amount_before, 'the ledger "before" must be the live balance the credit landed on');
    }

    /** the same, for a site that writes no ledger line of its own (CoinBalance::add) */
    private function assertAddedWithoutLedger(User $u, int $before, int $coins): void
    {
        $this->assertEquals($before + $coins, $this->row($u)->coin_balance);
        $this->assertEquals(1, $this->row($u)->new_gift);
        $this->assertNull(Cache::get("data_user_{$u->id}"));
        $this->assertCount(0, DB::table('user_coin_logs')->where('user_id', $u->id)->get());
    }

    /** a balance that was spent down after the model was loaded, and a stale cache entry */
    private function staleUser(): User
    {
        $u = $this->user(1000);
        Cache::put("data_user_{$u->id}", 'stale', 600);
        DB::table('users')->where('id', $u->id)->decrement('coin_balance', 900);

        return $u;
    }

    private function nullUser(): User
    {
        $u = $this->user(null);
        Cache::put("data_user_{$u->id}", 'stale', 600);

        return $u;
    }

    // ------------------------------------------------------------------ CoinCredit::creditIfPositive

    public function test_credit_if_positive_skips_what_is_not_a_positive_number_and_pays_what_is(): void
    {
        $u = $this->user(10);

        foreach ([0, '0', -5, 'abc', null, '', [], '1e', -0.5] as $bad) {
            $this->assertNull(CoinCredit::creditIfPositive($u, $bad, UserCoinLogType::CHARGE_EVENT, 'test'));
        }
        $this->assertEquals(10, $this->row($u)->coin_balance);
        $this->assertCount(0, $this->ledger($u, UserCoinLogType::CHARGE_EVENT));

        $this->assertEquals(35, CoinCredit::creditIfPositive($u, '25', UserCoinLogType::CHARGE_EVENT, 'test'));
        $this->assertCount(1, $this->ledger($u, UserCoinLogType::CHARGE_EVENT));
    }

    public function test_credit_if_positive_with_no_type_writes_no_ledger_line(): void
    {
        $u = $this->nullUser();

        CoinCredit::creditIfPositive($u, 7, null, 'test');

        $this->assertAddedWithoutLedger($u, 0, 7);
    }

    public function test_the_item_name_override_reaches_the_ledger_line(): void
    {
        $u = $this->user(0);

        CoinCredit::credit($u, 5, UserCoinLogType::CP, 'cps');

        $this->assertSame('cps', $this->ledger($u, UserCoinLogType::CP)[0]->item_name);
    }

    // ------------------------------------------------------------------ CP

    private function cpAssign(User $one, User $two, $coins): void
    {
        $one->setRelation('profile', (object) ['gender' => 1]);
        $two->setRelation('profile', (object) ['gender' => 2]);
        $svc = new \Modules\CP\Http\Services\CpService(app(\Modules\CP\Repositories\CpRepository::class));
        $ctx = new \ReflectionProperty($svc, 'prizeContext');
        $ctx->setAccessible(true);
        $ctx->setValue($svc, ['cp_id' => 1, 'level' => 1]);
        $m = new \ReflectionMethod($svc, 'assignCoins');
        $m->setAccessible(true);
        $m->invoke($svc, (object) ['id' => 1, 'item_id' => $coins, 'gender' => 'all'], $one, $two);
    }

    public function test_a_cp_level_coin_reward_lands_on_the_live_balance_and_reaches_a_null_balance(): void
    {
        $one = $this->staleUser();
        $two = $this->nullUser();

        $this->cpAssign($one, $two, 50);

        $this->assertCredited($one, UserCoinLogType::CP, 100, 50);
        $this->assertCredited($two, UserCoinLogType::CP, 0, 50);
        $this->assertSame('cps', $this->ledger($one, UserCoinLogType::CP)[0]->item_name, 'the ledger item name of this reward is "cps"');
    }

    public function test_a_cp_level_coin_reward_that_is_not_a_positive_number_is_skipped_without_an_exception(): void
    {
        $one = $this->user(5);
        $two = $this->user(5);

        $this->cpAssign($one, $two, -9);

        $this->assertEquals(5, $this->row($one)->coin_balance);
        $this->assertCount(0, $this->ledger($one, UserCoinLogType::CP));
    }

    public function test_rejecting_a_cp_request_refunds_the_sender_on_the_live_balance(): void
    {
        $sender = $this->staleUser();
        $receiver = $this->user(0);
        $relation = DB::table('cp_relations')->insertGetId(['title' => 'r', 'price' => 80, 'type' => 'friend', 'created_at' => now(), 'updated_at' => now()]);
        $cp = DB::table('cps')->insertGetId([
            'cp_relation_id' => $relation, 'user_one_id' => $sender->id, 'user_two_id' => $receiver->id, 'status' => 0, 'price' => 80,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $message = DB::table('chat_messages')->insertGetId([
            'type' => 'CP', 'message' => json_encode(['id' => $cp]), 'status' => 'sended', 'created_at' => now(), 'updated_at' => now(),
        ]);
        (app()->instance(\Modules\CP\Services\CoupleNotifier::class, app(\Modules\CP\Services\CoupleNotifier::class) instanceof \Mockery\MockInterface ? app(\Modules\CP\Services\CoupleNotifier::class) : \Mockery::mock(\Modules\CP\Services\CoupleNotifier::class)))->shouldReceive('cpAction')->once();

        $request = Request::create('/x', 'POST', ['message_id' => $message, 'cp_id' => $cp, 'status' => 2]);
        $request->setUserResolver(fn () => $receiver);
        app(\Modules\CP\Http\Services\CpserviceCo::class)->respondToRequest($request);

        $this->assertCredited($sender, UserCoinLogType::CP, 100, 80);
    }

    // ------------------------------------------------------------------ agency / BD

    public function test_an_agency_to_user_transfer_writes_the_app_charge_line_on_the_live_balance(): void
    {
        $owner = User::factory()->create(['notification_id' => null]);
        $receiver = $this->staleUser();
        DB::table('agencies')->insert([
            'name' => 'i638d-' . uniqid(), 'type' => 2, 'Shipping_agency' => 1, 'owner_id' => 0, 'app_owner_id' => $owner->id,
            'is_frozen' => 0, 'status' => 1, 'coins' => 1000, 'created_at' => now(), 'updated_at' => now(),
        ]);

        app(\Modules\PaymentGateways\Services\ChargeRepoService::class)->chargeAgencyToAnother($owner, new Request(['type' => 'user', 'id' => $receiver->id, 'amount' => 25]));

        $this->assertCredited($receiver, UserCoinLogType::APP_CHARGE, 100, 25);
    }
}
