<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 2025_06_30_105805 (the base) adds app_profit_coins to coin_game_users only when the table already exists. A server that
 * installs the games feature after that migration ran has no such column, and the aggregate views of the feature read it.
 * The column is added here, right after that migration's slot and before anything that reads it, only when it is missing:
 * a server that has it is never touched.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('coin_game_users') && ! Schema::hasColumn('coin_game_users', 'app_profit_coins')) {
            Schema::table('coin_game_users', function (Blueprint $table) {
                $table->bigInteger('app_profit_coins')->default(0);
            });
        }
    }

    public function down(): void
    {
        // nothing to undo: the column is the base migration's too
    }
};
