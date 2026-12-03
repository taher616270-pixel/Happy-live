<?php

declare(strict_types=1);

namespace Modules\Wallet\Support\Recharge;

/**
 * "A charge of $amount coins to $userId has been booked": the base tells whoever earns a commission on a recharge
 * (the invitation feature today) without naming it. Replaces the base's own copy of the inviter's commission
 * (UserCommon::UserEarnedInvitation's private steps).
 *
 * The feature binds the real one from its provider; a base without it binds NullRechargeCommission and nobody earns.
 * The implementation books into its own ledger only and moves no balance. It is idempotent per $chargeId > 0;
 * $chargeId = 0 is a caller that has no charge id (inline charges) and books once per call.
 *
 * $source names WHERE the coins came from (the SOURCE_* constants). The implementation decides which sources earn a commission, by an
 * explicit allowlist: an empty or unknown source earns nothing (owner 11-16: a commission is paid on real money only - a payment gateway,
 * a purchase from a shipping agency - never on admin coins, a conversion of earnings, or a transfer of coins already held).
 */
interface RechargeCommission
{
    /** real money in */
    public const SOURCE_GATEWAY = 'gateway';
    public const SOURCE_AGENCY_SALE = 'agency_sale';

    /** coins that are not real money in: named here so a caller says what it is, and an allowlist never has to guess */
    public const SOURCE_ADMIN_CHARGE = 'admin_charge';
    public const SOURCE_EARNINGS_CONVERSION = 'earnings_conversion';
    public const SOURCE_ROOM_EARNINGS = 'room_earnings';
    public const SOURCE_COIN_TRANSFER = 'coin_transfer';
    public const SOURCE_DOLLAR_TRANSFER = 'dollar_transfer';

    public function book(int $userId, int|float|string $amount, int $chargeId = 0, string $source = ''): void;

    /**
     * The same booking, handed to the queue AFTER the charge committed: never throws (the caller must answer success). If the queue
     * is unreachable it runs inline, and a failure there is recorded for replay (queue:retry), not lost.
     */
    public function dispatchForCharge(int $userId, int|float|string $amount, int $chargeId, string $source = ''): void;
}
