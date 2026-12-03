<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Re-audit of 2026_09_04_160000_drop_redundant_secondary_indexes.
 *
 * That migration dropped 20 indexes. Only 7 of them were actually redundant.
 * The other 13 were dropped because the audit saw no SELECT usage for them,
 * which is a different claim: read-usage counters describe the queries we
 * happened to sample, not the queries a client runs (admin grids, exports,
 * month-end reports). An index that is merely unread is not a duplicate, so
 * it goes back.
 *
 * Redundant means one thing here: another surviving index has this index's
 * columns as a LEFT PREFIX, in the same order. That is the only case where
 * the optimiser can use the wider index in the narrower one's place.
 *
 * The 7 drops that survive this correction, and what covers each:
 *   user_official_messages
 *     idx_uom_message_user                            = idx_uom_msg_user (exact duplicate)
 *     idx_uom_official_message_id                     ⊂ idx_uom_msg_user
 *     idx_user_official_messages_official_message_id  ⊂ idx_uom_msg_user
 *     idx_uom_user_id                                 ⊂ idx_uom_user_created
 *     idx_user_official_messages_user_id              ⊂ idx_uom_user_created
 *     idx_user_official_messages_created_at           = idx_uom_created_at (exact duplicate)
 *   rooms
 *     rooms_room_status_type_pin_index                ⊂ rooms_room_status_type_pin_hour_hot_index
 *
 * Note the dependency: the (user_id) and (room_status,type,pin) drops are only
 * safe because idx_uom_user_created and rooms_room_status_type_pin_hour_hot_index
 * come back below. 160000 dropped the covering index and the covered one
 * together, which left user_official_messages with no index on user_id or
 * created_at at all.
 *
 * Nothing here touches PRIMARY, a UNIQUE constraint, or the sole index behind
 * a foreign key (rooms_top_user_id_index, gift_logs_moent_id_foreign) - those
 * were already correctly excluded by 160000.
 *
 * State-independent by design. A client that never ran 160000 still has these
 * indexes and every branch below no-ops; a client that ran it gets them back.
 * Both land on the same schema.
 */
return new class extends Migration
{
    /** table => [index name => columns it is rebuilt from] */
    private const RESTORE = [
        'user_official_messages' => [
            'idx_uom_created_at'   => ['created_at'],
            'idx_uom_user_created' => ['user_id', 'created_at'],
        ],
        'rooms' => [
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
        foreach (self::RESTORE as $table => $indexes) {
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

    public function down(): void
    {
        foreach (self::RESTORE as $table => $indexes) {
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
