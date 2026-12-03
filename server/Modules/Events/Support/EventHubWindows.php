<?php

declare(strict_types=1);

namespace Modules\Events\Support;

use Carbon\Carbon;
use Modules\Events\Entities\WeeklyStar;

/** The window of the event a card stands for, for the kinds that keep their rounds in weekly_stars (the weekly star, the weekly CP). */
final class EventHubWindows
{
    /**
     * The round that is on; else the next one to start; else the last one that ended. A round runs from its start day to the START of its end day:
     * that is when the gifts stop counting and when the winners are paid (the daily and weekly commands run at 00:00), and what the event's own page
     * counts down to. The round is picked as WeeklyStar::scopeCurrentEvent picks it, which still holds on the end day itself: a round that is
     * already over then is shown ended, and the round that opened that same day (the next one) wins over it.
     *
     * @return array{starts_at: Carbon, ends_at: Carbon}|null
     */
    public static function weeklyStars(string $type): ?array
    {
        $now = Carbon::now();
        $round = WeeklyStar::where('type', $type)->currentEvent()->newestFirst()->first()
            ?? WeeklyStar::where('type', $type)->where('start_date', '>', $now->toDateTimeString())->orderBy('start_date')->first()
            ?? WeeklyStar::where('type', $type)->previousEvent()->first();

        return $round === null ? null : [
            'starts_at' => Carbon::parse($round->start_date)->startOfDay(),
            'ends_at' => Carbon::parse($round->end_date)->startOfDay(),
        ];
    }

    /**
     * the calendar month that is on (the charge king's round)
     *
     * @return array{starts_at: Carbon, ends_at: Carbon}
     */
    public static function thisMonth(): array
    {
        $now = Carbon::now();

        return ['starts_at' => $now->copy()->startOfMonth(), 'ends_at' => $now->copy()->endOfMonth()];
    }
}
