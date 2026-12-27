<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which ladder version a tier row belongs to (voice-room/meow-live-backend#154).
 *
 * CORRECTED, adversarial review 2026-09-23 (the version below replaces one
 * that shipped `generation_id` nullable and left every pre-existing row NULL,
 * pointing at a separate command - `meow:backfill-target-generation` - as the
 * thing that was supposed to fill it before 2026_09_23_030000 could arm its
 * guard). That design could not actually be deployed: --migrate-first ships
 * database/migrations/ only, so the command's code was never on a client
 * when its own migrations ran, and remote-apply.sh's `migrate --force` has no
 * --path to stop between the two anyway (measured, adversarial review,
 * 2026-09-23 - see deploy/deploy-client.sh's guard 1 and remote-apply.sh:563).
 *
 * The "per-client script, not a migration" reasoning that justified the old
 * split does not actually apply here. That rule protects the five installs
 * from a migration making a judgment call it can't make identically on all
 * of them. Assigning every pre-existing `targets` row to ONE new generation
 * with a conventional sentinel effective_from (1970-01-01, the Unix epoch -
 * see the constant below) is not a judgment call - it is the same deterministic
 * value a brand-new NOT-NULL column always needs for the rows that existed
 * before it did. That is structural, which is what a migration is for.
 *
 * So the column is filled in the same migration that creates it, in the
 * same deploy, before anything else can observe it: `targets` never has a
 * moment where generation_id exists and is empty for a live row.
 *
 * The ALTER TABLE above and the backfill write below are NOT one atomic
 * unit - MySQL commits DDL implicitly, so if the process died between them
 * the column would already be permanently added. The backfill write is
 * wrapped in its own DB::transaction() so THAT part is all-or-nothing: either
 * every previously-NULL row gets the one new generation, or none does and
 * this migration throws loudly (caught by the same "verify what was asked
 * for actually exists" check 2026_09_23_030000 uses) - never a table with
 * some rows assigned and some still NULL.
 *
 * 2026_09_23_030000 keeps its own NULL check unchanged: it is a guard that
 * confirms this migration did its job, not a step that does the job itself.
 * A guard that always passes is still worth having - it is what catches any
 * other future path that manages to insert a `targets` row before the
 * trigger is armed.
 *
 * meow:backfill-target-generation still exists, as a manual inspection /
 * dry-run tool for the (now expected to be empty) case of a NULL row this
 * migration did not create - it is no longer a required deploy step.
 */
return new class extends Migration
{
    private const EPOCH = '1970-01-01 00:00:00';

    public function up(): void
    {
        if (! Schema::hasTable('targets')) {
            throw new RuntimeException('targets is missing: cannot add generation_id to a table that does not exist.');
        }

        if (! Schema::hasColumn('targets', 'generation_id')) {
            Schema::table('targets', function (Blueprint $table) {
                $table->unsignedBigInteger('generation_id')->nullable()->after('id');
                $table->index('generation_id', 'idx_targets_generation_id');
            });
        }

        // The ALTER TABLE above already committed on its own (MySQL implicit
        // commit on DDL) - this is a second, independent unit of work, not a
        // continuation of it. It only touches DML, so it rolls back cleanly
        // as a whole if anything inside throws.
        DB::transaction(function () {
            $unassignedIds = DB::table('targets')->whereNull('generation_id')->pluck('id');

            if ($unassignedIds->isEmpty()) {
                return;
            }

            $generationId = DB::table('target_generations')->insertGetId([
                'effective_from' => self::EPOCH,
                'created_by' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($unassignedIds->chunk(500) as $chunk) {
                DB::table('targets')
                    ->whereIn('id', $chunk)
                    ->whereNull('generation_id')
                    ->update(['generation_id' => $generationId]);
            }
        });

        $remaining = DB::table('targets')->whereNull('generation_id')->count();

        if ($remaining > 0) {
            throw new RuntimeException(
                $remaining . ' row(s) in targets still have no generation_id after the structural '
                . 'backfill - the write above did not fully apply and this migration must not be '
                . 'recorded as done.'
            );
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('targets', 'generation_id')) {
            return;
        }

        Schema::table('targets', function (Blueprint $table) {
            $table->dropIndex('idx_targets_generation_id');
            $table->dropColumn('generation_id');
        });
    }
};
