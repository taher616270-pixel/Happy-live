<?php

namespace Modules\AgencyApp\Support;

use Modules\AgencyApp\Entities\Agency;

/**
 * The parts of an agency's public face that two answers share: the top receivers (`star`), the country and whether the viewer asked to join.
 * `agencies/filter` (FilterAgencyResource) carries them for every agency of a page, from relations it loaded for the whole page; the visitor's
 * page (PublicAgencyResource) carries the same values for one agency, built here once so the two cannot drift. An agency whose gift logs were
 * not loaded is never read log by log: the five receivers come from one grouped query over the month asked (Adam 11-29: the page read every log
 * of the agency from its first day, and a query for each).
 */
final class AgencyRosterFields
{
    /** the five receivers of the most gift value of the month asked (this month when none), in the presenter's shape */
    public static function star(Agency $agency): mixed
    {
        $top = $agency->relationLoaded('giftLogs') ? self::topOfLoadedLogs($agency) : self::topOfTheMonth($agency);

        return app(\Modules\Gifts\Support\Gifts\GiftPresenter::class)->receivers($top);
    }

    /** whether [$userId] has a join request still waiting on the agency (status 0): his own, nobody else's, and not one that was answered or ran out */
    public static function joinRequested(Agency $agency, ?int $userId): bool
    {
        if ($userId === null) {
            return false;
        }

        return $agency->relationLoaded('joinRequests')
            ? $agency->joinRequests->where('user_id', $userId)->where('status', 0)->isNotEmpty()
            : $agency->joinRequests()->where('user_id', $userId)->where('status', 0)->exists();
    }

    /** the country the agency is in, in the reader's language, with its flag; null when it has none */
    public static function country(Agency $agency): ?array
    {
        $country = $agency->country;
        if ($country === null) {
            return null;
        }
        $flag = trim((string) $country->flag);

        return [
            'name' => (string) $country->transName(),
            'flag' => $flag === '' ? '' : (string) getImagePath($flag),
        ];
    }

    /** the list's way: the logs of the month were loaded for the page */
    private static function topOfLoadedLogs(Agency $agency): mixed
    {
        return $agency->giftLogs->filter(fn ($log) => $log->receiver)->groupBy('receiver_id')
            ->map(fn ($logs) => [
                'receiver' => $logs->first()->receiver,
                'exp' => $logs->sum('giftPrice'),
            ])
            ->sortByDesc('exp')
            ->take(5)
            ->values();
    }

    /** the page's way: the same five receivers of the same month, grouped and limited in SQL, their receivers loaded in one go */
    private static function topOfTheMonth(Agency $agency): mixed
    {
        [$year, $month] = TargetMonth::ofRequestOrNow();
        $top = $agency->giftLogs()->getQuery()
            ->whereYear('created_at', $year)
            ->whereMonth('created_at', $month)
            ->whereHas('receiver')
            ->selectRaw('receiver_id, SUM(giftPrice) as exp')
            ->groupBy('receiver_id')
            ->orderByDesc('exp')
            ->orderBy('receiver_id')
            ->limit(5)
            ->get();
        $bag = array_map(
            fn ($relation) => preg_replace('/^giftLogs\./', '', (string) $relation),
            \App\Support\UserPayload::value(null, 'bag_eager', 'giftLogs.receiver', [], ['shape' => 'packs'])
        );
        $top->load(['receiver.profile', ...$bag]);

        return $top->map(fn ($log) => ['receiver' => $log->receiver, 'exp' => $log->exp + 0])->values();
    }
}
