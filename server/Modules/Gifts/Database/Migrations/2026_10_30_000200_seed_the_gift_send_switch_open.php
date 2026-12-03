<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sending a gift is refused while the kill switch close_open_gifts reads "stopped", and a switch nobody ever wrote reads "stopped" too
 * (the engine fails closed). A fresh install has never written it, so every gift would answer "stopped by admin" until somebody found
 * the Gift Settings page. Seed it "open" (0). Insert only when missing: a switch an admin already set, either way, is never touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings') || DB::table('settings')->where('key', 'close_open_gifts')->exists()) {
            return;
        }

        DB::table('settings')->insert([
            'key'        => 'close_open_gifts',
            'value'      => '0',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Left in place: a switch an admin may have set since.
    }
};
