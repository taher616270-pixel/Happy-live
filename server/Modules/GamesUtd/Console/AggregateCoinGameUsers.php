<?php

namespace Modules\GamesUtd\Console;

use App\Support\FailureForLog;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AggregateCoinGameUsers extends Command
{
    protected $signature = 'coin-game:aggregate {--date=}';
    protected $description = 'Aggregate coin game users data daily (current + archive)';

    public function handle(): int
    {
        $date = $this->option('date') ?? Carbon::yesterday()->toDateString();
        $nextDate = Carbon::parse($date)->addDay()->toDateString();
        $this->info("Aggregating data for date: $date");

        $sql = "
            INSERT INTO coin_game_users_daily_aggregated
                (user_id, game_id, date, total_played, total_loss, total_win, app_profit, created_at, updated_at)
            SELECT
                user_id,
                game_id,
                ? AS date,
                SUM(coins) AS total_played,
                SUM(CASE WHEN type = 0 THEN coins ELSE 0 END) AS total_loss,
                SUM(CASE WHEN type = 1 THEN coins ELSE 0 END) AS total_win,
                SUM(CASE WHEN type = 0 THEN coins ELSE 0 END) - SUM(CASE WHEN type = 1 THEN coins ELSE 0 END) AS app_profit,
                NOW(),
                NOW()
            FROM (
                SELECT user_id, game_id, coins, type
                FROM coin_game_users
                WHERE created_at >= ? AND created_at < ? AND game_id IS NOT NULL

                UNION ALL

                SELECT user_id, game_id, coins, type
                FROM coin_game_users_archive
                WHERE created_at >= ? AND created_at < ? AND game_id IS NOT NULL
            ) t
            GROUP BY user_id, game_id
            ON DUPLICATE KEY UPDATE
                total_played = VALUES(total_played),
                total_loss = VALUES(total_loss),
                total_win = VALUES(total_win),
                app_profit = VALUES(app_profit),
                updated_at = NOW()
        ";

        try {
            // Three tries: coin_game:archive moves the same rows at the same hour, and one of the two may be refused
            // by a deadlock.
            DB::transaction(fn () => DB::statement($sql, [$date, $date, $nextDate, $date, $nextDate]), 3);
        } catch (\Throwable $e) {
            Log::error('coin-game:aggregate failed', FailureForLog::of($e) + ['date' => $date]);
            $this->error("The day $date was not aggregated. Run: php artisan coin-game:aggregate --date=$date");

            return self::FAILURE;
        }

        $this->info("Aggregation complete for date $date");

        return self::SUCCESS;
    }
}
