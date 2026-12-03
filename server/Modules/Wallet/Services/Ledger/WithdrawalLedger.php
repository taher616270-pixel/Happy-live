<?php

declare(strict_types=1);

namespace Modules\Wallet\Services\Ledger;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Wallet\Support\CoinLedgerClasses;

/**
 * What an APPROVED withdrawal does to the coin ledger (the withdrawal add-on calls it from its own decision transaction, after the kind settled the hold).
 * Dollars leave the app only by a withdrawal the admin approves: that is the one real outflow. Amounts are in the smallest unit (1 coin; 0.0001 USD).
 *
 *  - a dollar kind (a host, an agency, a BD): ONE operation in `usd`, three legs that sum to zero:
 *      the account -payout (class withdraw_paid), `burn:withdrawal` +net (withdraw_paid: the cash that left), `feature:withdrawal` +fee (withdraw_fee: the
 *      method's commission, the admin's revenue). payout = net + fee exactly, as the quote stored it.
 *  - a kind priced by the coin price (the shipping agency withdraws COINS): two operations tied by one group_id: the coins leave the agency
 *      (`coin`: account -gross, `burn:agency_withdraw` +gross, class agency_coin_withdraw), and the dollars they are worth (gross / N, no conversion fee) appear
 *      and are paid at once (`usd`: `mint:agency_withdraw` -payout, burn +net, fee +fee).
 *
 * A refusal writes nothing, and that is the decision (coordinator, 11-12): NO reversing leg and NO `withdraw_hold` class. A hold is a STATE of the pot (pending_amount), not a
 * movement: the dollars stay inside the liability, in the balance, until the approval takes them out for good; a refusal gives the hold back and the balance never moved,
 * so there is nothing to reverse. Only an approval is a movement of money.
 * Same modes as the rest of the ledger: `shadow` logs a failed write and goes on, `strict` (and a deadlock in either) throws.
 */
final class WithdrawalLedger
{
    /**
     * @param  string  $gross  in the kind's currency (coins for a coin-priced kind, dollars otherwise), plain decimal
     * @param  string  $payout  dollars, plain decimal with 2 decimals (what the quote stored)
     *
     * @return string|null the group id of the operations, null when nothing was written
     */
    public static function approved(int $requestId, int $userId, string $kindKey, bool $pricedByCoin, string $gross, string $payout, string $fee, string $net, string $rate, ?int $adminId): ?string
    {
        $mode = CoinLedger::mode();
        if ($mode === CoinLedger::MODE_OFF) {
            return null;
        }
        try {
            return DB::transaction(fn () => self::write($requestId, $userId, $kindKey, $pricedByCoin, $gross, $payout, $fee, $net, $rate, $adminId));
        } catch (\Throwable $failure) {
            $concurrency = $failure instanceof \Illuminate\Database\DeadlockException
                || ($failure instanceof \Illuminate\Database\QueryException && in_array((int) ($failure->errorInfo[1] ?? 0), [1213, 1205], true));
            if ($mode === CoinLedger::MODE_STRICT || $concurrency) {
                throw $failure;
            }
            Log::error('withdrawal ledger shadow write failed', ['request_id' => $requestId, 'error' => $failure->getMessage()]);

            return null;
        }
    }

