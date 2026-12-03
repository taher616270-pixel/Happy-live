<?php

namespace Modules\PaymentGateways\Tests\Feature;

use App\Models\User;
use App\Services\Notifications\Notifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\PaymentGateways\Entities\Coin;
use Modules\PaymentGateways\Traits\PaymentTrait;
use Modules\Wallet\Entities\CoinLog;
use Tests\TestCase;

/**
 * The money of a gateway came in and the coins would take the buyer's balance past the largest one (BalanceCeilingExceeded, 9e15): the order must
 * not be lost and must not be marked paid. It stays pending with the reason, the staff are told once, and the next delivery of the same
 * reference delivers it when the balance has space again. Fixtures build the broken shape: a buyer one coin under the ceiling.
 */
class GatewayPaymentBalanceCeilingTest extends TestCase
{
    use DatabaseTransactions;

    private const CEILING = 9_000_000_000_000_000;

    private object $payment;

    private ?int $gatewayId = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->payment = new class {
            use PaymentTrait;
        };
    }

    private function buyer(int $balance): User
    {
        return User::withoutEvents(fn () => User::create([
            'name' => 'ceil-pay-' . Str::random(6),
            'email' => Str::uuid() . '@example.test',
            'uid' => (string) random_int(1_000_000, 9_999_999),
            'coin_balance' => $balance,
        ]));
    }

    private function pack(int $coins): Coin
    {
        $this->gatewayId ??= (int) DB::table('payment_gateways')->insertGetId([
            'title' => 'QA gateway ' . Str::random(6), 'photo' => 'qa/gateway.png', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Coin::create(['coin' => $coins, 'usd' => 10, 'payment_gateway_id' => $this->gatewayId]);
    }

    private function balance(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    private function staffToldOnce(): void
    {
        $notifier = \Mockery::mock(Notifier::class);
        $notifier->shouldReceive('deliver')->once()->with('payment_gateways.payment_held_balance_ceiling', 'admins', \Mockery::type('array'), \Mockery::any())->andReturn([]);
        app()->instance(Notifier::class, $notifier);
    }

    public function test_a_receipt_that_would_pass_the_ceiling_is_kept_pending_with_its_reason_and_delivered_later(): void
    {
        $this->staffToldOnce();
        $user = $this->buyer(self::CEILING - 1);
        $pack = $this->pack(5000);
        $ref = 'ceil-' . Str::random(10);

        $this->assertFalse($this->payment->makePayment($ref, $pack->id, $user->id, type: 'opay'));

        $row = CoinLog::where('trx', $ref)->get();
        $this->assertCount(1, $row, 'the paid order is kept, not dropped');
        $this->assertSame(0, (int) $row[0]->status, 'it is not marked paid');
        $this->assertSame('balance_ceiling', $row[0]->pending_reason);
        $this->assertSame(5000, (int) $row[0]->obtained_coins);
        $this->assertSame(self::CEILING - 1, $this->balance($user), 'no coin was added');
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $user->id)->count(), 'no ledger line');

        // the same receipt again while the balance is still full: still one row, still pending (the staff are not told again: staffToldOnce is once())
        $this->assertFalse($this->payment->makePayment($ref, $pack->id, $user->id, type: 'opay'));
        $this->assertSame(1, CoinLog::where('trx', $ref)->count());

        // room is made: the next delivery of the same reference delivers the held order
        DB::table('users')->where('id', $user->id)->update(['coin_balance' => 0]);
        $paid = $this->payment->makePayment($ref, $pack->id, $user->id, type: 'opay');

        $this->assertInstanceOf(CoinLog::class, $paid);
        $this->assertSame(1, CoinLog::where('trx', $ref)->count(), 'the held row was taken over, not duplicated');
        $fresh = CoinLog::where('trx', $ref)->first();
        $this->assertSame(1, (int) $fresh->status);
        $this->assertNull($fresh->pending_reason);
        $this->assertSame(5000, $this->balance($user));
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $user->id)->count());

        // and once delivered a replay credits nothing
        $this->assertFalse($this->payment->makePayment($ref, $pack->id, $user->id, type: 'opay'));
        $this->assertSame(5000, $this->balance($user));
    }

    public function test_a_held_order_is_not_taken_over_by_another_buyer_or_another_gateway(): void
    {
        $this->staffToldOnce();
        $user = $this->buyer(self::CEILING - 1);
        $other = $this->buyer(0);
        $pack = $this->pack(5000);
        $ref = 'ceil-' . Str::random(10);
        $this->payment->makePayment($ref, $pack->id, $user->id, type: 'opay');

        // the balance has space now, so a refusal below can only be the buyer or the gateway not being the order's (never the ceiling again)
        DB::table('users')->where('id', $user->id)->update(['coin_balance' => 0]);
        $this->assertFalse($this->payment->makePayment($ref, $pack->id, $other->id, type: 'opay'));
        $this->assertFalse($this->payment->makePayment($ref, $pack->id, $user->id, type: 'stripe'));
        $this->assertSame(0, $this->balance($other));
        $this->assertSame(0, $this->balance($user), 'the foreign gateway delivered nothing to the buyer');
        $this->assertSame(0, (int) CoinLog::where('trx', $ref)->value('status'));
    }

    public function test_a_gateway_callback_that_would_pass_the_ceiling_leaves_the_order_pending_and_can_be_processed_later(): void
    {
        $this->staffToldOnce();
        $user = $this->buyer(self::CEILING - 1);
        $log = CoinLog::create([
            'obtained_coins' => 5000, 'user_id' => $user->id, 'user_type' => User::class, 'method' => 'stripe',
            'donor_id' => 0, 'donor_type' => 0, 'status' => 0, 'trx' => 'ceil-cb-' . Str::random(10), 'paid_usd' => 10,
        ]);

        $resp = $this->payment->webhookPayment($log->id, 'stripe')->getData(true);

        $this->assertNotTrue($resp['status'] ?? null, 'the callback does not answer success');
        $log->refresh();
        $this->assertSame(0, (int) $log->status, 'the order is not marked paid');
        $this->assertSame('balance_ceiling', $log->pending_reason);
        $this->assertSame(self::CEILING - 1, $this->balance($user));

        $this->payment->webhookPayment($log->id, 'stripe'); // the gateway retries while the balance is still full: no second notice, nothing changes
        $this->assertSame(0, (int) $log->fresh()->status);

        DB::table('users')->where('id', $user->id)->update(['coin_balance' => 0]);
        $resp = $this->payment->webhookPayment($log->id, 'stripe')->getData(true);

        $this->assertTrue($resp['status'], 'the same order is processed once the balance has space');
        $log->refresh();
        $this->assertSame(1, (int) $log->status);
        $this->assertNull($log->pending_reason);
        $this->assertSame(5000, $this->balance($user));
    }

    public function test_a_pack_edited_between_the_hold_and_the_delivery_does_not_change_the_coins_of_the_held_order(): void
    {
        $this->staffToldOnce();
        $user = $this->buyer(self::CEILING - 1);
        $pack = $this->pack(5000);
        $ref = 'ceil-' . Str::random(10);
        $this->payment->makePayment($ref, $pack->id, $user->id, type: 'opay');

        $pack->update(['coin' => 9000, 'usd' => 99]);
        DB::table('users')->where('id', $user->id)->update(['coin_balance' => 0]);
        $this->payment->makePayment($ref, $pack->id, $user->id, type: 'opay');

        $this->assertSame(5000, $this->balance($user), 'the order keeps the coins it was held with, not the edited pack');
        $this->assertSame(5000, (int) CoinLog::where('trx', $ref)->value('obtained_coins'));
    }

    public function test_a_google_play_purchase_at_the_ceiling_is_refused_and_leaves_no_held_row(): void
    {
        $notifier = \Mockery::mock(Notifier::class);
        $notifier->shouldReceive('deliver')->never();
        app()->instance(Notifier::class, $notifier);
        $user = $this->buyer(self::CEILING - 1);
        $pack = $this->pack(5000);
        $ref = 'GPA.' . Str::random(12);

        $this->assertFalse($this->payment->makePayment($ref, $pack->id, $user->id, type: 'google_pay'));

        $this->assertSame(0, CoinLog::where('trx', $ref)->count(), 'the store refunds it: nothing is held');
        $this->assertSame(self::CEILING - 1, $this->balance($user));
    }

    public function test_a_deferred_hold_survives_the_rollback_of_the_callers_transaction(): void
    {
        $this->staffToldOnce();
        $user = $this->buyer(self::CEILING - 1);
        $pack = $this->pack(5000);
        $ref = 'ceil-' . Str::random(10);
        $caller = new class {
            use \Modules\PaymentGateways\Http\Concerns\CreditsPaidOrders;

            public function run(string $ref, int $packId, int $userId): void
            {
                try {
                    DB::transaction(function () use ($ref, $packId, $userId) {
                        if ($this->makePayment($ref, $packId, $userId, type: 'opay', deferHold: true) === false) {
                            throw new \RuntimeException('cannot be credited');
                        }
                    });
                } catch (\RuntimeException) {
                    $this->flushDeferredHold();
                }
            }
        };

        $caller->run($ref, $pack->id, $user->id);

        $this->assertSame(1, CoinLog::where('trx', $ref)->where('status', 0)->where('pending_reason', 'balance_ceiling')->count());
    }

    public function test_the_stripe_browser_return_of_a_held_order_says_it_is_held_not_404(): void
    {
        $this->staffToldOnce();
        $user = $this->buyer(self::CEILING - 1);
        $log = CoinLog::create([
            'obtained_coins' => 5000, 'user_id' => $user->id, 'user_type' => User::class, 'method' => 'strip',
            'donor_id' => 0, 'donor_type' => 0, 'status' => 0, 'trx' => 'cs_' . Str::random(12), 'paid_usd' => 10,
        ]);

        $res = app(\Modules\PaymentStripe\Http\Controllers\Web\PaymentController::class)->settleReturn($log);

        $this->assertSame(409, $res->getStatusCode());
        $this->assertStringContainsString(json_encode(__('paymentgateways::api_responses.order_held_balance_full'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (string) $res->getContent());
        $this->assertSame('balance_ceiling', $log->fresh()->pending_reason);
    }
}
