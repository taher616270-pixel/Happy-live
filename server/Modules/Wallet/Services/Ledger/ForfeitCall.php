<?php

declare(strict_types=1);

namespace Modules\Wallet\Services\Ledger;

use App\Contracts\CoinRate;
use App\Models\User;
use App\Support\FeatureCalls;
use App\Support\FeatureSwitch;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Enum\UserDiamondLogType;

/**
 * The answer to the feature call `wallet.record_forfeit` (user, unit, amount, reason, key, usd = null): a balance of an account that is being deleted becomes the app's profit,
 * written to the ledger as `burn_forfeit` (the wallet's own class: no other feature writes it). The feature zeroes its own balance, in the transaction of the deletion, and
 * calls this to record what it took; the wallet never touches the feature's table.
 *
 *  - unit `coins`: a whole number of coins; `usd`: dollars as a plain decimal string (up to 4 places); `diamonds`: a whole number of diamonds. The count of diamonds is ALWAYS
 *    written (the diamond log, as the user diamonds are given up). The dollar leg is the owner's word: the feature that owns the diamonds sends their value as `usd` (a plain
 *    decimal string); with none sent only the count is recorded and the answer is null. The wallet never prices another feature's diamonds with the price of the user diamonds.
 *  - reason `account_deleted_<thing>`, key `forfeit:<user id>:<round>:<feature>:<thing>` (<round> is the number of the delete being settled, AccountForfeiters::current(); <feature> is the one that asks, read from the caller: it cannot be claimed): the same thing of the
 *    same account in the same round is the same line (nothing is written the second time and the first line's id is answered), another amount, unit or reason under the same key is an
 *    IdempotencyKeyConflict. AccountForfeit writes the same keys for the wallet's own balances (feature `wallet`: coins, user_diamonds, dollars), so one balance is never given up twice.
 *  - the things `coins`, `user_diamonds` and `dollars` are the wallet's own balances: only the wallet records them, a call from another feature is refused.
 *  - it runs INSIDE the transaction of the deletion, only while THIS account is being deleted (the base's AccountForfeiters says so; a soft-deleted account counts too), takes the
 *    account's row lock first (two deletions of one account queue, the second one sees the first one's line), and is always strict: a refusal or a failure is thrown, the caller's
 *    transaction is cancelled with it, so no balance leaves an account without its line.
 */
final class ForfeitCall
{
    private const UNITS = ['coins', 'usd', 'diamonds'];

    /** the balances the wallet itself holds (users.coin_balance, users.exchange_diamonds, users_wallets.balance) */
    public const WALLET_THINGS = ['coins', 'user_diamonds', 'dollars'];

    /** the entities (not users) whose balance a settler of the base port can give up: their line sits on the account of the entity itself */
    public const ENTITY_SUBJECTS = ['agency', 'bd'];

    /** for an `agency` or `bd` $subject, $id is the id of the entity (its own account), never a user: the subject is part of the key, so agency 5 and user 5 never meet */
    public static function key(int $id, string $feature, string $thing, ?int $round = null, ?string $subject = null): string
    {
        $entity = $subject !== null && in_array($subject, self::ENTITY_SUBJECTS, true) ? $subject . ':' : '';

        return 'forfeit:' . $entity . $id . ':' . ($round ?? self::roundOf($id, $subject)) . ':' . $feature . ':' . $thing;
    }

    /**
     * The settling round of this account: the number of the delete being settled now (AccountForfeiters::current()), else the last one the account took
     * (users.forfeit_round). Delete, restore, delete again are rounds 1, 2, 3, so a balance that is given up again after a restore is a new line, and the
     * same round asked twice is the same line.
     */
    public static function roundOf(int $userId, ?string $subject = null): int
    {
        $subject ??= 'user';
        $current = app(\App\Support\Account\AccountForfeiters::class)->current();
        if ($current !== null && $current['subject'] === $subject && $current['id'] === $userId) {
            return (int) $current['round'];
        }

        // an agency or a BD has one round (the key of a late credit says which credit it is)
        return $subject === 'user' ? (int) DB::table('users')->where('id', $userId)->value('forfeit_round') : 1;
    }

    /** the feature whose class asked the call (the frame that called FeatureCalls::call or ::require: a settler of AccountForfeiters asks with require), null for the base or a class of no feature */
    public static function callerFeature(): ?string
    {
        $frames = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 12);
        foreach ($frames as $i => $frame) {
            if (($frame['class'] ?? null) === FeatureCalls::class && in_array($frame['function'] ?? null, ['call', 'require'], true)) {
                $class = $frames[$i + 1]['class'] ?? null;

                return is_string($class) ? FeatureSwitch::ownerOfClass($class) : null;
            }
        }

