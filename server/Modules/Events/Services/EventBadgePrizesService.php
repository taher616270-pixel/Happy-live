<?php

declare(strict_types=1);

namespace Modules\Events\Services;

use Modules\Events\Ports\EventBadgePrizes;
use Illuminate\Support\Facades\DB;
use Modules\Events\Support\EventBadgePrizeSources;

/** The events feature's side of the EventBadgePrizes port: the badge prizes the event add-ons registered (EventBadgePrizeSources). */
class EventBadgePrizesService implements EventBadgePrizes
{
    private const MAX_PRIZES = 200;

    public function current(string $today): array
    {
        $rows = collect();
        foreach (EventBadgePrizeSources::all() as $eventType => $source) {
            foreach ($source($today) as $row) {
                $row->event_type = $eventType;
                $rows->push($row);
            }
        }
        if ($rows->isEmpty()) {
            return [];
        }

        $urls = DB::table('general_roles')->whereIn('type', $rows->pluck('event_type')->unique()->all())->pluck('url', 'type');

        return $rows->map(fn ($r) => [
            'reward_id' => (int) $r->reward_id,
            'target' => $r->target,
            'rank' => (int) $r->rank,
            'days' => (int) $r->days,
            'event_id' => (int) $r->event_id,
            'event_type' => $r->event_type,
            'start_date' => (string) $r->start_date,
            'end_date' => (string) $r->end_date,
            'category' => $r->category,
            'url' => $urls[$r->event_type] ?? null,
        ])->all();
    }
}
