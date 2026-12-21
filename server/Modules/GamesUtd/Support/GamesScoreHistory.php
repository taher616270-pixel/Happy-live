<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Support;

use Modules\Ranking\Ports\ScoreHistory;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The coins each user WON (coin_game_users.type = 1) in the past, for the ranking to rebuild its boards.
 *
 * A window that opens at midnight takes its full days from coin_game_users_daily_aggregated, up to the last date the
 * aggregate really covers (it runs at 07:00), and sums only the rest from the raw rows. Any other window is short and
 * is summed from the raw rows.
 */
final class GamesScoreHistory implements ScoreHistory
{
    public function sections(): array
    {
        return ['games'];
    }

    public function scores(string $section, CarbonInterface $from, ?CarbonInterface $to, bool $fromExclusive = false): array
    {
        if ($section !== 'games') {
            return [];
        }

        $merged = [];
        $rawFrom = $from;
        $rawFromExclusive = $fromExclusive;

        $aligned = ! $fromExclusive && $from->format('H:i:s') === '00:00:00';
        $lastDay = $aligned ? PlayTotals::lastFullDay() : null;

        if ($lastDay !== null) {
            // The last day the aggregate may answer for: covered by it, and over before the window closes.
            if ($to !== null) {
                $dayBeforeTo = Carbon::instance($to)->subDay()->startOfDay();
                $lastDay = $lastDay->min($dayBeforeTo);
            }

            $firstDay = Carbon::instance($from)->startOfDay();
            if ($lastDay->gte($firstDay)) {
                $rows = DB::table('coin_game_users_daily_aggregated')
                    ->select('user_id', DB::raw('SUM(total_win) as total'))
                    ->whereBetween('date', [$firstDay->toDateString(), $lastDay->toDateString()])
                    ->whereNotNull('user_id')
                    ->where('user_id', '!=', 0)
                    ->groupBy('user_id')
                    ->get();
                foreach ($rows as $row) {
                    $merged[$row->user_id] = ($merged[$row->user_id] ?? 0) + (int) $row->total;
                }

                $rawFrom = $lastDay->copy()->addDay()->startOfDay();
                $rawFromExclusive = false;
            }
        }

        foreach (['coin_game_users', 'coin_game_users_archive'] as $table) {
            $query = DB::table($table)
                ->select('user_id', DB::raw('SUM(coins) as total'))
                ->where('type', 1)
                ->where('created_at', $rawFromExclusive ? '>' : '>=', $rawFrom->format('Y-m-d H:i:s'))
                ->whereNotNull('user_id')
                ->where('user_id', '!=', 0);
            if ($to !== null) {
                $query->where('created_at', '<=', $to->format('Y-m-d H:i:s'));
            }
            foreach ($query->groupBy('user_id')->get() as $row) {
                $merged[$row->user_id] = ($merged[$row->user_id] ?? 0) + (int) $row->total;
            }
        }

        return array_map('floatval', $merged);
    }
}
