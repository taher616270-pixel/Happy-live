<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Backfill: renumber existing target levels to ascending diamond order
     * (lowest diamonds = level 1). Going forward the Target model keeps them
     * in sync automatically via its saved/deleted hooks.
     *
     * CORRECTED, adversarial review 2026-09-23 (voice-room/meow-live-backend
     * #154 step 6): this called Target::resequenceLevels() - a LIVE model
     * method - directly from a migration. d5743c43 later changed that method
     * to filter by generation_id, a column 2026_09_23_020000 adds AFTER this
     * migration in the sequence - so `php artisan migrate` on a database from
     * zero died right here with "Unknown column 'generation_id'", before
     * target_generations was ever created. CI, and every fresh client
     * install, red.
     *
     * A migration must never depend on application code that is free to
     * evolve out from under it - the general lesson, not just this one
     * instance. This is now pure query-builder SQL, frozen to exactly what
     * this migration meant on the day it was written: `targets` had no
     * generation concept at all yet, so every row is in scope, the same as
     * `resequenceLevels()`'s own `whereNull('generation_id')` branch was
     * before that column existed. Renumbering going forward belongs to
     * TargetGeneration::startNew() (every generation it creates gets its own
     * level per its own rows), not to this migration or to the model method
     * it used to call.
     */
    public function up(): void
    {
        $rank = 1;

        foreach (DB::table('targets')->orderBy('diamonds')->orderBy('id')->get(['id', 'level']) as $target) {
            if ((int) $target->level !== $rank) {
                DB::table('targets')->where('id', $target->id)->update(['level' => $rank]);
            }
            $rank++;
        }
    }

    public function down(): void
    {
        // irreversible — the correct order is derived from diamonds, not stored history
    }
};
