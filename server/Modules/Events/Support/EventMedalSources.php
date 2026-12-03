<?php

declare(strict_types=1);

namespace Modules\Events\Support;

use Closure;
use InvalidArgumentException;
use LogicException;

/**
 * The achievement-type rewards of the running events, as the rows the medals screen's custom tab lists. An event add-on registers its own
 * rows from its provider (the weekly star's stay in the events feature itself):
 *
 *   EventMedalSources::register('pk_event', 20, 'pk_event', fn (array $append): array => [...]);
 *
 * The rows come out ordered by `$order` (the order the tab always had: weekly star 10, PK 20, charge targets 30), then by key.
 */
final class EventMedalSources
{
    /** @var array<string, array{order: int, owner: string, rows: Closure}> */
    private static array $sources = [];

    /** @param Closure(array<string,mixed>): list<mixed> $rows */
    public static function register(string $key, int $order, string $owner, Closure $rows): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]*$/D', $key)) {
            throw new InvalidArgumentException("EventMedalSources: '{$key}' is not a source key");
        }
        if (isset(self::$sources[$key]) && self::$sources[$key]['owner'] !== $owner) {
            throw new LogicException("EventMedalSources: '{$key}' is already registered by '" . self::$sources[$key]['owner'] . "' (second registration by '{$owner}')");
        }
        self::$sources[$key] = ['order' => $order, 'owner' => $owner, 'rows' => $rows];
    }

    /** @return list<Closure> in tab order */
    public static function all(): array
    {
        $sources = self::$sources;
        uksort($sources, fn (string $a, string $b) => [$sources[$a]['order'], $a] <=> [$sources[$b]['order'], $b]);

        return array_values(array_map(fn (array $s) => $s['rows'], $sources));
    }

    public static function forget(string $key, string $owner): void
    {
        if ((self::$sources[$key]['owner'] ?? null) === $owner) {
            unset(self::$sources[$key]);
        }
    }
}
