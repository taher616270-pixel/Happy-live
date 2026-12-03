<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Unit;

use Illuminate\Validation\ValidationException;
use Modules\Levels\Services\LevelCurveService;
use Tests\TestCase;

/**
 * The curve generator takes the admin's first and LAST level (in coins, 1 coin = 1 point) and spreads the levels between them,
 * instead of a growth rate that compounds into astronomical figures (150 levels at 15% ended at 553 billion).
 */
final class LevelCurveToTargetTest extends TestCase
{
    public static function ladders(): array
    {
        return [
            'the owner screenshot: 150 levels' => [150, 500, 50_000_000],
            '100 levels' => [100, 500, 10_000_000],
            'a short ladder' => [10, 1000, 20_000],
            'two levels' => [2, 500, 900],
            'a gap of one point per level' => [50, 100, 149],
            'big' => [500, 1, 90_000_000_000_000],
            'max' => [500, 500, 100_000_000_000_000],
        ];
    }

    /** @dataProvider ladders */
    public function test_the_curve_starts_and_ends_exactly_where_the_admin_said_and_only_goes_up(int $levels, int $first, int $last): void
    {
        $curve = (new LevelCurveService())->generateToTarget($levels, $first, $last);

        $this->assertCount($levels, $curve);
        $this->assertSame(range(1, $levels), array_keys($curve));
        $this->assertSame($first, $curve[1]);
        $this->assertSame($last, $curve[$levels], 'the last level is not the value the admin typed');

        $prev = 0;
        foreach ($curve as $level => $exp) {
            $this->assertGreaterThan($prev, $exp, "level {$level} does not rise above the one before");
            $prev = $exp;
        }
    }

    public function test_the_growth_rate_generator_that_made_billions_is_gone_from_every_caller(): void
    {
        $this->assertFalse(method_exists(LevelCurveService::class, 'generate'));
        foreach (['Admin/Controllers/LevelBulkController.php', 'Resources/views/admin/bulk.blade.php', 'Console/SeedRecommendedLadders.php', 'Services/LevelBulkImages.php'] as $file) {
            $this->assertStringNotContainsString('growth', (string) file_get_contents(base_path('Modules/Levels/' . $file)), $file);
        }
    }

    public function test_the_middle_of_the_ladder_sits_on_the_smooth_path_between_the_two_ends(): void
    {
        $curve = (new LevelCurveService())->generateToTarget(101, 100, 10_000_000);

        // halfway in levels is halfway in the ratio: 100 * sqrt(100000) = 31,623, read as an easy number
        $this->assertEqualsWithDelta(31_623, $curve[51], 31_623 * 0.06);
        // a quarter of the way: 100 * 100000 ^ 0.25 = 1,778
        $this->assertEqualsWithDelta(1_778, $curve[26], 1_778 * 0.08);
        // and three quarters: 100 * 100000 ^ 0.75 = 562,341
        $this->assertEqualsWithDelta(562_341, $curve[76], 562_341 * 0.06);
    }

    public function test_every_level_is_within_its_rounding_step_of_the_exact_geometric_path(): void
    {
        [$levels, $first, $last] = [11, 100, 10_000_000];
        $curve = (new LevelCurveService())->generateToTarget($levels, $first, $last);
        $exact = fn (int $level): float => $first * (($last / $first) ** (($level - 1) / ($levels - 1)));

        foreach (range(2, $levels - 1) as $level) {
            $gap = $exact($level) - $exact($level - 1);
            $this->assertEqualsWithDelta($exact($level), $curve[$level], $gap / 2 + 1, "level {$level} is off the path");
        }
    }

    public function test_rounding_never_swallows_more_than_half_of_a_step_between_neighbours(): void
    {
        [$levels, $first, $last] = [150, 500, 50_000_000];
        $curve = (new LevelCurveService())->generateToTarget($levels, $first, $last);
        $exact = fn (int $level): float => $first * (($last / $first) ** (($level - 1) / ($levels - 1)));

        foreach (range(2, $levels - 1) as $level) {
            $gap = $exact($level) - $exact($level - 1);
            $this->assertGreaterThanOrEqual($gap / 2 - 1, $curve[$level] - $curve[$level - 1], "level {$level} lost its step to the rounding");
        }
    }

    public function test_the_last_level_may_be_exactly_one_point_per_level_above_the_first_and_not_less(): void
    {
        $service = new LevelCurveService();

        $this->assertSame([1 => 100, 2 => 101, 3 => 102], $service->generateToTarget(3, 100, 102));

        $this->expectException(ValidationException::class);
        $service->generateToTarget(3, 100, 101);
    }

    public function test_the_limit_of_the_last_level_is_a_number_a_browser_can_hold_exactly(): void
    {
        $this->assertSame(100_000_000_000_000, LevelCurveService::MAX_LAST_EXP);
        $this->assertLessThan(2 ** 53, LevelCurveService::MAX_LAST_EXP);
    }

    public function test_one_level_is_just_the_first(): void
    {
        $this->assertSame([1 => 700], (new LevelCurveService())->generateToTarget(1, 700, 5000));
    }

    public static function settings(): array
    {
        return [
            '10 levels' => [10, 500, 5_000_000],
            '10 levels, high start' => [10, 20_000, 9_000_000],
            '100 levels' => [100, 1000, 2_000_000],
            '100 levels, small end' => [100, 50, 20_000],
            '150 levels' => [150, 500, 50_000_000],
            '150 levels, other ends' => [150, 3000, 800_000_000],
            'three levels' => [3, 100, 100_000],
            'a tight end' => [40, 100, 300],
        ];
    }

    /** @dataProvider settings */
    public function test_the_difference_between_levels_never_falls_and_the_last_level_is_exact(int $levels, int $first, int $last): void
    {
        $curve = (new LevelCurveService())->generateToTarget($levels, $first, $last);

        $this->assertSame($last, $curve[$levels]);
        $previous = 0;
        for ($level = 2; $level <= $levels; $level++) {
            $difference = $curve[$level] - $curve[$level - 1];
            $this->assertGreaterThanOrEqual($previous, $difference, "level {$level}: the step fell from {$previous} to {$difference}");
            $previous = $difference;
        }
    }

    public function test_the_differences_read_easily_and_only_the_last_one_takes_the_leftover(): void
    {
        $curve = (new LevelCurveService())->generateToTarget(150, 500, 50_000_000);

        foreach (range(2, 149) as $level) {
            $difference = $curve[$level] - $curve[$level - 1];
            $this->assertLessThanOrEqual(3, strlen(rtrim((string) $difference, '0')), "the step to level {$level} is {$difference}");
        }
        $this->assertLessThan(30_000, $curve[50], 'the middle of the ladder should stay reachable');
        $last = $curve[150] - $curve[149];
        $this->assertLessThan(1.25 * ($curve[149] - $curve[148]), $last, 'the leftover is small next to the step before it');
    }

    public function test_the_steps_grow_at_an_even_rate(): void
    {
        $curve = (new LevelCurveService())->generateToTarget(150, 500, 50_000_000);

        // from level 20 on, a step is never more than 10% bigger than the one before it (the exact path grows about 8% a level)
        for ($level = 21; $level <= 150; $level++) {
            $this->assertLessThanOrEqual(1.10, ($curve[$level] - $curve[$level - 1]) / ($curve[$level - 1] - $curve[$level - 2]), "level {$level} jumps");
        }
    }

    public function test_a_last_level_that_cannot_rise_one_point_per_level_is_refused(): void
    {
        $this->expectException(ValidationException::class);
        (new LevelCurveService())->generateToTarget(50, 100, 120);
    }
}
