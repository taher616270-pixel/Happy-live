<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * voice-room/meow-live-backend#44: agencies.is_frozen has no audit trail -
 * two write paths (AgencyController's grid inline-edit switch, for host
 * agencies; AppearChargerAgencyController's mirror, for shipping agencies -
 * both operate on the same `agencies` table) toggle it with no record of
 * who changed it or when, and no history of earlier toggles either.
 *
 * Additive only: a brand-new table, nothing existing is touched or backfilled
 * (there is nothing to backfill from - the history was never recorded).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('agency_freeze_histories')) {
            return;
        }

        Schema::create('agency_freeze_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('agency_id');
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->boolean('frozen');
            $table->string('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('agency_id');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('agency_freeze_histories')) {
            Schema::drop('agency_freeze_histories');
        }
    }
};
