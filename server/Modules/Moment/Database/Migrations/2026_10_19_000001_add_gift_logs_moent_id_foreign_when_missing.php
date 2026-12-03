<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 2023_08_26_141645_add_moment_id_to_gifts_log now leaves the foreign key out when the moment table is not there (a server
 * installed without this feature). When the feature is installed on such a server, the key goes on here. A server that already
 * has the key (every server that ran the original) is left untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('gift_logs') || ! Schema::hasTable('moment') || ! Schema::hasColumn('gift_logs', 'moent_id')) {
            return;
        }

        $has = DB::selectOne(
            'select 1 as present from information_schema.key_column_usage where table_schema = database() and table_name = ? and column_name = ? and referenced_table_name = ? limit 1',
            ['gift_logs', 'moent_id', 'moment'],
        );
        if ($has !== null) {
            return;
        }

        Schema::table('gift_logs', function (Blueprint $table) {
            $table->foreign('moent_id')->references('id')->on('moment')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        // the key belongs to the original migration; nothing to undo here
    }
};
