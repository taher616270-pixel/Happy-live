<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The price of the special message used to be stored under the name `special_bar_coin`. The row keeps its value and takes the new
 * name (nothing is created or lost); a server that never set the price has no row and the default (50) applies.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('configs') || DB::table('configs')->where('name', 'special_message_coin')->exists()) {
            return;
        }
        DB::table('configs')->where('name', 'special_bar_coin')->update(['name' => 'special_message_coin']);
        \Illuminate\Support\Facades\Cache::forget('all_configs');
    }

    public function down(): void
    {
        // the name is the new one from now on
    }
};
