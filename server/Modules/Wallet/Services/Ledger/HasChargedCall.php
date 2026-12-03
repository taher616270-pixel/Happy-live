<?php

declare(strict_types=1);

namespace Modules\Wallet\Services\Ledger;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Enum\UserCoinLogType;

/**
 * The answer to the feature call `wallet.has_charged` (user): whether the user ever got coins for real money, read from the ledger.
 * A paid gateway order (`payment`, `google_pay`) or a charge by a shipping agency (`app_charge` under its own item name `app_charges`, or `usd-charge` when
 * the agent paid in dollars) counts. A gift, a reward, a test purchase, a conversion of room earnings and an admin's charge or
 * correction do not: `users.total_charge_coins` is not used because an admin charge moves it too.
 */
final class HasChargedCall
{
    /** the item names a shipping agency's charge is written under: the type's own (app_charges) or `usd-charge` (the agent paid in dollars) */
    private const AGENCY_ITEMS = ['app_charges', 'usd-charge'];

    public static function run(User|int $user): bool
    {
        $id = $user instanceof User ? (int) $user->getKey() : $user;

        return DB::table('user_coin_logs')
            ->where('user_id', $id)
            ->where(function ($q): void {
                $q->whereIn('type', [UserCoinLogType::PAYMENT->value, UserCoinLogType::GOOGLE_PAY->value])
                    ->orWhere(function ($agency): void {
                        $agency->where('type', UserCoinLogType::APP_CHARGE->value)
                            ->whereIn('item_name', self::AGENCY_ITEMS);
                    });
            })
            ->where('amount', '>', 0)
            ->exists();
    }
}
