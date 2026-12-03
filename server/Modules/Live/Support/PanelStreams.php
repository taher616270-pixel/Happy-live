<?php

declare(strict_types=1);

namespace Modules\Live\Support;

use App\Admin\Support\DashboardCardScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Live\Models\LiveStream;

/**
 * The streams the panel counts and lists, defined once: the figures on the rooms' dashboard cards (`live`, `active`, `inactive`) and the filters of the live-rooms list
 * (`online=1`, `is_live=1`, `is_live=0`) read the same queries, so the number on a card is the number of rows the list shows after the click.
 *
 * `live_session_viewers` holds the viewers of a running stream and is emptied when it ends: "with viewers" is the streams somebody is watching now.
 */
final class PanelStreams
{
    public static function query(): Builder
    {
        return LiveStream::query();
    }

    /** the streams somebody is watching now (`online=1`) */
    public static function withViewers(Builder $query): Builder
    {
        return $query->whereExists(
            fn ($viewers) => $viewers->select(DB::raw(1))->from('live_session_viewers')->whereColumn('live_session_viewers.room_id', 'f_live__streams.id')
        );
    }

    /** the streams on air (`is_live=1`) */
    public static function onAir(Builder $query): Builder
    {
        return $query->where('f_live__streams.is_live', true);
    }

    /** the streams off air (`is_live=0`) */
    public static function offAir(Builder $query): Builder
    {
        return $query->where('f_live__streams.is_live', false);
    }

    /** the streams whose owner the dashboard card may see */
    public static function ownedWithin(Builder $query, DashboardCardScope $scope): Builder
    {
        return $query->whereHas('owner', fn ($owner) => $scope->constrain($owner));
    }

    /** the number of people watching each stream, one subquery in the page's own query (`viewers_count`) */
    public static function withViewerCount(Builder $query): Builder
    {
        return $query->addSelect([
            'viewers_count' => DB::table('live_session_viewers')->selectRaw('count(*)')->whereColumn('live_session_viewers.room_id', 'f_live__streams.id'),
        ]);
    }

    /** the filters of the list, from the request, applied to a query of streams */
    public static function filtered(Builder $query, array $filters): Builder
    {
        if (($filters['online'] ?? null) === '1') {
            self::withViewers($query);
        }
        if (($filters['is_live'] ?? null) === '1') {
            self::onAir($query);
        } elseif (($filters['is_live'] ?? null) === '0') {
            self::offAir($query);
        }

        return $query;
    }
}
