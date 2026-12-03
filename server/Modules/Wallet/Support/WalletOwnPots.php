<?php

declare(strict_types=1);

namespace Modules\Wallet\Support;

use App\Support\Money\DollarPots;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The wallet's own two kinds of dollar pot, registered in the base's registry (App\Support\Money\DollarPots): `user` (users_wallets by user_id) and `agency`
 * (agency_wallets by agency_id). The provider hands `register` to the registry as the wallet's registrar, so the registry runs it at boot and again after every
 * `flush` (a test that flushes finds them again). What they can pay now is the balance minus what was already cut and minus what is held for withdrawals not yet
 * decided (`pending_amount`).
 */
final class WalletOwnPots
{
    public const OWNER = 'wallet';

    public static function register(): void
    {
        foreach (['user' => ['users_wallets', 'user_id'], 'agency' => ['agency_wallets', 'agency_id']] as $kind => [$table, $column]) {
            DollarPots::register(
                $kind,
                fn (int $id): bool => Schema::hasTable($table) && DB::table($table)->where($column, $id)->lockForUpdate()->value('id') !== null,
                self::OWNER,
                null,
                self::available($table, $column),
                self::cut($table, $column),
            );
        }
    }

    private static function available(string $table, string $column): callable
    {
        return function (int $id) use ($table, $column): string {
            $row = DB::table($table)->where($column, $id)->lockForUpdate()->first(['balance', 'cut_amount', 'pending_amount']);
            if ($row === null) {
                return '0';
            }
            $free = bcsub(bcsub((string) $row->balance, (string) $row->cut_amount, 2), (string) $row->pending_amount, 2);

            // a wallet that was driven below zero (by an old write) pays nothing: the answer is a decimal string, never a negative one
            return bccomp($free, '0', 2) < 0 ? '0' : $free;
        };
    }

    private static function cut(string $table, string $column): callable
    {
        return function (int $id, string $usd) use ($table, $column): void {
            if (preg_match('/\A\d{1,12}(\.\d{1,2})?\z/', $usd) !== 1) {
                throw new \InvalidArgumentException('the dollars of this pot are cut to the cent');
            }
            // the test is in the statement too: whatever wrote the row between the read and here, the cut never takes the account under zero
            $taken = DB::table($table)->where($column, $id)->whereRaw('balance - cut_amount - pending_amount >= ?', [$usd])->update(['cut_amount' => DB::raw('cut_amount + ' . $usd), 'updated_at' => now()]);
            if ($taken !== 1) {
                throw new \RuntimeException('the dollar pot holds less than the cut');
            }
        };
    }
}
