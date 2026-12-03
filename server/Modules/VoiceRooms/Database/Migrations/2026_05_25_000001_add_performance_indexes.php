<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Performance fix for slow queries identified on 2026-05-24
     * - Problem #5: rooms uid lookups
     * (the monthly_diamond_receives, family_user and gift_logs indexes it used to add belong to the wallet, families and gifts features)
     */
    public function up(): void
    {
        // P3: Countries hot rooms count optimization
        // Check if index exists first to avoid errors
        if (!$this->indexExists('rooms', 'idx_rooms_uid')) {
            Schema::table('rooms', function (Blueprint $table) {
                $table->index('uid', 'idx_rooms_uid');
            });
        }

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if ($this->indexExists('rooms', 'idx_rooms_uid')) {
            Schema::table('rooms', function (Blueprint $table) {
                $table->dropIndex('idx_rooms_uid');
            });
        }

    }

    /**
     * Check if an index exists on a table
     */
    private function indexExists(string $table, string $indexName): bool
    {
        if (! Schema::hasTable($table)) {
            return false;
        }
        $indexes = DB::select("SHOW INDEX FROM {$table} WHERE Key_name = ?", [$indexName]);
        return !empty($indexes);
    }
};
