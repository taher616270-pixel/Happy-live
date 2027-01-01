<?php

namespace Modules\Vip\Tests\Feature\Purchases;

use App\Facades\CustomNotification;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\User;
use App\Support\FeatureCalls;
use App\Support\Identity\UserNumber;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\Vip\Entities\OVip;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The owner's decision: buying the same VIP level twice gives two separate subscriptions that are never merged ("because they are sent"):
 * each keeps its own 30 days, one can be worn while the other is sent to a friend. Nothing here needs the store.
 */
class VipBoughtTwiceStaysTwoTest extends RegressionTestCase
{
    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::fake();
        CustomNotification::spy();
        DB::table('app_features')->update(['status' => 1]);
        Cache::flush();
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        $this->buyer = $this->makeUser(['coin_balance' => 5000, 'type_user' => 0] + $this->phone());
        Sanctum::actingAs($this->buyer);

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

    private function phone(): array
    {
        return \Illuminate\Support\Facades\Schema::hasColumn('users', 'phone') ? ['phone' => '+2010' . random_int(10000000, 99999999)] : [];
    }

    private function oVip(): OVip
    {
        return OVip::create([
            'name' => 'QA-TWICE-' . uniqid(), 'level' => ((int) DB::table('o_vips')->max('level')) + 1, 'price' => 1000,
            'expire' => 30, 'img' => 'qa/vip.png',
        ]);
    }

    /** @return list<int> the buyer's subscription ids of the level, oldest first */
    private function rowsOf(User $u, OVip $vip): array
    {
        return DB::table('users_vips')->where('user_id', $u->id)->where('vip_id', $vip->id)->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all();
    }

    public function test_two_purchases_of_one_level_are_two_separate_subscriptions_that_are_not_merged(): void
    {
        $vip = $this->oVip();

        $this->withHeaders(['Idempotency-Key' => 'twice-1-' . uniqid()])->postJson('/api/vips/buyVip', ['vip_id' => $vip->id, 'type' => '0'])->assertStatus(201);
        $this->withHeaders(['Idempotency-Key' => 'twice-2-' . uniqid()])->postJson('/api/vips/buyVip', ['vip_id' => $vip->id, 'type' => '0'])->assertStatus(201);

        $ids = $this->rowsOf($this->buyer, $vip);
        $this->assertCount(2, $ids, 'two purchases were merged into one row');
        $this->assertSame(3000, (int) DB::table('users')->where('id', $this->buyer->id)->value('coin_balance'), 'each purchase is charged on its own');
        foreach ($ids as $id) {
            $row = DB::table('users_vips')->where('id', $id)->first();
            $this->assertSame(30, (int) $row->days, 'each keeps its own 30 days, none was stacked to 60');
            $this->assertSame(1, (int) $row->qty);
            $this->assertNull($row->expire, 'unopened: the clock starts at the first use');
            $this->assertSame(0, (int) $row->is_used);
        }
    }

    public function test_one_of_two_purchases_is_worn_and_the_other_is_sent_to_a_friend(): void
    {
        $vip = $this->oVip();
        $friend = $this->makeUser(['coin_balance' => 0, 'type_user' => 0] + $this->phone());
        $this->withHeaders(['Idempotency-Key' => 'ws-1-' . uniqid()])->postJson('/api/vips/buyVip', ['vip_id' => $vip->id, 'type' => '0'])->assertStatus(201);
        $this->withHeaders(['Idempotency-Key' => 'ws-2-' . uniqid()])->postJson('/api/vips/buyVip', ['vip_id' => $vip->id, 'type' => '0'])->assertStatus(201);
        [$worn, $sent] = $this->rowsOf($this->buyer, $vip);

        $this->postJson('/api/vips/use', ['vip_id' => $worn, 'type' => 1])->assertStatus(200);
        $this->postJson('/api/vips/send-to-user', ['vip_id' => $sent, 'to_user_id' => $friend->id])->assertStatus(200);

        $wornRow = DB::table('users_vips')->where('id', $worn)->first();
        $this->assertSame($this->buyer->id, (int) $wornRow->user_id);
        $this->assertSame(1, (int) $wornRow->is_used);
        $this->assertNotNull($wornRow->expire, 'the worn one started its own 30 days');
        $this->assertEqualsWithDelta(30, ((int) $wornRow->expire - time()) / 86400, 0.01);

        $sentRow = DB::table('users_vips')->where('id', $sent)->first();
        $this->assertSame($friend->id, (int) $sentRow->user_id, 'the second purchase went to the friend');
        $this->assertSame('send-vip', $sentRow->receive_type);
        $this->assertSame(0, (int) $sentRow->is_used);
        $this->assertNull($sentRow->expire, 'it reaches the friend unopened, with its own 30 days');
        $this->assertSame(30, (int) $sentRow->days);

        $this->assertSame([$worn], $this->rowsOf($this->buyer, $vip), 'the buyer keeps only the one he wears');
        $this->assertSame([$sent], $this->rowsOf($friend, $vip));
    }

    public function test_the_one_that_is_worn_cannot_be_sent(): void
    {
        $vip = $this->oVip();
        $friend = $this->makeUser(['coin_balance' => 0, 'type_user' => 0] + $this->phone());
        $this->withHeaders(['Idempotency-Key' => 'ns-1-' . uniqid()])->postJson('/api/vips/buyVip', ['vip_id' => $vip->id, 'type' => '0'])->assertStatus(201);
        [$worn] = $this->rowsOf($this->buyer, $vip);
        $this->postJson('/api/vips/use', ['vip_id' => $worn, 'type' => 1])->assertStatus(200);

        $this->postJson('/api/vips/send-to-user', ['vip_id' => $worn, 'to_user_id' => $friend->id])->assertStatus(400);

        $this->assertSame([$worn], $this->rowsOf($this->buyer, $vip));
        $this->assertSame([], $this->rowsOf($friend, $vip));
    }
}
