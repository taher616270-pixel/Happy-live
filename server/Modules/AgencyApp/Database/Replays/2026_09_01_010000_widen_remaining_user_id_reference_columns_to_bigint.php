<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Follow-up to 2026_08_31_220000_widen_user_id_reference_columns_to_bigint.php,
 * which fixed the same users.id (bigint unsigned) vs INT mismatch for
 * charges/gift_logs and explicitly deferred the rest of the schema
 * ("~50 other user-id-referencing INT columns ... out of this migration's
 * scope"). This migration widens that remaining set.
 *
 * Columns were found by querying information_schema.COLUMNS for
 * DATA_TYPE='int' and manually reviewing every hit whose name suggested a
 * user reference against its model relation / migration comment / call
 * sites -- not by name pattern alone. Columns that looked like a user
 * reference but resolve to a different table were left untouched, e.g.:
 *   - *_admin_id, admin_user_id, dash_user_id, area_manager_id -> Admin
 *     (admin_users), confirmed via Pack::admin()/UserVip::admin() and
 *     Region::manager_id.
 *   - winner_rankings.winner_id, winner_rewards.winner_id,
 *     cp_winner_rewards.winner_id, reward_winner_pks.pk_winner_id -> the
 *     winners/pk_winners table's own auto-increment id, not users.id
 *     (confirmed via Winner::rewards()'s belongsToMany pivot).
 *   - agencies.agency_manger_id / agency_dash_manger_id -> left alone: the
 *     codebase has competing relations (Agency/User treat it as users.id,
 *     Admin/PreviewAdmin treat it as admin_users.id) and Admin::agencies()
 *     is explicitly commented "agency_manger_id is unpopulated today" --
 *     genuinely ambiguous/dead, reported separately rather than guessed at.
 *
 * Two columns keep a non-NULL DEFAULT today (official_messages.user_id,
 * users.now_room_uid both default 0) and restate it explicitly, since
 * Blueprint::change() drops an implicit default that is not repeated.
 *
 * images.user_id and rooms.uid are SIGNED int today (everything else here
 * is already UNSIGNED int) and flip to unsigned bigint, same treatment as
 * gift_logs.roomowner_id in the prior migration.
 *
 * No foreign keys exist on any of these columns (verified against
 * information_schema.KEY_COLUMN_USAGE), so there is nothing to drop/restore
 * around the ALTER.
 *
 * MAINTENANCE WINDOW: widening INT to BIGINT is a full table rebuild on
 * MySQL/MariaDB (MODIFY COLUMN is not online DDL here), so every table here
 * blocks writes for the duration of its own ALTER. The per-user-action event
 * logs are the ones that could grow large enough to matter: time_logs,
 * play_num_logs, profile_visitors, search_histories, store_logs, off_reads,
 * pack_logs.
 *
 * Measured on all installed server databases and a reference install before this shipped:
 * the largest of these tables held 77 rows and the whole set was under one
 * megabyte, so no window was needed. That will not stay true forever --
 * re-check information_schema.TABLES.TABLE_ROWS on the target database
 * before running this against an installation with real traffic.
 *
 * Idempotent: each column is only altered if it is not already bigint.
 * down() only reverts a column to its original (int) type if no existing
 * value would overflow that narrower type; otherwise it skips that column
 * and logs a warning rather than truncating data.
 */
return new class extends Migration
{
    private const INT_UNSIGNED_MAX = 4294967295;

    private const INT_SIGNED_MAX = 2147483647;

    /**
     * table => [column => [nullable, unsigned?, down_max, default-to-restore-or-null]]
     */
    private const COLUMNS = [
        'additional_infos' => [
            'user_id' => ['nullable' => true, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
        ],
        'black_lists' => [
            'user_id' => ['nullable' => false, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
            'from_uid' => ['nullable' => false, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
        ],
        'families' => [
            'user_id' => ['nullable' => false, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
            'update_user_id' => ['nullable' => true, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
        ],
        'family_user' => [
            'user_id' => ['nullable' => false, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
            'ope_user_id' => ['nullable' => true, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
        ],
        'gm_orders' => [
            'user_id' => ['nullable' => true, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
            'master_id' => ['nullable' => true, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
            'f_user_id' => ['nullable' => true, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
        ],
        'home_carousels' => [
            'owner_id' => ['nullable' => true, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
        ],
        'images' => [
            'user_id' => ['nullable' => true, 'unsigned' => false, 'down_max' => self::INT_SIGNED_MAX, 'default' => null],
        ],
        'leaders' => [
            'uid' => ['nullable' => false, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
            'user_id' => ['nullable' => false, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
        ],
        'leave_agency_requests' => [
            'user_id' => ['nullable' => false, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
        ],
        'mics' => [
            'roomowner_id' => ['nullable' => true, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
            'user_id' => ['nullable' => true, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
        ],
        'monads' => [
            'uid' => ['nullable' => false, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
        ],
        'official_messages' => [
            'user_id' => ['nullable' => true, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => 0],
        ],
        'off_reads' => [
            'user_id' => ['nullable' => false, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
        ],
        'packs' => [
            'sender_id' => ['nullable' => true, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
            'user_id' => ['nullable' => true, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
        ],
        'pack_logs' => [
            'user_id' => ['nullable' => true, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
        ],
        'pk_winners' => [
            'user_id' => ['nullable' => false, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
        ],
        'play_num_logs' => [
            'uid' => ['nullable' => false, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
            'user_id' => ['nullable' => false, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
        ],
        'profile_visitors' => [
            'user_id' => ['nullable' => false, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
            'visitor_id' => ['nullable' => false, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
        ],
        'rooms' => [
            'uid' => ['nullable' => false, 'unsigned' => false, 'down_max' => self::INT_SIGNED_MAX, 'default' => null],
        ],
        'search_histories' => [
            'user_id' => ['nullable' => true, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
        ],
        'store_logs' => [
            'user_id' => ['nullable' => true, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
        ],
        'time_logs' => [
            'uid' => ['nullable' => false, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
            'user_id' => ['nullable' => false, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
        ],
        'unions' => [
            'check_uid' => ['nullable' => true, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
            'users_id' => ['nullable' => true, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
        ],
        'users' => [
            'now_room_uid' => ['nullable' => true, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => 0],
        ],
        'user_coupons' => [
            'user_id' => ['nullable' => false, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
        ],
        'user_target' => [
            'user_id' => ['nullable' => false, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
        ],
        'user_tasks' => [
            'user_id' => ['nullable' => true, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
        ],
        'user_unions' => [
            'user_id' => ['nullable' => false, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
        ],
        'weekly_cp_winners' => [
            'user_one_id' => ['nullable' => false, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
            'user_two_id' => ['nullable' => false, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
        ],
        'winners' => [
            'user_id' => ['nullable' => false, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
        ],
        'winner_level_intervals' => [
            'user_id' => ['nullable' => false, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX, 'default' => null],
        ],
    ];

    /**
     * Current SQL data type of a column, straight from information_schema.
     *
     * Not Schema::getColumnType(): that routes through Doctrine DBAL, which
     * introspects the whole table including its indexes and dies with
     * "Index::_addColumn(): Argument #1 ($column) must be of type string,
     * null given" on tables here whose indexes it cannot map. Blueprint's
     * ->change() takes the same route, which is why both are gone. Raw DDL
     * also skips the rebuild-through-Doctrine round trip entirely.
     */
    private function columnType(string $table, string $column): ?string
    {
        $row = DB::selectOne(
            'SELECT DATA_TYPE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        );

        return $row ? strtolower($row->DATA_TYPE) : null;
    }

    /** MODIFY COLUMN, restating every attribute — MySQL drops what is omitted. */
    private function modifyColumn(string $table, string $column, string $type, array $spec): void
    {
        DB::statement(sprintf(
            'ALTER TABLE `%s` MODIFY COLUMN `%s` %s %s%s',
            $table,
            $column,
            $type,
            $spec['nullable'] ? 'NULL' : 'NOT NULL',
            $spec['default'] !== null ? ' DEFAULT ' . (int) $spec['default'] : ''
        ));
    }

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            foreach ($columns as $column => $spec) {
                if (!Schema::hasColumn($table, $column)) {
                    continue;
                }

                if ($this->columnType($table, $column) === 'bigint') {
                    continue;
                }

                $this->modifyColumn($table, $column, 'BIGINT UNSIGNED', $spec);
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            foreach ($columns as $column => $spec) {
                if (!Schema::hasColumn($table, $column)) {
                    continue;
                }

                if ($this->columnType($table, $column) !== 'bigint') {
                    continue;
                }

                $max = DB::table($table)->max($column);
                if ($max !== null && $max > $spec['down_max']) {
                    Log::warning('widen_remaining_user_id_reference_columns_to_bigint: skipping down() for column, values exceed int range', [
                        'table' => $table,
                        'column' => $column,
                        'max_value' => $max,
                        'int_limit' => $spec['down_max'],
                    ]);
                    continue;
                }

                $this->modifyColumn(
                    $table,
                    $column,
                    $spec['unsigned'] ? 'INT UNSIGNED' : 'INT',
                    $spec
                );
            }
        }
    }
};
