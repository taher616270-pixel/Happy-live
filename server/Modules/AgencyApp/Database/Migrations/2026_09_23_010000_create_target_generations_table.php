<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The single source of "when did this version of the tier ladder start"
 * (voice-room/meow-live-backend#154, the `targets` half of the unification).
 *
 * `targets` is not one setting that gets superseded, the way
 * unit_target_policies is - it is N rows (one per tier) that have to be read
 * TOGETHER to answer "which tier does this diamond count fall into". Putting
 * effective_from directly on each `targets` row would store the same fact -
 * "this edit started at T" - once per tier instead of once per edit, and
 * copies drift: a bulk update that touches 9 of 10 rows in one edit leaves a
 * ladder with two different "start" times for what was meant to be one
 * version. This table holds that fact exactly once; every `targets` row of
 * one edit points at the same generation via `generation_id`
 * (2026_09_23_020000).
 *
 * created_by is on the GENERATION, not on every row of it, for the same
 * reason: who edited the ladder is one fact about one event, not N identical
 * facts about N rows.
 *
 * INSERT-ONLY, guarded by trigger alongside `targets` itself
 * (2026_09_23_030000) - a generation, once it may have priced a tier, is a
 * historical fact for the same reason a unit_target_policies version is.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('target_generations')) {
            return;
        }

        Schema::create('target_generations', function (Blueprint $table) {
            $table->bigIncrements('id');
            // When this ladder version starts pricing tiers. Never in the
            // past for a version written from the panel - see the model's
            // rejectionReason(), mirroring UnitTargetPolicy. The single
            // generation for a pre-existing install's rows (effective_from
            // 1970-01-01, a conventional sentinel) is the one deliberate
            // exception, and it is written by 2026_09_23_020000 itself -
            // corrected 2026-09-23: that value is deterministic and identical
            // on every install, so it is structural, not the kind of
            // per-client judgment call a migration must never make.
            $table->dateTime('effective_from');
            // admin_users.id (int unsigned) - nullable for a generation
            // written by a command (the one-time backfill) rather than a
            // panel save.
            $table->unsignedInteger('created_by')->nullable();
            $table->timestamps();

            // The engine's only read: the latest generation at or before an
            // instant. Descending so the lookup is a single index seek -
            // same shape as unit_target_policies' own index.
            $table->index(['effective_from', 'id'], 'idx_target_generations_effective');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('target_generations');
    }
};
