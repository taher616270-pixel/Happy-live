<?php

declare(strict_types=1);

namespace Modules\Wallet\Support;

/**
 * The realized profit of a month, computed the two ways the coin economy plan says must close on the same number (example 3-c of coins-economy-ledger):
 *
 *   from above = net cash in - cash out - the increase of the liabilities - the cost of the reward items
 *   from below = the sum of every realized item (fees burned, the app's cut of lucky gifts and games, the margin of the targets, the conversion fees,
 *                the withdrawal commissions) - the cost of the reward coins - the cost of the reward items
 *
 * Pure arithmetic over whole units (the report reads the ledger and calls it): nothing here reads a table. A leg missing from one side shows as a
 * difference between the two, which is the point: the margin of a target settlement is a realized item, so leaving its leg out breaks the equality.
 */
final class MonthlyProfit
{
    public const LIABILITIES = ['coins', 'targets', 'user_diamonds', 'wallets', 'games_share'];

    public const ITEMS = ['feature_fees', 'lucky_app_cut', 'games_app_cut', 'target_margin', 'diamond_convert_fee', 'dollar_convert_fee', 'withdraw_fee'];

    /**
     * @param  array{cash_in_net: int, cash_out: int, reward_items_cost: int, liabilities_start: array<string, int>, liabilities_end: array<string, int>}  $m
     */
    public static function fromAbove(array $m): int
    {
        foreach (['cash_in_net', 'cash_out', 'reward_items_cost', 'liabilities_start', 'liabilities_end'] as $key) {
            if (! array_key_exists($key, $m)) {
                throw new \InvalidArgumentException("the profit from above needs '{$key}'");
            }
        }
        $increase = self::liabilities($m['liabilities_end']) - self::liabilities($m['liabilities_start']);

        return $m['cash_in_net'] - $m['cash_out'] - $increase - $m['reward_items_cost'];
    }

    /**
     * @param  array<string, int>  $items  the realized items by name (ITEMS), a missing one is zero
     */
    public static function fromBelow(array $items, int $rewardCoinsCost, int $rewardItemsCost): int
    {
        $unknown = array_diff(array_keys($items), self::ITEMS);
        if ($unknown !== []) {
            throw new \InvalidArgumentException('unknown realized item(s): ' . implode(', ', $unknown) . ' (a misspelled name would count as zero)');
        }
        $realized = 0;
        foreach (self::ITEMS as $name) {
            $realized += $items[$name] ?? 0;
        }

        return $realized - $rewardCoinsCost - $rewardItemsCost;
    }

    /**
     * How the value of a reached target level is shared: the host, the agency and the BD each get their basis points (cut down, whole units), and the app keeps
     * everything else, so the four always add up to the value and a cut-off remainder is the app's.
     *
     * @param  array{host: int, agency: int, bd: int}  $bp  basis points of the value (the three together at most 10000)
     *
     * @return array{host: int, agency: int, bd: int, app: int}
     */
    public static function settleTarget(int $value, array $bp): array
    {
        if ($value < 0 || array_sum($bp) > 10000 || min($bp) < 0) {
            throw new \InvalidArgumentException('a target is shared in shares that never exceed the whole');
        }
        $shares = [];
        foreach (['host', 'agency', 'bd'] as $who) {
            $shares[$who] = intdiv($value * $bp[$who], 10000);
        }
        $shares['app'] = $value - array_sum($shares);

        return $shares;
    }

    /** @param array<string, int> $l */
    private static function liabilities(array $l): int
    {
        // exactly the five: a missing or misspelled one would count as zero and move the profit by its whole size
        if (array_diff(self::LIABILITIES, array_keys($l)) !== [] || array_diff(array_keys($l), self::LIABILITIES) !== []) {
            throw new \InvalidArgumentException('the liabilities are exactly: ' . implode(', ', self::LIABILITIES));
        }
        $total = 0;
        foreach (self::LIABILITIES as $name) {
            $total += $l[$name];
        }

        return $total;
    }
}
