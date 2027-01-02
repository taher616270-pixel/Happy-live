<?php

namespace Modules\Targets\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Manual inspection / dry-run tool for `targets` rows with no generation_id
 * - NOT a required deploy step.
 *
 * 2026_09_23_020000 does this backfill itself, in the migration that adds the column. The command is a manual fallback for a row that
 * got in with generation_id NULL before the trigger of 2026_09_23_030000 was armed (an update that stopped half way). Run it with no
 * flags first to inspect; nothing runs it automatically.
 *
 * ONE GENERATION for every pre-existing row, with a CONVENTIONAL
 * effective_from (1970-01-01, the Unix epoch - deliberately not a real
 * business date, so nobody mistakes it for "when this ladder actually
 * started"; that history was never recorded and this command does not
 * pretend to know it). Every existing tier is judged "in force since always"
 * relative to any accrual instant that has ever mattered, which is exactly
 * what "these are the rows an admin had already been editing in place" means
 * for a table that had no generation concept until today.
 */
class BackfillTargetGeneration extends Command
{
    protected $signature = 'appgo:backfill-target-generation
                            {--apply : Write the generation and assign it. Without this the command only reports.}';

    protected $description = 'One-time: assign every pre-existing targets row with no generation_id to a single new generation.';

    private const EPOCH = '1970-01-01 00:00:00';

    public function handle(): int
    {
        if (!Schema::hasTable('targets') || !Schema::hasColumn('targets', 'generation_id')) {
            $this->error('targets.generation_id is missing — run the migrations on this client first.');
            return self::FAILURE;
        }

        if (!Schema::hasTable('target_generations')) {
            $this->error('target_generations is missing — run the migrations on this client first.');
            return self::FAILURE;
        }

        $candidates = DB::table('targets')
            ->whereNull('generation_id')
            ->orderBy('diamonds')
            ->get(['id', 'level', 'diamonds', 'usd', 'agency_share', 'db_percentage']);

        if ($candidates->isEmpty()) {
            $this->info('Nothing to do: every targets row already has a generation_id (idempotent — nothing left to assign).');
            return self::SUCCESS;
        }

        $this->line("targets rows with no generation_id: {$candidates->count()}");
        $this->table(
            ['id', 'level', 'diamonds', 'usd', 'agency_share', 'db_percentage'],
            $candidates->map(fn ($t) => [$t->id, $t->level, $t->diamonds, $t->usd, $t->agency_share, $t->db_percentage])->all()
        );

        if (!$this->option('apply')) {
            $this->info('Dry run. Nothing was written. Re-run with --apply to commit.');
            $this->info('A single new generation would be created with effective_from = ' . self::EPOCH . ' (conventional, not a real date).');
            return self::SUCCESS;
        }

        $ids = $candidates->pluck('id');

        DB::transaction(function () use ($ids) {
            $generationId = DB::table('target_generations')->insertGetId([
                'effective_from' => self::EPOCH,
                'created_by' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($ids->chunk(500) as $chunk) {
                DB::table('targets')
                    ->whereIn('id', $chunk)
                    ->whereNull('generation_id')
                    ->update(['generation_id' => $generationId]);
            }
        });

        // Verify, do not assume: this is what actually clears
        // 2026_09_23_030000's precondition, so a partial write here must be
        // loud, not a command that reports success over one.
        $remaining = DB::table('targets')->whereNull('generation_id')->count();

        if ($remaining > 0) {
            $this->error("{$remaining} row(s) still have no generation_id after the write — the guard migration must not be run yet.");
            return self::FAILURE;
        }

        $this->info("Assigned generation_id to {$ids->count()} row(s). Re-running this command afterward will find zero candidates (idempotent).");

        return self::SUCCESS;
    }
}
