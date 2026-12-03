<?php

declare(strict_types=1);

namespace Modules\Wallet\Services\Ledger;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** The answer to the feature call `wallet.coin_balance` (user): the coins the user holds now, a whole number, read from the row. */
final class CoinBalanceCall
{
    public static function run(User|int $user): int
    {
        $id = $user instanceof User ? (int) $user->getKey() : $user;

        return (int) DB::table('users')->where('id', $id)->value('coin_balance');
    }
}
