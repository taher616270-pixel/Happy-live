<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Owner-approved cleanup (2026-08-31), batch B: four dead schema items.
 *
 * 1. game_wallets — 0 rows on reference install, zero code references anywhere in
 *    app/ or Modules/ (the GameWallet model was already removed; only the
 *    3 migrations that built the table still mention it). The rest of the
 *    "game" family is LIVE and untouched: game_seats, game_sessions,
 *    game_provider_settings, game_processed_orders, game_charge_histories,
 *    percentage_games, percentage_game_users — all used by
 *    NewLeaderCCGameController.
 *
 * 2. wallet_transactions_backup — 0 rows, zero references outside its own
 *    create migration. Not to be confused with wallet_transactions (no
 *    _backup suffix), which belongs to a separate, active workstream and is
 *    not touched here.
 *
 * 3. gift_logs.union_id + idx_gift_logs_union_id — verified zero writers:
 *    no GiftLog::create() / DB::table('gift_logs')->insert() call anywhere
 *    sets union_id (checked every call site). The only remaining references
 *    were display-only (admin grid column, Excel export) and are removed in
 *    the same change as this migration.
 *    Note: MoneyTrait::addTranmoney() was suspected as the writer, but it
 *    writes to the unrelated `store_logs` table, not gift_logs, and reads
 *    an unrelated union_id sourced from `user_unions`/`user_union` — none of
 *    which this migration touches. addTranmoney is itself dead code (zero
 *    external callers) but is out of this migration's approved scope and is
 *    left untouched.
 *    Any non-NULL legacy value is backed up (gift_log_id, union_id) before
 *    the column is dropped, and restored on rollback.
 *    MAINTENANCE WINDOW WARNING: gift_logs is the heaviest write table in
 *    the platform (a row is inserted per gift receiver on every gift sent).
 *    Run this column/index drop against a client's production database only
 *    inside a maintenance window.
 *
 * 4. agencies duplicate indexes idx_agencies_app_owner_id / idx_app_owner_id
 *    — both single-column (app_owner_id) indexes, fully covered by the left
 *    prefix of the UNIQUE composite uq_agencies_app_owner_id_type
 *    (app_owner_id, type) added in 2026_08_24_120000. Only that unique
 *    composite is kept.
 *
 * Safety: items 1 and 2 are dropped ONLY if confirmed empty at migration
 * runtime. If a client database has rows in either table, that step is
 * skipped and logged instead of destroying data. Item 4 is skipped and
 * logged if the unique composite index is missing, since dropping the plain
 * indexes would then leave agencies.app_owner_id with no index at all.
 *
 * Idempotent both ways: every step is guarded by hasTable/hasColumn/index
 * existence checks, so running up() twice or a rollback followed by up()
 * again both leave the schema in the same end state.
 */
