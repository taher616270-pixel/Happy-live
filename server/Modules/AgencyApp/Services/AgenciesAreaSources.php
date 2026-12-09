<?php

namespace Modules\AgencyApp\Services;

use Modules\AdminPositions\Support\Area\AreaBoards;
use Modules\AdminPositions\Support\Area\AreaFigures;
use Carbon\CarbonInterface;
use Modules\AgencyApp\Entities\Agency;

/**
 * What the agencies feature shows inside a country of the administrative positions (the region's country list and details page, the
 * country portal's home): how many host agencies the country has and the board of its host agencies with the most members. These pages
 * are the region's and the country's, which see no money of the app (owner 2026-11-05, #334): the dollars the hosts earned and the board
 * of the recharge agencies by the coins they moved are not registered here any more. The positions feature draws the page and knows none of it (Modules\AdminPositions\Support\Area\AreaFigures
 * and AreaBoards); registered from AgencyAppServiceProvider::boot().
 */
final class AgenciesAreaSources
{
    public static function register(): void
    {
        AreaFigures::register('agencies', fn (array $ids): array => self::agencyCounts($ids));
        AreaBoards::register('topAgencies', fn (int $countryId, CarbonInterface $from, CarbonInterface $to): array => self::topAgencies($countryId));
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    private static function agencyCounts(array $ids): array
    {
        return Agency::query()
            ->whereIn('country_id', $ids)
            ->selectRaw('country_id, COUNT(*) AS total')
            ->groupBy('country_id')
            ->pluck('total', 'country_id')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    /** @return list<array{name: string, image: ?string, value: string}> */
    private static function topAgencies(int $countryId): array
    {
        return Agency::select('id', 'name', 'img')
            ->where('country_id', $countryId)
            ->withCount('members')
            ->orderByDesc('members_count')
            ->limit(3)
            ->get()
            ->map(fn ($a) => [
                'name' => $a->name ?? '-',
                'image' => $a->img,
                'value' => number_format($a->members_count ?? 0),
            ])->values()->all();
    }
}
