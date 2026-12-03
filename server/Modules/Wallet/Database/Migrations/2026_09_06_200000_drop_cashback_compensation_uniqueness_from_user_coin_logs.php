<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Drops the generated column and unique index added earlier the same day by
 * 2026_09_06_180000_add_cashback_compensation_uniqueness_to_user_coin_logs.
 *
 * That guard existed to stop the cashback-loss compensation feature paying a
 * user twice. The feature itself was removed by owner decision on 2026-09-06 —
 * controller, job, routes, buttons and the UserCoinLogType::COMPENSATION case —
 * so nothing writes type='compensation' any more and there is no second payment
 * left to prevent. What remains is a virtual column and a unique index carried
 * by every INSERT into user_coin_logs, which is the busiest money table in the
 * schema.
 *
 * The earlier migration file is deliberately left in place: it already ran on
 * the demo, so deleting it would make `migrations` disagree with the tree and
 * would not undo anything on the installs that took it. This is the paired
 * down-step, expressed forward.
 *
 * Measured on all five live schemas before writing this (read-only): 0 rows
 * type='compensation' on every one; the demo has the column and index, the four clients have neither.
 *
 * Only the demo ever took the 180000 migration, so on the four clients this is
 * a no-op by the hasColumn() check rather than by luck. Dropping a VIRTUAL
 * column stores nothing and moves no ledger row: the column was never
 * materialised, and the index over it holds one entry per compensation row —
 * zero everywhere.
 *
 * The order matters. MySQL refuses to drop a column an index still covers, so
 * the index goes first; and both steps are guarded, because this runs on the
 * next deploy of each client whatever state that client's schema is in.
 */
return new class extends Migration
{
    private const COLUMN = 'cashback_loss_refund_user_id';
    private const INDEX = 'user_coin_logs_cashback_loss_refund_unique';

    public function up(): void
    {
        if (! Schema::hasTable('user_coin_logs') || ! Schema::hasColumn('user_coin_logs', self::COLUMN)) {
            return;
        }

        $hasIndex = DB::selectOne(
            'SELECT COUNT(*) AS n FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
            ['user_coin_logs', self::INDEX]
        );

        if ((int) ($hasIndex->n ?? 0) > 0) {
            DB::statement('ALTER TABLE user_coin_logs DROP INDEX ' . self::INDEX);
        }

        DB::statement('ALTER TABLE user_coin_logs DROP COLUMN ' . self::COLUMN);
    }

    public function down(): void
    {
        if (! Schema::hasTable('user_coin_logs') || Schema::hasColumn('user_coin_logs', self::COLUMN)) {
            return;
        }

        DB::statement(
            'ALTER TABLE user_coin_logs ADD COLUMN ' . self::COLUMN . ' BIGINT UNSIGNED'
            . " GENERATED ALWAYS AS (CASE WHEN type = 'compensation' AND sub_type = 'cashback_loss_refund'"
            . ' THEN user_id END) VIRTUAL'
        );

        DB::statement(
            'ALTER TABLE user_coin_logs ADD UNIQUE INDEX ' . self::INDEX . ' (' . self::COLUMN . ')'
        );
    }
};
