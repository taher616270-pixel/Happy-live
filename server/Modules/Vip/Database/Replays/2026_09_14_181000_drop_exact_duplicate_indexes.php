<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Index audit 2026-09-14, re-measured against information_schema on a reference install
 * schema (404 tables, 1063 BTREE indexes). Two classes came out of it:
 *
 *   7  exact duplicates - a surviving index holds the SAME column list, in the
 *      same order, with the same prefix lengths. Dropped here.
 *   42 prefix-redundant indexes - covered by a wider index that merely starts
 *      with their columns. NOT touched. 2026_09_04_160000 already made that
 *      mistake and 2026_09_05_250000 had to put thirteen of them back: an index
 *      whose reads we did not happen to sample is not the same thing as an
 *      index nothing can use. They are listed in the audit report, not here.
 *
 * Each pair below, with the survivor that makes it redundant:
 *   achievement_levels          idx_achievement_levels_id           = PRIMARY (id)
 *   daily_gift_counts           daily_gift_counts_user_id_index     = uq_daily_gift_counts_user (UNIQUE)
 *   fair_luck_wallet_histories  idx_flwh_wallet_created             = flwh_wallet_type_created_at_index
 *   fair_luck_wallets           fair_luck_wallets_wallet_type_index = fair_luck_wallets_wallet_type_unique (UNIQUE)
 *   room_administrators         idx_room_user                       = unique_room_admin (UNIQUE)
 *   user_history_rewards        uniq_user_rewards_v2                = uniq_user_rewards (both UNIQUE)
 *   users_vips                  idx_uv_user_id                      = idx_users_vips_user_id
 *
 * user_history_rewards is the one worth spelling out: the RoleRewards module
 * added uniq_user_rewards_v2 as a rename-free stand-in, then a second migration
 * rebuilt uniq_user_rewards over the identical six columns and left both in
 * place. The constraint is still enforced by uniq_user_rewards after the drop.
 * That module's own down() can rebuild uniq_user_rewards over FIVE columns
 * though, so a name check alone would not be safe here - hence the column
 * comparison below.
 *
 * Foreign keys cannot break on these drops, and the reason is the guard rather
 * than luck: InnoDB refuses a DROP INDEX with error 1553 only when no other
 * index can take the constraint over, and the guard will not drop anything
 * unless an index with the identical column list is still there to take it.
 * Three of these tables do carry a foreign key on the dropped index's leading
 * column (daily_gift_counts.user_id, room_administrators.room_id/user_id,
 * user_history_rewards.user_id), and the sole parent-side reference in the set
 * (user_achievement_levels -> achievement_levels.id) is served by PRIMARY.
 *
 * The guard re-reads the live schema before every drop and demands all three:
 * the survivor exists, its column list is byte-identical to the one being
 * dropped, and it is not weaker (a UNIQUE index is never replaced by a
 * non-unique one). A client whose schema drifted simply keeps its index.
 */
return new class extends Migration
{
    /** table => [duplicate to drop => surviving index that covers it] */
    private const DROPS = [
        'achievement_levels' => [
            'idx_achievement_levels_id' => 'PRIMARY',
        ],
        'daily_gift_counts' => [
            'daily_gift_counts_user_id_index' => 'uq_daily_gift_counts_user',
        ],
        'fair_luck_wallet_histories' => [
            'idx_flwh_wallet_created' => 'flwh_wallet_type_created_at_index',
        ],
        'fair_luck_wallets' => [
            'fair_luck_wallets_wallet_type_index' => 'fair_luck_wallets_wallet_type_unique',
        ],
        'room_administrators' => [
            'idx_room_user' => 'unique_room_admin',
        ],
        'user_history_rewards' => [
            'uniq_user_rewards_v2' => 'uniq_user_rewards',
        ],
        'users_vips' => [
            'idx_uv_user_id' => 'idx_users_vips_user_id',
        ],
    ];

    public function up(): void
    {
        foreach (self::DROPS as $table => $pairs) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            foreach ($pairs as $duplicate => $survivor) {
                if (!$this->isCoveredBy($table, $duplicate, $survivor)) {
                    continue;
                }

                DB::statement('ALTER TABLE `' . $table . '` DROP INDEX `' . $duplicate . '`');
            }
        }
    }

    public function down(): void
    {
        // Intentionally a no-op. Every index dropped above was proven at run
        // time to have an identical twin still on the table, so recreating it
        // would buy back nothing but the write cost of maintaining it twice.
    }

    /**
     * True only when $survivor is present, indexes exactly the same columns and
     * prefix lengths as $duplicate, and is at least as strong a constraint.
     */
    private function isCoveredBy(string $table, string $duplicate, string $survivor): bool
    {
        $duplicateIndex = $this->readIndex($table, $duplicate);
        $survivorIndex  = $this->readIndex($table, $survivor);

        if ($duplicateIndex === null || $survivorIndex === null) {
            return false;
        }

        if ($duplicateIndex['columns'] !== $survivorIndex['columns']) {
            return false;
        }

        return $survivorIndex['unique'] || !$duplicateIndex['unique'];
    }

    /** @return array{columns: list<string>, unique: bool}|null */
    private function readIndex(string $table, string $indexName): ?array
    {
        $parts = DB::select(
            'SELECT COLUMN_NAME AS column_name, SUB_PART AS sub_part, NON_UNIQUE AS non_unique '
                . 'FROM information_schema.STATISTICS '
                . 'WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_NAME = ? '
                . 'ORDER BY SEQ_IN_INDEX',
            [DB::getDatabaseName(), $table, $indexName]
        );

        if ($parts === []) {
            return null;
        }

        $columns = [];
        foreach ($parts as $part) {
            // A NULL column name means a functional/expression key part, which
            // information_schema cannot describe well enough to compare.
            if ($part->column_name === null) {
                return null;
            }

            $columns[] = $part->column_name . ($part->sub_part === null ? '' : '(' . $part->sub_part . ')');
        }

        return ['columns' => $columns, 'unique' => (int) $parts[0]->non_unique === 0];
    }
};
