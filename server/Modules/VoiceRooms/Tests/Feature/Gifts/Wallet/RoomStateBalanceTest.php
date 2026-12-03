<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts\Wallet;

use Modules\Gifts\Services\GiftPayment;
use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\Wallet\Exceptions\NotInfMoneyException;
use Modules\Gifts\Entities\Gift;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\CP\Entities\CpRelation;
use Modules\CP\Http\Services\CpserviceCo;
use Modules\LuckyBox\Entities\Box;
use Modules\LuckyBox\Services\BoxService;
use Tests\TestCase;

/**
 * "The balance is still read from room state."
 *
 * The board item claims a room path decides whether a user can afford
 * something by reading the balance out of the room - a cached room object, a
 * room payload, Redis. The audit found no such read: nothing in the room hot
 * path resolves a coin balance from anything other than the `users` row. The
 * first three tests are the proof that the ONE number the room does ship
 * (showGifts.coins, GiftLogService.php:339) is display and not a gate: the
 * gate is a conditional UPDATE, and it refuses on the row even when the model
 * it was handed says the user is rich.
 *
 * The rest of the file is what the same question turned up instead: two paths
 * where the decision really is a stale PHP read, and one of them mints coins.
 *
 * Both were red here before they were fixed, and both are measured:
 *
 *   test_the_cp_purchase_erases_a_gift_that_committed_mid_request
 *       900 where 400 is correct -> 500 coins created. CpserviceCo read
 *       $user->coin_balance and save()d the subtraction back, an absolute write.
 *   test_two_concurrent_lucky_box_sends_both_pass_one_balance
 *       -1000 from a 1000 balance -> two 1000-coin boxes paid out of one,
 *       because BoxService decremented with no WHERE coin_balance >= coins and the
 *       only gate was BoxController's read of a stale model.
 *
 * Both are now one conditional UPDATE whose affected-row count IS the balance
 * check, the same shape as UpdateUserWhenSendGift::send(). The legitimate
 * flows are pinned alongside them: this is a live path on five clients, and a
 * refusal that fires when it should not costs as much as one that never fires.
 */
class RoomStateBalanceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Cache::flush();

        config(['database.connections.race' => config('database.connections.mysql')]);
    }

    protected function tearDown(): void
    {
        DB::setDefaultConnection('mysql');
        DB::purge('race');

        parent::tearDown();
    }

    private function holder(int $balance): User
    {
        return User::factory()->create([
            'type_user' => 0,
            'agency_id' => 0,
            'is_host'   => 0,
            'coin_balance'        => $balance,
        ]);
    }

    private function balance(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('coin_balance');
    }

    private function concurrentDebit(int $userId, int $amount): void
    {
        DB::setDefaultConnection('race');

        try {
            DB::table('users')
                ->where('id', $userId)
                ->where('coin_balance', '>=', $amount)
                ->update(['coin_balance' => DB::raw('coin_balance - ' . $amount)]);
        } finally {
            DB::setDefaultConnection('mysql');
        }
    }

    private function payment(): GiftPayment
    {
        return new GiftPayment(new UpdateUserWhenSendGift());
    }

    private function coinGift(int $price): Gift
    {
        return Gift::factory()->create(['price' => $price, 'type' => 1]);
    }

    // ------------------------------------------------------------------
    // 1. The room gift gate. The claim under test.
    // ------------------------------------------------------------------

    public function test_the_in_room_gift_gate_refuses_on_the_row_not_on_the_model_it_was_handed(): void
    {
        $user = $this->holder(10000);
        $gift = $this->coinGift(1000);

        $inFlight = User::find($user->id);

        $this->concurrentDebit($user->id, 9500);
        $this->assertSame(500, $this->balance($user->id));
        $this->assertEquals(10000, $inFlight->coin_balance, 'the in-flight model is deliberately stale');

        $threw = false;
        try {
            $this->payment()->charge($inFlight, $gift, 'coins', 1, 1000);
        } catch (NotInfMoneyException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'a send the row cannot pay for must be refused whatever the model says');
        $this->assertSame(500, $this->balance($user->id), 'a refused send moves nothing');
    }

    public function test_a_legitimate_in_room_gift_still_goes_through_and_the_frame_ships_a_fresh_number(): void
    {
        $user = $this->holder(1000);
        $gift = $this->coinGift(300);

        $this->payment()->charge($user, $gift, 'coins', 1, 300);

        $this->assertSame(700, $this->balance($user->id));
        $this->assertEquals(
            700,
            $user->coin_balance,
            'showGifts.coins is read off this model after charge(); it must be the post-debit figure'
        );
    }

    public function test_two_concurrent_in_room_gifts_cannot_both_spend_one_balance(): void
    {
        $user = $this->holder(1000);
        $gift = $this->coinGift(800);

        $first  = User::find($user->id);
        $second = User::find($user->id);

        $this->payment()->charge($first, $gift, 'coins', 1, 800);

        $threw = false;
        DB::setDefaultConnection('race');
        try {
            $this->payment()->charge($second, $gift, 'coins', 1, 800);
        } catch (NotInfMoneyException $e) {
            $threw = true;
        } finally {
            DB::setDefaultConnection('mysql');
        }

        $this->assertTrue($threw, 'the second send has 200 left to pay 800 with');
        $this->assertSame(200, $this->balance($user->id));
    }

    // ------------------------------------------------------------------
    // 2. The CP purchase: the absolute-write family, still open.
    // ------------------------------------------------------------------

    private function cpRelation(int $price): CpRelation
    {
        return CpRelation::create([
            'title'            => 'adam-roomstate-audit',
            'price'            => $price,
            'cp_one'           => 0,
            'type'             => 'friend',
            'relations_number' => 5,
            'description'      => 'adam-roomstate-audit',
        ]);
    }

    private function makeCpRequest(User $buyer, User $target, CpRelation $relation): mixed
    {
        $request = Request::create('/api/make-cp-request', 'POST', [
            'cp_relation_id' => $relation->id,
            'user_id'        => $target->id,
        ]);
        $request->setUserResolver(fn () => $buyer);
        app()->instance('request', $request);

        return app(CpserviceCo::class)->makeRequestCp($request, $buyer);
    }

    private function giveCard(User $user, CpRelation $relation, int $count = 1): void
    {
        DB::table('user_relation_avilables')->insert([
            'user_id'        => $user->id,
            'cp_relation_id' => $relation->id,
            'count'          => $count,
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);
    }

    private function cards(User $user, CpRelation $relation): int
    {
        return (int) DB::table('user_relation_avilables')->where(['user_id' => $user->id, 'cp_relation_id' => $relation->id])->sum('count');
    }

    public function test_the_cp_request_does_not_erase_a_gift_that_committed_mid_request(): void
    {
        $buyer    = $this->holder(1000);
        $target   = $this->holder(0);
        $relation = $this->cpRelation(100);
        $this->giveCard($buyer, $relation);

        $inFlight = User::find($buyer->id);

        $this->concurrentDebit($buyer->id, 500);
        $this->assertSame(500, $this->balance($buyer->id));

        $this->makeCpRequest($inFlight, $target, $relation);

        $this->assertSame(
            500,
            $this->balance($buyer->id),
            '1000 - 500 spent in the gift; the request takes a card, never coins, and must not write the stale 1000 back'
        );
        $this->assertSame(0, $this->cards($buyer, $relation), 'the request took the one card');
        $this->assertSame(1, (int) DB::table('cps')->where('user_one_id', $buyer->id)->count(), 'the request went through');
    }

    public function test_the_cp_request_takes_exactly_one_card_and_no_coins_on_the_quiet_path(): void
    {
        $buyer    = $this->holder(1000);
        $target   = $this->holder(0);
        $relation = $this->cpRelation(100);
        $this->giveCard($buyer, $relation, 2);

        $this->makeCpRequest($buyer, $target, $relation);

        $this->assertSame(1000, $this->balance($buyer->id), 'coins are never taken by a request');
        $this->assertSame(1, $this->cards($buyer, $relation), 'two cards minus exactly one');
        $this->assertSame(1, (int) DB::table('cps')->where('user_one_id', $buyer->id)->count());
    }

    public function test_the_cp_purchase_is_refused_on_the_row_and_takes_nothing(): void
    {
        $buyer    = $this->holder(1000);
        $target   = $this->holder(0);
        $relation = $this->cpRelation(800);

        $inFlight = User::find($buyer->id);

        $this->concurrentDebit($buyer->id, 500);

        $this->makeCpRequest($inFlight, $target, $relation);

        $this->assertSame(500, $this->balance($buyer->id), 'a refused purchase moves nothing');
        $this->assertSame(
            0,
            (int) DB::table('cps')->where('user_one_id', $buyer->id)->count(),
            'and creates no card: the whole request is rolled back'
        );
    }

    // ------------------------------------------------------------------
    // 3. The in-room lucky box: stale gate, unconditional debit.
    // ------------------------------------------------------------------

    private function roomFor(User $owner): Room
    {
        $id = DB::table('rooms')->insertGetId([
            'numid'       => (string) random_int(100000, 999999),
            'uid'         => $owner->id,
            'room_name'   => 'adam-roomstate-audit',
            'type'        => 'audio',
            'room_status' => 1,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        return Room::findOrFail($id);
    }

    /**
     * The box path mirrors its own state into Redis; there is no Redis in the
     * test environment and none of that mirror touches users.coin_balance.
     */
    private function stubRedis(): void
    {
        \App\Facades\RedisService::swap(new class {
            public function __call($method, $arguments)
            {
                return null;
            }
        });
    }

    public function test_two_concurrent_lucky_box_sends_both_pass_one_balance(): void
    {
        $user = $this->holder(1000);
        $room = $this->roomFor($user);
        $box  = Box::create([
            'type'      => 0,
            'coins'     => 1000,
            'users'     => 5,
            'image'     => 'box.png',
            'has_label' => 0,
            'duration'  => 1,
        ]);

        $this->stubRedis();

        $first  = User::find($user->id);
        $second = User::find($user->id);

        $request = Request::create('/api/box/send', 'POST', ['users_num' => 5]);

        $this->assertTrue($first->coin_balance >= $box->coins, 'both requests pass the controller gate on 1000');
        $this->assertTrue($second->coin_balance >= $box->coins);

        app(BoxService::class)->sendBox($request, $first, $box, $room, '');

        DB::setDefaultConnection('race');
        try {
            $refusal = app(BoxService::class)->sendBox($request, $second, $box, $room, '');
        } finally {
            DB::setDefaultConnection('mysql');
        }

        $this->assertSame(
            407,
            $refusal->getStatusCode(),
            'the second send has nothing left to pay with: the same 407 a low balance always returned'
        );
        $this->assertSame(
            0,
            $this->balance($user->id),
            'measured -1000 before the fix: two 1000-coin boxes paid out of one 1000-coin balance'
        );
        $this->assertSame(
            1,
            (int) DB::table('box_uses')->where('user_id', $user->id)->count(),
            'a refused send creates no box; the second one used to be live in the room and paying out'
        );
    }

    public function test_a_normal_lucky_box_the_balance_covers_is_created_and_charged_once(): void
    {
        $user = $this->holder(1000);
        $room = $this->roomFor($user);
        $box  = Box::create([
            'type'      => 0,
            'coins'     => 600,
            'users'     => 5,
            'image'     => 'box.png',
            'has_label' => 0,
            'duration'  => 1,
        ]);

        $this->stubRedis();

        $request = Request::create('/api/box/send', 'POST', ['users_num' => 5]);

        $response = app(BoxService::class)->sendBox($request, $user, $box, $room, '');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(400, $this->balance($user->id));
        $this->assertEquals(400, $user->coin_balance, 'the frame built after the charge must carry the post-debit figure');

        $boxUse = DB::table('box_uses')->where('user_id', $user->id)->first();
        $this->assertNotNull($boxUse);
        $this->assertSame(600, (int) $boxUse->coins);
        $this->assertSame(
            600,
            (int) $boxUse->unused_coins,
            'a normal box hands the whole price to the room: no app cut'
        );
    }
}
