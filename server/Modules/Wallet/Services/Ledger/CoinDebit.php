<?php

namespace Modules\Wallet\Services\Ledger;

use App\Domain\Repositories\UserRepository;
use Modules\Wallet\Enum\CoinLogType;
use Modules\Wallet\Helpers\UserCoinLogHelper;
use App\Models\User;
use Modules\Wallet\Entities\UserCoinLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * THE way a feature takes coins from users.coin_balance, the counterpart of CoinCredit.
 *
 * The key is claimed FIRST, as the ledger line itself (UNIQUE (user_id, idempotency_key)), and only then are the coins
 * taken with the conditional UPDATE `WHERE coin_balance >= ?` (UserRepository::decrementUserCoins, the one statement every paid
 * path already trusts). Order matters: claiming after the UPDATE would debit twice before the collision is seen. A
 * refused spend throws NotInfMoneyException from inside this method's own savepoint, so the claim is rolled back with
 * it and the same key can be retried after a top-up. A key that was already spent returns `replayed`, moves nothing and
 * answers the balance now, not the one after the first debit. An item name past the column (255) is cut. `$actorAdminId` and `$ledgerReason` (an admin's deduction: who and why) go onto the ledger line, as in CoinCredit.
 *
 * Runs inside the caller's transaction (it opens a savepoint when there is one), so a failure after the debit, the
 * goods that could not be created, takes the coins and the key back together. Merged ledger types are refused.
 */
final class CoinDebit
{
    private const ITEM_NAME_MAX = 255;

    public static function charge(User $user, int $amount, CoinLogType $type, string $key, ?string $itemName = null, ?int $actorAdminId = null, ?string $ledgerReason = null): DebitResult
    {
        if ($amount < 1) {
            throw new \InvalidArgumentException('a charge must be at least one coin');
        }
        LedgerKey::assertAmount($amount);
        LedgerKey::assertValid($key);
        $itemName = $itemName === null ? null : mb_substr($itemName, 0, self::ITEM_NAME_MAX);

        return DB::transaction(function () use ($user, $amount, $type, $key, $itemName, $actorAdminId, $ledgerReason) {
            try {
                $ledgerId = UserCoinLogHelper::logByType((int) $user->getKey(), -$amount, 0, $type, $itemName, 0, null, null, null, $key);
            } catch (UniqueConstraintViolationException) {
                return self::replay($user, $key, $type, $amount);
            }

            $after = app(UserRepository::class)->decrementUserCoins($user, $amount);

            UserCoinLog::whereKey($ledgerId)->update(['amount_before' => $after + $amount]);

            CoinLedger::record(new LedgerEntry((int) $user->getKey(), -$amount, (int) $after, $type, $key, (int) $ledgerId, null, null, null, $actorAdminId, null, null, false, $ledgerReason));

            return new DebitResult((int) $after, false, (int) $ledgerId);
        });
    }

    /**
     * The debit of a MERGED ledger type (one whose history line a queued job folds into the previous row, so a per-row key cannot hold on it:
     * charge() refuses it). The conditional UPDATE under the row lock, the history line and the coin ledger line are written together inside the
     * caller's transaction, so they leave with the coins or not at all. The once-only guard is the caller's own claim in that same transaction
     * (a provider's order id): there is no key here. A balance that does not cover it throws NotInfMoneyException and writes nothing.
     *
     * $itemName is the name the history line carries when it is not the type's own (a gift's name).
     *
     * @return int the balance after the debit
     */
    public static function chargeMerged(User $user, int $amount, CoinLogType $type, ?string $itemName = null): int
    {
        if ($amount < 1) {
            throw new \InvalidArgumentException('a charge must be at least one coin');
        }
        LedgerKey::assertAmount($amount);
        if (! $type->meta()['queue_job']) {
            throw new \InvalidArgumentException("{$type->typeValue()} is not a merged ledger type: use charge() with a key");
        }

        return DB::transaction(function () use ($user, $amount, $type, $itemName) {
            $after = (int) app(UserRepository::class)->decrementUserCoins($user, $amount);

            UserCoinLogHelper::logByType((int) $user->getKey(), -$amount, $after + $amount, $type, $itemName);
            CoinLedger::record(new LedgerEntry((int) $user->getKey(), -$amount, $after, $type));

            return $after;
        });
    }

    private static function replay(User $user, string $key, CoinLogType $type, int $amount): DebitResult
    {
        $line = LedgerKey::replayOf((int) $user->getKey(), $key, $type, -$amount);

        $now = DB::table('users')->where('id', $user->getKey())->sharedLock()->value('coin_balance');

        return new DebitResult((int) $now, true, (int) $line->getKey());
    }
}
