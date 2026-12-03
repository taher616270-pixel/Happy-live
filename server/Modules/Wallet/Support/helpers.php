<?php

use App\Helpers\Common;
use Modules\Wallet\Entities\UserWallet;

// Split from app/helper/helpers.php.
// Number formatting for the coin screens.
// Bodies unchanged.

function formatLargeNumber($number): string
{
    if ($number >= 1000000000000) {
        return number_format($number / 1000000000000, 2) . 'Trillion'; // Trillion
    } elseif ($number >= 1000000000) {
        return number_format($number / 1000000000, 2) . 'Billion'; // Billion
    } elseif ($number >= 1000000) {
        return number_format($number / 1000000, 2) . 'Million'; // Million
    } elseif ($number >= 1000) {
        return number_format($number / 1000, 2) . 'Thousand'; // Thousand
    }
    return number_format($number);
}


// the dollar wallet reads (moved out of the wallet's helpers: they read users_wallets)

if (!function_exists('wallet_available_by_user')) {
    function wallet_available_by_user($userId)
    {
        return wallet_available_by_wallet(UserWallet::firstOrCreate(['user_id' => $userId]));
    }
}


if (!function_exists('wallet_current_by_user')) {
    function wallet_current_by_user($userId)
    {
        $wallet = UserWallet::firstOrCreate(['user_id' => $userId]);

        $currentBalance = $wallet->balance ?? 0;
        $currentPending = $wallet->pending_amount ?? 0;

        return $currentBalance - $currentPending;
    }
}

if (!function_exists('wallet_available_by_wallet')) {
    /**
     * Money in a wallet that can still be spent.
     *
     * Computed with bcmath at the columns' own scale: subtracting these as
     * floats drifts by a fraction of a cent (the app and the panel would show 2130.72 and 2130.71 for one wallet).
     */
    function wallet_available_by_wallet($wallet)
    {
        if (!$wallet) {
            return 0;
        }

        $available = bcsub(
            bcsub(
                sprintf('%.2f', $wallet->balance ?? 0),
                sprintf('%.2f', $wallet->cut_amount ?? 0),
                2
            ),
            sprintf('%.2f', $wallet->pending_amount ?? 0),
            2
        );

        return (float) $available;
    }
}
