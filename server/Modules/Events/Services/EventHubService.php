<?php

declare(strict_types=1);

namespace Modules\Events\Services;

use App\Support\FeatureSwitch;
use Carbon\Carbon;
use Modules\Events\Entities\GeneralRole;
use Modules\Events\Support\EventHubCards;

/** What the app's events tab lists: one card per kind of event whose feature is on, with its state worked out here, not in the app. */
final class EventHubService
{
    /** an event that ended stays on the list this long */
    public const ENDED_DAYS = 7;

    private const GROUP = ['live' => 0, 'upcoming' => 1, 'ended' => 2];

    /** @return list<array<string, mixed>> live first (ends soonest), then upcoming (starts soonest), then ended (ended last first) */
    public function cards(?Carbon $now = null): array
    {
        $now ??= Carbon::now();
        $cards = [];
        $urls = null;
        foreach (EventHubCards::all() as $type => $card) {
            if (! FeatureSwitch::ownerOn($card['owner'])) {
                continue;
            }
            $window = ($card['window'])();
            if ($window === null) {
                continue;
            }
            $state = $window['starts_at']->gt($now) ? 'upcoming' : ($window['ends_at']->gt($now) ? 'live' : 'ended');
            if ($state === 'ended' && $window['ends_at']->lt($now->copy()->subDays(self::ENDED_DAYS))) {
                continue;
            }
            $urls ??= GeneralRole::query()->pluck('url', 'type')->all();
            $cards[] = [
                'type' => $type,
                'title' => __($card['title']),
                'subtitle' => $card['subtitle'] === null ? '' : __($card['subtitle']),
                'state' => $state,
                'starts_at' => $window['starts_at']->toIso8601String(),
                'ends_at' => $window['ends_at']->toIso8601String(),
                'url' => (string) ($urls[$type] ?? ''),
                'order' => $card['order'],
                '_at' => $state === 'upcoming' ? $window['starts_at']->getTimestamp() : $window['ends_at']->getTimestamp(),
            ];
        }
        $key = fn (array $c): array => [self::GROUP[$c['state']], $c['state'] === 'ended' ? -$c['_at'] : $c['_at'], $c['order']];
        usort($cards, fn (array $a, array $b): int => $key($a) <=> $key($b));

        return array_map(fn (array $c): array => array_diff_key($c, ['_at' => 1]), $cards);
    }
}
