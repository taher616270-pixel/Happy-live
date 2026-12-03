<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * user_accounts.is_change: nothing in the server, the panel or the app reads or writes it (the column came with the
 * first migration and never had a user). Dropped; when the table has rows their (id, is_change) go first to
 * user_accounts_is_change_backup_20261021. down() puts the column back and its values.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('user_accounts', 'is_change')) {
            return;
        }

        if (DB::table('user_accounts')->exists() && ! Schema::hasTable('user_accounts_is_change_backup_20261021')) {
            Schema::create('user_accounts_is_change_backup_20261021', function (Blueprint $table) {
                $table->unsignedBigInteger('id')->primary();
                $table->boolean('is_change');
            });
            DB::table('user_accounts_is_change_backup_20261021')->insertUsing(['id', 'is_change'], DB::table('user_accounts')->select('id', 'is_change'));
        }

        Schema::table('user_accounts', function (Blueprint $table) {
            $table->dropColumn('is_change');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('user_accounts', 'is_change')) {
            return;
        }

        Schema::table('user_accounts', function (Blueprint $table) {
            $table->boolean('is_change')->default(false);
        });

        if (Schema::hasTable('user_accounts_is_change_backup_20261021')) {
            foreach (DB::table('user_accounts_is_change_backup_20261021')->get() as $row) {
                DB::table('user_accounts')->where('id', $row->id)->update(['is_change' => $row->is_change]);
            }
        }
    }
};
