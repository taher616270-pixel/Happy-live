<?php

declare(strict_types=1);

namespace Modules\Events\Support;

use Closure;
use InvalidArgumentException;

/**
 * The open badge prizes of each kind of event, asked by the "My badges" screen through the event_badges.current call. An event add-on
 * registers the prizes of its own event from its provider:
 *
 *   EventBadgePrizeSources::register('weekly_star', 'weekly_star', fn (string $today): array => [...rows...]);
 *
 * A row: reward_id, target, rank, days, event_id, start_date, end_date, category (null when the event has none). The events feature adds the
 * event type and the URL of the event's rules page. A kind nobody registered has no prizes there, as an add-on that is not installed has none.
 */
final class EventBadgePrizeSources
{
    /** @var array<string, array{owner: string, rows: Closure}> */
    private static array $sources = [];

    /** @param Closure(string): list<object> $rows the open badge prizes of the event type, as objects with the fields above */
    public static function register(string $eventType, string $owner, Closure $rows): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]*$/D', $eventType)) {
            throw new InvalidArgumentException("not an event type: {$eventType}");
        }
        self::$sources[$eventType] = ['owner' => $owner, 'rows' => $rows];
    }

    /** @return array<string, Closure(string): iterable<object>> event type => rows */
    public static function all(): array
    {
        return array_map(fn (array $s) => $s['rows'], self::$sources);
    }

    /** tests only */
    public static function flush(): void
    {
        self::$sources = [];
    }
}
