<?php

namespace Modules\Gifts\Support;

use App\Models\User;

/** A user whose coin balance went up has a new gift to look at: the flag User::boot() used to raise itself; same condition, same flag. */
final class UserNewGiftFlag
{
    public static function register(): void
    {
        // a recharge (the wallet's event, after its transaction committed) raises the same flag; no model event fires on a raw balance update
        \Illuminate\Support\Facades\Event::listen(\Modules\Wallet\Events\CoinsRecharged::class, function ($event): void {
            \Illuminate\Support\Facades\DB::table('users')->where('id', $event->userId)->where('new_gift', 0)->update(['new_gift' => 1]);
        });
        User::updating(function (User $user) {
            if ($user->coin_balance > $user->getOriginal('coin_balance')) {
                $user->new_gift = true;
            }
        });
    }
}
