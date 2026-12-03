<?php

declare(strict_types=1);

namespace Modules\Events\Support;

use App\Support\FeatureSwitch;
use Modules\Events\Entities\WeeklyStar;

/**
 * The badge an event puts on the gifts it counts (owner, 2026-11-16: a gift tied to an event wears the event's name, in whatever section
 * of the gifts box it sits). Every event kind that picks gifts (the weekly_stars rows and their `weekly_star_gifts`) registers itself once,
 * from its own provider:
 *
 *   EventGiftBadges::register('weekly_cp', 'event_weekly_cp', 'eventweeklycp::hub.gift_badge');
 *
 * and the events feature answers the gifts' `gift_badges.events` call for all of them with ONE read: the gifts of the page that a round
 * that is on now (started, not ended, not deleted) counts. A round that ended, or an add-on that is off, puts no badge. The name is the
 * event's English name in every language (the key holds it).
 * Every badge carries `event` (the kind: weekly_cp, weekly_star) so the app paints it with that event's own theme, not the app colours.
 */
final class EventGiftBadges
{
    /** @var array<string, array{owner: string, name: string}> */
    private static array $kinds = [];

    public static function register(string $type, string $owner, string $nameKey): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]*$/D', $type)) {
            throw new \InvalidArgumentException("EventGiftBadges: '{$type}' is not an event kind");
        }
        if (isset(self::$kinds[$type]) && self::$kinds[$type]['owner'] !== $owner) {
            throw new \LogicException("EventGiftBadges: '{$type}' is already registered by '" . self::$kinds[$type]['owner'] . "' (second registration by '{$owner}')");
        }
        self::$kinds[$type] = ['owner' => $owner, 'name' => $nameKey];
    }

    /**
     * @param  list<int>  $giftIds  every gift of the page
     * @return array<int, list<array{text: string, event: string}>> gift id => badges (a gift no live round counts is absent)
     */
    public static function forGifts(array $giftIds, ?int $userId): array
    {
        $kinds = array_filter(self::$kinds, fn (array $k) => FeatureSwitch::ownerOn($k['owner']));
        if ($kinds === [] || $giftIds === []) {
            return [];
        }

        $rows = WeeklyStar::query()->currentEvent()
            ->join('weekly_star_gifts', 'weekly_star_gifts.weekly_star_id', '=', 'weekly_stars.id')
            ->whereIn('weekly_stars.type', array_keys($kinds))
            ->whereIn('weekly_star_gifts.gift_id', $giftIds)
            ->distinct()
            ->get(['weekly_star_gifts.gift_id', 'weekly_stars.type']);

        $order = array_flip(array_keys($kinds));
        $out = [];
        foreach ($rows->sortBy(fn ($r) => $order[$r->type]) as $row) {
            $out[(int) $row->gift_id][$row->type] = ['text' => (string) __($kinds[$row->type]['name']), 'event' => $row->type];
        }

        return array_map('array_values', $out);
    }

    /** tests only */
    public static function flush(): void
    {
        self::$kinds = [];
    }
}
