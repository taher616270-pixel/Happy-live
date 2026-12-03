<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Room Settings page shows an input for max_room_admin (default 4) that was never stored, so the value lived only as a fallback in
 * code. Seeding it makes the shown value the stored one. Insert only when missing: a value already saved is never touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('configs') || DB::table('configs')->where('name', 'max_room_admin')->exists()) {
            return;
        }
        DB::table('configs')->insert([
            'name'       => 'max_room_admin',
            'value'      => '4',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Left in place: real config once seeded.
    }
};
