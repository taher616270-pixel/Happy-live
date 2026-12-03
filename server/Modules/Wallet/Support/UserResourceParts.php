<?php

namespace Modules\Wallet\Support;

use App\Models\User;
use App\Support\UserPayload;

/** The coin and the dollar balance in the panel's user answer: the base resource read them off the user; same values, no keys without the wallet. */
final class UserResourceParts
{
    public static function register(): void
    {
        UserPayload::extend('show_user', 'wallet', fn (User $user): array => [
            'coins' => number_format($user->coin_balance),
            'balance' => $user->salary,
        ]);
    }
}
