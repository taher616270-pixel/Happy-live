<?php

namespace Modules\AgencyApp\Services\Earnings;

use App\Helpers\Common;
use App\Services\SettingsService;

/**
 * KEY (the settings key of the rate) is the single source of truth, referenced from the production and test call sites,
 * including tests/Feature/Regression/TargetRateMemoSurvivesOctaneFlushTest.php which pins the memoization contract below.
 */
class TargetDiamondsRateService
{
    /**
     * Diamonds that equal 1 USD when pricing an agency target.
     *
     * THE single source for this number. It drives real payouts - the host share, the agency share, the BD share and the app
     * profit all divide by it - so admin display and payout math must never read it from two places.
     *
     * Owner-editable from Agency Settings. The legacy key zones_coins is still read as a fallback so existing targets keep pricing
     * EXACTLY as before until the new value is set; drop the fallback once the migration has copied it everywhere.
     */
    public const KEY = 'agency_target_diamonds_per_usd';

    private const TARGET_RATE_MEMO_KEY = 'meow.target_rate.resolved';

    public static function getTargetDiamondsPerUsd()
    {
        // Memoised for one request/job only. Cache::rememberForever does not
        // store a null, so while the new key is still unset every call would
        // re-query — and this runs once per host inside the salary loop.
        // A plain `static` would be wrong here: under Octane it survives
        // between requests, so a rate saved in the panel would not take effect
        // until the workers restarted. Scoped container bindings are flushed
        // between operations (config/octane.php -> FlushTemporaryContainerInstances).
        // The closure must RE-RESOLVE, not close over an already-computed value.
        // forgetScopedInstances() (what FlushTemporaryContainerInstances calls)
        // drops the resolved instance but leaves the binding, so bound() stays
        // true and make() re-runs this closure. A closure that captured the rate
        // by value would hand back the first request's number for the whole life
        // of the worker -- exactly the staleness the scoping was chosen to avoid.
        // The container still memoises within one request/job: singleton
        // resolution caches the instance until the next flush.
        $app = app();

        if (! $app->bound(self::TARGET_RATE_MEMO_KEY)) {
            $app->scoped(self::TARGET_RATE_MEMO_KEY, fn () => self::resolveTargetDiamondsPerUsd());
        }

        return $app->make(self::TARGET_RATE_MEMO_KEY);
    }

    /** Reads the rate fresh from the settings cache (which the Setting observer invalidates on save). */
    private static function resolveTargetDiamondsPerUsd(): float
    {
        return self::configuredTargetDiamondsPerUsd() ?? 1.0;
    }

    /**
     * Whether a real rate is configured, as opposed to resolveTargetDiamondsPerUsd()
     * having fallen back to 1.0 because neither settings key held a usable value.
     *
     * HostEarningsService freezes a snapshot of this rate onto a new
     * user_target_earnings row; a fallback value frozen there never self-corrects
     * once the real rate is set, because the frozen column then always wins
     * over the live one. This lets the caller refuse to freeze in that case.
     */
    /**
     * The coins of a dollar the target's payout rows RECORD (user_target_earnings / unit_target_payouts.target_rate_diamonds_per_usd):
     * the coin's price (CoinRate, one price since the owner's 11-11 decision; a gift coin is a host diamond), null when the wallet has
     * none. A record only: the amounts are the ones saved on the level or the unit (TierAmounts, UnitTargetLedger), nothing is priced
     * from it (Adam's P3 11-18: the record still read this class's old key, which nothing writes any more).
     */
    public static function recordedRate(): ?float
    {
        try {
            $coins = (int) app(\App\Contracts\CoinRate::class)->current();
        } catch (\App\Exceptions\CoinRateUnavailable) {
            return null;
        }

        return $coins > 0 ? (float) $coins : null;
    }

    public static function isTargetDiamondsPerUsdConfigured(): bool
    {
        return self::configuredTargetDiamondsPerUsd() !== null;
    }

    private static function configuredTargetDiamondsPerUsd(): ?float
    {
        foreach ([self::KEY, 'zones_coins'] as $key) {
            // Same bare cache
            // key (neither is money-protected - reads bypass write
            // protection anyway) and same cold-boot Schema guard, now inside
            // SettingsService::getSettingValue() itself.
            $value = SettingsService::getSettingValue($key);

            // A zero or negative rate would divide by zero / invert the payout,
            // so it is treated as unset rather than trusted.
            if (is_numeric($value) && (float) $value > 0) {
                return (float) $value;
            }
        }

        return null;
    }

    public static function getTargetUsd($diamonds, $percentage)
    {
        return self::getTargetUsdAtRate($diamonds, $percentage, self::getTargetDiamondsPerUsd());
    }

    /**
     * Same conversion as getTargetUsd(), at an EXPLICIT rate instead of the
     * live one. The frozen-snapshot path (HostEarningsService) uses this to
     * reprice a window at the rate its own row already committed to, instead
     * of whatever agency_target_diamonds_per_usd holds right now — see
     * UserTargetEarning::target_rate_diamonds_per_usd (voice-room/meow-live-backend
     * unified-earnings-engine step 2).
     */
    public static function getTargetUsdAtRate($diamonds, $percentage, $rate)
    {
        $usd = $diamonds / $rate;
        $userUsd = $usd * $percentage / 100;

        return self::roundToTwoDecimalPlaces($userUsd);
    }

    public static function getMaxCoins()
    {
        return self::getTargetDiamondsPerUsd();
    }

    public static function roundToTwoDecimalPlaces($number)
    {
        return floor($number * 100) / 100;
    }
}
