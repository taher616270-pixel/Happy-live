<?php

declare(strict_types=1);

namespace Modules\Wallet\Services\Ledger;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Wallet\Support\CoinLedgerClasses;
use Modules\Wallet\Support\DollarPots;

/**
 * A conversion of wallet dollars into coins (to myself, to another user, to a shipping agency): the dollar liability of the payer goes back to a coin liability.
 * It is not revenue and not an outflow: only the conversion fee (the spread the percent of the coin price keeps) is realized, at that moment.
 * One operation in `usd`, three legs that sum to zero (amounts in 1/10000 USD):
 *   the payer -usd (class usd_to_coin), `burn:usd_to_coin` +the value of the coins (coins / N, cut down), `feature:convert_fee` +the fee (usd - that value).
 * The coin side is NOT written here: the coins arrive through the one door (wallet.credit_coins, class mint_dollar) and the caller gives that credit the key
 * `usd_to_coin:<kind>:<refType>:<refId>:coin` (kind: user, agency or the registered one): that key is how the two are tied (DollarReconciliation lists the operations whose coins never arrived, or arrived as another number).
 * `$receiver` (optional) is the user the coins go to: it is kept with the operation, and the reason `usd-charge` of `wallet.credit_coins` gives coins only to that user.
 * The same reference again is the same operation (nothing written) when the dollars, the coins, the destination and the receiver are the same, a refusal when any of them differs.
 * The payer's wallet row is locked first, so a payer without a dollar wallet is refused and many processes with one reference queue instead of deadlocking.
 * A conversion that would give more coins than the price N says (a bonus) is refused: a fee, never a bonus.
 * Same modes as the rest of the ledger: `shadow` logs a failed write and goes on, `strict` (and a deadlock in either) throws.
 */
final class UsdToCoinLedger
{
    public const PAYER_USER = 'user';
    public const PAYER_AGENCY = 'agency';

    /**
     * @param  string  $payerKind  the kind of the account that holds the dollars: user (a user's dollar wallet), agency (an agency's own wallet) or a kind a feature registered in DollarPots (its pot is locked by the function it gave)
     * @param  string  $usd  dollars cut from the payer, a plain decimal of up to 4 places
     * @param  string  $rateN  the coin price N of the conversion (coins per 1 USD)
     * @param  int  $bp  the percent of N the destination keeps, in basis points (1..10000)
     * @param  string  $refType  what the conversion is (the feature's own word), with $refId it ties the coin credit to this operation and makes a repeat a no-op
     *
     * @return string|null the txn id (the first one on a repeat), null when nothing was written
     */
    public static function record(string $payerKind, int $payerId, string $usd, int $coins, string $rateN, int $bp, string $destination, string $refType, string $refId, ?int $actorAdminId = null, ?int $receiver = null): ?string
    {
        $mode = CoinLedger::mode();
        if ($mode === CoinLedger::MODE_OFF) {
            return null;
        }
        try {
            return DB::transaction(fn () => self::write($payerKind, $payerId, $usd, $coins, $rateN, $bp, $destination, $refType, $refId, $actorAdminId, $receiver));
        } catch (\Throwable $failure) {
            if ($mode === CoinLedger::MODE_STRICT || CoinLedger::isConcurrencyFailure($failure)) {
                throw $failure;
            }
            Log::error('usd to coin ledger shadow write failed', ['ref' => $refType . ':' . $refId, 'error' => $failure->getMessage()]);

            return null;
        }
    }

