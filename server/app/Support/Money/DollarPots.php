<?php

declare(strict_types=1);

namespace App\Support\Money;

use Illuminate\Support\Facades\DB;

/**
 * The places dollars are held, by KIND of account: what a dollar operation locks before it reads or writes anything about an account (`DollarPots::lock`).
 * The registry is the base's: a feature that holds dollars registers the kind of its account (the wallet registers `user` and `agency`, the BD add-on `bd`), and a
 * feature that pays from a pot (the payment gateways, the conversion of dollars into coins) asks the base and never names the feature that owns it. Each kind is
 * registered with ONE function that locks the rows of that pot (in a fixed order, inside the caller's transaction) and says whether the pot exists; the base never
 * names a feature or a table, and a kind nobody registered has no pot.
 *
 *   DollarPots::register('<kind>', fn (int $id): bool => ...lock the rows of the pot with this id, true when it exists, 'owner_key',
 *       fn (): array => [<id> => <dollars held, in 1/10000 USD>, ...]);   // the last one is optional: the reconciliation compares it with the ledger
 *
 * Two more functions make a pot payable (the caller cuts, records the conversion (UsdToCoinLedger::record) and credits the coins (wallet.credit_coins) in ONE transaction: a cut that stands without the coins, or coins without the cut, is a loss): `available` (fn (int $id): string, the dollars the account can pay now, a plain bcmath decimal) and `cut` (fn (int $id, string $usd): void,
 * takes the dollars off the account on the rows the lock took). `DollarPots::cut` is the only way in: it asks for the caller's open transaction, locks the pot, refuses an
 * amount over what is available (nothing is written) and then calls the feature's cut.
 * A kind belongs to the feature that registered it: another owner taking it is a LogicException, the same owner again (a provider booting twice) replaces its functions.
 * A kind is the `account_kind` of the ledger's legs, so the names the ledger uses for its own accounts (burn, mint, feature, entity, region, country) are refused.
 *
 * The wallet's name of this class (an alias of it, the same class) is for the features that still name it.
 */
class DollarPots
{
    /** the names of the ledger's own accounts: a kind is an `account_kind` of its legs, so none of them is a kind of pot */
    private const LEDGER_NAMES = ['burn', 'mint', 'feature', 'entity', 'region', 'country'];

    /** the two kinds of the owner of the wallet row, reserved to it whatever the order the providers boot in: any other owner asking for one is refused like a bad name */
    private const RESERVED = ['user' => 'wallet', 'agency' => 'wallet'];

    /** @var array<string, callable(): void> owner => what puts its kinds in the registry: run when it is given and again after every `flush` */
    private static array $registrars = [];

    /** @var array<string, array{owner: string, lock: callable(int): bool, balances: ?callable(): array<int, int>, available: ?callable(int): string, cut: ?callable(int, string): void}> */
    private static array $kinds = [];

    /**
     * @param  callable(int): bool  $lock  locks the pot of the account `$id` and answers whether it exists
     * @param  callable(): array<int|string, int>|null  $balances  what each account of the kind holds, in 1/10000 USD (for the reconciliation)
     * @param  callable(int): string|null  $available  the dollars the account can pay now (a plain decimal string); given together with `$cut`. It MUST read with a locking read (lockForUpdate / sharedLock): a plain read inside the transaction sees the snapshot taken before the lock waited and misses the cut a concurrent process just committed, so two of them both pass. The read is not the guard though: see `$cut`
     * @param  callable(int, string): void|null  $cut  takes the dollars off the account, on the rows `$lock` took, inside the caller's transaction. It MUST carry the sufficiency test inside its own UPDATE statement (`... WHERE balance - cut_amount >= ?`, and treat zero affected rows as a refusal): that test, not the earlier read of `available`, is what stops two concurrent cuts from both passing (a pot without it let two processes through)
     */
    public static function register(string $kind, callable $lock, string $owner, ?callable $balances = null, ?callable $available = null, ?callable $cut = null): void
    {
        if (($available === null) !== ($cut === null)) {
            throw new \InvalidArgumentException("the dollar pot kind '{$kind}' gives both `available` and `cut`, or neither");
        }
        if (preg_match('/^[a-z][a-z_]{0,11}\z/', $kind) !== 1 || in_array($kind, self::LEDGER_NAMES, true) || trim($owner) === '' || (isset(self::RESERVED[$kind]) && self::RESERVED[$kind] !== $owner)) {
            throw new \InvalidArgumentException("'{$kind}' is not a kind a feature may register (the ledger's own account names are taken, user and agency are the wallet's, and an owner is named)");
        }
        $taken = self::$kinds[$kind]['owner'] ?? null;
        if ($taken !== null && $taken !== $owner) {
            throw new \LogicException("the dollar pot kind '{$kind}' is already registered by '{$taken}' (second registration by '{$owner}')");
        }
        self::$kinds[$kind] = ['owner' => $owner, 'lock' => $lock, 'balances' => $balances, 'available' => $available, 'cut' => $cut];
    }