        return null;
    }

    /** @return string|null the txn id of the line (the first one on a repeat), null when the amount has no dollar leg */
    public static function run(User|int|null $user, mixed $unit, mixed $amount, mixed $reason, mixed $key, mixed $usd = null, ?string $caller = null): ?string
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('wallet.record_forfeit runs inside the transaction of the deletion, with the balance zeroed in it');
        }
        if ($caller === null) {
            throw new \InvalidArgumentException('wallet.record_forfeit: the call is asked by a feature');
        }
        // inside the settling of an agency or a BD (or a late one of them) by THIS feature the line sits on the account of the entity: the user given is not read
        $entity = self::entityOf($caller);
        if ($entity !== null) {
            $userId = $entity['id'];
        } else {
            $userId = $user instanceof User ? (int) $user->getKey() : (int) $user;
            $row = $userId > 0 ? DB::table('users')->where('id', $userId)->lockForUpdate()->first(['id', 'deleted_at']) : null;
            if ($row === null) {
                throw new \InvalidArgumentException('wallet.record_forfeit: the account does not exist');
            }
            if (! self::beingDeleted($userId, $row->deleted_at, $caller)) {
                throw new \LogicException('wallet.record_forfeit: this account is not being deleted now');
            }
        }
        if (! is_string($unit) || ! in_array($unit, self::UNITS, true)) {
            throw new \InvalidArgumentException('wallet.record_forfeit: the unit is coins, diamonds or usd');
        }
        if (! is_string($reason) || preg_match('/^account_deleted_([a-z0-9_]{1,40})\z/D', $reason, $thing) !== 1) {
            throw new \InvalidArgumentException('wallet.record_forfeit: the reason is account_deleted_<thing>');
        }
        $thing = $thing[1];
        if ($caller !== 'wallet' && in_array($thing, self::WALLET_THINGS, true)) {
            throw new \InvalidArgumentException("wallet.record_forfeit: '{$thing}' is a balance of the wallet: only the wallet records it");
        }
        $expected = self::key($userId, $caller, $thing, null, $entity['subject'] ?? null);
        if ($key !== $expected) {
            throw new \InvalidArgumentException("wallet.record_forfeit: the key of this give-up is {$expected}");
        }
        if ($unit === 'usd') {
            if (! self::plainDollars($amount)) {
                throw new \InvalidArgumentException('wallet.record_forfeit: dollars are a plain decimal above zero, up to 4 places');
            }
            $amount = (int) bcmul((string) $amount, '10000', 0);
        } elseif (! is_int($amount) || $amount <= 0) {
            throw new \InvalidArgumentException('wallet.record_forfeit: coins and diamonds are a whole number above zero');
        }
        $usdUnits = null;
        if ($usd !== null) {
            if ($unit !== 'diamonds' || ! self::plainDollars($usd)) {
                throw new \InvalidArgumentException('wallet.record_forfeit: only diamonds carry a value, a plain decimal above zero');
            }
            $usdUnits = (int) bcmul((string) $usd, '10000', 0);
        }
        if ($entity !== null && $unit === 'diamonds' && $usdUnits === null) {
            throw new \InvalidArgumentException('wallet.record_forfeit: the diamonds of an agency or a BD are recorded by their dollar value (usd)');
        }

        return self::record($userId, $caller, $thing, $unit, $amount, $usdUnits, $entity['subject'] ?? null);
    }

    /**
     * The write itself, for the call and for AccountForfeit. $amount is coins, diamonds, or units of 1/10000 dollar. Diamonds: $usdUnits is the owner's value; the wallet's own
     * user diamonds (feature wallet, thing user_diamonds) are valued at the day's price.
     */
    public static function record(int $userId, string $feature, string $thing, string $unit, int $amount, ?int $usdUnits = null, ?string $subject = null): ?string
    {
        $entity = $subject !== null && in_array($subject, self::ENTITY_SUBJECTS, true) ? [$subject, (string) $userId] : null;
        $key = self::key($userId, $feature, $thing, null, $subject);
        $reason = 'account_deleted_' . $thing;
        $meta = ['unit' => $unit, 'thing' => $thing, 'feature' => $feature, 'amount' => $unit === 'usd' ? number_format($amount / 10000, 4, '.', '') : $amount];
        $rate = null;
        $priced = $unit === 'coins' || ($unit === 'diamonds' && $feature === 'wallet' && $thing === 'user_diamonds');
        if ($priced) {
            // the day's price values what has a value in dollars; with no price set the call throws and the deletion is cancelled with it
            $n = app(CoinRate::class)->current();
            $rate = (float) $n;
        }
        if ($unit === 'coins') {
            [$ledgerUnit, $units, $usdValue] = ['coin', $amount, intdiv($amount * 10000, $n)];
        } elseif ($unit === 'usd') {
            [$ledgerUnit, $units, $usdValue] = ['usd', $amount, $amount];
        } else {
            $units = $priced ? intdiv($amount * 10000, $n) : ($usdUnits ?? 0);
            [$ledgerUnit, $usdValue] = ['usd', $units];
        }

        // a locking read sees what another transaction committed after this one's snapshot began; the account row is locked, so no other writer of this key is in between
        $line = fn () => DB::table(CoinLedger::TABLE)->when($entity === null, fn ($q) => $q->where('user_id', $userId), fn ($q) => $q->where('account_ref', (string) $userId)->whereNull('user_id'))->where('idempotency_key', $key)->where('leg_no', 1)->lockForUpdate()->first(['txn_id', 'amount', 'reason', 'unit']);

        if ($unit === 'diamonds' && $entity === null) {
            $log = DB::table('f_wallet__diamond_logs')->where('user_id', $userId)->where('idempotency_key', $key)->lockForUpdate()->first(['amount']);
            if ($log !== null) {
                $first = $line();
                if ((int) $log->amount !== -$amount || ($units > 0) !== ($first !== null) || ($first !== null && self::differs($first, $units, $reason, $ledgerUnit))) {
                    throw new IdempotencyKeyConflict('wallet.record_forfeit: this give-up was already recorded for another amount');
                }

                return $first === null ? null : (string) $first->txn_id;
            }
            $now = now();
            DB::table('f_wallet__diamond_logs')->insert([
                'user_id' => $userId, 'type' => UserDiamondLogType::FORFEIT->value, 'amount' => -$amount, 'balance_before' => $amount, 'coins' => 0,
                'idempotency_key' => $key, 'rate_n' => $rate === null ? null : (int) $rate, 'created_at' => $now, 'updated_at' => $now,
            ]);

            return $units > 0 ? CoinLedger::recordForfeit($userId, $ledgerUnit, $units, $reason, $rate, $usdValue, $key, $meta, false, $entity) : null;
        }

        $first = $line();
        if ($first === null) {
            return CoinLedger::recordForfeit($userId, $ledgerUnit, $units, $reason, $rate, $usdValue, $key, $meta, true, $entity);
        }
        if (self::differs($first, $units, $reason, $ledgerUnit)) {
            throw new IdempotencyKeyConflict('wallet.record_forfeit: this give-up was already recorded for another amount');
        }

        return (string) $first->txn_id;
    }

    private static function differs(object $first, int $units, string $reason, string $ledgerUnit): bool
    {
        return (int) $first->amount !== -$units || $first->reason !== $reason || $first->unit !== $ledgerUnit;
    }

    private static function plainDollars(mixed $v): bool
    {
        return (is_string($v) || is_int($v)) && preg_match('/^\d{1,12}(\.\d{1,4})?\z/D', (string) $v) === 1 && bccomp((string) $v, '0', 4) > 0;
    }

    /**
     * The agency or the BD whose settling (a delete, or a late one) is open for THIS feature: the line is written on that entity's own account. Null for a user's settling
     * and for any other caller (another feature's code is never given the entity of a settler that is not its own).
     *
     * @return array{subject: string, id: int}|null
     */
    private static function entityOf(string $caller): ?array
    {
        $port = \App\Support\Account\AccountForfeiters::class;
        $context = class_exists($port) ? app($port)->current() : null;
        if ($context === null || ($context['feature'] ?? null) !== $caller || ! in_array($context['subject'], self::ENTITY_SUBJECTS, true)) {
            return null;
        }

        return ['subject' => (string) $context['subject'], 'id' => (int) $context['id']];
    }

    /**
     * May this feature record a give-up against this user now? Yes for a user already deleted (a soft delete, whoever asks: the line is keyed by the feature that asks), and
     * while a settling of the base's AccountForfeiters is open (a user's delete, an agency's, a BD's, or a late one for what is already gone) only for the feature whose settler
     * is running (`current()['feature']` must be the caller): another feature's code, or code outside every settler, cannot write a profit on a user because some delete is going on.
     * A settling of a user is for that user only; the settling of an agency or a BD never reaches a user here (it is written on the account of the entity, see entityOf).
     */
    private static function beingDeleted(int $userId, mixed $deletedAt, string $caller): bool
    {
        if ($deletedAt !== null) {
            return true;
        }
        $port = \App\Support\Account\AccountForfeiters::class;
        $context = class_exists($port) ? app($port)->current() : null;
        if ($context === null || ($context['feature'] ?? null) !== $caller) {
            return false;
        }

        return $context['subject'] === 'user' && (int) $context['id'] === $userId;
    }
}
