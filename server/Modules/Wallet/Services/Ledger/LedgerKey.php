<?php

namespace Modules\Wallet\Services\Ledger;

use Modules\Wallet\Enum\CoinLogType;
use Modules\Wallet\Entities\UserCoinLog;

/**
 * The per-operation key of a coin spend or grant: what is allowed in it, and what a repeat of it must be.
 *
 * Allowed: ASCII letters, digits and : _ . | - only (1-191). Anything else is refused up front: non-ASCII in the
 * ascii column is a database error (a 500), and a trailing space would compare equal to the same key without it under
 * the column's PAD SPACE collation ("Z" = "Z "), which is two operations read as one.
 *
 * A repeat is a replay only when it is the SAME operation: same type, same direction and same amount. The same key
 * arriving for a different type, direction or amount is a caller bug (or an attack) that would otherwise be answered
 * with "already done" and silently skip a real spend or grant, so it throws IdempotencyKeyConflict.
 */
final class LedgerKey
{
    private const PATTERN = '/^[A-Za-z0-9:_.|-]{1,191}\z/';

    /**
     * One call moves at most this many coins: past 2^53 a float cannot hold the amount exactly (the ledger helper takes
     * a float), so a bigger number would be recorded wrong. Not a business cap; operations above 1e9 are confirmed by
     * the caller.
     */
    public const MAX_COINS_PER_CALL = 9_000_000_000_000_000;

    /** the largest balance a wallet holds (the same 9e15: a screen or a script counts it exactly only up to 2^53): a credit or a correction past it is refused */
    public const MAX_BALANCE = 9_000_000_000_000_000;

    public static function assertAmount(int|float $coins): void
    {
        if (! is_finite((float) $coins) || $coins > self::MAX_COINS_PER_CALL) {
            throw new \InvalidArgumentException('the amount is not a finite number within ' . self::MAX_COINS_PER_CALL);
        }
    }

    /**
     * The key of an operation under a registered reason: the ledger stores the type, not the reason, so two reasons of one type with one key
     * would read as one operation. The reason (with its length, so a `|` in either cannot merge two pairs) is part of the key; a long one is hashed.
     */
    public static function scopedBy(string $reason, string $key): string
    {
        self::assertValid($key);
        $scoped = strlen($reason) . ':' . $reason . '|' . $key;
        try {
            self::assertValid($scoped);
        } catch (\InvalidArgumentException) {
            $scoped = 'h:' . sha1($scoped);
        }

        return $scoped;
    }

    public static function assertValid(string $key): void
    {
        if (preg_match(self::PATTERN, $key) !== 1) {
            throw new \InvalidArgumentException('the idempotency key must be 1-191 characters of A-Z a-z 0-9 : _ . | -');
        }
    }

    /**
     * The ledger line a key already holds, after checking that the repeat is the same operation.
     *
     * @param int|float $signedAmount negative for a spend, positive for a grant
     *
     * @throws IdempotencyKeyConflict
     */
    public static function replayOf(int $userId, string $key, CoinLogType $type, int|float $signedAmount): UserCoinLog
    {
        // A locking (current) read on purpose: under REPEATABLE READ a plain SELECT inside the caller's transaction reads
        // its old snapshot, which does not hold the row a concurrent request committed under the same key a moment ago.
        $line = UserCoinLog::where('user_id', $userId)->where('idempotency_key', $key)->sharedLock()->firstOrFail();

        if ($line->type !== $type->typeValue() || (float) $line->amount !== (float) $signedAmount) {
            throw new IdempotencyKeyConflict(sprintf(
                'key %s already holds %s %s, not %s %s',
                $key,
                $line->type,
                (float) $line->amount,
                $type->typeValue(),
                (float) $signedAmount
            ));
        }

        return $line;
    }
}
