<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The families page's covering index on family_user (family_id, status, user_type). The rooms feature's 2026_05_25_000001 added
 * it on every server that had both; a families feature installed after the rooms got none. Added here when missing; a no-op
 * wherever it is there.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('family_user')
            || DB::select('SHOW INDEX FROM `family_user` WHERE Key_name = ?', ['idx_fu_family_status_type']) !== []) {
            return;
        }

        Schema::table('family_user', function (Blueprint $table) {
            $table->index(['family_id', 'status', 'user_type'], 'idx_fu_family_status_type');
        });
    }

    /** Deliberately empty: the index may predate this migration (the rooms' 2026_05_25_000001), so it is not dropped here. */
    public function down(): void
    {
    }
};
