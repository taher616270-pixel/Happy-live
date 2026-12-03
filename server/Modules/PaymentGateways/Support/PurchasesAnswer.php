<?php

namespace Modules\PaymentGateways\Support;

use App\Models\User;
use Carbon\Carbon;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Modules\Wallet\Entities\CoinLog;

/**
 * The coin purchases, as plain numbers and arrays, for the screens that show them (FeatureCalls payments.purchased_coins_total /
 * payments.recent_purchases): the finance cards of the dashboard ask; none of them names a class of this feature.
 * `$users` narrows to the users the caller may see (the same closure the caller hands every other question about users); null = everyone.
 */
final class PurchasesAnswer
{
    /** The coins of the COMPLETED purchases (status 1; an open or pending order is not a purchase) between two moments. */
    public static function totalCoins(Carbon $from, Carbon $to, ?Closure $users = null): float
    {
        return (float) self::scoped(CoinLog::query(), $users)
            ->where('status', 1)
            ->where('created_at', '>=', $from)
            ->where('created_at', '<=', $to)
            ->sum('obtained_coins');
    }

    /**
     * The latest completed purchases (status 1), newest first.
     *
     * @return list<array{id:int,gateway:string,amount:mixed,status:mixed,date:string}>
     */
    public static function recent(?Closure $users = null, int $limit = 6): array
    {
        return self::scoped(CoinLog::with('coin.paymentCoin'), $users)
            ->where('status', 1)
            ->latest()
            ->orderByDesc('id')   // same-second rows: the newest id first
            ->take(max(1, $limit))
            ->get()
            ->map(fn ($p) => [
                'id' => (int) $p->id,
                'gateway' => (string) ($p->coin->paymentCoin->title ?? ''),
                'amount' => $p->obtained_coins,
                'status' => $p->status,
                'date' => Carbon::parse($p->created_at)->format('Y-m-d'),
            ])
            ->all();
    }

    private static function scoped(Builder $query, ?Closure $users): Builder
    {
        // a store test purchase (a license tester: Google took no money, the row is marked) is not a purchase
        // probed: code deployed before its migration ran must not break the finance cards
        if (\App\Support\SchemaProbe::hasColumn('coin_logs', 'is_test')) {
            $query->where('is_test', 0);
        }
        if ($users === null) {
            return $query;
        }

        // the buyer is a USER: an agency's purchase carries the agency's id, which can equal some user's id. A row with NO type is a user's too: the column came after the first
        // purchases (all of them users', added nullable and never filled in), and a database built fresh has it nullable with no default
        return $query->where(fn (Builder $type) => $type->where('user_type', User::class)->orWhereNull('user_type'))
            ->whereIn('user_id', tap(User::query(), $users)->select('users.id'));
    }
}
