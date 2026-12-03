<?php

declare(strict_types=1);

namespace Modules\Wallet\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * Who besides a user can own a coin_logs row (its `owner` morph) and be credited when the row is claimed: the base credits a
 * User itself (CoinHelper::applyCoinLog, through CoinCredit); a feature that owns another kind of buyer (the shipping agency of
 * the agencies feature) registers how to credit it, from its provider.
 *
 *   CoinLogOwners::register(ShippingAgency::class, 'agencies', function (Model $owner, CoinLog $log): Model|false { ... });
 *
 * MONEY. The closure runs INSIDE CoinHelper::applyCoinLog's transaction, with the coin_logs row already locked and its status
 * re-read: it must lock the owner row (lockForUpdate), credit `$log->obtained_coins` with an atomic increment, and return the
 * locked owner, or false when there is nothing to credit (the whole claim then answers false and credits nothing). It must not
 * open a transaction. An owner whose class has no registration is not credited: the claim answers false, as it always did for an
 * owner it did not know.
 */
final class CoinLogOwners
{
    /** @var array<class-string,array{owner:string,credit:Closure}> */
    private static array $owners = [];

    /** @param class-string $ownerClass @param Closure(Model, \Modules\Wallet\Entities\CoinLog): (Model|false) $credit */
    public static function register(string $ownerClass, string $owner, Closure $credit): void
    {
        if (isset(self::$owners[$ownerClass]) && self::$owners[$ownerClass]['owner'] !== $owner) {
            throw new \LogicException("coin log owner '{$ownerClass}' is already registered by '" . self::$owners[$ownerClass]['owner'] . "' (second registration by '{$owner}')");
        }
        self::$owners[$ownerClass] = ['owner' => $owner, 'credit' => $credit];
    }

    /** the credit closure for this owner, or null when its kind is not registered */
    public static function creditFor(mixed $owner): ?Closure
    {
        foreach (self::$owners as $class => $entry) {
            if ($owner instanceof $class) {
                return $entry['credit'];
            }
        }

        return null;
    }

    /** tests only */
    public static function flush(): void
    {
        self::$owners = [];
    }
}
