<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Splits the monthly diamond counter per agency so switching agencies never
 * erases a host's progress (root-cause fix for the 739,000 -> 5,000 reset bug).
 *
 * Old key: (user_id, month, year) — a single row shared by whichever agency the
 * host currently belongs to, wiped to 0 on every agency change.
 * New key: (user_id, agency_id, month, year) — one row per agency the host
 * earned diamonds in that month; the personal (cross-agency) total is now a
 * SUM over these rows (see User::getMonthlyDiamondReceived()).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('monthly_diamond_receives', 'agency_id')) {
            Schema::table('monthly_diamond_receives', function (Blueprint $table) {
                $table->unsignedBigInteger('agency_id')->default(0)->after('user_id');
            });
        }

        if (!$this->indexExists('monthly_diamond_receives', 'idx_mdr_agency_id')) {
            Schema::table('monthly_diamond_receives', function (Blueprint $table) {
                $table->index('agency_id', 'idx_mdr_agency_id');
            });
        }

        // Backfill: the counter has always been reset to 0 on every agency change
        // (bug being fixed here), so whatever value survives today necessarily
        // belongs to the user's CURRENT agency. Guarded by agency_id = 0 so this
        // is idempotent and never overwrites rows already tagged by a re-run.
        // (a server without agencies has no users.agency_id: no row to tag)
        if (Schema::hasColumn('users', 'agency_id')) {
            DB::statement('
                UPDATE monthly_diamond_receives mdr
                INNER JOIN users u ON u.id = mdr.user_id
                SET mdr.agency_id = u.agency_id
                WHERE mdr.agency_id = 0 AND u.agency_id != 0
            ');
        }

        if ($this->indexExists('monthly_diamond_receives', 'idx_user_month_year')) {
            Schema::table('monthly_diamond_receives', function (Blueprint $table) {
                $table->dropUnique('idx_user_month_year');
            });
        }

        if (!$this->indexExists('monthly_diamond_receives', 'idx_user_agency_month_year')) {
            Schema::table('monthly_diamond_receives', function (Blueprint $table) {
                $table->unique(['user_id', 'agency_id', 'month', 'year'], 'idx_user_agency_month_year');
            });
        }
    }

    public function down(): void
    {
        if ($this->indexExists('monthly_diamond_receives', 'idx_user_agency_month_year')) {
            Schema::table('monthly_diamond_receives', function (Blueprint $table) {
                $table->dropUnique('idx_user_agency_month_year');
            });
        }

        if (!$this->indexExists('monthly_diamond_receives', 'idx_user_month_year')) {
            try {
                Schema::table('monthly_diamond_receives', function (Blueprint $table) {
                    $table->unique(['user_id', 'month', 'year'], 'idx_user_month_year');
                });
            } catch (\Exception $e) {
                // Rows split across agencies for the same user/month/year would
                // violate the old single-agency unique key; leave it off rather
                // than fail the rollback.
            }
        }

        if (Schema::hasColumn('monthly_diamond_receives', 'agency_id')) {
            if ($this->indexExists('monthly_diamond_receives', 'idx_mdr_agency_id')) {
                Schema::table('monthly_diamond_receives', function (Blueprint $table) {
                    $table->dropIndex('idx_mdr_agency_id');
                });
            }
            Schema::table('monthly_diamond_receives', function (Blueprint $table) {
                $table->dropColumn('agency_id');
            });
        }
    }

    private function indexExists(string $table, string $indexName): bool
    {
        $indexes = DB::select("SHOW INDEX FROM {$table} WHERE Key_name = ?", [$indexName]);
        return !empty($indexes);
    }
};
