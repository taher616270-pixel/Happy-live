<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Support;

use Modules\Wallet\Services\Ledger\AdminBalanceAdjustment;

/**
 * Every charge an admin makes from this feature (a user, a charge agency, the owner's top-up of an agency in the engine) asks the amount typed again above
 * one figure (salim 2026-11-21): CONFIRM_ABOVE coins. The wallet keeps its own, higher, threshold for its corrections (wallet 1.24.1); this feature names
 * its own once, here, and every door reads it. The absolute ceiling of one press stays the wallet's (ABSOLUTE_MAX_COINS).
 */
final class AdminChargeConfirm
{
    public const CONFIRM_ABOVE = 1_000_000_000;

    /** whether $coins may go through with what was typed in confirm_amount: up to CONFIRM_ABOVE without it, above only with the same amount typed again */
    public static function confirmed(int|float $coins, mixed $typed): bool
    {
        return AdminBalanceAdjustment::amountConfirmed($coins, $typed, self::CONFIRM_ABOVE);
    }
}
