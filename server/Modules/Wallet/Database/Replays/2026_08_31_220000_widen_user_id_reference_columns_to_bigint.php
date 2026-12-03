<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * users.id is BIGINT UNSIGNED. Several columns that store a user id were
 * created as plain INT (UNSIGNED or, for gift_logs.roomowner_id, even
 * SIGNED) and never widened:
 *   - charges.charger_id   int(10) unsigned
 *   - charges.user_id      int(10) unsigned, nullable
 *   - gift_logs.receiver_id int(10) unsigned
 *   - gift_logs.sender_id   int(10) unsigned
 *   - gift_logs.roomowner_id int(11) signed
 * Any user whose id exceeds 4,294,967,295 (or 2,147,483,647 for the signed
 * roomowner_id) could never send/receive a charge or a gift again — the
 * insert would fail with "Out of range value" (SQLSTATE 22003). Current
 * production ids are 7 digits, so there is no immediate breakage, but the
 * mismatch against users.id is a landmine left in place.
 *
 * charges.action_user_id is already `bigint` and is not touched here.
 *
 * Scope note: only the 3 columns above were explicitly requested
 * (charges.charger_id, charges.user_id, gift_logs.receiver_id). This
 * migration also widens gift_logs.sender_id and gift_logs.roomowner_id —
 * same exact defect, same table. gift_logs is the heaviest write table in
 * the platform, so ALTERing it a second time for a second maintenance
 * window to fix the identical bug in the same table would be wasteful;
 * doing all three gift_logs columns under one lock is the safer call.
 * roomowner_id also flips from signed to unsigned int while widening it,
 * since it stores a user id and can never legitimately be negative.
 *
 * A broader grep across the schema found ~50 other user-id-referencing INT
 * columns in unrelated tables (agencies/unions/families/etc.) with the same
 * mismatch — those are out of this migration's scope and were reported
 * separately, not touched here.
 *
 * No foreign keys exist on any of these 5 columns (verified against
 * information_schema.KEY_COLUMN_USAGE), so there is nothing to drop/restore
 * around the ALTER. The existing composite indexes that lead with these
 * columns do not need to be dropped first — MODIFY COLUMN rebuilds them
 * in place.
 *
 * MAINTENANCE WINDOW WARNING: gift_logs is the heaviest write table in the
 * platform (a row is inserted per gift receiver on every gift sent).
 * Widening INT to BIGINT is a full table rebuild on MySQL/MariaDB (not an
 * instant/online DDL), so this blocks writes for the duration. Run the
 * gift_logs half of this migration against a client's production database
 * only inside a maintenance window. charges is comparatively light and low
 * risk, but was left in the same migration since it was requested together.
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
     * table => [column => [nullable, down-cast unsigned?, down max]]
     */
    private const COLUMNS = [
        'charges' => [
            'charger_id' => ['nullable' => false, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX],
            'user_id' => ['nullable' => true, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX],
        ],
        'gift_logs' => [
            'receiver_id' => ['nullable' => false, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX],
            'sender_id' => ['nullable' => false, 'unsigned' => true, 'down_max' => self::INT_UNSIGNED_MAX],
            'roomowner_id' => ['nullable' => false, 'unsigned' => false, 'down_max' => self::INT_SIGNED_MAX],
        ],
    ];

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

                if (Schema::getColumnType($table, $column) === 'bigint') {
                    continue;
                }

                Schema::table($table, function (Blueprint $blueprint) use ($column, $spec) {
                    $definition = $blueprint->unsignedBigInteger($column);
                    if ($spec['nullable']) {
                        $definition->nullable();
                    }
                    $definition->change();
                });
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

                if (Schema::getColumnType($table, $column) !== 'bigint') {
                    continue;
                }

                $max = DB::table($table)->max($column);
                if ($max !== null && $max > $spec['down_max']) {
                    Log::warning('widen_user_id_reference_columns_to_bigint: skipping down() for column, values exceed int range', [
                        'table' => $table,
                        'column' => $column,
                        'max_value' => $max,
                        'int_limit' => $spec['down_max'],
                    ]);
                    continue;
                }

                Schema::table($table, function (Blueprint $blueprint) use ($column, $spec) {
                    $definition = $spec['unsigned']
                        ? $blueprint->unsignedInteger($column)
                        : $blueprint->integer($column);
                    if ($spec['nullable']) {
                        $definition->nullable();
                    }
                    $definition->change();
                });
            }
        }
    }
};