return new class extends Migration
{
    private const UNION_ID_BACKUP = 'gift_logs_union_id_backup_2026_08_31';

    public function up(): void
    {
        $this->dropGameWallets();
        $this->dropWalletTransactionsBackup();
        $this->dropGiftLogsUnionId();
        $this->dropDuplicateAgencyIndexes();
    }

    public function down(): void
    {
        $this->restoreDuplicateAgencyIndexes();
        $this->restoreGiftLogsUnionId();
        $this->restoreWalletTransactionsBackup();
        $this->restoreGameWallets();
    }

    private function dropGameWallets(): void
    {
        if (!Schema::hasTable('game_wallets')) {
            return;
        }

        $count = DB::table('game_wallets')->count();
        if ($count > 0) {
            Log::warning('purge_dead_schema_batch_b: game_wallets is not empty, skipping drop', ['rows' => $count]);
            return;
        }

        Schema::drop('game_wallets');
    }

    private function restoreGameWallets(): void
    {
        if (Schema::hasTable('game_wallets')) {
            return; // still exists: drop was skipped (not empty) or already restored
        }

        Schema::create('game_wallets', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('balance');
            $table->integer('used')->default(0);
            $table->timestamps();
            // Original column used DATE_FORMAT(created_at, '%Y-%m'), but this
            // server's MariaDB rejects DATE_FORMAT() in a GENERATED ALWAYS AS
            // clause outright (confirmed: fails on both CREATE and ALTER).
            // LEFT(created_at, 7) is deterministic and yields the identical
            // 'YYYY-MM' value; safe since game_wallets has zero live readers.
            $table->string('month', 7)->storedAs('LEFT(created_at, 7)')->index();
        });
    }

    private function dropWalletTransactionsBackup(): void
    {
        if (!Schema::hasTable('wallet_transactions_backup')) {
            return;
        }

        $count = DB::table('wallet_transactions_backup')->count();
        if ($count > 0) {
            Log::warning('purge_dead_schema_batch_b: wallet_transactions_backup is not empty, skipping drop', ['rows' => $count]);
            return;
        }

        Schema::drop('wallet_transactions_backup');
    }

    private function restoreWalletTransactionsBackup(): void
    {
        if (Schema::hasTable('wallet_transactions_backup')) {
            return;
        }

        Schema::create('wallet_transactions_backup', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('type');
            $table->double('value', 8, 2);
            $table->text('description')->nullable();
            $table->text('description_data')->nullable();
            $table->timestamp('original_created_at');
            $table->timestamps();
        });
    }

    private function dropGiftLogsUnionId(): void
    {
        if (!Schema::hasTable('gift_logs') || !Schema::hasColumn('gift_logs', 'union_id')) {
            return;
        }

        if (!Schema::hasTable(self::UNION_ID_BACKUP)) {
            Schema::create(self::UNION_ID_BACKUP, function (Blueprint $table) {
                $table->unsignedInteger('gift_log_id')->primary();
                $table->integer('union_id');
            });

            DB::table('gift_logs')->whereNotNull('union_id')->chunkById(1000, function ($rows) {
                $backup = $rows->map(fn ($row) => [
                    'gift_log_id' => $row->id,
                    'union_id' => $row->union_id,
                ])->all();

                if ($backup !== []) {
                    DB::table(self::UNION_ID_BACKUP)->insert($backup);
                }
            });
        }

        if ($this->hasIndex('gift_logs', 'idx_gift_logs_union_id')) {
            Schema::table('gift_logs', fn (Blueprint $table) => $table->dropIndex('idx_gift_logs_union_id'));
        }

        Schema::table('gift_logs', fn (Blueprint $table) => $table->dropColumn('union_id'));
    }

    private function restoreGiftLogsUnionId(): void
    {
        if (!Schema::hasTable('gift_logs') || Schema::hasColumn('gift_logs', 'union_id')) {
            return;
        }

        Schema::table('gift_logs', function (Blueprint $table) {
            $table->integer('union_id')->comment('معرف النقابة')->nullable();
        });

        if (!$this->hasIndex('gift_logs', 'idx_gift_logs_union_id')) {
            Schema::table('gift_logs', fn (Blueprint $table) => $table->index('union_id', 'idx_gift_logs_union_id'));
        }

        if (Schema::hasTable(self::UNION_ID_BACKUP)) {
            DB::table(self::UNION_ID_BACKUP)->chunkById(1000, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('gift_logs')->where('id', $row->gift_log_id)->update(['union_id' => $row->union_id]);
                }
            }, 'gift_log_id');

            Schema::drop(self::UNION_ID_BACKUP);
        }
    }

    private function dropDuplicateAgencyIndexes(): void
    {
        if (!Schema::hasTable('agencies')) {
            return;
        }

        if (!$this->hasIndex('agencies', 'uq_agencies_app_owner_id_type')) {
            Log::warning('purge_dead_schema_batch_b: uq_agencies_app_owner_id_type missing, skipping agencies index cleanup');
            return;
        }

        foreach (['idx_agencies_app_owner_id', 'idx_app_owner_id'] as $index) {
            if ($this->hasIndex('agencies', $index)) {
                Schema::table('agencies', fn (Blueprint $table) => $table->dropIndex($index));
            }
        }
    }

    private function restoreDuplicateAgencyIndexes(): void
    {
        if (!Schema::hasTable('agencies')) {
            return;
        }

        foreach (['idx_agencies_app_owner_id', 'idx_app_owner_id'] as $index) {
            if (!$this->hasIndex('agencies', $index)) {
                Schema::table('agencies', fn (Blueprint $table) => $table->index('app_owner_id', $index));
            }
        }
    }

    private function hasIndex(string $table, string $indexName): bool
    {
        return count(DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$indexName])) > 0;
    }
};
