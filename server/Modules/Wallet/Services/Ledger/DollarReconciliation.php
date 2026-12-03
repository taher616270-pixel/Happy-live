<?php

declare(strict_types=1);

namespace Modules\Wallet\Services\Ledger;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Wallet\Support\CoinLedgerClasses;
use Modules\Wallet\Support\DollarPots;

/**
 * The reconciliation of the dollars (L3e): what the dollar pots HOLD against what the ledger says they hold. Pure reading, nothing is written.
 *
 *   pots   = per account, (balance - cut_amount) of users_wallets (by user) and agency_wallets (by agency): the money is still owed until the approval takes it
 *            out, so a hold is inside; and (earning_usd - cut_amount) per row of bd_monthly_earnings, a row never below zero as BdEarningsLedger does, summed by BD.
 *   ledger = per account, the sum of the usd legs of the accounts of kind user, agency and bd.
 *
 * It is judged ACCOUNT BY ACCOUNT, because a total hides two opposite errors (an account with 50$ and no leg, another with a +50$ leg and no dollars): every
 * account whose pot differs from its ledger is listed (`mismatches`, the largest first, at most MISMATCH_LIMIT of them) with their count and the sum of their absolute
 * differences. `difference` is the net (pots - ledger) and is only a total. Clean = no mismatched account and a zero difference.
 *
 * Reported apart, never part of the difference:
 *   - the rounding of a coin withdrawal of a shipping agency, which pays the dollars the coins are worth cut down to the cent. `rounding_gain` is what was cut off
 *     (coins / N minus the payout, under 0.01$ per withdrawal, the app's); `rounding_loss` is a payout ABOVE what the coins are worth (it must never happen: the
 *     ledger refuses to write it, so any here came from before that rule) and is counted by itself, never netted against the gain.
 *   - the conversions of dollars into coins whose coins never arrived under the key `usd_to_coin:<kind>:<refType>:<refId>:coin`, or arrived as another number
 *     (`usd_to_coin_untied`, each with the ref and both numbers).
 * A kind a feature registered is read through the function it gave (a throwing reader marks that kind `unreadable_kinds` and the report goes on); the kind `bd` is read here from its own
 * table, so a reader given for `bd` is not used. The owner of a kind is the name of the feature, plain text.
 * Amounts are in 1/10000 USD; `usd()` formats them. Whole tables are read: it is a command for the operator, not a request path.
 */
final class DollarReconciliation
{
    public const MISMATCH_LIMIT = 100;

