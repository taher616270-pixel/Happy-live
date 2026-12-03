<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The store's app switch is the app_features row 'mall'. The base seeder used to plant it open; the feature plants it itself. A server that
 * already sells (it has the row, or it has products) keeps the row exactly as it is, open or closed: the owner's switch is never touched. A
 * missing row is inserted open on such a server and CLOSED on an empty one, so feature:install on an empty server leaves the store off until
 * the owner opens it (feature:open mall).
 */
return new class extends Migration {
    public function up(): void
    {
        if (DB::table('app_features')->where('slug', 'mall')->exists()) {
            return;
        }

        DB::table('app_features')->insertOrIgnore([
            'name' => 'Mall Feature',
            'name_ar' => 'ميزة المتجر',
            'slug' => 'mall',
            'status' => DB::table('wares')->exists() ? 1 : 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // nothing to undo: the row is the owner's switch from now on
    }
};
