<?php

declare(strict_types=1);

namespace Modules\Live\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Modules\Live\Models\LiveStream;

/**
 * The streams that are on air now (GET live/streams): the host is publishing video (`is_broadcasting`, set by the engine's track
 * webhook, not when the host opens the stream) and the stream is open. Pinned first, then by hot. The reader's own country filter is the
 * only filter; whoever a feature hides from the list says so through the `live.hidden_owners` place.
 */
final class StreamQuery
{
    public const PER_PAGE = 15;

    public const MAX_PER_PAGE = 30;

    /** the ways the list can be ordered: `hot` is the home order, `trend` the most watched now */
    public const SORTS = ['hot', 'trend'];

    /** a page of 15 unless the caller asks for more, never above 30 */
    private function perPage(Request $request): int
    {
        return max(1, min(self::MAX_PER_PAGE, (int) $request->input('per_page', self::PER_PAGE)));
    }

    private function onAirQuery()
    {
        return LiveStream::query()
            ->where('is_live', true)
            ->where('is_broadcasting', true)
            ->where('status', 1)
            ->with(['owner:id,name,uid,country_id', 'owner.profile:user_id,avatar']);
    }

    public function onAir(Request $request): LengthAwarePaginator
    {
        $query = $this->onAirQuery()->whereHas('owner');
        if ($request->input('sort') === 'trend') {
            $query->orderByDesc('live_viewers_total')->orderByDesc('hot')->orderByDesc('id');
        } else {
            $query->orderByDesc('pin')->orderByDesc('hour_hot')->orderByDesc('hot')->orderByDesc('id');
        }

        if ($request->filled('country_id')) {
            $countryId = (int) $request->input('country_id');
            $query->whereHas('owner', fn ($q) => $q->where('country_id', $countryId));
        }

        return $query->paginate($this->perPage($request));
    }

    /**
     * The countries that have a stream on air now (the host's country), the one with most streams first: `[{country_id, streams}]`. One grouped query, whatever the
     * number of streams; a host with no country or a host who was deleted (the list of streams does not show him) is not counted, and nothing but the on-air filter of the list decides what is on air.
     *
     * @return list<array{country_id:int,streams:int}>
     */
    public function countriesOnAir(): array
    {
        return LiveStream::query()
            ->join('users', 'users.id', '=', 'f_live__streams.owner_id')
            ->where('f_live__streams.is_live', true)
            ->where('f_live__streams.is_broadcasting', true)
            ->where('f_live__streams.status', 1)
            ->whereNotNull('users.country_id')
            ->whereNull('users.deleted_at')
            ->groupBy('users.country_id')
            ->selectRaw('users.country_id as country_id, COUNT(*) as streams')
            ->orderByDesc('streams')
            ->orderBy('country_id')
            ->get()
            ->map(fn ($row) => ['country_id' => (int) $row->country_id, 'streams' => (int) $row->streams])
            ->all();
    }

    /** the streams on air of the reader's friends (ids from the social graph, which knows nothing of streams), same order as the list */
    public function friendsOnAir(Request $request): LengthAwarePaginator
    {
        $friends = \App\Support\FeatureCalls::call('social.friends_of', null, (int) $request->user()->id);
        if ($friends === null) {
            return LiveStream::query()->whereRaw('1 = 0')->paginate($this->perPage($request));
        }
        $friendIds = $friends->select('users.id');

        return $this->onAirQuery()
            ->whereIn('owner_id', $friendIds)
            ->orderByDesc('pin')
            ->orderByDesc('hot')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));
    }

    /** the streams on air of the people the reader follows (`social.followed_of` answers their ids); empty while the social graph does not offer the follows (never the friends instead) */
    public function followedOnAir(Request $request): LengthAwarePaginator
    {
        $followed = \App\Support\FeatureCalls::call('social.followed_of', null, (int) $request->user()->id);
        if (! is_array($followed) || $followed === []) {
            return LiveStream::query()->whereRaw('1 = 0')->paginate($this->perPage($request));
        }

        return $this->onAirQuery()
            ->whereIn('owner_id', $followed)
            ->orderByDesc('pin')
            ->orderByDesc('hour_hot')
            ->orderByDesc('hot')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));
    }
}
