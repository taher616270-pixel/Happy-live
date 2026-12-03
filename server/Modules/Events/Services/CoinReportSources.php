<?php

declare(strict_types=1);

namespace Modules\Events\Services;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use LogicException;

/**
 * The coin rows other features add to the user's coin report (EventRewardReportsService::userCoinReport), next to the events' own.
 * A feature registers the query of its rows from its provider, so the events feature names none of them:
 *
 *   CoinReportSources::register('daily_prize', 'dailyprize', fn (int $userId): Builder => DailyUserGift::where([...]));
 *
 * The rows come out in registration order, before the events' own, each shaped with the registered type. One type belongs to one owner:
 * another owner taking it is a LogicException at boot; the same owner again (its provider booting twice) replaces quietly.
 */
final class CoinReportSources
{
    /** @var array<string, array{owner: string, query: Closure}> */
    private static array $sources = [];

    /** @param Closure(int): Builder $query the user's coin rows of this type, before the date window */
    public static function register(string $type, string $owner, Closure $query): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]*$/D', $type) || $type === 'events') {
            throw new InvalidArgumentException("CoinReportSources: '{$type}' is not a type a feature can add");
        }
        if (isset(self::$sources[$type]) && self::$sources[$type]['owner'] !== $owner) {
            throw new LogicException("CoinReportSources: '{$type}' is already registered by '" . self::$sources[$type]['owner'] . "' (second registration by '{$owner}')");
        }
        self::$sources[$type] = ['owner' => $owner, 'query' => $query];
    }

    /** @return array<string, Closure(int): Builder> type => query, in registration order */
    public static function all(): array
    {
        return array_map(fn (array $source) => $source['query'], self::$sources);
    }

    public static function forget(string $type, string $owner): void
    {
        if ((self::$sources[$type]['owner'] ?? null) === $owner) {
            unset(self::$sources[$type]);
        }
    }
}
