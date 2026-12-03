<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Put all_user_logs back to the definition 2025_12_23_125115 declares.
 *
 * Laravel orders migrations by filename string, and 2025_12_7_093659 was written
 * without the zero in the day. "2025_12_7" sorts after "2025_12_23", so the file
 * that carried the November two-branch definition ran last on every install and
 * overwrote the December one. Measured 2026-09-06: the view had 13 columns on the
 * demo and on all four client databases, missing the wallet_logs branch and the
 * wallet_id / before_amount / after_amount / operation / related_id columns.
 *
 * SQL SECURITY INVOKER is load-bearing, not decoration. A bare CREATE OR REPLACE
 * VIEW stamps the view DEFINER = whoever ran the migration, binding it to a
 * database account. all_user_logs is the first object alphabetically, and
 * mysqldump walks objects alphabetically and stops at the first error, so a view
 * bound to an account the server does not have truncates the whole nightly backup
 * while still exiting successfully -- the 2026-08-30 definer incident, measured
 * again on 2026-09-07. 2026_09_07_000000 sweeps every view to INVOKER, but it runs
 * once: on any database where that sweep is already recorded, this file running
 * afterwards would stamp DEFINER straight back on. Guarded by
 * tests/Feature/Regression/NoViewIsBoundToADatabaseAccountTest.php.
 *
 * The offending file is deleted, which fixes new installs but cannot fix the five
 * that already recorded it as run - a migration only runs once. This one converges
 * them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_diamond_logs') || ! Schema::hasTable('user_coin_logs') || ! Schema::hasTable('wallet_logs')) {
            return;
        }

        DB::statement("
            CREATE OR REPLACE SQL SECURITY INVOKER VIEW all_user_logs AS

            SELECT
                CONCAT('D', id) AS id,
                user_id,
                amount,
                coin,
                diamond_before AS amount_before,
                type,
                sub_type,
                item_name,
                get_by_id,
                created_at,
                updated_at,
                'diamond' AS feature_type,
                NULL AS feature,
                NULL AS wallet_id,
                NULL AS before_amount,
                NULL AS after_amount,
                NULL AS operation,
                NULL AS related_id
            FROM user_diamond_logs

            UNION ALL

            SELECT
                CONCAT('C', id) AS id,
                user_id,
                amount,
                NULL AS coin,
                amount_before,
                type,
                sub_type,
                item_name,
                NULL AS get_by_id,
                created_at,
                updated_at,
                'coin' AS feature_type,
                feature_type AS feature,
                NULL AS wallet_id,
                NULL AS before_amount,
                NULL AS after_amount,
                NULL AS operation,
                NULL AS related_id
            FROM user_coin_logs

            UNION ALL

            SELECT
                CONCAT('W', id) AS id,
                user_id,
                amount,
                NULL AS coin,
                before_amount AS amount_before,
                type,
                operation AS sub_type,
                NULL AS item_name,
                NULL AS get_by_id,
                created_at,
                updated_at,
                'wallet' AS feature_type,
                NULL AS feature,
                wallet_id,
                before_amount,
                after_amount,
                operation,
                related_id
            FROM wallet_logs
        ");
    }

    /**
     * Deliberately empty. up() only brings the view level with what the migration
     * before it already declares, so on a database that is not drifted it changes
     * nothing and there is nothing to undo. Dropping the view here would delete an
     * object the earlier migration owns and will never recreate.
     */
    public function down(): void
    {
    }
};
