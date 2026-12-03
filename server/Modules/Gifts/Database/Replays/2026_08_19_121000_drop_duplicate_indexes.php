<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Perf audit 2026-08-19: literal duplicate secondary indexes (same column list
 * as a surviving index, or a strict prefix of it — InnoDB secondary indexes
 * implicitly append the PK, so (col) duplicates (col, id) too, and any index
 * beginning with the PK column is useless). Every name below was verified
 * against information_schema on a reference install DB before this migration was written.
 *
 * Each drop only fires when BOTH the duplicate and its designated survivor
 * exist, so a schema that already diverged (fresh client clone, partial
 * earlier cleanup) is never left without coverage.
 */
return new class extends Migration
{
    /** table => [duplicate to drop => surviving index that covers it] */
    private const DROPS = [
        'user_diamond_logs' => [
            'idx_user_diamond_logs_created_at' => 'idx_udl_created_at',        // created_at = created_at
            'idx_user_diamond_logs_type'       => 'idx_udl_type',              // type = type
            'idx_udl_user_id'                  => 'idx_udl_user_created',      // user_id ⊂ (user_id, created_at)
            'idx_user_diamond_logs_user_id'    => 'idx_udl_user_created',      // user_id ⊂ (user_id, created_at)
        ],
        'users' => [
            'idx_agency_id'                      => 'idx_users_agency_id',     // agency_id = agency_id
            'idx_user_location'                  => 'idx_users_lat_long',      // (lat, long) = (lat, long)
            'users_id_deleted_at_index'          => 'idx_users_deleted_at',    // leads with PK — dead weight
        ],
        'rooms' => [
            'rooms_uid_index' => 'idx_rooms_uid', // uid = uid
            'rooms_id_index'  => 'PRIMARY',       // id = PK
        ],
        'official_messages' => [
            'idx_om_user_type_date'         => 'idx_om_user_type_created', // (user_id, type, created_at) exact dup
            'idx_official_messages_user_id' => 'idx_om_user_type_created', // user_id ⊂ prefix
        ],
        'live_times' => [
            'idx_lt_user_id'           => 'idx_live_times_user_id',  // user_id = user_id
            'idx_live_times_uid'       => 'idx_live_times_uid_start', // uid ⊂ (uid, start_time, hours)
            'idx_lt_uid_start'         => 'idx_live_times_uid_start', // (uid, start_time) ⊂ (uid, start_time, hours)
            'idx_live_times_created_at' => 'idx_live_times_created_uid', // created_at ⊂ (created_at, uid)
        ],
        'bd_agency_host_sallaries' => [
            'idx_agency_id'    => 'idx_bahs_agency_id',      // agency_id = agency_id
            'idx_agency_month' => 'idx_bahs_agency_created', // (agency_id, created_at) exact dup
            'idx_user_id'      => 'idx_bahs_user_id',        // user_id = user_id
        ],
        'chat_messages' => [
            'idx_chat_update' => 'idx_room_user_status', // (chat_room_id, user_id, status) exact dup
            'idx_msg_room_id' => 'idx_room_created',     // (chat_room_id, id): PK-appended dup of any chat_room_id-led index
        ],
        'coin_game_users_archive' => [
            'idx_cgua_user_created' => 'cgu_archive_user_created_index', // (user_id, created_at) exact dup
        ],
        'admin_operation_log' => [
            'idx_aol_user_id' => 'admin_operation_log_user_id_index', // (user_id, id): PK-appended dup of (user_id)
        ],
        'gift_logs' => [
            'gift_logs_agency_id_index' => 'idx_gift_logs_agency_ranking', // agency_id ⊂ (agency_id, created_at, giftPrice)
        ],
        'search_histories' => [
            'idx_search_histories_user_id' => 'idx_sh_user_id', // user_id ⊂ (user_id, created_at)
        ],
        'profile_visitors' => [
            'idx_profile_visitors_visitor_id' => 'idx_profile_visitors_lookup', // visitor_id ⊂ (visitor_id, user_id, ...)
        ],
        'follows' => [
            'idx_follows_user_id'          => 'idx_follows_user_followed',      // user_id ⊂ (user_id, followed_user_id)
            'idx_follows_followed_user_id' => 'idx_follows_followed_user_status', // followed_user_id ⊂ prefix
        ],
        'charges' => [
            'idx_charges_charger_id' => 'idx_charges_charger_created', // charger_id ⊂ (charger_id, created_at)
        ],
    ];

    public function up(): void
    {
        foreach (self::DROPS as $table => $pairs) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            foreach ($pairs as $duplicate => $survivor) {
                if (!$this->hasIndex($table, $duplicate) || !$this->hasIndex($table, $survivor)) {
                    continue;
                }

                Schema::table($table, fn ($blueprint) => $blueprint->dropIndex($duplicate));
            }
        }
    }

    public function down(): void
    {
        // Intentionally a no-op: the dropped indexes were literal duplicates of
        // surviving ones; recreating them would only restore the write overhead.
    }

    private function hasIndex(string $table, string $indexName): bool
    {
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return Schema::hasIndex($table, $indexName);
        }

        return count(DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$indexName])) > 0;
    }
};