<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Concerns;

use App\Models\Admin;
use Modules\AgencyApp\Services\Earnings\BdEntitlement;
use Modules\AgencyApp\Services\Earnings\TierAmounts;
use Modules\Targets\Entities\Target;

/**
 * The agencies split, card 6: the ladder changes through the target page only (TargetController is gone). Since 11-18 that is the levels
 * page (agency-target-levels), in percentages of each level's value at the coin price: a test that names a level by its dollars has them
 * turned into the host's and the agency's percentages at the price these tests price at (1,000 coins = $1, bound here), the BD 0 and the
 * app the rest - the page then works the same dollars out again. The page writes one new generation under LadderChangeSettlement (the
 * sweep under the old ladder, the open windows closed, the counter reset, one lock), whichever system is live.
 *
 * A level is [diamonds, host dollars, agency dollars, hours, days].
 */
trait SavesTheLadderOnTheTargetPage
{
    /** the coin price these tests price the ladder at: 1,000 coins (a host's diamonds) = $1 */
    protected static int $ladderCoinRate = 1000;

    /** @param list<array{0: int|string, 1: string, 2?: string, 3?: int|string, 4?: int|string}> $levels */
    protected function saveLadderOnTheTargetPage(Admin $admin, array $levels)
    {
        $this->pinTheCoinPrice();
        $bd = BdEntitlement::addonInstalled();
        $percent = fn ($dollars, $diamonds) => bcdiv(bcmul((string) $dollars, (string) (100 * self::$ladderCoinRate), 4), (string) $diamonds, 2);
        $rows = array_map(function (array $l) use ($bd, $percent) {
            $host = $percent($l[1], $l[0]);
            $agency = $percent($l[2] ?? '0', $l[0]);

            return [
                'threshold' => (string) $l[0],
                'hours' => (string) ($l[3] ?? ''),
                'days' => (string) ($l[4] ?? ''),
                'host_percent' => $host,
                'agency_percent' => $agency,
                'bd_percent' => $bd ? '0' : '',
                'app_percent' => bcsub('100', bcadd($host, $agency, 2), 2),
            ];
        }, $levels);

        return $this->actingAs($admin, 'admin')->post('/admin/agency-target-levels', ['levels' => $rows]);
    }

    /** the price the levels page works the dollars out at, for this test: the wallet's port answers it */
    protected function pinTheCoinPrice(?int $coins = null): void
    {
        $coins ??= self::$ladderCoinRate;
        $this->app->instance(\App\Contracts\CoinRate::class, new class ($coins) implements \App\Contracts\CoinRate {
            public function __construct(private int $coins)
            {
            }

            public function current(): int
            {
                return $this->coins;
            }
        });
    }

    /** @return list<array{0: int, 1: string, 2: string, 3: int, 4: int}> the ladder in force as the page's rows */
    protected function ladderOnTheTargetPage(): array
    {
        // a level the page saved (or typed in dollars) by its amounts; a fixture's level of the percentage model (no amounts) by its
        // percentages at the price these tests price at
        return Target::currentLadder()->map(fn ($t) => [
            (int) $t->diamonds,
            self::cents((string) (TierAmounts::of($t)['host'] ?? self::oldPercentInDollars((int) $t->diamonds, (string) (float) $t->usd))),
            (string) (float) (TierAmounts::of($t)['agency'] ?? self::oldPercentInDollars((int) $t->diamonds, (string) (float) $t->agency_share)),
            (int) ($t->hours ?? 0),
            (int) ($t->days ?? 0),
        ])->values()->all();
    }

    /** the old tier form's "add a tier": the ladder in force plus one level, saved on the page */
    protected function addLevelOnTheTargetPage(Admin $admin, int $diamonds, string $host, string $agency = '0', int $hours = 0, int $days = 0)
    {
        $levels = $this->ladderOnTheTargetPage();
        $levels[] = [$diamonds, $host, $agency, $hours, $days];
        usort($levels, fn ($a, $b) => $a[0] <=> $b[0]);

        return $this->saveLadderOnTheTargetPage($admin, $levels);
    }

    /** the old "edit a tier, then Confirm": the level at $diamonds takes the new figures, the rest as they are */
    protected function editLevelOnTheTargetPage(Admin $admin, int $diamonds, array $changes)
    {
        $levels = array_map(function (array $l) use ($diamonds, $changes) {
            if ($l[0] !== $diamonds) {
                return $l;
            }

            return [$changes[0] ?? $l[0], $changes[1] ?? $l[1], $changes[2] ?? $l[2], $changes[3] ?? $l[3], $changes[4] ?? $l[4]];
        }, $this->ladderOnTheTargetPage());
        usort($levels, fn ($a, $b) => $a[0] <=> $b[0]);

        return $this->saveLadderOnTheTargetPage($admin, $levels);
    }

    /**
     * What a percentage of the old tier form came to in dollars at the price these tests set (1,000 diamonds = $1): diamonds / 1000 x
     * percent / 100, to the cent - the same figure the levels page works out for that percentage.
     */
    protected static function oldPercentInDollars(int|string $diamonds, int|string $percent): string
    {
        return bcdiv(bcmul((string) $diamonds, (string) $percent, 4), '100000', 2);
    }

    private static function cents(string $amount): string
    {
        return bcadd($amount, '0', 2);
    }
}
