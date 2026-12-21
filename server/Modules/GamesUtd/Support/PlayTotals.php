<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Support;

use Carbon\Carbon;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The coins lost and won in the games, for the panel's reports.
 *
 * coin_game_users holds only the days coin_game:archive has not moved yet, so a report that reads it alone shows today
 * and nothing before. Here the days the daily aggregate covers come from coin_game_users_daily_aggregated, and the
 * days before and after it from the raw rows, today's table and the archive in one statement.
 *
 * A row is {user_id, game_id, created_at, lose, win}. For an aggregated day created_at is that day at 00:00:00.
 */
final class PlayTotals
{
    private const AGGREGATE = 'coin_game_users_daily_aggregated';

    /**
     * @param Carbon|null  $from the first day, null = from the beginning
     * @param Carbon|null  $to   the last day (included), null = until now
     * @param Closure|null $only narrows every part by user_id or game_id: fn (Builder $part): void
     */
    public static function rows(?Carbon $from = null, ?Carbon $to = null, ?Closure $only = null): Builder
    {
        $start = $from?->copy()->startOfDay();
        $end = $to?->copy()->startOfDay()->addDay();
        $first = self::firstDay();
        $afterLast = self::lastFullDay()?->addDay();

        $parts = [];
        if ($first === null || $afterLast === null) {
            $parts = self::raw($start, $end);
        } else {
            $days = DB::table(self::AGGREGATE)
                ->selectRaw('user_id, game_id, cast(date as datetime) as created_at, total_loss as lose, total_win as win')
                ->where('date', '>=', ($start !== null ? $first->max($start) : $first)->toDateString())
                ->where('date', '<', ($end !== null ? $afterLast->min($end) : $afterLast)->toDateString());
            $parts[] = $days;
            // The days before the aggregate began, then the days it has not reached.
            if ($start === null || $start->lt($first)) {
                array_push($parts, ...self::raw($start, $end !== null ? $first->min($end) : $first));
            }
            if ($end === null || $end->gt($afterLast)) {
                array_push($parts, ...self::raw($start !== null ? $afterLast->max($start) : $afterLast, $end));
            }
        }

        $rows = null;
        foreach ($parts as $part) {
            if ($only !== null) {
                $only($part);
            }
            $rows = $rows === null ? $part : $rows->unionAll($part);
        }

        return $rows;
    }

    /** @return list<Builder> the rounds from $from up to, not including, $before: today's table and the archive */
    private static function raw(?Carbon $from, ?Carbon $before): array
    {
        return array_map(static fn (string $table): Builder => DB::table($table)
            ->selectRaw('user_id, game_id, created_at, case when type = 0 then coins else 0 end as lose, case when type = 1 then coins else 0 end as win')
            ->when($from !== null, fn (Builder $rounds) => $rounds->where('created_at', '>=', $from->toDateTimeString()))
            ->when($before !== null, fn (Builder $rounds) => $rounds->where('created_at', '<', $before->toDateTimeString())), ['coin_game_users', 'coin_game_users_archive']);
    }

    private static function firstDay(): ?Carbon
    {
        $day = DB::table(self::AGGREGATE)->min('date');

        return $day === null ? null : Carbon::parse($day)->startOfDay();
    }

    /** The last day the aggregate answers for. Never today, which is still being played; null = it holds no day yet. */
    public static function lastFullDay(): ?Carbon
    {
        $day = DB::table(self::AGGREGATE)->where('date', '<', today()->toDateString())->max('date');

        return $day === null ? null : Carbon::parse($day)->startOfDay();
    }

    /** @return array{lose: int, win: int} */
    public static function sum(?Carbon $from = null, ?Carbon $to = null, ?Closure $only = null): array
    {
        $total = DB::query()->fromSub(self::rows($from, $to, $only), 'plays')->selectRaw('sum(lose) as lose, sum(win) as win')->first();

        return ['lose' => (int) ($total->lose ?? 0), 'win' => (int) ($total->win ?? 0)];
    }

    /** A day typed in a filter (Arabic digits included); null when it is empty or not a date. */
    public static function day(mixed $typed): ?Carbon
    {
        $text = is_string($typed) ? trim((string) \App\Helpers\UserCommon::arabicToEnglishNumbers($typed)) : '';
        $time = $text === '' ? false : strtotime($text);

        return $time === false ? null : Carbon::createFromTimestamp($time, (string) config('app.timezone', 'UTC'))->startOfDay();
    }
}
