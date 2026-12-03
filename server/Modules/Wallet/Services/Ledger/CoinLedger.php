<?php

namespace Modules\Wallet\Services\Ledger;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Wallet\Support\CoinLedgerClasses;

/**
 * The only writer of f_wallet__coin_ledger. It is called from CoinCredit, CoinDebit, CoinReclaim and AdminBalanceAdjustment, inside
 * their transaction and after the user_coin_logs line; a feature never calls it (it passes its registered reason, the wallet knows the rest).
 *
 * One movement = two legs that sum to zero: the user's, and the counterparty's (a mint:/burn:/feature: account). Amounts are whole coins
 * (bigint). There is no update here and the table refuses one (trigger).
 *
 * Mode (config wallet.ledger_mode): `shadow` (default, L1) - a failure to write is logged and the movement goes on, nothing reads the ledger yet;
 * `strict` - the failure propagates and the movement rolls back (the mode L2 turns on); `off` - nothing is written.
 */
final class CoinLedger
{
    public const MODE_SHADOW = 'shadow';
    public const MODE_STRICT = 'strict';
    public const MODE_OFF = 'off';

    public const TABLE = 'f_wallet__coin_ledger';

    public static function mode(): string
    {
        $mode = config('wallet.ledger_mode', self::MODE_SHADOW);

        return in_array($mode, [self::MODE_SHADOW, self::MODE_STRICT, self::MODE_OFF], true) ? $mode : self::MODE_SHADOW;
    }

    /** @return string|null the txn_id written, null when nothing was written (off, or a shadow failure) */
    public static function record(LedgerEntry $e): ?string
    {
        $mode = self::mode();
        if ($mode === self::MODE_OFF) {
            return null;
        }

        try {
            return DB::transaction(fn () => self::write($e));
        } catch (\Throwable $failure) {
            // a deadlock (1213) or a lock wait timeout (1205) has already rolled the caller's whole transaction back: swallowing it would let the
            // caller go on outside a transaction (autocommit) and "commit" nothing. It goes up so the caller's own retry/abort sees it.
            if ($mode === self::MODE_STRICT || self::isConcurrencyFailure($failure) || $failure instanceof DeletedAccountRefused) {
                throw $failure;
            }
            Log::error('coin ledger shadow write failed', ['user_id' => $e->userId, 'type' => $e->type->typeValue(), 'error' => $failure->getMessage()]);

            return null;
        }
    }

