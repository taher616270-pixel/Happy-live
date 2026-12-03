<?php

namespace Modules\Wallet\Admin;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Entities\WalletLog;

/** The "wallet transactions" tab of the panel's user profile (admin/users/{id}?tab=wallet_logs): the dollar ledger rows of that user, newest first. */
final class ProfileLogsTab
{
    public const KEY = 'wallet_logs';

    public static function render(User $user, Request $request): string
    {
        $year = $request->query('year');
        $month = $request->query('month');
        // sargable ranges instead of whereYear/whereMonth, which wrap created_at in a function and disable the (user_id, created_at) index
        $logs = WalletLog::where('user_id', $user->id)
            ->when($year && $month, function ($q) use ($year, $month) {
                $start = Carbon::create((int) $year, (int) $month, 1)->startOfMonth();
                $q->whereBetween('created_at', [$start, $start->copy()->endOfMonth()]);
            })
            ->when($year && ! $month, function ($q) use ($year) {
                $start = Carbon::create((int) $year, 1, 1)->startOfYear();
                $q->whereBetween('created_at', [$start, $start->copy()->endOfYear()]);
            })
            ->when(! $year && $month, fn ($q) => $q->whereMonth('created_at', (int) $month))
            ->orderByDesc('id')
            ->paginate(20, ['*'], 'wallet_logs_page')
            ->appends(['tab' => self::KEY, 'year' => $year, 'month' => $month]);

        return view('wallet::profile.logs', ['user' => $user, 'walletLogs' => $logs, 'deductBalances' => self::balancesOf($user)])->render();
    }

    /** what the "deduct balance" dialog shows as the current balance of each unit: what an administrator could take now (the dollars are the spendable ones) */
    private static function balancesOf(User $user): array
    {
        $row = DB::table('users')->where('id', $user->id)->first(['coin_balance', 'exchange_diamonds', 'points']);
        $wallet = DB::table('users_wallets')->where('user_id', $user->id)->first(['balance', 'cut_amount', 'pending_amount']);

        return [
            'coins' => (int) ($row->coin_balance ?? 0),
            'diamonds' => (int) ($row->exchange_diamonds ?? 0),
            'points' => (int) ($row->points ?? 0),
            'dollars' => $wallet === null ? 0.0 : max(0.0, round((float) $wallet->balance - (float) $wallet->cut_amount - (float) $wallet->pending_amount, 2)),
        ];
    }
}
