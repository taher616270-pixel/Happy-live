<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // the view spans three ledgers (coins, diamonds, dollars), each a feature's table: it is built only where all three exist
        if (! \Illuminate\Support\Facades\Schema::hasTable('user_diamond_logs') || ! \Illuminate\Support\Facades\Schema::hasTable('user_coin_logs') || ! \Illuminate\Support\Facades\Schema::hasTable('wallet_logs')) {
            return;
        }

        // migrate:fresh drops tables and leaves views standing, so on a re-install
        // this view is still here when the migration runs again. Plain CREATE VIEW
        // failed that with "Table 'all_user_logs' already exists" - a message that
        // names a table for an object that is not one.
        DB::statement("
            CREATE OR REPLACE VIEW all_user_logs AS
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
                 null AS feature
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
                feature_type AS feature
            FROM user_coin_logs;
        ");
    }

    public function down(): void
    {
        DB::statement("DROP VIEW IF EXISTS all_user_logs");
    }
};
