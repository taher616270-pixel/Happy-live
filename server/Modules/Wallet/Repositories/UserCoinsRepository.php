<?php

namespace Modules\Wallet\Repositories;

use App\Domain\Repositories\UserRepository;
use Modules\Wallet\Exceptions\NotInfMoneyException;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The coin balance of a user (users.coin_balance) read and moved by the wallet: the debit that refuses below zero, the credit in one statement. These were
 * methods of the base's UserRepository; the wallet binds this class in its place (WalletServiceProvider), so every \App\Domain\Repositories\UserRepository the
 * container hands out can spend and credit coins, and a server without the wallet has no balance to move.
 */
class UserCoinsRepository extends UserRepository
{
    public function decrementCoinsById(int $userId, $coins)
    {
        return $this->decrementUserCoins($this->model->findOrFail($userId), $coins);
    }

    /**
     * Take coins off a user in one conditional statement.
     *
     * Every paid path in the product reaches this method. A `$user->decrement('coin_balance', $n)` after a
     * `$user->coin_balance < $price` read would be an unconditional UPDATE on a model resolved at the top of the request,
     * with nothing holding the row between the test and the write: anything that committed in that window would be spent
     * twice and `coin_balance` would go below zero. Measured on all five callers in
     * Modules/Family/Tests/Feature/Wallet/RemainingAbsoluteWritesTest.php.
     *
     * The gate rides in the WHERE clause now: MySQL subtracts from what the
     * row actually holds, and the affected-row count IS the balance check.
     * COALESCE because users.coin_balance is nullable - a NULL balance has to read as
     * zero and refuse, not as "NULL >= price is unknown, so skip it".
     *
     * A refusal THROWS. Returning false would have been quieter and wrong:
     * not one of the five callers reads the return value, so a false would
     * have let the family/pack/VIP/message be created for nothing. The throw
     * also unwinds the transaction each caller opens around this - which is
     * the only reason the goods do not outlive the payment.
     *
     * A raw statement fires no model events, so what `decrement()`'s
     * updating/updated hooks did (User::boot) is re-created below. `new_gift`
     * is not among them: that hook only raises the badge when coin_balance goes UP.
     *
     * @return int the balance AFTER the debit, read back from the row, so the
     *             caller's ledger records the balance the money actually left.
     *
     * @throws NotInfMoneyException
     */
    public function decrementUserCoins($user, $coins)
    {
        $amount = (float) $coins;

        // A "decrement" of a negative number is a credit. `qty` reaches
        // MallService and VipService straight off the request body with no
        // validation, and price * -5 passes a `balance < total` gate, so this
        // is the difference between a purchase screen and a minting screen.
        if ($amount < 0) {
            throw new NotInfMoneyException(__('Invalid amount'));
        }

        // A free item is a configuration, not a refusal - and it has to skip
        // the statement, since a debit of nothing changes no row and would
        // read back as "balance too low".
        if ($amount == 0) {
            return (int) DB::table('users')->where('id', $user->id)->value('coin_balance');
        }

        $affected = DB::update(
            'UPDATE users
                SET coin_balance = COALESCE(coin_balance, 0) - ?, updated_at = ?
              WHERE id = ?
                AND deleted_at IS NULL
                AND COALESCE(coin_balance, 0) >= ?',
            [$amount, (new User)->freshTimestampString(), $user->id, $amount]
        );

        if ($affected === 0) {
            // The row this statement's own WHERE just refused to touch - not
            // $user->coin_balance, which is whatever the auth middleware resolved at the
            // top of the request and is exactly the stale number that let the
            // caller's pre-check pass in the first place.
            $currentBalance = (int) DB::table('users')->where('id', $user->id)->value('coin_balance');

            throw new NotInfMoneyException(
                __('wallet::api_responses.insufficient_balance'),
                required: (int) $amount,
                available: $currentBalance,
            );
        }

        $after = (int) DB::table('users')->where('id', $user->id)->value('coin_balance');

        // Callers keep using this model, and several save() it again further
        // down. syncOriginalAttribute is what stops that save() writing the
        // pre-debit balance back absolutely and undoing the statement above.
        $user->coin_balance = $after;
        $user->syncOriginalAttribute('coin_balance');

        // What the `updated` hook did. Without the forget, the balance reads
        // stale for ten minutes.
        // After the commit when the caller is inside a transaction (a forget before it lets a concurrent read cache the old balance).
        $userId = $user->id;
        $agencyId = $user->agency_id;
        \App\Support\AfterCommit::guarded(function () use ($userId, $agencyId) {
            Cache::forget("data_user_{$userId}");

            // What the `updating` hook did.
            if ($agencyId) {
                \App\Support\FeatureCalls::call('agency.clear_cache', null, $agencyId);
            }
        }, 'coin balance cache clear failed after a committed debit', ['user_id' => $userId]);

        return $after;
    }
}
