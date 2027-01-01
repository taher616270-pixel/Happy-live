<?php

namespace Modules\Vip\Tests\Feature\Center;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\Ban;
use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\Vip\Services\PrivilegeGate;
use Modules\Vip\Support\VipState;
use Tests\Feature\Regression\RegressionTestCase;

final class AdamVipCenterAdversarialTest extends RegressionTestCase
{
    use DatabaseTransactions;
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::fake();
        Cache::flush();
        DB::table('app_features')->update(['status' => 1]);
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        FeatureCalls::flush();
        FeatureCalls::register('wallet.coin_balance', 'qa', fn ($u) => (int) DB::table('users')->where('id', is_object($u) ? $u->id : $u)->value('coin_balance'));
        FeatureCalls::register('wallet.charge_coins', 'qa', function ($u, int $amount) {
            $id = is_object($u) ? $u->id : $u;
            $taken = DB::table('users')->where('id', $id)->where('coin_balance', '>=', $amount)->decrement('coin_balance', $amount);

            return $taken ? ['balance' => (int) DB::table('users')->where('id', $id)->value('coin_balance'), 'ledger_id' => 1, 'replayed' => false] : null;
        });
        FeatureCalls::register('wallet.insufficient_response', 'qa', fn (int $r, int $a) => response()->json(['success' => false], 407));
    }

    protected function tearDown(): void
    {
        FeatureCalls::flush();
        parent::tearDown();
    }

    private function u(array $a = []): User
    {
        return $this->makeUser($a + ['phone' => '+2010' . random_int(10000000, 99999999), 'coin_balance' => 5000]);
    }

    private function level(int $n, int $price = 1000): int
    {
        return (int) DB::table('o_vips')->insertGetId(['name' => "ADM-{$n}", 'level' => $n, 'price' => $price, 'expire' => 30, 'img' => 'x.png', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function row(User $user, int $vipId, int $level, array $over = []): int
    {
        return (int) DB::table('users_vips')->insertGetId($over + [
            'user_id' => $user->id, 'vip_id' => $vipId, 'level' => $level, 'type' => 1, 'qty' => 1, 'days' => 30, 'expire' => null,
            'is_used' => 0, 'using' => 0, 'num_used' => 0, 'dash_user_id' => 0, 'receive_type' => 'qa', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function ban(User $u): void
    {
        Ban::query()->create(['user_id' => $u->id, 'uid' => $u->uid, 'user_type' => 0, 'duration' => 10000, 'type' => 'normal', 'description_en' => 'x', 'description_ar' => 'x']);
        Cache::flush();
        $this->assertTrue(app(\App\Services\BanGuard::class)->accountBanned($u), 'precondition: the account is banned');
    }

    public function test_V1_send_to_banned_account(): void
    {
        $a = $this->u();
        $b = $this->u();
        $this->ban($b);
        $row = $this->row($a, $this->level(951), 951);
        Sanctum::actingAs($a);
        $r = $this->postJson('/api/vips/send-to-user', ['vip_id' => $row, 'to_user_id' => $b->id]);
        $this->assertNotSame(200, $r->status(), 'a banned account must not receive a gift (coin gifts refuse it)');
    }

    public function test_V2_buy_for_banned_account_takes_coins(): void
    {
        $a = $this->u();
        $b = $this->u();
        $this->ban($b);
        $v = $this->level(952);
        Sanctum::actingAs($a);
        $r = $this->withHeaders(['Idempotency-Key' => 'adm-' . uniqid()])->postJson('/api/vips/buyVip', ['vip_id' => $v, 'type' => 1, 'to_user_id' => $b->id]);
        $this->assertNotSame(201, $r->status(), 'coins spent on a banned account: ' . (int) DB::table('users')->where('id', $a->id)->value('coin_balance'));
    }

    public function test_V4_recipient_exact_public_number_wins_over_a_small_id_collision(): void
    {
        $x = $this->u();
        $y = $this->u();
        DB::table('users')->where('id', $y->id)->update(['uid' => (string) $x->id]);
        Sanctum::actingAs($this->u());
        $got = $this->getJson('/api/vips/recipient?number=' . $x->id)->assertOk()->json('data.user_id');
        $this->assertSame($y->id, $got, 'resolved to the small-id owner instead of the public-number owner (or arbitrary)');
    }

    public function test_V5_legacy_active_row_with_null_end_is_reported_active_but_holds_nothing(): void
    {
        $u = $this->u();
        $this->row($u, $this->level(953), 953, ['is_used' => 1, 'using' => 1, 'expire' => null]);
        Sanctum::actingAs($u);
        $state = $this->getJson('/api/vips/user/list')->assertOk()->json('data.0.state');
        PrivilegeGate::make()->forget();
        $holds = PrivilegeGate::make()->holds($u->fresh(), \Modules\Vip\Support\Privileges\PrivilegeKinds::ICON);
        $this->assertSame($holds, $state === VipState::ACTIVE, "state={$state} holds=" . var_export($holds, true));
    }

    public function test_G_guards_hold_self_missing_deleted_running_paused(): void
    {
        $a = $this->u();
        $b = $this->u();
        $gone = $this->u();
        $gone->delete();
        $v = $this->level(954);
        $bag = $this->row($a, $v, 954);
        $run = $this->row($a, $v, 954, ['is_used' => 1, 'using' => 1, 'expire' => time() + 999]);
        $paused = $this->row($a, $v, 954, ['using' => 1, 'expire' => time() + 999]);
        Sanctum::actingAs($a);
        foreach ([[$bag, $a->id], [$bag, 999999999], [$bag, $gone->id], [$run, $b->id], [$paused, $b->id]] as [$r, $to]) {
            $this->assertNotSame(200, $this->postJson('/api/vips/send-to-user', ['vip_id' => $r, 'to_user_id' => $to])->status(), "row {$r} to {$to}");
        }
        $this->assertSame(0, DB::table('vip_gift_logs')->count());
        Sanctum::actingAs($b);
        $this->assertNotSame(200, $this->postJson('/api/vips/send-to-user', ['vip_id' => $bag, 'to_user_id' => $b->id])->status());
        $this->assertNotSame(200, $this->postJson('/api/vips/send-to-user', ['vip_id' => $bag, 'to_user_id' => $a->id])->status());
        Sanctum::actingAs($a);
        $this->postJson('/api/vips/send-to-user', ['vip_id' => $bag, 'to_user_id' => $b->id])->assertOk();
        $this->assertNotSame(200, $this->postJson('/api/vips/send-to-user', ['vip_id' => $bag, 'to_user_id' => $this->u()->id])->status());
        $this->assertSame(1, DB::table('vip_gift_logs')->count());
    }

    public function test_B_buy_guards_price_and_gift_log(): void
    {
        $a = $this->u();
        $b = $this->u();
        Sanctum::actingAs($a);
        foreach ([0, -5] as $price) {
            $v = $this->level(960 + abs($price), $price);
            $r = $this->withHeaders(['Idempotency-Key' => 'adm-' . uniqid()])->postJson('/api/vips/buyVip', ['vip_id' => $v, 'type' => 0]);
            $this->assertNotSame(201, $r->status());
        }
        $this->assertSame(5000, (int) DB::table('users')->where('id', $a->id)->value('coin_balance'));
        $v = $this->level(970);
        $this->withHeaders(['Idempotency-Key' => 'adm-' . uniqid()])->postJson('/api/vips/buyVip', ['vip_id' => $v, 'type' => 1, 'to_user_id' => $b->id, 'qty' => 2])->assertStatus(201);
        $this->assertSame(3000, (int) DB::table('users')->where('id', $a->id)->value('coin_balance'));
        $log = DB::table('vip_gift_logs')->get();
        $this->assertCount(1, $log);
        $this->assertSame($a->id, (int) $log[0]->sender_id);
        $this->assertSame($b->id, (int) $log[0]->recipient_id);
        $this->withHeaders(['Idempotency-Key' => 'adm-' . uniqid()])->postJson('/api/vips/buyVip', ['vip_id' => $v, 'type' => 0])->assertStatus(201);
        $this->assertSame(1, DB::table('vip_gift_logs')->count());
        $r = $this->withHeaders(['Idempotency-Key' => 'adm-' . uniqid()])->postJson('/api/vips/buyVip', ['vip_id' => $v, 'type' => 1, 'to_user_id' => $a->id]);
        $this->assertNotSame(201, $r->status());
        Sanctum::actingAs($this->u());
        $this->assertSame([], $this->getJson('/api/vips/gifts?user_id=' . $a->id . '&sender_id=' . $a->id)->json('data'));
    }
}
