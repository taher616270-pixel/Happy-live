<?php

namespace Modules\Wallet\Support;

use App\Models\User;
use App\Support\UserExtensions;

/** What a user row answers for the coin wallet (coin_balance, coins_string). */
final class UserWalletSurface
{
    public static function register(): void
    {
        UserExtensions::cast('coin_balance', 'integer', 'wallet');
        UserExtensions::attribute('coins_string', fn (User $u) => numToString($u->coin_balance), 'wallet');
    }
}
