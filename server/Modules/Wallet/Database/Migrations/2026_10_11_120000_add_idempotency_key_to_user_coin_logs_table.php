<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * WLT-2: the per-operation key of a coin spend or grant. NULL on every existing row and on every writer that does not
 * send one yet (MySQL reads NULLs as distinct in a UNIQUE index, so nothing old collides). The key is unique PER USER:
 * "family_create:abc" from two users are two purchases.
 *
 * Additive only: no change() on a column, no foreign key on users. INPLACE/LOCK=NONE so the statement fails loudly
 * instead of silently copying a big table; the table is large on some deployments, so this needs a maintenance window
 * (see features/wallet/plan.md, section 7), measured row counts first.
 *
 * Merged ledger types (gifts, lucky gifts, cashback, coin game) never carry a key: a queued job folds them into the
 * previous row, so one row is many operations. Their protection stays coin_log_dispatch_claims plus the operation's own key.
 */
return new class extends Migration
{
    private const INDEX = 'user_coin_logs_user_idempotency_key_unique';

    public function up(): void
    {
        $hasColumn = Schema::hasColumn('user_coin_logs', 'idempotency_key');
        $hasIndex = Schema::hasIndex('user_coin_logs', self::INDEX);

        if ($hasColumn && $hasIndex) {
            return;
        }

        $parts = [];
        if (! $hasColumn) {
            $parts[] = 'ADD COLUMN idempotency_key VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL';
        }
        if (! $hasIndex) {
            $parts[] = 'ADD UNIQUE KEY ' . self::INDEX . ' (user_id, idempotency_key)';
        }

        DB::statement('ALTER TABLE user_coin_logs ' . implode(', ', $parts) . ', ALGORITHM=INPLACE, LOCK=NONE');
    }

    public function down(): void
    {
        // The column stays: dropping it would erase keys that live callers already rely on. Nothing reads it when this
        // feature is off.
    }
};
