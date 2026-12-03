<?php

namespace Modules\Wallet\Support;

use App\Models\User;
use App\Support\UserExtensions;

/** What a user row answers for the dollar wallet (salary, user_wallet_balance). */
final class UserSalarySurface
{
    public static function register(): void
    {
        // Money this account can actually be paid, read from the wallet (the wallet is the only pot, not user_target_earnings).
        UserExtensions::attribute('salary', fn (User $u) => \App\Support\UserPayload::value(null, 'payable_balance', (int) $u->id, 0), 'wallet');

        // the user's spendable wallet balance (the base's User model has no accessor for it)
        UserExtensions::attribute('user_wallet_balance', function (User $u) {
            $wallet = $u->userWallet;

            return $wallet ? wallet_available_by_wallet($wallet) : 0;
        }, 'wallet');
    }
}
