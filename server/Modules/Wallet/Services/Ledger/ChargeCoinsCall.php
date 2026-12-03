<?php

declare(strict_types=1);

namespace Modules\Wallet\Services\Ledger;

use App\Models\User;
use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Exceptions\NotInfMoneyException;
use Modules\Wallet\Support\CoinChargeReasons;

/**
 * The answer to the feature call `wallet.charge_coins` (payer, amount, reason, key[, itemName]): another feature takes coins from a
 * user's wallet without naming the wallet's classes. The amount is a whole positive number, the reason is one of the three the wallet keeps here or one a feature registered (CoinChargeReasons),
 * the key is required (a retry with the same key and amount takes nothing the second time and answers replayed), and the debit and its
 * ledger line are one CoinDebit transaction that joins the caller's own, so a failure after the payment gives the coins back.
 * A balance that does not cover the amount answers null and writes nothing.
 */
final class ChargeCoinsCall
{
    /** reasons a feature may charge under; add a type here only when its owner asks and the ledger shows it with its own title */
    public const REASONS = ['packs', 'special_id_purchase', 'vip'];

    /** @return array{balance: int, ledger_id: int, replayed: bool}|null null when the balance is short */
    public static function run(User|int $payer, mixed $amount, mixed $reason, mixed $key, mixed $itemName = null): ?array
    {
        if (! is_int($amount) || $amount <= 0) {
            throw new \InvalidArgumentException('wallet.charge_coins: the amount must be a positive whole number');
        }
        $type = is_string($reason) && in_array($reason, self::REASONS, true) ? UserCoinLogType::from($reason) : CoinChargeReasons::typeOf($reason);
        if ($type === null) {
            throw new \InvalidArgumentException('wallet.charge_coins: the reason is not one of ' . implode(', ', array_merge(self::REASONS, CoinChargeReasons::accepted())));
        }
        if (! is_string($key) || $key === '') {
            throw new \InvalidArgumentException('wallet.charge_coins: the key must be a non-empty string');
        }
        // the ledger stores the type, not the reason: under a registered reason the reason is part of the key
        $ledgerKey = $type instanceof UserCoinLogType ? $key : LedgerKey::scopedBy((string) $reason, $key);
        if ($itemName !== null && ! is_string($itemName)) {
            throw new \InvalidArgumentException('wallet.charge_coins: the item name must be a string');
        }
        $payer = $payer instanceof User ? $payer : User::query()->findOrFail($payer);

        try {
            $result = CoinDebit::charge($payer, $amount, $type, $ledgerKey, $itemName);
        } catch (NotInfMoneyException) {
            return null;
        }

        return ['balance' => $result->balanceAfter, 'ledger_id' => $result->ledgerId, 'replayed' => $result->replayed];
    }
}