    /**
     * @return array{unreadable_kinds: array<string, string>, pots: array<string, int>, pots_total: int, ledger: array<string, int>, ledger_total: int, difference: int, mismatches: list<array{kind: string, id: string, pot: int, ledger: int, diff: int}>, mismatch_count: int, mismatch_abs: int, rounding_gain: int, rounding_loss: int, rounding_withdrawals: int, usd_to_coin_untied: list<array{ref: string, coins: int, arrived: int}>, clean: bool}
     */
    public static function report(int $listLimit = self::MISMATCH_LIMIT): array
    {
        // pots by account: [kind][id] => units
        $kinds = ['user', 'agency', 'bd'];
        foreach (DollarPots::kinds() as $registered) {
            if (! in_array($registered, $kinds, true)) {
                $kinds[] = $registered;
            }
        }
        $accounts = array_fill_keys($kinds, []);
        $pots = ['users_wallets' => 0, 'agency_wallets' => 0, 'bd_monthly_earnings' => 0];
        if (Schema::hasTable('users_wallets')) {
            foreach (DB::table('users_wallets')->selectRaw('user_id as id, SUM(balance - cut_amount) as t')->groupBy('user_id')->get() as $r) {
                $accounts['user'][(string) $r->id] = self::units((string) $r->t);
            }
            $pots['users_wallets'] = array_sum($accounts['user']);
        }
        if (Schema::hasTable('agency_wallets')) {
            foreach (DB::table('agency_wallets')->selectRaw('agency_id as id, SUM(balance - cut_amount) as t')->groupBy('agency_id')->get() as $r) {
                $accounts['agency'][(string) $r->id] = self::units((string) $r->t);
            }
            $pots['agency_wallets'] = array_sum($accounts['agency']);
        }
        if (Schema::hasTable('bd_monthly_earnings')) {
            foreach (DB::table('bd_monthly_earnings')->selectRaw('bd_id as id, SUM(GREATEST(earning_usd - cut_amount, 0)) as t')->groupBy('bd_id')->get() as $r) {
                $accounts['bd'][(string) $r->id] = self::units((string) $r->t);
            }
            $pots['bd_monthly_earnings'] = array_sum($accounts['bd']);
        }

        // the ledger by account: user by user_id, agency and bd by account_ref
        $ledgerBy = array_fill_keys($kinds, []);
        foreach (DB::table(CoinLedger::TABLE)->where('unit', 'usd')->where('account_kind', 'user')->whereNotNull('user_id')->groupBy('user_id')->selectRaw('user_id as id, SUM(amount) as t')->get() as $r) {
            $ledgerBy['user'][(string) $r->id] = (int) $r->t;
        }
        // the kinds a feature registered: what its accounts hold is what it says (null reader: nothing to compare with, the ledger side is reported as a mismatch)
        $unreadable = [];
        foreach ($kinds as $registered) {
            if (in_array($registered, ['user', 'agency', 'bd'], true)) {
                continue;
            }
            // a feature's reader that throws costs the report that feature's kind only: the kind is marked (not clean, its ledger side shows as mismatches) and the rest goes on
            try {
                $held = DollarPots::balances($registered);
            } catch (\Throwable $e) {
                $unreadable[$registered] = get_class($e) . ': ' . substr($e->getMessage(), 0, 120);
                $held = null;
            }
            if ($held !== null) {
                foreach ($held as $id => $units) {
                    $accounts[$registered][(string) $id] = (int) $units;
                }
                $pots[$registered] = array_sum($accounts[$registered]);
            }
        }
        foreach (array_slice($kinds, 1) as $kind) {
            foreach (DB::table(CoinLedger::TABLE)->where('unit', 'usd')->where('account_kind', $kind)->groupBy('account_ref')->selectRaw('account_ref as id, SUM(amount) as t')->get() as $r) {
                $ledgerBy[$kind][(string) $r->id] = (int) $r->t;
            }
        }

        $mismatches = [];
        foreach ($kinds as $kind) {
            foreach (array_unique([...array_keys($accounts[$kind]), ...array_keys($ledgerBy[$kind])]) as $id) {
                $pot = $accounts[$kind][$id] ?? 0;
                $ledger = $ledgerBy[$kind][$id] ?? 0;
                if ($pot !== $ledger) {
                    $mismatches[] = ['kind' => $kind, 'id' => (string) $id, 'pot' => $pot, 'ledger' => $ledger, 'diff' => $pot - $ledger];
                }
            }
        }
        usort($mismatches, fn (array $a, array $b) => abs($b['diff']) <=> abs($a['diff']));
        $mismatchCount = count($mismatches);
        $mismatchAbs = array_sum(array_map(fn (array $m) => abs($m['diff']), $mismatches));

        $ledger = [];
        $rows = DB::table(CoinLedger::TABLE)->where('unit', 'usd')->whereIn('account_kind', $kinds)
            ->groupBy('class')->selectRaw('class, SUM(amount) as t')->pluck('t', 'class');
        foreach ($rows as $class => $total) {
            $ledger[(string) $class] = (int) $total;
        }
        ksort($ledger);

        // what the coins of a coin withdrawal were worth against what was paid: coins / N, cut to 1/10000, minus the payout
        $gain = 0;
        $loss = 0;
        $count = 0;
        $legs = DB::table(CoinLedger::TABLE)->where('unit', 'coin')->where('class', CoinLedgerClasses::AGENCY_COIN_WITHDRAW)->where('account_kind', 'user')
            ->where('amount', '<', 0)->whereNotNull('rate_n')->whereNotNull('usd_value')->get(['amount', 'rate_n', 'usd_value']);
        foreach ($legs as $leg) {
            $worth = (int) bcdiv(bcmul((string) abs((int) $leg->amount), '10000', 6), (string) $leg->rate_n, 0);
            $diff = $worth - (int) $leg->usd_value;
            $gain += max(0, $diff);
            $loss += max(0, -$diff);
            $count++;
        }

        $potsTotal = array_sum($pots);
        $ledgerTotal = array_sum($ledger);
        $untied = self::untiedConversions();

        return [
            'pots' => $pots, 'pots_total' => $potsTotal, 'ledger' => $ledger, 'ledger_total' => $ledgerTotal, 'difference' => $potsTotal - $ledgerTotal,
            'mismatches' => array_slice($mismatches, 0, $listLimit), 'mismatch_count' => $mismatchCount, 'mismatch_abs' => $mismatchAbs,
            'rounding_gain' => $gain, 'rounding_loss' => $loss, 'rounding_withdrawals' => $count,
            'usd_to_coin_untied' => $untied,
            'unreadable_kinds' => $unreadable,
            'clean' => self::isClean($potsTotal, $ledgerTotal, $mismatchCount, $untied, $unreadable),
        ];
    }

    /** clean = the totals agree, no account differs, every conversion's coins arrived and every registered kind could be read (any one of the four makes it not clean) */
    public static function isClean(int $potsTotal, int $ledgerTotal, int $mismatchCount, array $untied, array $unreadable = []): bool
    {
        return $potsTotal === $ledgerTotal && $mismatchCount === 0 && $untied === [] && $unreadable === [];
    }

    /** @return list<array{ref: string, coins: int, arrived: int}> the dollar legs of a conversion whose coins did not arrive, or arrived as another number */
    private static function untiedConversions(): array
    {
        $out = [];
        $ops = DB::table(CoinLedger::TABLE)->where('unit', 'usd')->where('class', CoinLedgerClasses::USD_TO_COIN)->whereNotNull('idempotency_key')->get(['idempotency_key', 'meta']);
        foreach ($ops as $op) {
            $coins = (int) (json_decode((string) $op->meta, true)['coins'] ?? 0);
            $arrived = (int) DB::table(CoinLedger::TABLE)->where('unit', 'coin')->where('idempotency_key', $op->idempotency_key . ':coin')->sum('amount');
            if ($arrived !== $coins) {
                $out[] = ['ref' => (string) $op->idempotency_key, 'coins' => $coins, 'arrived' => $arrived];
            }
        }

        return $out;
    }

    /** dollars of a decimal column as 1/10000 USD */
    private static function units(string $dollars): int
    {
        return (int) bcmul(bcadd($dollars, '0', 4), '10000', 0);
    }

    public static function usd(int $units): string
    {
        $sign = $units < 0 ? '-' : '';

        return $sign . number_format(abs($units) / 10000, 4, '.', '');
    }
}
