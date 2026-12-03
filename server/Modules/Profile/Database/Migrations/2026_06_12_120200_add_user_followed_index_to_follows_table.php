<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * enter_room now answers "does the requesting user follow the host?" on the
 * hot entry path. The single-column idx_follows_user_id still scans all of a
 * heavy user's follow rows; this composite makes it an index point lookup.
 *
 * Bug fix note: idx_follows_user_followed is also created (guarded) by the
 * earlier 2026_05_17_120000_add_foreign_key_and_composite_indexes.php, so
 * this migration originally failed on a fresh install with "Duplicate key
 * name". Guarded with hasIndex() below. Editing this already-executed
 * migration does not re-run it on databases where it's already recorded as
 * applied.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('follows', function (Blueprint $table) {
            if (!$this->hasIndex('follows', 'idx_follows_user_followed')) {
                $table->index(['user_id', 'followed_user_id'], 'idx_follows_user_followed');
            }
        });
    }

    public function down(): void
    {
        Schema::table('follows', function (Blueprint $table) {
            if ($this->hasIndex('follows', 'idx_follows_user_followed')) {
                $table->dropIndex('idx_follows_user_followed');
            }
        });
    }

    private function hasIndex(string $table, string $indexName): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if ($index['name'] === $indexName) {
                return true;
            }
        }
        return false;
    }
};
