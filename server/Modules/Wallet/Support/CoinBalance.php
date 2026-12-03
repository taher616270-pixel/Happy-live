<?php

namespace Modules\Wallet\Support;


use App\Support\AfterCommit;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The atomic part of adding coins to users.coin_balance, below both layers that need it: Modules\Wallet\Services\Ledger\CoinCredit
 * (adds and writes the ledger line) and the callers that write their own ledger line (adds, the caller
 * writes its own line). It lives in Support so the repository does not reach up into a service.
 *
 * increase() is one UPDATE on the row as it is now (COALESCE: users.coin_balance is nullable, NULL + n is NULL), then the balance it
 * produced is read back. It must run inside the caller's transaction when the caller writes a ledger line, so a failed line
 * rolls the credit back; add() wraps it in its own. settle() does what a save() would: new_gift on the model, the caller's
 * model in line (so a later save() cannot write the old value back), the two user caches and the agency cache.
 */
final class CoinBalance
{
    /** The "new gift" flag is a column of the gifts feature: a server without that feature has none, and a credit must still go through. */
    private static function hasNewGiftFlag(): bool
    {
        return \App\Support\SchemaProbe::hasColumn('users', 'new_gift');
    }

    /** @return int|float the balance that resulted */
    public static function increase(User $user, int|float $coins): int|float
    {
        if ($coins <= 0) {
            throw new \InvalidArgumentException('a credit must be positive');
        }

        // the ceiling is tested inside the UPDATE, under the row lock: two credits at once cannot both fit under it
        $updated = DB::update(
            'UPDATE users SET coin_balance = COALESCE(coin_balance, 0) + ?,' . (self::hasNewGiftFlag() ? ' new_gift = 1,' : '') . ' updated_at = ? WHERE id = ? AND deleted_at IS NULL AND COALESCE(coin_balance, 0) + ? <= ?',
            [$coins, now()->format('Y-m-d H:i:s'), $user->getKey(), $coins, \Modules\Wallet\Services\Ledger\LedgerKey::MAX_BALANCE]
        );
        if ($updated !== 1) {
            if (DB::table('users')->where('id', $user->getKey())->whereNull('deleted_at')->exists()) {
                throw new \Modules\Wallet\Exceptions\BalanceCeilingExceeded("user {$user->getKey()}: the coins would pass the largest balance");
            }
            throw new \DomainException("user {$user->getKey()} not found");
        }

        return DB::table('users')->where('id', $user->getKey())->value('coin_balance') + 0;
    }

    public static function settle(User $user, int|float $after): void
    {
        $user->coin_balance = $after;
        $user->syncOriginalAttribute('coin_balance');
        if (self::hasNewGiftFlag()) {
            $user->new_gift = 1;
            $user->syncOriginalAttribute('new_gift');
        }

        // After the commit when the caller is inside a transaction: forgetting earlier lets a concurrent read put the
        // pre-commit balance back into the cache for ten minutes.
        $userId = $user->getKey();
        $agencyId = $user->agency_id;
        AfterCommit::guarded(function () use ($userId, $agencyId) {
            Cache::forget("data_user_{$userId}");
            if ($agencyId) {
                \App\Support\FeatureCalls::call('agency.clear_cache', null, $agencyId);
            }
        }, 'coin balance cache clear failed after a committed credit', ['user_id' => $userId]);
    }

    /** @return int|float the balance that resulted */
    public static function add(User $user, int|float $coins): int|float
    {
        $after = DB::transaction(fn () => self::increase($user, $coins));
        self::settle($user, $after);

        return $after;
    }
}
