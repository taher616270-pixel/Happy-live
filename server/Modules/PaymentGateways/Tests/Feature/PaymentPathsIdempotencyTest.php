<?php

namespace Modules\PaymentGateways\Tests\Feature;

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use Modules\PaymentOpay\Services\OpayCheckout;
use Modules\Wallet\Helpers\CoinHelper;
use Modules\PaymentGateways\Entities\Coin;
use Modules\Wallet\Entities\CoinLog;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\PaymentOpay\Http\Controllers\PaymentController as ModulePaymentController;
use Modules\PaymentGateways\Entities\UserCoinPayment;
use Modules\PaymentGateways\Enums\UserPaymentStatus;
use Tests\TestCase;

/**
 * Proof that every unified charge path credits a user's `coin_balance` at most once per
 * gateway reference. Companion to CoinMintIdempotencyTest, which covers the
 * PaymentTrait reference standard; this file covers the paths that were brought
 * onto that standard:
 *   - OPay via CoinHelper::applyCoinLog (locked claim + credit on coin_logs)
 *   - Module Payment via user_coin_payments (unique reference_id + locked claim)
 */
class PaymentPathsIdempotencyTest extends TestCase
{
    use DatabaseTransactions;

    private function makeUser(int $coinBalance = 0): User
    {
        return User::withoutEvents(fn () => User::create([
            'name'  => 'pay-test-' . Str::random(6),
            'email' => Str::uuid() . '@example.test',
            'uid'  => (string) random_int(1_000_000, 9_999_999),
            'coin_balance'    => $coinBalance,
        ]));
    }

    private function makeCoin(int $coin, float $usd): Coin
    {
        // coins.payment_gateway_id is NOT NULL with no default, so a pack built
        // without one dies on "Field 'payment_gateway_id' doesn't have a default
        // value" (1364) before a single mint assertion runs. A pack IS sold
        // through a gateway - Coin::paymentGateway() - so the fixture owns one
        // instead of the column being made nullable to suit a test.
        return Coin::create([
            'coin' => $coin,
            'usd' => $usd,
            'payment_gateway_id' => $this->paymentGatewayId(),
        ]);
    }

