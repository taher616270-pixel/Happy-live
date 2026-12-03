<?php

namespace Modules\Events\Services;

use Modules\Events\Ports\EventMedalCatalogue;
use Modules\Events\Entities\Reward;
use Modules\Events\Entities\WeeklyStar;
use Modules\Events\Support\EventMedalSources;

/**
 * The events side of the EventMedalCatalogue port: the achievement-type rewards of the running events, as the rows the medals screen's
 * custom tab shows. The weekly star's rows (every type of weekly_stars row that is running) are this feature's own; the PK and
 * charge-target events add theirs through EventMedalSources from their own providers, in the order the tab always had them.
 */
final class EventMedalCatalogueService implements EventMedalCatalogue
{
    public function levels(array $append): array
    {
        $weeklyStar = WeeklyStar::currentEvent()
            ->select('*')
            ->with(['rewards' => function ($query) {
                $query->where('type', 'achievement');
            }])
            ->distinct()
            ->get();

        $weeklyArray = $weeklyStar?->pluck('rewards')->flatten()->map(fn ($e) =>
        /** @var Reward $e*/
        collect(['image' => $e->medal()['image'] ?? '', 'name' => 'event' . '_' . $e->target, 'target' => __('weekly Star') . ' TOP ' . ($e->placeFrom() === $e->placeTo() ? $e->placeFrom() : $e->placeFrom() . '-' . $e->placeTo())])->merge($append))->toArray() ?? [];

        $rows = [$weeklyArray];
        foreach (EventMedalSources::all() as $source) {
            $rows[] = $source($append);
        }

        return array_merge(...$rows);
    }
}
