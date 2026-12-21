<?php

namespace Modules\GamesUtd\Console;

use App\Support\FailureForLog;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ArchiveCoinGameUsers extends Command
{
    protected $signature = 'coin_game:archive {date?}';
    protected $description = 'Archive coin_game_users to coin_game_users_archive day by day';

    public function handle(): int
    {
        $this->info('Starting daily archive process...');

        $date = $this->argument('date')
            ? Carbon::parse($this->argument('date'))
            : Carbon::yesterday();

        $ymd = (int) $date->format('Ymd');
        $partitionName = 'p' . $ymd;

        $partitions = DB::select("
            SELECT PARTITION_NAME, PARTITION_DESCRIPTION
            FROM INFORMATION_SCHEMA.PARTITIONS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'coin_game_users_archive'
        ");

        $partitionExists = collect($partitions)->pluck('PARTITION_NAME')->contains($partitionName);

        if (!$partitionExists) {
            $lastPartition = collect($partitions)
                ->filter(fn($p) => $p->PARTITION_NAME !== 'pMax')
                ->sortBy('PARTITION_DESCRIPTION')
                ->last();

            $newPartitionValue = $ymd;
            if ($lastPartition && $lastPartition->PARTITION_DESCRIPTION >= $newPartitionValue) {
                $newPartitionValue = $lastPartition->PARTITION_DESCRIPTION + 1;
            }

            try {
                DB::statement("
                    ALTER TABLE coin_game_users_archive
                    REORGANIZE PARTITION pMax INTO (
                        PARTITION {$partitionName} VALUES LESS THAN ({$newPartitionValue}),
                        PARTITION pMax VALUES LESS THAN MAXVALUE
                    )
                ");
                $this->info("Partition {$partitionName} added successfully.");
            } catch (\Throwable $e) {
                return $this->failed($e, $date);
            }
        } else {
            $this->info("Partition {$partitionName} already exists.");
        }

        $lastId = DB::table('coin_game_users')
            ->where('created_at', '>=', $date->toDateString())
            ->where('created_at', '<', $date->copy()->addDay()->toDateString())
            ->max('id');

        if (!$lastId) {
            $this->info("No records found for {$date->toDateString()}, nothing to archive.");

            return self::SUCCESS;
        }

        $dateStr = $date->toDateString();
        $nextDateStr = $date->copy()->addDay()->toDateString();

        try {
            // Three tries: coin-game:aggregate reads the same rows at the same hour, and one of the two may be refused
            // by a deadlock.
            DB::transaction(function () use ($lastId, $dateStr, $nextDateStr): void {
                DB::statement("
                    INSERT INTO coin_game_users_archive
                    (id, user_id, coins, type, game_id, round_id, order_id, app_profit_coins, created_at, updated_at, created_ym)
                    SELECT
                        id, user_id, coins, type, game_id, round_id, order_id, app_profit_coins, created_at, updated_at,
                        YEAR(created_at)*10000 + MONTH(created_at)*100 + DAY(created_at)
                    FROM coin_game_users
                    WHERE id <= ? AND created_at >= ? AND created_at < ?
                ", [$lastId, $dateStr, $nextDateStr]);

                DB::delete('DELETE FROM coin_game_users WHERE id <= ? AND created_at >= ? AND created_at < ?', [$lastId, $dateStr, $nextDateStr]);
            }, 3);
        } catch (\Throwable $e) {
            return $this->failed($e, $date);
        }

        $this->info("Archive for {$dateStr} completed successfully.");

        return self::SUCCESS;
    }

    private function failed(\Throwable $e, Carbon $date): int
    {
        Log::error('coin_game:archive failed', FailureForLog::of($e) + ['date' => $date->toDateString()]);
        $this->error("The day {$date->toDateString()} was not archived. Run: php artisan coin_game:archive {$date->toDateString()}");

        return self::FAILURE;
    }
}
