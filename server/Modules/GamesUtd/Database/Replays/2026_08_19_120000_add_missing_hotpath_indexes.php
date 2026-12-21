<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Perf audit 2026-08-19: hot-path tables scanned without usable indexes.
 *
 * total_room_gifts gets a COMPOSITE (room_id, created_at), NOT a unique on
 * room_id: the table holds one row per room PER DAY by design
 * (RoomService::getOrCreateTotalRoomGift filters created_at >= todayStart and
 * creates a fresh row each day; RoomCup sums rows by created_at ranges). A
 * room_id unique would make every next-day row creation blow up. The known
 * orphan rows (referencing deleted rooms, all zero-valued) are cleaned here,
 * guarded against FK references and logged.
 */
return new class extends Migration
{
    /** table => [index name => columns] */
    private const INDEXES = [
        'wallet_logs' => [
            'idx_wallet_logs_user_created' => ['user_id', 'created_at'],
        ],
        'total_room_gifts' => [
            'idx_trg_room_created' => ['room_id', 'created_at'],
        ],
        'store_logs' => [
            'idx_store_logs_user_type_created' => ['user_id', 'get_type', 'created_at'],
        ],
        'history' => [
            'idx_history_user_id' => ['user_id'],
            'idx_history_agency_id' => ['agency_id'],
        ],
        'games' => [
            'idx_games_uid' => ['uid'],
            'idx_games_game_id' => ['game_id'],
        ],
        'live_session_viewers' => [
            'idx_lsv_user_id' => ['user_id'],
        ],
        'silver_histories' => [
            'idx_silver_histories_charger_id' => ['charger_id'],
        ],
        'user_target_coin' => [
            'idx_utc_user_id' => ['user_id'],
        ],
        'charge_king_winners' => [
            'idx_ckw_user_id' => ['user_id'],
        ],
        'pick_box_lists' => [
            'idx_pbl_box_user_id' => ['box_user_id'],
        ],
    ];

    public function up(): void
    {
        $this->cleanOrphanTotalRoomGifts();

        foreach (self::INDEXES as $table => $indexes) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            foreach ($indexes as $name => $columns) {
                if ($this->hasIndex($table, $name)) {
                    continue;
                }

                Schema::table($table, function ($blueprint) use ($columns, $name) {
                    $blueprint->index($columns, $name);
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            foreach (array_keys($indexes) as $name) {
                if ($this->hasIndex($table, $name)) {
                    Schema::table($table, fn ($blueprint) => $blueprint->dropIndex($name));
                }
            }
        }
    }

    /**
     * Rows pointing at rooms that no longer exist, all-zero and unreferenced
     * (room_booms / room_cup_rewards FK-check first, so a referenced row is
     * never touched even if a future data state produces one).
     */
    private function cleanOrphanTotalRoomGifts(): void
    {
        if (!Schema::hasTable('total_room_gifts') || !Schema::hasTable('rooms')) {
            return;
        }

        $query = DB::table('total_room_gifts as t')
            ->leftJoin('rooms as r', 'r.id', '=', 't.room_id')
            ->whereNull('r.id')
            ->where('t.current_total', 0);

        if (Schema::hasTable('room_booms')) {
            $query->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('room_booms')
                    ->whereColumn('room_booms.total_room_gift_id', 't.id');
            });
        }

        if (Schema::hasTable('room_cup_rewards')) {
            $query->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('room_cup_rewards')
                    ->whereColumn('room_cup_rewards.total_room_gift_id', 't.id');
            });
        }

        $orphans = $query->pluck('t.id');

        if ($orphans->isEmpty()) {
            return;
        }

        DB::table('total_room_gifts')->whereIn('id', $orphans->all())->delete();

        Log::info('Migration cleaned orphan total_room_gifts rows (deleted rooms, zero totals)', [
            'deleted_ids' => $orphans->all(),
            'count' => $orphans->count(),
        ]);
    }

    private function hasIndex(string $table, string $indexName): bool
    {
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return Schema::hasIndex($table, $indexName);
        }

        return count(DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$indexName])) > 0;
    }
};
