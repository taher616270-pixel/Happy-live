<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * voice-room/meow-live-backend#316: `daily_gift_counts.user_id` only ever had
 * a plain index, never a unique one. DailyGiftController::receive_daily_prize()
 * reads eligibility (DailyPrizeService::isNewDay()), grants the prize, THEN
 * writes DailyGiftCount::updateOrCreate(['user_id' => ...], [...]) - a
 * classic check-then-act race: two concurrent claims can both read
 * "eligible" before either writes, and updateOrCreate() itself can create
 * TWO rows for the same first-ever claim under a genuine race, since there
 * is nothing stopping it from finding "no row" twice.
 *
 * This is defense-in-depth (the actual fix locks the row inside a
 * transaction), matching 2026_09_29_150000's pattern for the identical
 * shape of gap: checked first, skipped (loudly) rather than failing the
 * deploy, if duplicate user_id rows already exist on a live database.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('daily_gift_counts')) {
            return;
        }

        $indexName = 'daily_gift_counts_user_id_unique';
        $exists = DB::select("SHOW INDEX FROM `daily_gift_counts` WHERE Key_name = ?", [$indexName]);
        if (count($exists) > 0) {
            return;
        }

        $duplicates = DB::table('daily_gift_counts')
            ->select('user_id')
            ->groupBy('user_id')
            ->havingRaw('COUNT(*) > 1')
            ->limit(1)
            ->get();

        if ($duplicates->isNotEmpty()) {
            Log::error(
                'Migration 2026_09_30_130000: daily_gift_counts already has duplicate '
                . 'user_id rows - the unique index was NOT added. This is voice-room/'
                . 'meow-live-backend#316\'s exact corruption; a reviewed data-fix '
                . 'script must resolve the duplicates before this migration can run again.'
            );

            return;
        }

        Schema::table('daily_gift_counts', function (Blueprint $table) use ($indexName) {
            $table->unique('user_id', $indexName);
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('daily_gift_counts')) {
            return;
        }

        $indexName = 'daily_gift_counts_user_id_unique';
        $exists = DB::select("SHOW INDEX FROM `daily_gift_counts` WHERE Key_name = ?", [$indexName]);
        if (count($exists) === 0) {
            return;
        }

        Schema::table('daily_gift_counts', fn (Blueprint $table) => $table->dropUnique($indexName));
    }
};
