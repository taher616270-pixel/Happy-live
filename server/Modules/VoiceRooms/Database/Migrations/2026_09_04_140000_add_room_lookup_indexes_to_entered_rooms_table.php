<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `entered_rooms` is read by room, but was only indexed by user.
 *
 * The single index on the table is (uid, entered_at), so the two lookups that
 * run on the room hot path had no index at all and fell back to a full table
 * scan (EXPLAIN: type=ALL, possible_keys=NULL, verified on all four client
 * databases):
 *
 *   - RoomCupHelper::updateRoomVisitors() — COUNT(DISTINCT uid) WHERE rid = ?
 *     AND entered_at BETWEEN ? AND ?. Dispatched on EVERY room entry.
 *   - MicrophoneController — WHERE ruid = ?, on every mic/mute action.
 *
 * The table grows as (users x rooms they have ever entered) and is never
 * pruned, so the scan cost grows without bound. Measured at 1M rows: the
 * visitor count went 165.6 ms -> 0.29 ms and the ruid lookup 153.9 ms ->
 * 0.24 ms, against an insert cost that stayed inside measurement noise
 * (~0.04 ms, worst observed 0.13 ms). Reads outnumber writes 69:1 here.
 *
 * (rid, entered_at, uid) is ordered so the visitor count is answered entirely
 * from the index — filter, range and COUNT(DISTINCT) all read index-only.
 *
 * (ruid) is deliberately NOT (ruid, uid): the ruid+uid pair lookup already
 * resolves through the existing (uid, entered_at) index and measured no gain
 * from the wider key, which would have cost ~9 bytes per row for nothing.
 *
 * No unique key on (uid, ruid, rid) even though the writer is an
 * updateOrCreate on exactly those columns and all four clients are currently
 * duplicate-free: a unique index changes write behaviour rather than read
 * speed, and would hard-fail the migration on any database that ever races a
 * duplicate in. That belongs in its own change, not in an index migration.
 */
return new class extends Migration
{
    private const VISITORS_INDEX = 'idx_entered_rooms_rid_entered_at_uid';
    private const OWNER_INDEX    = 'idx_entered_rooms_ruid';

    public function up(): void
    {
        if (!Schema::hasTable('entered_rooms')) {
            return;
        }

        $addVisitors = Schema::hasColumn('entered_rooms', 'rid')
            && Schema::hasColumn('entered_rooms', 'entered_at')
            && Schema::hasColumn('entered_rooms', 'uid')
            && !$this->indexExists(self::VISITORS_INDEX);

        $addOwner = Schema::hasColumn('entered_rooms', 'ruid')
            && !$this->indexExists(self::OWNER_INDEX);

        if (!$addVisitors && !$addOwner) {
            return;
        }

        Schema::table('entered_rooms', function (Blueprint $table) use ($addVisitors, $addOwner) {
            if ($addVisitors) {
                $table->index(['rid', 'entered_at', 'uid'], self::VISITORS_INDEX);
            }

            if ($addOwner) {
                $table->index('ruid', self::OWNER_INDEX);
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('entered_rooms')) {
            return;
        }

        $dropVisitors = $this->indexExists(self::VISITORS_INDEX);
        $dropOwner    = $this->indexExists(self::OWNER_INDEX);

        if (!$dropVisitors && !$dropOwner) {
            return;
        }

        Schema::table('entered_rooms', function (Blueprint $table) use ($dropVisitors, $dropOwner) {
            if ($dropVisitors) {
                $table->dropIndex(self::VISITORS_INDEX);
            }

            if ($dropOwner) {
                $table->dropIndex(self::OWNER_INDEX);
            }
        });
    }

    private function indexExists(string $index): bool
    {
        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', 'entered_rooms')
            ->where('index_name', $index)
            ->exists();
    }
};
