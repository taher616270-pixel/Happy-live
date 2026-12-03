<?php

namespace Modules\Wallet\Services\Ledger;

use Modules\Wallet\Enum\CoinLogType;
use Modules\Wallet\Events\CoinsRecharged;
use Modules\Wallet\Helpers\UserCoinLogHelper;
use App\Models\User;
use Modules\Wallet\Entities\UserCoinLog;
use App\Support\AfterCommit;
use Modules\Wallet\Support\CoinBalance;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * THE way a prize or grant adds coins to users.coin_balance.
 *
 * `$user->coin_balance += $n; $user->save()` is not an addition, it is a declaration of what the balance now is, computed from
 * a number read earlier by someone who holds no lock: whatever the user spent in between is erased and minted back
 * (1000, spend 900, a 10-coin level reward lands on 1010, not 110). The addition is done by the database on the row
 * as it is NOW, the new balance is read in the same transaction, and the ledger line takes its "before" from that
 * (after - coins), so the two cannot disagree. A ratchet test forbids the old form anywhere in app/ and Modules/.
 *
 * The UPDATE itself holds the row lock until the transaction ends, so the read-back that follows is the balance this
 * credit produced and nobody else's; no separate lockForUpdate is needed (dropping one would change nothing, which
 * is why there is none). Zero rows updated (a missing or soft-deleted user) is an error, never a silent no-op.
 *
 * The ledger line is written INSIDE the same transaction (queue-backed log types are held until it commits by
 * UserCoinLogHelper itself): a failed log rolls the credit back, so a retried job cannot pay twice with one log.
 *
 * COALESCE because users.coin_balance is nullable: NULL + n is NULL and would blank a wallet.
 *
 * A raw statement fires no model events, so what save() relied on is re-created: new_gift (the app draws the gift
 * badge from it), the two cache keys the `updated` hook cleared, and the agency cache. The caller's model is brought
 * in line (syncOriginalAttribute) so a later save() of it cannot write the old value back.
 *
 * A caller may pass a per-operation `$key`. The key is claimed FIRST, as the ledger line (UNIQUE (user_id,
 * idempotency_key)); the same key again is `replayed` and credits nothing. Keyless callers behave as before (27 sites
 * today); new callers send a key. A recharge type (gateway, agent, admin, BD, region) dispatches CoinsRecharged after
 * the transaction commits, carrying the ledger line's id whether or not a key was sent.
 */
final class CoinCredit
{
    /**
     * Add the coins and write the ledger line, atomically.
     *
     * @return int|float the balance that resulted
     */
    public static function credit(User $user, int|float $coins, CoinLogType $type, ?string $itemName = null, ?string $key = null, ?string $ledgerClass = null, ?string $ledgerCounterparty = null, ?int $actorAdminId = null, ?string $ledgerReason = null): int|float
    {
        return self::apply($user, $coins, $type, $itemName, $key, $ledgerClass, $ledgerCounterparty, $actorAdminId, $ledgerReason)->balanceAfter;
    }

    /**
     * Same as credit() but tells the caller what happened: the ledger line's id and whether the key was already spent.
     */
    public static function creditWithReceipt(User $user, int|float $coins, CoinLogType $type, ?string $itemName = null, ?string $key = null): CreditReceipt
    {
        return self::apply($user, $coins, $type, $itemName, $key);
    }

    /**
     * For a site whose amount comes from data (a prize row, a box, a refund column):
     * a value that is not a positive number is nothing to credit, so it is skipped with a warning instead of throwing
     * inside the caller's transaction (credit() refuses it). `$type` null = balance only, the caller writes its own line.
     * A real deduction is NOT routed through this.
     *
     * @return int|float|null the balance that resulted, null when skipped
     */
    public static function creditIfPositive(User $user, mixed $coins, ?CoinLogType $type, string $site, ?string $itemName = null): int|float|null
    {
        if (! is_numeric($coins) || $coins <= 0) {
            \Illuminate\Support\Facades\Log::warning('coin credit skipped: amount is not a positive number', ['site' => $site, 'user_id' => $user->getKey(), 'amount' => is_scalar($coins) ? $coins : gettype($coins)]);

            return null;
        }

        return self::apply($user, $coins + 0, $type, $itemName)->balanceAfter;
    }

    /**
     * Add the coins and nothing else, for a caller that writes its own ledger line.
     *
     * @return int|float the balance that resulted
     */
    public static function add(User $user, int|float $coins): int|float
    {
        return self::apply($user, $coins, null)->balanceAfter;
    }

    private static function apply(User $user, int|float $coins, ?CoinLogType $type, ?string $itemName = null, ?string $key = null, ?string $ledgerClass = null, ?string $ledgerCounterparty = null, ?int $actorAdminId = null, ?string $ledgerReason = null): CreditReceipt
    {
        if (! is_finite((float) $coins) || $coins <= 0) {
            throw new \InvalidArgumentException('a credit must be a positive, finite number');
        }
        LedgerKey::assertAmount($coins);
        if ($key !== null) {
            if ($type === null) {
                throw new \InvalidArgumentException('a key needs a ledger type');
            }
            LedgerKey::assertValid($key);
        }

        $receipt = DB::transaction(function () use ($user, $coins, $type, $itemName, $key, $ledgerClass, $ledgerCounterparty, $actorAdminId, $ledgerReason) {
            $ledgerId = null;
            if ($key !== null) {
                try {
                    $ledgerId = UserCoinLogHelper::logByType((int) $user->getKey(), $coins, 0, $type, $itemName, 0, null, null, null, $key);
                } catch (UniqueConstraintViolationException) {
                    $line = LedgerKey::replayOf((int) $user->getKey(), $key, $type, $coins);

                    return new CreditReceipt($line->amount_before + $line->amount, (int) $line->getKey(), true);
                }
            }

            $after = CoinBalance::increase($user, $coins);

            if ($key !== null) {
                UserCoinLog::whereKey($ledgerId)->update(['amount_before' => $after - $coins]);
            } elseif ($type !== null) {
                $ledgerId = UserCoinLogHelper::logByType((int) $user->getKey(), $coins, $after - $coins, $type, $itemName);
            }

            if ($type !== null) {
                CoinLedger::record(new LedgerEntry((int) $user->getKey(), (int) round($coins), (int) $after, $type, $key, $ledgerId, $ledgerClass, $ledgerCounterparty, null, $actorAdminId, null, $itemName, false, $ledgerReason));
            }

            return new CreditReceipt($after, $ledgerId, false);
        });

        if (! $receipt->replayed) {
            CoinBalance::settle($user, $receipt->balanceAfter);
            self::announceRecharge($user, $coins, $type, $key, $receipt);
        }

        return $receipt;
    }

    private static function announceRecharge(User $user, int|float $coins, ?CoinLogType $type, ?string $key, CreditReceipt $receipt): void
    {
        $source = $type?->rechargeSource();
        if ($source === null || $receipt->ledgerId === null) {
            return;
        }

        AfterCommit::guarded(
            fn () => event(new CoinsRecharged((int) $user->getKey(), $coins, $type->typeValue(), $source, $receipt->ledgerId, $key, $receipt->balanceAfter)),
            'CoinsRecharged dispatch failed after a committed recharge',
            ['user_id' => $user->getKey(), 'ledger_id' => $receipt->ledgerId]
        );
    }
}
