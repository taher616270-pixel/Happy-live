<?php

namespace Modules\Wallet\Support;

use Illuminate\Support\Facades\DB;

/**
 * The coins a user has been charged in total (users.total_charge_coins): written here by every charge and by a reversal of one,
 * then the named event user.charge_added tells whoever keeps something on that total (the charge level of levels-charge).
 */
final class ChargeTotal
{
    public static function add($userId, $amount): void
    {
        // one atomic UPDATE, not a PHP-side read-modify-write: two charges for the same user at the same instant
        // would both read the same starting total_charge_coins and the later save() would overwrite the other's increment.
        // $amount is negative when
        // UsersChargeAction reverses a charge. GREATEST(0, ...) floors the
        // total instead of letting a reversal larger than the user's real
        // charge history (e.g. two reversals of the same charge, or reward
        // coins mixed into the same counter elsewhere) drive it negative.
        DB::table('users')->where('id', $userId)->update([
            'total_charge_coins' => DB::raw('GREATEST(0, COALESCE(total_charge_coins, 0) + (' . (int) $amount . '))'),
        ]);

        // the charged total changed: whoever keeps a level on it brings it in line (the named event user.charge_added, after the write)
        event('user.charge_added', [(int) $userId]);
    }
}