    private static function write(string $payerKind, int $payerId, string $usd, int $coins, string $rateN, int $bp, string $destination, string $refType, string $refId, ?int $actorAdminId, ?int $receiver): ?string
    {
        if (! DollarPots::has($payerKind) || $payerId <= 0) {
            throw new \InvalidArgumentException('a conversion has a payer: an account of a kind that has a dollar pot (user, agency or a registered kind)');
        }
        if (preg_match('/^\d{1,12}(\.\d{1,4})?\z/', $usd) !== 1 || preg_match('/^[1-9]\d{0,17}(\.\d{1,6})?\z/', $rateN) !== 1) {
            throw new \InvalidArgumentException('the dollars and the coin price are plain decimals');
        }
        if ($coins <= 0 || $bp < 1 || $bp > 10000 || preg_match('/^[a-z_]{1,24}\z/', $destination) !== 1 || preg_match('/^[a-z0-9_]{1,32}\z/', $refType) !== 1 || preg_match('/^[A-Za-z0-9_.-]{1,64}\z/', $refId) !== 1) {
            throw new \InvalidArgumentException('a conversion has whole coins, a percent of the price between 0.01% and 100%, and a reference');
        }
        $usdUnits = (int) bcmul($usd, '10000', 0);
        // what the coins are worth: coins / N, in 1/10000 USD, cut down (the fee takes the remainder)
        $valueUnits = (int) bcdiv(bcmul((string) $coins, '10000', 6), $rateN, 0);
        // never more coins than usd x N x percent: nothing gives a bonus over the price
        $mostCoins = bcdiv(bcmul(bcmul($usd, $rateN, 10), (string) $bp, 10), '10000', 0);
        if ($usdUnits <= 0 || bccomp((string) $coins, $mostCoins, 0) > 0 || $valueUnits > $usdUnits) {
            throw new \InvalidArgumentException('a conversion never gives more coins than the coin price says');
        }
        $feeUnits = $usdUnits - $valueUnits;

        // the payer's wallet row is locked FIRST: the same reference from many processes then waits here, one at a time (a lookup of a key that is not there yet takes a gap
        // lock, and two of them inserting under it deadlock), and a payer with no wallet is refused
        if (! DollarPots::lock($payerKind, $payerId)) {
            throw new \InvalidArgumentException('the payer of a conversion has no dollar wallet');
        }

        // a LOCKING read: a plain one reads the snapshot of the transaction, taken before this one waited for the lock, and would not see the operation the one before it just committed
        // the table's unique index is (account_ref, key) with no kind: the kind is ALWAYS in the key (a refType has no ':', so kind, type and id cannot be shifted into each other),
        // and account 5 of two kinds are two accounts whatever the reference looks like
        $key = 'usd_to_coin:' . $payerKind . ':' . $refType . ':' . $refId;
        $ref = $payerKind === self::PAYER_USER ? null : (string) $payerId;
        $keyed = DB::table(CoinLedger::TABLE)->where('idempotency_key', $key);
        $first = ($payerKind === self::PAYER_USER ? $keyed->where('user_id', $payerId) : $keyed->where('account_kind', $payerKind)->where('account_ref', $ref))->lockForUpdate()->first(['txn_id', 'amount', 'reason', 'meta']);
        if ($first !== null) {
            $was = json_decode((string) $first->meta, true) ?: [];
            if ((int) $first->amount !== -$usdUnits || $first->reason !== 'usd_to_coin_' . $destination || (int) ($was['coins'] ?? -1) !== $coins || ($was['receiver'] ?? null) !== $receiver) {
                throw new IdempotencyKeyConflict('the reference of a conversion is already used for another conversion (amount, coins, destination or receiver)');
            }

            return (string) $first->txn_id;
        }

        $txn = (string) Str::ulid();
        $common = [
            'txn_id' => $txn, 'unit' => 'usd', 'class' => CoinLedgerClasses::USD_TO_COIN, 'feature' => 'wallet', 'reason' => 'usd_to_coin_' . $destination, 'legacy_type' => null,
            'ref_type' => $refType, 'ref_id' => $refId, 'group_id' => $txn, 'rate_n' => $rateN, 'usd_value' => $usdUnits, 'fee_percent' => number_format(100 - $bp / 100, 2, '.', ''),
            'actor_admin_id' => $actorAdminId, 'meta' => json_encode(['coins' => $coins, 'destination' => $destination, 'bp' => $bp] + ($receiver === null ? [] : ['receiver' => $receiver])), 'counterparty_kind' => 'burn', 'counterparty_ref' => 'usd_to_coin', 'balance_after' => null,
        ];
        $legs = [
            ['account_kind' => $payerKind, 'account_ref' => $ref, 'user_id' => $payerKind === self::PAYER_USER ? $payerId : null, 'amount' => -$usdUnits, 'idempotency_key' => $key],
            ['account_kind' => 'burn', 'account_ref' => 'usd_to_coin', 'user_id' => null, 'amount' => $valueUnits, 'idempotency_key' => null],
            ['account_kind' => 'feature', 'account_ref' => 'convert_fee', 'user_id' => null, 'amount' => $feeUnits, 'idempotency_key' => null],
        ];
        $legs = array_values(array_filter($legs, fn (array $l) => $l['amount'] !== 0));
        foreach ($legs as $i => $leg) {
            DB::table(CoinLedger::TABLE)->insert($common + $leg + ['leg_no' => $i + 1]);
        }

        return $txn;
    }
}