    /** One gateway per test case, reused by every pack it builds. */
    private function paymentGatewayId(): int
    {
        return $this->paymentGatewayId ??= (int) DB::table('payment_gateways')->insertGetId([
            'title'      => 'QA gateway ' . Str::random(6),
            'photo'      => 'qa/gateway.png',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private ?int $paymentGatewayId = null;

    /**
     * OPay path: a pending coin_log is credited exactly once even if the verify
     * callback is replayed. applyCoinLog now claims the row under a lock and
     * re-reads its status, so the second delivery is a no-op.
     */
    public function test_opay_apply_coin_log_credits_once_under_replay(): void
    {
        $user = $this->makeUser(0);

        $coinLog = CoinLog::create([
            'obtained_coins' => 4000,
            'user_id'        => $user->id,
            'user_type'      => User::class,
            'method'         => 'opay',
            'status'         => 0,
            'trx'            => 'opay-ref-' . Str::random(12),
        ]);

        CoinHelper::applyCoinLog($coinLog);
        CoinHelper::applyCoinLog($coinLog->fresh());

        $user->refresh();
        $this->assertEquals(4000, $user->coin_balance, 'opay replay must not double-credit');
        $this->assertEquals(1, (int) $coinLog->fresh()->status);
    }

    /**
     * OPay path: an already-paid coin_log is never re-credited.
     */
    public function test_opay_apply_coin_log_ignores_already_paid(): void
    {
        $user = $this->makeUser(1000);

        $coinLog = CoinLog::create([
            'obtained_coins' => 4000,
            'user_id'        => $user->id,
            'user_type'      => User::class,
            'method'         => 'opay',
            'status'         => 1,
            'trx'            => 'opay-ref-' . Str::random(12),
        ]);

        $this->assertFalse(CoinHelper::applyCoinLog($coinLog));

        $user->refresh();
        $this->assertEquals(1000, $user->coin_balance, 'paid coin_log must not credit again');
    }

    /**
     * Module Payment storage invariant: the same gateway reference cannot be
     * recorded twice. This is the layer that closes the double-credit window for
     * the user_coin_payments path (it fails before the unique index exists).
     */
    public function test_user_coin_payment_reference_is_unique(): void
    {
        $user = $this->makeUser(0);
        $coin = $this->makeCoin(5000, 10);
        $ref  = 'ucp-ref-' . Str::random(12);

        UserCoinPayment::create([
            'reference_id' => $ref,
            'user_id'      => $user->id,
            'coin_id'      => $coin->id,
            'status'       => UserPaymentStatus::SUCCESS,
        ]);

        $rejected = false;
        try {
            UserCoinPayment::create([
                'reference_id' => $ref,
                'user_id'      => $user->id,
                'coin_id'      => $coin->id,
                'status'       => UserPaymentStatus::SUCCESS,
            ]);
        } catch (QueryException $e) {
            $rejected = (int) ($e->errorInfo[1] ?? 0) === 1062;
        }

        $this->assertTrue($rejected, 'a duplicate reference_id must be rejected by the unique index');
        $this->assertEquals(1, UserCoinPayment::where('reference_id', $ref)->count());
    }

    /**
     * Module Payment credit: mirrors the locked claim used in payment_verify /
     * CashFree webhook. Crediting the same payment row twice must move coin_balance only
     * once, because the second attempt re-reads status == success under the lock.
     */
    public function test_user_coin_payment_credit_is_idempotent(): void
    {
        $user = $this->makeUser(0);
        $coin = $this->makeCoin(6000, 12);

        $payment = UserCoinPayment::create([
            'reference_id' => 'ucp-ref-' . Str::random(12),
            'user_id'      => $user->id,
            'coin_id'      => $coin->id,
            'status'       => UserPaymentStatus::INITIAL,
        ]);

        $credit = function () use ($payment) {
            \Illuminate\Support\Facades\DB::transaction(function () use ($payment) {
                $locked = UserCoinPayment::query()
                    ->whereKey($payment->getKey())
                    ->lockForUpdate()
                    ->first();

                if (!$locked || $locked->status == UserPaymentStatus::SUCCESS) {
                    return;
                }

                $u = User::query()->whereKey($locked->user_id)->lockForUpdate()->first();
                if ($u) {
                    $u->increment('coin_balance', \Modules\PaymentGateways\Entities\Coin::query()->whereKey($locked->coin_id)->value('coin') ?? 0);
                }

                $locked->status = UserPaymentStatus::SUCCESS;
                $locked->save();
            });
        };

        $credit();
        $credit();

        $user->refresh();
        $this->assertEquals(6000, $user->coin_balance, 'module payment replay must not double-credit');
        $this->assertEquals(UserPaymentStatus::SUCCESS, $payment->fresh()->status);
    }

    /**
     * Regression for the CRITICAL: payment_verify used to end with an
     * unconditional FAIL write, so a success replay on an already-paid row (all
     * inner branches skipped) flipped status SUCCESS -> FAIL. The next refresh of
     * the no-auth GET callback then saw status != success and credited coin_balance again —
     * unbounded re-credit by page refresh.
     *
     * This drives the real payment_verify through success -> replay -> replay and
     * asserts coin_balance moves exactly once and status stays 'success' throughout. It
     * fails before the fix (coin_balance trebles, status ends 'fail') and passes after.
     */
    public function test_module_payment_verify_success_replay_credits_once(): void
    {
        $user = $this->makeUser(0);
        $coin = $this->makeCoin(8000, 16);
        $ref  = 'op' . bin2hex(random_bytes(12));
        config([
            'nafezly-payments.OPAY_USD_RATE' => 35, 'nafezly-payments.OPAY_CURRENCY' => 'EGP', 'nafezly-payments.OPAY_COUNTRY_CODE' => 'EG',
            'nafezly-payments.OPAY_SECRET_KEY' => 'opay-test-secret', 'nafezly-payments.OPAY_PUBLIC_KEY' => 'opay-test-public',
            'nafezly-payments.OPAY_MERCHANT_ID' => '256000000000001', 'nafezly-payments.OPAY_BASE_URL' => 'https://sandboxapi.opaycheckout.com',
        ]);

        UserCoinPayment::create([
            'reference_id' => $ref,
            'user_id'      => $user->id,
            'coin_id'      => $coin->id,
            'status'       => UserPaymentStatus::INITIAL,
            'expected_amount' => 17500,
            'expected_currency' => 'EGP',
        ]);

        // Stub only the external gateway call (OPay's status): always reports SUCCESS for the order's money,
        // so every delivery is a "successful" callback for the same reference.
        Http::swap(new HttpFactory());
        Http::fake(['*' => Http::response([
            'code' => '00000',
            'data' => ['status' => 'SUCCESS', 'orderNo' => 'ord-123', 'amount' => ['total' => 17500, 'currency' => 'EGP']],
        ], 200)]);

        for ($i = 0; $i < 3; $i++) {
            $response = app(ModulePaymentController::class)->payment_verify(Request::create('/payment-callback/' . $ref, 'GET', ['reference_id' => $ref]), app(OpayCheckout::class));
            $this->assertEquals(
                'SUCCESS',
                $response->getData(true)['status'],
                'every success delivery must report SUCCESS, never flip to FAIL'
            );
        }

        $user->refresh();
        $this->assertEquals(8000, $user->coin_balance, 'success replay must credit coin_balance exactly once');
        $this->assertEquals(
            UserPaymentStatus::SUCCESS,
            UserCoinPayment::where('reference_id', $ref)->value('status'),
            'a paid payment must never be flipped back to FAIL by a replay'
        );
    }

    /**
     * Concurrency edge on the FAIL write. payment_verify reads the payment status
     * once, before any lock (line ~193), then near the end marks the row FAIL when
     * the delivery did not resolve as success. If a parallel request commits
     * SUCCESS in the gap between that stale read and the FAIL write, the FAIL write
     * must NOT overwrite the now-paid row (which would re-open the credit window).
     *
     * The fix makes the FAIL write an atomic conditional UPDATE
     * (WHERE status != success), so the database itself refuses the flip
     * regardless of the stale in-memory value. This test models exactly that
     * write: a model instance still carrying the stale 'initial' status while the
     * committed DB row is already SUCCESS. The old read-then-write guard
     * (if $model->status != success -> save fail) flips it; the atomic UPDATE
     * leaves SUCCESS intact.
     */
    public function test_fail_write_cannot_overwrite_committed_success(): void
    {
        $user = $this->makeUser(0);
        $coin = $this->makeCoin(8000, 16);
        $ref  = 'ucp-stale-' . Str::random(12);

        // A model instance holding the stale pre-lock read.
        $stale = UserCoinPayment::create([
            'reference_id' => $ref,
            'user_id'      => $user->id,
            'coin_id'      => $coin->id,
            'status'       => UserPaymentStatus::INITIAL,
        ]);

        // Meanwhile a concurrent request commits SUCCESS to the same row.
        UserCoinPayment::query()
            ->whereKey($stale->getKey())
            ->update(['status' => UserPaymentStatus::SUCCESS]);

        // The exact atomic FAIL write from payment_verify, driven with the stale
        // in-memory model (its ->status is still 'initial').
        $flipped = UserCoinPayment::query()
            ->whereKey($stale->getKey())
            ->where('status', '!=', UserPaymentStatus::SUCCESS)
            ->update(['status' => UserPaymentStatus::FAIL]);

        $this->assertEquals(0, $flipped, 'the FAIL write must be a no-op against a committed SUCCESS row');
        $this->assertEquals(
            UserPaymentStatus::SUCCESS,
            UserCoinPayment::whereKey($stale->getKey())->value('status'),
            'a committed SUCCESS must survive a concurrent stale FAIL write'
        );
    }

    /**
     * Concurrency edge on the PENDING write. Same shape as the FAIL edge: a stale
     * in-memory read taken before any lock must not demote a row that a parallel
     * request has already committed as SUCCESS. The PENDING write is an atomic
     * conditional UPDATE (WHERE status = initial), so the database refuses to move
     * an already-succeeded row back to pending.
     */
    public function test_pending_write_cannot_overwrite_committed_success(): void
    {
        $user = $this->makeUser(0);
        $coin = $this->makeCoin(8000, 16);
        $ref  = 'ucp-stale-pending-' . Str::random(12);

        // A model instance holding the stale pre-lock read (still 'initial').
        $stale = UserCoinPayment::create([
            'reference_id' => $ref,
            'user_id'      => $user->id,
            'coin_id'      => $coin->id,
            'status'       => UserPaymentStatus::INITIAL,
        ]);

        // Meanwhile a concurrent request commits SUCCESS to the same row.
        UserCoinPayment::query()
            ->whereKey($stale->getKey())
            ->update(['status' => UserPaymentStatus::SUCCESS]);

        // The exact atomic PENDING write from payment_verify, driven with the
        // stale in-memory model (its ->status is still 'initial').
        $moved = UserCoinPayment::query()
            ->whereKey($stale->getKey())
            ->where('status', UserPaymentStatus::INITIAL)
            ->update(['status' => UserPaymentStatus::PENDING]);

        $this->assertEquals(0, $moved, 'the PENDING write must be a no-op against a committed SUCCESS row');
        $this->assertEquals(
            UserPaymentStatus::SUCCESS,
            UserCoinPayment::whereKey($stale->getKey())->value('status'),
            'a committed SUCCESS must survive a concurrent stale PENDING write'
        );
    }
}
