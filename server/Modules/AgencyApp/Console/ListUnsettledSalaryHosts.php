<?php

namespace Modules\AgencyApp\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * The hosts closing passes lost (voice-room/meow-live-backend#210): open ones
 * the scheduled sweep is still retrying, and the ones it gave up on, each with
 * the salary:settle-host line that settles it.
 */
class ListUnsettledSalaryHosts extends Command
{
    protected $signature = 'salary:unsettled {--all : include settled rows}';

    protected $description = 'List hosts a closing salary pass could not settle';

    public function handle(): int
    {
        $rows = DB::table('target_earning_unsettled_hosts')
            ->when(! $this->option('all'), fn ($q) => $q->whereNull('settled_at'))
            ->orderBy('id')
            ->get();

        if ($rows->isEmpty()) {
            $this->info('No unsettled hosts.');

            return Command::SUCCESS;
        }

        $this->table(
            ['id', 'user', 'period', 'window', 'attempts', 'state', 'last error', 'settle with'],
            $rows->map(fn ($row) => [
                $row->id,
                $row->user_id,
                $row->period_type,
                $row->window_start . '..' . $row->window_end,
                $row->attempts,
                $row->settled_at !== null ? 'settled ' . $row->settled_at : ($row->gave_up_at !== null ? 'GAVE UP ' . $row->gave_up_at : 'open (retrying)'),
                mb_substr((string) $row->last_error, 0, 80),
                $row->settled_at !== null ? '' : sprintf('php artisan salary:settle-host %d --window-start=%s --period=%s', $row->user_id, $row->window_start, $row->period_type),
            ])->all()
        );

        return Command::SUCCESS;
    }
}
