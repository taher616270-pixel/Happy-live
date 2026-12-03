<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Index audit 2026-09-04: 20 redundant secondary indexes across three tables,
 * verified against information_schema on the installed server databases.
 *
 * user_official_messages (table is empty on all installed servers): every index
 * below is either a literal duplicate of idx_uom_msg_user, or a prefix of it
 * — the only real reader always scopes by (official_message_id, user_id), so
 * idx_uom_msg_user is the sole index this table needs.
 *
 * rooms / gift_logs: each index below carries zero read usage in the audit —
 * either a literal duplicate, or a composite/prefix subsumed by a wider
 * surviving index.
 *
 * Deliberately NOT touched (verified live, not dead — they just don't show up
 * as SELECT usage):
 *  - gift_logs.uq_gift_logs_room_boom_uuid_receiver: UNIQUE constraint
 *    guarding against duplicate room-boom gift rows (i.e. against duplicated
 *    payouts); enforced on INSERT, which read-usage stats don't count.
 *  - rooms.rooms_top_user_id_index / gift_logs.gift_logs_moent_id_foreign:
 *    each is the only index on its foreign key column — dropping either
 *    fails with MySQL error 150 (FK requires a supporting index).
 *
 * Each drop only fires when the index actually exists on that client's
 * schema, so a database that already diverged (fresh clone, partial earlier
 * cleanup) never errors. down() rebuilds every index this migration actually
 * dropped, from the same column list it was created with.
 */
return new class extends Migration
{
    /** table => [index name to drop => column list to rebuild it from in down()] */
    private const DROPS = [
        'user_official_messages' => [
            'idx_uom_message_user'                           => ['official_message_id', 'user_id'],
            'idx_user_official_messages_user_id'             => ['user_id'],
            'idx_uom_user_id'                                => ['user_id'],
            'idx_user_official_messages_official_message_id' => ['official_message_id'],
            'idx_uom_official_message_id'                    => ['official_message_id'],
            'idx_user_official_messages_created_at'          => ['created_at'],
            'idx_uom_created_at'                             => ['created_at'],
            'idx_uom_user_created'                           => ['user_id', 'created_at'],
        ],
        'rooms' => [
            'rooms_room_status_type_pin_index'              => ['room_status', 'type', 'pin'],
            'rooms_room_status_type_pin_hour_hot_index'     => ['room_status', 'type', 'pin', 'hour_hot'],
            'rooms_room_status_top_room_pin_hour_hot_index' => ['room_status', 'top_room', 'pin', 'hour_hot'],
            'idx_rooms_status_type_top_hour'                => ['room_status', 'type', 'top_room', 'hour_hot'],
            'idx_pin_hot_session'                           => ['pin', 'hour_hot', 'session'],
            'rooms_session_index'                           => ['session'],
            'rooms_is_top_index'                            => ['is_top'],
            'rooms_room_type_index'                         => ['room_type'],
            'idx_rooms_level_id'                            => ['level_id'],
        ],
        'gift_logs' => [
            'gift_logs_app_profit_coins_index' => ['app_profit_coins'],
            'idx_gift_logs_receiver_family_id' => ['receiver_family_id'],
            'idx_gift_logs_sender_family_id'   => ['sender_family_id'],
        ],
    ];

    public function up(): void
    {
        foreach (self::DROPS as $table => $indexes) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            foreach (array_keys($indexes) as $indexName) {
                if (!$this->hasIndex($table, $indexName)) {
                    continue;
                }

                Schema::table($table, fn ($blueprint) => $blueprint->dropIndex($indexName));
            }
        }
    }

    public function down(): void
    {
        foreach (self::DROPS as $table => $indexes) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            foreach ($indexes as $indexName => $columns) {
                if ($this->hasIndex($table, $indexName) || !$this->hasColumns($table, $columns)) {
                    continue;
                }

                Schema::table($table, fn ($blueprint) => $blueprint->index($columns, $indexName));
            }
        }
    }

    private function hasIndex(string $table, string $indexName): bool
    {
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return Schema::hasIndex($table, $indexName);
        }

        return count(DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$indexName])) > 0;
    }

    private function hasColumns(string $table, array $columns): bool
    {
        foreach ($columns as $column) {
            if (!Schema::hasColumn($table, $column)) {
                return false;
            }
        }

        return true;
    }
};
