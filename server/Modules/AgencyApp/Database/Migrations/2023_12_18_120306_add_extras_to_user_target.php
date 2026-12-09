<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

/**
 * Originally shipped with up()/down() fully commented out (a no-op), so a
 * fresh install never got `user_target.extras` and the immediately-following
 * 2024_02_22_120306_update_salaries.php (which runs ->change() on it) failed
 * with "Unknown column 'extras'". Restored here, guarded with hasColumn() so
 * this is a no-op on the demo and client databases, which already carry the
 * column (it was backfilled there by
 * 2026_08_19_200000_ensure_extras_column_on_user_target.php). Editing this
 * already-executed migration does not re-run it on databases where it's
 * already recorded as run — this only affects migrate-from-scratch.
 */
return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('user_target', 'extras')) {
            Schema::table('user_target', function (Blueprint $table) {
                $table->json('extras')->nullable()->after('user_obtain');
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('user_target', 'extras')) {
            Schema::table('user_target', function (Blueprint $table) {
                $table->dropColumn('extras');
            });
        }
    }
};
