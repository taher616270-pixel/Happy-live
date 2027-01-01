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
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Helpers\VipCommon;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The money and ownership guards of the VIP sale, each one proved on its own on a wallet that answers its calls (no store needed):
 * a charge that comes back empty grants nothing, a gift to yourself is refused, a VIP is sent only by its holder and only when it is
 * not running, the buy route is idempotent, a level id that is not a number is refused, and a level with no price is never sold.
 */
class VipMoneyGuardsTest extends RegressionTestCase
{
    private User $buyer;

    /** @var list<array> */
    private array $charges = [];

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
        $this->walletAnswers();
    }

    protected function tearDown(): void
    {
        $parts = new \ReflectionProperty(\App\Support\UserPayload::class, 'parts');
        $all = $parts->getValue();
        if (($all['uid']['owner'] ?? null) === 'vip') {
            unset($all['uid']);
            $parts->setValue(null, $all);
        }
        FeatureCalls::flush();   // the next test boots with the real registrations, not this test's stand-ins
        parent::tearDown();
    }

    /** the accounts of these tests carry a phone where the users table has the column (a gift needs none, owner 2026-11-30) */
    private function phone(): array
    {
        return \Illuminate\Support\Facades\Schema::hasColumn('users', 'phone') ? ['phone' => '+2010' . random_int(10000000, 99999999)] : [];
    }

    /** a real balance and a real conditional debit behind the three wallet calls */
    private function walletAnswers(): void
    {
        FeatureCalls::flush();
        $id = fn ($u) => is_object($u) ? $u->id : $u;
        FeatureCalls::register('wallet.coin_balance', 'qa', fn ($u) => (int) DB::table('users')->where('id', $id($u))->value('coin_balance'));
        FeatureCalls::register('wallet.charge_coins', 'qa', function ($u, int $amount, string $reason, string $key, ?string $name = null) use ($id) {
            $this->charges[] = [$reason, $amount, $key];
            $taken = DB::table('users')->where('id', $id($u))->where('coin_balance', '>=', $amount)->decrement('coin_balance', $amount);

            return $taken ? ['balance' => (int) DB::table('users')->where('id', $id($u))->value('coin_balance'), 'ledger_id' => 1, 'replayed' => false] : null;
        });
        FeatureCalls::register('wallet.insufficient_response', 'qa', fn (int $r, int $a) => response()->json(['success' => false, 'required' => $r, 'available' => $a], 407));
    }

    private function oVip(int $price = 1000): OVip
    {
        return OVip::create([
            'name' => 'QA-GUARD-' . uniqid(), 'level' => ((int) DB::table('o_vips')->max('level')) + 1, 'price' => $price,
            'expire' => 30, 'img' => 'qa/vip.png',
        ]);
    }

    private function balance(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    private function rows(User $u): int
    {
        return DB::table('users_vips')->where('user_id', $u->id)->count();
    }

    private function grant(OVip $vip, User $to): UserVip
    {
        VipCommon::createUserVip($vip, $to, 30, null, '', 1, 0, 100, 'buy-vip', null, 0);

        return UserVip::where('user_id', $to->id)->latest('id')->firstOrFail();
    }

    public function test_a_charge_that_comes_back_empty_grants_no_vip(): void
    {
        $vip = $this->oVip(1000);
        FeatureCalls::register('wallet.coin_balance', 'qa', fn () => 999999);   // the balance gate passes ...
        FeatureCalls::register('wallet.charge_coins', 'qa', fn (...$a) => null); // ... and the coins were spent in between: the charge takes nothing

        $r = $this->postJson('/api/vips/buyVip', ['vip_id' => $vip->id, 'type' => '0']);

        $this->assertSame(407, $r->status());
        $this->assertSame(0, $this->rows($this->buyer), 'a VIP was given for coins that were never taken');
    }

    public function test_a_gift_to_yourself_is_refused_and_a_gift_to_another_charges_the_sender_only(): void
    {
        $vip = $this->oVip(1000);
        $other = $this->makeUser(['coin_balance' => 10, 'type_user' => 0] + $this->phone());

        $self = $this->postJson('/api/vips/buyVip', ['vip_id' => $vip->id, 'type' => '1', 'to_user_id' => $this->buyer->id]);
        $this->assertGreaterThanOrEqual(400, $self->status());
        $this->assertSame(5000, $this->balance($this->buyer));
        $this->assertSame([], $this->charges, 'the coins moved for a gift to yourself');
        $this->assertSame(0, $this->rows($this->buyer));

        $this->postJson('/api/vips/buyVip', ['vip_id' => $vip->id, 'type' => '1', 'to_user_id' => $other->id])->assertStatus(201);
        $this->assertSame(4000, $this->balance($this->buyer));
        $this->assertSame(10, $this->balance($other));
        $this->assertSame(1, $this->rows($other));
        $this->assertSame(0, $this->rows($this->buyer));
    }

    public function test_a_gift_to_an_account_with_no_phone_goes_through_and_the_vip_is_recorded_for_the_receiver(): void
    {
        // owner 2026-11-30: the phone rule is gone; a VIP goes to any user
        $vip = $this->oVip(1000);
        $other = $this->makeUser(['coin_balance' => 10, 'type_user' => 0] + (\Illuminate\Support\Facades\Schema::hasColumn('users', 'phone') ? ['phone' => ''] : []));

        $this->postJson('/api/vips/buyVip', ['vip_id' => $vip->id, 'type' => '1', 'to_user_id' => $other->id])->assertStatus(201);
        $this->assertSame(4000, $this->balance($this->buyer));
        $this->assertSame(1, $this->rows($other));
        $this->assertSame(0, $this->rows($this->buyer));
    }

    public function test_the_buy_route_charges_once_for_one_idempotency_key(): void
    {
        $vip = $this->oVip(1000);
        for ($i = 0; $i < 3; $i++) {
            $this->withHeaders(['Idempotency-Key' => 'same-key'])->postJson('/api/vips/buyVip', ['vip_id' => $vip->id, 'type' => '0']);
        }
        $this->assertSame(4000, $this->balance($this->buyer), 'one key charged more than once');
        $this->assertSame(1, $this->rows($this->buyer));
    }

    public function test_the_buy_route_refuses_the_same_body_twice_in_a_row_when_there_is_no_key(): void
    {
        $vip = $this->oVip(500);
        $first = $this->postJson('/api/vips/buyVip', ['vip_id' => $vip->id, 'type' => '0']);
        $second = $this->postJson('/api/vips/buyVip', ['vip_id' => $vip->id, 'type' => '0']);
        $this->assertSame([201, 409], [$first->status(), $second->status()]);
        $this->assertSame(4500, $this->balance($this->buyer));
        $this->assertSame(1, $this->rows($this->buyer));
    }

    public function test_a_level_id_that_is_not_a_number_is_refused_before_anything_moves(): void
    {
        foreach ([[1, 2], ['a' => 1], '1;2', 'abc', '1.5'] as $bad) {
            $r = $this->postJson('/api/vips/buyVip', ['vip_id' => $bad, 'type' => '0']);
            $this->assertSame(422, $r->status(), 'vip_id ' . json_encode($bad));
        }
        $this->assertSame(5000, $this->balance($this->buyer));
        $this->assertSame([], $this->charges);
    }

    public function test_a_level_with_no_price_is_not_sold(): void
    {
        foreach ([0, -500] as $price) {
            $vip = $this->oVip($price);
            $r = $this->postJson('/api/vips/buyVip', ['vip_id' => $vip->id, 'type' => '0']);
            $this->assertSame(422, $r->status(), "price {$price}");
            $this->assertSame(0, $this->rows($this->buyer), "a VIP priced {$price} was handed out");
        }
        $this->assertSame(5000, $this->balance($this->buyer));
    }

    public function test_a_vip_is_sent_only_by_its_holder_and_never_while_it_runs(): void
    {
        $vip = $this->oVip(100);
        $victim = $this->makeUser(['coin_balance' => 0, 'type_user' => 0]);
        $thief = $this->makeUser(['coin_balance' => 0, 'type_user' => 0]);
        $held = $this->grant($vip, $victim);

        // a stranger sends someone else's VIP to himself and to a third user
        $this->postJson('/api/vips/send-to-user', ['vip_id' => $held->id, 'to_user_id' => $this->buyer->id]);
        $this->assertSame($victim->id, (int) UserVip::find($held->id)->user_id, 'a stranger took the VIP');
        $this->postJson('/api/vips/send-to-user', ['vip_id' => $held->id, 'to_user_id' => $thief->id]);
        $this->assertSame($victim->id, (int) UserVip::find($held->id)->user_id, "a stranger handed someone else's VIP to a third user");

        // the holder: an unopened VIP goes, a running one does not
        $mine = $this->grant($vip, $this->buyer);
        $this->postJson('/api/vips/use', ['vip_id' => $mine->id, 'type' => 1])->assertOk();
        $this->postJson('/api/vips/send-to-user', ['vip_id' => $mine->id, 'to_user_id' => $thief->id]);
        $this->assertSame($this->buyer->id, (int) UserVip::find($mine->id)->user_id, 'a running VIP was handed over');

        $this->postJson('/api/vips/use', ['vip_id' => $mine->id, 'type' => 0])->assertOk();
        $spare = $this->grant($vip, $this->buyer);
        $this->postJson('/api/vips/send-to-user', ['vip_id' => $spare->id, 'to_user_id' => $thief->id])->assertOk();
        $this->assertSame($thief->id, (int) UserVip::find($spare->id)->user_id, 'the holder of an unopened VIP can send it');
    }

    public function test_use_on_an_ended_subscription_is_refused_and_changes_nothing(): void
    {
        $vip = $this->oVip(100);
        $mine = $this->grant($vip, $this->buyer);
        $this->postJson('/api/vips/use', ['vip_id' => $mine->id, 'type' => 1])->assertOk();
        DB::table('users_vips')->where('id', $mine->id)->update(['is_used' => 0, 'expire' => time() - 100]);

        $r = $this->postJson('/api/vips/use', ['vip_id' => $mine->id, 'type' => 1]);

        $this->assertSame(422, $r->status());
        $row = DB::table('users_vips')->where('id', $mine->id)->first();
        $this->assertSame(0, (int) $row->is_used);
        $this->assertLessThan(time(), (int) $row->expire, 'the end moved');
    }

    /** a person worn with the shown number 5000 (a different person's small id): returns [the one who shows 5000 (a LOWER id, so a lookup that matches either column answers him first), the one whose id is 5000] */
    private function showing5000AndId5000(): array
    {
        // the public-number add-on is what gives a person a SHOWN number apart from the id: this world has it, or 5000 could not be shown by anyone With the profile installed it is the owner of the 'uid' answer already and the registry refuses a second owner: register only when nobody did
        \App\Support\UserPayload::has('uid') || \App\Support\UserPayload::register('uid', 'vip', fn ($u) => ($v = $u?->getAttributes()['uid'] ?? null) !== null && $v !== '' ? (string) $v : null);
        $this->assertTrue(\App\Support\Identity\UserNumber::hasUid(), 'the shown-number world is on');
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasColumn('users', 'uid'), 'users.uid holds the shown number');
        $shows = $this->makeUser(['id' => 4990, 'coin_balance' => 0, 'type_user' => 0, 'uid' => '5000'] + $this->phone());
        $has = $this->makeUser(['id' => 5000, 'coin_balance' => 10, 'type_user' => 0] + $this->phone());

        return [$shows, $has];
    }

    public function test_a_gifted_vip_goes_to_the_small_id_never_to_the_shown_number(): void
    {
        $vip = $this->oVip(1000);
        [$shows, $has] = $this->showing5000AndId5000();

        $this->postJson('/api/vips/buyVip', ['vip_id' => $vip->id, 'type' => '1', 'to_user_id' => 5000])->assertStatus(201);

        $this->assertSame(1, $this->rows($has), 'the person whose id is 5000 got the gift');
        $this->assertSame(0, $this->rows($shows), 'the person who only SHOWS 5000 got it');
        $this->assertSame(4000, $this->balance($this->buyer), 'charged the sender once');
        $this->assertSame(10, $this->balance($has));
    }

    public function test_a_sent_vip_goes_to_the_small_id_never_to_the_shown_number(): void
    {
        $vip = $this->oVip(100);
        [$shows, $has] = $this->showing5000AndId5000();
        $mine = $this->grant($vip, $this->buyer);

        $this->postJson('/api/vips/send-to-user', ['vip_id' => $mine->id, 'to_user_id' => 5000])->assertStatus(200);

        $this->assertSame(1, $this->rows($has));
        $this->assertSame(0, $this->rows($shows));
        $this->assertSame(0, $this->rows($this->buyer), 'it left the sender');
    }

    public function test_a_person_key_that_is_not_a_whole_number_is_refused_before_anything_moves(): void
    {
        $vip = $this->oVip(1000);
        $mine = $this->grant($this->oVip(100), $this->buyer);
        foreach (['abc', '5000x', '1.5', '-3', [1, 2], '0'] as $bad) {
            $this->postJson('/api/vips/buyVip', ['vip_id' => $vip->id, 'type' => '1', 'to_user_id' => $bad])->assertStatus(422);
            $this->postJson('/api/vips/send-to-user', ['vip_id' => $mine->id, 'to_user_id' => $bad])->assertStatus(422);
        }
        $this->assertSame(5000, $this->balance($this->buyer));
        $this->assertSame([], $this->charges);
        $this->assertSame(1, $this->rows($this->buyer), 'the held VIP stayed with its holder');
    }

    /** @return list<string> a receiver that is not exactly a positive whole number: the old (int) cast turned each into a real user */
    public static function notAnId(): array
    {
        return ['%dabc', '%d.9', '0%d', ' %d', '%de0'];
    }

    /** the service itself (the route's validator is one door, the service is the other): "12abc" is not user 12 */
    public function test_a_receiver_that_is_not_a_whole_number_is_nobody_for_a_gift_and_for_a_send(): void
    {
        $vip = $this->oVip(1000);
        $other = $this->makeUser(['coin_balance' => 10, 'type_user' => 0] + $this->phone());
        $held = $this->grant($vip, $this->buyer);
        $service = app(\Modules\Vip\Services\Api\VipService::class);

        foreach (self::notAnId() as $shape) {
            $to = sprintf($shape, $other->id);
            $buy = \Illuminate\Http\Request::create('/api/vips/buyVip', 'POST', ['vip_id' => $vip->id, 'type' => '1', 'to_user_id' => $to]);
            $buy->setUserResolver(fn () => $this->buyer);
            try {
                $service->buyVip($buy);
            } catch (\Throwable) {
            }
            $this->assertSame(0, $this->rows($other), "a gift went to user {$other->id} for '{$to}'");
            $this->assertSame([], $this->charges, "coins moved for a gift to '{$to}'");

            $send = \Illuminate\Http\Request::create('/api/vips/send-to-user', 'POST', ['vip_id' => $held->id, 'to_user_id' => $to]);
            $send->setUserResolver(fn () => $this->buyer);
            try {
                $service->sendVip($send);
            } catch (\Throwable) {
            }
            $this->assertSame($this->buyer->id, (int) UserVip::find($held->id)->user_id, "the VIP went to user {$other->id} for '{$to}'");
        }
    }
}
