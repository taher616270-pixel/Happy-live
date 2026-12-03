<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * identifier-bombs (§5): rooms.numid only had a plain index while the API
 * generated it with a bare rand(111111, 999999) — ~1100 rooms already give a
 * 50% birthday-collision chance in an 889K space. The stream webhook
 * (UtdStreamController::onRoomStarted) resolves the owner via
 * orWhere('numid', ...), so a duplicate numid attributes someone's broadcast
 * to the wrong owner.
 *
 * Pre-clean inside the migration: the OLDEST room keeps its numid (that's the
 * number its owner shares publicly); newer duplicates get a fresh unique
 * 7-digit numid (same range as RoomHelper::generateUniqueNumid) + a log line.
 * Then the plain index is replaced by a unique one.
 */
return new class extends Migration
{
    private const UNIQUE_INDEX = 'rooms_numid_unique';
    private const OLD_INDEX = 'rooms_numid_index';

    public function up(): void
    {
        $dupNumids = DB::table('rooms')
            ->select('numid')
            ->groupBy('numid')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('numid');

        foreach ($dupNumids as $numid) {
            $keepId = DB::table('rooms')->where('numid', $numid)->min('id');
            $reassigned = DB::table('rooms')
                ->where('numid', $numid)
                ->where('id', '!=', $keepId)
                ->pluck('id');

            foreach ($reassigned as $roomId) {
                do {
                    $fresh = (string) random_int(1000000, 9999999);
                } while (DB::table('rooms')->where('numid', $fresh)->exists());

                DB::table('rooms')->where('id', $roomId)->update(['numid' => $fresh]);
                Log::warning('[migration rooms numid unique] duplicate numid reassigned', [
                    'numid' => $numid,
                    'kept_room_id' => $keepId,
                    'room_id' => $roomId,
                    'new_numid' => $fresh,
                ]);
            }
        }

        if (!$this->indexExists(self::UNIQUE_INDEX)) {
            Schema::table('rooms', function ($table) {
                $table->unique('numid', self::UNIQUE_INDEX);
            });
        }

        if ($this->indexExists(self::OLD_INDEX)) {
            Schema::table('rooms', function ($table) {
                $table->dropIndex(self::OLD_INDEX);
            });
        }
    }

    public function down(): void
    {
        if (!$this->indexExists(self::OLD_INDEX)) {
            Schema::table('rooms', function ($table) {
                $table->index('numid', self::OLD_INDEX);
            });
        }

        if ($this->indexExists(self::UNIQUE_INDEX)) {
            Schema::table('rooms', function ($table) {
                $table->dropUnique(self::UNIQUE_INDEX);
            });
        }
    }

    private function indexExists(string $index): bool
    {
        $rows = DB::select(
            'SELECT 1 FROM information_schema.statistics '
                . 'WHERE table_schema = ? AND table_name = ? AND index_name = ? LIMIT 1',
            [DB::getDatabaseName(), 'rooms', $index]
        );

        return !empty($rows);
    }
};