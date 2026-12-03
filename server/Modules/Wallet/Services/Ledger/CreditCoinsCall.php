<?php

declare(strict_types=1);

namespace Modules\Wallet\Services\Ledger;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Support\CoinCreditReasons;
use Modules\Wallet\Support\CoinLedgerClasses;

/**
 * The answer to the feature call `wallet.credit_coins` (user, amount, reason[, key]): another feature adds coins to a user's wallet
 * without naming the wallet's classes. The amount is a whole positive number (never a float or a numeric string), the reason is one
 * one a feature registered (CoinCreditReasons: a recharge type or an operator adjustment is never reachable through a call), and
 * the addition and its ledger line are one CoinCredit transaction. A key makes a retry credit nothing the second time.
 */
final class CreditCoinsCall
{
    /**
     * The one reason the wallet keeps for itself: the coins a conversion of dollars gives (a charge paid from earnings). They are written as the user's
     * `app_charge` line, as ever, and in the ledger as `mint_dollar` (new coins against dollars, not a transfer). It is accepted only for the key of a
     * conversion the ledger already holds, `usd_to_coin:<kind>:<refType>:<refId>:coin`, and only for the coins and the receiver that conversion says (UsdToCoinLedger::record's `receiver`): no dollars, no coins, no other user.
     */
    public const USD_CHARGE = 'usd-charge';

    private const USD_CHARGE_KEY = '/\Ausd_to_coin:[a-z_]{1,24}:[a-z0-9_]{1,32}:[A-Za-z0-9_.-]{1,64}:coin\z/D';

    /** @return int|float the balance that resulted */
    public static function run(User|int $user, mixed $amount, mixed $reason, mixed $key = null, mixed $actorAdminId = null): int|float
    {
        if (! is_int($amount) || $amount <= 0) {
            throw new \InvalidArgumentException('wallet.credit_coins: the amount must be a positive whole number');
        }
        if ($reason === self::USD_CHARGE) {
            return self::usdCharge($user, $amount, $key);
        }
        $type = CoinCreditReasons::typeOf($reason);
        if ($type === null) {
            throw new \InvalidArgumentException('wallet.credit_coins: the reason is not registered by any installed feature (registered: ' . implode(', ', CoinCreditReasons::accepted()) . ')');
        }
        if ($key !== null && ! is_string($key)) {
            throw new \InvalidArgumentException('wallet.credit_coins: the key must be a string');
        }
        if ($actorAdminId !== null && (! is_int($actorAdminId) || $actorAdminId <= 0)) {
            throw new \InvalidArgumentException('wallet.credit_coins: the admin who issued the coins is a positive whole id');
        }
        // the admin who issued the coins is an admin of this server and still one: an id nobody holds, or an admin that was deleted (soft), is refused (the line would name nobody)
        if ($actorAdminId !== null && ! DB::table('admin_users')->where('id', $actorAdminId)->whereNull('deleted_at')->exists()) {
            throw new \InvalidArgumentException('wallet.credit_coins: the admin who issued the coins does not exist');
        }
        $user = $user instanceof User ? $user : User::query()->findOrFail($user);
        // the ledger line names the place the coins came from: the owner of the type (CoinLedger) and the reason the feature gave
        $ledgerReason = preg_match('/^[A-Za-z0-9_.-]{1,64}\z/D', (string) $reason) === 1 ? (string) $reason : null;

        return CoinCredit::credit($user, $amount, $type, CoinCreditReasons::itemNameOf($reason), $key === null ? null : LedgerKey::scopedBy((string) $reason, $key), null, null, $actorAdminId, $ledgerReason);
    }

    /** @return int|float the balance that resulted */
    private static function usdCharge(User|int $user, int $amount, mixed $key): int|float
    {
        if (! is_string($key) || preg_match(self::USD_CHARGE_KEY, $key) !== 1) {
            throw new \InvalidArgumentException('wallet.credit_coins: the reason ' . self::USD_CHARGE . ' needs the key usd_to_coin:<kind>:<refType>:<refId>:coin of its conversion');
        }
        $operation = substr($key, 0, -strlen(':coin'));
        $user = $user instanceof User ? $user : User::query()->findOrFail($user);
        // the conversion names the user its coins go to (the receiver recorded with it): the same key never pays another user, and a conversion that named nobody pays nobody
        $says = DB::table(CoinLedger::TABLE)->where('unit', 'usd')->where('class', CoinLedgerClasses::USD_TO_COIN)->where('idempotency_key', $operation)->pluck('meta')
            ->contains(function ($meta) use ($amount, $user): bool {
                $recorded = json_decode((string) $meta, true) ?: [];

                return (int) ($recorded['coins'] ?? 0) === $amount && isset($recorded['receiver']) && (int) $recorded['receiver'] === (int) $user->getKey();
            });
        if (! $says) {
            throw new \InvalidArgumentException('wallet.credit_coins: no conversion of dollars into exactly these coins for this user is in the ledger under ' . $operation);
        }

        return CoinCredit::credit($user, $amount, UserCoinLogType::APP_CHARGE, null, $key, CoinLedgerClasses::MINT_DOLLAR, 'mint:dollar');
    }
}
