<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Support;

use App\Support\FeatureCalls;

/**
 * A user's dollar earnings row belongs to the feature that pays earnings. Without it a user has none to send, which refuses the
 * transfer; and the cut itself fails closed, so coins are never given for a cut nobody made.
 */
final class UserEarnings
{
    public static function hasRow(int $userId): bool
    {
        return (bool) FeatureCalls::call('user_earnings.has_row', false, $userId);
    }

    public static function cut(int $userId, float|int|string $usd): void
    {
        if (! FeatureCalls::has('user_earnings.cut')) {
            throw new \RuntimeException("'user_earnings.cut' is not answered: the earnings cannot be cut, so the transfer stops");
        }
        FeatureCalls::call('user_earnings.cut', null, $userId, $usd);
    }
}