    private static function write(int $requestId, int $userId, string $kindKey, bool $pricedByCoin, string $gross, string $payout, string $fee, string $net, string $rate, ?int $adminId): string
    {
        $payoutUnits = self::units($payout);
        $feeUnits = self::units($fee);
        $netUnits = self::units($net);
        if ($payoutUnits <= 0 || $payoutUnits !== $netUnits + $feeUnits) {
            throw new \InvalidArgumentException('a withdrawal pays out exactly its net plus its fee');
        }
        $group = (string) Str::ulid();
        $common = ['feature' => 'withdrawal', 'ref_type' => 'withdrawal', 'ref_id' => (string) $requestId, 'group_id' => $group, 'actor_admin_id' => $adminId, 'legacy_type' => $kindKey];

        if ($pricedByCoin) {
            $coins = (int) $gross;
            if ($coins <= 0 || (string) $coins !== $gross) {
                throw new \InvalidArgumentException('a coin withdrawal is a whole number of coins');
            }
            // the dollars paid never exceed what the coins are worth at that price (coins / N, cut down): the cut-off cents are the app's, a payout above would be money from nowhere
            if (preg_match('/^[1-9]\d{0,17}(\.\d{1,6})?\z/', $rate) !== 1 || $payoutUnits > (int) bcdiv(bcmul((string) $coins, '10000', 6), $rate, 0)) {
                throw new \InvalidArgumentException('a coin withdrawal pays at most what its coins are worth at the coin price');
            }
            self::operation([
                [$userId, 'user', null, -$coins, CoinLedgerClasses::AGENCY_COIN_WITHDRAW, 'withdraw:' . $requestId . ':coin'],
                [null, 'burn', 'agency_withdraw', $coins, CoinLedgerClasses::AGENCY_COIN_WITHDRAW, null],
            ], 'coin', $common + ['reason' => 'agency_coin_withdraw', 'rate_n' => $rate, 'usd_value' => $payoutUnits]);
            self::operation([
                [null, 'mint', 'agency_withdraw', -$payoutUnits, CoinLedgerClasses::AGENCY_COIN_WITHDRAW, null],
                [null, 'burn', 'withdrawal', $netUnits, CoinLedgerClasses::WITHDRAW_PAID, null],
                [null, 'feature', 'withdrawal', $feeUnits, CoinLedgerClasses::WITHDRAW_FEE, null],
            ], 'usd', $common + ['reason' => 'agency_coin_withdraw', 'rate_n' => $rate, 'usd_value' => $payoutUnits]);
        } else {
            self::operation([
                [$userId, 'user', null, -$payoutUnits, CoinLedgerClasses::WITHDRAW_PAID, 'withdraw:' . $requestId . ':usd'],
                [null, 'burn', 'withdrawal', $netUnits, CoinLedgerClasses::WITHDRAW_PAID, null],
                [null, 'feature', 'withdrawal', $feeUnits, CoinLedgerClasses::WITHDRAW_FEE, null],
            ], 'usd', $common + ['reason' => 'withdraw', 'rate_n' => null, 'usd_value' => $payoutUnits]);
        }

        return $group;
    }

    /**
     * @param  list<array{0: ?int, 1: string, 2: ?string, 3: int, 4: string, 5: ?string}>  $legs  [user id, account kind, account ref, amount, class, key]; a zero leg is not written
     */
    private static function operation(array $legs, string $unit, array $common): void
    {
        $legs = array_values(array_filter($legs, fn (array $l) => $l[3] !== 0));
        if ((int) array_sum(array_column($legs, 3)) !== 0) {
            throw new \LogicException('the legs of one operation sum to zero');
        }
        $txn = (string) Str::ulid();
        foreach ($legs as $i => [$user, $kind, $ref, $amount, $class, $key]) {
            DB::table(CoinLedger::TABLE)->insert([
                ...$common, 'txn_id' => $txn, 'leg_no' => $i + 1, 'unit' => $unit, 'account_kind' => $kind, 'account_ref' => $ref, 'user_id' => $user, 'amount' => $amount,
                'class' => $class, 'counterparty_kind' => 'burn', 'counterparty_ref' => 'withdrawal', 'idempotency_key' => $key, 'balance_after' => null,
            ]);
        }
    }

    /** dollars as the quote writes them ("12.34") in 1/10000 USD */
    private static function units(string $dollars): int
    {
        if (preg_match('/^\d{1,12}(\.\d{1,4})?\z/', $dollars) !== 1) {
            throw new \InvalidArgumentException('an amount of dollars is a plain decimal number');
        }

        return (int) bcmul($dollars, '10000', 0);
    }
}
