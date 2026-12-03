<?php

namespace Modules\Mall\Tests\Feature\Wallet;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Mall\Services\MallService;
use Tests\TestCase;

/**
 * The store's purchase and gift paths charge in one conditional UPDATE whose affected-row count is the balance check
 * (moved from the family tests, 11-06). The competing debit runs on a second PDO handle and commits while the request
 * holds a stale model, so there is no transaction trait: a wrapped test would hide its rows from the other connection.
 */
class MallPurchaseAbsoluteWritesTest extends TestCase
{
    use \Modules\Mall\Tests\Support\OpensTheWallet;

    /** this file commits for real (no transaction trait), so the wallet switch it opens is put back as it was */
    private ?int $walletWas = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('These paths need the MySQL schema.');
        }

        $this->walletWas = DB::table('app_features')->where('slug', 'wallet')->value('status');
        $this->openTheWallet();

        Queue::fake();
        Cache::flush();

        config(['database.connections.race' => config('database.connections.mysql')]);
    }

    protected function tearDown(): void
    {
        DB::setDefaultConnection('mysql');
        DB::purge('race');
        if ($this->walletWas !== null) {
            DB::table('app_features')->where('slug', 'wallet')->update(['status' => $this->walletWas]);
            \App\Support\FeatureSwitch::flush();
        }

        parent::tearDown();
    }

    // ------------------------------------------------------------------
    // Fixtures
    // ------------------------------------------------------------------

    private function holder(?int $balance): User
    {
        $user = User::factory()->create([
            'type_user' => 0,
            'coin_balance'        => $balance ?? 0,
        ]);

        DB::table('users')->where('id', $user->id)->update([
            'coin_balance'        => $balance,
        ]);

        return $user->refresh();
    }

    private function balance(int $userId): ?int
    {
        $value = DB::table('users')->where('id', $userId)->value('coin_balance');

        return $value === null ? null : (int) $value;
    }

    /**
     * A debit that commits on a genuinely separate connection while the request
     * under test is holding its stale model - the window the whole family is
     * about. Gated by `coin_balance >= n` itself, so it can never be the thing that
     * creates or destroys coins.
     */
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

    private function mallWare(int $price): int
    {
        return (int) DB::table('wares')->insertGetId([
            'name'       => 'QA-mall-ware',
            'type'       => 5,
            'get_type'   => 4,
            'price'      => $price,
            'num'        => 1,
            'expire'     => 30,
            'level'      => 0,
            'exp'        => 0,
            'enable'     => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * RED before the fix: -200 and the pack granted. service() took the coins
     * last, after purchaseItem() had already raised the buyer's level.
     */
    public function test_a_mall_purchase_the_row_cannot_pay_for_is_refused_and_grants_nothing(): void
    {
        $buyer = $this->holder(1000);
        $ware  = $this->mallWare(500);

        $inFlight = User::find($buyer->id);
        $this->concurrentDebit($buyer->id, 700);

        $response = app(MallService::class)->buyWares($inFlight, $ware, 1);

        $this->assertSame(407, $response->getStatusCode());
        $this->assertSame(300, $this->balance($buyer->id));
        $this->assertSame(0, (int) DB::table('packs')->where('user_id', $buyer->id)->count());
        $this->assertSame(0, (int) DB::table('user_coin_logs')->where('user_id', $buyer->id)->count());
    }

    /**
     * `qty` arrives straight off the request body in MallController::buyWare
     * with no validation, and price * -5 sails through `$user->coin_balance <
     * $totalPrice` because the total is negative.
     *
     * This one did NOT mint before the fix, and the reason is worth writing
     * down: `packs.num` is unsigned, so inserting a -5 pack throws and the
     * credit is rolled back with it. The code refused nothing; the column did.
     * Pinned so the day someone widens that column does not quietly reopen it.
     */
    public function test_a_negative_quantity_cannot_turn_the_mall_into_a_top_up_screen(): void
    {
        $buyer = $this->holder(1000);
        $ware  = $this->mallWare(500);

        app(MallService::class)->buyWares($buyer, $ware, -5);

        $this->assertSame(1000, $this->balance($buyer->id), 'a crafted negative qty credited the buyer');
        $this->assertSame(0, (int) DB::table('packs')->where('user_id', $buyer->id)->count());
    }

    /**
     * The same crafted body on the gift leg, where nothing accidental was in
     * the way: sendWare() hard-codes `'num' => 1`, so the pack insert is valid
     * and only the price is negative.
     *
     * RED before the fix: 3500 and the ware delivered, HTTP 200.
     */
    public function test_a_negative_quantity_on_the_gift_leg_cannot_pay_the_sender(): void
    {
        $sender   = $this->holder(1000);
        $receiver = $this->holder(0);
        $ware     = $this->mallWare(500);

        $response = app(MallService::class)->sendWare($sender, $ware, $receiver->id, -5);

        $this->assertSame(1000, $this->balance($sender->id), 'POST /send-ware with qty=-5 paid the sender 2500');
        $this->assertSame(0, (int) DB::table('packs')->where('user_id', $receiver->id)->count());
        // #423: a quantity that is not a whole number of at least 1 is refused before the debit is even attempted
        // (it used to reach the debit, which refused with 407); either way nothing moves, which is what this pins.
        $this->assertSame(422, $response->getStatusCode());
    }

    public function test_a_paid_mall_purchase_grants_the_pack_and_records_the_row_it_left(): void
    {
        $buyer = $this->holder(1000);
        $ware  = $this->mallWare(500);

        $response = app(MallService::class)->buyWares($buyer, $ware, 1);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(500, $this->balance($buyer->id));
        $this->assertSame(
            1,
            (int) DB::table('packs')->where('user_id', $buyer->id)->where('target_id', $ware)->count()
        );

        $log = DB::table('user_coin_logs')->where('user_id', $buyer->id)->latest('id')->first();
        $this->assertSame(-500.0, (float) $log->amount);
        $this->assertSame(1000.0, (float) $log->amount_before);
    }

    /**
     * The gift leg: the debit lands on the sender and the goods on someone
     * else, so a refusal that half-runs leaves two accounts disagreeing.
     */
    public function test_a_sent_ware_the_senders_row_cannot_pay_for_reaches_nobody(): void
    {
        $sender   = $this->holder(1000);
        $receiver = $this->holder(0);
        $ware     = $this->mallWare(500);

        $inFlight = User::find($sender->id);
        $this->concurrentDebit($sender->id, 700);

        $response = app(MallService::class)->sendWare($inFlight, $ware, $receiver->id, 1);

        $this->assertSame(407, $response->getStatusCode());
        $this->assertSame(300, $this->balance($sender->id));
        $this->assertSame(0, (int) DB::table('packs')->where('user_id', $receiver->id)->count());
    }

    public function test_a_paid_sent_ware_reaches_the_receiver_and_is_charged_to_the_sender(): void
    {
        $sender   = $this->holder(1000);
        $receiver = $this->holder(0);
        $ware     = $this->mallWare(500);

        $response = app(MallService::class)->sendWare($sender, $ware, $receiver->id, 1);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(500, $this->balance($sender->id));
        $this->assertSame(0, $this->balance($receiver->id), 'a gift costs the sender, never the receiver');
        $this->assertSame(
            1,
            (int) DB::table('packs')->where('user_id', $receiver->id)->where('target_id', $ware)->count()
        );
    }
}