    /**
     * Runs `$run` in a transaction and runs it again, up to `$attempts` in all, when a DEADLOCK cancels it (1213 / 40001): a lock wait timeout (1205) already waited its
     * fifty seconds and is thrown at once (DB::transaction's own attempts would run both again). Anything else is thrown at once.
     *
     * @param  callable(): string  $run
     */
    private static function runAgainOnDeadlock(callable $run, int $attempts): string
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction($run);
            } catch (\Throwable $failure) {
                if ($attempt >= $attempts || ! self::isDeadlock($failure)) {
                    throw $failure;
                }
            }
        }
    }

    /** a deadlock (1213, SQLSTATE 40001), not a lock wait timeout */
    private static function isDeadlock(\Throwable $e): bool
    {
        return $e instanceof \Illuminate\Database\DeadlockException
            || ($e instanceof \Illuminate\Database\QueryException && (int) ($e->errorInfo[1] ?? 0) === 1213);
    }

    public static function isConcurrencyFailure(\Throwable $e): bool
    {
        return $e instanceof \Illuminate\Database\DeadlockException
            || ($e instanceof \Illuminate\Database\QueryException && in_array((int) ($e->errorInfo[1] ?? 0), [1213, 1205], true));
    }

    /** the accounts of the entities that hold coins (regions.coins / countries.coins): `region:<id>` or `country:<id>` */
    public const ENTITY_ACCOUNT = '/^(region|country):[1-9][0-9]{0,18}\z/';

    /**
     * A coin movement of an ENTITY account (AdminPositions' EntityWalletService calls this inside its own transaction; the wallet does not
     * know regions). `$counter` is the other side: another entity (`region:3`), or `mint:sale` / `burn:...` / `user:<id>` text of the class.
     * Two legs that sum to zero: the entity's (account_kind 'entity') and the counter. Class: admin -> entity = mint_paid (with rate_n and usd_value
     * the caller infers), entity <-> entity and entity <-> user/agency = transfer. Same shadow / strict / off modes as record().
     *
     * @return string|null the txn_id written
     */
    public static function recordEntity(string $account, int $delta, string $class, string $counter, ?int $balanceAfter = null, ?string $reason = null, ?float $rateN = null, ?int $usdValue = null, ?int $actorAdminId = null, ?string $key = null): ?string
    {
        $mode = self::mode();
        if ($mode === self::MODE_OFF) {
            return null;
        }

        try {
            return DB::transaction(function () use ($account, $delta, $class, $counter, $balanceAfter, $reason, $rateN, $usdValue, $actorAdminId, $key) {
                if ($delta === 0 || preg_match(self::ENTITY_ACCOUNT, $account) !== 1) {
                    throw new \InvalidArgumentException('an entity movement needs a non-zero amount and an account like region:<id> or country:<id>');
                }
                if (! in_array($class, CoinLedgerClasses::ALLOWED, true)) {
                    throw new \InvalidArgumentException("the ledger class '{$class}' is not one of the closed list");
                }
                if ($key !== null) {
                    LedgerKey::assertValid($key);
                }
                [$kind, $ref] = array_pad(explode(':', $counter, 2), 2, null);
                $counterKind = in_array($kind, ['mint', 'burn', 'feature', 'user', 'agency'], true) ? $kind : 'feature';
                $counterAccountKind = $counterKind === 'user' ? 'feature' : $counterKind;
                if (in_array($kind, ['region', 'country'], true)) {
                    if (preg_match(self::ENTITY_ACCOUNT, $counter) !== 1) {
                        throw new \InvalidArgumentException('the other entity must look like region:<id> or country:<id>');
                    }
                    $counterAccountKind = 'entity';
                    $counterKind = 'entity';
                    $ref = $counter;
                }
                $txn = (string) Str::ulid();
                $common = [
                    'txn_id' => $txn, 'unit' => 'coin', 'class' => $class, 'feature' => 'regions', 'reason' => $reason ?? 'entity_wallet', 'legacy_type' => null,
                    'rate_n' => $rateN, 'usd_value' => $usdValue, 'actor_admin_id' => $actorAdminId,
                ];
                if ($key !== null) {
                    // a repeated key of the same entity answers the first operation and writes nothing
                    $first = DB::table(self::TABLE)->where('account_ref', $account)->where('idempotency_key', $key)->lockForUpdate()->first(['txn_id', 'amount', 'class']);
                    if ($first !== null) {
                        if ((int) $first->amount !== $delta || $first->class !== $class) {
                            throw new \InvalidArgumentException('the key of an entity movement is already used for another movement');
                        }

                        return (string) $first->txn_id;
                    }
                }
                DB::table(self::TABLE)->insert([
                    ...$common, 'leg_no' => 1, 'account_kind' => 'entity', 'account_ref' => $account, 'user_id' => null, 'amount' => $delta,
                    'balance_after' => $balanceAfter, 'counterparty_kind' => $counterKind, 'counterparty_ref' => $ref ?? $counter, 'idempotency_key' => $key,
                ]);
                DB::table(self::TABLE)->insert([
                    ...$common, 'leg_no' => 2, 'account_kind' => $counterAccountKind, 'account_ref' => $counterAccountKind === 'entity' ? $counter : ($ref ?? 'entity'), 'user_id' => null,
                    'amount' => -$delta, 'balance_after' => null, 'counterparty_kind' => 'entity', 'counterparty_ref' => $account, 'idempotency_key' => null,
                ]);

                return $txn;
            });
        } catch (\Throwable $failure) {
            if ($mode === self::MODE_STRICT || self::isConcurrencyFailure($failure) || $failure instanceof DeletedAccountRefused) {
                throw $failure;
            }
            Log::error('coin ledger shadow write failed (entity)', ['account' => $account, 'error' => $failure->getMessage()]);

            return null;
        }
    }

    /**
     * The accounts a feature keeps coins in: `<kind>:<name>`. The kinds are an allowed list, `pool` today (a prize pool such as `pool:lucky`); a feature that needs
     * another kind asks for it here. The shape keeps `mint`, `burn`, `feature`, `user`, `agency`, `region`, `country`, `entity` and anything unknown out of the account name.
     */
    public const FEATURE_ACCOUNT = '/^(?:pool):[a-z0-9_]{1,40}\z/D';

    /** the other side of a feature movement that is no account: `mint:<name>` or `burn:<name>` */
    /** how many times a call that owns its transaction runs again after a deadlock (processes that meet on one key after its first holder rolled back take turns) */
    public const FEATURE_ATTEMPTS = 6;

    private const FEATURE_COUNTER = '/^(?:mint|burn):[a-z0-9_]{1,40}\z/D';

    /**
     * The class of a feature's movement is tied to the other side and to the direction of the amount (the wallet owns the classes that mean a purchase, a conversion
     * or a give-up: mint_paid, mint_dollar, mint_exchange, burn_forfeit are never a feature's):
     *   mint_free   against `mint:<name>`, the account gains (> 0)
     *   burn_final | burn_claim | burn_partner | burn_adjust   against `burn:<name>`, the account gives (< 0)
     *   transfer    against another account of a feature, either direction
     */
    private const FEATURE_CLASS_RULES = [
        CoinLedgerClasses::MINT_FREE => ['side' => 'mint', 'sign' => 1],
        CoinLedgerClasses::BURN_FINAL => ['side' => 'burn', 'sign' => -1],
        CoinLedgerClasses::BURN_CLAIM => ['side' => 'burn', 'sign' => -1],
        CoinLedgerClasses::BURN_PARTNER => ['side' => 'burn', 'sign' => -1],
        CoinLedgerClasses::BURN_ADJUST => ['side' => 'burn', 'sign' => -1],
        CoinLedgerClasses::TRANSFER => ['side' => 'account', 'sign' => 0],
    ];

    /**
     * A coin movement of a FEATURE's own account (a prize pool such as `pool:lucky`), with no user in it: the feature feeds its pool, or sweeps what is left to
     * `burn:<name>`. Two legs that sum to zero: the account's (account_kind 'feature', account_ref the account) and the other side. The class, the other side and the
     * direction go together (FEATURE_CLASS_RULES). The key is required: the same account and key again answers the first operation (nothing written) when the
     * amount, the class and the other side are the same, and is an IdempotencyKeyConflict when any differs. The first leg is the claim of the key: two processes with
     * one key meet at the unique index (account, key), the second waits for the first and answers it. The caller's transaction is joined. Same shadow / strict / off modes
     * as record(); a deadlock or a lock timeout is thrown, never swallowed. Known gap: the feature names its own account, so a feature could write under another's key
     * space; the account kinds are an allowed list and the key is the feature's own to keep apart (nothing here stops two features from sharing an account name).
     *
     * @param  string  $feature  the slug of the feature that owns the account (a lowercase word)
     * @param  string  $account  `pool:<name>`
     * @param  int  $delta  the account's movement (positive = it gains, negative = it gives), never zero
     * @param  string  $class  mint_free, burn_final, burn_claim, burn_partner, burn_adjust or transfer
     * @param  string  $counter  `mint:<name>` | `burn:<name>` | another account like `pool:other`
     * @return string|null the txn_id written (the first one on a repeat), null when nothing was written (off, or a shadow failure)
     */
    public static function recordFeature(string $feature, string $account, int $delta, string $class, string $counter, string $reason, string $key, ?int $actorAdminId = null, ?int $balanceAfter = null): ?string
    {
        $mode = self::mode();
        if ($mode === self::MODE_OFF) {
            return null;
        }
        try {
            [$counterKind, $counterRef] = self::checkFeatureMovement($feature, $account, $delta, $class, $counter, $reason, $key);

            // a deadlock cancels the whole transaction it happens in: only a call that OWNS its transaction (no caller's one open) can run it again; inside a caller's
            // transaction the deadlock is thrown, and it is the caller's own DB::transaction($fn, $attempts) that runs the whole thing again
            $run = function () use ($feature, $account, $delta, $class, $reason, $key, $actorAdminId, $balanceAfter, $counterKind, $counterRef): string {
                $txn = (string) Str::ulid();
                $common = ['txn_id' => $txn, 'unit' => 'coin', 'class' => $class, 'feature' => $feature, 'reason' => $reason, 'legacy_type' => null, 'actor_admin_id' => $actorAdminId];
                try {
                    DB::table(self::TABLE)->insert([
                        ...$common, 'leg_no' => 1, 'account_kind' => 'feature', 'account_ref' => $account, 'user_id' => null, 'amount' => $delta,
                        'balance_after' => $balanceAfter, 'counterparty_kind' => $counterKind, 'counterparty_ref' => $counterRef, 'idempotency_key' => $key,
                    ]);
                } catch (UniqueConstraintViolationException) {
                    // the key is spent: a shared locking read sees what the other process has committed (the duplicate already holds the shared lock: an exclusive one would make the waiting processes deadlock on each other)
                    $first = DB::table(self::TABLE)->where('account_ref', $account)->where('idempotency_key', $key)->sharedLock()->first(['txn_id', 'amount', 'class']);
                    $other = $first === null ? null : DB::table(self::TABLE)->where('txn_id', $first->txn_id)->where('leg_no', 2)->first(['account_kind', 'account_ref']);
                    if ($first === null || (int) $first->amount !== $delta || $first->class !== $class || $other === null || $other->account_kind !== $counterKind || $other->account_ref !== $counterRef) {
                        throw new IdempotencyKeyConflict('the key of a feature movement is already used for another movement (amount, class or other side)');
                    }

                    return (string) $first->txn_id;
                }
                DB::table(self::TABLE)->insert([
                    ...$common, 'leg_no' => 2, 'account_kind' => $counterKind, 'account_ref' => $counterRef, 'user_id' => null, 'amount' => -$delta,
                    'balance_after' => null, 'counterparty_kind' => 'feature', 'counterparty_ref' => $account, 'idempotency_key' => null,
                ]);

                return $txn;
            };
            return self::runAgainOnDeadlock($run, DB::transactionLevel() === 0 ? self::FEATURE_ATTEMPTS : 1);
        } catch (\Throwable $failure) {
            if ($mode === self::MODE_STRICT || self::isConcurrencyFailure($failure)) {
                throw $failure;
            }
            Log::error('coin ledger shadow write failed (feature)', ['feature' => $feature, 'account' => $account, 'error' => $failure->getMessage()]);

            return null;
        }
    }

    /** @return array{0:string,1:string} the account_kind and the ref of the other side's leg: ('burn', 'lucky_app_profit') or ('feature', 'pool:other') */
    private static function checkFeatureMovement(string $feature, string $account, int $delta, string $class, string $counter, string $reason, string $key): array
    {
        if ($delta === 0 || preg_match('/^[a-z][a-z0-9_]{0,47}\z/D', $feature) !== 1 || preg_match(self::FEATURE_ACCOUNT, $account) !== 1) {
            throw new \InvalidArgumentException('a feature movement needs a non-zero amount, the slug of its feature and an account like pool:<name>');
        }
        $rule = self::FEATURE_CLASS_RULES[$class] ?? null;
        if ($rule === null) {
            throw new \InvalidArgumentException("the ledger class '{$class}' is not one a feature may write (the wallet keeps mint_paid, mint_dollar, mint_exchange and burn_forfeit)");
        }
        if (preg_match('/^[a-z0-9_.-]{1,64}\z/D', $reason) !== 1) {
            throw new \InvalidArgumentException('a feature movement has a reason of lowercase letters, digits and _ . -');
        }
        LedgerKey::assertValid($key);
        if (preg_match(self::FEATURE_COUNTER, $counter) === 1) {
            [$kind, $ref] = explode(':', $counter, 2);
        } elseif (preg_match(self::FEATURE_ACCOUNT, $counter) === 1 && $counter !== $account) {
            [$kind, $ref] = ['feature', $counter];
        } else {
            throw new \InvalidArgumentException('the other side of a feature movement is mint:<name>, burn:<name> or another account like pool:<name>');
        }
        $side = $kind === 'feature' ? 'account' : $kind;
        if ($rule['side'] !== $side || ($rule['sign'] !== 0 && ($delta > 0) !== ($rule['sign'] > 0))) {
            throw new \InvalidArgumentException("the class '{$class}' goes with " . $rule['side'] . ($rule['sign'] > 0 ? ' and a positive' : ($rule['sign'] < 0 ? ' and a negative' : '')) . ' amount of the account');
        }

        return [$kind, $ref];
    }

    /**
     * What a deleted account still held, given up after its restore period (AccountForfeit calls it inside its transaction, just before the account
     * is removed). Always strict: the account goes away right after, so a ledger that could not be written stops the removal instead of losing the record.
     * Two legs that sum to zero inside the unit: the user's (negative) and `burn:forfeit`. `$unit` is coin, or usd (amounts in 1/10000 USD).
     * The key `forfeit:<reason>:<user id>` (or the one the caller gives, with `meta` for what the line stands for: the call `wallet.record_forfeit`) makes a second give-up of the same thing a refusal by the table, not a second write.
     */
    public static function recordForfeit(int $userId, string $unit, int $amount, string $reason, ?float $rateN, ?int $usdValue, ?string $key = null, ?array $meta = null, bool $fromDollarPot = true, ?array $entity = null): string
    {
        if ($amount <= 0 || ! in_array($unit, ['coin', 'usd'], true)) {
            throw new \InvalidArgumentException('a give-up is a positive amount of coins or dollars');
        }
        $txn = (string) Str::ulid();
        $common = [
            'txn_id' => $txn, 'unit' => $unit, 'class' => CoinLedgerClasses::BURN_FORFEIT, 'feature' => 'wallet', 'reason' => $reason, 'legacy_type' => null,
            'counterparty_kind' => 'burn', 'counterparty_ref' => 'forfeit', 'rate_n' => $rateN, 'usd_value' => $usdValue,
            'meta' => $meta === null ? null : json_encode($meta),
        ];
        $key ??= 'forfeit:' . $reason . ':' . $userId;
        DB::transaction(function () use ($common, $userId, $amount, $unit, $key, $fromDollarPot, $entity) {
            // the dollar value of given-up diamonds never sat in the user's dollar pot: its leg is the system account `burn:forfeit_diamonds` (the user id stays on the line for the key), so the reconciliation of the pots does not see it
            [$kind, $ref] = $unit === 'usd' && ! $fromDollarPot ? ['burn', 'forfeit_diamonds'] : ($entity ?? ['user', null]);
            // an agency or a BD give-up sits on the account of the entity ($entity = [kind, id]) and names no user
            DB::table(self::TABLE)->insert([
                ...$common, 'leg_no' => 1, 'account_kind' => $kind, 'account_ref' => $ref, 'user_id' => $entity === null ? $userId : null, 'amount' => -$amount,
                'balance_after' => $unit === 'coin' ? 0 : null, 'idempotency_key' => $key,
            ]);
            DB::table(self::TABLE)->insert([
                ...$common, 'leg_no' => 2, 'account_kind' => 'burn', 'account_ref' => 'forfeit', 'user_id' => null, 'amount' => $amount,
                'balance_after' => null, 'idempotency_key' => null,
            ]);
        });

        return $txn;
    }

    /**
     * The dollars an admin takes off a user's wallet by hand (the profile's "deduct balance"), inside the caller's transaction and right after the wallet row was cut.
     * Two legs that sum to zero inside the unit: the user's (negative, `usd`, 1/10000 dollar) and `burn:adjust`. Class burn_adjust: the account holds less and nobody gained it.
     * Always strict (the money moved in the same transaction, so a ledger that could not be written cancels it); the key makes a repeated request one line.
     */
    public static function recordDollarDeduction(int $userId, int $usdUnits, string $reason, int $adminId, string $key): string
    {
        if ($usdUnits <= 0) {
            throw new \InvalidArgumentException('a deduction is a positive amount of dollars');
        }
        LedgerKey::assertValid($key);
        $txn = (string) Str::ulid();
        $common = [
            'txn_id' => $txn, 'unit' => 'usd', 'class' => CoinLedgerClasses::BURN_ADJUST, 'feature' => 'wallet', 'reason' => 'admin_dollar_deduction', 'legacy_type' => null,
            'counterparty_kind' => 'burn', 'counterparty_ref' => 'adjust', 'actor_admin_id' => $adminId, 'meta' => json_encode(['note' => $reason]),
        ];
        DB::table(self::TABLE)->insert([...$common, 'leg_no' => 1, 'account_kind' => 'user', 'account_ref' => null, 'user_id' => $userId, 'amount' => -$usdUnits, 'balance_after' => null, 'idempotency_key' => $key]);
        DB::table(self::TABLE)->insert([...$common, 'leg_no' => 2, 'account_kind' => 'burn', 'account_ref' => 'adjust', 'user_id' => null, 'amount' => $usdUnits, 'balance_after' => null, 'idempotency_key' => null]);

        return $txn;
    }

    /**
     * The place a line is issued from: the one feature whose signed feature.json lists the type as a credit type (a reward of the events, of the levels, of a daily prize),
     * else what the class table says. A report that groups by `feature` then answers "the coins that left, by place"; the wallet's own types stay `wallet`.
     */
    private static function ownerOf(string $type, string $fallback): string
    {
        $owners = \Modules\Wallet\Support\CoinCreditReasons::ownersOf($type);

        return count($owners) === 1 ? $owners[0] : $fallback;
    }

    private static function write(LedgerEntry $e): string
    {
        if ($e->amount === 0) {
            throw new \InvalidArgumentException('a ledger movement is not zero');
        }
        // a deleted account takes no new movement (only the give-up after its restore period, recordForfeit, and the restore itself, which writes nothing)
        if ($e->requireLiveAccount && DB::table('users')->where('id', $e->userId)->whereNotNull('deleted_at')->exists()) {
            throw new DeletedAccountRefused('the account is deleted: the ledger takes no movement of it');
        }
        $found = CoinLedgerClasses::classify($e->type, $e->amount, $e->itemName);
        $class = $e->class ?? $found['class'];
        if (! in_array($class, CoinLedgerClasses::ALLOWED, true)) {
            throw new \InvalidArgumentException("the ledger class '{$class}' is not one of the closed list");
        }
        if ($e->key !== null) {
            LedgerKey::assertValid($e->key);
        }
        $counterparty = $e->counterparty ?? $found['counterparty'];
        [$kind, $ref] = array_pad(explode(':', $counterparty, 2), 2, null);
        $oppositeKind = in_array($kind, ['mint', 'burn', 'feature'], true) ? $kind : 'feature';
        $oppositeRef = $oppositeKind === $kind ? $ref : $found['feature'];
        // the other side may be a feature's own account (`pool:lucky`, the shape recordFeature takes): the leg is that account, so the player's leg and the pool's own
        // feeds and sweeps all land on the one account and its balance is the sum of its legs
        if (preg_match(self::FEATURE_ACCOUNT, $counterparty) === 1) {
            // a user and a feature's account trade coins that stay in the system: the class is transfer, whatever the type says (a bet, a payout)
            if ($e->class !== null && $e->class !== CoinLedgerClasses::TRANSFER) {
                throw new \InvalidArgumentException("the class '{$e->class}' cannot be written against the account {$counterparty}: a user and a feature account trade as transfer");
            }
            $class = CoinLedgerClasses::TRANSFER;
            [$kind, $ref, $oppositeKind, $oppositeRef] = ['feature', $counterparty, 'feature', $counterparty];
        } elseif (! in_array($kind, ['mint', 'burn', 'feature', 'user'], true)) {
            throw new \InvalidArgumentException("the other side '{$counterparty}' of a movement is mint:, burn:, feature:, user: or an account like pool:<name>");
        }

        $txn = (string) Str::ulid();
        $type = $e->type->typeValue();
        $common = [
            'txn_id' => $txn, 'unit' => 'coin', 'class' => $class, 'feature' => self::ownerOf($type, $found['feature']), 'reason' => $e->reason ?? $type, 'legacy_type' => $type,
            'counterparty_kind' => $kind ?: 'feature', 'counterparty_ref' => $ref, 'claim_ref' => $e->claimRef, 'actor_admin_id' => $e->actorAdminId,
            'reverses_id' => $e->reversesId,
        ];

        DB::table(self::TABLE)->insert([
            ...$common, 'leg_no' => 1, 'account_kind' => 'user', 'account_ref' => null, 'user_id' => $e->userId,
            'amount' => $e->amount, 'balance_after' => $e->balanceAfter, 'idempotency_key' => $e->key,
            'legacy_source' => $e->legacyLogId === null ? null : 'user_coin_logs', 'legacy_id' => $e->legacyLogId,
        ]);
        DB::table(self::TABLE)->insert([
            ...$common, 'leg_no' => 2, 'account_kind' => $oppositeKind, 'account_ref' => $oppositeRef, 'user_id' => null,
            'amount' => -$e->amount, 'balance_after' => null, 'idempotency_key' => null, 'legacy_source' => null, 'legacy_id' => null,
        ]);

        return $txn;
    }
}
