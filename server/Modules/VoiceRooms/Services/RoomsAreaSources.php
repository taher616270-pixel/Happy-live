<?php

namespace Modules\VoiceRooms\Services;

use Modules\AdminPositions\Support\Area\AreaBoards;
use Modules\AdminPositions\Support\Area\AreaFigures;
use Carbon\CarbonInterface;
use Modules\VoiceRooms\Entities\Room;

/**
 * What the voice rooms feature shows inside a country of the administrative positions: how many rooms the country's users own and the
 * board of its busiest rooms. The positions feature draws the page and knows none of it (Modules\AdminPositions\Support\Area\AreaFigures and AreaBoards);
 * registered from VoiceRoomsServiceProvider::boot().
 */
final class RoomsAreaSources
{
    public static function register(): void
    {
        AreaFigures::register('rooms', fn (array $ids): array => self::counts($ids));
        AreaBoards::register('topRooms', fn (int $countryId, CarbonInterface $from, CarbonInterface $to): array => self::topRooms($countryId, $from, $to));
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    private static function counts(array $ids): array
    {
        return Room::query()
            ->join('users', 'users.id', '=', 'rooms.uid')
            ->whereIn('users.country_id', $ids)
            ->selectRaw('users.country_id AS country_id, COUNT(*) AS total')
            ->groupBy('users.country_id')
            ->pluck('total', 'country_id')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    /** @return list<array{name: string, image: ?string, value: string}> */
    private static function topRooms(int $countryId, CarbonInterface $from, CarbonInterface $to): array
    {
        return Room::select('rooms.id', 'rooms.room_name', 'rooms.uid', 'rooms.room_cover')
            ->join('users', 'rooms.uid', '=', 'users.id')
            ->where('users.country_id', $countryId)
            ->with('owner:id,name,country_id')
            ->withCount(['roomVisitors' => function ($q) use ($from, $to) {
                $q->whereBetween('created_at', [$from, $to]);
            }])
            ->orderByDesc('room_visitors_count')
            ->limit(3)
            ->get()
            ->map(fn ($r) => [
                'name' => $r->room_name ?? '-',
                'image' => $r->room_cover,
                'value' => number_format($r->room_visitors_count ?? 0),
            ])->values()->all();
    }
}
