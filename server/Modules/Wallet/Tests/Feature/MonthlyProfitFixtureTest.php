<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Modules\Wallet\Support\MonthlyProfit;
use PHPUnit\Framework\TestCase;

/**
 * L3e: the month of example 3-c of the plan (N = 10,000 coins per 1$, whole dollars) as a fixture: the profit from above and from below close on 19,142$.
 * The liabilities of the end of the month are not typed: the wallets of the end and the target liability are derived from the legs of the month.
 */
class MonthlyProfitFixtureTest extends TestCase
{
    private const TARGET_VALUE = 23600; // 236 million diamonds reached a level; 100,000 diamonds are worth 10$

    /** @return array{host: int, agency: int, bd: int, app: int} */
    private function shares(): array
    {
        return MonthlyProfit::settleTarget(self::TARGET_VALUE, ['host' => 8000, 'agency' => 500, 'bd' => 500]);
    }

    /** @return array<string, int> */
    private function itemsBelow(): array
    {
        return [
            'feature_fees' => 11500, 'lucky_app_cut' => 1200, 'games_app_cut' => 6800, 'target_margin' => $this->shares()['app'],
            'diamond_convert_fee' => 200, 'dollar_convert_fee' => 200, 'withdraw_fee' => 282,
        ];
    }

    private function above(): int
    {
        $s = $this->shares();
        $withdrawn = 10000 + 600 + 500; // host, host agency, BD: before the method's commission
        $walletsEnd = 8000 + $s['host'] + $s['agency'] + $s['bd'] - 2000 - $withdrawn;
        $targetsEnd = 2000 + 27000 - self::TARGET_VALUE; // the open diamonds of the start and the new ones, less what reached a level

        return MonthlyProfit::fromAbove([
            'cash_in_net' => 52400, 'cash_out' => 13818, 'reward_items_cost' => 400,
            'liabilities_start' => ['coins' => 30000, 'targets' => 2000, 'user_diamonds' => 1000, 'wallets' => 8000, 'games_share' => 900],
            'liabilities_end' => ['coins' => 34300, 'targets' => $targetsEnd, 'user_diamonds' => 3000, 'wallets' => $walletsEnd, 'games_share' => 2100],
        ]);
    }

    public function test_the_target_is_shared_into_the_four_and_they_add_up_to_its_value(): void
    {
        $s = $this->shares();

        $this->assertSame(['host' => 18880, 'agency' => 1180, 'bd' => 1180, 'app' => 2360], $s);
        $this->assertSame(self::TARGET_VALUE, array_sum($s));
    }

    public function test_the_remainder_of_a_share_is_the_apps_and_the_four_still_add_up(): void
    {
        $s = MonthlyProfit::settleTarget(1001, ['host' => 3333, 'agency' => 3333, 'bd' => 3333]);

        $this->assertSame(1001, array_sum($s));
        $this->assertSame(['host' => 333, 'agency' => 333, 'bd' => 333, 'app' => 2], $s);
        $this->expectException(\InvalidArgumentException::class);
        MonthlyProfit::settleTarget(100, ['host' => 8000, 'agency' => 2000, 'bd' => 1]);
    }

    public function test_from_above_the_month_is_19142_dollars(): void
    {
        $this->assertSame(19142, $this->above());
    }

    public function test_from_below_the_month_is_19142_dollars_and_both_ways_agree(): void
    {
        $below = MonthlyProfit::fromBelow($this->itemsBelow(), 3000, 400);

        $this->assertSame(22542, array_sum($this->itemsBelow()));
        $this->assertSame(19142, $below);
        $this->assertSame($this->above(), $below);
    }

    public function test_without_the_margin_leg_of_the_target_the_two_ways_no_longer_agree(): void
    {
        $items = $this->itemsBelow();
        unset($items['target_margin']);

        $this->assertSame(19142 - 2360, MonthlyProfit::fromBelow($items, 3000, 400));
        $this->assertNotSame($this->above(), MonthlyProfit::fromBelow($items, 3000, 400));
    }

    public function test_a_misspelled_or_missing_name_is_refused_not_counted_as_zero(): void
    {
        $month = [
            'cash_in_net' => 1000, 'cash_out' => 0, 'reward_items_cost' => 0,
            'liabilities_start' => ['coins' => 0, 'targets' => 0, 'user_diamonds' => 0, 'wallets' => 0, 'games_share' => 0],
            'liabilities_end' => ['coins' => 0, 'targets' => 0, 'user_diamonds' => 0, 'wallets' => 0, 'games_share' => 0],
        ];
        $this->assertSame(1000, MonthlyProfit::fromAbove($month));

        $typo = $month;
        unset($typo['liabilities_end']['coins']);
        $typo['liabilities_end']['coin'] = 1000;
        foreach ([$typo, array_diff_key($month, ['cash_out' => 1]), [...$month, 'liabilities_end' => [...$month['liabilities_end'], 'extra' => 1]]] as $bad) {
            try {
                MonthlyProfit::fromAbove($bad);
                $this->fail('a month with a wrong name was computed');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectException(\InvalidArgumentException::class);
        MonthlyProfit::fromBelow(['target_margins' => 2360], 0, 0);
    }

    public function test_the_shares_may_be_the_whole_but_never_more_and_never_negative(): void
    {
        $this->assertSame(['host' => 5000, 'agency' => 3000, 'bd' => 2000, 'app' => 0], MonthlyProfit::settleTarget(10000, ['host' => 5000, 'agency' => 3000, 'bd' => 2000]), 'exactly the whole is allowed');
        foreach ([[10000, ['host' => 5000, 'agency' => 3000, 'bd' => 2001]], [10000, ['host' => 11000, 'agency' => -1000, 'bd' => 0]], [-1, ['host' => 1, 'agency' => 1, 'bd' => 1]]] as [$value, $bp]) {
            try {
                MonthlyProfit::settleTarget($value, $bp);
                $this->fail('a share over the whole, a negative share or a negative value was accepted');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_each_wrong_name_alone_is_refused(): void
    {
        $zero = ['coins' => 0, 'targets' => 0, 'user_diamonds' => 0, 'wallets' => 0, 'games_share' => 0];
        $month = ['cash_in_net' => 1, 'cash_out' => 0, 'reward_items_cost' => 0, 'liabilities_start' => $zero, 'liabilities_end' => $zero];
        $missing = $zero;
        unset($missing['wallets']);
        $extra = $zero + ['extra' => 5];

        foreach ([['liabilities_end' => $missing], ['liabilities_start' => $missing], ['liabilities_end' => $extra], ['liabilities_start' => $extra]] as $bad) {
            try {
                MonthlyProfit::fromAbove($bad + $month);
                $this->fail('a month with ' . json_encode(array_keys(reset($bad))) . ' was computed');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        foreach (['cash_in_net', 'cash_out', 'reward_items_cost', 'liabilities_start', 'liabilities_end'] as $required) {
            try {
                MonthlyProfit::fromAbove(array_diff_key($month, [$required => 1]));
                $this->fail("{$required} missing was computed");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(5, MonthlyProfit::fromBelow(['withdraw_fee' => 5], 0, 0), 'a known item alone is fine');
        try {
            MonthlyProfit::fromBelow(['withdraw_fee' => 5, 'withdraw_fees' => 1], 0, 0);
            $this->fail('an unknown item next to a known one');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
    }
}
