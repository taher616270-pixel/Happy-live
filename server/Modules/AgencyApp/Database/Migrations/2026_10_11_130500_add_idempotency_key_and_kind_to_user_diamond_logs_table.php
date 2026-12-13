<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * WLT-3: the same per-operation key as user_coin_logs (see 2026_10_11_120000), plus `kind`, which names the diamond
 * currency of a line: 'diamond_user' (the ordinary user's, exchangeable for coins) or 'diamond_host' (the host's, which
 * feeds the target). NULL on every existing row: those lines mix both and the readers treat NULL as "unclassified",
 * never as diamond_user.
 *
 * Additive only, one ALTER (INPLACE, LOCK=NONE so it fails loudly instead of copying the table). The table is large on
 * some deployments (the biggest measured: 135,562 rows), so this runs in a maintenance window with the other ledger
 * ALTER; see features/wallet/plan.md, section 7.
 */
return new class extends Migration
{
    private const INDEX = 'user_diamond_logs_user_idempotency_key_unique';

    public function up(): void
    {
        $hasKey = Schema::hasColumn('user_diamond_logs', 'idempotency_key');
        $hasKind = Schema::hasColumn('user_diamond_logs', 'kind');
        $hasIndex = Schema::hasIndex('user_diamond_logs', self::INDEX);

        if ($hasKey && $hasKind && $hasIndex) {
            return;
        }

        $parts = [];
        if (! $hasKey) {
            $parts[] = 'ADD COLUMN idempotency_key VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL';
        }
        if (! $hasKind) {
            $parts[] = 'ADD COLUMN kind VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL';
        }
        if (! $hasIndex) {
            $parts[] = 'ADD UNIQUE KEY ' . self::INDEX . ' (user_id, idempotency_key)';
        }

        DB::statement('ALTER TABLE user_diamond_logs ' . implode(', ', $parts) . ', ALGORITHM=INPLACE, LOCK=NONE');
    }

    public function down(): void
    {
        // The columns stay: nothing reads them when the wallet feature is off, and dropping them would erase keys.
    }
};
