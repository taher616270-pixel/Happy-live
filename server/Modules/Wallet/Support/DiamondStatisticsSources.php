<?php

declare(strict_types=1);

namespace Modules\Wallet\Support;

use Closure;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * diamond_statistics: how a FEATURE tells the wallet's "diamonds received" statistics screen where one of its tabs comes from,
 * without the wallet service naming the feature's models or resources.
 *
 *   DiamondStatisticsSources::register(1, 'gifts', fn ($userId, $start, $end, $perPage, $page): array => [...]);
 *
 * The tab number is the `type` the app sends (1 live gifts, 2 audio gifts, 3 moment gifts), matched loosely ("1" is tab 1, as the
 * switch it replaces did). The arguments are the request's own, untouched (paginate() reads a missing page size as its default). The closure answers
 * `['total' => int|float, 'list' => <resource collection>]`: the total of the page it lists and the page itself, already
 * wrapped in the feature's resource. Read only: nothing here moves a balance.
 *
 * Rules:
 *  - a tab with no registration is a feature that is not installed (or a type nobody knows): it answers an empty list with
 *    total 0, exactly what an unknown type always answered;
 *  - a tab is registered once: another owner taking it is a LogicException at boot, the same owner again replaces quietly;
 *  - the closure keeps no state: the worker lives for thousands of requests.
 */
final class DiamondStatisticsSources
{
    /** @var array<int,array{owner:string,fn:Closure}> */
    private static array $sources = [];

    /** @param Closure(mixed, mixed, mixed, mixed, mixed): array{total: int|float, list: mixed} $fn */
    public static function register(int $type, string $owner, Closure $fn): void
    {
        if (isset(self::$sources[$type]) && self::$sources[$type]['owner'] !== $owner) {
            throw new \LogicException("diamond statistics tab {$type} is already registered by '" . self::$sources[$type]['owner'] . "' (second registration by '{$owner}')");
        }
        self::$sources[$type] = ['owner' => $owner, 'fn' => $fn];
    }

    /** @return array{total: int|float, list: mixed} */
    public static function page(mixed $type, mixed $userId, mixed $startDate, mixed $endDate, mixed $perPage, mixed $page): array
    {
        $tabs = self::$sources;
        ksort($tabs);

        foreach ($tabs as $tab => $source) {
            if ($type == $tab) {
                return ($source['fn'])($userId, $startDate, $endDate, $perPage, $page);
            }
        }

        return ['total' => 0, 'list' => JsonResource::collection(collect())];
    }

    /** who registered what: for the tests */
    public static function registered(): array
    {
        return array_map(fn ($s) => $s['owner'], self::$sources);
    }

    /** tests only */
    public static function flush(): void
    {
        self::$sources = [];
    }
}
