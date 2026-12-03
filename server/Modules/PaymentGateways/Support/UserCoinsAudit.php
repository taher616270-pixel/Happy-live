<?php

namespace Modules\PaymentGateways\Support;

use Modules\Wallet\Services\Ledger\AdminBalanceAdjustment;

/**
 * The word to the super admin when a staff member who is not the super admin charges or deducts a USER more than the shared ceiling of one correction
 * (AdminBalanceAdjustment::MAX_COINS, the same figure that asks for the amount typed again). The twin of AgencyCoinsAudit for a user; the ceiling is the
 * constant, never a number written here.
 */
final class UserCoinsAudit
{
    public const EVENT = 'payment_gateways.user_coins_big_charge';

    public static function shouldAlert(int $coins, bool $actorIsSuper): bool
    {
        return ! $actorIsSuper && abs($coins) > AdminBalanceAdjustment::MAX_COINS;
    }

    public static function alert(string $user, string $actor, int $coins): void
    {
        \App\Services\Notifications\Notifier::sendSafely(self::EVENT, 'admins', [
            'admin' => $actor,
            'user' => $user,
            'amount' => number_format(abs($coins)),
            'direction' => $coins < 0 ? __('paymentgateways::admin.charge_deduct') : __('paymentgateways::admin.charge_add'),
        ]);
    }
}
