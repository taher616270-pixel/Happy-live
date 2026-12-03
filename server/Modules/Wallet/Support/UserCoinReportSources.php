<?php

declare(strict_types=1);

namespace Modules\Wallet\Support;

use Modules\Wallet\Http\Resources\EventCoinsReportResource;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use LogicException;

/**
 * The coin rows features add to the user's coin report (the app's "event coins" screen: CoinReportController::eventCoins), next to the
 * events' own. A feature registers the query of its rows from its provider, so the base names none of them and the events feature
 * names none of them either:
 *
 *   UserCoinReportSources::register('daily_prize', 'dailyprize', fn (int $userId): Builder => DailyUserGift::where([...]));
 *
 * The rows come out in registration order, each shaped with the registered type; the report puts them before the events' own. One type
 * belongs to one owner: another owner taking it is a LogicException at boot; the same owner again (its provider booting twice) replaces
 * quietly. A server where no feature registered anything reports the events' rows alone.
 */
final class UserCoinReportSources
{
    /** @var array<string, array{owner: string, query: Closure}> */
    private static array $sources = [];

    /** @param Closure(int): Builder $query the user's coin rows of this type, before the date window */
    public static function register(string $type, string $owner, Closure $query): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]*$/D', $type) || $type === 'events') {
            throw new InvalidArgumentException("UserCoinReportSources: '{$type}' is not a type a feature can add");
        }
        if (isset(self::$sources[$type]) && self::$sources[$type]['owner'] !== $owner) {
            throw new LogicException("UserCoinReportSources: '{$type}' is already registered by '" . self::$sources[$type]['owner'] . "' (second registration by '{$owner}')");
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

    /**
     * The registered rows of one user as the report's rows (['id', 'type', 'diamonds', 'operation_no', 'created_at']). `$startDate` and
     * `$endDate` narrow created_at by day and only apply when BOTH are given.
     *
     * @return list<array<string,mixed>>
     */
    public static function rows(int $userId, ?string $startDate, ?string $endDate): array
    {
        $rows = [];
        foreach (self::all() as $type => $query) {
            $builder = $query($userId)->when($startDate && $endDate, function ($q) use ($startDate, $endDate) {
                $q->whereDate('created_at', '>=', $startDate)
                    ->whereDate('created_at', '<=', $endDate);
            });

            foreach ($builder->get() as $item) {
                $rows[] = (new EventCoinsReportResource($item, $type))->resolve();
            }
        }

        return $rows;
    }
}
