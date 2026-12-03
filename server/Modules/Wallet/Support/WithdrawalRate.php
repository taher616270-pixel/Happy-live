<?php

namespace Modules\Wallet\Support;

/**
 * Dollar->coin rate for a money conversion (coins per 1 USD: coins = usd * rate). It is no longer a price of its own: each of the three old keys
 * is the coin price N times the percent of its destination (ConvertRates: to myself / to another user / to a shipping agency), so nothing converts
 * at more than N and the old settings are not read. A destination with no percent set, or a key that is no conversion, answers null and the caller
 * fails loud: nothing is priced at a silent default.
 */
final class WithdrawalRate
{
    private const DESTINATIONS = [
        'withdrawal_rate_user_to_self' => ConvertRates::SELF,
        'withdrawal_rate_user_to_user' => ConvertRates::USER,
        'withdrawal_rate_user_to_agent' => ConvertRates::AGENT,
    ];

    public static function of(string $key)
    {
        $destination = self::DESTINATIONS[$key] ?? null;
        if ($destination === null) {
            return null;
        }
        $perUsd = ConvertRates::coinsPerUsd($destination);

        return $perUsd === null || $perUsd <= 0 ? null : (string) $perUsd;
    }
}