    /** what each account of a registered kind holds (1/10000 USD), or null when the kind gave no reader */
    public static function balances(string $kind): ?array
    {
        $read = self::$kinds[$kind]['balances'] ?? null;

        return $read === null ? null : $read();
    }

    /** the kinds that have a pot, in the order they were registered */
    public static function kinds(): array
    {
        return array_keys(self::$kinds);
    }

    public static function has(string $kind): bool
    {
        return in_array($kind, self::kinds(), true);
    }

    /** locks the pot of the account (inside the caller's transaction) and answers whether it exists; a kind nobody registered has none */
    public static function lock(string $kind, int $id): bool
    {
        if ($id <= 0) {
            return false;
        }

        return isset(self::$kinds[$kind]) && (self::$kinds[$kind]['lock'])($id) === true;
    }

    /** the dollars the account can pay now (a plain decimal string): call it after `lock`, in the transaction that cuts */
    public static function available(string $kind, int $id): string
    {
        $dollars = self::reader($kind)($id);
        if (! is_string($dollars) || preg_match('/\A\d{1,12}(\.\d{1,6})?\z/', $dollars) !== 1) {
            throw new \LogicException("the dollar pot kind '{$kind}' answered an available that is not a plain decimal string");
        }

        return $dollars;
    }

    /**
     * Takes dollars off an account of a kind: inside the caller's transaction only, the pot locked first, never more than `available` (a refusal writes nothing),
     * and the feature's own cut runs on the rows that lock took. A refusal is a RuntimeException, like the cut of the earnings has always been.
     *
     * @param  string  $usd  a plain decimal above zero, at most 4 places
     */
    public static function cut(string $kind, int $id, string $usd): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('a dollar cut runs inside the transaction of its caller, with the pot locked in it');
        }
        if (preg_match('/\A\d{1,12}(\.\d{1,4})?\z/', $usd) !== 1 || bccomp($usd, '0', 4) <= 0) {
            throw new \InvalidArgumentException('the dollars of a cut are a plain decimal above zero');
        }
        $cut = self::$kinds[$kind]['cut'] ?? null;
        if ($cut === null) {
            throw new \InvalidArgumentException("the dollar pot kind '{$kind}' cannot be cut: nobody registered it with a cut");
        }
        if (! self::lock($kind, $id)) {
            throw new \RuntimeException("the dollar pot of {$kind} {$id} does not exist");
        }
        if (bccomp($usd, self::available($kind, $id), 4) > 0) {
            throw new \RuntimeException("the dollar pot of {$kind} {$id} holds less than the cut");
        }
        $cut($id, $usd);
    }

    /** @return callable(int): string */
    private static function reader(string $kind): callable
    {
        $read = self::$kinds[$kind]['available'] ?? null;
        if ($read === null) {
            throw new \InvalidArgumentException("the dollar pot kind '{$kind}' has no available: nobody registered it with one");
        }

        return $read;
    }

    /**
     * The owner's way of putting its kinds in the registry (the wallet's provider gives it): it runs now and again after every `flush`, so a registry that was
     * flushed is the registry as it was after boot. The same owner again replaces its registrar.
     *
     * @param  callable(): void  $register
     */
    public static function registrar(string $owner, callable $register): void
    {
        self::$registrars[$owner] = $register;
        $register();
    }

    /** for tests: forgets the registered kinds and puts back the ones the registrars give */
    public static function flush(): void
    {
        self::$kinds = [];
        foreach (self::$registrars as $register) {
            $register();
        }
    }
}
