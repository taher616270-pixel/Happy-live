<?php

namespace Modules\PaymentGateways\Http\Concerns;

use Modules\Wallet\Entities\CoinLog;
use Modules\PaymentGateways\Traits\PaymentTrait;
use Modules\PaymentGateways\Entities\UserCoinPayment;

/**
 * OPay and CashFree used to `increment('coin_balance')` and mark the order SUCCESS - no `coin_logs` row (the
 * recharge report), no `user_coin_logs` line (where the coins came from), no charge level, and a missing user still ended SUCCESS with
 * nothing credited. The credit now goes through the one step every other gateway uses (PaymentTrait::makePayment: a claim on the unique
 * coin_logs.trx, the ledger line, the balance, the charge level), inside the transaction the caller already holds on the payment row.
 */
trait CreditsPaidOrders
{
    use PaymentTrait;

    /**
     * @return bool true when this order's coins are in the buyer's wallet (credited now, or by an earlier delivery of the same order);
     *              false when they cannot be credited (no such user or package): the order must NOT be marked SUCCESS
     */
    private function creditPaidOrder(UserCoinPayment $order, string $method): bool
    {
        if ($this->makePayment($order->reference_id, $order->coin_id, $order->user_id, type: $method, pinnedCoins: $order->obtained_coins === null ? null : (int) $order->obtained_coins, pinnedUsd: $order->paid_usd, deferHold: true) !== false) {
            return true;
        }

        // false is also what a repeated delivery answers (the unique trx is taken): that order is already paid
        return CoinLog::query()->where('trx', $order->reference_id)->where('method', $method)->where('status', 1)->exists();
    }


    /**
     * The money the gateway says it took is the money the order asked for: the amount and currency stored when the order was opened, or,
     * for an order opened before they were stored, what $fallback computes (the package price at the current rate).
     *
     * @param \Closure():array{0:float,1:string} $fallback
     */
    private function orderPaidMatches(UserCoinPayment $order, mixed $amount, mixed $currency, \Closure $fallback): bool
    {
        if (! is_numeric($amount) || ! is_string($currency) || $currency === '') {
            return false;
        }

        [$expected, $expectedCurrency] = $order->expected_amount !== null
            ? [(float) $order->expected_amount, (string) $order->expected_currency]
            : $fallback();

        return abs((float) $amount - $expected) < 0.005 && strtoupper($currency) === strtoupper($expectedCurrency);
    }
}
