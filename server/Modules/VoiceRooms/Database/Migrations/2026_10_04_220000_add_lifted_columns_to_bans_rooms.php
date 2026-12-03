<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A room ban that an operator lifts stays as a row (who lifted it, when)
 * instead of being deleted. Readers keep asking "created_at + duration HOUR >
 * now()", so lifting also cuts duration to the hours served (as bans does).
 * Nullable columns, online ALTER.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bans_rooms')) {
            return;
        }

        if (! Schema::hasColumn('bans_rooms', 'lifted_at')) {
            DB::statement('ALTER TABLE bans_rooms ADD COLUMN lifted_at DATETIME NULL, ALGORITHM=INPLACE, LOCK=NONE');
        }
        if (! Schema::hasColumn('bans_rooms', 'lifted_by')) {
            DB::statement('ALTER TABLE bans_rooms ADD COLUMN lifted_by BIGINT UNSIGNED NULL, ALGORITHM=INPLACE, LOCK=NONE');
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('bans_rooms')) {
            return;
        }

        foreach (['lifted_by', 'lifted_at'] as $column) {
            if (Schema::hasColumn('bans_rooms', $column)) {
                Schema::table('bans_rooms', fn ($table) => $table->dropColumn($column));
            }
        }
    }
};
