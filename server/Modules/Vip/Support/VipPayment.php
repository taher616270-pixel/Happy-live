<?php

declare(strict_types=1);

namespace Modules\Vip\Support;

use App\Support\FeatureCalls;

/**
 * The one place the VIP meets money. The wallet is another feature: the VIP asks it through these calls and never names its classes.
 * With the wallet absent nothing is sold (the levels are shown, the admin can still grant a VIP).
 */
final class VipPayment
{
    public const BALANCE = 'wallet.coin_balance';
    public const CHARGE = 'wallet.charge_coins';
    public const INSUFFICIENT = 'wallet.insufficient_response';
    private const REASON = 'vip';

    public static function open(): bool
    {
        return FeatureCalls::has(self::BALANCE) && FeatureCalls::has(self::CHARGE) && FeatureCalls::has(self::INSUFFICIENT);
    }

    public static function balance(mixed $user): int
    {
        return (int) FeatureCalls::call(self::BALANCE, 0, $user);
    }

    /** @return array{balance:int,ledger_id:int,replayed:bool}|null null when the balance does not cover it (nothing was written) */
    public static function charge(mixed $payer, int $amount, string $itemName, string $key): ?array
    {
        return FeatureCalls::call(self::CHARGE, null, $payer, $amount, self::REASON, $key, $itemName);
    }

    public static function insufficient(int $required, int $available): mixed
    {
        return FeatureCalls::call(self::INSUFFICIENT, null, $required, $available);
    }
}
