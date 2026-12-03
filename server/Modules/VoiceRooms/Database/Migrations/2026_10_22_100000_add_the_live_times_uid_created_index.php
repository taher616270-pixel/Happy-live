<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The mic-hours index of the voice rooms: live_times(uid, created_at) answers every room entry. It used to be made by the base's
 * add_missing_performance_indexes, guarded by hasTable; live_times is the rooms' table, so the rooms make it when they are installed.
 * Safe to run any number of times.
 */
return new class extends Migration {
    private const INDEX = 'idx_lt_uid_created';

    public function up(): void
    {
        if (! Schema::hasTable('live_times') || $this->has()) {
            return;
        }
        Schema::table('live_times', fn (Blueprint $table) => $table->index(['uid', 'created_at'], self::INDEX));
    }

    public function down(): void
    {
        if (Schema::hasTable('live_times') && $this->has()) {
            Schema::table('live_times', fn (Blueprint $table) => $table->dropIndex(self::INDEX));
        }
    }

    private function has(): bool
    {
        foreach (Schema::getIndexes('live_times') as $index) {
            if ($index['name'] === self::INDEX) {
                return true;
            }
        }

        return false;
    }
};
