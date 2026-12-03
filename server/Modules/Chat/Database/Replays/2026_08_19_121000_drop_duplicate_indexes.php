<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DROPS = [
        'user_diamond_logs' => [
            'idx_user_diamond_logs_created_at' => 'idx_udl_created_at',
            'idx_user_diamond_logs_type'       => 'idx_udl_type',
            'idx_udl_user_id'                  => 'idx_udl_user_created',
            'idx_user_diamond_logs_user_id'    => 'idx_udl_user_created',
        ],
        'users' => [
            'idx_agency_id'                      => 'idx_users_agency_id',
            'idx_user_location'                  => 'idx_users_lat_long',
            'users_id_deleted_at_index'          => 'idx_users_deleted_at',
        ],
        'rooms' => [
            'rooms_uid_index' => 'idx_rooms_uid',
            'rooms_id_index'  => 'PRIMARY',
        ],
        'official_messages' => [
            'idx_om_user_type_date'         => 'idx_om_user_type_created',
            'idx_official_messages_user_id' => 'idx_om_user_type_created',
        ],
        'live_times' => [
            'idx_lt_user_id'           => 'idx_live_times_user_id',
            'idx_live_times_uid'       => 'idx_live_times_uid_start',
            'idx_lt_uid_start'         => 'idx_live_times_uid_start',
            'idx_live_times_created_at' => 'idx_live_times_created_uid',
        ],
        'bd_agency_host_sallaries' => [
            'idx_agency_id'    => 'idx_bahs_agency_id',
            'idx_agency_month' => 'idx_bahs_agency_created',
            'idx_user_id'      => 'idx_bahs_user_id',
        ],
        'chat_messages' => [
            'idx_chat_update' => 'idx_room_user_status',
            'idx_msg_room_id' => 'idx_room_created',
        ],
        'coin_game_users_archive' => [
            'idx_cgua_user_created' => 'cgu_archive_user_created_index',
        ],
        'admin_operation_log' => [
            'idx_aol_user_id' => 'admin_operation_log_user_id_index',
        ],
        'gift_logs' => [
            'gift_logs_agency_id_index' => 'idx_gift_logs_agency_ranking',
        ],
        'search_histories' => [
            'idx_search_histories_user_id' => 'idx_sh_user_id',
        ],
        'profile_visitors' => [
            'idx_profile_visitors_visitor_id' => 'idx_profile_visitors_lookup',
        ],
        'follows' => [
            'idx_follows_user_id'          => 'idx_follows_user_followed',
            'idx_follows_followed_user_id' => 'idx_follows_followed_user_status',
        ],
        'charges' => [
            'idx_charges_charger_id' => 'idx_charges_charger_created',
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
    }

    private function hasIndex(string $table, string $indexName): bool
    {
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return Schema::hasIndex($table, $indexName);
        }

        return count(DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$indexName])) > 0;
    }
};