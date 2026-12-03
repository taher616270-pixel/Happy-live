<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Copies (never moves) the lines of the older diamond ledger (user_diamond_logs) that are classified as the user diamond (kind =
 * 'diamond_user') into f_wallet__diamond_logs, keeping the old id in legacy_id so a second run copies nothing twice. Lines with no kind
 * (they mix both currencies) and the host's lines stay where they are. A server without that table has nothing to copy.
 */
return new class extends Migration
{
    private const CHUNK = 5000;

    public function up(): void
    {
        if (! Schema::hasTable('user_diamond_logs') || ! Schema::hasColumn('user_diamond_logs', 'kind') || ! Schema::hasTable('f_wallet__diamond_logs')) {
            return;
        }
        $hasKey = Schema::hasColumn('user_diamond_logs', 'idempotency_key');
        $max = (int) DB::table('user_diamond_logs')->where('kind', 'diamond_user')->max('id');

        for ($from = 0; $from < $max; $from += self::CHUNK) {
            DB::statement(
                'INSERT IGNORE INTO f_wallet__diamond_logs (user_id, type, amount, balance_before, coins, from_user_id, idempotency_key, legacy_id, created_at, updated_at) '
                . 'SELECT l.user_id, l.type, l.amount, l.diamond_before, l.coin, l.get_by_id, ' . ($hasKey ? 'l.idempotency_key' : 'NULL') . ', l.id, l.created_at, l.updated_at '
                . "FROM user_diamond_logs l WHERE l.kind = 'diamond_user' AND l.id > ? AND l.id <= ? "
                . 'AND NOT EXISTS (SELECT 1 FROM f_wallet__diamond_logs w WHERE w.legacy_id = l.id)',
                [$from, $from + self::CHUNK]
            );
        }
    }

    public function down(): void
    {
        // nothing: a copy of ledger lines is never deleted by a rollback
    }
};
