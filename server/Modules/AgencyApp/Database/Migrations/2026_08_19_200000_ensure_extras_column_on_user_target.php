<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * HostEarningsService writes `extras` (moments/reels progress JSON) into
 * user_target, and the agency panel renders it. The migration that added the
 * column (Modules/FixedTarget/.../2023_12_18_120306_add_extras_to_user_target)
 * is fully commented out, so fresh installs never get it and every salary
 * upsert died in a silent catch. Guarded so environments that already carry
 * the column (added manually before 2024_02_22_120306_update_salaries) no-op.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('user_target', 'extras')) {
            Schema::table('user_target', function (Blueprint $table) {
                $table->json('extras')->nullable()->after('user_days');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('user_target', 'extras')) {
            Schema::table('user_target', function (Blueprint $table) {
                $table->dropColumn('extras');
            });
        }
    }
};
