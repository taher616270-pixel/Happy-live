<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 2026_11_05_100000 changed the slug of the winners-page permission but left its display name «Browse room level history», which the role
 * screen still showed. The name becomes «Browse level rewards history», only when the row still carries the old name (a name an admin chose
 * is not touched) and the new name is free (the column is unique). The id, the slug and every role stay as they are. Safe to run any number of times.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('admin_permissions')) {
            return;
        }
        $new = 'Browse level rewards history';
        if (DB::table('admin_permissions')->where('name', $new)->exists()) {
            return;
        }
        DB::table('admin_permissions')
            ->where('slug', 'browse-level-rewards-history')
            ->where('name', 'Browse room level history')
            ->update(['name' => $new, 'updated_at' => now()]);
    }

    public function down(): void
    {
        // a display name is not data to bring back
    }
};
